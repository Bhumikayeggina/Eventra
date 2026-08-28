<?php
// shared navbar — include after session_start() + db.php
$_uid    = i($_SESSION["user_id"] ?? 0);
$_uname  = $_SESSION["name"] ?? '';
$_ucolor = $_SESSION["avatar_color"] ?? '#6366f1';
$_urole  = $_SESSION["role"] ?? 'participant';
$_initials = get_initials($_uname);
$_cur    = basename($_SERVER['PHP_SELF']);

// Pending items for participants: registered events where feedback open but not submitted
$_pending = 0;
if ($_uid && $_urole === 'participant') {
    $pr = $conn->query("SELECT COUNT(*) AS c FROM events e
        JOIN responses r ON r.event_id=e.event_id AND r.user_id=$_uid
        WHERE e.feedback_open=1
          AND NOT EXISTS (SELECT 1 FROM feedback_responses fb WHERE fb.event_id=e.event_id AND fb.user_id=$_uid)");
    if ($pr) $_pending = (int)$pr->fetch_assoc()['c'];
}
?>
<nav class="navbar">
  <div class="nav-inner">
    <a href="dashboard.php" class="nav-brand"><span class="nav-dot"></span>Eventra</a>
    <div class="nav-links">
      <a href="dashboard.php" class="<?=$_cur==='dashboard.php'?'active':''?>">Dashboard</a>
      <?php if($_urole==='organizer'):?>
        <a href="create_event.php" class="<?=$_cur==='create_event.php'?'active':''?>">+ New Event</a>
      <?php endif;?>
      <a href="events.php" class="<?=$_cur==='events.php'?'active':''?>">Browse Events</a>
    </div>
    <div class="nav-right">
      <?php if($_pending>0):?>
        <span class="reminder-pill"><span class="dot-live" style="background:var(--amb);box-shadow:0 0 6px var(--amb)"></span><?=$_pending?> feedback pending</span>
      <?php endif;?>
      <span class="role-badge <?=$_urole==='organizer'?'rb-org':'rb-par'?>"><?=ucfirst($_urole)?></span>
      <span class="nav-name"><?=htmlspecialchars($_uname)?></span>
      <span class="nav-avatar" style="background:<?=htmlspecialchars($_ucolor)?>"><?=htmlspecialchars($_initials)?></span>
      <a href="logout.php" class="btn btn-ghost btn-sm">Sign out</a>
    </div>
  </div>
</nav>