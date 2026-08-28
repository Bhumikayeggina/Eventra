<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){
    header("Location:dashboard.php"); exit();
}
$uid = i($_SESSION["user_id"]);
$eid = i($_GET["event_id"]??0);
if(!$eid){ header("Location:dashboard.php"); exit(); }

// Only the primary organizer (created_by) can delete
$ev = $conn->query("SELECT event_id, title, created_by FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev || i($ev['created_by']) !== $uid){
    header("Location:dashboard.php"); exit();
}

// DELETE — all related data cascades via FK ON DELETE CASCADE
$conn->query("DELETE FROM events WHERE event_id=$eid");
header("Location:dashboard.php?msg=deleted"); exit();