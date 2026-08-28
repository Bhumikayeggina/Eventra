<?php
// ── db.php ────────────────────────────────────────────────────
// Database connection + helpers for Eventra
// All heavy lifting is done in MySQL (procedures/functions/triggers)
// PHP only orchestrates calls and renders UI

$host = "localhost";
$user = "root";
$pass = "Redfox396";        // Change if using standalone MySQL
$db   = "eventra";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) die("DB Error: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

// ── Session timeout: 30 min inactivity ───────────────────────
if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION["user_id"])) {
    $timeout = 1800;
    if (isset($_SESSION['_last']) && (time() - $_SESSION['_last']) > $timeout) {
        session_unset(); session_destroy();
        header("Location:login.php?timeout=1"); exit();
    }
    $_SESSION['_last'] = time();
}

// ── Constants ─────────────────────────────────────────────────
// NOTE: fn_registration_open() in MySQL auto-closes 10 min before event start
//       if no explicit registration_deadline is set (see eventra.sql)
define('ROLES',       ['student','faculty','administration']);
define('EVENT_TYPES', ['workshop','seminar','hackathon','cultural','sports','fest','webinar','other']);
define('ATT_MODES',   ['qr'=>'QR Scan','manual'=>'Manual','both'=>'Both QR & Manual']);
define('QR_TOKEN_MINUTES', 30);  // QR expires after 30 min by default

$BRANCHES = ["CSE","CSE-AIML","IT","CCE","DSE","MTE","INDUSTRIAL","EnI","AERONAUTICAL",
             "AUTOMOBILE","MNC","FINTECH","VLSI","BME","CHEMICAL","CIVIL","EEE","ECE",
             "MIE","BIO","CPS","MIE-DUAL DEGREE","MTE-DUAL DEGREE"];

$SCHOOLS = [
    "School of Computer Engineering",
    "School of Electrical Engineering",
    "School of Mechanical Engineering",
    "School of Civil & Chemical Engineering",
];

$DESIGNATIONS = ["Dean","Teaching Assistant","Assistant Professor",
                 "Assistant Professor (Senior Scale)","Associate Professor"];

$ADMIN_TITLES = [
    "Director, MIT","Joint Director, MIT",
    "Associate Director - Academics","Associate Director - Student Welfare",
    "Associate Director - Research & Consultancy",
    "Associate Director - Industry Liaison & Placement",
    "Associate Director - Faculty Development","Associate Director - Quality Assurance",
    "Associate Director - Alumni & International Relations",
    "Assistant Director - Academics","Assistant Director - Student Welfare",
    "Assistant Director - Research & Consultancy",
    "Assistant Director - Placement & Industry Liaison",
    "Assistant Director - Faculty Development","Assistant Director - Quality Assurance",
    "Assistant Director - Alumni & International Relations",
];

// ── Helpers ───────────────────────────────────────────────────
function i($v)       { return (int)$v; }
function esc($c, $v) { return $c->real_escape_string(trim((string)$v)); }

function get_initials($n) {
    $p = explode(' ', trim($n));
    $r = strtoupper(substr($p[0],0,1));
    if (count($p) > 1) $r .= strtoupper(substr(end($p),0,1));
    return $r;
}

function time_until($ts) {
    $d = strtotime($ts) - time();
    if ($d <= 0)    return 'Expired';
    if ($d < 3600)  return floor($d/60).'m left';
    if ($d < 86400) return floor($d/3600).'h left';
    return floor($d/86400).'d left';
}

function human_time($ts) {
    return date('d M Y, h:i A', is_numeric($ts) ? $ts : strtotime($ts));
}

// ── Call MySQL stored function (returns scalar) ───────────────
function db_fn($conn, $expr) {
    $r = $conn->query("SELECT $expr AS v");
    if (!$r) return null;
    return $r->fetch_assoc()['v'];
}

// ── Call stored procedure sp_mark_qr_attendance ──────────────
function mark_qr_attendance($conn, $token, $user_id) {
    $t   = esc($conn, $token);
    $uid = i($user_id);
    $conn->query("CALL sp_mark_qr_attendance('$t', $uid, @res)");
    $r = $conn->query("SELECT @res AS result");
    return $r ? $r->fetch_assoc()['result'] : 'ERROR:Unknown';
}

// ── Call sp_init_attendance ───────────────────────────────────
function init_attendance($conn, $session_id, $event_id) {
    $sid = i($session_id); $eid = i($event_id);
    $conn->query("CALL sp_init_attendance($sid, $eid, @cnt)");
    $r = $conn->query("SELECT @cnt AS cnt");
    return $r ? (int)$r->fetch_assoc()['cnt'] : 0;
}

// ── Generate a cryptographically secure token ────────────────
function gen_token($len = 32) {
    return bin2hex(random_bytes($len));
}

// ── Create a new attendance QR session ───────────────────────
function create_att_session($conn, $event_id, $name, $minutes, $user_id, $walkin = 0) {
    $eid   = i($event_id);
    $uid   = i($user_id);
    $wk    = i($walkin);
    $token = gen_token();
    $n     = esc($conn, $name);
    $exp   = date('Y-m-d H:i:s', time() + ($minutes * 60));

    $conn->query("INSERT INTO attendance_sessions
        (event_id, session_name, session_token, token_expires, is_active, allow_walkin, created_by)
        VALUES ($eid, '$n', '$token', '$exp', 1, $wk, $uid)");

    $sid = $conn->insert_id;
    init_attendance($conn, $sid, $eid);
    return ['session_id' => $sid, 'token' => $token];
}

// ── Check if user is organizer of event ──────────────────────
function is_organizer($conn, $event_id, $user_id) {
    $eid = i($event_id); $uid = i($user_id);
    $r = $conn->query("SELECT id FROM event_organizers WHERE event_id=$eid AND user_id=$uid");
    return $r && $r->num_rows > 0;
}

// ── CSV/Excel export ──────────────────────────────────────────
function export_csv($headers, $rows, $filename) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: max-age=0');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    fputcsv($out, $headers);
    foreach ($rows as $row) fputcsv($out, $row);
    fclose($out);
    exit();
}

function export_xlsx($headers, $rows, $filename) {
    if (!class_exists('ZipArchive')) {
        export_csv($headers, $rows, str_replace('.xlsx','.csv',$filename));
        return;
    }
    function _xe($s){ return htmlspecialchars((string)$s,ENT_XML1|ENT_QUOTES,'UTF-8'); }
    function _col($n){ $r='';$n++;while($n>0){$n--;$r=chr(65+$n%26).$r;$n=intdiv($n,26);}return $r; }
    $all = array_merge([$headers],$rows);
    $strings=[]; $si=[];
    $gs=function($s)use(&$strings,&$si){$s=(string)$s;if(!isset($si[$s])){$si[$s]=count($strings);$strings[]=$s;}return $si[$s];};
    foreach($all as $row) foreach($row as $c) $gs((string)$c);
    $sx='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
    $rn=1;
    foreach($all as $rd){
        $sx.='<row r="'.$rn.'">';
        $ci=0;
        foreach($rd as $c){
            $cr=_col($ci).$rn; $v=(string)$c;
            if(is_numeric($v)&&strlen($v)<12&&$v!=='') $sx.='<c r="'.$cr.'" t="n"><v>'._xe($v).'</v></c>';
            else $sx.='<c r="'.$cr.'" t="s"><v>'.$gs($v).'</v></c>';
            $ci++;
        }
        $sx.='</row>';$rn++;
    }
    $lc=_col(count($headers)-1);
    $sx.='</sheetData><autoFilter ref="A1:'.$lc.'1"/></worksheet>';
    $ss='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($strings).'" uniqueCount="'.count($strings).'">';
    foreach($strings as $s) $ss.='<si><t xml:space="preserve">'._xe($s).'</t></si>';
    $ss.='</sst>';
    $wb='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Data" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $st='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>';
    $wr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $pr='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $ct='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    $tmp=tempnam(sys_get_temp_dir(),'evx_');
    $zip=new ZipArchive();
    $zip->open($tmp,ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml',$ct);
    $zip->addFromString('_rels/.rels',$pr);
    $zip->addFromString('xl/workbook.xml',$wb);
    $zip->addFromString('xl/_rels/workbook.xml.rels',$wr);
    $zip->addFromString('xl/worksheets/sheet1.xml',$sx);
    $zip->addFromString('xl/sharedStrings.xml',$ss);
    $zip->addFromString('xl/styles.xml',$st);
    $zip->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Content-Length: '.filesize($tmp));
    header('Cache-Control: max-age=0');
    readfile($tmp); unlink($tmp); exit();
}

// ── Auto-complete events whose end time has passed ────────────
// Called on every organizer page load. Does a lightweight UPDATE
// for events that ended >0 min ago but are still not completed.
// This replaces the need for a MySQL Event Scheduler (which requires
// elevated permissions on shared hosting).
function auto_complete_events($conn) {
    // Find published/ongoing events where CONCAT(event_date,' ',end_time) < NOW()
    // and end_time is set. Only run for events that have been running today.
    $conn->query("
        UPDATE events
        SET   status = 'completed',
              is_closed = 1,
              feedback_open = IF(feedback_enabled=1, 1, 0),
              feedback_closes_at = IF(feedback_enabled=1,
                  DATE_ADD(CONCAT(event_date,' ',start_time), INTERVAL 24 HOUR),
                  NULL)
        WHERE status IN ('published','ongoing')
          AND end_time IS NOT NULL
          AND CONCAT(event_date,' ',end_time) < NOW()
    ");
    // Also close active QR sessions for events that are now completed
    $conn->query("
        UPDATE attendance_sessions ats
        JOIN   events e ON e.event_id = ats.event_id
        SET    ats.is_active = 0, ats.closed_at = NOW()
        WHERE  e.status = 'completed'
          AND  ats.is_active = 1
          AND  ats.session_name != 'Manual Attendance'
    ");
}