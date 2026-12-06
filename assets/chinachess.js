(function () {
  'use strict';
  const byId = id => document.getElementById('xq-' + id);
  const root = byId('game');
  if (!root) return;
  const R = window.XiangqiRules, T = window.ESCO_XIANGQI_TEXT;
  const board = byId('board'), status = byId('status'), moveList = byId('history');
  const mode = byId('mode'), level = byId('level'), playerSide = byId('player-side'), saved = byId('saved');
  const glyph = {K:'帥', A:'仕', B:'相', N:'傌', R:'車', C:'炮', P:'兵', k:'將', a:'士', b:'象', n:'馬', r:'車', c:'砲', p:'卒'};
  let state = {board:R.start(), turn:'r'}, history = [], positions = [state];
  let selected = null, legal = [], result = 'playing', gameId = 0;
  let suggested = null, cursor = [4,9];
  let resultDismissed = false;
  let replay = null, flipped = false, busy = false, pending = false, aiRequest = 0, aiWorker = null;

  let engineRequest = null;
  const engineNote = byId('engine-note');
  function showEngineNote(message='') {
    if (!engineNote) return;
    engineNote.textContent = message;
    engineNote.hidden = !message;
  }
  const engineName = root.dataset.engineName || 'Pikafish';
  const engineUnavailable = root.dataset.lang === 'ja'
    ? engineName + 'に接続できないため、ESCOの達人エンジンで指します。'
    : engineName + ' chưa phản hồi. Nước này dùng máy ESCO cấp Đại sư.';

  const gameFrame = byId('frame');
  const fullscreenButton = byId('fullscreen');
  let expandedFrame = false;
  function syncFullscreen() {
    const active = expandedFrame || document.fullscreenElement === gameFrame;
    fullscreenButton.setAttribute('aria-pressed',String(active));
    const label = active ? fullscreenButton.dataset.exit : fullscreenButton.dataset.enter;
    fullscreenButton.setAttribute('aria-label',label);
    fullscreenButton.title = label;
    gameFrame.classList.toggle('xq-expanded',expandedFrame);
    document.documentElement.classList.toggle('xq-fullscreen-lock',active);
  }
  fullscreenButton.onclick = async () => {
    if (expandedFrame) {
      expandedFrame = false;
    } else if (document.fullscreenElement === gameFrame) {
      await document.exitFullscreen();
    } else if (gameFrame.requestFullscreen) {
      try { await gameFrame.requestFullscreen(); }
      catch (_) { expandedFrame = true; }
    } else {
      expandedFrame = true;
    }
    syncFullscreen();
  };
  document.addEventListener('fullscreenchange',syncFullscreen);
  document.addEventListener('keydown',event => {
    if (event.key !== 'Escape' || !expandedFrame) return;
    expandedFrame = false;
    syncFullscreen();
    fullscreenButton.focus();
  });

  const other = side => side === 'r' ? 'b' : 'r';
  const sideName = side => side === 'r' ? T.red : T.black;
  const square = (x,y) => String.fromCharCode(65+x)+(10-y);
  const vsAi = () => mode.value === 'ai';
  const human = () => playerSide.value === 'b' ? 'b' : 'r';
  const aiTurn = () => vsAi() && state.turn !== human() && result === 'playing';
  const canAct = () => !pending && !busy && replay === null && result === 'playing' && !aiTurn();
  function pieceElement(piece) {
    const disc = document.createElement('span');
    disc.className = 'xq-piece ' + (R.side(piece) === 'r' ? 'red' : 'black');
    disc.textContent = glyph[piece];
    return disc;
  }
  function renderCaptures(position) {
    const remaining = position.board.flat();
    const missing = R.start().flat().filter(piece => {
      if (piece === '.') return false;
      const index = remaining.indexOf(piece);
      if (index < 0) return true;
      remaining.splice(index,1);
      return false;
    });
    for (const side of ['r','b']) {
      const tray = byId('captured-' + side);
      const pieces = missing.filter(piece => R.side(piece) !== side);
      tray.replaceChildren(...pieces.map(piece => {
        const disc = pieceElement(piece);
        disc.setAttribute('aria-label', T.pieceNames[piece]);
        disc.setAttribute('role','img');
        return disc;
      }));
      if (!pieces.length) tray.textContent = '—';
    }
  }
  function render() {
    const position = replay === null ? state : positions[replay];
    const last = history[(replay ?? history.length)-1];
    root.classList.toggle('xq-flipped', flipped);
    const restoreFocus = document.activeElement?.parentElement === board;
    board.replaceChildren();
    for (let row=0; row<10; row++) for (let col=0; col<9; col++) {
      const x = flipped ? 8-col : col, y = flipped ? 9-row : row;
      const piece = position.board[y][x], cell = document.createElement('button');
      cell.type = 'button';
      cell.tabIndex = x === cursor[0] && y === cursor[1] ? 0 : -1;
      cell.className = 'xq-cell';
      if (selected?.[0] === x && selected[1] === y) cell.classList.add('selected');
      if (suggested && square(...suggested.from) === square(x,y)) cell.classList.add('hint-origin');
      if (suggested && square(...suggested.to) === square(x,y)) cell.classList.add('hint-target');
      if (last?.fromText === square(x,y) || last?.toText === square(x,y)) cell.classList.add('last-move');
      cell.setAttribute('role','gridcell');
      cell.setAttribute('aria-label', piece === '.' ? square(x,y) : T.pieceNames[piece]+' '+sideName(R.side(piece))+' '+square(x,y));
      cell.dataset.x = x;
      cell.dataset.y = y;
      cell.style.setProperty('--x',col);
      cell.style.setProperty('--y',row);
      const target = legal.some(move => move.to[0] === x && move.to[1] === y);
      if (target) cell.classList.add(piece === '.' ? 'move-target' : 'capture-target');
      if (piece !== '.') cell.append(pieceElement(piece));
      if (target && piece === '.') cell.append(Object.assign(document.createElement('i'),{className:'xq-dot'}));
      cell.onclick = () => { cursor = [x,y]; tap(x,y); };
      cell.onkeydown = event => {
        const delta = {ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
        if (!delta) return;
        event.preventDefault();
        const sign = flipped ? -1 : 1;
        cursor = [
          Math.max(0,Math.min(8,x+delta[0]*sign)),
          Math.max(0,Math.min(9,y+delta[1]*sign))
        ];
        render();
      };
      board.append(cell);
      if (restoreFocus && cell.tabIndex === 0) cell.focus({preventScroll:true});
    }
    moveList.replaceChildren();
    history.forEach((move,i) => {
      const li = document.createElement('li');
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = sideName(move.side)+' '+move.pieceName+' '+move.fromText+' → '+move.toText+(move.capture?' ×':'');
      button.disabled = !positions.length || busy || pending;
      if (replay === i+1) button.setAttribute('aria-current','step');
      button.onclick = () => showPosition(i+1);
      li.append(button);
      moveList.append(li);
    });
    renderCaptures(position);
    const check = R.checked(position.board,position.turn);
    status.classList.toggle('is-check',check && replay === null && result === 'playing');
    if (replay !== null) status.textContent = T.replay+' '+replay+' / '+history.length;
    else if (busy) status.textContent = T.thinking;
    else if (result === 'red') status.textContent = T.redWins;
    else if (result === 'black') status.textContent = T.blackWins;
    else if (result === 'draw') status.textContent = T.draw;
    else if (suggested) status.textContent = T.hint+' '+square(...suggested.from)+' → '+square(...suggested.to);
    else status.textContent = check ? T.check : '';

    const overlay = byId('result-overlay');
    overlay.hidden = result === 'playing' || replay !== null || resultDismissed;
    if (!overlay.hidden) {
      const winner = result === 'red' ? 'r' : 'b';
      byId('result-text').textContent = result === 'draw' ? T.draw : vsAi()
        ? (winner === human() ? T.youWon : T.youLost)
        : (winner === 'r' ? T.redWins : T.blackWins);
    }
    byId('level-wrap').hidden = !vsAi();
    byId('side-wrap').hidden = !vsAi();
    const step = replay ?? history.length;
    const canReview = positions.length > 1 && !busy && !pending;
    byId('replay-back').disabled = !canReview || step === 0;
    byId('replay-next').disabled = !canReview || step >= history.length;
    byId('replay-live').disabled = replay === null;
    byId('flip').setAttribute('aria-pressed',String(flipped));
    byId('hint-button').disabled = byId('resign').disabled = !canAct();
    byId('undo').disabled = pending || busy || replay !== null || undoIndex() < 0;
    for (const element of [mode,level,playerSide,byId('new'),byId('open'),byId('save')]) element.disabled = pending;
  }
  function showPosition(index) {
    if (busy || pending || !positions[index]) return;
    replay = index;
    selected = suggested = null;
    legal = [];
    render();
  }
  function tap(x,y) {
    if (!canAct()) return;
    suggested = null;
    const move = legal.find(move => move.to[0] === x && move.to[1] === y);
    if (move) { play(move); return; }
    selected = R.side(state.board[y][x]) === state.turn ? [x,y] : null;
    legal = selected ? R.moves(state.board,state.turn).filter(move => move.from[0] === x && move.from[1] === y) : [];
    render();
  }
  function play(move) {
    const [x,y] = move.from, [nx,ny] = move.to;
    suggested = null;
    history.push({side:state.turn,pieceName:T.pieceNames[state.board[y][x]],
      fromText:square(x,y),toText:square(nx,ny),capture:state.board[ny][nx] !== '.'});
    state = {board:R.apply(state.board,move),turn:other(state.turn)};
    if (positions.length) positions.push(state);
    selected = null;
    legal = [];
    if (!R.moves(state.board,state.turn).length) result = state.turn === 'r' ? 'black' : 'red';
    scheduleTurn();
  }
  function cancelAi() {
    aiRequest++;
    if (engineRequest) { engineRequest.abort(); engineRequest = null; }
    if (aiWorker) { aiWorker.terminate(); aiWorker = null; }
    busy = false;
  }
  function scheduleTurn() {
    if (!aiTurn()) { render(); return; }
    runSearch(Number(level.value),answer => {
      if (answer) play(answer);
      else render();
    });
  }
  function runSearch(difficulty,onAnswer,{localOnly=false}={}){
    const request = ++aiRequest;
    const {board:position,turn} = state;
    busy = true;
    render();
    const complete = answer => {
      if (request !== aiRequest) return;
      cancelAi();
      onAnswer(answer);
    };
    if (difficulty === 4 && root.dataset.engine && !localOnly) {
      showEngineNote();
      engineRequest = new AbortController();
      fetch(root.dataset.engine,{
        method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({csrf:root.dataset.csrf,board:position,turn}),
        signal:engineRequest.signal
      }).then(async response => {
        if (!response.ok) throw Error('engine unavailable');
        const answer = await response.json();
        if (!answer.ok || typeof answer.move !== 'string' || !/^[a-i][0-9][a-i][0-9]$/.test(answer.move)) throw Error('invalid move');
        const [a,b,c,d] = answer.move;
        const move = R.moves(position,turn).find(({from,to}) =>
          from[0] === a.charCodeAt(0)-97 && from[1] === 9-Number(b) &&
          to[0] === c.charCodeAt(0)-97 && to[1] === 9-Number(d));
        if (!move) throw Error('illegal move');
        complete(move);
      }).catch(() => {
        if (request !== aiRequest) return;
        showEngineNote(engineUnavailable);
        runSearch(4,onAnswer,{localOnly:true});
      });
      return;
    }

    const fallback = () => setTimeout(() => {
      if (request === aiRequest) complete(R.bestMove(position,turn,Math.min(difficulty,3)));
    },80);
    if (typeof Worker === 'undefined' || !root.dataset.worker) { fallback(); return; }
    try {
      aiWorker = new Worker(root.dataset.worker);
      aiWorker.onmessage = event => complete(event.data);
      aiWorker.onerror = () => {
        if (request !== aiRequest) return;
        aiWorker.terminate();
        aiWorker = null;
        fallback();
      };
      aiWorker.postMessage({board:position,turn,level:difficulty});
    } catch (_) {
      if (aiWorker) { aiWorker.terminate(); aiWorker = null; }
      fallback();
    }
  }
  function undoIndex() {
    for (let i=positions.length-2; i>=0; i--) {
      if (!vsAi() || positions[i].turn === human()) return i;
    }
    return -1;
  }
  function undo() {
    const index = undoIndex();
    if (pending || busy || replay !== null || index < 0) return;
    suggested = null;
    state = positions[index];
    positions.length = index+1;
    history.length = index;
    result = 'playing';
    resultDismissed = false;
    selected = null;
    legal = [];
    render();
  }
  function fresh() {
    showEngineNote();
    cancelAi();
    state = {board:R.start(),turn:'r'};
    history = [];
    positions = [state];
    selected = replay = suggested = null;
    cursor = [4,vsAi() && human() === 'b' ? 0 : 9];
    legal = [];
    gameId = 0;
    result = 'playing';
    resultDismissed = false;
    flipped = vsAi() && human() === 'b';
    scheduleTurn();
  }
  function rebuildPositions(moves, final) {
    let position = {board:R.start(),turn:'r'};
    const frames = [position];
    for (const entry of moves) {
      if (!entry || entry.side !== position.turn) return [];
      const match = R.moves(position.board,position.turn).find(move =>
        square(...move.from) === entry.fromText && square(...move.to) === entry.toText);
      if (!match) return [];
      position = {board:R.apply(position.board,match),turn:other(position.turn)};
      frames.push(position);
    }
    return R.fen(position.board,position.turn) === R.fen(final.board,final.turn) ? frames : [];
  }
  async function api(action,data={}) {
    const response = await fetch(root.dataset.api,{method:'POST',headers:{
      'Content-Type':'application/json','X-CSRF-Token':root.dataset.csrf
    },body:JSON.stringify({action,...data,csrf:root.dataset.csrf})});
    const payload = await response.json();
    if (!response.ok || !payload.ok) throw Error(payload.error || 'api');
    return payload;
  }
  async function refreshSaved() {
    try {
      const {games} = await api('list');
      saved.replaceChildren(new Option(T.noGames,''),...games.map(game =>
        new Option((game.title || '#'+game.id)+' · '+game.updated_at,game.id)));
    } catch (_) {}
  }
  byId('new').onclick = () => { if (!pending && (!history.length || confirm(T.select+'?'))) fresh(); };
  byId('result-close').onclick = () => { resultDismissed = true; render(); };
  byId('result-new').onclick = () => { if (!pending) fresh(); };
  byId('hint-button').onclick = () => {
    if (!canAct()) return;
    runSearch(2,answer => {
      suggested = answer;
      selected = answer?.from ?? null;
      legal = selected ? R.moves(state.board,state.turn).filter(move => move.from[0] === selected[0] && move.from[1] === selected[1]) : [];
      render();
    });
  };
  byId('resign').onclick = () => {
    if (!canAct() || !confirm(T.resignConfirm)) return;
    result = state.turn === 'r' ? 'black' : 'red';
    resultDismissed = false;
    selected = suggested = null;
    legal = [];
    render();
  };
  byId('undo').onclick = undo;
  mode.onchange = fresh;
  level.onchange = () => { showEngineNote(); if (aiTurn()) { cancelAi(); scheduleTurn(); } };
  playerSide.onchange = fresh;
  byId('flip').onclick = () => { flipped = !flipped; render(); };
  byId('replay-back').onclick = () => showPosition((replay ?? history.length)-1);
  byId('replay-next').onclick = () => showPosition((replay ?? history.length)+1);
  byId('replay-live').onclick = () => { replay = null; render(); };
  byId('save').onclick = async () => {
    if (pending) return;
    const title = prompt(T.saveTitle,'chinachess '+new Date().toLocaleDateString());
    if (title === null) return;
    pending = true;
    render();
    let message;
    try {
      const response = await api('save',{id:gameId,title,state:{...state,settings:{
        mode:mode.value,level:level.value,side:human(),flipped
      }},moves:history,result});
      gameId = response.id;
      await refreshSaved();
      saved.value = String(gameId);
      message = T.saved;
    } catch (_) { message = T.saveError; }
    pending = false;
    render();
    status.textContent = message;
  };
  byId('open').onclick = async () => {
    if (pending || !saved.value) return;
    pending = true;
    render();
    try {
      const {game} = await api('open',{id:Number(saved.value)});
      const next = {board:game.state.board,turn:game.state.turn};
      const moves = Array.isArray(game.moves) ? game.moves : [];
      const frames = rebuildPositions(moves,next);
      const settings = game.state.settings || {};
      cancelAi();
      gameId = game.id;
      state = next;
      history = moves;
      positions = frames;
      result = game.result || 'playing';
      resultDismissed = false;
      mode.value = settings.mode === 'ai' ? 'ai' : 'local';
      level.value = ['1','2','3','4'].includes(String(settings.level)) ? String(settings.level) : '1';
      playerSide.value = settings.side === 'b' ? 'b' : 'r';
      flipped = settings.flipped === true;
      replay = selected = suggested = null;
      cursor = [4,flipped?0:9];
      legal = [];
      pending = false;
      scheduleTurn();
    } catch (_) {
      pending = false;
      render();
      status.textContent = T.openError;
    }
  };
  document.addEventListener('keydown',event => {
    if (event.key !== 'Escape') return;
    if (replay !== null || selected) { replay = selected = suggested = null; legal = []; render(); }
  });
  render();
  refreshSaved();
})();
