<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();
require_once __DIR__.'/../lib/anmirai_layout.php';
$vi=lang()!=='ja';
anmirai_page_start($vi?'Bảng điều khiển học tiếng Nhật':'日本語学習ダッシュボード','home');
?>
<main class="am-dashboard" id="amDashboard">
 <div class="am-dashboard-main">
  <section class="am-welcome-hero">
   <div class="am-hero-decoration am-hero-sun" aria-hidden="true"></div><div class="am-hero-decoration am-hero-wave" aria-hidden="true"></div><span class="am-hero-sakura" aria-hidden="true">✿　✿　✿</span>
   <div class="am-welcome-copy"><span class="am-eyebrow">ANMIRAI · JAPANESE LEARNING</span><h1>AnMirai<br><em>Học tiếng Nhật<br>mở lối tương lai</em></h1><p>Cùng Wan-chan học một chút mỗi ngày, tiến gần hơn đến mục tiêu của bạn.</p><a class="am-primary-button" href="<?=e(anmirai_app_url('courses'))?>">Bắt đầu học <span>→</span></a></div>
   <div class="am-mascot-scene" aria-label="Wan-chan đồng hành học tiếng Nhật"><span class="am-mascot-orbit"></span><span class="am-mascot-book">日本語<br><small>JLPT · N5</small></span><div class="am-mascot">🐶<span class="am-mascot-band">AnMirai</span></div><span class="am-mascot-speech">Cùng học<br>mỗi ngày! <b>♥</b></span><span class="am-mascot-pencil">✎</span></div>
  </section>

  <section class="am-quick-grid" aria-label="Truy cập nhanh">
   <?php foreach([['courses','Học bài','N5 – N1','course'],['jlpt','Luyện thi','JLPT','jlpt'],['listening','Nghe hiểu','Luyện nghe','listen'],['exercises','Bài tập','Ôn tập nhanh','exercise'],['vocabulary','Từ vựng','Học từ mới','vocab'],['grammar','Ngữ pháp','Mẫu câu','grammar'],['reading','Đọc hiểu','Luyện đọc','read']] as [$app,$label,$sub,$icon]):?><a class="am-quick-card" href="<?=e(anmirai_app_url($app))?>"><span class="am-quick-icon am-icon-<?=e($icon)?>"><?=anmirai_icon($icon)?></span><strong><?=e($label)?></strong><small><?=e($sub)?></small></a><?php endforeach;?>
  </section>

  <section class="am-content-section am-continue-section">
   <div class="am-section-title"><h2><span class="am-title-play">▶</span> Tiếp tục học</h2><a href="<?=e(anmirai_app_url('courses'))?>">Lộ trình của tôi <?=anmirai_icon('arrow')?></a></div>
   <div class="am-continue-grid"><article class="am-continue-card"><div class="am-japan-thumb"><span>富士山</span><b>Mt. Fuji</b></div><div class="am-continue-details"><span class="am-level-tag">JLPT · N5</span><h3>Bài 12 · Động từ nhóm I</h3><p>Ôn cách chia động từ ở thể hiện tại.</p><div class="am-progress-track"><span style="width:60%"></span></div><small>Đã học 60%</small></div><a class="am-continue-button" href="<?=e(anmirai_app_url('courses'))?>">▶ Tiếp tục</a></article>
    <article class="am-month-goal"><div class="am-goal-heading"><span class="am-goal-icon">◎</span><div><small>MỤC TIÊU THÁNG NÀY</small><h3>20 bài học</h3></div></div><div class="am-progress-track"><span style="width:60%"></span></div><div class="am-goal-foot"><span>12 bài đã hoàn thành</span><strong>12 / 20</strong></div></article></div>
  </section>

  <section class="am-content-section am-featured-section">
   <div class="am-section-title"><h2><?=anmirai_icon('grammar')?> Khóa học nổi bật</h2><a href="<?=e(anmirai_app_url('courses'))?>">Xem tất cả <?=anmirai_icon('arrow')?></a></div>
   <div class="am-course-cards">
    <a class="am-level-card am-level-n5" href="<?=e(anmirai_app_url('courses'))?>"><span class="am-level-art">富士山</span><strong>N5 <small>NHẬP MÔN</small></strong><b>Khóa học N5</b><span>Dành cho người mới bắt đầu</span></a>
    <a class="am-level-card am-level-n4" href="<?=e(anmirai_app_url('courses'))?>"><span class="am-level-art">五重塔</span><strong>N4 <small>CƠ BẢN</small></strong><b>Khóa học N4</b><span>Nâng cao nền tảng</span></a>
    <a class="am-level-card am-level-n3" href="<?=e(anmirai_app_url('courses'))?>"><span class="am-level-art">東京</span><strong>N3 <small>TRUNG CẤP</small></strong><b>Khóa học N3</b><span>Giao tiếp và công việc</span></a>
    <a class="am-level-card am-level-work" href="<?=e(anmirai_app_url('library'))?>"><span class="am-level-art">工場</span><strong>日本語 <small>THỰC TẾ</small></strong><b>Tiếng Nhật ứng dụng</b><span>Học theo tình huống thực tế</span></a>
   </div>
  </section>
 </div>

 <aside class="am-dashboard-aside">
  <section class="am-streak-card"><div><div class="am-aside-heading"><span class="am-streak-flame">♨</span><h2>Chuỗi học tập</h2></div><p><strong>12</strong> ngày liên tiếp</p><small>Giữ nhịp học hôm nay nhé!</small></div><div class="am-streak-mascot" aria-hidden="true">🐕<span>✨</span></div></section>
  <section class="am-side-card am-progress-card"><div class="am-side-heading"><span class="am-outline-icon">◷</span><h2>Tiến độ học tập</h2></div><div class="am-progress-content"><div class="am-progress-ring" role="img" aria-label="Tiến độ học tập 68 phần trăm"><span>68<small>%</small></span></div><div class="am-progress-legend"><div><span class="am-legend-icon blue">▣</span><span>Bài học</span><strong>68%</strong></div><div><span class="am-legend-icon cyan">♬</span><span>Nghe hiểu</span><strong>55%</strong></div><div><span class="am-legend-icon orange">✎</span><span>Bài tập</span><strong>72%</strong></div></div></div></section>
  <section class="am-side-card am-calendar-card"><div class="am-side-heading"><span class="am-outline-icon"><?=anmirai_icon('calendar')?></span><h2>Lịch học</h2></div><div class="am-calendar-toolbar"><button type="button" id="amCalendarPrev" aria-label="Tháng trước">‹</button><strong id="amCalendarTitle"></strong><button type="button" id="amCalendarNext" aria-label="Tháng sau">›</button></div><div class="am-calendar-weekdays" aria-hidden="true"><span>T2</span><span>T3</span><span>T4</span><span>T5</span><span>T6</span><span>T7</span><span>CN</span></div><div class="am-calendar-days" id="amCalendarDays" aria-label="Ngày trong tháng"></div><div class="am-calendar-note"><span class="am-calendar-dot"></span><span id="amCalendarNote">Chọn một ngày để xem lịch học</span></div></section>
 </aside>
</main>
<?php anmirai_page_end(); ?>
