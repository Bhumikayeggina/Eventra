<?php
// walkin_form.php — Walk-in attendance QR form (no login required)
include "db.php";
$token = esc($conn, $_GET["token"] ?? '');
if(!$token){ die("Invalid QR code."); }

// Validate session
$sess = $conn->query("SELECT * FROM attendance_sessions WHERE session_token='$token' AND is_active=1 AND token_expires>NOW()")->fetch_assoc();
$ev   = null;
if($sess) $ev = $conn->query("SELECT * FROM events WHERE event_id={$sess['event_id']}")->fetch_assoc();

$msg = ''; $err = ''; $done = false;

// Load custom attendance form questions for this event (if any)
$custom_fields = [];
if($ev){
    $eid_tmp = i($sess['event_id']);
    $cq = $conn->query("SELECT * FROM att_form_questions WHERE event_id=$eid_tmp ORDER BY sort_order");
    while($row = $cq->fetch_assoc()) $custom_fields[] = $row;
}
$use_custom = count($custom_fields) > 0;

// Default 7 fields used when no custom form is saved
$default_fields = [
    ['Full Name',          'full_name',      'text',  true,  'Your full name'],
    ['Reg. Number / USN',  'reg_number',     'text',  false, 'e.g. 2MI22CS001'],
    ['Branch',             'branch',         'select',false, ''],
    ['Phone',              'phone',          'tel',   true,  '+91 XXXXX XXXXX'],
    ['College Email',      'college_email',  'email', true,  'you@learner.manipal.edu'],
    ['Personal Email',     'personal_email', 'email', false, 'you@gmail.com'],
    ['College ID',         'learner_id',     'text',  false, 'e.g. LRN001234'],
];

if($sess && $ev && $_SERVER["REQUEST_METHOD"] === "POST"){
    // Collect values from either custom or default fields
    $fname   = esc($conn, $_POST["full_name"]      ?? '');
    $regn    = esc($conn, $_POST["reg_number"]     ?? '');
    $phone   = esc($conn, $_POST["phone"]          ?? '');
    $branch  = esc($conn, $_POST["branch"]         ?? '');
    $cemail  = esc($conn, $_POST["college_email"]  ?? '');
    $pemail  = esc($conn, $_POST["personal_email"] ?? '');
    $learner = esc($conn, $_POST["learner_id"]     ?? '');

    // If using custom form, required check is handled by browser HTML5 validation.
    // For default form, at minimum name is required.
    if(!$fname){ $err = "Full name is required."; }
    else {
        $stok = gen_token(24);
        $sid  = i($sess['session_id']);
        $eid  = i($sess['event_id']);
        $ok = $conn->query("INSERT INTO walk_in_attendance
          (session_id, event_id, full_name, reg_number, phone, branch,
           college_email, personal_email, learner_id, scan_token, added_manually)
          VALUES($sid, $eid, '$fname', '$regn', '$phone', '$branch',
                 '$cemail', '$pemail', '$learner', '$stok', 0)");
        if($ok){
            $done = true;
            $msg  = "Attendance recorded! Welcome, ".htmlspecialchars($_POST["full_name"]).".";
        } else {
            $err = "Error recording attendance: " . $conn->error;
        }
    }
}

$color = $ev ? ($ev['banner_color'] ?? '#8b5cf6') : '#8b5cf6';
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Attendance — <?=htmlspecialchars($ev['title'] ?? 'Eventra')?></title>
<link rel="stylesheet" href="style.css">
</head><body>
<div style="height:4px;background:<?=htmlspecialchars($color)?>;box-shadow:0 0 14px <?=htmlspecialchars($color)?>55"></div>
<div style="max-width:480px;margin:0 auto;padding:32px 20px">

<?php if(!$sess || !$ev): ?>
<!-- Expired / invalid QR -->
<div class="card"><div class="card-body" style="text-align:center;padding:40px 24px">
  <div style="font-size:3rem;margin-bottom:14px">&#9200;</div>
  <h2 style="margin-bottom:8px">QR Code Expired</h2>
  <p style="color:var(--ink2)">This session has ended or the QR code has expired.<br>Ask the organiser for a new QR code.</p>
</div></div>

<?php elseif($done): ?>
<!-- Success -->
<div style="text-align:center;padding:50px 20px">
  <div style="font-size:4.5rem;margin-bottom:16px">&#9989;</div>
  <div class="ev-mark" style="margin:0 auto 14px;width:44px;height:44px;font-size:.9rem;background:var(--a)">E</div>
  <h2 style="margin-bottom:8px">Attendance Recorded!</h2>
  <p style="color:var(--ink2);margin-bottom:20px"><?=$msg?></p>
  <div style="background:var(--sf);border:1px solid var(--b);border-radius:var(--r);padding:14px 18px;font-size:.84rem;color:var(--ink3);text-align:left">
    <div style="font-weight:700;color:var(--ink);margin-bottom:4px"><?=htmlspecialchars($ev['title'])?></div>
    <div>&#128197; <?=date('d M Y', strtotime($ev['event_date']))?> &nbsp; &#128336; <?=date('h:i A', strtotime($ev['start_time']))?></div>
    <?php if($ev['venue']): ?><div>&#128205; <?=htmlspecialchars($ev['venue'])?></div><?php endif; ?>
  </div>
</div>

<?php else: ?>
<!-- The form -->
<div style="text-align:center;margin-bottom:24px">
  <div class="ev-mark" style="margin:0 auto 12px;width:44px;height:44px;font-size:.9rem;background:var(--a)">E</div>
  <h2 style="margin-bottom:4px"><?=htmlspecialchars($ev['title'])?></h2>
  <p class="text-muted text-sm">
    &#128197; <?=date('d M Y', strtotime($ev['event_date']))?>
    &nbsp; &#128205; <?=htmlspecialchars($ev['venue'] ?? 'TBD')?>
  </p>
</div>

<?php if($err): ?><div class="alert al-d">&#9888; <?=htmlspecialchars($err)?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><h3>&#9745; Mark Your Attendance</h3></div>
  <div class="card-body">
    <form method="post" id="attForm" novalidate>

      <?php if($use_custom): ?>
        <!-- Custom form fields defined by organiser -->
        <?php foreach($custom_fields as $cf):
          $fn      = htmlspecialchars($cf['field_key']);
          $lbl     = htmlspecialchars($cf['question_text']);
          $ph      = htmlspecialchars($cf['placeholder'] ?? '');
          $req     = $cf['is_required'] ? 'required' : '';
          $reqmark = $cf['is_required'] ? ' <span style="color:var(--red)">*</span>' : '';
          $val     = htmlspecialchars($_POST[$cf['field_key']] ?? '');
        ?>
          <div class="form-group">
            <label><?=$lbl?><?=$reqmark?></label>
            <?php if($cf['question_type'] === 'dropdown' && $fn === 'branch'): ?>
              <select name="<?=$fn?>" <?=$req?>>
                <option value="">— Select branch —</option>
                <?php foreach($BRANCHES as $b): ?>
                  <option value="<?=$b?>" <?=(($_POST['branch']??'')===$b)?'selected':''?>><?=$b?></option>
                <?php endforeach; ?>
              </select>
            <?php elseif($cf['question_type'] === 'email'): ?>
              <input type="email" name="<?=$fn?>" value="<?=$val?>" placeholder="<?=$ph?>" <?=$req?>>
            <?php elseif($cf['question_type'] === 'phone'): ?>
              <input type="tel" name="<?=$fn?>" value="<?=$val?>" placeholder="<?=$ph?>" <?=$req?>>
            <?php elseif($cf['question_type'] === 'number'): ?>
              <input type="number" name="<?=$fn?>" value="<?=$val?>" placeholder="<?=$ph?>" <?=$req?>>
            <?php else: ?>
              <input type="text" name="<?=$fn?>" value="<?=$val?>" placeholder="<?=$ph?>" <?=$req?>>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

      <?php else: ?>
        <!-- Default 7-field form -->
        <?php foreach($default_fields as [$lbl, $fn, $tp, $req, $ph]):
          $reqmark = $req ? ' <span style="color:var(--red)">*</span>' : '';
          $reqattr = $req ? 'required' : '';
          $val     = htmlspecialchars($_POST[$fn] ?? '');
        ?>
          <div class="form-group">
            <label><?=$lbl?><?=$reqmark?></label>
            <?php if($tp === 'select'): ?>
              <select name="<?=$fn?>" <?=$reqattr?>>
                <option value="">— Select branch —</option>
                <?php foreach($BRANCHES as $b): ?>
                  <option value="<?=$b?>" <?=(($_POST['branch']??'')===$b)?'selected':''?>><?=$b?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="<?=$tp?>" name="<?=$fn?>" value="<?=$val?>" placeholder="<?=$ph?>" <?=$reqattr?>>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <div style="margin-top:6px">
        <button type="submit" class="btn btn-primary btn-full btn-lg" id="sbBtn">
          Submit Attendance &rarr;
        </button>
      </div>
    </form>
  </div>
</div>
<p class="text-xs text-muted" style="text-align:center;margin-top:12px">
  Your details are only used for attendance records and will not be shared.
</p>
<?php endif; ?>

</div>
<script>
// Only disable button AFTER form validation passes
document.getElementById('attForm')?.addEventListener('submit', function(e){
  if(this.checkValidity()){
    var btn = document.getElementById('sbBtn');
    if(btn){ btn.disabled = true; btn.textContent = 'Submitting…'; }
  }
});
</script>
</body></html>