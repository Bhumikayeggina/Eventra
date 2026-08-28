<?php
session_start(); include "db.php";
if(!isset($_SESSION["user_id"])||$_SESSION["role"]!=='organizer'){header("Location:login.php");exit();}
$uid=i($_SESSION["user_id"]);
$eid=i($_GET["event_id"]??0);
$sid=i($_GET["session_id"]??0);
$type=$_GET["type"]??'attendance';

if(!is_organizer($conn,$eid,$uid)){header("Location:dashboard.php");exit();}
$ev=$conn->query("SELECT title FROM events WHERE event_id=$eid")->fetch_assoc();
if(!$ev) die("Event not found");

$safe=preg_replace('/[^a-z0-9]+/i','_',strtolower($ev['title']));
$date=date('Ymd_His');

if($type==='walkin'){  // walkin can be by session or all sessions for event
    // Walk-in attendance for specific session
    $rows=[];
    $where_wi=$sid?"w.session_id=$sid":"ats.event_id=$eid";
    $r=$conn->query("SELECT w.*,ats.session_name FROM walk_in_attendance w JOIN attendance_sessions ats ON ats.session_id=w.session_id WHERE $where_wi ORDER BY ats.session_id,w.scanned_at");
    $headers=['#','Full Name','Reg Number','Phone','Branch','Learner ID','College Email','Personal Email','Added Via','Scanned At','Session'];
    $i=0;
    while($row=$r->fetch_assoc()){
        $i++;
        $rows[]=[
            $i,$row['full_name'],$row['reg_number']??'',$row['phone']??'',$row['branch']??'',
            $row['learner_id']??'',$row['college_email']??'',$row['personal_email']??'',
            $row['added_manually']?'Manual':'QR Scan',
            date('d M Y H:i:s',strtotime($row['scanned_at'])),$row['session_name']
        ];
    }
    export_xlsx($headers,$rows,"walkin_{$safe}_{$date}.xlsx");
} elseif($type==='registrations'){
    // All registrations
    $rows=[];
    $r=$conn->query("SELECT r.*,u.name,u.email,u.reg_number,u.phone,u.branch,u.school,u.admin_title,u.role_type,u.section,u.year_of_study,u.designation FROM responses r JOIN users u ON u.user_id=r.user_id WHERE r.event_id=$eid ORDER BY r.submitted_at");
    $headers=['#','Name','Email','Phone','Reg Number','Role','Branch/School','Year','Section','Designation','Registered At'];
    $i=0;
    while($row=$r->fetch_assoc()){
        $i++;
        $org=$row['role_type']==='student'?$row['branch']:($row['role_type']==='faculty'?$row['school']:$row['admin_title']);
        $rows[]=[
            $i,$row['name'],$row['email'],$row['phone']??'',$row['reg_number']??'',
            ucfirst($row['role_type']),$org??'',$row['year_of_study']??'',$row['section']??'',$row['designation']??'',
            date('d M Y H:i:s',strtotime($row['submitted_at']))
        ];
    }
    export_xlsx($headers,$rows,"registrations_{$safe}_{$date}.xlsx");
} else {
    // Attendance for a session or all sessions
    $where=$sid?"ats.session_id=$sid":"ats.event_id=$eid";
    $rows=[];
    $r=$conn->query("SELECT u.name,u.email,u.reg_number,u.branch,u.school,u.role_type,u.section,
        COALESCE(ar.status,'absent') AS att_status,ar.marked_via,ar.marked_at,ats.session_name
        FROM responses resp
        JOIN users u ON u.user_id=resp.user_id
        JOIN attendance_sessions ats ON ats.event_id=resp.event_id
        LEFT JOIN attendance_records ar ON ar.session_id=ats.session_id AND ar.user_id=u.user_id
        WHERE $where ORDER BY ats.session_id,u.name");
    $headers=['Name','Email','Reg Number','Branch/School','Section','Role','Session','Status','Marked Via','Marked At'];
    while($row=$r->fetch_assoc()){
        $org=$row['role_type']==='faculty'?$row['school']:$row['branch'];
        $rows[]=[
            $row['name'],$row['email'],$row['reg_number']??'',$org??'',$row['section']??'',
            ucfirst($row['role_type']),$row['session_name'],
            strtoupper($row['att_status']),$row['marked_via']??'',
            $row['marked_at']?date('d M Y H:i:s',strtotime($row['marked_at'])):''
        ];
    }
    export_xlsx($headers,$rows,"attendance_{$safe}_{$date}.xlsx");
}