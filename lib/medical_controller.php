<?php
/** Requires medical_common.php and current authenticated $medUser/$medAdmin. */
function med_process_action(PDO $pdo,array $who,bool $adminArea):never {
 verify_csrf();
 $action=(string)($_POST['action']??'');$id=max(0,(int)($_POST['case_id']??0));$actor=(int)$who['id'];
 if(in_array($action,['create','upload'],true)&&!med_uploads_enabled()&&med_uploads($_FILES['documents']??[]))throw new RuntimeException(med_t('Chức năng tải file và ảnh đang tắt.','ファイル・画像のアップロードは停止中です。'));
 $staff=in_array((string)$who['role'],['admin','super_mod','mod'],true);
 if($adminArea&&!$staff)throw new RuntimeException('Access denied');
 $row=$id?med_case($pdo,$id,$who):null;
 $editable=$staff||($row&&in_array($row['workflow_status'],['new','incorrect'],true));
 $return=static function(int $newId=0)use($adminArea):never {go_module($adminArea?'admin':'public','medical',$newId?['id'=>$newId,'ok'=>1]:['ok'=>1]);};
 if($action==='create'){
  $employeeId=$adminArea?max(0,(int)($_POST['employee_id']??0)):(int)($who['employee_id']??0);
  if(!$employeeId)throw new RuntimeException(med_t('Hãy liên kết hồ sơ người lao động trước.','労働者情報の連携が必要です。'));
  $check=$pdo->prepare('SELECT id FROM mg_employees WHERE id=?');$check->execute([$employeeId]);if(!$check->fetchColumn())throw new RuntimeException(med_t('Người lao động không tồn tại.','労働者が見つかりません。'));
  $data=med_case_input();
  $pdo->beginTransaction();
  try{
   $q=$pdo->prepare('INSERT INTO mg_medical_cases(employee_id,created_by,onset_date,first_visit_date,body_part,body_other,incident_place,place_other,symptoms,treatment_status) VALUES(?,?,?,?,?,?,?,?,?,?)');$q->execute(array_merge([$employeeId,$actor],$data));$newId=(int)$pdo->lastInsertId();
   $entries=$_POST['timeline']??[];
   if(!is_array($entries))throw new RuntimeException('Invalid timeline');
   $rows=med_validate_timeline($entries,$data[0],$data[1],$staff);
   med_write_timeline($pdo,$newId,$actor,$rows,$staff,true);
   med_log($pdo,$newId,$actor,'created');$pdo->commit();
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  if(med_uploads($_FILES['documents']??[])){
   try{med_upload_documents($pdo,$newId,$actor,$_FILES['documents']);}
   catch(Throwable $uploadEx){error_log('medical initial upload failed for case '.$newId.': '.$uploadEx->getMessage());go_module($adminArea?'admin':'public','medical',['id'=>$newId,'upload_failed'=>1]);}
  }
  $return($newId);
 }
 if(!$row)throw new RuntimeException(med_t('Không tìm thấy hồ sơ.','申請が見つかりません。'));
 if($action==='update_treatment'){
  $treatment=med_choice((string)($_POST['treatment_status']??''),med_treatment_types());
  $q=$pdo->prepare('UPDATE mg_medical_cases SET treatment_status=?,updated_by=? WHERE id=? AND deleted_at IS NULL');
  $q->execute([$treatment,$actor,$id]);
  med_log($pdo,$id,$actor,'treatment_changed',$treatment);
  $return($id);
 }
 if($action==='save_case'){
  if(!$editable)throw new RuntimeException(med_t('Hồ sơ đã được tiếp nhận, hãy liên hệ ESCO để sửa.','受付後の修正はESCOにご連絡ください。'));
  $data=med_case_input();
  $earliest=$pdo->prepare('SELECT MIN(visit_date) FROM mg_medical_visits WHERE case_id=?');$earliest->execute([$id]);$minVisit=$earliest->fetchColumn();
  if($minVisit!==null&&$minVisit!==false&&$data[1]!==null&&$data[1]>$minVisit)throw new RuntimeException(med_t('Ngày khám đầu tiên không thể sau hóa đơn cũ.','初診日は登録済み受診日より後にできません。'));
  // Treatment and administrative review are independent. Editing symptoms never changes review status.
  $q=$pdo->prepare('UPDATE mg_medical_cases SET onset_date=?,first_visit_date=?,body_part=?,body_other=?,incident_place=?,place_other=?,symptoms=?,treatment_status=?,updated_by=? WHERE id=? AND deleted_at IS NULL');
  $q->execute(array_merge($data,[$actor,$id]));
  med_log($pdo,$id,$actor,'edited');$return($id);
 }
 if($action==='save_timeline'){
  $entries=$_POST['timeline']??[];
  if(!is_array($entries)||!$entries)throw new RuntimeException(med_t('Vui lòng nhập ít nhất một khoản chi phí.','領収書明細を入力してください。'));
  $rows=med_validate_timeline($entries,$row['onset_date'],$row['first_visit_date']?:null,$staff);
  $pdo->beginTransaction();
  try{
   $lock=$pdo->prepare('SELECT id FROM mg_medical_cases WHERE id=? AND deleted_at IS NULL FOR UPDATE');$lock->execute([$id]);
   if(!$lock->fetchColumn())throw new RuntimeException('Case unavailable');
   med_write_timeline($pdo,$id,$actor,$rows,$staff,(bool)$editable);
   med_log($pdo,$id,$actor,'timeline_saved',(string)count($rows));$pdo->commit();
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  $return($id);
 }
 if($action==='confirm_expense'){
  if($staff)throw new RuntimeException(med_t('Chỉ người lao động xác nhận đã nhận tiền.','受領確認は労働者本人のみ行えます。'));
  if((string)($_POST['expense_status']??'')!=='received')throw new RuntimeException(med_t('Trạng thái không hợp lệ.','無効な状態です。'));
  $expenseId=max(0,(int)($_POST['expense_id']??0));
  if($expenseId<1)throw new RuntimeException('Missing expense');
  $pdo->beginTransaction();
  try{
   $lock=$pdo->prepare('SELECT id,workflow_status FROM mg_medical_visits WHERE id=? AND case_id=? FOR UPDATE');
   $lock->execute([$expenseId,$id]);$expense=$lock->fetch(PDO::FETCH_ASSOC);
   if(!$expense || $expense['workflow_status']!=='transferred')throw new RuntimeException(med_t('Chỉ xác nhận khoản đã được ESCO gửi tiền.','ESCOが送金済みの明細のみ受領確認できます。'));
   $pdo->prepare("UPDATE mg_medical_visits SET workflow_status='received' WHERE id=? AND case_id=? AND workflow_status='transferred'")->execute([$expenseId,$id]);
   med_log($pdo,$id,$actor,'expense_received',(string)$expenseId);
   $pdo->commit();
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  $return($id);
 }
 if($action==='file_delete'){
  if(!$editable)throw new RuntimeException(med_t('Hồ sơ đã tiếp nhận; không thể tự thay đổi hóa đơn.','受付後の領収書変更はESCOにご連絡ください。'));
  med_manage_document($pdo,$id,$actor,max(0,(int)($_POST['file_id']??0)),$action,[]);
  $return($id);
 }
 if($action==='upload'){
  med_upload_documents($pdo,$id,$actor,$_FILES['documents']??[]);$return($id);
 }
 if($action==='resubmit'){
  if($staff||$row['workflow_status']!=='incorrect')throw new RuntimeException(med_t('Chỉ có thể gửi lại đơn cần sửa.','入力不備の申請のみ再提出できます。'));
  $pdo->prepare("UPDATE mg_medical_cases SET workflow_status='new',error_note=NULL,updated_by=? WHERE id=?")->execute([$actor,$id]);
  med_log($pdo,$id,$actor,'resubmitted');$return($id);
 }
 if(!$staff)throw new RuntimeException(t('access_denied'));
 if($action==='save_status'){
  $next=med_choice((string)($_POST['workflow_status']??''),med_case_statuses());
  $note=trim((string)($_POST['error_note']??''));
  if(char_len($note)>2000)throw new RuntimeException('Note too long');
  if($next==='incorrect'&&$note==='')throw new RuntimeException(med_t('Phải nhập lý do nhập sai.','入力不備の理由を入力してください。'));
  $pdo->beginTransaction();
  try{
   $q=$pdo->prepare('UPDATE mg_medical_cases SET workflow_status=?,error_note=?,updated_by=? WHERE id=? AND deleted_at IS NULL');
   $q->execute([$next,$next==='incorrect'?$note:null,$actor,$id]);
   med_log($pdo,$id,$actor,'status_changed',$row['workflow_status'].' -> '.$next.($next==='incorrect'?': '.$note:''));
   $pdo->commit();
  }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
  $return($id);
 }
 throw new RuntimeException(med_t('Thao tác không hợp lệ.','無効な操作です。'));
}
