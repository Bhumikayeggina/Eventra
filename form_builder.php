<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){header("Location:dashboard.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
if(!is_organizer($conn,$eid,$uid)){header("Location:dashboard.php");exit();}
$ev=$conn->query("SELECT * FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev){header("Location:dashboard.php");exit();}
$color=$ev['banner_color']??'#6366f1';

$fr=$conn->query("SELECT * FROM forms WHERE event_id=$eid")->fetch_assoc();
if(!$fr){
    $ft=esc($conn,$ev['title'].' Registration');
    $conn->query("INSERT INTO forms(event_id,form_title) VALUES($eid,'$ft')");
    $fid=$conn->insert_id;
    $fr=['form_id'=>$fid,'form_title'=>$ev['title'].' Registration','form_desc'=>'','banner_color'=>null,'allow_anonymous'=>0];
} else { $fid=i($fr['form_id']); }

$msg=''; $err='';

// ── Save form settings ────────────────────────────────────────
if(isset($_POST["save_settings"])){
    $ft=esc($conn,$_POST["form_title"]??'');
    $fd=esc($conn,$_POST["form_desc"]??'');
    $fc=esc($conn,$_POST["form_banner_color"]??'');
    $anon=isset($_POST["allow_anonymous"])?1:0;
    $conn->query("UPDATE forms SET form_title='$ft',form_desc='$fd',banner_color='$fc',allow_anonymous=$anon WHERE form_id=$fid");
    $fr=$conn->query("SELECT * FROM forms WHERE form_id=$fid")->fetch_assoc();
    $msg="Form settings saved.";
}

// ── Delete question ───────────────────────────────────────────
if(isset($_GET["del"])){
    $qid=i($_GET["del"]);
    $conn->query("DELETE FROM question_options WHERE question_id=$qid");
    $conn->query("DELETE FROM form_questions WHERE question_id=$qid AND form_id=$fid");
    header("Location:form_builder.php?event_id=$eid"); exit();
}

// ── Add question ──────────────────────────────────────────────
if($_SERVER["REQUEST_METHOD"]==="POST"&&!isset($_POST["save_settings"])){
    $valid=['text','paragraph','mcq','checkbox','rating','dropdown','date','time','number','email','phone','section_break'];
    $qt=esc($conn,$_POST["question"]??'');
    $tp=in_array($_POST["type"]??'',$valid)?$_POST["type"]:'text';
    $rq=isset($_POST["req"])?1:0;
    $ph=esc($conn,$_POST["placeholder"]??'');
    $ht=esc($conn,$_POST["helper_text"]??'');
    $vr=esc($conn,$_POST["visible_roles"]??'');
    $vmin=esc($conn,$_POST["val_min"]??'');
    $vmax=esc($conn,$_POST["val_max"]??'');
    $vrx=esc($conn,$_POST["val_regex"]??'');
    $valj='';
    if($vmin!==''||$vmax!==''||$vrx){
        $va=[];
        if($vmin!=='') $va['min']=$vmin;
        if($vmax!=='') $va['max']=$vmax;
        if($vrx) $va['regex']=$vrx;
        $valj=esc($conn,json_encode($va));
    }
    if(!$qt&&$tp!=='section_break'){$err="Question text is required.";}
    else{
        if($tp==='section_break'&&!$qt) $qt='---';
        $ord=(int)$conn->query("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM form_questions WHERE form_id=$fid")->fetch_assoc()['n'];
        $conn->query("INSERT INTO form_questions(form_id,question_text,question_type,is_required,sort_order,placeholder,helper_text,validation,visible_roles)
          VALUES($fid,'$qt','$tp',$rq,$ord,'$ph','$ht','$valj','$vr')");
        $qnew=$conn->insert_id;
        if(in_array($tp,['mcq','checkbox','dropdown'])){
            $os=0;
            foreach($_POST["opts"]??[] as $o){
                $o=esc($conn,$o);
                if($o!==''){$conn->query("INSERT INTO question_options(question_id,option_text,sort_order) VALUES($qnew,'$o',$os)");$os++;}
            }
        }
        $msg="Question added.";
    }
}

// ── Load questions ────────────────────────────────────────────
$qs=$conn->query("SELECT * FROM form_questions WHERE form_id=$fid ORDER BY sort_order,question_id");
$qlist=[];
while($q=$qs->fetch_assoc()){
    $oo=$conn->query("SELECT option_text FROM question_options WHERE question_id={$q['question_id']} ORDER BY sort_order");
    $q['opts']=[];
    while($o=$oo->fetch_assoc()) $q['opts'][]=$o['option_text'];
    $qlist[]=$q;
}

$TLABELS=['text'=>'Short Text','paragraph'=>'Paragraph','mcq'=>'Multiple Choice',
          'checkbox'=>'Checkboxes','rating'=>'Rating 1-5','dropdown'=>'Dropdown',
          'date'=>'Date','time'=>'Time','number'=>'Number','email'=>'Email',
          'phone'=>'Phone','section_break'=>'Section Break'];
$TICONS=['text'=>'T','paragraph'=>'&#182;','mcq'=>'&#9673;','checkbox'=>'&#9745;',
         'rating'=>'&#9733;','dropdown'=>'&#9660;','date'=>'&#128197;','time'=>'&#128336;',
         'number'=>'#','email'=>'@','phone'=>'&#9742;','section_break'=>'&#9472;'];
$TCOLORS=['text'=>'#6366f1','paragraph'=>'#8b5cf6','mcq'=>'#10b981','checkbox'=>'#06b6d4',
          'rating'=>'#f59e0b','dropdown'=>'#818cf8','date'=>'#ec4899','time'=>'#0891b2',
          'number'=>'#059669','email'=>'#d97706','phone'=>'#ea580c','section_break'=>'#6b7280'];

$proto=(isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on')?'https':'http';
$form_url=$proto.'://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['PHP_SELF']),'/').'/'.'scan_form.php?event_id='.$eid;
$fc=$fr['banner_color']??$color;
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Form Builder — <?=htmlspecialchars($ev['title'])?></title>
<link rel="stylesheet" href="style.css">
<style>
.fb-grid{display:grid;grid-template-columns:1fr 330px;gap:22px;align-items:start}
@media(max-width:820px){.fb-grid{grid-template-columns:1fr}}
.tg{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:4px}
.to{padding:8px 10px;background:var(--bg2);border:1.5px solid var(--b2);border-radius:var(--r);
  cursor:pointer;display:flex;align-items:center;gap:7px;font-size:.78rem;color:var(--ink2);
  font-weight:600;transition:all .14s;user-select:none}
.to:hover{border-color:var(--b3);color:var(--ink)}
.to.on{border-color:var(--tc,#6366f1);background:color-mix(in srgb,var(--tc,#6366f1) 10%,transparent);color:var(--ink)}
.ti{width:24px;height:24px;border-radius:6px;background:var(--sf3);display:flex;align-items:center;
  justify-content:center;font-size:.7rem;font-weight:800;flex-shrink:0;transition:all .14s}
.to.on .ti{background:var(--tc,#6366f1);color:#fff}
.q-item{background:var(--sf);border:1px solid var(--b);border-radius:var(--r);padding:13px 16px;
  display:flex;align-items:flex-start;gap:12px;margin-bottom:8px;transition:border-color .14s}
.q-item:hover{border-color:var(--b2)}
.q-num{width:26px;height:26px;border-radius:7px;font-size:.7rem;font-weight:800;
  display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px}
.q-del{background:none;border:none;color:var(--ink4);cursor:pointer;font-size:.93rem;
  padding:3px 7px;border-radius:6px;transition:all .13s;flex-shrink:0}
.q-del:hover{background:var(--redbg);color:var(--red)}
.val-sec{background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:12px;margin-top:8px;display:none}
.val-sec.open{display:block}
.ss-strip{display:flex;gap:0;border:1px solid var(--b);border-radius:var(--r);overflow:hidden;margin-bottom:16px}
.sss{flex:1;text-align:center;padding:10px 6px;border-right:1px solid var(--b);background:var(--bg2)}
.sss:last-child{border-right:none}
.sss-n{font-size:1.3rem;font-weight:800;color:var(--ink);letter-spacing:-.02em;line-height:1}
.sss-l{font-size:.61rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px}
.url-chip{background:var(--bg2);border:1px solid var(--b2);border-radius:8px;padding:8px 10px;
  font-size:.7rem;color:var(--ink3);word-break:break-all;line-height:1.5;cursor:pointer;transition:background .14s}
.url-chip:hover{background:var(--sf2)}
input[type=color].wheel{width:34px;height:34px;border-radius:50%;border:2px solid var(--b2);
  padding:2px;cursor:pointer;background:none;-webkit-appearance:none}
input[type=color].wheel::-webkit-color-swatch-wrapper{padding:0;border-radius:50%}
input[type=color].wheel::-webkit-color-swatch{border:none;border-radius:50%}
</style>
</head><body>
<?php include "navbar.php";?>
<div style="height:4px;background:<?=htmlspecialchars($fc)?>;box-shadow:0 0 14px <?=htmlspecialchars($fc)?>55;position:relative;z-index:1"></div>
<div class="page-hdr">
  <div class="page-hdr-inner">
    <div>
      <div class="page-eyebrow">Form Builder</div>
      <h1>Build Registration Form</h1>
      <p style="margin-top:4px;color:var(--ink2)"><?=htmlspecialchars($ev['title'])?></p>
    </div>
    <div class="flex-center gap8 flex-wrap">
      <a href="event_detail.php?id=<?=$eid?>" class="btn btn-ghost btn-sm">&larr; Event</a>
      <a href="set_eligibility.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128101; Eligibility</a>
      <a href="results.php?event_id=<?=$eid?>" class="btn btn-secondary btn-sm">&#128202; Results</a>
    </div>
  </div>
</div>
<div class="page-wrap" style="max-width:1060px">
  <?php if($msg):?><div class="alert al-s fu">&#10003; <?=htmlspecialchars($msg)?></div><?php endif;?>
  <?php if($err):?><div class="alert al-d fu">&#9888; <?=htmlspecialchars($err)?></div><?php endif;?>

  <!-- Form settings collapsible -->
  <div class="card fu mb16">
    <div class="card-header" style="cursor:pointer" onclick="this.nextElementSibling.classList.toggle('hidden')">
      <h3>&#9881; Form Settings & Appearance</h3>
      <span class="text-xs text-muted">Click to expand</span>
    </div>
    <div class="card-body hidden">
      <form method="post">
        <input type="hidden" name="save_settings" value="1">
        <div class="two-col">
          <div class="form-group"><label>Form Title</label>
            <input type="text" name="form_title" value="<?=htmlspecialchars($fr['form_title']??'')?>"></div>
          <div class="form-group">
            <label>Form Banner Color</label>
            <div style="display:flex;align-items:center;gap:9px;margin-top:4px">
              <input type="color" class="wheel" name="form_banner_color" id="fbc" value="<?=htmlspecialchars($fc)?>"
                     oninput="document.querySelector('.form-bar').style.background=this.value">
              <div class="swatches">
                <?php foreach(['#6366f1','#8b5cf6','#06b6d4','#10b981','#f59e0b','#dc2626','#db2777','#ea580c'] as $sc):?>
                  <div class="swatch" style="background:<?=$sc?>" onclick="document.getElementById('fbc').value='<?=$sc?>';document.querySelector('.form-bar').style.background='<?=$sc?>'"></div>
                <?php endforeach;?>
              </div>
            </div>
          </div>
        </div>
        <div class="form-group"><label>Form Description</label>
          <textarea name="form_desc" rows="2" placeholder="Instructions for participants…"><?=htmlspecialchars($fr['form_desc']??'')?></textarea></div>
        <label style="display:flex;align-items:center;gap:9px;margin-bottom:14px;cursor:pointer">
          <input type="checkbox" name="allow_anonymous" style="width:16px;height:16px;accent-color:var(--a)" <?=$fr['allow_anonymous']?'checked':''?>>
          <span style="font-size:.87rem;color:var(--ink2)">Allow anonymous fill (no login required — for walk-in QR)</span>
        </label>
        <button type="submit" class="btn btn-secondary btn-sm">Save Settings</button>
      </form>
    </div>
  </div>

  <!-- Stats strip -->
  <?php if(count($qlist)>0):?>
  <div class="ss-strip fu">
    <div class="sss"><div class="sss-n"><?=count($qlist)?></div><div class="sss-l">Questions</div></div>
    <div class="sss"><div class="sss-n"><?=count(array_filter($qlist,fn($q)=>$q['is_required']))?></div><div class="sss-l">Required</div></div>
    <div class="sss"><div class="sss-n"><?=count(array_unique(array_column($qlist,'question_type')))?></div><div class="sss-l">Types Used</div></div>
    <div class="sss"><div class="sss-n"><?=array_sum(array_map(fn($q)=>count($q['opts']),$qlist))?></div><div class="sss-l">Options Total</div></div>
    <div class="sss"><div class="sss-n"><?=(int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE event_id=$eid")->fetch_assoc()['c']?></div><div class="sss-l">Responses</div></div>
  </div>
  <?php endif;?>

  <div class="fb-grid">
    <!-- Left: question list -->
    <div>
      <div class="flex-between mb16 fu"><h2>Questions <span style="font-size:.82rem;font-weight:400;color:var(--ink3)">(<?=count($qlist)?>)</span></h2></div>
      <?php if(empty($qlist)):?>
      <div class="card fu fu1"><div class="card-body" style="text-align:center;padding:50px 20px">
        <div style="font-size:2.5rem;margin-bottom:12px">&#128221;</div>
        <h3 style="color:var(--ink2);margin-bottom:6px">No questions yet</h3>
        <p>Add questions using the panel on the right.</p>
      </div></div>
      <?php else:?>
      <div class="fu">
        <?php foreach($qlist as $ix=>$q):
          $tc=$TCOLORS[$q['question_type']]??'#6366f1';
          $isSec=$q['question_type']==='section_break';
        ?>
        <?php if($isSec):?>
        <div style="background:var(--bg2);border:1px dashed var(--b2);border-radius:var(--r);padding:10px 16px;display:flex;align-items:center;gap:12px;margin-bottom:8px">
          <div style="flex:1;border-top:1px dashed var(--b2);position:relative">
            <span style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:var(--bg2);padding:0 10px;font-size:.78rem;font-weight:700;color:var(--ink3)"><?=htmlspecialchars($q['question_text']!=='---'?$q['question_text']:'Section Break')?></span>
          </div>
          <button class="q-del" onclick="if(confirm('Delete?'))location='form_builder.php?event_id=<?=$eid?>&del=<?=$q['question_id']?>'">&#10005;</button>
        </div>
        <?php else:?>
        <div class="q-item" style="border-left:3px solid <?=$tc?>">
          <div class="q-num" style="background:<?=$tc?>22;color:<?=$tc?>"><?=$ix+1?></div>
          <div style="flex:1;min-width:0">
            <div style="font-size:.91rem;font-weight:600;color:var(--ink);margin-bottom:4px"><?=htmlspecialchars($q['question_text'])?></div>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
              <span style="padding:2px 8px;border-radius:100px;font-size:.67rem;font-weight:700;background:<?=$tc?>18;color:<?=$tc?>"><?=$TICONS[$q['question_type']]??''?> <?=$TLABELS[$q['question_type']]??$q['question_type']?></span>
              <?php if(!empty($q['opts'])):?><span class="text-xs text-muted"><?=count($q['opts'])?> options</span><?php endif;?>
              <?php if(!$q['is_required']):?><span class="text-xs text-muted">&#183; Optional</span><?php endif;?>
              <?php if($q['helper_text']):?><span class="text-xs text-muted">&#183; Has hint</span><?php endif;?>
              <?php if($q['visible_roles']):?><span style="font-size:.67rem;color:var(--amb)">&#183; <?=htmlspecialchars($q['visible_roles'])?> only</span><?php endif;?>
              <?php if($q['validation']):?><span style="font-size:.67rem;color:var(--grn)">&#183; Validated</span><?php endif;?>
            </div>
          </div>
          <button class="q-del" onclick="if(confirm('Delete this question?'))location='form_builder.php?event_id=<?=$eid?>&del=<?=$q['question_id']?>'" title="Delete">&#10005;</button>
        </div>
        <?php endif;?>
        <?php endforeach;?>
      </div>
      <?php endif;?>
    </div>

    <!-- Right: add panel -->
    <div style="position:sticky;top:74px">
      <div class="card fu fu1">
        <div class="card-header"><h3>&#10133; Add Question</h3></div>
        <div class="card-body" style="max-height:80vh;overflow-y:auto">
          <form method="post" novalidate>
            <div class="form-group">
              <label>Question Text *</label>
              <input type="text" name="question" placeholder="Type your question…" required>
            </div>
            <div class="form-group">
              <label>Type</label>
              <div class="tg">
                <?php foreach($TLABELS as $tv=>$tl):?>
                <div class="to <?=$tv==='text'?'on':''?>" style="--tc:<?=$TCOLORS[$tv]?>" onclick="setT('<?=$tv?>',this,'<?=$TCOLORS[$tv]?>')">
                  <div class="ti" id="ti_<?=$tv?>"><?=$TICONS[$tv]??'?'?></div>
                  <span><?=$tl?></span>
                </div>
                <?php endforeach;?>
              </div>
              <input type="hidden" name="type" id="ti" value="text">
            </div>
            <div class="form-group" id="ph_g">
              <label>Placeholder <span style="color:var(--ink4);font-weight:400;text-transform:none;font-size:.77rem;letter-spacing:0">(optional)</span></label>
              <input type="text" name="placeholder" placeholder="Hint inside the input">
            </div>
            <div class="form-group" id="ht_g">
              <label>Helper Text <span style="color:var(--ink4);font-weight:400;text-transform:none;font-size:.77rem;letter-spacing:0">(shown below)</span></label>
              <input type="text" name="helper_text" placeholder="e.g. Please enter full name as per ID">
            </div>
            <div id="opts_g" style="display:none" class="form-group">
              <label>Options</label>
              <div id="opts_list">
                <input type="text" name="opts[]" placeholder="Option 1" class="mb8">
                <input type="text" name="opts[]" placeholder="Option 2" class="mb8">
                <input type="text" name="opts[]" placeholder="Option 3" class="mb8">
                <input type="text" name="opts[]" placeholder="Option 4" class="mb8">
              </div>
              <button type="button" class="btn btn-ghost btn-sm mt8" onclick="addOpt()">+ Add option</button>
            </div>
            <div id="rating_h" class="alert al-w" style="display:none;margin-bottom:10px;font-size:.79rem">&#9733; 1–5 star scale. No options needed.</div>
            <div id="sec_h" class="alert al-i" style="display:none;margin-bottom:10px;font-size:.79rem">&#9472; Visual divider. Question text = section heading.</div>

            <!-- Validation rules -->
            <div id="val_tog" style="display:none">
              <button type="button" class="btn btn-ghost btn-sm mb8" onclick="document.getElementById('val_s').classList.toggle('open')">&#128736; Validation Rules</button>
              <div class="val-sec" id="val_s">
                <div class="two-col">
                  <div class="form-group"><label>Min</label><input type="text" name="val_min" placeholder="e.g. 2"></div>
                  <div class="form-group"><label>Max</label><input type="text" name="val_max" placeholder="e.g. 100"></div>
                </div>
                <div class="form-group"><label>Regex Pattern <span style="color:var(--ink4);font-weight:400;text-transform:none;font-size:.77rem;letter-spacing:0">(advanced)</span></label>
                  <input type="text" name="val_regex" placeholder="e.g. ^[0-9]{10}$">
                  <small style="display:block;margin-top:5px;color:var(--ink3)">Answer must match this pattern</small></div>
              </div>
            </div>

            <!-- Visible to roles -->
            <div class="form-group" id="role_g">
              <label>Visible to</label>
              <select name="visible_roles">
                <option value="">Everyone</option>
                <option value="student">Students only</option>
                <option value="faculty">Faculty only</option>
                <option value="administration">Administration only</option>
                <option value="student,faculty">Students & Faculty</option>
                <option value="faculty,administration">Faculty & Administration</option>
              </select>
            </div>

            <div id="req_row" style="display:flex;align-items:center;gap:8px;margin-bottom:14px">
              <input type="checkbox" name="req" id="reqc" checked style="width:16px;height:16px;accent-color:var(--a)">
              <label for="reqc" style="font-size:.87rem;color:var(--ink2);cursor:pointer;margin:0;font-weight:500">Required</label>
            </div>
            <button type="submit" class="btn btn-primary btn-full">Add Question &rarr;</button>
          </form>
        </div>
      </div>

      <!-- Share panel -->
      <div style="background:var(--bg2);border:1px solid var(--b);border-radius:var(--r);padding:14px;margin-top:12px" class="fu fu2">
        <div style="font-size:.67rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.09em;margin-bottom:9px">&#128279; Form Link</div>
        <div class="url-chip" onclick="cpUrl(this)" title="Click to copy">
          <?=htmlspecialchars($form_url)?>
          <div style="font-size:.63rem;color:var(--a2);margin-top:4px" id="cpHint">Click to copy</div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="form-bar" style="height:3px;background:<?=htmlspecialchars($fc)?>;position:fixed;bottom:0;left:0;right:0;z-index:100"></div>
<div style="height:60px"></div>
<script>
const HO=['mcq','checkbox','dropdown'];
const HV=['text','paragraph','number','email','phone'];

function setT(v,el,color){
  document.querySelectorAll('.to').forEach(t=>t.classList.remove('on'));
  el.classList.add('on'); el.style.setProperty('--tc',color);
  document.getElementById('ti').value=v;
  document.getElementById('opts_g').style.display=HO.includes(v)?'block':'none';
  document.getElementById('ph_g').style.display=v!=='section_break'?'block':'none';
  document.getElementById('ht_g').style.display=v!=='section_break'?'block':'none';
  document.getElementById('rating_h').style.display=v==='rating'?'flex':'none';
  document.getElementById('sec_h').style.display=v==='section_break'?'flex':'none';
  document.getElementById('val_tog').style.display=HV.includes(v)?'block':'none';
  document.getElementById('req_row').style.display=v==='section_break'?'none':'flex';
  document.getElementById('role_g').style.display=v!=='section_break'?'block':'none';
  document.querySelectorAll('.ti').forEach(ic=>{ic.style.background='';ic.style.color='';});
  const ic=document.getElementById('ti_'+v);
  if(ic){ic.style.background=color;ic.style.color='#fff';}
}
function addOpt(){
  const n=document.querySelectorAll('#opts_list input').length+1;
  const el=document.createElement('input');
  el.type='text';el.name='opts[]';el.className='mb8';el.placeholder='Option '+n;
  document.getElementById('opts_list').appendChild(el);el.focus();
}
function cpUrl(el){
  navigator.clipboard.writeText('<?=addslashes($form_url)?>').then(()=>{
    document.getElementById('cpHint').textContent='Copied!';
    document.getElementById('cpHint').style.color='var(--grn)';
    setTimeout(()=>{document.getElementById('cpHint').textContent='Click to copy';document.getElementById('cpHint').style.color='';},2000);
  });
}
// Init first type
document.getElementById('ti_text').style.background='#6366f1';
document.getElementById('ti_text').style.color='#fff';
</script>
</body></html>