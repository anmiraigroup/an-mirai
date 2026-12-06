<?php
/** User / Admin medical screens. Only the active locale appears. */
function med_opt_html(array $opts,string $selected=''):void {
 foreach($opts as $key=>$labels)echo '<option value="'.e($key).'" '.($key===$selected?'selected':'').'>'.e(med_t($labels[0],$labels[1])).'</option>';
}
function med_case_fields(?array $record=null,bool $readonly=false,bool $includeTreatment=true):void {
 $r=$record??[];$body=(string)($r['body_part']??'leg');$place=(string)($r['incident_place']??'dorm');$disabled=$readonly?' disabled':''; ?>
 <div class="med-form-grid">
  <label><?=e(med_t('Ngày phát bệnh','発症日'))?><input required type="date" name="onset_date" value="<?=e($r['onset_date']??date('Y-m-d'))?>"<?=$disabled?>></label>
  <label><?=e(med_t('Ngày khám đầu tiên','初診日'))?><input type="date" name="first_visit_date" value="<?=e($r['first_visit_date']??'')?>"<?=$disabled?>></label>
  <label><?=e(med_t('Vị trí','発症部位'))?><select name="body_part" data-med-select="body" required<?=$disabled?>><?php med_opt_html(med_body_types(),$body)?></select></label>
  <label data-med-other="body" <?=$body==='other'?'':'hidden'?>><?=e(med_t('Vị trí khác','その他の部位'))?><input name="body_other" maxlength="180" value="<?=e($r['body_other']??'')?>"<?=$disabled?>></label>
  <label><?=e(med_t('Nơi phát sinh','発生場所'))?><select name="incident_place" data-med-select="place" required<?=$disabled?>><?php med_opt_html(med_place_types(),$place)?></select></label>
  <label data-med-other="place" <?=$place==='other'?'':'hidden'?>><?=e(med_t('Địa điểm khác','その他の発生場所'))?><input name="place_other" maxlength="180" value="<?=e($r['place_other']??'')?>"<?=$disabled?>></label>
  <label class="med-full"><?=e(med_t('Triệu chứng và tình trạng điều trị','症状・治療経過'))?><textarea name="symptoms" rows="4" maxlength="4000" required placeholder="<?=e(med_t('Ví dụ: nổi mẩn đỏ toàn thân, đi khám lấy thuốc và tình trạng đã đỡ.','例：全身に原因不明の発疹。受診して薬を処方され、症状が改善。'))?>"<?=$disabled?>><?=e($r['symptoms']??'')?></textarea></label>
  <?php if($includeTreatment):?><label><?=e(med_t('Trạng thái điều trị','治療状況'))?><select name="treatment_status"<?=$disabled?>><?php med_opt_html(med_treatment_types(),$record===null?'ongoing':med_case_progress($r))?></select></label><?php endif;?>
 </div>
 <?php
}
/** One expense row. A receipt means one independently-tracked insurance claim. */
function med_timeline_row(string $index,?array $r,bool $staff,bool $canEdit=true):void {
 $item=$r??[];$id=(int)($item['id']??0);
 $status=(string)($item['workflow_status']??'new');
 $legacy=(int)($item['legacy_flag']??0)===1;
 $prefix='timeline['.$index.']';
 ?>
 <div class="med-timeline-entry" data-med-row>
  <div class="med-timeline-dot"></div>
 <div class="med-timeline-box">
   <?php if(!$canEdit):?>
   <div class="med-expense-card med-entry-readonly">
    <div class="med-expense-card-heading"><strong><?=e($id?med_t('Khoản chi phí #','費用明細 #').$id:med_t('Khoản chi phí mới','新しい費用明細'))?></strong><span class="med-pill <?=e(med_status_class($status))?> med-expense-new-status"><?=e($legacy?med_t('Dữ liệu cũ','旧データ'):med_expense_status($status))?></span></div>
    <div class="med-expense-fields-grid med-expense-fields-simple">
     <div class="med-expense-value"><small><?=e(med_t('Số tiền hóa đơn (¥)','領収書金額（円）'))?></small><strong><?=e(med_fmt_money($item['receipt_amount']??null))?></strong><?php if(in_array($status,['paid','transferred','received'],true)):?><small class="med-expense-subvalue"><?=e($status==='transferred'?med_t('Đã gửi: ','送金済：'):med_t('Đã nhận: ','受領済：'))?><?=e(med_fmt_money($item['insurance_paid_amount']??$item['receipt_amount']??0))?></small><?php endif;?></div>
     <div class="med-entry-note"><small><?=e(med_t('Ghi chú','備考'))?></small><span><?=e($item['visit_note']??'—')?></span></div>
    </div>
   </div>
   <?php else:?>
   <input type="hidden" name="<?=e($prefix)?>[id]" value="<?=$id?>">
   <input type="hidden" name="<?=e($prefix)?>[visit_date]" value="<?=e($item['visit_date']??'')?>" <?=$id?'':'data-med-default-date'?>>
   <input type="hidden" name="<?=e($prefix)?>[expense_type]" value="<?=e($item['expense_type']??'exam')?>">
   <input type="hidden" name="<?=e($prefix)?>[hospital_name]" value="<?=e($item['hospital_name']??'')?>">
   <?php if($staff):?>
    
    <input type="hidden" name="<?=e($prefix)?>[insurance_received_date]" value="<?=e($item['insurance_received_date']??'')?>">
   <?php endif;?>
   <div class="med-entry-fields med-expense-card med-expense-row-edit">
     <div class="med-expense-card-heading"><strong><?=e($id?med_t('Khoản chi phí #','費用明細 #').$id:med_t('Khoản chi phí mới','新しい費用明細'))?></strong><?php if(!$staff):?><span class="med-pill <?=e(med_status_class($status))?> med-expense-new-status"><?=e($legacy?med_t('Dữ liệu cũ','旧データ'):med_expense_status($status))?></span><?php endif;?><?php if(!$id):?><button type="button" class="med-btn med-small med-danger med-expense-remove" data-med-remove title="<?=e(med_t('Xóa dòng','行を削除'))?>" aria-label="<?=e(med_t('Xóa dòng','行を削除'))?>"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg></button><?php endif;?></div>
     <div class="med-expense-fields-grid <?=$staff?'':'med-expense-fields-simple'?>">
     <label><?=e(med_t('Số tiền hóa đơn (¥)','領収書金額（円）'))?><input type="number" inputmode="numeric" min="0" max="999999999" name="<?=e($prefix)?>[receipt_amount]" value="<?=e(isset($item['receipt_amount'])?(string)$item['receipt_amount']:'')?>" <?=$id?'required':''?> data-med-amount></label>
     <?php if($staff):?>
     <label class="med-expense-status-label"><span class="visually-hidden"><?=e(med_t('Trạng thái khoản chi phí','明細の申請状況'))?></span><select aria-label="<?=e(med_t('Trạng thái khoản chi phí','明細の申請状況'))?>" name="<?=e($prefix)?>[workflow_status]" data-med-exp-status><?php if(!isset(med_expense_staff_statuses()[$status])):?><option value="<?=e($status)?>" selected><?=e(med_expense_status($status))?></option><?php endif; med_opt_html(med_expense_staff_statuses(),$status)?></select></label>
     <?php endif;?>
     <label class="med-note-field"><?=e(med_t('Ghi chú','備考'))?><input maxlength="1500" name="<?=e($prefix)?>[visit_note]" value="<?=e($item['visit_note']??'')?>"></label>
     </div>
     <?php if($staff):?>
     <label class="med-received-field" data-med-paid-field <?=in_array($status,['paid','transferred','received'],true)?'':'hidden'?>><?=e($status==='transferred'?med_t('Số tiền đã gửi (để trống = toàn bộ hóa đơn)','送金額（空欄は領収書全額）'):med_t('Thực nhận (để trống = toàn bộ hóa đơn)','実際の受領額（空欄は領収書全額）'))?><input type="number" inputmode="numeric" min="0" max="999999999" name="<?=e($prefix)?>[insurance_paid_amount]" value="<?=e($item['insurance_paid_amount']??'')?>" placeholder="<?=e(med_t('Tự tính theo hóa đơn','領収書金額を適用'))?>"></label>
     <?php endif;?>
   </div>
   <?php endif;?>
  </div>
 </div>
 <?php
}
function med_timeline_form(bool $staff,array $existing=[],bool $mayEdit=true,int $caseId=0):void {
 $newIndex=count($existing);?>
 <div class="med-timeline" data-med-list>
  <?php foreach($existing as $i=>$r):med_timeline_row((string)$i,$r,$staff,$mayEdit&&($staff||$r['workflow_status']==='new'));endforeach;?>
  <?php med_timeline_row((string)$newIndex,null,$staff,true);?>
 </div>
 <template data-med-template><?php med_timeline_row('__INDEX__',null,$staff,true);?></template>
 <div class="med-timeline-actions">
  <button type="button" class="med-btn" data-med-add>＋ <?=e(med_t('Thêm khoản khám / thuốc / tái khám','診察・薬・再診の明細を追加'))?></button>
  <span class="med-muted"><?=e(med_t('Thêm nhiều dòng, sau đó bấm Lưu một lần.','複数行を入力してから一括保存してください。'))?></span>
 </div>
 <?php
}
function med_detail_view(PDO $pdo,array $record,array $who,bool $adminArea):void {
 $id=(int)$record['id'];$staff=in_array((string)$who['role'],['admin','super_mod','mod'],true);
 $editable=$staff||in_array($record['workflow_status'],['new','incorrect'],true);
 $visits=med_case_visits($pdo,$id);$files=med_files($pdo,$id);
 $sum=med_expense_summary($pdo,$id);$total=(int)$sum['billed'];$oldPaid=(int)($record['insurance_paid_amount']??0);$paid=(int)$sum['paid']+$oldPaid;
 $days=med_elapsed_days($record['first_visit_date']?:null);$alert180=$days!==null && $days>=180;
 $events=[];$logActors=[];$logTotal=0;$logPage=1;$logPages=1;$logFrom='';$logTo='';$logActor=0;
 if($staff){
  $actorsQuery=$pdo->prepare('SELECT DISTINCT u.id,u.display_name FROM mg_medical_events a JOIN mg_users u ON u.id=a.actor_user_id WHERE a.case_id=? ORDER BY u.display_name LIMIT 500');
  $actorsQuery->execute([$id]);$logActors=$actorsQuery->fetchAll(PDO::FETCH_ASSOC);
  $logFrom=trim((string)($_GET['log_from']??''));$logTo=trim((string)($_GET['log_to']??''));
  foreach(['logFrom','logTo'] as $key){$v=$$key;if($v!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4))))$$key='';}
  $logActor=max(0,(int)($_GET['log_actor']??0));
  $where=' WHERE a.case_id=?';$params=[$id];
  if($logFrom!==''){$where.=' AND a.created_at>=?';$params[]=$logFrom.' 00:00:00';}
  if($logTo!==''){$where.=' AND a.created_at<?';$params[]=(new DateTimeImmutable($logTo))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
  if($logActor>0){$where.=' AND a.actor_user_id=?';$params[]=$logActor;}
  $counter=$pdo->prepare('SELECT COUNT(*) FROM mg_medical_events a'.$where);$counter->execute($params);$logTotal=(int)$counter->fetchColumn();
  $logPages=max(1,(int)ceil($logTotal/20));$logPage=min($logPages,max(1,(int)($_GET['log_page']??1)));
  $q=$pdo->prepare('SELECT a.*,u.display_name FROM mg_medical_events a JOIN mg_users u ON u.id=a.actor_user_id'.$where.' ORDER BY a.created_at DESC,a.id DESC LIMIT 20 OFFSET '.(($logPage-1)*20));
  $q->execute($params);$events=$q->fetchAll(PDO::FETCH_ASSOC);
 }
 $fileUrlBase=url($adminArea?'admin/medical_file.php':'modules/medical_file.php');
 $currentStatus=(string)$record['workflow_status'];
 ?>
 <div class="med-heading"><div><h2><?=e(med_t('Hồ sơ #','申請番号 #').$id)?> · <?=e($record['employee_name'])?></h2><p><?=e($record['company_name'])?></p></div>
 <?php if($staff):?>
 <button type="button" class="med-pill med-status-trigger <?=e(med_case_status_class($currentStatus))?>" data-med-status-open title="<?=e(med_t('Nhấn để sửa trạng thái hồ sơ','クリックして申請状況を変更'))?>" aria-haspopup="dialog"><?=e(med_case_status_display($currentStatus))?> <span aria-hidden="true">✎</span></button>
 <?php else:?><span class="med-pill <?=e(med_case_status_class($currentStatus))?>"><?=e(med_case_status_display($currentStatus))?></span><?php endif;?></div>
 <div class="med-stats-grid med-summary-grid">
  <div class="med-tile"><small><?=e(med_t('Đã nhận / tổng hóa đơn','受領済み／領収書合計'))?></small><strong><?=e(number_format($paid).' / '.number_format($total).' ¥')?></strong><div class="med-progress"><span style="width:<?=min(100,$total>0?round(100*$paid/$total):0)?>%"></span></div></div>
  <div class="med-tile"><small><?=e(med_t('Từ lần khám đầu đến hôm nay','初診日から本日まで'))?></small><strong><?=$days===null?'—':(int)$days.' '.e(med_t('ngày','日'))?></strong></div>
  <div class="med-tile"><small><?=e(med_t('Trạng thái điều trị','治療状況'))?></small><strong><?=e(med_treatment_label(med_case_progress($record)))?></strong></div>
 </div>
 <?php if($oldPaid>0):?><div class="med-alert med-alert-yellow"><?=e(med_t('Khoản bảo hiểm đã lưu trước nâng cấp: ', '旧バージョンで登録済みの保険金：'))?><?=e(med_fmt_money($oldPaid))?>. <?=e(med_t('Khoản này chưa được phân bổ vào từng hóa đơn; tránh nhập lại để không tính hai lần.', '明細に未配分です。二重計上しないようご注意ください。'))?></div><?php endif;?>
 <?php if($alert180):?><div class="med-alert med-alert-red"><strong>⚠ <?=e(med_t('Cảnh báo thời hạn 180 ngày','180日経過の注意'))?></strong><p><?=e(med_t('Đã qua 180 ngày kể từ lần khám đầu. Quản lý cần kiểm tra thời hạn bảo hiểm, hợp đồng và từng hóa đơn trước khi xin chi trả.', '初診日から180日が経過しました。保険期間・契約・領収書を確認してください。'))?></p></div><?php endif;?>
 <?php if($currentStatus==='incorrect'):?><div class="med-alert med-alert-red"><strong><?=e(med_t('Nhập sai / cần sửa','入力不備・修正依頼'))?></strong><p><?=nl2br(e($record['error_note']??''))?></p></div><?php endif;?>
 <?php if($staff):?>
 <dialog class="med-status-dialog" data-med-status-dialog aria-label="<?=e(med_t('Sửa trạng thái hồ sơ','申請状況の変更'))?>">
  <form method="post" class="med-form med-status-form"><?=csrf_field()?><input type="hidden" name="action" value="save_status"><input type="hidden" name="case_id" value="<?=$id?>">
   <div class="med-section-head"><h3><?=e(med_t('Trạng thái hồ sơ','申請状況'))?></h3><button type="button" class="med-btn med-small" data-med-status-close aria-label="<?=e(med_t('Đóng','閉じる'))?>">×</button></div>
   <label><?=e(med_t('Chọn trạng thái','状態を選択'))?><select name="workflow_status" data-med-status-choice><?php med_opt_html(med_case_statuses(),isset(med_case_statuses()[$currentStatus])?$currentStatus:'accepted')?></select></label>
   <label data-med-status-note <?=$currentStatus==='incorrect'?'':'hidden'?>><?=e(med_t('Lý do nhập sai (bắt buộc)','入力不備の理由（必須）'))?><textarea rows="3" name="error_note" maxlength="2000"><?=e($record['error_note']??'')?></textarea></label>
   <div class="med-actions"><button class="med-btn med-primary" type="submit"><?=e(med_t('Lưu trạng thái','状態を保存'))?></button><button type="button" class="med-btn" data-med-status-close><?=e(med_t('Hủy','キャンセル'))?></button></div>
  </form>
 </dialog>
 <?php endif;?>
 <div class="med-detail-columns" data-med-detail-columns><div class="med-detail-left" data-med-detail-left><section class="med-card"><h3><?=e(med_t('Thông tin phát bệnh và điều trị','発症・治療情報'))?></h3>
 <?php if($editable):?><form method="post" class="med-form"><?=csrf_field()?><input type="hidden" name="action" value="save_case"><input type="hidden" name="case_id" value="<?=$id?>"><?php med_case_fields($record);?><div class="med-actions"><button type="submit" class="med-btn med-primary"><?=e(med_t('Lưu thông tin','内容を保存'))?></button></div></form>
 <?php else:?>
 <?php if(!$staff):?><form method="post" class="med-treatment-quick"><?=csrf_field()?><input type="hidden" name="action" value="update_treatment"><input type="hidden" name="case_id" value="<?=$id?>"><label><?=e(med_t('Trạng thái điều trị','治療状況'))?><select name="treatment_status"><?php med_opt_html(med_treatment_types(),med_case_progress($record));?></select></label><button class="med-btn med-primary" type="submit"><?=e(med_t('Lưu trạng thái điều trị','治療状況を保存'))?></button></form><?php endif;?>
 <div class="med-form med-form-readonly"><?php med_case_fields($record,true,$staff);?></div><?php endif;?></section>
 </div><div class="med-detail-right"><section class="med-card med-collapsible med-detail-timeline" data-med-collapse data-med-detail-timeline><div class="med-section-head"><h3><?=e(med_t('Timeline các khoản khám chữa bệnh','受診・領収書のタイムライン'))?></h3><div class="med-section-controls"><span class="med-pill med-neutral"><?=count($visits)?> <?=e(med_t('khoản','件'))?></span><?php med_collapse_button(false);?></div></div>
 <div class="med-collapsible-body"><form method="post" class="med-form" data-med-timeline-form><?=csrf_field()?><input type="hidden" name="action" value="save_timeline"><input type="hidden" name="case_id" value="<?=$id?>">
 <?php med_timeline_form($staff,$visits,$editable,$id);?>
 <div class="med-actions"><button type="submit" class="med-btn med-primary"><?=e(med_t('Lưu toàn bộ timeline','明細を一括保存'))?></button></div></form>
 <?php if(!$staff){foreach($visits as $v){if($v['workflow_status']!=='transferred')continue;?>
 <form method="post" class="med-received-confirm"><?=csrf_field()?><input type="hidden" name="action" value="confirm_expense"><input type="hidden" name="case_id" value="<?=$id?>"><input type="hidden" name="expense_id" value="<?=(int)$v['id']?>">
 <span><?=e(med_t('Khoản chi phí #','費用明細 #').$v['id'])?> · <?=e(med_fmt_money($v['insurance_paid_amount']??$v['receipt_amount']))?></span>
 <label><?=e(med_t('Trạng thái của người lao động','労働者の受領確認'))?><select name="expense_status"><option value="transferred"><?=e(med_expense_status('transferred'))?></option><option value="received"><?=e(med_expense_status('received'))?></option></select></label><button type="submit" class="med-btn med-primary med-small"><?=e(med_t('Xác nhận','確認'))?></button></form>
 <?php }} ?>
 </div></section></div></div>
 <section class="med-card med-collapsible" data-med-collapse><div class="med-section-head"><h3><?=e(med_t('Hóa đơn và tài liệu đính kèm','領収書・添付書類'))?></h3><div class="med-section-controls"><span class="med-pill med-neutral"><?=count($files)?> <?=e(med_t('tệp','件'))?></span><?php med_collapse_button(false);?></div></div><div class="med-collapsible-body">
 <div class="med-gallery-toolbar"><label><?=e(med_t('Kích thước ảnh thu nhỏ','サムネイルサイズ'))?><input type="range" min="70" max="240" step="10" value="100" data-med-thumb-size><output data-med-thumb-value>100 px</output></label></div>
 <div class="med-thumb-grid" data-med-thumb-grid style="--med-thumb-size:100px">
 <?php foreach($files as $f):$uri=$fileUrlBase.'?id='.(int)$f['id'];$isPdf=$f['mime_type']==='application/pdf';?>
 <article class="med-thumb-card"><button class="med-thumb-open" type="button" data-med-gallery-item data-med-preview-url="<?=e($uri)?>" data-med-preview-mime="<?=e($f['mime_type'])?>" data-med-preview-name="<?=e($f['original_name'])?>" aria-label="<?=e(med_t('Xem','表示').' '.$f['original_name'])?>">
 <?php if($isPdf):?><span class="med-thumb-pdf" aria-hidden="true"><span>PDF</span><span>▤</span></span><?php else:?><img loading="lazy" src="<?=e($uri.'&thumb=1')?>" alt="" decoding="async"><?php endif;?></button>
 <div class="med-thumb-meta"><strong title="<?=e($f['original_name'])?>"><?=e($f['original_name'])?></strong><small><?=e(number_format((int)ceil($f['file_size']/1024)))?> KB · <?=e($f['created_at'])?></small></div>
 <?php if($editable):?><form method="post" class="med-thumb-delete" onsubmit="return confirm(<?=e(json_encode(med_t('Xóa hóa đơn này?','この領収書を削除しますか？'),JSON_HEX_TAG|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE))?>)"><?=csrf_field()?><input type="hidden" name="action" value="file_delete"><input type="hidden" name="case_id" value="<?=$id?>"><input type="hidden" name="file_id" value="<?=(int)$f['id']?>"><button class="med-btn med-danger med-small" type="submit"><?=e(med_t('Xóa','削除'))?></button></form><?php endif;?></article>
 <?php endforeach;?>
 </div>
 <?php if(!$files):?><p class="med-muted"><?=e(med_t('Chưa có hóa đơn đính kèm.','領収書はまだ登録されていません。'))?></p><?php endif;?>
 <p class="med-muted"><?=e(med_t('PDF hiển thị biểu tượng tài liệu; bấm để xem trong popup. Ảnh có thể điều chỉnh kích thước bằng thanh kéo.', 'PDFはアイコンで表示され、クリックするとポップアップで開きます。写真の大きさはスライダーで変更できます。'))?></p>
 <?php if(med_uploads_enabled()):?><form method="post" enctype="multipart/form-data" class="med-upload med-upload-split" data-med-upload data-med-processing="<?=e(med_t('Đang nén ảnh...','画像を圧縮しています…'))?>" data-med-ready="<?=e(med_t('Đang gửi...','送信しています…'))?>" data-med-error="<?=e(med_t('Không thể nén ảnh dưới 2 MB. Hãy chọn ảnh nhỏ hơn.','画像を2MB未満に圧縮できません。小さい画像を選択してください。'))?>" data-med-pdf-error="<?=e(med_t('PDF phải nhỏ hơn 2 MB.','PDFは2MB未満にしてください。'))?>"><?=csrf_field()?><input type="hidden" name="action" value="upload"><input type="hidden" name="case_id" value="<?=$id?>"><label class="med-upload-file-label"><?=e(med_t('Chọn hóa đơn / tài liệu','領収書・書類を選択'))?><input type="file" name="documents[]" accept="application/pdf,image/*,.pdf" multiple required></label><div class="med-upload-submit"><button class="med-btn med-primary" type="submit"><?=e(med_t('Tải ảnh / tài liệu lên','画像・書類をアップロード'))?></button></div><span class="med-upload-message" role="status" aria-live="polite"></span></form><?php else:?><p class="med-muted"><?=e(med_t('Chức năng tải file và ảnh hiện đang tắt.','ファイル・画像のアップロードは現在停止中です。'))?></p><?php endif;?>
 </div></section>
 <dialog class="med-preview-dialog" data-med-preview-dialog aria-label="<?=e(med_t('Xem hóa đơn','領収書プレビュー'))?>"><div class="med-preview-head"><strong data-med-preview-title></strong><div class="med-preview-controls"><button type="button" class="med-btn med-small" data-med-preview-prev title="<?=e(med_t('Ảnh trước','前へ'))?>" aria-label="<?=e(med_t('Ảnh trước','前へ'))?>">‹</button><span data-med-preview-count></span><button type="button" class="med-btn med-small" data-med-preview-next title="<?=e(med_t('Ảnh sau','次へ'))?>" aria-label="<?=e(med_t('Ảnh sau','次へ'))?>">›</button><button type="button" class="med-btn med-small" data-med-preview-close><?=e(med_t('Đóng','閉じる'))?> ×</button></div></div>
 <div class="med-preview-content"><img data-med-preview-image hidden alt=""><iframe data-med-preview-frame hidden title="<?=e(med_t('Tài liệu PDF','PDF書類'))?>"></iframe></div><div class="med-preview-footer"><label><?=e(med_t('Phóng to ảnh','写真の拡大'))?><input type="range" min="100" max="300" step="25" value="100" data-med-image-zoom><output data-med-image-zoom-value>100%</output></label></div></dialog>
 <?php if($staff):?>
 <section class="med-card med-collapsible" data-med-collapse><div class="med-section-head"><h3><?=e(med_t('Nhật ký xử lý','操作履歴'))?></h3><div class="med-section-controls"><span class="med-pill med-neutral"><?=$logTotal?> <?=e(med_t('dòng','件'))?></span><?php med_collapse_button(($logFrom===''&&$logTo===''&&$logActor===0&&$logPage===1));?></div></div>
 <div class="med-collapsible-body" <?=$logFrom===''&&$logTo===''&&$logActor===0&&$logPage===1?'hidden':''?>>
 <form method="get" class="med-log-filter"><input type="hidden" name="id" value="<?=$id?>">
 <label><?=e(med_t('Từ ngày','開始日'))?><input type="date" name="log_from" value="<?=e($logFrom)?>"></label>
 <label><?=e(med_t('Đến ngày','終了日'))?><input type="date" name="log_to" value="<?=e($logTo)?>"></label>
 <label><?=e(med_t('Người thực hiện','操作者'))?><select name="log_actor"><option value="0"><?=e(med_t('Tất cả','すべて'))?></option><?php foreach($logActors as $person):?><option value="<?=(int)$person['id']?>" <?=(int)$person['id']===$logActor?'selected':''?>><?=e($person['display_name'])?></option><?php endforeach;?></select></label>
 <button class="med-btn med-primary" type="submit"><?=e(med_t('Lọc','検索'))?></button>
 <a class="med-btn" href="<?=e(med_admin_url($id))?>"><?=e(med_t('Xóa lọc','解除'))?></a></form>
 <div class="med-table-scroll"><table class="med-table med-log-table"><thead><tr><th><?=e(med_t('Ngày giờ','日時'))?></th><th><?=e(med_t('Người thực hiện','操作者'))?></th><th><?=e(med_t('Việc thực hiện','操作内容'))?></th></tr></thead><tbody>
 <?php foreach($events as $ev):?><tr><td><?=e($ev['created_at'])?></td><td><?=e($ev['display_name'])?></td><td><?=e(med_event_label((string)$ev['event_type']))?><?php if(trim((string)($ev['detail']??''))!==''):?>: <span class="med-log-detail"><?=e(trim((string)$ev['detail']))?></span><?php endif;?></td></tr><?php endforeach;?>
 <?php if(!$events):?><tr><td colspan="3"><?=e(med_t('Không có nhật ký phù hợp.','該当する操作履歴はありません。'))?></td></tr><?php endif;?></tbody></table></div>
 <?php if($logPages>1):?><nav class="med-log-pager" aria-label="<?=e(med_t('Trang nhật ký','操作履歴のページ'))?>">
 <?php for($n=max(1,$logPage-2);$n<=min($logPages,$logPage+2);$n++):$url=module_url('admin','medical',array_filter(['id'=>$id,'log_from'=>$logFrom,'log_to'=>$logTo,'log_actor'=>$logActor?:null,'log_page'=>$n],static fn($v)=>$v!==null&&$v!==''));?>
 <a href="<?=e($url)?>" class="med-btn med-small <?=$n===$logPage?'med-primary':''?>" <?=$n===$logPage?'aria-current="page"':''?>><?=$n?></a><?php endfor;?>
 <span class="med-muted"><?=e($logPage.' / '.$logPages)?></span></nav><?php endif;?>
 </div></section>
 <?php elseif($currentStatus==='incorrect'):?>
 <section class="med-card"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="resubmit"><input type="hidden" name="case_id" value="<?=$id?>"><button class="med-btn med-primary" type="submit"><?=e(med_t('Đã sửa, gửi lại hồ sơ','修正して再提出'))?></button></form></section>
 <?php endif;
}

/** Icon-only collapse buttons with localized hover text and accessibility labels. */
function med_collapse_button(bool $collapsed):void { ?>
 <button type="button" class="med-collapse-toggle" data-med-collapse-toggle aria-expanded="<?=$collapsed?'false':'true'?>" title="<?=e(med_t($collapsed?'Mở rộng':'Thu gọn',$collapsed?'展開':'折りたたむ'))?>" aria-label="<?=e(med_t($collapsed?'Mở rộng':'Thu gọn',$collapsed?'展開':'折りたたむ'))?>" data-med-open-label="<?=e(med_t('Mở rộng','展開'))?>" data-med-close-label="<?=e(med_t('Thu gọn','折りたたむ'))?>"><span data-med-toggle-icon aria-hidden="true"><?=$collapsed?'▾':'▴'?></span></button>
 <?php }
