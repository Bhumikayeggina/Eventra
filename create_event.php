<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){header("Location:dashboard.php");exit();}
$uid=i($_SESSION["user_id"]); $errors=[];
$colors=['#6366f1','#8b5cf6','#06b6d4','#10b981','#f59e0b','#dc2626','#db2777','#ea580c'];

if($_SERVER["REQUEST_METHOD"]==="POST"){
    $title=esc($conn,$_POST["title"]??'');
    $desc=esc($conn,$_POST["description"]??'');
    $type=in_array($_POST["event_type"]??'',EVENT_TYPES)?$_POST["event_type"]:'other';
    $venue=esc($conn,$_POST["venue"]??'');
    $edate=esc($conn,$_POST["event_date"]??'');
    $stime=esc($conn,$_POST["start_time"]??'');
    $etime=esc($conn,$_POST["end_time"]??'');
    $color=esc($conn,$_POST["banner_color"]??$colors[0]);
    $maxr=i($_POST["max_registrations"]??0);
    $reg_open=isset($_POST["registration_open"])?1:0;
    $reg_dl=esc($conn,$_POST["registration_deadline"]??'');
    $att_mode=in_array($_POST["attendance_mode"]??'',['qr','manual','both'])?$_POST["attendance_mode"]:'manual';
    $walkin=isset($_POST["allow_walkin"])?1:0;
    $fb=isset($_POST["feedback_enabled"])?1:0;
    $req_reg=isset($_POST["requires_registration"])?1:0;
    $status=isset($_POST["publish"])?'published':'draft';

    if(!$title) $errors[]="Event title is required.";
    if(!$edate) $errors[]="Event date is required.";
    if(!$stime) $errors[]="Start time is required.";

    if(!$errors){
        $mv=$maxr>0?$maxr:"NULL";
        $rdv=$reg_dl?"'$reg_dl'":"NULL";
        $etv=$etime?"'$etime'":"NULL";
        $conn->query("INSERT INTO events
          (title,description,event_type,venue,event_date,start_time,end_time,banner_color,
           requires_registration,registration_open,registration_deadline,max_registrations,
           attendance_mode,allow_walkin,feedback_enabled,status,created_by)
          VALUES('$title','$desc','$type','$venue','$edate','$stime',$etv,'$color',
                 $req_reg,$reg_open,$rdv,$mv,'$att_mode',$walkin,$fb,'$status',$uid)");
        $eid=$conn->insert_id;
        $conn->query("INSERT INTO event_organizers(event_id,user_id,role) VALUES($eid,$uid,'primary')");
        // Auto-create registration form
        $ftitle=esc($conn,$title.' Registration');
        $conn->query("INSERT INTO forms(event_id,form_title) VALUES($eid,'$ftitle')");
        header("Location:event_detail.php?id=$eid&new=1"); exit();
    }
}
$sel_color=$_POST["banner_color"]??$colors[0];
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Event — Eventra</title>
<link rel="stylesheet" href="style.css">
<style>
.mode-cards{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
@media(max-width:600px){.mode-cards{grid-template-columns:1fr}}
.mc{border:1.5px solid var(--b2);border-radius:var(--r);padding:13px;cursor:pointer;transition:all .16s;background:var(--sf);position:relative}
.mc:hover{border-color:var(--b3)}.mc.on{border-color:var(--a);background:var(--abg);box-shadow:0 0 0 1px var(--a)}
.mc input[type=radio]{display:none}
.mc-chk{position:absolute;top:9px;right:9px;width:17px;height:17px;border-radius:50%;background:var(--a);display:flex;align-items:center;justify-content:center;font-size:.58rem;color:#fff;opacity:0;transition:opacity .16s}
.mc.on .mc-chk{opacity:1}
.cw-row{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:4px}
input[type=color].wheel{width:36px;height:36px;border-radius:50%;border:2px solid var(--b2);padding:2px;cursor:pointer;background:none;-webkit-appearance:none}
input[type=color].wheel::-webkit-color-swatch-wrapper{padding:0;border-radius:50%}
input[type=color].wheel::-webkit-color-swatch{border:none;border-radius:50%}
</style>
</head><body>
<?php include "navbar.php";?>
<div class="page-hdr"><div class="page-hdr-inner">
  <div><div class="page-eyebrow">New Event</div><h1>Create Event</h1></div>
</div></div>
<div class="page-wrap" style="max-width:860px">
  <?php foreach($errors as $e):?><div class="alert al-d">&#9888; <?=htmlspecialchars($e)?></div><?php endforeach;?>
  <div class="card fu">
    <div class="card-body">
      <form method="post" novalidate>
        <div class="form-group"><label>Event Title *</label>
          <input type="text" name="title" value="<?=htmlspecialchars($_POST['title']??'')?>" placeholder="e.g. Annual Tech Fest 2025" required autofocus></div>
        <div class="form-group"><label>Description</label>
          <textarea name="description" rows="3" placeholder="What is this event about?"><?=htmlspecialchars($_POST['description']??'')?></textarea></div>
        <div class="three-col">
          <div class="form-group"><label>Event Type</label>
            <select name="event_type"><?php foreach(EVENT_TYPES as $t):?>
              <option value="<?=$t?>" <?=(($_POST['event_type']??'other')===$t)?'selected':''?>><?=ucfirst($t)?></option>
            <?php endforeach;?></select></div>
          <div class="form-group"><label>Venue / Location</label>
            <input type="text" name="venue" value="<?=htmlspecialchars($_POST['venue']??'')?>" placeholder="Hall A, Block 2…"></div>
          <div class="form-group"><label>Max Registrations</label>
            <input type="number" name="max_registrations" min="1" value="<?=htmlspecialchars($_POST['max_registrations']??'')?>" placeholder="Unlimited"></div>
        </div>
        <div class="three-col">
          <div class="form-group"><label>Event Date *</label>
            <input type="date" name="event_date" value="<?=htmlspecialchars($_POST['event_date']??'')?>" required></div>
          <div class="form-group"><label>Start Time *</label>
            <input type="time" name="start_time" value="<?=htmlspecialchars($_POST['start_time']??'')?>" required></div>
          <div class="form-group"><label>End Time</label>
            <input type="time" name="end_time" value="<?=htmlspecialchars($_POST['end_time']??'')?>"></div>
        </div>
        <div class="two-col">
          <div class="form-group"><label>Registration Deadline</label>
            <input type="datetime-local" name="registration_deadline" value="<?=htmlspecialchars($_POST['registration_deadline']??'')?>"></div>
          <div class="form-group"><label>Event Color</label>
            <div class="cw-row">
              <input type="color" class="wheel" id="cwi" value="<?=htmlspecialchars($sel_color)?>" oninput="pickW(this.value)">
              <div class="swatches"><?php foreach($colors as $c):?>
                <div class="swatch <?=$sel_color===$c?'on':''?>" style="background:<?=$c?>" onclick="pickC('<?=$c?>')"></div>
              <?php endforeach;?></div>
            </div>
            <input type="hidden" name="banner_color" id="bcv" value="<?=htmlspecialchars($sel_color)?>">
          </div>
        </div>

        <!-- Attendance mode -->
        <div class="form-group"><label>Attendance Mode</label>
          <div class="mode-cards">
            <?php foreach(ATT_MODES as $mv=>$ml):?>
            <label class="mc <?=(($_POST['attendance_mode']??'manual')===$mv)?'on':''?>" onclick="pickM('<?=$mv?>',this)">
              <input type="radio" name="attendance_mode" value="<?=$mv?>" <?=(($_POST['attendance_mode']??'manual')===$mv)?'checked':''?>>
              <div class="mc-chk">&#10003;</div>
              <div style="font-size:.88rem;font-weight:700;color:var(--ink);margin-bottom:3px"><?=$ml?></div>
              <div style="font-size:.74rem;color:var(--ink3)"><?=match($mv){'qr'=>'Participants scan a QR code','manual'=>'Organizer marks manually','both'=>'Either method works'}?></div>
            </label>
            <?php endforeach;?>
          </div>
        </div>

        <!-- Checkboxes -->
        <div style="display:flex;flex-direction:column;gap:10px;padding:14px;background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);margin-bottom:16px">
          <?php $opts=[['requires_registration','Requires prior registration (participants must sign up beforehand)'],['registration_open','Registration currently open'],['allow_walkin','Allow walk-in attendance (no pre-registration needed — QR collects details on the spot)'],['feedback_enabled','Enable post-event feedback form (auto-created with default questions)']];
          foreach($opts as [$n,$l]):?>
          <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin:0">
            <input type="checkbox" name="<?=$n?>" style="width:16px;height:16px;accent-color:var(--a);margin-top:2px;flex-shrink:0" <?=isset($_POST[$n])||$n==='requires_registration'||$n==='registration_open'?'checked':''?>>
            <span style="font-size:.87rem;color:var(--ink2)"><?=$l?></span>
          </label>
          <?php endforeach;?>
        </div>

        <div class="divider"></div>
        <div class="flex-between">
          <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
          <div class="flex-center gap8">
            <button type="submit" name="draft" class="btn btn-secondary">Save as Draft</button>
            <button type="submit" name="publish" class="btn btn-primary btn-lg">Publish Event &rarr;</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>
<div style="height:60px"></div>
<script>
function pickC(c){document.getElementById('bcv').value=c;document.getElementById('cwi').value=c;document.querySelectorAll('.swatch').forEach(s=>s.classList.toggle('on',s.style.background===c));}
function pickW(c){document.getElementById('bcv').value=c;document.querySelectorAll('.swatch').forEach(s=>s.classList.remove('on'));}
function pickM(v,el){document.querySelectorAll('.mc').forEach(m=>m.classList.remove('on'));el.classList.add('on');document.querySelector('input[name=attendance_mode][value='+v+']').checked=true;}
</script>
</body></html>