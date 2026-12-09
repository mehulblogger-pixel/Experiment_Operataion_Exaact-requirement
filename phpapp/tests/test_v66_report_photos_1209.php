<?php
// ============================================================================
//  RPT-04 (owner, 9 Dec 2026): "no message nor photo is shown while we are uploading or taking
//  photos … photos are not geotagged nor have time stamp on it." Approved stamp: date-time (server
//  clock), GPS, job, name — burnt onto the bottom of every report photo.
// ============================================================================
t_section('Report photos: stamp, visible progress, no silent failures');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'rp' . getmypid();
$im = imagecreatetruecolor(1600, 1200);
imagefilledrectangle($im, 0, 0, 1600, 1200, imagecolorallocate($im, 200, 210, 220));
ob_start(); imagejpeg($im, null, 90); $jpg = ob_get_clean(); imagedestroy($im);

$pdo->prepare("INSERT INTO inspectors (name, status) VALUES (?, 'ACTIVE')")->execute(["Ravi $tag"]); $INS = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code, inspector_id, created_at) VALUES (?,?,?)")->execute(["JOB-$tag", $INS, date('c')]); $J = (int) $pdo->lastInsertId();
$doc = ['id' => 0, 'irn' => 'X', 'job_id' => $J, 'inspector_id' => $INS];
$lines = idems_photo_stamp_lines($doc, '19.076000, 72.877700, 12');
t_ok(strpos($lines[0], date('d-m-Y')) === 0, 'line 1 starts with today\'s date from the server clock: ' . $lines[0]);
t_ok(strpos($lines[0], '19.07600 N, 72.87770 E (+/-12 m)') !== false, 'line 1 carries the location and its accuracy');
t_eq($lines[1], "JOB-$tag  Ravi $tag", 'line 2: the job number and the inspector');
t_ok(strpos(idems_photo_stamp_lines($doc, '')[0], 'location not captured') !== false, 'no location: the stamp says so instead of leaving it out');

[$out, $mime] = idems_photo_stamp($jpg, 'image/jpeg', $lines);
$o = imagecreatefromstring($out);
t_ok($mime === 'image/jpeg' && $o && imagesx($o) === 1600 && imagesy($o) === 1200, 'the stamped photo keeps its size');
$bottom = imagecolorat($o, 800, 1195); $top = imagecolorat($o, 800, 10);
t_ok((($bottom >> 16) & 255) < 120 && (($top >> 16) & 255) > 180, 'a dark band is burnt across the bottom; the rest of the photo is untouched');
$white = 0; for ($x = 20; $x < 900; $x += 2) for ($y = 1120; $y < 1199; $y += 2) { $c = imagecolorat($o, $x, $y); if ((($c >> 16) & 255) > 200 && (($c >> 8) & 255) > 200) $white++; }
t_ok($white > 200, 'white lettering is on the band');
if (getenv('STAMP_DUMP')) file_put_contents((string) getenv('STAMP_DUMP'), $out);
[$same, ] = idems_photo_stamp('not an image', 'image/jpeg', $lines);
t_eq($same, 'not an image', 'a file GD cannot read is kept as it was (never lost)');

$ide = (string) file_get_contents($root . '/lib/idems.php');
t_ok(strpos($ide, "if (\$problems) flash('Not attached: '") !== false, 'a photo that did not arrive is named with the reason (it was skipped silently)');
t_ok(strpos($ide, '$sha = sha1($bytes);      // of the photo itself, before the stamp') !== false, 'the same photo uploaded twice is still caught (fingerprint taken before the stamp)');
$fl = (string) file_get_contents($root . '/views/ops/idems/fill.php');
t_ok(strpos($fl, "new photo' + (list.length === 1 ? '' : 's') + ' ready — press Save") !== false, 'the phone shows each new photo at once with "ready — press Save"');
t_ok(strpos($fl, "bag[key] = (bag[key] || []).concat(") !== false, 'a second "Take photo" adds to the first instead of replacing it');
t_ok(strpos($fl, "enableHighAccuracy: true") !== false, 'the location is asked for as the camera opens');
$pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$J]); $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$INS]);
