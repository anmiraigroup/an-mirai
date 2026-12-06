<?php
/** Exam management: compact table with edit/add modal and active/hidden switch. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/exam_categories.php';
$categoriesReady=exam_categories_ready($pdo);$categories=exam_categories($pdo);
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 try{
  $action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);
  if($action==='save'){
   $slug=trim((string)($_POST['slug']??''));$vi=trim((string)($_POST['title_vi']??''));$ja=trim((string)($_POST['title_ja']??''));$pass=(int)($_POST['pass_score']??0);$active=isset($_POST['is_active'])?1:0;
   if(!$categoriesReady)throw new RuntimeException(t('v09_update_first'));
   $categoryId=(int)($_POST['category_id']??0);
   $checkCat=$pdo->prepare('SELECT COUNT(*) FROM mg_exam_categories WHERE id=?');$checkCat->execute([$categoryId]);
   if($categoryId<1 || !(int)$checkCat->fetchColumn())throw new RuntimeException(t('choose_category'));
   if($vi===''||$ja===''||char_len($vi)>255||char_len($ja)>255||$pass<1||$pass>20)throw new RuntimeException(t('invalid_data'));
   if($id>0){
     if($active){
       $check=$pdo->prepare('SELECT COUNT(*) FROM mg_quiz_set_questions WHERE set_id=? AND is_active=1');
       $check->execute([$id]);
       if((int)$check->fetchColumn()!==20)throw new RuntimeException(t('quiz_require_20_to_enable'));
     }
     $s=$pdo->prepare('UPDATE mg_quiz_sets SET title_vi=?,title_ja=?,pass_score=?,is_active=?,category_id=? WHERE id=?');$s->execute([$vi,$ja,$pass,$active,$categoryId,$id]);
   }else{
     if(!preg_match('/^[a-z0-9-]{3,100}$/D',$slug))throw new RuntimeException(t('invalid_data'));
     $s=$pdo->prepare('INSERT INTO mg_quiz_sets(slug,title_vi,title_ja,pass_score,is_active,category_id) VALUES(?,?,?,?,0,?)');$s->execute([$slug,$vi,$ja,$pass,$categoryId]);
   }
  }elseif($action==='delete'){
    if($id<1)throw new RuntimeException(t('invalid_data'));
    $s=$pdo->prepare('SELECT COUNT(*) FROM mg_quiz_set_attempts WHERE set_id=?');$s->execute([$id]);
    if((int)$s->fetchColumn()>0)throw new RuntimeException(t('quiz_has_attempts'));
    require_once __DIR__.'/../lib/quiz_tools.php';
    $s=$pdo->prepare('SELECT image_path FROM mg_quiz_set_questions WHERE set_id=?');$s->execute([$id]);$paths=$s->fetchAll(PDO::FETCH_COLUMN);
    $pdo->prepare('DELETE FROM mg_quiz_sets WHERE id=?')->execute([$id]);
    foreach($paths as $path)quiz_delete_image($path);
  }else throw new RuntimeException(t('invalid_data'));
  go_module('admin','exams',['ok'=>1]);
 }catch(Throwable $ex){error_log('HRM exam save: '.$ex->getMessage());$error=$ex instanceof PDOException?t('save_failed'):$ex->getMessage();}
}
$q=trim((string)($_GET['q']??''));$categoryFilter=max(0,(int)($_GET['category']??0));$page=max(1,(int)($_GET['p']??1));$limit=25;
$where=[];$params=[];
if($q!==''){$where[]='(s.slug LIKE ? OR s.title_vi LIKE ? OR s.title_ja LIKE ?)';$params=array_fill(0,3,'%'.$q.'%');}
if($categoryFilter>0 && $categoriesReady){$where[]='s.category_id=?';$params[]=$categoryFilter;}
$condition=$where?' WHERE '.implode(' AND ',$where):'';
$c=$pdo->prepare('SELECT COUNT(*) FROM mg_quiz_sets s'.$condition);$c->execute($params);$total=(int)$c->fetchColumn();$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
$catColumn=$categoriesReady?',s.category_id,c.name_vi category_vi,c.name_ja category_ja':',NULL category_id,NULL category_vi,NULL category_ja';
$catJoin=$categoriesReady?' LEFT JOIN mg_exam_categories c ON c.id=s.category_id':'';
$s=$pdo->prepare('SELECT s.*'.$catColumn.',(SELECT COUNT(*) FROM mg_quiz_set_questions a WHERE a.set_id=s.id AND a.is_active=1) active_count FROM mg_quiz_sets s'.$catJoin.$condition.' ORDER BY s.id ASC LIMIT '.$limit.' OFFSET '.(($page-1)*$limit));$s->execute($params);$sets=$s->fetchAll();
$json=[];foreach($sets as $row)$json[(string)$row['id']]=['id'=>(int)$row['id'],'slug'=>$row['slug'],'title_vi'=>$row['title_vi'],'title_ja'=>$row['title_ja'],'pass_score'=>(int)$row['pass_score'],'active_count'=>(int)$row['active_count'],'category_id'=>(int)($row['category_id']??0),'is_active'=>(int)$row['is_active']];
require __DIR__.'/_layout.php';admin_begin('question_sets','exams');
?>
<div class="admin-content"><section class="admin-card quiz-manager"><div class="admin-actions"><div><h1><?=e(t('question_sets'))?></h1><p class="muted"><?=e(t('quiz_exam_intro'))?></p></div><div class="button-group"><a href="<?=e(module_url('admin','categories'))?>" class="button-plain"><?=e(t('exam_categories'))?></a><a href="<?=e(module_url('admin','statistics'))?>" class="button-plain"><?=e(t('quiz_statistics'))?></a><a href="<?=e(module_url('admin','quiz'))?>" class="button-plain"><?=e(t('question_bank'))?></a><button type="button" class="button-main js-new-exam" <?=$categoriesReady?'':'disabled'?>>+ <?=e(t('add_exam'))?></button></div></div>
<?php if(!$categoriesReady):?><p class="msg-err"><?=e(t('v09_update_first'))?> <a href="<?=e(url('admin/setup_exam_v09.php'))?>"><?=e(t('run_upgrade'))?></a></p><?php endif;?>
<?php if($error):?><p class="msg-err"><?=e($error)?></p><?php endif;?><?php result_message('saved');?>
<form method="get" action="<?=e(module_url('admin','exams'))?>" class="admin-actions"><div class="filters"><input type="search" name="q" value="<?=e($q)?>" placeholder="<?=e(t('search'))?>"><select name="category"><option value="0"><?=e(t('all_categories'))?></option><?php foreach($categories as $cat):?><option value="<?=$cat['id']?>" <?=$categoryFilter===(int)$cat['id']?'selected':''?>><?=e(exam_category_label($cat))?></option><?php endforeach;?></select><button class="button-plain" type="submit"><?=e(t('search'))?></button></div><strong><?=e(t('count_items',['count'=>$total]))?></strong></form>
<div class="table-scroll"><table class="hrm-table quiz-list"><thead><tr><th><?=e(t('exam_code'))?></th><th><?=e(t('exam_name_vi'))?></th><th><?=e(t('exam_name_ja'))?></th><th><?=e(t('exam_categories'))?></th><th><?=e(t('question_count'))?></th><th><?=e(t('pass_score'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
<?php foreach($sets as $exam):$id=(int)$exam['id'];?><tr><td><strong><?=e($exam['slug'])?></strong></td><td><?=e($exam['title_vi'])?></td><td><?=e($exam['title_ja'])?></td><td><?=e($exam[lang()==='ja'?'category_ja':'category_vi']?:t('uncategorized'))?></td><td><?=e((string)$exam['active_count'])?> / 20</td><td><?=e((string)$exam['pass_score'])?> / 20</td><td><span class="quiz-status <?=$exam['is_active']?'is-on':'is-off'?>"><?=e(t($exam['is_active']?'enabled':'disabled'))?></span></td><td class="exam-actions-cell"><button type="button" class="exam-more-trigger" aria-label="<?=e(t('more_actions'))?>" aria-haspopup="menu" aria-expanded="false" data-exam-id="<?=$id?>" data-view-url="<?=e(module_url('admin','quiz',['set'=>$id]))?>" data-print-url="<?=e(exam_print_url($id))?>">⋯</button><button type="button" hidden class="js-edit-exam" data-exam-id="<?=$id?>"></button></td></tr><?php endforeach;?></tbody></table></div>
<div class="admin-actions"><span><?=$page?> / <?=$pages?></span><div class="button-group"><?php if($page>1):?><a href="<?=e(module_url('admin','exams',['q'=>$q,'category'=>$categoryFilter,'p'=>$page-1]))?>">← <?=e(t('back'))?></a><?php endif;?><?php if($page<$pages):?><a href="<?=e(module_url('admin','exams',['q'=>$q,'category'=>$categoryFilter,'p'=>$page+1]))?>"><?=e(t('next_page'))?> →</a><?php endif;?></div></div></section></div>
<div class="exam-actions-popover" id="examActionsPopover" role="menu" hidden></div>
<form id="examDeleteForm" method="post" action="<?=e(module_url('admin','exams'))?>" hidden><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" id="examDeleteId" value="0"></form>
<script>window.ESCO_EXAM_ACTIONS={view:<?=json_encode(t('view_questions'))?>,print:<?=json_encode(t('print_save_pdf'))?>,edit:<?=json_encode(t('edit'))?>,del:<?=json_encode(t('delete'))?>,confirm:<?=json_encode(t('quiz_delete_confirm'))?>};</script>
<dialog id="examDialog" class="quiz-dialog quiz-dialog-small" aria-labelledby="examDialogTitle"><form method="post" class="quiz-dialog-form" id="examForm"><?=csrf_field()?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="eId" value="0"><div class="quiz-dialog-heading"><h2 id="examDialogTitle"><?=e(t('add_exam'))?></h2><button type="button" class="quiz-icon-close" data-close-dialog aria-label="<?=e(t('cancel'))?>">×</button></div><div class="quiz-dialog-body">
<label class="quiz-field-full"><?=e(t('exam_code'))?><input name="slug" id="eSlug" placeholder="electronics-4" required pattern="[a-z0-9-]{3,100}"><small class="muted" id="eSlugHint"><?=e(t('quiz_slug_fixed'))?></small></label>
<label class="quiz-field-full"><?=e(t('exam_name_vi'))?><input name="title_vi" id="eTitleVi" maxlength="255" required></label><label class="quiz-field-full"><?=e(t('exam_name_ja'))?><input name="title_ja" id="eTitleJa" maxlength="255" required></label>
<label class="quiz-field-full"><?=e(t('exam_categories'))?><select name="category_id" id="eCategory" required><option value=""><?=e(t('choose_category'))?></option><?php foreach($categories as $cat):?><option value="<?=$cat['id']?>"><?=e(exam_category_label($cat))?></option><?php endforeach;?></select></label>
<div class="quiz-fields-two"><label><?=e(t('pass_score'))?><input name="pass_score" id="ePass" type="number" min="1" max="20" value="12" required></label><label class="quiz-enabled-line"><input type="checkbox" name="is_active" id="eActive" value="1"> <?=e(t('enabled'))?></label></div></div><div class="quiz-dialog-footer"><button type="button" data-close-dialog class="button-plain"><?=e(t('cancel'))?></button><button class="button-main" type="submit"><?=e(t('save'))?></button></div></form></dialog>
<script type="application/json" id="examData"><?=json_encode($json,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.ESCO_EXAM_MODAL={newTitle:<?=json_encode(t('add_exam'))?>,editTitle:<?=json_encode(t('edit_exam'))?>};</script>
<script src="<?=e(url('assets/quiz-editor.js'))?>"></script>
<?php admin_end(); ?>
