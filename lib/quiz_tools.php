<?php
declare(strict_types=1);
/** Common quiz helpers, intentionally NOT a public module. */
function quiz_upgrade_ready(PDO $pdo): bool {
    static $cache = null;
    if ($cache !== null) return $cache;
    $s = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mg_quiz_set_questions' AND COLUMN_NAME IN ('image_path','explanation_html')");
    return $cache = count($s->fetchAll(PDO::FETCH_COLUMN)) === 2;
}
/** Safe additive migration for elapsed time; old quiz history remains intact. */
function quiz_ensure_attempt_duration(PDO $pdo): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $stmt=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mg_quiz_set_attempts'");
        if (!(int)$stmt->fetchColumn()) return $ready=false;
        $stmt=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mg_quiz_set_attempts' AND COLUMN_NAME='duration_seconds'");
        if (!(int)$stmt->fetchColumn()) $pdo->exec('ALTER TABLE mg_quiz_set_attempts ADD COLUMN duration_seconds INT UNSIGNED NOT NULL DEFAULT 0');
        return $ready=true;
    } catch (Throwable $ex) {
        error_log('quiz duration schema: '.$ex->getMessage());
        return $ready=false;
    }
}
function quiz_safe_image(?string $path): string {
    $path = (string)$path;
    return preg_match('~^uploads/questions/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $path) ? $path : '';
}
/** Render saved rich text with a strict allowlist; legacy explanation_ja stays plain text. */
function quiz_render_explanation(array $question): string {
    $html = trim((string)($question['explanation_html'] ?? ''));
    if ($html !== '') return quiz_clean_html($html);
    return '<p>'.nl2br(e((string)($question['explanation_ja'] ?? ''))).'</p>';
}
function quiz_clean_html(string $html): string {
    if (char_len($html) > 25000) throw new RuntimeException(t('quiz_explanation_too_long'));
    if (!class_exists('DOMDocument')) return quiz_clean_html_without_dom($html);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $old = libxml_use_internal_errors(true);
    $loaded = $doc->loadHTML('<?xml encoding="UTF-8"?><div id="quiz-rich-root">'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors(); libxml_use_internal_errors($old);
    if (!$loaded) return '';
    $root=$doc->getElementById('quiz-rich-root');
    if (!$root) { $found=$doc->getElementsByTagName('div');$root=$found->item(0); }
    if (!$root) return '';
    $output = new DOMDocument('1.0','UTF-8');
    $container = $output->createElement('div');$output->appendChild($container);
    foreach($root->childNodes as $node) quiz_copy_allowed_node($node,$output,$container);
    $result='';foreach($container->childNodes as $node)$result.=$output->saveHTML($node);
    return $result;
}
/** Safe tokenizer fallback for hosts without PHP DOM extension. Preserves the supported tags. */
function quiz_clean_html_without_dom(string $html):string {
    $tokens=preg_split('~(<[^>]*>)~u',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
    if($tokens===false)return '<p>'.e(strip_tags($html)).'</p>';
    $result='';$allowed=['strong','b','em','i','u','span','p','div','br','ul','ol','li'];
    $blocked=[];
    foreach($tokens as $token){
        if($token==='')continue;
        if($token[0]!=='<' || !preg_match('~^<\s*(/?)\s*([a-z][a-z0-9]*)\b([^>]*)>$~isD',$token,$m)){
            if(!$blocked)$result.=htmlspecialchars(html_entity_decode($token,ENT_QUOTES|ENT_HTML5,'UTF-8'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');continue;
        }
        $tag=strtolower($m[2]);
        if(in_array($tag,['script','style','iframe','svg','math','object'],true)) {
           if($m[1]==='/')array_pop($blocked);else $blocked[]=$tag;continue;
        }
        if($blocked || !in_array($tag,$allowed,true))continue;
        if($m[1]==='/'){$result.=$tag==='br'?'':'</'.$tag.'>';continue;}
        if($tag!=='span'){$result.='<'.$tag.'>';continue;}
        $style='';if(preg_match('~\bstyle\s*=\s*([\"\'])(.*?)\1~is',$m[3],$sm))$style=$sm[2];
        $safe=[];
        if(preg_match('/(?:^|;)\s*color\s*:\s*(#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?)\s*(?:;|$)/i',$style,$x))$safe[]='color:'.$x[1];
        if(preg_match('/(?:^|;)\s*font-size\s*:\s*(\d{2})px\s*(?:;|$)/i',$style,$x) && (int)$x[1]>=10 && (int)$x[1]<=36)$safe[]='font-size:'.$x[1].'px';
        if(preg_match('/(?:^|;)\s*text-transform\s*:\s*uppercase\s*(?:;|$)/i',$style))$safe[]='text-transform:uppercase';
        $result.='<span'.($safe?' style="'.implode(';',$safe).'"':'').'>';
    }
    return $result;
}
function quiz_copy_allowed_node(DOMNode $node, DOMDocument $output, DOMNode $parent): void {
    if ($node->nodeType === XML_TEXT_NODE) {$parent->appendChild($output->createTextNode($node->nodeValue ?? ''));return;}
    if ($node->nodeType !== XML_ELEMENT_NODE) return;
    $tag=strtolower($node->nodeName);
    if (in_array($tag,['script','style','iframe','svg','math','object','embed','form','input','button','textarea','select','video','audio','link','meta','img'],true)) return;
    $allowed=['strong','b','em','i','u','span','p','div','br','ul','ol','li'];
    $el=in_array($tag,$allowed,true)?$output->createElement($tag):$output->createDocumentFragment();
    if ($tag==='span' && $el instanceof DOMElement) {
        $style=(string)($node instanceof DOMElement?$node->getAttribute('style'):'');
        $safe=[];
        if(preg_match('/(?:^|;)\s*color\s*:\s*(#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?)\s*(?:;|$)/i',$style,$m))$safe[]='color:'.$m[1];
        if(preg_match('/(?:^|;)\s*font-size\s*:\s*(\d{2})px\s*(?:;|$)/i',$style,$m) && (int)$m[1]>=10 && (int)$m[1]<=36)$safe[]='font-size:'.$m[1].'px';
        if(preg_match('/(?:^|;)\s*text-transform\s*:\s*uppercase\s*(?:;|$)/i',$style))$safe[]='text-transform:uppercase';
        if($safe)$el->setAttribute('style',implode(';',$safe));
    }
    $parent->appendChild($el);
    foreach($node->childNodes as $child)quiz_copy_allowed_node($child,$output,$el);
}
/** HTTP upload validation: browser-safe raster images only, never SVG or executable files. */
function quiz_store_image(array $file): ?string {
    if (($file['error']??UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error']??-1) !== UPLOAD_ERR_OK) throw new RuntimeException(t('quiz_upload_failed'));
    $temp=(string)($file['tmp_name']??'');
    // Keep the stored upload strictly below 1 MiB; the editor crops and recompresses it in-browser.
    if(!is_uploaded_file($temp) || (int)($file['size']??0)>=(1024*1024) || (int)($file['size']??0)<1)throw new RuntimeException(t('quiz_image_limit'));
    $info=@getimagesize($temp);
    if(!$info || ($info[0]??0)>5000 || ($info[1]??0)>5000)throw new RuntimeException(t('quiz_invalid_image'));
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($temp);
    $formats=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if(!isset($formats[$mime]) || ($info['mime']??'')!==$mime) throw new RuntimeException(t('quiz_invalid_image'));
    $folder=dirname(__DIR__).'/uploads/questions';
    if(!is_dir($folder) && !mkdir($folder,0755,true) && !is_dir($folder))throw new RuntimeException(t('quiz_upload_failed'));
    $name=bin2hex(random_bytes(16)).'.'.$formats[$mime];
    if(!move_uploaded_file($temp,$folder.'/'.$name))throw new RuntimeException(t('quiz_upload_failed'));
    @chmod($folder.'/'.$name,0644);
    return 'uploads/questions/'.$name;
}
function quiz_delete_image(?string $path):void {
    $safe=quiz_safe_image($path);
    if($safe!=='' && is_file(dirname(__DIR__).'/'.$safe))@unlink(dirname(__DIR__).'/'.$safe);
}
function quiz_upload_file(array $files,int $id):?array {
    if(!isset($files['name'][$id]))return null;
    return ['name'=>$files['name'][$id], 'type'=>$files['type'][$id]??'', 'tmp_name'=>$files['tmp_name'][$id]??'', 'error'=>$files['error'][$id]??UPLOAD_ERR_NO_FILE, 'size'=>$files['size'][$id]??0];
}
