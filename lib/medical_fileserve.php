<?php
/** Call only from guarded module endpoints. File path is generated, never user-supplied. */
function med_serve_file(PDO $pdo,array $who):never {
 $id=max(0,(int)($_GET['id']??0));
 $s=$pdo->prepare('SELECT f.*,r.employee_id,r.deleted_at FROM mg_medical_files f JOIN mg_medical_cases r ON r.id=f.case_id WHERE f.id=? AND r.deleted_at IS NULL LIMIT 1');$s->execute([$id]);$f=$s->fetch(PDO::FETCH_ASSOC);
 if(!$f){http_response_code(404);exit('Not found');}
 $staff=in_array((string)$who['role'],['admin','super_mod','mod'],true);
 if(!$staff&&((int)($who['employee_id']??0)<1||(int)($who['employee_id']??0)!==(int)$f['employee_id'])){http_response_code(403);exit('Access denied');}
 $mime=(string)$f['mime_type'];$ext=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$mime]??null;
 if(!$ext||!preg_match('/^[a-f0-9]{48}\.(?:pdf|jpg|png)$/D',(string)$f['storage_name'])){http_response_code(404);exit('Not found');}
 $path=med_storage_root().'/'.$f['storage_name'];if(!is_file($path)){http_response_code(404);exit('File missing');}
 // Responsive thumbnails are rendered in memory after the same owner/staff check.
 // Avoid copying private health documents into a web-accessible cache.
 if(isset($_GET['thumb']) && $_GET['thumb']==='1' && in_array($mime,['image/jpeg','image/png'],true)){
  $loader=$mime==='image/png'?'imagecreatefrompng':'imagecreatefromjpeg';
  if(function_exists($loader) && function_exists('imagecreatetruecolor') && function_exists('imagejpeg')){
   $info=@getimagesize($path);
   $w=(int)($info[0]??0);$h=(int)($info[1]??0);
   if($w>0 && $h>0 && $w*$h <= 30000000){
    $source=@$loader($path);
    if($source!==false){
     $ratio=min(1,280/max($w,$h));$tw=max(1,(int)round($w*$ratio));$th=max(1,(int)round($h*$ratio));
     $thumb=imagecreatetruecolor($tw,$th);
     if($thumb!==false){
      imagefill($thumb,0,0,imagecolorallocate($thumb,255,255,255));
      imagecopyresampled($thumb,$source,0,0,0,0,$tw,$th,$w,$h);
      header('Content-Type: image/jpeg');header('Content-Disposition: inline; filename="thumbnail.jpg"');
      header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');
      imagejpeg($thumb,null,78);imagedestroy($thumb);imagedestroy($source);exit;
     }
     imagedestroy($source);
    }
   }
  }
 }
 $display=(string)$f['original_name'];
 $display=trim(preg_replace('~[\\/\x00-\x1F<>:\"|?*]+~u',' ',$display)??'');
 $display=mb_substr_exists($display,155);
 if($display==='')$display='Hóa đơn';
 if(!preg_match('/\.'.preg_quote($ext,'/').'$/i',$display))$display.='.'.$ext;
 // Allow only authenticated same-origin PDF previews in the medical popup.
 header('X-Frame-Options: SAMEORIGIN');
 header("Content-Security-Policy: frame-ancestors 'self'");
 header('Content-Type: '.$mime);
 header('Content-Disposition: inline; filename="receipt.'.$ext.'"; filename*=UTF-8\'\''.rawurlencode($display));
 header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store, max-age=0');header('Content-Length: '.filesize($path));readfile($path);exit;
}
