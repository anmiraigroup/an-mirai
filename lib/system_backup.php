<?php
/**
 * AnMirai — one-request ZIP download of site files + MySQL.
 * Does not write a downloadable backup onto the hosting account.
 * Requires zlib and a DB connection through core.php.
 */
declare(strict_types=1);

final class HrmZipStream {
    private int $offset = 0;
    /** @var array<int,string> */
    private array $directory = [];
    private bool $closed = false;

    private function send(string $data):void {
        $length = strlen($data);
        if ($length > 0) {
            echo $data;
            $this->offset += $length;
        }
    }
    private static function dosDateTime(int $timestamp):array {
        $p = getdate($timestamp > 0 ? $timestamp : time());
        $year = max(1980,min(2107,$p['year']));
        return [(($p['hours'] & 31) << 11) | (($p['minutes'] & 63) << 5) | (($p['seconds'] >> 1) & 31),
            (($year - 1980) << 9) | (($p['mon'] & 15) << 5) | ($p['mday'] & 31)];
    }
    /** @param callable(callable(string):void):void $producer */
    public function add(string $path, callable $producer, int $timestamp=0):void {
        if ($this->closed) throw new RuntimeException('Archive already closed');
        if ($path === '' || strlen($path)>600 || str_contains($path, "\0") || str_contains($path,'\\') || str_starts_with($path,'/') || str_contains($path,'../')) {
            throw new RuntimeException('Invalid archive path.');
        }
        if (count($this->directory) >= 6000) throw new RuntimeException('Too many ZIP entries.');
        $name = $path;
        [$dt,$dd] = self::dosDateTime($timestamp);
        $start = $this->offset;
        // UTF-8 names + data descriptor, raw DEFLATE, no password protection.
        $this->send(pack('VvvvvvVVVvv',0x04034b50,20,0x0808,8,$dt,$dd,0,0,0,strlen($name),0).$name);
        $hash = hash_init('crc32b');
        $compressor = deflate_init(ZLIB_ENCODING_RAW,['level'=>4]);
        if ($compressor === false) throw new RuntimeException('zlib compression unavailable.');
        $rawSize = 0; $zipSize = 0;
        $write = function(string $chunk)use(&$rawSize,&$zipSize,$hash,$compressor):void {
            if ($chunk==='') return;
            $rawSize += strlen($chunk);
            if ($rawSize >= 0xffffffff) throw new RuntimeException('ZIP member too large.');
            hash_update($hash,$chunk);
            $compressed = deflate_add($compressor,$chunk,ZLIB_NO_FLUSH);
            if ($compressed === false) throw new RuntimeException('ZIP compression failure.');
            $zipSize += strlen($compressed);
            $this->send($compressed);
        };
        $producer($write);
        $last = deflate_add($compressor,'',ZLIB_FINISH);
        if ($last === false) throw new RuntimeException('ZIP finalization failure.');
        $zipSize += strlen($last);
        if ($zipSize>=0xffffffff || $this->offset >= 0xffffffff) throw new RuntimeException('ZIP exceeds 4 GB limit.');
        $this->send($last);
        $crc = hexdec(hash_final($hash));
        $this->send(pack('VVVV',0x08074b50,$crc,$zipSize,$rawSize));
        $this->directory[] = pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0x0808,8,$dt,$dd,$crc,$zipSize,$rawSize,strlen($name),0,0,0,0,0,$start).$name;
    }
    public function addFile(string $entry,string $realPath,int $timestamp=0):void {
        if (!is_file($realPath) || is_link($realPath) || !is_readable($realPath)) throw new RuntimeException('Unreadable or unsafe file: '.$entry);
        $this->add($entry,static function(callable $write)use($realPath):void {
            $fh=fopen($realPath,'rb');
            if (!$fh) throw new RuntimeException('Cannot open a website file.');
            try {
                while (!feof($fh)) {
                    $buf=fread($fh,65536);
                    if ($buf===false) throw new RuntimeException('Backup read error.');
                    if ($buf==='') {if(!feof($fh)) throw new RuntimeException('Unexpected empty read.');break;}
                    $write($buf);
                }
            } finally {fclose($fh);}
        },$timestamp ?: (filemtime($realPath)?:time()));
    }
    public function addText(string $entry,string $text):void {$this->add($entry,static function(callable $write)use($text):void {$write($text);});}
    public function finish():void {
        if ($this->closed) return;
        $centralOffset=$this->offset;
        foreach($this->directory as $entry) $this->send($entry);
        $centralSize=$this->offset-$centralOffset;
        $n=count($this->directory);
        if ($n>65535 || $this->offset>=0xffffffff) throw new RuntimeException('ZIP size limit exceeded.');
        $this->send(pack('VvvvvVVv',0x06054b50,0,0,$n,$n,$centralSize,$centralOffset,0));
        $this->closed=true;
    }
}

function hrm_backup_root():string {return dirname(__DIR__);}
/** Site files including config.php and uploaded images; excluded only updater's old backups. */
function hrm_backup_list_files():array {
    $root=hrm_backup_root();$rootReal=realpath($root);
    if (!$rootReal) throw new RuntimeException('Website root unavailable.');
    $out=[];$bytes=0;
    $walk=function(string $path,string $relative='')use(&$walk,&$out,&$bytes,$rootReal):void {
        $items=scandir($path);
        if ($items===false) throw new RuntimeException('Cannot read website directory.');
        foreach($items as $part){
            if($part==='.'||$part==='..')continue;
            $rel=$relative===''?$part:$relative.'/'.$part;
            // Historical updater snapshots are not active site files; they can be huge.
            if($rel==='storage/updates' || $rel==='storage/backups' || $rel==='.git')continue;
            $full=$path.DIRECTORY_SEPARATOR.$part;
            if(is_link($full))throw new RuntimeException('Symbolic link detected; refusing incomplete or unsafe backup.');
            $real=realpath($full);
            if(!$real||!str_starts_with($real,$rootReal.DIRECTORY_SEPARATOR))throw new RuntimeException('Unsafe file path.');
            if(is_dir($full)) { $walk($full,$rel);continue; }
            if(!is_file($full))continue;
            if(!is_readable($full))throw new RuntimeException('Cannot read a site file: '.$rel);
            $size=filesize($full);
            if($size===false)throw new RuntimeException('Cannot determine file size.');
            $bytes+=$size;
            if(count($out)>5000 || $bytes>30*1024*1024) throw new RuntimeException('Website data exceeds 30 MB safety threshold. Download site files via FTP and export MySQL using phpMyAdmin.');
            $out[$rel]=['path'=>$full,'size'=>$size,'mtime'=>filemtime($full)?:time()];
        }
    };
    $walk($root);ksort($out,SORT_STRING);
    return ['files'=>$out,'bytes'=>$bytes];
}

/** @return array<string,string> table => BASE TABLE|VIEW */
function hrm_backup_tables(PDO $pdo):array {
    $result=$pdo->query('SHOW FULL TABLES');
    $tables=[];
    while($row=$result->fetch(PDO::FETCH_NUM)) {
        $name=(string)($row[0]??'');$type=strtoupper((string)($row[1]??''));
        if(!preg_match('/^[A-Za-z0-9_]+$/D',$name))throw new RuntimeException('Unsupported database object name.');
        if($type!=='BASE TABLE')throw new RuntimeException('Database views detected. Please export the whole database from phpMyAdmin to avoid an incomplete backup.');
        $tables[$name]=$type;
    }
    return $tables;
}
function hrm_backup_db_estimate(PDO $pdo):int {
    try {
        $r=$pdo->query('SHOW TABLE STATUS');$size=0;
        foreach($r as $table) $size+=(int)($table['Data_length']??0);
        return $size;
    }catch(Throwable $e){return 0;}
}
function hrm_backup_preflight(PDO $pdo):array {
    if(!function_exists('deflate_init'))throw new RuntimeException('PHP zlib is unavailable on this hosting.');
    $files=hrm_backup_list_files();
    $tables=hrm_backup_tables($pdo);
    $estimated=hrm_backup_db_estimate($pdo);
    if($estimated>15*1024*1024)throw new RuntimeException('Estimated database size exceeds 15 MB. Use phpMyAdmin Export plus FTP instead.');
    foreach(array_keys($tables) as $name){
        $safe='`'.$name.'`';
        $ddl=$pdo->query('SHOW CREATE TABLE '.$safe)->fetch(PDO::FETCH_NUM);
        if(!$ddl || empty($ddl[1]))throw new RuntimeException('Cannot export schema for '.$name);
        $q=$pdo->query('SELECT * FROM '.$safe.' LIMIT 0');$q->closeCursor();
    }
    // Stored programs / triggers cannot be recovered with a basic table backup.
    $triggers=$pdo->query('SHOW TRIGGERS')->fetchAll();
    if($triggers) throw new RuntimeException('MySQL triggers detected. Use phpMyAdmin complete export for a restorable backup.');
    return ['files'=>$files,'tables'=>$tables,'db_estimate'=>$estimated];
}
function hrm_backup_export_sql(PDO $pdo,array $tables,callable $write):void {
    $write("-- AnMirai SQL export — ".date('c')."\n-- Generated for manual restoration by a database administrator.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
    foreach(array_keys($tables) as $name){
        $sqlName='`'.$name.'`';
        $created=$pdo->query('SHOW CREATE TABLE '.$sqlName)->fetch(PDO::FETCH_NUM);
        if(!$created||empty($created[1]))throw new RuntimeException('Unable to export table schema.');
        $write("\n-- Table {$name}\nDROP TABLE IF EXISTS {$sqlName};\n".$created[1].";\n");
        $query=$pdo->query('SELECT * FROM '.$sqlName);
        $types=[];
        for($i=0;$i<$query->columnCount();$i++){
            $colInfo=$query->getColumnMeta($i)?:[];
            $colName=(string)($colInfo['name']??'');
            $native=strtoupper((string)($colInfo['native_type']??''));
            $flags=(array)($colInfo['flags']??[]);
            $types[$colName]=in_array($native,['BLOB','TINY_BLOB','MEDIUM_BLOB','LONG_BLOB','BIT','GEOMETRY'],true)
                || in_array('binary',$flags,true);
        }
        while($row=$query->fetch(PDO::FETCH_ASSOC)){
            $names=[];$values=[];
            foreach($row as $col=>$value){
                $names[]='`'.str_replace('`','``',$col).'`';
                if($value===null){$values[]='NULL';continue;}
                if($types[$col]??false){$values[]='0x'.bin2hex((string)$value);continue;}
                // Quoted text also round-trips correctly into numeric/date columns.
                $quoted=$pdo->quote((string)$value);
                if($quoted===false)throw new RuntimeException('Unable to quote MySQL value.');
                $values[]=$quoted;
            }
            $write('INSERT INTO '.$sqlName.' ('.implode(',',$names).') VALUES ('.implode(',',$values).");\n");
        }
        $query->closeCursor();
    }
    $write("\nSET FOREIGN_KEY_CHECKS=1;\n");
}
function hrm_backup_download(array $state,PDO $pdo):never {
    if(headers_sent())throw new RuntimeException('Response headers already sent.');
    while(ob_get_level()>0){ob_end_clean();}
    $filename='ESCO_HRM_BACKUP_'.date('Ymd_His').'.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Content-Security-Policy: sandbox');
    if(function_exists('session_write_close'))session_write_close();
    $zip=new HrmZipStream();
    $sqlIntro='Restore: website/ contents go into the website root. database/database.sql contains the MySQL schema and records. This archive INCLUDES config.php, passwords/keys (if present), uploaded files and personal information. Treat as confidential. Stored uploader backups under storage/updates are excluded. A single-transaction database snapshot is attempted; restore/consistency must be verified.';
    $zip->addText('README_BACKUP.txt',$sqlIntro."\n");
    $zip->add('database/database.sql',static function(callable $write)use($pdo,$state):void {
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try{hrm_backup_export_sql($pdo,$state['tables'],$write);$pdo->exec('COMMIT');}
        catch(Throwable $e){try{$pdo->exec('ROLLBACK');}catch(Throwable $ignored){}throw $e;}
    });
    foreach($state['files']['files'] as $relative=>$item){
        $zip->addFile('website/'.$relative,$item['path'],$item['mtime']);
    }
    $zip->finish();exit;
}

