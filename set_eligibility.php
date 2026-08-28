<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){header("Location:dashboard.php");exit();}
$uid=i($_SESSION["user_id"]); $eid=i($_GET["event_id"]??0);
if(!is_organizer($conn,$eid,$uid)){header("Location:dashboard.php");exit();}
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
$msg='';

if($_SERVER["REQUEST_METHOD"]==="POST"){
    $conn->query("DELETE FROM event_eligibility WHERE event_id=$eid");
    $roles=$_POST["rule_role"]??[];
    for($x=0;$x<count($roles);$x++){
        $rl=esc($conn,$roles[$x]??'');$br=esc($conn,$_POST["rule_branch"][$x]??'');
        $yr=i($_POST["rule_year"][$x]??0);$sc=esc($conn,$_POST["rule_section"][$x]??'');
        $sl=esc($conn,$_POST["rule_school"][$x]??'');$dg=esc($conn,$_POST["rule_designation"][$x]??'');
        $at=esc($conn,$_POST["rule_admin_title"][$x]??'');
        $rv=$rl?"'$rl'":"NULL";$bv=$br?"'$br'":"NULL";$yv=$yr?$yr:"NULL";$sv=$sc?"'$sc'":"NULL";
        $slv=$sl?"'$sl'":"NULL";$dgv=$dg?"'$dg'":"NULL";$atv=$at?"'$at'":"NULL";
        $conn->query("INSERT INTO event_eligibility(event_id,role_type,branch,year_of_study,section,school,designation,admin_title) VALUES($eid,$rv,$bv,$yv,$sv,$slv,$dgv,$atv)");
    }
    if(isset($_POST["gof"])){header("Location:form_builder.php?event_id=$eid");exit();}
    $msg="Rules saved."; header("Location:set_eligibility.php?event_id=$eid&saved=1"); exit();
}
$rules=[]; $rr=$conn->query("SELECT * FROM event_eligibility WHERE event_id=$eid ORDER BY eligibility_id");
while($r=$rr->fetch_assoc()) $rules[]=$r;
if(empty($rules)) $rules=[['role_type'=>'','branch'=>'','year_of_study'=>'','section'=>'','school'=>'','designation'=>'','admin_title'=>'']];
$total_u=(int)$conn->query("SELECT COUNT(*) AS c FROM users WHERE role='participant'")->fetch_assoc()['c'];
$elig_u=0; $uu=$conn->query("SELECT user_id FROM users WHERE role='participant'");
while($u=$uu->fetch_assoc()) if(db_fn($conn,"fn_user_eligible($eid,{$u['user_id']})")) $elig_u++;
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Eligibility — Eventra</title>
<link rel="stylesheet" href="style.css">
<style>
.elig-row{background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:16px;margin-bottom:12px}
.elig-fields{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-top:10px}
.elig-fields .form-group{margin-bottom:0}
.role-fw{display:none}.role-fw.v{display:contents}
</style>
</head><body>
<?php include "navbar.php";?>
<div class="page-hdr"><div class="page-hdr-inner">
  <div><div class="page-eyebrow">Event Setup</div><h1>Set Eligibility</h1><p style="margin-top:4px"><?=htmlspecialchars($ev['title'])?></p></div>
  <div class="flex-center gap8">
    <a href="event_detail.php?id=<?=$eid?>" class="btn btn-secondary btn-sm">&larr; Event</a>
    <a href="form_builder.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">Form Builder &rarr;</a>
  </div>
</div></div>
<div class="page-wrap" style="max-width:960px">
  <?php if(isset($_GET["saved"])):?><div class="alert al-s">&#10003; Rules saved.</div><?php endif;?>

  <div class="card fu fu1 mb16">
    <div class="card-body" style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px;text-align:center;padding:18px">
      <div><div style="font-size:2rem;font-weight:800;color:var(--ink);letter-spacing:-.04em"><?=$total_u?></div><div class="kpi-l">Total Participants</div></div>
      <div><div style="font-size:2rem;font-weight:800;color:var(--a2);letter-spacing:-.04em"><?=$elig_u?></div><div class="kpi-l">Currently Eligible</div></div>
      <div><div style="font-size:2rem;font-weight:800;color:var(--grn);letter-spacing:-.04em"><?=$total_u>0?round($elig_u/$total_u*100):0?>%</div><div class="kpi-l">Coverage</div></div>
    </div>
    <div class="card-footer" style="background:var(--bg2)"><div class="prog-bar" style="flex:1;height:5px"><div class="prog-fill" style="width:<?=$total_u>0?min(100,round($elig_u/$total_u*100)):0?>%"></div></div></div>
  </div>

  <div class="alert al-i">&#8505; Each block is a rule. A participant qualifies if they match <strong>at least one</strong>. Leave all fields blank = open to everyone.</div>

  <div class="card fu fu2">
    <div class="card-header"><h3>Rules</h3><button type="button" class="btn btn-secondary btn-sm" onclick="addRule()">+ Add Rule</button></div>
    <div class="card-body">
      <form method="post" id="ef">
        <div id="rc">
          <?php foreach($rules as $idx=>$rule):?>
          <div class="elig-row" id="er<?=$idx?>">
            <div class="flex-between"><div style="font-weight:700;color:var(--ink);font-size:.88rem">Rule Block <?=$idx+1?></div>
              <button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.elig-row').remove()">&#10005; Remove</button></div>
            <div class="elig-fields">
              <div class="form-group" style="grid-column:1/-1"><label>Role</label>
                <select name="rule_role[]" onchange="setRole(this)">
                  <option value="">Any role</option>
                  <option value="student" <?=$rule['role_type']==='student'?'selected':''?>>Student</option>
                  <option value="faculty" <?=$rule['role_type']==='faculty'?'selected':''?>>Faculty</option>
                  <option value="administration" <?=$rule['role_type']==='administration'?'selected':''?>>Administration</option>
                </select></div>
              <div class="role-fw <?=$rule['role_type']==='student'||$rule['role_type']===''?'v':''?>" data-r="student,">
                <div class="form-group"><label>Branch</label><select name="rule_branch[]"><option value="">Any</option>
                  <?php foreach($BRANCHES as $b):?><option value="<?=$b?>" <?=$rule['branch']===$b?'selected':''?>><?=$b?></option><?php endforeach;?></select></div>
                <div class="form-group"><label>Year</label><select name="rule_year[]"><option value="">Any</option>
                  <?php foreach([2026,2027,2028,2029] as $y):?><option value="<?=$y?>" <?=$rule['year_of_study']==$y?'selected':''?>><?=$y?></option><?php endforeach;?></select></div>
                <div class="form-group"><label>Section</label><input type="text" name="rule_section[]" value="<?=htmlspecialchars($rule['section']??'')?>" placeholder="Any"></div>
              </div>
              <div class="role-fw <?=$rule['role_type']==='faculty'?'v':''?>" data-r="faculty">
                <div class="form-group"><label>School</label><select name="rule_school[]"><option value="">Any</option>
                  <?php foreach($SCHOOLS as $s):?><option value="<?=htmlspecialchars($s)?>" <?=$rule['school']===$s?'selected':''?>><?=htmlspecialchars($s)?></option><?php endforeach;?></select></div>
                <div class="form-group"><label>Designation</label><select name="rule_designation[]"><option value="">Any</option>
                  <?php foreach($DESIGNATIONS as $d):?><option value="<?=htmlspecialchars($d)?>" <?=$rule['designation']===$d?'selected':''?>><?=htmlspecialchars($d)?></option><?php endforeach;?></select></div>
              </div>
              <div class="role-fw <?=$rule['role_type']==='administration'?'v':''?>" data-r="administration">
                <div class="form-group"><label>Title</label><select name="rule_admin_title[]"><option value="">Any</option>
                  <?php foreach($ADMIN_TITLES as $t):?><option value="<?=htmlspecialchars($t)?>" <?=$rule['admin_title']===$t?'selected':''?>><?=htmlspecialchars($t)?></option><?php endforeach;?></select></div>
              </div>
            </div>
          </div>
          <?php endforeach;?>
        </div>
        <div class="divider"></div>
        <div class="flex-between">
          <button type="submit" name="save" class="btn btn-secondary">&#128190; Save Rules</button>
          <button type="submit" name="gof" value="1" class="btn btn-primary btn-lg">Next: Build Form &rarr;</button>
        </div>
      </form>
    </div>
  </div>
</div>
<div style="height:60px"></div>
<script>
const BR=<?=json_encode($BRANCHES)?>;const SC=<?=json_encode($SCHOOLS)?>;
const DG=<?=json_encode($DESIGNATIONS)?>;const AT=<?=json_encode($ADMIN_TITLES)?>;
let rc=<?=count($rules)?>;
function setRole(sel){const rw=sel.closest('.elig-row');const v=sel.value;
  rw.querySelectorAll('.role-fw').forEach(w=>{const rs=w.dataset.r.split(',').filter(Boolean);w.classList.toggle('v',v===''||rs.includes(v));});}
function addRule(){const i=rc++;const d=document.createElement('div');d.className='elig-row';d.id='er'+i;
  d.innerHTML=`<div class="flex-between"><div style="font-weight:700;color:var(--ink);font-size:.88rem">Rule Block ${i+1}</div><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('.elig-row').remove()">&#10005; Remove</button></div>
  <div class="elig-fields">
    <div class="form-group" style="grid-column:1/-1"><label>Role</label><select name="rule_role[]" onchange="setRole(this)"><option value="">Any role</option><option value="student">Student</option><option value="faculty">Faculty</option><option value="administration">Administration</option></select></div>
    <div class="role-fw v" data-r="student,"><div class="form-group"><label>Branch</label><select name="rule_branch[]"><option value="">Any</option>${BR.map(b=>`<option>${b}</option>`).join('')}</select></div><div class="form-group"><label>Year</label><select name="rule_year[]"><option value="">Any</option><option>2026</option><option>2027</option><option>2028</option><option>2029</option></select></div><div class="form-group"><label>Section</label><input type="text" name="rule_section[]" placeholder="Any"></div></div>
    <div class="role-fw" data-r="faculty"><div class="form-group"><label>School</label><select name="rule_school[]"><option value="">Any</option>${SC.map(s=>`<option>${s}</option>`).join('')}</select></div><div class="form-group"><label>Designation</label><select name="rule_designation[]"><option value="">Any</option>${DG.map(d=>`<option>${d}</option>`).join('')}</select></div></div>
    <div class="role-fw" data-r="administration"><div class="form-group"><label>Title</label><select name="rule_admin_title[]"><option value="">Any</option>${AT.map(t=>`<option>${t}</option>`).join('')}</select></div></div>
  </div>`;
  document.getElementById('rc').appendChild(d);d.scrollIntoView({behavior:'smooth',block:'nearest'});}
</script>
</body></html>