<?php
declare(strict_types=1);

function tx(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function tx_yen(float|int $amount):string{return '¥'.number_format((int)round($amount));}
function tx_salary_income_2026(float $salary):array{
    $salary=max(0,$salary);
    if($salary<=2200000){$deduction=740000;$income=max(0,$salary-$deduction);}
    elseif($salary<=3600000){$deduction=$salary*.30+80000;$income=$salary-$deduction;}
    elseif($salary<=6600000){$deduction=$salary*.20+440000;$income=$salary-$deduction;}
    elseif($salary<=8500000){$deduction=$salary*.10+1100000;$income=$salary-$deduction;}
    else{$deduction=1950000;$income=$salary-$deduction;}
    return ['deduction'=>min($salary,$deduction),'income'=>max(0,$income)];
}
function tx_basic_deduction_2026(float $income):int{
    return match(true){$income<=1320000=>1040000,$income<=3360000=>880000,$income<=4890000=>680000,$income<=6550000=>670000,$income<=23500000=>620000,$income<=24000000=>480000,$income<=24500000=>320000,$income<=25000000=>160000,default=>0};
}
function tx_bracket_tax(float $taxable):array{
    $taxable=max(0,floor($taxable/1000)*1000);
    $bands=[[1950000,.05,0],[3300000,.10,97500],[6950000,.20,427500],[9000000,.23,636000],[18000000,.33,1536000],[40000000,.40,2796000],[INF,.45,4796000]];
    foreach($bands as [$limit,$rate,$offset])if($taxable<=$limit){$base=max(0,$taxable*$rate-$offset);$recovery=floor($base*.021);return ['taxable'=>$taxable,'base'=>$base,'reconstruction'=>$recovery,'total'=>$base+$recovery];}
    return ['taxable'=>0,'base'=>0,'reconstruction'=>0,'total'=>0];
}
function tx_input(string $key,float $max=100000000):float{$raw=str_replace([',',' ','¥','円'],'',(string)($_POST[$key]??'0'));if($raw===''||!is_numeric($raw))return 0.0;return min($max,max(0,(float)$raw));}
function tx_calculate_income_2026(array $in):array{
    $pay=tx_salary_income_2026($in['salary']);$basic=tx_basic_deduction_2026($pay['income']);$taxable=max(0,$pay['income']-$in['insurance']-$in['dependent_deduction']-$in['other_deduction']-$basic);$tax=tx_bracket_tax($taxable);
    return ['gross'=>$in['salary'],'salary_deduction'=>$pay['deduction'],'salary_income'=>$pay['income'],'insurance'=>$in['insurance'],'basic'=>$basic,'dependent_deduction'=>$in['dependent_deduction'],'other_deduction'=>$in['other_deduction'],'taxable'=>$tax['taxable'],'base_tax'=>$tax['base'],'reconstruction'=>$tax['reconstruction'],'annual_tax'=>$tax['total'],'withheld'=>$in['withheld'],'difference'=>$tax['total']-$in['withheld']];
}
function tx_salary_income_2025(float $salary):array{
    $salary=max(0,$salary);
    if($salary<=1900000)$deduction=650000;
    elseif($salary<=3600000)$deduction=$salary*.30+80000;
    elseif($salary<=6600000)$deduction=$salary*.20+440000;
    elseif($salary<=8500000)$deduction=$salary*.10+1100000;
    else $deduction=1950000;
    return ['deduction'=>min($salary,$deduction),'income'=>max(0,$salary-$deduction)];
}
function tx_calculate_resident_2026(array $in):array{
    $pay=tx_salary_income_2025($in['salary']);$taxable=max(0,floor(($pay['income']-430000-$in['insurance']-$in['dependent_deduction']-$in['other_deduction'])/1000)*1000);$incomeLevy=$taxable*.10;
    $reported=$in['reported_annual'];$known=$reported>0;
    return ['gross'=>$in['salary'],'salary_deduction'=>$pay['deduction'],'salary_income'=>$pay['income'],'basic'=>430000,'insurance'=>$in['insurance'],'dependent_deduction'=>$in['dependent_deduction'],'other_deduction'=>$in['other_deduction'],'taxable'=>$taxable,'income_levy'=>$incomeLevy,'reported_annual'=>$reported,'annual_display'=>$known?$reported:$incomeLevy,'monthly'=>$known?$reported/12:$incomeLevy/12,'reported'=>$known];
}
function tx_salary_income_resident(float $salary,int $fiscalYear):array{
    $salary=max(0,$salary);
    if($fiscalYear>=2026){
        if($salary<=1900000)$deduction=650000;
        elseif($salary<=3600000)$deduction=$salary*.30+80000;
        elseif($salary<=6600000)$deduction=$salary*.20+440000;
        elseif($salary<=8500000)$deduction=$salary*.10+1100000;
        else $deduction=1950000;
    }else{
        if($salary<=1625000)$deduction=550000;
        elseif($salary<=1800000)$deduction=$salary*.40-100000;
        elseif($salary<=3600000)$deduction=$salary*.30+80000;
        elseif($salary<=6600000)$deduction=$salary*.20+440000;
        elseif($salary<=8500000)$deduction=$salary*.10+1100000;
        else $deduction=1950000;
    }
    return ['deduction'=>min($salary,$deduction),'income'=>max(0,$salary-$deduction)];
}
function tx_calculate_resident_detail(array $in):array{
    $year=(int)$in['fiscal_year'];$incomeYear=$year-1;$salary=tx_salary_income_resident((float)$in['salary'],$year);$dependentDeduction=(int)$in['general']*330000+(int)$in['special']*450000+(int)$in['elderly']*380000+(int)$in['elderly_cohabiting']*450000;
    $incomeOther=(float)$in['business']+(float)$in['real_estate']+(float)$in['pension']+(float)$in['other_income'];$incomeTotal=$salary['income']+$incomeOther;
    $basic=430000;$socialSmall=(float)$in['insurance']+(float)$in['small_business'];$insDeductions=(float)$in['life_deduction']+(float)$in['earthquake_deduction'];$spouseOther=(float)$in['spouse_deduction']+(float)$in['other_deduction'];
    $taxable=max(0,floor(($incomeTotal-$basic-$socialSmall-$insDeductions-(float)$in['medical_deduction']-$dependentDeduction-$spouseOther)/1000)*1000);
    $cityBefore=floor($taxable*(float)$in['city_rate']/100/100)*100;$prefBefore=floor($taxable*(float)$in['pref_rate']/100/100)*100;$incomeBefore=$cityBefore+$prefBefore;
    $incomeCredits=min($incomeBefore,(float)$in['adjustment_credit']+(float)$in['other_credit']);$incomeLevy=max(0,$incomeBefore-$incomeCredits);
    $cityEqual=(float)$in['city_equal'];$prefEqual=(float)$in['pref_equal'];$forest=(float)$in['forest_tax'];$beforeFixed=$incomeLevy+$cityEqual+$prefEqual+$forest;$fixed=$year===2024?(float)$in['fixed_relief']:0.0;$total=max(0,$beforeFixed-$fixed);
    $reported=(float)$in['reported_annual'];
    return ['year'=>$year,'income_year'=>$incomeYear,'salary'=>$in['salary'],'salary_deduction'=>$salary['deduction'],'salary_income'=>$salary['income'],'business'=>(float)$in['business'],'real_estate'=>(float)$in['real_estate'],'pension'=>(float)$in['pension'],'other'=>(float)$in['other_income'],'other_income'=>$incomeOther,'income_total'=>$incomeTotal,'basic'=>$basic,'social_and_small'=>$socialSmall,'insurance_deductions'=>$insDeductions,'medical_deduction'=>(float)$in['medical_deduction'],'dependent_deduction'=>$dependentDeduction,'spouse_and_other'=>$spouseOther,'taxable'=>$taxable,'city_before_credit'=>$cityBefore,'pref_before_credit'=>$prefBefore,'income_before_credit'=>$incomeBefore,'credits'=>$incomeCredits,'income_levy'=>$incomeLevy,'fixed_relief'=>$fixed,'total_before_fixed'=>$beforeFixed,'total'=>$total,'monthly'=>$total/12,'dependent_total'=>(int)$in['general']+(int)$in['special']+(int)$in['elderly']+(int)$in['elderly_cohabiting'],'reported_annual'=>$reported,'reported'=>$reported>0];
}
function tx_form_data():array{
    return ['salary'=>tx_input('salary'),'insurance'=>tx_input('insurance',20000000),'dependent_count'=>min(30,(int)tx_input('dependent_count',30)),'dependent_deduction'=>tx_input('dependent_deduction',20000000),'other_deduction'=>tx_input('other_deduction',20000000),'withheld'=>tx_input('withheld',20000000),'reported_annual'=>tx_input('reported_annual',20000000)];
}
function tx_money_field(string $name,string $label,string $hint='',string $step='10000'):void{
    $value=isset($_POST[$name])?e((string)$_POST[$name]):'';
    ?><label class="tx-field"><span><?=e($label)?></span><div class="input-group"><span class="input-group-text">¥</span><input class="form-control" type="number" name="<?=e($name)?>" min="0" step="<?=e($step)?>" value="<?=$value?>" inputmode="numeric"></div><?php if($hint!==''):?><small><?=e($hint)?></small><?php endif;?></label><?php
}
