<?php
// api_stats.php — AJAX endpoint for live KPI updates
// Returns JSON: reg, att, pct, fb, avg for one event
session_start(); include "db.php";
header('Content-Type: application/json');

if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){
    echo json_encode(['error'=>'unauthorized']); exit();
}
$uid = i($_SESSION["user_id"]);
$eid = i($_GET["event_id"]??0);
if(!$eid||!is_organizer($conn,$eid,$uid)){
    echo json_encode(['error'=>'not found']); exit();
}

$reg = (int)$conn->query("SELECT COUNT(*) AS c FROM responses WHERE event_id=$eid")->fetch_assoc()['c'];

// Attendance from manual session
$ms  = $conn->query("SELECT session_id FROM attendance_sessions WHERE event_id=$eid AND session_name='Manual Attendance' LIMIT 1")->fetch_assoc();
$msid= $ms ? i($ms['session_id']) : 0;
$att = $msid ? (int)$conn->query("SELECT COUNT(*) AS c FROM attendance_records WHERE session_id=$msid AND status='present'")->fetch_assoc()['c'] : 0;
$pct = $msid ? (float)(db_fn($conn,"fn_attendance_pct($eid,$msid)")??0) : 0;

$fb  = (int)$conn->query("SELECT COUNT(*) AS c FROM feedback_responses WHERE event_id=$eid")->fetch_assoc()['c'];
$avg_raw = db_fn($conn,"fn_avg_feedback($eid)");
$avg = $avg_raw ? number_format((float)$avg_raw,1).' ★' : '—';

echo json_encode([
    'reg' => $reg,
    'att' => $att,
    'pct' => round($pct,1),
    'fb'  => $fb,
    'avg' => $avg,
]);