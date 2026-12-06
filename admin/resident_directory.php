<?php
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/employee_directory.php';
employee_directory_ensure_schema();

$isJa=lang()==='ja';
$tr=static fn(string $vi,string $ja):string=>$isJa?$ja:$vi;
$companyManagedSql="(LOWER(COALESCE(status,'')) NOT LIKE '%ngừng%' AND LOWER(COALESCE(status,'')) NOT LIKE '%không hoạt động%' AND LOWER(COALESCE(status,'')) NOT LIKE '%inactive%' AND LOWER(COALESCE(status,'')) NOT LIKE '%closed%' AND LOWER(COALESCE(status,'')) NOT LIKE '%suspended%' AND LOWER(COALESCE(status,'')) NOT LIKE '%停止%' AND LOWER(COALESCE(status,'')) NOT LIKE '%終了%' AND LOWER(COALESCE(status,'')) NOT LIKE '%休止%')";
$companies=$pdo->query('SELECT id,name FROM mg_companies WHERE '.$companyManagedSql.' ORDER BY display_order,id')->fetchAll();
$companyId=max(0,(int)($_GET['company']??0));
$managedCompanyIds=array_map('intval',array_column($companies,'id'));if($companyId>0&&!in_array($companyId,$managedCompanyIds,true))$companyId=0;
$workFilter=(string)($_GET['work']??'active');if(!in_array($workFilter,['active','inactive','all'],true))$workFilter='active';

$inactiveWork="LOWER(TRIM(COALESCE(e.work_status,''))) IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')";
$where=['1=1'];$args=[];
if($workFilter==='active')$where[]='NOT ('.$inactiveWork.')';elseif($workFilter==='inactive')$where[]='('.$inactiveWork.')';
if($companyId){$where[]='e.company_id=?';$args[]=$companyId;}
$countStmt=$pdo->prepare('SELECT COUNT(*) FROM mg_employees e JOIN mg_companies c ON c.id=e.company_id WHERE '.implode(' AND ',$where));$countStmt->execute($args);$totalRows=(int)$countStmt->fetchColumn();
$pageSizes=[30,50,100,150,200];$perPageRaw=$_GET['per_page']??30;$perPage=is_scalar($perPageRaw)?(int)$perPageRaw:30;if(!in_array($perPage,$pageSizes,true))$perPage=30;
$pageRaw=$_GET['page']??1;$page=max(1,is_scalar($pageRaw)?(int)$pageRaw:1);$pageCount=max(1,(int)ceil($totalRows/$perPage));$page=min($page,$pageCount);$offset=($page-1)*$perPage;
$roomCounts="(SELECT locations.address_key,locations.room_key,COUNT(*) room_count FROM (SELECT COALESCE(NULLIF(p2.address_text,''),r2.address_text,'') address_key,COALESCE(NULLIF(p2.room_number,''),r2.room_number,'') room_key FROM mg_employees e2 LEFT JOIN mg_employee_profile p2 ON p2.employee_id=e2.id LEFT JOIN mg_residences r2 ON r2.employee_id=e2.id AND r2.move_out_date IS NULL WHERE COALESCE(NULLIF(p2.address_text,''),r2.address_text,'')<>'') locations GROUP BY locations.address_key,locations.room_key)";
$sql="SELECT e.id,e.full_name,e.employee_code,e.visa_type,e.date_of_birth,e.start_date,e.visa_expiry,e.work_status,e.company_id,c.name company_name,p.arrival_date,p.expected_expiry,p.portrait_key,COALESCE(NULLIF(p.address_text,''),r.address_text,'') current_address,COALESCE(NULLIF(p.room_number,''),r.room_number,'') current_room,COALESCE(rc.room_count,0) room_count FROM mg_employees e JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_employee_profile p ON p.employee_id=e.id LEFT JOIN mg_residences r ON r.employee_id=e.id AND r.move_out_date IS NULL LEFT JOIN ".$roomCounts." rc ON rc.address_key=COALESCE(NULLIF(p.address_text,''),r.address_text,'') AND rc.room_key=COALESCE(NULLIF(p.room_number,''),r.room_number,'') WHERE ".implode(' AND ',$where)." ORDER BY room_count DESC,current_address,current_room,e.full_name LIMIT ".$perPage.' OFFSET '.$offset;
$stmt=$pdo->prepare($sql);$stmt->execute($args);$rows=$stmt->fetchAll();

$groups=[];
foreach($rows as $person){
    $addressText=trim((string)$person['current_address']);
    $roomText=trim((string)$person['current_room']);
    $key=serialize([$addressText,$roomText]);
    if(!isset($groups[$key]))$groups[$key]=['address'=>$addressText,'room'=>$roomText,'people'=>[]];
    $groups[$key]['people'][]=$person;
}
$displayFields=[
    'photo'=>$tr('Ảnh','写真'),
    'name'=>$tr('Tên','氏名'),
    'visa_type'=>$tr('Loại visa','在留資格'),
    'arrival'=>$tr('Ngày nhập cảnh','入国日'),
    'birth'=>$tr('Ngày sinh / Tuổi','生年月日 / 年齢'),
    'expiry'=>$tr('Ngày hết hạn dự kiến','予定満了日'),
    'visa'=>$tr('Ngày hết visa','在留期限'),
    'address'=>$tr('Địa chỉ / Phòng','住所 / 部屋'),
];
require __DIR__.'/_layout.php';
admin_begin('employees','resident_directory');
?>
<link rel="stylesheet" href="<?=e(url('assets/resident-directory.css?v=1162'))?>">
<div class="admin-content resident-page">
 <header class="resident-head">
  <div><h1><span class="resident-screen-label"><?=e($tr('Danh sách theo địa chỉ','住所別一覧'))?></span><span class="resident-print-label">住所別一覧</span></h1><p><?=e($tr('Nhóm theo địa chỉ và phòng; khi in, mỗi hàng tối đa 4 người.','住所・部屋ごとにまとめ、印刷時は1行最大4名です。'))?></p></div>
  <div class="resident-head-actions"><button class="button-plain resident-toggle-button" type="button" data-resident-panel-toggle="residentSearchPanel" aria-controls="residentSearchPanel" aria-expanded="false"><?=e($tr('Tìm kiếm','検索'))?></button><button class="button-plain resident-toggle-button" type="button" data-resident-panel-toggle="residentExportPanel" aria-controls="residentExportPanel" aria-expanded="false"><?=e($tr('Bộ lọc','フィルター'))?></button><button class="button-main resident-print-button" type="button" onclick="window.print()"><?=e($tr('In/Xuất PDF','印刷/PDF出力'))?></button></div>
 </header>
 <section class="resident-panel resident-search-panel" id="residentSearchPanel" hidden><h2><?=e($tr('Bộ tìm kiếm','検索条件'))?></h2><form class="resident-filters" method="get"><input type="hidden" name="per_page" value="<?=$perPage?>">
  <label><?=e($tr('Công ty','会社'))?><select name="company"><option value="0"><?=e($tr('Tất cả','すべて'))?></option><?php foreach($companies as $c):?><option value="<?=(int)$c['id']?>" <?=$companyId===(int)$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach;?></select></label>
  <label><?=e($tr('Tình trạng làm việc','在職状況'))?><select name="work"><option value="active" <?=$workFilter==='active'?'selected':''?>><?=e($tr('Đang làm việc','在職中'))?></option><option value="inactive" <?=$workFilter==='inactive'?'selected':''?>><?=e($tr('Đã nghỉ việc','退職済み'))?></option><option value="all" <?=$workFilter==='all'?'selected':''?>><?=e($tr('Tất cả','すべて'))?></option></select></label>
  <button class="button-plain" type="submit"><?=e($tr('Lọc','絞り込み'))?></button><a class="button-plain" href="<?=e(module_url('admin','resident_directory'))?>"><?=e($tr('Xóa lọc','解除'))?></a>
 </form></section>
 <section class="resident-panel resident-export-panel" id="residentExportPanel" hidden><div class="resident-export-options" aria-label="<?=e($tr('Chọn thông tin xuất PDF','PDFに表示する情報'))?>">
  <strong><?=e($tr('Thông tin hiển thị khi xuất PDF','PDFに表示する情報'))?></strong>
  <?php foreach($displayFields as $field=>$label):?><label><input type="checkbox" data-resident-toggle="<?=e($field)?>" checked> <?=e($label)?></label><?php endforeach;?>
 </div></section>
 <section class="resident-panel resident-results-panel"><div class="resident-results-heading"><h2><?=e($tr('Hồ sơ lao động','労働者プロフィール'))?></h2><div class="resident-results-tools"><span class="resident-summary"><?=number_format(count($rows))?> / <?=number_format($totalRows)?> <?=e($tr('người lao động','名'))?></span><form method="get" class="resident-page-size"><input type="hidden" name="company" value="<?=$companyId?>"><input type="hidden" name="work" value="<?=e($workFilter)?>"><label><?=e($tr('Số kết quả/trang','表示件数'))?><select name="per_page" onchange="this.form.submit()"><?php foreach($pageSizes as $size):?><option value="<?=$size?>" <?=$size===$perPage?'selected':''?>><?=$size?></option><?php endforeach;?></select></label></form></div></div>
 <?php foreach($groups as $group):$location=trim($group['address'].' '.$group['room']);$locationMissing=$location==='';if($locationMissing)$location='—';?>
  <section class="resident-group">
   <h2 class="resident-group-title"><span data-resident-field="address"><?php if($locationMissing):?><span class="resident-screen-label"><?=e($tr('Chưa nhập địa chỉ','住所未入力'))?></span><span class="resident-print-label">住所未入力</span><?php else:?><?=e($location)?><?php endif;?></span></h2>
   <div class="resident-grid">
    <?php foreach($group['people'] as $person):$age='—';if(!empty($person['date_of_birth']))try{$age=(string)(new DateTimeImmutable($person['date_of_birth']))->diff(new DateTimeImmutable('today'))->y;}catch(Throwable $ex){}$photoUrl=!empty($person['portrait_key'])?module_url('admin','employees',['portrait'=>(int)$person['id']]):'';?>
     <article class="resident-card">
      <div class="resident-photo" data-resident-field="photo"><?php if($photoUrl):?><img src="<?=e($photoUrl)?>" alt="" loading="lazy"><?php else:?><span>👤</span><?php endif;?></div>
      <div class="resident-info">
       <h3 data-resident-field="name"><?=e($person['full_name'])?></h3>
       <p class="resident-visa-type" data-resident-field="visa_type"><?=e($person['visa_type']?:'—')?></p>
       <dl>
        <div class="resident-field" data-resident-field="arrival"><dt><span class="resident-screen-label"><?=e($tr('Nhập cảnh','入国日'))?></span><span class="resident-print-label">入国日</span></dt><dd><?=e($person['arrival_date']?:$person['start_date']?:'—')?></dd></div>
        <div class="resident-field" data-resident-field="birth"><dt><span class="resident-screen-label"><?=e($tr('Ngày sinh / Tuổi','生年月日・年齢'))?></span><span class="resident-print-label">生年月日・年齢</span></dt><dd><?=e($person['date_of_birth']?:'—')?><?php if($age!=='—'):?> <span class="resident-screen-label">(<?=e($age.$tr(' tuổi','歳'))?>)</span><span class="resident-print-label">(<?=e($age)?>歳)</span><?php endif;?></dd></div>
        <div class="resident-field" data-resident-field="expiry"><dt><span class="resident-screen-label"><?=e($tr('Hạn dự kiến','期限予定'))?></span><span class="resident-print-label">期限予定</span></dt><dd><?=e($person['expected_expiry']?:'—')?></dd></div>
        <div class="resident-field" data-resident-field="visa"><dt><span class="resident-screen-label"><?=e($tr('Hạn visa','在留期限'))?></span><span class="resident-print-label">在留期限</span></dt><dd><?=e($person['visa_expiry']?:'—')?></dd></div>
       </dl>
      </div>
      <footer><a href="<?=e(module_url('admin','employees',['detail'=>(int)$person['id']]))?>"><?=e($tr('Hồ sơ','プロフィール'))?></a></footer>
     </article>
    <?php endforeach;?>
   </div>
  </section>
 <?php endforeach;?>
 <?php if(!$rows):?><div class="resident-empty"><?=e($tr('Không có lao động phù hợp bộ lọc.','条件に合う労働者がいません。'))?></div><?php endif;?>
 <?php if($pageCount>1):?><nav class="resident-pagination" aria-label="<?=e($tr('Phân trang','ページ送り'))?>"><?php if($page>1):?><a class="button-plain" href="<?=e(module_url('admin','resident_directory',['company'=>$companyId,'work'=>$workFilter,'per_page'=>$perPage,'page'=>$page-1]))?>">← <?=e($tr('Trang trước','前へ'))?></a><?php endif;?><span><?=e($tr('Trang','ページ'))?> <?=$page?> / <?=$pageCount?></span><?php if($page<$pageCount):?><a class="button-plain" href="<?=e(module_url('admin','resident_directory',['company'=>$companyId,'work'=>$workFilter,'per_page'=>$perPage,'page'=>$page+1]))?>"><?=e($tr('Trang sau','次へ'))?> →</a><?php endif;?></nav><?php endif;?></section>
</div>
<script>(()=>{const root=document.querySelector('.resident-page');if(!root)return;root.querySelectorAll('[data-resident-panel-toggle]').forEach(button=>{const panel=document.getElementById(button.dataset.residentPanelToggle);if(!panel)return;button.addEventListener('click',()=>{panel.hidden=!panel.hidden;button.setAttribute('aria-expanded',panel.hidden?'false':'true');});});root.querySelectorAll('[data-resident-toggle]').forEach(input=>{const field=input.dataset.residentToggle;const apply=()=>root.querySelectorAll('[data-resident-field="'+field+'"]').forEach(node=>node.hidden=!input.checked);input.addEventListener('change',apply);apply();});})();</script>
<?php admin_end(); ?>
