<?php // Used by public and admin photo editor; all text obtained from dedicated language file. ?>
<dialog class="photo-dialog" data-photo-dialog aria-labelledby="photoEditorTitle">
  <div class="photo-editor-head"><h2 id="photoEditorTitle"><?=e(photo_text('crop'))?></h2><button type="button" class="photo-close" data-photo-cancel aria-label="<?=e(photo_text('cancel'))?>">×</button></div>
  <div class="photo-editor-layout">
    <div class="photo-canvas-wrap"><canvas data-photo-canvas width="360" height="480" aria-label="<?=e(photo_text('crop'))?>"></canvas><p class="photo-muted photo-editor-hint">3:4 · JPG &lt; 2MB</p></div>
    <div class="photo-controls">
      <div class="photo-buttons"><button type="button" class="photo-btn photo-ghost" data-photo-left>↶ <?=e(photo_text('rotate_left'))?></button><button type="button" class="photo-btn photo-ghost" data-photo-right>↷ <?=e(photo_text('rotate_right'))?></button></div>
      <button type="button" class="photo-btn photo-ghost" data-photo-auto>◎ <?=e(photo_text('auto'))?></button>
      <button type="button" class="photo-btn photo-ghost" data-photo-remove-bg>✧ <?=e(photo_text('remove_bg'))?></button>
      <label class="photo-btn photo-ghost photo-replace-label" for="photoEditorReplace"><?=e(photo_text('replace_image'))?></label>
      <input id="photoEditorReplace" type="file" data-photo-replace-input accept="image/*,.heic,.heif" hidden>
      <label class="photo-range-label"><?=e(photo_text('zoom'))?><input data-photo-zoom type="range" min="1" max="3" step="0.01" value="1"></label>
      <label class="photo-range-label"><?=e(photo_text('tilt'))?><input data-photo-tilt type="range" min="-15" max="15" step="0.5" value="0"></label>
      <div class="photo-editor-actions"><button type="button" class="photo-btn photo-ghost" data-photo-download><?=e(photo_text('download'))?></button><button type="button" class="photo-btn photo-primary" data-photo-save><?=e(photo_text('save'))?></button><button type="button" class="photo-btn photo-ghost" data-photo-cancel><?=e(photo_text('cancel'))?></button></div>
      <p data-photo-message class="photo-muted" role="status" aria-live="polite"></p>
    </div>
  </div>
</dialog>
