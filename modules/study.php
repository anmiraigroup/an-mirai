<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();
require_once __DIR__.'/../lib/anmirai_layout.php';
$apps=anmirai_study_apps();$app=trim((string)($_GET['app']??'courses'));if(!isset($apps[$app]))$app='courses';
$item=$apps[$app];$vi=lang()!=='ja';$title=$vi?$item[0]:match($app){'courses'=>'コース','jlpt'=>'JLPT対策','exercises'=>'練習問題','vocabulary'=>'語彙','grammar'=>'文法','listening'=>'聴解','reading'=>'読解','library'=>'ライブラリ','notebook'=>'ノート','bookmarks'=>'ブックマーク',default=>$item[0]};
$descriptions=['courses'=>'Chọn lộ trình phù hợp với trình độ và mục tiêu học tiếng Nhật của bạn.','jlpt'=>'Luyện theo cấp độ N5 đến N1, xem lại câu trả lời và củng cố phần còn yếu.','exercises'=>'Thực hành ngắn sau mỗi bài học để ghi nhớ kiến thức lâu hơn.','vocabulary'=>'Ôn từ vựng theo chủ đề, cấp độ và nhịp học của riêng bạn.','grammar'=>'Học cấu trúc ngữ pháp qua giải thích ngắn gọn và ví dụ.','listening'=>'Luyện nghe từ hội thoại hằng ngày đến nội dung JLPT.','reading'=>'Từng bước nâng kỹ năng đọc và hiểu tiếng Nhật.','library'=>'Tập hợp tài liệu tham khảo và nội dung học tập.','notebook'=>'Lưu lại ghi chú, từ mới và mẫu câu của bạn.','bookmarks'=>'Các nội dung bạn đánh dấu sẽ xuất hiện tại đây.'];
anmirai_page_start($title,$app);
?>
<main class="am-study-hub">
 <a class="am-study-back" href="<?=e(module_url('public','home'))?>">← Về bảng điều khiển</a>
 <section class="am-hub-hero"><span class="am-hub-icon"><?=anmirai_icon(match($app){'jlpt'=>'jlpt','exercises'=>'exercise','vocabulary'=>'vocab','grammar'=>'grammar','listening'=>'listen','reading'=>'read','library'=>'library','notebook'=>'notebook','bookmarks'=>'bookmark',default=>'course'})?></span><div><span class="am-eyebrow">ANMIRAI · STUDY SPACE</span><h1><?=e($title)?></h1><p><?=e($descriptions[$app]??$item[2])?></p></div><span class="am-hub-japanese" aria-hidden="true">学</span></section>
 <section class="am-hub-content"><div class="am-section-title"><h2><?=e($vi?'Bắt đầu từ đây':'ここから始めましょう')?></h2></div><div class="am-hub-grid">
  <?php if($app==='exercises'):?><a class="am-hub-card" href="<?=e(module_url('public','kana'))?>"><span class="am-hub-card-icon">あ</span><strong>Luyện bảng chữ Kana</strong><small>Ôn Hiragana và Katakana bằng thẻ ghi nhớ.</small><b>Mở bài luyện →</b></a><?php endif;?>
  <?php foreach([['N5','Nền tảng tiếng Nhật','Bắt đầu với từ vựng và mẫu câu căn bản.'],['N4','Mở rộng kiến thức','Tăng vốn từ và luyện hiểu các tình huống quen thuộc.'],['N3','Tiếng Nhật trung cấp','Kết hợp các kỹ năng trong ngữ cảnh thực tế.']] as $index=>$card):?><article class="am-hub-card"><span class="am-hub-card-icon am-hub-level">N<?=$index+5?></span><strong><?=e($card[1])?></strong><small><?=e($card[2])?></small><b class="am-coming-soon">Nội dung đang được xây dựng</b></article><?php endforeach;?>
 </div><div class="am-hub-note"><span>✦</span><div><strong><?=e($vi?'Không gian học tập đang được hoàn thiện':'学習スペースを準備しています')?></strong><p><?=e($vi?'Đây là khung cơ bản cho mục này. Nội dung bài học, dữ liệu và cách luyện tập sẽ được bổ sung ở các bước tiếp theo.':'このページは基本画面です。レッスン、学習データ、練習機能は今後追加されます。')?></p></div></div></section>
</main>
<?php anmirai_page_end(); ?>
