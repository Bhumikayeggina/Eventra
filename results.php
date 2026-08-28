<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:dashboard.php");exit();}
$is_org=is_organizer($conn,$eid,$uid);
$color=$ev['banner_color']??'#6366f1';
$proto2=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on')?'https':'http';
$furl=$proto2.'://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['PHP_SELF']),'/').'/'.'scan_form.php?event_id='.$eid;

// Delete a registration response (organizer only)
if($is_org&&isset($_GET["del_resp"])){
    $rid=i($_GET["del_resp"]);
    $conn->query("DELETE FROM response_answers WHERE response_id=$rid");
    $conn->query("DELETE FROM responses WHERE response_id=$rid AND event_id=$eid");
    header("Location:results.php?event_id=$eid"); exit();
}

// Toggle summary visibility
if($is_org&&isset($_GET["tog"])){
    $sid=i($_GET["tog"]);
    $field=in_array($_GET["f"]??'',['is_public','show_after_deadline'])?$_GET["f"]:'is_public';
    $conn->query("UPDATE event_summaries SET $field=1-$field WHERE summary_id=$sid AND event_id=$eid");
    header("Location:results.php?event_id=$eid"); exit();
}

// Auto-create summaries for questions
$fr=$conn->query("SELECT form_id FROM forms WHERE event_id=$eid")->fetch_assoc();
$fid=$fr?i($fr['form_id']):0;
if($is_org&&$fid){
    $qs=$conn->query("SELECT question_id,question_type FROM form_questions WHERE form_id=$fid AND question_type!='section_break'");
    while($q=$qs->fetch_assoc()){
        $qid=i($q['question_id']);
        $st=$q['question_type']==='rating'?'average':(in_array($q['question_type'],['mcq','checkbox','dropdown'])?'distribution':'count');
        if(!$conn->query("SELECT summary_id FROM event_summaries WHERE event_id=$eid AND question_id=$qid")->num_rows)
            $conn->query("INSERT INTO event_summaries(event_id,question_id,summary_type) VALUES($eid,$qid,'$st')");
    }
    if(!$conn->query("SELECT summary_id FROM event_summaries WHERE event_id=$eid AND question_id IS NULL")->num_rows)
        $conn->query("INSERT INTO event_summaries(event_id,question_id,summary_type,is_public) VALUES($eid,NULL,'count',1)");
}

// ── KPIs via SQL functions/queries ────────────────────────────
$total_reg   = (int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE event_id=$eid")->fetch_assoc()['c'];
$total_att   = (int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records ar JOIN attendance_sessions ats ON ats.session_id=ar.session_id WHERE ats.event_id=$eid AND ar.status='present'")->fetch_assoc()['c'];
$total_walkin= (int)$conn->query("SELECT COUNT(*) AS c FROM walk_in_attendance WHERE event_id=$eid")->fetch_assoc()['c'];
$avg_fb      = db_fn($conn,"fn_avg_feedback($eid)");
$total_fb    = (int)$conn->query("SELECT COUNT(*) AS c FROM feedback_responses WHERE event_id=$eid")->fetch_assoc()['c'];

// Eligible user count (using stored function in a subquery)
$elig_count  = (int)$conn->query("SELECT COUNT(*) AS c FROM users u WHERE fn_user_eligible($eid,u.user_id)=1")->fetch_assoc()['c'];

// ── Registration question stats ───────────────────────────────
$qstats=[];
$overall_sum=$conn->query("SELECT * FROM event_summaries WHERE event_id=$eid AND question_id IS NULL")->fetch_assoc();
$show_overall=$is_org||($overall_sum&&$overall_sum['is_public']);
$TLABELS=['text'=>'Short text','paragraph'=>'Paragraph','mcq'=>'MCQ','checkbox'=>'Checkboxes',
          'rating'=>'Rating','dropdown'=>'Dropdown','date'=>'Date','time'=>'Time',
          'number'=>'Number','email'=>'Email','phone'=>'Phone'];

if($fid){
    $qs=$conn->query("SELECT fq.*,es.summary_id,es.is_public,es.show_after_deadline,es.summary_type
        FROM form_questions fq
        LEFT JOIN event_summaries es ON es.question_id=fq.question_id AND es.event_id=$eid
        WHERE fq.form_id=$fid AND fq.question_type!='section_break'
        ORDER BY fq.sort_order,fq.question_id");
    while($q=$qs->fetch_assoc()){
        $qid=i($q['question_id']);
        $can=$is_org||($q['is_public']&&(!$q['show_after_deadline']||$ev['status']==='completed'));
        $q['can']=$can;
        if($can){
            if($q['question_type']==='rating'){
                $r=$conn->query("SELECT AVG(CAST(answer_text AS DECIMAL(3,1))) AS av,COUNT(*) AS cnt FROM response_answers ra JOIN responses r ON r.response_id=ra.response_id WHERE ra.question_id=$qid AND r.event_id=$eid")->fetch_assoc();
                $q['avg']=round((float)$r['av'],2); $q['cnt']=(int)$r['cnt'];
            } elseif(in_array($q['question_type'],['mcq','checkbox','dropdown'])){
                $r=$conn->query("SELECT answer_text,COUNT(*) AS cnt FROM response_answers ra JOIN responses r ON r.response_id=ra.response_id WHERE ra.question_id=$qid AND r.event_id=$eid GROUP BY answer_text ORDER BY cnt DESC");
                $dist=[];
                while($d=$r->fetch_assoc()){
                    if($q['question_type']==='checkbox'){ foreach(explode(',',$d['answer_text']) as $v){$v=trim($v);if($v)$dist[$v]=($dist[$v]??0)+$d['cnt'];} }
                    else { $dist[$d['answer_text']]=(int)$d['cnt']; }
                }
                arsort($dist); $q['dist']=$dist;
            } else {
                $r=$conn->query("SELECT ra.answer_text,IFNULL(u.name,r.guest_name) AS rname FROM response_answers ra JOIN responses r ON r.response_id=ra.response_id LEFT JOIN users u ON u.user_id=r.user_id WHERE ra.question_id=$qid AND r.event_id=$eid ORDER BY r.submitted_at DESC LIMIT 30");
                $texts=[]; while($t=$r->fetch_assoc()) $texts[]=$t; $q['texts']=$texts;
            }
        }
        $qstats[]=$q;
    }
}

// ── Feedback question stats ───────────────────────────────────
$fb_stats=[];
if($is_org&&$total_fb>0){
    $fqs=$conn->query("SELECT * FROM feedback_questions WHERE event_id=$eid ORDER BY sort_order");
    while($fq=$fqs->fetch_assoc()){
        $fqid=i($fq['fq_id']);
        if($fq['question_type']==='rating'){
            $r=$conn->query("SELECT AVG(CAST(answer_text AS DECIMAL(3,1))) AS av,COUNT(*) AS cnt FROM feedback_answers WHERE fq_id=$fqid")->fetch_assoc();
            $fq['avg']=round((float)$r['av'],2); $fq['cnt']=(int)$r['cnt'];
        } elseif($fq['question_type']==='mcq'){
            $r=$conn->query("SELECT answer_text,COUNT(*) AS cnt FROM feedback_answers WHERE fq_id=$fqid GROUP BY answer_text ORDER BY cnt DESC");
            $dist=[]; while($d=$r->fetch_assoc()) $dist[$d['answer_text']]=(int)$d['cnt'];
            arsort($dist); $fq['dist']=$dist;
        } else {
            $r=$conn->query("SELECT answer_text FROM feedback_answers WHERE fq_id=$fqid AND answer_text!='' ORDER BY fb_response_id DESC LIMIT 20");
            $texts=[]; while($t=$r->fetch_assoc()) $texts[]=$t['answer_text']; $fq['texts']=$texts;
        }
        $fb_stats[]=$fq;
    }
}

// ── Respondents ───────────────────────────────────────────────
$respondents=[];
if($is_org){
    $r=$conn->query("SELECT r.response_id,IFNULL(u.name,r.guest_name) AS name,IFNULL(u.email,r.guest_email) AS email,
        u.role_type,u.branch,u.school,u.admin_title,u.year_of_study,u.section,u.reg_number,
        r.submitted_at
        FROM responses r LEFT JOIN users u ON u.user_id=r.user_id
        WHERE r.event_id=$eid ORDER BY r.submitted_at DESC");
    while($row=$r->fetch_assoc()) $respondents[]=$row;
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Results — <?=htmlspecialchars($ev['title'])?></title>
<link rel="stylesheet" href="style.css">
<style>
.qr-ov{display:none;position:fixed;inset:0;z-index:998;background:rgba(0,0,0,.8);backdrop-filter:blur(6px);align-items:center;justify-content:center}
.qr-ov.open{display:flex}
.qr-box{background:var(--sf);border:1px solid var(--b2);border-radius:var(--rxl);padding:36px;max-width:420px;width:90%;text-align:center;box-shadow:var(--shlg);animation:fu .25s ease}
.del-btn{background:none;border:none;color:var(--ink4);cursor:pointer;padding:3px 6px;border-radius:5px;font-size:.8rem;transition:all .13s}
.del-btn:hover{background:var(--redbg);color:var(--red)}
</style>
</head><body>
<?php include "navbar.php";?>

<!-- QR Modal -->
<div class="qr-ov" id="qrM" onclick="if(event.target===this)document.getElementById('qrM').classList.remove('open')">
  <div class="qr-box">
    <h2 style="margin-bottom:4px">&#128247; Form QR Code</h2>
    <p style="font-size:.83rem;color:var(--ink3);margin-bottom:16px">Scan to open the registration form</p>
    <div style="background:#fff;border-radius:12px;padding:18px;display:inline-block;margin-bottom:14px">
      <canvas id="qrC" width="200" height="200"></canvas>
    </div>
    <div style="background:var(--bg2);border:1px solid var(--b2);border-radius:var(--r);padding:9px 12px;font-size:.7rem;color:var(--ink3);word-break:break-all;text-align:left;margin-bottom:14px;font-family:monospace"><?php
      $proto=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on')?'https':'http';
      $furl=$proto.'://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['PHP_SELF']),'/').'/'.'scan_form.php?event_id='.$eid;
      echo htmlspecialchars($furl);
    ?></div>
    <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
      <button class="btn btn-primary" onclick="dlQR()">&#11015; Download</button>
      <button class="btn btn-secondary" id="cpb" onclick="cpQR()">&#128203; Copy Link</button>
      <button class="btn btn-ghost" onclick="document.getElementById('qrM').classList.remove('open')">Close</button>
    </div>
  </div>
</div>

<div style="height:4px;background:<?=htmlspecialchars($color)?>;box-shadow:0 0 16px <?=htmlspecialchars($color)?>55;position:relative;z-index:1"></div>

<div class="page-hdr">
  <div class="page-hdr-inner">
    <div>
      <div class="page-eyebrow" style="color:<?=htmlspecialchars($color)?>">Analytics</div>
      <h1>Event Results</h1>
      <p style="margin-top:4px"><?=htmlspecialchars($ev['title'])?></p>
    </div>
    <div class="flex-center gap8 flex-wrap">
      <?php if($is_org):?>
        <a href="form_builder.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#9998; Form</a>
        <a href="set_eligibility.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128101; Eligibility</a>
        <a href="attendance.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#9745; Attendance</a>
        <button onclick="document.getElementById('qrM').classList.add('open');drawQR()" class="btn btn-secondary btn-sm">&#128247; QR</button>
        <?php if($total_reg>0):?><a href="export_attendance.php?event_id=<?=$eid?>&type=registrations" class="btn btn-success btn-sm">&#128229; Export</a><?php endif;?>
      <?php endif;?>
    </div>
  </div>
</div>

<div class="page-wrap">

<?php if($show_overall):?>
<!-- ── KPI strip ── -->
<div class="kpi-grid fu">
  <div class="kpi" style="--kg:rgba(99,102,241,.15)"><div class="kpi-n"><?=$total_reg?></div><div class="kpi-l">Registered</div></div>
  <div class="kpi" style="--kg:rgba(99,102,241,.12)"><div class="kpi-n"><?=$elig_count?></div><div class="kpi-l">Eligible Users</div>
    <div style="margin-top:6px"><div style="font-size:.72rem;color:var(--ink3)"><?=$elig_count>0?round($total_reg/$elig_count*100):0?>% response rate</div>
    <div class="prog-bar"><div class="prog-fill" style="width:<?=$elig_count>0?min(100,round($total_reg/$elig_count*100)):0?>%"></div></div></div>
  </div>
  <div class="kpi" style="--kg:rgba(16,185,129,.15)"><div class="kpi-n"><?=$total_att?></div><div class="kpi-l">Attended</div>
    <div class="kpi-s"><?=$total_reg>0?round($total_att/$total_reg*100):0?>% attendance rate</div></div>
  <div class="kpi" style="--kg:rgba(6,182,212,.14)"><div class="kpi-n"><?=$total_walkin?></div><div class="kpi-l">Walk-ins</div></div>
  <div class="kpi" style="--kg:rgba(245,158,11,.14)"><div class="kpi-n"><?=$total_fb?></div><div class="kpi-l">Feedback</div>
    <?php if($avg_fb>0):?><div class="kpi-s">&#9733; <?=number_format($avg_fb,1)?> avg rating</div><?php endif;?></div>
</div>

<?php if($is_org&&$overall_sum):?>
<div class="flex-center gap8 mb24 fu fu1 flex-wrap">
  <span class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:.07em;font-weight:700">KPI visibility:</span>
  <a href="results.php?event_id=<?=$eid?>&tog=<?=$overall_sum['summary_id']?>&f=is_public" class="vis-pill <?=$overall_sum['is_public']?'vp-on':'vp-off'?>"><?=$overall_sum['is_public']?'&#127760; Public':'&#128274; Creator only'?></a>
  <a href="results.php?event_id=<?=$eid?>&tog=<?=$overall_sum['summary_id']?>&f=show_after_deadline" class="vis-pill <?=$overall_sum['show_after_deadline']?'vp-y':'vp-off'?>"><?=$overall_sum['show_after_deadline']?'&#9200; After event only':'&#9889; Always'?></a>
</div>
<?php endif;?>
<?php endif;?>

<!-- ── Registration form analytics ── -->
<?php if(!empty($qstats)):?>
<div class="sec-lbl fu fu1">Registration Form Analytics</div>
<?php foreach($qstats as $ix=>$q):?>
<div class="stat-card fu">
  <div class="stat-head">
    <div style="flex:1">
      <div class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:.07em;font-weight:700;margin-bottom:5px">Q<?=$ix+1?> &bull; <?=$TLABELS[$q['question_type']]??$q['question_type']?></div>
      <div style="font-size:.96rem;font-weight:700;color:var(--ink)"><?=htmlspecialchars($q['question_text'])?></div>
    </div>
    <?php if($is_org&&$q['summary_id']):?>
    <div class="flex-center gap6 flex-wrap" style="flex-shrink:0">
      <a href="results.php?event_id=<?=$eid?>&tog=<?=$q['summary_id']?>&f=is_public" class="vis-pill <?=$q['is_public']?'vp-on':'vp-off'?>"><?=$q['is_public']?'&#127760; Public':'&#128274; Private'?></a>
      <a href="results.php?event_id=<?=$eid?>&tog=<?=$q['summary_id']?>&f=show_after_deadline" class="vis-pill <?=$q['show_after_deadline']?'vp-y':'vp-off'?>"><?=$q['show_after_deadline']?'&#9200; Post-event':'&#9889; Always'?></a>
    </div>
    <?php elseif(!$q['can']):?><span class="badge b-n">&#128274; Private</span><?php endif;?>
  </div>

  <?php if(!$q['can']): ?>
    <p class="text-muted text-sm">Not public yet.</p>
  <?php elseif($q['question_type']==='rating'): ?>
    <div style="display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start">
      <div style="text-align:center;min-width:90px">
        <div style="font-size:2.8rem;font-weight:800;color:var(--ink);letter-spacing:-.05em;line-height:1"><?=$q['avg']??'&mdash;'?></div>
        <div style="display:flex;gap:3px;justify-content:center;margin:7px 0 4px">
          <?php $av=(float)($q['avg']??0);for($s=1;$s<=5;$s++): ?><span class="<?=$s<=round($av)?'star-on':'star-off'?>"><?=$s<=round($av)?'&#9733;':'&#9734;'?></span><?php endfor;?>
        </div>
        <div class="text-muted text-sm"><?=$q['cnt']?> responses</div>
      </div>
      <div style="flex:1;min-width:180px">
        <?php for($s=5;$s>=1;$s--):
          $sc=(int)$conn->query("SELECT COUNT(*) AS c FROM response_answers ra JOIN responses r ON r.response_id=ra.response_id WHERE ra.question_id={$q['question_id']} AND r.event_id=$eid AND ra.answer_text='$s'")->fetch_assoc()['c'];
          $sp=$q['cnt']>0?round($sc/$q['cnt']*100):0;
        ?>
        <div class="bar-row"><div class="bar-top"><span><?=$s?> &#9733;</span><span><?=$sc?> (<?=$sp?>%)</span></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?=$sp?>%"></div></div></div>
        <?php endfor;?>
      </div>
    </div>
  <?php elseif(in_array($q['question_type'],['mcq','checkbox','dropdown'])): ?>
    <?php $dist=$q['dist']??[]; $tot=array_sum($dist)?:1; $rank=0; ?>
    <?php if(empty($dist)): ?><p class="text-muted text-sm">No responses yet.</p>
    <?php else: foreach($dist as $opt=>$cnt): $p=round($cnt/$tot*100); $rank++; ?>
      <div class="bar-row">
        <div class="bar-top">
          <span style="display:flex;align-items:center;gap:6px"><?php if($rank===1): ?><span style="font-size:.62rem;font-weight:700;padding:2px 6px;border-radius:4px;background:var(--ambbg);color:var(--amb)">TOP</span><?php endif;?><?=htmlspecialchars($opt)?></span>
          <span><?=$cnt?> (<?=$p?>%)</span>
        </div>
        <div class="bar-track"><div class="bar-fill" style="width:<?=$p?>%;<?=$rank===1?'background:linear-gradient(90deg,var(--amb),#f97316)':''?>"></div></div>
      </div>
    <?php endforeach; endif; ?>
  <?php else: ?>
    <?php if(empty($q['texts'])): ?><p class="text-muted text-sm">No responses yet.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:7px;max-height:240px;overflow-y:auto">
        <?php foreach($q['texts'] as $t): ?>
        <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:9px 13px;font-size:.86rem;display:flex;justify-content:space-between;gap:10px">
          <span style="color:var(--ink2)"><?=htmlspecialchars($t['answer_text'])?></span>
          <?php if($is_org): ?><span class="text-xs text-muted" style="white-space:nowrap;flex-shrink:0"><?=htmlspecialchars($t['rname']??'Guest')?></span><?php endif;?>
        </div>
        <?php endforeach;?>
      </div>
    <?php endif;?>
  <?php endif;?>
</div>
<?php endforeach; endif;?>

<!-- ── Feedback analytics ── -->
<?php if($is_org&&!empty($fb_stats)):?>
<div class="sec-lbl mt32 fu">Feedback Analytics (<?=$total_fb?> responses &bull; Avg: <?=number_format($avg_fb,1)?> &#9733;)</div>
<?php foreach($fb_stats as $fq):?>
<div class="stat-card fu">
  <div style="font-size:.96rem;font-weight:700;color:var(--ink);margin-bottom:14px"><?=htmlspecialchars($fq['question_text'])?></div>
  <?php if($fq['question_type']==='rating'):?>
    <div style="display:flex;align-items:center;gap:20px">
      <div style="font-size:2.4rem;font-weight:800;color:var(--ink);letter-spacing:-.04em"><?=$fq['avg']?:0?></div>
      <div>
        <div style="display:flex;gap:3px;margin-bottom:4px">
          <?php $av=(float)($fq['avg']??0);for($s=1;$s<=5;$s++): ?><span class="<?=$s<=round($av)?'star-on':'star-off'?>" style="font-size:1.2rem"><?=$s<=round($av)?'&#9733;':'&#9734;'?></span><?php endfor;?>
        </div>
        <div class="text-muted text-sm"><?=$fq['cnt']?> ratings</div>
      </div>
    </div>
  <?php elseif($fq['question_type']==='mcq'&&!empty($fq['dist'])):?>
    <?php $tot=array_sum($fq['dist'])?:1; $rank=0; foreach($fq['dist'] as $opt=>$cnt): $p=round($cnt/$tot*100); $rank++; ?>
      <div class="bar-row"><div class="bar-top"><span><?=htmlspecialchars($opt)?></span><span><?=$cnt?> (<?=$p?>%)</span></div>
      <div class="bar-track"><div class="bar-fill" style="width:<?=$p?>%"></div></div></div>
    <?php endforeach;?>
  <?php elseif(!empty($fq['texts'])):?>
    <div style="display:flex;flex-direction:column;gap:6px;max-height:200px;overflow-y:auto">
      <?php foreach($fq['texts'] as $t): ?><div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:8px 12px;font-size:.84rem;color:var(--ink2)"><?=htmlspecialchars($t)?></div><?php endforeach;?>
    </div>
  <?php else: ?><p class="text-muted text-sm">No responses yet.</p><?php endif;?>
</div>
<?php endforeach; endif;?>

<!-- ── Respondents table ── -->
<?php if($is_org&&!empty($respondents)):?>
<div class="sec-lbl mt32 fu">Respondents (<?=count($respondents)?>)</div>
<div class="card fu mb24">
  <div class="card-header">
    <h3>Registration Log</h3>
    <?php if(count($respondents)>0):?><a href="export_attendance.php?event_id=<?=$eid?>&type=registrations" class="btn btn-success btn-sm">&#128229; Export Excel/CSV</a><?php endif;?>
  </div>
  <div class="tw"><table>
    <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Reg No.</th><th>Role</th><th>Details</th><th>Registered</th><th>&#128465;</th></tr></thead>
    <tbody>
    <?php foreach($respondents as $ix=>$r): ?>
    <tr>
      <td class="text-muted"><?=$ix+1?></td>
      <td style="font-weight:600;color:var(--ink)"><?=htmlspecialchars($r['name']??'Guest')?></td>
      <td class="text-xs"><?=htmlspecialchars($r['email']??'—')?></td>
      <td class="text-xs text-muted"><?=htmlspecialchars($r['reg_number']??'—')?></td>
      <td><span class="badge b-n"><?=ucfirst($r['role_type']??'Guest')?></span></td>
      <td class="text-xs text-muted">
        <?php
        if($r['role_type']==='student') echo htmlspecialchars(trim(($r['branch']??'').' '.($r['year_of_study']??'').' '.($r['section']??'')));
        elseif($r['role_type']==='faculty') echo htmlspecialchars($r['school']??'');
        elseif($r['role_type']==='administration') echo htmlspecialchars($r['admin_title']??'');
        else echo '—';
        ?>
      </td>
      <td class="text-xs"><?=date('d M Y',strtotime($r['submitted_at']))?></td>
      <td>
        <button class="del-btn" onclick="if(confirm('Delete this registration?'))location='results.php?event_id=<?=$eid?>&del_resp=<?=$r['response_id']?>'" title="Delete">&#128465;</button>
      </td>
    </tr>
    <?php endforeach;?>
    </tbody>
  </table></div>
</div>
<?php endif;?>

</div><!-- /page-wrap -->
<div style="height:60px"></div>

<script src="https://cdn.jsdelivr.net/npm/qrious@4.0.2/dist/qrious.min.js"></script>
<script>
const FURL=<?=json_encode($furl??'')?>;
let qrDrawn=false;
function drawQR(){
  if(window.QRious&&!qrDrawn){new QRious({element:document.getElementById('qrC'),value:FURL,size:200,level:'M',background:'#fff',foreground:'#000'});qrDrawn=true;}
}
function dlQR(){drawQR();const a=document.createElement('a');a.download='eventra-qr.png';a.href=document.getElementById('qrC').toDataURL();a.click();}
function cpQR(){navigator.clipboard.writeText(FURL).then(()=>{const b=document.getElementById('cpb');b.textContent='Copied!';setTimeout(()=>b.innerHTML='&#128203; Copy Link',2000);});}
</script>
</body></html>