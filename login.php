<?php
session_start(); include "db.php";
if(isset($_SESSION["user_id"])){if(isset($_SESSION["after_login"])){  $go=$_SESSION["after_login"]; unset($_SESSION["after_login"]); header("Location:$go"); } else { header("Location:dashboard.php"); } exit();}
$error=''; $success='';
if(isset($_SESSION["reg_ok"])){$success="Account created — welcome!";unset($_SESSION["reg_ok"]);}
if(isset($_GET["timeout"])){$error="Session expired after 30 minutes of inactivity.";}
if($_SERVER["REQUEST_METHOD"]==="POST"){
    $email=esc($conn,$_POST["email"]??'');
    $pwd=$_POST["password"]??'';
    $res=$conn->query("SELECT * FROM users WHERE email='$email' AND is_active=1");
    if($res&&$res->num_rows===1){
        $u=$res->fetch_assoc();
        if(password_verify($pwd,$u["password_hash"])){
            $_SESSION["user_id"]=$u["user_id"];$_SESSION["name"]=$u["name"];
            $_SESSION["role"]=$u["role"];$_SESSION["avatar_color"]=$u["avatar_color"];
            $_SESSION["_last"]=time();
            if(isset($_SESSION["after_login"])){  $go=$_SESSION["after_login"]; unset($_SESSION["after_login"]); header("Location:$go"); } else { header("Location:dashboard.php"); } exit();
        } else {$error="Incorrect password.";}
    } else {$error="No account found with that email.";}
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign In — Eventra</title>
<link rel="stylesheet" href="style.css">
<style>
.lw{min-height:100vh;display:grid;grid-template-columns:1.15fr .85fr}
@media(max-width:820px){.lw{grid-template-columns:1fr}.ll{display:none}}
.ll{position:relative;overflow:hidden;display:flex;flex-direction:column;
  justify-content:space-between;padding:52px;background:var(--bg2);
  border-right:1px solid var(--b2);z-index:0}
.ll::before{content:'';position:absolute;top:-160px;left:-110px;width:540px;height:540px;
  border-radius:50%;background:radial-gradient(circle,rgba(99,102,241,.15) 0%,transparent 62%);
  animation:blob 10s ease-in-out infinite;pointer-events:none}
.ll::after{content:'';position:absolute;bottom:-90px;right:-60px;width:320px;height:320px;
  border-radius:50%;background:radial-gradient(circle,rgba(16,185,129,.09) 0%,transparent 65%);
  animation:blob 13s ease-in-out infinite reverse;pointer-events:none}
.fp{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);border-radius:12px;
  padding:12px 15px;display:flex;align-items:center;gap:12px;position:relative;z-index:2}
.fi{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;
  justify-content:center;font-size:.88rem;flex-shrink:0}
.fn{font-size:1rem;font-weight:800;color:var(--ink);letter-spacing:-.02em;line-height:1}
.fs{font-size:.71rem;color:var(--ink3);margin-top:2px}
.lr{display:flex;align-items:center;justify-content:center;padding:52px 44px;z-index:1}
.lb{width:100%;max-width:370px}
.ev-logo{display:flex;align-items:center;gap:10px;font-size:1.22rem;font-weight:800;
  letter-spacing:-.04em;color:var(--ink);margin-bottom:36px}
.iw{position:relative}.iw input{padding-left:42px}
.ico{position:absolute;left:13px;top:50%;transform:translateY(-50%);font-size:.85rem;
  color:var(--ink3);pointer-events:none;line-height:1}
.orl{display:flex;align-items:center;gap:12px;font-size:.73rem;color:var(--ink4);margin:16px 0}
.orl::before,.orl::after{content:'';flex:1;height:1px;background:var(--b2)}
</style>
</head><body>
<div class="lw">
  <div class="ll">
    <div class="auth-brand" style="position:relative;z-index:2"><span class="nav-dot"></span>Eventra</div>
    <div style="position:relative;z-index:2">
      <div class="qt" id="qt"></div>
      <div class="qa" id="qa"></div>
      <div class="qd" id="qd"></div>
    </div>
    <div style="display:flex;flex-direction:column;gap:9px;position:relative;z-index:2">
      <div class="fp"><div class="fi" style="background:var(--abg);border:1px solid rgba(99,102,241,.2)">&#128197;</div><div><div class="fn">Event Management</div><div class="fs">Create, manage and track events end-to-end</div></div></div>
      <div class="fp"><div class="fi" style="background:var(--grnbg);border:1px solid rgba(16,185,129,.2)">&#9745;</div><div><div class="fn">Smart Attendance</div><div class="fs">QR scan or manual — anti-sharing protection</div></div></div>
      <div class="fp"><div class="fi" style="background:var(--ambbg);border:1px solid rgba(245,158,11,.2)">&#9733;</div><div><div class="fn">Feedback & Analytics</div><div class="fs">Collect feedback and export responses</div></div></div>
    </div>
  </div>
  <div class="lr">
    <div class="lb fu">
      <div class="ev-logo"><div class="ev-mark">E</div>Eventra</div>
      <div style="font-size:1.7rem;font-weight:800;letter-spacing:-.03em;margin-bottom:4px">Welcome back</div>
      <div style="font-size:.86rem;color:var(--ink3);margin-bottom:24px">Sign in to manage or attend events</div>
      <?php if($success):?><div class="alert al-s">&#10003; <?=htmlspecialchars($success)?></div><?php endif;?>
      <?php if($error):?><div class="alert al-d">&#9888; <?=htmlspecialchars($error)?></div><?php endif;?>
      <form method="post" novalidate>
        <div class="form-group"><label>Email Address</label>
          <div class="iw"><span class="ico">&#64;</span>
          <input type="email" name="email" value="<?=htmlspecialchars($_POST['email']??'')?>" placeholder="you@college.edu" required autofocus></div>
        </div>
        <div class="form-group"><label>Password</label>
          <div class="iw"><span class="ico">&#9679;&#9679;&#9679;</span>
          <input type="password" name="password" id="pwf" placeholder="Your password" required></div>
        </div>
        <div style="display:flex;align-items:center;gap:7px;margin:-3px 0 15px;font-size:.8rem;color:var(--ink3)">
          <input type="checkbox" id="sp" style="width:auto;accent-color:var(--a);cursor:pointer" onchange="document.getElementById('pwf').type=this.checked?'text':'password'">
          <label for="sp" style="cursor:pointer;margin:0">Show password</label>
        </div>
        <button type="submit" class="btn btn-go btn-full btn-lg"><span>Sign In &rarr;</span></button>
      </form>
      <div class="orl">or</div>
      <div style="text-align:center;font-size:.83rem;color:var(--ink3)">New to Eventra? <a href="register.php" style="color:var(--a2);font-weight:700">Create account</a></div>
    </div>
  </div>
</div>
<script>
const QQ=[
  {t:"Great events start with <em>great organisation.</em>",a:"Eventra Philosophy"},
  {t:"Every scan tells you<br>who showed up. <em>Every absence tells you more.</em>",a:"On Attendance"},
  {t:"Feedback is the shortest path<br>from <em>good to great.</em>",a:"On Improvement"},
  {t:"A QR code is the shortest path<br>between <em>a poster and a response.</em>",a:"On Reach"},
  {t:"Data without insight<br>is just <em>noise. Make it signal.</em>",a:"On Analytics"},
];
let qi=0;
function dots(){document.getElementById('qd').innerHTML=QQ.map((_,i)=>`<div class="qdot ${i===qi?'on':''}" onclick="goQ(${i})"></div>`).join('');}
function goQ(i){qi=i;const el=document.getElementById('qt');el.style.opacity='0';el.style.transform='translateY(10px)';setTimeout(()=>{el.innerHTML=QQ[qi].t;document.getElementById('qa').textContent=QQ[qi].a;el.style.opacity='1';el.style.transform='translateY(0)';dots();},230);}
goQ(0);setInterval(()=>goQ((qi+1)%QQ.length),4800);
</script>
</body></html>