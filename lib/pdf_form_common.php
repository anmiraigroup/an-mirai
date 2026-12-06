<?php
declare(strict_types=1);
function pf_t(string $key):string { return language_translate('pdf_form',$key,$key); }
function pf_require_admin(array $admin):void { if(($admin['role']??'')!=='admin'){http_response_code(403);exit('Forbidden');} }
function pf_storage_dir():string { $dir=__DIR__.'/../storage/pdf_form';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create private PDF storage.');if(!is_file($dir.'/.htaccess'))file_put_contents($dir.'/.htaccess',"Options -Indexes\nRequire all denied\n");return $dir; }
function pf_key():string { return bin2hex(random_bytes(24)); }
function pf_json(mixed $v):string { return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
function pf_decode(?string $v,mixed $fallback=[]):mixed { if(!$v)return $fallback;try{return json_decode($v,true,64,JSON_THROW_ON_ERROR);}catch(Throwable){return $fallback;} }
function pf_admin_page(string $page,array $query=[]):string { if(!in_array($page,['designer','fill','history','batch','api','file'],true))throw new InvalidArgumentException('Unknown PDF Form page.');$out=url('admin/pdf_form.php');if($page==='api')$query=['pf_api'=>1]+$query;elseif($page==='file')$query=['pf_file'=>1]+$query;else $query=['screen'=>$page]+$query;return $out.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986); }
function pf_file_url(int $versionId):string { return pf_admin_page('file',['version'=>$versionId]); }
function pf_current_version(PDO $pdo,int $templateId):array { $s=$pdo->prepare('SELECT v.* FROM mg_pdf_form_templates t JOIN mg_pdf_form_versions v ON v.id=t.current_version_id WHERE t.id=? AND t.deleted_at IS NULL');$s->execute([$templateId]);$v=$s->fetch(PDO::FETCH_ASSOC);if(!$v)throw new RuntimeException(pf_t('file_missing'));return $v; }
function pf_user_id(array $admin):int { return (int)($admin['id']??$admin['user_id']??0); }
