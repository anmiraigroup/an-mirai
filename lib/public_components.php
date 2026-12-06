<?php
/** Shared, escaped UI building blocks for AnMirai public pages. */
function esco_public_home_hero(string $eyebrow,string $title,string $description,array $actions=[]):void {
    echo '<section class="hero esco-public-hero"><span class="eyebrow">'.e($eyebrow).'</span><h1>'.e($title).'</h1><p>'.e($description).'</p><div class="esco-public-hero-actions">';
    foreach($actions as $action){
        if(!is_array($action)||empty($action['href'])||!isset($action['label']))continue;
        $variant=($action['variant']??'primary')==='secondary'?' secondary':'';
        echo '<a class="btn'.e($variant).'" href="'.e((string)$action['href']).'">'.e((string)$action['label']).'</a>';
    }
    echo '</div></section>';
}

function esco_public_tile(string $href,string $icon,string $title,string $description=''):void {
    echo '<a class="tile esco-public-tile" href="'.e($href).'"><span class="esco-public-tile-icon" aria-hidden="true">'.e($icon).'</span><h2>'.e($title).'</h2>';
    if($description!=='')echo '<p>'.e($description).'</p>';
    echo '</a>';
}

function esco_public_section_open(string $title,string $class=''):void {
    $class=trim((string)preg_replace('/[^a-zA-Z0-9_-]+/',' ',$class));
    echo '<section class="panel esco-public-section'.($class!==''?' '.e($class):'').'"><h2>'.e($title).'</h2>';
}

function esco_public_section_close():void { echo '</section>'; }

function esco_public_empty_state(string $message):void {
    echo '<p class="muted esco-public-empty" role="status">'.e($message).'</p>';
}

function esco_public_news_item(string $date,string $title,string $body):void {
    echo '<article class="news esco-public-news-item"><time datetime="'.e($date).'">'.e($date).'</time><h3>'.e($title).'</h3><p>'.nl2br(e($body)).'</p></article>';
}

