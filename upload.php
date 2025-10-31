<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error'=>'Method not allowed']); exit; }
if (!isset($_FILES['file'])) { http_response_code(400); echo json_encode(['error'=>'No file field in request']); exit; }

$errMap=[UPLOAD_ERR_OK=>'OK',UPLOAD_ERR_INI_SIZE=>'upload_max_filesize',UPLOAD_ERR_FORM_SIZE=>'MAX_FILE_SIZE',UPLOAD_ERR_PARTIAL=>'partial upload',UPLOAD_ERR_NO_FILE=>'no file',UPLOAD_ERR_NO_TMP_DIR=>'no tmp dir',UPLOAD_ERR_CANT_WRITE=>'disk write',UPLOAD_ERR_EXTENSION=>'extension stopped'];
$f=$_FILES['file']; if($f['error']!==UPLOAD_ERR_OK){ http_response_code(400); $msg=$errMap[$f['error']]??'upload error'; echo json_encode(['error'=>$msg,'code'=>$f['error']]); exit; }

$maxBytes=5*1024*1024; if($f['size']>$maxBytes){ http_response_code(413); echo json_encode(['error'=>'File too large (max 5MB).']); exit; }

$mime=null;
if(class_exists('finfo')){ $fi=new finfo(FILEINFO_MIME_TYPE); $mime=$fi->file($f['tmp_name']); }
elseif(function_exists('exif_imagetype')){ $t=exif_imagetype($f['tmp_name']); $map=[IMAGETYPE_JPEG=>'image/jpeg',IMAGETYPE_PNG=>'image/png',IMAGETYPE_WEBP=>'image/webp']; $mime=$map[$t]??null; }
elseif(function_exists('getimagesize')){ $info=getimagesize($f['tmp_name']); $mime=$info['mime']??null; }
if(!$mime){ http_response_code(415); echo json_encode(['error'=>'Cannot determine file type']); exit; }

$allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp']; if(!isset($allowed[$mime])){ http_response_code(415); echo json_encode(['error'=>'Unsupported file type: '.$mime]); exit; }

$ext=$allowed[$mime];
$basename=date('Ymd_His').'-'.bin2hex(random_bytes(6));
$targetDir=__DIR__.'/uploads';
$targetRel='uploads/'.$basename.'.'.$ext;
$targetAbs=$targetDir.'/'.$basename.'.'.$ext;

if(!is_dir($targetDir)){ if(!mkdir($targetDir,0755,true)){ http_response_code(500); echo json_encode(['error'=>'Failed to create uploads directory.']); exit; } }
if(!is_writable($targetDir)){ http_response_code(500); echo json_encode(['error'=>'Uploads directory is not writable.']); exit; }
if(!move_uploaded_file($f['tmp_name'],$targetAbs)){ http_response_code(500); echo json_encode(['error'=>'Failed to save file.']); exit; }

$basePath=rtrim(dirname($_SERVER['SCRIPT_NAME']),'/\\');
$publicPath=($basePath?$basePath:'').'/'.$targetRel;

$https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||(isset($_SERVER['HTTP_X_FORWARDED_PROTO'])&&$_SERVER['HTTP_X_FORWARDED_PROTO']==='https');
$scheme=$https?'https':'http';
$host=$_SERVER['HTTP_HOST'];
$absUrl=$scheme.'://'.$host.$publicPath;

echo json_encode(['url'=>$publicPath,'abs'=>$absUrl,'mime'=>$mime,'size'=>filesize($targetAbs)]);
