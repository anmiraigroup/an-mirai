<?php
/** Admin module: 扶養家族管理, release 0.9.36. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/fuyou_common.php';
require_once __DIR__.'/../lib/fuyou_details.php';
/** Age for the selected tax year, as of December 31 (not today's age). */
function fy_age_as_of_tax_year($birthDate, int $taxYear): ?int {
 if (!is_string($birthDate) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birthDate, $m)) return null;
 $by=(int)$m[1];$bm=(int)$m[2];$bd=(int)$m[3];
 if ($by<1900 || $by>$taxYear || !checkdate($bm,$bd,$by)) return null;
 return $taxYear-$by; // Every birthday falls on or before December 31.
}
$year=max(2020,min(2100,(int)($_GET['year']??date('Y'))));
$id=max(0,(int)($_GET['id']??0));$notice='';$error='';
try{$pdo->query('SELECT id FROM mg_fuyou_profiles LIMIT 1');}
catch(Throwable $ex){http_response_code(503);exit('扶養家族管理: database migration is required. Please install update v0.9.36.');}
fy_details_ready($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $action=(string)($_POST['action']??'');$id=max(0,(int)($_POST['profile_id']??0));
 try{
  if($action==='save_profile'){
   $name=trim((string)($_POST['trainee_name']??''));$email=trim((string)($_POST['email']??''));
   $spouse=trim((string)($_POST['spouse_name']??''));$spouseFlag=isset($_POST['has_spouse'])?1:0;
   $spouseDate=trim((string)($_POST['spouse_dob']??''));$company=trim((string)($_POST['company_label']??''));
   $employee=(int)($_POST['employee_id']??0);$employee=$employee>0?$employee:null;
   if($name===''||char_len($name)>150||char_len($company)>190||char_len($email)>190||char_len($spouse)>150||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)))throw new RuntimeException('Tên hoặc email chưa hợp lệ. Kiểm tra lại email nguồn nếu có lỗi.');
   if($spouseDate!==''&&!fy_date($spouseDate))throw new RuntimeException('Ngày sinh vợ/chồng không hợp lệ');
   if($employee!==null){$s=$pdo->prepare('SELECT id FROM mg_employees WHERE id=?');$s->execute([$employee]);if(!$s->fetchColumn())throw new RuntimeException('Member liên kết không tồn tại');}
   if($id>0){fy_require_profile($pdo,$id);$pdo->prepare('UPDATE mg_fuyou_profiles SET trainee_name=?,email=?,has_spouse=?,spouse_name=?,spouse_dob=?,company_label=?,employee_id=? WHERE id=?')->execute([$name,$email,$spouseFlag,$spouse?:null,fy_date($spouseDate),$company,$employee,$id]);}
   else{$pdo->prepare('INSERT INTO mg_fuyou_profiles(trainee_name,email,has_spouse,spouse_name,spouse_dob,company_label,employee_id) VALUES(?,?,?,?,?,?,?)')->execute([$name,$email,$spouseFlag,$spouse?:null,fy_date($spouseDate),$company,$employee]);$id=(int)$pdo->lastInsertId();}
  }elseif($action==='save_dependent'){
   $profile=fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);
   $relationshipNote=trim((string)($_POST['relationship_note']??''));if(char_len($relationshipNote)>20000)throw new RuntimeException(fy_label('Ghi chú tối đa 20.000 ký tự','メモは20,000文字以内です'));$pdo->beginTransaction();
   $name=trim((string)($_POST['full_name']??''));$relation=fy_relation_from_post((string)($_POST['relationship_choice']??''),(string)($_POST['relationship_other']??''));$birthday=trim((string)($_POST['birth_date']??''));
   if(char_len($name)>150||char_len((string)$relation)>190||($birthday!==''&&!fy_date($birthday))||($name===''&&$relation===''&&$birthday===''))throw new RuntimeException('Thông tin người phụng dưỡng chưa hợp lệ');
   if($dep>0){$s=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE id=? AND profile_id=?');$s->execute([$dep,$id]);if(!$s->fetchColumn())throw new RuntimeException('Không tìm thấy người phụng dưỡng');
    $pdo->prepare('UPDATE mg_fuyou_dependents SET full_name=?,relationship=?,birth_date=? WHERE id=?')->execute([$name?:null,$relation?:null,fy_date($birthday),$dep]);
   }else{
    $existing=$pdo->prepare('SELECT slot FROM mg_fuyou_dependents WHERE profile_id=?');$existing->execute([$id]);$slots=array_map('intval',$existing->fetchAll(PDO::FETCH_COLUMN));
    $slot=0;for($n=1;$n<=10;$n++)if(!in_array($n,$slots,true)){$slot=$n;break;}
    if(!$slot)throw new RuntimeException('Mỗi người lao động tối đa 10 người phụng dưỡng');
    $pdo->prepare("INSERT INTO mg_fuyou_dependents(profile_id,slot,full_name,relationship,birth_date,certificate_status) VALUES(?,?,?,?,?,'-')")->execute([$id,$slot,$name?:null,$relation?:null,fy_date($birthday)]);$dep=(int)$pdo->lastInsertId();
   }
   $pdo->prepare('INSERT INTO mg_fuyou_relationship_notes(dependent_id,note) VALUES(?,?) ON DUPLICATE KEY UPDATE note=VALUES(note)')->execute([$dep,$relationshipNote]);$pdo->commit();
  }elseif($action==='delete_dependent'){

   fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);
   $s=$pdo->prepare('SELECT id,full_name FROM mg_fuyou_dependents WHERE id=? AND profile_id=?');$s->execute([$dep,$id]);$row=$s->fetch();
   if(!$row)throw new RuntimeException(fy_label('Không tìm thấy người phụng dưỡng cần xóa','削除対象の扶養者が見つかりません'));
   $pdo->beginTransaction();
   $pdo->prepare('UPDATE mg_fuyou_documents SET dependent_id=NULL WHERE profile_id=? AND dependent_id=?')->execute([$id,$dep]);
   $pdo->prepare('DELETE FROM mg_fuyou_year_entries WHERE dependent_id=?')->execute([$dep]);
   $pdo->prepare('DELETE FROM mg_fuyou_relationship_notes WHERE dependent_id=?')->execute([$dep]);
   $pdo->prepare('DELETE FROM mg_fuyou_dependents WHERE profile_id=? AND id=?')->execute([$id,$dep]);$pdo->commit();
  }elseif($action==='cycle_cert'){
   fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);
   $s=$pdo->prepare('SELECT certificate_status FROM mg_fuyou_dependents WHERE id=? AND profile_id=?');$s->execute([$dep,$id]);$current=$s->fetchColumn();
   if($current===false)throw new RuntimeException('扶養者が見つかりません');
   $next=$current==='ok'?'ng':'ok';
   $pdo->prepare('UPDATE mg_fuyou_dependents SET certificate_status=?,certificate_reviewed_by=?,certificate_reviewed_at=? WHERE id=? AND profile_id=?')
       ->execute([$next,$next==='-'?null:(int)$admin['id'],$next==='-'?null:date('Y-m-d H:i:s'),$dep,$id]);
  }elseif($action==='cycle_remit'){
   fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);
   $s=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE id=? AND profile_id=?');$s->execute([$dep,$id]);
   if(!$s->fetchColumn())throw new RuntimeException('扶養者が見つかりません');
   $s=$pdo->prepare('SELECT remittance_status FROM mg_fuyou_year_entries WHERE dependent_id=? AND tax_year=?');$s->execute([$dep,$year]);
   $next=$s->fetchColumn()==='ok'?'ng':'ok';
   $pdo->prepare("INSERT INTO mg_fuyou_year_entries(dependent_id,tax_year,is_selected,remittance_status,reviewed_by,reviewed_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_selected=IF(VALUES(remittance_status)='-',is_selected,1),remittance_status=VALUES(remittance_status),reviewed_by=VALUES(reviewed_by),reviewed_at=VALUES(reviewed_at)")
       ->execute([$dep,$year,$next==='-'?0:1,$next,$next==='-'?null:(int)$admin['id'],$next==='-'?null:date('Y-m-d H:i:s')]);
  }elseif($action==='cert_status'){
   fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);$st=(string)($_POST['status']??'-');
   if(!in_array($st,['-','ok','ng'],true))throw new RuntimeException('Invalid status');
   $s=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE profile_id=? AND id=?');$s->execute([$id,$dep]);if(!$s->fetchColumn())throw new RuntimeException('Không tìm thấy người');
   $pdo->prepare('UPDATE mg_fuyou_dependents SET certificate_status=?,certificate_reviewed_by=?,certificate_reviewed_at=? WHERE id=?')->execute([$st,$st==='-'?null:(int)$admin['id'],$st==='-'?null:date('Y-m-d H:i:s'),$dep]);
  }elseif($action==='save_year'){
   fy_require_profile($pdo,$id);
   $idsStmt=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE profile_id=?');$idsStmt->execute([$id]);$ids=array_map('intval',$idsStmt->fetchAll(PDO::FETCH_COLUMN));
   $selected=is_array($_POST['selected']??null)?$_POST['selected']:[];
   $currentStatuses=$pdo->prepare('SELECT remittance_status FROM mg_fuyou_year_entries WHERE dependent_id=? AND tax_year=?');
   $notes=is_array($_POST['note']??null)?$_POST['note']:[];
   $pdo->beginTransaction();
   foreach($ids as $dep){
    $on=isset($selected[$dep])?1:0;$currentStatuses->execute([$dep,$year]);$st=(string)($currentStatuses->fetchColumn()?:'-');if(!in_array($st,['-','ok','ng'],true))$st='-';
    
    $note=trim((string)($notes[$dep]??''));if(char_len($note)>600)throw new RuntimeException('Ghi chú tối đa 600 ký tự');
    $pdo->prepare('INSERT INTO mg_fuyou_year_entries(dependent_id,tax_year,is_selected,remittance_status,review_note,reviewed_by,reviewed_at) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_selected=VALUES(is_selected),remittance_status=VALUES(remittance_status),reviewed_by=VALUES(reviewed_by),reviewed_at=VALUES(reviewed_at)')->execute([$dep,$year,$on,$st,$note,(int)$admin['id'],date('Y-m-d H:i:s')]);
   }
   $pdo->commit();
  }elseif($action==='upload_pdf'){
   fy_require_profile($pdo,$id);
   $kind='relation';$depId=0;
   $files=fy_upload_list($_FILES['pdfs']??[]);
   if(!$files)throw new RuntimeException(fy_label('Vui lòng chọn ít nhất một file PDF (kiểm tra giới hạn upload của hosting).','PDFを1件以上選択してください（サーバーのアップロード制限もご確認ください）。'));
   if(count($files)>15)throw new RuntimeException(fy_label('Tối đa 15 PDF mỗi lần.','一度にアップロードできるPDFは15件までです。'));
   $stored=[];
   try{
    foreach($files as $file){if((int)($file['size']??0)>5*1024*1024)throw new RuntimeException(fy_label('Tệp vượt quá 5 MB: ','5MBを超えています：').(string)($file['name']??''));$stored[]=fy_store_pdf($file);}
    $pdo->beginTransaction();
    $lock=$pdo->prepare('SELECT id FROM mg_fuyou_profiles WHERE id=? FOR UPDATE');$lock->execute([$id]);
    $count=fy_docs_count_for_year($pdo,$id,$year);
    $ins=$pdo->prepare('INSERT INTO mg_fuyou_documents(profile_id,dependent_id,tax_year,doc_type,storage_key,original_filename,file_bytes,uploaded_by) VALUES(?,?,?,?,?,?,?,?)');
    foreach($stored as [$key,$filename,$bytes]){
     $ins->execute([$id,null,$year,$kind,$key,$filename,$bytes,(int)$admin['id']]);
     $pdo->prepare('INSERT INTO mg_fuyou_document_metadata(document_id,uploaded_at) VALUES(?,NOW())')->execute([(int)$pdo->lastInsertId()]);
    }
    $pdo->commit();
   }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();foreach($stored as $one)@unlink(fy_storage_root().'/'.$one[0]);throw $ex;}
  }elseif($action==='save_relationship_note'){
   fy_require_profile($pdo,$id);$dep=(int)($_POST['dependent_id']??0);$note=trim((string)($_POST['relationship_note']??''));
   if(char_len($note)>20000)throw new RuntimeException(fy_label('Ghi chú tối đa 20.000 ký tự','メモは20,000文字以内です'));
   $s=$pdo->prepare('SELECT id FROM mg_fuyou_dependents WHERE id=? AND profile_id=?');$s->execute([$dep,$id]);if(!$s->fetchColumn())throw new RuntimeException('Dependent not found');
   $pdo->prepare('INSERT INTO mg_fuyou_relationship_notes(dependent_id,note) VALUES(?,?) ON DUPLICATE KEY UPDATE note=VALUES(note)')->execute([$dep,$note]);
  }elseif($action==='delete_pdfs'){
   fy_require_profile($pdo,$id);$posted=$_POST['document_ids']??[];
   if(!is_array($posted)||!$posted||count($posted)>5000)throw new RuntimeException(fy_label('Hãy chọn các tệp cần xóa.','削除するファイルを選択してください。'));
   $documentIds=[];foreach($posted as $raw){if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw))throw new RuntimeException('Invalid document selection');$documentIds[]=(int)$raw;}$documentIds=array_values(array_unique($documentIds));
   $marks=implode(',',array_fill(0,count($documentIds),'?'));$pdo->beginTransaction();
   $selected=$pdo->prepare('SELECT id,storage_key FROM mg_fuyou_documents WHERE profile_id=? AND id IN ('.$marks.') FOR UPDATE');$selected->execute(array_merge([$id],$documentIds));$toDelete=$selected->fetchAll(PDO::FETCH_ASSOC);
   if(count($toDelete)!==count($documentIds))throw new RuntimeException(fy_label('Danh sách tệp đã thay đổi hoặc có tệp không thuộc hồ sơ này. Hãy tải lại trang.','一覧が更新されたか、このプロフィール以外のファイルが含まれています。再読み込みしてください。'));
   $pdo->prepare('DELETE FROM mg_fuyou_documents WHERE profile_id=? AND id IN ('.$marks.')')->execute(array_merge([$id],$documentIds));
   $pdo->prepare('DELETE FROM mg_fuyou_document_metadata WHERE document_id IN ('.$marks.')')->execute($documentIds);$pdo->commit();
   foreach($toDelete as $document){$key=(string)$document['storage_key'];if(fy_valid_storage_key($key)){$file=fy_storage_root().'/'.$key;if(is_file($file)&&!@unlink($file))error_log('Cannot remove deleted fuyou PDF: '.$key);}}
  }elseif($action==='delete_pdf'){
   fy_require_profile($pdo,$id);$docId=(int)($_POST['document_id']??0);
   $s=$pdo->prepare('SELECT storage_key FROM mg_fuyou_documents WHERE id=? AND profile_id=?');$s->execute([$docId,$id]);$key=$s->fetchColumn();if(!$key)throw new RuntimeException('Tài liệu không tồn tại');
   $pdo->prepare('DELETE FROM mg_fuyou_documents WHERE id=? AND profile_id=?')->execute([$docId,$id]);
   $pdo->prepare('DELETE FROM mg_fuyou_document_metadata WHERE document_id=?')->execute([$docId]);
   if(fy_valid_storage_key((string)$key))@unlink(fy_storage_root().'/'.$key);
   // Manual review is independent from whether a PDF is currently stored.
  }else throw new RuntimeException('Hành động không được hỗ trợ');
  go_module('admin','fuyou',['id'=>$id,'year'=>$year,'saved'=>1]);
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();error_log('fuyou admin: '.$ex->getMessage());$error=$ex->getMessage();}
}
$employees=$pdo->query('SELECT e.id,e.full_name,c.name AS company_name FROM mg_employees e JOIN mg_companies c ON c.id=e.company_id ORDER BY c.name,e.full_name LIMIT 3000')->fetchAll();
if($id){
 $profile=fy_require_profile($pdo,$id);$deps=fy_year_rows($pdo,$id,$year);$relationshipNotes=fy_detail_notes($pdo,$id);$meta=$pdo->query('SELECT document_id,uploaded_at FROM mg_fuyou_document_metadata')->fetchAll(PDO::FETCH_KEY_PAIR);$docsQuery=$pdo->prepare('SELECT * FROM mg_fuyou_documents WHERE profile_id=? ORDER BY id DESC');$docsQuery->execute([$id]);$docs=$docsQuery->fetchAll(PDO::FETCH_ASSOC);$yearDocCount=fy_docs_count_for_year($pdo,$id,$year);
}else{
 $q=trim((string)($_GET['q']??''));$company=trim((string)($_GET['company']??''));$page=max(1,(int)($_GET['p']??1));$limit=30;
 $where=[];$params=[];
 if($q!==''){$where[]='(p.trainee_name LIKE ? OR p.email LIKE ? OR e.full_name LIKE ?)';array_push($params,...array_fill(0,3,'%'.$q.'%'));}
 if($company!==''){$where[]='p.company_label=?';$params[]=$company;}
 $from=' FROM mg_fuyou_profiles p LEFT JOIN mg_employees e ON e.id=p.employee_id LEFT JOIN mg_fuyou_dependents d ON d.profile_id=p.id LEFT JOIN mg_fuyou_year_entries y ON y.dependent_id=d.id AND y.tax_year=?';
 $args=array_merge([$year],$params);$cond=$where?' WHERE '.implode(' AND ',$where):'';
 $counter=$pdo->prepare('SELECT COUNT(DISTINCT p.id)'.$from.$cond);$counter->execute($args);$total=(int)$counter->fetchColumn();$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
 $sql='SELECT p.id,p.trainee_name,p.email,p.company_label,p.employee_id,COALESCE(e.full_name,\'\') AS member_name,COUNT(DISTINCT d.id) AS dependent_count,COUNT(DISTINCT CASE WHEN d.certificate_status=\'ok\' THEN d.id END) AS confirmed_count,COUNT(DISTINCT CASE WHEN y.is_selected=1 THEN y.dependent_id END) AS selected_count,COUNT(DISTINCT CASE WHEN y.is_selected=1 AND y.remittance_status=\'ok\' THEN y.dependent_id END) AS sent_ok_count'.$from.$cond.' GROUP BY p.id ORDER BY p.company_label,p.trainee_name LIMIT '.$limit.' OFFSET '.(($page-1)*$limit);
 $st=$pdo->prepare($sql);$st->execute($args);$people=$st->fetchAll();
 $companies=$pdo->query('SELECT DISTINCT company_label FROM mg_fuyou_profiles WHERE company_label<>\'\' ORDER BY company_label')->fetchAll(PDO::FETCH_COLUMN);
}
require __DIR__.'/_layout.php';admin_begin('fuyou_title','fuyou');
?>
<link rel="stylesheet" href="<?=e(url('assets/fuyou.css'))?>?v=0942">
<div class="admin-content fy-page">
<?php if($error):?><div class="fy-alert fy-error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(isset($_GET['saved'])):?><div class="fy-alert fy-success"><?=e(fy_label('Đã lưu thay đổi.','保存しました。'))?></div><?php endif;?>
<?php if(!$id):?>
<section class="admin-card fy-card">
<div class="fy-heading"><div><h1><?=e(fy_label('Quản lý người phụng dưỡng','扶養家族管理'))?></h1><p class="muted"><?=e(fy_label('Danh sách hồ sơ · xác nhận giấy tờ · quản lý theo năm','扶養家族一覧・書類確認・年次管理'))?></p></div>
<div class="fy-actions fy-bulk-actions">
<form method="post" id="fy-bulk-form" action="<?=e(url('admin/fuyou_print.php'))?>" target="_blank"><?=csrf_field()?><input type="hidden" name="year" value="<?=$year?>"></form>
<span class="fy-selected-count" id="fy-selection-count" aria-live="polite"><?=e(fy_label('Đã chọn: 0','選択: 0件'))?></span>
<button type="submit" class="button-main fy-bulk-submit" form="fy-bulk-form" formaction="<?=e(url('admin/fuyou_print.php'))?>" formtarget="_blank" disabled>▣ <?=e(fy_label('In / PDF A4','A4印刷・PDF保存'))?></button>
<button type="submit" class="button-plain fy-bulk-submit" form="fy-bulk-form" formaction="<?=e(url('admin/fuyou_export.php'))?>" formtarget="_self" disabled>↓ <?=e(fy_label('Đóng gói PDF và chứng từ (ZIP)','一覧表・添付PDFをZIPで保存'))?></button>
</div></div>
<form method="get" class="fy-filter"><label><?=e(fy_label('Năm','年度'))?><input type="number" name="year" value="<?=$year?>" min="2020" max="2100"></label><label><?=e(fy_label('Công ty / đơn vị','会社・事業所'))?><select name="company"><option value=""><?=e(fy_label('Tất cả','すべて'))?></option><?php foreach($companies as $c):?><option value="<?=e($c)?>" <?=$company===$c?'selected':''?>><?=e($c)?></option><?php endforeach;?></select></label><label><?=e(fy_label('Tìm kiếm','検索'))?><input name="q" type="search" value="<?=e($q)?>" placeholder="Họ tên / email"></label><button class="button-plain" type="submit"><?=e(fy_label('Lọc','検索'))?></button></form>
<div class="fy-summary"><div><span><?=e(fy_label('Hồ sơ','登録件数'))?></span><strong><?=$total?></strong></div><div><span><?=e(fy_label('Năm quyết toán','対象年度'))?></span><strong><?=$year?></strong></div></div>
<div class="table-scroll"><table class="hrm-table fy-table fy-list-table"><thead><tr><th class="fy-select-cell"><label class="fy-check-all"><input type="checkbox" id="fy-select-all" aria-label="<?=e(fy_label('Chọn tất cả trên trang','このページを全選択'))?>"><span><?=e(fy_label('Chọn','選択'))?></span></label></th><th><?=e(fy_label('Người lao động','労働者氏名'))?></th><th><?=e(fy_label('Đơn vị','事業所'))?></th><th><?=e(fy_label('Liên kết Member','本人リンク'))?></th><th><?=e(fy_label('Đã đăng ký','登録人数'))?></th><th><?=e(fy_label('Đã xác nhận / Đã đăng ký','証明書確認済／登録人数'))?></th><th><?=$year?> <?=e(fy_label('đã chọn','選択人数'))?></th><th><?=e(fy_label('Chuyển tiền OK','送金確認'))?></th><th></th></tr></thead><tbody>
<?php foreach($people as $p):?><?php $fyRegistered=(int)$p['dependent_count']; $fyConfirmed=(int)$p['confirmed_count']; $fyUnconfirmed=$fyRegistered>0 && $fyConfirmed!==$fyRegistered; ?><tr><td class="fy-select-cell"><input form="fy-bulk-form" class="fy-row-select" type="checkbox" name="profile_ids[]" value="<?=(int)$p['id']?>" aria-label="<?=e(fy_label('Chọn hồ sơ của ','対象者を選択: ').$p['trainee_name'])?>"></td><td><a class="fy-worker-detail-link" href="<?=e(fy_url(['id'=>$p['id'],'year'=>$year]))?>" title="<?=e(fy_label('Xem chi tiết hồ sơ','プロフィール詳細を表示'))?>"><strong><?=e($p['trainee_name'])?></strong></a><small class="fy-muted"><?=e($p['email'])?></small></td><td><?=e($p['company_label'])?></td><td><?php if($p['employee_id']):?><span class="fy-pill fy-ok">○ <?=e($p['member_name'])?></span><?php else:?><span class="fy-pill fy-warning"><?=e(fy_label('Chưa liên kết','未紐付け'))?></span><?php endif;?></td><td><?=$fyRegistered?> / 10</td><td class="fy-confirm-count <?=$fyUnconfirmed?'fy-count-pending':'fy-count-complete'?>" title="<?=e($fyUnconfirmed?fy_label('Chưa xác nhận đủ giấy chứng nhận','証明書の確認が未完了です'):fy_label('Đã xác nhận đủ hoặc chưa đăng ký','確認完了または未登録です'))?>"><span class="fy-count-value"><?=$fyConfirmed?> / <?=$fyRegistered?></span><?php if($fyUnconfirmed):?><small class="fy-count-note"><?=e(fy_label('Chưa đủ','未完了'))?></small><?php elseif($fyRegistered>0):?><small class="fy-count-note"><?=e(fy_label('Đã đủ','確認済'))?></small><?php endif;?></td><td><?=$p['selected_count']?></td><td><?=$p['sent_ok_count']?> / <?=$p['selected_count']?></td><td><a class="button-plain fy-smallbtn" href="<?=e(fy_url(['id'=>$p['id'],'year'=>$year]))?>"><?=e(fy_label('Chi tiết','詳細'))?></a></td></tr><?php endforeach;?><?php if(!$people):?><tr><td colspan="9"><?=e(fy_label('Chưa có dữ liệu','データがありません'))?></td></tr><?php endif;?></tbody></table></div>
<div class="fy-pager"><?php if($page>1):?><a href="<?=e(fy_url(['q'=>$q,'company'=>$company,'year'=>$year,'p'=>$page-1]))?>">← Trước</a><?php endif;?><span><?=$page?>/<?=$pages?></span><?php if($page<$pages):?><a href="<?=e(fy_url(['q'=>$q,'company'=>$company,'year'=>$year,'p'=>$page+1]))?>">Sau →</a><?php endif;?></div>
</section>
<section class="admin-card fy-card"><details><summary><strong>＋ <?=e(fy_label('Thêm hồ sơ người lao động mới','新規労働者登録'))?></strong></summary><form method="post" class="fy-grid fy-pad"><?=csrf_field()?><input type="hidden" name="action" value="save_profile"><label><?=e(fy_label('Họ tên','労働者氏名'))?><input name="trainee_name" required maxlength="150"></label><label><?=e(fy_label('Email','メールアドレス'))?><input name="email" type="email" maxlength="190"></label><label><?=e(fy_label('Đơn vị','事業所'))?><input name="company_label" maxlength="190"></label><label><?=e(fy_label('Liên kết Member','Member紐付け'))?><select name="employee_id"><option value="">—</option><?php foreach($employees as $ep):?><option value="<?=$ep['id']?>"><?=e($ep['full_name'].' · '.$ep['company_name'])?></option><?php endforeach;?></select></label><label><input type="checkbox" name="has_spouse" value="1"> <?=e(fy_label('Có vợ/chồng','配偶者あり'))?></label><label><?=e(fy_label('Tên vợ/chồng','配偶者氏名'))?><input name="spouse_name" maxlength="150"></label><label><?=e(fy_label('Ngày sinh vợ/chồng','配偶者生年月日'))?><input type="date" name="spouse_dob"></label><div class="fy-full"><button class="button-main" type="submit"><?=e(fy_label('Lưu hồ sơ','保存'))?></button></div></form></details></section>
<?php else:?>
<div class="fy-back"><a href="<?=e(fy_url(['year'=>$year]))?>">← <?=e(fy_label('Danh sách','一覧へ'))?></a></div>
<section class="admin-card fy-card fy-profile-card">
 <div class="fy-heading"><div><h1><?=e($profile['trainee_name'])?></h1><p class="muted"><?=e(fy_label('Thông tin người lao động','労働者情報'))?></p></div><div class="fy-actions"><form method="post" action="<?=e(url('admin/fuyou_print.php'))?>" target="_blank"><?=csrf_field()?><input type="hidden" name="year" value="<?=$year?>"><input type="hidden" name="profile_ids[]" value="<?=$id?>"><button type="submit" class="button-plain fy-smallbtn">▣ <?=e(fy_label('In / PDF A4','A4印刷・PDF保存'))?></button></form><form method="post" action="<?=e(url('admin/fuyou_export.php'))?>"><?=csrf_field()?><input type="hidden" name="year" value="<?=$year?>"><input type="hidden" name="profile_ids[]" value="<?=$id?>"><button type="submit" class="button-main fy-smallbtn">↓ <?=e(fy_label('Đóng gói ZIP','ZIPダウンロード'))?></button></form><span class="fy-pill <?=$profile['employee_id']?'fy-ok':'fy-warning'?>"><?=e($profile['employee_id']?fy_label('Đã liên kết hồ sơ Member','Member連携済'):fy_label('Chưa liên kết hồ sơ Member','Member未連携'))?></span></div></div>
 <div class="fy-profile-edit-head"><button type="button" class="button-plain fy-smallbtn" id="fy-edit-profile" aria-pressed="false">✎ <?=e(fy_label('Sửa thông tin','情報を編集'))?></button></div>
 <form method="post" id="fy-profile-inline-form" class="fy-inline-editor" data-editing="false">
 <?=csrf_field()?><input type="hidden" name="action" value="save_profile"><input type="hidden" name="profile_id" value="<?=$id?>">
 <div class="fy-person-summary"><h2><?=e(fy_label('Thông tin người lao động','労働者情報'))?></h2><div class="fy-info-grid">
  <label class="fy-info"><span><?=e(fy_label('Họ và tên','労働者氏名'))?></span><strong class="fy-view"><?=e($profile['trainee_name'])?></strong><input class="fy-edit" name="trainee_name" required maxlength="150" value="<?=e($profile['trainee_name'])?>"></label>
  <label class="fy-info"><span><?=e(fy_label('Email','メールアドレス'))?></span><strong class="fy-view"><?=e($profile['email']?:'—')?></strong><input class="fy-edit" type="text" name="email" maxlength="190" value="<?=e($profile['email'])?>"></label>
  <label class="fy-info"><span><?=e(fy_label('Công ty / đơn vị','会社・事業所'))?></span><strong class="fy-view"><?=e($profile['company_label']?:'—')?></strong><input class="fy-edit" name="company_label" maxlength="190" value="<?=e($profile['company_label'])?>"></label>
  <label class="fy-info"><span><?=e(fy_label('Hồ sơ Member','Member情報'))?></span><strong class="fy-view"><?=e($profile['linked_name']?:fy_label('Chưa liên kết','未連携'))?></strong><select class="fy-edit" name="employee_id"><option value=""><?=e(fy_label('Chưa liên kết','未連携'))?></option><?php foreach($employees as $ep):?><option value="<?=$ep['id']?>" <?=(int)$profile['employee_id']===(int)$ep['id']?'selected':''?>><?=e($ep['full_name'].' · '.$ep['company_name'])?></option><?php endforeach;?></select></label>
 </div></div>
 <div class="fy-spouse-summary"><h2><?=e(fy_label('Thông tin vợ/chồng','配偶者情報'))?></h2><div class="fy-info-grid">
  <label class="fy-info"><span><?=e(fy_label('Có vợ/chồng','配偶者あり'))?></span><strong class="fy-view"><?=e($profile['has_spouse']?fy_label('Có','あり'):fy_label('Không / Chưa đăng ký','なし・未登録'))?></strong><span class="fy-edit fy-spouse-switch"><input type="checkbox" name="has_spouse" value="1" <?=$profile['has_spouse']?'checked':''?>> <?=e(fy_label('Có vợ/chồng','配偶者あり'))?></span></label>
  <label class="fy-info"><span><?=e(fy_label('Họ tên vợ/chồng','配偶者氏名'))?></span><strong class="fy-view"><?=e($profile['has_spouse']?($profile['spouse_name']?:'—'):'—')?></strong><input class="fy-edit" name="spouse_name" maxlength="150" value="<?=e($profile['spouse_name'])?>"></label>
  <label class="fy-info"><span><?=e(fy_label('Ngày sinh vợ/chồng','配偶者生年月日'))?></span><strong class="fy-view"><?=e($profile['spouse_dob']?:'—')?></strong><input class="fy-edit" type="date" name="spouse_dob" value="<?=e($profile['spouse_dob'])?>"></label>
 </div></div>
 <div class="fy-inline-edit-actions" hidden><button type="submit" class="button-main"><?=e(fy_label('Lưu thay đổi','変更を保存'))?></button><button type="button" class="button-plain" id="fy-cancel-profile"><?=e(fy_label('Hủy','キャンセル'))?></button></div>
 </form>

</section>
<section class="admin-card fy-card"><div class="fy-heading"><div><h2><?=e(fy_label('Danh sách người phụng dưỡng','扶養者一覧'))?> (<?=count($deps)?>/10)</h2><p class="muted"><?=e(fy_label('Bấm trực tiếp vào − / ○ / × để đổi trạng thái và lưu ngay, kể cả chưa tải PDF.','− / ○ / × をクリックすると即時保存されます。PDF未登録でも確認できます。'))?></p></div></div>
<div class="table-scroll"><table class="hrm-table fy-table"><thead><tr><th>#</th><th><?=e(fy_label('Họ tên người phụng dưỡng','扶養者氏名'))?></th><th><?=e(fy_label('Quan hệ','本人との関係'))?></th><th><?=e(fy_label('Ngày sinh','生年月日'))?></th><th><?=e(fy_label('Ghi chú chi tiết quan hệ','関係の詳細・備考'))?></th><th><?=e(fy_label('Chứng nhận','証明書'))?></th><th></th></tr></thead><tbody>
<?php foreach($deps as $dep):?><tr><td><?=$dep['slot']?></td><td><strong><?=e($dep['full_name']?:fy_label('— Chưa nhập','— 未入力'))?></strong><?php if(!$dep['full_name']||!$dep['relationship']||!$dep['birth_date']):?><span class="fy-pill fy-warning"><?=e(fy_label('Cần kiểm tra','要確認'))?></span><?php endif;?></td><td><?=e(fy_relation_display($dep['relationship'])?:'—')?></td><td><?=e($dep['birth_date']?:'—')?></td><td class="fy-relationship-note"><div class="fy-note-content"><?=e(($relationshipNotes[$dep['id']]??'')?:'—')?></div></td><td><form class="fy-status-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="cycle_cert"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><button class="fy-status-button <?=e(fy_status_class($dep['certificate_status']))?>" type="submit" title="<?=e(fy_label('Bấm để đổi trạng thái và lưu ngay: − → ○ ⇄ ×','クリックで変更・即時保存: − → ○ ⇄ ×'))?>" aria-label="<?=e(fy_label('Trạng thái chứng nhận','証明書の状態').' '.fy_status_label((string)$dep['certificate_status']))?>"><?=e(fy_status_label((string)$dep['certificate_status']))?></button></form></td><td><div class="fy-inline"><details><summary><?=e(fy_label('Sửa','編集'))?></summary><form method="post" class="fy-mini"><?=csrf_field()?><input type="hidden" name="action" value="save_dependent"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><label><?=e(fy_label('Họ tên','氏名'))?><input name="full_name" maxlength="150" value="<?=e($dep['full_name'])?>"></label><?=fy_relation_form_field($dep['relationship'])?><label><?=e(fy_label('Ngày sinh','生年月日'))?><input name="birth_date" type="date" value="<?=e($dep['birth_date'])?>"></label><label><?=e(fy_label('Ghi chú chi tiết quan hệ','関係の詳細・備考'))?><textarea name="relationship_note" rows="4" maxlength="20000"><?=e($relationshipNotes[$dep['id']]??'')?></textarea></label><button class="button-main" type="submit"><?=e(fy_label('Lưu','保存'))?></button></form></details><form method="post" onsubmit="return confirm(<?=e(json_encode(fy_label('Xóa người này cùng lịch sử hằng năm? Các PDF của lao động được giữ lại.','この扶養者と年度履歴を削除しますか？本人のPDFは保持されます。'),JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete_dependent"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><button class="button-plain fy-smallbtn fy-delete-btn" type="submit" title="<?=e(fy_label('Xóa người phụng dưỡng','扶養者を削除'))?>">× <?=e(fy_label('Xóa','削除'))?></button></form></div></td></tr><?php endforeach;?></tbody></table></div>
<?php if(count($deps)<10):?><details class="fy-add"><summary>＋ <?=e(fy_label('Thêm người phụng dưỡng','扶養者を追加'))?></summary><form method="post" class="fy-grid fy-pad"><?=csrf_field()?><input type="hidden" name="action" value="save_dependent"><input type="hidden" name="profile_id" value="<?=$id?>"><label><?=e(fy_label('Họ tên người phụng dưỡng','扶養者氏名'))?><input name="full_name" maxlength="150"></label><?=fy_relation_form_field(null)?><label><?=e(fy_label('Ngày sinh','生年月日'))?><input type="date" name="birth_date"></label><label><?=e(fy_label('Ghi chú chi tiết quan hệ','関係の詳細・備考'))?><textarea name="relationship_note" rows="3" maxlength="20000"></textarea></label><div class="fy-full"><button class="button-main" type="submit"><?=e(fy_label('Thêm','追加'))?></button></div></form></details><?php endif;?></section>
<section class="admin-card fy-card"><div class="fy-heading"><div><h2><?=e(fy_label('Chọn người phụng dưỡng và xác nhận hằng năm','年末調整・年次確認'))?></h2><p class="muted"><?=e(fy_label('Chọn người theo năm; bấm trạng thái chuyển tiền để lưu ngay. Có thể bổ sung PDF sau.','年次対象者を選び、送金状況をクリックして即時保存できます。PDFは後から追加可能です。'))?></p><p class="fy-tax-note"><?=e(fy_label('Tuổi tính tại 31/12 của năm đã chọn. Người thân ở nước ngoài từ 30–69 tuổi: thông thường cần chứng từ chuyển từ 380.000 yên/năm trở lên; ngoại lệ du học hoặc khuyết tật được xét riêng.','年齢は選択年度の12月31日現在。国外居住親族の30～69歳は原則、年間38万円以上の送金証明が必要です（留学・障害の例外あり）。'))?></p></div><form method="get" class="fy-year"><input type="hidden" name="id" value="<?=$id?>"><label><?=e(fy_label('Năm','年度'))?><input name="year" type="number" min="2020" max="2100" value="<?=$year?>"></label><button class="button-plain" type="submit"><?=e(fy_label('Xem','表示'))?></button></form></div>
<form method="post" id="fy-year-form"><?=csrf_field()?><input type="hidden" name="action" value="save_year"><input type="hidden" name="profile_id" value="<?=$id?>"></form>
<div class="table-scroll"><table class="hrm-table fy-table"><thead><tr><th><?=e(fy_label('Chọn','選択'))?></th><th><?=e(fy_label('Người phụng dưỡng','扶養者氏名'))?></th><th><?=e(fy_label('Chứng nhận','証明書'))?></th><th><?=e(fy_label('Chuyển tiền','送金'))?> <?=$year?></th></tr></thead><tbody>
<?php foreach($deps as $dep):?><tr>
<td><input type="checkbox" form="fy-year-form" name="selected[<?=$dep['id']?>]" value="1" <?=$dep['is_selected']?'checked':''?> aria-label="<?=e($dep['full_name'])?>"></td>
<td class="fy-dependent-year-cell">
 <?php $fyAge=fy_age_as_of_tax_year($dep['birth_date'],$year); ?>
 <div class="fy-person-line"><strong><?=e($dep['full_name']?:fy_label('Chưa nhập tên','氏名未入力'))?></strong>
 <?php if($fyAge!==null):?><span class="fy-age"><?=e(fy_label('Tuổi','年齢'))?>: <b><?=$fyAge?></b> <?=e(fy_label('tuổi','歳'))?></span><?php else:?><span class="fy-age fy-age-missing"><?=e(fy_label('Chưa có ngày sinh hợp lệ','生年月日未登録'))?></span><?php endif;?></div>
 <?php if($fyAge!==null && $fyAge>=30 && $fyAge<=69):?>
 <span class="fy-remit-requirement fy-remit-38" title="<?=e(fy_label('Áp dụng thông thường với người phụng dưỡng ở nước ngoài 30–69 tuổi; có ngoại lệ du học/khuyết tật.','国外居住親族の原則。留学・障害等の例外があります。'))?>"><?=e(fy_label('Cần chứng từ ≥ 380.000 ¥/năm','年38万円以上の送金書類'))?></span>
 <?php elseif($fyAge!==null && $fyAge>=16):?>
 <span class="fy-remit-requirement fy-remit-standard"><?=e(fy_label('Không áp dụng mức 38 man cố định; vẫn cần chứng từ chuyển tiền','38万円基準なし・送金書類は必要'))?></span>
 <?php elseif($fyAge!==null):?>
 <span class="fy-remit-requirement fy-remit-minor"><?=e(fy_label('Dưới 16 tuổi: không thuộc diện giảm trừ người phụng dưỡng','16歳未満：扶養控除の対象外'))?></span>
 <?php endif;?></td>
<td><form class="fy-status-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="cycle_cert"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><button type="submit" class="fy-status-button <?=e(fy_status_class($dep['certificate_status']))?>" title="<?=e(fy_label('Bấm để đổi trạng thái và lưu ngay','クリックで変更・即時保存'))?>"><?=e(fy_status_label((string)$dep['certificate_status']))?></button></form></td>
<td><form class="fy-status-form" method="post"><?=csrf_field()?><input type="hidden" name="action" value="cycle_remit"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="dependent_id" value="<?=$dep['id']?>"><button type="submit" class="fy-status-button <?=e(fy_status_class($dep['remittance_status']))?>" title="<?=e(fy_label('Bấm để đổi trạng thái và lưu ngay','クリックで変更・即時保存'))?>" aria-label="<?=e(fy_label('Trạng thái chuyển tiền','送金状況').' '.fy_status_label((string)$dep['remittance_status']))?>"><?=e(fy_status_label((string)$dep['remittance_status']))?></button></form></td>

</tr><?php endforeach;?></tbody></table></div>
<div class="fy-footer"><p class="muted"><?=e(fy_label('Nút lưu dùng cho ô chọn. Trạng thái mới là −; bấm lần đầu thành ○, sau đó đổi giữa ○ và ×.','選択は保存ボタンで保存。初期状態は−、初回クリックは○、以後○と×を切り替えます。'))?></p><button class="button-main" form="fy-year-form" type="submit"><?=e(fy_label('Lưu danh sách','選択を保存'))?></button></div></section>
<section class="admin-card fy-card"><h2><?=e(fy_label('Hồ sơ PDF đính kèm','添付PDF書類'))?></h2><p class="muted"><?=e(fy_label('Tệp dùng chung cho hồ sơ lao động. Mỗi tệp tối đa 5 MB, chọn tối đa 15 tệp mỗi lần.','本人共通書類。1件5MBまで、1回15件まで選択できます。'))?></p>
<form method="post" enctype="multipart/form-data" class="fy-shared-upload" data-fy-pdf-form><?=csrf_field()?><input type="hidden" name="action" value="upload_pdf"><input type="hidden" name="profile_id" value="<?=$id?>"><label><?=e(fy_label('Chọn nhiều PDF','PDFを複数選択'))?><input type="file" name="pdfs[]" accept=".pdf,application/pdf" multiple required></label><button class="button-main" type="submit"><?=e(fy_label('Tải tệp lên','アップロード'))?></button><p data-pdf-warning role="alert"></p></form>
<form method="post" id="fy-pdf-delete-form" class="fy-pdf-bulk-actions"><?=csrf_field()?><input type="hidden" name="action" value="delete_pdfs"><input type="hidden" name="profile_id" value="<?=$id?>"><span id="fy-pdf-selected-count" role="status" aria-live="polite"></span><button type="submit" id="fy-pdf-delete-selected" class="button-plain" disabled><?=e(fy_label('Xóa các tệp đã chọn','選択したファイルを削除'))?></button></form>
<div class="table-scroll"><table class="hrm-table fy-table"><thead><tr><th><label><input type="checkbox" id="fy-pdf-select-all" aria-label="<?=e(fy_label('Chọn tất cả tệp PDF','すべてのPDFを選択'))?>"> <?=e(fy_label('Chọn tất cả','すべて選択'))?></label></th><th><?=e(fy_label('Tên tệp','ファイル名'))?></th><th><?=e(fy_label('Ngày tải','アップロード日時'))?></th><th><?=e(fy_label('Dung lượng','サイズ'))?></th><th><?=e(fy_label('Thao tác','操作'))?></th></tr></thead><tbody><?php foreach($docs as $doc):$uploaded=$meta[$doc['id']]??$doc['uploaded_at']??$doc['created_at']??null;$bytes=(int)($doc['file_bytes']??0);?><tr><td><input type="checkbox" form="fy-pdf-delete-form" class="fy-pdf-row-select" name="document_ids[]" value="<?=(int)$doc['id']?>" aria-label="<?=e(fy_label('Chọn tệp ','ファイルを選択：').$doc['original_filename'])?>"></td><td><a href="<?=e(url('admin/fuyou_file.php').'?id='.(int)$doc['id'])?>" target="_blank" rel="noopener"><?=e($doc['original_filename'])?></a></td><td><?=e($uploaded?:'—')?></td><td><?=e($bytes>=1048576?number_format($bytes/1048576,2).' MB':number_format($bytes/1024,1).' KB')?></td><td><form method="post" onsubmit="return confirm(<?=e(json_encode(fy_label('Xóa tệp PDF này?','このPDFを削除しますか？')))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete_pdf"><input type="hidden" name="profile_id" value="<?=$id?>"><input type="hidden" name="document_id" value="<?=$doc['id']?>"><button class="button-plain" type="submit"><?=e(fy_label('Xóa','削除'))?></button></form></td></tr><?php endforeach;?><?php if(!$docs):?><tr><td colspan="5"><?=e(fy_label('Chưa có tệp PDF','PDF未登録'))?></td></tr><?php endif;?></tbody></table></div></section>
<?php endif;?></div>
<script>
(()=>{'use strict';const form=document.getElementById('fy-profile-inline-form'),edit=document.getElementById('fy-edit-profile'),cancel=document.getElementById('fy-cancel-profile');
if(!form||!edit||!cancel)return;
const actions=form.querySelector('.fy-inline-edit-actions');
function mode(on){form.dataset.editing=on?'true':'false';edit.hidden=on;actions.hidden=!on;edit.setAttribute('aria-pressed',String(on));if(on){const el=form.querySelector('[name="trainee_name"]');if(el)el.focus();}}
edit.addEventListener('click',()=>mode(true));cancel.addEventListener('click',()=>{form.reset();mode(false);});
})();
</script>
<script defer src="<?=e(url('assets/fuyou_relation.js'))?>?v=0938"></script>
<?php if(!$id):?><script>
(()=>{'use strict';
const all=document.getElementById('fy-select-all'),items=Array.from(document.querySelectorAll('.fy-row-select'));
const actions=Array.from(document.querySelectorAll('.fy-bulk-submit')),count=document.getElementById('fy-selection-count');
function sync(){const n=items.filter(x=>x.checked).length;all.checked=items.length>0&&n===items.length;all.indeterminate=n>0&&n<items.length;
actions.forEach(b=>b.disabled=n===0);count.textContent=<?=json_encode(fy_label('Đã chọn: ','選択: '),JSON_UNESCAPED_UNICODE)?>+n+(<?=json_encode(lang()==='ja')?>?'件':'');}
all.addEventListener('change',()=>{items.forEach(x=>x.checked=all.checked);sync();});items.forEach(x=>x.addEventListener('change',sync));
document.getElementById('fy-bulk-form').addEventListener('submit',event=>{if(!items.some(x=>x.checked)){event.preventDefault();alert(<?=json_encode(fy_label('Vui lòng chọn ít nhất một người lao động.','労働者を1名以上選択してください。'),JSON_UNESCAPED_UNICODE)?>);}});sync();
})();</script><?php endif;?>
<link rel="stylesheet" href="<?=e(url('assets/fuyou-details.css?v=0974'))?>"><script src="<?=e(url('assets/fuyou-details.js?v=0974'))?>"></script><?php admin_end(); ?>
