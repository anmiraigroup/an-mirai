<?php
declare(strict_types=1);
/**
 * Conservative, manifest-verified updater. Never uses extractTo(), eval(),
 * shell_exec(), or executes arbitrary update.php supplied by an archive.
 * Manifest checksums verify transfer integrity, NOT publisher authenticity.
 */
function update_root():string {return dirname(__DIR__);}
function update_store():string {
    $dir=update_root().'/storage/updates';
    if(!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir))throw new RuntimeException('Unable to create protected update storage.');
    foreach([update_root().'/storage', $dir] as $d){
        if(!is_file($d.'/.htaccess'))@file_put_contents($d.'/.htaccess',"Options -Indexes\nRequire all denied\n");
    }
    return $dir;
}
function update_pending_file():string {
    return update_store().'/pending_'.hash('sha256',session_id()).'.zip';
}
/** Make a fixed-host GitHub API request without exposing credentials in URLs or logs. */
function update_github_request(string $url,array $headers,bool $follow=true):array {
    if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL is not available on this hosting.');
    $location='';$ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>$follow,CURLOPT_MAXREDIRS=>3,
        CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_USERAGENT=>'AnMirai-Update/1.0',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$location):int{
            if(stripos($line,'Location:')===0)$location=trim(substr($line,9));
            return strlen($line);
        },
    ]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$failed=$body===false;
    curl_close($ch);
    if($failed)throw new RuntimeException('Không kết nối được GitHub. Kiểm tra cURL và kết nối mạng của hosting.');
    return ['body'=>(string)$body,'status'=>$status,'location'=>$location];
}
/** Fetch and inspect only the latest AnMirai update package published as a GitHub Release asset. */
function update_fetch_github_package(string $pendingFile,string $token=''):array {
    $token=trim($token);
    if(strlen($token)>500||preg_match('/[\r\n]/',$token))throw new RuntimeException('GitHub token không hợp lệ.');
    $headers=['Accept: application/vnd.github+json','X-GitHub-Api-Version: 2022-11-28'];
    if($token!=='')$headers[]='Authorization: Bearer '.$token;
    $api='https://api.github.com/repos/anmiraigroup/an-mirai/releases/latest';
    $response=update_github_request($api,$headers);
    if($response['status']===401)throw new RuntimeException('GitHub từ chối token. Hãy dùng token chỉ có quyền đọc repository.');
    if($response['status']===404)throw new RuntimeException('Không tìm thấy GitHub Release. Repo riêng tư cần token đọc repo; đồng thời phải có Release mới nhất.');
    if($response['status']!==200)throw new RuntimeException('GitHub API trả về HTTP '.$response['status'].'.');
    try{$release=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);}catch(Throwable $ex){throw new RuntimeException('GitHub trả về dữ liệu Release không hợp lệ.');}
    $tag=(string)($release['tag_name']??'');
    if(!preg_match('/^v?(\d+\.\d+\.\d+)$/D',$tag,$tagMatch))throw new RuntimeException('Release cần có tag dạng 0.9.410 hoặc v0.9.410.');
    $releaseVersion=$tagMatch[1];$asset=null;
    foreach(($release['assets']??[]) as $candidate){
        $name=(string)($candidate['name']??'');
        if(preg_match('/^AnMirai-Update-(\d+\.\d+\.\d+)\.zip$/D',$name,$assetMatch)&&$assetMatch[1]===$releaseVersion){$asset=$candidate;break;}
    }
    if(!$asset)throw new RuntimeException('Release chưa có tệp AnMirai-Update-'.$releaseVersion.'.zip.');
    $assetId=(int)($asset['id']??0);$assetSize=(int)($asset['size']??0);
    if($assetId<1||$assetSize<1||$assetSize>5*1024*1024)throw new RuntimeException('Gói GitHub không hợp lệ hoặc vượt giới hạn 5 MB.');
    $assetUrl='https://api.github.com/repos/anmiraigroup/an-mirai/releases/assets/'.$assetId;
    $assetHeaders=['Accept: application/octet-stream','X-GitHub-Api-Version: 2022-11-28'];
    if($token!=='')$assetHeaders[]='Authorization: Bearer '.$token;
    $download=update_github_request($assetUrl,$assetHeaders,false);
    if($download['status']===302&&$download['location']!==''){
        $parts=parse_url($download['location']);$host=strtolower((string)($parts['host']??''));
        if(($parts['scheme']??'')!=='https'||!in_array($host,['release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'],true))throw new RuntimeException('GitHub chuyển gói tới địa chỉ không được phép.');
        $download=update_github_request($download['location'],['Accept: application/octet-stream'],true);
    }
    if($download['status']!==200||strlen($download['body'])<4||strlen($download['body'])>5*1024*1024)throw new RuntimeException('Không tải được gói cập nhật từ GitHub hoặc gói vượt giới hạn 5 MB.');
    if(file_put_contents($pendingFile,$download['body'],LOCK_EX)!==strlen($download['body'])){@unlink($pendingFile);throw new RuntimeException('Không ghi được gói GitHub vào vùng lưu cập nhật.');}
    try{
        $package=update_inspect($pendingFile);
        if((string)$package['manifest']['version']!==$releaseVersion)throw new RuntimeException('Phiên bản trong ZIP không khớp tag GitHub Release.');
        if(version_compare($releaseVersion,hrm_version(),'<='))throw new RuntimeException('Bản GitHub Release không mới hơn phiên bản đang chạy.');
        return $package;
    }catch(Throwable $ex){@unlink($pendingFile);throw $ex;}
}
function update_valid_path(string $name):bool {
    if(strlen($name)>180 || str_contains($name,'\\') || str_starts_with($name,'/') || str_contains($name,'..') || str_contains($name,'//') || str_contains($name,':'))return false;
    $rootAppFiles=['core.php','login.php','menu.php'];
    $inApprovedRoot=in_array($name,$rootAppFiles,true);
    if(!$inApprovedRoot && !preg_match('~^(?:admin|modules|lang|assets|lib|menu/meta/(?:admin|public))/[a-zA-Z0-9_./-]+$~D',$name))return false;
    foreach(explode('/',$name) as $part)if($part==='' || str_starts_with($part,'.'))return false;
    if(preg_match('~^(?:admin/system_update\.php|lib/update_packages\.php|admin/general_settings\.php)$~D',$name))return false;
    $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
    if(in_array($ext,['php','css','js','svg','png','jpg','jpeg','webp'],true))return true;
    return false;
}
/** @return array{manifest:array,files:array} */
function update_zip_contents(string $zipFile):array {
    if(!class_exists('PharData'))throw new RuntimeException('PHP PharData is not enabled on this hosting.');
    if(!is_file($zipFile)||filesize($zipFile)>5*1024*1024)throw new RuntimeException('Invalid ZIP size. Maximum 5 MB.');
    try{$phar=new PharData($zipFile);}catch(Throwable $ex){throw new RuntimeException('Cannot read ZIP: '.$ex->getMessage());}
    $prefix='phar://'.str_replace('\\','/',$zipFile).'/';
    $out=[];$total=0;
    foreach(new RecursiveIteratorIterator($phar) as $uri=>$item){
        $uri=str_replace('\\','/',(string)$uri);
        if(!str_starts_with($uri,$prefix))throw new RuntimeException('Unexpected archive entry.');
        $path=substr($uri,strlen($prefix));
        if($item->isLink()||!$item->isFile()||isset($out[$path]))throw new RuntimeException('Unexpected archive file: '.$path);
        if(count($out)>=220)throw new RuntimeException('Too many files.');
        $size=$item->getSize();$total+=$size;
        if($size>6000000||$total>12*1024*1024)throw new RuntimeException('Uncompressed archive too large.');
        $contents=$item->getContent();
        if(strlen($contents)!==$size)throw new RuntimeException('Invalid archive data: '.$path);
        $out[$path]=$contents;
    }
    return $out;
}
/** @return array{manifest:array,files:array} */
function update_inspect(string $zipFile):array {
    $entries=update_zip_contents($zipFile);
    $json=$entries['manifest.json']??null;
    if(!is_string($json)||strlen($json)>200000)throw new RuntimeException('manifest.json is required.');
    $manifest=json_decode($json,true,64,JSON_THROW_ON_ERROR);
    if(!is_array($manifest)||!preg_match('/^\d+\.\d+\.\d+$/',(string)($manifest['version']??'')))throw new RuntimeException('Invalid package version.');
    $files=$manifest['files']??null;
    if(!is_array($files)||count($files)<1||count($files)>200)throw new RuntimeException('Invalid file manifest.');
    unset($entries['manifest.json']);
    foreach($entries as $path=>$content){
        if(!array_key_exists($path,$files))throw new RuntimeException('Unlisted ZIP entry: '.$path);
        if(!update_valid_path($path))throw new RuntimeException('Forbidden update path: '.$path);
        $max=preg_match('/\.(?:php|js)$/i',$path)?1000000:6000000;
        if(strlen($content)>$max)throw new RuntimeException('File too large: '.$path);
        if(!preg_match('/^[a-f0-9]{64}$/D',(string)$files[$path]) || !hash_equals($files[$path],hash('sha256',$content)))throw new RuntimeException('SHA-256 mismatch: '.$path);
    }
    foreach($files as $path=>$hash)if(!isset($entries[$path]))throw new RuntimeException('Missing file: '.$path);
    $migration=$manifest['migrations']??[];
    if(!is_array($migration)||count($migration)>100)throw new RuntimeException('Invalid migrations list.');
    foreach($migration as $sql){
        if(!is_string($sql)||strlen($sql)>12000 || str_contains($sql,';') || !preg_match('/^\s*(?:CREATE TABLE IF NOT EXISTS|ALTER TABLE|CREATE INDEX|INSERT INTO)\s/i',$sql))throw new RuntimeException('Unsupported SQL migration.');
        if(preg_match('/\b(?:DROP|TRUNCATE|DELETE|LOAD_FILE|OUTFILE|GRANT|REVOKE|INTO\s+OUTFILE|EXECUTE|PREPARE)\b/i',$sql))throw new RuntimeException('Forbidden SQL migration.');
    }
    return ['manifest'=>$manifest,'files'=>$files];
}

/** Protected MySQL backup for small updates. DDL migrations cannot be rolled back reliably. */
function update_backup_mysql(string $backupDir):void {
    $db=db();$path=$backupDir.'/database_before_update.sql';
    $fh=@fopen($path,'xb');if(!$fh)throw new RuntimeException('Cannot write MySQL backup.');
    $size=0;
    $write=static function(string $line)use($fh,&$size):void {
        $size+=strlen($line);
        if($size>8*1024*1024)throw new RuntimeException('Database exceeds 8 MB backup safety limit. Export MySQL manually and run the upgrade on a more capable host.');
        if(fwrite($fh,$line)!==strlen($line))throw new RuntimeException('MySQL backup disk write failed.');
    };
    try{
        $write("-- ESCO HRM SQL backup; review before restoring\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        $tables=$db->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        foreach($tables as $row){
            $name=(string)$row[0];
            if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new RuntimeException('Unsafe table name in backup.');
            $quoted='`'.$name.'`';
            $create=$db->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);
            if(!$create || !isset($create[1]))throw new RuntimeException('Cannot read table schema.');
            $write('DROP TABLE IF EXISTS '.$quoted.";\n".$create[1].";\n");
            $result=$db->query('SELECT * FROM '.$quoted);
            while($data=$result->fetch(PDO::FETCH_ASSOC)){
                $cols=array_map(static fn($col)=>'`'.str_replace('`','``',$col).'`',array_keys($data));
                $vals=array_map(static fn($val)=>$val===null?'NULL':$db->quote((string)$val),array_values($data));
                $write('INSERT INTO '.$quoted.' ('.implode(',',$cols).') VALUES('.implode(',',$vals).");\n");
            }
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n");
    }finally {fclose($fh);}
}

function update_deploy(string $zipFile,array $package):array {
    $manifest=$package['manifest'];
    $current=hrm_version();
    if(version_compare($manifest['version'],$current,'<='))throw new RuntimeException('Package version must be newer than '.$current);
    if(isset($manifest['requires']) && version_compare($current,(string)$manifest['requires'],'<'))throw new RuntimeException('Base version mismatch.');
    $root=update_root();$store=update_store();
    $id=date('Ymd_His').'_'.bin2hex(random_bytes(4));
    $backup=$store.'/backup_'.$id;
    if(!mkdir($backup,0700,true))throw new RuntimeException('Cannot make backup directory.');
    if(!empty($manifest['migrations']))update_backup_mysql($backup);
    $entries=update_zip_contents($zipFile);
    $touched=[];
    try{
        foreach(array_keys($package['files']) as $path){
            if(!update_valid_path($path))throw new RuntimeException('Forbidden file: '.$path);
            $dest=$root.'/'.$path;
            $dir=dirname($dest);
            if(!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir))throw new RuntimeException('Cannot create '.$dir);
            $rootReal=realpath($root);$parentReal=realpath($dir);
            $isRootTarget=in_array($path,['core.php','login.php','menu.php'],true) && $parentReal===$rootReal;
            if(!$parentReal || (!$isRootTarget && !str_starts_with($parentReal,$rootReal.DIRECTORY_SEPARATOR)))throw new RuntimeException('Unsafe target directory.');
            if(is_link($dest))throw new RuntimeException('Symlink target refused: '.$path);
            $body=$entries[$path]??null;
            if(!is_string($body)||!hash_equals($package['files'][$path],hash('sha256',$body)))throw new RuntimeException('Changed package: '.$path);
            $bkp=$backup.'/'.$path;
            if(is_file($dest)){
                if(!is_dir(dirname($bkp)) && !mkdir(dirname($bkp),0700,true))throw new RuntimeException('Backup failed.');
                if(!copy($dest,$bkp))throw new RuntimeException('Backup failed: '.$path);
            }
            $tmp=$dir.'/.hrm_'.bin2hex(random_bytes(5)).'.tmp';
            if(file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)){@unlink($tmp);throw new RuntimeException('Write failed: '.$path);}
            if(!rename($tmp,$dest)){@unlink($tmp);throw new RuntimeException('Replace failed: '.$path);}
            $touched[]=$path;
        }
        foreach($manifest['migrations']??[] as $sql)db()->exec($sql);
        $newSettingsTable=(int)db()->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mg_app_settings'")->fetchColumn()>0;
        if($newSettingsTable)db()->prepare('INSERT INTO mg_app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['app_version',(string)$manifest['version']]);
        else hrm_set_setting('app_version',$manifest['version']);
        // Backup folder is retained for administrator-led rollback if something later breaks.
        return ['version'=>$manifest['version'],'count'=>count($touched),'backup'=>basename($backup)];
    } catch(Throwable $ex){
        foreach(array_reverse($touched) as $path){
            $dest=$root.'/'.$path;$bkp=$backup.'/'.$path;
            if(is_file($bkp))@copy($bkp,$dest);else @unlink($dest);
        }
        throw $ex;
    } finally { /* archive closed by PharData destructor */ }
}
