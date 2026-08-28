<?php
// scan_qr.php — URL embedded in attendance QR (for pre-registered participants)
session_start(); include "db.php";
$token=esc($conn,$_GET["token"]??'');
if(!$token){die("Invalid QR code.");}

if(!isset($_SESSION["user_id"])){
    $_SESSION["after_login"]="scan_qr.php?token=".urlencode($token);
    header("Location:login.php"); exit();
}
$uid=i($_SESSION["user_id"]);

// Call the stored procedure (marks in QR session)
$result=mark_qr_attendance($conn,$token,$uid);
[$status,$detail]=explode(':',$result,2);

// Also mark in the manual session so the roster is always in sync
if(in_array($status,['OK','ALREADY'])){
    $sess=$conn->query("SELECT event_id FROM attendance_sessions WHERE session_token='$token'")->fetch_assoc();
    if($sess){
        $eid=i($sess['event_id']);
        $manual=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
        if($manual){
            $msid=i($manual['session_id']);
            $conn->query("INSERT INTO attendance_records(session_id,event_id,user_id,status,marked_via,marked_at,marked_by)
              VALUES($msid,$eid,$uid,'present','qr',NOW(),$uid)
              ON DUPLICATE KEY UPDATE status='present',marked_via='qr',marked_at=NOW()");
        }
    }
}

$is_ok=in_array($status,['OK','ALREADY']);
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Attendance — Eventra</title>
<link rel="stylesheet" href="style.css">
</head><body>
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;position:relative;z-index:1">
  <div style="text-align:center;max-width:360px">
    <div style="font-size:4.5rem;margin-bottom:18px"><?=$is_ok?'✅':'❌'?></div>
    <div class="ev-mark" style="margin:0 auto 14px;width:42px;height:42px;font-size:.85rem">E</div>
    <h2 style="margin-bottom:8px"><?=$status==='OK'?'Attendance Marked!':($status==='ALREADY'?'Already Recorded':'Failed')?></h2>
    <p style="margin-bottom:24px;color:var(--ink2)"><?=htmlspecialchars($detail)?></p>
    <a href="dashboard.php" class="btn btn-primary">Go to Dashboard</a>
  </div>
</div>
</body></html>