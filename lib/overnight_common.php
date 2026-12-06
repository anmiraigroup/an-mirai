<?php
declare(strict_types=1);
/** 外泊届 shared rules. Does not expose private request data to guests. */
function ov_db():PDO { return db(); }
function ov_allowed_statuses():array { return ['pending','invalid','done','archived']; }
function ov_status_label(string $status):string { return t('ov_status_'.$status); }
/** Resolve legacy requests through an exact company name without modifying old rows. */
function ov_company_join_sql(string $alias='r'):string {
    return ' LEFT JOIN mg_companies oc ON oc.id=COALESCE('.$alias.'.company_id,(SELECT MIN(c2.id) FROM mg_companies c2 WHERE c2.name='.$alias.'.company_name)) LEFT JOIN mg_company_contacts op ON op.id=oc.contact_person_id ';
}
function ov_company_choices():array {
    return ov_db()->query('SELECT c.id,c.name,p.name AS manager_name FROM mg_companies c LEFT JOIN mg_company_contacts p ON p.id=c.contact_person_id ORDER BY c.display_order,c.id')->fetchAll(PDO::FETCH_ASSOC);
}
function ov_review_payload():array {
    $status=(string)($_POST['status']??'');
    if(!in_array($status,ov_allowed_statuses(),true))throw new RuntimeException(t('invalid_data'));
    $note=ov_input('review_note',800);
    if($status==='invalid' && $note==='')throw new RuntimeException(t('ov_review_note_required'));
    return [$status,$status==='invalid'?$note:null];
}
function ov_options(string $kind,bool $activeOnly=true):array {
    if(!in_array($kind,['reason','place','manager'],true))return [];
    $sql='SELECT id,kind,label_ja,label_vi,is_active,sort_order FROM mg_overnight_options WHERE kind=?'.($activeOnly?' AND is_active=1':'').' ORDER BY sort_order,id';
    $stmt=ov_db()->prepare($sql);$stmt->execute([$kind]);return $stmt->fetchAll();
}
function ov_lookup_label(array $options,int $id,string $language):string {
    foreach($options as $o)if((int)$o['id']===$id)return (string)$o[$language==='ja'?'label_ja':'label_vi'];
    return '';
}
function ov_employee(int $employeeId):?array {
    if($employeeId<1)return null;
    $q=ov_db()->prepare('SELECT e.id,e.full_name,e.company_id,c.name AS company_name,p.arrival_date,cc.name AS manager_name FROM mg_employees e LEFT JOIN mg_employee_profile p ON p.employee_id=e.id LEFT JOIN mg_companies c ON e.company_id=c.id LEFT JOIN mg_company_contacts cc ON cc.id=c.contact_person_id WHERE e.id=?');
    $q->execute([$employeeId]);return $q->fetch()?:null;
}
function ov_employee_for_user(int $userId):?array {
    if($userId<1)return null;
    $q=ov_db()->prepare('SELECT e.id,e.full_name,e.company_id,c.name AS company_name,p.arrival_date,cc.name AS manager_name FROM mg_users u JOIN mg_employees e ON e.id=u.employee_id LEFT JOIN mg_employee_profile p ON p.employee_id=e.id LEFT JOIN mg_companies c ON c.id=e.company_id LEFT JOIN mg_company_contacts cc ON cc.id=c.contact_person_id WHERE u.id=? LIMIT 1');
    $q->execute([$userId]);return $q->fetch()?:null;
}
function ov_input(string $key,int $max=500):string {
    $v=trim((string)($_POST[$key]??''));
    if(char_len($v)>$max)throw new RuntimeException(t('ov_too_long'));
    return $v;
}
function ov_date(string $value,bool $required=true):?string {
    if($value===''){if($required)throw new RuntimeException(t('ov_required'));return null;}
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$dt||$dt->format('Y-m-d')!==$value)throw new RuntimeException(t('ov_invalid_date'));
    return $value;
}
function ov_form_values(bool $admin=false,int $employeeId=0,int $requestId=0):array {
    $reasonId=(int)($_POST['reason_id']??0);$placeId=(int)($_POST['place_id']??0);
    $lookup=ov_db()->prepare('SELECT id,kind,label_ja FROM mg_overnight_options WHERE id IN (?,?) AND is_active=1');
    $lookup->execute([$reasonId,$placeId]);$match=[];foreach($lookup as $row)$match[$row['kind']]=$row;
    $reason=$match['reason']['label_ja']??null;$place=$match['place']['label_ja']??null;
    if(!$reason||!$place)throw new RuntimeException(t('ov_choose_options'));
    $start=ov_date(ov_input('start_date',10));$end=ov_date(ov_input('end_date',10));
    if($end<$start)throw new RuntimeException(t('ov_invalid_range'));
    $userId=$admin?(int)($_POST['user_id']??0):(int)(user()['id']??0);
    $identity=$admin?ov_employee_for_user($userId):ov_employee($employeeId);
    if(!$identity&&$requestId>0){
        $old=ov_request($requestId);
        if($old){$identity=['id'=>0,'full_name'=>$old['employee_name'],'company_id'=>(int)($old['company_id']??0),'company_name'=>$old['company_name'],'manager_name'=>$old['manager_name']??'','arrival_date'=>$old['arrival_japan']??''];}
    }
    if(!$identity)throw new RuntimeException(t('ov_profile_required'));
    $companyId=(int)($identity['company_id']??0);$company=(string)($identity['company_name']??'');$manager=(string)($identity['manager_name']??'');
    if($companyId<1&&$company!==''){$legacyCompany=ov_db()->prepare('SELECT MIN(id) FROM mg_companies WHERE name=?');$legacyCompany->execute([$company]);$companyId=(int)$legacyCompany->fetchColumn();}
    $name=trim((string)($identity['full_name']??''));$arrive=ov_date((string)($identity['arrival_date']??''),false);
    if($companyId<1||$company===''||$name==='')throw new RuntimeException(t('ov_profile_required'));
    $address=ov_input('stay_address',500);$contact=ov_input('contact',200);$emergency=ov_input('emergency_contact',500);
    $reasonOther=ov_input('reason_other',300);$placeOther=ov_input('place_other',300);
    if($company===''||$name===''||$address===''||$contact===''||$emergency==='')throw new RuntimeException(t('ov_required'));
    $reasonNeedsOther=trim((string)$reason)==='その他';
    $placeNeedsOther=trim((string)$place)==='その他';
    if($reasonNeedsOther&&$reasonOther==='')throw new RuntimeException(t('ov_reason_other_required'));
    if($placeNeedsOther&&$placeOther==='')throw new RuntimeException(t('ov_place_other_required'));
    if(!$reasonNeedsOther)$reasonOther='';
    if(!$placeNeedsOther)$placeOther='';
    return ['company_id'=>$companyId,'company_name'=>$company,'manager_name'=>$manager,'employee_name'=>$name,'arrival_japan'=>$arrive,
        'reason_id'=>$reasonId,'reason_label'=>$reason,'reason_other'=>$reasonOther,'place_id'=>$placeId,'place_label'=>$place,
        'place_other'=>$placeOther,'stay_address'=>$address,'contact'=>$contact,'start_date'=>$start,'end_date'=>$end,
        'emergency_contact'=>$emergency];
}
function ov_save_request(array $data,int $userId,int $id=0,bool $admin=false):int {
    $db=ov_db();$columns=array_keys($data);
    if($id){
        $set=implode(',',array_map(static fn($column)=>'`'.$column.'`=?',$columns));
        $sql='UPDATE mg_overnight_requests SET '.$set.',updated_at=NOW()'.($admin?'':",status='pending',review_note=NULL").' WHERE id=?';
        $stmt=$db->prepare($sql);$stmt->execute([...array_values($data),$id]);return $id;
    }
    $fields=['user_id',...$columns];$sql='INSERT INTO mg_overnight_requests (`'.implode('`,`',$fields).'`) VALUES ('.implode(',',array_fill(0,count($fields),'?')).')';
    $stmt=$db->prepare($sql);$stmt->execute([$userId,...array_values($data)]);return (int)$db->lastInsertId();
}
function ov_request(int $id):?array {
    $stmt=ov_db()->prepare('SELECT * FROM mg_overnight_requests WHERE id=? LIMIT 1');$stmt->execute([$id]);return $stmt->fetch()?:null;
}
function ov_can_edit(array $row,bool $admin):bool {return $admin||in_array($row['status'],['pending','invalid'],true);}
function ov_valid_selection_ids(array $ids):array {
    $valid=[];
    foreach($ids as $id){$id=(int)$id;if($id>0 && !in_array($id,$valid,true))$valid[]=$id;}
    if(count($valid)>200)throw new RuntimeException(t('ov_too_many_exports'));
    return $valid;
}
function ov_get_selected(array $ids):array {
    if(!$ids)return [];
    $qs=implode(',',array_fill(0,count($ids),'?'));
    $stmt=ov_db()->prepare('SELECT * FROM mg_overnight_requests WHERE id IN ('.$qs.') ORDER BY company_name,employee_name,id');
    $stmt->execute($ids);return $stmt->fetchAll();
}
function ov_filename(string $name):string {
    $clean=trim(preg_replace('/[\\x00-\\x1F\\x7F\\/\\\\:*?"<>|]+/u','_',$name)??'');
    $clean=preg_replace('/\s+/u',' ',$clean)??'';
    return mb_substr_safe($clean!==''?$clean:'unknown',90);
}
function mb_substr_safe(string $text,int $max):string { return function_exists('mb_substr')?mb_substr($text,0,$max,'UTF-8'):substr($text,0,$max*4); }
function ov_group_by_company(array $rows):array {
    $groups=[];foreach($rows as $r){$key=(string)$r['company_name'];$groups[$key][]=$r;}
    return $groups;
}
function ov_str_is_admin():bool {return in_array(hrm_normalize_role((string)(user()['role']??'')),['admin','super_mod','mod'],true);}
function ov_public_guard():array {$u=must_login();if(!in_array($u['role'],['admin','super_mod','mod','user'],true)){http_response_code(403);exit(e(t('access_denied')));}return $u;}
