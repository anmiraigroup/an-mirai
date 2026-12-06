<?php
/** Public member signup is separate from legacy employee-invitation records. */
require_once __DIR__.'/hrm_registration.php';require_once __DIR__.'/google_oauth.php';
function public_reg_enabled():bool {return site_setting('member_registration_enabled','1')==='1';}
function public_reg_mail_defaults():array {
 return ['subject'=>'{{site_name}} - Kích hoạt tài khoản / アカウント有効化','heading'=>'Xác nhận email của bạn / メールアドレスを確認','message'=>"Xin chào {{full_name}},\nCảm ơn bạn đã đăng ký tài khoản tại {{site_name}}. Bấm nút bên dưới để kích hoạt tài khoản.\n\n{{full_name}} 様\n{{site_name}} への会員登録ありがとうございます。下のボタンからアカウントを有効化してください。",'button'=>'Kích hoạt tài khoản / アカウントを有効化','footer'=>"Liên kết có hiệu lực trong {{expires_hours}} giờ. Nếu bạn không đăng ký, hãy bỏ qua email này.\nリンクの有効期限は{{expires_hours}}時間です。お心当たりがない場合は、このメールを破棄してください。",'color'=>'#765033'];
}
function public_reg_mail_value(string $key,?string $locale=null):string {
 $locale=$locale??lang();$map=['subject'=>'activation_subject','heading'=>'activation_heading','message'=>'activation_message','button'=>'activation_button','footer'=>'activation_footer'];
 $defaults=public_reg_mail_defaults();$custom=site_setting('activation_mail_'.$key,'');
 if(isset($map[$key])){
  $hasLocaleOverride=false;if(language_table_exists('mg_language_translations')){$overrides=language_translation_overrides($locale);$hasLocaleOverride=array_key_exists($map[$key],$overrides['email']??[]);}
  if(!$hasLocaleOverride&&$custom!==''&&$custom!==($defaults[$key]??'')&&$locale===language_default_code())return $custom;
  return language_translate('email',$map[$key],$defaults[$key]??'', $locale);
 }
 return $defaults[$key]??'';
}
function public_reg_schema():void {
 db()->exec("CREATE TABLE IF NOT EXISTS mg_public_signups (user_id INT UNSIGNED NOT NULL PRIMARY KEY,email VARCHAR(190) NOT NULL,token_hash CHAR(64) NULL,expires_at DATETIME NULL,activated_at DATETIME NULL,activated_by INT UNSIGNED NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_public_signup_email(email),UNIQUE KEY uq_public_signup_token(token_hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 db()->exec("CREATE TABLE IF NOT EXISTS mg_signup_limits (ip_hash CHAR(64) NOT NULL PRIMARY KEY,window_start DATETIME NOT NULL,attempts INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function public_reg_create(string $name,string $email,string $password):array {
 if(!public_reg_enabled())throw new RuntimeException(lang()==='ja'?'現在、新規会員登録を受け付けていません。':'Hiện đang tắt chức năng đăng ký thành viên mới.');
 $name=trim(preg_replace('/\s+/u',' ',$name)??'');$email=strtolower(trim($email));
 if(char_len($name)<2||char_len($name)>150||preg_match('/[<>\x00-\x1f]/u',$name)||!reg_email($email)||char_len($password)<8||strlen($password)>72)throw new RuntimeException(lang()==='ja'?'氏名・メール・8文字以上のパスワード（72バイト以内）を確認してください。':'Kiểm tra họ tên, email và mật khẩu từ 8 ký tự, tối đa 72 byte.');
 $pdo=db();$pdo->beginTransaction();
 try{
  $q=$pdo->prepare('SELECT id FROM mg_users WHERE LOWER(username)=? OR LOWER(email)=? FOR UPDATE');$q->execute([$email,$email]);if($q->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールでは登録できません。管理者にお問い合わせください。':'Không thể đăng ký với email này. Hãy kiểm tra lại hoặc liên hệ Admin.');
  $q=$pdo->prepare('SELECT user_id FROM mg_google_login_emails WHERE email=? FOR UPDATE');$q->execute([$email]);if($q->fetchColumn())throw new RuntimeException(lang()==='ja'?'このメールでは登録できません。管理者にお問い合わせください。':'Không thể đăng ký với email này. Hãy kiểm tra lại hoặc liên hệ Admin.');
  $token=bin2hex(random_bytes(32));$hash=password_hash($password,PASSWORD_DEFAULT);
  $pdo->prepare("INSERT INTO mg_users(username,email,password_hash,display_name,role,employee_id,is_active) VALUES(?,?,?,?,'user',NULL,0)")->execute([$email,$email,$hash,$name]);$id=(int)$pdo->lastInsertId();
  $pdo->prepare('INSERT INTO mg_public_signups(user_id,email,token_hash,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 24 HOUR))')->execute([$id,$email,hash('sha256',$token)]);
  if(language_table_exists('mg_signup_languages'))$pdo->prepare('INSERT INTO mg_signup_languages(user_id,language_code) VALUES(?,?) ON DUPLICATE KEY UPDATE language_code=VALUES(language_code)')->execute([$id,lang()]);
  $pdo->commit();return [$id,$email,$token];
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function public_reg_activate(string $token):bool {
 if(!preg_match('/^[a-f0-9]{64}$/D',$token))return false;$pdo=db();$pdo->beginTransaction();
 try{
  $q=$pdo->prepare("SELECT p.user_id FROM mg_public_signups p JOIN mg_users u ON u.id=p.user_id WHERE p.token_hash=? AND p.activated_at IS NULL AND p.expires_at>NOW() AND u.is_active=0 AND u.role='user' FOR UPDATE");$q->execute([hash('sha256',$token)]);$id=(int)$q->fetchColumn();if(!$id){$pdo->rollBack();return false;}
  $pdo->prepare('UPDATE mg_public_signups SET activated_at=NOW(),activated_by=NULL,token_hash=NULL,expires_at=NULL WHERE user_id=?')->execute([$id]);
  $pdo->prepare("UPDATE mg_users SET is_active=1 WHERE id=? AND role='user'")->execute([$id]);$pdo->commit();return true;
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function public_reg_base_url():string {
 global $config;$base=site_setting('public_base_url','');if($base==='')$base=(string)($config['app_url']??'');
 if($base===''){$redirect=site_setting('google_redirect_uri','');if(cms_google_redirect_valid($redirect))$base=substr($redirect,0,-strlen('/modules/google_callback.php'));}
 $parts=parse_url($base);if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))throw new RuntimeException('Configure the HTTPS website URL for activation emails');return rtrim($base,'/');
}
function public_reg_send(string $email,string $token,string $fullName='',?string $locale=null):bool {
 require_once __DIR__.'/account_mail.php';
 try{
  $locale=$locale??lang();if(!language_code_valid($locale)||!isset(available_langs()[$locale]))$locale=language_default_code();
  $link=public_reg_base_url().'/modules/register.php?verify='.rawurlencode($token);
  $values=['site_name'=>site_name(),'full_name'=>trim($fullName),'expires_hours'=>'24','activation_url'=>$link];
  $replace=[];foreach($values as $name=>$value)$replace['{{'.$name.'}}']=$value;
  $subject=trim(strtr(public_reg_mail_value('subject',$locale),$replace));$heading=trim(strtr(public_reg_mail_value('heading',$locale),$replace));$message=trim(strtr(public_reg_mail_value('message',$locale),$replace));$button=trim(strtr(public_reg_mail_value('button',$locale),$replace));$footer=trim(strtr(public_reg_mail_value('footer',$locale),$replace));$color=public_reg_mail_value('color',$locale);if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$color))$color='#765033';
  $esc=static fn(string $text):string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $safeLink=$esc($link);$safeHeading=$esc($heading);$safeMessage=nl2br($esc($message),false);$safeButton=$esc($button);$safeFooter=nl2br($esc($footer),false);$safeSite=$esc(site_name());$linkHelp=$esc(language_translate('email','activation_link_help','', $locale));
  $html='<!doctype html><html lang="'.$esc($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#f3f5f8;font-family:Arial,Helvetica,sans-serif;color:#253247"><div style="padding:32px 12px;background:#f3f5f8"><div style="max-width:600px;margin:0 auto;background:#fff;border:1px solid #e3e8ef;border-radius:14px;overflow:hidden"><div style="padding:20px 28px;background:'.$color.';color:#fff;font-size:15px;font-weight:700;letter-spacing:.4px">'.$safeSite.'</div><div style="padding:32px 28px 28px"><h1 style="margin:0 0 18px;font-size:23px;line-height:1.4;color:#1d2939">'.$safeHeading.'</h1><div style="font-size:15px;line-height:1.8;color:#475467">'.$safeMessage.'</div><div style="padding:26px 0 22px;text-align:center"><a href="'.$safeLink.'" style="display:inline-block;padding:13px 24px;border-radius:8px;background:'.$color.';color:#fff;text-decoration:none;font-weight:700;font-size:15px">'.$safeButton.'</a></div><div style="padding-top:16px;border-top:1px solid #eaecf0;font-size:13px;line-height:1.7;color:#667085">'.$safeFooter.'</div><p style="margin:18px 0 0;font-size:12px;line-height:1.6;color:#667085">'.$linkHelp.'<br><a href="'.$safeLink.'" style="color:'.$color.';word-break:break-all">'.$safeLink.'</a></p></div></div></div></body></html>';
  $text=trim($heading)."\n\n".trim($message)."\n\n".trim($button).":\n".$link."\n\n".trim($footer);
  return esco_send_account_mail($email,$subject,$text,$html);
 }catch(Throwable $error){error_log('Activation email transport unavailable');return false;}
}
function public_reg_pending(PDO $pdo,int $id,bool $lock=false):?array {
 $sql="SELECT u.id,u.display_name,COALESCE(NULLIF(u.email,''),p.email,r.email) AS email,u.employee_id,u.is_active,u.role,p.user_id AS public_id,p.activated_at,r.user_id AS legacy_id,r.verified_at FROM mg_users u LEFT JOIN mg_public_signups p ON p.user_id=u.id LEFT JOIN mg_member_registration r ON r.user_id=u.id WHERE u.id=? AND u.role='user' AND u.is_active=0 AND ((p.user_id IS NOT NULL AND p.activated_at IS NULL) OR (r.user_id IS NOT NULL AND r.verified_at IS NULL))";
 $q=$pdo->prepare($sql.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function public_reg_admin_save(int $id,?int $employee,bool $activate,int $adminId):void {
 $pdo=db();$pdo->beginTransaction();
 try{
  $account=public_reg_pending($pdo,$id,true);if(!$account)throw new RuntimeException(lang()==='ja'?'対象者が更新されています。再読み込みしてください。':'Tài khoản không còn ở trạng thái chờ. Hãy tải lại trang.');
  if($employee!==null){$q=$pdo->prepare('SELECT id FROM mg_employees WHERE id=? FOR UPDATE');$q->execute([$employee]);if(!$q->fetchColumn())throw new RuntimeException('Employee not found');$q=$pdo->prepare('SELECT id FROM mg_users WHERE employee_id=? AND id<>? FOR UPDATE');$q->execute([$employee,$id]);if($q->fetchColumn())throw new RuntimeException(lang()==='ja'?'この労働者は別のアカウントに連携済みです。':'Hồ sơ lao động đã liên kết với tài khoản khác.');}
  $pdo->prepare('UPDATE mg_users SET employee_id=? WHERE id=?')->execute([$employee,$id]);
  if($activate){if($account['public_id']!==null)$pdo->prepare('UPDATE mg_public_signups SET activated_at=NOW(),activated_by=?,token_hash=NULL,expires_at=NULL WHERE user_id=?')->execute([$adminId,$id]);if($account['legacy_id']!==null)$pdo->prepare('UPDATE mg_member_registration SET verified_at=NOW(),verify_token_hash=NULL WHERE user_id=?')->execute([$id]);$pdo->prepare("UPDATE mg_users SET is_active=1 WHERE id=? AND role='user'")->execute([$id]);}
  $pdo->commit();
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function public_reg_resend(int $id):bool {
 $pdo=db();$pdo->beginTransaction();
 try{$account=public_reg_pending($pdo,$id,true);if(!$account)throw new RuntimeException('Account is no longer pending');require_once __DIR__.'/account_mail.php';if(!esco_mail_cooldown_allows('activation',$account['email'],60))throw new RuntimeException('mail_cooldown');$token=bin2hex(random_bytes(32));if($account['public_id']!==null)$pdo->prepare('UPDATE mg_public_signups SET token_hash=?,expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR) WHERE user_id=?')->execute([hash('sha256',$token),$id]);else $pdo->prepare('UPDATE mg_member_registration SET verify_token_hash=?,verify_expires_at=DATE_ADD(NOW(),INTERVAL 24 HOUR) WHERE user_id=?')->execute([hash('sha256',$token),$id]);$locale=null;if(language_table_exists('mg_signup_languages')){$l=$pdo->prepare('SELECT language_code FROM mg_signup_languages WHERE user_id=?');$l->execute([$id]);$locale=(string)$l->fetchColumn()?:null;}if($locale===null&&language_table_exists('mg_language_preferences'))$locale=language_preferred_code($id,'public');$pdo->commit();return public_reg_send((string)$account['email'],$token,(string)$account['display_name'],$locale);}
 catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
