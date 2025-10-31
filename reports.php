<?php
header('Content-Type: application/json');

$dataDir = __DIR__ . '/data';
$dataFile = $dataDir . '/reports.json';

function out($x){ echo json_encode($x, JSON_UNESCAPED_SLASHES); exit; }
function fail($code,$msg){ http_response_code($code); out(['error'=>$msg]); }

if (!is_dir($dataDir)) { @mkdir($dataDir, 0775, true); }
if (!file_exists($dataFile)) {
  if (@file_put_contents($dataFile, '[]') === false) fail(500, 'init failed');
  @chmod($dataFile, 0664);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
  if (isset($_GET['action']) && $_GET['action'] === 'diag' && (($_GET['token'] ?? '') === 'admin123')) {
    out([
      'path' => $dataFile,
      'dir_exists' => is_dir($dataDir),
      'dir_writable' => is_writable($dataDir),
      'file_exists' => file_exists($dataFile),
      'file_writable' => is_writable($dataFile),
      'size' => @filesize($dataFile)
    ]);
  }
  $json = @file_get_contents($dataFile);
  if ($json === false) fail(500, 'read failed');
  $arr = json_decode($json, true);
  if (!is_array($arr)) $arr = [];
  out($arr);
}

if ($method === 'POST') {
  $raw = file_get_contents('php://input');
  $data = json_decode($raw, true);
  if (!is_array($data) || !count($data)) $data = $_POST;

  $action = $data['action'] ?? 'create';
  $json = @file_get_contents($dataFile);
  $arr = is_array($_a = json_decode($json, true)) ? $_a : [];

  if ($action === 'create') {
    foreach (['name','type','image','location'] as $k) { if (!isset($data[$k])) fail(400, "missing $k"); }
    $item = [
      'id'        => bin2hex(random_bytes(8)),
      'name'      => (string)$data['name'],
      'type'      => (string)$data['type'],
      'message'   => isset($data['message']) ? (string)$data['message'] : '',
      'location'  => $data['location'],
      'image'     => (string)$data['image'],
      'checked'   => false,
      'createdAt' => isset($data['createdAt']) ? (int)$data['createdAt'] : (int)round(microtime(true)*1000)
    ];
    $arr[] = $item;
    $tmp = $dataFile . '.tmp';
    if (@file_put_contents($tmp, json_encode($arr, JSON_UNESCAPED_SLASHES)) === false) fail(500, 'write failed');
    if (!@rename($tmp, $dataFile)) fail(500, 'commit failed');
    out(['ok'=>true,'id'=>$item['id']]);
  } elseif ($action === 'check') {
    $id = $data['id'] ?? ''; if (!$id) fail(400, 'missing id');
    $found = false;
    foreach ($arr as &$r) { if (($r['id'] ?? '') === $id) { $r['checked'] = true; $found = true; break; } }
    if (!$found) fail(404, 'not found');
    $tmp = $dataFile . '.tmp';
    if (@file_put_contents($tmp, json_encode($arr, JSON_UNESCAPED_SLASHES)) === false) fail(500, 'write failed');
    if (!@rename($tmp, $dataFile)) fail(500, 'commit failed');
    out(['ok'=>true]);
  } elseif ($action === 'delete') {
    if (($data['token'] ?? '') !== 'admin123') fail(403, 'forbidden');
    $id = $data['id'] ?? ''; if (!$id) fail(400, 'missing id');
    $new = []; $rm = false;
    foreach ($arr as $r) { if (($r['id'] ?? '') === $id) { $rm = true; continue; } $new[] = $r; }
    if (!$rm) fail(404, 'not found');
    $tmp = $dataFile . '.tmp';
    if (@file_put_contents($tmp, json_encode($new, JSON_UNESCAPED_SLASHES)) === false) fail(500, 'write failed');
    if (!@rename($tmp, $dataFile)) fail(500, 'commit failed');
    out(['ok'=>true]);
  } elseif ($action === 'purge') {
    if (($data['token'] ?? '') !== 'admin123') fail(403, 'forbidden');
    $tmp = $dataFile . '.tmp';
    if (@file_put_contents($tmp, '[]') === false) fail(500, 'write failed');
    if (!@rename($tmp, $dataFile)) fail(500, 'commit failed');
    out(['ok'=>true]);
  } else {
    fail(400, 'bad action');
  }
}

fail(405, 'method not allowed');
