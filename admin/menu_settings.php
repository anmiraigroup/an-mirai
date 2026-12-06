<?php
require __DIR__.'/_init.php';must_superadmin();$error='';
try{menu_ensure_schema();}catch(Throwable $ex){error_log('Menu schema: '.$ex->getMessage());$error=t('menu_upgrade_failed');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  verify_csrf();
  if($error!=='')throw new RuntimeException($error);
  $action=(string)($_POST['action']??'');
  if($action==='permissions_batch'){
   $payload=(string)($_POST['permissions_payload']??'');if(strlen($payload)>200000)throw new RuntimeException(t('invalid_data'));
   $changes=json_decode($payload,true,32,JSON_THROW_ON_ERROR);if(!is_array($changes))throw new RuntimeException(t('invalid_data'));menu_save_permissions($changes);
  }elseif($action==='order'){
   $area=(string)($_POST['area']??'');$slug=(string)($_POST['slug']??'');
   if(!in_array($area,['admin','public'],true)||!module_exists($area,$slug)||($area==='admin'&&in_array($slug,['site_config','general_settings','theme_settings','support'],true)))throw new RuntimeException(t('invalid_data'));
   menu_move_to($area,$slug,(int)($_POST['position']??0));
   if(str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json')){header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE);exit;}
  }else throw new RuntimeException(t('invalid_data'));
  go_module('admin','menu_settings',['ok'=>1]);
 }catch(Throwable $ex){error_log('Menu save: '.$ex->getMessage());$error=$ex instanceof PDOException?t('save_failed'):$ex->getMessage();if(str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json')){http_response_code(422);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>false,'error'=>$error],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}}
}
function cms_menu_setting_row(string $area,array $item,array $children,array $items,array $preferences):void{
 $slug=$item['slug'];$direct=$children[$slug]??[];$title=$item['group_label']!==''?t($item['group_label']):menu_title($item);$mandatory=in_array($item['id'],['admin:menu_settings','admin:site_configuration','admin:system_group'],true);$pref=$preferences[$item['id']]??null;$roles=menu_roles_for_item($item,$pref);$siblings=$children[$item['parent']]??[];$position=(int)array_search($slug,$siblings,true)+1;$depth=(int)$item['depth'];$options=array_values(array_intersect($area==='admin'?['admin','super_mod','mod']:['admin','super_mod','mod','user','guest'],menu_roles_for_item($item,null)));$userVisible=(bool)($pref['visible']??true);
 ?><tr class="cms-menu-table-row" data-menu-row data-slug="<?=e($slug)?>" data-area="<?=e($area)?>" data-parent="<?=e($item['parent'])?>" data-depth="<?=$depth?>" <?=$depth>0?'hidden':''?>>
 <td class="cms-menu-name-cell" style="--menu-depth:<?=$depth?>"><div class="cms-menu-name-wrap"><?php if($direct):?><button type="button" class="cms-menu-toggle" data-menu-toggle="<?=e($slug)?>" aria-expanded="false"><span class="cms-menu-icon" aria-hidden="true"><?=e($item['icon'])?></span><strong><?=e($title)?></strong></button><?php else:?><span class="cms-menu-leaf"><span class="cms-menu-icon" aria-hidden="true"><?=e($item['icon'])?></span><strong><?=e($title)?></strong></span><?php endif;?><?php if($direct):?><span class="cms-menu-child-count">(<?=count($direct)?>)</span><?php endif;?></div><small class="cms-menu-file-path" data-menu-file hidden><?=e($item['file']===null?(lang()==='ja'?'メニューグループ':'Nhóm menu'):($area==='admin'?'admin/':'modules/').$item['file'])?></small></td>
 <td class="cms-menu-position"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="order"><input type="hidden" name="area" value="<?=e($area)?>"><input type="hidden" name="slug" value="<?=e($slug)?>"><label><span class="visually-hidden"><?=e(t('menu_sort').' '.$title)?></span><select name="position" data-menu-order aria-label="<?=e(t('menu_sort').' '.$title)?>"><?php foreach($siblings as $index=>$sibling):?><option value="<?=$index+1?>" <?=$position===$index+1?'selected':''?>><?=$index+1?></option><?php endforeach;?></select></label></form></td>
 <td class="cms-menu-permission-cell"><div class="cms-menu-permissions" data-permission-list><?php foreach($options as $role):$label=$role==='super_mod'?'Super Mod':($role==='guest'?(lang()==='ja'?'ゲスト':'Khách'):(lang()==='ja'?match($role){'admin'=>'Admin','mod'=>'Mod','user'=>'User',default=>$role}:match($role){'admin'=>'Admin','mod'=>'Mod','user'=>'User',default=>$role}));$checked=in_array($role,$roles,true)&&!($area==='public'&&$role==='user'&&!$userVisible);?><label class="cms-menu-role-option"><input type="checkbox" value="<?=e($role)?>" data-permission-role <?=$checked?'checked':''?> <?=$mandatory&&$role==='admin'?'disabled':''?>><span><?=e($label)?></span></label><?php endforeach;?></div></td>
 </tr><?php foreach($direct as $child)if(isset($items[$child]))cms_menu_setting_row($area,$items[$child],$children,$items,$preferences);
}
$preferences=menu_preferences();require __DIR__.'/_layout.php';admin_begin('menu_settings','menu_settings'); ?>
<link rel="stylesheet" href="<?=e(url('assets/menu-configuration.css?v=1092'))?>">
<div class="admin-content"><section class="admin-card cms-menu-settings" data-menu-settings><div class="cms-menu-settings-heading"><div><h1><?=e(t('menu_settings'))?></h1><p class="muted"><?=e(lang()==='ja'?'チェックを変更するとすぐに保存されます。許可されていないロールは直接URLからも開けません。':'Quyền được lưu ngay khi bấm chọn. Vai trò không được cấp quyền cũng sẽ bị chặn khi mở liên kết trực tiếp.')?></p></div><div class="cms-menu-edit-actions"><span class="cms-menu-order-status" id="menuOrderStatus" aria-live="polite"></span><button class="button-plain" type="button" id="menuToggleFiles" aria-pressed="false"><?=e(lang()==='ja'?'メニューファイルを表示':'Hiện file menu')?></button></div></div>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?><?php result_message('saved');?>
<form method="post" id="menuPermissionSave"><?=csrf_field()?><input type="hidden" name="action" value="permissions_batch"><input type="hidden" name="permissions_payload" id="menuPermissionsPayload" value=""></form>
<?php foreach(['admin','public'] as $area):$items=menu_grouped_items($area,false,false);if($area==='admin')$items=array_filter($items,static fn($item)=>!in_array($item['slug'],['site_config','general_settings','theme_settings','support','selective_backup'],true));$children=[];foreach($items as $item)$children[$item['parent']][]=$item['slug'];$areaTitle=$area==='admin'?(lang()==='ja'?'システム管理':'Quản trị hệ thống'):(lang()==='ja'?'ポータル':'Cổng thông tin');?>
<details class="cms-menu-area" open><summary><span><?=e($areaTitle)?></span><small><?=count($items)?> <?=e(lang()==='ja'?'メニュー':'menu')?></small></summary><div class="cms-menu-table-wrap"><table class="cms-menu-table"><thead><tr><th><?=e(lang()==='ja'?'メニュー':'Menu')?></th><th><?=e(t('menu_sort'))?></th><th><?=e(lang()==='ja'?'メニュー閲覧権限':'Quyền xem menu')?></th></tr></thead><tbody><?php foreach($items as $item)if($item['parent']===''||!isset($items[$item['parent']]))cms_menu_setting_row($area,$item,$children,$items,$preferences);?></tbody></table></div></details>
<?php endforeach;?></section></div>
<script>
(()=>{
 const rows=[...document.querySelectorAll('[data-menu-row]')],form=document.getElementById('menuPermissionSave'),filesToggle=document.getElementById('menuToggleFiles');let filesVisible=false;
 filesToggle?.addEventListener('click',()=>{filesVisible=!filesVisible;document.querySelectorAll('[data-menu-file]').forEach(file=>file.hidden=!filesVisible);filesToggle.setAttribute('aria-pressed',filesVisible?'true':'false');filesToggle.textContent=filesVisible?<?=json_encode(lang()==='ja'?'メニューファイルを隠す':'Ẩn file menu',JSON_UNESCAPED_UNICODE)?>:<?=json_encode(lang()==='ja'?'メニューファイルを表示':'Hiện file menu',JSON_UNESCAPED_UNICODE)?>;});
 const descendants=slug=>rows.filter(row=>row.dataset.parent===slug);const toggleDesc=slug=>{for(const row of descendants(slug)){row.hidden=true;const nested=row.querySelector('[data-menu-toggle]');if(nested){nested.setAttribute('aria-expanded','false');nested.closest('tr')?.classList.remove('is-expanded');toggleDesc(nested.dataset.menuToggle)}}};const toggle=(btn,opening)=>{const slug=btn.dataset.menuToggle;btn.setAttribute('aria-expanded',opening?'true':'false');btn.closest('tr')?.classList.toggle('is-expanded',opening);for(const row of descendants(slug)){row.hidden=!opening;const nested=row.querySelector('[data-menu-toggle]');if(!opening&&nested){nested.setAttribute('aria-expanded','false');nested.closest('tr')?.classList.remove('is-expanded');toggleDesc(nested.dataset.menuToggle)}}};
 document.addEventListener('click',event=>{const btn=event.target.closest('[data-menu-toggle]');if(btn)toggle(btn,btn.getAttribute('aria-expanded')!=='true')});
 const orderStatus=document.getElementById('menuOrderStatus'),orderSelects=[...document.querySelectorAll('[data-menu-order]')];
 const orderText={saving:<?=json_encode(lang()==='ja'?'保存中…':'Đang lưu…',JSON_UNESCAPED_UNICODE)?>,saved:<?=json_encode(lang()==='ja'?'保存しました':'Đã lưu',JSON_UNESCAPED_UNICODE)?>,failed:<?=json_encode(lang()==='ja'?'保存できませんでした':'Không lưu được',JSON_UNESCAPED_UNICODE)?>};
 const saveUrl=<?=json_encode(url('admin/menu_settings_save.php'))?>;
 async function sendSettings(body){const response=await fetch(saveUrl,{method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});let result;try{result=await response.json()}catch(_){throw new Error(orderText.failed)}if(!response.ok||!result.ok)throw new Error(result.error||orderText.failed);return result;}
 document.querySelectorAll('[data-permission-role]').forEach(input=>input.addEventListener('change',async()=>{
  const row=input.closest('[data-menu-row]'),old=!input.checked,controls=[...row.querySelectorAll('[data-permission-role]')],roles=controls.filter(control=>control.checked).map(control=>control.value),item={area:row.dataset.area,slug:row.dataset.slug,roles};
  if(item.area==='public')item.visible=roles.includes('user');
  const body=new FormData(form);body.set('action','permission_single');body.set('permissions_payload',JSON.stringify([item]));controls.forEach(control=>control.disabled=true);if(orderStatus)orderStatus.textContent=orderText.saving;
  try{await sendSettings(body);controls.forEach(control=>control.dataset.saved=control.checked?'1':'0');if(orderStatus)orderStatus.textContent=orderText.saved;}
  catch(error){controls.forEach(control=>control.disabled=false);const payloadField=form.querySelector('[name="permissions_payload"]');if(payloadField)payloadField.value=JSON.stringify([item]);form.requestSubmit();return;}
  finally{controls.forEach(control=>control.disabled=false);}
 }));
 orderSelects.forEach(select=>select.dataset.savedPosition=select.value);
 function moveMenuRow(row,newPosition){
  const tbody=row.closest('tbody'),rows=[...tbody.querySelectorAll(':scope > tr[data-menu-row]')],siblings=rows.filter(item=>item.dataset.area===row.dataset.area&&item.dataset.parent===row.dataset.parent&&item.dataset.depth===row.dataset.depth);
  const blocks=siblings.map(start=>{const index=rows.indexOf(start),depth=Number(start.dataset.depth);let end=index+1;while(end<rows.length&&Number(rows[end].dataset.depth)>depth)end++;return{row:start,nodes:rows.slice(index,end)}});
  const from=blocks.findIndex(block=>block.row===row),to=Math.max(0,Math.min(blocks.length-1,newPosition-1));if(from<0||from===to)return;
  const reordered=blocks.slice(),[moved]=reordered.splice(from,1);reordered.splice(to,0,moved);
  const last=blocks[blocks.length-1].nodes.at(-1),after=last?.nextElementSibling||null,fragment=document.createDocumentFragment();
  for(const block of reordered)for(const node of block.nodes)fragment.append(node);
  tbody.insertBefore(fragment,after);
  reordered.forEach((block,index)=>{const item=block.row.querySelector('[data-menu-order]');if(item){item.value=String(index+1);item.dataset.savedPosition=item.value;}});
 }
 orderSelects.forEach(select=>select.addEventListener('change',async()=>{
  const target=select.value,old=select.dataset.savedPosition||target,body=new FormData(select.form);body.set('position',target);orderSelects.forEach(item=>item.disabled=true);if(orderStatus)orderStatus.textContent=orderText.saving;
  try{await sendSettings(body);moveMenuRow(select.closest('[data-menu-row]'),Number(target));if(orderStatus)orderStatus.textContent=orderText.saved;}
  catch(error){orderSelects.forEach(item=>item.disabled=false);select.form?.requestSubmit();return;}
  finally{orderSelects.forEach(item=>item.disabled=false);}
 }));
})();
</script><?php admin_end(); ?>
