<?php
/** Stream table schema/data and views from the application's current MySQL database. */
function sb_mysql_identifier(string $name):string{return '`'.str_replace('`','``',$name).'`';}
function sb_mysql_dump(PDO $pdo,string $destination):void {
 $out=fopen($destination,'wb');if(!$out)throw new RuntimeException('Cannot create SQL backup');
 $write=static function(string $text)use($out):void{while($text!==''){$count=fwrite($out,$text);if($count===false||$count===0)throw new RuntimeException('Cannot write SQL backup');$text=substr($text,$count);}};
 $buffered=null;
 try{
  $buffered=$pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
  $objects=$pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
  $charset=(string)$pdo->query('SELECT @@character_set_connection')->fetchColumn();if(!preg_match('/^[a-z0-9_]+$/i',$charset))throw new RuntimeException('Unsupported connection character set');
  $mode=(string)$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();if(!str_contains($mode,'NO_AUTO_VALUE_ON_ZERO'))$mode.=($mode!==''?',':'').'NO_AUTO_VALUE_ON_ZERO';
  $write("-- AnMirai MySQL backup: ".date('c')."\n-- Tables, data and views; stored routines, triggers and events are not included.\nSET @ESCO_OLD_FK=@@FOREIGN_KEY_CHECKS;\nSET @ESCO_OLD_MODE=@@SQL_MODE;\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES ".$charset.";\nSET SQL_MODE=".$pdo->quote($mode).";\n\n");
  $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
  foreach($objects as [$name,$type]){
   if(strtoupper($type)!=='BASE TABLE')continue;$table=sb_mysql_identifier($name);
   $ddl=$pdo->query('SHOW CREATE TABLE '.$table)->fetch(PDO::FETCH_NUM);if(!$ddl||!isset($ddl[1]))throw new RuntimeException('Cannot read schema: '.$name);
   $write('DROP TABLE IF EXISTS '.$table.";\n".$ddl[1].";\n");
   $columns=$pdo->query('SHOW FULL COLUMNS FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);$names=[];$binary=[];
   foreach($columns as $column){if(preg_match('/(?:VIRTUAL|STORED) GENERATED/i',(string)$column['Extra']))continue;$names[]=$column['Field'];$binary[$column['Field']]=(bool)preg_match('/^(?:bit|binary|varbinary|tinyblob|blob|mediumblob|longblob|geometry|point|linestring|polygon|multipoint|multilinestring|multipolygon|geometrycollection)\b/i',$column['Type']);}
   if(!$names)continue;
   $list=implode(',',array_map('sb_mysql_identifier',$names));
   $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);$rows=$pdo->query('SELECT '.$list.' FROM '.$table);
   try{while($row=$rows->fetch(PDO::FETCH_ASSOC)){$values=[];foreach($names as $name){$value=$row[$name];if($value===null)$values[]='NULL';elseif($binary[$name])$values[]="X'".bin2hex((string)$value)."'";else{$quoted=$pdo->quote((string)$value);if($quoted===false)throw new RuntimeException('Cannot quote database value');$values[]=$quoted;}}$write('INSERT INTO '.$table.' ('.$list.') VALUES ('.implode(',',$values).");\n");}}
   finally{$rows->closeCursor();$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);}
   $write("\n");
  }
  // Stand-in tables allow restoring views which depend on other views in any name order.
  foreach($objects as [$name,$type])if(strtoupper($type)==='VIEW'){$view=sb_mysql_identifier($name);$columns=$pdo->query('SHOW FULL COLUMNS FROM '.$view)->fetchAll(PDO::FETCH_ASSOC);$definitions=[];foreach($columns as $column)$definitions[]=sb_mysql_identifier($column['Field']).' '.$column['Type'].' NULL';$write('DROP VIEW IF EXISTS '.$view.";\nDROP TABLE IF EXISTS ".$view.";\nCREATE TABLE ".$view.' ('.implode(',',$definitions).");\n");}
  foreach($objects as [$name,$type])if(strtoupper($type)==='VIEW'){$view=sb_mysql_identifier($name);$ddl=$pdo->query('SHOW CREATE VIEW '.$view)->fetch(PDO::FETCH_NUM);if(!$ddl||!isset($ddl[1]))throw new RuntimeException('Cannot read view: '.$name);$write('DROP TABLE IF EXISTS '.$view.";\n".$ddl[1].";\n\n");}
  $pdo->commit();$write("SET FOREIGN_KEY_CHECKS=@ESCO_OLD_FK;\nSET SQL_MODE=@ESCO_OLD_MODE;\n");
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
 finally{if($buffered!==null)$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);fclose($out);}
}

