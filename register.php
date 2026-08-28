<?php
session_start(); include "db.php";
if(isset($_SESSION["user_id"])){header("Location:dashboard.php");exit();}
$errors=[];

if($_SERVER["REQUEST_METHOD"]==="POST"){
    $name    = esc($conn,$_POST["name"]??'');
    $email   = esc($conn,$_POST["email"]??'');
    $pwd     = $_POST["password"]??'';
    $role    = in_array($_POST["role"]??'',['organizer','participant'])?$_POST["role"]:'participant';
    $phone   = esc($conn,$_POST["phone"]??'');
    $reg_no  = esc($conn,$_POST["reg_number"]??'');
    $col_mail= esc($conn,$_POST["college_email"]??'');
    $rtype   = in_array($_POST["role_type"]??'',ROLES)?$_POST["role_type"]:'student';
    $branch  = esc($conn,$_POST["branch"]??'');
    $year    = i($_POST["year"]??0);
    $section = esc($conn,$_POST["section"]??'');
    $school  = esc($conn,$_POST["school"]??'');
    $desig   = esc($conn,$_POST["designation"]??'');
    $atitle  = esc($conn,$_POST["admin_title"]??'');
    $color   = '#8b5cf6';

    if(!$name) $errors[]="Full name required.";
    if(!filter_var($_POST["email"]??'',FILTER_VALIDATE_EMAIL)) $errors[]="Valid email required.";
    if(strlen($pwd)<6) $errors[]="Password must be at least 6 characters.";
    if($role==='participant'){
        if(!$phone) $errors[]="Phone number required.";
        if($rtype==='student'&&!$branch) $errors[]="Select your branch.";
        if($rtype==='student'&&!$year)   $errors[]="Select graduation year.";
        if($rtype==='faculty'&&!$school) $errors[]="Select your school.";
        if($rtype==='administration'&&!$atitle) $errors[]="Select your title.";
    }
    if(!$errors && $conn->query("SELECT user_id FROM users WHERE email='$email'")->num_rows)
        $errors[]="This email is already registered.";

    if(!$errors){
        $hash = password_hash($pwd, PASSWORD_DEFAULT);
        $yr   = $year ? $year : "NULL";
        $bv   = ($rtype==='student')        ? "'$branch'"      : "NULL";
        $sv   = ($rtype==='student')        ? "'$section'"     : "NULL";
        $scv  = ($rtype==='faculty')        ? "'$school'"      : "NULL";
        $dv   = ($rtype==='faculty')        ? "'$desig'"       : "NULL";
        $av   = ($rtype==='administration') ? "'$atitle'"      : "NULL";
        $pv   = $phone    ? "'$phone'"    : "NULL";
        $rv   = $reg_no   ? "'$reg_no'"   : "NULL";
        $cv   = $col_mail ? "'$col_mail'" : "NULL";
        $conn->query("INSERT INTO users
          (name,email,password_hash,role,phone,reg_number,college_email,
           role_type,branch,year_of_study,section,school,designation,admin_title,avatar_color)
          VALUES('$name','$email','$hash','$role',$pv,$rv,$cv,
                 '$rtype',$bv,$yr,$sv,$scv,$dv,$av,'$color')");
        $_SESSION["reg_ok"]=true;
        header("Location:login.php"); exit();
    }
}
$sr  = $_POST["role"]??'participant';
$srt = $_POST["role_type"]??'student';
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Account — Eventra</title>
<link rel="stylesheet" href="style.css">
<style>
/* Profile-type role fields: hidden by default */
.rt-fields { display:none; }
.rt-fields.active { display:block; animation:fu .2s ease both; }
/* Hide participant section when organizer chosen */
#par_wrap.hidden { display:none; }
</style>
</head><body>
<div class="auth-wrap">
  <div class="auth-left">
    <div class="auth-brand"><span class="nav-dot"></span>Eventra</div>
    <div>
      <div class="auth-hl">Join the<br>campus <em>event hub.</em></div>
      <p style="margin-top:12px;font-size:.88rem;color:var(--ink2);max-width:300px">
        Register as an organizer to create events, or as a participant to attend and give feedback.
      </p>
    </div>
    <div class="auth-feats">
      <div class="auth-feat"><div class="auth-feat-ico">&#127942;</div><div class="auth-feat-txt"><strong>Organizer</strong>Create events, manage attendance &amp; feedback</div></div>
      <div class="auth-feat"><div class="auth-feat-ico">&#127891;</div><div class="auth-feat-txt"><strong>Participant</strong>Register, scan QR, give feedback</div></div>
      <div class="auth-feat"><div class="auth-feat-ico">&#128202;</div><div class="auth-feat-txt"><strong>Analytics</strong>Live stats and Excel export</div></div>
    </div>
  </div>

  <div class="auth-right" style="align-items:flex-start;padding-top:36px;overflow-y:auto">
    <div class="auth-box fu" style="max-width:490px;padding-bottom:40px">
      <div class="auth-title">Create Account</div>
      <div class="auth-sub">Join Eventra — free forever</div>
      <?php foreach($errors as $e):?><div class="alert al-d">&#9888; <?=htmlspecialchars($e)?></div><?php endforeach;?>

      <form method="post" novalidate>
        <!-- Account type -->
        <div class="form-group">
          <label>I am a</label>
          <div class="pill-group">
            <input type="radio" id="role_org" name="role" value="organizer"   <?=$sr==='organizer'  ?'checked':''?>>
            <label for="role_org">&#127942; Organizer</label>
            <input type="radio" id="role_par" name="role" value="participant" <?=$sr==='participant'?'checked':''?>>
            <label for="role_par">&#127891; Participant</label>
          </div>
        </div>

        <!-- Basic fields (everyone) -->
        <div class="two-col">
          <div class="form-group"><label>Full Name</label>
            <input type="text" name="name" value="<?=htmlspecialchars($_POST['name']??'')?>" placeholder="Rahul Shetty" required autofocus></div>
          <div class="form-group"><label>Email</label>
            <input type="email" name="email" value="<?=htmlspecialchars($_POST['email']??'')?>" placeholder="you@college.edu" required></div>
        </div>
        <div class="form-group"><label>Password</label>
          <input type="password" name="password" placeholder="Minimum 6 characters" required></div>

        <!-- PARTICIPANT-ONLY section -->
        <div id="par_wrap" <?=$sr==='organizer'?'class="hidden"':''?>>
          <div class="two-col">
            <div class="form-group"><label>Phone *</label>
              <input type="tel" name="phone" value="<?=htmlspecialchars($_POST['phone']??'')?>" placeholder="+91 XXXXX XXXXX"></div>
            <div class="form-group"><label>Reg. Number / USN</label>
              <input type="text" name="reg_number" value="<?=htmlspecialchars($_POST['reg_number']??'')?>" placeholder="2MI22CS001"></div>
          </div>
          <div class="form-group"><label>College Email</label>
            <input type="email" name="college_email" value="<?=htmlspecialchars($_POST['college_email']??'')?>" placeholder="you@learner.manipal.edu"></div>

          <!-- Profile type selector -->
          <div class="form-group">
            <label>Profile Type</label>
            <div class="pill-group" id="rtPills">
              <input type="radio" id="rr_student" name="role_type" value="student"        <?=$srt==='student'        ?'checked':''?>>
              <label for="rr_student">&#127979; Student</label>
              <input type="radio" id="rr_faculty" name="role_type" value="faculty"        <?=$srt==='faculty'        ?'checked':''?>>
              <label for="rr_faculty">&#128218; Faculty</label>
              <input type="radio" id="rr_admin"   name="role_type" value="administration" <?=$srt==='administration' ?'checked':''?>>
              <label for="rr_admin">&#127970; Administration</label>
            </div>
          </div>

          <!-- Student fields -->
          <div class="rt-fields" id="rtf_student">
            <div class="form-group"><label>Branch *</label>
              <select name="branch">
                <option value="">— Select branch —</option>
                <?php foreach($BRANCHES as $b):?>
                  <option value="<?=$b?>" <?=(($_POST['branch']??'')===$b)?'selected':''?>><?=$b?></option>
                <?php endforeach;?>
              </select>
            </div>
            <div class="two-col">
              <div class="form-group"><label>Graduation Year *</label>
                <div class="pill-group">
                  <?php foreach([2026,2027,2028,2029] as $y):?>
                    <input type="radio" id="y<?=$y?>" name="year" value="<?=$y?>" <?=(($_POST['year']??'')==$y)?'checked':''?>>
                    <label for="y<?=$y?>"><?=$y?></label>
                  <?php endforeach;?>
                </div>
              </div>
              <div class="form-group"><label>Section</label>
                <input type="text" name="section" value="<?=htmlspecialchars($_POST['section']??'')?>" placeholder="A"></div>
            </div>
          </div>

          <!-- Faculty fields -->
          <div class="rt-fields" id="rtf_faculty">
            <div class="form-group"><label>School *</label>
              <select name="school">
                <option value="">— Select school —</option>
                <?php foreach($SCHOOLS as $s):?>
                  <option value="<?=htmlspecialchars($s)?>" <?=(($_POST['school']??'')===$s)?'selected':''?>><?=htmlspecialchars($s)?></option>
                <?php endforeach;?>
              </select>
            </div>
            <div class="form-group"><label>Designation *</label>
              <select name="designation">
                <option value="">— Select designation —</option>
                <?php foreach($DESIGNATIONS as $d):?>
                  <option value="<?=htmlspecialchars($d)?>" <?=(($_POST['designation']??'')===$d)?'selected':''?>><?=htmlspecialchars($d)?></option>
                <?php endforeach;?>
              </select>
            </div>
          </div>

          <!-- Administration fields -->
          <div class="rt-fields" id="rtf_administration">
            <div class="form-group"><label>Title / Position *</label>
              <select name="admin_title">
                <option value="">— Select title —</option>
                <?php foreach($ADMIN_TITLES as $t):?>
                  <option value="<?=htmlspecialchars($t)?>" <?=(($_POST['admin_title']??'')===$t)?'selected':''?>><?=htmlspecialchars($t)?></option>
                <?php endforeach;?>
              </select>
            </div>
          </div>

        </div><!-- /par_wrap -->

        <button type="submit" class="btn btn-primary btn-full btn-lg" style="margin-top:14px">
          Create Account &rarr;
        </button>
      </form>

      <div style="text-align:center;margin-top:20px;font-size:.83rem;color:var(--ink3)">
        Already have an account? <a href="login.php" style="color:var(--a2);font-weight:700">Sign in</a>
      </div>
    </div>
  </div>
</div>
<script>
// ── App role (organizer / participant) ────────────────────────
document.querySelectorAll('input[name="role"]').forEach(function(radio){
  radio.addEventListener('change', function(){
    document.getElementById('par_wrap').classList.toggle('hidden', this.value === 'organizer');
  });
});

// ── Profile type (student / faculty / administration) ─────────
// Use change event on the actual radio inputs — not onclick on labels
document.querySelectorAll('input[name="role_type"]').forEach(function(radio){
  radio.addEventListener('change', function(){
    showRT(this.value);
  });
});

function showRT(val) {
  // Hide all
  document.querySelectorAll('.rt-fields').forEach(function(el){ el.classList.remove('active'); });
  // Show selected
  var target = document.getElementById('rtf_' + val);
  if(target) target.classList.add('active');
}

// ── Initialise on page load ───────────────────────────────────
(function(){
  var role = document.querySelector('input[name="role"]:checked');
  if(role) document.getElementById('par_wrap').classList.toggle('hidden', role.value==='organizer');
  var rt = document.querySelector('input[name="role_type"]:checked');
  if(rt) showRT(rt.value);
  else   showRT('student'); // Default
})();
</script>
</body></html>