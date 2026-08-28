<?php
// scan_form.php — the URL the registration QR points to.
// If event requires login and user isn't logged in, redirect to login.
// If event allows anonymous, show the form directly.
session_start(); include "db.php";

$eid = i($_GET["event_id"] ?? 0);
$ev  = $conn->query("SELECT * FROM events WHERE event_id=$eid AND status IN('published','ongoing')")->fetch_assoc();
if (!$ev) {
    header("Location:events.php"); exit();
}

$fr = $conn->query("SELECT * FROM forms WHERE event_id=$eid")->fetch_assoc();

// If not anonymous and not logged in, redirect to login
if (!$fr || !$fr['allow_anonymous']) {
    if (!isset($_SESSION["user_id"])) {
        $_SESSION["after_login"] = "scan_form.php?event_id=$eid";
        header("Location:login.php"); exit();
    }
}

// Redirect to event_detail which handles registration
if (isset($_SESSION["user_id"])) {
    header("Location:event_detail.php?id=$eid"); exit();
}

// Anonymous form fill — redirect to walkin form (repurposed)
// For anonymous registration (not walk-in attendance), we just show the event page
// with a simplified anonymous form
$color = $ev['banner_color'] ?? '#6366f1';
$fid   = $fr ? i($fr['form_id']) : 0;
$msg   = ''; $err = ''; $done = false;

if ($_SERVER["REQUEST_METHOD"] === "POST" && $fid) {
    $gname  = esc($conn, $_POST["guest_name"]  ?? '');
    $gemail = esc($conn, $_POST["guest_email"] ?? '');
    if (!$gname || !$gemail) { $err = "Name and email are required."; }
    else {
        // Check not already submitted
        $already = $conn->query("SELECT response_id FROM responses WHERE event_id=$eid AND guest_email='$gemail'")->fetch_assoc();
        if ($already) { $err = "This email has already been submitted for this event."; }
        else {
            $conn->query("INSERT INTO responses(event_id,guest_name,guest_email) VALUES($eid,'$gname','$gemail')");
            $rid = $conn->insert_id;
            foreach (($_POST["answers"] ?? []) as $qid => $ans) {
                $qid = i($qid);
                if (is_array($ans)) $ans = implode(",", $ans);
                $ans = esc($conn, $ans);
                if ($ans !== '') $conn->query("INSERT INTO response_answers(response_id,question_id,answer_text) VALUES($rid,$qid,'$ans')");
            }
            $done = true;
        }
    }
}

$qs = $fid ? $conn->query("SELECT * FROM form_questions WHERE form_id=$fid ORDER BY sort_order,question_id") : null;
$qlist = [];
if ($qs) { while ($q = $qs->fetch_assoc()) {
    $oo = $conn->query("SELECT option_text FROM question_options WHERE question_id={$q['question_id']} ORDER BY sort_order");
    $q['opts'] = [];
    while ($o = $oo->fetch_assoc()) $q['opts'][] = $o['option_text'];
    $qlist[] = $q;
}}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($ev['title'])?> — Eventra</title>
<link rel="stylesheet" href="style.css">
<style>
.fq{background:var(--sf);border:1px solid var(--b);border-radius:var(--rlg);padding:20px 22px;margin-bottom:13px;box-shadow:var(--sh);transition:border-color .2s,box-shadow .2s}
.fq:focus-within{border-color:var(--a2);box-shadow:0 0 0 3px var(--abg)}
.fq-lbl{font-size:.94rem;font-weight:700;color:var(--ink);margin-bottom:12px;display:flex;align-items:flex-start;gap:5px}
.fq-req{color:var(--red);font-size:.8rem;margin-top:2px;flex-shrink:0}
.fq-hint{font-size:.79rem;color:var(--ink3);margin-bottom:11px}
.opt-item{display:flex;align-items:center;gap:10px;padding:9px 12px;border:1px solid var(--b2);border-radius:var(--r);margin-bottom:7px;cursor:pointer;font-size:.88rem;color:var(--ink2);transition:all .14s}
.opt-item:hover{border-color:var(--a2);background:var(--abg);color:var(--ink)}
.opt-item input{accent-color:var(--a);cursor:pointer;flex-shrink:0}
.stars{display:flex;gap:5px;margin-top:4px}
.stars input{display:none}
.stars label{width:44px;height:44px;display:flex;align-items:center;justify-content:center;border:1px solid var(--b2);border-radius:var(--r);font-size:.97rem;font-weight:700;cursor:pointer;color:var(--ink3);transition:all .14s}
.stars label:hover{border-color:var(--a2);color:var(--a2);background:var(--abg)}
.stars input:checked+label{background:var(--a);border-color:var(--a);color:#fff;box-shadow:0 0 12px var(--aglow)}
</style>
</head><body>
<div style="height:5px;background:<?=htmlspecialchars($color)?>;box-shadow:0 0 18px <?=htmlspecialchars($color)?>55"></div>

<?php if ($done): ?>
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;position:relative;z-index:1">
  <div style="text-align:center;max-width:380px">
    <div style="font-size:3.5rem;margin-bottom:16px">&#9989;</div>
    <div class="ev-mark" style="margin:0 auto 14px;width:42px;height:42px;font-size:.85rem">E</div>
    <h2 style="margin-bottom:8px">Registration Submitted!</h2>
    <p style="margin-bottom:24px;color:var(--ink2)">You've registered for <?=htmlspecialchars($ev['title'])?>. See you there!</p>
  </div>
</div>
<?php else: ?>

<div style="background:var(--sf);border-bottom:1px solid var(--b);padding:26px 0 20px;margin-bottom:22px">
  <div style="max-width:680px;margin:0 auto;padding:0 22px">
    <div class="page-eyebrow" style="color:<?=htmlspecialchars($color)?>"><?=ucfirst($ev['event_type'])?> Registration</div>
    <h1 style="font-size:1.5rem;margin-bottom:6px"><?=htmlspecialchars($ev['title'])?></h1>
    <div class="flex-center gap8 flex-wrap">
      <span class="badge b-n">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?></span>
      <span class="badge b-n">&#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></span>
    </div>
    <?php if ($ev['description']): ?><p style="margin-top:10px;font-size:.88rem;color:var(--ink2)"><?=nl2br(htmlspecialchars($ev['description']))?></p><?php endif; ?>
  </div>
</div>

<div style="max-width:680px;margin:0 auto;padding:0 22px;position:relative;z-index:1">
  <?php if ($err): ?><div class="alert al-d">&#9888; <?=htmlspecialchars($err)?></div><?php endif; ?>
  <form method="post" novalidate>
    <!-- Guest identity -->
    <div class="fq">
      <div class="fq-lbl">Your Details</div>
      <div class="fq-hint">Required to submit</div>
      <div class="form-group"><label>Full Name *</label>
        <input type="text" name="guest_name" value="<?=htmlspecialchars($_POST['guest_name']??'')?>" placeholder="Your full name" required autofocus></div>
      <div class="form-group"><label>Email Address *</label>
        <input type="email" name="guest_email" value="<?=htmlspecialchars($_POST['guest_email']??'')?>" placeholder="your@email.com" required></div>
    </div>

    <?php $qn=0; foreach ($qlist as $q):
      if ($q['question_type'] === 'section_break'): ?>
      <div style="border-top:1px dashed var(--b2);margin:18px 0 10px;text-align:center">
        <?php if ($q['question_text'] && $q['question_text']!=='---'): ?>
          <span style="font-size:.8rem;font-weight:700;color:var(--ink3);background:var(--bg);padding:0 12px;position:relative;top:-10px"><?=htmlspecialchars($q['question_text'])?></span>
        <?php endif; ?>
      </div>
      <?php continue; endif;
      $qid = $q['question_id']; $qn++;
    ?>
    <div class="fq">
      <div class="fq-lbl">
        <span style="color:var(--a2);font-size:.8rem;font-weight:700;flex-shrink:0"><?=$qn?>.</span>
        <?=htmlspecialchars($q['question_text'])?>
        <?php if ($q['is_required']): ?><span class="fq-req">*</span><?php endif; ?>
      </div>
      <?php if ($q['helper_text']): ?><div class="fq-hint"><?=htmlspecialchars($q['helper_text'])?></div><?php endif; ?>

      <?php if ($q['question_type']==='text'): ?>
        <input type="text" name="answers[<?=$qid?>]" placeholder="<?=htmlspecialchars($q['placeholder']??'Your answer')?>" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='paragraph'): ?>
        <textarea name="answers[<?=$qid?>]" rows="3" placeholder="<?=htmlspecialchars($q['placeholder']??'Your answer')?>" <?=$q['is_required']?'required':''?>></textarea>
      <?php elseif ($q['question_type']==='number'): ?>
        <input type="number" name="answers[<?=$qid?>]" placeholder="<?=htmlspecialchars($q['placeholder']??'0')?>" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='email'): ?>
        <input type="email" name="answers[<?=$qid?>]" placeholder="<?=htmlspecialchars($q['placeholder']??'you@example.com')?>" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='phone'): ?>
        <input type="tel" name="answers[<?=$qid?>]" placeholder="<?=htmlspecialchars($q['placeholder']??'+91 XXXXX XXXXX')?>" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='date'): ?>
        <input type="date" name="answers[<?=$qid?>]" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='time'): ?>
        <input type="time" name="answers[<?=$qid?>]" <?=$q['is_required']?'required':''?>>
      <?php elseif ($q['question_type']==='rating'): ?>
        <div class="stars"><?php for($r=1;$r<=5;$r++): ?>
          <input type="radio" id="sr<?=$qid?>_<?=$r?>" name="answers[<?=$qid?>]" value="<?=$r?>" <?=$q['is_required']?'required':''?>>
          <label for="sr<?=$qid?>_<?=$r?>"><?=$r?></label>
        <?php endfor; ?></div>
        <div class="text-muted text-xs" style="margin-top:6px">1 = Poor &nbsp; 5 = Excellent</div>
      <?php elseif ($q['question_type']==='mcq'): ?>
        <?php foreach ($q['opts'] as $opt): ?>
          <label class="opt-item"><input type="radio" name="answers[<?=$qid?>]" value="<?=htmlspecialchars($opt)?>" <?=$q['is_required']?'required':''?>><?=htmlspecialchars($opt)?></label>
        <?php endforeach; ?>
      <?php elseif ($q['question_type']==='checkbox'): ?>
        <?php foreach ($q['opts'] as $opt): ?>
          <label class="opt-item"><input type="checkbox" name="answers[<?=$qid?>][]" value="<?=htmlspecialchars($opt)?>"><?=htmlspecialchars($opt)?></label>
        <?php endforeach; ?>
      <?php elseif ($q['question_type']==='dropdown'): ?>
        <select name="answers[<?=$qid?>]" <?=$q['is_required']?'required':''?>><option value="">&#8212; Select &#8212;</option>
          <?php foreach ($q['opts'] as $opt): ?><option value="<?=htmlspecialchars($opt)?>"><?=htmlspecialchars($opt)?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <div style="display:flex;justify-content:flex-end;margin:20px 0 32px">
      <button type="submit" class="btn btn-primary btn-lg" id="sb">Submit Registration &rarr;</button>
    </div>
  </form>
</div>
<?php endif; ?>

<script>document.getElementById('sb')?.addEventListener('click',function(){this.disabled=true;this.textContent='Submitting\u2026';});</script>
</body></html>
