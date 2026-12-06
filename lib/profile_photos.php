<?php
declare(strict_types=1);
/** Private photo storage and checks. Public upload must be a JPEG produced by the editor. */
function photo_db():PDO{return db();}
function photo_text(string $key):string{
    return language_translate('profile_photo',$key,$key);
}
function photo_storage():string{
    $base=dirname(__DIR__).'/storage/profile_photos';
    if(!is_dir($base) && !@mkdir($base,0700,true) && !is_dir($base))throw new RuntimeException('Storage unavailable');
    foreach([dirname(__DIR__).'/storage',$base] as $path){
        if(!is_file($path.'/.htaccess'))@file_put_contents($path.'/.htaccess',"Options -Indexes\nRequire all denied\n");
    }
    return $base;
}
function photo_file(string $key):string{
    if(!preg_match('/^[a-f0-9]{32}\.jpg$/D',$key))throw new RuntimeException('Invalid photo key');
    return photo_storage().'/'.$key;
}
function photo_valid_upload(array $f):array{
    if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !isset($f['tmp_name']) || !is_uploaded_file($f['tmp_name']))throw new RuntimeException(photo_text('invalid_file'));
    $size=(int)($f['size']??0);
    if($size<3000 || $size>2*1024*1024)throw new RuntimeException(photo_text('file_limit'));
    $info=@getimagesize($f['tmp_name']);
    if(!$info || ($info[2]??0)!==IMAGETYPE_JPEG)throw new RuntimeException(photo_text('jpeg_only'));
    [$w,$h]=$info;
    if($w<160 || $h<160 || $w>6000 || $h>6000 || (float)$w*$h>24000000)throw new RuntimeException(photo_text('invalid_dimensions'));
    $hnd=fopen($f['tmp_name'],'rb');$header=$hnd?fread($hnd,3):'';if($hnd)fclose($hnd);
    if(!str_starts_with($header,"\xFF\xD8\xFF"))throw new RuntimeException(photo_text('jpeg_only'));
    return [$size,$w,$h];
}
function photo_store_upload(array $f):array{
    [$size,$w,$h]=photo_valid_upload($f);
    $key=bin2hex(random_bytes(16)).'.jpg';$dest=photo_file($key);
    if(!move_uploaded_file($f['tmp_name'],$dest))throw new RuntimeException(photo_text('upload_failed'));
    @chmod($dest,0600);
    return [$key,$size,$w,$h];
}
function photo_send(int $id, ?int $ownerEmployeeId,bool $download=false):never{
    $s=photo_db()->prepare('SELECT id,employee_id,file_key FROM mg_profile_photos WHERE id=?');
    $s->execute([$id]);$row=$s->fetch();
    if(!$row || ($ownerEmployeeId!==null && (int)$row['employee_id']!==$ownerEmployeeId)){
        http_response_code(404);exit('Not found');
    }
    $file=photo_file((string)$row['file_key']);
    if(!is_file($file)){http_response_code(404);exit('Image missing');}
    header('Content-Type: image/jpeg');header('Content-Length: '.filesize($file));
    header('Content-Disposition: '.($download?'attachment':'inline').'; filename="profile.jpg"');
    header('Content-Security-Policy: default-src \'none\'; sandbox');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($file);exit;
}
function photo_employee(int $employeeId):?array{
    $q=photo_db()->prepare('SELECT e.id,e.full_name,e.employee_code,c.name AS company_name FROM mg_employees e LEFT JOIN mg_companies c ON c.id=e.company_id WHERE e.id=?');
    $q->execute([$employeeId]);$row=$q->fetch();return $row?:null;
}
/** Hard limit of currently stored photos per worker, including approved photos. */
function photo_max_per_employee():int{return 5;}
function photo_count_for_employee(int $employeeId):int{
    $q=photo_db()->prepare('SELECT COUNT(*) FROM mg_profile_photos WHERE employee_id=?');
    $q->execute([$employeeId]);
    return (int)$q->fetchColumn();
}
/** Lock the worker row to serialize concurrent uploads and avoid bypassing the limit. */
function photo_lock_employee(PDO $pdo,int $employeeId):void{
    $q=$pdo->prepare('SELECT id FROM mg_employees WHERE id=? FOR UPDATE');
    $q->execute([$employeeId]);
    if(!$q->fetchColumn())throw new RuntimeException(photo_text('only_self'));
}
function photo_json(array $payload,int $status=200):never{
    http_response_code($status);header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}

/** Remove only unmodified fictional demo assets shipped in v0.9.15. */
function photo_cleanup_demo_assets():int{
    $known = [
        'sample-01.jpg'=>'8db7e3cdd7c32d6c84c1f1d1d604e51085f59ac38478764034bdef15ede4ac4b',
        'sample-02.jpg'=>'48d135c9320b9d921734b611efd7625f8eef50cb272880f410623b1beb4668c0',
        'sample-03.jpg'=>'a989544d2432eb1cc7ca74d3944bd5dfe47db84701daef91c8351789d0d68007',
        'sample-04.jpg'=>'d9b60266b72352b31bd04eacc45dea9d239d70d9f2c64abb299b52cb00b53644',
        'sample-05.jpg'=>'5f5f13000d9b092735f319c3e4c6201ae13b84c5e013ec09aca1018e5c93ae33',
        'sample-06.jpg'=>'b3e5aeaf5c1f809d2e10b953c56af23b37506d9a7f8a604babb391518747aec4',
        'sample-07.jpg'=>'832b20b5d07f110b7f35d964e9adf7c381e8deb9bbe23767851c71c04246671a',
        'sample-08.jpg'=>'6a535f1bcd044f45152c87bbae09ce07dd6c2094302c026a474e9014add8782c',
        'sample-09.jpg'=>'759b9c253cd715fb5b88ab824057d74c3cca09d244893d66c31b99166604a511',
        'sample-10.jpg'=>'54f3cc015de3d669c027c016168d754fb64e8c2271d0fcd70d5e8addf1958430',
    ];
    $dir=dirname(__DIR__).'/assets/profile-demo';
    $removed=0;
    foreach($known as $file=>$expected){
        $path=$dir.'/'.$file;
        if(is_file($path) && hash_equals($expected,(string)hash_file('sha256',$path)) && @unlink($path))$removed++;
    }
    if(is_dir($dir))@rmdir($dir);
    return $removed;
}
