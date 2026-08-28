<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]); $role=$_SESSION["role"]??'participant';
$eid=i($_GET["id"]??0);
$is_new=isset($_GET["new"]);

$ev=$conn->query("SELECT e.*,u.name AS creator_name FROM events e JOIN users u ON u.user_id=e.created_by WHERE e.event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:events.php");exit();}
$is_org=is_organizer($conn,$eid,$uid);
$color=$ev['banner_color']??'#6366f1';

// Registration
$my_reg=$conn->query("SELECT * FROM responses WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
$reg_cnt=(int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE event_id=$eid")->fetch_assoc()['c'];
$is_eligible=db_fn($conn,"fn_user_eligible($eid,$uid)");
$reg_open=db_fn($conn,"fn_registration_open($eid)");

// Handle registration
$msg=''; $err='';
if($_SERVER["REQUEST_METHOD"]==="POST"&&isset($_POST["register"])&&!$my_reg&&$reg_open&&$is_eligible){
    // Check trigger (over-registration) in MySQL
    $result=$conn->query("INSERT INTO responses(event_id,user_id) VALUES($eid,$uid)");
    if($result){ $my_reg=$conn->query("SELECT * FROM responses WHERE event_id=$eid AND user_id=$uid")->fetch_assoc(); $msg="Registered successfully!"; }
    else { $err="Registration failed: ".($conn->error); }
}
// Handle unregister
if($_SERVER["REQUEST_METHOD"]==="POST"&&isset($_POST["unregister"])&&$my_reg&&$ev['registration_open']){
    $conn->query("DELETE FROM response_answers WHERE response_id={$my_reg['response_id']}");
    $conn->query("DELETE FROM responses WHERE response_id={$my_reg['response_id']}");
    $my_reg=null; $msg="Unregistered.";
}

// Load eligibility rules
$elig_rules=$conn->query("SELECT * FROM event_eligibility WHERE event_id=$eid");

// Attendance sessions
$att_sessions=$conn->query("SELECT ats.*,COUNT(ar.record_id) AS marked,SUM(ar.status='present') AS present FROM attendance_sessions ats LEFT JOIN attendance_records ar ON ar.session_id=ats.session_id WHERE ats.event_id=$eid GROUP BY ats.session_id ORDER BY ats.created_at DESC");

// Recent registrations (organizer)
$registrations=null;
if($is_org) $registrations=$conn->query("SELECT r.*,u.name,u.email,u.reg_number,u.branch,u.school,u.admin_title,u.role_type FROM responses r JOIN users u ON u.user_id=r.user_id WHERE r.event_id=$eid ORDER BY r.submitted_at DESC");

$avg_rating=db_fn($conn,"fn_avg_feedback($eid)");
// Reminder
$my_reminder=$conn->query("SELECT reminder_id,remind_at FROM event_reminders WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
if(isset($_POST['set_reminder'])){
    $rtime=esc($conn,$_POST['remind_at']??date('Y-m-d H:i:s',strtotime($ev['event_date'].' '.$ev['start_time'])));
    $conn->query("INSERT INTO event_reminders(event_id,user_id,remind_at) VALUES($eid,$uid,'$rtime') ON DUPLICATE KEY UPDATE remind_at='$rtime'");
    $my_reminder=$conn->query("SELECT reminder_id,remind_at FROM event_reminders WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
    $msg='Reminder set!';
}
if(isset($_POST['remove_reminder'])){
    $conn->query("DELETE FROM event_reminders WHERE event_id=$eid AND user_id=$uid");
    $my_reminder=null; $msg='Reminder removed.';
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($ev['title'])?> — Eventra</title>
<link rel="stylesheet" href="style.css">
</head><body>
<?php include "navbar.php";?>

<?php if($is_new):?>
<div class="alert al-s" style="margin:0;border-radius:0;border-left:none;border-right:none;border-top:none;justify-content:center">
  &#10003; Event created! Now set eligibility rules, build your form, and start accepting registrations.
</div>
<?php endif;?>

<div style="height:4px;background:<?=htmlspecialchars($color)?>;box-shadow:0 0 16px <?=htmlspecialchars($color)?>55;z-index:1;position:relative"></div>

<div class="page-hdr"><div class="page-hdr-inner">
  <div>
    <div class="page-eyebrow" style="color:<?=htmlspecialchars($color)?>"><?=ucfirst($ev['event_type'])?></div>
    <h1><?=htmlspecialchars($ev['title'])?></h1>
    <div class="flex-center gap8 mt8 flex-wrap">
      <span class="badge b-n">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?></span>
      <span class="badge b-n">&#128336; <?=date('h:i A',strtotime($ev['start_time']))?><?=$ev['end_time']?' &ndash; '.date('h:i A',strtotime($ev['end_time'])):''?></span>
      <span class="badge b-n">&#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></span>
      <?php if($ev['status']==='completed'):?><span class="badge b-n">Completed</span>
      <?php elseif($ev['status']==='ongoing'):?><span class="badge b-g"><span class="dot-live"></span> Ongoing</span>
      <?php elseif($ev['status']==='published'):?><span class="badge b-a"><span class="dot-live"></span> Open</span>
      <?php elseif($ev['status']==='draft'):?><span class="badge b-y">Draft</span><?php endif;?>
      <?php if($avg_rating>0):?><span class="badge b-y">&#9733; <?=number_format($avg_rating,1)?> avg rating</span><?php endif;?>
    </div>
  </div>
  <div class="flex-center gap8 flex-wrap">
    <?php if($is_org):?>
      <a href="form_builder.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#9998; Form</a>
      <a href="set_eligibility.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128101; Eligibility</a>
      <a href="attendance.php?event_id=<?=$eid?>" class="btn btn-primary btn-sm">&#9745; Attendance</a>
      <a href="results.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128202; Results</a>
      <?php if($ev['status']!=='completed'&&$ev['status']!=='cancelled'):?>
        <a href="close_event.php?event_id=<?=$eid?>" class="btn btn-danger btn-sm">&#9209; Close</a>
      <?php endif;?>
      <?php if(i($ev['created_by']??0)===$uid):?>
        <a href="delete_event.php?event_id=<?=$eid?>" class="btn btn-danger btn-sm" onclick="return confirm('DELETE this event permanently? All data will be lost. Cannot be undone.')">&#128465; Delete</a>
      <?php endif;?>
    <?php endif;?>
  </div>
</div></div>

<div class="page-wrap">
<?php if($msg):?><div class="alert al-s">&#10003; <?=htmlspecialchars($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert al-d">&#9888; <?=htmlspecialchars($err)?></div><?php endif;?>

<div style="display:grid;grid-template-columns:1fr 340px;gap:22px;align-items:start">
<div>
  <!-- Description -->
  <?php if($ev['description']):?>
  <div class="card fu mb16">
    <div class="card-header"><h3>About this Event</h3></div>
    <div class="card-body"><p><?=nl2br(htmlspecialchars($ev['description']))?></p></div>
  </div>
  <?php endif;?>

  <!-- ORGANIZER: Stats + Registrations -->
  <?php if($is_org&&$registrations):?>
  <div class="card fu mb16">
    <div class="card-header">
      <h3>Registrations (<?=$reg_cnt?>)</h3>
      <div class="flex-center gap6">
        <a href="export_attendance.php?event_id=<?=$eid?>&type=registrations" class="btn btn-secondary btn-sm">&#128229; Export</a>
      </div>
    </div>
    <div class="tw"><table>
      <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Details</th><th>Registered</th></tr></thead>
      <tbody><?php $rn=0; while($r=$registrations->fetch_assoc()): $rn++;?>
        <tr>
          <td><?=$rn?></td>
          <td style="font-weight:600;color:var(--ink)"><?=htmlspecialchars($r['name'])?></td>
          <td class="text-xs"><?=htmlspecialchars($r['email'])?></td>
          <td><span class="badge b-n"><?=ucfirst($r['role_type']??'—')?></span></td>
          <td class="text-xs text-muted"><?=htmlspecialchars($r['reg_number']??$r['branch']??$r['school']??'')?></td>
          <td class="text-xs text-muted"><?=date('d M Y',strtotime($r['submitted_at']))?></td>
        </tr>
      <?php endwhile;?></tbody>
    </table></div>
  </div>

  <!-- Attendance sessions -->
  <?php
  $att_sessions->data_seek(0);
  if($att_sessions->num_rows>0):?>
  <div class="card fu mb16">
    <div class="card-header"><h3>Attendance Sessions</h3>
      <a href="attendance.php?event_id=<?=$eid?>" class="btn btn-primary btn-sm">Manage &rarr;</a></div>
    <div class="tw"><table>
      <thead><tr><th>Session</th><th>Type</th><th>Status</th><th>Present</th><th>Created</th><th></th></tr></thead>
      <tbody><?php $att_sessions->data_seek(0); while($s=$att_sessions->fetch_assoc()):?>
        <tr>
          <td style="font-weight:600;color:var(--ink)"><?=htmlspecialchars($s['session_name'])?></td>
          <td><?=$s['allow_walkin']?'<span class="badge b-t">Walk-in</span>':'<span class="badge b-a">Pre-reg</span>'?></td>
          <td><?=$s['is_active']?'<span class="badge b-g"><span class="dot-live"></span> Active</span>':'<span class="badge b-n">Closed</span>'?></td>
          <td style="font-weight:700;color:var(--grn)"><?=$s['present']?></td>
          <td class="text-xs text-muted"><?=date('d M Y, h:i A',strtotime($s['created_at']))?></td>
          <td><a href="export_attendance.php?session_id=<?=$s['session_id']?>&event_id=<?=$eid?>" class="btn btn-ghost btn-sm">&#128229;</a></td>
        </tr>
      <?php endwhile;?></tbody>
    </table></div>
  </div>
  <?php endif;?>
  <?php endif;?>

  <?php
  // Show close reminder if organizer and event seems to be over
  $ev_end_ts = ($ev['end_time'] && $ev['event_date'])
    ? strtotime($ev['event_date'].' '.$ev['end_time']) : null;
  if($is_org && in_array($ev['status'],['published','ongoing']) &&
     $ev_end_ts && $ev_end_ts < time()):?>
<div class="alert al-w" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
  <span>&#9200; <strong>Event time has passed.</strong> Close the event to mark it completed and open feedback.</span>
  <a href="close_event.php?event_id=<?=$eid?>" class="btn btn-primary btn-sm" style="flex-shrink:0">Close Event &rarr;</a>
</div>
<?php endif;?>
<!-- PARTICIPANT: Feedback prompt (only if marked present + 24h window open) -->
  <?php
  $fb_open = $ev['feedback_open'] && (!$ev['feedback_closes_at'] || strtotime($ev['feedback_closes_at']) > time());
  if(!$is_org && $fb_open):
    // Check if this user was marked present
    $was_present_here = false;
    $ms2 = $conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
    if($ms2){
        $ar2 = $conn->query("SELECT status FROM attendance_records WHERE session_id={$ms2['session_id']} AND user_id=$uid LIMIT 1")->fetch_assoc();
        if($ar2 && $ar2['status']==='present') $was_present_here = true;
    }
    if(!$was_present_here){
        $qra = $conn->query("SELECT ar.status FROM attendance_records ar JOIN attendance_sessions ats ON ats.session_id=ar.session_id WHERE ats.event_id=$eid AND ar.user_id=$uid AND ar.status='present' LIMIT 1")->fetch_assoc();
        if($qra) $was_present_here = true;
    }
    if($was_present_here):
      $fb_done=$conn->query("SELECT fb_response_id FROM feedback_responses WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
      if(!$fb_done):?>
  <div class="alert al-w">&#9733; <strong>Feedback open!</strong> Share your experience. <a href="feedback.php?event_id=<?=$eid?>" style="color:var(--amb);font-weight:700">Give Feedback &rarr;</a>
    <?php if($ev['feedback_closes_at']): ?><span style="font-size:.8rem;opacity:.7"> — closes <?=date('d M, h:i A',strtotime($ev['feedback_closes_at']))?></span><?php endif;?>
  </div>
  <?php endif; endif; endif;?>
</div>

<!-- Sidebar -->
<div>
  <!-- Registration card -->
  <div class="card fu mb16">
    <div style="height:4px;background:<?=htmlspecialchars($color)?>;border-radius:var(--rlg) var(--rlg) 0 0"></div>
    <div class="card-body">
      <div class="kpi-grid" style="grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px">
        <div class="kpi" style="--kg:rgba(99,102,241,.1);padding:14px"><div class="kpi-n" style="font-size:1.6rem"><?=$reg_cnt?></div><div class="kpi-l">Registered</div></div>
        <div class="kpi" style="--kg:rgba(245,158,11,.1);padding:14px"><div class="kpi-n" style="font-size:1.6rem"><?=$ev['max_registrations']??'&#8734;'?></div><div class="kpi-l">Capacity</div></div>
      </div>
      <?php if($ev['max_registrations']):?>
        <div class="prog-bar mb16"><div class="prog-fill" style="width:<?=min(100,round($reg_cnt/$ev['max_registrations']*100))?>%"></div></div>
      <?php endif;?>

      <?php if(!$is_org):?>
        <?php if($my_reg):?>
          <div class="alert al-s" style="margin-bottom:12px">&#10003; You are registered</div>
          <?php if($ev['registration_open']&&$ev['status']!=='completed'):?>
            <form method="post"><button name="unregister" class="btn btn-danger btn-full btn-sm">Cancel Registration</button></form>
          <?php endif;?>
          <!-- QR attendance button -->

          <?php
          // Feedback button in sidebar — only if present + feedback open + not submitted
          $fb_open_sb = $ev['feedback_open'] && (!$ev['feedback_closes_at']||strtotime($ev['feedback_closes_at'])>time());
          if($fb_open_sb && !$is_org):
            $ms3=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
            $sb_present=false;
            if($ms3){
              $sb_ar=$conn->query("SELECT status FROM attendance_records WHERE session_id={$ms3['session_id']} AND user_id=$uid LIMIT 1")->fetch_assoc();
              if($sb_ar&&$sb_ar['status']==='present') $sb_present=true;
            }
            if(!$sb_present){
              $sb_qr=$conn->query("SELECT ar.status FROM attendance_records ar JOIN attendance_sessions ats ON ats.session_id=ar.session_id WHERE ats.event_id=$eid AND ar.user_id=$uid AND ar.status='present' LIMIT 1")->fetch_assoc();
              if($sb_qr) $sb_present=true;
            }
            if($sb_present):
              $sb_fb=$conn->query("SELECT fb_response_id FROM feedback_responses WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
              if(!$sb_fb):?>
          <a href="feedback.php?event_id=<?=$eid?>" class="btn btn-amber btn-full mt8">&#9733; Give Feedback &rarr;</a>
          <?php elseif($sb_fb):?>
          <div class="alert al-s" style="margin-top:8px;padding:8px 12px;font-size:.82rem">&#10003; Feedback submitted</div>
          <?php endif; endif; endif;?>
        <?php elseif($reg_open&&$is_eligible&&$ev['requires_registration']):?>
          <form method="post" id="regForm">
            <button name="register" class="btn btn-primary btn-full btn-lg">Register Now &rarr;</button>
          </form>
        <?php
        // Deadline for registration
        $_ev_start = strtotime($ev['event_date'].' '.$ev['start_time']);
        $_reg_dl   = $ev['registration_deadline'] ? strtotime($ev['registration_deadline']) : ($_ev_start - 600);
        $_reg_left = $_reg_dl - time();
        if($reg_open && $_reg_left > 0 && $_reg_left < 86400): ?>
        <div style="display:flex;align-items:center;gap:7px;padding:7px 11px;border-radius:var(--r);background:var(--ambbg);border:1px solid rgba(245,158,11,.2);font-size:.8rem;font-weight:700;color:var(--amb);margin-top:8px">
          &#9200; Registration closes in <span id="regTimer">--</span>
        </div>
        <?php elseif($reg_open && $_reg_dl > time()): ?>
        <div style="font-size:.78rem;color:var(--ink3);margin-top:8px">
          &#128197; Registration deadline: <?=date('d M Y, h:i A',$_reg_dl)?>
        </div>
        <?php endif;?>
        <?php elseif(!$reg_open):?>
          <div class="alert al-w">Registration is closed</div>
        <?php elseif(!$is_eligible):?>
          <div class="alert al-d">You are not eligible for this event</div>
        <?php endif;?>
      <?php endif;?>

      <!-- Event details -->
      <div class="divider"></div>
      <div style="font-size:.82rem;color:var(--ink2);display:flex;flex-direction:column;gap:8px">
        <div><span style="color:var(--ink3)">Organiser:</span> <?=htmlspecialchars($ev['creator_name'])?></div>
        <div><span style="color:var(--ink3)">Mode:</span> <?=ucfirst($ev['attendance_mode'])?> attendance</div>
        <?php if($ev['allow_walkin']):?><div><span class="badge b-t">Walk-in Allowed</span></div><?php endif;?>
        <?php if($ev['feedback_enabled']):?><div><span class="badge b-y">Feedback Enabled</span></div><?php endif;?>
      </div>
    </div>
  </div>

  <!-- Eligibility -->
  <?php if($elig_rules->num_rows>0):?>
  <div class="card fu fu1 mb16">
    <div class="card-header"><h3>Eligibility</h3></div>
    <div class="card-body" style="font-size:.83rem;color:var(--ink2)">
      <p style="margin-bottom:10px;font-size:.8rem;color:var(--ink3)">Match any one rule below:</p>
      <?php $rn=0; while($r=$elig_rules->fetch_assoc()): $rn++;?>
      <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:10px 12px;margin-bottom:7px">
        <div style="font-size:.7rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:4px">Rule <?=$rn?></div>
        <?php foreach(['role_type'=>'Role','branch'=>'Branch','year_of_study'=>'Year','section'=>'Section','school'=>'School','designation'=>'Designation','admin_title'=>'Title'] as $k=>$l):
          if($r[$k]!==null): ?><div><?=$l?>: <strong style="color:var(--ink)"><?=htmlspecialchars($r[$k])?></strong></div><?php endif;?>
        <?php endforeach;?>
      </div>
      <?php endwhile;?>
    </div>
  </div>
  <?php endif;?>

  <!-- Reminder for walk-in events (participant) -->
  <?php if(!$is_org&&!$ev['requires_registration']):?>
  <div class="card fu fu2 mb16">
    <div class="card-header"><h3>&#128276; Reminder</h3></div>
    <div class="card-body">
      <?php if($my_reminder):?>
        <div class="alert al-s" style="margin-bottom:10px">&#10003; Reminder set for <?=date('d M Y, h:i A',strtotime($my_reminder['remind_at']))?></div>
        <form method="post"><button name="remove_reminder" class="btn btn-danger btn-sm btn-full">Remove Reminder</button></form>
      <?php else:?>
        <p style="font-size:.83rem;color:var(--ink3);margin-bottom:12px">Set a reminder so this event stays in your My Events tab.</p>
        <form method="post">
          <div class="form-group"><label>Remind me at</label>
            <input type="datetime-local" name="remind_at" value="<?=date('Y-m-d\\TH:i',strtotime($ev['event_date'].' '.$ev['start_time']))?>"></div>
          <button name="set_reminder" class="btn btn-primary btn-full btn-sm">Set Reminder</button>
        </form>
      <?php endif;?>
    </div>
  </div>
  <?php endif;?>
  <!-- Reminder for walk-in only events (participant) -->
  <?php if(!$is_org && !$ev['requires_registration'] && $role==='participant'): ?>
  <div class="card fu fu2 mb16">
    <div class="card-header"><h3>&#128276; Set Reminder</h3></div>
    <div class="card-body">
      <?php if($my_reminder): ?>
        <div class="alert al-s" style="margin-bottom:10px">&#10003; Reminder: <?=date('d M Y, h:i A',strtotime($my_reminder['remind_at']))?></div>
        <form method="post"><button name="remove_reminder" class="btn btn-danger btn-sm btn-full">Remove Reminder</button></form>
      <?php else: ?>
        <p style="font-size:.83rem;color:var(--ink3);margin-bottom:12px">This event shows in your My Events when you set a reminder.</p>
        <form method="post">
          <div class="form-group"><label>Remind me at</label>
            <input type="datetime-local" name="remind_at"
              value="<?=date('Y-m-d\TH:i',strtotime($ev['event_date'].' '.$ev['start_time']))?>">
          </div>
          <button name="set_reminder" class="btn btn-primary btn-full btn-sm">Set Reminder</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
  <!-- Walk-in QR for organizer -->
  <?php if($is_org&&$ev['allow_walkin']):?>
  <div class="card fu fu2">
    <div class="card-header"><h3>Walk-in QR</h3></div>
    <div class="card-body" style="text-align:center">
      <p style="font-size:.82rem;color:var(--ink3);margin-bottom:14px">Start a session for walk-in attendance collection</p>
      <a href="attendance.php?event_id=<?=$eid?>#walkin" class="btn btn-primary btn-full btn-sm">Start Walk-in Session</a>
    </div>
  </div>
  <?php endif;?>
</div>
</div>
</div>
<div style="height:60px"></div>
<script>
// ── Registration deadline countdown ──────────────────────────
(function(){
  const el = document.getElementById('regTimer');
  if(!el) return;
  let rem = <?=isset($_reg_left)?max(0,(int)$_reg_left):0?>;
  function tick(){
    if(rem<=0){el.textContent='Closed';el.style.color='var(--red)';return;}
    const h=Math.floor(rem/3600),m=Math.floor((rem%3600)/60),s=rem%60;
    el.textContent=(h?h+'h ':'')+m+'m '+String(s).padStart(2,'0')+'s';
    rem--;setTimeout(tick,1000);
  }
  tick();
})();
</script>

<script>
// ── Registration deadline countdown ──────────────────────────
<?php if(isset($_reg_left) && $_reg_left > 0 && $_reg_left < 86400): ?>
(function(){
  var rem = <?=(int)$_reg_left?>;
  var el  = document.getElementById('regTimer');
  if(!el) return;
  function tick(){
    if(rem <= 0){ el.textContent='Closed'; el.closest('div').style.background='var(--redbg)'; return; }
    var h=Math.floor(rem/3600), m=Math.floor((rem%3600)/60), s=rem%60;
    el.textContent = (h ? h+'h ' : '') + m+'m ' + String(s).padStart(2,'0')+'s';
    rem--; setTimeout(tick, 1000);
  }
  tick();
})();
<?php endif;?>
</script>
</body></html>