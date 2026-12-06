<?php
declare(strict_types=1);
/** Employee profession categories shared by employee profiles and imports. */
function exam_categories_ready(PDO $pdo): bool {
    static $cached=null;
    if ($cached!==null) return $cached;
    try {
        $pdo->query('SELECT id FROM mg_exam_categories LIMIT 1');
        return $cached=true;
    } catch(Throwable $e) { return $cached=false; }
}
function exam_categories(PDO $pdo):array {
    if(!exam_categories_ready($pdo)) return [];
    return $pdo->query('SELECT id,slug,name_vi,name_ja,sort_order,is_active FROM mg_exam_categories ORDER BY sort_order,id')->fetchAll();
}
function exam_category_label(array $category):string {
    return (string)($category[lang()==='ja'?'name_ja':'name_vi']??'');
}

