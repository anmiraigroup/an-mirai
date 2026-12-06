<?php
/** Included from admin and public. Profile identity fields are read-only and server-owned. */
function ov_render_form(array $row,array $reasons,array $places,array $companies,array $managers,bool $admin=false,string $idPrefix='',array $identity=[]):void {
    $value=static fn(string $key,$fallback='')=>e($row[$key]??$fallback);
    $fieldId=static fn(string $id)=>e($idPrefix.$id);
    $companyId=(int)($identity['company_id']??$row['company_id']??0);
    $companyName=(string)($identity['company_name']??$row['company_name']??'');
    $managerName=(string)($identity['manager_name']??$row['manager_name']??'');
    $employeeName=(string)($identity['full_name']??$row['employee_name']??'');
    $arrivalDate=(string)($identity['arrival_date']??$row['arrival_japan']??'');
    ?>
    <section class="ov-form-section ov-profile-section">
      <header class="ov-form-section-head"><span class="ov-form-section-icon" aria-hidden="true">👤</span><div><h3><?=e(t('ov_profile_info'))?></h3><p><?=e(t('ov_profile_locked'))?></p></div><span class="ov-profile-lock" title="<?=e(t('ov_profile_locked'))?>" aria-hidden="true">🔒</span></header>
      <div class="ov-grid ov-profile-grid">
        <label><?=e(t('ov_company'))?> *<input type="hidden" name="company_id" id="<?=$fieldId('ovCompanyId')?>" value="<?=$companyId?>"><input type="text" data-ov-profile="company" value="<?=e($companyName)?>" readonly required placeholder="<?=e(t('ov_profile_required'))?>"></label>
        <label><?=e(t('ov_manager'))?><input type="text" name="manager_display" id="<?=$fieldId('ovCompanyManager')?>" data-ov-profile="manager" value="<?=e($managerName)?>" readonly placeholder="<?=e(t('ov_no_manager'))?>"></label>
        <label><?=e(t('ov_employee'))?> *<input type="text" name="employee_name" data-ov-profile="employee" value="<?=e($employeeName)?>" maxlength="160" readonly required placeholder="<?=e(t('ov_profile_required'))?>"></label>
        <label><?=e(t('ov_arrival'))?><input type="text" name="arrival_japan" data-ov-profile="arrival" value="<?=e($arrivalDate)?>" readonly placeholder="—"></label>
      </div>
    </section>
    <section class="ov-form-section ov-trip-section">
      <header class="ov-form-section-head"><span class="ov-form-section-icon" aria-hidden="true">🧳</span><div><h3><?=e(t('ov_trip_info'))?></h3><p><?=e(t('ov_trip_description'))?></p></div></header>
      <div class="ov-grid">
        <label><?=e(t('ov_reason'))?> *
          <select name="reason_id" class="ov-option-select" required>
          <option value="" <?=empty($row['reason_id'])?'selected':''?> disabled>— <?=e(t('ov_reason'))?> —</option>
          <?php foreach($reasons as $reason):?><option value="<?=(int)$reason['id']?>" data-other="<?=trim((string)$reason['label_ja'])==='その他'?'1':'0'?>" <?=((int)($row['reason_id']??0)===(int)$reason['id'])?'selected':''?>><?=e($reason[lang()==='ja'?'label_ja':'label_vi'])?></option><?php endforeach;?></select></label>
        <label class="ov-conditional" data-ov-for="reason_id" hidden><?=e(t('ov_reason_other'))?><input name="reason_other" value="<?=$value('reason_other')?>" maxlength="300" disabled></label>
        <label><?=e(t('ov_place'))?> *
          <select name="place_id" class="ov-option-select" required>
          <option value="" <?=empty($row['place_id'])?'selected':''?> disabled>— <?=e(t('ov_place'))?> —</option>
          <?php foreach($places as $place):?><option value="<?=(int)$place['id']?>" data-other="<?=trim((string)$place['label_ja'])==='その他'?'1':'0'?>" <?=((int)($row['place_id']??0)===(int)$place['id'])?'selected':''?>><?=e($place[lang()==='ja'?'label_ja':'label_vi'])?></option><?php endforeach;?></select></label>
        <label class="ov-conditional" data-ov-for="place_id" hidden><?=e(t('ov_place_other'))?><input name="place_other" value="<?=$value('place_other')?>" maxlength="300" disabled></label>
        <label class="ov-full"><?=e(t('ov_address'))?> *<input name="stay_address" value="<?=$value('stay_address')?>" maxlength="500" required placeholder="愛知県一宮市新生１丁目9-5 / ABホテル一宮"></label>
        <label><?=e(t('ov_contact'))?> *<input name="contact" value="<?=$value('contact')?>" maxlength="200" required placeholder="電話 / LINE"></label>
        <label><?=e(t('ov_emergency'))?> *<input name="emergency_contact" value="<?=$value('emergency_contact')?>" maxlength="500" required placeholder="電話番号 / Facebook URL"></label>
        <label><?=e(t('ov_start'))?> *<input type="date" name="start_date" value="<?=$value('start_date')?>" required></label>
        <label><?=e(t('ov_end'))?> *<input type="date" name="end_date" value="<?=$value('end_date')?>" required></label>
      </div>
    </section>
    <p class="ov-place-warning" hidden><?=e(t('ov_place_warning'))?></p>
    <?php
}
