<?php
declare(strict_types=1);
/**
 * AnMirai dynamic module router & shared menu block.
 * Scans real entry files in /admin and /modules, no hard-coded href registry.
 * Optional per-module metadata in /menu/meta/{admin|public}/{slug}.php.
 */
function menu_area_dir(string $area):string {
    if (!in_array($area, ['admin','public'], true)) throw new InvalidArgumentException('Invalid menu area');
    return __DIR__ . ($area==='admin'?'/admin':'/modules');
}
function menu_registry(string $area):array {
    static $cache=[];
    if (isset($cache[$area])) return $cache[$area];
    $directory=menu_area_dir($area); $items=[];
    foreach (glob($directory.'/*.php') ?: [] as $filename) {
        $slug=basename($filename,'.php');
        if(in_array($slug,['categories','medical','medical_file','medical_stats','medical_settings','profile_photo','profile_photos','profile_photo_export','pdf_form','pdf_form_api','pdf_form_designer','pdf_form_file','pdf_form_fill','pdf_form_history','exams','quiz','quiz_import','print_exam','statistics','overnight','overnight_bulk_edit','overnight_export','overnight_export_log','overnight_options','overnight_stamps','management_records','management_comments','management_stats','companies','companies_import','company_contacts','company_visit_reports','dispatch_companies','chinachess','xiangqi','billiards'],true))continue;
        if ($slug==='xiangqi') continue; // The old route only redirects to chinachess.
        // Retired screen: never expose even if an old file remains on the hosting.
        if ($area==='admin' && in_array($slug,['visa','selective_backup','overnight_export','members_pending'],true)) continue;
        // Retired public placeholders must not remain as empty children under Member.
        if ($area==='public' && in_array($slug,['member_profile','member_notifications'],true)) continue;
        // Only safe top-level PHP entry points. Internal helpers start with '_'.
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $slug)) continue;
        $metaFile=__DIR__.'/menu/meta/'.$area.'/'.$slug.'.php';
        // Require a packaged metadata file OR a one-line opt-in marker.
        // Old leftover PHP scripts on the hosting must not reappear as broken menus.
        if (!is_file($metaFile)) {
            $head=file_get_contents($filename,false,null,0,2048);
            if (!is_string($head) || !str_contains($head,'@esco-module')) continue;
        }
        $meta=[];
        if (is_file($metaFile)) {
            $read=require $metaFile;
            if (is_array($read)) $meta=$read;
        }
        // Unregistered admin modules are Admin-only by default (fail closed).
        $allowedDefault=$area==='admin'?['admin']:['member','user','staff','mod','super_mod','admin'];
        $declaredRoles=$meta['roles']??$allowedDefault;
        $roles=is_array($declaredRoles) ? array_values(array_intersect($declaredRoles, ['guest','member','user','staff','mod','super_mod','admin'])) : $allowedDefault;
        if(in_array('mod',$roles,true)&&!in_array('super_mod',$roles,true))$roles[]='super_mod';
        $items[$slug]=[
            'id'=>$area.':'.$slug,
            'area'=>$area,
            'slug'=>$slug,
            'file'=>$slug.'.php',
            'label'=>(string)($meta['label'] ?? ($area==='admin' ? $slug : 'nav_'.$slug)),
            'icon'=>(string)($meta['icon']??'▤'),
            'order'=>(int)($meta['order']??500),
            'roles'=>$roles,
            'parent'=>(string)($meta['parent']??''),
            'group_label'=>(string)($meta['group_label']??''),
            'is_group'=>false,
        ];
    }
    // Optional virtual menu groups. A group is not a page and has no URL.
    // A new parent menu can be added by creating just one metadata file.
    foreach(glob(__DIR__.'/menu/meta/'.$area.'/*.php') ?: [] as $groupFile){
        $slug=basename($groupFile,'.php');
        if(in_array($slug,['medical_group','profile_photo_group','quiz_group','overnight_group','companies_group','management_group'],true))continue;
        if(isset($items[$slug]) || !preg_match('/^[a-z][a-z0-9_]*$/D',$slug))continue;
        $meta=require $groupFile;
        if(!is_array($meta) || ($meta['type']??'')!=='group')continue;
        $defaultRoles=$area==='admin'?['admin']:['member','user','staff','mod','super_mod','admin'];
        $declaredRoles=$meta['roles']??$defaultRoles;
        $roles=is_array($declaredRoles)?array_values(array_intersect($declaredRoles,['guest','member','user','staff','mod','super_mod','admin'])):$defaultRoles;
        if(in_array('mod',$roles,true)&&!in_array('super_mod',$roles,true))$roles[]='super_mod';
        $items[$slug]=[
            'id'=>$area.':'.$slug,'area'=>$area,'slug'=>$slug,'file'=>null,
            'label'=>(string)($meta['label']??$slug),
            'icon'=>(string)($meta['icon']??'▤'),
            'order'=>(int)($meta['order']??500),
            'roles'=>$roles,'parent'=>(string)($meta['parent']??''),
            'group_label'=>(string)($meta['group_label']??''),
            'is_group'=>true
        ];
    }
    uasort($items,static fn($a,$b)=>$a['order']<=>$b['order'] ?: strcasecmp($a['slug'],$b['slug']));
    return $cache[$area]=$items;
}
function module_exists(string $area,string $slug):bool {
    return isset(menu_registry($area)[$slug]);
}
function module_url(string $area,string $slug,array $query=[],string $fragment=''):string {
    $item=menu_registry($area)[$slug]??null;
    $disabledModules=['categories','medical','medical_file','medical_stats','medical_settings','profile_photo','profile_photos','profile_photo_export','pdf_form','pdf_form_api','pdf_form_designer','pdf_form_file','pdf_form_fill','pdf_form_history','exams','quiz','quiz_import','print_exam','statistics','overnight','overnight_bulk_edit','overnight_export','overnight_export_log','overnight_options','overnight_stamps','management_records','management_comments','management_stats','companies','companies_import','company_contacts','company_visit_reports','dispatch_companies','chinachess','xiangqi','billiards'];
    if($item && empty($item['is_group']))$path=($area==='admin'?'admin/':'modules/').$item['file'];
    elseif(in_array($slug,$disabledModules,true))$path=($area==='admin'?'admin/':'modules/').$slug.'.php';
    else throw new InvalidArgumentException('Unknown or non-navigable module: '.$area.'/'.$slug);
    $out=url($path);
    if ($query) $out.='?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    if ($fragment!=='') $out.='#'.rawurlencode(ltrim($fragment,'#'));
    return $out;
}
function go_module(string $area,string $slug,array $query=[],string $fragment=''):never {
    header('Location: '.module_url($area,$slug,$query,$fragment),true,303);
    exit;
}
function menu_current_area_slug():?array {
    $script=str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME']??''));
    $directory=basename(dirname($script));
    $area=$directory==='admin'?'admin':($directory==='modules'?'public':null);
    if ($area===null) return null;
    $slug=pathinfo($script,PATHINFO_FILENAME);
    return module_exists($area,$slug)?[$area,$slug]:null;
}
/** Persisted menu configuration; works with v0.8.x tables before adding sort_order. */
function menu_preferences():array {
    static $cached=null;
    if ($cached!==null) return $cached;
    $cached=[];
    try {
        try {
            $rows=db()->query('SELECT area,slug,is_visible,sort_order,role_visibility FROM mg_menu_visibility')->fetchAll();
        } catch(PDOException $ex) {
            try{$rows=db()->query('SELECT area,slug,is_visible,sort_order,NULL AS role_visibility FROM mg_menu_visibility')->fetchAll();}
            catch(PDOException $older){$rows=db()->query('SELECT area,slug,is_visible,NULL AS sort_order,NULL AS role_visibility FROM mg_menu_visibility')->fetchAll();}
        }
        foreach($rows as $row) $cached[$row['area'].':'.$row['slug']]=[
            'visible'=>(bool)$row['is_visible'],
            'order'=>$row['sort_order']===null?null:(int)$row['sort_order'],
            'roles'=>$row['role_visibility']===null?null:array_values(array_filter(explode(',',(string)$row['role_visibility'])))
        ];
    } catch(Throwable $ex) {
        // Fresh installation: the Admin menu settings page provisions the table.
        error_log('ESCO menu settings read: '.$ex->getMessage());
    }
    // Carry permission choices forward from the renamed game.
    foreach(['admin','public'] as $area){
        $newId=$area.':chinachess';
        $oldId=$area.':xiangqi';
        if(!isset($cached[$newId]) && isset($cached[$oldId]))$cached[$newId]=$cached[$oldId];
    }
    return $cached;
}
function menu_visibility():array {
    $state=[];
    foreach(menu_preferences() as $id=>$prefs) $state[$id]=$prefs['visible'];
    return $state;
}
/** Only called by the Super Admin menu-settings page. Does not touch employee/quiz data. */
function menu_ensure_schema():void {
    $pdo=db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS mg_menu_visibility (
      area VARCHAR(16) NOT NULL, slug VARCHAR(80) NOT NULL,
      is_visible TINYINT(1) NOT NULL DEFAULT 1,
      sort_order INT NULL DEFAULT NULL,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(area,slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $test=$pdo->query("SHOW COLUMNS FROM mg_menu_visibility LIKE 'sort_order'");
    if (!$test->fetch()) $pdo->exec('ALTER TABLE mg_menu_visibility ADD COLUMN sort_order INT NULL DEFAULT NULL');
    $test=$pdo->query("SHOW COLUMNS FROM mg_menu_visibility LIKE 'role_visibility'");
    if (!$test->fetch()) $pdo->exec('ALTER TABLE mg_menu_visibility ADD COLUMN role_visibility VARCHAR(255) NULL DEFAULT NULL');
    // v0.9.2: quiz used to be both the parent menu and the question-bank page.
    // Move only its legacy menu preference to the new virtual parent ONCE.
    $hasGroup=$pdo->query("SELECT 1 FROM mg_menu_visibility WHERE area='admin' AND slug='quiz_group' LIMIT 1")->fetchColumn();
    if(!$hasGroup){
        $old=$pdo->query("SELECT is_visible,sort_order FROM mg_menu_visibility WHERE area='admin' AND slug='quiz' LIMIT 1")->fetch();
        if($old){
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT IGNORE INTO mg_menu_visibility(area,slug,is_visible,sort_order) VALUES(?,?,?,?)')
                    ->execute(['admin','quiz_group',(int)$old['is_visible'],$old['sort_order']]);
                $pdo->prepare('UPDATE mg_menu_visibility SET is_visible=1,sort_order=NULL WHERE area=? AND slug=?')
                    ->execute(['admin','quiz']);
                $pdo->commit();
            } catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
        }
    }
}
function menu_set_visible(string $area,string $slug,bool $enabled):void {
    if (!module_exists($area,$slug))throw new InvalidArgumentException('Unknown menu module');
    if ($area==='admin' && in_array($slug,['menu_settings','site_configuration','system_group'],true) && !$enabled)throw new InvalidArgumentException('Mandatory menu');
    menu_ensure_schema();
    $stmt=db()->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible) VALUES(?,?,?) ON DUPLICATE KEY UPDATE is_visible=VALUES(is_visible)');
    $stmt->execute([$area,$slug,$enabled?1:0]);
}
function menu_roles_for_item(array $item,?array $preference=null):array {
    $normalize=static fn(string $role):string=>match($role){'member'=>'user','staff'=>'mod',default=>$role};
    $ceiling=array_map($normalize,$item['roles']);
    if(in_array('mod',$ceiling,true)&&!in_array('super_mod',$ceiling,true))$ceiling[]='super_mod';
    $stored=$preference['roles']??null;$roles=is_array($stored)?array_map($normalize,$stored):$ceiling;
    $roles=array_values(array_intersect(array_unique($roles),$ceiling,['guest','user','mod','super_mod','admin']));
    if($item['area']==='admin')$roles=array_values(array_intersect($roles,['admin','super_mod','mod']));
    if(in_array($item['slug'],['menu_settings','site_configuration','system_group'],true)&&$item['area']==='admin'&&!in_array('admin',$roles,true))$roles[]='admin';
    return $roles;
}
function menu_set_roles(string $area,string $slug,array $roles):void {
    if(!module_exists($area,$slug))throw new InvalidArgumentException('Unknown menu module');
    $allowed=$area==='admin'?['admin','super_mod','mod']:['guest','member','user','staff','mod','super_mod','admin'];
    $item=menu_registry($area)[$slug];$roles=array_values(array_intersect($allowed,array_unique(array_map('strval',$roles))));
    $ceiling=menu_roles_for_item($item,null);$roles=array_values(array_intersect($roles,$ceiling));
    if($area==='admin'&&in_array($slug,['menu_settings','site_configuration','system_group'],true)&&!in_array('admin',$roles,true))throw new InvalidArgumentException('Admin must retain system menu access');
    menu_ensure_schema();$stmt=db()->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible,role_visibility) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE role_visibility=VALUES(role_visibility)');
    sort($roles);$stmt->execute([$area,$slug,implode(',',$roles)]);
}
/** Save a set of role and public User-visibility choices together. */
function menu_save_permissions(array $changes):void {
    if(count($changes)<1||count($changes)>250)throw new InvalidArgumentException('Invalid menu permission batch');
    $clean=[];$reserved=['site_config','general_settings','theme_settings','support'];
    foreach($changes as $change){
        if(!is_array($change))throw new InvalidArgumentException('Invalid menu permission item');
        $area=(string)($change['area']??'');$slug=(string)($change['slug']??'');
        if(!in_array($area,['admin','public'],true)||!module_exists($area,$slug)||($area==='admin'&&in_array($slug,$reserved,true)))throw new InvalidArgumentException('Unknown menu item');
        $roles=$change['roles']??null;if(!is_array($roles))throw new InvalidArgumentException('Invalid menu roles');
        $item=menu_registry($area)[$slug];$ceiling=menu_roles_for_item($item,null);
        $roles=array_values(array_intersect($ceiling,array_unique(array_map('strval',$roles))));
        if($area==='admin'&&in_array($slug,['menu_settings','site_configuration','system_group'],true)&&!in_array('admin',$roles,true))throw new InvalidArgumentException('Admin must retain system menu access');
        $visible=null;if($area==='public'&&array_key_exists('visible',$change)){$value=$change['visible'];if(!is_bool($value))throw new InvalidArgumentException('Invalid User visibility');$visible=$value?1:0;}
        sort($roles);$clean[]=[$area,$slug,$visible,implode(',',$roles)];
    }
    menu_ensure_schema();$pdo=db();$pdo->beginTransaction();
    try{
        $public=$pdo->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible,role_visibility) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE is_visible=VALUES(is_visible),role_visibility=VALUES(role_visibility)');
        $publicRoleOnly=$pdo->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible,role_visibility) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE role_visibility=VALUES(role_visibility)');
        $admin=$pdo->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible,role_visibility) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE role_visibility=VALUES(role_visibility)');
        foreach($clean as [$area,$slug,$visible,$roles]){if($area==='public'&&$visible!==null)$public->execute([$area,$slug,$visible,$roles]);elseif($area==='public')$publicRoleOnly->execute([$area,$slug,$roles]);else $admin->execute([$area,$slug,$roles]);}
        $pdo->commit();
    }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}
}
function menu_move_to(string $area,string $slug,int $position):void {
    if (!module_exists($area,$slug))throw new InvalidArgumentException('Unknown menu module');
    menu_ensure_schema();
    $all=menu_grouped_items($area,false,false);
    $parent=$all[$slug]['parent'];
    // Sort ONLY within the same submenu level; a child never becomes a root menu.
    $siblings=array_values(array_filter($all,static fn($item)=>$item['parent']===$parent));
    $count=count($siblings);
    if ($position<1 || $position>$count)throw new InvalidArgumentException('Invalid menu position');
    $found=null;
    foreach($siblings as $index=>$item) if($item['slug']===$slug){$found=$item;array_splice($siblings,$index,1);break;}
    if(!$found)throw new InvalidArgumentException('Unknown menu module');
    array_splice($siblings,$position-1,0,[$found]);
    $pdo=db();$pdo->beginTransaction();
    try {
        $stmt=$pdo->prepare('INSERT INTO mg_menu_visibility(area,slug,is_visible,sort_order) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE sort_order=VALUES(sort_order)');
        foreach($siblings as $i=>$item) $stmt->execute([$area,$item['slug'],($i+1)*10]);
        $pdo->commit();
    } catch(Throwable $ex) { if($pdo->inTransaction())$pdo->rollBack();throw $ex; }
}
function menu_require_role(string $area):void {
    $current=menu_current_area_slug();
    if (!$current || $current[0]!==$area) return;
    $module=menu_registry($area)[$current[1]];
    $role=match(user()['role']??'guest'){'member'=>'user','staff'=>'mod',default=>user()['role']??'guest'};
    $prefs=menu_preferences()[$module['id']]??null;
    $allowed=in_array($role,menu_roles_for_item($module,$prefs),true);
    if($area==='public'&&$role==='user'&&$prefs!==null&&!$prefs['visible'])$allowed=false;
    if (!$allowed) {
        if($area==='public'&&$role==='guest')go('modules/user_login.php');
        http_response_code(403);
        exit(e(t('access_denied')));
    }
}
function menu_items(string $area,bool $visibleOnly=true,bool $roleFilter=true):array {
    $items=menu_registry($area);
    $prefs=menu_preferences();
    $role=match(user()['role']??'guest'){'member'=>'user','staff'=>'mod',default=>user()['role']??'guest'};
    $items=array_filter($items,static function($item)use($visibleOnly,$roleFilter,$role,$prefs){
        $preference=$prefs[$item['id']]??null;
        if($roleFilter && !in_array($role,menu_roles_for_item($item,$preference),true))return false;
        // The original show/hide switch is retained for User accounts. Other
        // roles are controlled by the explicit role permissions above.
        if($visibleOnly && $role==='user' && !in_array($item['id'],['admin:menu_settings','admin:system_group'],true) && $preference!==null && !$preference['visible'])return false;
        return true;
    });
    foreach($items as &$item){
        $preferred=$prefs[$item['id']]['order']??null;
        if($preferred!==null)$item['order']=$preferred;
    }
    unset($item);
    uasort($items,static fn($a,$b)=>($a['order']<=>$b['order']) ?: strcasecmp($a['slug'],$b['slug']));
    return $items;
}
/**
 * Return a stable parent-first list. Sibling positions are independent.
 * The parent and all descendants always move together in Menu Settings.
 * Orphan metadata remains visible at the root to permit repair; cycles are guarded.
 */
function menu_grouped_items(string $area,bool $visibleOnly=false,bool $roleFilter=false):array {
    $items=menu_items($area,$visibleOnly,$roleFilter);
    // When a registered parent is hidden or unavailable to this role, its entire
    // subtree stays hidden from navigation. Menu Settings (unfiltered) still
    // shows all children under their parent.
    if($visibleOnly || $roleFilter){
        $registered=menu_registry($area);
        do {
            $changed=false;
            foreach($items as $slug=>$item){
                if($item['parent']!=='' && isset($registered[$item['parent']]) && !isset($items[$item['parent']])){
                    unset($items[$slug]);$changed=true;
                }
            }
        } while($changed);
    }
    $children=[]; $roots=[];
    foreach($items as $slug=>$item){
        $parent=$item['parent'];
        if($parent!=='' && $parent!==$slug && isset($items[$parent])) $children[$parent][]=$slug;
        else $roots[]=$slug;
    }
    $out=[];$seen=[];
    $walk=function(string $slug,int $depth)use(&$walk,&$seen,&$out,$items,$children):void {
        if(isset($seen[$slug]))return;
        $seen[$slug]=true;
        $row=$items[$slug];$row['depth']=$depth;
        $row['has_children']=!empty($children[$slug]);
        $out[$slug]=$row;
        foreach($children[$slug]??[] as $child)$walk($child,$depth+1);
    };
    foreach($roots as $slug)$walk($slug,0);
    foreach(array_keys($items) as $slug)if(!isset($seen[$slug]))$walk($slug,0);
    return $out;
}
function menu_title(array $item):string {
    $key=$item['label'];
    $tr=t($key);
    return $tr===$key ? ucwords(str_replace('_',' ',$item['slug'])) : $tr;
}
function menu_render(string $area):void {
    $current=menu_current_area_slug();
    $active=($current && $current[0]===$area)?$current[1]:($area==='public' && basename((string)($_SERVER['SCRIPT_NAME']??''))==='index.php'?'home':null);
    $items=menu_grouped_items($area,true,true);
    foreach($items as $item){
        if($item['depth']!==0)continue;
        $children=array_filter($items,static fn($child)=>$child['parent']===$item['slug'] && $child['depth']===1);
        if($children){
            $isOpen=$active===$item['slug'] || isset($children[$active??'']);
            $groupClass=$area==='admin'?'nav-menu-group':'portal-nav-group';
            $games=$area==='public' && in_array($item['slug'],['games_group','life_support'],true);
            echo '<details class="'.e($groupClass).'"'
                .($games?' data-games-menu'.($isOpen?' data-active="true"':''):'')
                .($isOpen&&!$games?' open':'').'>';
            echo '<summary>'.($games?'':'<span class="nav-icon">'.e($item['icon']).'</span>')
                .'<span>'.e($item['group_label']!==''?t($item['group_label']):menu_title($item)).'</span></summary><div class="nav-submenu">';
            // Parent with its own module remains reachable without duplicating unrelated links.
            $group=!empty($item['is_group'])?array_values($children):array_merge([$item],array_values($children));
            foreach($group as $sub){
                $class=($area==='admin'?'nav-link nav-sub-link':'portal-nav-link portal-sub-link').($active===$sub['slug']?' active':'');
                echo '<a class="'.e($class).'" href="'.e(module_url($area,$sub['slug'])).'"'.($active===$sub['slug']?' aria-current="page"':'').'>'.e(menu_title($sub)).'</a>';
            }
            echo '</div></details>';
        }else{
            if(!empty($item['is_group']))continue;
            $on=$active===$item['slug'];
            $class=$area==='admin'?'nav-link'.($on?' active':''):'portal-nav-link'.($on?' active':'');
            $icon=$area==='admin'?'<span class="nav-icon">'.e($item['icon']).'</span>':'';
            echo '<a class="'.e($class).'"'.($on?' aria-current="page"':'').' href="'.e(module_url($area,$item['slug'])).'">'.$icon.e(menu_title($item)).'</a>';
        }
    }
}

// Apply the same per-role menu grant to direct URLs, not only to navigation.
// Refresh the account role before checking so a recently revoked role cannot
// continue through a stale session.
$currentRoute=menu_current_area_slug();
if($currentRoute!==null&&user()!==null)must_login();
if($currentRoute!==null&&$currentRoute[0]==='public')menu_require_role('public');
elseif($currentRoute!==null&&user()!==null)menu_require_role('admin');

