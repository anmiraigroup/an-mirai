<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/core.php';
require_once __DIR__.'/system_backup.php';
try{
 $pdo=db();$scope=in_array(($argv[1]??'full'),['database','files','full'],true)?($argv[1]??'full'):'full';$password=(string)getenv('ESCO_BACKUP_PASSPHRASE');
 if(strlen($password)<12)throw new RuntimeException('ESCO_BACKUP_PASSPHRASE environment variable must contain a backup password of at least 12 characters.');
 $result=hrm_backup_v2_create($pdo,$scope,$password,'scheduled');
 fwrite(STDOUT,'ESCO backup complete: '.$result['filename'].' ('.hrm_backup_v2_size($result['bytes']).')'.PHP_EOL);
}catch(Throwable $e){if(isset($pdo)&&$pdo instanceof PDO)hrm_backup_v2_audit($pdo,null,'scheduled','failed',$e->getMessage());error_log('ESCO scheduled backup failed: '.$e->getMessage());fwrite(STDERR,'ESCO scheduled backup failed. Check the PHP error log.'.PHP_EOL);exit(1);}
