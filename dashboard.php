<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])){header("Location:login.php");exit();}
$uid   = i($_SESSION["user_id"]);
$role  = $_SESSION["role"] ?? 'participant';
$fname = explode(' ',$_SESSION['name'])[0];
$hour  = date('H');
$greet = $hour<12?'Good morning':($hour<17?'Good afternoon':'Good evening');

// ── ORGANIZER DATA ────────────────────────────────────────────
if($role==='organizer'){
    // Events I organise — using stored function in SELECT
    $my_events = $conn->query("
        SELECT e.*,
               COUNT(DISTINCT r.response_id)     AS reg_cnt,
               COUNT(DISTINCT ar.record_id)       AS att_cnt,
               COUNT(DISTINCT fb.fb_response_id)  AS fb_cnt,
               fn_avg_feedback(e.event_id)         AS avg_rating,
               fn_registration_open(e.event_id)    AS reg_open
        FROM events e
        JOIN event_organizers eo ON eo.event_id=e.event_id AND eo.user_id=$uid
        LEFT JOIN responses r ON r.event_id=e.event_id
        LEFT JOIN attendance_sessions ats ON ats.event_id=e.event_id
        LEFT JOIN attendance_records ar ON ar.session_id=ats.session_id AND ar.status='present'
        LEFT JOIN feedback_responses fb ON fb.event_id=e.event_id
        GROUP BY e.event_id ORDER BY e.event_date DESC, e.start_time DESC");

    $total_events = $conn->query("SELECT COUNT(*) AS c FROM events e JOIN event_organizers eo ON eo.event_id=e.event_id WHERE eo.user_id=$uid")->fetch_assoc()['c'];
    $total_reg    = $conn->query("SELECT COUNT(*) AS c FROM responses r JOIN events e ON e.event_id=r.event_id JOIN event_organizers eo ON eo.event_id=e.event_id WHERE eo.user_id=$uid")->fetch_assoc()['c'];
    $upcoming_cnt = $conn->query("SELECT COUNT(*) AS c FROM events e JOIN event_organizers eo ON eo.event_id=e.event_id WHERE eo.user_id=$uid AND e.event_date>=CURDATE() AND e.status IN('published','ongoing')")->fetch_assoc()['c'];
    $recent_audit = $conn->query("SELECT al.*,u.name FROM audit_log al LEFT JOIN users u ON u.user_id=al.user_id WHERE al.event_id IN(SELECT event_id FROM event_organizers WHERE user_id=$uid) ORDER BY al.created_at DESC LIMIT 8");
}

// ── PARTICIPANT DATA ──────────────────────────────────────────
if($role==='participant'){
    // My registrations with attendance + feedback status
    $my_regs = $conn->query("
        SELECT e.event_id, e.title, e.event_type, e.venue, e.event_date, e.start_time,
               e.status, e.banner_color, e.feedback_open, e.feedback_enabled,
               e.allow_walkin,
               r.response_id, r.submitted_at AS registered_at,
               (SELECT status FROM attendance_records ar2
                JOIN attendance_sessions ats2 ON ats2.session_id=ar2.session_id
                WHERE ats2.event_id=e.event_id AND ar2.user_id=$uid
                ORDER BY ar2.marked_at DESC LIMIT 1) AS att_status,
               (SELECT fb_response_id FROM feedback_responses WHERE event_id=e.event_id AND user_id=$uid) AS fb_done
        FROM responses r
        JOIN events e ON e.event_id=r.event_id
        WHERE r.user_id=$uid
        ORDER BY e.event_date DESC, e.start_time DESC");

    // Open events I can join
    $open_events = $conn->query("
        SELECT e.*,
               fn_registration_open(e.event_id) AS reg_open,
               fn_user_eligible(e.event_id,$uid) AS eligible,
               (SELECT response_id FROM responses WHERE event_id=e.event_id AND user_id=$uid) AS my_reg
        FROM events e
        WHERE e.status IN('published','ongoing')
          AND e.event_id NOT IN(SELECT event_id FROM responses WHERE user_id=$uid)
        HAVING reg_open=1 AND eligible=1
        ORDER BY e.event_date ASC
        LIMIT 10");

    $my_reg_cnt  = (int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE user_id=$uid")->fetch_assoc()['c'];
    $my_att_cnt  = (int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records ar JOIN attendance_sessions ats ON ats.session_id=ar.session_id WHERE ar.user_id=$uid AND ar.status='present'")->fetch_assoc()['c'];
    $my_fb_cnt   = (int)$conn->query("SELECT COUNT(*) AS c FROM feedback_responses WHERE user_id=$uid")->fetch_assoc()['c'];
    $fb_pending  = (int)$conn->query("SELECT COUNT(*) AS c FROM events e JOIN responses r ON r.event_id=e.event_id AND r.user_id=$uid WHERE e.feedback_open=1 AND NOT EXISTS(SELECT 1 FROM feedback_responses fb WHERE fb.event_id=e.event_id AND fb.user_id=$uid)")->fetch_assoc()['c'];
    // Walk-in events with reminders (shows in My Events even without registration)
    $reminder_events = $conn->query("
        SELECT e.event_id, e.title, e.event_type, e.venue, e.event_date, e.start_time,
               e.status, e.banner_color, e.feedback_open, e.requires_registration,
               er.remind_at,
               NULL AS response_id, NULL AS registered_at,
               NULL AS att_status, NULL AS fb_done
        FROM event_reminders er
        JOIN events e ON e.event_id=er.event_id
        WHERE er.user_id=$uid
          AND e.event_id NOT IN (SELECT event_id FROM responses WHERE user_id=$uid)
        ORDER BY e.event_date ASC");
}

$TYPE_COLORS=['workshop'=>'#6366f1','seminar'=>'#8b5cf6','hackathon'=>'#06b6d4','cultural'=>'#ec4899','sports'=>'#10b981','fest'=>'#f59e0b','webinar'=>'#0891b2','other'=>'#6366f1'];
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard — Eventra</title>
<link rel="stylesheet" href="style.css">
</head><body>
<?php include "navbar.php";?>

<?php if($role==='participant'&&$fb_pending>0):?>
<div style="background:rgba(245,158,11,.09);border-bottom:1px solid rgba(245,158,11,.2);padding:9px 26px;display:flex;align-items:center;justify-content:center;gap:10px;font-size:.84rem;color:var(--amb);font-weight:500;position:relative;z-index:1">
  <span class="dot-live" style="background:var(--amb);box-shadow:0 0 6px var(--amb)"></span>
  <strong><?=$fb_pending?></strong> event<?=$fb_pending>1?'s':''?> awaiting your feedback
</div>
<?php endif;?>

<div class="page-hdr">
  <div class="page-hdr-inner">
    <div>
      <div class="page-eyebrow">Dashboard</div>
      <h1><?=$greet?>, <?=htmlspecialchars($fname)?></h1>
    </div>
    <?php if($role==='organizer'):?>
      <a href="create_event.php" class="btn btn-primary btn-lg">+ Create Event</a>
    <?php else:?>
      <a href="events.php" class="btn btn-primary btn-lg">&#128269; Browse Events</a>
    <?php endif;?>
  </div>
</div>

<div class="page-wrap">

<?php if($role==='organizer'): ?>
<!-- ════ ORGANIZER DASHBOARD ════ -->

<!-- KPIs -->
<div class="kpi-grid fu">
  <div class="kpi" style="--kg:rgba(99,102,241,.15)"><div class="kpi-n"><?=$total_events?></div><div class="kpi-l">Events Created</div></div>
  <div class="kpi" style="--kg:rgba(16,185,129,.15)"><div class="kpi-n"><?=$total_reg?></div><div class="kpi-l">Total Registrations</div></div>
  <div class="kpi" style="--kg:rgba(6,182,212,.15)"><div class="kpi-n"><?=$upcoming_cnt?></div><div class="kpi-l">Upcoming Events</div></div>
</div>

<div class="sec-lbl fu fu1">My Events</div>
<?php if($my_events->num_rows===0):?>
<div class="card fu fu1"><div class="card-body empty"><div class="empty-ico">&#128197;</div><h3>No events yet</h3><p>Create your first event to get started.</p><a href="create_event.php" class="btn btn-primary mt16">+ Create Event</a></div></div>
<?php else: while($ev=$my_events->fetch_assoc()):
  $c=$ev['banner_color']??'#6366f1';
  $tc=$TYPE_COLORS[$ev['event_type']]??$c;
?>
<div class="card fu fu1 mb16">
  <div style="height:3px;background:<?=htmlspecialchars($c)?>;border-radius:var(--rlg) var(--rlg) 0 0;box-shadow:0 0 10px <?=htmlspecialchars($c)?>44"></div>
  <div class="card-body">
    <div class="flex-between flex-wrap gap8 mb16">
      <div>
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:5px">
          <span class="badge b-n"><?=ucfirst($ev['event_type'])?></span>
          <?php if($ev['status']==='completed'):?><span class="badge b-n">Completed</span>
          <?php elseif($ev['status']==='ongoing'):?><span class="badge b-g"><span class="dot-live"></span> Ongoing</span>
          <?php elseif($ev['status']==='published'):?><span class="badge b-a"><span class="dot-live"></span> Open</span>
          <?php elseif($ev['status']==='draft'):?><span class="badge b-y">Draft</span>
          <?php elseif($ev['status']==='cancelled'):?><span class="badge b-r">Cancelled</span><?php endif;?>
          <?php if($ev['reg_open']):?><span class="badge b-g">Registrations Open</span><?php endif;?>
        </div>
        <h3 style="font-size:1.1rem"><?=htmlspecialchars($ev['title'])?></h3>
        <div class="text-muted text-sm mt8">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &nbsp;&bull;&nbsp; &#128336; <?=date('h:i A',strtotime($ev['start_time']))?><?=$ev['end_time']?' &ndash; '.date('h:i A',strtotime($ev['end_time'])):''?> &nbsp;&bull;&nbsp; &#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></div>
      </div>
      <div class="flex-center gap6 flex-wrap">
        <a href="event_detail.php?id=<?=$ev['event_id']?>" class="btn btn-primary btn-sm">Manage &rarr;</a>
      </div>
    </div>
    <!-- Mini stats — data attributes allow AJAX refresh -->
    <?php
    $__sid2=$conn->query("SELECT session_id FROM attendance_sessions WHERE event_id={$ev['event_id']} AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
    $__att_pct=$__sid2?(db_fn($conn,"fn_attendance_pct({$ev['event_id']},{$__sid2['session_id']})")??0):0;
    ?>
    <div class="ev-stats-bar" style="display:flex;gap:0;border:1px solid var(--b);border-radius:var(--r);overflow:hidden" data-eid="<?=$ev['event_id']?>">
      <div style="flex:1;text-align:center;padding:11px 8px;border-right:1px solid var(--b);background:var(--bg2)">
        <div class="ev-stat-reg" style="font-size:1.3rem;font-weight:800;color:#8b5cf6;letter-spacing:-.02em;line-height:1"><?=$ev['reg_cnt']?></div>
        <div style="font-size:.62rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px">Registered</div>
      </div>
      <div style="flex:1;text-align:center;padding:11px 8px;border-right:1px solid var(--b);background:var(--bg2)">
        <div class="ev-stat-att" style="font-size:1.3rem;font-weight:800;color:#10b981;letter-spacing:-.02em;line-height:1"><?=$ev['att_cnt']?></div>
        <div style="font-size:.62rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px">Present</div>
      </div>
      <div style="flex:1;text-align:center;padding:11px 8px;border-right:1px solid var(--b);background:var(--bg2)">
        <div class="ev-stat-pct" style="font-size:1.3rem;font-weight:800;color:var(--tel);letter-spacing:-.02em;line-height:1"><?=$__att_pct?>%</div>
        <div style="font-size:.62rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px">Att. Rate</div>
      </div>
      <div style="flex:1;text-align:center;padding:11px 8px;border-right:1px solid var(--b);background:var(--bg2)">
        <div class="ev-stat-fb" style="font-size:1.3rem;font-weight:800;color:#f59e0b;letter-spacing:-.02em;line-height:1"><?=$ev['fb_cnt']?></div>
        <div style="font-size:.62rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px">Feedback</div>
      </div>
      <div style="flex:1;text-align:center;padding:11px 8px;background:var(--bg2)">
        <div class="ev-stat-avg" style="font-size:1.3rem;font-weight:800;color:#a855f7;letter-spacing:-.02em;line-height:1"><?=$ev['avg_rating']?number_format($ev['avg_rating'],1).' ★':'—'?></div>
        <div style="font-size:.62rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.07em;margin-top:3px">Avg Rating</div>
      </div>
    </div>
  </div>
</div>
<?php endwhile; endif;?>

<!-- Recent activity -->
<?php if($recent_audit&&$recent_audit->num_rows>0):?>
<div class="sec-lbl fu fu2 mt32">Recent Activity</div>
<div class="card fu fu2">
  <div class="table-wrap"><table>
    <thead><tr><th>Action</th><th>User</th><th>Time</th></tr></thead>
    <tbody>
      <?php while($a=$recent_audit->fetch_assoc()):?>
      <tr>
        <td><span class="badge <?=match($a['action']){'REGISTRATION'=>'b-a','QR_ATTENDANCE','ATTENDANCE_MARKED'=>'b-g','FEEDBACK_SUBMITTED'=>'b-y','EVENT_CLOSED'=>'b-r',default=>'b-n'}?>"><?=str_replace('_',' ',$a['action'])?></span></td>
        <td><?=htmlspecialchars($a['name']??'System')?></td>
        <td class="text-muted text-xs"><?=human_time($a['created_at'])?></td>
      </tr>
      <?php endwhile;?>
    </tbody>
  </table></div>
</div>
<?php endif;?>

<?php else: ?>
<!-- ════ PARTICIPANT DASHBOARD ════ -->

<div class="kpi-grid fu">
  <div class="kpi" style="--kg:rgba(99,102,241,.15)"><div class="kpi-n"><?=$my_reg_cnt?></div><div class="kpi-l">Registered</div><div class="kpi-s">Events joined</div></div>
  <div class="kpi" style="--kg:rgba(16,185,129,.15)"><div class="kpi-n"><?=$my_att_cnt?></div><div class="kpi-l">Attended</div><div class="kpi-s">Marked present</div></div>
  <div class="kpi" style="--kg:rgba(245,158,11,.15)"><div class="kpi-n"><?=$my_fb_cnt?></div><div class="kpi-l">Feedback Given</div></div>
  <div class="kpi" style="--kg:rgba(239,68,68,.12)"><div class="kpi-n"><?=$fb_pending?></div><div class="kpi-l">Feedback Pending</div></div>
</div>

<div class="sec-lbl fu fu1">My Events</div>
<?php if($my_regs->num_rows===0):?>
<div class="card fu fu1 mb24"><div class="card-body empty"><div class="empty-ico">&#127891;</div><h3>No events yet</h3><p>Browse and register for upcoming events.</p><a href="events.php" class="btn btn-primary mt16">Browse Events</a></div></div>
<?php else: while($ev=$my_regs->fetch_assoc()):
  $c=$ev['banner_color']??'#6366f1';
?>
<div class="ev-card fu mb12">
  <div class="ev-card-bar" style="background:<?=htmlspecialchars($c)?>"></div>
  <div class="ev-card-meta">
    <span class="badge b-n"><?=ucfirst($ev['event_type']??'event')?></span>
    <?php if($ev['att_status']==='present'):?><span class="badge b-g">&#10003; Attended</span>
    <?php elseif($ev['att_status']==='absent'):?><span class="badge b-r">Absent</span>
    <?php elseif($ev['status']==='completed'):?><span class="badge b-n">Completed</span>
    <?php elseif($ev['status']==='ongoing'):?><span class="badge b-g"><span class="dot-live"></span> Ongoing</span>
    <?php elseif($ev['status']==='published'):?><span class="badge b-a">Upcoming</span><?php endif;?>
    <?php if($ev['feedback_open']&&!$ev['fb_done']):?><span class="badge b-y">&#9733; Feedback Open</span><?php endif;?>
  </div>
  <div class="ev-card-title"><?=htmlspecialchars($ev['title'])?></div>
  <div class="ev-card-desc text-xs" style="color:var(--ink3)">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &nbsp;&bull;&nbsp; &#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></div>
  <div class="ev-card-foot">
    <div class="flex-center gap6">
      <a href="event_detail.php?id=<?=$ev['event_id']?>" class="btn btn-secondary btn-sm">View</a>
      <?php if($ev['feedback_open']&&!$ev['fb_done']):?>
        <a href="feedback.php?event_id=<?=$ev['event_id']?>" class="btn btn-amber btn-sm">&#9733; Give Feedback</a>
      <?php endif;?>
    </div>
  </div>
</div>
<?php endwhile; endif;?>

<!-- Open events to register -->
<?php if($reminder_events && $reminder_events->num_rows > 0): while($ev=$reminder_events->fetch_assoc()): $c=$ev['banner_color']??'#8b5cf6'; ?>
<div class="ev-card fu mb12" style="opacity:.9">
  <div class="ev-card-bar" style="background:<?=htmlspecialchars($c)?>"></div>
  <div class="ev-card-meta">
    <span class="badge b-n"><?=ucfirst($ev['event_type']??'event')?></span>
    <span class="badge b-y">&#128276; Reminder Set</span>
    <span class="badge b-t">Walk-in</span>
  </div>
  <div class="ev-card-title"><?=htmlspecialchars($ev['title'])?></div>
  <div class="ev-card-desc text-xs" style="color:var(--ink3)">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &#128336; <?=date('h:i A',strtotime($ev['start_time']))?> &nbsp;&bull;&nbsp; &#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></div>
  <div class="ev-card-foot">
    <a href="event_detail.php?id=<?=$ev['event_id']?>" class="btn btn-secondary btn-sm">View</a>
    <span class="text-xs text-muted">Reminder: <?=date('d M, h:i A',strtotime($ev['remind_at']))?></span>
  </div>
</div>
<?php endwhile; endif; ?>
<?php if($open_events&&$open_events->num_rows>0):?>
<div class="sec-lbl fu fu2 mt32">Open for Registration</div>
<div class="events-grid fu fu2">
<?php while($ev=$open_events->fetch_assoc()): $c=$ev['banner_color']??'#6366f1';?>
<div class="ev-card">
  <div class="ev-card-bar" style="background:<?=htmlspecialchars($c)?>"></div>
  <div class="ev-card-meta">
    <span class="badge b-n"><?=ucfirst($ev['event_type'])?></span>
    <span class="badge b-g"><span class="dot-live"></span> Open</span>
    <?php if($ev['max_registrations']):?><span class="badge b-y"><?=$ev['max_registrations']?> max</span><?php endif;?>
  </div>
  <div class="ev-card-title"><?=htmlspecialchars($ev['title'])?></div>
  <div class="ev-card-desc text-xs" style="color:var(--ink3)">&#128197; <?=date('d M Y',strtotime($ev['event_date']))?> &nbsp;&bull;&nbsp; &#128205; <?=htmlspecialchars($ev['venue']??'TBD')?></div>
  <div class="ev-card-foot">
    <a href="event_detail.php?id=<?=$ev['event_id']?>" class="btn btn-primary btn-sm">Register &rarr;</a>
  </div>
</div>
<?php endwhile;?>
</div>
<?php endif;?>

<?php endif;?>

</div><!-- /page-wrap -->
<div style="height:60px"></div>

<script>
// ── Live KPI refresh every 15 seconds (organizer dashboard) ──
function refreshStats(){
  document.querySelectorAll('.ev-stats-bar[data-eid]').forEach(function(bar){
    var eid = bar.getAttribute('data-eid');
    fetch('api_stats.php?event_id='+eid)
      .then(function(r){return r.json();})
      .then(function(d){
        var q=function(cls){return bar.querySelector('.'+cls);};
        if(q('ev-stat-reg'))  q('ev-stat-reg').textContent  = d.reg;
        if(q('ev-stat-att'))  q('ev-stat-att').textContent  = d.att;
        if(q('ev-stat-pct'))  q('ev-stat-pct').textContent  = d.pct+'%';
        if(q('ev-stat-fb'))   q('ev-stat-fb').textContent   = d.fb;
        if(q('ev-stat-avg'))  q('ev-stat-avg').textContent  = d.avg;
      }).catch(function(){});
  });
}
// Refresh every 15 seconds
setInterval(refreshStats, 15000);
</script>
</body></html>