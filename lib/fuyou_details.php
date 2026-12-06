<?php
/** Additive storage: original yearly notes and document records remain intact. */
function fy_details_ready(PDO $pdo):void {
 $pdo->exec("CREATE TABLE IF NOT EXISTS mg_fuyou_relationship_notes (dependent_id INT UNSIGNED NOT NULL PRIMARY KEY, note MEDIUMTEXT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $pdo->exec("CREATE TABLE IF NOT EXISTS mg_fuyou_document_metadata (document_id INT UNSIGNED NOT NULL PRIMARY KEY, uploaded_at DATETIME NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $columns=$pdo->query('SHOW COLUMNS FROM mg_fuyou_documents')->fetchAll(PDO::FETCH_COLUMN);
 foreach(['uploaded_at','created_at'] as $dateColumn)if(in_array($dateColumn,$columns,true)){
  $pdo->exec('INSERT IGNORE INTO mg_fuyou_document_metadata(document_id,uploaded_at) SELECT id,`'.$dateColumn.'` FROM mg_fuyou_documents');break;
 }
 $missing=$pdo->query('SELECT d.id FROM mg_fuyou_dependents d LEFT JOIN mg_fuyou_relationship_notes n ON n.dependent_id=d.id WHERE n.dependent_id IS NULL')->fetchAll(PDO::FETCH_COLUMN);
 $history=$pdo->prepare("SELECT tax_year,review_note FROM mg_fuyou_year_entries WHERE dependent_id=? AND TRIM(COALESCE(review_note,''))<>'' ORDER BY tax_year,id");
 $insert=$pdo->prepare('INSERT IGNORE INTO mg_fuyou_relationship_notes(dependent_id,note) VALUES(?,?)');
 foreach($missing as $dependent){$history->execute([(int)$dependent]);$parts=[];foreach($history->fetchAll(PDO::FETCH_ASSOC) as $entry)$parts[]='['.$entry['tax_year'].'] '.$entry['review_note'];$insert->execute([(int)$dependent,implode("\n\n",$parts)]);}
}
function fy_detail_notes(PDO $pdo,int $profile):array {
 $s=$pdo->prepare('SELECT n.dependent_id,n.note FROM mg_fuyou_relationship_notes n JOIN mg_fuyou_dependents d ON d.id=n.dependent_id WHERE d.profile_id=?');$s->execute([$profile]);return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}
