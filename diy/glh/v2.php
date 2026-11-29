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
$title      = 'GLH — Browser Card Duel';
$template   = 'Generic';
$meta_title = 'GLH Tactical Card Game | CfCbazar DIY';
$meta_desc  = 'Play GLH in the browser with a 32-card deck, max 8 cards per table side, draw 1 and play up to 2 cards per turn, powered by /diy/admin_b8/api.php.';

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
      <p>32-card duel: draw <strong>1 card</strong> and play up to <strong>2 cards</strong> per turn (max <strong>8 cards</strong> per table side). Mana system + mulligan. CPU choices query <code>/diy/admin_b8/api.php</code>.</p>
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
  const API_URL = '/diy/admin_b8/api.php';
  const STORAGE_KEY = 'cfcbazar_glh_state_v2';
  const MAX_TABLE = 8;
  const MAX_PLAY = 2;
  const DRAW_COUNT = 1;
  const START_HP = 100;
  const START_HAND = 5;
  const START_MANA = 3;
  const MAX_MANA = 10;
  const STAT_CAP = 30;

  const TEMPLATES = [
    { code: 'GLH-01', name: 'Spark Drake', power: 14, cost: 2, effect: { type: 'atk_bonus', target: 'self', value: 6, desc: '+6 ATK while on table' } },
    { code: 'GLH-02', name: 'Iron Shell', power: 12, cost: 2, effect: { type: 'def_bonus', target: 'self', value: 8, desc: '+8 DEF while on table' } },
    { code: 'GLH-03', name: 'Tide Siren', power: 11, cost: 1, effect: { type: 'regen', target: 'self', value: 5, desc: '+5 HP/turn while on table' } },
    { code: 'GLH-04', name: 'Cinder Hound', power: 15, cost: 3, effect: { type: 'burn_aura', target: 'opponent', value: 4, desc: '4 aura dmg/turn to rival' } },
    { code: 'GLH-05', name: 'Bramble Golem', power: 13, cost: 2, effect: { type: 'thorns', target: 'self', value: 5, desc: '+5 thorns while on table' } },
    { code: 'GLH-06', name: 'Gale Falcon', power: 12, cost: 1, effect: { type: 'atk_bonus', target: 'self', value: 4, desc: '+4 ATK while on table' } },
    { code: 'GLH-07', name: 'Hex Wisp', power: 10, cost: 2, effect: { type: 'def_drain', target: 'opponent', value: 5, desc: '-5 rival DEF while on table' } },
    { code: 'GLH-08', name: 'Aegis Lynx', power: 13, cost: 2, effect: { type: 'def_bonus', target: 'self', value: 6, desc: '+6 DEF while on table' } },
    { code: 'GLH-09', name: 'Void Scythe', power: 16, cost: 3, effect: { type: 'destroy', target: 'opponent', value: 1, desc: 'Destroy 1 random enemy table card on play' } }
  ];

  let state = null;
  let selectedIds = [];
  let mulliganIds = [];
  let busy = false;
  let prevHp = { player: 100, cpu: 100 };

  const $ = id => document.getElementById(id);
  const esc = s => String(s).replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));

  function shuffle(arr) {
    const a = arr.slice();
    for (let i = a.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [a[i], a[j]] = [a[j], a[i]];
    }
    return a;
  }

  function makeDeck() {
    const deck = [];
    let n = 1;
    // 3 copies of first 8 + 2 of Void Scythe to keep ~32
    for (let copy = 1; copy <= 3; copy++) {
      for (const t of TEMPLATES.slice(0, 8)) {
        deck.push({ id: 'card_' + String(n++).padStart(2, '0'), code: t.code, name: t.name, power: t.power, cost: t.cost, effect: { ...t.effect } });
      }
    }
    for (let copy = 1; copy <= 2; copy++) {
      const t = TEMPLATES[8];
      deck.push({ id: 'card_' + String(n++).padStart(2, '0'), code: t.code, name: t.name, power: t.power, cost: t.cost, effect: { ...t.effect } });
    }
    return shuffle(deck);
  }

  function draw(side, count) {
    const out = [];
    for (let i = 0; i < count && state.deck.length > 0; i++) {
      const c = state.deck.shift();
      state[side].hand.push(c);
      out.push(c);
    }
    return out;
  }

  function softCap(val) {
    return Math.min(STAT_CAP, Math.floor(val * 0.85 + (val > 20 ? 3 : 0)));
  }

  function deploy(side, ids) {
    const played = [];
    let manaSpent = 0;
    for (const id of ids) {
      if (played.length >= MAX_PLAY || state[side].table.length >= MAX_TABLE) break;
      const idx = state[side].hand.findIndex(c => c.id === id);
      if (idx < 0) continue;
      const c = state[side].hand[idx];
      if (side === 'player' && manaSpent + c.cost > state.player.mana) continue;
      state[side].hand.splice(idx, 1);
      state[side].table.push(c);
      played.push(c);
      if (side === 'player') manaSpent += c.cost;

      // one-time destroy on play
      if (c.effect.type === 'destroy' && state.cpu.table.length > 0) {
        const r = Math.floor(Math.random() * state.cpu.table.length);
        const dead = state.cpu.table.splice(r, 1)[0];
        state.log.unshift(`${c.name} destroyed ${dead.name}`);
      }
    }
    if (side === 'player') state.player.mana -= manaSpent;
    return played;
  }

  function encodePlayerTable() {
    let val = 0;
    for (let i = 0; i < Math.min(8, state.player.table.length); i++) {
      val |= (1 << i);
      val = (val ^ (Number(state.player.table[i].power || 0) & 255)) & 255;
    }
    return {
      hex: val.toString(16).toUpperCase().padStart(2, '0'),
      bits: val.toString(2).padStart(8, '0')
    };
  }

  async function pickCpuCards(maxPick) {
    const enc = encodePlayerTable();
    if (maxPick <= 0 || !state.cpu.hand.length) {
      return { ids: [], info: `0x${enc.hex} -> no play` };
    }
    try {
      const res = await fetch(API_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ action: 'predict', inputs: enc.bits })
      });
      const data = await res.json();
      const dec = Number(data.out_dec ?? 0) & 255;
      const ch = String(data.char || '');
      const seed = ch.length === 1 ? ch.charCodeAt(0) : dec;

      if (seed > 0) {
        const pool = state.cpu.hand.slice();
        const chosen = [];
        for (let i = 0; i < maxPick && pool.length > 0; i++) {
          const [card] = pool.splice((seed + i * 3) % pool.length, 1);
          chosen.push(card.id);
        }
        return { ids: chosen, info: `0x${enc.hex} -> 0x${String(data.out_hex || '00').toUpperCase()} ${ch ? "'" + ch + "'" : ''}` };
      }
    } catch (_) {}

    const fallback = state.cpu.hand.slice().sort((a, b) => b.power - a.power).slice(0, maxPick).map(c => c.id);
    return { ids: fallback, info: `0x${enc.hex} -> fallback` };
  }

  function resolveBoard() {
    const log = [];
    const stats = {
      player: { atk: 10, def: 5, thorns: 0 },
      cpu: { atk: 10, def: 5, thorns: 0 }
    };

    for (const [owner, enemy] of [['player', 'cpu'], ['cpu', 'player']]) {
      for (const card of state[owner].table) {
        const e = card.effect;
        if (e.type === 'destroy') continue; // already handled on play
        const target = e.target === 'opponent' ? enemy : owner;
        if (e.type === 'atk_bonus') stats[target].atk += e.value;
        else if (e.type === 'def_bonus') stats[target].def += e.value;
        else if (e.type === 'def_drain') stats[target].def = Math.max(0, stats[target].def - e.value);
        else if (e.type === 'thorns') stats[owner].thorns += e.value;
        else if (e.type === 'regen') state[target].hp = Math.min(START_HP, state[target].hp + e.value);
        else if (e.type === 'burn_aura') state[target].hp = Math.max(0, state[target].hp - e.value);
        log.push(`${card.name} (${owner}): ${e.desc}`);
      }
    }

    // soft-cap + hard cap
    stats.player.atk = Math.min(STAT_CAP, softCap(stats.player.atk));
    stats.player.def = Math.min(STAT_CAP, softCap(stats.player.def));
    stats.cpu.atk = Math.min(STAT_CAP, softCap(stats.cpu.atk));
    stats.cpu.def = Math.min(STAT_CAP, softCap(stats.cpu.def));

    if (state.player.table.length > 0) {
      const dmg = Math.max(1, stats.player.atk - stats.cpu.def);
      state.cpu.hp = Math.max(0, state.cpu.hp - dmg);
      log.push(`Player table hits CPU for ${dmg}`);
    }
    if (state.cpu.table.length > 0) {
      const dmg = Math.max(1, stats.cpu.atk - stats.player.def);
      state.player.hp = Math.max(0, state.player.hp - dmg);
      log.push(`CPU table hits Player for ${dmg}`);
    }
    if (stats.cpu.thorns > 0 && state.player.table.length > 0) {
      state.player.hp = Math.max(0, state.player.hp - stats.cpu.thorns);
      log.push(`CPU thorns hits Player for ${stats.cpu.thorns}`);
    }
    if (stats.player.thorns > 0 && state.cpu.table.length > 0) {
      state.cpu.hp = Math.max(0, state.cpu.hp - stats.player.thorns);
      log.push(`Player thorns hits CPU for ${stats.player.thorns}`);
    }

    if (state.player.hp <= 0 && state.cpu.hp <= 0) {
      state.status = 'finished'; state.winner = 'draw';
    } else if (state.cpu.hp <= 0) {
      state.status = 'finished'; state.winner = 'player';
    } else if (state.player.hp <= 0) {
      state.status = 'finished'; state.winner = 'cpu';
    }

    state.stats = stats;
    state.log = log.concat(state.log || []).slice(0, 40);
  }

  function save() {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(state)); } catch (_) {}
  }

  function flashHp(side, el) {
    const cur = state[side].hp;
    if (cur < prevHp[side]) {
      el.style.transition = 'color 0.15s';
      el.style.color = '#ff4d4d';
      setTimeout(() => { el.style.color = ''; }, 400);
    } else if (cur > prevHp[side]) {
      el.style.transition = 'color 0.15s';
      el.style.color = '#28c76f';
      setTimeout(() => { el.style.color = ''; }, 400);
    }
    prevHp[side] = cur;
  }

  function newGame() {
    state = {
      turn: 1,
      status: 'mulligan',
      winner: null,
      deck: makeDeck(),
      player: { hp: START_HP, hand: [], table: [], mana: START_MANA },
      cpu: { hp: START_HP, hand: [], table: [] },
      stats: { player: { atk: 10, def: 5, thorns: 0 }, cpu: { atk: 10, def: 5, thorns: 0 } },
      log: ['New match. Select up to 2 cards to mulligan, then confirm.'],
      apiInfo: '8-Bit: 0x00 -> —'
    };
    for (let i = 0; i < START_HAND; i++) {
      draw('player', 1);
      draw('cpu', 1);
    }
    selectedIds = [];
    mulliganIds = [];
    prevHp = { player: 100, cpu: 100 };
    save();
    render();
  }

  function cardHtml(card, canPick, isMulligan = false) {
    const ids = isMulligan ? mulliganIds : selectedIds;
    const picked = ids.includes(card.id);
    const border = picked ? '2px solid #28c76f' : '1px solid rgba(255,255,255,0.2)';
    const bg = picked ? 'rgba(40,199,111,0.15)' : 'rgba(255,255,255,0.04)';
    const affordable = !isMulligan && state.status === 'active' ? (card.cost <= state.player.mana) : true;
    const opacity = affordable ? 1 : 0.45;
    return `<div data-id="${esc(card.id)}" title="${esc(card.effect.desc)} | Cost ${card.cost} | PWR ${card.power}" style="border:${border};background:${bg};border-radius:6px;padding:8px;cursor:${canPick ? 'pointer' : 'default'};font-size:0.85rem;opacity:${opacity};">
      <div style="display:flex;justify-content:space-between;font-weight:700;"><span>${esc(card.name)}</span><span>PWR ${card.power}</span></div>
      <div style="font-size:0.75rem;opacity:0.75;">${esc(card.code)} · Cost ${card.cost}</div>
      <div style="margin-top:4px;font-size:0.8rem;">${esc(card.effect.desc)}</div>
    </div>`;
  }

  function render() {
    const phase = state.status === 'mulligan' ? 'Mulligan' : (state.status === 'active' ? `Turn ${state.turn}` : 'Finished');
    $('glh-status').textContent = `${phase} | Deck: ${state.deck.length}/32 | Mana: ${state.player.mana}`;
    $('player-hp').textContent = state.player.hp;
    flashHp('player', $('player-hp'));
    $('player-stats').textContent = `ATK ${state.stats.player.atk} | DEF ${state.stats.player.def} | Thorns ${state.stats.player.thorns}`;
    $('player-mana').textContent = state.player.mana;
    $('cpu-hp').textContent = state.cpu.hp;
    flashHp('cpu', $('cpu-hp'));
    $('cpu-stats').textContent = `ATK ${state.stats.cpu.atk} | DEF ${state.stats.cpu.def} | Thorns ${state.stats.cpu.thorns}`;
    $('cpu-hand-count').textContent = state.cpu.hand.length;
    $('cpu-api-info').textContent = state.apiInfo;

    $('cpu-table-count').textContent = `${state.cpu.table.length}/${MAX_TABLE}`;
    $('cpu-table').innerHTML = state.cpu.table.map(c => cardHtml(c, false)).join('');

    $('player-table-count').textContent = `${state.player.table.length}/${MAX_TABLE}`;
    $('player-table').innerHTML = state.player.table.map(c => cardHtml(c, false)).join('');

    $('player-hand-count').textContent = state.player.hand.length;
    const isMull = state.status === 'mulligan';
    $('player-hand').innerHTML = state.player.hand.map(c => cardHtml(c, !busy && (isMull || state.status === 'active'), isMull)).join('');

    $('player-hand').querySelectorAll('[data-id]').forEach(el => {
      el.addEventListener('click', () => {
        if (busy) return;
        const id = el.getAttribute('data-id');
        if (state.status === 'mulligan') {
          const idx = mulliganIds.indexOf(id);
          if (idx >= 0) mulliganIds.splice(idx, 1);
          else if (mulliganIds.length < 2) mulliganIds.push(id);
          render();
          return;
        }
        if (state.status !== 'active') return;
        const idx = selectedIds.indexOf(id);
        if (idx >= 0) {
          selectedIds.splice(idx, 1);
        } else {
          const cap = Math.min(MAX_PLAY, MAX_TABLE - state.player.table.length);
          if (cap <= 0) return alert('Table is full (8/8).');
          const card = state.player.hand.find(c => c.id === id);
          if (!card || card.cost > state.player.mana) return;
          if (selectedIds.length >= cap) selectedIds.shift();
          selectedIds.push(id);
        }
        render();
      });
    });

    $('glh-log').innerHTML = (state.log || []).map(line => `<div>• ${esc(line)}</div>`).join('');

    if (state.status === 'finished') {
      $('glh-banner').style.display = 'block';
      $('glh-banner').textContent = state.winner === 'draw' ? 'Draw!' : `Winner: ${state.winner.toUpperCase()}`;
    } else {
      $('glh-banner').style.display = 'none';
    }

    $('btn-new-game').disabled = busy;
    $('btn-mulligan').style.display = state.status === 'mulligan' ? 'inline-block' : 'none';
    $('btn-mulligan').textContent = `Mulligan (${mulliganIds.length}/2)`;
    $('btn-mulligan').disabled = busy;

    $('btn-play-turn').style.display = state.status === 'mulligan' ? 'none' : 'inline-block';
    $('btn-play-turn').disabled = busy || state.status !== 'active';
    $('btn-play-turn').textContent = busy ? 'Resolving…' : `Play Turn (${selectedIds.length}/2)`;
  }

  function doMulligan() {
    if (state.status !== 'mulligan' || busy) return;
    for (const id of mulliganIds) {
      const idx = state.player.hand.findIndex(c => c.id === id);
      if (idx >= 0) {
        const [c] = state.player.hand.splice(idx, 1);
        state.deck.push(c);
      }
    }
    state.deck = shuffle(state.deck);
    draw('player', mulliganIds.length);
    mulliganIds = [];
    state.status = 'active';
    state.log.unshift('Mulligan complete. Your turn.');
    save();
    render();
  }

  async function playTurn() {
    if (busy || state.status !== 'active') return;
    busy = true;
    render();

    // mana gain
    state.player.mana = Math.min(MAX_MANA, state.player.mana + 1);

    draw('player', DRAW_COUNT);
    const pPlayed = deploy('player', selectedIds);

    draw('cpu', DRAW_COUNT);
    const maxCpuPick = Math.min(MAX_PLAY, MAX_TABLE - state.cpu.table.length, state.cpu.hand.length);
    const cpuChoice = await pickCpuCards(maxCpuPick);
    const cPlayed = deploy('cpu', cpuChoice.ids);

    resolveBoard();
    state.apiInfo = `8-Bit: ${cpuChoice.info}`;
    state.log.unshift(`Turn ${state.turn} — Player: ${pPlayed.map(c => c.name).join(', ') || 'none'} | CPU: ${cPlayed.map(c => c.name).join(', ') || 'none'}`);
    state.turn += 1;
    selectedIds = [];
    busy = false;
    save();
    render();
  }

  $('btn-new-game').addEventListener('click', newGame);
  $('btn-mulligan').addEventListener('click', doMulligan);
  $('btn-play-turn').addEventListener('click', playTurn);

  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
    if (saved && saved.player && saved.cpu && Array.isArray(saved.deck)) {
      state = saved;
      prevHp = { player: state.player.hp, cpu: state.cpu.hp };
      render();
      return;
    }
  } catch (_) {}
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
