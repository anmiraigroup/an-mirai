<?php
declare(strict_types=1);

/**
 * Shared translation service.
 * Language PHP files remain the upgrade-safe source dictionaries; administrator
 * overrides live in mg_language_translations and never rewrite those files.
 */
function language_code_valid(string $code):bool { return (bool)preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/D',$code); }
function language_module_valid(string $module):bool { return (bool)preg_match('/^[a-z][a-z0-9_]{0,79}$/D',$module); }
function language_key_valid(string $key):bool { return $key!==''&&preg_match('//u',$key)===1&&char_len($key)<=160&&!preg_match('/[\x00-\x1F\x7F]/u',$key); }

function language_table_exists(string $table):bool {
    static $known=[];
    if(isset($known[$table]))return $known[$table];
    if(!preg_match('/^mg_[a-z0-9_]+$/D',$table))return $known[$table]=false;
    try{$q=db()->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);return $known[$table]=(bool)$q->fetchColumn();}
    catch(Throwable $e){return $known[$table]=false;}
}

function language_file_metadata():array {
    static $out=null;if($out!==null)return $out;$out=[];
    foreach(glob(__DIR__.'/../lang/*.php')?:[] as $file){
        $base=basename($file,'.php');
        if(!language_code_valid($base))continue;
        try{$dict=require $file;}catch(Throwable $e){continue;}
        if(!is_array($dict))continue;
        $out[$base]=['code'=>$base,'name'=>(string)($dict['_name']??$base),'flag'=>(string)($dict['_flag']??'🌐'),'enabled'=>1,'is_default'=>0,'fallback_code'=>null,'sort_order'=>100];
    }
    return $out;
}

function language_all_languages(bool $includeDisabled=true):array {
    static $cache=[];$cacheKey=$includeDisabled?'all':'enabled';if(isset($cache[$cacheKey]))return $cache[$cacheKey];
    $rows=language_file_metadata();
    if(language_table_exists('mg_languages')){
        try{
            foreach(db()->query('SELECT code,name,native_name,flag,is_enabled,is_default,fallback_code,sort_order FROM mg_languages ORDER BY sort_order,code')->fetchAll(PDO::FETCH_ASSOC) as $row){
                $code=(string)$row['code'];if(!language_code_valid($code))continue;
                $rows[$code]=['code'=>$code,'name'=>(string)($row['name']?:$row['native_name']?:$code),'native_name'=>(string)($row['native_name']?:$row['name']?:$code),'flag'=>(string)($row['flag']?:'🌐'),'enabled'=>(int)$row['is_enabled'],'is_default'=>(int)$row['is_default'],'fallback_code'=>$row['fallback_code']!==null?(string)$row['fallback_code']:null,'sort_order'=>(int)$row['sort_order']];
            }
        }catch(Throwable $e){/* Source files remain a safe fallback during an incomplete install. */}
    }
    uasort($rows,static fn($a,$b)=>((int)$a['sort_order']<=>(int)$b['sort_order'])?:strcmp((string)$a['code'],(string)$b['code']));
    if(!$includeDisabled)$rows=array_filter($rows,static fn($row)=>(int)$row['enabled']===1);
    return $cache[$cacheKey]=$rows;
}

function language_system_default_code():string {
    foreach(language_all_languages() as $code=>$row)if((int)$row['is_default']===1&&(int)$row['enabled']===1)return (string)$code;
    $langs=language_all_languages(false);return isset($langs['vi'])?'vi':(string)(array_key_first($langs)??'vi');
}

function language_device_code():string {
    $langs=language_all_languages(false);if(!$langs)return 'vi';
    $header=(string)($_SERVER['HTTP_ACCEPT_LANGUAGE']??'');$prefs=[];
    foreach(explode(',',$header) as $part){$bits=explode(';',trim($part),2);$tag=str_replace('_','-',trim($bits[0]));if($tag===''||$tag==='*')continue;$q=1.0;if(isset($bits[1])&&preg_match('/(?:^|;)\s*q\s*=\s*(0(?:\.\d+)?|1(?:\.0+)?)\s*(?:;|$)/i',';'.$bits[1].';',$m))$q=(float)$m[1];if($q>0)$prefs[]=[$tag,$q];}
    usort($prefs,static fn($a,$b)=>$b[1]<=>$a[1]);
    foreach($prefs as [$tag]){if(isset($langs[$tag]))return $tag;$base=strtolower(explode('-',$tag,2)[0]);foreach($langs as $code=>$row)if(strtolower(explode('-',(string)$code,2)[0])===$base)return (string)$code;}
    return language_system_default_code();
}

function language_default_code():string {
    $langs=language_all_languages(false);if(!$langs)return 'vi';
    $setting=function_exists('site_setting')?(string)site_setting('site_default_language','device'):'device';
    if($setting==='device')return language_device_code();
    if(isset($langs[$setting]))return $setting;
    $fallback=language_system_default_code();return isset($langs[$fallback])?$fallback:(string)(array_key_first($langs)??'vi');
}

function language_area():string {
    $script=str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??''));
    return preg_match('~(?:^|/)admin(?:/|$)~',$script)?'admin':'public';
}

function language_store_preference(int $userId,string $area,string $code):void {
    if($userId<1||!in_array($area,['admin','public'],true)||!language_code_valid($code)||!language_table_exists('mg_language_preferences'))return;
    try{db()->prepare('INSERT INTO mg_language_preferences(user_id,area,language_code) VALUES(?,?,?) ON DUPLICATE KEY UPDATE language_code=VALUES(language_code),updated_at=CURRENT_TIMESTAMP')->execute([$userId,$area,$code]);}catch(Throwable $e){error_log('Language preference could not be saved.');}
}

function language_preferred_code(int $userId,string $area='public'):string {
    $enabled=language_all_languages(false);if($userId>0&&in_array($area,['admin','public'],true)&&language_table_exists('mg_language_preferences')){
        try{$q=db()->prepare('SELECT language_code FROM mg_language_preferences WHERE user_id=? AND area=? LIMIT 1');$q->execute([$userId,$area]);$code=(string)$q->fetchColumn();if(isset($enabled[$code]))return $code;}catch(Throwable $e){}
    }
    return language_default_code();
}

function language_current_code():string {
    static $resolved=[];$area=language_area();if(isset($resolved[$area]))return $resolved[$area];
    $enabled=language_all_languages(false);if(!$enabled)return $resolved[$area]='vi';
    $candidate=$_GET['lang']??null;
    if(is_string($candidate)&&isset($enabled[$candidate])){
        $_SESSION['language_'.$area]=$candidate;$_SESSION['lang']=$candidate;
        $uid=(int)($_SESSION['user']['id']??0);$_SESSION['language_owner_'.$area]=$uid;if($uid>0)language_store_preference($uid,$area,$candidate);
        return $resolved[$area]=$candidate;
    }
    $uid=(int)($_SESSION['user']['id']??0);
    $session=(string)($_SESSION['language_'.$area]??'');$owner=$_SESSION['language_owner_'.$area]??null;
    if(isset($enabled[$session])&&($uid===0||($owner!==null&&(int)$owner===$uid)))return $resolved[$area]=$session;
    if($uid>0&&language_table_exists('mg_language_preferences')){
        try{$q=db()->prepare('SELECT language_code FROM mg_language_preferences WHERE user_id=? AND area=? LIMIT 1');$q->execute([$uid,$area]);$stored=(string)$q->fetchColumn();if(isset($enabled[$stored])){$_SESSION['language_'.$area]=$stored;$_SESSION['language_owner_'.$area]=$uid;return $resolved[$area]=$stored;}}catch(Throwable $e){/* Migration may not yet be applied. */}
    }
    // Preserve the prior single-language session only for guests while transitioning.
    $legacy=(string)($_SESSION['lang']??'');if($uid===0&&isset($enabled[$legacy])){$_SESSION['language_'.$area]=$legacy;$_SESSION['language_owner_'.$area]=0;return $resolved[$area]=$legacy;}
    return $resolved[$area]=language_default_code();
}

function language_dictionary_file(string $module,string $code):array {
    static $cache=[];$cacheKey=$module.'|'.$code;if(array_key_exists($cacheKey,$cache))return $cache[$cacheKey];
    if(!language_module_valid($module)||!language_code_valid($code))return $cache[$cacheKey]=[];
    $base=dirname(__DIR__).'/lang/';
    $paths=$module==='core'?[$base.$code.'.php']:[ $base.'modules/'.$module.'/'.$code.'.php', $base.$module.'_'.$code.'.php' ];
    foreach($paths as $path){if(!is_file($path))continue;try{$dict=require $path;if(is_array($dict))return $cache[$cacheKey]=$dict;}catch(Throwable $e){error_log('Language dictionary failed to load: '.$module.'/'.$code);}}
    return $cache[$cacheKey]=[];
}

function language_module_dictionary(string $module,?string $locale=null):array {
    $locale=$locale??language_current_code();$result=[];
    foreach(array_reverse(language_fallback_chain($locale)) as $candidate){$result=array_replace($result,language_dictionary_file($module,$candidate));$overrides=language_translation_overrides($candidate);foreach($overrides[$module]??[] as $key=>$value)if($value!=='')$result[$key]=$value;}
    return $result;
}

function language_translation_overrides(string $code):array {
    static $cache=[];if(isset($cache[$code]))return $cache[$code];$cache[$code]=[];
    if(!language_table_exists('mg_language_translations'))return $cache[$code];
    try{$q=db()->prepare('SELECT module_code,msg_key,translation FROM mg_language_translations WHERE language_code=?');$q->execute([$code]);while($row=$q->fetch(PDO::FETCH_ASSOC))$cache[$code][(string)$row['module_code']][(string)$row['msg_key']]=(string)$row['translation'];}
    catch(Throwable $e){error_log('Language overrides unavailable.');}
    return $cache[$code];
}

function language_fallback_chain(string $code):array {
    $all=language_all_languages();$out=[];$current=$code;$guard=0;
    while(language_code_valid($current)&&isset($all[$current])&&!in_array($current,$out,true)&&$guard++<8){$out[]=$current;$next=(string)($all[$current]['fallback_code']??'');if($next===''&&$current!==language_default_code())$next=language_default_code();$current=$next;}
    $default=language_default_code();if(!in_array($default,$out,true))$out[]=$default;if(!in_array('vi',$out,true)&&isset($all['vi']))$out[]='vi';return $out;
}

function language_placeholder_signature(string $value):array {
    preg_match_all('/\{\{[^{}]+\}\}|\{[^{}]+\}|%(?:[0-9]+\$)?[a-zA-Z]/u',$value,$m);
    $found=$m[0]??[];sort($found,SORT_STRING);return $found;
}

function language_translate(string $module,string $key,?string $default=null,?string $locale=null,array $vars=[]):string {
    $module=$module!==''?$module:'core';$locale=$locale??language_current_code();if(!language_code_valid($locale))$locale=language_default_code();
    if(!language_module_valid($module))$module='core';
    $value=null;$overrides=language_translation_overrides($locale);
    if(array_key_exists($key,$overrides[$module]??[])&&$overrides[$module][$key]!=='')$value=$overrides[$module][$key];
    if($value===null){foreach(language_fallback_chain($locale) as $candidate){$candidateOverrides=language_translation_overrides($candidate);if(isset($candidateOverrides[$module][$key])&&$candidateOverrides[$module][$key]!==''){$value=$candidateOverrides[$module][$key];break;}$dict=language_dictionary_file($module,$candidate);if(isset($dict[$key])&&is_string($dict[$key])&&$dict[$key]!==''){$value=$dict[$key];break;}}}
    if($value===null)$value=$default??$key;
    foreach($vars as $name=>$replacement)$value=str_replace(['{{'.$name.'}}','{'.$name.'}'],(string)$replacement,$value);
    return $value;
}

/** New modules call this from their installer; re-syncing never overwrites custom translations. */
function language_register_module(string $module,string $sourceLanguage,array $dictionary):int {
    if(!language_module_valid($module)||$module==='core'||!language_code_valid($sourceLanguage)||!language_table_exists('mg_language_catalog'))throw new RuntimeException('Language catalog is not ready.');
    $sql='INSERT INTO mg_language_catalog(module_code,msg_key,source_language,source_text,placeholders_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE source_text=VALUES(source_text),placeholders_json=VALUES(placeholders_json)';$stmt=db()->prepare($sql);$count=0;
    foreach($dictionary as $key=>$text){if(!is_string($key)||!language_key_valid($key)||!is_string($text)||str_starts_with($key,'_'))continue;$placeholders=json_encode(language_placeholder_signature($text),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$stmt->execute([$module,$key,$sourceLanguage,$text,$placeholders]);$count++;}
    return $count;
}

/** Import source dictionaries into the catalog without touching administrator overrides. */
function language_sync_source_catalog():int {
    if(!language_table_exists('mg_language_catalog'))return 0;$count=0;$dir=dirname(__DIR__).'/lang/';
    $files=[];foreach(glob($dir.'*.php')?:[] as $file)$files[$file]=['module'=>null,'locale'=>null];
    foreach(glob($dir.'modules/*/*.php')?:[] as $file){$module=basename(dirname($file));$code=basename($file,'.php');if(language_module_valid($module)&&language_code_valid($code))$files[$file]=['module'=>$module,'locale'=>$code];}
    foreach($files as $file=>$nested){$base=basename($file,'.php');$module='core';$code=$base;
        if($nested['module']!==null){$module=$nested['module'];$code=$nested['locale'];}
        if(!language_code_valid($base)){if(!preg_match('/^([a-z][a-z0-9_]{0,79})_([a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3})$/D',$base,$m))continue;$module=$m[1];$code=$m[2];}
        if(!language_code_valid($code))continue;try{$dict=require $file;}catch(Throwable $e){continue;}if(!is_array($dict))continue;
        $sql='INSERT INTO mg_language_catalog(module_code,msg_key,source_language,source_text,placeholders_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE source_text=VALUES(source_text),placeholders_json=VALUES(placeholders_json)';$stmt=db()->prepare($sql);
        foreach($dict as $key=>$text){if(!is_string($key)||!language_key_valid($key)||!is_string($text)||str_starts_with($key,'_'))continue;$json=json_encode(language_placeholder_signature($text),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$stmt->execute([$module,$key,$code,$text,$json]);$count++;}
    }
    return $count;
}

function language_source_reference(string $module,string $key):string {
    $default=language_default_code();foreach(language_fallback_chain($default) as $code){$dict=language_dictionary_file($module,$code);if(isset($dict[$key])&&is_string($dict[$key])&&$dict[$key]!=='')return $dict[$key];}
    if(language_table_exists('mg_language_catalog')){try{$q=db()->prepare('SELECT source_text FROM mg_language_catalog WHERE module_code=? AND msg_key=? ORDER BY (source_language=?) DESC LIMIT 1');$q->execute([$module,$key,$default]);$v=$q->fetchColumn();if(is_string($v))return $v;}catch(Throwable $e){}}
    return $key;
}

function language_manager_tables_ready():bool {
    foreach(['mg_languages','mg_language_catalog','mg_language_translations','mg_language_history','mg_language_preferences','mg_signup_languages'] as $table)if(!language_table_exists($table))return false;return true;
}
