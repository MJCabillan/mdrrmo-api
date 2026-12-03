<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
$allowedOrigins=['https://mdrrmo-constituents-btl5.hatchable.site','https://mdrrmo-command-o95w.hatchable.site'];$requestOrigin=$_SERVER['HTTP_ORIGIN']??'';if(in_array($requestOrigin,$allowedOrigins,true)){header('Access-Control-Allow-Origin: '.$requestOrigin);header('Vary: Origin');}
header('Access-Control-Allow-Methods: GET, OPTIONS');header('Access-Control-Allow-Headers: Content-Type, Authorization');header('Cache-Control: no-store');
function listReply(int $s,array $d):never{http_response_code($s);echo json_encode($d,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){http_response_code(204);exit;}if($_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET, OPTIONS');listReply(405,['success'=>false,'message'=>'Use GET.']);}
try{
 require_once dirname(__DIR__,2).'/src/db_connection.php';
 $sql='SELECT incident_id,emergency_type,description,persons_affected,latitude,longitude,gps_accuracy,status,reported_at,(photo_data IS NOT NULL) AS has_photo FROM public.emergency_incidents WHERE 1=1';$params=[];
 if(!empty($_GET['status'])){$sql.=' AND LOWER(status)=LOWER(:status)';$params['status']=trim((string)$_GET['status']);}
 if(!empty($_GET['type'])){$sql.=' AND LOWER(emergency_type)=LOWER(:type)';$params['type']=trim((string)$_GET['type']);}
 $lim=filter_var($_GET['limit']??100,FILTER_VALIDATE_INT);if($lim===false)$lim=100;$sql.=' ORDER BY reported_at DESC,incident_id DESC LIMIT '.max(1,min(500,$lim));
 $st=getDatabaseConnection()->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
 foreach($rows as &$r){$r['incident_id']=(int)$r['incident_id'];$r['persons_affected']=(int)$r['persons_affected'];foreach(['latitude','longitude','gps_accuracy'] as $k){if($r[$k]!==null)$r[$k]=(float)$r[$k];}$r['has_photo']=filter_var($r['has_photo'],FILTER_VALIDATE_BOOLEAN);}unset($r);
 listReply(200,['success'=>true,'message'=>'Emergency reports retrieved successfully.','count'=>count($rows),'data'=>$rows]);
}catch(Throwable $e){error_log('MDRRMO list API error: '.$e->getMessage());listReply(500,['success'=>false,'message'=>'Unable to retrieve incident reports. Check Render server logs.']);}
