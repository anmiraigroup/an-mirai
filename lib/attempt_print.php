<?php
require_once __DIR__.'/attempt_review.php';
/** HTML A4 printing: browser Print > Save as PDF; no vendor dependencies. */
function hrm_attempt_print_page(PDO $pdo, ?int $ownerId):void {
    require_once __DIR__.'/quiz_tools.php';$durationReady=quiz_ensure_attempt_duration($pdo);
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit('Method not allowed');}
    verify_csrf();
    $raw=$_POST['attempt_ids']??[];
    if(!is_array($raw)){http_response_code(400);exit('Invalid selection');}
    $ids=[];
    foreach($raw as $item){if(!is_string($item)||!ctype_digit($item)|| (int)$item<1){http_response_code(400);exit('Invalid ID');}$ids[]=(int)$item;}
    $ids=array_values(array_unique($ids));
    if(!$ids||count($ids)>40){http_response_code(400);exit('Select 1–40 attempts');}
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $query='SELECT a.id,a.user_id,a.set_id,a.created_at,a.correct_count,a.total,a.passed,a.answers_json,'.($durationReady?'a.duration_seconds':'0 AS duration_seconds').',s.title_vi,s.title_ja,u.username,u.display_name FROM mg_quiz_set_attempts a LEFT JOIN mg_quiz_sets s ON s.id=a.set_id LEFT JOIN mg_users u ON u.id=a.user_id WHERE a.id IN ('.$marks.')';
    $params=$ids;
    if($ownerId!==null){$query.=' AND a.user_id=?';$params[]=$ownerId;}
    $stmt=$pdo->prepare($query);$stmt->execute($params);
    $rows=[];foreach($stmt as $r){$answers=json_decode((string)($r['answers_json']??''),true);$r['review_answers']=is_array($answers)&&array_is_list($answers)?$answers:[];$rows[(int)$r['id']]=$r;}
    // Do not render a partial batch if any attempt is inaccessible.
    if(count($rows)!==count($ids)){http_response_code(403);exit(e(hrm_review_label('Không có quyền xem một hoặc nhiều lượt thi.','選択した履歴の閲覧権限がありません。')));}
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html><html lang="<?=e(lang())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e(site_name())?> - <?=e(hrm_review_label('In lịch sử thi','受験履歴印刷'))?></title>
<style>
@page{size:A4;margin:13mm}body{font-family:Arial,"Noto Sans JP","Yu Gothic",sans-serif;font-size:11pt;color:#111;margin:0;line-height:1.45}h1{font-size:18pt;margin:0 0 15px}.toolbar{position:sticky;top:0;background:#f5f7fb;padding:12px;border-bottom:1px solid #ccc;margin-bottom:20px;display:flex;gap:12px;align-items:center}button{border:0;background:#1d62a6;color:white;border-radius:5px;padding:10px 16px;cursor:pointer}.sheet{break-after:page;page-break-after:always}.sheet:last-child{break-after:auto;page-break-after:auto}.metadata{width:100%;border-collapse:collapse;margin:14px 0}.metadata th,.metadata td{border:1px solid #bbb;padding:7px;text-align:left;vertical-align:top}.metadata th{width:18%;background:#f3f3f3}.q{border:1px solid #ddd;border-left:4px solid #248355;padding:8px 12px;margin:10px 0;break-inside:avoid;page-break-inside:avoid}.q.wrong{border-left-color:#c43c44}.q h3{font-size:11pt;margin:0 0 6px}.q p{margin:3px 0}.muted{color:#666}@media print{.toolbar{display:none}.sheet{margin:0}body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body><div class="toolbar"><strong><?=e(hrm_review_label('Chọn Máy in → Lưu thành PDF để xuất tệp.','印刷画面で「PDFとして保存」を選択してください。'))?></strong><button onclick="window.print()"><?=e(hrm_review_label('In / Lưu PDF','印刷・PDF保存'))?></button></div>
<?php foreach($ids as $id):$r=$rows[$id]; ?>
<article class="sheet"><h1><?=e(site_name())?> — <?=e(hrm_review_label('Kết quả bài thi','受験結果'))?> #<?=(int)$id?></h1>
<table class="metadata">
<tr><th><?=e(hrm_review_label('Người thi','受験者'))?></th><td><?=e((string)($r['display_name']?:$r['username']?:('#'.$r['user_id'])))?></td><th><?=e(hrm_review_label('Ngày thi','受験日時'))?></th><td><?=e($r['created_at'])?></td></tr>
<tr><th><?=e(hrm_review_label('Đề thi','試験'))?></th><td><?=e($r[lang()==='ja'?'title_ja':'title_vi']??('#'.$r['set_id']))?></td><th><?=e(hrm_review_label('Điểm','点数'))?></th><td><?=e($r['correct_count'])?> / <?=e($r['total'])?> — <?=e(t($r['passed']?'exam_pass':'exam_fail'))?></td></tr>
<tr><th><?=e(hrm_review_label('Thời gian làm','受験時間'))?></th><td colspan="3"><?php $duration=max(0,(int)($r['duration_seconds']??0));echo $duration?e(sprintf('%d:%02d',intdiv($duration,60),$duration%60)):'—';?></td></tr></table>
<?php if(!$r['review_answers']):?><p><?=e(hrm_review_label('Không có dữ liệu đáp án chi tiết.','解答詳細はありません。'))?></p><?php endif;?>
<?php foreach($r['review_answers'] as $index=>$a):if(!is_array($a))continue;$chosen=$a['chosen']??null;$correct=$a['correct']??null;$ok=$chosen===$correct&&in_array($correct,['A','B'],true); ?>
<section class="q <?=$ok?'':'wrong'?>"><h3><?=($index+1)?>. <?=e((string)($a['question']??'—'))?></h3><p><?=e(hrm_review_label('Đã chọn','選択した回答'))?>: <b><?=e(hrm_review_answer($chosen))?></b> | <?=e(hrm_review_label('Đáp án đúng','正しい回答'))?>: <b><?=e(hrm_review_answer($correct))?></b> — <?=e(hrm_review_label($ok?'Đúng':'Sai',$ok?'正解':'不正解'))?></p></section>
<?php endforeach;?></article><?php endforeach;?></body></html><?php
}
