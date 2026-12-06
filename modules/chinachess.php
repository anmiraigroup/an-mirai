<?php
/** ESCO member Xiangqi game, version 1.0. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php'; remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php'; cms_maintenance_guard();
require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');
$who=must_login();
if(!in_array((string)$who['role'],['user','member','admin'],true)){http_response_code(403);exit(e(t('access_denied')));}
require_once __DIR__.'/../lib/chinachess_pikafish.php';
$engine=esco_xiangqi_engine();
if(isset($_GET['engine'])){
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store');
 if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('{"ok":false}');}
 $input=json_decode((string)file_get_contents('php://input',false,null,0,4097),true,16);
 $_POST['csrf']=is_string($input['csrf']??null)?$input['csrf']:'';
 verify_csrf();
 $fen=esco_pikafish_fen($input['board']??null,$input['turn']??null);
 if($fen===null){http_response_code(400);exit('{"ok":false}');}
 if($engine===null){http_response_code(503);exit('{"ok":false}');}
 session_write_close();
 try{$move=esco_xiangqi_uci_move($engine,$fen);}
 catch(Throwable $error){error_log('Xiangqi engine: '.$error->getMessage());$move=null;}
 if($move===null){http_response_code(503);exit('{"ok":false}');}
 echo json_encode(['ok'=>true,'move'=>$move]);
 exit;
}
$pdo=db();
$pdo->exec('CREATE TABLE IF NOT EXISTS mg_xiangqi_games (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 title VARCHAR(120) NOT NULL,
 state_json MEDIUMTEXT NOT NULL,
 moves_json MEDIUMTEXT NOT NULL,
 result VARCHAR(20) NOT NULL DEFAULT "playing",
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_xiangqi_user_updated (user_id,updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
if($_SERVER['REQUEST_METHOD']==='POST'){
 header('Content-Type: application/json; charset=utf-8');
 try{
  $input=json_decode((string)file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);
  if(!is_array($input))throw new RuntimeException('invalid');$_POST['csrf']=is_string($input['csrf']??null)?$input['csrf']:'';verify_csrf();$action=(string)($input['action']??'');$uid=(int)$who['id'];
  if($action==='list'){$q=$pdo->prepare('SELECT id,title,result,created_at,updated_at FROM mg_xiangqi_games WHERE user_id=? ORDER BY updated_at DESC LIMIT 30');$q->execute([$uid]);echo json_encode(['ok'=>true,'games'=>$q->fetchAll()],JSON_UNESCAPED_UNICODE);exit;}
  if($action==='open'){$id=(int)($input['id']??0);$q=$pdo->prepare('SELECT id,title,state_json,moves_json,result FROM mg_xiangqi_games WHERE id=? AND user_id=?');$q->execute([$id,$uid]);$g=$q->fetch();if(!$g)throw new RuntimeException('not_found');echo json_encode(['ok'=>true,'game'=>['id'=>(int)$g['id'],'title'=>$g['title'],'state'=>json_decode($g['state_json'],true,32,JSON_THROW_ON_ERROR),'moves'=>json_decode($g['moves_json'],true,32,JSON_THROW_ON_ERROR),'result'=>$g['result']]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
  if($action==='delete'){$pdo->prepare('DELETE FROM mg_xiangqi_games WHERE id=? AND user_id=?')->execute([(int)($input['id']??0),$uid]);echo json_encode(['ok'=>true]);exit;}
  if($action==='save'){
   $state=$input['state']??null;$moves=$input['moves']??null;$title=trim((string)($input['title']??''));$result=(string)($input['result']??'playing');
   if(!is_array($state)||!is_array($moves)||count($moves)>600||strlen((string)json_encode([$state,$moves]))>200000||!in_array($result,['playing','red','black','draw'],true))throw new RuntimeException('invalid');
   if(!isset($state['board'],$state['turn'])||!is_array($state['board'])||count($state['board'])!==10||!in_array($state['turn'],['r','b'],true))throw new RuntimeException('invalid');
   $pieces=[];foreach($state['board'] as $row){if(!is_array($row)||count($row)!==9)throw new RuntimeException('invalid');foreach($row as $piece){if(!in_array($piece,['.','r','n','b','a','k','c','p','R','N','B','A','K','C','P'],true))throw new RuntimeException('invalid');$pieces[]=$piece;}}if(count(array_filter($pieces,static fn($p)=>$p==='K'))!==1||count(array_filter($pieces,static fn($p)=>$p==='k'))!==1)throw new RuntimeException('invalid');
   $id=(int)($input['id']??0);$title=function_exists('mb_substr')?mb_substr($title,0,120,'UTF-8'):substr($title,0,120);
   if($id){$q=$pdo->prepare('UPDATE mg_xiangqi_games SET title=?,state_json=?,moves_json=?,result=? WHERE id=? AND user_id=?');$q->execute([$title,json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($moves,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$result,$id,$uid]);if(!$q->rowCount()){$ck=$pdo->prepare('SELECT id FROM mg_xiangqi_games WHERE id=? AND user_id=?');$ck->execute([$id,$uid]);if(!$ck->fetchColumn())throw new RuntimeException('not_found');}}
   else{$q=$pdo->prepare('INSERT INTO mg_xiangqi_games(user_id,title,state_json,moves_json,result) VALUES(?,?,?,?,?)');$q->execute([$uid,$title,json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($moves,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$result]);$id=(int)$pdo->lastInsertId();}
   echo json_encode(['ok'=>true,'id'=>$id]);exit;
  }
  throw new RuntimeException('invalid');
 }catch(Throwable $ex){http_response_code($ex instanceof PDOException?500:400);echo json_encode(['ok'=>false,'error'=>$ex instanceof PDOException?'server':'invalid']);exit;}
}
$csrf=(string)$_SESSION['csrf'];$ja=lang()==='ja';
v094_site_head(t('xiangqi_title'));v0922_site_nav();
?>
<link rel="stylesheet" href="<?=e(url('assets/chinachess.css?v=357'))?>">
<main class="wrap xq-page" id="xq-game" data-csrf="<?=e($csrf)?>" data-api="<?=e(module_url('public','chinachess'))?>" data-lang="<?=e(lang())?>" data-engine="<?=e($engine===null?'' : module_url('public','chinachess',['engine'=>'xiangqi']))?>" data-engine-name="<?=e($engine['label']??'')?>" data-worker="<?=e(url('assets/chinachess-worker.js?v=355'))?>">

 <section class="xq-layout xq-game-frame" id="xq-frame" aria-label="<?=e(t('xiangqi_title'))?>"><div class="xq-board-card">
  <div class="xq-board-tools">
    <button type="button" class="btn" id="xq-fullscreen" aria-pressed="false"
      aria-label="<?=e(lang()==='ja'?'全画面':'Toàn màn hình')?>"
      title="<?=e(lang()==='ja'?'全画面':'Toàn màn hình')?>"
      data-enter="<?=e(lang()==='ja'?'全画面':'Toàn màn hình')?>"
      data-exit="<?=e(lang()==='ja'?'全画面を終了':'Thoát toàn màn hình')?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path class="xq-expand" d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/>
        <path class="xq-shrink" d="M4 9h5V4m11 5h-5V4M9 20v-5H4m11 5v-5h5"/>
      </svg>
    </button>
  </div>
  <div class="xq-board-wrap"><div class="xq-coordinates xq-cols" aria-hidden="true"><span>Ａ</span><span>Ｂ</span><span>Ｃ</span><span>Ｄ</span><span>Ｅ</span><span>Ｆ</span><span>Ｇ</span><span>Ｈ</span><span>Ｉ</span></div><div class="xq-board-frame"><svg class="xq-board-art" viewBox="0 0 900 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
      <path class="xq-grid" d="M50 50H850V950H50Z
        M50 150H850 M50 250H850 M50 350H850 M50 450H850
        M50 550H850 M50 650H850 M50 750H850 M50 850H850
        M150 50v400m0 100v400 M250 50v400m0 100v400 M350 50v400m0 100v400
        M450 50v400m0 100v400 M550 50v400m0 100v400 M650 50v400m0 100v400 M750 50v400m0 100v400
        M350 50l200 200m0-200L350 250 M350 750l200 200m0-200L350 950"/>
      <text x="247" y="514">楚 河</text><text x="653" y="514">漢 界</text>
    </svg><div class="xq-board" id="xq-board" role="grid" aria-label="<?=e(t('xiangqi_board'))?>"></div>
    <div class="xq-result-overlay" id="xq-result-overlay" hidden>
      <div class="xq-result-card">
        <strong id="xq-result-text" role="status"></strong>
        <div class="xq-result-actions">
          <button type="button" class="btn btn-primary" id="xq-result-new"><?=e(t('xiangqi_new'))?></button>
          <button type="button" class="btn" id="xq-result-close"><?=e(t('xiangqi_result_close'))?></button>
        </div>
      </div>
    </div>
   </div></div><p class="xq-hint" id="xq-hint"><?=e(t('xiangqi_hint'))?></p></div><aside class="xq-side"><section class="xq-panel xq-options"><h2><?=e(t('chinachess_options'))?></h2><p class="xq-status" id="xq-status" role="status" aria-live="polite"></p><p id="xq-engine-note" role="status" hidden></p><div class="xq-toolbar"><label><?=e(t('xiangqi_mode'))?><select id="xq-mode"><option value="local"><?=e(t('xiangqi_local'))?></option><option value="ai"><?=e(t('xiangqi_ai'))?></option></select></label><label id="xq-level-wrap"><?=e(t('xiangqi_level'))?><select id="xq-level"><option value="1"><?=e(t('xiangqi_easy'))?></option><option value="2"><?=e(t('xiangqi_medium'))?></option><option value="3"><?=e(t('xiangqi_hard'))?></option><option value="4"><?=e((lang()==='ja'?'達人':'Đại sư').' ('.($engine['label']??'ESCO').')')?></option></select></label><label id="xq-side-wrap" hidden><?=e(t('xiangqi_side'))?><select id="xq-player-side"><option value="r"><?=e(t('xiangqi_red'))?></option><option value="b"><?=e(t('xiangqi_black'))?></option></select></label><button class="btn btn-primary" id="xq-new"><?=e(t('xiangqi_new'))?></button><button class="btn" id="xq-flip" aria-pressed="false"><?=e(t('xiangqi_flip'))?></button><button class="btn" id="xq-undo"><?=e(t('xiangqi_undo'))?></button><button class="btn" id="xq-hint-button"><?=e(t('xiangqi_hint_move'))?></button><button class="btn" id="xq-resign"><?=e(t('xiangqi_resign'))?></button><button class="btn" id="xq-save"><?=e(t('xiangqi_save'))?></button><label class="xq-open-label"><?=e(t('xiangqi_saved'))?><select id="xq-saved"><option value=""><?=e(t('xiangqi_choose_saved'))?></option></select></label><button class="btn" id="xq-open"><?=e(t('xiangqi_open'))?></button></div></section><section class="xq-panel"><h2><?=e(t('xiangqi_history'))?></h2><div class="xq-replay">
   <button type="button" class="btn" id="xq-replay-back"><?=e(t('xiangqi_previous_move'))?></button>
   <button type="button" class="btn" id="xq-replay-next"><?=e(t('xiangqi_next_move'))?></button>
   <button type="button" class="btn" id="xq-replay-live"><?=e(t('xiangqi_current_position'))?></button>
 </div><ol id="xq-history" class="xq-history"></ol></section><section class="xq-panel"><h2><?=e(t('xiangqi_captures'))?></h2>
  <div class="xq-captured-row"><strong><?=e(t('xiangqi_red'))?></strong><div id="xq-captured-r"></div></div>
  <div class="xq-captured-row"><strong><?=e(t('xiangqi_black'))?></strong><div id="xq-captured-b"></div></div>
 </section><section class="xq-panel"><h2><?=e(t('xiangqi_rules'))?></h2><ul><li><?=e(t('xiangqi_rule_1'))?></li><li><?=e(t('xiangqi_rule_2'))?></li><li><?=e(t('xiangqi_rule_3'))?></li><li><?=e(t('xiangqi_rule_4'))?></li></ul></section></aside></section>
</main>
<script>window.ESCO_XIANGQI_TEXT=<?=json_encode(['hint'=>t('xiangqi_hint_move'),'resignConfirm'=>t('xiangqi_resign_confirm'),'youWon'=>t('xiangqi_you_won'),'youLost'=>t('xiangqi_you_lost'),'replay'=>t('xiangqi_replay'),'draw'=>t('xiangqi_draw'),'red'=>t('xiangqi_red'),'black'=>t('xiangqi_black'),'check'=>t('xiangqi_check'),'redWins'=>t('xiangqi_red_wins'),'blackWins'=>t('xiangqi_black_wins'),'select'=>t('xiangqi_select'),'illegal'=>t('xiangqi_illegal'),'saved'=>t('xiangqi_saved_ok'),'saveError'=>t('xiangqi_save_error'),'saveTitle'=>t('xiangqi_save_title'),'noGames'=>t('xiangqi_no_games'),'thinking'=>t('xiangqi_thinking'),'openError'=>t('xiangqi_open_error'),'pieceNames'=>array_combine(['K','A','B','N','R','C','P','k','a','b','n','r','c','p'],[t('xiangqi_piece_king'),t('xiangqi_piece_guard'),t('xiangqi_piece_elephant'),t('xiangqi_piece_horse'),t('xiangqi_piece_rook'),t('xiangqi_piece_cannon'),t('xiangqi_piece_pawn'),t('xiangqi_piece_king'),t('xiangqi_piece_guard'),t('xiangqi_piece_elephant'),t('xiangqi_piece_horse'),t('xiangqi_piece_rook'),t('xiangqi_piece_cannon'),t('xiangqi_piece_pawn')])],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script src="<?=e(url('assets/chinachess-rules.js?v=355'))?>" defer></script><script src="<?=e(url('assets/chinachess.js?v=358'))?>" defer></script>
<?php site_end(); ?>
