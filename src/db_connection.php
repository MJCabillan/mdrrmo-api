<?php
declare(strict_types=1);
if (!function_exists('getDatabaseConnection')) {
 function getDatabaseConnection(): PDO {
  static $pdo=null; if($pdo instanceof PDO)return $pdo;
  $url=getenv('DATABASE_URL'); if(!$url)throw new RuntimeException('DATABASE_URL is not configured.');
  $p=parse_url($url); if(!$p||empty($p['host'])||empty($p['user'])||!isset($p['pass'])||empty($p['path']))throw new RuntimeException('DATABASE_URL is invalid.');
  $q=[];parse_str($p['query']??'',$q);
  $dsn=sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',$p['host'],(int)($p['port']??5432),rawurldecode(ltrim($p['path'],'/')),$q['sslmode']??'require');
  $pdo=new PDO($dsn,rawurldecode($p['user']),rawurldecode($p['pass']),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>10]);
  $pdo->exec("CREATE TABLE IF NOT EXISTS public.emergency_incidents (incident_id BIGSERIAL PRIMARY KEY, emergency_type VARCHAR(80) NOT NULL, latitude DOUBLE PRECISION NOT NULL, longitude DOUBLE PRECISION NOT NULL, gps_accuracy DOUBLE PRECISION NULL, geom geometry(Point,4326) NOT NULL, description TEXT NOT NULL, persons_affected INTEGER NOT NULL DEFAULT 0, status VARCHAR(40) NOT NULL DEFAULT 'reported', reported_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP, photo_data BYTEA NULL, photo_mime VARCHAR(80) NULL, photo_name VARCHAR(255) NULL)");
  $pdo->exec("CREATE INDEX IF NOT EXISTS emergency_incidents_reported_at_idx ON public.emergency_incidents(reported_at DESC)");
  return $pdo;
 }
}
