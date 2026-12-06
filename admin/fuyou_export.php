<?php
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/fuyou_common.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit('Method not allowed');}
verify_csrf();header('Cache-Control: no-store, private');
$year=(int)($_POST['year']??date('Y'));$posted=$_POST['profile_ids']??[];
if($year<2020||$year>2100||!is_array($posted)||count($posted)>100){http_response_code(400);exit('Invalid export selection');}
$ids=[];foreach($posted as $raw){if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw)){http_response_code(400);exit('Invalid profile ID');}$ids[]=(int)$raw;}
$ids=array_values(array_unique($ids));if(!$ids){http_response_code(400);exit('Select at least one worker');}
$q=$pdo->prepare('SELECT id,trainee_name FROM mg_fuyou_profiles WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY trainee_name,id');$q->execute($ids);$profiles=$q->fetchAll(PDO::FETCH_ASSOC);
if(count($profiles)!==count($ids)){http_response_code(404);exit('Worker not found');}
$documents=$pdo->prepare('SELECT id,original_filename,file_bytes FROM mg_fuyou_documents WHERE profile_id=? ORDER BY id');$workers=[];
foreach($profiles as $profile){$documents->execute([(int)$profile['id']]);$files=[];foreach($documents->fetchAll(PDO::FETCH_ASSOC) as $doc)$files[]=['name'=>$doc['original_filename'],'bytes'=>(int)$doc['file_bytes'],'url'=>url('admin/fuyou_file.php').'?id='.(int)$doc['id']];$workers[]=['id'=>(int)$profile['id'],'name'=>$profile['trainee_name'],'files'=>$files];}
$payload=['workers'=>$workers,'year'=>$year,'date'=>date('d-m-Y'),'csrf'=>$_SESSION['csrf'],'printUrl'=>url('admin/fuyou_print.php'),'pdfLibrary'=>url('assets/vendor/html2pdf-0.10.1.bundle.min.js'),'ja'=>lang()==='ja'];
require __DIR__.'/_layout.php';admin_begin('fuyou','fuyou');
?>
<div class="admin-content"><section class="admin-card" style="padding:22px"><h1><?=e(fy_label('Đóng gói hồ sơ ZIP','扶養書類のZIP作成'))?></h1><p><?=e(fy_label('Gói gồm PDF tổng hợp và các PDF đính kèm nguyên bản. Mỗi lao động có một thư mục riêng. Giữ trang này mở đến khi tải xong.','一覧表PDFと元の添付PDFを労働者別フォルダーにまとめます。完了までこのページを開いたままにしてください。'))?></p><p id="fyZipStatus" role="status" aria-live="polite"></p><progress id="fyZipProgress" max="<?=count($workers)?>" value="0" style="width:100%"></progress><div style="display:flex;gap:10px;margin-top:15px;flex-wrap:wrap"><button type="button" id="fyZipStart" class="button-main"><?=e(fy_label('Tạo và tải ZIP','ZIPを作成して保存'))?></button><a id="fyZipDownload" class="button-main" hidden><?=e(fy_label('Tải ZIP','ZIPを保存'))?></a><a class="button-plain" href="<?=e(fy_url(['year'=>$year]+(count($workers)===1?['id'=>$workers[0]['id']]:[])))?>"><?=e(fy_label('Quay lại','戻る'))?></a></div></section></div>
<style>#fyZipDownload[hidden]{display:none!important}</style><script id="fyZipData" type="application/json"><?=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script src="<?=e(url('assets/vendor/jszip-3.10.1.min.js'))?>"></script><script src="<?=e(url('assets/fuyou-export.js?v=0970'))?>"></script>
<?php admin_end(); ?>
