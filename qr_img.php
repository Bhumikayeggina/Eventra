<?php
// qr_img.php — Server-side QR code generator (pure PHP + GD)
// Outputs a QR code PNG image for any URL
// Usage: <img src="qr_img.php?d=URL&s=220">
// No JavaScript, no CDN, no external network needed — works 100% offline on XAMPP

session_start();
if(!isset($_SESSION["user_id"])){http_response_code(403);exit();}

$data = urldecode($_GET["d"] ?? "");
$size = max(100, min(500, (int)($_GET["s"] ?? 250)));
if(!$data){http_response_code(400);exit();}

// ============================================================
//  Pure-PHP QR Code Generator
//  Supports byte mode, version 1–10, ECC level M
//  Based on ISO/IEC 18004 standard
// ============================================================

// ── GF(256) tables ──────────────────────────────────────────
$GF_EXP = array_fill(0, 512, 0);
$GF_LOG = array_fill(0, 256, 0);
$x = 1;
for($i = 0; $i < 255; $i++){
    $GF_EXP[$i] = $x;
    $GF_LOG[$x] = $i;
    $x = ($x << 1) ^ ($x >= 128 ? 0x11D : 0);
    $x &= 0xFF;
}
for($i = 255; $i < 512; $i++) $GF_EXP[$i] = $GF_EXP[$i - 255];

function gf_mul($a, $b){
    global $GF_EXP, $GF_LOG;
    if(!$a || !$b) return 0;
    return $GF_EXP[($GF_LOG[$a] + $GF_LOG[$b]) % 255];
}

function rs_generator($n){
    global $GF_EXP;
    $p = [1];
    for($i = 0; $i < $n; $i++){
        $newp = array_fill(0, count($p)+1, 0);
        foreach($p as $j => $v){
            $newp[$j+1] ^= $v;
            $newp[$j]   ^= gf_mul($v, $GF_EXP[$i]);
        }
        $p = $newp;
    }
    return $p;
}

function rs_encode($data, $ec_len){
    $gen = rs_generator($ec_len);
    $rem = array_fill(0, $ec_len, 0);
    foreach($data as $byte){
        $fac = $byte ^ array_shift($rem);
        $rem[] = 0;
        for($j = 0; $j < $ec_len; $j++)
            $rem[$j] ^= gf_mul($gen[$j+1] ?? 0, $fac);
    }
    return $rem;
}

// ── ECC data for version 1–10, level M ──────────────────────
// Format: [ec_codewords, [g1_blocks, g1_dc, g2_blocks, g2_dc]]
$ECC_M = [
    null,
    [10, [1,16,0,0]],  // v1
    [16, [1,28,0,0]],  // v2
    [26, [1,44,0,0]],  // v3
    [18, [2,32,0,0]],  // v4
    [24, [2,43,0,0]],  // v5
    [16, [4,27,0,0]],  // v6
    [18, [4,31,0,0]],  // v7
    [22, [2,38,2,39]], // v8
    [22, [3,36,2,37]], // v9
    [26, [4,43,1,44]], // v10
];

// ── Encode data bytes ────────────────────────────────────────
$bytes = [];
for($i = 0; $i < strlen($data); $i++) $bytes[] = ord($data[$i]);
$len = count($bytes);

// Pick version
$ver = 1;
while($ver <= 10 && $ECC_M[$ver][1][0]*$ECC_M[$ver][1][1] + $ECC_M[$ver][1][2]*$ECC_M[$ver][1][3] < $len + 3)
    $ver++;
if($ver > 10){ header('Content-Type: image/png'); imagepng(imagecreate(1,1)); exit(); }

$ec_info = $ECC_M[$ver];
$ec_len  = $ec_info[0];
[$g1n,$g1k,$g2n,$g2k] = $ec_info[1];
$total_dc = $g1n*$g1k + $g2n*$g2k;

// Build bit stream: mode(0100) + length(8bits) + data + terminator + padding
$bits = [];
foreach([0,1,0,0] as $b) $bits[] = $b; // byte mode
for($i = 7; $i >= 0; $i--) $bits[] = ($len >> $i) & 1;
foreach($bytes as $byte)
    for($i = 7; $i >= 0; $i--) $bits[] = ($byte >> $i) & 1;
for($i = 0; $i < 4 && count($bits) < $total_dc*8; $i++) $bits[] = 0;
while(count($bits) % 8) $bits[] = 0;

// Padding bytes
$pads = [0xEC, 0x11]; $pi = 0;
while(count($bits) < $total_dc*8){
    $p = $pads[$pi++ % 2];
    for($i = 7; $i >= 0; $i--) $bits[] = ($p >> $i) & 1;
}

// Convert to bytes
$dc = [];
for($i = 0; $i < count($bits); $i+=8){
    $b = 0;
    for($j = 0; $j < 8; $j++) $b = ($b<<1) | $bits[$i+$j];
    $dc[] = $b;
}

// Split into blocks and compute EC
$dc_blocks = []; $ec_blocks = []; $idx = 0;
for($b = 0; $b < $g1n; $b++){ $dc_blocks[] = array_slice($dc,$idx,$g1k); $idx+=$g1k; }
for($b = 0; $b < $g2n; $b++){ $dc_blocks[] = array_slice($dc,$idx,$g2k); $idx+=$g2k; }
foreach($dc_blocks as $bl) $ec_blocks[] = rs_encode($bl, $ec_len);

// Interleave
$result = [];
$max_dc = max($g1k, $g2k > 0 ? $g2k : 0);
for($i = 0; $i < $max_dc; $i++)
    foreach($dc_blocks as $b)
        if($i < count($b)) $result[] = $b[$i];
for($i = 0; $i < $ec_len; $i++)
    foreach($ec_blocks as $b)
        $result[] = $b[$i];

// Final bits + remainder
$final = [];
foreach($result as $byte)
    for($i = 7; $i >= 0; $i--) $final[] = ($byte >> $i) & 1;
$rem = [0,7,7,7,7,7,0,0,0,0,0];
for($i = 0; $i < $rem[$ver]; $i++) $final[] = 0;

// ── Build matrix ─────────────────────────────────────────────
$N = $ver*4 + 17;
$M = array_fill(0, $N, array_fill(0, $N, 0)); // module values
$F = array_fill(0, $N, array_fill(0, $N, 0)); // function pattern mask

function setM(&$M, &$F, $r, $c, $v){ $M[$r][$c]=$v; $F[$r][$c]=1; }

function fillRect(&$M, &$F, $r, $c, $h, $w, $v){
    for($dr=0;$dr<$h;$dr++) for($dc=0;$dc<$w;$dc++) setM($M,$F,$r+$dr,$c+$dc,$v);
}

// Finder patterns (top-left, top-right, bottom-left)
function addFinder(&$M, &$F, $r, $c, $N){
    fillRect($M,$F,$r,$c,7,7,1);
    fillRect($M,$F,$r+1,$c+1,5,5,0);
    fillRect($M,$F,$r+2,$c+2,3,3,1);
    // Separators
    for($i=0;$i<8;$i++){
        if($r==0){ setM($M,$F,7,$c+$i>=$N?$c+$i:$c+$i,0); }
        if($c==0){ setM($M,$F,$r+$i,7,0); }
    }
    if($r==0&&$c==0){ fillRect($M,$F,7,0,1,8,0); fillRect($M,$F,0,7,8,1,0); }
    elseif($r==0)   { fillRect($M,$F,7,$N-8,1,8,0); fillRect($M,$F,0,$N-8,8,1,0); }
    else             { fillRect($M,$F,$N-8,0,1,8,0); fillRect($M,$F,$N-8,7,8,1,0); }
}
addFinder($M,$F,0,0,$N);
addFinder($M,$F,0,$N-7,$N);
addFinder($M,$F,$N-7,0,$N);

// Dark module
setM($M,$F,$N-8,8,1);

// Timing patterns
for($i=8;$i<$N-8;$i++){ setM($M,$F,6,$i,($i&1)?0:1); setM($M,$F,$i,6,($i&1)?0:1); }

// Alignment patterns
$ALN=[null,null,[6,18],[6,22],[6,26],[6,30],[6,34],[6,22,38],[6,24,42],[6,28,46],[6,32,50]];
if($ver>=2 && isset($ALN[$ver])){
    $coords=$ALN[$ver];
    foreach($coords as $ar) foreach($coords as $ac)
        if(!$F[$ar][$ac]){ fillRect($M,$F,$ar-2,$ac-2,5,5,1); fillRect($M,$F,$ar-1,$ac-1,3,3,0); setM($M,$F,$ar,$ac,1); }
}

// Format info (ECC=M=01, mask=0=000 → data=01000=8)
// Generator: x^10+x^8+x^5+x^4+x^2+x+1 = 0x537
$fmtData = 8 << 10;
$g = 0x537;
for($i=14;$i>=10;$i--) if($fmtData>>$i) $fmtData ^= ($g<<($i-10));
$fmt = ((8<<10)|$fmtData) ^ 0x5412;

$fmtPositions = [[8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],[7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]];
foreach($fmtPositions as $k=>[$fr,$fc]){
    setM($M,$F,$fr,$fc,($fmt>>$k)&1);
}
// Copy to other locations
for($i=0;$i<7;$i++){ setM($M,$F,$N-1-$i,8,($fmt>>$i)&1); setM($M,$F,8,$N-1-$i,($fmt>>(14-$i))&1); }
setM($M,$F,8,$N-8,($fmt>>7)&1);

// Place data bits
$bi = 0;
for($right=$N-1;$right>=1;$right-=2){
    if($right==6) $right=5;
    $upward = (intdiv($right+1,2)%2)==0;
    for($vert=0;$vert<$N;$vert++){
        for($j=0;$j<2;$j++){
            $c=$right-$j;
            $r=$upward?($N-1-$vert):$vert;
            if(!$F[$r][$c] && $bi<count($final)){
                // mask 0: (r+c) % 2 == 0
                $mask=(($r+$c)%2==0)?1:0;
                $M[$r][$c]=($final[$bi]^$mask);
                $bi++;
            }
        }
    }
}

// ── Render as PNG via GD ─────────────────────────────────────
$border = 4; // quiet zone in modules
$total  = $N + 2*$border;
$cell   = max(1, intdiv($size, $total));
$img_size = $total * $cell;

$img = imagecreate($img_size, $img_size);
$white = imagecolorallocate($img, 255, 255, 255);
$black = imagecolorallocate($img, 0, 0, 0);

imagefilledrectangle($img, 0, 0, $img_size-1, $img_size-1, $white);

for($r=0;$r<$N;$r++){
    for($c=0;$c<$N;$c++){
        if($M[$r][$c]){
            $x1=($c+$border)*$cell; $y1=($r+$border)*$cell;
            imagefilledrectangle($img,$x1,$y1,$x1+$cell-1,$y1+$cell-1,$black);
        }
    }
}

header('Content-Type: image/png');
header('Cache-Control: no-store');
imagepng($img);
imagedestroy($img);