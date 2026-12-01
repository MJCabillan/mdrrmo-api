<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
$origin='https://mdrrmo-constituents-btl5.hatchable.site';
if(($_SERVER['HTTP_ORIGIN']??'')===$origin){header('Access-Control-Allow-Origin: '.$origin);header('Vary: Origin');}
header('Access-Control-Allow-Methods: POST, OPTIONS');header('Access-Control-Allow-Headers: Content-Type, Authorization');header('Access-Control-Max-Age: 86400');
function respond(int $s,array $d):never{http_response_code($s);echo json_encode($d,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);exit;}
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){http_response_code(204);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST, OPTIONS');respond(405,['success'=>false,'message'=>'Use POST to submit an emergency report.']);}
try{
 require_once dirname(__DIR__,2).'/src/db_connection.php';
 $type=trim((string)($_POST['emergency_type']??''));$desc=trim((string)($_POST['description']??''));$persons=$_POST['persons_affected']??null;$lr=$_POST['latitude']??null;$lor=$_POST['longitude']??null;$ar=$_POST['gps_accuracy']??null;
 if(!in_array($type,['Flood','Fire','Landslide','Road Accident','Medical Emergency','Storm/Typhoon','Earthquake','Other'],true))respond(422,['success'=>false,'message'=>'Please select a valid emergency type.']);
 if($desc===''||strlen($desc)>5000)respond(422,['success'=>false,'message'=>'Description is required and must not exceed 5000 characters.']);
 if($persons===null||filter_var($persons,FILTER_VALIDATE_INT)===false||(int)$persons<0|| (int)$persons>10000)respond(422,['success'=>false,'message'=>'Enter a valid number of persons affected.']);
 if(!is_numeric($lr)||!is_numeric($lor))respond(422,['success'=>false,'message'=>'Valid GPS coordinates are required.']);
 $lat=(float)$lr;$lon=(float)$lor;if($lat < -90||$lat>90||$lon < -180||$lon>180)respond(422,['success'=>false,'message'=>'GPS coordinates are outside the valid range.']);
 $acc=null;if($ar!==null&&$ar!==''){if(!is_numeric($ar)||(float)$ar<0)respond(422,['success'=>false,'message'=>'GPS accuracy must be non-negative.']);$acc=(float)$ar;}
 $bytes=null;$mime=null;$name=null;
 if(isset($_FILES['photo'])&&$_FILES['photo']['error']!==UPLOAD_ERR_NO_FILE){
  $f=$_FILES['photo'];if($f['error']!==UPLOAD_ERR_OK)respond(422,['success'=>false,'message'=>'Photo upload failed.']);
  if((int)$f['size']>5*1024*1024)respond(422,['success'=>false,'message'=>'Photo must not exceed 5 MB.']);
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
  if(!in_array($mime,['image/jpeg','image/png','image/webp'],true))respond(422,['success'=>false,'message'=>'Upload a JPG, PNG, or WebP image.']);
  $bytes=file_get_contents($f['tmp_name']);if($bytes===false)throw new RuntimeException('Unable to read uploaded photo.');$name=basename((string)$f['name']);
 }
 $pdo=getDatabaseConnection();$sql="INSERT INTO public.emergency_incidents(emergency_type,latitude,longitude,gps_accuracy,geom,description,persons_affected,status,reported_at,updated_at,photo_data,photo_mime,photo_name) VALUES(:t,:lat,:lon,:acc,ST_SetSRID(ST_MakePoint(:glon,:glat),4326),:d,:p,'reported',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,:photo,:mime,:name) RETURNING incident_id,reported_at";
 $st=$pdo->prepare($sql);$st->bindValue(':t',$type);$st->bindValue(':lat',$lat);$st->bindValue(':lon',$lon);$st->bindValue(':acc',$acc,$acc===null?PDO::PARAM_NULL:PDO::PARAM_STR);$st->bindValue(':glon',$lon);$st->bindValue(':glat',$lat);$st->bindValue(':d',$desc);$st->bindValue(':p',(int)$persons,PDO::PARAM_INT);$st->bindValue(':photo',$bytes,$bytes===null?PDO::PARAM_NULL:PDO::PARAM_LOB);$st->bindValue(':mime',$mime,$mime===null?PDO::PARAM_NULL:PDO::PARAM_STR);$st->bindValue(':name',$name,$name===null?PDO::PARAM_NULL:PDO::PARAM_STR);$st->execute();$row=$st->fetch();if(!$row)throw new RuntimeException('Insert did not return incident reference.');
 respond(201,['success'=>true,'message'=>'Emergency report submitted successfully.','incident_id'=>(int)$row['incident_id'],'reported_at'=>$row['reported_at']]);
}catch(Throwable $e){error_log('MDRRMO create API error: '.get_class($e).': '.$e->getMessage());respond(500,['success'=>false,'message'=>'Unable to save the emergency report. Check Render server configuration and logs.']);}
