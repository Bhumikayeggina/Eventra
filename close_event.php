<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
if(!is_organizer($conn,$eid,$uid)){header("Location:dashboard.php");exit();}
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:dashboard.php");exit();}

if($_SERVER["REQUEST_METHOD"]==="POST"&&isset($_POST["confirm_close"])){
    // Call stored procedure to close sessions, mark absent, set status=completed
    $conn->query("CALL sp_close_event($eid,$uid,@msg)");
    // Fetch msg (procedure sets feedback_open in one UPDATE, so no trigger conflict)
    $row=$conn->query("SELECT @msg AS msg")->fetch_assoc();
    header("Location:event_detail.php?id=$eid&closed=1"); exit();
}
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Close Event — Eventra</title>
<link rel="stylesheet" href="style.css">
</head><body>
<?php include "navbar.php";?>
<div class="page-wrap" style="max-width:520px;padding-top:60px">
  <div class="card fu">
    <div style="height:4px;background:var(--amb);border-radius:var(--rlg) var(--rlg) 0 0"></div>
    <div class="card-body" style="text-align:center;padding:36px 32px">
      <div style="font-size:2.5rem;margin-bottom:16px">&#9209;</div>
      <h2 style="color:var(--ink);margin-bottom:8px">Close Event?</h2>
      <p style="color:var(--ink2);margin-bottom:6px;font-size:.9rem">You are closing:</p>
      <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:12px 16px;margin:16px 0;font-weight:700;color:var(--ink)">
        <?=htmlspecialchars($ev['title'])?>
      </div>
      <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:12px 16px;margin-bottom:20px;text-align:left;font-size:.85rem;color:var(--ink2)">
        <div style="margin-bottom:6px">&#9745; All active QR sessions will be closed</div>
        <div style="margin-bottom:6px">&#9745; Unmarked participants will be recorded as absent</div>
        <div style="margin-bottom:6px">&#9745; Event status will be set to <strong>Completed</strong></div>
        <?php if($ev['feedback_enabled']):?>
        <div style="color:var(--grn)">&#9733; Feedback form will open for attendees (24-hour window)</div>
        <?php else:?>
        <div style="color:var(--ink3)">&#9888; Feedback is not enabled for this event</div>
        <?php endif;?>
      </div>
      <div style="display:flex;gap:10px;justify-content:center">
        <a href="event_detail.php?id=<?=$eid?>" class="btn btn-secondary">Cancel</a>
        <form method="post">
          <button name="confirm_close" class="btn btn-primary">Confirm &amp; Close Event</button>
        </form>
      </div>
    </div>
  </div>
</div>
</body></html>