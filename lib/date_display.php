<?php
declare(strict_types=1);

/** Validate the small PHP date-format token set mirrored by date-display.js. */
function cms_date_display_format_valid(string $format,bool $datetime=false):bool {
    $format=trim($format);
    if($format===''||strlen($format)>80||!preg_match('/^[YymndjHhGgisaA \t\-\/. ,:年月日時分秒()（）]+$/uD',$format))return false;
    if(!preg_match('/[Yy]/',$format)||!preg_match('/[mn]/',$format)||!preg_match('/[dj]/',$format))return false;
    $hasTime=(bool)preg_match('/[HhGgAa]/',$format)||str_contains($format,'i')||str_contains($format,'s');
    if($datetime)return preg_match('/[HhGg]/',$format)===1&&str_contains($format,'i')&&str_contains($format,'s');
    return !$hasTime;
}

function cms_display_date_format():string {
    $choice=site_setting('display_date_format','Y-n-j');
    if($choice==='custom'){
        $custom=site_setting('display_date_format_custom','Y-n-j');
        return cms_date_display_format_valid($custom)?$custom:'Y-n-j';
    }
    return in_array($choice,['Y-n-j','Y/m/d','Y-m-d','Y年n月j日'],true)?$choice:'Y-n-j';
}

function cms_display_datetime_format():string {
    $choice=site_setting('display_datetime_format','Y-n-j H:i:s');
    if($choice==='custom'){
        $custom=site_setting('display_datetime_format_custom','Y-n-j H:i:s');
        return cms_date_display_format_valid($custom,true)?$custom:'Y-n-j H:i:s';
    }
    return in_array($choice,['Y-n-j H:i:s','Y/m/d H:i:s','Y-m-d H:i:s','Y年n月j日 H時i分s秒'],true)?$choice:'Y-n-j H:i:s';
}
