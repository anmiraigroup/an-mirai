<?php
declare(strict_types=1);
/** Shared, escaped ESCO UI components. Layout and module actions remain caller-owned. */
function esco_ui_classes(string ...$classes):string {
    $clean=[];
    foreach($classes as $class){
        $class=trim((string)preg_replace('/[^a-zA-Z0-9_-]+/',' ', $class));
        if($class!=='')$clean[]=$class;
    }
    return implode(' ',array_unique($clean));
}

/** $actionsHtml is trusted markup assembled by the calling PHP view. */
function esco_ui_page_header(string $title,string $description='',string $actionsHtml='',string $class=''):void {
    echo '<header class="'.e(esco_ui_classes('esco-ui-page-header',$class)).'"><div class="esco-ui-page-copy"><h1>'.e($title).'</h1>';
    if($description!=='')echo '<p>'.e($description).'</p>';
    echo '</div>';
    if($actionsHtml!=='')echo '<div class="esco-ui-page-actions">'.$actionsHtml.'</div>';
    echo '</header>';
}

function esco_ui_card_open(string $title='',string $description='',string $class=''):void {
    echo '<section class="'.e(esco_ui_classes('esco-ui-card',$class)).'">';
    if($title!==''||$description!==''){
        echo '<header class="esco-ui-card-header">';
        if($title!=='')echo '<h2>'.e($title).'</h2>';
        if($description!=='')echo '<p>'.e($description).'</p>';
        echo '</header>';
    }
}
function esco_ui_card_close():void { echo '</section>'; }
function esco_ui_toolbar_open(string $class=''):void { echo '<div class="'.e(esco_ui_classes('esco-ui-toolbar',$class)).'">'; }
function esco_ui_toolbar_close():void { echo '</div>'; }

function esco_ui_alert(string $message,string $variant='info'):void {
    $variant=in_array($variant,['info','success','warning','error'],true)?$variant:'info';
    echo '<div class="esco-ui-alert esco-ui-alert-'.e($variant).'" role="'.($variant==='error'?'alert':'status').'">'.e($message).'</div>';
}
function esco_ui_badge(string $label,string $variant='neutral'):void {
    $variant=in_array($variant,['neutral','primary','success','warning','danger'],true)?$variant:'neutral';
    echo '<span class="esco-ui-badge esco-ui-badge-'.e($variant).'">'.e($label).'</span>';
}
function esco_ui_empty_state(string $title,string $description=''):void {
    echo '<div class="esco-ui-empty" role="status"><strong>'.e($title).'</strong>';
    if($description!=='')echo '<p>'.e($description).'</p>';
    echo '</div>';
}
function esco_ui_stat(string $label,string|int $value,string $href='',string $description=''):void {
    $tag=$href!==''?'a':'div';$target='';
    if($href!==''){
        $scheme=parse_url($href,PHP_URL_SCHEME);
        if($scheme!==null&&!in_array(strtolower((string)$scheme),['http','https'],true))$href='';
        if($href!=='')$target=' href="'.e($href).'"';else $tag='div';
    }
    echo '<'.$tag.' class="esco-ui-stat"'.$target.'><span>'.e($label).'</span><strong>'.e((string)$value).'</strong>';
    if($description!=='')echo '<small>'.e($description).'</small>';
    echo '</'.$tag.'>';
}

/** Uses Tabler button variants; this helper only standardizes attributes and sizing. */
function esco_ui_button(string $label,string $variant='primary',string $type='button',string $name='',string $value='',bool $disabled=false,string $class=''):void {
    $variants=['primary'=>'btn-primary','secondary'=>'btn-outline-secondary','danger'=>'btn-danger','success'=>'btn-success','warning'=>'btn-warning','outline-primary'=>'btn-outline-primary'];
    $buttonClass=$variants[$variant]??$variants['primary'];
    $types=['button','submit','reset'];$type=in_array($type,$types,true)?$type:'button';
    $attrs=' type="'.$type.'"';
    if($name!=='')$attrs.=' name="'.e($name).'"';
    if($value!=='')$attrs.=' value="'.e($value).'"';
    if($disabled)$attrs.=' disabled aria-disabled="true"';
    echo '<button'.$attrs.' class="'.e(esco_ui_classes('btn',$buttonClass,'esco-ui-button',$class)).'">'.e($label).'</button>';
}
