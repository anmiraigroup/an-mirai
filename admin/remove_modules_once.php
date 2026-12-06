<?php
declare(strict_types=1);
require __DIR__.'/_init.php';
$admin=must_superadmin();
$confirmation='XOA DU LIEU MODULE ANMIRAI';
$tables=[
    'mg_pdf_form_versions','mg_pdf_form_templates',
    'mg_medical_events','mg_medical_files','mg_medical_visits','mg_medical_cases',
    'mg_profile_photos',
    'mg_overnight_export_logs','mg_overnight_stamps','mg_overnight_options','mg_overnight_requests','mg_windows_pdf_tickets',
    'mg_management_comments','mg_management_records',
    'mg_quiz_set_attempts','mg_quiz_set_questions','mg_quiz_sets',
    'mg_company_visit_report_access','mg_company_visit_reports',
    'mg_xiangqi_games','mg_billiards_rooms',
];
$files=[
    'admin/pdf_form.php','admin/pdf_form_api.php','admin/pdf_form_designer.php','admin/pdf_form_file.php','admin/pdf_form_fill.php','admin/pdf_form_history.php','admin/_pdf_form_api.php','admin/_pdf_form_batch.php','admin/_pdf_form_designer.php','admin/_pdf_form_file.php','admin/_pdf_form_fill.php','admin/_pdf_form_history.php',
    'admin/profile_photos.php','admin/profile_photo_export.php',
    'admin/medical.php','admin/medical_file.php','admin/medical_stats.php','admin/medical_settings.php',
    'admin/overnight.php','admin/overnight_bulk_edit.php','admin/overnight_export.php','admin/overnight_export_log.php','admin/overnight_options.php','admin/overnight_stamps.php',
    'admin/exams.php','admin/quiz.php','admin/quiz_import.php','admin/print_exam.php','admin/statistics.php',
    'admin/management_records.php','admin/management_comments.php','admin/management_stats.php',
    'admin/companies.php','admin/companies_import.php','admin/company_contacts.php','admin/company_visit_reports.php','admin/dispatch_companies.php','admin/chinachess.php','admin/xiangqi.php',
    'modules/profile_photo.php','modules/medical.php','modules/medical_file.php','modules/overnight.php','modules/windows_overnight_pdf.php','modules/quiz.php','modules/chinachess.php','modules/xiangqi.php','modules/billiards.php',
    'lib/pdf_form_common.php','lib/profile_photos.php','lib/profile_photo_editor_markup.php','lib/medical_common.php','lib/medical_controller.php','lib/medical_fileserve.php','lib/medical_views.php','lib/overnight_common.php','lib/overnight_form.php','lib/overnight_excel.php','lib/overnight_template.php','lib/overnight_zip.php','lib/quiz_tools.php','lib/attempt_print.php','lib/attempt_review.php','lib/management_records.php','lib/company_visit_reports.php','lib/chinachess_pikafish.php','lib/billiards_online.php',
    'menu/meta/admin/pdf_form.php','menu/meta/admin/profile_photos.php','menu/meta/admin/profile_photo_export.php','menu/meta/admin/profile_photo_group.php','menu/meta/admin/medical.php','menu/meta/admin/medical_stats.php','menu/meta/admin/medical_settings.php','menu/meta/admin/medical_group.php',
    'menu/meta/admin/overnight.php','menu/meta/admin/overnight_bulk_edit.php','menu/meta/admin/overnight_export.php','menu/meta/admin/overnight_group.php','menu/meta/admin/overnight_options.php','menu/meta/admin/overnight_stamps.php',
    'menu/meta/admin/exams.php','menu/meta/admin/quiz.php','menu/meta/admin/quiz_group.php','menu/meta/admin/statistics.php','menu/meta/admin/management_records.php','menu/meta/admin/management_comments.php','menu/meta/admin/management_stats.php','menu/meta/admin/management_group.php',
    'menu/meta/admin/companies.php','menu/meta/admin/companies_import.php','menu/meta/admin/companies_group.php','menu/meta/admin/company_contacts.php','menu/meta/admin/company_visit_reports.php','menu/meta/admin/dispatch_companies.php','menu/meta/admin/chinachess.php','menu/meta/admin/xiangqi.php',
    'menu/meta/public/profile_photo.php','menu/meta/public/medical.php','menu/meta/public/overnight.php','menu/meta/public/quiz.php','menu/meta/public/chinachess.php','menu/meta/public/xiangqi.php','menu/meta/public/billiards.php',
];
$assetPrefixes=['pdf-form','profile-photo','medical','overnight','quiz-v094','quiz-editor','management-records','company-visit-reports','chinachess','xiangqi','billiards'];
$dataDirs=['storage/pdf_form','storage/profile_photos','storage/medical','uploads/questions'];
$error='';$message='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verify_csrf();
    if(!hash_equals($confirmation,(string)($_POST['confirm_text']??'')))$error='Nội dung xác nhận chưa đúng.';
    else{
        try{
            $pdo=db();
            $known=array_fill_keys($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN),true);
            $removedTables=[];
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            try{foreach($tables as $table){if(isset($known[$table])){$pdo->exec('DROP TABLE IF EXISTS `'.$table.'`');$removedTables[]=$table;}}}
            finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
            $root=realpath(dirname(__DIR__));if(!$root)throw new RuntimeException('Không xác định được thư mục website.');
            $removedFiles=[];$failed=[];
            $removeFile=static function(string $relative)use($root,&$removedFiles,&$failed):void{
                $path=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative);
                if(!is_file($path)||is_link($path))return;
                if(!@unlink($path))$failed[]=$relative;else $removedFiles[]=$relative;
            };
            foreach($files as $relative)$removeFile($relative);
            foreach(['assets'] as $assetDir){$dir=$root.DIRECTORY_SEPARATOR.$assetDir;if(!is_dir($dir))continue;foreach(scandir($dir)?:[] as $name){if($name==='.'||$name==='..')continue;foreach($assetPrefixes as $prefix){if(str_starts_with($name,$prefix)&&is_file($dir.DIRECTORY_SEPARATOR.$name)){$removeFile($assetDir.'/'.$name);break;}}}}
            $removeTree=static function(string $relative)use($root,&$failed,&$removedFiles):void{
                $base=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative);if(!is_dir($base)||is_link($base))return;
                $baseReal=realpath($base);if(!$baseReal||!str_starts_with($baseReal,$root.DIRECTORY_SEPARATOR))throw new RuntimeException('Thư mục dữ liệu không nằm trong website.');
                $walk=function(string $dir)use(&$walk,&$failed,&$removedFiles,$root):void{
                    foreach(scandir($dir)?:[] as $name){if($name==='.'||$name==='..')continue;$path=$dir.DIRECTORY_SEPARATOR.$name;if(is_link($path)){if(!@unlink($path))$failed[]=substr($path,strlen($root)+1);continue;}if(is_dir($path))$walk($path);elseif(is_file($path)){if(!@unlink($path))$failed[]=substr($path,strlen($root)+1);else $removedFiles[]=substr($path,strlen($root)+1);}}
                    if(!@rmdir($dir))$failed[]=substr($dir,strlen($root)+1);
                };$walk($base);
            };
            foreach($dataDirs as $relative)$removeTree($relative);
            if($failed)throw new RuntimeException('Một số tệp/thư mục chưa xóa được do quyền ghi; hãy chmod các đường dẫn báo lỗi rồi chạy lại.');
            @unlink(__FILE__);
            $message='Đã xóa '.count($removedTables).' bảng MySQL và '.count($removedFiles).' tệp dữ liệu/module. Trang dọn dẹp tự xóa sau khi hoàn tất.';
        }catch(Throwable $e){error_log('AnMirai module cleanup: '.$e->getMessage());$error=$e->getMessage();}
    }
}
require __DIR__.'/_layout.php';admin_begin('system_update','system_update'); ?>
<main class="admin-content"><section class="admin-card"><h1>Dọn module AnMirai</h1>
<p>Trang này chỉ chạy bằng tài khoản Super Admin. Thao tác sẽ xóa vĩnh viễn các tệp, dữ liệu và bảng MySQL của PDF Form, ảnh hồ sơ, khám chữa bệnh, giấy ngủ bên ngoài, quản lý đề thi, báo cáo lượt thi, nhật ký quản lý, báo cáo doanh nghiệp, cờ tướng và bi-a.</p>
<p><strong>Dữ liệu công ty, người phụ trách và danh mục ngành nghề được giữ lại</strong> vì hồ sơ nhân viên và tài khoản vẫn đang sử dụng chúng.</p>
<p>Bảng sẽ xóa: <code><?=e(implode(', ',$tables))?></code>.</p>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?><?php if($message):?><p class="unified-message ok"><?=e($message)?></p><?php endif;?>
<form method="post" class="admin-form"><?=csrf_field()?><label>Gõ chính xác <code><?=e($confirmation)?></code><input name="confirm_text" required autocomplete="off"></label><button class="button-danger" type="submit">Xóa các module và dữ liệu đã liệt kê</button></form>
</section></main><?php admin_end(); ?>
