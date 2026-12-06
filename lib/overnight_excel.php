<?php
declare(strict_types=1);
require_once __DIR__.'/overnight_common.php';
/** Workbook uses the blank, formatted master from MAU gaihaku.xlsx. */
function ov_excel_set_cell(string $xml,string $cell,string $value,bool $numeric=false):string {
    $pat='~<x:c\b(?=[^>]*\br="'.preg_quote($cell,'~').'")[^>]*?(?:/>|>.*?</x:c>)~s';
    $count=0;
    $result=preg_replace_callback($pat,static function(array $m)use($cell,$value,$numeric):string {
        preg_match('~\bs="(\d+)"~',$m[0],$sm);
        $s=isset($sm[1])?' s="'.$sm[1].'"':'';
        if($numeric)return '<x:c r="'.$cell.'"'.$s.'><x:v>'.htmlspecialchars($value,ENT_XML1,'UTF-8').'</x:v></x:c>';
        return '<x:c r="'.$cell.'"'.$s.' t="inlineStr"><x:is><x:t xml:space="preserve">'.htmlspecialchars($value,ENT_XML1|ENT_QUOTES,'UTF-8').'</x:t></x:is></x:c>';
    },$xml,1,$count);
    if($result===null||$count!==1)throw new RuntimeException('Excel master missing cell '.$cell);
    return $result;
}
function ov_excel_serial(?string $date):string {
    if(!$date)return '';
    $dt=new DateTimeImmutable(str_replace('/','-',substr($date,0,10)));
    $epoch=new DateTimeImmutable('1899-12-30');
    return (string)((int)$epoch->diff($dt)->format('%r%a'));
}
/** Stamp images are optional; do not create empty drawing relationships. */
function ov_excel_stamps(array $images):array {
    $images=array_filter($images,static fn($v)=>is_string($v)&&$v!=='');
    if(!$images)return ['drawing'=>'','rels'=>'','media'=>[]];
    $drawing='';$rels='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $media=[];$id=0;
    foreach($images as $kind=>$png){
        if(substr($png,0,8)!=="\x89PNG\r\n\x1a\n")throw new RuntimeException('Invalid stamp image');
        $id++;$col=$kind==='company'?7:8;
        $media['xl/media/ov_stamp_'.$id.'.png']=$png;
        $rels.='<Relationship Id="rId'.(50+$id).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/ov_stamp_'.$id.'.png"/>';
        $drawing.='<xdr:oneCellAnchor xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
          .'<xdr:from><xdr:col>'.$col.'</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>1</xdr:row><xdr:rowOff>50000</xdr:rowOff></xdr:from>'
          .'<xdr:ext cx="635000" cy="530000"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="'.(100+$id).'" name="Approval stamp '.$id.'"/><xdr:cNvPicPr/></xdr:nvPicPr>'
          .'<xdr:blipFill><a:blip r:embed="rId'.(50+$id).'"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
          .'<xdr:spPr><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor>';
    }
    return ['drawing'=>$drawing,'rels'=>$rels.'</Relationships>','media'=>$media];
}
function ov_png_from_post(string $key):?string {
    $raw=trim((string)($_POST[$key]??''));if($raw==='')return null;
    if(!preg_match('~^data:image/png;base64,([A-Za-z0-9+/=]+)$~D',$raw,$match))throw new RuntimeException('Invalid stamp PNG data');
    $data=base64_decode($match[1],true);
    if($data===false||strlen($data)<100||strlen($data)>300000||substr($data,0,8)!=="\x89PNG\r\n\x1a\n")throw new RuntimeException('Invalid stamp PNG');
    return $data;
}
function ov_excel_bytes(array $row,?string $companyStamp=null,?string $unionStamp=null):string {
    $content=require __DIR__.'/overnight_template.php';
    if(!is_string($content)||substr($content,0,2)!=='PK')throw new RuntimeException('Excel master unreadable');
    $srcBase=tempnam(sys_get_temp_dir(),'ov_src_');$dstBase=tempnam(sys_get_temp_dir(),'ov_dst_');
    if(!$srcBase||!$dstBase)throw new RuntimeException('Temporary storage is unavailable');
    @unlink($srcBase);@unlink($dstBase);$src=$srcBase.'.zip';$dst=$dstBase.'.zip';
    try {
        file_put_contents($src,$content);$archive=new PharData($src);$output=new PharData($dst);
        $data=[
         'A18'=>(string)($row['company_name']??''),
         'E18'=>(string)($row['employee_name']??''),
         'D21'=>(string)($row['reason_label']??'').(!empty($row['reason_other'])?' / '.$row['reason_other']:''),
         'D23'=>(string)($row['place_label']??'').(!empty($row['place_other'])?' / '.$row['place_other']:'').'\n'.(string)($row['stay_address']??''),
         'D25'=>(string)($row['contact']??''),
         'D31'=>(string)($row['emergency_contact']??''),
        ];
        $dates=['H18'=>ov_excel_serial($row['arrival_japan']??null),'D27'=>ov_excel_serial($row['start_date']??null),'H27'=>ov_excel_serial($row['end_date']??null),'G39'=>ov_excel_serial($row['created_at']??null)];
        $stampInfo=ov_excel_stamps(['company'=>$companyStamp,'union'=>$unionStamp]);
        foreach(new RecursiveIteratorIterator($archive) as $entry){
            if(!$entry->isFile())continue;
            $full=str_replace('\\','/',$entry->getPathName());
            $base='phar://'.str_replace('\\','/',$src).'/';
            $relative=substr($full,strlen($base));
            if(!$relative||str_contains($relative,'..'))throw new RuntimeException('Unexpected OOXML file');
            $bytes=$entry->getContent();
            // Repair OOXML packaging of the old master. Some readers tolerate an
            // incorrect generic .xml Content-Type, but Microsoft Excel repairs it.
            if($relative==='[Content_Types].xml'){
                $bytes=preg_replace(
                    '~(<Default\s+Extension="xml"\s+ContentType=")[^"]+("\s*/>)~',
                    '$1application/xml$2',$bytes,1,$ctCount);
                if($ctCount!==1)throw new RuntimeException('Excel master Content Types are invalid');
                if(!str_contains($bytes,'PartName="/xl/workbook.xml"')){
                    $bytes=str_replace('</Types>',
                        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>',
                        $bytes);
                }
            }
            if($relative==='xl/workbook.xml'){
                // The supplied template has obsolete defined names (#REF! and
                // references to other files). They are not used in the print form.
                $bytes=preg_replace('~<x:definedNames>.*?</x:definedNames>~s','',$bytes);
                if($bytes===null)throw new RuntimeException('Excel workbook cleanup failed');
            }
            if($relative==='xl/worksheets/sheet1.xml'){
                foreach($data as $cell=>$value)$bytes=ov_excel_set_cell($bytes,$cell,$value);
                foreach($dates as $cell=>$date)$bytes=ov_excel_set_cell($bytes,$cell,$date,$date!=='');
                // A4 setup MUST precede the existing drawing, according to OOXML schema order.
                if(!str_contains($bytes,'<x:pageSetup')){
                    $bytes=preg_replace('~(<x:pageMargins\b[^>]*/>)~','$1<x:pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="1"/>',$bytes,1,$count);
                    if($count!==1)throw new RuntimeException('Workbook page configuration missing');
                }
            }elseif($relative==='xl/drawings/drawing1.xml'&&$stampInfo['drawing']!==''){
                $bytes=str_replace('</xdr:wsDr>',$stampInfo['drawing'].'</xdr:wsDr>',$bytes);
            }elseif($relative==='[Content_Types].xml'&&$stampInfo['drawing']!==''){
                if(!str_contains($bytes,'Extension="png"'))$bytes=str_replace('</Types>','<Default Extension="png" ContentType="image/png"/></Types>',$bytes);
            }
            $output->addFromString($relative,$bytes);
        }
        if($stampInfo['drawing']!==''){
            $output->addFromString('xl/drawings/_rels/drawing1.xml.rels',$stampInfo['rels']);
            foreach($stampInfo['media'] as $path=>$png)$output->addFromString($path,$png);
        }
        unset($output,$archive);
        $result=file_get_contents($dst);
        if(!is_string($result)||substr($result,0,4)!=="PK\x03\x04")throw new RuntimeException('Excel output is invalid');
        $check=new PharData($dst);
        foreach(['[Content_Types].xml','xl/workbook.xml','xl/worksheets/sheet1.xml','xl/styles.xml'] as $part)if(!isset($check[$part]))throw new RuntimeException('Excel missing file: '.$part);
        $types=$check['[Content_Types].xml']->getContent();
        if(!str_contains($types,'Extension="xml" ContentType="application/xml"') ||
           !str_contains($types,'PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"')){
            throw new RuntimeException('Excel package content type validation failed');
        }
        $workbook=$check['xl/workbook.xml']->getContent();
        if(str_contains($workbook,'#REF!') || str_contains($workbook,'<x:definedNames>')){
            throw new RuntimeException('Excel package contains stale named ranges');
        }

        unset($check);
        return $result;
    }finally{@unlink($src);@unlink($dst);}
}
