<?php
/** Read-only attempt review. Always verify ownership in the SQL query. */
function hrm_attempt_review(PDO $pdo, int $id, ?int $ownerId=null): ?array {
    if ($id<=0) return null;
    require_once __DIR__.'/quiz_tools.php';$hasDuration=quiz_ensure_attempt_duration($pdo);
    $sql='SELECT a.id,a.user_id,a.set_id,a.created_at,a.correct_count,a.total,a.passed,a.answers_json,'.($hasDuration?'a.duration_seconds':'0 AS duration_seconds').', s.title_vi,s.title_ja,u.username,u.display_name FROM mg_quiz_set_attempts a LEFT JOIN mg_quiz_sets s ON s.id=a.set_id LEFT JOIN mg_users u ON u.id=a.user_id WHERE a.id=?';
    $params=[$id];
    if ($ownerId!==null) { $sql.=' AND a.user_id=?'; $params[]=$ownerId; }
    $stmt=$pdo->prepare($sql.' LIMIT 1');$stmt->execute($params);
    $record=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$record) return null;
    $decoded=json_decode((string)($record['answers_json']??''),true);
    $record['review_answers']=is_array($decoded)&&array_is_list($decoded)?$decoded:[];
    return $record;
}
function hrm_review_label(string $vi,string $ja):string {return lang()==='ja'?$ja:$vi;}
function hrm_review_answer($answer):string {
    if ($answer==='A')return hrm_review_label('○ Đúng','○ 正しい');
    if ($answer==='B')return hrm_review_label('✕ Sai','✕ 誤り');
    return hrm_review_label('Không có dữ liệu','データなし');
}
function hrm_attempt_review_render(array $r):void {
    $items=$r['review_answers'];$wrong=array_reduce($items,static fn($n,$a)=>$n+(isset($a['chosen'],$a['correct'])&&$a['chosen']!==$a['correct']?1:0),0);
    ?>
    <div class="hrm-review">
    <div class="hrm-review-summary">
        <div><small><?=e(hrm_review_label('Người thi','受験者'))?></small><strong><?=e((string)($r['display_name']?:$r['username']?:('#'.$r['user_id'])))?></strong></div>
        <div><small><?=e(hrm_review_label('Đề thi','試験'))?></small><strong><?=e((string)($r[lang()==='ja'?'title_ja':'title_vi']??('#'.$r['set_id'])))?></strong></div>
        <div><small><?=e(hrm_review_label('Ngày thi','受験日時'))?></small><strong><?=e((string)$r['created_at'])?></strong></div>
        <?php $duration=max(0,(int)($r['duration_seconds']??0));?><div><small><?=e(hrm_review_label('Thời gian làm','受験時間'))?></small><strong><?=$duration?sprintf('%d:%02d',intdiv($duration,60),$duration%60):'—'?></strong></div>
        <div><small><?=e(hrm_review_label('Điểm','得点'))?></small><strong><?=e((string)$r['correct_count'])?> / <?=e((string)$r['total'])?></strong></div>
        <div><small><?=e(hrm_review_label('Kết quả','結果'))?></small><strong><?=e(t($r['passed']?'exam_pass':'exam_fail'))?></strong></div>
        <div><small><?=e(hrm_review_label('Câu sai','不正解'))?></small><strong><?=count($items)?$wrong:'—'?></strong></div>
    </div>
    <?php if(!$items):?><p><?=e(hrm_review_label('Lượt thi này không có dữ liệu đáp án chi tiết.','この受験の解答詳細はありません。'))?></p><?php else:?>
    <div class="hrm-review-filter"><label><input type="checkbox" onchange="this.closest('.hrm-review').classList.toggle('hrm-only-wrong',this.checked)"> <?=e(hrm_review_label('Chỉ hiện câu trả lời sai','不正解のみ表示'))?></label></div>
    <?php foreach($items as $i=>$a):
        if(!is_array($a))continue;
        $chosen=$a['chosen']??null;$correct=$a['correct']??null;
        $known=($chosen==='A'||$chosen==='B')&&($correct==='A'||$correct==='B');
        $ok=$known&&$chosen===$correct;
        ?>
        <section class="hrm-review-question <?=$ok?'hrm-is-correct':'hrm-is-wrong'?>">
          <div class="hrm-review-question-head"><strong><?=($i+1)?>. <?=e((string)($a['question']??hrm_review_label('Không có nội dung câu hỏi','設問データなし')))?></strong><span><?=e($known?hrm_review_label($ok?'Đúng':'Sai',$ok?'正解':'不正解'):hrm_review_label('Chưa rõ','不明'))?></span></div>
          <div><?=e(hrm_review_label('Đã chọn','選択した回答'))?>: <b><?=e(hrm_review_answer($chosen))?></b></div>
          <div><?=e(hrm_review_label('Đáp án đúng','正しい回答'))?>: <b><?=e(hrm_review_answer($correct))?></b></div>
        </section>
    <?php endforeach;endif; ?>
    </div>
    <?php
}
function hrm_attempt_review_css():void { ?>
<style>
.hrm-review{margin:12px 0}.hrm-review-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:16px}
.hrm-review-summary>div{padding:12px;border:1px solid var(--tblr-border-color,#d7dce3);border-radius:9px;min-width:0}
.hrm-review-summary small{display:block;color:var(--tblr-secondary,#687483);font-size:12px}.hrm-review-summary strong{display:block;overflow-wrap:anywhere}
.hrm-review-filter{margin:14px 0}.hrm-review-question{margin:9px 0;padding:14px;border:1px solid var(--tblr-border-color,#d5dae2);border-left:4px solid #279464;border-radius:9px}
.hrm-review-question.hrm-is-wrong{border-left-color:#d44b55}.hrm-review-question-head{display:flex;justify-content:space-between;gap:12px;margin-bottom:8px}.hrm-review-question-head span{white-space:nowrap;font-weight:bold}.hrm-only-wrong .hrm-is-correct{display:none}
@media(max-width:700px){.hrm-review-summary{grid-template-columns:repeat(2,minmax(0,1fr))}.hrm-review-question-head{flex-wrap:wrap}}
</style><?php }

function hrm_attempt_selection_assets():void { ?>
<style>.hrm-selection-actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:10px 0 16px}.hrm-selection-actions label{display:flex;align-items:center;gap:6px}.hrm-table-scroll{overflow-x:auto}.hrm-attempt-table{width:100%;border-collapse:collapse;min-width:650px}.hrm-attempt-table th,.hrm-attempt-table td{padding:10px 9px;border-bottom:1px solid var(--tblr-border-color,#d6dce4);text-align:left}.hrm-attempt-table th:first-child{width:32px}</style>
<script>document.querySelectorAll('.hrm-print-selection').forEach(form=>{const master=form.querySelector('.hrm-check-all');const checks=[...form.querySelectorAll('input[name="attempt_ids[]"]')];master?.addEventListener('change',()=>checks.forEach(c=>c.checked=master.checked));checks.forEach(c=>c.addEventListener('change',()=>{master.checked=checks.length>0&&checks.every(x=>x.checked);master.indeterminate=checks.some(x=>x.checked)&&!master.checked}));form.addEventListener('submit',event=>{const count=checks.filter(c=>c.checked).length;if(count===0||count>40){event.preventDefault();alert(count===0?<?=json_encode(hrm_review_label('Hãy chọn ít nhất một lượt thi.','受験履歴を選択してください。'))?>:<?=json_encode(hrm_review_label('Chỉ in tối đa 40 lượt mỗi lần.','一度に印刷できるのは40件までです。'))?>)}})});</script>
<?php }
