<?php
/** Quiz question bank: search/filter/list + single-record modal create/edit. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/quiz_tools.php';
$error=''; $ready=quiz_upgrade_ready($pdo);
function question_plain_from_html(string $html):string {
    return trim(html_entity_decode(strip_tags(str_ireplace(['</p>','</div>','<br>','<br/>'],"\n",$html)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $freshImage=null;
    try {
        if (!$ready) throw new RuntimeException(t('quiz_update_required'));
        $action=(string)($_POST['action']??'');
        $id=(int)($_POST['id']??0);
        if ($action==='save') {
            $setId=(int)($_POST['set_id']??0);
            $question=trim((string)($_POST['question_ja']??''));
            $answer=(string)($_POST['answer']??'');
            $html=quiz_clean_html((string)($_POST['explanation_html']??''));
            $plain=question_plain_from_html($html);
            if($setId<1 || $question==='' || char_len($question)>2000 || !in_array($answer,['A','B'],true) || $plain==='' || char_len($plain)>10000)throw new RuntimeException(t('invalid_data'));
            $setStmt=$pdo->prepare('SELECT id FROM mg_quiz_sets WHERE id=?');$setStmt->execute([$setId]);
            if(!$setStmt->fetch())throw new RuntimeException(t('not_found'));
            $old=null;
            if ($id>0) {
                $get=$pdo->prepare('SELECT id,set_id,image_path FROM mg_quiz_set_questions WHERE id=?');
                $get->execute([$id]);$old=$get->fetch();if(!$old)throw new RuntimeException(t('not_found'));
            }
            $image=$old?quiz_safe_image($old['image_path']):null;
            $uploaded=quiz_store_image($_FILES['image']??[]);
            if ($uploaded) { $freshImage=$uploaded;$image=$uploaded; }
            elseif (!empty($_POST['remove_image']))$image=null;
            $pdo->beginTransaction();
            if ($id>0) {
                $noSql='';$noParams=[];
                if ((int)$old['set_id']!==$setId) {
                    $s=$pdo->prepare('SELECT COALESCE(MAX(question_no),0)+1 FROM mg_quiz_set_questions WHERE set_id=?');$s->execute([$setId]);
                    $noSql=',question_no=?';$noParams[]=(int)$s->fetchColumn();
                }
                $params=array_merge([$setId,$question,$answer,$plain,$html,$image,isset($_POST['is_active'])?1:0],$noParams,[$id]);
                $pdo->prepare('UPDATE mg_quiz_set_questions SET set_id=?,question_ja=?,correct_answer=?,explanation_ja=?,explanation_html=?,image_path=?,is_active=?'.$noSql.' WHERE id=?')->execute($params);
            }else{
                $s=$pdo->prepare('SELECT COALESCE(MAX(question_no),0)+1 FROM mg_quiz_set_questions WHERE set_id=?');$s->execute([$setId]);
                $no=(int)$s->fetchColumn();
                $pdo->prepare('INSERT INTO mg_quiz_set_questions(set_id,question_no,question_ja,correct_answer,explanation_ja,explanation_html,image_path,is_active) VALUES(?,?,?,?,?,?,?,?)')->execute([$setId,$no,$question,$answer,$plain,$html,$image,isset($_POST['is_active'])?1:0]);
            }
            $pdo->commit();
            if ($old && $old['image_path'] && $old['image_path']!==$image)quiz_delete_image($old['image_path']);
        }elseif($action==='delete'){
            if($id<1)throw new RuntimeException(t('invalid_data'));
            $s=$pdo->prepare('SELECT image_path FROM mg_quiz_set_questions WHERE id=?');$s->execute([$id]);$row=$s->fetch();
            if(!$row)throw new RuntimeException(t('not_found'));
            $pdo->prepare('DELETE FROM mg_quiz_set_questions WHERE id=?')->execute([$id]);
            if($row['image_path'])quiz_delete_image($row['image_path']);
        }else throw new RuntimeException(t('invalid_data'));
        $query=['ok'=>1];
        if((int)($_POST['return_set']??0)>0)$query['set']=(int)$_POST['return_set'];
        if(trim((string)($_POST['return_q']??''))!=='')$query['q']=trim((string)$_POST['return_q']);
        go_module('admin','quiz',$query);
    }catch(Throwable $ex){
        if($pdo->inTransaction())$pdo->rollBack();
        if($freshImage)quiz_delete_image($freshImage);
        error_log('HRM quiz question save: '.$ex->getMessage());
        $error=$ex instanceof PDOException?t('save_failed'):$ex->getMessage();
    }
}
$sets=$pdo->query('SELECT id,slug,title_ja,title_vi,is_active FROM mg_quiz_sets ORDER BY id')->fetchAll();
$filterSet=max(0,(int)($_GET['set']??0));$q=trim((string)($_GET['q']??''));$page=max(1,(int)($_GET['p']??1));$limit=20;
$where=[];$params=[];
if($filterSet>0){$where[]='q.set_id=?';$params[]=$filterSet;}
if($q!==''){$where[]='(q.question_ja LIKE ? OR q.explanation_ja LIKE ? OR s.title_vi LIKE ? OR s.title_ja LIKE ?)';for($i=0;$i<4;$i++)$params[]='%'.$q.'%';}
$condition=$where?' WHERE '.implode(' AND ',$where):'';
$base=' FROM mg_quiz_set_questions q JOIN mg_quiz_sets s ON s.id=q.set_id';
$c=$pdo->prepare('SELECT COUNT(*)'.$base.$condition);$c->execute($params);$total=(int)$c->fetchColumn();$pages=max(1,(int)ceil($total/$limit));$page=min($pages,$page);
$columns='q.id,q.set_id,q.question_no,q.question_ja,q.correct_answer,q.explanation_ja,q.is_active,s.title_vi,s.title_ja';
$columns.=$ready?',q.image_path,q.explanation_html':',NULL AS image_path,NULL AS explanation_html';
$s=$pdo->prepare('SELECT '.$columns.$base.$condition.' ORDER BY s.id,q.question_no LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));$s->execute($params);$questions=$s->fetchAll();
// The text data is JSON-escaped before inclusion in the page, not placed in HTML event handlers.
$json=[];
foreach($questions as $item)$json[(string)$item['id']]=[
  'id'=>(int)$item['id'],'set_id'=>(int)$item['set_id'],'question_ja'=>$item['question_ja'],
  'answer'=>$item['correct_answer'],'explanation_html'=>$item['explanation_html']?:'<p>'.e($item['explanation_ja']).'</p>',
  'image_path'=>quiz_safe_image($item['image_path']), 'is_active'=>(int)$item['is_active']
];
require __DIR__.'/_layout.php';admin_begin('question_bank','quiz');
?>
<div class="admin-content">
  <section class="admin-card quiz-manager">
    <div class="admin-actions"><div><h1><?=e(t('question_bank'))?></h1><p class="muted"><?=e(t('quiz_questions_intro_v84'))?></p></div><div class="button-group"><a class="button-plain" href="<?=e(module_url('admin','exams'))?>"><?=e(t('question_sets'))?></a><a class="button-plain" href="<?=e(url('admin/quiz_import.php'.($filterSet?'?set='.$filterSet:'')))?>">▦ <?=e(lang()==='ja'?'一括入力':'Nhập liệu hàng loạt')?></a><button class="button-main js-new-question" type="button" <?=$ready?'':'disabled'?>>+ <?=e(t('add_question'))?></button></div></div>
    <?php if(!$ready):?><p class="msg-err"><?=e(t('quiz_update_required'))?> <a href="<?=e(url('admin/setup_quiz.php'))?>"><?=e(t('quiz_setup_run'))?></a></p><?php endif;?>
    <?php if($error):?><p class="msg-err"><?=e($error)?></p><?php endif;?><?php if((int)($_GET['imported']??0)>0):?><p class="msg-ok"><?=e(lang()==='ja'?'問題を登録しました':'Đã nhập '.(int)$_GET['imported'].' câu hỏi vào ngân hàng.')?></p><?php endif;?><?php result_message('saved');?>
    <form method="get" action="<?=e(module_url('admin','quiz'))?>" class="admin-actions"><div class="filters"><input type="search" name="q" value="<?=e($q)?>" placeholder="<?=e(t('search'))?>"><select name="set"><option value="0"><?=e(t('quiz_all_exams'))?></option><?php foreach($sets as $set):?><option value="<?=$set['id']?>" <?=$filterSet===(int)$set['id']?'selected':''?>><?=e($set[lang()==='ja'?'title_ja':'title_vi'])?></option><?php endforeach;?></select><button class="button-plain" type="submit"><?=e(t('search'))?></button></div><strong><?=e(t('count_items',['count'=>$total]))?></strong></form>
    <div class="table-scroll"><table class="hrm-table quiz-list"><thead><tr><th><?=e(t('question_no'))?></th><th><?=e(t('question_sets'))?></th><th><?=e(t('question_ja'))?></th><th><?=e(t('correct_answer'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
    <?php foreach($questions as $row):$id=(int)$row['id'];$image=quiz_safe_image($row['image_path']);?><tr>
      <td><?=e($row['question_no'])?></td><td><?=e($row[lang()==='ja'?'title_ja':'title_vi'])?></td>
      <td class="quiz-question-list-cell"><div><?=e($row['question_ja'])?></div><?php if($image):?><img src="<?=e(url($image))?>" alt="<?=e(t('quiz_question_image'))?>" loading="lazy" class="quiz-list-thumb"><?php endif;?></td>
      <td><?=e(t($row['correct_answer']==='A'?'answer_true':'answer_false'))?></td>
      <td><span class="quiz-status <?=$row['is_active']?'is-on':'is-off'?>"><?=e(t($row['is_active']?'enabled':'disabled'))?></span></td>
      <td><div class="quiz-row-actions"><button class="button-plain js-edit-question" data-question-id="<?=$id?>" type="button" <?=$ready?'':'disabled'?>><?=e(t('edit'))?></button>
        <form method="post" onsubmit="return confirmDelete(<?=e(json_encode(t('confirm_delete'),JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT))?>)"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$id?>"><input type="hidden" name="return_set" value="<?=$filterSet?>"><input type="hidden" name="return_q" value="<?=e($q)?>"><button class="button-danger" type="submit"><?=e(t('delete'))?></button></form></div></td>
    </tr><?php endforeach;?></tbody></table></div>
    <div class="admin-actions"><span><?=$page?> / <?=$pages?></span><div class="button-group"><?php if($page>1):?><a href="<?=e(module_url('admin','quiz',['set'=>$filterSet,'q'=>$q,'p'=>$page-1]))?>">← <?=e(t('back'))?></a><?php endif;?><?php if($page<$pages):?><a href="<?=e(module_url('admin','quiz',['set'=>$filterSet,'q'=>$q,'p'=>$page+1]))?>"><?=e(t('next_page'))?> →</a><?php endif;?></div></div>
  </section>
</div>
<dialog id="questionDialog" class="quiz-dialog" aria-labelledby="questionDialogTitle"><form method="post" enctype="multipart/form-data" id="questionForm" class="quiz-dialog-form">
<?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="qId" value="0"><input type="hidden" name="return_set" value="<?=$filterSet?>"><input type="hidden" name="return_q" value="<?=e($q)?>">
<div class="quiz-dialog-heading"><div><h2 id="questionDialogTitle"><?=e(t('add_question'))?></h2><p class="muted"><?=e(t('quiz_editor_hint'))?></p></div><button class="quiz-icon-close" type="button" data-close-dialog aria-label="<?=e(t('cancel'))?>">×</button></div>
<div class="quiz-dialog-body"><div class="quiz-fields-two"><label><?=e(t('question_sets'))?><select id="qSet" name="set_id" required><?php foreach($sets as $set):?><option value="<?=$set['id']?>"><?=e($set[lang()==='ja'?'title_ja':'title_vi'])?></option><?php endforeach;?></select></label><label><?=e(t('correct_answer'))?><select id="qAnswer" name="answer"><option value="A"><?=e(t('answer_true'))?></option><option value="B"><?=e(t('answer_false'))?></option></select></label></div>
<label class="quiz-field-full"><?=e(t('question_ja'))?><textarea id="qText" name="question_ja" rows="3" maxlength="2000" required></textarea></label>
<label class="quiz-field-full"><?=e(t('quiz_question_image'))?><input type="file" name="image" id="qImage" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,image/avif"><span class="muted"><?=e(t('quiz_image_limit'))?></span></label>
<div id="qCurrentImage" class="quiz-image-preview" hidden><img id="qPreview" alt="<?=e(t('quiz_question_image'))?>"><label><input type="checkbox" id="qRemoveImage" name="remove_image" value="1"> <?=e(t('quiz_remove_image'))?></label></div>
<div id="qImageResizePanel" class="quiz-image-resize-info" hidden><strong><?=e(lang()==='ja'?'画像サイズ':'Kích thước ảnh')?></strong><span><?=e(lang()==='ja'?'画像全体を維持し、縦横比を変更せず幅を最大1200 pxに調整します。1 MBを超える場合は全体を縮小して圧縮します。':'Giữ nguyên toàn bộ ảnh và tỷ lệ. Chiều ngang tối đa 1200 px; nếu ảnh quá 1 MB, hệ thống sẽ thu nhỏ đồng đều và nén thêm.')?></span><small id="qImageResizeStatus" class="muted" aria-live="polite"></small></div>
<div class="quiz-field-full"><label for="qEditor"><?=e(t('explanation_ja'))?></label><div class="quiz-rich-box" data-rich-box>
  <div class="quiz-rich-toolbar" role="toolbar" aria-label="<?=e(t('quiz_formatting'))?>"><button type="button" data-rich-cmd="bold" title="<?=e(t('quiz_bold'))?>"><b>B</b></button><button type="button" data-rich-cmd="italic" title="<?=e(t('quiz_italic'))?>"><i>I</i></button><button type="button" data-rich-style="text-transform" data-rich-value="uppercase" title="<?=e(t('quiz_uppercase'))?>">AA</button><span class="quiz-toolbar-separator"></span><label><?=e(t('quiz_font_size'))?><select data-rich-size><option value="">—</option><?php foreach([12,14,16,18,20,24,28] as $sz):?><option value="<?=$sz?>"><?=$sz?></option><?php endforeach;?></select></label><label><?=e(t('quiz_font_color'))?><input type="color" data-rich-color value="#223344"></label></div>
  <div id="qEditor" class="quiz-rich-content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?=e(t('explanation_ja'))?>" data-placeholder="<?=e(t('quiz_explanation_placeholder'))?>"></div><textarea class="quiz-rich-source" id="qHtml" name="explanation_html" hidden></textarea>
</div></div><label class="quiz-enabled-line"><input type="checkbox" id="qActive" name="is_active" value="1" checked> <?=e(t('enabled'))?></label></div>
<div class="quiz-dialog-footer"><button class="button-plain" type="button" data-close-dialog><?=e(t('cancel'))?></button><button class="button-main" type="submit"><?=e(t('save'))?></button></div>
</form></dialog>
<script type="application/json" id="questionData"><?=json_encode($json,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.ESCO_QUIZ_MODAL={newTitle:<?=json_encode(t('add_question'))?>,editTitle:<?=json_encode(t('edit_question'))?>,imageBase:<?=json_encode(url(''))?>,defaultSet:<?=json_encode((string)$filterSet)?>};</script>
<script src="<?=e(url('assets/quiz-editor.js').'?v=0986')?>"></script>
<?php admin_end(); ?>
