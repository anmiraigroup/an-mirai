<?php
declare(strict_types=1);
require_once __DIR__.'/../core.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$token=(string)($_GET['ticket']??'');
if(!preg_match('/^[A-Za-z0-9_-]{60,80}$/D',$token)){http_response_code(404);exit('Not found');}
try{
    $pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_windows_pdf_tickets (token_hash CHAR(64) NOT NULL PRIMARY KEY,user_id INT UNSIGNED NOT NULL,payload_json LONGTEXT NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,expires_at DATETIME NOT NULL,consumed_at DATETIME NULL,KEY idx_windows_pdf_user(user_id,expires_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->beginTransaction();
    $q=$pdo->prepare('SELECT payload_json FROM mg_windows_pdf_tickets WHERE token_hash=? AND expires_at>NOW() AND consumed_at IS NULL LIMIT 1 FOR UPDATE');
    $q->execute([hash('sha256',$token)]);$json=$q->fetchColumn();
    if(!is_string($json)||$json===''){ $pdo->rollBack();http_response_code(410);exit('This PDF link has expired or was already used. Generate a new PDF from the Windows app.'); }
    $pdo->prepare('UPDATE mg_windows_pdf_tickets SET consumed_at=NOW() WHERE token_hash=? AND consumed_at IS NULL')->execute([hash('sha256',$token)]);
    $pdo->commit();
    $payload=json_decode($json,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($payload)||empty($payload['rows'])||!is_array($payload['rows']))throw new RuntimeException('Invalid PDF ticket data.');
}catch(Throwable $error){if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();error_log('Windows overnight PDF ticket failed: '.$error->getMessage());http_response_code(500);exit('Unable to prepare PDF. Please generate it again in the Windows app.');}
$rows=array_column($payload['rows'],null,'id');$stamps=[];foreach((array)($payload['stamps']??[]) as $kind=>$stamp){$stamp['person_name']=(string)($stamp['person_name']??'');$stamp['company_name']=(string)($stamp['linked_company_name']?:($stamp['company_name']??''));$stamps[(string)$stamp['id']]=$stamp;}
$vi=(string)($payload['language']??lang())!=='ja';
$txt=static fn(string $v,string $j):string=>$vi?$v:$j;
?><!doctype html><html lang="<?=$vi?'vi':'ja'?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$vi?'Xem/Xuất PDF giấy phép ngủ bên ngoài':'外泊届 PDF'?></title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f9;color:#172b45;font:15px "Segoe UI",Meiryo,sans-serif}.shell{max-width:1050px;margin:28px auto;padding:0 18px}.card{background:#fff;border:1px solid #dce5ef;border-radius:14px;padding:22px;box-shadow:0 8px 26px #14283f12}.head{display:flex;justify-content:space-between;align-items:center;gap:16px}.head h1{margin:0;font-size:22px}.head p{margin:6px 0 0;color:#64778c}.fields{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:22px 0}.fields label{display:grid;gap:7px;font-weight:600}.fields select,.fields input{min-height:40px;border:1px solid #cad6e3;border-radius:8px;padding:7px 10px;background:#fff;color:#172b45}.rows{border-collapse:collapse;width:100%;margin-top:10px}.rows th,.rows td{border-bottom:1px solid #e3eaf1;text-align:left;padding:10px}.rows th{background:#edf2f7}.actions{display:flex;justify-content:flex-end;gap:10px;margin-top:20px}.button{border:0;border-radius:8px;padding:10px 18px;font-weight:700;background:#ad3029;color:white;cursor:pointer}.muted{color:#64778c;font-size:13px}.status{min-height:20px;margin-top:10px}.error{color:#b42318}@media(max-width:650px){.fields{grid-template-columns:1fr}.head{align-items:flex-start;flex-direction:column}.rows{font-size:12px}.rows th,.rows td{padding:7px}}
</style></head><body><main class="shell"><section class="card"><div class="head"><div><h1><?=$txt('Xem/Xuất PDF · Giấy phép ngủ bên ngoài','外泊届 · PDFの表示／出力')?></h1><p><?=$txt('Tạo PDF theo đúng biểu mẫu đang dùng trên AnMirai. Trình xem PDF cho phép lưu hoặc in.','AnMiraiと同じ様式でPDFを作成します。PDFビューアーから保存または印刷できます。')?></p></div><strong><?=count($rows)?> <?=$txt('đơn','件')?></strong></div>
<form id="ovExportForm"><div class="fields">
<label><?=$txt('Con dấu công ty','企業担当者の印')?> <select id="ovCompanyStamp"><option value="0"><?=$txt('Không chọn','なし')?></option><?php foreach($stamps as $id=>$stamp):if($stamp['kind']!=='company')continue;?><option value="<?=(int)$id?>"><?=e($stamp['person_name'].($stamp['company_name']!==''?' · '.$stamp['company_name']:''))?></option><?php endforeach;?></select></label>
<label><?=$txt('Ngày đóng dấu công ty','企業印の日付')?> <input type="date" id="ovCompanyDate" value="<?=e(date('Y-m-d'))?>"></label>
<label><?=$txt('Con dấu nghiệp đoàn','組合担当者の印')?> <select id="ovUnionStamp"><option value="0"><?=$txt('Không chọn','なし')?></option><?php foreach($stamps as $id=>$stamp):if($stamp['kind']!=='union')continue;?><option value="<?=(int)$id?>"><?=e($stamp['person_name'])?></option><?php endforeach;?></select></label>
<label><?=$txt('Ngày đóng dấu nghiệp đoàn','組合印の日付')?> <input type="date" id="ovUnionDate" value="<?=e(date('Y-m-d'))?>"></label></div>
<p class="muted"><?=$txt('Chọn các đơn cần đưa vào PDF. Các đơn sẽ được xuất thành từng trang trong cùng một file PDF.','PDFに含める申請を選択してください。選択した申請は1つのPDF内に1件ずつ出力されます。')?></p>
<table class="rows"><thead><tr><th></th><th>ID</th><th><?=$txt('Họ và tên','氏名')?></th><th><?=$txt('Doanh nghiệp','企業')?></th><th><?=$txt('Thời gian','期間')?></th></tr></thead><tbody><?php foreach($rows as $id=>$row):?><tr><td><input class="ov-row-select" type="checkbox" value="<?=(int)$id?>" checked></td><td>#<?=(int)$id?></td><td><?=e($row['employee_name']??'')?></td><td><?=e($row['company_name']??'')?></td><td><?=e(($row['start_date']??'').' → '.($row['end_date']??''))?></td></tr><?php endforeach;?></tbody></table>
<div class="actions"><button class="button" id="ovPdfPreview" type="button"><?=$txt('Xem/Xuất PDF','PDFを表示／出力')?></button></div><div id="ovExportProgress" class="status muted" role="status"></div></form></section></main>
<script type="application/json" id="ovExportRows"><?=json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script><script type="application/json" id="ovExportStamps"><?=json_encode($stamps,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.OV_WINDOWS_TICKET=true;window.OV_EXPORT_TEXT=<?=json_encode(['select'=>$txt('Hãy chọn ít nhất một đơn.','申請を選択してください。'),'error'=>$txt('Không thể tạo PDF','PDFを作成できません'),'previewing'=>$txt('Đang tạo PDF…','PDFを作成しています…')],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS)?>;</script><script src="<?=e(url('assets/overnight-export.js').'?v=0933')?>"></script></body></html>

