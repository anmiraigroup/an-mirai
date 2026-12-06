<?php
declare(strict_types=1);

function announcement_text(string $vi, string $ja): string { return lang()==='ja' ? $ja : $vi; }

function announcement_category_label(string $type,string $vi='',string $ja=''): string {
    if($vi!==''||$ja!=='') return announcement_text($vi?:$ja,$ja?:$vi);
    return match($type) {
        'union' => announcement_text('Thông báo từ nghiệp đoàn','組合からのお知らせ'),
        default => announcement_text('Thông báo từ cơ quan nhà nước','公的機関からのお知らせ'),
    };
}

function announcement_importance_label(string $importance,string $vi='',string $ja=''): string {
    if($vi!==''||$ja!=='') return announcement_text($vi?:$ja,$ja?:$vi);
    return match($importance) {
        'urgent' => announcement_text('Khẩn cấp','緊急'),
        'important' => announcement_text('Quan trọng','重要'),
        default => announcement_text('Thông thường','通常'),
    };
}

/** Additive self-healing schema: retain existing read records and create the table on older installs. */
function announcement_ensure_reads_schema(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_announcement_reads (
        announcement_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (announcement_id,user_id),
        KEY idx_announcement_reads_user (user_id),
        KEY idx_announcement_reads_read_at (read_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = $pdo->query("SHOW COLUMNS FROM mg_announcement_reads")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('read_at', $columns, true)) {
        $pdo->exec('ALTER TABLE mg_announcement_reads ADD COLUMN read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }
    $ready = true;
}

function announcement_date(array $row): string {
    $value=(string)($row['published_on']??'');
    if($value==='' || $value==='0000-00-00') $value=substr((string)($row['created_at']??''),0,10);
    $time=strtotime($value);
    return $time===false ? $value : date(cms_display_date_format(),$time);
}

function announcement_record_read(PDO $pdo, int $announcementId, int $userId): void {
    if($announcementId<1 || $userId<1) return;
    try {
        announcement_ensure_reads_schema($pdo);
        $pdo->beginTransaction();
        $insert=$pdo->prepare('INSERT IGNORE INTO mg_announcement_reads(announcement_id,user_id,read_at) VALUES(?,?,NOW())');
        $insert->execute([$announcementId,$userId]);
        if($insert->rowCount()>0) $pdo->prepare('UPDATE mg_announcements SET read_count=read_count+1 WHERE id=?')->execute([$announcementId]);
        $pdo->commit();
    } catch(Throwable $ex) {
        if($pdo->inTransaction()) $pdo->rollBack();
        error_log('announcement read tracking: '.$ex->getMessage());
    }
}

function announcement_readers(PDO $pdo, int $announcementId): array {
    announcement_ensure_reads_schema($pdo);
    $stmt=$pdo->prepare("SELECT r.user_id id,COALESCE(NULLIF(u.display_name,''),u.username,'') name FROM mg_announcement_reads r LEFT JOIN mg_users u ON u.id=r.user_id WHERE r.announcement_id=? ORDER BY r.user_id");
    $stmt->execute([$announcementId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function announcement_published(PDO $pdo, int $limit=5): array {
    $limit=max(1,min(100,$limit));
    $sql="SELECT a.id,a.title_vi,a.title_ja,a.body_vi,a.body_ja,a.published_on,a.created_at,a.category_type,COALESCE(c.name_vi,CASE a.category_type WHEN 'union' THEN 'Thông báo từ nghiệp đoàn' ELSE 'Thông báo từ cơ quan nhà nước' END) category_name_vi,COALESCE(c.name_ja,CASE a.category_type WHEN 'union' THEN '組合からのお知らせ' ELSE '公的機関からのお知らせ' END) category_name_ja,COALESCE(c.color,a.category_color,'#2563eb') category_color,a.importance,COALESCE(i.name_vi,CASE a.importance WHEN 'urgent' THEN 'Khẩn cấp' WHEN 'important' THEN 'Quan trọng' ELSE 'Thông thường' END) importance_name_vi,COALESCE(i.name_ja,CASE a.importance WHEN 'urgent' THEN '緊急' WHEN 'important' THEN '重要' ELSE '通常' END) importance_name_ja,COALESCE(i.color,'#2563eb') importance_color,a.source_name,a.source_url,a.read_count FROM mg_announcements a LEFT JOIN mg_announcement_categories c ON c.id=a.category_id OR (a.category_id IS NULL AND c.category_key=a.category_type) LEFT JOIN mg_announcement_importance i ON i.id=a.importance_id OR (a.importance_id IS NULL AND i.level_key=a.importance) WHERE a.is_published=1 ORDER BY COALESCE(a.published_on,DATE(a.created_at)) DESC,a.id DESC LIMIT ".$limit;
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function announcement_published_by_id(PDO $pdo,int $id): ?array {
    $sql="SELECT a.id,a.title_vi,a.title_ja,a.body_vi,a.body_ja,a.published_on,a.created_at,a.category_type,COALESCE(c.name_vi,CASE a.category_type WHEN 'union' THEN 'Thông báo từ nghiệp đoàn' ELSE 'Thông báo từ cơ quan nhà nước' END) category_name_vi,COALESCE(c.name_ja,CASE a.category_type WHEN 'union' THEN '組合からのお知らせ' ELSE '公的機関からのお知らせ' END) category_name_ja,COALESCE(c.color,a.category_color,'#2563eb') category_color,a.importance,COALESCE(i.name_vi,CASE a.importance WHEN 'urgent' THEN 'Khẩn cấp' WHEN 'important' THEN 'Quan trọng' ELSE 'Thông thường' END) importance_name_vi,COALESCE(i.name_ja,CASE a.importance WHEN 'urgent' THEN '緊急' WHEN 'important' THEN '重要' ELSE '通常' END) importance_name_ja,COALESCE(i.color,'#2563eb') importance_color,a.source_name,a.source_url,a.read_count FROM mg_announcements a LEFT JOIN mg_announcement_categories c ON c.id=a.category_id OR (a.category_id IS NULL AND c.category_key=a.category_type) LEFT JOIN mg_announcement_importance i ON i.id=a.importance_id OR (a.importance_id IS NULL AND i.level_key=a.importance) WHERE a.id=? AND a.is_published=1 LIMIT 1";
    $stmt=$pdo->prepare($sql);$stmt->execute([$id]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
}

function announcement_categories(PDO $pdo,bool $visibleOnly=true): array {
    return $pdo->query('SELECT id,category_key,name_vi,name_ja,color,is_visible,sort_order FROM mg_announcement_categories'.($visibleOnly?' WHERE is_visible=1':'').' ORDER BY sort_order,name_vi,id')->fetchAll(PDO::FETCH_ASSOC);
}

function announcement_importance_levels(PDO $pdo,bool $visibleOnly=true): array {
    return $pdo->query('SELECT id,level_key,name_vi,name_ja,color,is_visible,sort_order FROM mg_announcement_importance'.($visibleOnly?' WHERE is_visible=1':'').' ORDER BY sort_order,name_vi,id')->fetchAll(PDO::FETCH_ASSOC);
}

function announcement_safe_color(string $color): string {
    return preg_match('/^#[0-9a-fA-F]{6}$/D',$color) ? $color : '#2563eb';
}
