<?php
declare(strict_types=1);

function cvr_is_admin(array $actor):bool {return hrm_normalize_role((string)($actor['role']??''))==='admin';}
function cvr_working(string $status):bool {
    $status=trim($status);$status=function_exists('mb_strtolower')?mb_strtolower($status,'UTF-8'):strtolower($status);
    return in_array($status,['có','đang làm việc','在職','在職中','就業中','active','working','yes','true','1'],true);
}
function cvr_report_date(?string $date,string $language='ja'):string {
    $date=trim((string)$date);if($date===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return cvr_text('unregistered',$language);
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $parsed&&$parsed->format('Y-m-d')===$date?$parsed->format('Y/m/d'):cvr_text('unregistered',$language);
}
function cvr_text(string $key,string $language='ja'):string {
    static $labels=[
        'report_title'=>['企業訪問前確認レポート','Báo cáo trước khi thăm công ty'],
        'summary'=>['概要','Tóm tắt'], 'detailed'=>['詳細','Chi tiết'], 'company_info'=>['企業情報','Thông tin công ty'],
        'workforce'=>['労働者の状況','Tình hình lao động'], 'workers'=>['名簿','Danh sách lao động'],
        'alerts'=>['要確認事項','Các mục cần xác nhận'], 'visit_notes'=>['訪問時の確認メモ','Nội dung xác nhận và ghi chú khi thăm'],
        'company'=>['企業名','Tên công ty'], 'area'=>['所在地・地域','Khu vực / địa chỉ đã đăng ký'],
        'company_contact'=>['企業担当者','Người phụ trách phía công ty'], 'company_phone'=>['連絡先','Số liên lạc'],
        'esco_contact'=>['ESCO担当者','Người phụ trách ESCO'], 'visit_date'=>['訪問予定日','Ngày dự kiến thăm'],
        'created_at'=>['作成日時','Ngày giờ lập'], 'last_management_date'=>['直近の管理記録日','Ngày ghi nhận quản lý gần nhất'],
        'active_total'=>['在職者数','Số lao động đang làm việc'], 'incoming_count'=>['入国待ち','Chờ nhập cảnh'], 'trainee_count'=>['技能実習','Thực tập sinh kỹ năng'],
        'specified_count'=>['特定技能','Kỹ năng đặc định'],
        'missing_visa'=>['在留期限未登録','Chưa đăng ký hạn lưu trú'], 'expired_visa'=>['在留期限超過','Đã quá hạn lưu trú'],
        'visa_urgent'=>['在留期限が近い','Sắp hết hạn lưu trú'], 'resignation_soon'=>['退職予定日が近い','Sắp đến ngày nghỉ việc dự kiến'],
        'return_soon'=>['帰国予定あり','Có lịch về nước'], 'profile_incomplete'=>['プロフィール情報不足','Hồ sơ còn thiếu thông tin'],
        'name'=>['氏名','Họ và tên'], 'katakana'=>['カタカナ','Tên Katakana'], 'employee_code'=>['プロフィールID','Mã hồ sơ'],
        'group'=>['グループ','Nhóm'], 'visa_type'=>['在留資格','Tư cách lưu trú'], 'arrival_date'=>['入国日','Ngày nhập cảnh'],
        'visa_expiry'=>['在留期限','Hạn lưu trú'], 'planned_end'=>['退職予定日','Ngày nghỉ việc dự kiến'],
        'status'=>['状況','Tình trạng'], 'employed'=>['在職中','Đang làm việc'], 'days_left'=>['残り日数','Số ngày còn lại'],
        'expired'=>['期限超過','Đã quá hạn'], 'days'=>['日','ngày'], 'unregistered'=>['未登録','Chưa đăng ký'],
        'no_alerts'=>['現在、確認が必要な項目はありません。','Hiện chưa có mục cần xác nhận.'],
        'check_company'=>['企業に確認する内容','Nội dung cần xác nhận với công ty'],
        'check_workers'=>['労働者に確認する内容','Nội dung cần xác nhận với người lao động'],
        'company_requests'=>['企業からの意見・要望','Ý kiến hoặc yêu cầu từ công ty'],
        'followup'=>['訪問後の対応・期限','Công việc sau chuyến thăm / hạn xử lý'],
        'page'=>['ページ','Trang'], 'prepared_by'=>['作成者','Người lập'],
        'no_worker'=>['対象となる在職者はいません。','Không có lao động đang làm việc phù hợp.'],
        'report_number'=>['レポート番号','Mã báo cáo'], 'language_ja'=>['日本語','Tiếng Nhật'],
        'language_vi'=>['ベトナム語','Tiếng Việt'], 'language_bi'=>['日越併記','Song ngữ Nhật–Việt'],
        'notes_mapping'=>['データ項目に関する注意','Lưu ý về mapping dữ liệu'],
        'note_area'=>['企業マスターには地域のみ登録されています。番地・建物名の項目はありません。','Danh mục công ty hiện chỉ có trường khu vực, chưa có trường địa chỉ chi tiết.'],
        'note_contract'=>['契約終了日の項目はありません。登録済みの場合のみ退職予定日を表示し、契約終了アラートは推測しません。','Chưa có trường ngày kết thúc hợp đồng. Chỉ hiển thị ngày nghỉ việc đã đăng ký và không tự suy đoán cảnh báo hết hợp đồng.'],
        'note_last_visit'=>['過去の訪問履歴はありません。管理記録がある場合は訪問日ではなく直近の管理記録日として表示します。','Chưa có lịch sử thăm riêng. Nếu có dữ liệu, hệ thống hiển thị ngày ghi nhận quản lý gần nhất, không coi đó là ngày thăm.'],
        'planned_return_date'=>['帰国予定日','Ngày dự kiến về nước'], 'purpose'=>['目的','Mục đích'], 'ticket'=>['航空券','Đặt vé'],
        'booked'=>['予約済み','Đã đặt vé'], 'not_booked'=>['未予約','Chưa đặt vé'],
    ];
    $pair=$labels[$key]??[$key,$key];if($language==='vi')return $pair[1];if($language==='bi')return $pair[0].' / '.$pair[1];return $pair[0];
}
function cvr_company(PDO $pdo,int $id,array $actor):?array {
    $sql='SELECT c.id,c.name,c.area,c.contact,c.contact_person_id,cp.name AS contact_name,cp.phone AS contact_phone,cp.user_id AS assigned_user_id,u.display_name AS assigned_user_name FROM mg_companies c LEFT JOIN mg_company_contacts cp ON cp.id=c.contact_person_id LEFT JOIN mg_users u ON u.id=cp.user_id WHERE c.id=?';
    $params=[$id];if(!cvr_is_admin($actor)){$sql.=' AND cp.user_id=?';$params[]=(int)$actor['id'];}
    $sql.=' LIMIT 1';$q=$pdo->prepare($sql);$q->execute($params);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:null;
}
function cvr_staff_options(PDO $pdo,array $actor):array {
    if(!cvr_is_admin($actor))return [['id'=>(int)$actor['id'],'display_name'=>(string)($actor['display_name']??'')]];
    return $pdo->query("SELECT id,display_name FROM mg_users WHERE role IN ('admin','super_mod','mod') AND is_active=1 AND username NOT LIKE '~deleted~%' ORDER BY display_name,id")->fetchAll(PDO::FETCH_ASSOC);
}
function cvr_company_workers(PDO $pdo,int $companyId):array {
    $q=$pdo->prepare('SELECT e.id,e.employee_code,e.full_name,e.visa_type,e.visa_expiry,e.work_status,p.katakana,p.group_number,p.arrival_date,p.expected_expiry,p.resignation_date FROM mg_employees e LEFT JOIN mg_employee_profile p ON p.employee_id=e.id WHERE e.company_id=? ORDER BY e.visa_expiry IS NULL,e.visa_expiry,e.full_name,e.id');$q->execute([$companyId]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function cvr_workers(PDO $pdo,int $companyId):array {
    return array_values(array_filter(cvr_company_workers($pdo,$companyId),static fn(array $row):bool=>cvr_working((string)($row['work_status']??''))));
}
function cvr_build_snapshot(PDO $pdo,array $company,array $actor,array $input):array {
    $language=(string)$input['language'];$warn=(int)$input['warning_days'];$urgent=(int)$input['urgent_days'];$companyWorkers=cvr_company_workers($pdo,(int)$company['id']);
    $now=new DateTimeImmutable('now',new DateTimeZone((string)site_setting('timezone','Asia/Tokyo')));$today=$now->format('Y-m-d');$workers=array_values(array_filter($companyWorkers,static fn(array $row):bool=>cvr_working((string)($row['work_status']??''))));$incomingWorkers=array_values(array_filter($companyWorkers,static function(array $row)use($today):bool{$arrival=trim((string)($row['arrival_date']??''));return !cvr_working((string)($row['work_status']??''))&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$arrival)===1&&$arrival>$today;}));$summary=['active_total'=>count($workers),'incoming_count'=>count($incomingWorkers),'trainee_count'=>0,'specified_count'=>0];$alerts=[];$returnByEmployee=[];
    foreach($workers as $worker){$visa=(string)($worker['visa_type']??'');if(preg_match('/技能実習|実習|thực tập sinh|trainee|tts/i',$visa))$summary['trainee_count']++;elseif(preg_match('/特定技能|tokutei|kỹ năng đặc định/i',$visa))$summary['specified_count']++;
        $missing=[];foreach(['visa_type','arrival_date','visa_expiry'] as $field)if(trim((string)($worker[$field]??''))==='')$missing[]=$field;
        if($missing)$alerts[]=['kind'=>'profile_incomplete','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>'','detail'=>implode(', ',$missing),'severity'=>'notice'];
        $expiry=trim((string)($worker['visa_expiry']??''));if($expiry!==''){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$expiry);if($date&&$date->format('Y-m-d')===$expiry){$days=(int)$now->setTime(0,0)->diff($date)->format('%r%a');if($days<0)$alerts[]=['kind'=>'expired_visa','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>$expiry,'detail'=>(string)abs($days),'severity'=>'danger'];elseif($days<=$urgent)$alerts[]=['kind'=>'visa_urgent','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>$expiry,'detail'=>(string)$days,'severity'=>'danger'];elseif($days<=$warn)$alerts[]=['kind'=>'visa_urgent','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>$expiry,'detail'=>(string)$days,'severity'=>'warning'];}}
        $resign=trim((string)($worker['resignation_date']??''));if($resign!==''&&$resign>=$today&&$resign<=$now->modify('+'.$warn.' days')->format('Y-m-d'))$alerts[]=['kind'=>'resignation_soon','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>$resign,'detail'=>'','severity'=>'warning'];
        $returnByEmployee[(int)$worker['id']]=$worker;
    }
    $tripTable=false;try{$tripTable=$pdo->query("SHOW TABLES LIKE 'mg_employee_return_trips'")->fetchColumn();}catch(Throwable $ignored){}
    if($tripTable){$trips=$pdo->prepare('SELECT employee_id,departure_date,purpose,purpose_other,ticket_booked FROM mg_employee_return_trips WHERE company_id=? AND departure_date>=? ORDER BY departure_date,id');$trips->execute([(int)$company['id'],$today]);foreach($trips->fetchAll(PDO::FETCH_ASSOC) as $trip){$worker=$returnByEmployee[(int)$trip['employee_id']]??null;if(!$worker)continue;$alerts[]=['kind'=>'return_soon','employee'=>(string)$worker['full_name'],'employee_code'=>cvr_employee_code($worker),'date'=>(string)$trip['departure_date'],'detail'=>(string)$trip['purpose'].((string)$trip['purpose_other']!==''?' · '.$trip['purpose_other']:''),'ticket'=>(int)$trip['ticket_booked']===1,'severity'=>'notice'];}}
    $lastManagementDate=null;try{$q=$pdo->prepare('SELECT MAX(consultation_date) FROM mg_management_records WHERE company_id=? AND COALESCE(is_demo,0)=0');$q->execute([(int)$company['id']]);$value=$q->fetchColumn();if(is_string($value)&&$value!=='')$lastManagementDate=$value;}catch(Throwable $ignored){}
    $escoName='';$responsible=(int)$input['responsible_user_id'];if($responsible===(int)$actor['id'])$escoName=(string)($actor['display_name']??'');else{$q=$pdo->prepare("SELECT display_name FROM mg_users WHERE id=? AND role IN ('admin','super_mod','mod') AND is_active=1 AND username NOT LIKE '~deleted~%' LIMIT 1");$q->execute([$responsible]);$escoName=(string)($q->fetchColumn()?:'');}
    return ['schema_version'=>2,'company'=>['id'=>(int)$company['id'],'name'=>(string)$company['name'],'area'=>(string)($company['area']??''),'company_contact'=>(string)($company['contact_name']?:($company['contact']??'')),'company_phone'=>(string)($company['contact_phone']??''),'esco_contact'=>$escoName],'visit_date'=>(string)$input['visit_date'],'generated_at'=>$now->format('Y-m-d H:i:s'),'prepared_by'=>(string)($actor['display_name']??''),'report_type'=>(string)$input['report_type'],'language'=>$language,'warning_days'=>$warn,'urgent_days'=>$urgent,'sections'=>array_values($input['sections']),'summary'=>$summary,'last_management_date'=>$lastManagementDate,'workers'=>$workers,'alerts'=>$alerts,'today'=>$today];
}
function cvr_employee_code(array $worker):string {return trim((string)($worker['employee_code']??''))?:sprintf('ESCO-%04d',(int)($worker['id']??0));}
function cvr_log(PDO $pdo,int $reportId,int $actorId,string $event):void {
    try{$pdo->prepare('INSERT INTO mg_company_visit_report_access(report_id,actor_user_id,event_type) VALUES(?,?,?)')->execute([$reportId,$actorId,$event]);}
    catch(Throwable $ex){error_log('Company visit report access log: '.$ex->getMessage());}
}
