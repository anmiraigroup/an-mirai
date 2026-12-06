<?php
declare(strict_types=1);

function esco_mail_sender():string {
    return strtolower(trim(site_setting('gmail_smtp_email','')));
}

function esco_gmail_smtp_configured():bool {
    return filter_var(esco_mail_sender(),FILTER_VALIDATE_EMAIL)!==false
        && site_setting('gmail_smtp_password_encrypted','')!=='';
}

/** One message per recipient and purpose per cooldown window. Stores only a keyed hash. */
function esco_mail_cooldown_allows(string $purpose,string $recipient,int $seconds=60):bool {
    global $config;
    if(!preg_match('/^[a-z][a-z0-9_]{1,39}$/D',$purpose)||$seconds<1||$seconds>3600)return false;
    $recipient=strtolower(trim($recipient));
    if($recipient===''||strlen($recipient)>190)return false;
    $secret=(string)($config['app_password']??$config['db_name']??'ESCO-CMS');
    $key=hash_hmac('sha256','esco-mail-cooldown:'.$purpose.':'.$recipient,$secret);
    $pdo=db();
    $insert=$pdo->prepare('INSERT INTO mg_signup_limits(ip_hash,window_start,attempts) VALUES(?,NOW(),1) ON DUPLICATE KEY UPDATE attempts=IF(window_start < DATE_SUB(NOW(),INTERVAL '.$seconds.' SECOND),1,attempts+1),window_start=IF(window_start < DATE_SUB(NOW(),INTERVAL '.$seconds.' SECOND),NOW(),window_start)');
    $insert->execute([$key]);
    $query=$pdo->prepare('SELECT attempts FROM mg_signup_limits WHERE ip_hash=?');
    $query->execute([$key]);
    return (int)$query->fetchColumn()===1;
}

function esco_gmail_smtp_credentials():array {
    require_once __DIR__.'/google_oauth.php';
    $email=esco_mail_sender();
    $encrypted=site_setting('gmail_smtp_password_encrypted','');
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$encrypted==='')throw new RuntimeException('Gmail SMTP email and App Password must be configured.');
    $password=cms_decrypt_secret($encrypted,cms_google_key(),'ESCO-CMS-GMAIL-SMTP');
    if($password===''||preg_match('/[\r\n\x00]/',$password))throw new RuntimeException('Gmail SMTP App Password is invalid.');
    return ['email'=>$email,'password'=>$password];
}

function esco_smtp_write($socket,string $data):void {
    $offset=0;$length=strlen($data);
    while($offset<$length){
        $written=fwrite($socket,substr($data,$offset));
        if($written===false||$written===0)throw new RuntimeException('Gmail SMTP connection closed while writing.');
        $offset+=$written;
    }
}

function esco_smtp_read($socket,array $expected):string {
    $response='';$code=null;$continuation=false;
    do{
        $line=fgets($socket,2048);
        if($line===false){$meta=stream_get_meta_data($socket);throw new RuntimeException(!empty($meta['timed_out'])?'Gmail SMTP timed out.':'Gmail SMTP closed the connection.');}
        $response.=$line;
        if(!preg_match('/^(\d{3})([ -])/',$line,$match))throw new RuntimeException('Unexpected Gmail SMTP response.');
        $code=(int)$match[1];$continuation=$match[2]==='-';
    }while($continuation);
    if(!in_array($code,$expected,true))throw new RuntimeException('Gmail SMTP returned response '.$code.'.');
    return $response;
}

function esco_smtp_command($socket,string $command,array $expected):string {
    esco_smtp_write($socket,$command."\r\n");
    return esco_smtp_read($socket,$expected);
}

function esco_gmail_smtp_connect():array {
    $credentials=esco_gmail_smtp_credentials();
    $context=stream_context_create(['ssl'=>[
        'verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>'smtp.gmail.com',
        'SNI_enabled'=>true,'allow_self_signed'=>false,
    ]]);
    $socket=@stream_socket_client('tcp://smtp.gmail.com:587',$errno,$errstr,12,STREAM_CLIENT_CONNECT,$context);
    if($socket===false)throw new RuntimeException('Cannot connect to smtp.gmail.com:587 ('.$errno.').');
    stream_set_timeout($socket,15);
    try{
        esco_smtp_read($socket,[220]);
        esco_smtp_command($socket,'EHLO localhost',[250]);
        esco_smtp_command($socket,'STARTTLS',[220]);
        $crypto=stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if($crypto!==true)throw new RuntimeException('TLS negotiation with Gmail SMTP failed.');
        esco_smtp_command($socket,'EHLO localhost',[250]);
        esco_smtp_command($socket,'AUTH LOGIN',[334]);
        esco_smtp_command($socket,base64_encode($credentials['email']),[334]);
        esco_smtp_command($socket,base64_encode($credentials['password']),[235]);
        return [$socket,$credentials];
    }catch(Throwable $error){fclose($socket);throw $error;}
}

function esco_gmail_smtp_check():void {
    [$socket]=esco_gmail_smtp_connect();
    try{esco_smtp_command($socket,'QUIT',[221]);}finally{if(is_resource($socket))fclose($socket);}
}

function esco_mail_subject_header(string $subject):string {
    if(preg_match('/[\r\n\x00-\x1f\x7f]/',$subject))throw new RuntimeException('Invalid email subject.');
    return '=?UTF-8?B?'.base64_encode($subject).'?=';
}

function esco_mail_mime_body(string $text,?string $html):array {
    if($html===null){
        return [['Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'],chunk_split(base64_encode($text),76,"\r\n")];
    }
    $boundary='esco-'.bin2hex(random_bytes(18));
    $body='--'.$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body.=chunk_split(base64_encode($text),76,"\r\n");
    $body.='--'.$boundary."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body.=chunk_split(base64_encode($html),76,"\r\n");
    $body.='--'.$boundary."--\r\n";
    return [['Content-Type'=>'multipart/alternative; boundary="'.$boundary.'"'],$body];
}

function esco_send_account_mail(string $email,string $subject,string $text,?string $html=null):bool {
    $socket=null;
    try{
        $email=strtolower(trim($email));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190||preg_match('/[\r\n\x00]/',$email))return false;
        if(strlen($subject)>800||preg_match('/[\r\n\x00-\x1f\x7f]/',$subject))return false;
        [$socket,$credentials]=esco_gmail_smtp_connect();
        $from=$credentials['email'];
        $senderDomain=substr(strrchr($from,'@')?:'@localhost',1);
        if(!preg_match('/^[A-Za-z0-9.-]{1,190}$/D',$senderDomain))$senderDomain='localhost';
        esco_smtp_command($socket,'MAIL FROM:<'.$from.'>',[250]);
        esco_smtp_command($socket,'RCPT TO:<'.$email.'>',[250,251]);
        esco_smtp_command($socket,'DATA',[354]);

        [$mimeHeaders,$body]=esco_mail_mime_body($text,$html);
        $displayName=site_name();
        $fromHeader='=?UTF-8?B?'.base64_encode($displayName).'?= <'.$from.'>';
        $headers=[
            'Date'=>gmdate('D, d M Y H:i:s').' +0000',
            'From'=>$fromHeader,
            'To'=>$email,
            'Subject'=>esco_mail_subject_header($subject),
            'Message-ID'=>'<'.bin2hex(random_bytes(16)).'@'.$senderDomain.'>',
            'MIME-Version'=>'1.0',
        ];
        foreach($mimeHeaders as $name=>$value)$headers[$name]=$value;
        $message=implode("\r\n",array_map(static fn(string $name,string $value):string=>$name.': '.$value,array_keys($headers),array_values($headers)))
            ."\r\n\r\n".$body;
        $message=preg_replace('/(?m)^\./','..',$message)??$message;
        $message=rtrim($message,"\r\n")."\r\n.\r\n";
        esco_smtp_write($socket,$message);
        esco_smtp_read($socket,[250]);
        esco_smtp_command($socket,'QUIT',[221]);
        fclose($socket);$socket=null;
        return true;
    }catch(Throwable $error){
        error_log('ESCO Gmail SMTP send failed: '.$error->getMessage());
        return false;
    }finally{if(is_resource($socket))fclose($socket);}
}
