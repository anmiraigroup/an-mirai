<?php
/** AnMirai 扶養家族管理. Admin-only, no public direct document URLs. */
declare(strict_types=1);
function fy_label(string $vi,string $ja):string {return lang()==='ja'?$ja:$vi;}
function fy_date(?string $date):?string {
 $date=trim((string)$date);if($date==='')return null;
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
 return $dt&&$dt->format('Y-m-d')===$date?$date:null;
}
function fy_status_label(string $value):string {return match($value){'ok'=>'〇','ng'=>'×',default=>'−'};}
function fy_status_class(string $value):string {return match($value){'ok'=>'fy-ok','ng'=>'fy-ng',default=>'fy-none'};}
/** One click rotates the status, persisted by a normal CSRF-protected POST. */
function fy_next_status(string $status):string {return match($status){'-'=>'ok','ok'=>'ng',default=>'-'};}
/** Fixed relationship options. Stored as bilingual strings for backwards compatibility with imported Excel data. */
function fy_relation_options():array {
 return [
  'parents'=>['Bố mẹ','両親'],
  'spouse'=>['Vợ chồng','配偶者'],
  'children'=>['Con cái','子息'],
  'siblings'=>['Anh chị em','兄弟'],
  'self'=>['Chính bạn','本人'],
  'grandparents'=>['Ông bà','祖父・祖母'],
  'uncles'=>['Bác trai, bác gái','おじ、おば'],
  'nephews'=>['Cháu trai, cháu gái','甥、姪'],
  'cousins'=>['Anh chị em họ','いとこ'],
  'parents_in_law'=>['Bố mẹ vợ/ chồng','義理の両親'],
  'siblings_in_law'=>['Anh chị em vợ/ chồng','義理の兄弟'],
  'relatives'=>['Họ hàng','親戚'],
 ];
}
function fy_relation_clean(string $raw):string {
 return trim(preg_replace('/^[■□●○\s]+/u','',$raw)??$raw);
}
function fy_relation_normalize(string $raw):string {
 return preg_replace('/\s+/u','',fy_relation_clean($raw))??$raw;
}
/** Match old spreadsheet strings including the leading black square, whitespace and bilingual labels. */
function fy_relation_key(?string $raw):string {
 $original=fy_relation_normalize(trim((string)$raw));
 if($original==='')return '';
 if(preg_match('/^(Khác|その他)\s*[:：]/u',fy_relation_clean((string)$raw)))return 'other';
 foreach(fy_relation_options() as $key=>$names){
  [$vi,$ja]=$names;
  foreach([$vi.'/'.$ja,$vi,$ja] as $candidate){if($original===fy_relation_normalize($candidate))return $key;}
 }
 return 'other';
}
function fy_relation_other_text(?string $raw):string {
 $s=fy_relation_clean(trim((string)$raw));
 if(fy_relation_key($raw)!=='other')return '';
 return trim(preg_replace('/^(Khác|その他)\s*[:：]\s*/u','',$s)??$s);
}
/** Validate the posted choice on the server; never trust arbitrary HTML select values. */
function fy_relation_from_post(string $choice,string $other):?string {
 $choice=trim($choice);
 if($choice==='')return null; // existing partially completed Excel records can stay blank
 if($choice==='other'){
  $other=trim($other);
  if($other==='')throw new RuntimeException(fy_label('Vui lòng nhập quan hệ khi chọn Khác.','「その他」を選択した場合は関係を入力してください。'));
  if(char_len($other)>175)throw new RuntimeException(fy_label('Nội dung quan hệ quá dài.','続柄の入力が長すぎます。'));
  return 'Khác: '.$other;
 }
 $opts=fy_relation_options();
 if(!array_key_exists($choice,$opts))throw new RuntimeException(fy_label('Quan hệ không có trong danh sách.','続柄の選択が不正です。'));
 return implode('/',$opts[$choice]);
}
function fy_relation_display(?string $relationship):string {
 $raw=fy_relation_clean(trim((string)$relationship));
 if($raw==='')return '';
 $key=fy_relation_key($raw);
 if($key==='other')return fy_label('Khác: ','その他: ').fy_relation_other_text($raw);
 return fy_relation_options()[$key][lang()==='ja'?1:0];
}
/** Japanese-readable value for exported company-facing spreadsheets. */
function fy_relation_export(?string $relationship):string {
 $raw=fy_relation_clean(trim((string)$relationship));
 if($raw==='')return '';
 $key=fy_relation_key($raw);
 if($key==='other')return 'その他: '.fy_relation_other_text($raw);
 return fy_relation_options()[$key][1];
}
/** Common selector for both Add and Edit forms. */
function fy_relation_form_field(?string $current):string {
 $key=fy_relation_key($current);
 $label=htmlspecialchars(fy_label('Quan hệ','本人との関係'),ENT_QUOTES,'UTF-8');
 $prompt=htmlspecialchars(fy_label('— Chọn quan hệ —','— 続柄を選択 —'),ENT_QUOTES,'UTF-8');
 $otherLabel=htmlspecialchars(fy_label('Nhập quan hệ khác','その他の続柄を入力'),ENT_QUOTES,'UTF-8');
 $placeholder=htmlspecialchars(fy_label('Ví dụ: Cháu ruột','例：親族の続柄'),ENT_QUOTES,'UTF-8');
 $html='<div class="fy-relation-field"><label>'.$label.'<select name="relationship_choice" class="fy-relation-select"><option value="">'.$prompt.'</option>';
 foreach(fy_relation_options() as $id=>$names){
  $label=htmlspecialchars($names[lang()==='ja'?1:0],ENT_QUOTES,'UTF-8');
  $html.='<option value="'.$id.'"'.($key===$id?' selected':'').'>'.$label.'</option>';
 }
 $html.='<option value="other"'.($key==='other'?' selected':'').'>'.htmlspecialchars(fy_label('Khác','その他'),ENT_QUOTES,'UTF-8').'</option></select></label>';
 $other=htmlspecialchars(fy_relation_other_text($current),ENT_QUOTES,'UTF-8');
 $html.='<label class="fy-relation-other"'.($key==='other'?'':' hidden').'>'.$otherLabel.'<input type="text" name="relationship_other" maxlength="175" value="'.$other.'" placeholder="'.$placeholder.'"'.($key==='other'?' required':'').'></label></div>';
 return $html;
}
/** Normalize PHP multi-upload array without trusting the browser's file count. */
function fy_upload_list(array $files):array {
 if(!isset($files['name']))return [];
 if(!is_array($files['name']))return [$files];
 $out=[];
 foreach($files['name'] as $i=>$name){
  $error=(int)($files['error'][$i]??UPLOAD_ERR_NO_FILE);
  if($error===UPLOAD_ERR_NO_FILE)continue;
  $out[]=['name'=>(string)$name,'tmp_name'=>(string)($files['tmp_name'][$i]??''),'size'=>(int)($files['size'][$i]??0),'error'=>$error,'type'=>(string)($files['type'][$i]??'')];
 }
 return $out;
}
/** Every trainee may store 15 files for a tax year, including relation PDFs uploaded that year. */
function fy_docs_count_for_year(PDO $pdo,int $profileId,int $year):int {
 $s=$pdo->prepare("SELECT COUNT(*) FROM mg_fuyou_documents WHERE profile_id=? AND (tax_year=? OR (doc_type='relation' AND tax_year IS NULL AND YEAR(created_at)=?))");
 $s->execute([$profileId,$year,$year]);return (int)$s->fetchColumn();
}

function fy_url(array $params=[]):string {return module_url('admin','fuyou',$params);}
function fy_require_profile(PDO $pdo,int $id):array {
 $s=$pdo->prepare('SELECT p.*,e.full_name AS linked_name,c.name AS linked_company,u.email AS linked_email FROM mg_fuyou_profiles p LEFT JOIN mg_employees e ON e.id=p.employee_id LEFT JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_users u ON u.employee_id=e.id AND u.role=\'user\' WHERE p.id=? LIMIT 1');
 $s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
 if(!$row){http_response_code(404);exit(e(t('not_found')));}return $row;
}
function fy_storage_root():string {
 // The same private storage area used by the HRM backup/update subsystem.
 $root=dirname(__DIR__).'/storage';$folder=$root.'/fuyou';
 foreach([$root,$folder] as $dir){if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create secure document storage');
  $block=$dir.'/.htaccess'; if(!is_file($block)&&@file_put_contents($block,"Require all denied\nDeny from all\nOptions -Indexes\n")===false)throw new RuntimeException('Cannot secure document storage');
 }
 return $folder;
}
function fy_store_pdf(array $file):array {
 if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name']??'')))throw new RuntimeException('PDF upload failed');
 $bytes=(int)($file['size']??0);
 if($bytes<8||$bytes>5*1024*1024)throw new RuntimeException('PDF phải nhỏ hơn 5 MB');
 $tmp=(string)$file['tmp_name'];$fh=fopen($tmp,'rb');$signature=$fh?fread($fh,8):'';if($fh)fclose($fh);
 if(!str_starts_with((string)$signature,'%PDF-'))throw new RuntimeException('Chỉ cho phép file PDF hợp lệ');
 $filename=(string)($file['name']??'document.pdf');
 if(!preg_match('/\.pdf$/i',$filename))throw new RuntimeException('Định dạng phải là .pdf');
 $key=bin2hex(random_bytes(20)).'.pdf';$dst=fy_storage_root().'/'.$key;
 if(!move_uploaded_file($tmp,$dst))throw new RuntimeException('Không lưu được file PDF');
 @chmod($dst,0600);
 return [$key,mb_substr_safe(basename(str_replace('\\','/',$filename)),0,180),$bytes];
}
function mb_substr_safe(string $s,int $start,int $length):string {
 if(function_exists('mb_substr'))return mb_substr($s,$start,$length,'UTF-8');return substr($s,$start,$length);
}
function fy_valid_storage_key(string $key):bool {return preg_match('/^[a-f0-9]{40}\.pdf$/D',$key)===1;}
function fy_clean_filename(string $s):string {
 $s=trim(preg_replace('/[^a-zA-Z0-9._-]+/u','_', $s)??'');return trim($s,'._-')?:'file';
}
function fy_docs_for(PDO $db,int $profileId):array {
 $s=$db->prepare('SELECT d.*,p.full_name AS dependent_name FROM mg_fuyou_documents d LEFT JOIN mg_fuyou_dependents p ON p.id=d.dependent_id WHERE d.profile_id=? ORDER BY d.id DESC');
 $s->execute([$profileId]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function fy_has_doc(PDO $db,int $profileId,?int $dependentId,string $type,?int $year=null):bool {
 $sql='SELECT COUNT(*) FROM mg_fuyou_documents WHERE profile_id=? AND doc_type=? AND (dependent_id IS NULL OR dependent_id=?)';
 $params=[$profileId,$type,$dependentId??0];
 if($type==='remittance'){$sql.=' AND tax_year=?';$params[]=$year;}
 $s=$db->prepare($sql);$s->execute($params);return (int)$s->fetchColumn()>0;
}
function fy_year_rows(PDO $db,int $profileId,int $year):array {
 $s=$db->prepare('SELECT d.*, y.id AS year_id,COALESCE(y.is_selected,0) AS is_selected,COALESCE(y.remittance_status,\'-\') AS remittance_status,y.review_note,y.reviewed_at FROM mg_fuyou_dependents d LEFT JOIN mg_fuyou_year_entries y ON y.dependent_id=d.id AND y.tax_year=? WHERE d.profile_id=? ORDER BY d.slot,d.id');
 $s->execute([$year,$profileId]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function fy_xlsx_cell(string $value):string {
 $value=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',$value)??'';
 return htmlspecialchars($value,ENT_QUOTES|ENT_XML1,'UTF-8');
}
/** Archive adapter; works on hosts with PharData but without PHP ZipArchive. */
function fy_archive_open(string $path):object {
 if(class_exists('ZipArchive')){$z=new ZipArchive();if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot open ZIP');return $z;}
 if(!class_exists('PharData'))throw new RuntimeException('PHP requires ZipArchive or PharData');
 $archivePath=str_ends_with($path,'.zip')?$path:$path.'.zip';
 if(is_file($archivePath))unlink($archivePath);
 return new PharData($archivePath);
}
function fy_archive_string(object $zip,string $name,string $text):void {if($zip instanceof ZipArchive){$zip->addFromString($name,$text);}else{$zip->addFromString($name,$text);}}
function fy_archive_file(object $zip,string $disk,string $name):void {if($zip instanceof ZipArchive){if(!$zip->addFile($disk,$name))throw new RuntimeException('ZIP addFile failed');}else{$zip->addFile($disk,$name);}}
function fy_archive_close(object $zip,string $path):void {
 if($zip instanceof ZipArchive){if(!$zip->close())throw new RuntimeException('ZIP close failed');return;}
 unset($zip);
 if(!str_ends_with($path,'.zip')&&!rename($path.'.zip',$path))throw new RuntimeException('Cannot rename ZIP');
}
/** Single-sheet valid Office Open XML file. No composer packages required. */
function fy_xlsx_file(array $rows,string $path):void {
 $zip=fy_archive_open($path);
 try {
  fy_archive_string($zip,'[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
  fy_archive_string($zip,'_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  fy_archive_string($zip,'xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="扶養家族一覧" sheetId="1" r:id="rId1"/></sheets></workbook>');
  fy_archive_string($zip,'xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
  fy_archive_string($zip,'xl/styles.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Yu Gothic"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Yu Gothic"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF253B55"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf xfId="0" numFmtId="0" fontId="0" fillId="0" borderId="0"/><xf xfId="0" numFmtId="0" fontId="1" fillId="2" borderId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');
  $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="2" width="23" customWidth="1"/><col min="3" max="3" width="26" customWidth="1"/><col min="4" max="4" width="34" customWidth="1"/><col min="5" max="18" width="19" customWidth="1"/></cols><sheetData>';
  foreach($rows as $i=>$row){$rn=$i+1;$xml.='<row r="'.$rn.'">';foreach(array_values($row) as $j=>$val){$x=$j+1;$col='';while($x>0){$x--; $col=chr(65+($x%26)).$col;$x=intdiv($x,26);} $safe=fy_xlsx_cell((string)$val);$xml.='<c r="'.$col.$rn.'" s="'.($i===0?'1':'0').'" t="inlineStr"><is><t xml:space="preserve">'.$safe.'</t></is></c>';}$xml.='</row>';}
  $xml.='</sheetData><autoFilter ref="A1:R'.max(1,count($rows)).'"/></worksheet>';
  fy_archive_string($zip,'xl/worksheets/sheet1.xml',$xml);
 }finally{fy_archive_close($zip,$path);}
}

