<?php
declare(strict_types=1);

function employee_import_cell_column(string $ref):int {
    if(!preg_match('/^([A-Z]+)/i',$ref,$m))return -1;
    $n=0;foreach(str_split(strtoupper($m[1])) as $char)$n=$n*26+ord($char)-64;return $n-1;
}
function employee_import_xml(PharData $zip,string $path):DOMDocument {
    if(!isset($zip[$path]))throw new RuntimeException('Excel thiếu thành phần '.$path);
    $doc=new DOMDocument();$doc->resolveExternals=false;$doc->substituteEntities=false;
    if(!$doc->loadXML($zip[$path]->getContent(),LIBXML_NONET|LIBXML_NOBLANKS))throw new RuntimeException('Không đọc được cấu trúc Excel.');
    return $doc;
}
function employee_import_xlsx(string $file):array {
    if(!class_exists('PharData')||!class_exists('DOMDocument'))throw new RuntimeException('Máy chủ cần bật PHP PharData và DOM/XML để đọc file .xlsx.');
    $tmp=tempnam(sys_get_temp_dir(),'emp_xlsx_');if(!$tmp)throw new RuntimeException('Không tạo được file tạm.');$zipPath=$tmp.'.zip';@unlink($tmp);
    if(!copy($file,$zipPath))throw new RuntimeException('Không đọc được file Excel.');
    try{
        $zip=new PharData($zipPath,0,null,Phar::ZIP);$totalBytes=0;$partCount=0;foreach(new RecursiveIteratorIterator($zip) as $part){if(!$part->isFile())continue;$totalBytes+=$part->getSize();if(++$partCount>250||$totalBytes>12*1024*1024)throw new RuntimeException('Excel chứa quá nhiều dữ liệu nén.');}
        $workbook=employee_import_xml($zip,'xl/workbook.xml');$xp=new DOMXPath($workbook);$xp->registerNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');$xp->registerNamespace('r','http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $sheet=$xp->query('/m:workbook/m:sheets/m:sheet[1]')->item(0);if(!$sheet)throw new RuntimeException('Excel chưa có trang tính.');$relId=$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
        $rels=employee_import_xml($zip,'xl/_rels/workbook.xml.rels');$rx=new DOMXPath($rels);$rx->registerNamespace('p','http://schemas.openxmlformats.org/package/2006/relationships');$target='';foreach($rx->query('/p:Relationships/p:Relationship') as $rel)if($rel->getAttribute('Id')===$relId){$target=$rel->getAttribute('Target');break;}
        if($target==='')throw new RuntimeException('Không tìm thấy trang tính đầu tiên trong Excel.');$target=ltrim($target,'/');if(!str_starts_with($target,'xl/'))$target='xl/'.ltrim($target,'./');
        $shared=[];if(isset($zip['xl/sharedStrings.xml'])){$ss=employee_import_xml($zip,'xl/sharedStrings.xml');$sx=new DOMXPath($ss);$sx->registerNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');foreach($sx->query('/m:sst/m:si') as $item){$parts=[];foreach($sx->query('.//m:t',$item) as $t)$parts[]=$t->textContent;$shared[]=implode('',$parts);}}
        $doc=employee_import_xml($zip,$target);$x=new DOMXPath($doc);$x->registerNamespace('m','http://schemas.openxmlformats.org/spreadsheetml/2006/main');$rows=[];
        foreach($x->query('/m:worksheet/m:sheetData/m:row') as $row){$line=[];foreach($x->query('./m:c',$row) as $cell){$col=employee_import_cell_column($cell->getAttribute('r'));if($col<0||$col>40)continue;$type=$cell->getAttribute('t');if($type==='inlineStr'){$parts=[];foreach($x->query('./m:is//m:t',$cell) as $t)$parts[]=$t->textContent;$value=implode('',$parts);}else{$v=$x->query('./m:v',$cell)->item(0);$value=$v?$v->textContent:'';if($type==='s'&&$value!==''&&isset($shared[(int)$value]))$value=$shared[(int)$value];} $line[$col]=trim((string)$value);}
            if($line){$max=max(array_keys($line));$rows[]=array_map(static fn($i)=>$line[$i]??'',$max>=0?range(0,$max):[]);if(count($rows)>501)throw new RuntimeException('File vượt quá 500 hồ sơ.');}
        }
        if(!$rows)throw new RuntimeException('Excel không có dữ liệu.');return $rows;
    }catch(PharException $ex){throw new RuntimeException('File .xlsx không hợp lệ hoặc bị hỏng.');}finally{@unlink($zipPath);}
}
function employee_import_csv(string $file):array {
    $raw=file_get_contents($file);if(!is_string($raw))throw new RuntimeException('Không đọc được file CSV.');
    if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
    if(function_exists('mb_check_encoding')&&!mb_check_encoding($raw,'UTF-8')){$converted=@iconv('SJIS-win','UTF-8//IGNORE',$raw);if(!is_string($converted)||$converted==='')$converted=@iconv('Windows-1252','UTF-8//IGNORE',$raw);if(is_string($converted)&&$converted!=='')$raw=$converted;}
    $stream=fopen('php://temp','w+b');if(!$stream)throw new RuntimeException('Không đọc được file CSV.');fwrite($stream,$raw);rewind($stream);$rows=[];
    while(($row=fgetcsv($stream,20000,',','"','\\'))!==false){if(count($rows)>500)throw new RuntimeException('File vượt quá 500 hồ sơ.');if(count($row)>40)throw new RuntimeException('File có quá nhiều cột.');$rows[]=array_map(static fn($v)=>trim((string)$v),$row);}fclose($stream);
    if(!$rows)throw new RuntimeException('CSV không có dữ liệu.');return $rows;
}
function employee_import_parse_file(string $file,string $extension):array {
    if($extension==='xlsx')return employee_import_xlsx($file);
    if($extension==='csv')return employee_import_csv($file);
    throw new RuntimeException('Chỉ hỗ trợ file Excel .xlsx hoặc CSV mở bằng Excel.');
}
function employee_import_header_key(string $value):string {
    $value=trim(preg_replace('/\\s*\\([^)]*\\)\\s*/u','',$value)??$value);
    return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);
}
function employee_import_header_aliases():array {
    return [
      'full_name'=>['full_name','Họ và tên','Tên người lao động','氏名'],
      'company'=>['company','company_name','Công ty','Tên công ty','企業名'],
      'arrival_date'=>['arrival_date','Ngày nhập cảnh','入国日'],
      'visa_type'=>['visa_type','Loại visa','Tư cách lưu trú','在留資格'],
      'visa_expiry'=>['visa_expiry','Ngày hết visa','Ngày hết hạn visa','在留期限'],
      'date_of_birth'=>['date_of_birth','Ngày sinh','Ngày tháng năm sinh','生年月日'],
      'phone'=>['phone','Điện thoại','Số điện thoại','電話番号'],
      'work_status'=>['work_status','Tình trạng làm việc','Đang làm việc','就業中'],
      'katakana'=>['katakana','Tên Katakana','カタカナ'],
      'gender'=>['gender','Giới tính','性別'],

      'group_number'=>['group_number','Nhóm','Nhóm số mấy','グループ番号'],
      'expected_expiry'=>['expected_expiry','Ngày dự kiến hết hạn','Ngày hết hạn dự kiến','在留期限予定'],
      'dispatch_company'=>['dispatch_company','Công ty phái cử','送り出し機関'],
      'address_text'=>['address_text','Địa chỉ (gồm số phòng)','Địa chỉ','住所（部屋番号を含む）'],
      'resignation_date'=>['resignation_date','Ngày nghỉ việc','退職日'],
      'sbi_number'=>['sbi_number','Mã SBI','Mã số SBI','SBI番号'],
      'jlpt_level'=>['jlpt_level','Năng lực tiếng Nhật','Trình độ tiếng Nhật','日本語能力'],
      'note'=>['note','Ghi chú','備考'],
    ];
}
function employee_import_headers(bool $ja=false):array {
    $fields=array_keys(employee_import_header_aliases());
    $vi=['Họ và tên','Công ty','Ngày nhập cảnh','Tư cách lưu trú','Ngày hết visa','Ngày sinh','Điện thoại','Tình trạng làm việc','Tên Katakana','Giới tính','Nhóm','Ngày dự kiến hết hạn','Công ty phái cử','Địa chỉ (gồm số phòng)','Ngày nghỉ việc','Mã SBI','Năng lực tiếng Nhật','Ghi chú'];
    $jp=['氏名','企業名','入国日','在留資格','在留期限','生年月日','電話番号','就業中','カタカナ','性別','グループ番号','在留期限予定','送り出し機関','住所（部屋番号を含む）','退職日','SBI番号','日本語能力','備考'];
    return array_combine($fields,$ja?$jp:$vi)?:[];
}
function employee_import_excel_date(string $value):?string {
    $value=trim($value);if($value==='')return null;
    if(preg_match('/^\\d{4,6}(?:\\.\\d+)?$/D',$value)){$serial=(int)floor((float)$value);if($serial<1||$serial>100000)throw new RuntimeException('Ngày Excel không hợp lệ.');return (new DateTimeImmutable('1899-12-30'))->modify('+'.$serial.' days')->format('Y-m-d');}
    // Accept common spreadsheet variations, including unpadded month/day and an optional time.
    $value=preg_replace('/[ T]+\\d{1,2}:\\d{2}(?::\\d{2})?(?:\\.\\d+)?(?:Z|[+-]\\d{2}:?\\d{2})?$/i','',$value)??$value;
    if(preg_match('/^(\\d{4})年(\\d{1,2})月(\\d{1,2})日?$/u',$value,$m))return employee_import_build_date((int)$m[1],(int)$m[2],(int)$m[3]);
    if(preg_match('/^(\\d{4})[\\/.\\-](\\d{1,2})[\\/.\\-](\\d{1,2})$/D',$value,$m))return employee_import_build_date((int)$m[1],(int)$m[2],(int)$m[3]);
    if(preg_match('/^(\\d{1,2})[\\/.\\-](\\d{1,2})[\\/.\\-](\\d{4})$/D',$value,$m))return employee_import_build_date((int)$m[3],(int)$m[2],(int)$m[1]);
    throw new RuntimeException('Ngày cần đủ năm, tháng và ngày; hệ thống tự chuẩn hóa dấu phân cách và số 0 ở đầu.');
}
function employee_import_build_date(int $year,int $month,int $day):string {
    if($year<1||$year>9999||!checkdate($month,$day,$year))throw new RuntimeException('Ngày lịch không hợp lệ.');
    return sprintf('%04d-%02d-%02d',$year,$month,$day);
}
