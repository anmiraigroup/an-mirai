<?php
declare(strict_types=1);

function employee_directory_ensure_schema():void {
    static $ready=false;
    if($ready)return;
    $pdo=db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_dispatch_companies (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      name VARCHAR(180) NOT NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(id), UNIQUE KEY uq_dispatch_name(name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mg_employee_profile (
      employee_id INT UNSIGNED NOT NULL,
      katakana VARCHAR(180) NOT NULL DEFAULT '',
      gender VARCHAR(20) NOT NULL DEFAULT '',
      group_number VARCHAR(40) NOT NULL DEFAULT '',
      arrival_date DATE NULL,
      expected_expiry DATE NULL,
      dispatch_company_id INT UNSIGNED NULL,
      address_text VARCHAR(500) NOT NULL DEFAULT '',
      room_number VARCHAR(40) NOT NULL DEFAULT '',
      resignation_date DATE NULL,
      sbi_number VARCHAR(80) NOT NULL DEFAULT '',
      jlpt_level VARCHAR(2) NOT NULL DEFAULT '',
      note TEXT NULL,
      portrait_key VARCHAR(44) NULL,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(employee_id), KEY idx_profile_room(address_text(120),room_number),
      KEY idx_profile_dispatch(dispatch_company_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $column=$pdo->query("SHOW COLUMNS FROM mg_employee_profile LIKE 'portrait_key'")->fetch(PDO::FETCH_ASSOC);
    if($column && strtolower((string)$column['Type'])!=='varchar(44)')$pdo->exec('ALTER TABLE mg_employee_profile MODIFY portrait_key VARCHAR(44) NULL');
    // Recover keys truncated by the earlier 40-character column, only when the original file exists.
    $keys=$pdo->query("SELECT employee_id,portrait_key FROM mg_employee_profile WHERE CHAR_LENGTH(portrait_key)=40")->fetchAll(PDO::FETCH_ASSOC);
    foreach($keys as $row){$key=(string)$row['portrait_key'];if(preg_match('/^[a-f0-9]{40}$/D',$key)&&is_file(employee_profile_upload_dir().'/'.$key.'.jpg'))$pdo->prepare('UPDATE mg_employee_profile SET portrait_key=? WHERE employee_id=? AND portrait_key=?')->execute([$key.'.jpg',(int)$row['employee_id'],$key]);}
    // Bring forward the latest known residence without replacing any profile data.
    $pdo->exec("INSERT IGNORE INTO mg_employee_profile(employee_id,address_text,room_number)
      SELECT e.id,COALESCE(r.address_text,''),COALESCE(r.room_number,'') FROM mg_employees e
      LEFT JOIN mg_residences r ON r.employee_id=e.id AND r.move_out_date IS NULL");
    // Keep legacy room values visible by folding them into the address before clearing the old field.
    $pdo->exec("UPDATE mg_employee_profile SET address_text=CASE
      WHEN address_text='' THEN TRIM(room_number)
      WHEN RIGHT(RTRIM(address_text),CHAR_LENGTH(TRIM(room_number)))=TRIM(room_number) THEN RTRIM(address_text)
      ELSE CONCAT(RTRIM(address_text),' ',TRIM(room_number)) END,
      room_number='' WHERE TRIM(COALESCE(room_number,''))<>''");
    $ready=true;
}

function employee_profile_upload_dir():string {
    $dir=dirname(__DIR__).'/storage/employee_portraits';
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create portrait storage.');
    foreach([dirname(__DIR__).'/storage',$dir] as $protected)if(!is_file($protected.'/.htaccess'))@file_put_contents($protected.'/.htaccess',"Options -Indexes\nRequire all denied\n");
    return $dir;
}

function employee_profile_serve_portrait(PDO $pdo,int $id):never {
    $s=$pdo->prepare('SELECT p.portrait_key FROM mg_employee_profile p WHERE p.employee_id=?');$s->execute([$id]);$key=$s->fetchColumn();
    if(!is_string($key)||!preg_match('/^[a-f0-9]{40}\.jpg$/D',$key)) {http_response_code(404);exit;}
    $path=employee_profile_upload_dir().'/'.$key;
    if(!is_file($path)){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, max-age=300');header('Content-Length: '.filesize($path));readfile($path);exit;
}
