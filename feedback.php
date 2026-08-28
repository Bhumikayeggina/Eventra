<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:dashboard.php");exit();}

// ── Gate 1: feedback must be open ────────────────────────────
if(!$ev['feedback_open']){
    header("Location:event_detail.php?id=$eid");exit();
}

// ── Gate 2: 24-hour window check ─────────────────────────────
if($ev['feedback_closes_at'] && strtotime($ev['feedback_closes_at']) < time()){
    header("Location:event_detail.php?id=$eid");exit();
}

// ── Gate 3: must have been marked PRESENT ────────────────────
// Check attendance_records for this user — must be present in manual session
$was_present = false;
$manual_sess = $conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
if($manual_sess){
    $msid = i($manual_sess['session_id']);
    $att  = $conn->query("SELECT status FROM attendance_records WHERE session_id=$msid AND user_id=$uid LIMIT 1")->fetch_assoc();
    if($att && $att['status']==='present') $was_present = true;
}
// Also check QR sessions (in case attendance was marked via QR only)
if(!$was_present){
    $qr_att = $conn->query("SELECT ar.status FROM attendance_records ar
        JOIN attendance_sessions ats ON ats.session_id=ar.session_id
        WHERE ats.event_id=$eid AND ar.user_id=$uid AND ar.status='present' LIMIT 1")->fetch_assoc();
    if($qr_att) $was_present = true;
}

if(!$was_present){
    header("Location:event_detail.php?id=$eid");exit();
}

// ── Gate 4: not already submitted ────────────────────────────
$already=$conn->query("SELECT fb_response_id FROM feedback_responses WHERE event_id=$eid AND user_id=$uid")->fetch_assoc();
if($already){ header("Location:event_detail.php?id=$eid&thanks=1"); exit(); }

// ── Time left in feedback window ────────────────────────────
$fb_closes = $ev['feedback_closes_at'] ? strtotime($ev['feedback_closes_at']) : null;
$fb_remaining = $fb_closes ? max(0, $fb_closes - time()) : null;

$err = '';
if($_SERVER["REQUEST_METHOD"]==="POST"){
    $overall=i($_POST["overall_rating"]??0);
    if(!$overall||$overall<1||$overall>5){$err="Please give an overall rating (1–5).";}
    else{
        $conn->query("INSERT INTO feedback_responses(event_id,user_id,overall_rating) VALUES($eid,$uid,$overall)");
        $fbid=$conn->insert_id;
        foreach(($_POST["answers"]??[]) as $fqid=>$ans){
            $fqid=i($fqid);
            if(is_array($ans)) $ans=implode(",",$ans);
            $ans=esc($conn,$ans);
            if($ans!=='') $conn->query("INSERT INTO feedback_answers(fb_response_id,fq_id,answer_text) VALUES($fbid,$fqid,'$ans')");
        }
        header("Location:event_detail.php?id=$eid&thanks=1"); exit();
    }
}

$questions=$conn->query("SELECT * FROM feedback_questions WHERE event_id=$eid ORDER BY sort_order");
$color=$ev['banner_color']??'#8b5cf6';
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Feedback — <?=htmlspecialchars($ev['title'])?></title>
<link rel="stylesheet" href="style.css">
</head><body>
<?php include "navbar.php";?>
<div style="height:4px;background:<?=htmlspecialchars($color)?>;z-index:1;position:relative"></div>
<div class="page-hdr"><div class="page-hdr-inner">
  <div>
    <div class="page-eyebrow" style="color:<?=htmlspecialchars($color)?>">Feedback</div>
    <h1><?=htmlspecialchars($ev['title'])?></h1>
    <p style="margin-top:6px">Share your experience. Your feedback helps improve future events.</p>
  </div>
  <?php if($fb_remaining!==null&&$fb_remaining<86400): ?>
  <div id="fb_timer" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:100px;background:var(--redbg);border:1px solid rgba(239,68,68,.25);font-size:.82rem;font-weight:700;color:var(--red)">
    &#9200; Closes in <span id="fb_cnt"></span>
  </div>
  <?php endif;?>
</div></div>

<div class="page-wrap" style="max-width:680px">
  <?php if($fb_closes): ?>
  <div class="alert al-w" style="margin-bottom:16px">
    &#8505; Feedback closes <?=date('d M Y, h:i A',$fb_closes)?>. Submit before then.
  </div>
  <?php endif;?>
  <?php if($err):?><div class="alert al-d">&#9888; <?=htmlspecialchars($err)?></div><?php endif;?>
  <form method="post" novalidate>
    <!-- Overall star rating -->
    <div class="card fu mb14">
      <div class="card-body">
        <div style="font-size:.97rem;font-weight:700;color:var(--ink);margin-bottom:14px">
          Overall Rating <span style="color:var(--red)">*</span>
        </div>
        <div class="fb-star">
          <?php for($s=1;$s<=5;$s++):?>
            <input type="radio" id="os<?=$s?>" name="overall_rating" value="<?=$s?>"
              <?=(($_POST['overall_rating']??0)==$s)?'checked':''?> required>
            <label for="os<?=$s?>"><?=$s?></label>
          <?php endfor;?>
        </div>
        <div class="text-muted text-xs mt8">1 = Poor &nbsp;&nbsp;&nbsp; 5 = Excellent</div>
      </div>
    </div>

    <?php while($q=$questions->fetch_assoc()): $qid=$q['fq_id'];?>
    <div class="card fu mb14">
      <div class="card-body">
        <div style="font-size:.94rem;font-weight:700;color:var(--ink);margin-bottom:12px">
          <?=htmlspecialchars($q['question_text'])?>
          <?php if($q['is_required']):?><span style="color:var(--red)">*</span><?php endif;?>
        </div>
        <?php if($q['question_type']==='rating'):?>
          <div class="fb-star">
            <?php for($s=1;$s<=5;$s++):?>
              <input type="radio" id="r<?=$qid?>_<?=$s?>" name="answers[<?=$qid?>]" value="<?=$s?>"
                <?=(($_POST['answers'][$qid]??0)==$s)?'checked':''?>>
              <label for="r<?=$qid?>_<?=$s?>"><?=$s?></label>
            <?php endfor;?>
          </div>
          <div class="text-muted text-xs mt8">1 = Poor &nbsp;&nbsp;&nbsp; 5 = Excellent</div>
        <?php elseif($q['question_type']==='text'):?>
          <textarea name="answers[<?=$qid?>]" rows="3" placeholder="Your answer…"><?=htmlspecialchars($_POST['answers'][$qid]??'')?></textarea>
        <?php elseif($q['question_type']==='mcq'):?>
          <?php $opts=$conn->query("SELECT * FROM feedback_options WHERE fq_id=$qid ORDER BY sort_order");
          while($o=$opts->fetch_assoc()):?>
            <label style="display:flex;align-items:center;gap:10px;padding:9px 12px;border:1px solid var(--b2);border-radius:var(--r);margin-bottom:7px;cursor:pointer;font-size:.88rem;color:var(--ink2);transition:all .14s" onmouseover="this.style.borderColor='var(--a2)'" onmouseout="this.style.borderColor=''">
              <input type="radio" name="answers[<?=$qid?>]" value="<?=htmlspecialchars($o['option_text'])?>" style="accent-color:var(--a)">
              <?=htmlspecialchars($o['option_text'])?>
            </label>
          <?php endwhile;?>
        <?php endif;?>
      </div>
    </div>
    <?php endwhile;?>

    <div class="flex-between mt24 mb32">
      <a href="event_detail.php?id=<?=$eid?>" class="btn btn-secondary">&larr; Back</a>
      <button type="submit" class="btn btn-primary btn-lg" id="fbsub">Submit Feedback &rarr;</button>
    </div>
  </form>
</div>
<div style="height:40px"></div>
<?php if($fb_remaining!==null&&$fb_remaining<86400): ?>
<script>
let fbRem = <?=$fb_remaining?>;
const fbEl = document.getElementById('fb_cnt');
(function tick(){
  if(!fbEl||fbRem<=0){if(fbEl)fbEl.textContent='Closed!';return;}
  const h=Math.floor(fbRem/3600),m=Math.floor((fbRem%3600)/60),s=fbRem%60;
  fbEl.textContent=(h?h+'h ':'')+m+'m '+String(s).padStart(2,'0')+'s';
  fbRem--;setTimeout(tick,1000);
})();
</script>
<?php endif;?>
<script>
document.querySelector('form')?.addEventListener('submit', function(e){
  // Only disable after native HTML5 validation passes
  var btn = document.getElementById('fbsub');
  if(btn && this.checkValidity()) {
    btn.disabled = true;
    btn.textContent = 'Submitting…';
  }
});
</script>
</body></html>