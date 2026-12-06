<?php
/** @esco-module : Member billiards game. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php'; remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php'; cms_maintenance_guard();
require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');
$who=must_login();
if(!in_array((string)$who['role'],['user','member','admin'],true)){http_response_code(403);exit(e(t('access_denied')));}
if(isset($_GET['online'])){
    define('ESCO_BILLIARDS_ONLINE',true);
    require __DIR__.'/../lib/billiards_online.php';
}
v094_site_head(t('billiards_title')); v0922_site_nav();
$gameText=[];
$drillKeys=['straight','stop','long','cut','kick','follow','draw','thin','bank','speed'];
foreach($drillKeys as $drill){$key='billiards_drill_'.$drill.'_goal';$gameText[$key]=t($key);}
foreach(['billiards_player_one','billiards_player_two','billiards_open_table','billiards_solids','billiards_stripes','billiards_aim_hint','billiards_fullscreen','billiards_exit_fullscreen','billiards_place_cue','billiards_reposition_hint','billiards_turn','billiards_wins','billiards_loses','billiards_foul','billiards_break_eight','billiards_waiting','billiards_practice','billiards_practice_confirm','billiards_practice_adjust','billiards_practice_drag','billiards_practice_shoot','billiards_cpu','billiards_cpu_aim','billiards_call_prompt','billiards_wrong_call','billiards_lowest','billiards_nine_spotted','billiards_foul_short','billiards_new_game','billiards_replay','billiards_completed','billiards_stage','billiards_retry','billiards_stage_passed','billiards_change_mode','billiards_pick_drill','billiards_next_drill','billiards_all_drills'] as $key){$gameText[$key]=t($key);}
?>
<link rel="stylesheet" href="<?=e(url('assets/billiards.css?v=374'))?>">
<main class="wrap billiards-page">
  <section class="billiards-layout" aria-label="<?=e(t('billiards_title'))?>">
    <div class="billiards-table-card is-lobby">
      <section class="billiards-setup" id="billiards-setup" data-online-url="<?=e(url('modules/billiards.php?online=1'))?>" data-online-csrf="<?=e($_SESSION['csrf'])?>" data-practice-profile="<?=e((string)$who['id'])?>">
        <div class="billiards-setup-tabs" role="group" aria-label="<?=e(t('billiards_mode'))?>">
          <button type="button" class="btn" id="billiards-play-tab" aria-pressed="true"><?=e(t('billiards_play_tab'))?></button>
          <button type="button" class="btn" id="billiards-practice-tab" aria-pressed="false"><?=e(t('billiards_practice'))?></button>
          <button type="button" class="btn" id="billiards-online-tab" aria-pressed="false"><?=lang()==='ja'?'オンライン対戦':'Chơi online'?></button>
        </div>
        <div id="billiards-online-lobby" hidden>
          <p id="billiards-online-status" role="status"></p>
          <div id="billiards-online-actions">
            <label class="billiards-clock-setting"><span><?=lang()==='ja'?'30秒の持ち時間':'Đếm giờ 30 giây'?></span>
              <input type="checkbox" role="switch" id="billiards-online-clock" checked>
            </label>
            <button type="button" class="btn btn-primary" id="billiards-online-public"><?=lang()==='ja'?'公開テーブルを作成':'Tạo bàn công khai'?></button>
            <button type="button" class="btn" id="billiards-online-private"><?=lang()==='ja'?'非公開テーブルを作成':'Tạo bàn riêng'?></button>
            <form id="billiards-online-join">
              <label for="billiards-online-code"><?=lang()==='ja'?'ルームコード':'Mã bàn'?></label>
              <input class="form-control" id="billiards-online-code" required maxlength="8" pattern="[a-fA-F0-9]{8}" autocomplete="off" spellcheck="false">
              <button class="btn" type="submit"><?=lang()==='ja'?'参加':'Vào bàn'?></button>
            </form>
            <div id="billiards-online-list"></div>
          </div>
          <button type="button" class="btn" id="billiards-online-leave" hidden><?=lang()==='ja'?'退室':'Rời bàn'?></button>
        </div>
        <div class="billiards-setup-fields" id="billiards-match-setup">
          <label class="billiards-sensitivity-label" for="billiards-mode"><?=e(t('billiards_mode'))?></label>
          <select id="billiards-mode">
            <option value="eight"><?=e(t('billiards_mode_eight'))?></option>
            <option value="nine"><?=e(t('billiards_mode_nine'))?></option>
          </select>
          <label class="billiards-sensitivity-label" for="billiards-opponent"><?=e(t('billiards_opponent'))?></label>
          <select id="billiards-opponent">
            <option value="local"><?=e(t('billiards_local'))?></option>
            <option value="cpu" selected><?=e(t('billiards_cpu'))?></option>
          </select>
          <label class="billiards-sensitivity-label" for="billiards-table"><?=e(t('billiards_table'))?></label>
          <select id="billiards-table">
            <?php foreach(['green','blue','red','slate'] as $cloth): ?>
              <option value="<?=e($cloth)?>" <?=$cloth==='red'?'selected':''?>><?=e(t('billiards_table_'.$cloth))?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="billiards-drill" id="billiards-drill-panel" hidden>
          <label for="billiards-drill"><?=e(t('billiards_drill_lesson'))?></label>
          <select id="billiards-drill">
            <?php foreach($drillKeys as $index=>$drill): ?>
              <option value="<?=e($drill)?>" <?=$index>0?'disabled':''?>><?=e(t('billiards_drill_'.$drill))?></option>
            <?php endforeach; ?>
            <option value="free"><?=e(t('billiards_drill_free'))?></option>
          </select>
          <p class="billiards-drill-sequence"><?=e(t('billiards_sequence_help'))?></p>
          <p id="billiards-drill-goal" aria-live="polite" hidden></p>
        </div>
        <button type="button" class="btn btn-primary" id="billiards-start"><?=e(t('billiards_start'))?></button>
      </section>
  <div class="billiards-canvas-frame" data-rotate-hint="<?=e(t('billiards_rotate_hint'))?>">
        <div class="billiards-scoreboard" id="billiards-scoreboard" aria-live="polite">
          <div class="billiards-player active" data-player="0"><span class="billiards-player-label"><?=e(t('billiards_player_one'))?></span><strong class="billiards-player-group"><?=e(t('billiards_open_table'))?></strong><span class="billiards-player-balls"></span></div>
          <div class="billiards-turn-indicator"><span>🎱</span><span id="billiards-turn-label"><?=e(t('billiards_turn'))?>: <?=e(t('billiards_player_one'))?></span></div>
          <div class="billiards-player" data-player="1"><span class="billiards-player-label"><?=e(t('billiards_player_two'))?></span><strong class="billiards-player-group"><?=e(t('billiards_open_table'))?></strong><span class="billiards-player-balls"></span></div>
        </div>
        <canvas id="billiards-canvas" data-avatar="<?=e(url(!empty($who['employee_id'])?'modules/member_avatar.php':'assets/member-avatar-default.svg'))?>" tabindex="0" role="application" aria-label="<?=e(t('billiards_aim_hint'))?>" data-table-art="<?=e(url('assets/billiards-table-3d.svg?v=345'))?>" data-table-blue="<?=e(url('assets/billiards-table-blue.svg?v=345'))?>" data-table-red="<?=e(url('assets/billiards-table-red.svg?v=345'))?>" data-table-slate="<?=e(url('assets/billiards-table-slate.svg?v=345'))?>" data-cue-art="<?=e(url('assets/billiards-cue-3d.svg'))?>"></canvas>
        <div class="billiards-pocket-picker" id="billiards-call-panel" role="group" aria-label="<?=e(t('billiards_call_prompt'))?>" hidden>
          <?php foreach(['tl','tm','tr','bl','bm','br'] as $i=>$pocket): ?>
            <button type="button" class="billiards-pocket-choice" data-pocket="<?=e((string)$i)?>" aria-label="<?=e(t('billiards_pocket_'.$pocket))?>" aria-pressed="false"></button>
          <?php endforeach; ?>
        </div>
        <div class="billiards-overlay" id="billiards-overlay" hidden>
          <div class="billiards-result">
            <p id="billiards-result-text" role="status"></p>
            <button type="button" class="btn btn-primary" id="billiards-play-again"><?=e(t('billiards_new_game'))?></button>
            <button type="button" class="btn" id="billiards-pick-drill" hidden><?=e(t('billiards_pick_drill'))?></button>
          </div>
        </div>
        <button type="button" class="billiards-cue-trigger btn" id="billiards-cue-trigger" aria-haspopup="dialog"
          aria-controls="billiards-cue-chooser" aria-label="<?=e(lang()==='ja'?'キューを選択':'Chọn cơ')?>" title="<?=e(lang()==='ja'?'キューを選択':'Chọn cơ')?>">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 20 15-15m-10 10 3 3 9-9-3-3"/></svg>
        </button>
        <dialog class="billiards-cue-chooser" id="billiards-cue-chooser" aria-labelledby="billiards-cue-heading">
          <header>
            <h2 id="billiards-cue-heading"><?=lang()==='ja'?'キューコレクション':'Bộ sưu tập cơ'?></h2>
            <form method="dialog"><button type="submit" class="btn billiards-popup-close" aria-label="<?=e(lang()==='ja'?'閉じる':'Đóng')?>">×</button></form>
          </header>
          <p><?=lang()==='ja'?'オンライン対戦では全キューの性能が同じです。':'Đấu online dùng chung chỉ số, bất kể mẫu cơ.'?></p>
          <div id="billiards-cue-gallery">
          <?php foreach([
            'classic'=>['Gỗ cổ điển','クラシック'],'ebony'=>['Gỗ mun','黒檀'],'jade'=>['Xanh ngọc','翡翠'],
            'ruby'=>['Đỏ ruby','紅玉'],'azure'=>['Xanh lam','蒼']
          ] as $key=>$names): ?>
            <article data-cue="<?=e($key)?>">
              <div><h3><?=e($names[lang()==='ja'?1:0])?></h3><canvas width="472" height="64" aria-hidden="true"></canvas></div>
              <dl>
                <?php foreach([['Lực','パワー'],['Nhắm','照準'],['Độ xoáy','スピン'],['Thời gian','時間']] as $labels): ?>
                  <div><dt><?=e($labels[lang()==='ja'?1:0])?></dt><dd><meter min="0" max="1"></meter><output></output></dd></div>
                <?php endforeach; ?>
              </dl>
              <button type="button" class="btn" data-use="<?=e(lang()==='ja'?'使う':'Sử dụng')?>"
                 data-selected="<?=e(lang()==='ja'?'使用中':'Đang dùng')?>"><?=lang()==='ja'?'使う':'Sử dụng'?></button>
            </article>
          <?php endforeach; ?>
          </div>
        </dialog>
        <button type="button" class="billiards-spin-trigger" id="billiards-spin-trigger" aria-haspopup="dialog" aria-controls="billiards-spin-dialog" aria-label="<?=e(lang()==='ja'?'撞点を調整':'Chỉnh điểm chạm bi trắng')?>"></button>
        <dialog class="billiards-spin-dialog" id="billiards-spin-dialog" aria-labelledby="billiards-spin-heading">
          <h2 id="billiards-spin-heading"><?=e(lang()==='ja'?'手球の撞点':'Điểm chạm bi trắng')?></h2>
          <button type="button" class="billiards-spin-ball" id="billiards-spin-ball" autofocus aria-label="<?=e(lang()==='ja'?'撞点を選択。矢印キーで調整して Enter で確定。':'Chọn điểm chạm. Dùng phím mũi tên để chỉnh và Enter để xác nhận.')?>"><span aria-hidden="true"></span></button>
        </dialog>
        <button type="button" class="btn billiards-menu-trigger" id="billiards-menu-trigger" aria-label="<?=e(lang()==='ja'?'ゲームメニューを開く':'Mở menu game')?>" aria-controls="billiards-game-menu" aria-expanded="false" title="<?=e(lang()==='ja'?'メニュー':'Menu')?>">☰</button>
        <div class="billiards-game-menu" id="billiards-game-menu" aria-labelledby="billiards-settings-title" hidden>
          <button type="button" class="btn billiards-popup-close" id="billiards-menu-close" aria-label="<?=e(lang()==='ja'?'閉じる':'Đóng')?>">×</button>
          <div class="billiards-settings-body">
          <h2 id="billiards-settings-title"><?=lang()==='ja'?'設定':'Cài đặt'?></h2>
          <label class="billiards-clock-setting" id="billiards-clock-setting"><span><?=lang()==='ja'?'持ち時間を使う':'Bật đếm giờ'?></span>
            <input type="checkbox" role="switch" id="billiards-clock-switch" checked>
            <span class="billiards-clock-duration" id="billiards-clock-duration"></span>
          </label>
          <p class="billiards-clock-note" id="billiards-clock-note" hidden></p>
          <div class="billiards-sensitivity-menu" role="group" aria-labelledby="billiards-sensitivity-label">
            <span id="billiards-sensitivity-label"><?=e(t('billiards_sensitivity'))?></span>
            <div class="billiards-sensitivity-options">
              <?php foreach(['slow','normal','fast'] as $speed): ?>
                <button type="button" data-sensitivity="<?=e($speed)?>" aria-pressed="<?=e($speed==='normal'?'true':'false')?>"><?=e(t('billiards_sensitivity_'.$speed))?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <button type="button" class="btn" id="billiards-practice"><?=e(t('billiards_change_mode'))?></button>
          <button type="button" class="btn" id="billiards-online-exit" hidden><?=lang()==='ja'?'退室':'Rời bàn'?></button>
          <button type="button" class="btn" id="billiards-reset"><?=e(t('billiards_replay'))?></button>
          </div>
        </div>
        <button type="button" class="billiards-fullscreen-icon" id="billiards-fullscreen"
          aria-pressed="false" aria-label="<?=e(t('billiards_fullscreen'))?>" title="<?=e(t('billiards_fullscreen'))?>">
          <svg class="billiards-expand" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/></svg>
          <svg class="billiards-shrink" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h5V4m11 5h-5V4M9 20v-5H4m11 5v-5h5"/></svg>
        </button>
      <div class="billiards-controls"><div class="billiards-aim-status" id="billiards-status" aria-live="polite"></div><div class="billiards-progress" id="billiards-progress" aria-live="polite" hidden></div></div>
      </div>
      <input id="billiards-power" type="range" min="10" max="100" value="48" hidden aria-hidden="true" tabindex="-1">
    </div>
  </section>
</main>
<script>window.ESCO_BILLIARDS_TEXT=<?=json_encode($gameText,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>
<script src="<?=e(url('assets/billiards.js?v=372'))?>" defer></script>
<?php site_end(); ?>
