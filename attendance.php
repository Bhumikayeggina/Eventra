<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){header("Location:dashboard.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
if(!is_organizer($conn,$eid,$uid)){header("Location:dashboard.php");exit();}
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:dashboard.php");exit();}
$color=$ev['banner_color']??'#8b5cf6';
$msg=''; $err='';

// ── Ensure a manual session always exists ─────────────────────
// (Triggered automatically on event creation, but just in case)
$manual_sess=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
if(!$manual_sess){
    $tok=gen_token(24);
    $far=date('Y-m-d H:i:s',strtotime('+10 years'));
    $conn->query("INSERT INTO attendance_sessions(event_id,session_name,session_token,token_expires,is_active,allow_walkin,created_by)
      VALUES($eid,'Manual Attendance','$tok','$far',1,0,$uid)");
    init_attendance($conn,$conn->insert_id,$eid);
    $manual_sess=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
}
$manual_sid=i($manual_sess['session_id']);

// Make sure all registered participants exist in the manual session
$conn->query("INSERT IGNORE INTO attendance_records(session_id,event_id,user_id,status,marked_via)
  SELECT $manual_sid,$eid,r.user_id,'absent','manual'
  FROM responses r WHERE r.event_id=$eid AND r.user_id IS NOT NULL");

// ── Manual mark attendance (AJAX) ─────────────────────────────
if(isset($_POST["mark_manual"])&&isset($_SERVER['HTTP_X_REQUESTED_WITH'])){
    $muid=i($_POST["mark_uid"]);
    $status=in_array($_POST["status"]??'',['present','absent','late'])?$_POST["status"]:'present';
    // Always mark against manual session — QR sessions are separate
    $conn->query("INSERT INTO attendance_records(session_id,event_id,user_id,status,marked_via,marked_at,marked_by)
      VALUES($manual_sid,$eid,$muid,'$status','manual',NOW(),$uid)
      ON DUPLICATE KEY UPDATE status='$status',marked_via='manual',marked_at=NOW(),marked_by=$uid");
    header('Content-Type: application/json');
    echo json_encode(['ok'=>true,'status'=>$status]);
    exit();
}

// ── Bulk mark ─────────────────────────────────────────────────
if(isset($_POST["bulk_mark"])){
    $status=in_array($_POST["bulk_status"]??'',['present','absent'])?$_POST["bulk_status"]:'absent';
    $conn->query("UPDATE attendance_records SET status='$status',marked_via='manual',marked_at=NOW(),marked_by=$uid
      WHERE session_id=$manual_sid AND event_id=$eid");
    $msg="All participants marked ".ucfirst($status).".";
    header("Location:attendance.php?event_id=$eid"); exit();
}

// ── Start QR session (optional, separate from manual) ─────────
if(isset($_POST["start_qr_session"])){
    $sname=esc($conn,$_POST["session_name"]??'QR Session '.date('d/m H:i'));
    $mins=max(5,min(480,i($_POST["duration"]??30)));
    $wk=(int)($_POST["walkin"]??0); // 0=prereg, 1=walkin
    $res=create_att_session($conn,$eid,$sname,$mins,$uid,$wk);
    // Copy current manual attendance status to new QR session as baseline
    $qsid=$res['session_id'];
    $conn->query("INSERT IGNORE INTO attendance_records(session_id,event_id,user_id,status,marked_via)
      SELECT $qsid,event_id,user_id,status,marked_via
      FROM attendance_records WHERE session_id=$manual_sid");
    $msg="QR session started. Participants scanning the QR will be marked present automatically.";
    header("Location:attendance.php?event_id=$eid&tab=qr"); exit();
}

// ── Reopen a closed session (extend token) ─────────────────
if(isset($_POST["reopen_session"])){
    $sid=i($_POST["session_id"]);
    if($sid!==$manual_sid){
        $new_exp=date('Y-m-d H:i:s',time()+QR_TOKEN_MINUTES*60);
        $new_tok=gen_token();
        $conn->query("UPDATE attendance_sessions SET is_active=1,token_expires='$new_exp',session_token='$new_tok',closed_at=NULL WHERE session_id=$sid AND event_id=$eid");
        // Rebuild QR URL after re-open
    }
    header("Location:attendance.php?event_id=$eid&tab=qr"); exit();
}

// ── Close QR session ──────────────────────────────────────────
if(isset($_POST["close_qr_session"])){
    $sid=i($_POST["session_id"]);
    if($sid!==$manual_sid){ // Never close manual session
        $conn->query("UPDATE attendance_sessions SET is_active=0,closed_at=NOW() WHERE session_id=$sid AND event_id=$eid");
    }
    header("Location:attendance.php?event_id=$eid&tab=qr"); exit();
}

// ── Refresh QR ────────────────────────────────────────────────
if(isset($_GET["new_qr"])&&isset($_GET["from_sid"])){
    $old_sid=i($_GET["from_sid"]);
    if($old_sid!==$manual_sid){
        $old=$conn->query("SELECT * FROM attendance_sessions WHERE session_id=$old_sid AND event_id=$eid")->fetch_assoc();
        if($old){
            $conn->query("UPDATE attendance_sessions SET is_active=0,closed_at=NOW() WHERE session_id=$old_sid");
            $mins=max(5,i($_GET["mins"]??QR_TOKEN_MINUTES));
            $res=create_att_session($conn,$eid,$old['session_name'],$mins,$uid,$old['allow_walkin']);
            header("Location:attendance.php?event_id=$eid&tab=qr"); exit();
        }
    }
}

// ── Manual walk-in ADD (to active QR session or a new walkin-only entry) ──
if(isset($_POST["add_walkin_manual"])){
    // Walk-ins need a walkin-capable session; use active QR walkin session if exists, else create one
    $wsid=i($_POST["walkin_session_id"]??0);
    if(!$wsid){
        // Find an active walkin session
        $wsr=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND allow_walkin=1 AND is_active=1 AND token_expires>NOW() ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
        if($wsr) $wsid=$wsr['session_id'];
        else{
            // Create a walk-in session automatically
            $stok2=gen_token(24);
            $far2=date('Y-m-d H:i:s',strtotime('+10 years'));
            $conn->query("INSERT INTO attendance_sessions(event_id,session_name,session_token,token_expires,is_active,allow_walkin,created_by)
              VALUES($eid,'Walk-in Log','$stok2','$far2',1,1,$uid)");
            $wsid=$conn->insert_id;
        }
    }
    $wname=esc($conn,$_POST["wi_name"]??'');
    $wreg=esc($conn,$_POST["wi_reg"]??'');
    $wphone=esc($conn,$_POST["wi_phone"]??'');
    $wbranch=esc($conn,$_POST["wi_branch"]??'');
    $wcemail=esc($conn,$_POST["wi_cemail"]??'');
    $wpemail=esc($conn,$_POST["wi_pemail"]??'');
    $wlearner=esc($conn,$_POST["wi_learner"]??'');
    if(!$wname){$err="Name is required.";}
    else{
        $stok=gen_token(24);
        // Temporarily disable the BEFORE INSERT trigger check for manual entries
        // by using a far-future expiry session; the trigger only checks is_active and token_expires
        $ok=$conn->query("INSERT INTO walk_in_attendance
          (session_id,event_id,full_name,reg_number,phone,branch,college_email,personal_email,learner_id,scan_token,added_manually)
          VALUES($wsid,$eid,'$wname','$wreg','$wphone','$wbranch','$wcemail','$wpemail','$wlearner','$stok',1)");
        if($ok) $msg="Walk-in added: ".$_POST["wi_name"];
        else $err="Could not add walk-in: ".$conn->error;
    }
    header("Location:attendance.php?event_id=$eid"); exit();
}

// ── Save custom att form ──────────────────────────────────────
if(isset($_POST["save_att_form"])){
    $conn->query("DELETE FROM att_form_questions WHERE event_id=$eid");
    $qtexts=$_POST["aq_text"]??[];
    for($x=0;$x<count($qtexts);$x++){
        $qt=esc($conn,$qtexts[$x]??'');
        $qtp=in_array($_POST["aq_type"][$x]??'',['text','number','email','phone','dropdown'])?$_POST["aq_type"][$x]:'text';
        $qk=esc($conn,$_POST["aq_key"][$x]??'extra_'.$x);
        $qr=isset($_POST["aq_req"][$x])?1:0;
        $qp=esc($conn,$_POST["aq_ph"][$x]??'');
        if($qt) $conn->query("INSERT INTO att_form_questions(event_id,question_text,field_key,question_type,is_required,sort_order,placeholder)
          VALUES($eid,'$qt','$qk','$qtp',$qr,$x,'$qp')");
    }
    $msg="Custom QR form saved.";
    header("Location:attendance.php?event_id=$eid&tab=qr"); exit();
}

// ── Data loads ────────────────────────────────────────────────
$tab=$_GET["tab"]??'attendance';

// Pre-registered roster (always from manual session)
$roster=$conn->query("
  SELECT u.user_id, u.name, u.email, u.reg_number, u.phone,
         u.branch, u.school, u.role_type, u.avatar_color,
         COALESCE(ar.status,'absent') AS att_status,
         ar.marked_via, ar.marked_at
  FROM responses r
  JOIN users u ON u.user_id=r.user_id
  LEFT JOIN attendance_records ar ON ar.session_id=$manual_sid AND ar.user_id=u.user_id
  WHERE r.event_id=$eid ORDER BY u.name");

// Active QR session (non-manual, non-walkin-log, with valid token)
$active_qr=$conn->query("SELECT * FROM attendance_sessions
  WHERE event_id=$eid AND is_active=1 AND token_expires>NOW()
    AND session_name!='Manual Attendance' AND session_name!='Walk-in Log'
  ORDER BY created_at DESC LIMIT 1")->fetch_assoc();

// All QR sessions (for history)
$qr_sessions=$conn->query("SELECT ats.*,
  SUM(ar.status='present') AS present_cnt,
  (SELECT COUNT(*) FROM walk_in_attendance w WHERE w.session_id=ats.session_id) AS walkin_cnt
  FROM attendance_sessions ats
  LEFT JOIN attendance_records ar ON ar.session_id=ats.session_id
  WHERE ats.event_id=$eid AND ats.session_name!='Manual Attendance'
  GROUP BY ats.session_id ORDER BY ats.created_at DESC");

// Walk-ins (all sessions combined)
$walkins_all=$conn->query("SELECT wi.*,ats.session_name FROM walk_in_attendance wi
  JOIN attendance_sessions ats ON ats.session_id=wi.session_id
  WHERE ats.event_id=$eid ORDER BY wi.scanned_at DESC");

// Custom att form
$att_form_qs=$conn->query("SELECT * FROM att_form_questions WHERE event_id=$eid ORDER BY sort_order");
$att_form_list=[]; while($q=$att_form_qs->fetch_assoc()) $att_form_list[]=$q;
$has_custom=count($att_form_list)>0;

// Global stats
$total_prereg=(int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE event_id=$eid")->fetch_assoc()['c'];
$total_present=(int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records WHERE session_id=$manual_sid AND status='present'")->fetch_assoc()['c'];
$total_absent=(int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records WHERE session_id=$manual_sid AND status='absent'")->fetch_assoc()['c'];
$total_late=(int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records WHERE session_id=$manual_sid AND status='late'")->fetch_assoc()['c'];
$total_walkins=(int)$conn->query("SELECT COUNT(*) AS c FROM walk_in_attendance wi JOIN attendance_sessions ats ON ats.session_id=wi.session_id WHERE ats.event_id=$eid")->fetch_assoc()['c'];

// QR URL
$qr_url=''; $remaining=0;
if($active_qr){
    $proto=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on')?'https':'http';
    $base=$proto.'://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['PHP_SELF']),'/').'/';
    $qr_url=$base.($active_qr['allow_walkin']?'walkin_form.php':'scan_qr.php').'?token='.urlencode($active_qr['session_token']);
    $remaining=max(0,strtotime($active_qr['token_expires'])-time());
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Attendance — <?=htmlspecialchars($ev['title'])?></title>
<link rel="stylesheet" href="style.css">
<script src="https://cdn.jsdelivr.net/npm/qrious@4.0.2/dist/qrious.min.js" onload="if(window._qrReady)window._qrReady()"></script>
<style>
/* ── Tabs ── */
.tabs{display:flex;gap:2px;border-bottom:1px solid var(--b2);margin-bottom:24px}
.tab{padding:9px 18px;font-size:.86rem;font-weight:600;color:var(--ink3);cursor:pointer;
  border-bottom:2px solid transparent;margin-bottom:-1px;transition:all .15s;text-decoration:none!important;white-space:nowrap}
.tab:hover{color:var(--ink)}.tab.on{color:var(--a2);border-bottom-color:var(--a2)}

/* ── Attendance row ── */
.att-row{background:var(--sf);border:1px solid var(--b);border-left:3px solid var(--b);
  border-radius:var(--r);padding:11px 14px;display:flex;align-items:center;gap:11px;
  margin-bottom:7px;transition:all .14s}
.att-row:hover{background:var(--sf2)}
.att-row[data-status=present]{border-left-color:var(--grn)}
.att-row[data-status=late]{border-left-color:var(--amb)}
.att-row[data-status=absent]{border-left-color:var(--b)}
.att-av{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;
  justify-content:center;font-size:.7rem;font-weight:800;color:#fff;flex-shrink:0}
.att-info{flex:1;min-width:0}
.att-name{font-size:.88rem;font-weight:700;color:var(--ink)}
.att-sub{font-size:.72rem;color:var(--ink3);margin-top:2px}

/* ── Mark buttons ── */
.mbtns{display:flex;gap:4px;flex-shrink:0}
.mb{padding:5px 12px;border:1px solid var(--b2);border-radius:7px;font-size:.76rem;
  font-weight:700;cursor:pointer;background:var(--sf2);color:var(--ink3);
  transition:all .13s;white-space:nowrap;line-height:1.4}
.mb:hover{background:var(--sf3);color:var(--ink)}
.mb.xp{background:var(--grnbg);border-color:rgba(16,185,129,.3);color:var(--grn)}
.mb.xl{background:var(--ambbg);border-color:rgba(245,158,11,.3);color:var(--amb)}
.mb.xa{background:var(--redbg);border-color:rgba(239,68,68,.3);color:var(--red)}

/* ── Stats bar ── */
.sbar{display:flex;gap:0;border:1px solid var(--b);border-radius:var(--r);
  overflow:hidden;margin-bottom:18px}
.sb{flex:1;text-align:center;padding:12px 6px;border-right:1px solid var(--b);background:var(--bg2)}
.sb:last-child{border-right:none}
.sb-n{font-size:1.5rem;font-weight:800;letter-spacing:-.03em;line-height:1}
.sb-l{font-size:.6rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:4px}

/* ── QR panel ── */
.qr-box2{background:var(--bg2);border:1px solid var(--b2);border-radius:var(--rlg);
  padding:22px;text-align:center}
.timer{font-size:2.6rem;font-weight:800;letter-spacing:-.04em;line-height:1;font-variant-numeric:tabular-nums}

/* ── Walk-in tags ── */
.wi-tag{font-size:.66rem;font-weight:700;padding:2px 7px;border-radius:100px;
  background:var(--telbg);color:var(--tel);border:1px solid rgba(6,182,212,.2)}
.wi-m{background:var(--purbg);color:var(--pur);border-color:rgba(168,85,247,.2)}

/* ── Modal ── */
.modal-ov{display:none;position:fixed;inset:0;z-index:998;background:rgba(0,0,0,.8);
  backdrop-filter:blur(6px);align-items:center;justify-content:center}
.modal-ov.open{display:flex}
.modal-box{background:var(--sf);border:1px solid var(--b2);border-radius:var(--rxl);
  padding:28px;max-width:500px;width:95%;max-height:90vh;overflow-y:auto;
  box-shadow:var(--shlg);animation:fu .22s ease}

/* ── Custom form builder ── */
.aq-row{background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);
  padding:11px;margin-bottom:8px;display:grid;
  grid-template-columns:1fr 120px 1fr auto;gap:8px;align-items:center}
@media(max-width:680px){.aq-row{grid-template-columns:1fr 1fr}}

/* ── Info callout ── */
.info-callout{background:var(--abg);border:1px solid rgba(139,92,246,.2);border-radius:var(--r);
  padding:12px 16px;font-size:.84rem;color:var(--a2);display:flex;align-items:flex-start;gap:10px;margin-bottom:16px}
</style>
</head><body>
<?php include "navbar.php";?>
<div style="height:3px;background:<?=htmlspecialchars($color)?>;box-shadow:0 0 14px <?=htmlspecialchars($color)?>55;position:relative;z-index:1"></div>

<div class="page-hdr"><div class="page-hdr-inner">
  <div>
    <div class="page-eyebrow" style="color:<?=htmlspecialchars($color)?>">Attendance</div>
    <h1><?=htmlspecialchars($ev['title'])?></h1>
    <div class="flex-center gap8 mt8 flex-wrap">
      <span class="badge b-n">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &#128336; <?=date('h:i A',strtotime($ev['start_time']))?></span>
      <span class="badge b-n">&#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></span>
      <?php if($active_qr):?><span class="badge b-g"><span class="dot-live"></span> QR Active</span><?php endif;?>
    </div>
  </div>
  <div class="flex-center gap8 flex-wrap">
    <a href="event_detail.php?id=<?=$eid?>" class="btn btn-ghost btn-sm">&larr; Event</a>
    <a href="export_attendance.php?event_id=<?=$eid?>" class="btn btn-success btn-sm">&#128229; Export All</a>
  </div>
</div></div>

<div class="page-wrap">
<?php if($msg):?><div class="alert al-s fu">&#10003; <?=htmlspecialchars($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert al-d fu">&#9888; <?=htmlspecialchars($err)?></div><?php endif;?>

<!-- KPI strip -->
<div class="sbar fu">
  <div class="sb"><div class="sb-n" style="color:var(--a2)"><?=$total_prereg?></div><div class="sb-l">Registered</div></div>
  <div class="sb"><div class="sb-n" id="sb_present" style="color:var(--grn)"><?=$total_present?></div><div class="sb-l">Present</div></div>
  <div class="sb"><div class="sb-n" id="sb_late" style="color:var(--amb)"><?=$total_late?></div><div class="sb-l">Late</div></div>
  <div class="sb"><div class="sb-n" id="sb_absent" style="color:var(--red)"><?=$total_absent?></div><div class="sb-l">Absent</div></div>
  <div class="sb"><div class="sb-n" style="color:var(--tel)"><?=$total_walkins?></div><div class="sb-l">Walk-ins</div></div>
  <div class="sb"><div class="sb-n" style="color:var(--ink)"><?=$total_present+$total_walkins?></div><div class="sb-l">Total Turnout</div></div>
</div>

<!-- Tabs -->
<div class="tabs fu">
  <a href="attendance.php?event_id=<?=$eid?>&tab=attendance" class="tab <?=$tab==='attendance'||$tab===''?'on':''?>">&#9745; Mark Attendance</a>
  <a href="attendance.php?event_id=<?=$eid?>&tab=walkins" class="tab <?=$tab==='walkins'?'on':''?>">&#128100; Walk-ins (<?=$total_walkins?>)</a>
  <a href="attendance.php?event_id=<?=$eid?>&tab=qr" class="tab <?=$tab==='qr'?'on':''?>">&#128247; QR Sessions <?=$active_qr?'<span class="badge b-g" style="font-size:.6rem;padding:1px 5px;margin-left:3px"><span class="dot-live"></span> Live</span>':''?></a>
  <a href="attendance.php?event_id=<?=$eid?>&tab=form" class="tab <?=$tab==='form'?'on':''?>">&#128221; QR Form <?=$has_custom?'<span class="badge b-a" style="font-size:.6rem;padding:1px 5px;margin-left:3px">Custom</span>':''?></a>
</div>

<?php if($tab==='attendance'||$tab===''): ?>
<!-- ═══ ATTENDANCE ROSTER TAB ═══ -->
<div class="info-callout fu">
  <span style="font-size:1.1rem;flex-shrink:0">&#9432;</span>
  <div>Mark each participant as <strong>Present</strong>, <strong>Late</strong>, or <strong>Absent</strong> directly — no session needed.
  <?php if($ev['attendance_mode']==='qr'):?>
    Since this event is QR-only mode, you can still manually adjust any participant's status here.
  <?php elseif($ev['attendance_mode']==='both'):?>
    QR scanning will also mark participants present automatically. Manual marks here take precedence.
  <?php endif;?>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 280px;gap:18px;align-items:start">
<div>

<!-- Search + Filter + Bulk -->
<div style="margin-bottom:10px">
  <input type="text" id="searchBox" placeholder="&#128269; Search by name, reg number, branch..." oninput="doSearch(this.value)"
    style="width:100%;padding:9px 14px;background:var(--sf);border:1px solid var(--b2);border-radius:var(--r);font-family:inherit;font-size:.88rem;color:var(--ink);outline:none;transition:border-color .18s">
</div>

<div class="flex-between mb12 flex-wrap gap8">
  <div style="display:flex;gap:5px;flex-wrap:wrap">
    <button class="btn btn-primary btn-sm" id="fa" onclick="filt('all')">All (<?=$total_prereg?>)</button>
    <button class="btn btn-ghost btn-sm" id="fp" onclick="filt('present')">&#9989; Present (<?=$total_present?>)</button>
    <button class="btn btn-ghost btn-sm" id="fl" onclick="filt('late')">&#8987; Late (<?=$total_late?>)</button>
    <button class="btn btn-ghost btn-sm" id="fab" onclick="filt('absent')">&#10060; Absent (<?=$total_absent?>)</button>
  </div>
  <div style="display:flex;gap:5px;flex-wrap:wrap">
    <form method="post" style="display:inline">
      <input type="hidden" name="bulk_status" value="present">
      <button name="bulk_mark" class="btn btn-success btn-sm" onclick="return confirm('Mark ALL as present?')">&#9989; All Present</button>
    </form>
    <form method="post" style="display:inline">
      <input type="hidden" name="bulk_status" value="absent">
      <button name="bulk_mark" class="btn btn-danger btn-sm" onclick="return confirm('Mark ALL as absent?')">&#10060; All Absent</button>
    </form>
  </div>
</div>

<!-- Roster -->
<div class="sec-lbl">Pre-registered Participants (<?=$total_prereg?>)</div>
<?php if(!$roster||$roster->num_rows===0): ?>
<div class="card mb14"><div class="card-body" style="text-align:center;padding:28px;color:var(--ink3);font-size:.87rem">
  No pre-registrations for this event yet.
</div></div>
<?php else: while($r=$roster->fetch_assoc()):
  $ac=$r['avatar_color']??'#8b5cf6';
  $sts=$r['att_status']??'absent';
  $detail='';
  if($r['role_type']==='student') $detail=trim(($r['reg_number']??'').' · '.($r['branch']??''));
  elseif($r['role_type']==='faculty') $detail=$r['school']??'';
  else $detail=$r['email']??'';
?>
<div class="att-row" id="row_<?=$r['user_id']?>" data-status="<?=$sts?>" data-search="<?=strtolower(htmlspecialchars($r['name'].' '.$r['reg_number'].' '.$r['branch'].' '.$r['school']))?>">
  <div class="att-av" style="background:<?=htmlspecialchars($ac)?>"><?=htmlspecialchars(get_initials($r['name']))?></div>
  <div class="att-info">
    <div class="att-name"><?=htmlspecialchars($r['name'])?></div>
    <div class="att-sub"><?=htmlspecialchars($detail)?><?=$r['phone']?' &nbsp;&#183;&nbsp; '.htmlspecialchars($r['phone']):''?></div>
  </div>
  <?php if($r['marked_at']&&$r['marked_via']==='qr'):?>
    <span class="badge b-g" style="font-size:.67rem;margin-right:4px">&#128247; QR</span>
  <?php endif;?>
  <div class="mbtns">
    <button class="mb <?=$sts==='present'?'xp':''?>" id="bp_<?=$r['user_id']?>" onclick="mark(<?=$r['user_id']?>,'present')">&#9989; Present</button>
    <button class="mb <?=$sts==='late'?'xl':''?>" id="bl_<?=$r['user_id']?>" onclick="mark(<?=$r['user_id']?>,'late')">&#8987; Late</button>
    <button class="mb <?=$sts==='absent'?'xa':''?>" id="ba_<?=$r['user_id']?>" onclick="mark(<?=$r['user_id']?>,'absent')">&#10060; Absent</button>
  </div>
</div>
<?php endwhile; endif; ?>

</div>

<!-- Right sidebar: quick actions -->
<div>
  <!-- QR status -->
  <?php if($active_qr&&$qr_url): ?>
  <div class="qr-box2 mb14">
    <div style="font-size:.67rem;font-weight:700;color:var(--grn);text-transform:uppercase;letter-spacing:.08em;margin-bottom:5px"><span class="dot-live"></span> QR Active</div>
    <div style="font-weight:700;color:var(--ink);margin-bottom:8px;font-size:.85rem"><?=htmlspecialchars($active_qr['session_name'])?></div>
    <div style="background:#fff;border-radius:8px;padding:12px;display:inline-block;margin-bottom:7px"><img src="qr_img.php?d=<?=urlencode($qr_url)?>&s=150"
         width="150" height="150" alt="QR"
         style="display:block;image-rendering:pixelated"
         onerror="this.outerHTML='<canvas width=150 height=150 data-qr-url=\'<?=htmlspecialchars(addslashes($qr_url))?>\'>'"></div>
    <div class="timer" id="cdEl" style="color:<?=$remaining<300?'var(--red)':'var(--grn)'?>;font-size:1.8rem;margin-bottom:4px">--:--</div>
    <div class="text-xs text-muted mb10">expires in</div>
    <div class="flex-center gap5 flex-wrap" style="justify-content:center;margin-bottom:7px">
      <button onclick="openQR()" class="btn btn-secondary btn-sm">&#9974; Enlarge</button>
      <a href="attendance.php?event_id=<?=$eid?>&new_qr=1&from_sid=<?=$active_qr['session_id']?>&mins=<?=QR_TOKEN_MINUTES?>" class="btn btn-amber btn-sm" onclick="return confirm('Refresh QR? Old code stops instantly.')">&#128260; New</a>
    </div>
    <a href="attendance.php?event_id=<?=$eid?>&tab=qr" class="btn btn-ghost btn-sm btn-full" style="font-size:.77rem">Manage QR &rarr;</a>
  </div>
  <?php else: ?>
  <div class="card mb14">
    <div class="card-header"><h3>&#128247; QR Attendance</h3></div>
    <div class="card-body">
      <p style="font-size:.83rem;color:var(--ink3);margin-bottom:12px">Start a QR session so participants can scan to mark themselves present — this is optional and works alongside manual marking above.</p>
      <a href="attendance.php?event_id=<?=$eid?>&tab=qr" class="btn btn-primary btn-full btn-sm">Start QR Session &rarr;</a>
    </div>
  </div>
  <?php endif;?>

  <!-- Add walk-in button -->
  <div class="card mb14">
    <div class="card-header"><h3>&#128100; Walk-ins</h3></div>
    <div class="card-body">
      <p style="font-size:.82rem;color:var(--ink3);margin-bottom:12px">Add a participant who wasn't pre-registered — just type their details.</p>
      <button onclick="document.getElementById('wiM').classList.add('open')" class="btn btn-secondary btn-full btn-sm">+ Add Walk-in</button>
      <?php if($total_walkins>0):?>
        <a href="attendance.php?event_id=<?=$eid?>&tab=walkins" class="btn btn-ghost btn-full btn-sm mt8">View <?=$total_walkins?> walk-in<?=$total_walkins!==1?'s':''?> &rarr;</a>
      <?php endif;?>
    </div>
  </div>

  <!-- Export -->
  <div class="card">
    <div class="card-header"><h3>Export</h3></div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:8px">
      <a href="export_attendance.php?event_id=<?=$eid?>" class="btn btn-success btn-sm">&#128229; Attendance (Excel/CSV)</a>
      <a href="export_attendance.php?type=walkin&event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128229; Walk-in List</a>
    </div>
  </div>
</div>
</div>

<?php elseif($tab==='walkins'): ?>
<!-- ═══ WALK-INS TAB ═══ -->
<div class="flex-between mb16 fu flex-wrap gap8">
  <h2>Walk-in Attendees (<?=$total_walkins?>)</h2>
  <div class="flex-center gap8">
    <button onclick="document.getElementById('wiM').classList.add('open')" class="btn btn-primary btn-sm">+ Add Walk-in Manually</button>
    <a href="export_attendance.php?type=walkin&event_id=<?=$eid?>" class="btn btn-success btn-sm">&#128229; Export</a>
  </div>
</div>
<?php if(!$walkins_all||$walkins_all->num_rows===0): ?>
<div class="card fu"><div class="card-body empty"><div class="empty-ico">&#128100;</div><h3>No walk-ins yet</h3><p>Walk-ins will appear here once added manually or when participants scan a walk-in QR.</p></div></div>
<?php else: ?>
<div class="card fu">
  <div class="tw"><table>
    <thead><tr><th>Name</th><th>Reg No.</th><th>Branch</th><th>Phone</th><th>College Email</th><th>College ID / Learner ID</th><th>Session</th><th>Added</th><th>Time</th></tr></thead>
    <tbody>
      <?php while($w=$walkins_all->fetch_assoc()):?>
      <tr>
        <td style="font-weight:600;color:var(--ink)"><?=htmlspecialchars($w['full_name'])?>
          <?=$w['added_manually']?'<span class="wi-m">Manual</span>':'<span class="wi-tag">&#128247; QR</span>'?></td>
        <td class="text-xs"><?=htmlspecialchars($w['reg_number']??'—')?></td>
        <td class="text-xs"><?=htmlspecialchars($w['branch']??'—')?></td>
        <td class="text-xs"><?=htmlspecialchars($w['phone']??'—')?></td>
        <td class="text-xs"><?=htmlspecialchars($w['college_email']??'—')?></td>
        <td class="text-xs"><?=htmlspecialchars($w['learner_id']??'—')?></td>
        <td class="text-xs text-muted"><?=htmlspecialchars($w['session_name'])?></td>
        <td><?=$w['added_manually']?'<span class="badge b-n">Manual</span>':'<span class="badge b-t">QR Scan</span>'?></td>
        <td class="text-xs text-muted"><?=date('d M, h:i A',strtotime($w['scanned_at']))?></td>
      </tr>
      <?php endwhile;?>
    </tbody>
  </table></div>
</div>
<?php endif;?>

<?php elseif($tab==='qr'): ?>
<!-- ═══ QR SESSIONS TAB ═══ -->
<?php if($active_qr&&$qr_url): ?>
<!-- ── ACTIVE SESSION: Show QR front and centre ── -->
<div style="display:grid;grid-template-columns:auto 1fr;gap:28px;align-items:start;margin-bottom:28px" class="fu">

  <!-- Left: Big QR code -->
  <div style="text-align:center">
    <div style="background:var(--sf);border:2px solid var(--grn);border-radius:var(--rlg);padding:20px;display:inline-block;box-shadow:0 0 30px rgba(16,185,129,.2)">
      <div style="font-size:.7rem;font-weight:700;color:var(--grn);text-transform:uppercase;letter-spacing:.1em;margin-bottom:10px"><span class="dot-live"></span> Live — Scan to Mark Attendance</div>
      <div style="background:#ffffff;border-radius:10px;padding:14px;display:inline-block">
        <!-- Server-generated QR — no JS/CDN needed, works 100% offline -->
        <img src="qr_img.php?d=<?=urlencode($qr_url)?>&s=220"
             width="220" height="220"
             alt="QR Code for attendance"
             style="display:block;image-rendering:pixelated"
             onerror="this.style.display='none';document.getElementById('qrFallback').style.display='block'">
        <canvas id="qrFallback" width="220" height="220" data-qr-url="<?=htmlspecialchars($qr_url)?>" style="display:none"></canvas>
      </div>
      <div class="timer" id="cdEl" style="font-size:2.8rem;font-weight:800;color:<?=$remaining<300?'var(--red)':'var(--grn)'?>;letter-spacing:-.04em;margin-top:12px;line-height:1;font-variant-numeric:tabular-nums">--:--</div>
      <div style="font-size:.72rem;color:var(--ink3);margin-top:4px;margin-bottom:14px">time remaining</div>
      <div style="font-size:.68rem;color:var(--ink3);word-break:break-all;background:var(--bg2);border:1px solid var(--b);border-radius:8px;padding:7px 10px;cursor:pointer;line-height:1.6;max-width:260px;margin:0 auto" onclick="cpUrlEl(this)"><?=htmlspecialchars($qr_url)?><div style="color:var(--a2);margin-top:2px;font-size:.62rem">Click to copy URL</div></div>
    </div>
    <div style="display:flex;gap:7px;justify-content:center;margin-top:12px;flex-wrap:wrap">
      <button onclick="openQR()" class="btn btn-secondary btn-sm">&#9974; Full Screen</button>
      <button onclick="dlQR()" class="btn btn-ghost btn-sm">&#11015; Download</button>
      <button onclick="printQR()" class="btn btn-ghost btn-sm">&#128438; Print</button>
    </div>
  </div>

  <!-- Right: session info + controls -->
  <div>
    <div style="background:var(--sf);border:1px solid var(--b2);border-radius:var(--rlg);padding:20px">
      <div class="flex-between mb12 flex-wrap gap6">
        <div>
          <div style="font-weight:700;font-size:1rem;color:var(--ink)"><?=htmlspecialchars($active_qr['session_name'])?></div>
          <div class="text-xs text-muted mt4">Started <?=date('d M, h:i A',strtotime($active_qr['created_at']))?></div>
        </div>
        <div class="flex-center gap6 flex-wrap">
          <?=$active_qr['allow_walkin']?'<span class="badge b-t">Walk-in mode</span>':'<span class="badge b-a">Pre-reg mode</span>'?>
          <span class="badge b-g"><span class="dot-live"></span> Active</span>
        </div>
      </div>
      <?php
      $qr_scan_cnt=(int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records WHERE session_id={$active_qr['session_id']} AND status='present'")->fetch_assoc()['c'];
      $qr_walkin_cnt=(int)$conn->query("SELECT COUNT(*) AS c FROM walk_in_attendance WHERE session_id={$active_qr['session_id']}")->fetch_assoc()['c'];
      ?>
      <div style="display:flex;gap:12px;margin:14px 0;flex-wrap:wrap">
        <div style="background:var(--grnbg);border:1px solid rgba(16,185,129,.2);border-radius:var(--r);padding:10px 16px;text-align:center;flex:1;min-width:80px">
          <div style="font-size:1.6rem;font-weight:800;color:var(--grn)"><?=$qr_scan_cnt?></div>
          <div style="font-size:.65rem;color:var(--ink3);font-weight:700;text-transform:uppercase;margin-top:2px">Scanned</div>
        </div>
        <?php if($active_qr['allow_walkin']):?>
        <div style="background:var(--telbg);border:1px solid rgba(6,182,212,.2);border-radius:var(--r);padding:10px 16px;text-align:center;flex:1;min-width:80px">
          <div style="font-size:1.6rem;font-weight:800;color:var(--tel)"><?=$qr_walkin_cnt?></div>
          <div style="font-size:.65rem;color:var(--ink3);font-weight:700;text-transform:uppercase;margin-top:2px">Walk-ins</div>
        </div>
        <?php endif;?>
      </div>
      <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:10px 12px;font-size:.82rem;color:var(--ink2);margin-bottom:14px">
        <?php if($active_qr['allow_walkin']):?>
          &#128101; <strong>Walk-in mode:</strong> Anyone scans this QR and fills their details. No app or login needed.
        <?php else:?>
          &#128247; <strong>Pre-reg mode:</strong> Only registered participants can scan. They must be logged in to the app.
        <?php endif;?>
      </div>
      <div style="display:flex;flex-direction:column;gap:8px">
        <a href="attendance.php?event_id=<?=$eid?>&new_qr=1&from_sid=<?=$active_qr['session_id']?>&mins=<?=QR_TOKEN_MINUTES?>" class="btn btn-amber btn-sm btn-full" onclick="return confirm('Generate a new QR? Old one stops working immediately.')">&#128260; Refresh QR (new code)</a>
        <form method="post">
          <input type="hidden" name="session_id" value="<?=$active_qr['session_id']?>">
          <button name="close_qr_session" class="btn btn-danger btn-sm btn-full" onclick="return confirm('Stop this QR session?')">&#9209; Stop QR Session</button>
        </form>
        <a href="export_attendance.php?session_id=<?=$active_qr['session_id']?>&event_id=<?=$eid?>" class="btn btn-ghost btn-sm btn-full">&#128229; Export This Session</a>
      </div>
    </div>
  </div>
</div>

<?php endif; // end if($active_qr&&$qr_url) — active session display ?>

<!-- QR session history + start panel -->
<div style="display:grid;grid-template-columns:1fr 300px;gap:18px;align-items:start">
<div>

  <!-- QR session history -->
  <div class="sec-lbl fu">Session History</div>
  <?php if(!$qr_sessions||$qr_sessions->num_rows===0): ?>
  <div class="card fu"><div class="card-body empty"><div class="empty-ico">&#128247;</div><h3>No QR sessions yet</h3><p>Start a session using the panel on the right.</p></div></div>
  <?php else: $qr_sessions->data_seek(0); while($s=$qr_sessions->fetch_assoc()):
    $sAct=$s['is_active']&&strtotime($s['token_expires'])>time();
  ?>
  <div class="card mb10 fu">
    <div class="card-body" style="padding:14px 18px">
      <div class="flex-between flex-wrap gap6">
        <div>
          <div style="font-weight:600;color:var(--ink);font-size:.9rem"><?=htmlspecialchars($s['session_name'])?></div>
          <div class="text-xs text-muted"><?=date('d M, h:i A',strtotime($s['created_at']))?><?=$s['closed_at']?' &bull; closed '.date('h:i A',strtotime($s['closed_at'])):''?></div>
        </div>
        <div class="flex-center gap6 flex-wrap">
          <?=$s['allow_walkin']?'<span class="badge b-t">Walk-in</span>':'<span class="badge b-a">Pre-reg</span>'?>
          <?=$sAct?'<span class="badge b-g"><span class="dot-live"></span> Active</span>':'<span class="badge b-n">Closed</span>'?>
          <?php if(!$sAct):?>
            <form method="post" style="display:inline">
              <input type="hidden" name="session_id" value="<?=$s['session_id']?>">
              <button name="reopen_session" class="btn btn-amber btn-sm">&#9654; Reopen</button>
            </form>
          <?php endif;?>
          <span class="badge b-g" style="color:var(--grn)">&#9989; <?=$s['present_cnt']?:0?> scanned</span>
          <span class="badge b-t">&#128100; <?=$s['walkin_cnt']?:0?> walk-ins</span>
          <a href="export_attendance.php?session_id=<?=$s['session_id']?>&event_id=<?=$eid?>" class="btn btn-ghost btn-sm">&#128229;</a>
        </div>
      </div>
    </div>
  </div>
  <?php endwhile; endif;?>
</div>

<!-- Right: start session -->
<div>
  <div class="card">
    <div class="card-header"><h3>&#128247; Start QR Session</h3></div>
    <div class="card-body">
      <form method="post">
        <div class="form-group"><label>Session Name</label>
          <input type="text" name="session_name" value="QR Session <?=date('d/m H:i')?>"></div>
        <div class="form-group"><label>QR Valid For (minutes)</label>
          <input type="number" name="duration" value="<?=QR_TOKEN_MINUTES?>" min="5" max="480"></div>
        <div style="display:flex;flex-direction:column;gap:9px;padding:12px;background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);margin-bottom:14px">
          <label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;margin:0">
            <input type="radio" name="stype" value="prereg" checked style="margin-top:3px;accent-color:var(--a)">
            <div>
              <div style="font-size:.85rem;font-weight:600;color:var(--ink)">Pre-registered</div>
              <div style="font-size:.75rem;color:var(--ink3)">Registered participants scan QR — auto-marked present in the roster.</div>
            </div>
          </label>
          <label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;margin:0">
            <input type="radio" name="stype" value="walkin" style="margin-top:3px;accent-color:var(--a)">
            <div>
              <div style="font-size:.85rem;font-weight:600;color:var(--ink)">Walk-in / Open</div>
              <div style="font-size:.75rem;color:var(--ink3)">Anyone scans and fills a form with their details. No login needed.</div>
            </div>
          </label>
        </div>
        <input type="hidden" name="walkin" id="wkH" value="0">
        <button name="start_qr_session" class="btn btn-primary btn-full" onclick="document.getElementById('wkH').value=document.querySelector('[name=stype]:checked').value==='walkin'?'1':'0'">Generate QR &rarr;</button>
      </form>
    </div>
  </div>
  <?php if($active_qr&&$qr_url):?>
  <div class="qr-box2 mt14">
    <div style="background:#fff;border-radius:10px;padding:13px;display:inline-block;margin-bottom:8px">
      <canvas id="qrC" width="180" height="180" data-qr-url="<?=htmlspecialchars($qr_url)?>"></canvas>
    </div>
    <div class="timer" id="cdEl" style="color:<?=$remaining<300?'var(--red)':'var(--grn)'?>">--:--</div>
    <div class="text-xs text-muted mb8">expires in</div>
    <div style="font-size:.67rem;color:var(--ink3);word-break:break-all;background:var(--bg3);padding:6px 8px;border-radius:7px;cursor:pointer;line-height:1.5" onclick="cpUrlEl(this)"><?=htmlspecialchars($qr_url)?><div style="color:var(--a2);margin-top:2px;font-size:.62rem">Click to copy</div></div>
  </div>
  <?php endif;?>
</div>
</div>

<?php elseif($tab==='form'): ?>
<!-- ═══ QR FORM BUILDER TAB — FULLY CUSTOM ═══ -->
<div style="max-width:880px">
  <div class="alert al-i mb16">&#8505; Design the <strong>walk-in attendance QR form</strong> exactly how you want it. This form is shown when someone scans the walk-in QR — it is <strong>not</strong> visible on participant dashboards. You have full control: add any fields, remove defaults, set required/optional. When no custom form is saved, the default 7-field form is used.</div>

  <div class="card fu">
    <div class="card-header">
      <div>
        <h3>Walk-in QR Form Builder</h3>
        <div style="font-size:.79rem;color:var(--ink3);margin-top:3px"><?=$has_custom?'Using your custom form':'Using default form — save to customise'?></div>
      </div>
      <?=$has_custom?'<span class="badge b-a">&#10003; Custom Active</span>':'<span class="badge b-n">Default</span>'?>
    </div>
    <div class="card-body">
      <form method="post" id="afForm">

        <!-- Pre-populate with defaults or existing custom fields -->
        <?php
        // If no custom form yet, pre-populate with the default fields for easy editing
        $default_fields=[
            ['Full Name','full_name','text',1,'Your full name'],
            ['Reg. Number / USN','reg_number','text',0,'e.g. 2MI22CS001'],
            ['Branch','branch','dropdown',0,''],
            ['Phone','phone','phone',1,'+91 XXXXX XXXXX'],
            ['College Email','college_email','email',1,'you@learner.manipal.edu'],
            ['Personal Email','personal_email','email',0,'you@gmail.com'],
            ['College ID / Learner ID','learner_id','text',0,'e.g. LRN001234'],
        ];
        $show_fields=$has_custom?$att_form_list:[];
        ?>

        <div class="alert al-w" style="margin-bottom:14px;font-size:.82rem">
          &#9888; <strong>Note:</strong> The form you save <em>completely replaces</em> the default. Add all the fields you want — you are in full control. Removing a field means it won't appear on the QR form.
        </div>

        <div id="aqList">
          <?php if(!$has_custom): ?>
          <!-- Show default fields as starting point (not yet saved) -->
          <?php foreach($default_fields as $ix=>[$lbl,$key,$tp,$req,$ph]): ?>
          <div class="aq-row">
            <input type="text" name="aq_text[]" value="<?=htmlspecialchars($lbl)?>" placeholder="Field label">
            <select name="aq_type[]">
              <?php foreach(['text'=>'Text','number'=>'Number','email'=>'Email','phone'=>'Phone','dropdown'=>'Dropdown'] as $tv=>$tl): ?>
                <option value="<?=$tv?>" <?=$tp===$tv?'selected':''?>><?=$tl?></option>
              <?php endforeach; ?>
            </select>
            <input type="text" name="aq_ph[]" value="<?=htmlspecialchars($ph)?>" placeholder="Placeholder (optional)">
            <div style="display:flex;align-items:center;gap:7px">
              <label style="display:flex;align-items:center;gap:5px;font-size:.79rem;color:var(--ink2);cursor:pointer;margin:0">
                <input type="checkbox" name="aq_req[<?=$ix?>]" style="accent-color:var(--a)" <?=$req?'checked':''?>> Req
              </label>
              <button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.aq-row').remove()">&#10005;</button>
            </div>
            <input type="hidden" name="aq_key[]" value="<?=$key?>">
          </div>
          <?php endforeach; ?>
          <?php else: ?>
          <!-- Show saved custom fields -->
          <?php foreach($att_form_list as $ix=>$aq): ?>
          <div class="aq-row">
            <input type="text" name="aq_text[]" value="<?=htmlspecialchars($aq['question_text'])?>" placeholder="Field label">
            <select name="aq_type[]">
              <?php foreach(['text'=>'Text','number'=>'Number','email'=>'Email','phone'=>'Phone','dropdown'=>'Dropdown'] as $tv=>$tl): ?>
                <option value="<?=$tv?>" <?=$aq['question_type']===$tv?'selected':''?>><?=$tl?></option>
              <?php endforeach; ?>
            </select>
            <input type="text" name="aq_ph[]" value="<?=htmlspecialchars($aq['placeholder']??'')?>" placeholder="Placeholder (optional)">
            <div style="display:flex;align-items:center;gap:7px">
              <label style="display:flex;align-items:center;gap:5px;font-size:.79rem;color:var(--ink2);cursor:pointer;margin:0">
                <input type="checkbox" name="aq_req[<?=$ix?>]" style="accent-color:var(--a)" <?=$aq['is_required']?'checked':''?>> Req
              </label>
              <button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.aq-row').remove()">&#10005;</button>
            </div>
            <input type="hidden" name="aq_key[]" value="<?=htmlspecialchars($aq['field_key'])?>">
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <div style="margin-top:8px;margin-bottom:16px">
          <button type="button" class="btn btn-secondary btn-sm" onclick="addAQ()">+ Add Field</button>
          <button type="button" class="btn btn-ghost btn-sm" onclick="addPreset()" style="margin-left:6px">+ Add Preset Field</button>
        </div>

        <!-- Column headers -->
        <div style="display:grid;grid-template-columns:1fr 120px 1fr auto;gap:8px;padding:6px 11px;background:var(--bg2);border-radius:var(--r);margin-bottom:6px;font-size:.68rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em">
          <div>Field Label</div><div>Type</div><div>Placeholder</div><div style="text-align:center">Req/Del</div>
        </div>

        <div class="divider"></div>
        <div class="flex-between">
          <?php if($has_custom): ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="if(confirm('Reset to default 7-field form? This will load the defaults — you can edit before saving.')){resetToDefaults();}">&#128260; Reset to Defaults</button>
          <?php else: ?><div></div><?php endif; ?>
          <button type="submit" name="save_att_form" class="btn btn-primary">&#128190; Save Form</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; // tab ?>

</div><!-- /page-wrap -->

<!-- Add Walk-in Modal -->
<div class="modal-ov" id="wiM" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="modal-box">
    <h2 style="margin-bottom:4px">+ Add Walk-in</h2>
    <p style="font-size:.83rem;color:var(--ink3);margin-bottom:18px">Enter the participant's details. They'll appear in the Walk-ins list immediately.</p>
    <form method="post">
      <div class="two-col">
        <div class="form-group"><label>Full Name *</label><input type="text" name="wi_name" placeholder="Full name" required autofocus></div>
        <div class="form-group"><label>Reg. Number / USN</label><input type="text" name="wi_reg" placeholder="2MI22CS001"></div>
      </div>
      <div class="two-col">
        <div class="form-group"><label>Phone</label><input type="tel" name="wi_phone" placeholder="+91 XXXXX XXXXX"></div>
        <div class="form-group"><label>College ID / Learner ID</label><input type="text" name="wi_learner" placeholder="e.g. LRN001234 or College ID"></div>
      </div>
      <div class="form-group"><label>Branch</label>
        <select name="wi_branch"><option value="">— Select —</option>
        <?php foreach($BRANCHES as $b):?><option value="<?=$b?>"><?=$b?></option><?php endforeach;?></select></div>
      <div class="two-col">
        <div class="form-group"><label>College Email</label><input type="email" name="wi_cemail" placeholder="you@mit.edu"></div>
        <div class="form-group"><label>Personal Email</label><input type="email" name="wi_pemail" placeholder="you@gmail.com"></div>
      </div>
      <div class="flex-between mt16">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('wiM').classList.remove('open')">Cancel</button>
        <button type="submit" name="add_walkin_manual" class="btn btn-primary">Add Walk-in &rarr;</button>
      </div>
    </form>
  </div>
</div>

<!-- QR Full Modal -->
<div class="qr-ov" id="qrModal" onclick="if(event.target===this)this.classList.remove('open')">
  <div class="qr-box">
    <h2 style="margin-bottom:4px">&#128247; <?=htmlspecialchars($active_qr['session_name']??'Attendance QR')?></h2>
    <p style="font-size:.82rem;color:var(--ink3);margin-bottom:14px">Participants scan this once to mark themselves present.</p>
    <div style="background:#fff;border-radius:14px;padding:18px;display:inline-block;margin-bottom:14px"><img id="qrBigImg" src="qr_img.php?d=<?=urlencode($qr_url)?>&s=280"
         width="280" height="280" alt="QR Code"
         style="display:block;image-rendering:pixelated"
         onerror="this.style.display='none';document.getElementById('qrBig').style.display='block'">
<canvas id="qrBig" width="280" height="280" data-qr-url="<?=htmlspecialchars($qr_url)?>" style="display:none"></canvas></div>
    <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
      <button class="btn btn-primary" onclick="dlQR()">&#11015; Download PNG</button>
      <button class="btn btn-secondary" onclick="printQR()">&#128438; Print</button>
      <button class="btn btn-ghost" onclick="document.getElementById('qrModal').classList.remove('open')">Close</button>
    </div>
  </div>
</div>

<div style="height:70px"></div>
<script>
const QR_URL='<?=addslashes($qr_url)?>';
let rem=<?=$remaining?>;

// Draw all QR canvases that have data-qr-url attribute
function drawAllQRCodes(){
  if(!window.QRious) return;
  document.querySelectorAll('canvas[data-qr-url]').forEach(function(el){
    var url=el.getAttribute('data-qr-url');
    if(url&&!el.getAttribute('data-qr-drawn')){
      try{
        new QRious({element:el,value:url,size:parseInt(el.width)||200,level:'M',background:'#ffffff',foreground:'#000000'});
        el.setAttribute('data-qr-drawn','1');
      }catch(e){ console.warn('QR draw failed',e); }
    }
  });
}

function makeQR(canvas,url,size){
  if(!window.QRious||!url||!canvas) return;
  canvas.removeAttribute('data-qr-drawn');
  try{ new QRious({element:canvas,value:url,size:size||200,level:'M',background:'#ffffff',foreground:'#000000'}); }
  catch(e){ console.warn('makeQR failed',e); }
}

// Called when QRious CDN finishes loading
window._qrReady = function(){
  drawAllQRCodes();
};

// Retry loop: if CDN loads slowly, keep checking
(function retryQR(){
  if(window.QRious){ drawAllQRCodes(); }
  else { setTimeout(retryQR, 100); }
})();

document.addEventListener('DOMContentLoaded',()=>{
  drawAllQRCodes(); // Also try on DOM ready
  const cdEl=document.getElementById('cdEl');
  if(cdEl&&rem>0)(function tick(){
    if(rem<=0){cdEl.textContent='EXPIRED';cdEl.style.color='var(--red)';return;}
    cdEl.textContent=String(Math.floor(rem/60)).padStart(2,'0')+':'+String(rem%60).padStart(2,'0');
    if(rem<300) cdEl.style.color='var(--red)';
    rem--; setTimeout(tick,1000);
  })();
});

function openQR(){
  const modal=document.getElementById('qrModal');
  modal.classList.add('open');
  // Remove drawn flag so it redraws at correct size
  const big=document.getElementById('qrBig');
  if(big){big.removeAttribute('data-qr-drawn'); big.width=280; big.height=280;}
  setTimeout(()=>{drawAllQRCodes(); if(QR_URL) makeQR(big,QR_URL,280);},50);
}
function dlQR(){
  makeQR(document.getElementById('qrBig'),QR_URL,280);
  setTimeout(()=>{const a=document.createElement('a');a.download='attendance-qr.png';a.href=document.getElementById('qrBig').toDataURL();a.click();},100);
}
function printQR(){
  makeQR(document.getElementById('qrBig'),QR_URL,280);
  setTimeout(()=>{
    const w=window.open('');
    w.document.write('<html><body style="font-family:sans-serif;text-align:center;padding:40px"><h2><?=htmlspecialchars(addslashes($ev['title']))?></h2><p style="color:#666"><?=date('d M Y',strtotime($ev['event_date']))?> &bull; <?=htmlspecialchars(addslashes($ev['venue']??''))?></p><br><img src="'+document.getElementById('qrBig').toDataURL()+'" style="width:280px"><p style="font-size:13px;color:#444;margin-top:12px">Scan to mark attendance</p></body></html>');
    w.document.close();w.print();
  },100);
}
function cpUrlEl(el){
  const txt=el.textContent.trim().split('\n')[0].trim();
  navigator.clipboard.writeText(txt).then(()=>{
    const h=el.querySelector('div');if(h){const o=h.textContent;h.textContent='Copied!';h.style.color='var(--grn)';setTimeout(()=>{h.textContent=o;h.style.color=''},2000);}
  });
}

// ── Counters for real-time KPI update ────────────────────────
const _counts = { present: <?=$total_present?>, late: <?=$total_late?>, absent: <?=$total_absent?> };

function _updateCountEl(id, val){
  const el=document.getElementById(id); if(el) el.textContent=val;
}
function _updateKPIs(){
  _updateCountEl('sb_present',_counts.present);
  _updateCountEl('sb_late',_counts.late);
  _updateCountEl('sb_absent',_counts.absent);
  // Update filter button labels
  const fp=document.getElementById('fp'), fl=document.getElementById('fl'), fab=document.getElementById('fab');
  if(fp) fp.innerHTML='&#9989; Present ('+_counts.present+')';
  if(fl) fl.innerHTML='&#8987; Late ('+_counts.late+')';
  if(fab) fab.innerHTML='&#10060; Absent ('+_counts.absent+')';
}

// Mark attendance (AJAX — no page reload)
function mark(uid, status){
  const row=document.getElementById('row_'+uid);
  const oldStatus = row ? row.dataset.status : null;

  // Optimistic UI — update row
  if(row){ row.dataset.status=status; }

  // Update mark buttons
  ['p','l','a'].forEach(x=>{ const b=document.getElementById('b'+x+'_'+uid); if(b) b.className='mb'; });
  const map={present:'p',late:'l',absent:'a'};
  const ab=document.getElementById('b'+map[status]+'_'+uid);
  if(ab) ab.className='mb x'+map[status];

  // Update KPI counts if status actually changed
  if(oldStatus && oldStatus !== status){
    if(_counts[oldStatus]!==undefined) _counts[oldStatus] = Math.max(0, _counts[oldStatus]-1);
    if(_counts[status]!==undefined) _counts[status]++;
    _updateKPIs();
  }

  fetch('attendance.php?event_id=<?=$eid?>',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest'},
    body:'mark_manual=1&mark_uid='+uid+'&status='+status
  }).then(r=>r.json()).catch(e=>console.error(e));
}

// Filter
function filt(f){
  document.querySelectorAll('.att-row').forEach(r=>{
    const v=(f==='all'||r.dataset.status===f);
    r.style.display=v?'flex':'none';
  });
  ['fa','fp','fl','fab'].forEach(id=>{const b=document.getElementById(id);if(b)b.className='btn btn-ghost btn-sm';});
  const m={all:'fa',present:'fp',late:'fl',absent:'fab'};
  const ab=document.getElementById(m[f]);if(ab)ab.className='btn btn-primary btn-sm';
}

// Search
function doSearch(q){
  const t=q.toLowerCase().trim();
  document.querySelectorAll('.att-row').forEach(r=>{
    r.style.display=(!t||(r.dataset.search||'').includes(t))?'flex':'none';
  });
}

// Custom form builder
let aqI=<?=count($att_form_list)?>;
function _makeRow(label='',key='',type='text',ph='',req=true){
  const d=document.createElement('div');d.className='aq-row';
  const types=['text','number','email','phone','dropdown'];
  const opts=types.map(t=>`<option value="${t}"${t===type?' selected':''}>${t.charAt(0).toUpperCase()+t.slice(1)}</option>`).join('');
  d.innerHTML=`<input type="text" name="aq_text[]" value="${label}" placeholder="Field label">
    <select name="aq_type[]">${opts}</select>
    <input type="text" name="aq_ph[]" value="${ph}" placeholder="Placeholder (optional)">
    <div style="display:flex;align-items:center;gap:7px">
      <label style="display:flex;align-items:center;gap:5px;font-size:.79rem;color:var(--ink2);cursor:pointer;margin:0">
        <input type="checkbox" name="aq_req[${aqI}]" ${req?'checked':''} style="accent-color:var(--a)"> Req
      </label>
      <button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.aq-row').remove()">&#10005;</button>
    </div>
    <input type="hidden" name="aq_key[]" value="${key||'extra_'+aqI}">`;
  document.getElementById('aqList').appendChild(d);aqI++;
}
function addAQ(){ _makeRow(); }
function addPreset(){
  const presets=[
    ['Full Name','full_name','text','Your full name',true],
    ['Reg. Number / USN','reg_number','text','2MI22CS001',false],
    ['Branch','branch','dropdown','',false],
    ['Phone','phone','phone','+91 XXXXX XXXXX',true],
    ['College Email','college_email','email','you@learner.manipal.edu',true],
    ['Personal Email','personal_email','email','you@gmail.com',false],
    ['College ID / Learner ID','learner_id','text','LRN001234',false],
  ];
  const sel=prompt('Enter the number of the preset field to add:\n'+presets.map((p,i)=>`${i+1}. ${p[0]}`).join('\n'));
  const idx=parseInt(sel)-1;
  if(idx>=0&&idx<presets.length){
    const[lbl,key,tp,ph,req]=presets[idx];
    _makeRow(lbl,key,tp,ph,req);
  }
}
function resetToDefaults(){
  const defaults=[
    ['Full Name','full_name','text','Your full name',true],
    ['Reg. Number / USN','reg_number','text','2MI22CS001',false],
    ['Branch','branch','dropdown','',false],
    ['Phone','phone','phone','+91 XXXXX XXXXX',true],
    ['College Email','college_email','email','you@learner.manipal.edu',true],
    ['Personal Email','personal_email','email','you@gmail.com',false],
    ['College ID / Learner ID','learner_id','text','LRN001234',false],
  ];
  document.getElementById('aqList').innerHTML='';
  aqI=0;
  defaults.forEach(([lbl,key,tp,ph,req])=>_makeRow(lbl,key,tp,ph,req));
}
</script>
</body></html>