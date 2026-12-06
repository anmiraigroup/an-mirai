<?php
/** ESCO medical reports: shared authorization, validation and private documents. */
require_once __DIR__.'/../core.php';
function med_t(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function med_uploads_enabled():bool{return site_setting('medical_uploads_enabled','1')==='1';}
/** Four case-level statuses. Keep historic insurance/paid labels readable. */
function med_workflows():array {return [
 'new'=>['Đơn mới gửi','新規申請'],
 'accepted'=>['Đã tiếp nhận','受付済'],
 'incorrect'=>['Nhập sai','入力不備'],
 'completed'=>['Đã hoàn thành','完了'],
 'insurance'=>['Đã tiếp nhận (dữ liệu cũ)','受付済（旧データ）'],
 'paid'=>['Đã tiếp nhận (dữ liệu cũ)','受付済（旧データ）']
];}
function med_wf(string $code):string {$a=med_workflows()[$code]??null;return $a?med_t($a[0],$a[1]):$code;}
function med_case_statuses():array {return array_intersect_key(med_workflows(),array_flip(['new','accepted','incorrect','completed']));}
function med_case_status_display(string $status):string {
 if(in_array($status,['paid','insurance'],true))$status='accepted';
 return med_wf($status);
}
function med_case_status_class(string $status):string {
 return match($status){'new'=>'med-blue','accepted','insurance','paid'=>'med-cyan','incorrect'=>'med-red','completed'=>'med-green',default=>'med-neutral'};
}
function med_treatment_types():array {return ['ongoing'=>['Đang điều trị','治療中'],'finished'=>['Đã điều trị xong','治療終了']];}
function med_treatment_label(string $code):string {return med_label_code(med_treatment_types(),$code==='finished'?'finished':'ongoing');}
/** Existing paid/accepted values must remain legible, but are not choices for new expenses. */
function med_expense_statuses():array {return [
 'new'=>['Mới gửi','新規提出'],
 'insurance'=>['Đang xin bảo hiểm','保険申請中'],
 'transferred'=>['Đã gửi tiền','送金済'],
 'received'=>['Đã nhận tiền','受領確認済'],
 'accepted'=>['Đã tiếp nhận (dữ liệu cũ)','受付済（旧データ）'],
 'paid'=>['Bảo hiểm đã nhận (dữ liệu cũ)','保険金受領済（旧データ）']
];}
function med_expense_staff_statuses():array {return array_intersect_key(med_expense_statuses(),array_flip(['new','insurance','transferred']));}
function med_expense_status(string $key):string {return med_label_code(med_expense_statuses(),$key);}
function med_expense_types():array {return [
 'exam'=>['Tiền khám','診察料'],
 'medicine'=>['Tiền thuốc','薬代'],
 'revisit'=>['Tiền tái khám','再診料'],
 'other'=>['Chi phí khác','その他']
];}
function med_elapsed_days(?string $start,?string $today=null):?int {
 if(!$start)return null;
 try{$first=new DateTimeImmutable($start);$now=new DateTimeImmutable($today?:date('Y-m-d'));return (int)$first->diff($now)->format('%r%a');}
 catch(Throwable $e){return null;}
}
function med_coverage_start(array $record):?string {
 // JITCO: injuries are counted from accident/onset date; illness from first treatment.
 return $record['first_visit_date']?:null;
}
function med_expense_summary(PDO $db,int $caseId):array {
 $s=$db->prepare("SELECT COALESCE(SUM(receipt_amount),0) AS billed,COALESCE(SUM(CASE WHEN workflow_status IN ('paid','received') THEN COALESCE(insurance_paid_amount,receipt_amount) WHEN legacy_flag=1 THEN COALESCE(insurance_paid_amount,0) ELSE 0 END),0) AS paid,COUNT(*) AS items FROM mg_medical_visits WHERE case_id=?");
 $s->execute([$caseId]);return $s->fetch(PDO::FETCH_ASSOC)?:['billed'=>0,'paid'=>0,'items'=>0];
}
function med_validate_timeline(array $entries,string $onset,?string $first,bool $staff):array {
 if(count($entries)>80)throw new RuntimeException(med_t('Tối đa 80 khoản chi phí mỗi lần lưu.','一度に保存できる明細は80件までです。'));
 $result=[];
 foreach($entries as $row){
  if(!is_array($row))throw new RuntimeException(med_t('Dữ liệu timeline không hợp lệ.','明細データが無効です。'));
  $rawId=(string)($row['id']??'0');if(!preg_match('/^\d{1,10}$/D',$rawId))throw new RuntimeException('Invalid item ID');
  $id=(int)$rawId;
  if(!$id && trim((string)($row['visit_date']??''))==='' && trim((string)($row['receipt_amount']??''))==='' && trim((string)($row['hospital_name']??''))==='' && trim((string)($row['visit_note']??''))==='')continue;
  $date=med_date(trim((string)($row['visit_date']??''))?:($first?:$onset));
  if($date<$onset)throw new RuntimeException(med_t('Ngày khám không thể trước ngày phát bệnh.','受診日は発症日より前にはできません。'));
  $kind=med_choice((string)($row['expense_type']??'exam'),med_expense_types());
  $amount=med_amount(trim((string)($row['receipt_amount']??'')));
  $hospital=trim((string)($row['hospital_name']??''));$note=trim((string)($row['visit_note']??''));
  if(char_len($hospital)>190||char_len($note)>1500)throw new RuntimeException(med_t('Tên bệnh viện hoặc ghi chú quá dài.','医療機関名・備考が長すぎます。'));
  $state=$staff?(string)($row['workflow_status']??'new'):'new';
  $state=med_choice($state,med_expense_statuses());
  // The extra states are historic values, allowed only when an existing row keeps that value.
  if($staff && !isset(med_expense_staff_statuses()[$state]) && !($id>0 && in_array($state,['accepted','paid','received'],true)))
   throw new RuntimeException(med_t('Trạng thái khoản chi phí không hợp lệ.','明細の処理状況を確認してください。'));
  $received=$staff?med_date(trim((string)($row['insurance_received_date']??'')),true):null;
  $paid=$staff?med_amount(trim((string)($row['insurance_paid_amount']??'')),true):null;
  // A status can be recorded before the actual transfer value/date is known. Never invent the amount.
  // If received amount is blank, the UI calculates 100% of the invoice for paid/transferred.
  // An explicitly entered partial payment is authoritative; no date is fabricated.
  if(!in_array($state,['paid','transferred','received'],true)){$paid=null;$received=null;}
  if($paid!==null&&$paid>$amount)throw new RuntimeException(med_t('Số tiền bảo hiểm không được vượt quá hóa đơn.','保険給付額は領収書金額を超えられません。'));
  $result[]=['id'=>$id,'visit_date'=>$date,'expense_type'=>$kind,'hospital_name'=>$hospital?:null,'visit_note'=>$note?:null,'receipt_amount'=>$amount,'workflow_status'=>$state,'insurance_paid_amount'=>$paid,'insurance_received_date'=>$received];
 }
 return $result;
}
function med_write_timeline(PDO $pdo,int $id,int $actor,array $rows,bool $staff,bool $canEditOld):void {
 if(!$rows)return;
 $fetch=$pdo->prepare('SELECT id,workflow_status,legacy_flag,insurance_paid_amount,insurance_received_date FROM mg_medical_visits WHERE id=? AND case_id=? FOR UPDATE');
 $update=$pdo->prepare('UPDATE mg_medical_visits SET visit_date=?,expense_type=?,hospital_name=?,visit_note=?,receipt_amount=?,workflow_status=?,insurance_paid_amount=?,insurance_received_date=? WHERE id=? AND case_id=?');
 $insert=$pdo->prepare('INSERT INTO mg_medical_visits(case_id,visit_date,hospital_name,visit_note,receipt_amount,created_by,expense_type,workflow_status,insurance_paid_amount,insurance_received_date,legacy_flag) VALUES(?,?,?,?,?,?,?,?,?,?,0)');
 $ids=[];
 foreach($rows as $r){
  if($r['id']){
   if(!$canEditOld)throw new RuntimeException(med_t('Các khoản đã tiếp nhận không thể tự sửa.','受付済み明細は変更できません。'));
   if(isset($ids[$r['id']]))throw new RuntimeException('Duplicate item');$ids[$r['id']]=true;
   $fetch->execute([$r['id'],$id]);$previous=$fetch->fetch(PDO::FETCH_ASSOC);if(!$previous)throw new RuntimeException(med_t('Khoản chi phí không thuộc hồ sơ này.','明細が見つかりません。'));
   if($staff && in_array($r['workflow_status'],['accepted','paid','received'],true) && $previous['workflow_status']!==$r['workflow_status'])throw new RuntimeException(med_t('Không thể chọn trạng thái cũ cho khoản khác.','旧ステータスへの変更はできません。'));
   if(!$staff && $previous['workflow_status']!=='new')throw new RuntimeException(med_t('Khoản đã tiếp nhận không thể tự chỉnh sửa.','受付済み明細は編集できません。'));
   $update->execute([$r['visit_date'],$r['expense_type'],$r['hospital_name'],$r['visit_note'],$r['receipt_amount'],$r['workflow_status'],$r['insurance_paid_amount'],$r['insurance_received_date'],$r['id'],$id]);
   med_log($pdo,$id,$actor,'expense_updated',(string)$r['id']);
   if($staff && $previous['workflow_status']!==$r['workflow_status'])med_log($pdo,$id,$actor,'expense_status_changed',$previous['workflow_status'].' -> '.$r['workflow_status']);
  }else{
   $insert->execute([$id,$r['visit_date'],$r['hospital_name'],$r['visit_note'],$r['receipt_amount'],$actor,$r['expense_type'],$r['workflow_status'],$r['insurance_paid_amount'],$r['insurance_received_date']]);
   med_log($pdo,$id,$actor,'expense_created',(string)$pdo->lastInsertId());
  }
 }
 $pdo->prepare('UPDATE mg_medical_cases SET first_visit_date=(SELECT MIN(visit_date) FROM mg_medical_visits WHERE case_id=?),updated_by=? WHERE id=?')->execute([$id,$actor,$id]);
}
function med_body_types():array{return ['leg'=>['Chân','足'],'arm'=>['Tay','手・腕'],'abdomen'=>['Bụng','腹部'],'head'=>['Đầu','頭部'],'other'=>['Khác','その他']];}
function med_place_types():array{return ['dorm'=>['Ký túc xá','寮'],'company'=>['Công ty','会社'],'supermarket'=>['Siêu thị','スーパー'],'other'=>['Khác','その他']];}

/** Legacy helpers now refer only to treatment status. */
function med_case_progress(array $record):string {return ($record['treatment_status']??'')==='finished'?'finished':'ongoing';}
function med_progress_sql(string $alias='r'):string {return "CASE WHEN {$alias}.treatment_status='finished' THEN 'finished' ELSE 'ongoing' END";}
function med_progress_class(string $code):string {return ['new'=>'med-blue','ongoing'=>'med-orange','finished'=>'med-green'][$code]??'med-neutral';}
function med_received_sql(string $alias='v'):string {return "CASE WHEN {$alias}.workflow_status IN ('paid','received') THEN COALESCE({$alias}.insurance_paid_amount,{$alias}.receipt_amount) WHEN {$alias}.legacy_flag=1 THEN COALESCE({$alias}.insurance_paid_amount,0) ELSE 0 END";}

function med_label_code(array $options,string $key):string {$r=$options[$key]??null;return $r?med_t($r[0],$r[1]):$key;}
function med_date(string $value,bool $optional=false):?string {
 if($value===''&&$optional)return null;
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))throw new RuntimeException(med_t('Ngày không hợp lệ.','日付を確認してください。'));
 [$y,$m,$d]=array_map('intval',explode('-',$value));
 if(!checkdate($m,$d,$y)||$y<2000||$y>2100)throw new RuntimeException(med_t('Ngày không hợp lệ.','日付を確認してください。'));
 return $value;
}
function med_amount(string $raw,bool $optional=false):?int {
 if($raw===''&&$optional)return null;
 if(!preg_match('/^\d{1,10}$/D',$raw) || (float)$raw>999999999)throw new RuntimeException(med_t('Số tiền không hợp lệ.','金額が正しくありません。'));
 return (int)$raw;
}
function med_choice(string $key,array $options):string {
 if(!isset($options[$key]))throw new RuntimeException(med_t('Vui lòng chọn giá trị hợp lệ.','有効な項目を選択してください。'));
 return $key;
}
function med_case(PDO $db,int $id,array $who):array {
 $s=$db->prepare('SELECT r.*,e.full_name AS employee_name,c.name AS company_name FROM mg_medical_cases r JOIN mg_employees e ON e.id=r.employee_id JOIN mg_companies c ON c.id=e.company_id WHERE r.id=? AND r.deleted_at IS NULL LIMIT 1');
 $s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
 if(!$row){http_response_code(404);exit(e(med_t('Không tìm thấy hồ sơ.','申請が見つかりません。')));}
 $isStaff=in_array((string)$who['role'],['admin','super_mod','mod'],true);
 if(!$isStaff && ((int)($who['employee_id']??0)<=0 || (int)$who['employee_id']!==(int)$row['employee_id'])){http_response_code(403);exit(e(t('access_denied')));}
 return $row;
}
function med_log(PDO $db,int $caseId,int $userId,string $event,string $detail=''):void {
 $s=$db->prepare('INSERT INTO mg_medical_events(case_id,actor_user_id,event_type,detail) VALUES(?,?,?,?)');$s->execute([$caseId,$userId,$event,mb_substr_exists($detail,450)]);
}
function med_case_input():array {
 $onset=med_date(trim((string)($_POST['onset_date']??'')));
 $first=med_date(trim((string)($_POST['first_visit_date']??'')),true);
 if($first!==null&&$first<$onset)throw new RuntimeException(med_t('Ngày khám đầu tiên không thể trước ngày phát bệnh.','初診日は発症日より前にはできません。'));
 $body=med_choice((string)($_POST['body_part']??''),med_body_types());
 $place=med_choice((string)($_POST['incident_place']??''),med_place_types());
 $bodyOther=trim((string)($_POST['body_other']??''));$placeOther=trim((string)($_POST['place_other']??''));
 $symptoms=trim((string)($_POST['symptoms']??''));
 $treat=med_choice((string)($_POST['treatment_status']??'ongoing'),med_treatment_types());
 if($body==='other'&&$bodyOther==='')throw new RuntimeException(med_t('Vui lòng nhập vị trí khác.','その他の部位を入力してください。'));
 if($place==='other'&&$placeOther==='')throw new RuntimeException(med_t('Vui lòng nhập nơi phát sinh khác.','その他の発生場所を入力してください。'));
 if($symptoms===''||char_len($symptoms)>4000||char_len($bodyOther)>180||char_len($placeOther)>180)throw new RuntimeException(med_t('Triệu chứng hoặc mô tả không hợp lệ (tối đa 4.000 ký tự).','症状・治療内容を入力してください（最大4,000文字）。'));
 return [$onset,$first,$body,$body==='other'?$bodyOther:null,$place,$place==='other'?$placeOther:null,$symptoms,$treat];
}
function med_case_visits(PDO $db,int $id):array {
 $s=$db->prepare('SELECT * FROM mg_medical_visits WHERE case_id=? ORDER BY visit_date,id');$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function med_total(PDO $db,int $id):int {
 $s=$db->prepare('SELECT COALESCE(SUM(receipt_amount),0) FROM mg_medical_visits WHERE case_id=?');$s->execute([$id]);return (int)$s->fetchColumn();
}
function med_files(PDO $db,int $id):array {
 $s=$db->prepare('SELECT id,case_id,visit_id,original_name,mime_type,file_size,created_at FROM mg_medical_files WHERE case_id=? ORDER BY id DESC');$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function med_storage_root():string {
 $root=dirname(__DIR__).'/storage/medical';
 if(!is_dir($root)&&!mkdir($root,0700,true)&&!is_dir($root))throw new RuntimeException('Cannot create private medical storage');
 foreach([dirname($root),$root] as $d){if(!is_file($d.'/.htaccess'))@file_put_contents($d.'/.htaccess',"Options -Indexes\nRequire all denied\n");}
 return $root;
}
function med_uploads(array $incoming):array {
 if(!isset($incoming['name']))return [];
 $files=[];
 if(is_array($incoming['name'])){
  foreach($incoming['name'] as $i=>$name){$err=(int)($incoming['error'][$i]??UPLOAD_ERR_NO_FILE);if($err===UPLOAD_ERR_NO_FILE)continue;
   $files[]=['name'=>(string)$name,'tmp_name'=>(string)($incoming['tmp_name'][$i]??''),'size'=>(int)($incoming['size'][$i]??0),'error'=>$err];}
 }else if((int)($incoming['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$files[]=$incoming;
 return $files;
}
/** Re-encode uploaded photos as JPEG to reduce size and remove embedded metadata.
 *  Browser compresses first. GD is an optional server-side fallback.
 */
function med_save_private_upload(string $tmp,string $mime,string $dest):array {
 $cap=2*1024*1024; // strictly less than 2 MiB
 if($mime==='application/pdf'){
  if(filesize($tmp)>=$cap)throw new RuntimeException(med_t('PDF phải nhỏ hơn 2 MB.','PDFは2MB未満にしてください。'));
  if(!move_uploaded_file($tmp,$dest))throw new RuntimeException('Could not save PDF');
  return ['application/pdf',(int)filesize($dest)];
 }
 $info=@getimagesize($tmp);
 if(!$info||$info[0]*$info[1]>12000000||$info[0]<1||$info[1]<1)throw new RuntimeException(med_t('Ảnh không hợp lệ hoặc có kích thước quá lớn.','画像の解像度・形式を確認してください。'));
 if(extension_loaded('gd')&&function_exists('imagecreatetruecolor')&&function_exists('imagejpeg')){
  $source=$mime==='image/png'?@imagecreatefrompng($tmp):@imagecreatefromjpeg($tmp);
  if(!$source)throw new RuntimeException(med_t('Không đọc được ảnh.','画像を読み込めません。'));
  try{
   $w=(int)$info[0];$h=(int)$info[1];$scale=min(1,2000/max($w,$h));
   for($i=0;$i<9;$i++){
    $tw=max(1,(int)round($w*$scale));$th=max(1,(int)round($h*$scale));
    $im=imagecreatetruecolor($tw,$th);
    if(!$im)throw new RuntimeException('Image resize unavailable');
    $white=imagecolorallocate($im,255,255,255);imagefill($im,0,0,$white);
    imagecopyresampled($im,$source,0,0,0,0,$tw,$th,$w,$h);
    imagejpeg($im,$dest,max(46,84-$i*6));imagedestroy($im);clearstatcache(true,$dest);
    if(is_file($dest)&&filesize($dest)>0&&filesize($dest)<$cap)return ['image/jpeg',(int)filesize($dest)];
    $scale*=0.78;
   }
   @unlink($dest);throw new RuntimeException(med_t('Không thể nén ảnh dưới 2 MB.','画像を2MB未満に圧縮できません。'));
  }finally{imagedestroy($source);}
 }
 if(filesize($tmp)>=$cap)throw new RuntimeException(med_t('Hosting chưa hỗ trợ nén ảnh phía máy chủ; hãy tải ảnh đã nén dưới 2 MB.','サーバー側の画像圧縮が使えません。2MB未満の画像を提出してください。'));
 if(!move_uploaded_file($tmp,$dest))throw new RuntimeException('Could not save photo');
 return [$mime,(int)filesize($dest)];
}
function med_upload_documents(PDO $db,int $caseId,int $userId,array $incoming):void {
 if(!med_uploads_enabled())throw new RuntimeException(med_t('Chức năng tải file và ảnh đang tắt.','ファイル・画像のアップロードは停止中です。'));
 $files=med_uploads($incoming);
 if(!$files||count($files)>12)throw new RuntimeException(med_t('Hãy chọn 1–12 tệp đính kèm.','添付ファイルを1～12件選択してください。'));
 $s=$db->prepare('SELECT COUNT(*) FROM mg_medical_files WHERE case_id=?');$s->execute([$caseId]);
 if((int)$s->fetchColumn()+count($files)>20)throw new RuntimeException(med_t('Tối đa 20 tệp cho một hồ sơ.','1件の申請につき最大20ファイルです。'));
 $finfo=new finfo(FILEINFO_MIME_TYPE);$permitted=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
 foreach($files as &$f){
  if((int)$f['error']!==UPLOAD_ERR_OK||!is_uploaded_file((string)$f['tmp_name'])||$f['size']<=0||$f['size']>12*1024*1024)throw new RuntimeException(med_t('Tệp không hợp lệ hoặc quá lớn để xử lý.','ファイルのサイズ・形式を確認してください。'));
  $mime=$finfo->file((string)$f['tmp_name']);$ext=$permitted[$mime]??null;
  if(!$ext)throw new RuntimeException(med_t('Chỉ hỗ trợ PDF, JPG, PNG.','PDF・JPG・PNGのみ対応しています。'));
  $f['mime']=$mime;
 }
 unset($f);
 $root=med_storage_root();$written=[];
 $ename=med_receipt_employee_name($db,$caseId);$stamp=date('Y-m-d H-i-s');
 try{
  $db->beginTransaction();
  $lock=$db->prepare('SELECT id FROM mg_medical_cases WHERE id=? AND deleted_at IS NULL FOR UPDATE');$lock->execute([$caseId]);if(!$lock->fetchColumn())throw new RuntimeException('Case unavailable');
  $s->execute([$caseId]);if((int)$s->fetchColumn()+count($files)>20)throw new RuntimeException('Maximum 20 files');
  $ins=$db->prepare('INSERT INTO mg_medical_files(case_id,uploaded_by,storage_name,original_name,mime_type,file_size) VALUES(?,?,?,?,?,?)');
  foreach($files as $index=>$f){
   $key=bin2hex(random_bytes(24)).'.'.($f['mime']==='application/pdf'?'pdf':'jpg');$dest=$root.'/'.$key;
   // If GD is disabled, an already-small PNG must retain its real extension.
   if($f['mime']==='image/png'&&!function_exists('imagecreatefrompng')){$key=bin2hex(random_bytes(24)).'.png';$dest=$root.'/'.$key;}
   $written[]=$dest;
   [$storedMime,$bytes]=med_save_private_upload((string)$f['tmp_name'],$f['mime'],$dest);
   if($storedMime==='image/png'&&!str_ends_with($key,'.png'))throw new RuntimeException('Image extension mismatch');
   if($storedMime==='image/jpeg'&&!str_ends_with($key,'.jpg'))throw new RuntimeException('Image extension mismatch');
   chmod($dest,0600);
   $original=med_receipt_filename($ename,$stamp,(int)$index+1,$storedMime);
   $ins->execute([$caseId,$userId,$key,$original,$storedMime,$bytes]);
  }
  med_log($db,$caseId,$userId,'file_uploaded',(string)count($files));$db->commit();
 }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();foreach($written as $f)@unlink($f);throw $ex;}
}
/** Display name is metadata only; files on disk keep random unguessable names. */
function med_receipt_employee_name(PDO $db,int $caseId):string {
 $s=$db->prepare('SELECT e.full_name FROM mg_medical_cases c JOIN mg_employees e ON e.id=c.employee_id WHERE c.id=? AND c.deleted_at IS NULL');
 $s->execute([$caseId]);$name=trim((string)$s->fetchColumn());
 if($name==='')throw new RuntimeException('Medical case or employee missing');
 return $name;
}
function med_receipt_filename(string $name,string $stamp,int $sequence,string $mime):string {
 $name=trim(preg_replace('~[\\\\/\x00-\x1F<>:"|?*]+~u',' ', $name)??'');
 $name=trim(preg_replace('/\s+/u',' ',$name)??$name);
 if($name==='')$name='Nguoi lao dong';
 $name=mb_substr_exists($name,70);
 $ext=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$mime]??'bin';
 return 'Hóa đơn - '.$name.', '.$stamp.' - '.str_pad((string)$sequence,2,'0',STR_PAD_LEFT).'.'.$ext;
}
function med_event_label(string $key):string {
 $names=[
  'created'=>['Tạo hồ sơ','申請作成'],'edited'=>['Sửa thông tin bệnh','申請情報更新'],
  'timeline_saved'=>['Lưu danh sách chi phí','費用明細一括保存'],
  'expense_created'=>['Thêm khoản chi phí','費用明細追加'],
  'expense_updated'=>['Sửa khoản chi phí','費用明細更新'],
  'expense_received'=>['Người lao động xác nhận đã nhận tiền','労働者が受領を確認'],
  'file_uploaded'=>['Tải hóa đơn lên','領収書アップロード'],
  'file_replaced'=>['Thay thế hóa đơn','領収書差し替え'],
  'file_deleted'=>['Xóa hóa đơn','領収書削除'],
  'resubmitted'=>['Gửi lại hồ sơ','再提出'],
  'status_changed'=>['Đổi trạng thái hồ sơ','申請状況変更'],
  'deleted'=>['Xóa hồ sơ','申請削除']
 ];
 return isset($names[$key])?med_t($names[$key][0],$names[$key][1]):$key;
}
/** Staff may always edit an attachment; users only while case is new or returned. */
function med_manage_document(PDO $db,int $caseId,int $actor,int $fileId,string $action,array $incoming):void {
 if($fileId<1)throw new RuntimeException(med_t('Không tìm thấy hóa đơn.','領収書が見つかりません。'));
 $s=$db->prepare('SELECT * FROM mg_medical_files WHERE id=? AND case_id=? LIMIT 1');
 $s->execute([$fileId,$caseId]);$old=$s->fetch(PDO::FETCH_ASSOC);
 if(!$old)throw new RuntimeException(med_t('Không tìm thấy hóa đơn.','領収書が見つかりません。'));
 $root=med_storage_root();$oldPath=$root.'/'.$old['storage_name'];
 if(!preg_match('/^[a-f0-9]{48}\.(?:pdf|jpg|png)$/D',(string)$old['storage_name']))throw new RuntimeException('Invalid stored file');
 if($action==='file_delete'){
  $db->beginTransaction();
  try{
   $lock=$db->prepare('SELECT id FROM mg_medical_cases WHERE id=? AND deleted_at IS NULL FOR UPDATE');$lock->execute([$caseId]);if(!$lock->fetchColumn())throw new RuntimeException('Case unavailable');
   $s=$db->prepare('DELETE FROM mg_medical_files WHERE id=? AND case_id=?');$s->execute([$fileId,$caseId]);
   if($s->rowCount()!==1)throw new RuntimeException('File unavailable');
   med_log($db,$caseId,$actor,'file_deleted',(string)$fileId);$db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  @unlink($oldPath);return;
 }
 if($action!=='file_replace')throw new RuntimeException('Invalid file action');
 $files=med_uploads($incoming);
 if(count($files)!==1)throw new RuntimeException(med_t('Hãy chọn một file thay thế.','差し替えるファイルを1件選んでください。'));
 $f=$files[0];
 if((int)$f['error']!==UPLOAD_ERR_OK||!is_uploaded_file((string)$f['tmp_name'])||$f['size']<=0||$f['size']>12*1024*1024)throw new RuntimeException(med_t('Tệp tải lên không hợp lệ.','アップロードファイルが無効です。'));
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
 if(!in_array($mime,['application/pdf','image/jpeg','image/png'],true))throw new RuntimeException(med_t('Chỉ hỗ trợ PDF, JPG hoặc PNG.','PDF・JPG・PNGのみ対応しています。'));
 $extension=$mime==='application/pdf'?'pdf':($mime==='image/png'&&!function_exists('imagecreatefrompng')?'png':'jpg');
 $key=bin2hex(random_bytes(24)).'.'.$extension;$dest=$root.'/'.$key;
 try{
  [$storedMime,$bytes]=med_save_private_upload((string)$f['tmp_name'],$mime,$dest);
  if(pathinfo($key,PATHINFO_EXTENSION)!==(['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$storedMime]??''))throw new RuntimeException('Image extension mismatch');
  chmod($dest,0600);
  $display=med_receipt_filename(med_receipt_employee_name($db,$caseId),date('Y-m-d H-i-s'),$fileId,$storedMime);
  $db->beginTransaction();
  try{
   $lock=$db->prepare('SELECT id FROM mg_medical_cases WHERE id=? AND deleted_at IS NULL FOR UPDATE');$lock->execute([$caseId]);if(!$lock->fetchColumn())throw new RuntimeException('Case unavailable');
   $q=$db->prepare('UPDATE mg_medical_files SET uploaded_by=?,storage_name=?,original_name=?,mime_type=?,file_size=?,created_at=NOW() WHERE id=? AND case_id=?');
   $q->execute([$actor,$key,$display,$storedMime,$bytes,$fileId,$caseId]);
   if($q->rowCount()!==1)throw new RuntimeException('File unavailable');
   med_log($db,$caseId,$actor,'file_replaced',(string)$fileId);$db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }catch(Throwable $e){@unlink($dest);throw $e;}
 @unlink($oldPath);
}
function mb_substr_exists(string $value,int $limit):string {return function_exists('mb_substr')?mb_substr($value,0,$limit,'UTF-8'):substr($value,0,$limit);}
function med_status_class(string $state):string {return match($state){'new'=>'med-blue','accepted'=>'med-cyan','insurance'=>'med-orange','paid'=>'med-green','transferred'=>'med-cyan','received'=>'med-green','completed'=>'med-green','incorrect'=>'med-red',default=>'med-neutral'};}
function med_fmt_money($value):string{return $value===null?'—':number_format((int)$value).' ¥';}
function med_admin_url(int $id=0):string{return module_url('admin','medical',$id?['id'=>$id]:[]);}
function med_user_url(int $id=0):string{return module_url('public','medical',$id?['id'=>$id]:[]);}
