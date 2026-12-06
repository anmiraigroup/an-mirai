(() => {
  'use strict';
  const canvas = document.getElementById('billiards-canvas');
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  const T = window.ESCO_BILLIARDS_TEXT || {};
  const tableCard = document.querySelector('.billiards-table-card');
  const frame = document.querySelector('.billiards-canvas-frame');
  const power = document.getElementById('billiards-power');
  const menuTrigger = document.getElementById('billiards-menu-trigger');
  const spinTrigger = document.getElementById('billiards-spin-trigger');
  const spinDialog = document.getElementById('billiards-spin-dialog');
  const spinBall = document.getElementById('billiards-spin-ball');
  const drillSelect = document.getElementById('billiards-drill');
  const drillPanel = document.getElementById('billiards-drill-panel');
  const drillGoal = document.getElementById('billiards-drill-goal');
  const practiceToggle = document.getElementById('billiards-practice');
  const setupPanel = document.getElementById('billiards-setup');
  const matchSetup = document.getElementById('billiards-match-setup');
  const playTab = document.getElementById('billiards-play-tab');
  const practiceTab = document.getElementById('billiards-practice-tab');
  const progress = document.getElementById('billiards-progress');
  const drillOptions=[...drillSelect.options].filter(option=>option.value!=='free');
  const drillProgressKey='esco-billiards-drill-progress:'+setupPanel.dataset.practiceProfile;
  const pickDrill = document.getElementById('billiards-pick-drill');
  const modeSelect = document.getElementById('billiards-mode');
  const opponentSelect = document.getElementById('billiards-opponent');
  const tableSelect = document.getElementById('billiards-table');
  const callPanel = document.getElementById('billiards-call-panel');
  const pocketButtons = [...callPanel.querySelectorAll('[data-pocket]')];
  const gameMenu = document.getElementById('billiards-game-menu');
  const sensitivityButtons = [...document.querySelectorAll('.billiards-sensitivity-options [data-sensitivity]')];
  const resultOverlay = document.getElementById('billiards-overlay');
  const resultText = document.getElementById('billiards-result-text');
  const playAgain = document.getElementById('billiards-play-again');
  const resetButton = document.getElementById('billiards-reset');
  const fullscreenButton = document.getElementById('billiards-fullscreen');
  const status = document.getElementById('billiards-status');
  const turnLabel = document.getElementById('billiards-turn-label');
  const W = 1600, H = 900;
  // Scale the approved 1440 x 810 drawing into the logical canvas.
  const scale=W/1440;
  const bounds = {left:168*scale,right:1272*scale,top:192*scale,bottom:744*scale};
  const inch=(bounds.right-bounds.left)/100, R=2.25*inch/2*1.15;
  const cornerMouth=4.55*inch, sideMouth=5.06*inch;
  const cornerCut=cornerMouth/Math.SQRT2, sideCut=sideMouth/2;
  const pockets=[bounds.top,bounds.bottom].flatMap((y,index)=>{
    const outward=index===0?-1:1;
    return [
      makePocket({x:bounds.left,y:y-outward*cornerCut},{x:bounds.left+cornerCut,y},-Math.SQRT1_2,outward*Math.SQRT1_2,34,.80),
      makePocket({x:W/2-sideCut,y},{x:W/2+sideCut,y},0,outward,28,.76),
      makePocket({x:bounds.right-cornerCut,y},{x:bounds.right,y:y-outward*cornerCut},Math.SQRT1_2,outward*Math.SQRT1_2,34,.80)
    ];
  });
  const jaws=pockets.flatMap(pocket=>pocket.jaws);
  const straightRails=[
    ...[bounds.top,bounds.bottom].flatMap((at,index)=>[
      {horizontal:true,at,from:bounds.left+cornerCut,to:W/2-sideCut,inward:index===0?1:-1},
      {horizontal:true,at,from:W/2+sideCut,to:bounds.right-cornerCut,inward:index===0?1:-1}
    ]),
    ...[bounds.left,bounds.right].map((at,index)=>(
      {horizontal:false,at,from:bounds.top+cornerCut,to:bounds.bottom-cornerCut,inward:index===0?1:-1}
    ))
  ].map(rail=>{
    const a=rail.horizontal?{x:rail.from,y:rail.at}:{x:rail.at,y:rail.from};
    const b=rail.horizontal?{x:rail.to,y:rail.at}:{x:rail.at,y:rail.to};
    const jawA=findJaw(a),jawB=findJaw(b);
    return {...cushionSegment(jawA.start,jawB.start,rail.horizontal?0:rail.inward,rail.horizontal?rail.inward:0),jawA,jawB};
  });
  const rails=[...straightRails];
  for(const pocket of pockets)for(const jaw of pocket.jaws){
    let from=jaw.start;
    for(let i=1;i<=12;i++){
      const to=jawPoint(jaw,i/12);
      const dx=to.x-from.x,dy=to.y-from.y,len=Math.hypot(dx,dy);
      const sign=(pocket.x-from.x)*-dy+(pocket.y-from.y)*dx>0?1:-1;
      rails.push(cushionSegment(from,to,-dy/len*sign,dx/len*sign,true));
      from=to;
    }
  }
  function findJaw(entry){
    return jaws.find(jaw=>Math.hypot(jaw.entry.x-entry.x,jaw.entry.y-entry.y)<.01);
  }
  const spinControl = {x:1372*scale,y:62*scale,r:30};
  const cueArtworkScale=.98*scale;
  const cueLength=372*cueArtworkScale*1.3;
  let tableArtwork=null, cueArtwork=null;
  const tubeX=1524, tubeBottom=824, trayRadius=11.5*1.15, traySpacing=2*trayRadius+2;
  const tubeSpeed=.198;
  const trayHeadway=(traySpacing+2)/tubeSpeed;
  const tableRight=1332*scale;
  const tubeCurve=[
    {x:tableRight-44,y:354},
    ...Array.from({length:13},(_,index)=>{
      const angle=(index/12-1)*Math.PI/2;
      return {x:tubeX-35+35*Math.cos(angle),y:389+35*Math.sin(angle)};
    })
  ];
  const initialBand={x:0,y:1,z:0};
  const initialNumberFace={x:0,y:0,z:1};
  const headX=bounds.left+(bounds.right-bounds.left)/4;
  const footX=W-headX;
  const centerY=(bounds.top+bounds.bottom)/2;
  const powerTrack = {left:14,right:106,top:232,bottom:747,travel:430,minPull:16,restTip:255};
  let jawImpacts=[], pocketTray = [], spin = {x:0,y:0};
  let balls = [], current = 0, groups = [null,null], captured = [[],[]], aim = {x:980,y:500}, placingCue = false;
  let calledPocket=null, cpuDeadline=null, cpuPlan=null;
  let drillPocket=null, drillZone=null;
  const practiceStages=5;
  function storedDrillCount(){
    try{
      const value=Number(localStorage.getItem(drillProgressKey));
      if(Number.isInteger(value)&&value>=0&&value<=drillOptions.length)return value;
    }catch(_){}
    return 0;
  }
  let completedDrills=storedDrillCount();
  let practice=false, practiceBall=null, grabOffset=null, stage=0, practiceSetup=false, inLobby=true;
  let ballInHand=false, placementPreview=null, previousPointerAngle=0;
  const sensitivityLevels=new Map([['fast',2.16],['normal',1.134],['slow',.513]]);
  const sensitivityKey='esco-billiards-aim-sensitivity';
  let sensitivity='normal';
  try{
    const saved=localStorage.getItem(sensitivityKey);
    if(sensitivityLevels.has(saved))sensitivity=saved;
  }catch(_){}
  function updateSensitivity(){
    for(const button of sensitivityButtons){
      const selected=button.dataset.sensitivity===sensitivity;
      button.setAttribute('aria-pressed',String(selected));

    }
  }
  for(const button of sensitivityButtons)button.addEventListener('click',()=>{
    sensitivity=button.dataset.sensitivity;
    try{localStorage.setItem(sensitivityKey,sensitivity);}catch(_){}
    updateSensitivity();

  });
  updateSensitivity();
  let dragMode = '', pullDistance = 0, pullOrigin = 0, activePointer = null;
  let moving = false, isBreak = true, ended = false, shot = null, lastTime = 0, accumulator = 0;

  function text(key, fallback) { return T[key] || fallback; }
  function makePocket(a,b,ox,oy,depth,taper){
    const span=Math.hypot(b.x-a.x,b.y-a.y);
    const tx=(b.x-a.x)/span,ty=(b.y-a.y)/span;
    const x=(a.x+b.x)/2,y=(a.y+b.y)/2;
    const halfThroat=span*taper/2;
    const bowlDepth=depth-6,bowlRadius=halfThroat+4;
    const dropX=x+ox*bowlDepth,dropY=y+oy*bowlDepth;
    const dropRadius=bowlRadius-R*.30;
    const openingAngle=ox===0?0:.12;
    const rimX=Math.cos(openingAngle)*bowlRadius;
    const rimY=bowlDepth+Math.sin(openingAngle)*bowlRadius;
    const jaws=[a,b].map((entry,index)=>{
      const side=index===0?-1:1;
      const horizontal=ox===0||Math.abs(entry.y-bounds.top)<.01||Math.abs(entry.y-bounds.bottom)<.01;
      const away=horizontal?{x:ox===0?side:-Math.sign(ox),y:0}:{x:0,y:-Math.sign(oy)};
      const start={x:entry.x+away.x*7,y:entry.y+away.y*7};
      const bend={x:entry.x+away.x*2,y:entry.y+away.y*2};
      const rim={x:x+tx*side*rimX+ox*rimY,y:y+ty*side*rimX+oy*rimY};
      // Keep the diagonal nearly straight, softening only the transition off the rail.
      const join={x:bend.x+(rim.x-bend.x)*.58,y:bend.y+(rim.y-bend.y)*.58};
      return {entry,start,bend,join,rim};
    });
    return {a,b,x,y,ox,oy,tx,ty,bowlDepth,bowlRadius,dropX,dropY,dropRadius,openingAngle,jaws};
  }
  function jawPoint({start,bend,join,rim},t){
    const u=1-t;
    return {
      x:u**3*start.x+3*u*u*t*bend.x+3*u*t*t*join.x+t**3*rim.x,
      y:u**3*start.y+3*u*u*t*bend.y+3*u*t*t*join.y+t**3*rim.y
    };
  }
  function traceJaw(jaw,reverse=false){
    const first=reverse?jaw.join:jaw.bend,second=reverse?jaw.bend:jaw.join,finish=reverse?jaw.start:jaw.rim;
    ctx.bezierCurveTo(first.x,first.y,second.x,second.y,finish.x,finish.y);
  }
  function cushionSegment(a,b,nx,ny,jaw=false){
    const len=Math.hypot(b.x-a.x,b.y-a.y);
    return {a,b,nx,ny,len,tx:(b.x-a.x)/len,ty:(b.y-a.y)/len,jaw};
  }
  function loadArtwork(src,width,height,onReady){
    if(!src)return;
    const image=new Image();
    image.onload=()=>{
      const layer=document.createElement('canvas');
      layer.width=width;layer.height=height;
      layer.getContext('2d').drawImage(image,0,0,width,height);
      onReady(layer);
      draw();
    };
    image.src=src;
  }
  function makeBall(number, x, y) {
    return {number,x,y,vx:0,vy:0,onTable:true,band:initialBand,numberFace:initialNumberFace};
  }
  const nineBall=()=>!practice&&modeSelect.value==='nine';
  const cpuTurn=()=>!practice&&opponentSelect.value==='cpu'&&current===1&&!ended;
  const playerName=player=>onlineRoom?.names?.[player]??(player===0?text('billiards_player_one','Player 1'):
    opponentSelect.value==='cpu'?text('billiards_cpu','Computer'):text('billiards_player_two','Player 2'));
  const mustCall=()=>!practice&&!isBreak&&!ended&&requiredGroup(current)==='eight';

  function rack() {
    balls = [makeBall(0,headX-1,centerY)];
    practice=false;
    const nine=nineBall();
    const order=nine?[1,2,3,4,9,5,6,7,8]:[1,9,2,10,8,3,11,4,12,5,13,6,14,15,7];
    const rows=nine?[1,2,3,2,1]:[1,2,3,4,5];
    let n = 0;
    for (let row=0;row<rows.length;row++) for (let col=0;col<rows[row];col++) {
      const spacing=2*R+.35;
      const x=footX+(row-(nine?2:0))*spacing*Math.sqrt(3)/2, y=centerY+(col-(rows[row]-1)/2)*spacing;
      balls.push(makeBall(order[n++],x,y));
    }
    resetTableState();
    aim={x:balls[1].x,y:balls[1].y};
    status.textContent='';
    refreshHud();draw();
  }
  function resetTableState(){
    current=0; groups=[null,null]; captured=[[],[]];placingCue=false; moving=false; isBreak=!practice; ended=false; shot=null;dragMode='';pullDistance=0;activePointer=null;aim={x:footX,y:centerY};
    pocketTray=[];jawImpacts=[];turnStarted=null;
    calledPocket=null;cpuDeadline=null;cpuPlan=null;
    ballInHand=false;placementPreview=null;
    setSpin(0,0);
    power.value=power.defaultValue;
    resultOverlay.hidden=true;pickDrill.hidden=true;
    playAgain.textContent=text('billiards_new_game','New game');
    practiceBall=null;grabOffset=null;drillPocket=null;drillZone=null;
  }
  function resetPractice(retry){
    practice=true;
    resetTableState();
    const drill=drillSelect.value;
    if(drill!=='free'){
      const {cue,target}=practiceLayout(drill);
      setupPracticeBalls(retry?.[0]||cue,retry?.[1]||target,stage+1);
      return;
    }
    const padding=3*R;
    const randomPoint=()=>({
      x:bounds.left+padding+Math.random()*(bounds.right-bounds.left-2*padding),
      y:bounds.top+padding+Math.random()*(bounds.bottom-bounds.top-2*padding)
    });
    const cue=randomPoint();
    let target;
    do{target=randomPoint();}while(Math.hypot(target.x-cue.x,target.y-cue.y)<5*R);
    setupPracticeBalls(cue,target);
  }
  function practiceLayout(drill){
    const flip=[false,true,false,true,false][stage];
    const y=offset=>centerY+(flip?-offset:offset);
    const pocket=pockets[flip?5:2];
    const corner={x:pocket.dropX,y:pocket.dropY};
    const west=bounds.left+R, east=bounds.right-R;
    const innerWidth=east-west;


    if(drill==='speed'){
      const target={x:west+innerWidth*.44,y:y(0)};
      drillZone={x:target.x+230+stage*12,y:target.y,r:58-stage*4};
      const contact={x:target.x-2*R,y:target.y};
      const angle=(flip?-1:1)*Math.PI*70/180;
      const distance=200+stage*12;
      return {target,cue:{x:contact.x-distance*Math.cos(angle),y:contact.y+distance*Math.sin(angle)}};
    }
    if(drill==='bank'){
      drillPocket=pockets[flip?4:1];
      const target={x:W/2+innerWidth*(.14+stage*.009),y:y(-65+stage*12)};
      const railY=flip?bounds.top+R:bounds.bottom-R;
      const virtualPocket={x:drillPocket.dropX,y:railY+(railY-drillPocket.dropY)/.91};
      return {target,cue:{x:target.x-(virtualPocket.x-target.x)*.12,y:target.y-(virtualPocket.y-target.y)*.12}};
    }
    if(drill==='kick'){
      const target={x:west+innerWidth*.58,y:y(100)};
      const bounce={x:west,y:y(45-stage*12)};
      const distance=innerWidth*.22;
      const cue={x:west+distance,y:bounce.y-(target.y-bounce.y)*distance*.91/(target.x-west)};
      return {target,cue};
    }

    drillPocket=pocket;
    const depth=(drill==='long'?305:148)+stage*15;
    const target={x:corner.x-pocket.ox*depth,y:corner.y-pocket.oy*depth};
    const {ox:ux,oy:uy}=pocket;
    const contact={x:target.x-ux*2*R,y:target.y-uy*2*R};
    const angle=(flip?1:-1)*(drill==='cut'?Math.PI/6:drill==='thin'?Math.PI/3:0);
    const vx=ux*Math.cos(angle)-uy*Math.sin(angle),vy=ux*Math.sin(angle)+uy*Math.cos(angle);
    const distance=(drill==='long'?208:142)+stage*10;
    const cue={x:contact.x-distance*vx,y:contact.y-distance*vy};
    const zoneOffset={stop:0,follow:134,draw:-150}[drill];
    if(zoneOffset!==undefined)drillZone={x:contact.x+zoneOffset*ux,y:contact.y+zoneOffset*uy,r:54-stage*3};
    return {cue,target};
  }
  function setupPracticeBalls(cue,target,number=1+Math.floor(Math.random()*15)){
    balls=[makeBall(0,cue.x,cue.y),makeBall(number,target.x,target.y)];
    aim=target;
    refreshPractice();
  }
  function refreshPractice(){
    status.textContent='';
    refreshHud();draw();
  }
  function isStripe(ball) { return ball.number >= 9; }
  function activeGroup(player) { return groups[player]; }
  function remaining(group) { return balls.filter(b=>b.onTable && b.number>0 && b.number!==8 && (group==='stripe'?isStripe(b):!isStripe(b))).length; }
  function requiredGroup(player) {
    if(nineBall()){
      const lowest=balls.reduce((min,ball)=>ball.onTable&&ball.number>0?Math.min(min,ball.number):min,Infinity);
      return Number.isFinite(lowest)?lowest:null;
    }
    const group=activeGroup(player);
    if(!group) return null;
    return remaining(group)===0?'eight':group;
  }
  function refreshHud() {
    const required=requiredGroup(current);
    const nineLabel=text('billiards_lowest','First ball')+' · '+(required??'—');
    updatePocketPicker();
    document.querySelectorAll('.billiards-player').forEach((el,index)=>{
      el.classList.toggle('active',index===current && !ended);
      const group=groups[index];
      el.querySelector('.billiards-player-label').textContent=playerName(index);
      el.querySelector('.billiards-player-group').textContent=nineBall()?nineLabel:group===null?text('billiards_open_table','Open table'):text(group==='solid'?'billiards_solids':'billiards_stripes',group==='solid'?'Solids 1–7':'Stripes 9–15')+(remaining(group)===0?' · 8':'' );
      el.querySelector('.billiards-player-balls').textContent=group===null?'':`${remaining(group)} / 7`;
    });
    const drill=drillSelect.value;
    progress.hidden=!practice||drill==='free';
    progress.textContent=progress.hidden?'':drillSelect.selectedOptions[0].textContent+' · '+
      text('billiards_stage','Stage')+' '+(stage+1)+'/'+practiceStages;
    resetButton.textContent=practice?text('billiards_replay','Restart'):text('billiards_new_game','New game');
    practiceToggle.textContent=practice?text('billiards_pick_drill','Choose another drill'):text('billiards_change_mode','Change mode');
    turnLabel.textContent=practice?text('billiards_practice','Practice'):ended?'':`${text('billiards_turn','Turn')}: ${playerName(current)}`;
    spinTrigger.disabled=moving||ended||cpuTurn()||onlineLocked();
    canvas.style.cursor=placingCue?'copy':'crosshair';
  }
  function colorFor(number) {
    return ({1:'#f2cf30',2:'#1768bd',3:'#d9262e',4:'#6f3a9d',5:'#ed7d22',6:'#24934f',7:'#7e2028',8:'#151515',9:'#f2cf30',10:'#1768bd',11:'#d9262e',12:'#6f3a9d',13:'#ed7d22',14:'#24934f',15:'#7e2028'})[number]||'#fafafa';
  }
  function drawBall(b) {
    if(b.onTable)paintBall(b.x,b.y,R,b.number,b.band,b.numberFace,b.number===0);
  }
  function paintBall(x,y,r,number,band=initialBand,numberFace=initialNumberFace,showDot=false){
    ctx.save();
    ctx.save();
    ctx.translate(x+r*.12,y+r*.43);
    ctx.scale(1,.65);
    const shadow=ctx.createRadialGradient(0,0,r*.26,0,0,r*1.24);
    shadow.addColorStop(0,'#000d');shadow.addColorStop(.6,'#000a');shadow.addColorStop(1,'#0000');
    ctx.fillStyle=shadow;ctx.fillRect(-r*1.3,-r*1.3,r*2.6,r*2.6);
    ctx.restore();
    ctx.beginPath();ctx.arc(x,y,r,0,Math.PI*2);
    ctx.fillStyle=number>0?colorFor(number):'#f4f0e4';ctx.fill();
    ctx.clip();
    if(number>=9){
      ctx.fillStyle='#f4f0e4';
      const halfBand=.64;
      if(band===initialBand){
        ctx.fillRect(x-r,y-r,2*r,r*(1-halfBand));
        ctx.fillRect(x-r,y+r*halfBand,2*r,r*(1-halfBand));
      }else paintRollingCaps(x,y,r,band,halfBand);
    }
    if(showDot && numberFace.z>0){
      ctx.beginPath();ctx.ellipse(x+r*numberFace.x,y+r*numberFace.y,r*.17,r*.17*numberFace.z,Math.atan2(numberFace.y,numberFace.x)+Math.PI/2,0,2*Math.PI);
      ctx.fillStyle="#a52a2a";ctx.fill();
    }
    if(number>0)drawNumberFace(x,y,r,number,band,numberFace);
    const shading=ctx.createRadialGradient(x-r*.38,y-r*.48,0,x,y,r*1.14);
    shading.addColorStop(0,'#fffd');shading.addColorStop(.34,'#fff1');shading.addColorStop(.62,'#0000');shading.addColorStop(1,'#000a');
    ctx.fillStyle=shading;ctx.fillRect(x-r,y-r,r*2,r*2);
    ctx.restore();
  }
  function drawNumberFace(x,y,r,number,down,normal){
    const depth=Math.abs(normal.z);
    if(depth<.08)return;
    const side=Math.sign(normal.z);
    const rightX=(down.y*normal.z-down.z*normal.y)*side;
    const rightY=(down.z*normal.x-down.x*normal.z)*side;
    ctx.save();
    ctx.globalAlpha*=Math.min(1,(depth-.08)/.12);
    ctx.transform(rightX,rightY,down.x,down.y,x+normal.x*side*r*.93,y+normal.y*side*r*.93);
    ctx.beginPath();ctx.arc(0,0,r*.45,0,Math.PI*2);
    ctx.fillStyle='#fff8e3';ctx.fill();
    ctx.font=`800 ${r*.64}px Arial, sans-serif`;
    ctx.fillStyle='#20231f';ctx.textAlign='center';ctx.textBaseline='middle';
    ctx.fillText(String(number),0,r*.015,r*.81);
    ctx.restore();
  }
  // Project only the pale caps over the colored sphere, keeping the band edge clean.
  function paintRollingCaps(x,y,r,band,halfBand){
    const samples=40, step=2/samples;
    ctx.beginPath();
    for(let row=0;row<samples;row++){
      const sy=-1+(row+.5)*step;
      let start=-1;
      for(let col=0;col<=samples;col++){
        const sx=-1+(col+.5)*step, depth=1-sx*sx-sy*sy;
        const pale=col<samples&&Math.abs(sx*band.x+sy*band.y+Math.sqrt(Math.max(0,depth))*band.z)>=halfBand;
        if(pale&&start<0)start=col;
        else if(!pale&&start>=0){
          ctx.rect(x+(-1+start*step)*r,y+(-1+row*step)*r,(col-start)*step*r,step*r);
          start=-1;
        }
      }
    }
    ctx.fill();
  }
  function rotateBall(ball,dx,dy,radius=R){
    const travel=Math.hypot(dx,dy);
    if(!travel)return;
    const ax=-dy/travel,ay=dx/travel, angle=travel/radius;
    const cos=Math.cos(angle),sin=Math.sin(angle);
    function rotate({x,y,z}){
      const axial=(ax*x+ay*y)*(1-cos);
      return {x:x*cos+ay*z*sin+ax*axial,y:y*cos-ax*z*sin+ay*axial,z:z*cos+(ax*y-ay*x)*sin};
    }
    ball.band=rotate(ball.band);
    ball.numberFace=rotate(ball.numberFace);
  }
  function firstBallOnRay(origin,ux,uy,ignoredBall=origin){
    let best=null,bestDistance=Infinity;
    for(const b of balls){if(!b.onTable||b.number===0||b===ignoredBall)continue;
      const contact=rayCircleEntry(origin,ux,uy,b.x,b.y,2*R);
      if(contact<bestDistance){best=b;bestDistance=contact;}
    }
    return {best,bestDistance};
  }
  function legalFirstBall(number,required){
    if(typeof required==='number')return number===required;
    if(required==='eight')return number===8;
    if(required==='solid')return number>=1&&number<=7;
    if(required==='stripe')return number>=9&&number<=15;
    return number>0&&number!==8;
  }
  function rayCircleEntry(origin,ux,uy,x,y,radius){
    const dx=x-origin.x,dy=y-origin.y;
    const along=dx*ux+dy*uy,across=dx*uy-dy*ux;
    if(along<0||Math.abs(across)>=radius)return Infinity;
    return Math.max(0,along-Math.sqrt(radius*radius-across*across));
  }
  function rayBoundary(origin,ux,uy,maxDistance=Infinity){
    let hit={distance:maxDistance};
    for(const pocket of pockets){
      const distance=rayCircleEntry(origin,ux,uy,pocket.dropX,pocket.dropY,pocket.dropRadius);
      if(distance<hit.distance)hit={distance,pocket};
    }
    for(const rail of rails){
      const toward=ux*rail.nx+uy*rail.ny;
      const dx=origin.x-rail.a.x,dy=origin.y-rail.a.y;
      const separation=dx*rail.nx+dy*rail.ny;
      if(toward<0&&separation>=-R*.25){
        const distance=Math.max(0,(R-separation)/toward);
        const at=(dx+ux*distance)*rail.tx+(dy+uy*distance)*rail.ty;
        if(distance<hit.distance&&at>=0&&at<=rail.len){
          hit={distance,nx:rail.nx,ny:rail.ny,jaw:rail.jaw};
        }
      }
      for(const {x,y} of [rail.a,rail.b]){
        const distance=rayCircleEntry(origin,ux,uy,x,y,R);
        const sharedJaw=rail.jaw&&hit.nx!==undefined&&!hit.jaw&&Math.abs(distance-hit.distance)<.00001;
        if(distance>=hit.distance&&!sharedJaw)continue;
        const dx=origin.x+ux*distance-x,dy=origin.y+uy*distance-y;
        const len=Math.hypot(dx,dy);
        if(len>.001&&dx*ux+dy*uy<-.001)hit={distance,nx:dx/len,ny:dy/len,jaw:rail.jaw};
      }
    }
    return hit;
  }
  function drawGuideSegment(x,y,endX,endY,dashed=false,ink='#ffffffed'){
    ctx.setLineDash(dashed?[9,7]:[]);
    ctx.strokeStyle=ink;
    ctx.lineWidth=dashed?2.5:3;
    ctx.beginPath();ctx.moveTo(x,y);ctx.lineTo(endX,endY);ctx.stroke();
  }
  function cueSpinVelocity(nx,ny,impact,spinX,spinY){
    const follow=-spinY*impact*.3,side=spinX*impact*.14;
    return {x:nx*follow-ny*side,y:ny*follow+nx*side};
  }
  function drawAim() {
    if(moving||ended||placingCue)return;
    const cue=balls[0];if(!cue?.onTable)return;
    const dx=aim.x-cue.x,dy=aim.y-cue.y,len=Math.hypot(dx,dy);
    const ux=len>=8?dx/len:1,uy=len>=8?dy/len:0;
    const {best,bestDistance}=firstBallOnRay(cue,ux,uy);
    const boundary=rayBoundary(cue,ux,uy);
    const wallDistance=Math.min(boundary.distance,Math.hypot(W,H));
    const hitsBall=best&&bestDistance<wallDistance;
    const illegal=hitsBall&&!practice&&(nineBall()||!isBreak)&&!legalFirstBall(best.number,requiredGroup(current));
    const distance=Math.min(bestDistance,wallDistance);
    const endX=cue.x+ux*distance,endY=cue.y+uy*distance;
    ctx.save();
    const markerRadius=R*.8;
    const reach=(W*.86)*cueStats().aim;
    const guideEnd=Math.min(reach,hitsBall?distance-markerRadius:distance);
    if(guideEnd>R)drawGuideSegment(cue.x+ux*R,cue.y+uy*R,cue.x+ux*guideEnd,cue.y+uy*guideEnd);
    if(distance>reach){ctx.restore();return;}
    if(hitsBall){
      ctx.beginPath();ctx.arc(endX,endY,markerRadius,0,Math.PI*2);
      ctx.strokeStyle=illegal?'#ff4545':'#fff';ctx.lineWidth=2.5;ctx.stroke();
      if(illegal){ctx.restore();return;}
      const dx=best.x-endX,dy=best.y-endY,normalLength=Math.hypot(dx,dy)||1;
      const nx=dx/normalLength,ny=dy/normalLength;
      const available=rayBoundary(best,nx,ny).distance;
      const nextContact=firstBallOnRay(best,nx,ny).bestDistance;
      const run=Math.min(available,nextContact,reach*.42);
      if(isBreak||nextContact<Math.min(available,6*R)){
        // Show the first ball's initial direction above the cluster.
        const trace=Math.min(available,Math.max(6*R,Math.min(run,12*R)));
        if(trace>R*.3)drawGuideSegment(best.x+nx*R*.3,best.y+ny*R*.3,best.x+nx*trace,best.y+ny*trace,true,'#fff4b6');
      }else if(run>R)drawGuideSegment(best.x+nx*R,best.y+ny*R,best.x+nx*run,best.y+ny*run,true);
      {
        const transfer=ux*nx+uy*ny;
        const appliedSpin=effectiveSpin();
        const spinVelocity=cueSpinVelocity(nx,ny,transfer,appliedSpin.x,appliedSpin.y);
        const vx=ux-transfer*nx+spinVelocity.x,vy=uy-transfer*ny+spinVelocity.y;
        const speed=Math.hypot(vx,vy);
        if(speed>.01){
          const origin={x:endX,y:endY};
          const cueRun=Math.min(rayBoundary(origin,vx/speed,vy/speed).distance,
            firstBallOnRay(origin,vx/speed,vy/speed,best).bestDistance,260*speed);
          if(cueRun>1)drawGuideSegment(endX,endY,endX+vx/speed*cueRun,endY+vy/speed*cueRun);
        }
      }
    }else if(boundary.nx!==undefined){
      const dot=ux*boundary.nx+uy*boundary.ny;
      const vx=ux-2*dot*boundary.nx,vy=uy-2*dot*boundary.ny;
      const bounce={x:endX+vx*.01,y:endY+vy*.01};
      const run=Math.min(rayBoundary(bounce,vx,vy).distance,firstBallOnRay(bounce,vx,vy).bestDistance,Math.hypot(W,H));
      drawGuideSegment(endX,endY,bounce.x+vx*run,bounce.y+vy*run,true);
    }
    ctx.restore();
  }

  function hudPocketedBalls(player){
    const pending=shot?.pocketed??[];
    const group=groups[player];
    if(!nineBall()&&group){
      return [...captured[0],...captured[1],...pending].filter(number=>legalFirstBall(number,group));
    }
    const playerBalls=player===current?[...captured[player],...pending]:captured[player];
    return nineBall()?playerBalls:playerBalls.filter(number=>number!==8);
  }
  const onlineTurnSeconds=30;
  const clockSwitch=document.getElementById('billiards-clock-switch');
  const clockSetting=document.getElementById('billiards-clock-setting');
  const clockNote=document.getElementById('billiards-clock-note');
  const clockDuration=document.getElementById('billiards-clock-duration');
  function refreshClockLabel(){
    const seconds=cueStats().seconds;
    clockDuration.textContent=localClock?seconds+onlineText(' giây','秒'):onlineText('Tắt','オフ');
  }
  const onlineClock=document.getElementById('billiards-online-clock');
  let localClock=true;
  try{localClock=localStorage.getItem('esco-pool-clock')!=='off';}catch(_){}
  clockSwitch.checked=localClock;
  clockSwitch.addEventListener('change',()=>{
    localClock=clockSwitch.checked;refreshClockLabel();
    turnStarted=null;
    try{localStorage.setItem('esco-pool-clock',localClock?'on':'off');}catch(_){}
    draw();
  });
  let turnStarted=null,clockPlayer=null;
  function turnProgress(now){
    if(onlineRoom)return !onlineRoom.timerEnabled||moving||ended||!onlineRoom.names[1]?0:Math.max(0,Math.min(1,(onlineDeadline-now)/(onlineTurnSeconds*1000)));
    if(!localClock||practice||inLobby||moving||ended){
      turnStarted=null;
      return 0;
    }
    if(turnStarted===null||clockPlayer!==current){
      turnStarted=now;clockPlayer=current;
    }
    return Math.max(0,1-(now-turnStarted)/(cueStats().seconds*1000));
  }
  function drawAvatar(x,y,player,progress){
    ctx.save();
    const tint=player===0?'#b5d9a5':'#e6c38f';
    roundRect(ctx,x,y,54,54,6);ctx.fillStyle='#142624';ctx.fill();
    const ownAvatar=onlineRoom?player===onlineRoom.slot:player===0;
    if(ownAvatar&&playerAvatar?.naturalWidth){
      ctx.save();roundRect(ctx,x,y,54,54,6);ctx.clip();
      const size=Math.min(playerAvatar.naturalWidth,playerAvatar.naturalHeight);
      ctx.drawImage(playerAvatar,(playerAvatar.naturalWidth-size)/2,(playerAvatar.naturalHeight-size)/2,size,size,x,y,54,54);
      ctx.restore();
    }else{
    ctx.fillStyle=tint;
    ctx.beginPath();
    if(player===1&&opponentSelect.value==='cpu'){
      roundRect(ctx,x+13,y+17,28,22,5);ctx.fill();
      ctx.fillStyle='#142624';ctx.fillRect(x+19,y+24,4,4);ctx.fillRect(x+31,y+24,4,4);
    }else{
      ctx.arc(x+27,y+20,8,0,Math.PI*2);ctx.fill();
      ctx.beginPath();ctx.ellipse(x+27,y+40,15,10,0,Math.PI,2*Math.PI);ctx.fill();
    }
    }
    roundRect(ctx,x,y,54,54,6);ctx.strokeStyle='#435c50';ctx.lineWidth=2;ctx.stroke();
    if(progress>0){
      ctx.beginPath();ctx.moveTo(x+27,y);
      const ends=[[x+54,y],[x+54,y+54],[x,y+54],[x,y],[x+27,y]];
      let remaining=216*progress,px=x+27,py=y;
      for(const [ex,ey] of ends){
        const length=Math.hypot(ex-px,ey-py),fraction=Math.min(1,remaining/length);
        ctx.lineTo(px+(ex-px)*fraction,py+(ey-py)*fraction);
        remaining-=length;px=ex;py=ey;
        if(remaining<=0)break;
      }
      ctx.strokeStyle='#65e58a';ctx.lineWidth=3;ctx.lineCap='round';ctx.lineJoin='round';ctx.stroke();
    }
    ctx.restore();
  }
  function drawHud(){
    const progress=turnProgress(lastTime??0);
    ctx.save();
    if(!practice)for(let player=0;player<2;player++){
      const left=player===0, x=left?168:922, active=current===player&&!ended;
      ctx.fillStyle=active?'#1e3533':'#203031';
      ctx.strokeStyle=active?'#91bc9f':'#4a5f5d';
      ctx.lineWidth=1.5;
      roundRect(ctx,x,29,510,92,17);ctx.fill();ctx.stroke();
      const avatar=left?x+16:x+442;
      drawAvatar(avatar,44,player,active?progress:0);
      const labelX=left?x+88:x+422;
      ctx.textAlign=left?'left':'right';ctx.fillStyle='#f4f5e9';
      ctx.font='bold 22px system-ui';
      ctx.fillText(playerName(player),labelX,57,310);
      const group=groups[player];
      const groupLabel=nineBall()?text('billiards_lowest','First ball')+' · '+(requiredGroup(current)??'—'):group===null?text('billiards_open_table','Open table'):text(group==='solid'?'billiards_solids':'billiards_stripes',group==='solid'?'Solids 1–7':'Stripes 9–15');
      ctx.fillStyle=left?'#b3d4c1':'#e0cba6';ctx.font='16px system-ui';
      ctx.fillText(groupLabel,labelX,82,300);
      const pocketed=hudPocketedBalls(player);
      const slotRadius=10.4*1.4, ballRadius=9.6*1.4;
      const pitch=2*slotRadius+2*ballRadius/4;
      for(let i=0;i<7;i++){
        const offset=(6-i)*pitch;
        const slotX=left?x+490-offset:x+20+offset;
        const bevel=ctx.createLinearGradient(slotX,104-slotRadius,slotX,104+slotRadius);
        bevel.addColorStop(0,'#172322');bevel.addColorStop(.55,'#405750');bevel.addColorStop(1,'#88a294');
        ctx.beginPath();ctx.arc(slotX,104,slotRadius,0,2*Math.PI);
        ctx.fillStyle=bevel;ctx.fill();
        const recess=ctx.createRadialGradient(slotX,108,1,slotX,104,slotRadius-2);
        recess.addColorStop(0,'#101d1c');recess.addColorStop(.7,'#07100f');recess.addColorStop(1,'#030806');
        ctx.beginPath();ctx.arc(slotX,104,slotRadius-2,0,2*Math.PI);
        ctx.fillStyle=recess;ctx.fill();
        if(pocketed[i]!==undefined)paintBall(slotX,104,ballRadius,pocketed[i]);
      }
    }
    ctx.textAlign='center';ctx.textBaseline='middle';ctx.fillStyle='#e0c68c';
    ctx.font='bold 25px system-ui';ctx.fillText('ESCO',800,61);
    ctx.fillStyle='#acc1b8';ctx.font='14px system-ui';ctx.fillText(practice?text('billiards_practice','Practice'):'POOL CLUB',800,89);
    ctx.restore();
  }
  function drawOrnament(){
    ctx.save();
    const wood=ctx.createLinearGradient(0,147,0,893);
    wood.addColorStop(0,'#925d40');wood.addColorStop(.25,'#744831');
    wood.addColorStop(.8,'#563122');wood.addColorStop(1,'#9a6442');
    ctx.fillStyle=wood;ctx.strokeStyle='#c4996a';ctx.lineWidth=3;
    roundRect(ctx,120,147,1360,745,42);ctx.fill();ctx.stroke();
    ctx.strokeStyle='#402b23';ctx.lineWidth=2;
    roundRect(ctx,132,159,1336,722,33);ctx.stroke();
    ctx.fillStyle='#ddad75';
    for(let i=1;i<8;i++){
      if(i===4)continue;
      const x=bounds.left+i*(bounds.right-bounds.left)/8;
      for(const y of [173,869]){ctx.beginPath();ctx.arc(x,y,2.6,0,Math.PI*2);ctx.fill();}
    }
    ctx.restore();
  }
  function drawSideGear(){
    ctx.save();
    if(!cpuTurn()){
      const housing=ctx.createLinearGradient(23,0,91,0);
      housing.addColorStop(0,'#182127');housing.addColorStop(.18,'#526369');
      housing.addColorStop(.54,'#29373d');housing.addColorStop(1,'#11191f');
      ctx.fillStyle=housing;ctx.strokeStyle='#718187';ctx.lineWidth=2;
      ctx.save();ctx.shadowColor='#0009';ctx.shadowBlur=9;ctx.shadowOffsetY=4;
      roundRect(ctx,23,powerTrack.top,68,powerTrack.bottom-powerTrack.top,16);ctx.fill();
      ctx.restore();ctx.stroke();
      const trackTop=powerTrack.top+13,trackBottom=728;
      ctx.save();roundRect(ctx,34,trackTop,46,trackBottom-trackTop,11);ctx.clip();
      ctx.fillStyle='#070c15';ctx.fillRect(34,trackTop,46,trackBottom-trackTop);
      const cueLength=trackBottom-powerTrack.restTip;
      for(let section=1;section<4;section++){
        const y=powerTrack.restTip+cueLength*section/4;
        ctx.fillStyle='#fff5';
        ctx.fillRect(37,y,10,1.5);ctx.fillRect(67,y,10,1.5);
      }
      const tip=powerTrack.restTip+pullDistance;
      const shaft=ctx.createLinearGradient(51,0,65,0);
      shaft.addColorStop(0,'#6f4729');shaft.addColorStop(.31,'#fff0c6');
      shaft.addColorStop(.58,'#d8a86b');shaft.addColorStop(1,'#734223');
      const grip=ctx.createLinearGradient(48,0,66,0);
      grip.addColorStop(0,'#301715');grip.addColorStop(.34,'#bb7950');grip.addColorStop(1,'#482019');
      ctx.save();ctx.shadowColor='#000b';ctx.shadowBlur=4;ctx.shadowOffsetX=3;
      ctx.fillStyle=shaft;roundRect(ctx,51,tip,14,cueLength,5);ctx.fill();
      ctx.fillStyle=grip;roundRect(ctx,48,tip+cueLength-200,18,200,5);ctx.fill();
      ctx.restore();
      ctx.fillStyle='#e5f3ff';roundRect(ctx,51,tip,14,8,3);ctx.fill();
      ctx.fillStyle="#f7e9bd";ctx.fillRect(38,powerTrack.restTip+powerTrack.minPull,38,2);
      ctx.restore();
      ctx.fillStyle='#e9eef7';ctx.font='bold 14px system-ui';ctx.textAlign='center';ctx.fillText('↕',57,742);
    }
    paintBall(spinControl.x,spinControl.y,spinControl.r,0);
    ctx.beginPath();ctx.arc(spinControl.x+spin.x*25,spinControl.y+spin.y*25,6,0,Math.PI*2);ctx.fillStyle='#d23736';ctx.fill();ctx.lineWidth=2;ctx.strokeStyle='#fff';ctx.stroke();

    pocketTray.forEach(entry=>{
      if(entry.number===0&&lastTime>=entry.finishedAt)return;
      const elapsed=lastTime-entry.started;
      if(elapsed<entry.drop.duration){
        const point=pocketDropPoint(entry.drop,elapsed);
        ctx.save();
        if(point.sink>0){
          const {dropX,dropY,bowlRadius}=entry.pocket;
          ctx.beginPath();ctx.arc(dropX,dropY,bowlRadius,0,Math.PI*2);ctx.clip();
        }
        ctx.globalAlpha=1-point.sink*.94;
        paintBall(point.x,point.y,R*(1-.83*point.sink),entry.number,entry.band,entry.numberFace);
        ctx.restore();
      }else if(elapsed>=entry.emergeAfter){
        const point=rollingBallOnTube(entry,(elapsed-entry.emergeAfter)*tubeSpeed);
        ctx.save();
        ctx.beginPath();
        ctx.rect(tableRight,0,W-tableRight,H);
        ctx.clip();
        paintBall(point.x,point.y,trayRadius,entry.number,point.band,point.numberFace,entry.number===0);
        ctx.restore();
      }
    });
    ctx.restore();
  }
  function drawReturnTube(){
    ctx.save();ctx.beginPath();ctx.moveTo(tubeCurve[0].x,tubeCurve[0].y);
    for(const point of tubeCurve.slice(1))ctx.lineTo(point.x,point.y);
    ctx.lineTo(tubeX,tubeBottom);
    ctx.lineJoin='round';ctx.lineCap='round';
    const metal=ctx.createLinearGradient(tubeX-21,0,tubeX+21,0);
    metal.addColorStop(0,'#424b4c');
    metal.addColorStop(.27,'#a8aca2');
    metal.addColorStop(.68,'#565e5b');
    metal.addColorStop(1,'#939991');
    for(const [width,color] of [[42,'#131a1c'],[39,metal],[34,'#373e3c'],[29,'#151e20']]){
      ctx.strokeStyle=color;ctx.lineWidth=width;ctx.stroke();
    }
    ctx.restore();
  }
  function rollingBallOnTube(entry,distance){
    const route=entry.route;
    const ball={...route[0],band:entry.band,numberFace:entry.numberFace};
    const settled=distance>=entry.routeLength;
    if(settled&&entry.settledPose)return entry.settledPose;
    for(let i=1;i<route.length&&distance>0;i++){
      const from=route[i-1],to=route[i],length=Math.hypot(to.x-from.x,to.y-from.y);
      if(!length)continue;
      const fraction=Math.min(distance/length,1);
      const dx=(to.x-from.x)*fraction,dy=(to.y-from.y)*fraction;
      ball.x=from.x+dx;ball.y=from.y+dy;
      rotateBall(ball,dx,dy,trayRadius);
      distance-=length;
    }
    if(settled)entry.settledPose=ball;
    return ball;
  }
  const cueOptions=new Map([
    ['classic',{colors:['#4a2317','#ae7548','#ffdcac'],power:1,aim:1,spin:1,seconds:30}],
    ['ebony',{colors:['#13171b','#485663','#d4dce3'],power:1.08,aim:.66,spin:.86,seconds:29}],
    ['jade',{colors:['#103a31','#247c5b','#bbffe0'],power:.91,aim:.85,spin:1.28,seconds:31}],
    ['ruby',{colors:['#541829','#a03a50','#ffd1ae'],power:1.04,aim:.74,spin:1.14,seconds:30}],
    ['azure',{colors:['#172752','#365c9f','#badfff'],power:.95,aim:1,spin:1.05,seconds:33}]
  ]);
  const cueChooser=document.getElementById('billiards-cue-chooser');
  const cueGallery=document.getElementById('billiards-cue-gallery');
  const cueTrigger=document.getElementById('billiards-cue-trigger');
  const playerAvatar=canvas.dataset.avatar?new Image():null;
  if(playerAvatar)playerAvatar.src=canvas.dataset.avatar;
  const playerCues=['classic','classic'];
  try{
    const savedCue=localStorage.getItem('esco-pool-cue');
    if(cueOptions.has(savedCue))playerCues[0]=savedCue;
  }catch(_){}
  const cueSlot=()=>onlineRoom?0:practice?0:current;
  const equippedCue=()=>cpuTurn()?'classic':playerCues[cueSlot()];
  const cueStats=()=>cueOptions.get(onlineRoom?'classic':equippedCue());
  const effectiveSpin=()=>{
    const gain=cueStats().spin;
    return {x:Math.max(-1,Math.min(1,spin.x*gain)),y:Math.max(-1,Math.min(1,spin.y*gain))};
  };
  function renderCue(x,y,angle,length,width,style){
    const [dark,body,light]=style.colors;
    ctx.save();ctx.translate(x,y);ctx.rotate(angle);
    const finish=ctx.createLinearGradient(0,-width*.55,0,width*.55);
    finish.addColorStop(0,dark);finish.addColorStop(.31,light);
    finish.addColorStop(.47,body);finish.addColorStop(1,dark);
    ctx.shadowColor='#0009';ctx.shadowBlur=width*.35;ctx.shadowOffsetY=width*.18;
    ctx.beginPath();ctx.moveTo(0,-width*.16);ctx.lineTo(length,-width*.5);
    ctx.lineTo(length,width*.5);ctx.lineTo(0,width*.16);ctx.closePath();
    ctx.fillStyle=finish;ctx.fill();ctx.shadowBlur=0;ctx.shadowOffsetY=0;
    ctx.fillStyle='#e2e8e3';ctx.fillRect(0,-width*.18,length*.017,width*.36);
    ctx.fillStyle='#485884';ctx.fillRect(0,-width*.18,length*.005,width*.36);
    for(const offset of [.56,.72,.93,.98]){
      ctx.fillStyle=light;ctx.fillRect(length*offset,-width*offset*.5,length*.007,width*offset);
    }
    ctx.restore();
  }
  for(const [key,style] of cueOptions){
    const card=cueGallery.querySelector('[data-cue="'+key+'"]');
    const ratios=[style.power/1.08,style.aim,style.spin/1.28,style.seconds/33];
    [...card.querySelectorAll('meter')].forEach((meter,index)=>{meter.value=ratios[index];});
    for(const [index,value] of [Math.round(style.power*100)+'%',Math.round(style.aim*100)+'%',Math.round(style.spin*100)+'%',style.seconds+' s'].entries()){
      card.querySelectorAll('output')[index].textContent=value;
    }
    const preview=card.querySelector('canvas');
    const previousContext=preview.getContext('2d');
    // The preview uses the same material palette and tapered silhouette as the game cue.
    const gloss=previousContext.createLinearGradient(0,22,0,42);
    gloss.addColorStop(0,style.colors[0]);gloss.addColorStop(.28,style.colors[2]);gloss.addColorStop(.55,style.colors[1]);gloss.addColorStop(1,style.colors[0]);
    previousContext.fillStyle=gloss;
    previousContext.beginPath();previousContext.moveTo(14,22);previousContext.lineTo(458,29);
    previousContext.lineTo(458,35);previousContext.lineTo(14,42);previousContext.closePath();previousContext.fill();
    card.querySelector('button').addEventListener('click',()=>{
      if(moving||cpuTurn()||onlineRoom&&onlineRoom.slot!==current)return;
      const slot=cueSlot();
      playerCues[slot]=key;
      try{if(slot===0)localStorage.setItem('esco-pool-cue',key);}catch(_){}
      cueChooser.close();
    });
  }
  function sizeCueChooser(){
    cueChooser.style.setProperty('--pool-game-width',frame.getBoundingClientRect().width+'px');
  }
  function sizeGameMenu(){
    gameMenu.style.setProperty('--pool-game-height',frame.getBoundingClientRect().height+'px');
  }
  window.addEventListener('resize',()=>{
    if(cueChooser.open)sizeCueChooser();
    if(!gameMenu.hidden)sizeGameMenu();
  });
  cueTrigger.addEventListener('click',()=>{
    closeGameMenu();
    for(const card of cueGallery.querySelectorAll('[data-cue]')){
      const selected=card.dataset.cue===playerCues[cueSlot()];
      const button=card.querySelector('button');
      button.setAttribute('aria-pressed',String(selected));
      button.textContent=selected?button.dataset.selected:button.dataset.use;
      button.disabled=selected||moving||cpuTurn()||Boolean(onlineRoom&&onlineRoom.slot!==current);
    }
    sizeCueChooser();
    cueChooser.showModal();
  });
  function drawCue(){
    const cue=balls[0];if(!cue?.onTable||moving||ended||placingCue)return;
    const {x:bx,y:by}=backwardVector();
    const tipDistance=R+7+pullDistance*.28;
    const tipX=cue.x+bx*tipDistance,tipY=cue.y+by*tipDistance;
    if(cueArtwork&&equippedCue()==='classic'){
      const textureScale=cueLength/372;
      ctx.save();ctx.translate(tipX,tipY);ctx.rotate(Math.atan2(by,bx));
      ctx.drawImage(cueArtwork,-8*textureScale,-18*cueArtworkScale,386*textureScale,40*cueArtworkScale);
      ctx.restore();
    }else{
      renderCue(tipX,tipY,Math.atan2(by,bx),cueLength,14,cueOptions.get(equippedCue()));
    }
  }
  function drawRails(){
    const palette={
      blue:['#4f96b8','#306885','#163950'],red:['#a5525d','#77323e','#441d28'],
      slate:['#71818c','#505c69','#303740']
    }[tableSelect.value]||['#3e8860','#245c40','#113528'];
    ctx.save();ctx.lineJoin='round';
    for(const rail of straightRails){
      const {a,b,nx,ny,jawA,jawB}=rail;
      const thickness=25*scale;
      const edge=ctx.createLinearGradient(a.x-nx*thickness,a.y-ny*thickness,a.x,a.y);
      edge.addColorStop(0,palette[2]);
      edge.addColorStop(.35,palette[0]);
      edge.addColorStop(.85,palette[1]);
      edge.addColorStop(1,palette[2]);
      ctx.beginPath();ctx.moveTo(jawA.rim.x,jawA.rim.y);
      traceJaw(jawA,true);
      ctx.lineTo(b.x,b.y);traceJaw(jawB);
      const outerA={x:jawA.entry.x-nx*thickness,y:jawA.entry.y-ny*thickness};
      const outerB={x:jawB.entry.x-nx*thickness,y:jawB.entry.y-ny*thickness};
      const round=9*scale;
      const seamA={x:outerA.x+rail.tx*round,y:outerA.y+rail.ty*round};
      const seamB={x:outerB.x-rail.tx*round,y:outerB.y-rail.ty*round};
      ctx.quadraticCurveTo(outerB.x,outerB.y,seamB.x,seamB.y);
      ctx.lineTo(seamA.x,seamA.y);
      ctx.quadraticCurveTo(outerA.x,outerA.y,jawA.rim.x,jawA.rim.y);
      ctx.closePath();ctx.fillStyle=edge;ctx.fill();
      ctx.beginPath();ctx.moveTo(jawB.rim.x,jawB.rim.y);
      ctx.quadraticCurveTo(outerB.x,outerB.y,seamB.x,seamB.y);
      ctx.lineTo(seamA.x,seamA.y);
      ctx.quadraticCurveTo(outerA.x,outerA.y,jawA.rim.x,jawA.rim.y);
      ctx.strokeStyle='#140d0b80';ctx.lineWidth=scale;ctx.stroke();
      ctx.beginPath();ctx.moveTo(jawA.rim.x,jawA.rim.y);
      traceJaw(jawA,true);ctx.lineTo(b.x,b.y);traceJaw(jawB);
      ctx.save();
      ctx.shadowColor='#0007';
      ctx.shadowBlur=5*scale;
      ctx.shadowOffsetX=nx*2*scale;
      ctx.shadowOffsetY=ny*2*scale;
      ctx.strokeStyle=palette[2];ctx.lineWidth=1.35;ctx.stroke();
      ctx.restore();
    }
    ctx.restore();
  }
  function drawFallbackTable(){
    drawOrnament();
    const felt=ctx.createRadialGradient(W/2,centerY,35,W/2,centerY,720);
    felt.addColorStop(0,'#258164');felt.addColorStop(1,'#124d3e');
    ctx.fillStyle=felt;
    roundRect(ctx,bounds.left-21,bounds.top-21,bounds.right-bounds.left+42,bounds.bottom-bounds.top+42,25);ctx.fill();
  }
  function pocketWall(pocket){
    return {radius:pocket.bowlRadius*.92,angle:pocket.openingAngle+.15};
  }
  function drawPocket(p){
    const {x,y,ox,oy,tx,ty,bowlDepth:center,bowlRadius:radius,openingAngle:angle}=p;
    ctx.save();ctx.lineCap='butt';
    ctx.transform(tx,ty,ox,oy,x,y);
    const wall=ctx.createLinearGradient(0,center+radius,0,center-radius);
    wall.addColorStop(0,'#241518');wall.addColorStop(.35,'#40262a');
    wall.addColorStop(.69,'#201317');wall.addColorStop(1,'#080709');
    ctx.beginPath();ctx.arc(0,center,radius,0,Math.PI*2);
    ctx.fillStyle=wall;ctx.fill();
    ctx.save();ctx.clip();
    // The camera sees the warm back wall and the shadowed throat near the cloth.
    const throat=ctx.createRadialGradient(0,center-radius*.55,radius*.15,0,center-radius*.34,radius*1.06);
    throat.addColorStop(0,'#010103');throat.addColorStop(.45,'#060407ec');
    throat.addColorStop(.76,'#0b070a65');throat.addColorStop(1,'#10090b00');
    ctx.fillStyle=throat;ctx.fillRect(-radius,center-radius,2*radius,2*radius);
    const innerWall=pocketWall(p);
    ctx.beginPath();ctx.arc(0,center,innerWall.radius,innerWall.angle,Math.PI-innerWall.angle);
    ctx.strokeStyle='#b668515e';ctx.lineWidth=1.5;ctx.stroke();
    ctx.restore();
    const gold=ctx.createLinearGradient(0,center-radius,0,center+radius);
    gold.addColorStop(0,'#c38b3f');gold.addColorStop(.5,'#f1cd78');gold.addColorStop(1,'#a97530');
    ctx.beginPath();ctx.arc(0,center,radius,Math.PI-angle,angle,true);
    ctx.strokeStyle='#47341c';ctx.lineWidth=5;ctx.stroke();
    ctx.strokeStyle=gold;ctx.lineWidth=3;ctx.stroke();
    ctx.restore();
  }
  function draw() {
    const rect=canvas.getBoundingClientRect();if(!rect.width)return;
    const dpr=Math.min(window.devicePixelRatio||1,2);const pw=Math.round(rect.width*dpr),ph=Math.round(rect.height*dpr);
    if(canvas.width!==pw||canvas.height!==ph){canvas.width=pw;canvas.height=ph;}
    ctx.setTransform(canvas.width/W,0,0,canvas.height/H,0,0);ctx.clearRect(0,0,W,H);
    const bg=ctx.createLinearGradient(0,0,W,H);
    bg.addColorStop(0,'#182a2e');bg.addColorStop(1,'#10181c');
    ctx.fillStyle=bg;ctx.fillRect(0,0,W,H);
    drawHud();
    drawReturnTube();
    if(tableArtwork){
      ctx.save();ctx.shadowColor='#0009';ctx.shadowBlur=15*scale;ctx.shadowOffsetY=7*scale;
      ctx.drawImage(tableArtwork,0,0,W,H);ctx.restore();
    }
    else drawFallbackTable();
    drawRails();
    for(const pocket of pockets)drawPocket(pocket);
    jawImpacts=jawImpacts.filter(impact=>lastTime-impact.started<140);
    for(const impact of jawImpacts){
      const t=(lastTime-impact.started)/140;
      ctx.beginPath();ctx.arc(impact.x,impact.y,2+7*t,impact.angle-.9,impact.angle+.9);
      ctx.strokeStyle='rgba(255,217,153,'+((1-t)*impact.strength*.36)+')';
      ctx.lineWidth=1.6;ctx.stroke();
    }
    if(isBreak&&!moving&&!shot){ctx.fillStyle="rgba(255,255,255,.35)";ctx.fillRect(headX-1,bounds.top,2,bounds.bottom-bounds.top); }
    ctx.fillStyle='#fff9';
    for(const x of [headX,W/2,footX]){ctx.beginPath();ctx.arc(x,centerY,2,0,Math.PI*2);ctx.fill();}
    drawPracticeMarkers();
    if(calledPocket&&cpuTurn()&&!moving){
      ctx.strokeStyle='#fff19b';ctx.lineWidth=4;ctx.beginPath();
      ctx.arc(calledPocket.dropX,calledPocket.dropY,calledPocket.bowlRadius+7,0,Math.PI*2);ctx.stroke();
    }
    for(const b of balls)drawBall(b);
    drawAim();
    drawCue();
    if(placingCue&&placementPreview){
      const {x,y}=placementPreview;
      ctx.save();ctx.beginPath();ctx.arc(x,y,R+5,0,Math.PI*2);
      ctx.strokeStyle=validCueSpot(x,y)?'#fff':'#ff8b81';ctx.setLineDash([7,6]);ctx.lineWidth=3;ctx.stroke();ctx.restore();
    }
    drawSideGear();
  }
  function roundRect(c,x,y,w,h,r){c.beginPath();if(typeof c.roundRect==='function'){c.roundRect(x,y,w,h,r);return;}c.moveTo(x+r,y);c.lineTo(x+w-r,y);c.arcTo(x+w,y,x+w,y+r,r);c.lineTo(x+w,y+h-r);c.arcTo(x+w,y+h,x+w-r,y+h,r);c.lineTo(x+r,y+h);c.arcTo(x,y+h,x,y+h-r,r);c.lineTo(x,y+r);c.arcTo(x,y,x+r,y,r);c.closePath();}
  function drawPracticeMarkers(){
    if(!practice)return;
    ctx.save();
    ctx.strokeStyle='#f7dc8b';ctx.lineWidth=3;
    if(drillPocket){
      ctx.beginPath();
      ctx.arc(drillPocket.dropX,drillPocket.dropY,drillPocket.bowlRadius+6,0,Math.PI*2);
      ctx.stroke();
    }
    if(drillZone){
      ctx.setLineDash([7,6]);
      ctx.beginPath();ctx.arc(drillZone.x,drillZone.y,drillZone.r,0,Math.PI*2);
      ctx.stroke();
    }
    ctx.restore();
  }
  function coords(event){const box=canvas.getBoundingClientRect();return{x:(event.clientX-box.left)*W/box.width,y:(event.clientY-box.top)*H/box.height};}
  function validCueSpot(x,y,excluded=balls[0]){
    if(x<bounds.left+R||x>bounds.right-R||y<bounds.top+R||y>bounds.bottom-R)return false;
    if(pockets.some(p=>{
      const dx=x-p.x,dy=y-p.y;
      return dx*p.ox+dy*p.oy>-R*.5&&Math.abs(dx*p.tx+dy*p.ty)<Math.hypot(p.b.x-p.a.x,p.b.y-p.a.y)/2;
    }))return false;
    return balls.every(b=>!b.onTable||b===excluded||Math.hypot(b.x-x,b.y-y)>R*2+2);
  }
  function backwardVector(){
    const cue=balls[0],dx=aim.x-cue.x,dy=aim.y-cue.y,len=Math.hypot(dx,dy);
    return len>=8?{x:-dx/len,y:-dy/len}:{x:-1,y:0};
  }
  function cueHandleAt(point){
    const cue=balls[0];if(!cue?.onTable)return false;
    const back=backwardVector(),dx=point.x-cue.x,dy=point.y-cue.y;
    const distance=dx*back.x+dy*back.y;
    return distance>=R+7&&distance<=R+7+cueLength+4&&Math.abs(dx*back.y-dy*back.x)<29;
  }
  function canRotateAt(point){
    if(cueHandleAt(point))return true;
    if(point.x<bounds.left||point.x>W||point.y<bounds.top)return false;
    const bottom=point.x>bounds.right?Math.max(bounds.bottom,tubeBottom+trayRadius):bounds.bottom;
    return point.y<=bottom;
  }
  function onPowerTrack(point){
    return point.x>=powerTrack.left&&point.x<=powerTrack.right&&point.y>=powerTrack.top&&point.y<=powerTrack.bottom;
  }
  function updateCursor(point){
    if(placingCue)canvas.style.cursor='copy';
    else if(moving||ended||cpuTurn())canvas.style.cursor='default';
    else if(dragMode)canvas.style.cursor='grabbing';
    else canvas.style.cursor=point&&(onPowerTrack(point)||canRotateAt(point)||canGrabCue(point)||
      (practice&&findPracticeBall(point)))?'grab':'crosshair';
  }
  function findPracticeBall(point){
    return balls.find(ball=>Math.hypot(ball.x-point.x,ball.y-point.y)<=R+8);
  }
  function movePracticeBall(point){
    const x=Math.max(bounds.left+R,Math.min(bounds.right-R,point.x-grabOffset.x));
    const y=Math.max(bounds.top+R,Math.min(bounds.bottom-R,point.y-grabOffset.y));
    if(validCueSpot(x,y,practiceBall)){
      practiceBall.x=x;practiceBall.y=y;
    }
  }
  function canGrabCue(point){
    const cue=balls[0];
    return (ballInHand||isBreak)&&cue.onTable&&Math.hypot(point.x-cue.x,point.y-cue.y)<=R+8;
  }
  function placeCue(point){
    if(isBreak){
      point={x:Math.max(bounds.left+R,Math.min(headX-1,point.x)),y:Math.max(bounds.top+R,Math.min(bounds.bottom-R,point.y))};
    }
    if(!validCueSpot(point.x,point.y))return false;
    const cue=balls[0],direction=backwardVector();
    cue.x=point.x;cue.y=point.y;cue.onTable=true;
    aim=isBreak?{x:balls[1].x,y:balls[1].y}:{x:cue.x-direction.x*900,y:cue.y-direction.y*900};
    placingCue=false;placementPreview=null;
    status.textContent='';
    refreshHud();
    return true;
  }
  function rotateCue(point){
    const cue=balls[0];
    if(Math.hypot(point.x-cue.x,point.y-cue.y)<8){previousPointerAngle=null;return;}
    const angle=Math.atan2(point.y-cue.y,point.x-cue.x);
    const delta=previousPointerAngle===null?0:angle-previousPointerAngle;
    const change=Math.atan2(Math.sin(delta),Math.cos(delta));
    const multiplier=sensitivityLevels.get(sensitivity)??sensitivityLevels.get('normal');
    const direction=Math.atan2(aim.y-cue.y,aim.x-cue.x)+change*multiplier*.5;
    previousPointerAngle=angle;
    aim={x:cue.x+Math.cos(direction)*900,y:cue.y+Math.sin(direction)*900};
  }
  function setSpin(x,y){
    const scale=Math.max(1,Math.hypot(x,y));
    spin={x:x/scale,y:y/scale};
    spinBall.style.setProperty('--spin-left',`${50+spin.x*37}%`);
    spinBall.style.setProperty('--spin-top',`${50+spin.y*37}%`);
  }
  spinTrigger.addEventListener('click',()=>{
    if(spinTrigger.disabled||activePointer!==null||spinDialog.open)return;
    closeGameMenu();
    setSpin(spin.x,spin.y);
    spinDialog.showModal();
  });
  function spinFromPointer(event){
    const box=spinBall.getBoundingClientRect();
    setSpin(((event.clientX-box.left)/box.width-.5)/.37,((event.clientY-box.top)/box.height-.5)/.37);
  }
  spinBall.addEventListener('pointerdown',event=>{
    if(event.button!==0||!event.isPrimary)return;
    spinBall.setPointerCapture(event.pointerId);
    spinFromPointer(event);
  });
  spinBall.addEventListener('pointermove',event=>{
    if(spinBall.hasPointerCapture(event.pointerId))spinFromPointer(event);
  });
  spinBall.addEventListener('pointerup',event=>{
    if(!spinBall.hasPointerCapture(event.pointerId))return;
    spinFromPointer(event);
    spinDialog.close();
  });
  spinBall.addEventListener('click',()=>{if(spinDialog.open)spinDialog.close();});
  spinBall.addEventListener('keydown',event=>{
    const offsets={ArrowLeft:[-.1,0],ArrowRight:[.1,0],ArrowUp:[0,-.1],ArrowDown:[0,.1]};
    const offset=offsets[event.key];
    if(!offset)return;
    event.preventDefault();
    setSpin(spin.x+offset[0],spin.y+offset[1]);
  });
  canvas.addEventListener('pointermove',e=>{
    const point=coords(e);
    if(activePointer===null){if(placingCue){placementPreview=point;draw();}updateCursor(point);return;}
    if(activePointer!==e.pointerId)return;
    if(moving||ended||placingCue)return;
    if(dragMode==='practice')movePracticeBall(point);
    else if(dragMode==='rotate')rotateCue(point);
    else if(dragMode==='power')pullDistance=Math.max(0,Math.min(powerTrack.travel,point.y-pullOrigin));
    else if(dragMode==='reposition')placeCue(point);
    draw();
  });
  canvas.addEventListener('pointerdown',e=>{
    if(inLobby||moving||ended||cpuTurn()||onlineLocked()||activePointer!==null||e.button!==0)return;
    const point=coords(e);
    const placingNow=placingCue;
    if(placingNow&&!placeCue(point))return;
    practiceBall=practice?findPracticeBall(point):null;
    if(placingNow)dragMode='reposition';
    else if(practiceBall){
      dragMode='practice';
      grabOffset={x:point.x-practiceBall.x,y:point.y-practiceBall.y};
    }
    else if(onPowerTrack(point)){dragMode='power';pullOrigin=point.y;}
    else if(canGrabCue(point))dragMode='reposition';
    else if(canRotateAt(point)){
      dragMode='rotate';
      previousPointerAngle=Math.hypot(point.x-balls[0].x,point.y-balls[0].y)<8?null:
        Math.atan2(point.y-balls[0].y,point.x-balls[0].x);
    }
    if(!dragMode)return;
    activePointer=e.pointerId;canvas.setPointerCapture?.(e.pointerId);updateCursor(point);draw();
  });
  function endPointer(event){
    if(activePointer!==event.pointerId)return;
    if(event.type==='pointerup'&&dragMode==='power'){
      const travel=Math.max(0,Math.min(powerTrack.travel,coords(event).y-pullOrigin));
      if(travel>=powerTrack.minPull){
        const fraction=(travel-powerTrack.minPull)/(powerTrack.travel-powerTrack.minPull);
        power.value=String(Math.round(10+90*fraction));shoot();
      }
    }
    if(event.type==='pointerup'&&dragMode==='rotate')rotateCue(coords(event));
    if(event.type==='pointerup'&&dragMode==='practice')movePracticeBall(coords(event));
    if(event.type==='pointerup'&&dragMode==='reposition')placeCue(coords(event));
    practiceBall=null;grabOffset=null;
    dragMode='';activePointer=null;pullDistance=0;
    updateCursor(event.type==='pointerup'?coords(event):null);draw();
  }
  canvas.addEventListener('pointerup',endPointer);canvas.addEventListener('pointercancel',endPointer);canvas.addEventListener('lostpointercapture',endPointer);
  function shotSpeed(powerValue,computer,breaking){
    const strength=Math.max(0,Math.min(100,powerValue));
    const fraction=Math.max(0,(strength-10)/90);
    const speed=computer?(380+strength*17)*1.3:125+(2704*1.4-125)*fraction**1.28;
    return speed*(breaking?1.2:1);
  }
  function shoot(replaying=false){
    if(inLobby||moving||placingCue||ended||!replaying&&expireLocalTurn(performance.now()))return;
    const cue=balls[0];if(!cue.onTable)return;
    if(mustCall()&&!calledPocket){status.textContent=text('billiards_call_prompt','Choose a pocket for the 8-ball');return;}
    if(onlineRoom&&!replaying){
      if(!onlineLocked())void sendOnlineStroke(cue);
      return;
    }
    let dx=aim.x-cue.x,dy=aim.y-cue.y,len=Math.hypot(dx,dy);if(len<8){dx=1;dy=0;len=1;}
    const speed=shotSpeed(Number(power.value),cpuTurn(),isBreak)*cueStats().power;cue.vx=dx/len*speed;cue.vy=dy/len*speed;
    ballInHand=false;
    const appliedSpin=effectiveSpin();
    shot={firstHit:null,pocketed:[],scratch:false,railAfterHit:false,black:false,calledPocket,finishPocket:null,spinX:appliedSpin.x,spinY:appliedSpin.y,required:requiredGroup(current),cueRail:false,targetRail:false,practicePocket:null,
      attempt:practice?balls.map(ball=>({x:ball.x,y:ball.y})):null};setSpin(0,0);turnStarted=null;moving=true;refreshHud();
  }
  document.getElementById('billiards-menu-close').addEventListener('click',()=>{
    closeGameMenu();menuTrigger.focus();
  });
  function closeGameMenu(){
    gameMenu.hidden=true;menuTrigger.setAttribute('aria-expanded','false');
  }
  menuTrigger.addEventListener('click',()=>{
    if(!gameMenu.hidden){closeGameMenu();return;}
    clockSetting.hidden=!!onlineRoom;refreshClockLabel();
    clockNote.hidden=!onlineRoom;
    if(onlineRoom)clockNote.textContent=onlineRoom.timerEnabled
      ?onlineText('Đồng hồ của bàn: 30 giây','このテーブルの持ち時間：30秒')
      :onlineText('Đồng hồ của bàn: Tắt','このテーブルの持ち時間：なし');
    sizeGameMenu();gameMenu.hidden=false;menuTrigger.setAttribute('aria-expanded','true');
  });
  function selectSetupTab(isPractice){
    if(onlineCode||onlineBusy){showOnlineStatus(onlineText('Hãy rời bàn trước.','先に退室してください。'));return;}
    onlinePanel.hidden=true;onlineTab.setAttribute('aria-pressed','false');
    startButton.hidden=false;
    practiceSetup=isPractice;
    playTab.setAttribute('aria-pressed',String(!isPractice));
    practiceTab.setAttribute('aria-pressed',String(isPractice));
    matchSetup.hidden=isPractice;
    drillPanel.hidden=!isPractice;
    completedDrills=Math.max(completedDrills,storedDrillCount());
    updateDrillOptions();
    updateDrillGoal();
  }
  function updateDrillOptions(){
    drillOptions.forEach((option,index)=>{option.disabled=index>completedDrills;});
  }
  function drillAllowed(){
    if(drillSelect.value==='free')return true;
    const index=drillOptions.findIndex(option=>option.value===drillSelect.value);
    return index!==-1&&index<=completedDrills;
  }
  function updateDrillGoal(){
    if(!drillAllowed())drillSelect.value=drillOptions[Math.min(completedDrills,drillOptions.length-1)].value;
    drillGoal.hidden=!practiceSetup||drillSelect.value==='free';
    drillGoal.textContent=drillGoal.hidden?'':text('billiards_drill_'+drillSelect.value+'_goal','');
  }
  function showSetup(isPractice){
    if(onlineRoom){void leaveOnline();return;}
    closeGameMenu();
    inLobby=true;moving=false;shot=null;activePointer=null;dragMode='';
    tableCard.classList.add('is-lobby');
    setupPanel.hidden=false;
    selectSetupTab(isPractice);
    (isPractice?practiceTab:playTab).focus({preventScroll:true});
  }
  function restart(){
    if(practice){stage=0;resetPractice();}
    else rack();
  }
  playTab.addEventListener('click',()=>selectSetupTab(false));
  practiceTab.addEventListener('click',()=>selectSetupTab(true));
  drillSelect.addEventListener('change',updateDrillGoal);
  practiceToggle.addEventListener('click',()=>showSetup(practice));
  pickDrill.addEventListener('click',()=>showSetup(true));
  document.getElementById('billiards-start').addEventListener('click',()=>{
    if(practiceSetup&&!drillAllowed())return;
    inLobby=false;
    setupPanel.hidden=true;
    tableCard.classList.remove('is-lobby');
    practice=practiceSetup;
    restart();
    canvas.focus();
  });
  function updatePocketPicker(){
    callPanel.hidden=moving||placingCue||!mustCall()||cpuTurn()||onlineLocked();
    callPanel.classList.toggle('has-choice',Boolean(calledPocket));
    for(const button of pocketButtons){
      button.setAttribute('aria-pressed',String(calledPocket===pockets[Number(button.dataset.pocket)]));
    }
  }
  for(const button of pocketButtons){
    const pocket=pockets[Number(button.dataset.pocket)];
    button.style.setProperty('--pocket-x',pocket.dropX/W*100+'%');
    button.style.setProperty('--pocket-y',pocket.dropY/H*100+'%');
    button.style.setProperty('--pocket-size',2*(pocket.bowlRadius+6)/W*100+'%');
    const ringDiameter=pocket.bowlRadius*1.48;
    button.style.setProperty('--pocket-ring-width',ringDiameter/W*100+'cqw');
    button.style.setProperty('--pocket-ring-height',ringDiameter/H*100+'cqh');
    button.addEventListener('click',()=>{
      if(callPanel.hidden||activePointer!==null)return;
      calledPocket=pocket;
      status.textContent=button.getAttribute('aria-label');
      updatePocketPicker();
      draw();
    });
  }
  tableSelect.addEventListener('change',loadTable);
  resetButton.addEventListener('click',()=>{closeGameMenu();if(!onlineRoom)restart();});
  playAgain.addEventListener('click',()=>{if(onlineRoom){void voteRematch();return;}restart();canvas.focus();});
  function makePocketDrop(ball,pocket){
    const start={x:ball.x,y:ball.y},speed=Math.hypot(ball.vx,ball.vy);
    const {dropX,dropY}=pocket;
    const center={x:dropX,y:dropY};
    const duration=245;
    if(speed<115)return {start,center,duration,contact:null};
    const ux=ball.vx/speed,uy=ball.vy/speed;
    const dx=start.x-dropX,dy=start.y-dropY;
    const innerWall=pocketWall(pocket);
    const wall=innerWall.radius-R;
    const along=dx*ux+dy*uy;
    const discriminant=along*along+wall*wall-dx*dx-dy*dy;
    if(wall<=0||discriminant<=0)return {start,center,duration,contact:null};
    const travel=Math.sqrt(discriminant)-along;
    if(travel<=0)return {start,center,duration,contact:null};
    const contact={x:start.x+ux*travel,y:start.y+uy*travel};
    const nx=(contact.x-dropX)/wall,ny=(contact.y-dropY)/wall;
    const normal=ux*nx+uy*ny;
    if(nx*pocket.ox+ny*pocket.oy<Math.sin(innerWall.angle))return {start,center,duration,contact:null};
    const rebound=Math.min(R*.58,speed*.016);
    const ricochet={x:contact.x+(ux-normal*nx)*rebound*.4-nx*rebound,
      y:contact.y+(uy-normal*ny)*rebound*.4-ny*rebound};
    return {start,center,contact,ricochet,duration,impactAt:Math.max(28,Math.min(94,travel/speed*1000))};
  }

  function pocketDropPoint(drop,elapsed){
    const mix=(from,to,t)=>({x:from.x+(to.x-from.x)*t,y:from.y+(to.y-from.y)*t});
    if(drop.contact&&elapsed<drop.impactAt){
      return {...mix(drop.start,drop.contact,elapsed/drop.impactAt),sink:0};
    }
    if(drop.contact&&elapsed<drop.impactAt+48){
      const t=(elapsed-drop.impactAt)/48;
      return {...mix(drop.contact,drop.ricochet,1-(1-t)**2),sink:0};
    }
    const startAt=drop.contact?drop.impactAt+48:0;
    const t=(elapsed-startAt)/(drop.duration-startAt);
    return {...mix(drop.ricochet??drop.start,drop.center,t),sink:t*t};
  }

  function pocketBall(b,pocket){
    const drop=makePocketDrop(b,pocket);
    b.onTable=false;b.vx=b.vy=0;
    const occupied=pocketTray.filter(entry=>entry.number!==0).length;
    const route=[...tubeCurve,{x:tubeX,y:tubeBottom-occupied*traySpacing}];
    const inlet=tubeCurve[0];
    const arrive=drop.duration+45+Math.hypot(pocket.x-inlet.x,pocket.y-inlet.y)*.45;
    const previous=pocketTray.at(-1);
    let startAt=lastTime+arrive;
    if(previous){
      const availableAt=previous.number===0?previous.finishedAt:
        previous.started+previous.emergeAfter+trayHeadway;
      startAt=Math.max(startAt,availableAt);
    }
    let distance=0;
    for(let i=1;i<route.length;i++){
      distance+=Math.hypot(route[i].x-route[i-1].x,route[i].y-route[i-1].y);
    }
    const finishedAt=startAt+distance/tubeSpeed+(b.number===0?180:0);
    pocketTray.push({number:b.number,x:b.x,y:b.y,band:b.band,numberFace:b.numberFace,
      pocket,drop,started:lastTime,route,routeLength:distance,emergeAfter:startAt-lastTime,finishedAt});
    if(practice&&shot&&b.number>0)shot.practicePocket=pocket;
    if(shot){if(b.number===0)shot.scratch=true;else{shot.pocketed.push(b.number);if(b.number===8){shot.black=true;shot.finishPocket=pocket;}}}
  }
  function physics(dt){
    const live=balls.filter(b=>b.onTable);
    for(const b of live)advanceBall(b,dt);
    for(let i=0;i<live.length;i++)for(let j=i+1;j<live.length;j++){
      const a=live[i],b=live[j];if(!a.onTable||!b.onTable)continue;
      let dx=b.x-a.x,dy=b.y-a.y,dist=Math.hypot(dx,dy),min=R*2;if(dist>=min)continue;
      if(dist===0){dx=.01;dist=.01;}
      const nx=dx/dist,ny=dy/dist,overlap=min-dist;
      a.x-=nx*overlap/2;a.y-=ny*overlap/2;b.x+=nx*overlap/2;b.y+=ny*overlap/2;
      const rel=(a.vx-b.vx)*nx+(a.vy-b.vy)*ny;
      if(rel>0){a.vx-=rel*nx;a.vy-=rel*ny;b.vx+=rel*nx;b.vy+=rel*ny;}
      if(rel>0&&a.number===0)recordFirstHit(a,b,nx,ny,rel);
    }
    let any=false;
    const friction=Math.pow(.985,dt*60);
    for(const b of live){
      if(!b.onTable)continue;
      const pocket=pockets.find(p=>Math.hypot(b.x-p.dropX,b.y-p.dropY)<=p.dropRadius);
      if(pocket){pocketBall(b,pocket);continue;}
      b.vx*=friction;
      b.vy*=friction;
      if(Math.hypot(b.vx,b.vy)<7){b.vx=b.vy=0;}else any=true;
    }
    const returning=pocketTray.some(entry=>lastTime<entry.finishedAt&&(practice||entry.number===0));
    if(!any&&!returning){moving=false;settleShot();if(onlineRoom)finishOnlineStroke();}
  }
  function recordFirstHit(cue,target,nx,ny,impact){
    if(!shot||shot.firstHit!==null)return;
    shot.firstHit=target.number;
    const spinVelocity=cueSpinVelocity(nx,ny,impact,shot.spinX,shot.spinY);
    cue.vx+=spinVelocity.x;
    cue.vy+=spinVelocity.y;
  }
  function advanceBall(ball,time){
    // Use the same continuous collision query as the aiming guide.
    for(let iteration=0;iteration<3&&time>0;iteration++){
      const speed=Math.hypot(ball.vx,ball.vy);
      if(!speed)return;
      const ux=ball.vx/speed,uy=ball.vy/speed;
      const hit=rayBoundary(ball,ux,uy,time*speed);
      if(ball.number===0&&shot&&shot.firstHit===null){
        const {best,bestDistance}=firstBallOnRay(ball,ux,uy);
        if(best&&bestDistance<=hit.distance){
          const dx=ux*bestDistance,dy=uy*bestDistance;
          ball.x+=dx;ball.y+=dy;rotateBall(ball,dx,dy);
          const distance=Math.hypot(best.x-ball.x,best.y-ball.y);
          const nx=(best.x-ball.x)/distance,ny=(best.y-ball.y)/distance;
          const impact=(ball.vx-best.vx)*nx+(ball.vy-best.vy)*ny;
          if(impact>0){
            ball.vx-=impact*nx;ball.vy-=impact*ny;
            best.vx+=impact*nx;best.vy+=impact*ny;
            recordFirstHit(ball,best,nx,ny,impact);
          }
          time-=bestDistance/speed;
          continue;
        }
      }
      const dx=ux*hit.distance,dy=uy*hit.distance;
      ball.x+=dx;ball.y+=dy;rotateBall(ball,dx,dy);
      if(hit.pocket){pocketBall(ball,hit.pocket);return;}
      if(hit.nx===undefined)return;
      const dot=ball.vx*hit.nx+ball.vy*hit.ny;
      if(hit.jaw&&dot<-85){
        jawImpacts.push({x:ball.x-hit.nx*R,y:ball.y-hit.ny*R,
          angle:Math.atan2(hit.ny,hit.nx),started:lastTime,
          strength:Math.min(1,Math.abs(dot)/500)});
      }
      const incidence=Math.min(1,Math.abs(dot)/speed);
      const restitution=hit.jaw?.28+.30*Math.min(Math.abs(dot)/850,1):.91;
      const slide=hit.jaw?.98-.13*incidence:1;
      ball.vx=(ball.vx-dot*hit.nx)*slide-dot*restitution*hit.nx;
      ball.vy=(ball.vy-dot*hit.ny)*slide-dot*restitution*hit.ny;
      ball.x+=hit.nx*.01;ball.y+=hit.ny*.01;
      if(shot){
        if(shot.firstHit!==null)shot.railAfterHit=true;
        if(!hit.jaw&&practice){
          if(ball.number===0&&shot.firstHit===null)shot.cueRail=true;
          if(ball.number>0)shot.targetRail=true;
        }
      }
      time-=hit.distance/speed;
    }
  }
  function finishMatch(winner,message){
    ended=true;moving=false;
    const winnerName=playerName(winner),loserName=playerName(1-winner);
    resultText.textContent=winnerName+' '+text('billiards_wins','wins!')+' · '+loserName+' '+text('billiards_loses','loses');
    closeGameMenu();resultOverlay.hidden=false;playAgain.focus();
    status.textContent=message||winnerName+' '+text('billiards_wins','wins!');
    current=winner;shot=null;refreshHud();draw();
  }
  function spotNine(){
    const nine=balls.find(ball=>ball.number===9);
    const spacing=R/2;
    const candidates=[footX];
    for(let step=1;step<60;step++)candidates.push(footX+step*spacing,footX-step*spacing);
    const x=candidates.find(x=>validCueSpot(x,centerY,nine));
    if(x===undefined)return;
    Object.assign(nine,{x,y:centerY,vx:0,vy:0,onTable:true});
    pocketTray=pocketTray.filter(entry=>entry.number!==9);
    let occupied=0;
    for(const entry of pocketTray){
      const end=entry.route.at(-1),nextY=tubeBottom-occupied*traySpacing;
      entry.routeLength+=nextY-end.y;
      end.y=nextY;
      entry.settledPose=null;
      if(entry.number!==0)occupied++;
    }
  }
  function settlePractice(){
    const drill=drillSelect.value;
    if(drill==='free'){resetPractice();return;}
    const zoneBall=drill==='speed'?balls[1]:balls[0];
    const insideZone=!drillZone||(
      zoneBall.onTable&&Math.hypot(zoneBall.x-drillZone.x,zoneBall.y-drillZone.y)<=drillZone.r);
    const success=!shot.scratch&&shot.firstHit===balls[1].number&&insideZone&&
      (!drillPocket||shot.practicePocket===drillPocket)&&
      (drill!=='bank'||shot.targetRail)&&(drill!=='kick'||shot.cueRail);
    if(success&&stage===practiceStages-1){
      const index=drillOptions.findIndex(option=>option.value===drill);
      completedDrills=Math.max(completedDrills,index+1,storedDrillCount());
      try{localStorage.setItem(drillProgressKey,String(completedDrills));}catch(_){}
      updateDrillOptions();
      const next=drillOptions[index+1];
      if(next){
        drillSelect.value=next.value;stage=0;resetPractice();
        status.textContent=text('billiards_next_drill','Next drill unlocked');
        return;
      }
      ended=true;shot=null;
      resultText.textContent=text('billiards_all_drills','All drills complete');
      playAgain.textContent=text('billiards_replay','Restart');
      pickDrill.hidden=false;resultOverlay.hidden=false;
      status.textContent='';
      refreshHud();draw();playAgain.focus();
      return;
    }
    const retry=success?null:shot.attempt;
    if(success)stage++;
    resetPractice(retry);
    status.textContent=success?text('billiards_stage_passed','Goal reached'):text('billiards_retry','Try this setup again');
  }
  function settleShot(){
    if(practice&&shot){settlePractice();return;}
    if(!shot){refreshHud();return;}
    const wasBreak=isBreak,nine=nineBall(),required=shot.required;
    const badFirst=shot.firstHit===null||((nine||!wasBreak)&&!legalFirstBall(shot.firstHit,required));
    const foul=shot.scratch||badFirst||(!shot.railAfterHit&&shot.pocketed.length===0);
    const ninePocketed=nine&&shot.pocketed.includes(9);
    for(const number of shot.pocketed){
      if((nine||number!==8)&&!(number===9&&nine&&foul))captured[current].push(number);
    }
    if(ninePocketed){
      if(!foul){finishMatch(current);return;}
      spotNine();
    }else if(!nine&&shot.black){
      if(wasBreak){rack();status.textContent=text('billiards_break_eight','8 on break: rack again.');return;}
      const correctPocket=shot.calledPocket&&shot.calledPocket===shot.finishPocket;
      if(!foul&&required==='eight'&&correctPocket)finishMatch(current);
      else finishMatch(1-current,!foul&&required==='eight'
        ?text('billiards_wrong_call','The 8-ball fell into the wrong pocket.')
        :text('billiards_foul','Foul — opponent wins.'));
      return;
    }
    isBreak=false;
    if(!nine&&!wasBreak&&!foul&&groups[current]===null){
      const first=shot.pocketed.find(number=>number!==8);
      if(first){groups[current]=first>=9?'stripe':'solid';groups[1-current]=groups[current]==='solid'?'stripe':'solid';}
    }
    const ownPot=shot.pocketed.some(number=>number!==8&&legalFirstBall(number,groups[current]));
    if(foul){
      current=1-current;
      ballInHand=true;placingCue=true;placementPreview=null;balls[0].onTable=false;
      status.textContent=ninePocketed?text('billiards_nine_spotted','9-ball spotted after foul.'):
        text('billiards_foul_short','Foul.');
    }else{
      if(!(nine||wasBreak?shot.pocketed.length>0:ownPot))current=1-current;
      status.textContent='';
    }
    calledPocket=null;cpuPlan=null;cpuDeadline=null;
    if(mustCall()&&!placingCue&&!cpuTurn())status.textContent=text('billiards_call_prompt','Choose a pocket for the 8-ball');
    shot=null;refreshHud();draw();
  }
  function planComputerShot(cue){
    const required=requiredGroup(current);
    const targets=balls.filter(ball=>ball.onTable&&legalFirstBall(ball.number,required));
    let best=null;
    for(const ball of targets){
      for(const pocket of pockets){
        const dx=pocket.dropX-ball.x,dy=pocket.dropY-ball.y;
        const distance=Math.hypot(dx,dy),nx=dx/distance,ny=dy/distance;
        if(!distance||rayBoundary(ball,nx,ny).pocket!==pocket)continue;
        if(firstBallOnRay(ball,nx,ny).bestDistance<distance-R)continue;
        const contact={x:ball.x-2*R*nx,y:ball.y-2*R*ny};
        const cx=contact.x-cue.x,cy=contact.y-cue.y,run=Math.hypot(cx,cy);
        if(run<1)continue;
        const ux=cx/run,uy=cy/run,transfer=ux*nx+uy*ny;
        if(transfer<.18||run>rayBoundary(cue,ux,uy).distance)continue;
        if(firstBallOnRay(cue,ux,uy).best!==ball)continue;
        const score=run*.7+distance/transfer+200*(1-transfer);
        if(!best||score<best.score)best={aim:contact,pocket,score,power:Math.max(30,Math.min(98,28+score/20))};
      }
    }
    if(best)return best;
    for(const ball of targets){
      const base=Math.atan2(ball.y-cue.y,ball.x-cue.x);
      for(const offset of [0,.025,-.025,.05,-.05]){
        const angle=base+offset,ux=Math.cos(angle),uy=Math.sin(angle);
        const hit=firstBallOnRay(cue,ux,uy);
        if(hit.best===ball&&hit.bestDistance<rayBoundary(cue,ux,uy).distance){
          return {aim:{x:cue.x+ux*500,y:cue.y+uy*500},pocket:null,score:Infinity,power:63};
        }
      }
    }
    // Try a single cushion when the required ball is blocked.
    for(const ball of targets){
      for(const rail of rails){
        if(rail.jaw)continue;
        const separation=(ball.x-rail.a.x)*rail.nx+(ball.y-rail.a.y)*rail.ny-R;
        const dx=ball.x-2*separation*rail.nx-cue.x,dy=ball.y-2*separation*rail.ny-cue.y;
        const length=Math.hypot(dx,dy);
        if(!length)continue;
        const ux=dx/length,uy=dy/length,wall=rayBoundary(cue,ux,uy);
        if(wall.nx!==rail.nx||wall.ny!==rail.ny||wall.jaw||firstBallOnRay(cue,ux,uy).bestDistance<wall.distance)continue;
        const dot=ux*wall.nx+uy*wall.ny;
        const vx=ux-1.91*dot*wall.nx,vy=uy-1.91*dot*wall.ny,speed=Math.hypot(vx,vy);
        const bounce={x:cue.x+ux*wall.distance,y:cue.y+uy*wall.distance};
        if(firstBallOnRay(bounce,vx/speed,vy/speed).best===ball){
          return {aim:{x:cue.x+dx,y:cue.y+dy},pocket:null,score:Infinity,power:85};
        }
      }
    }
    const target=targets[0]||balls.find(ball=>ball.onTable&&ball.number>0);
    return {aim:target||{x:footX,y:centerY},pocket:null,score:Infinity,power:72};
  }
  function computerStep(now){
    if(inLobby||!cpuTurn()||moving)return;
    if(cpuDeadline===null){
      cpuDeadline=now+480;
      status.textContent=text('billiards_cpu_aim','Computer is aiming…');
      return;
    }
    if(now<cpuDeadline)return;
    if(!cpuPlan){
      if(placingCue){
        const options=[];
        for(let col=1;col<=7;col++)for(let row=1;row<=5;row++){
          const point={x:bounds.left+(bounds.right-bounds.left)*col/8,
            y:bounds.top+(bounds.bottom-bounds.top)*row/6};
          if(validCueSpot(point.x,point.y))options.push(point);
        }
        const placements=options.map(point=>({point,plan:planComputerShot(point)}));
        placements.sort((a,b)=>a.plan.score-b.plan.score);
        if(!placements.length||!placeCue(placements[0].point))return;
        cpuPlan=placements[0].plan;
      }else cpuPlan=planComputerShot(balls[0]);
      aim=cpuPlan.aim;
      if(mustCall()){
        calledPocket=cpuPlan.pocket||pockets.reduce((closest,next)=>
          Math.hypot(next.dropX-aim.x,next.dropY-aim.y)<Math.hypot(closest.dropX-aim.x,closest.dropY-aim.y)?next:closest);
      }
      cpuDeadline=now+550;
      status.textContent=text('billiards_cpu_aim','Computer is aiming…');
      return;
    }
    power.value=String(cpuPlan.power);
    shoot();
    cpuPlan=null;
    cpuDeadline=null;
  }
  function cancelTurnInput(){
    const pointer=activePointer;
    activePointer=null;dragMode='';pullDistance=0;calledPocket=null;placementPreview=null;
    if(pointer!==null&&canvas.hasPointerCapture(pointer))canvas.releasePointerCapture(pointer);
    if(spinDialog.open)spinDialog.close();
    if(cueChooser.open)cueChooser.close();
    setSpin(0,0);
  }
  function expireLocalTurn(now){
    if(!localClock||onlineRoom||practice||inLobby||moving||ended||turnStarted===null||turnProgress(now)>0)return false;
    cancelTurnInput();
    current=1-current;turnStarted=null;cpuDeadline=null;cpuPlan=null;
    status.textContent=onlineText('Hết giờ · Chuyển lượt','時間切れ · 交代');
    refreshHud();return true;
  }
  function frameLoop(now){
    if(!lastTime)lastTime=now;const elapsed=Math.min(.05,(now-lastTime)/1000);lastTime=now;
    if(moving){accumulator+=elapsed;const step=1/240;let cycles=0;while(accumulator>=step&&cycles<16&&moving){physics(step);accumulator-=step;cycles++;}if(moving)status.textContent=text('billiards_waiting','Balls moving…');}
    expireLocalTurn(now);
    computerStep(now);
    draw();requestAnimationFrame(frameLoop);
  }
  const viewport=document.querySelector('meta[name="viewport"]');
  const originalViewport=viewport?.content;
  let fullscreenOrigin=null;
  function enterFallbackFullscreen(){
    if(fullscreenOrigin)return;
    fullscreenOrigin=document.createComment('Billiards game position');
    tableCard.before(fullscreenOrigin);
    document.body.append(tableCard);
    tableCard.classList.add('billiards-fullscreen-fallback');
    fullscreenState();
    fullscreenButton.focus({preventScroll:true});
  }
  function leaveFallbackFullscreen(){
    if(!fullscreenOrigin)return;
    tableCard.classList.remove('billiards-fullscreen-fallback');
    fullscreenOrigin.replaceWith(tableCard);
    fullscreenOrigin=null;
    fullscreenState();
    if(!setupPanel.hidden)(practiceSetup?practiceTab:playTab).focus({preventScroll:true});
    else fullscreenButton.focus({preventScroll:true});
  }
  async function toggleFullscreen(){
    if(fullscreenOrigin){leaveFallbackFullscreen();return;}
    try{
      if(document.fullscreenElement===tableCard)await document.exitFullscreen();
      else if(tableCard.requestFullscreen)await tableCard.requestFullscreen();
      else enterFallbackFullscreen();
    }catch(_){
      if(document.fullscreenElement!==tableCard)enterFallbackFullscreen();
    }
  }
  function fullscreenState(){
    const on=document.fullscreenElement===tableCard||tableCard.classList.contains('billiards-fullscreen-fallback');
    const label=on?text('billiards_exit_fullscreen','Exit fullscreen'):text('billiards_fullscreen','Fullscreen');
    document.documentElement.classList.toggle('billiards-fullscreen-active',on);
    if(viewport&&originalViewport&&!originalViewport.includes('viewport-fit')){
      viewport.content=on?originalViewport+',viewport-fit=cover':originalViewport;
    }
    fullscreenButton.setAttribute('aria-label',label);
    fullscreenButton.setAttribute('title',label);
    fullscreenButton.setAttribute('aria-pressed',String(on));
    setTimeout(draw,80);
  }
  fullscreenButton.addEventListener('click',()=>{closeGameMenu();toggleFullscreen();});
  document.addEventListener('pointerdown',e=>{if(!gameMenu.hidden&&!gameMenu.contains(e.target)&&e.target!==menuTrigger)closeGameMenu();});
  document.addEventListener('keydown',e=>{
    if(e.key!=='Escape'||gameMenu.hidden)return;
    e.preventDefault();closeGameMenu();menuTrigger.focus();
  });
  document.addEventListener('fullscreenchange',fullscreenState);
  window.addEventListener('resize',draw);
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!e.defaultPrevented&&!spinDialog.open&&!cueChooser.open&&fullscreenOrigin)leaveFallbackFullscreen();});
  function loadTable(){
    const selected=tableSelect.value;
    const sources={green:canvas.dataset.tableArt,blue:canvas.dataset.tableBlue,red:canvas.dataset.tableRed,slate:canvas.dataset.tableSlate};
    loadArtwork(sources[selected]||sources.green,2400,1350,layer=>{
      if(tableSelect.value===selected)tableArtwork=layer;
    });
  }
  const onlineTab=document.getElementById('billiards-online-tab');
  const onlinePanel=document.getElementById('billiards-online-lobby');
  const onlineStatus=document.getElementById('billiards-online-status');
  const onlineActions=document.getElementById('billiards-online-actions');
  const onlineLeave=document.getElementById('billiards-online-leave');
  const onlineExit=document.getElementById('billiards-online-exit');
  const onlineList=document.getElementById('billiards-online-list');
  const startButton=document.getElementById('billiards-start');
  const onlineText=(vi,ja)=>document.documentElement.lang==='ja'?ja:vi;
  const onlineStorage='esco-pool-room-'+setupPanel.dataset.practiceProfile;
  let onlineDeadline=0,onlineRoom=null,onlineCode='',onlineBusy=false,onlineReplay=-1,onlineSettled=null,onlineMounted=false;
  let sentAim=null,queuedStroke=null;
  function onlineLocked(){
    return !!onlineRoom&&(queuedStroke||onlineRoom.timerEnabled&&performance.now()>=onlineDeadline||onlineRoom.turn!==onlineRoom.slot||onlineRoom.stroke||onlineSettled);
  }
  async function onlineRequest(action,payload=null){
    const address=new URL(setupPanel.dataset.onlineUrl,location.href);
    address.searchParams.set('action',action);
    if(onlineCode)address.searchParams.set('code',onlineCode);
    const reply=await fetch(address,payload===null?{cache:'no-store'}:{
      method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':setupPanel.dataset.onlineCsrf},
      body:JSON.stringify(payload)
    });
    if(!reply.ok)throw new Error(String(reply.status));
    return reply.json();
  }
  function showOnlineStatus(message){
    onlineStatus.textContent=message;
    if(onlineMounted)status.textContent=message;
  }
  function onlineError(){
    showOnlineStatus(onlineText('Không kết nối được hoặc bàn đã đầy. Hãy thử lại.','接続できないか、満席です。もう一度お試しください。'));
  }
  function showOnline(){
    onlinePanel.hidden=false;onlineTab.setAttribute('aria-pressed','true');matchSetup.hidden=true;drillPanel.hidden=true;startButton.hidden=true;
    playTab.setAttribute('aria-pressed','false');practiceTab.setAttribute('aria-pressed','false');
  }
  function saveOnlineCode(code){
    onlineCode=code;
    try{sessionStorage.setItem(onlineStorage,code);}catch(_){}
    onlineActions.hidden=!!code;onlineLeave.hidden=!code;
  }
  async function openOnline(action,data){
    if(onlineBusy||onlineCode)return;
    onlineBusy=true;
    try{
      const reply=await onlineRequest(action,data);
      saveOnlineCode(reply.code);
    }catch(_){onlineError();}
    finally{onlineBusy=false;}
    if(onlineCode)void refreshOnline();
  }
  function applyOnlineBoard(board){
    if(!board){rack();return;}
    balls=board.balls.map(ball=>({...makeBall(ball.number,Number(ball.x),Number(ball.y)),onTable:ball.onTable}));
    ({current,groups,captured,isBreak,placingCue,ended}=board);
    ballInHand=placingCue;placementPreview=null;moving=false;shot=null;calledPocket=null;
    pocketTray=[];jawImpacts=[];turnStarted=null;aim={x:footX,y:centerY};setSpin(0,0);
    resultOverlay.hidden=!ended;playAgain.disabled=false;
    if(ended)finishMatch(current);
    refreshHud();
  }
  function replayOnlineStroke(stroke){
    if(!balls[0].onTable||ballInHand||isBreak){
      balls[0].x=stroke.x;balls[0].y=stroke.y;
      balls[0].onTable=true;placingCue=false;
    }
    aim={x:stroke.aimX,y:stroke.aimY};
    power.value=String(stroke.power);setSpin(stroke.spinX,stroke.spinY);
    calledPocket=pockets[stroke.pocket]??null;
    accumulator=0;
    shoot(true);
  }
  async function refreshOnline(){
    if(onlineBusy||onlinePanel.hidden&&!onlineCode)return;
    onlineBusy=true;
    try{
      if(!onlineCode){
        const {rooms}=await onlineRequest('list');
        onlineList.replaceChildren();
        if(!rooms.length)onlineList.textContent=onlineText('Chưa có bàn công khai đang chờ.','待機中の公開テーブルはありません。');
        for(const room of rooms){
          const button=document.createElement('button');
          button.type='button';button.className='btn';button.textContent=room.host+' · '+room.code;
          button.addEventListener('click',()=>openOnline('join',{code:room.code}));
          onlineList.append(button);
        }
        return;
      }
      if(onlineSettled){
        try{await onlineRequest('settle',onlineSettled);onlineSettled=null;}
        catch(error){if(error.message==='409')onlineSettled=null;else throw error;}
      }
      const room=await onlineRequest('state');
      onlineDeadline=performance.now()+(room.turnRemainingMs??0);
      const previous=onlineRoom;
      onlineRoom=room;
      if(room.names[1]===null){
        showOnlineStatus(onlineText('Đang chờ đối thủ · Mã bàn ','対戦相手を待っています · コード ')+room.code);
        return;
      }
      if(!onlineMounted){
        onlineMounted=true;inLobby=false;practice=false;modeSelect.value='eight';opponentSelect.value='local';
        setupPanel.hidden=true;tableCard.classList.remove('is-lobby');
        resetButton.hidden=true;onlineExit.hidden=false;
      }
      if(previous?.revision!==room.revision||previous?.names[1]===null){
        if(moving){onlineRoom=previous;return;}
        cancelTurnInput();
        applyOnlineBoard(room.board);
        current=room.turn;
      }
      if(room.stroke&&onlineReplay!==room.revision){
        onlineReplay=room.revision;
        replayOnlineStroke(room.stroke);
      }
      if(room.winner!==null)playAgain.disabled=Boolean(room.rematch&(1<<room.slot));
      if(!room.stroke&&room.winner===null&&!moving){
        if(room.turn!==room.slot&&room.aim)aim=room.aim;
        if(room.turn===room.slot&&!placingCue&&(sentAim?.revision!==room.revision||Math.hypot(aim.x-sentAim.x,aim.y-sentAim.y)>2)){
          const preview={...aim,revision:room.revision};
          try{await onlineRequest('aim',preview);sentAim=preview;}
          catch(error){if(error.message!=='409')throw error;}
        }
        showOnlineStatus(room.turn===room.slot?onlineText('Đến lượt bạn','あなたの番'):onlineText('Đến lượt đối thủ','相手の番'));
      }
    }catch(error){
      if(error.message==='404'&&onlineCode){
        resetOnline();
        showOnlineStatus(onlineText('Bàn đã đóng.','テーブルは終了しました。'));
      }else onlineError();
    }finally{
      onlineBusy=false;
      if(onlineMounted)refreshHud();
      if(queuedStroke)void submitQueuedStroke();
    }
  }
  function sendOnlineStroke(cue){
    queuedStroke={revision:onlineRoom.revision,stroke:{
      x:cue.x,y:cue.y,aimX:aim.x,aimY:aim.y,power:Number(power.value),
      spinX:spin.x,spinY:spin.y,pocket:pockets.indexOf(calledPocket)
    }};
    void submitQueuedStroke();
  }
  async function submitQueuedStroke(){
    if(onlineBusy||!queuedStroke)return;
    onlineBusy=true;
    try{await onlineRequest('stroke',queuedStroke);}
    catch(_){onlineError();}
    finally{queuedStroke=null;onlineBusy=false;}
    void refreshOnline();
  }
  function finishOnlineStroke(){
    if(onlineRoom.turn!==onlineRoom.slot)return;
    onlineSettled={revision:onlineRoom.revision,board:{current,groups,captured,isBreak,placingCue,ended,
      balls:balls.map(({number,x,y,onTable})=>({number,x,y,onTable}))}};
    void refreshOnline();
  }
  async function voteRematch(){
    if(onlineBusy||playAgain.disabled)return;
    onlineBusy=true;
    try{await onlineRequest('rematch',{});playAgain.disabled=true;}
    catch(_){onlineError();}
    finally{onlineBusy=false;}
  }
  function resetOnline(){
    saveOnlineCode('');onlineRoom=null;onlineReplay=-1;onlineSettled=null;onlineMounted=false;
    resetButton.hidden=false;onlineExit.hidden=true;playAgain.disabled=false;sentAim=null;queuedStroke=null;
    showSetup(false);showOnline();
  }
  async function leaveOnline(){
    if(onlineBusy)return;
    onlineBusy=true;
    try{await onlineRequest('leave',{});resetOnline();}
    catch(error){if(error.message==='404')resetOnline();else onlineError();}
    finally{onlineBusy=false;}
  }
  onlineTab.addEventListener('click',()=>{showOnline();void refreshOnline();});
  document.getElementById('billiards-online-public').addEventListener('click',()=>openOnline('create',{private:false,timerEnabled:onlineClock.checked}));
  document.getElementById('billiards-online-private').addEventListener('click',()=>openOnline('create',{private:true,timerEnabled:onlineClock.checked}));
  document.getElementById('billiards-online-join').addEventListener('submit',event=>{
    event.preventDefault();void openOnline('join',{code:document.getElementById('billiards-online-code').value});
  });
  onlineExit.addEventListener('click',()=>{closeGameMenu();void leaveOnline();});
  onlineLeave.addEventListener('click',()=>void leaveOnline());
  try{
    const saved=sessionStorage.getItem(onlineStorage);
    if(saved)saveOnlineCode(saved);
  }catch(_){}
  rack();
  showSetup(false);
  loadTable();
  loadArtwork(canvas.dataset.cueArt,1158,120,layer=>{cueArtwork=layer;});
  if(onlineCode)showOnline();
  setInterval(()=>void refreshOnline(),1000);
  if(onlineCode)void refreshOnline();
  requestAnimationFrame(frameLoop);
})();
