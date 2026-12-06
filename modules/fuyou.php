<?php
/** AnMirai v0.9.42 – private self-service for employees' dependent records. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/fuyou_common.php';
$who=must_login();
menu_require_role('public');
if(!in_array((string)$who['role'],['user','member'],true)){http_response_code(403);exit(e(t('access_denied')));}
$pdo=db();$employeeId=(int)($who['employee_id']??0);
$year=max(2020,min(2100,(int)($_POST['year']??$_GET['year']??date('Y'))));
$notice='';$error='';
function fy_public_profile(PDO $pdo,int $employeeId):?array {
 $s=$pdo->prepare('SELECT * FROM mg_fuyou_profiles WHERE employee_id=? LIMIT 1');$s->execute([$employeeId]);$row=$s->fetch(PDO::FETCH_ASSOC);return $row?:null;
}
function fy_public_redirect(int $year):never {go_module('public','fuyou',['year'=>$year,'saved'=>1]);}
function fy_public_dependent(PDO $pdo,int $profileId,int $depId):array {
 $s=$pdo->prepare('SELECT * FROM mg_fuyou_dependents WHERE id=? AND profile_id=? LIMIT 1');$s->execute([$depId,$profileId]);$row=$s->fetch(PDO::FETCH_ASSOC);
 if(!$row)throw new RuntimeException(fy_label('Người phụng dưỡng không tồn tại trong hồ sơ của bạn.','ご自身の扶養者情報が見つかりません。'));
 return $row;
}
function fy_public_age(?string $dob,int $year):?int {
 if(!$dob||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$dob,$m))return null;
 return checkdate((int)$m[2],(int)$m[3],(int)$m[1])&&$year>=(int)$m[1]?$year-(int)$m[1]:null;
}
$employee=null;$profile=null;$needsLink=false;
if($employeeId>0){
 $s=$pdo->prepare('SELECT e.id,e.full_name,c.name AS company_name,u.email FROM mg_employees e JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_users u ON u.id=? WHERE e.id=? LIMIT 1');
 $s->execute([(int)$who['id'],$employeeId]);$employee=$s->fetch(PDO::FETCH_ASSOC)?:null;
 if($employee){
  $profile=fy_public_profile($pdo,$employeeId);
  if(!$profile){
   $s=$pdo->prepare('SELECT COUNT(*) FROM mg_fuyou_profiles WHERE employee_id IS NULL AND trainee_name=?');
   $s->execute([$employee['full_name']]);$needsLink=(int)$s->fetchColumn()>0;
  }
 }
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  if(!$employee)throw new RuntimeException(fy_label('Tài khoản chưa liên kết với hồ sơ người lao động.','労働者情報に連携されていないアカウントです。'));
  $action=(string)($_POST['action']??'');
  if($action==='init_profile'){
   if($needsLink)throw new RuntimeException(fy_label('Đã có hồ sơ trùng tên cần Admin liên kết trước khi sử dụng.','既存の同名データがあります。管理者による本人連携が必要です。'));
   $s=$pdo->prepare('INSERT INTO mg_fuyou_profiles(employee_id,trainee_name,email,company_label) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE employee_id=employee_id');
   $s->execute([$employeeId,$employee['full_name'],$employee['email']??null,$employee['company_name']??'']);
   fy_public_redirect($year);
  }
  if(!$profile)throw new RuntimeException(fy_label('Hãy khởi tạo hồ sơ trước.','先に扶養家族登録を開始してください。'));
  $pid=(int)$profile['id'];
  if($action==='save_spouse'){
   $has=isset($_POST['has_spouse'])?1:0;
   $name=trim((string)($_POST['spouse_name']??''));$dob=trim((string)($_POST['spouse_dob']??''));
   if(char_len($name)>150||($dob!==''&&!fy_date($dob)))throw new RuntimeException(fy_label('Thông tin vợ/chồng chưa hợp lệ.','配偶者情報を確認してください。'));
   $pdo->prepare('UPDATE mg_fuyou_profiles SET has_spouse=?,spouse_name=?,spouse_dob=? WHERE id=? AND employee_id=?')->execute([$has,$has?$name:null,$has?fy_date($dob):null,$pid,$employeeId]);
  }elseif($action==='save_dependent'){
   $depId=max(0,(int)($_POST['dependent_id']??0));
   $name=trim((string)($_POST['full_name']??''));$dob=trim((string)($_POST['birth_date']??''));
   $relation=fy_relation_from_post((string)($_POST['relationship_choice']??''),(string)($_POST['relationship_other']??''));
   if($name===''||char_len($name)>150||$relation===null||$dob===''||!fy_date($dob))throw new RuntimeException(fy_label('Vui lòng nhập đầy đủ tên, quan hệ và ngày sinh hợp lệ.','氏名・続柄・生年月日を正しく入力してください。'));
   if($depId){
    $current=fy_public_dependent($pdo,$pid,$depId);
    if($current['certificate_status']!=='-')throw new RuntimeException(fy_label('Hồ sơ đã được xác nhận, vui lòng liên hệ ESCO để sửa.','確認済みの扶養者はESCOに変更を依頼してください。'));
    $pdo->prepare('UPDATE mg_fuyou_dependents SET full_name=?,relationship=?,birth_date=? WHERE id=? AND profile_id=?')->execute([$name,$relation,$dob,$depId,$pid]);
   }else{
    $pdo->beginTransaction();
    $lock=$pdo->prepare('SELECT id FROM mg_fuyou_profiles WHERE id=? AND employee_id=? FOR UPDATE');$lock->execute([$pid,$employeeId]);if(!$lock->fetchColumn())throw new RuntimeException('Profile not found');
    $s=$pdo->prepare('SELECT slot FROM mg_fuyou_dependents WHERE profile_id=?');$s->execute([$pid]);$slots=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    $slot=0;for($i=1;$i<=10;$i++){if(!in_array($i,$slots,true)){$slot=$i;break;}}
    if(!$slot)throw new RuntimeException(fy_label('Đã đủ 10 người phụng dưỡng.','扶養者は最大10名までです。'));
    $pdo->prepare('INSERT INTO mg_fuyou_dependents(profile_id,slot,full_name,relationship,birth_date) VALUES(?,?,?,?,?)')->execute([$pid,$slot,$name,$relation,$dob]);
    $pdo->commit();
   }
  }elseif($action==='delete_dependent'){
   $depId=max(0,(int)($_POST['dependent_id']??0));$dep=fy_public_dependent($pdo,$pid,$depId);
   $s=$pdo->prepare('SELECT COUNT(*) FROM mg_fuyou_year_entries WHERE dependent_id=?');$s->execute([$depId]);$hasYears=(int)$s->fetchColumn()>0;
   $s=$pdo->prepare('SELECT COUNT(*) FROM mg_fuyou_documents WHERE dependent_id=?');$s->execute([$depId]);$hasFiles=(int)$s->fetchColumn()>0;
   if($dep['certificate_status']!=='-'||$hasYears||$hasFiles)throw new RuntimeException(fy_label('Hồ sơ đã có lịch sử hoặc chứng từ, vui lòng nhờ ESCO xóa.','年度履歴または書類があるため、削除はESCOにご相談ください。'));
   $pdo->prepare('DELETE FROM mg_fuyou_dependents WHERE id=? AND profile_id=?')->execute([$depId,$pid]);
  }elseif($action==='save_year'){
   $s=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE profile_id=?');$s->execute([$pid]);$ids=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
   $selected=is_array($_POST['selected']??null)?$_POST['selected']:[];
   $statusStmt=$pdo->prepare('SELECT remittance_status FROM mg_fuyou_year_entries WHERE dependent_id=? AND tax_year=?');
   $pdo->beginTransaction();
   foreach($ids as $dep){$statusStmt->execute([$dep,$year]);$st=(string)($statusStmt->fetchColumn()?:'-');$on=isset($selected[$dep])?1:0;
    if($st!=='-'&&!$on)throw new RuntimeException(fy_label('Không thể bỏ chọn người đã được ESCO xác nhận chuyển tiền.','送金審査済みの扶養者の選択を解除できません。'));
    $pdo->prepare('INSERT INTO mg_fuyou_year_entries(dependent_id,tax_year,is_selected,remittance_status) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE is_selected=VALUES(is_selected)')->execute([$dep,$year,$on,$st]);
   }
   $pdo->commit();
  }elseif($action==='upload_pdf'){
   $kind=(string)($_POST['doc_type']??'');$depId=max(0,(int)($_POST['dependent_id']??0));
   if(!in_array($kind,['relation','remittance'],true))throw new RuntimeException('Invalid document type');
   if($depId>0)fy_public_dependent($pdo,$pid,$depId);
   $files=fy_upload_list($_FILES['pdfs']??[]);
   if(!$files||count($files)>15)throw new RuntimeException(fy_label('Vui lòng chọn từ 1 đến 15 file PDF.','PDFを1～15件選択してください。'));
   $stored=[];
   try{
    // Check quota before accepting the upload; recheck under lock before committing.
    if(fy_docs_count_for_year($pdo,$pid,$year)+count($files)>15)throw new RuntimeException(fy_label('Tối đa 15 PDF mỗi năm.','年度ごとにPDFは最大15件です。'));
    foreach($files as $file)$stored[]=fy_store_pdf($file);
    $pdo->beginTransaction();
    $lock=$pdo->prepare('SELECT id FROM mg_fuyou_profiles WHERE id=? AND employee_id=? FOR UPDATE');$lock->execute([$pid,$employeeId]);if(!$lock->fetchColumn())throw new RuntimeException('Profile not found');
    if(fy_docs_count_for_year($pdo,$pid,$year)+count($stored)>15)throw new RuntimeException(fy_label('Đã vượt quá 15 PDF trong năm.','年度のPDF上限を超えています。'));
    $ins=$pdo->prepare('INSERT INTO mg_fuyou_documents(profile_id,dependent_id,tax_year,doc_type,storage_key,original_filename,file_bytes,uploaded_by) VALUES(?,?,?,?,?,?,?,?)');
    foreach($stored as [$key,$filename,$bytes])$ins->execute([$pid,$depId?:null,$year,$kind,$key,$filename,$bytes,(int)$who['id']]);
    $pdo->commit();
   }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();foreach($stored as $one)@unlink(fy_storage_root().'/'.$one[0]);throw $ex;}
  }else throw new RuntimeException(fy_label('Thao tác không hợp lệ.','無効な操作です。'));
  fy_public_redirect($year);
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();error_log('fuyou public: '.$ex->getMessage());$error=$ex->getMessage();}
}
if($profile){$deps=fy_year_rows($pdo,(int)$profile['id'],$year);$docs=fy_docs_for($pdo,(int)$profile['id']);$docCount=fy_docs_count_for_year($pdo,(int)$profile['id'],$year);}else{$deps=[];$docs=[];$docCount=0;}
v094_site_head(t('fuyou_user_title'));v0922_site_nav();
?>
<link rel="stylesheet" href="<?=e(url('assets/fuyou.css'))?>?v=0942">
<main class="wrap fy-page fy-public-page">
<header class="fy-public-title"><h1><?=e(fy_label('Người phụng dưỡng','扶養家族管理'))?></h1><p class="muted"><?=e(fy_label('Đăng ký người phụng dưỡng, chọn người trong năm và gửi giấy tờ PDF. ESCO sẽ xác nhận trạng thái.','扶養親族の登録・年次申告・PDF提出ができます。確認はESCO職員が行います。'))?></p></header>
<?php if($error):?><div class="fy-alert fy-error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(isset($_GET['saved'])):?><div class="fy-alert fy-success" role="status"><?=e(fy_label('Đã lưu thành công.','保存しました。'))?></div><?php endif;?>
<?php if(!$employee):?>
<section class="fy-card fy-panel"><p><?=e(fy_label('Tài khoản chưa liên kết với hồ sơ người lao động. Vui lòng liên hệ ESCO để được kết nối trước khi đăng ký người phụng dưỡng.','労働者情報とアカウントが連携されていません。ESCOに連絡してください。'))?></p></section>
<?php elseif(!$profile):?>
<section class="fy-card fy-panel"><h2><?=e($employee['full_name'])?></h2><p><?=e($employee['company_name'])?></p>
<?php if($needsLink):?><div class="fy-alert fy-error"><?=e(fy_label('Có hồ sơ cũ cùng tên. Để tránh tạo trùng hoặc xem nhầm thông tin, hãy nhờ Admin liên kết hồ sơ tại 扶養家族管理.','同名の既存データがあります。重複登録を避けるため、管理者に本人情報の紐付けを依頼してください。'))?></div>
<?php else:?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="init_profile"><input type="hidden" name="year" value="<?=$year?>"><button type="submit" class="button-main"><?=e(fy_label('Bắt đầu đăng ký','登録を開始'))?></button></form><?php endif;?></section>
<?php else:?>
<section class="fy-card fy-panel"><h2><?=e(fy_label('Thông tin người lao động','労働者情報'))?></h2><div class="fy-info-grid"><div class="fy-info"><span><?=e(fy_label('Họ và tên','労働者氏名'))?></span><strong><?=e($profile['trainee_name'])?></strong></div><div class="fy-info"><span><?=e(fy_label('Công ty','会社名'))?></span><strong><?=e($profile['company_label']?:'—')?></strong></div><div class="fy-info"><span><?=e(fy_label('Email','メールアドレス'))?></span><strong><?=e($profile['email']?:'—')?></strong></div></div></section>
<section class="fy-card fy-panel"><div class="fy-heading"><h2><?=e(fy_label('Thông tin vợ/chồng','配偶者情報'))?></h2></div>
<form method="post" class="fy-grid"><?=csrf_field()?><input type="hidden" name="action" value="save_spouse"><input type="hidden" name="year" value="<?=$year?>"><label class="fy-check"><input name="has_spouse" type="checkbox" value="1" <?=$profile['has_spouse']?'checked':''?>> <?=e(fy_label('Có vợ/chồng','配偶者あり'))?></label><label><?=e(fy_label('Họ tên vợ/chồng','配偶者氏名'))?><input name="spouse_name" maxlength="150" value="<?=e($profile['spouse_name'])?>"></label><label><?=e(fy_label('Ngày sinh','配偶者生年月日'))?><input name="spouse_dob" type="date" value="<?=e($profile['spouse_dob'])?>"></label><div class="fy-full"><button type="submit" class="button-main"><?=e(fy_label('Lưu thông tin','保存'))?></button></div></form></section>
<section class="fy-card fy-panel"><h2><?=e(fy_label('Danh sách người phụng dưỡng','扶養者一覧'))?> (<?=count($deps)?>/10)</h2>
<div class="fy-dependent-cards">
<?php foreach($deps as $dep):?>
<div class="fy-dependent-card"><div class="fy-heading"><div><strong><?=e($dep['full_name']?:'—')?></strong><small><?=e(fy_relation_display($dep['relationship']))?> · <?=e($dep['birth_date']?:'—')?></small></div><span class="fy-pill <?=e(fy_status_class((string)$dep['certificate_status']))?>"><?=e(fy_label('Giấy tờ','証明書'))?> <?=e(fy_status_label((string)$dep['certificate_status']))?></span></div>
<?php if($dep['certificate_status']==='-'):?><details class="fy-member-edit"><summary>✎ <?=e(fy_label('Sửa','編集'))?></summary><form method="post" class="fy-mini"><?=csrf_field()?><input type="hidden" name="action" value="save_dependent"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><input type="hidden" name="year" value="<?=$year?>"><label><?=e(fy_label('Họ tên','氏名'))?><input name="full_name" required maxlength="150" value="<?=e($dep['full_name'])?>"></label><?=fy_relation_form_field($dep['relationship'])?><label><?=e(fy_label('Ngày sinh','生年月日'))?><input type="date" name="birth_date" required value="<?=e($dep['birth_date'])?>"></label><button type="submit" class="button-main"><?=e(fy_label('Lưu','保存'))?></button></form>
<form method="post" class="fy-member-delete" onsubmit="return confirm(<?=e(json_encode(fy_label('Xóa người đã đăng ký sai?','この登録を削除しますか？'),JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete_dependent"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><input type="hidden" name="year" value="<?=$year?>"><button type="submit" class="button-plain fy-delete-btn"><?=e(fy_label('Xóa (nếu chưa có lịch sử/giấy tờ)','削除（履歴・書類なしの場合）'))?></button></form></details>
<?php else:?><small class="muted"><?=e(fy_label('Đã có xác nhận, cần liên hệ ESCO nếu muốn thay đổi.','確認済みの情報変更はESCOにご連絡ください。'))?></small><?php endif;?></div>
<?php endforeach;?></div>
<?php if(count($deps)<10):?><details class="fy-add"><summary>＋ <?=e(fy_label('Thêm người phụng dưỡng','扶養者を追加'))?></summary><form method="post" class="fy-grid fy-pad"><?=csrf_field()?><input type="hidden" name="action" value="save_dependent"><input type="hidden" name="year" value="<?=$year?>"><label><?=e(fy_label('Họ tên','扶養者氏名'))?><input name="full_name" maxlength="150" required></label><?=fy_relation_form_field(null)?><label><?=e(fy_label('Ngày sinh','生年月日'))?><input type="date" name="birth_date" required></label><div class="fy-full"><button type="submit" class="button-main"><?=e(fy_label('Thêm','追加'))?></button></div></form></details><?php endif;?></section>
<section class="fy-card fy-panel"><div class="fy-heading"><div><h2><?=e(fy_label('Chọn người phụng dưỡng hằng năm','年度別扶養者申告'))?></h2><p class="muted"><?=e(fy_label('Chọn những người được đăng ký phụng dưỡng trong năm. Chỉ ESCO có thể xác nhận ○ / ×.','当年度の申告対象者を選択してください。○ / × の確認はESCOが行います。'))?></p></div><form method="get" class="fy-year"><label><?=e(fy_label('Năm','年度'))?><input name="year" type="number" min="2020" max="2100" value="<?=$year?>"></label><button class="button-plain" type="submit"><?=e(fy_label('Xem','表示'))?></button></form></div>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save_year"><input type="hidden" name="year" value="<?=$year?>"><div class="table-scroll"><table class="hrm-table fy-table"><thead><tr><th><?=e(fy_label('Chọn','選択'))?></th><th><?=e(fy_label('Họ tên / tuổi','氏名・年齢'))?></th><th><?=e(fy_label('Giấy chứng nhận','証明書'))?></th><th><?=e(fy_label('Chuyển tiền','送金'))?></th></tr></thead><tbody>
<?php foreach($deps as $dep):?><?php $age=fy_public_age($dep['birth_date'],$year);?><tr><td><input type="checkbox" name="selected[<?=$dep['id']?>]" value="1" <?=$dep['is_selected']?'checked':''?> <?=$dep['remittance_status']!=='-'?'disabled':''?>></td><td><strong><?=e($dep['full_name']?:'—')?></strong><small class="fy-muted"><?=e($age===null?'—':(string)$age.' '.fy_label('tuổi','歳'))?></small><?php if($age!==null&&$age>=30&&$age<=69):?><span class="fy-remit-requirement fy-remit-38"><?=e(fy_label('Thông thường cần ≥ 380.000 ¥/năm','原則、年38万円以上'))?></span><?php endif;?></td><td><span class="fy-pill <?=e(fy_status_class((string)$dep['certificate_status']))?>"><?=e(fy_status_label((string)$dep['certificate_status']))?></span></td><td><span class="fy-pill <?=e(fy_status_class((string)$dep['remittance_status']))?>"><?=e(fy_status_label((string)$dep['remittance_status']))?></span><?php if($dep['remittance_status']!=='-'):?><input type="hidden" name="selected[<?=$dep['id']?>]" value="1"><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><div class="fy-footer"><button class="button-main" type="submit"><?=e(fy_label('Lưu danh sách năm','年度の申告を保存'))?></button></div></form></section>
<section class="fy-card fy-panel"><h2><?=e(fy_label('Nộp giấy chứng nhận PDF','証明書PDFの提出'))?></h2><p class="muted"><?=e(fy_label('Giấy quan hệ có thể dùng lại. Giấy chuyển tiền cần nộp theo từng năm. Tối đa 15 file trong một năm; mỗi PDF tối đa 5MB.','親族関係書類は共通利用、送金書類は毎年提出してください。年度15件・1ファイル5MBまで。'))?></p>
<form method="post" enctype="multipart/form-data" class="fy-grid fy-upload"><?=csrf_field()?><input type="hidden" name="action" value="upload_pdf"><input type="hidden" name="year" value="<?=$year?>"><label><?=e(fy_label('Loại giấy tờ','書類種類'))?><select name="doc_type"><option value="relation"><?=e(fy_label('Giấy chứng minh quan hệ','親族関係証明書'))?></option><option value="remittance"><?=e(fy_label('Giấy chuyển tiền','送金証明書'))?> (<?=$year?>)</option></select></label><label><?=e(fy_label('Người phụng dưỡng','対象扶養者'))?><select name="dependent_id"><option value="0"><?=e(fy_label('Chung cho người lao động','本人共通'))?></option><?php foreach($deps as $dep):?><option value="<?=$dep['id']?>"><?=e($dep['full_name']?:'#'.$dep['slot'])?></option><?php endforeach;?></select></label><label><?=e(fy_label('Chọn nhiều PDF','PDFを複数選択'))?><input type="file" name="pdfs[]" accept="application/pdf,.pdf" multiple required></label><div class="fy-full fy-upload-meta"><?=e(fy_label('Đã tải trong năm','当年度登録数'))?>: <strong><?=$docCount?> / 15</strong></div><div class="fy-full"><button class="button-main" type="submit"><?=e(fy_label('Tải PDF lên','PDFを提出'))?></button></div></form>
<div class="table-scroll"><table class="hrm-table fy-table"><thead><tr><th><?=e(fy_label('Tên PDF','ファイル名'))?></th><th><?=e(fy_label('Loại','種類'))?></th><th><?=e(fy_label('Năm','年度'))?></th><th></th></tr></thead><tbody><?php foreach($docs as $doc):?><tr><td><?=e($doc['original_filename'])?></td><td><?=e($doc['doc_type']==='relation'?fy_label('Quan hệ','親族関係'):fy_label('Chuyển tiền','送金'))?></td><td><?=e($doc['tax_year']?:'—')?></td><td><a href="<?=e(url('modules/fuyou_file.php').'?id='.(int)$doc['id'])?>" target="_blank" rel="noopener" class="button-plain fy-smallbtn">PDF</a></td></tr><?php endforeach;?><?php if(!$docs):?><tr><td colspan="4"><?=e(fy_label('Chưa có PDF','PDF未登録'))?></td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?></main>
<script defer src="<?=e(url('assets/fuyou_relation.js'))?>?v=0938"></script>
<?php site_end(); ?>

