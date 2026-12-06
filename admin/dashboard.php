<?php
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/announcements.php';

$isJa=lang()==='ja';
$dashText=static fn(string $vi,string $ja):string=>$isJa?$ja:$vi;
$role=(string)($admin['role']??'');
$workingSql="LOWER(TRIM(COALESCE(work_status,''))) NOT IN ('không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false')";
if(!isset($_GET['employee_lookup'])&&hrm_effective_theme()==='anmirai'){require __DIR__.'/dashboard_anmirai.php';exit;}

// Read-only endpoint used by the dashboard's quick employee lookup dialog.
if(isset($_GET['employee_lookup'])){
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    try{
        $term=trim((string)($_GET['q']??''));
        if(char_len($term)>100)$term=function_exists('mb_substr')?mb_substr($term,0,100,'UTF-8'):substr($term,0,100);
        if($term===''){echo json_encode(['ok'=>true,'items'=>[]],JSON_UNESCAPED_UNICODE);exit;}
        $like='%'.$term.'%';
        $sql="SELECT e.id,e.employee_code,e.full_name,e.visa_type,e.visa_expiry,e.date_of_birth,e.phone,e.work_status,e.gender AS legacy_gender,
                    c.name AS company_name,p.katakana,p.gender,p.group_number,p.arrival_date,p.expected_expiry,p.dispatch_company_id,p.address_text,p.room_number,p.resignation_date,p.sbi_number,p.jlpt_level,p.note,p.portrait_key,
                    dc.name AS dispatch_company_name,
                    u.username AS account_username,u.is_active AS account_active
              FROM mg_employees e
              LEFT JOIN mg_companies c ON c.id=e.company_id
              LEFT JOIN mg_employee_profile p ON p.employee_id=e.id
              LEFT JOIN mg_dispatch_companies dc ON dc.id=p.dispatch_company_id
              LEFT JOIN (SELECT employee_id,MAX(id) AS account_id FROM mg_users WHERE role='user' AND employee_id IS NOT NULL GROUP BY employee_id) ua ON ua.employee_id=e.id
              LEFT JOIN mg_users u ON u.id=ua.account_id
              WHERE e.full_name LIKE ? OR COALESCE(p.katakana,'') LIKE ? OR COALESCE(e.employee_code,'') LIKE ? OR CONCAT('ESCO-',LPAD(e.id,4,'0')) LIKE ? OR CAST(e.id AS CHAR)=?
              ORDER BY CASE WHEN e.employee_code=? OR CONCAT('ESCO-',LPAD(e.id,4,'0'))=? THEN 0 WHEN e.full_name=? THEN 1 ELSE 2 END,e.full_name,e.id DESC LIMIT 15";
        $stmt=$pdo->prepare($sql);$stmt->execute([$like,$like,$like,$like,$term,$term,$term,$term]);
        $items=[];
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){
            $id=(int)$row['id'];$work=strtolower(trim((string)($row['work_status']??'')));
            $active=!in_array($work,['không','đã nghỉ việc','đã nghỉ','nghỉ việc','retired','inactive','退職','退職済','0','no','false'],true);
            $gender=trim((string)(($row['gender']??'')?:($row['legacy_gender']??'')));
            $address=trim((string)($row['address_text']??''));$room=trim((string)($row['room_number']??''));
            if($room!==''&&$address!==''&&!str_ends_with($address,$room))$address=trim($address.' '.$room);elseif($address===''&&$room!=='')$address=$room;
            $items[]=[
                'id'=>$id,'code'=>sprintf('ESCO-%04d',$id),
                'name'=>(string)($row['full_name']??''),'katakana'=>(string)($row['katakana']??''),
                'company'=>(string)($row['company_name']??''),'visa'=>(string)($row['visa_type']??''),
                'visa_expiry'=>(string)($row['visa_expiry']??''),'birth'=>(string)($row['date_of_birth']??''),
                'gender'=>$gender,'phone'=>(string)($row['phone']??''),'work_status'=>$active?'active':'inactive',
                'group_number'=>(string)($row['group_number']??''),'arrival_date'=>(string)($row['arrival_date']??''),
                'expected_expiry'=>(string)($row['expected_expiry']??''),'dispatch_company'=>(string)($row['dispatch_company_name']??''),
                'resignation_date'=>(string)($row['resignation_date']??''),'sbi_number'=>(string)($row['sbi_number']??''),
                'jlpt'=>(string)($row['jlpt_level']??''),'address'=>$address,'note'=>(string)($row['note']??''),
                'account_username'=>(string)($row['account_username']??''),'account_active'=>$row['account_active']===null?null:(bool)$row['account_active'],
                'portrait'=>!empty($row['portrait_key'])?module_url('admin','employees',['portrait'=>$id]):'',
                'detail_url'=>module_url('admin','employees',['detail'=>$id])
            ];
        }
        echo json_encode(['ok'=>true,'items'=>$items],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);exit;
    }catch(Throwable $ex){error_log('dashboard employee lookup: '.$ex->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'message'=>$isJa?'検索を完了できませんでした。':'Không thể hoàn tất tra cứu.'],JSON_UNESCAPED_UNICODE);exit;}
}

$dashCount=static function(string $sql) use ($pdo):?int {
    try{return (int)$pdo->query($sql)->fetchColumn();}
    catch(Throwable $ex){error_log('dashboard statistic: '.$ex->getMessage());return null;}
};
$employees=$dashCount("SELECT COUNT(*) FROM mg_employees WHERE $workingSql")??0;
$totalEmployees=$dashCount('SELECT COUNT(*) FROM mg_employees')??0;
$expiringVisa=$dashCount("SELECT COUNT(*) FROM mg_employees WHERE visa_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND $workingSql")??0;
$companies=$dashCount("SELECT COUNT(*) FROM mg_companies WHERE LOWER(COALESCE(status,'')) NOT LIKE '%ngừng%' AND LOWER(COALESCE(status,'')) NOT LIKE '%không hoạt động%' AND LOWER(COALESCE(status,'')) NOT LIKE '%inactive%' AND LOWER(COALESCE(status,'')) NOT LIKE '%closed%' AND LOWER(COALESCE(status,'')) NOT LIKE '%停止%' AND LOWER(COALESCE(status,'')) NOT LIKE '%終了%'")??0;
$activeAccounts=$dashCount('SELECT COUNT(*) FROM mg_users WHERE is_active=1')??0;

$dashCanSee=static function(string $slug)use($role):bool{
    if(!preg_match('/^[a-z0-9_]+$/',$slug))return false;
    $metaFile=dirname(__DIR__).'/menu/meta/admin/'.$slug.'.php';
    if(!is_file($metaFile))return false;
    $meta=require $metaFile;
    return is_array($meta)&&in_array($role,(array)($meta['roles']??[]),true);
};
$moduleStats=[];
$addStat=static function(string $slug,string $label,string $sql,string $note,string $hrefSlug,array $hrefArgs=[])use(&$moduleStats,$dashCanSee,$dashCount):void{
    if(!$dashCanSee($slug))return;
    $value=$dashCount($sql);
    if($value===null)return;
    $moduleStats[]=['slug'=>$slug,'label'=>$label,'value'=>$value,'note'=>$note,'href'=>module_url('admin',$hrefSlug,$hrefArgs)];
};

$addStat('employees',$dashText('Hồ sơ lao động','労働者プロフィール'),"SELECT COUNT(*) FROM mg_employees WHERE visa_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND $workingSql",$dashText('Visa hết hạn trong 60 ngày tới','60日以内に在留期限を迎える人数'),'employees',['status'=>'active']);
$addStat('companies',$dashText('Doanh nghiệp','企業'),"SELECT COUNT(DISTINCT e.company_id) FROM mg_employees e JOIN mg_companies c ON c.id=e.company_id WHERE $workingSql",$dashText('Đang có lao động làm việc','在籍者がいる企業'),'companies');
$addStat('users',$dashText('Thành viên','メンバー'),"SELECT COUNT(*) FROM mg_users WHERE role='user' AND is_active=1 AND employee_id IS NULL",$dashText('Tài khoản hoạt động chưa liên kết hồ sơ','有効な未連携アカウント'),'users',['status'=>'unlinked']);
$addStat('tickets',$dashText('Yêu cầu liên lạc','お問い合わせ'),"SELECT COUNT(*) FROM mg_contact_tickets WHERE status IN ('new','in_progress')",$dashText('Đang chờ xử lý','未対応・対応中'),'tickets');
$addStat('fuyou',$dashText('Người phụng dưỡng','扶養家族'),"SELECT COUNT(*) FROM mg_fuyou_profiles",$dashText('Hồ sơ đang được quản lý','管理中のプロフィール'),'fuyou');
$addStat('announcements',$dashText('Quản lý thông báo','お知らせ'),"SELECT COUNT(*) FROM mg_announcements WHERE is_published=1",$dashText('Thông báo đang hiển thị','公開中のお知らせ'),'announcements');

$workStatuses=[];
try{$workStatuses=$pdo->query("SELECT COALESCE(NULLIF(TRIM(work_status),''),'—') AS label,COUNT(*) AS total FROM mg_employees GROUP BY COALESCE(NULLIF(TRIM(work_status),''),'—') ORDER BY total DESC,label LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);}catch(Throwable $ex){error_log('dashboard work status chart: '.$ex->getMessage());}
$recentAnnouncements=[];
if($dashCanSee('announcements')){try{$recentAnnouncements=announcement_published($pdo,5);}catch(Throwable $ex){error_log('dashboard announcements: '.$ex->getMessage());}}
$pendingSlugs=['employees','users','tickets'];
$pendingTasks=array_values(array_filter($moduleStats,static fn(array $item):bool=>in_array($item['slug'],$pendingSlugs,true)&&(int)$item['value']>0));
$pendingCount=count($pendingTasks);
$statusTotal=array_sum(array_map(static fn(array $item):int=>(int)$item['total'],$workStatuses));
$statusColors=['#1769e0','#12a879','#f59e0b','#8b5cf6','#ef476f','#0ea5a4'];$statusGradient=[];$cursor=0;
foreach($workStatuses as $index=>$status){$slice=$statusTotal>0?(int)round((int)$status['total']*100/$statusTotal):0;$end=min(100,$cursor+$slice);$statusGradient[]=$statusColors[$index%count($statusColors)].' '.$cursor.'% '.$end.'%';$cursor=$end;}
if($statusGradient&&$cursor<100)$statusGradient[count($statusGradient)-1]=preg_replace('/\s\d+(?:\.\d+)?%$/',' 100%',$statusGradient[count($statusGradient)-1]);

require __DIR__.'/_layout.php';admin_begin('dashboard','dashboard');
?>
<link rel="stylesheet" href="<?=e(url('assets/dashboard.css?v=0183'))?>">
<link rel="stylesheet" href="<?=e(url('assets/announcements.css?v=1'))?>">
<main class="admin-content esco-dashboard">
 <header class="esco-dashboard-heading"><div><span class="esco-dashboard-eyebrow"><?=e($dashText('AnMirai · QUẢN TRỊ','AnMirai · 管理'))?></span><h1><?=e(t('dashboard'))?></h1><p><?=e($dashText('Tình hình quản lý lao động và các công việc cần theo dõi.','労働者管理と確認が必要な業務の状況です。'))?></p></div><div class="esco-dashboard-heading-actions"><button type="button" class="esco-employee-lookup-launch" data-employee-lookup-open><span aria-hidden="true">⌕</span><?=e($dashText('Tra cứu nhanh lao động','労働者をすばやく検索'))?><kbd>Ctrl K</kbd></button><div class="esco-dashboard-today"><span aria-hidden="true">◷</span><div><strong><?=e(date('H:i'))?></strong><small><?=e(date('Y-m-d'))?></small></div></div></div></header>
 <section class="esco-welcome-banner"><div><p class="esco-dashboard-eyebrow"><?=e($dashText('TỔNG QUAN HỆ THỐNG','システム概要'))?></p><h2><?=e($dashText('Chào mừng trở lại, ','お帰りなさい、').(string)($admin['display_name']??$admin['username']??''))?> <span aria-hidden="true">👋</span></h2><p><?=e(sprintf($dashText('Hiện có %d nhóm công việc cần xử lý và %d hồ sơ sắp đến hạn visa.','現在%d件の対応業務と%d件の在留期限が近いプロフィールがあります。'),$pendingCount,$expiringVisa))?></p></div><div class="esco-welcome-mark" aria-hidden="true">AnMirai</div></section>
 <section class="esco-dashboard-kpis" aria-label="<?=e($dashText('Chỉ số chính','主要指標'))?>">
  <a class="esco-kpi" href="<?=e(module_url('admin','employees'))?>"><span class="esco-kpi-icon esco-blue">♙</span><span class="esco-kpi-copy"><small><?=e($dashText('Tổng lao động','労働者合計'))?></small><strong><?=number_format($totalEmployees)?></strong></span></a>
  <a class="esco-kpi" href="<?=e(module_url('admin','employees',['status'=>'active']))?>"><span class="esco-kpi-icon esco-green">▣</span><span class="esco-kpi-copy"><small><?=e($dashText('Đang làm việc','就業中'))?></small><strong><?=number_format($employees)?></strong></span></a>
  <a class="esco-kpi" href="<?=e(module_url('admin','employees',['status'=>'active']))?>"><span class="esco-kpi-icon esco-rose">▤</span><span class="esco-kpi-copy"><small><?=e($dashText('Sắp hết hạn visa','在留期限が近い'))?></small><strong><?=number_format($expiringVisa)?></strong><em><?=e($dashText('trong 60 ngày','60日以内'))?></em></span></a>
  <a class="esco-kpi" href="<?=e(module_url('admin','employees'))?>"><span class="esco-kpi-icon esco-violet">▦</span><span class="esco-kpi-copy"><small><?=e($dashText('Doanh nghiệp có lao động','労働者が所属する企業'))?></small><strong><?=number_format($companies)?></strong></span></a>
  <a class="esco-kpi" href="<?=e(module_url('admin','users',['status'=>'active']))?>"><span class="esco-kpi-icon esco-cyan">♟</span><span class="esco-kpi-copy"><small><?=e($dashText('Tài khoản hoạt động','有効なアカウント'))?></small><strong><?=number_format($activeAccounts)?></strong></span></a>
 </section>
 <div class="esco-dashboard-grid esco-dashboard-main-grid">
  <section class="esco-dash-card esco-dash-status"><header><div><h2><?=e($dashText('Tình trạng lao động','労働者の状況'))?></h2><p><?=e($dashText('Phân bố theo trạng thái hồ sơ hiện tại','現在のプロフィール状態別'))?></p></div><a href="<?=e(module_url('admin','employees'))?>"><?=e($dashText('Danh sách →','一覧 →'))?></a></header>
   <?php if($statusTotal>0):?><div class="esco-donut-area"><div class="esco-donut" style="--esco-donut:conic-gradient(<?=e(implode(',',$statusGradient))?>)"><div><strong><?=number_format($statusTotal)?></strong><span><?=e($dashText('Lao động','労働者'))?></span></div></div><ul><?php foreach($workStatuses as $index=>$status):$label=$isJa?(string)$status['label']:(string)$status['label'];$pct=(int)round((int)$status['total']*100/$statusTotal);?><li><i style="--esco-dot:<?=e($statusColors[$index%count($statusColors)])?>"></i><span><?=e($label)?></span><strong><?=number_format((int)$status['total'])?></strong><small><?=e($pct.'%')?></small></li><?php endforeach;?></ul></div><?php else:?><p class="esco-dash-empty"><?=e($dashText('Chưa có dữ liệu lao động.','労働者データがありません。'))?></p><?php endif;?>
  </section>
  <section class="esco-dash-card esco-dash-tasks"><header><div><h2><?=e($dashText('Công việc cần xử lý','対応が必要な業務'))?> <span>(<?=number_format($pendingCount)?>)</span></h2><p><?=e($dashText('Các mục đang chờ hoặc chưa hoàn tất','未対応または未完了の項目'))?></p></div></header><div class="esco-task-list"><?php foreach(array_slice($pendingTasks,0,7) as $index=>$item):?><a href="<?=e($item['href'])?>"><span class="esco-task-icon esco-task-<?=($index%5)+1?>" aria-hidden="true"><?=['!','◷','▤','↗','＋'][$index%5]?></span><span><strong><?=e($item['label'])?></strong><small><?=e($item['note'])?></small></span><b><?=number_format((int)$item['value'])?></b></a><?php endforeach;?><?php if(!$pendingTasks):?><p class="esco-dash-empty"><?=e($dashText('Hiện không có mục nào cần xử lý.','現在、対応が必要な項目はありません。'))?></p><?php endif;?></div></section>
  
  <section class="esco-dash-card esco-dash-notices"><header><div><h2><?=e($dashText('Thông báo mới','最新のお知らせ'))?></h2><p><?=e($dashText('5 thông báo mới nhất','最新5件'))?></p></div><?php if($dashCanSee('announcements')):?><a href="<?=e(module_url('admin','announcements'))?>"><?=e($dashText('Quản lý →','管理 →'))?></a><?php endif;?></header><div class="esco-notice-list"><?php foreach($recentAnnouncements as $notice):?><a href="<?=e(module_url('public','news',['id'=>(int)$notice['id']]))?>"><span class="esco-notice-icon" style="--announcement-color:<?=e(announcement_safe_color((string)$notice['category_color']))?>" aria-hidden="true">♧</span><div><strong><?=e($isJa?$notice['title_ja']:$notice['title_vi'])?></strong><small><?=e(announcement_date($notice))?> · <?=e(announcement_category_label((string)$notice['category_type'],(string)$notice['category_name_vi'],(string)$notice['category_name_ja']))?></small></div></a><?php endforeach;?><?php if(!$recentAnnouncements):?><p class="esco-dash-empty"><?=e($dashText('Chưa có thông báo mới.','新しいお知らせはありません。'))?></p><?php endif;?></div></section>
 </div>
 <?php if($moduleStats):?><section class="esco-dash-modules"><header><div><h2><?=e($dashText('Tình hình theo mô-đun','モジュール別の状況'))?></h2><p><?=e($dashText('Số liệu được lấy trực tiếp từ các mô-đun bạn có quyền xem.','閲覧権限のあるモジュールから取得した現在の件数です。'))?></p></div></header><div class="esco-module-grid"><?php foreach($moduleStats as $item):?><a href="<?=e($item['href'])?>"><span><?=e($item['label'])?></span><strong><?=number_format((int)$item['value'])?></strong><small><?=e($item['note'])?></small></a><?php endforeach;?></div></section><?php endif;?>
</main>
<div class="esco-employee-lookup" id="escoEmployeeLookup" data-endpoint="<?=e(module_url('admin','dashboard',['employee_lookup'=>1]))?>" data-lang="<?=e(lang())?>" hidden>
 <div class="esco-employee-lookup-backdrop" data-employee-lookup-close></div>
 <section class="esco-employee-lookup-dialog" role="dialog" aria-modal="true" aria-labelledby="escoLookupTitle" aria-describedby="escoLookupHelp">
  <header class="esco-employee-lookup-head"><div><h2 id="escoLookupTitle"><?=e($dashText('Tra cứu nhanh hồ sơ lao động','労働者プロフィールのクイック検索'))?></h2><p id="escoLookupHelp"><?=e($dashText('Tìm theo mã hồ sơ, họ tên hoặc tên Katakana.','プロフィールID、氏名またはカタカナで検索できます。'))?></p></div><button type="button" class="esco-employee-lookup-close" data-employee-lookup-close aria-label="<?=e($dashText('Đóng','閉じる'))?>">×</button></header>
  <div class="esco-employee-lookup-search"><label for="escoEmployeeLookupInput"><?=e($dashText('Mã hồ sơ hoặc tên người lao động','プロフィールIDまたは氏名'))?></label><div class="esco-employee-lookup-input"><span aria-hidden="true">⌕</span><input id="escoEmployeeLookupInput" type="search" autocomplete="off" maxlength="100" placeholder="<?=e($dashText('Ví dụ: ESCO-0098, Nguyễn Văn A','例：ESCO-0098、氏名'))?>"><kbd>ESC</kbd></div><p class="esco-employee-lookup-status" id="escoEmployeeLookupStatus" role="status" aria-live="polite"></p></div>
  <div class="esco-employee-lookup-results" id="escoEmployeeLookupResults" aria-label="<?=e($dashText('Kết quả tìm kiếm','検索結果'))?>"></div>
  <section class="esco-employee-lookup-detail" id="escoEmployeeLookupDetail" hidden>
   <button type="button" class="esco-employee-lookup-back" id="escoEmployeeLookupBack">← <?=e($dashText('Quay lại kết quả','検索結果に戻る'))?></button>
   <div class="esco-employee-lookup-person"><div class="esco-employee-lookup-photo" id="escoEmployeeLookupPhoto"></div><div class="esco-employee-lookup-identity"><h3 id="escoEmployeeLookupName"></h3><p id="escoEmployeeLookupKana"></p><div id="escoEmployeeLookupBadges" class="esco-employee-lookup-badges"></div></div><div class="esco-employee-lookup-company"><small><?=e($dashText('Doanh nghiệp','企業'))?></small><strong id="escoEmployeeLookupCompany"></strong></div></div>
   <div class="esco-employee-lookup-groups" id="escoEmployeeLookupGroups"></div>
   <footer class="esco-employee-lookup-foot"><span><?=e($dashText('Thông tin chỉ hiển thị cho người có quyền quản lý.','管理権限のあるユーザーのみ閲覧できます。'))?></span><a class="button-main" id="escoEmployeeLookupOpenProfile" href="#"><?=e($dashText('Mở hồ sơ chi tiết','プロフィール詳細を開く'))?> →</a></footer>
  </section>
 </section>
</div>
<script src="<?=e(url('assets/dashboard-employee-lookup.js?v=0179'))?>" defer></script>
<?php admin_end(); ?>



