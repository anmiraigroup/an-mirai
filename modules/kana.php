<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();
require_once __DIR__.'/../lib/anmirai_layout.php';
menu_require_role('public');
anmirai_page_start('Phòng luyện Kana','kana');
?>
<main class="am-study" id="amStudy">
 <a class="am-back-link" href="<?=e(module_url('public','home'))?>">← Về trang chủ</a>
 <header class="am-study-heading"><div><span class="am-kicker am-kicker-dark">PHÒNG LUYỆN TẬP · JLPT N5</span><h1>Học bảng chữ cái</h1><p>Lật thẻ để ghi nhớ cách đọc. Đánh dấu chữ bạn đã thuộc để theo dõi tiến độ.</p></div><div class="am-study-stats" aria-live="polite"><span><strong id="amLearnedCount">0</strong><small>chữ đã thuộc</small></span><span><strong id="amReviewedCount">0</strong><small>lượt ôn hôm nay</small></span></div></header>
 <div class="am-study-layout">
  <section class="am-practice-panel">
   <div class="am-study-toolbar"><div class="am-script-switch" role="group" aria-label="Chọn bảng chữ"><button type="button" class="is-active" data-script="hiragana" aria-pressed="true">Hiragana</button><button type="button" data-script="katakana" aria-pressed="false">Katakana</button></div><label class="am-row-select">Nhóm chữ<select id="amRowSelect"><option value="all">Tất cả các nhóm</option><option value="0">あ · a i u e o</option><option value="1">か · ka ki ku ke ko</option><option value="2">さ · sa shi su se so</option><option value="3">た · ta chi tsu te to</option><option value="4">な · na ni nu ne no</option><option value="5">は · ha hi fu he ho</option><option value="6">ま · ma mi mu me mo</option><option value="7">や · ya yu yo</option><option value="8">ら · ra ri ru re ro</option><option value="9">わ · wa wo n</option></select></label></div>
   <div class="am-card-wrap"><div class="am-flashcard" id="amFlashcard" role="button" tabindex="0" aria-label="Thẻ chữ. Nhấn để lật thẻ"><span class="am-card-label" id="amCardLabel">HIRAGANA</span><span class="am-card-character" id="amCardCharacter">あ</span><span class="am-card-answer" id="amCardAnswer" hidden>a</span><span class="am-card-hint" id="amCardHint">Chạm để xem cách đọc</span><span class="am-card-corner" aria-hidden="true">あ</span></div></div>
   <div class="am-card-controls"><button type="button" class="am-control-button" id="amPrevious" aria-label="Thẻ trước">←</button><span class="am-card-count" id="amCardCount">1 / 46</span><button type="button" class="am-control-button" id="amNext" aria-label="Thẻ tiếp theo">→</button></div>
   <div class="am-know-row"><button type="button" class="am-button am-button-quiet" id="amAgain">↻　Ôn lại sau</button><button type="button" class="am-button am-button-success" id="amKnown">✓　Tôi đã thuộc</button></div>
   <p class="am-keyboard-hint">Mẹo: nhấn <kbd>Space</kbd> để lật thẻ, <kbd>←</kbd> <kbd>→</kbd> để chuyển thẻ.</p>
  </section>
  <aside class="am-study-aside"><div class="am-aside-card am-today-card"><span class="am-aside-icon">✦</span><h2>Học mỗi ngày một chút</h2><p>Không cần học hết trong một lần. Quay lại ôn vài chữ mỗi ngày để nhớ lâu hơn.</p><div class="am-progress-line"><span id="amProgressLine"></span></div><small id="amProgressText">0 chữ đã thuộc trong nhóm này</small></div><div class="am-aside-card am-row-card"><span class="am-kicker am-kicker-dark">BẢNG CHỮ CÁI</span><h3>Chọn một nhóm</h3><div class="am-row-grid" id="amRowGrid"></div></div><a class="am-aside-back" href="<?=e(module_url('public','home'))?>"><span>⌂</span><span><strong>Khám phá AnMirai</strong><small>Xem lộ trình học tiếng Nhật</small></span><b>→</b></a></aside>
 </div>
</main>
<script src="<?=e(url('assets/kana-study.js?v=1'))?>" defer></script>
<?php anmirai_page_end(); ?>
