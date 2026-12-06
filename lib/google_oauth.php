<?php
/** Google authorization-code login: state + PKCE + signed ID token + nonce. */
function cms_oauth_schema():void {
 db()->exec("CREATE TABLE IF NOT EXISTS mg_google_identities (google_sub VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,user_id INT UNSIGNED NOT NULL,email VARCHAR(190) NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_google_user(user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 db()->exec("CREATE TABLE IF NOT EXISTS mg_google_login_emails (user_id INT UNSIGNED NOT NULL PRIMARY KEY,email VARCHAR(190) NOT NULL,UNIQUE KEY uq_google_login_email(email)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function cms_google_optional_table_exists(string $table):bool {
 static $known=['mg_member_registration'=>null];if(!array_key_exists($table,$known))return false;if($known[$table]!==null)return $known[$table];
 $q=db()->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=? LIMIT 1');$q->execute([$table]);return $known[$table]=(bool)$q->fetchColumn();
}
function cms_google_key():string {
 $dir=dirname(__DIR__).'/storage/google_oauth';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create Google settings storage');
 if(file_put_contents($dir.'/.htaccess',"Options -Indexes\nRequire all denied\n")===false)throw new RuntimeException('Cannot protect Google settings');
 $path=$dir.'/secret.key';if(!is_file($path)){$h=@fopen($path,'xb');if($h){$key=random_bytes(32);if(fwrite($h,$key)!==32){fclose($h);throw new RuntimeException('Cannot save Google key');}fclose($h);@chmod($path,0600);}}
 $key=file_get_contents($path);if($key===false||strlen($key)!==32)throw new RuntimeException('Google settings key unavailable');return $key;
}
function cms_encrypt_secret(string $secret,string $key,string $context='ESCO-CMS-GOOGLE'):string {
 $iv=random_bytes(12);$tag='';$encrypted=openssl_encrypt($secret,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$context);if($encrypted===false)throw new RuntimeException('Cannot encrypt secret');return base64_encode($iv.$tag.$encrypted);
}
function cms_decrypt_secret(string $encoded,string $key,string $context='ESCO-CMS-GOOGLE'):string {
 $raw=base64_decode($encoded,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Invalid encrypted secret');$secret=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$context);if($secret===false)throw new RuntimeException('Cannot decrypt secret; enter it again in settings');return $secret;
}
function cms_google_config():array {
 $secret=site_setting('google_secret_encrypted','');return ['enabled'=>site_setting('google_login_enabled','0')==='1','client_id'=>site_setting('google_client_id',''),'redirect_uri'=>site_setting('google_redirect_uri',''),'secret'=>$secret!==''?cms_decrypt_secret($secret,cms_google_key()):''];
}
function cms_google_redirect_valid(string $uri):bool {
 $p=parse_url($uri);if(!$p||!isset($p['scheme'],$p['host'],$p['path'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))return false;
 return ($p['scheme']==='https'||($p['scheme']==='http'&&in_array($p['host'],['localhost','127.0.0.1'],true)))&&str_ends_with($p['path'],'/modules/google_callback.php');
}
function cms_google_http(string $url,?array $post=null):array {
 if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL is required');
 $allowed=['https://oauth2.googleapis.com/token','https://www.googleapis.com/oauth2/v1/certs'];if(!in_array($url,$allowed,true))throw new RuntimeException('Unexpected Google endpoint');
 $h=curl_init($url);$body='';curl_setopt_array($h,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_WRITEFUNCTION=>static function($curl,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>1048576)return 0;$body.=$chunk;return strlen($chunk);}]);
 if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post,'','&',PHP_QUERY_RFC3986)]);
 $ok=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);if($ok===false||$status!==200)throw new RuntimeException('Google authentication service returned HTTP '.$status);
 $data=json_decode($body,true,32,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Invalid Google response');return $data;
}
function cms_b64url(string $value):string {$decoded=base64_decode(strtr($value,'-_','+/'),true);if($decoded===false)throw new RuntimeException('Invalid ID token encoding');return $decoded;}
function cms_google_take_state(mixed $state):array {
 $pending=$_SESSION['google_pending']??null;unset($_SESSION['google_pending']);
 if(!is_array($pending)||!is_string($pending['state']??null)||!is_string($state)||!hash_equals($pending['state'],$state)||!isset($pending['time'])||time()-(int)$pending['time']>600||time()<(int)$pending['time']-60)throw new RuntimeException('Invalid or expired Google login state');return $pending;
}
function cms_google_verify_token(string $token,string $client,string $nonce,array $certificates):array {
 if(strlen($token)>20000)throw new RuntimeException('ID token too large');$parts=explode('.',$token);if(count($parts)!==3)throw new RuntimeException('Invalid ID token');
 $header=json_decode(cms_b64url($parts[0]),true,16,JSON_THROW_ON_ERROR);$claims=json_decode(cms_b64url($parts[1]),true,16,JSON_THROW_ON_ERROR);
 if(!is_array($header)||!is_array($claims)||($header['alg']??'')!=='RS256'||!is_string($header['kid']??null)||!isset($certificates[$header['kid']]))throw new RuntimeException('Unsupported Google ID token');
 if(openssl_verify($parts[0].'.'.$parts[1],cms_b64url($parts[2]),$certificates[$header['kid']],OPENSSL_ALGO_SHA256)!==1)throw new RuntimeException('Invalid Google ID token signature');
 $now=time();if(!in_array($claims['iss']??'',['accounts.google.com','https://accounts.google.com'],true)||($claims['aud']??'')!==$client||(isset($claims['azp'])&&$claims['azp']!==$client)||!is_numeric($claims['exp']??null)||(int)$claims['exp']<$now||!is_numeric($claims['iat']??null)||(int)$claims['iat']>$now+60)throw new RuntimeException('Invalid Google ID token claims');
 if(!is_string($claims['nonce']??null)||!hash_equals($nonce,$claims['nonce'])||!is_string($claims['sub']??null)||!preg_match('/^[A-Za-z0-9_-]{1,191}$/D',$claims['sub'])||($claims['email_verified']??false)!==true||!is_string($claims['email']??null)||strlen($claims['email'])>190||!filter_var($claims['email'],FILTER_VALIDATE_EMAIL))throw new RuntimeException('Unverified Google identity');
 // Gmail is authoritative for the verified address; do not silently link third-party addresses.
 $claims['email']=strtolower($claims['email']);if(!str_ends_with($claims['email'],'@gmail.com'))throw new RuntimeException('Use a verified Gmail address');return $claims;
}
function cms_google_account(array $claims):array {
 $pdo=db();cms_oauth_schema();require_once __DIR__.'/public_registration.php';public_reg_schema();$hasLegacyRegistration=cms_google_optional_table_exists('mg_member_registration');$pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT user_id FROM mg_google_identities WHERE google_sub=? FOR UPDATE');$q->execute([$claims['sub']]);$id=(int)$q->fetchColumn();
  if($id){$q=$pdo->prepare('SELECT id,username,display_name,role,employee_id,is_active FROM mg_users WHERE id=? FOR UPDATE');$q->execute([$id]);$account=$q->fetch(PDO::FETCH_ASSOC);}
  else{
   $q=$pdo->prepare("SELECT u.id,u.username,u.display_name,u.role,u.employee_id,u.is_active FROM mg_users u LEFT JOIN mg_google_login_emails g ON g.user_id=u.id WHERE LOWER(u.email)=? OR ((u.email IS NULL OR u.email='') AND LOWER(u.username)=?) OR g.email=? FOR UPDATE");$q->execute([$claims['email'],$claims['email'],$claims['email']]);$matches=$q->fetchAll(PDO::FETCH_ASSOC);$account=count($matches)===1?$matches[0]:null;
  }
  if(!$account||(int)$account['is_active']!==1)throw new RuntimeException('Gmail account is not linked to an active account');
  $public=$pdo->prepare('SELECT activated_at FROM mg_public_signups WHERE user_id=?');$public->execute([(int)$account['id']]);$signup=$public->fetch(PDO::FETCH_ASSOC);if($signup&&$signup['activated_at']===null)throw new RuntimeException('Public account activation pending');
  if(!$id){if($hasLegacyRegistration){$q=$pdo->prepare('SELECT verified_at FROM mg_member_registration WHERE user_id=?');$q->execute([(int)$account['id']]);$registration=$q->fetch(PDO::FETCH_ASSOC);if($registration&&$registration['verified_at']===null)throw new RuntimeException('Account verification pending');}$pdo->prepare('INSERT INTO mg_google_identities(google_sub,user_id,email) VALUES(?,?,?)')->execute([$claims['sub'],(int)$account['id'],$claims['email']]);}
  $pdo->commit();unset($account['is_active']);return $account;
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
