<?php
// /diy/glh/index.php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$reusablePath = dirname(__DIR__, 2) . '/includes/reusable.php';
if (is_file($reusablePath)) {
    require_once $reusablePath;
} else {
    die('Error: /includes/reusable.php library missing.');
}

require_once dirname(__DIR__, 2) . '/includes/settings_global.php';

$url        = 'diy/glh/index.php';
$parent_url = 'diy';
$title      = 'GLH v3 — Browser Card Duel';
$template   = 'Generic';
$meta_title = 'GLH Tactical Card Game | CfCbazar DIY';
$meta_desc  = 'Play GLH in the browser with a 32-card deck, max 8 cards per table side, draw 1 and play up to 2 cards per turn, powered by /diy/admin_8bit/api.php.';

$full_url   = build_full_url($url);
setReturnUrl($url);

enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}

custom_edge_protection($conn);

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

render_header($title, $meta_desc);
?>
<main class="content">
  <div class="container">
    <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
    <div class="info-card">
      <p><strong>Author:</strong> CfCbazar Group</p>
      <p>32-card v3 duel: draw <strong>1 card</strong> and play up to <strong>2 cards</strong> per turn (max <strong>8 cards</strong> per table side). Mana system + mulligan. CPU choices query <code>/diy/admin_8bit/api.php</code>.</p>
    </div>

    <div class="info-card" id="glh-app">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:12px;">
        <div>
          <button type="button" id="btn-new-game" style="padding:8px 14px;border-radius:6px;cursor:pointer;">New Match</button>
          <button type="button" id="btn-mulligan" style="padding:8px 14px;border-radius:6px;cursor:pointer;display:none;">Mulligan (0/2)</button>
          <button type="button" id="btn-play-turn" style="padding:8px 14px;border-radius:6px;cursor:pointer;background:#28c76f;color:#08140d;font-weight:700;" disabled>Play Turn (0/2)</button>
        </div>
        <div id="glh-status">Turn 1 | Deck: 32 | Mana: 3</div>
      </div>

      <div id="glh-banner" style="display:none;padding:10px;border-radius:6px;margin-bottom:12px;font-weight:700;"></div>

      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:12px;">
        <div style="padding:10px;border:1px solid rgba(255,255,255,0.15);border-radius:6px;">
          <div><strong>Player HP:</strong> <span id="player-hp">100</span></div>
          <div id="player-stats" style="font-size:0.85rem;opacity:0.85;">ATK 10 | DEF 5 | Thorns 0</div>
          <div style="font-size:0.85rem;opacity:0.85;">Mana: <span id="player-mana">3</span></div>
        </div>
        <div style="padding:10px;border:1px solid rgba(255,255,255,0.15);border-radius:6px;">
          <div><strong>CPU HP:</strong> <span id="cpu-hp">100</span></div>
          <div style="font-size:0.85rem;opacity:0.85;">Mana: <span id="cpu-mana">3</span></div>
          <div id="cpu-stats" style="font-size:0.85rem;opacity:0.85;">ATK 10 | DEF 5 | Thorns 0</div>
        </div>
        <div style="padding:10px;border:1px solid rgba(255,255,255,0.15);border-radius:6px;">
          <div><strong>CPU Hand:</strong> <span id="cpu-hand-count">5</span></div>
          <div id="cpu-api-info" style="font-size:0.85rem;opacity:0.85;">8-Bit: 0x00 -&gt; —</div>
        </div>
      </div>

      <h3>CPU Table (<span id="cpu-table-count">0/8</span>)</h3>
      <div id="cpu-table" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px;min-height:70px;padding:8px;border:1px dashed rgba(255,255,255,0.2);border-radius:6px;margin-bottom:12px;"></div>

      <h3>Your Table (<span id="player-table-count">0/8</span>)</h3>
      <div id="player-table" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px;min-height:70px;padding:8px;border:1px dashed rgba(255,255,255,0.2);border-radius:6px;margin-bottom:12px;"></div>

      <h3>Your Hand (<span id="player-hand-count">5</span> — pick up to 2)</h3>
      <div id="player-hand" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px;min-height:70px;padding:8px;border:1px dashed rgba(255,255,255,0.2);border-radius:6px;margin-bottom:12px;"></div>

      <h3>Turn Log</h3>
      <div id="glh-log" style="padding:10px;border-radius:6px;background:rgba(0,0,0,0.25);font-family:monospace;font-size:0.85rem;max-height:170px;overflow-y:auto;"></div>
    </div>
  </div>
</main>

<script>
(() => {
  'use strict';
  const API_URL = '/diy/admin_8bit/api.php';
  const STORAGE_KEY = 'cfcbazar_glh_state_v3';
  const MAX_TABLE = 8, MAX_PLAY = 2, DRAW_COUNT = 1;
  const START_HP = 100, START_HAND = 5, START_MANA = 3, MAX_MANA = 10, STAT_CAP = 30;
  const ACTIONS = {
    1: 'Aggressive attack', 2: 'Defensive setup', 3: 'Regeneration',
    4: 'Damage effect', 5: 'Play two cards', 6: 'Save mana'
  };
  const TEMPLATES = [
    {code:'GLH-01',name:'Spark Drake',power:14,cost:2,effect:{type:'atk_bonus',target:'self',value:6,desc:'+6 ATK while on table'}},
    {code:'GLH-02',name:'Iron Shell',power:12,cost:2,effect:{type:'def_bonus',target:'self',value:8,desc:'+8 DEF while on table'}},
    {code:'GLH-03',name:'Tide Siren',power:11,cost:1,effect:{type:'regen',target:'self',value:5,desc:'+5 HP/turn while on table'}},
    {code:'GLH-04',name:'Cinder Hound',power:15,cost:3,effect:{type:'burn_aura',target:'opponent',value:4,desc:'4 aura damage/turn to rival'}},
    {code:'GLH-05',name:'Bramble Golem',power:13,cost:2,effect:{type:'thorns',target:'self',value:5,desc:'+5 thorns while on table'}},
    {code:'GLH-06',name:'Gale Falcon',power:12,cost:1,effect:{type:'atk_bonus',target:'self',value:4,desc:'+4 ATK while on table'}},
    {code:'GLH-07',name:'Hex Wisp',power:10,cost:2,effect:{type:'def_drain',target:'opponent',value:5,desc:'-5 rival DEF while on table'}},
    {code:'GLH-08',name:'Aegis Lynx',power:13,cost:2,effect:{type:'def_bonus',target:'self',value:6,desc:'+6 DEF while on table'}},
    {code:'GLH-09',name:'Void Scythe',power:16,cost:3,effect:{type:'destroy',target:'opponent',value:1,desc:'Destroy 1 random enemy card on play'}}
  ];
  let state=null, selectedIds=[], mulliganIds=[], busy=false;
  let prevHp={player:100,cpu:100};
  const $=id=>document.getElementById(id);
  const esc=s=>String(s).replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
  function shuffle(arr){const a=arr.slice();for(let i=a.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[a[i],a[j]]=[a[j],a[i]];}return a;}
  function makeDeck(){
    const deck=[];let n=1;
    // 32 cards: four copies of cards 1-5, three copies of cards 6-9.
    const counts=[4,4,4,4,4,3,3,3,3];
    TEMPLATES.forEach((t,i)=>{for(let k=0;k<counts[i];k++)deck.push({id:'card_'+String(n++).padStart(2,'0'),code:t.code,name:t.name,power:t.power,cost:t.cost,effect:{...t.effect}});});
    return shuffle(deck);
  }
  function draw(side,count){let drawn=0;while(drawn<count&&state.deck.length){state[side].hand.push(state.deck.shift());drawn++;}return drawn;}
  function capStat(v){return Math.max(0,Math.min(STAT_CAP,Math.floor(v)));}
  function deploy(side,ids){
    const played=[];let manaSpent=0;const enemy=side==='player'?'cpu':'player';
    for(const id of ids){
      if(played.length>=MAX_PLAY||state[side].table.length>=MAX_TABLE)break;
      const idx=state[side].hand.findIndex(c=>c.id===id);if(idx<0)continue;
      const c=state[side].hand[idx];
      if(manaSpent+c.cost>state[side].mana)continue;
      state[side].hand.splice(idx,1);state[side].table.push(c);played.push(c);manaSpent+=c.cost;
      if(c.effect.type==='destroy'&&state[enemy].table.length){
        const r=Math.floor(Math.random()*state[enemy].table.length);
        const dead=state[enemy].table.splice(r,1)[0];
        state.log.unshift(`${c.name} destroyed ${dead.name} (${enemy}).`);
      }
    }
    state[side].mana-=manaSpent;
    return played;
  }
  function affordableCards(side){
    const room=Math.min(MAX_PLAY,MAX_TABLE-state[side].table.length);
    const hand=state[side].hand.slice().sort((a,b)=>b.power-a.power);
    const result=[];
    function search(start,cost){
      if(result.length>=room)return;
      for(let i=start;i<hand.length;i++){
        if(cost+hand[i].cost>state[side].mana)continue;
        result.push(hand[i]);
        if(result.length<room)search(i+1,cost+hand[i].cost);
        if(result.length>=room)return;
        result.pop();
      }
    }
    search(0,0);
    // Search above finds a valid combination; return the best combination sorted by card value.
    if(!result.length && room>0){const one=hand.find(c=>c.cost<=state[side].mana);if(one)result.push(one);}
    return result.slice(0,room);
  }
  function encodeSituation(){
    const p=state.player,c=state.cpu;
    const bits=[
      c.table.some(x=>x.effect.type==='atk_bonus')?1:0,             // b7: CPU attack card already active
      c.table.some(x=>['def_bonus','thorns'].includes(x.effect.type))?1:0, // b6: CPU defence
      c.table.some(x=>x.effect.type==='regen')?1:0,                 // b5: CPU regeneration
      c.table.some(x=>x.effect.type==='burn_aura')?1:0,             // b4: CPU damage aura
      p.table.length>=6?1:0,                                        // b3: player board nearly full
      c.hp<=40?1:0,                                                 // b2: CPU health low
      p.hp<=40?1:0,                                                 // b1: player health low
      c.mana>=3?1:0                                                 // b0: CPU can afford high-cost card
    ];
    return bits.join('');
  }
  function actionFromHeuristic(){
    const hand=state.cpu.hand, room=MAX_TABLE-state.cpu.table.length;
    if(!hand.length||room<=0)return 6;
    const affordable=hand.filter(c=>c.cost<=state.cpu.mana);
    if(!affordable.length)return 6;
    const has=(type)=>affordable.some(c=>c.effect.type===type);
    if(state.cpu.hp<=55&&has('regen'))return 3;
    if(state.player.table.length>=3&&has('burn_aura'))return 4;
    if(state.cpu.table.length===0||state.cpu.hp>state.player.hp+10){
      if(has('atk_bonus'))return 1;
    }
    if(state.cpu.hp<state.player.hp&&has('def_bonus'))return 2;
    if(affordable.length>=2&&state.cpu.mana>=affordable.slice(0,2).reduce((s,c)=>s+c.cost,0))return 5;
    return 1;
  }
  function chooseForAction(action){
    const hand=state.cpu.hand.slice(), room=Math.min(MAX_PLAY,MAX_TABLE-state.cpu.table.length);
    const affordable=hand.filter(c=>c.cost<=state.cpu.mana);
    const rank={
      1:c=>c.effect.type==='atk_bonus'?100+c.power:c.power,
      2:c=>['def_bonus','thorns'].includes(c.effect.type)?100+c.power:c.power,
      3:c=>c.effect.type==='regen'?120+c.power:c.power,
      4:c=>['burn_aura','def_drain','destroy'].includes(c.effect.type)?120+c.power:c.power,
      5:c=>c.power-c.cost*2,
      6:c=>-c.cost
    }[action]|| (c=>c.power);
    affordable.sort((a,b)=>rank(b)-rank(a));
    const chosen=[];
    for(const card of affordable){
      if(chosen.length>=room)break;
      const total=chosen.reduce((s,c)=>s+c.cost,0)+card.cost;
      if(total<=state.cpu.mana)chosen.push(card);
    }
    if(action===6&&chosen.length>1)chosen.length=1;
    return chosen.map(c=>c.id);
  }
  async function pickCpuCards(){
    const bits=encodeSituation();
    if(!state.cpu.hand.length||state.cpu.mana<=0||state.cpu.table.length>=MAX_TABLE)
      return {ids:[],info:`${bits} → no affordable play`};
    let action=actionFromHeuristic(),info='heuristic fallback';
    try{
      const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),3500);
      const res=await fetch(API_URL,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({action:'predict',inputs:bits}),signal:controller.signal});
      clearTimeout(timer);
      if(!res.ok)throw new Error(`API HTTP ${res.status}`);
      const data=await res.json();
      if(!data.success)throw new Error(data.error||'API rejected prediction');
      const predicted=Number(data.out_dec);
      const trustworthy=data.match_type==='exact'||(data.match_type==='nearest_neighbor'&&Number(data.hamming_distance)<=1&&Number(data.confidence)>=0.75);
      if(trustworthy&&ACTIONS[predicted]){
        action=predicted;info=`AI ${ACTIONS[action]} · ${data.match_type} · ${Math.round(data.confidence*100)}%`;
      }else{
        info=`${data.match_type||'unknown'} · fallback ${ACTIONS[action]}`;
      }
    }catch(err){info=`API unavailable · fallback ${ACTIONS[action]}`;}
    return {ids:chooseForAction(action),info:`${bits} → ${action} (${info})`};
  }
  function resolveBoard(){
    const log=[],stats={player:{atk:10,def:5,thorns:0},cpu:{atk:10,def:5,thorns:0}};
    for(const [owner,enemy] of [['player','cpu'],['cpu','player']]){
      for(const card of state[owner].table){
        const e=card.effect,target=e.target==='opponent'?enemy:owner;
        if(e.type==='atk_bonus')stats[target].atk+=e.value;
        else if(e.type==='def_bonus')stats[target].def+=e.value;
        else if(e.type==='def_drain')stats[target].def-=e.value;
        else if(e.type==='thorns')stats[owner].thorns+=e.value;
        else if(e.type==='regen')state[target].hp=Math.min(START_HP,state[target].hp+e.value);
        else if(e.type==='burn_aura')state[target].hp=Math.max(0,state[target].hp-e.value);
      }
    }
    // Card power contributes to attack, so it is a real game statistic rather than AI-only metadata.
    for(const side of ['player','cpu']){
      const power=state[side].table.reduce((sum,c)=>sum+c.power,0);
      stats[side].atk+=Math.floor(power/20);
      stats[side].atk=capStat(stats[side].atk);stats[side].def=capStat(stats[side].def);
      stats[side].thorns=capStat(stats[side].thorns);
    }
    if(state.player.table.length){
      const dmg=Math.max(1,stats.player.atk-stats.cpu.def);
      state.cpu.hp=Math.max(0,state.cpu.hp-dmg);log.push(`Player table hits CPU for ${dmg}.`);
    }
    if(state.cpu.table.length){
      const dmg=Math.max(1,stats.cpu.atk-stats.player.def);
      state.player.hp=Math.max(0,state.player.hp-dmg);log.push(`CPU table hits Player for ${dmg}.`);
    }
    if(stats.cpu.thorns&&state.player.table.length){state.player.hp=Math.max(0,state.player.hp-stats.cpu.thorns);log.push(`CPU thorns hits Player for ${stats.cpu.thorns}.`);}
    if(stats.player.thorns&&state.cpu.table.length){state.cpu.hp=Math.max(0,state.cpu.hp-stats.player.thorns);log.push(`Player thorns hits CPU for ${stats.player.thorns}.`);}
    if(state.player.hp<=0&&state.cpu.hp<=0){state.status='finished';state.winner='draw';}
    else if(state.cpu.hp<=0){state.status='finished';state.winner='player';}
    else if(state.player.hp<=0){state.status='finished';state.winner='cpu';}
    state.stats=stats;state.log=log.concat(state.log||[]).slice(0,50);
  }
  function save(){try{localStorage.setItem(STORAGE_KEY,JSON.stringify(state));}catch(e){console.warn('GLH save failed',e);}}
  function flashHp(side,el){const cur=state[side].hp;if(cur<prevHp[side]){el.style.color='#ff4d4d';setTimeout(()=>el.style.color='',400);}else if(cur>prevHp[side]){el.style.color='#28c76f';setTimeout(()=>el.style.color='',400);}prevHp[side]=cur;}
  function newGame(){
    state={version:3,turn:1,status:'mulligan',winner:null,deck:makeDeck(),
      player:{hp:START_HP,hand:[],table:[],mana:START_MANA},
      cpu:{hp:START_HP,hand:[],table:[],mana:START_MANA},
      stats:{player:{atk:10,def:5,thorns:0},cpu:{atk:10,def:5,thorns:0}},
      log:['New v3 match. Select up to 2 cards to mulligan, then confirm.'],apiInfo:'AI not queried yet'};
    for(let i=0;i<START_HAND;i++){draw('player',1);draw('cpu',1);}
    selectedIds=[];mulliganIds=[];prevHp={player:100,cpu:100};save();render();
  }
  function cardHtml(card,canPick,isMulligan=false){
    const ids=isMulligan?mulliganIds:selectedIds,picked=ids.includes(card.id);
    const affordable=isMulligan||state.status!=='active'||card.cost<=state.player.mana;
    return `<div data-id="${esc(card.id)}" title="${esc(card.effect.desc)} | Cost ${card.cost} | Power ${card.power}" style="border:${picked?'2px solid #28c76f':'1px solid rgba(255,255,255,.2)'};background:${picked?'rgba(40,199,111,.15)':'rgba(255,255,255,.04)'};border-radius:6px;padding:8px;cursor:${canPick?'pointer':'default'};font-size:.85rem;opacity:${affordable?1:.45}">
      <div style="display:flex;justify-content:space-between;font-weight:700"><span>${esc(card.name)}</span><span>Power ${card.power}</span></div>
      <div style="font-size:.75rem;opacity:.75">${esc(card.code)} · Cost ${card.cost}</div><div style="margin-top:4px">${esc(card.effect.desc)}</div></div>`;
  }
  function render(){
    const phase=state.status==='mulligan'?'Mulligan':state.status==='active'?`Turn ${state.turn}`:'Finished';
    $('glh-status').textContent=`${phase} | Deck: ${state.deck.length}/32 | Player mana: ${state.player.mana} | CPU mana: ${state.cpu.mana}`;
    $('player-hp').textContent=state.player.hp;flashHp('player',$('player-hp'));
    $('cpu-hp').textContent=state.cpu.hp;flashHp('cpu',$('cpu-hp'));
    $('player-stats').textContent=`ATK ${state.stats.player.atk} | DEF ${state.stats.player.def} | Thorns ${state.stats.player.thorns}`;
    $('cpu-stats').textContent=`ATK ${state.stats.cpu.atk} | DEF ${state.stats.cpu.def} | Thorns ${state.stats.cpu.thorns}`;
    $('player-mana').textContent=state.player.mana;$('cpu-mana').textContent=state.cpu.mana;
    $('cpu-hand-count').textContent=state.cpu.hand.length;$('cpu-api-info').textContent=state.apiInfo||'—';
    $('cpu-table-count').textContent=`${state.cpu.table.length}/8`;$('cpu-table').innerHTML=state.cpu.table.map(c=>cardHtml(c,false)).join('');
    $('player-table-count').textContent=`${state.player.table.length}/8`;$('player-table').innerHTML=state.player.table.map(c=>cardHtml(c,false)).join('');
    $('player-hand-count').textContent=state.player.hand.length;
    const mull=state.status==='mulligan';
    $('player-hand').innerHTML=state.player.hand.map(c=>cardHtml(c,!busy&&(mull||state.status==='active'),mull)).join('');
    $('player-hand').querySelectorAll('[data-id]').forEach(el=>el.addEventListener('click',()=>{
      if(busy)return;const id=el.dataset.id;
      if(mull){const i=mulliganIds.indexOf(id);if(i>=0)mulliganIds.splice(i,1);else if(mulliganIds.length<2)mulliganIds.push(id);render();return;}
      if(state.status!=='active')return;
      const i=selectedIds.indexOf(id);if(i>=0){selectedIds.splice(i,1);render();return;}
      const card=state.player.hand.find(c=>c.id===id);if(!card)return;
      const cap=Math.min(MAX_PLAY,MAX_TABLE-state.player.table.length);
      if(!cap)return alert('Your table is full.');
      const tentative=selectedIds.map(x=>state.player.hand.find(c=>c.id===x)).filter(Boolean);
      if(tentative.length>=cap)return alert(`You can play up to ${cap} card(s) this turn.`);
      const cost=tentative.reduce((s,c)=>s+c.cost,0)+card.cost;
      if(cost>state.player.mana)return alert(`Selected cards cost ${cost} mana; you have ${state.player.mana}.`);
      selectedIds.push(id);render();
    }));
    $('glh-log').innerHTML=(state.log||[]).map(line=>`<div>• ${esc(line)}</div>`).join('');
    $('glh-banner').style.display=state.status==='finished'?'block':'none';
    if(state.status==='finished')$('glh-banner').textContent=state.winner==='draw'?'Draw!':`Winner: ${state.winner.toUpperCase()}`;
    $('btn-new-game').disabled=busy;$('btn-mulligan').style.display=mull?'inline-block':'none';
    $('btn-mulligan').textContent=`Mulligan (${mulliganIds.length}/2)`;$('btn-mulligan').disabled=busy;
    $('btn-play-turn').style.display=mull?'none':'inline-block';
    $('btn-play-turn').disabled=busy||state.status!=='active';
    $('btn-play-turn').textContent=busy?'Resolving…':`Play Turn (${selectedIds.length}/2)`;
  }
  function doMulligan(){
    if(state.status!=='mulligan'||busy)return;
    for(const id of mulliganIds){const i=state.player.hand.findIndex(c=>c.id===id);if(i>=0)state.deck.push(state.player.hand.splice(i,1)[0]);}
    state.deck=shuffle(state.deck);draw('player',mulliganIds.length);mulliganIds=[];
    state.status='active';state.log.unshift('Mulligan complete. Both sides start with 3 mana.');save();render();
  }
  async function playTurn(){
    if(busy||state.status!=='active')return;
    busy=true;render();
    try{
      state.player.mana=Math.min(MAX_MANA,state.player.mana+1);
      state.cpu.mana=Math.min(MAX_MANA,state.cpu.mana+1);
      draw('player',DRAW_COUNT);draw('cpu',DRAW_COUNT);
      const selected=selectedIds.slice();
      const pPlayed=deploy('player',selected);
      const cpuChoice=await pickCpuCards();
      const cPlayed=deploy('cpu',cpuChoice.ids);
      resolveBoard();state.apiInfo=cpuChoice.info;
      state.log.unshift(`Turn ${state.turn} — Player: ${pPlayed.map(c=>c.name).join(', ')||'none'} | CPU: ${cPlayed.map(c=>c.name).join(', ')||'none'}`);
      if(state.deck.length===0)state.log.unshift('Draw pile is empty; no further cards can be drawn.');
      state.turn++;selectedIds=[];
    }catch(err){state.log.unshift(`Turn error: ${err.message||err}`);}
    finally{busy=false;save();render();}
  }
  $('btn-new-game').addEventListener('click',newGame);
  $('btn-mulligan').addEventListener('click',doMulligan);
  $('btn-play-turn').addEventListener('click',playTurn);
  try{
    const saved=JSON.parse(localStorage.getItem(STORAGE_KEY)||'null');
    if(saved&&saved.version===3&&saved.player&&saved.cpu&&Array.isArray(saved.deck)){
      state=saved;state.player.mana=Number(state.player.mana??START_MANA);state.cpu.mana=Number(state.cpu.mana??START_MANA);
      selectedIds=[];mulliganIds=[];prevHp={player:state.player.hp,cpu:state.cpu.hp};render();return;
    }
  }catch(e){console.warn('Could not restore GLH v3 state',e);}
  newGame();
})();
</script>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/glh/index.php',
    'Source Code'
);
include_footer();
close_database();
