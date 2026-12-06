<?php
/** v0.9.41: Japanese A4 year-end dependency sheet, one page per selected worker. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/fuyou_common.php';
require_once __DIR__.'/../lib/fuyou_details.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit('Method not allowed');}
verify_csrf();
fy_details_ready($pdo);
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$year=(int)($_POST['year']??date('Y'));
if($year<2020||$year>2100){http_response_code(400);exit('Invalid year');}
$posted=$_POST['profile_ids']??[];
if(!is_array($posted)||count($posted)>100){http_response_code(400);exit('Invalid selection');}
$ids=[];
foreach($posted as $raw){
 if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,9}$/D',$raw)){http_response_code(400);exit('Invalid ID');}
 $ids[]=(int)$raw;
}
$ids=array_values(array_unique($ids));
if(!$ids){http_response_code(400);exit('Select at least one worker');}
$marks=implode(',',array_fill(0,count($ids),'?'));
$stmt=$pdo->prepare("SELECT id,trainee_name,email,company_label,has_spouse,spouse_name,spouse_dob FROM mg_fuyou_profiles WHERE id IN ($marks) ORDER BY company_label,trainee_name,id");
$stmt->execute($ids);$profiles=$stmt->fetchAll(PDO::FETCH_ASSOC);
if(count($profiles)!==count($ids)){http_response_code(404);exit('Selected worker not found');}
$depStmt=$pdo->prepare("SELECT d.full_name,d.relationship,d.birth_date,d.certificate_status,y.remittance_status,n.note AS review_note FROM mg_fuyou_dependents d JOIN mg_fuyou_year_entries y ON y.dependent_id=d.id AND y.tax_year=? AND y.is_selected=1 LEFT JOIN mg_fuyou_relationship_notes n ON n.dependent_id=d.id WHERE d.profile_id=? ORDER BY d.slot,d.id");
$docsStmt=$pdo->prepare('SELECT d.original_filename,m.uploaded_at FROM mg_fuyou_documents d LEFT JOIN mg_fuyou_document_metadata m ON m.document_id=d.id WHERE d.profile_id=? ORDER BY d.id');
$all=[];
foreach($profiles as $profile){
 $pid=(int)$profile['id'];$depStmt->execute([$year,$pid]);$deps=$depStmt->fetchAll(PDO::FETCH_ASSOC);
 $docsStmt->execute([$pid]);$attachments=$docsStmt->fetchAll(PDO::FETCH_ASSOC);
 $all[]=['profile'=>$profile,'deps'=>$deps,'attachments'=>$attachments];
}
function fy_print_status(string $s):string {return match($s){'ok'=>'〇 確認済','ng'=>'× 不備あり',default=>'－ 未確認'};}
function fy_print_status_class(string $s):string {return match($s){'ok'=>'ok','ng'=>'ng',default=>'pending'};}
function fy_print_age(?string $birth,int $year):?int {
 if(!$birth||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$birth,$m))return null;
 $by=(int)$m[1];return $by>=1900&&$by<=$year&&checkdate((int)$m[2],(int)$m[3],$by)?$year-$by:null;
}
function fy_print_date(?string $s):string {return $s?str_replace('-','/',substr($s,0,10)):'－';}
?>
<!doctype html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>扶養家族申告・書類確認一覧（<?=e((string)$year)?>年）</title>
<style>
*{box-sizing:border-box}html,body{margin:0;background:#e5e9ef;color:#192330;font-family:"Yu Gothic","Hiragino Kaku Gothic ProN","Meiryo",sans-serif;font-size:11px;line-height:1.5}
.toolbar{position:sticky;top:0;background:#fff;border-bottom:1px solid #ccd3df;padding:10px 22px;display:flex;justify-content:space-between;align-items:center;gap:12px;z-index:2}
.toolbar button{background:#206bc4;color:#fff;border:none;border-radius:6px;padding:9px 18px;cursor:pointer;font:inherit;font-size:13px}.toolbar small{color:#596579}
.sheet{width:210mm;min-height:297mm;margin:15px auto;background:#fff;padding:15mm 15mm 14mm;box-shadow:0 3px 15px #6c788440;position:relative;break-after:page;page-break-after:always}
.sheet:last-child{break-after:auto;page-break-after:auto}
.heading{display:flex;justify-content:space-between;align-items:flex-end;padding-bottom:10px;border-bottom:2px solid #1d3855}
.heading h1{font-size:18px;letter-spacing:.06em;margin:0}.heading .meta{font-size:11px;text-align:right;color:#475467}
.section{margin-top:17px;break-inside:auto}.section h2{font-size:12px;margin:0 0 6px;padding:5px 9px;background:#eef3f8;border-left:3px solid #375978;font-weight:700}
.info{display:grid;grid-template-columns:1fr 1fr;border-top:1px solid #dce2e9;border-left:1px solid #dce2e9}
.info .cell{display:grid;grid-template-columns:105px minmax(0,1fr);min-height:32px;border-bottom:1px solid #dce2e9;border-right:1px solid #dce2e9;align-items:center}
.cell .label{font-size:10px;color:#516073;padding:6px 7px;background:#f9fafb;height:100%;display:flex;align-items:center}.cell .value{padding:5px 8px;overflow-wrap:anywhere;font-weight:600}
table{border-collapse:collapse;width:100%;table-layout:fixed}th,td{border:1px solid #cbd5df;padding:6px 5px;text-align:center;vertical-align:middle;overflow-wrap:anywhere;font-size:10px}th{background:#eef3f8;font-weight:700}td.name{text-align:left;font-weight:600}.status{white-space:nowrap;font-weight:700}.status.ok{color:#14704c}.status.ng{color:#b42335}.status.pending{color:#656e7e}.muted{color:#657182}.small{font-size:9px}.note{font-size:10px;margin-top:9px;color:#536074}.paper-footer{font-size:9px;color:#64748b;display:flex;justify-content:space-between;margin-top:18px;padding-top:8px;border-top:1px solid #dce2e9}.empty{text-align:center;padding:20px;color:#788493}.doc-summary{display:flex;gap:20px;font-size:10px;margin-top:9px}
@page{size:A4 portrait;margin:0}
@media print{html,body{background:#fff;print-color-adjust:exact;-webkit-print-color-adjust:exact}.toolbar{display:none}.sheet{width:210mm;height:auto;min-height:297mm;margin:0;box-shadow:none;overflow:visible;padding:15mm 15mm 14mm;break-after:page;page-break-after:always}.sheet:last-child{break-after:auto;page-break-after:auto}tr{break-inside:avoid}.dependent-note{break-before:avoid}thead{display:table-header-group}}
@media screen and (max-width:850px){.sheet{transform-origin:top center;margin:10px auto;max-width:100%;min-height:0;padding:20px}.toolbar{flex-wrap:wrap}.info{grid-template-columns:1fr}}
</style></head><body>
<div class="toolbar"><div><strong>扶養家族申告・書類確認一覧</strong> <small>（<?=e((string)$year)?>年・<?=count($all)?>名）</small><div><small>「印刷 / PDF保存」→ 印刷先で「PDFとして保存」を選択してください。</small></div></div><button type="button" onclick="window.print()">印刷 / PDF保存</button></div>
<?php foreach($all as $i=>$item):$p=$item['profile'];$deps=$item['deps'];$total=count($deps);$certOk=0;$sendOk=0;foreach($deps as $d){if($d['certificate_status']==='ok')$certOk++;if($d['remittance_status']==='ok')$sendOk++;}?>
<article class="sheet">
<div class="heading"><h1>扶養家族申告・書類確認一覧</h1><div class="meta"><strong><?=e((string)$year)?>年 年末調整</strong><div>対象者 <?=($i+1)?> / <?=count($all)?></div></div></div>
<section class="section"><h2>1．労働者情報</h2><div class="info"><div class="cell"><span class="label">労働者氏名</span><span class="value"><?=e($p['trainee_name'])?></span></div><div class="cell"><span class="label">会社・事業所</span><span class="value"><?=e($p['company_label']?:'－')?></span></div><div class="cell"><span class="label">メールアドレス</span><span class="value"><?=e($p['email']?:'－')?></span></div><div class="cell"><span class="label">申告年度</span><span class="value"><?=e((string)$year)?>年</span></div></div></section>
<section class="section"><h2>2．配偶者情報</h2><div class="info"><div class="cell"><span class="label">配偶者の有無</span><span class="value"><?=$p['has_spouse']?'あり':'登録なし'?></span></div><div class="cell"><span class="label">配偶者氏名</span><span class="value"><?=e($p['has_spouse']?($p['spouse_name']?:'－'):'－')?></span></div><div class="cell"><span class="label">配偶者生年月日</span><span class="value"><?=e($p['has_spouse']?fy_print_date($p['spouse_dob']):'－')?></span></div><div class="cell"><span class="label">確認状況</span><span class="value muted">登録情報に基づく</span></div></div></section>
<section class="section"><h2>3．<?=e((string)$year)?>年の扶養対象者（選択済み）</h2><table><colgroup><col style="width:5%"><col style="width:23%"><col style="width:17%"><col style="width:16%"><col style="width:10%"><col style="width:15%"><col style="width:14%"></colgroup><thead><tr><th>No.</th><th>扶養者氏名</th><th>本人との関係</th><th>生年月日</th><th>年齢*</th><th>親族関係証明</th><th>送金確認</th></tr></thead><tbody>
<?php foreach($deps as $n=>$d):$age=fy_print_age($d['birth_date'],$year);?><tr><td><?=$n+1?></td><td class="name"><?=e($d['full_name']?:'氏名未登録')?></td><td><?=e(fy_relation_export($d['relationship'])?:'－')?></td><td><?=e(fy_print_date($d['birth_date']))?></td><td><?=$age===null?'－':$age.'歳'?></td><td><span class="status <?=fy_print_status_class((string)$d['certificate_status'])?>"><?=e(fy_print_status((string)$d['certificate_status']))?></span></td><td><span class="status <?=fy_print_status_class((string)$d['remittance_status'])?>"><?=e(fy_print_status((string)$d['remittance_status']))?></span></td></tr><?php if(trim((string)($d['review_note']??''))!==''):?><tr class="dependent-note"><td></td><td colspan="6" style="text-align:left;white-space:pre-wrap"><strong>備考・関係の詳細：</strong><?=e($d['review_note'])?></td></tr><?php endif;?><?php endforeach;?>
<?php if(!$deps):?><tr><td colspan="7" class="empty">該当年度に選択された扶養対象者はいません。</td></tr><?php endif;?></tbody></table>
<div class="doc-summary"><span>対象人数：<strong><?=$total?>名</strong></span><span>親族関係証明確認：<strong><?=$certOk?> / <?=$total?></strong></span><span>送金確認：<strong><?=$sendOk?> / <?=$total?></strong></span></div>
<div class="note">* 年齢は<?=$year?>年12月31日時点。30～69歳の国外居住親族は原則として年間38万円以上の送金関係書類が必要です（例外あり）。</div></section>
<section class="section"><h2>4．添付PDF書類（本人共通）</h2><table><thead><tr><th style="width:8%">No.</th><th>ファイル名</th></tr></thead><tbody><?php foreach($item['attachments'] as $a=>$attachment):?><tr><td><?=$a+1?></td><td class="name"><?=e($attachment['original_filename'])?></td></tr><?php endforeach;?><?php if(!$item['attachments']):?><tr><td colspan="2">PDF未登録</td></tr><?php endif;?></tbody></table></section>
<div class="paper-footer"><span>AnMirai ・扶養家族管理</span><span>出力日：<?=e(date('Y/m/d'))?></span></div>
</article>
<?php endforeach;?></body></html>

