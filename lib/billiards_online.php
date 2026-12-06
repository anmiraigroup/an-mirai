<?php
if(!defined('ESCO_BILLIARDS_ONLINE')){http_response_code(404);exit;}
require_once __DIR__.'/site_runtime.php'; cms_maintenance_guard();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function pool_reply(array $body, int $status=200): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    exit;
}
if(!in_array((string)$who['role'],['user','member','admin'],true))pool_reply(['error'=>'forbidden'],403);
$id=(int)$who['id'];
$action=(string)($_GET['action']??'list');
$input=[];
if(!in_array($action,['list','state'],true)){
    if($_SERVER['REQUEST_METHOD']!=='POST')pool_reply(['error'=>'method'],405);
    if(!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))pool_reply(['error'=>'forbidden'],403);
    $input=json_decode(file_get_contents('php://input',false,null,0,16001),true);
    if(!is_array($input))pool_reply(['error'=>'invalid'],400);
}
session_write_close();
$pdo=db();
try{
    if($action==='list'){
        $sql="SELECT r.code, COALESCE(NULLIF(u.display_name,''),u.username) AS host
              FROM mg_billiards_rooms r JOIN mg_users u ON u.id=r.host_id
              WHERE r.closed=0 AND r.is_public=1 AND r.guest_id IS NULL
              AND r.updated_at >= NOW()-INTERVAL 20 MINUTE AND u.is_active=1
              ORDER BY r.updated_at DESC LIMIT 40";
        pool_reply(['rooms'=>$pdo->query($sql)->fetchAll()]);
    }
    if($action==='create'){
        $recent=$pdo->prepare('SELECT COUNT(*) FROM mg_billiards_rooms WHERE host_id=? AND updated_at>=NOW()-INTERVAL 20 MINUTE');
        $recent->execute([$id]);
        if((int)$recent->fetchColumn()>=20)pool_reply(['error'=>'limit'],429);
        $code=strtoupper(bin2hex(random_bytes(4)));
        $s=$pdo->prepare('INSERT INTO mg_billiards_rooms (code,host_id,is_public,timer_enabled) VALUES (?,?,?,?)');
        $s->execute([$code,$id,empty($input['private'])?1:0,($input['timerEnabled']??true)===false?0:1]);
        pool_reply(['code'=>$code]);
    }
    $code=strtoupper(trim((string)($_GET['code']??$input['code']??'')));
    if(!preg_match('/^[A-F0-9]{8}$/D',$code))pool_reply(['error'=>'invalid'],400);
    $pdo->beginTransaction();
    $s=$pdo->prepare('SELECT *, TIMESTAMPDIFF(MICROSECOND,NOW(3),turn_deadline) DIV 1000 AS turn_remaining FROM mg_billiards_rooms WHERE code=? FOR UPDATE');
    $s->execute([$code]);$room=$s->fetch();
    if(!$room || $room['closed'])pool_reply(['error'=>'missing'],404);
    $host=(int)$room['host_id']===$id;
    $guest=(int)$room['guest_id']===$id;
    if($action==='join'&&!$host&&!$guest){
        if($room['guest_id']!==null)pool_reply(['error'=>'full'],409);
        $pdo->prepare('UPDATE mg_billiards_rooms SET guest_id=?,turn_deadline=IF(timer_enabled=1,NOW(3)+INTERVAL 30 SECOND,NULL),revision=revision+1 WHERE code=?')->execute([$id,$code]);
        $pdo->commit();pool_reply(['code'=>$code]);
    }
    if(!$host&&!$guest)pool_reply(['error'=>'missing'],404);
    $slot=$host?0:1;
    if((bool)$room['timer_enabled']&&$room['guest_id']!==null&&$room['winner']===null&&$room['stroke']===null){
        if($room['turn_deadline']===null){
            $pdo->prepare('UPDATE mg_billiards_rooms SET turn_deadline=IF(timer_enabled=1,NOW(3)+INTERVAL 30 SECOND,NULL) WHERE code=?')->execute([$code]);
            $room['turn_remaining']=30000;
        }elseif((int)$room['turn_remaining']<=0){
            $room['turn_slot']=1-(int)$room['turn_slot'];
            $board=json_decode($room['board']??'null',true);
            if(is_array($board)){
                $board['current']=$room['turn_slot'];
                $room['board']=json_encode($board,JSON_THROW_ON_ERROR);
            }
            $pdo->prepare('UPDATE mg_billiards_rooms SET turn_slot=?,board=?,aim_x=NULL,aim_y=NULL,
                turn_deadline=IF(timer_enabled=1,NOW(3)+INTERVAL 30 SECOND,NULL),revision=revision+1 WHERE code=?')
                ->execute([$room['turn_slot'],$room['board'],$code]);
            ++$room['revision'];
            $room['aim_x']=$room['aim_y']=null;
            $room['turn_remaining']=30000;
            if(in_array($action,['aim','stroke','settle'],true)){
                $pdo->commit();
                pool_reply(['error'=>'expired'],409);
            }
        }
    }
    if($action==='state'||$action==='join'){
        $s=$pdo->prepare("SELECT id,COALESCE(NULLIF(display_name,''),username) AS name FROM mg_users WHERE id IN (?,?)");
        $s->execute([$room['host_id'],$room['guest_id']]);
        $names=array_column($s->fetchAll(),'name','id');
        $pdo->commit();
        pool_reply(['code'=>$code,'slot'=>$slot,'names'=>[$names[$room['host_id']]??'', $names[$room['guest_id']]??null],
            'timerEnabled'=>(bool)$room['timer_enabled'],'turnRemainingMs'=>max(0,(int)$room['turn_remaining']),
            'revision'=>(int)$room['revision'],'turn'=>(int)$room['turn_slot'],'winner'=>$room['winner']===null?null:(int)$room['winner'],
            'aim'=>$room['aim_x']===null?null:['x'=>(float)$room['aim_x'],'y'=>(float)$room['aim_y']],
            'board'=>json_decode($room['board']??'null',true),'stroke'=>json_decode($room['stroke']??'null',true),'rematch'=>(int)$room['rematch']]);
    }
    if($action==='leave'){
        $pdo->prepare('UPDATE mg_billiards_rooms SET closed=1 WHERE code=?')->execute([$code]);
    }elseif($action==='rematch'&&$room['winner']!==null){
        $votes=(int)$room['rematch'] | (1<<$slot);
        if($votes===3){
            $pdo->prepare('UPDATE mg_billiards_rooms SET board=NULL,stroke=NULL,aim_x=NULL,aim_y=NULL,winner=NULL,turn_slot=0,turn_deadline=IF(timer_enabled=1,NOW(3)+INTERVAL 30 SECOND,NULL),rematch=0,revision=revision+1 WHERE code=?')->execute([$code]);
        }else{
            $pdo->prepare('UPDATE mg_billiards_rooms SET rematch=? WHERE code=?')->execute([$votes,$code]);
        }
    }elseif($action==='aim'){
        if($room['guest_id']===null||$room['winner']!==null||$room['stroke']!==null||
            (int)$room['turn_slot']!==$slot||($input['revision']??null)!==(int)$room['revision'])
            pool_reply(['error'=>'conflict'],409);
        foreach(['x','y'] as $axis){
            $value=$input[$axis]??null;
            if(!(is_float($value)||is_int($value))||!is_finite($value)||abs($value)>5000)pool_reply(['error'=>'invalid'],400);
        }
        $pdo->prepare('UPDATE mg_billiards_rooms SET aim_x=?,aim_y=? WHERE code=?')
            ->execute([$input['x'],$input['y'],$code]);
    }elseif(in_array($action,['stroke','settle'],true)){
        if($room['guest_id']===null||$room['winner']!==null||(int)$room['turn_slot']!==$slot||
            ($input['revision']??null)!==(int)$room['revision'])pool_reply(['error'=>'conflict'],409);
        if($action==='stroke'&&$room['stroke']===null){
            $stroke=$input['stroke']??null;
            if(!is_array($stroke))pool_reply(['error'=>'invalid'],400);
            foreach(['x'=>1600,'y'=>900,'aimX'=>5000,'aimY'=>5000,'power'=>100,'spinX'=>1,'spinY'=>1] as $key=>$limit){
                $value=$stroke[$key]??null;
                if(!(is_int($value)||is_float($value))||!is_finite($value)||abs($value)>$limit)pool_reply(['error'=>'invalid'],400);
            }
            $pocket=$stroke['pocket']??-1;
            if(!is_int($pocket)||$pocket< -1||$pocket>5||$stroke['power']<0)pool_reply(['error'=>'invalid'],400);
            $pdo->prepare('UPDATE mg_billiards_rooms SET stroke=?,turn_deadline=NULL,revision=revision+1 WHERE code=?')->execute([json_encode($stroke),$code]);
        }elseif($action==='settle'&&$room['stroke']!==null){
            $board=$input['board']??null;
            $turn=$board['current']??null;
            if(!is_array($board)||!in_array($turn,[0,1],true)||!is_array($board['balls']??null)||count($board['balls'])!==16||
                !is_bool($board['ended']??null)||!is_bool($board['isBreak']??null)||!is_bool($board['placingCue']??null)||
                !is_array($board['groups']??null)||count($board['groups'])!==2||!is_array($board['captured']??null)||count($board['captured'])!==2)
                pool_reply(['error'=>'invalid'],400);
            foreach($board['balls'] as $ball){
                if(!is_array($ball)||!is_int($ball['number']??null)||$ball['number']<0||$ball['number']>15||
                    !is_numeric($ball['x']??null)||!is_numeric($ball['y']??null)||abs((float)$ball['x'])>1600||abs((float)$ball['y'])>900||
                    !is_bool($ball['onTable']??null))pool_reply(['error'=>'invalid'],400);
            }
            foreach($board['groups'] as $group)if(!in_array($group,[null,'solid','stripe'],true))pool_reply(['error'=>'invalid'],400);
            foreach($board['captured'] as $group){
                if(!is_array($group)||count($group)>15)pool_reply(['error'=>'invalid'],400);
                foreach($group as $ball)if(!is_int($ball)||$ball<1||$ball>15)pool_reply(['error'=>'invalid'],400);
            }
            $pdo->prepare('UPDATE mg_billiards_rooms SET board=?,turn_slot=?,winner=?,stroke=NULL,aim_x=NULL,aim_y=NULL,turn_deadline=IF(timer_enabled=1,NOW(3)+INTERVAL 30 SECOND,NULL),revision=revision+1 WHERE code=?')
                ->execute([json_encode($board),$turn,$board['ended']?$turn:null,$code]);
        }else pool_reply(['error'=>'conflict'],409);
    }else pool_reply(['error'=>'invalid'],400);
    $pdo->commit();
    pool_reply(['ok'=>true]);
}catch(Throwable $error){
    if($pdo->inTransaction())$pdo->rollBack();
    error_log('Billiards online: '.$error->getMessage());
    pool_reply(['error'=>'unavailable'],503);
}
