/* Xiangqi rules engine. Board coordinates: x=0..8, y=0..9; red moves first. */
(function(root){'use strict';
const files='abcdefghi';
const start=()=>['rnbakabnr','.........','.c.....c.','p.p.p.p.p','.........','.........','P.P.P.P.P','.C.....C.','.........','RNB AKABNR'.replaceAll(' ','')].map(r=>r.split(''));
const side=p=>p==='.'?null:(p===p.toUpperCase()?'r':'b');
const inside=(x,y)=>x>=0&&x<9&&y>=0&&y<10;
function clone(b){return b.map(r=>typeof r==='string'?r.split(''):r.slice());}
function king(b,s){const k=s==='r'?'K':'k';for(let y=0;y<10;y++)for(let x=0;x<9;x++)if(b[y][x]===k)return [x,y];return null;}
function inPalace(x,y,s){return x>=3&&x<=5&&(s==='r'?y>=7&&y<=9:y>=0&&y<=2);}
function pseudo(b,x,y,attacksOnly=false){const p=b[y][x],s=side(p);if(!s)return [];const out=[];const add=(nx,ny)=>{if(inside(nx,ny)&&side(b[ny][nx])!==s)out.push({from:[x,y],to:[nx,ny],piece:p,capture:b[ny][nx]});};
 const ray=(dx,dy,screenMode=false)=>{let nx=x+dx,ny=y+dy,screen=false;while(inside(nx,ny)){const q=b[ny][nx];if(screenMode){if(!screen){if(q!=='.')screen=true;else if(!attacksOnly)add(nx,ny);}else if(q!=='.'){if(side(q)!==s)out.push({from:[x,y],to:[nx,ny],piece:p,capture:q});break;}}else{if(q==='.')out.push({from:[x,y],to:[nx,ny],piece:p,capture:'.'});else{if(side(q)!==s)out.push({from:[x,y],to:[nx,ny],piece:p,capture:q});break;}}nx+=dx;ny+=dy;}};
 const up=p.toUpperCase();
 if(up==='R'||up==='C'){for(const [dx,dy] of [[1,0],[-1,0],[0,1],[0,-1]])up==='R'?ray(dx,dy):ray(dx,dy,true);}
 else if(up==='N'){for(const [dx,dy,lx,ly] of [[1,2,0,1],[-1,2,0,1],[1,-2,0,-1],[-1,-2,0,-1],[2,1,1,0],[2,-1,1,0],[-2,1,-1,0],[-2,-1,-1,0]])if(inside(x+lx,y+ly)&&b[y+ly][x+lx]==='.')add(x+dx,y+dy);}
 else if(up==='B'){for(const [dx,dy]of [[2,2],[-2,2],[2,-2],[-2,-2]]){const ny=y+dy,nx=x+dx;if(inside(nx,ny)&&(s==='r'?ny>=5:ny<=4)&&b[y+dy/2][x+dx/2]==='.')add(nx,ny);}}
 else if(up==='A'){for(const [dx,dy]of [[1,1],[1,-1],[-1,1],[-1,-1]])if(inPalace(x+dx,y+dy,s))add(x+dx,y+dy);}
 else if(up==='K'){for(const [dx,dy]of [[1,0],[-1,0],[0,1],[0,-1]])if(inPalace(x+dx,y+dy,s))add(x+dx,y+dy);const enemy=king(b,s==='r'?'b':'r');if(enemy&&enemy[0]===x){let clear=true;for(let yy=Math.min(y,enemy[1])+1;yy<Math.max(y,enemy[1]);yy++)if(b[yy][x]!=='.')clear=false;if(clear)out.push({from:[x,y],to:enemy,piece:p,capture:b[enemy[1]][x]});}}
 else if(up==='P'){const dir=s==='r'?-1:1;add(x,y+dir);if((s==='r'?y<=4:y>=5)){add(x-1,y);add(x+1,y);}}
 return out;}
function attacked(board,x,y,by){
  const enemy=by==='r'?{R:'R',C:'C',N:'N',K:'K',P:'P',A:'A',B:'B'}:{R:'r',C:'c',N:'n',K:'k',P:'p',A:'a',B:'b'};
  for(const [dx,dy] of [[1,0],[-1,0],[0,1],[0,-1]]){
    let screened=false;
    for(let sx=x+dx,sy=y+dy;inside(sx,sy);sx+=dx,sy+=dy){
      const piece=board[sy][sx];
      if(piece==='.')continue;
      if(screened){if(piece===enemy.C)return true;break;}
      if(piece===enemy.R||piece===enemy.K&&(dx===0||Math.abs(sx-x)===1&&inPalace(x,y,by)))return true;
      screened=true;
    }
  }
  for(const [dx,dy] of [[1,2],[-1,2],[1,-2],[-1,-2],[2,1],[2,-1],[-2,1],[-2,-1]]){
    const sx=x+dx,sy=y+dy;
    if(!inside(sx,sy)||board[sy][sx]!==enemy.N)continue;
    if(board[sy-(Math.abs(dy)===2?Math.sign(dy):0)][sx-(Math.abs(dx)===2?Math.sign(dx):0)]==='.')return true;
  }
  if(board[y+(by==='r'?1:-1)]?.[x]===enemy.P)return true;
  if((by==='r'?y<=4:y>=5)&&(board[y][x-1]===enemy.P||board[y][x+1]===enemy.P))return true;
  for(const dx of [-1,1])for(const dy of [-1,1]){
    if(inPalace(x,y,by)&&board[y+dy]?.[x+dx]===enemy.A)return true;
    if((by==='r'?y>=5:y<=4)&&board[y+2*dy]?.[x+2*dx]===enemy.B&&board[y+dy]?.[x+dx]==='.')return true;
  }
  return false;
}
function checked(b,s){const k=king(b,s);return !k||attacked(b,k[0],k[1],s==='r'?'b':'r');}
function apply(b,m){const n=clone(b),[x,y]=m.from,[nx,ny]=m.to;n[ny][nx]=n[y][x];n[y][x]='.';return n;}
function moves(b,s){const out=[],enemy=king(b,s==="r"?"b":"r");for(let y=0;y<10;y++)for(let x=0;x<9;x++)if(side(b[y][x])===s)for(const m of pseudo(b,x,y)){if(m.to[0]===enemy?.[0]&&m.to[1]===enemy?.[1])continue;if(!checked(apply(b,m),s))out.push(m);}return out;}
const values={K:10000,R:900,C:450,N:400,B:200,A:200,P:100};
function evaluate(board, sideToMove){
  let score=0;
  for(let y=0;y<10;y++)for(let x=0;x<9;x++){
    const piece=board[y][x];
    if(piece==='.')continue;
    const type=piece.toUpperCase(),player=side(piece);
    const advance=player==='r'?9-y:y;
    const centrality=4-Math.abs(x-4);
    let value=values[type];
    if(type==='P')value+=advance*8+(advance>=5?20+centrality*4:0);
    if(type==='N'||type==='C')value+=centrality*7+advance*3;
    if(type==='R')value+=centrality*3+advance*5;
    score+=player===sideToMove?value:-value;
  }
  return score;
}
function bestMove(board,player,level){
  const rootMoves=moves(board,player);
  if(!rootMoves.length)return null;
  const budget=level===4?3600:level>=3?1500:level===2?475:100;
  const maxDepth=level===4?9:level>=3?6:level===2?4:1;
  const deadline=Date.now()+budget, timeout={};
  const other=s=>s==='r'?'b':'r';
  const master=level===4;
  const table=new Map(), killers=[];
  const moveKey=move=>move.from[1]*900+move.from[0]*100+move.to[1]*10+move.to[0];
  let nodes=0;
  function order(options,preferred,killer){
    const rank=m=>m===preferred||preferred===moveKey(m)?1e6:m.capture==='.'?(killer===moveKey(m)?500:0):
      values[m.capture.toUpperCase()]*12-values[m.piece.toUpperCase()];
    return options.sort((a,b)=>rank(b)-rank(a));
  }
  function search(position,turn,depth,alpha,beta,ply,extensions){
    if((++nodes&31)===0&&Date.now()>=deadline)throw timeout;
    const key=master&&depth>0?fen(position,turn)+':'+ply:null;
    const entry=key===null?null:table.get(key);
    if(entry&&entry.depth>=depth&&(entry.bound===0||entry.bound===1&&entry.score>=beta||entry.bound===-1&&entry.score<=alpha))
      return entry.score;
    const originalAlpha=alpha;
    const options=moves(position,turn);
    if(!options.length)return -100000+ply;
    let candidates=options,best=-Infinity;
    if(depth===0){
      if(extensions===0)return evaluate(position,turn);
      if(!checked(position,turn)){
        best=evaluate(position,turn);
        if(best>=beta)return best;
        alpha=Math.max(alpha,best);
        candidates=options.filter(m=>m.capture!=='.');
      }
    }
    let bestKey;
    for(const move of order(candidates,entry?.move,killers[ply])){
      const value=-search(apply(position,move),other(turn),Math.max(0,depth-1),
        -beta,-alpha,ply+1,depth===0?extensions-1:extensions);
      if(value>best){best=value;bestKey=moveKey(move);}
      alpha=Math.max(alpha,value);
      if(alpha>=beta){
        if(master&&depth>0&&move.capture==='.')killers[ply]=moveKey(move);
        break;
      }
    }
    if(key!==null&&(!entry||depth>=entry.depth)&&table.size<24000){
      table.set(key,{depth,score:best,move:bestKey,bound:best>=beta?1:best<=originalAlpha?-1:0});
    }
    return best;
  }
  let best=order(rootMoves)[0];
  for(let depth=1;depth<=maxDepth;depth++){
    let iterationBest=best,alpha=-Infinity;
    try{
      for(const move of order(rootMoves,best)){
        if(Date.now()>=deadline)throw timeout;
        const value=-search(apply(board,move),other(player),depth-1,
          -Infinity,-alpha,1,level<=1?0:2);
        if(value>alpha){alpha=value;iterationBest=move;}
      }
    }catch(error){
      if(error!==timeout)throw error;
      break;
    }
    best=iterationBest;
    if(Math.abs(alpha)>99000)break;
  }
  return best;
}
function fen(b,turn){return b.map(r=>{let n=0,s='';for(const p of r){if(p==='.')n++;else{if(n)s+=n,n=0;s+=p;}}if(n)s+=n;return s;}).join('/')+' '+turn;}
function parseFen(f){const [rows,turn]=String(f).split(' '),parts=rows.split('/');if(parts.length!==10||!['r','b'].includes(turn))throw Error('Invalid position');const b=parts.map(row=>{const a=[];for(const c of row){if(/[1-9]/.test(c))for(let i=0;i<+c;i++)a.push('.');else if(/[rnbakcpR NBAKCP]/.test(c)&&c!==' ')a.push(c);}if(a.length!==9)throw Error('Invalid row');return a;});if(!king(b,'r')||!king(b,'b'))throw Error('Missing king');return {board:b,turn};}
root.XiangqiRules={start,clone,side,moves,apply,checked,bestMove,fen,parseFen,files};
})(typeof window==='undefined'?self:window);
