<?php
declare(strict_types=1);
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);if(!$id||$id<1){http_response_code(400);exit;}
try{require_once dirname(__DIR__,2).'/src/db_connection.php';$st=getDatabaseConnection()->prepare('SELECT photo_data,photo_mime FROM public.emergency_incidents WHERE incident_id=:id AND photo_data IS NOT NULL');$st->execute([':id'=>$id]);$r=$st->fetch();if(!$r){http_response_code(404);exit;}header('Content-Type: '.$r['photo_mime']);header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');echo $r['photo_data'];}catch(Throwable $e){error_log('MDRRMO photo API error: '.$e->getMessage());http_response_code(500);}
