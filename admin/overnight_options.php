<?php
/** @esco-module : Danh mục của Giấy phép ngủ bên ngoài. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/overnight_common.php';
$error='';
try {
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        verify_csrf();
        $action=(string)($_POST['action']??'');
        $id=filter_var($_POST['id']??null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        if ($action==='save') {
            $kind=ov_input('kind',20);
            if (!in_array($kind,['reason','place','manager'],true)) throw new RuntimeException(t('invalid_data'));
            $ja=ov_input('label_ja',250);$vi=ov_input('label_vi',250);
            $order=filter_var($_POST['sort_order']??'100', FILTER_VALIDATE_INT);
            if ($order===false || $order<0 || $order>9999) throw new RuntimeException(t('invalid_data'));
            $active=isset($_POST['is_active'])?1:0;
            if ($ja===''||$vi==='') throw new RuntimeException(t('ov_required'));
            if ($id) {
                $q=$pdo->prepare('UPDATE mg_overnight_options SET kind=?, label_ja=?, label_vi=?, sort_order=?, is_active=? WHERE id=?');
                $q->execute([$kind,$ja,$vi,$order,$active,$id]);
                if ($q->rowCount()===0) {
                    $exists=$pdo->prepare('SELECT id FROM mg_overnight_options WHERE id=?');$exists->execute([$id]);
                    if (!$exists->fetchColumn()) throw new RuntimeException(t('not_found'));
                }
            } else {
                $q=$pdo->prepare('INSERT INTO mg_overnight_options(kind,label_ja,label_vi,sort_order,is_active) VALUES(?,?,?,?,?)');
                $q->execute([$kind,$ja,$vi,$order,$active]);
            }
        } elseif ($action==='delete') {
            if (!$id) throw new RuntimeException(t('invalid_data'));
            $q=$pdo->prepare('DELETE FROM mg_overnight_options WHERE id=?');$q->execute([$id]);
        } else throw new RuntimeException(t('invalid_data'));
        go_module('admin','overnight_options',['ok'=>1]);
    }
} catch (Throwable $ex) {
    error_log('OV options: '.$ex->getMessage());
    $error=$ex instanceof PDOException ? t('ov_choice_duplicate') : $ex->getMessage();
}
try {$rows=$pdo->query('SELECT id,kind,label_ja,label_vi,sort_order,is_active FROM mg_overnight_options ORDER BY FIELD(kind,\'reason\',\'place\',\'manager\'),sort_order,id')->fetchAll(PDO::FETCH_ASSOC);}
catch(Throwable $ex){http_response_code(503);exit(e(t('ov_setup_needed')));}
require __DIR__.'/_layout.php'; admin_begin('ov_options_title','overnight_options');
?>
<link rel="stylesheet" href="<?=e(url('assets/overnight.css').'?v=0932')?>">
<div class="admin-content ov-page">
<section class="admin-card">
 <div class="admin-actions"><div><h1><?=e(t('ov_options_title'))?></h1><p class="muted"><?=e(t('ov_options_note'))?></p></div><button type="button" class="button-main" id="ovAddOption">＋ <?=e(t('ov_new'))?></button></div>
 <?php if($error):?><p role="alert" class="ov-error"><?=e($error)?></p><?php endif;?>
 <?php if(isset($_GET['ok'])):?><p role="status" class="ov-ok"><?=e(t('ov_saved'))?></p><?php endif;?>
 <div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e(t('ov_type'))?></th><th>日本語</th><th>Tiếng Việt</th><th><?=e(t('ov_order'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
 <?php foreach($rows as $r):?><tr><td><?=e(t('ov_type_'.$r['kind']))?></td><td><?=e($r['label_ja'])?></td><td><?=e($r['label_vi'])?></td><td><?=(int)$r['sort_order']?></td><td><?=e((int)$r['is_active']?t('enabled'):t('disabled'))?></td><td><button type="button" class="ov-edit-option" data-id="<?=(int)$r['id']?>"><?=e(t('edit'))?></button></td></tr><?php endforeach;?>
 </tbody></table></div>
</section></div>
<dialog class="ov-dialog ov-small" id="ovOptionsDialog" aria-labelledby="ovOptionsTitle">
  <form method="post" id="ovOptionsForm" action="<?=e(module_url('admin','overnight_options'))?>">
    <?=csrf_field()?>
    <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
    <h2 id="ovOptionsTitle"><?=e(t('ov_options_title'))?></h2>
    <label><?=e(t('ov_type'))?><select name="kind" required><option value="reason"><?=e(t('ov_type_reason'))?></option><option value="place"><?=e(t('ov_type_place'))?></option><option value="manager"><?=e(t('ov_type_manager'))?></option></select></label>
    <label>日本語<input name="label_ja" required maxlength="250"></label>
    <label>Tiếng Việt<input name="label_vi" required maxlength="250"></label>
    <label><?=e(t('ov_order'))?><input type="number" min="0" max="9999" name="sort_order" value="100" required></label>
    <label class="ov-inline"><input type="checkbox" name="is_active" value="1" checked> <?=e(t('enabled'))?></label>
    <div class="ov-toolbar"><button class="ov-button" type="submit"><?=e(t('save'))?></button><button class="ov-button ov-secondary" type="button" id="ovCloseOptions"><?=e(t('cancel'))?></button></div>
  </form>
  <form method="post" id="ovDeleteOption" action="<?=e(module_url('admin','overnight_options'))?>" hidden>
    <?=csrf_field()?>
    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="0">
    <button class="ov-danger" type="submit"><?=e(t('delete'))?></button>
  </form>
</dialog>
<script type="application/json" id="ovOptionData"><?=json_encode(array_column($rows,null,'id'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script>window.OV_OPTION_DELETE_CONFIRM=<?=json_encode(t('ov_delete_confirm'),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;</script>
<script src="<?=e(url('assets/overnight-options.js').'?v=0919')?>" defer></script>
<?php admin_end(); ?>
