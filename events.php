<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]); $role=$_SESSION["role"]??'participant';

// All published events with eligibility check
$events=$conn->query("
  SELECT e.*,
    COUNT(DISTINCT r.response_id) AS reg_cnt,
    fn_registration_open(e.event_id) AS reg_open,
    fn_user_eligible(e.event_id,$uid) AS eligible,
    (SELECT response_id FROM responses WHERE event_id=e.event_id AND user_id=$uid LIMIT 1) AS my_reg
  FROM events e
  LEFT JOIN responses r ON r.event_id=e.event_id
  WHERE e.status IN('published','ongoing','completed')
  GROUP BY e.event_id
  ORDER BY e.event_date DESC");

$TYPES=['all'=>'All','workshop'=>'Workshop','seminar'=>'Seminar','hackathon'=>'Hackathon','cultural'=>'Cultural','sports'=>'Sports','fest'=>'Fest','webinar'=>'Webinar','other'=>'Other'];
$filter=$_GET["type"]??'all';
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Browse Events — Eventra</title>
<link rel="stylesheet" href="style.css">
</head><body>
<?php include "navbar.php";?>
<div class="page-hdr"><div class="page-hdr-inner">
  <div><div class="page-eyebrow">Discover</div><h1>Browse Events</h1></div>
  <?php if($role==='organizer'):?><a href="create_event.php" class="btn btn-primary">+ New Event</a><?php endif;?>
</div></div>
<div class="page-wrap">
  <!-- Filter tabs -->
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:22px;z-index:1;position:relative">
    <?php foreach($TYPES as $tv=>$tl):?>
      <a href="?type=<?=$tv?>" class="btn btn-sm <?=$filter===$tv?'btn-primary':'btn-secondary'?>"><?=$tl?></a>
    <?php endforeach;?>
  </div>
  <div class="events-grid z1">
  <?php
  $count=0;
  $events->data_seek(0);
  while($ev=$events->fetch_assoc()){
    if($filter!=='all'&&$ev['event_type']!==$filter) continue;
    $count++;
    $c=$ev['banner_color']??'#6366f1';
    $isPast=strtotime($ev['event_date'])<strtotime(date('Y-m-d'));
  ?>
  <div class="ev-card fu">
    <div class="ev-card-bar" style="background:<?=htmlspecialchars($c)?>"></div>
    <div class="ev-card-meta">
      <span class="badge b-n"><?=ucfirst($ev['event_type'])?></span>
      <?php if($ev['status']==='completed'):?><span class="badge b-n">Completed</span>
      <?php elseif($ev['status']==='ongoing'):?><span class="badge b-g"><span class="dot-live"></span> Ongoing</span>
      <?php elseif($ev['reg_open']):?><span class="badge b-g">Open</span>
      <?php else:?><span class="badge b-y">Closed</span><?php endif;?>
      <?php if($ev['my_reg']):?><span class="badge b-a">&#10003; Registered</span><?php endif;?>
    </div>
    <div class="ev-card-title"><?=htmlspecialchars($ev['title'])?></div>
    <div class="ev-card-desc">
      <div>&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &nbsp;&#128336; <?=date('h:i A',strtotime($ev['start_time']))?></div>
      <div>&#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></div>
      <?php if($ev['reg_cnt']>0):?><div>&#128101; <?=$ev['reg_cnt']?> registered</div><?php endif;?>
    </div>
    <div class="ev-card-foot">
      <a href="event_detail.php?id=<?=$ev['event_id']?>" class="btn btn-primary btn-sm">View Details</a>
      <?php if($role==='participant'&&!$ev['my_reg']&&$ev['reg_open']&&$ev['eligible']):?>
        <a href="event_detail.php?id=<?=$ev['event_id']?>#register" class="btn btn-secondary btn-sm">Register</a>
      <?php endif;?>
    </div>
  </div>
  <?php }?>
  <?php if($count===0):?>
    <div class="card" style="grid-column:1/-1"><div class="card-body empty"><div class="empty-ico">&#128269;</div><h3>No events found</h3><p>Try a different filter.</p></div></div>
  <?php endif;?>
  </div>
</div>
<div style="height:60px"></div>
</body></html>