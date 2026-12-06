<?php
/** Printable A4 exam — browser Print/Save as PDF: no server-side PDF libraries required. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/quiz_tools.php';
require_once __DIR__.'/../lib/exam_categories.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$id || $id<1){http_response_code(400);exit(e(t('invalid_data')));}
$includeKey=(($_GET['answer_key']??'')==='1');
$hasCats=exam_categories_ready($pdo);$hasImages=quiz_upgrade_ready($pdo);
$setStmt=$pdo->prepare('SELECT s.id,s.slug,s.title_vi,s.title_ja,s.pass_score'.($hasCats?',c.name_vi category_vi,c.name_ja category_ja':''). ' FROM mg_quiz_sets s '.($hasCats?'LEFT JOIN mg_exam_categories c ON c.id=s.category_id ':'').'WHERE s.id=? LIMIT 1');
$setStmt->execute([$id]);$exam=$setStmt->fetch();
if(!$exam){http_response_code(404);exit(e(t('not_found')));}
$fields='id,question_no,question_ja'.($hasImages?',image_path':',NULL AS image_path').($includeKey?',correct_answer':'');
$stmt=$pdo->prepare('SELECT '.$fields.' FROM mg_quiz_set_questions WHERE set_id=? AND is_active=1 ORDER BY question_no,id');
$stmt->execute([$id]);$questions=$stmt->fetchAll();
if(!$questions){http_response_code(404);exit(e(t('empty_data')));}
$missingImages=[];
foreach($questions as $q){$raw=(string)($q['image_path']??'');if($raw!=='' && (!quiz_safe_image($raw) || !is_file(__DIR__.'/../'.$raw)))$missingImages[]=(int)$q['question_no'];}
// Keep the question and key in exactly the same order, even when shuffled.
if(($_GET['shuffle']??'')==='1')shuffle($questions);
$title=(string)$exam['title_ja'];$category=$hasCats?($exam['category_ja']??''):'';
?>
<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> - <?=e(site_name())?></title>
<style>
@page{size:A4 portrait;margin:12mm 13mm 12mm}
*{box-sizing:border-box}html,body{margin:0;padding:0;background:#eef1f5;color:#111827}
body{font-family:"Noto Sans JP","Yu Gothic","Meiryo",sans-serif;font-size:11.2pt;line-height:1.52}
.sheet{width:210mm;margin:20px auto;background:white;padding:16mm 13mm;box-shadow:0 6px 24px #0002}
.toolbar{position:sticky;top:0;z-index:10;display:flex;justify-content:space-between;align-items:center;gap:10px;padding:11px 20px;background:#18335a;color:white}
.print-controls{display:flex;align-items:center;flex-wrap:wrap;gap:10px}.answer-key-options label{display:inline-flex;align-items:center;gap:6px;font-size:11pt;cursor:pointer}.toolbar button,.toolbar a{font:inherit;color:#173454;padding:7px 14px;border:0;border-radius:6px;background:white;cursor:pointer;text-decoration:none}
.sheet-header{text-align:center;margin-bottom:10mm}.sheet-header .brand{font-size:9pt;color:#657080;letter-spacing:.08em}.sheet-header h1{font-size:17pt;line-height:1.3;margin:4mm 0 2mm;font-weight:700}.sheet-header p{font-size:9.5pt;margin:0;color:#556070}
.student-line{display:flex;justify-content:space-between;gap:5mm;border-bottom:1px solid #ddd;padding:0 0 3mm;margin:4mm 0;white-space:nowrap;font-size:10.5pt}
.instruction{border:1px solid #aeb6c2;background:#f7f8fa;border-radius:4px;font-size:9.6pt;padding:3mm 4mm;margin:5mm 0}
.problem{display:flex;align-items:flex-start;gap:3.2mm;break-inside:avoid;page-break-inside:avoid;padding:4mm 0;border-bottom:1px dotted #cbd1dc}
.mark-box{border:1.4px solid #111;width:7mm;height:7mm;flex:0 0 7mm;margin-top:1mm}
.problem-body{min-width:0;flex:1}.question{font-size:11pt;white-space:pre-line;overflow-wrap:anywhere}
.problem-image{display:block;object-fit:contain;max-width:100%;max-height:55mm;width:auto;height:auto;margin-top:2.4mm;border:1px solid #e1e5eb;border-radius:3px}
.answer-key-page{page-break-before:always;break-before:page}.answer-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:4mm 6mm;margin-top:8mm}.answer-entry{border-bottom:1px dotted #bdc4ce;padding:2mm 0;font-size:11pt}.answer-key-note{font-size:9pt;color:#657080}.score-line{margin-top:9mm;display:flex;justify-content:space-between;font-size:10pt;border-top:1px solid #889;padding-top:3mm}
.small{font-size:10pt;color:#56616e}
@media print{html,body{background:#fff!important;print-color-adjust:exact}.answer-key-page{break-before:page;page-break-before:always}.sheet{width:auto;margin:0;padding:0;box-shadow:none}.toolbar{display:none!important}.problem{break-inside:avoid;page-break-inside:avoid}.sheet-header{margin-bottom:6mm}.problem-image{max-height:55mm}}
@media screen and (max-width:700px){.sheet{width:auto;padding:16px;margin:0}.toolbar{flex-wrap:wrap}.student-line{white-space:normal}}
</style></head><body>
<div class="toolbar"><div><?=e(t('print_preview'))?> · <?=e(t('print_hint'))?></div><div class="print-controls"><form method="get" action="<?=e((string)parse_url(exam_print_url($id),PHP_URL_PATH))?>" class="answer-key-options"><input type="hidden" name="id" value="<?=$id?>"><?php if(($_GET['shuffle']??'')==='1'):?><input type="hidden" name="shuffle" value="1"><?php endif;?><label><input type="checkbox" name="answer_key" value="1" <?=$includeKey?'checked':''?> onchange="this.form.requestSubmit()"> <?=e(t('print_with_key'))?></label></form><a href="<?=e(module_url('admin','exams'))?>"><?=e(t('back'))?></a> <button id="printButton" type="button" <?= $missingImages?'disabled':'' ?> onclick="window.print()"><?=e(t('print_save_pdf'))?></button></div></div>
<?php if($missingImages):?><div class="print-warning" style="max-width:210mm;margin:8px auto;padding:14px;background:#fff4cf;color:#6b3900"><?=e(t('print_missing_image'))?> #<?=e(implode(', ',$missingImages))?></div><?php endif;?>
<main class="sheet"><header class="sheet-header"><div class="brand"><?=e(site_name())?></div><h1><?=e($title)?></h1><?php if($category):?><p><?=e($category)?></p><?php endif;?></header>
<div class="student-line"><span>氏名：＿＿＿＿＿＿＿＿＿＿＿＿＿</span><span>会社名：＿＿＿＿＿＿＿＿＿＿＿＿＿</span></div>
<div class="student-line"><span>実施日：＿＿＿＿年＿＿月＿＿日</span><span>問題数：<?=count($questions)?>問　合格：<?=e((string)$exam['pass_score'])?>問以上</span></div>
<div class="instruction">回答方法：各問題の左の □ に、正しい場合は「〇」、間違っている場合は「✖」を記入してください。</div>
<?php foreach($questions as $i=>$q):?>
<section class="problem"><div class="mark-box" aria-label="回答欄"></div><div class="problem-body"><div class="question"><strong>問題<?=($i+1)?>．</strong><?=e($q['question_ja'])?></div>
<?php $image=quiz_safe_image($q['image_path']??null);if($image && is_file(__DIR__.'/../'.$image)):?><img class="problem-image" src="<?=e(url($image))?>" alt="問題<?=($i+1)?>の参考画像" loading="eager"><?php endif;?></div></section>
<?php endforeach;?>
<div class="score-line"><span>得点：＿＿＿＿ / <?=count($questions)?></span><span>結果：□ 合格　□ 不合格</span></div></main>
<?php if($includeKey):?>
<section class="sheet answer-key-page" aria-label="<?=e(t('answer_key'))?>">
<header class="sheet-header"><div class="brand"><?=e(site_name())?> · <?=e(t('answer_key'))?></div><h1><?=e($title)?></h1><p><?=e(t('answer_key_admin_notice'))?></p></header>
<div class="answer-grid"><?php foreach($questions as $i=>$q):?><div class="answer-entry"><strong>問題<?=$i+1?></strong>　<?=($q['correct_answer']??'')==='A'?'〇':'✖'?></div><?php endforeach;?></div>
<p class="answer-key-note"><?=e(t('answer_key_admin_notice'))?></p>
</section>
<?php endif;?>
<script>
const btn=document.getElementById('printButton');
const images=[...document.querySelectorAll('.problem-image')];
function checkImgs(){if(images.some(i=>i.complete && i.naturalWidth===0)){btn.disabled=true;document.querySelector('.print-warning')?.remove();const warn=document.createElement('p');warn.className='print-warning';warn.textContent=<?=json_encode(t('print_missing_image'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;warn.style.cssText='margin:8px auto;max-width:210mm;background:#fff4cf;padding:14px;color:#6b3900';document.querySelector('.toolbar').after(warn);}}
images.forEach(i=>i.addEventListener('error',checkImgs));window.addEventListener('load',checkImgs);
</script>
</body></html>
