<?php
declare(strict_types=1);

function pl_t(string $vi,string $ja):string{
    return language_translate('paid_leave',$vi,lang()==='ja'?$ja:$vi);
}
function pl_date(string $value):?DateTimeImmutable{
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Tokyo'));
    return $d&&$d->format('Y-m-d')===$value?$d:null;
}
function pl_add_months(string $date,int $months):string{
    $d=pl_date($date);if(!$d)return $date;
    $target=$d->modify('first day of this month')->modify(($months>=0?'+':'').$months.' months');
    $day=min((int)$d->format('j'),(int)$target->format('t'));
    return $target->setDate((int)$target->format('Y'),(int)$target->format('n'),$day)->format('Y-m-d');
}
function pl_expiry(string $grantDate):string{return pl_add_months($grantDate,24) ? (new DateTimeImmutable(pl_add_months($grantDate,24)))->modify('-1 day')->format('Y-m-d') : $grantDate;}
function pl_statutory_days(array $profile,int $months):float{
    if($months<6)return 0.0;
    $general=[10,11,12,14,16,18,20];
    $days=(int)($profile['work_days_per_week']??5);$hours=(float)($profile['weekly_hours']??40);$annual=(int)($profile['annual_work_days']??0);
    if($hours>=30||$days>=5||$annual>=217)return (float)$general[min(6,max(0,(int)floor(($months-6)/12)))];
    $tiers=[
        4=>[7,8,9,10,12,13,15],
        3=>[5,6,6,8,9,10,11],
        2=>[3,4,4,5,6,6,7],
        1=>[1,2,2,2,3,3,3],
    ];
    if($annual>0){if($annual<48)return 0.0;$row=match(true){$annual<=72=>$tiers[1],$annual<=120=>$tiers[2],$annual<=168=>$tiers[3],default=>$tiers[4]};}
    else $row=$tiers[$days]??$general;
    return (float)$row[min(6,max(0,(int)floor(($months-6)/12)))];
}
function pl_service_months(string $start,string $date):int{
    $a=pl_date($start);$b=pl_date($date);if(!$a||!$b||$b<$a)return -1;
    $m=((int)$b->format('Y')-(int)$a->format('Y'))*12+(int)$b->format('n')-(int)$a->format('n');
    while($m>0&&pl_add_months($start,$m)>$date)$m--;
    while(pl_add_months($start,$m+1)<=$date)$m++;
    return $m;
}
function pl_expected_grants(array $profile,string $asOf,array $grants=[],int $limit=12):array{
    $start=(string)($profile['work_start_date']??'');$out=[];if(!pl_date($start)||!pl_date($asOf))return $out;
    $method=(string)($profile['grant_method']??'statutory');
    if($method==='company_fixed'){
        $month=max(1,min(12,(int)($profile['fixed_month']??4)));$day=max(1,min(31,(int)($profile['fixed_day']??1)));
        $candidate=new DateTimeImmutable(sprintf('%04d-%02d-01',(int)substr($asOf,0,4),$month));$day=min($day,(int)$candidate->format('t'));$candidate=$candidate->setDate((int)$candidate->format('Y'),$month,$day);
        if($candidate->format('Y-m-d')<=$asOf){$candidate=$candidate->modify('+1 year');$day=min((int)($profile['fixed_day']??1),(int)$candidate->format('t'));$candidate=$candidate->setDate((int)$candidate->format('Y'),$month,$day);}
        if($candidate->format('Y-m-d')<$start)return [];
        $months=pl_service_months($start,$candidate->format('Y-m-d'));$out[]=['date'=>$candidate->format('Y-m-d'),'days'=>pl_statutory_days($profile,$months),'kind'=>'company_fixed'];return $out;
    }
    $anchor=null;$ordered=array_values(array_filter($grants,static fn($g)=>(string)$g['grant_date']<=$asOf));usort($ordered,static fn($a,$b)=>strcmp((string)$a['grant_date'],(string)$b['grant_date']));
    foreach($ordered as $i=>$g){$date=(string)$g['grant_date'];$amount=(float)$g['grant_days'];$sum=$amount;$first=$date;$prior=0.0;
        for($j=$i-1;$j>=0;$j--){$gap=(new DateTimeImmutable($date))->diff(new DateTimeImmutable((string)$ordered[$j]['grant_date']))->days;if($gap>365)break;$sum+=(float)$ordered[$j]['grant_days'];$first=(string)$ordered[$j]['grant_date'];$prior+=(float)$ordered[$j]['grant_days'];}
        if($amount>=10||($sum>=10&&$prior<10))$anchor=$date;
    }
    if($anchor!==null){for($n=1;$n<=30;$n++){$date=pl_add_months($anchor,12*$n);if($date>$asOf){$months=pl_service_months($start,$date);$out[]=['date'=>$date,'days'=>pl_statutory_days($profile,$months),'kind'=>'estimated'];if(count($out)>=$limit)break;}}}
    else for($months=6;$months<=6+12*30;$months+=12){$date=pl_add_months($start,$months);if($date>$asOf){$out[]=['date'=>$date,'days'=>pl_statutory_days($profile,$months),'kind'=>'estimated'];if(count($out)>=$limit)break;}}
    return $out;
}
function pl_compute_balance(array $profile,array $grants,array $records,array $adjustments,string $asOf,bool $simulate=false):array{
    $asDate=pl_date($asOf);if(!$asDate)return ['balance'=>0.0,'lots'=>[],'used'=>0.0,'planned'=>0.0,'expiring90'=>0.0,'unallocated'=>0.0];
    $lots=[];foreach($grants as $g){$date=(string)$g['grant_date'];$days=(float)$g['grant_days'];if($date>$asOf||$days<=0)continue;$lots[]=['id'=>(int)$g['id'],'grant_date'=>$date,'expiry_date'=>pl_expiry($date),'granted'=>$days,'remaining'=>$days];}
    usort($lots,static fn($a,$b)=>strcmp($a['grant_date'],$b['grant_date'])?:($a['id']<=>$b['id']));
    $oldest=(int)($profile['use_oldest_first']??1)===1;
    $consume=static function(float $amount,string $date)use(&$lots,$oldest):float{
        $indices=array_keys($lots);if(!$oldest)$indices=array_reverse($indices);
        foreach($indices as $i){if($amount<=0.0001)break;if($lots[$i]['grant_date']>$date||$lots[$i]['expiry_date']<$date)continue;$take=min($amount,$lots[$i]['remaining']);$lots[$i]['remaining']-=$take;$amount-=$take;}
        return max(0.0,$amount);
    };
    $track=(string)($profile['tracking_start_date']??'');$legacy=max(0.0,(float)($profile['legacy_used_days']??0));$unallocated=0.0;
    if($track!==''&&$track<=$asOf&&$legacy>0)$unallocated+=$consume($legacy,$track);
    $used=0.0;$planned=0.0;$activity=[];
    foreach($records as $record){$date=(string)$record['record_date'];if($date>$asOf||($track!==''&&$date<$track))continue;$type=(string)$record['record_type'];if($type==='planned'&&!$simulate)continue;$activity[]=$record;}
    usort($activity,static fn($a,$b)=>strcmp((string)$a['record_date'],(string)$b['record_date'])?:((int)$a['id']<=>(int)$b['id']));
    foreach($activity as $record){$amount=max(0.0,(float)$record['day_equivalent']);if($record['record_type']==='planned')$planned+=$amount;else $used+=$amount;$unallocated+=$consume($amount,(string)$record['record_date']);}
    $balance=0.0;$expiring=0.0;foreach($lots as $lot){if($lot['expiry_date']<$asOf)continue;$balance+=$lot['remaining'];$days=(int)$asDate->diff(new DateTimeImmutable($lot['expiry_date']))->format('%r%a');if($days>=0&&$days<=90)$expiring+=$lot['remaining'];}
    $adjustmentDelta=0.0;foreach($adjustments as $adjustment)if((string)$adjustment['adjusted_at']<=$asOf)$adjustmentDelta+=(float)$adjustment['delta_days'];
    return ['balance'=>max(0.0,$balance+$adjustmentDelta-$unallocated),'lots'=>$lots,'used'=>$used+$legacy,'tracked_used'=>$used,'legacy_used'=>$legacy,'planned'=>$planned,'expiring90'=>$expiring,'unallocated'=>$unallocated,'adjustment_delta'=>$adjustmentDelta];
}
function pl_duty_cycles(array $grants,array $records,string $asOf,bool $simulate=false):array{
    $valid=array_values(array_filter($grants,static fn($g)=>(string)$g['grant_date']<=$asOf));usort($valid,static fn($a,$b)=>strcmp((string)$a['grant_date'],(string)$b['grant_date'])?:((int)$a['id']<=>(int)$b['id']));$cycles=[];$keys=[];
    foreach($valid as $i=>$grant){$date=(string)$grant['grant_date'];$days=(float)$grant['grant_days'];$trigger=null;$start=$date;
        if($days>=10){$trigger=$date;$sumBefore=0.0;for($j=$i-1;$j>=0;$j--){$gap=(new DateTimeImmutable($date))->diff(new DateTimeImmutable((string)$valid[$j]['grant_date']))->days;if($gap>365)break;$priorAmount=(float)$valid[$j]['grant_days'];if($priorAmount>=10)break;$sumBefore+=$priorAmount;$start=(string)$valid[$j]['grant_date'];}if($sumBefore<=0)$start=$date;}
        else{
            $sum=0.0;$prior=0.0;$first=$date;
            for($j=$i;$j>=0;$j--){$gap=(new DateTimeImmutable($date))->diff(new DateTimeImmutable((string)$valid[$j]['grant_date']))->days;if($gap>365)break;$sum+=(float)$valid[$j]['grant_days'];$first=(string)$valid[$j]['grant_date'];}
            if($sum>=10){$prev=0.0;for($j=$i-1;$j>=0;$j--){$gap=(new DateTimeImmutable($date))->diff(new DateTimeImmutable((string)$valid[$j]['grant_date']))->days;if($gap>365)break;$prev+=(float)$valid[$j]['grant_days'];}if($prev<10){$trigger=$date;$start=$first;}}
        }
        if($trigger!==null&&!isset($keys[$trigger])){$keys[$trigger]=true;$end=(new DateTimeImmutable(pl_add_months($trigger,12)))->modify('-1 day')->format('Y-m-d');$cycles[]=['start'=>$start,'trigger'=>$trigger,'end'=>$end,'actual'=>0.0,'planned'=>0.0];}
    }
    foreach($cycles as &$cycle){foreach($records as $r){$date=(string)$r['record_date'];if($date<$cycle['start']||$date>$cycle['end']||$date>$asOf)continue;if($r['record_type']==='planned'){if($simulate&&(string)$r['unit_kind']!=='hour')$cycle['planned']+=(float)$r['day_equivalent'];}elseif((string)$r['unit_kind']!=='hour')$cycle['actual']+=(float)$r['day_equivalent'];}}unset($cycle);
    return $cycles;
}
function pl_fetch_profile(PDO $pdo,int $employeeId):?array{$q=$pdo->prepare('SELECT * FROM mg_paid_leave_profiles WHERE employee_id=? LIMIT 1');$q->execute([$employeeId]);$row=$q->fetch(PDO::FETCH_ASSOC);return $row?:null;}
function pl_fetch_grants(PDO $pdo,int $employeeId):array{$q=$pdo->prepare('SELECT * FROM mg_paid_leave_grants WHERE employee_id=? ORDER BY grant_date,id');$q->execute([$employeeId]);return $q->fetchAll(PDO::FETCH_ASSOC);}
function pl_fetch_records(PDO $pdo,int $employeeId):array{$q=$pdo->prepare('SELECT * FROM mg_paid_leave_records WHERE employee_id=? ORDER BY record_date,id');$q->execute([$employeeId]);return $q->fetchAll(PDO::FETCH_ASSOC);}
function pl_fetch_adjustments(PDO $pdo,int $employeeId):array{$q=$pdo->prepare('SELECT * FROM mg_paid_leave_adjustments WHERE employee_id=? ORDER BY adjusted_at,id');$q->execute([$employeeId]);return $q->fetchAll(PDO::FETCH_ASSOC);}
