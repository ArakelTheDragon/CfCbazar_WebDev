<?php
// /diy/admin_b16/index.php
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
require_once dirname(__DIR__, 2) . '/includes/tiny_model.php';

$url        = 'diy/admin_b16/index.php';
$parent_url = 'diy';
$title      = 'admin_b16 Trainer — 32-Byte Context Perceptron';
$template   = 'Generic';
$meta_title = 'admin_b16 Trainer | CfCbazar DIY';
$meta_desc  = 'Train, predict and generate with the 32-byte-context perceptron at /diy/admin_b16/api.php.';

$full_url = build_full_url($url);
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
    <p>
      <strong>Endpoint:</strong>
      <code>https://cfcbazar.cloud-ip.cc/diy/admin_b16/api.php</code>
      &mdash; 32-byte context &rarr; 32-byte output, slot 31 = stop flag (<code>0xFF</code> = stop).
    </p>

    <div class="info-card" style="margin-bottom:14px;">
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;">
        <button type="button" id="btn-predict">Predict</button>
        <button type="button" id="btn-train">Train to target</button>
        <button type="button" id="btn-generate">Generate</button>
        <button type="button" id="btn-reset" style="background:#ef4444;color:#fff;">Reset Model</button>
        <span id="status-badge" style="margin-left:auto;font-family:monospace;font-size:0.85rem;">Ready</span>
      </div>
      <div>
        <label for="api-key" style="display:block;font-size:0.85rem;margin-bottom:4px;">
          Optional <code>X-API-Key</code> (used if the API requires one)
        </label>
        <input type="password" id="api-key" placeholder="APIMANAGEMENT key (optional)"
               style="width:100%;max-width:440px;padding:6px 10px;">
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px;margin-bottom:14px;">
      <div class="info-card">
        <h2>Context (up to 32 bytes)</h2>
        <textarea id="ctx-text" rows="4"
                  placeholder="0x00 0x00 0x00 ... (space / comma separated; zero-padded)"
                  style="width:100%;padding:8px;font-family:monospace;font-size:0.82rem;">0x01 0x02 0x03</textarea>
        <div style="margin-top:8px;font-size:0.78rem;color:#8b949e;">
          Fewer than 32 tokens &rarr; zero-padded to 32. Hex (<code>0x</code>) or decimal per token.
        </div>
      </div>

      <div class="info-card">
        <h2>Training target (32 bytes)</h2>
        <textarea id="target-text" rows="4"
                  placeholder="0xAA 0xAE stop"
                  style="width:100%;padding:8px;font-family:monospace;font-size:0.82rem;">0xAA 0xAE stop</textarea>
        <div style="margin-top:8px;font-size:0.78rem;color:#8b949e;">
          Payload bytes, then <code>stop</code> (= slot 31 <code>0xFF</code>) or <code>continue</code> (= slot 31 <code>0x00</code>).
        </div>
      </div>
    </div>

    <div class="info-card" style="margin-bottom:14px;">
      <h2>Training &amp; generation settings</h2>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;">
        <div>
          <label for="epochs" style="display:block;font-size:0.85rem;">Epochs (max)</label>
          <input type="number" id="epochs" min="1" max="5000" value="40"
                 style="width:100%;padding:6px 10px;">
        </div>
        <div>
          <label for="lr" style="display:block;font-size:0.85rem;">Learning rate</label>
          <input type="number" id="lr" min="0.0001" max="5" step="0.01" value="0.35"
                 style="width:100%;padding:6px 10px;">
        </div>
        <div>
          <label for="max-steps" style="display:block;font-size:0.85rem;">Max gen steps</label>
          <input type="number" id="max-steps" min="1" max="256" value="32"
                 style="width:100%;padding:6px 10px;">
        </div>
        <div>
          <label style="display:block;font-size:0.85rem;">&nbsp;</label>
          <label style="font-size:0.85rem;">
            <input type="checkbox" id="include-frames"> Include per-frame data
          </label>
        </div>
      </div>
    </div>

    <div class="info-card" style="margin-bottom:14px;">
      <h2>Last prediction</h2>
      <div id="prediction-meta" style="font-family:monospace;font-size:0.85rem;margin-bottom:10px;">
        No prediction yet.
      </div>
      <div id="prediction-grid"
           style="display:grid;grid-template-columns:repeat(8,1fr);gap:6px;"></div>
    </div>

    <div class="info-card" style="margin-bottom:14px;">
      <h2>Last generation</h2>
      <div id="generation-meta" style="font-family:monospace;font-size:0.85rem;margin-bottom:10px;">
        No generation yet.
      </div>
      <pre id="generation-output"
           style="padding:10px;border-radius:6px;background:rgba(0,0,0,0.25);overflow-x:auto;font-size:0.85rem;max-height:200px;">—</pre>
    </div>

    <div class="info-card">
      <h2>Raw API response</h2>
      <pre id="api-output"
           style="padding:10px;border-radius:6px;background:rgba(0,0,0,0.25);overflow-x:auto;font-size:0.82rem;max-height:320px;">Waiting for action...</pre>
    </div>
  </div>
</main>

<script>
(() => {
  const API_URL = '/diy/admin_b16/api.php';
  const KEY_STORAGE = 'cfcbazar_b16_api_key';
  const $ = id => document.getElementById(id);

  // -------- API key persistence --------
  try {
    const savedKey = sessionStorage.getItem(KEY_STORAGE);
    if (savedKey) $('api-key').value = savedKey;
  } catch (_) {}
  $('api-key').addEventListener('input', () => {
    try { sessionStorage.setItem(KEY_STORAGE, $('api-key').value.trim()); } catch (_) {}
  });

  // -------- status / raw output --------
  function setStatus(msg) { $('status-badge').textContent = msg; }
  function showJson(obj) {
    $('api-output').textContent = JSON.stringify(obj, null, 2);
  }

  // -------- parsing helpers (text -> bytes) --------
  function parseToken(tok) {
    const t = tok.trim();
    if (t === '') return null;
    if (/^0x/i.test(t))    return parseInt(t.slice(2), 16) & 0xFF;
    if (/[a-fA-F]/.test(t) && /^[0-9a-fA-F]+$/.test(t)) return parseInt(t, 16) & 0xFF;
    const n = parseInt(t, 10);
    return isNaN(n) ? 0 : (n & 0xFF);
  }

  function parseContext(text) {
    const parts = text.trim().split(/[\s,;]+/).filter(p => p !== '');
    const out = [];
    for (let i = 0; i < Math.min(parts.length, 32); i++) {
      const v = parseToken(parts[i]);
      if (v !== null) out.push(v);
    }
    return out;
  }

  function parseTarget(text) {
    const parts = text.trim().split(/[\s,;]+/).filter(p => p !== '');
    const out = new Array(32).fill(0);
    let i = 0;
    for (const p of parts) {
      if (p.toLowerCase() === 'stop')     { out[31] = 0xFF; break; }
      if (p.toLowerCase() === 'continue') { out[31] = 0x00; break; }
      if (i >= 32) break;
      const v = parseToken(p);
      if (v !== null) out[i++] = v;
    }
    return out;
  }

  // -------- API call --------
  async function callApi(payload) {
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    };
    const key = $('api-key').value.trim();
    if (key) headers['X-API-Key'] = key;

    setStatus(`Calling ${payload.action}...`);
    let res, text, data;
    try {
      res = await fetch(API_URL, {
        method: 'POST',
        headers,
        body: JSON.stringify(payload)
      });
      text = await res.text();
      try { data = JSON.parse(text); }
      catch (_) { data = { ok: false, http_status: res.status, raw: text }; }
    } catch (err) {
      data = { ok: false, error: 'network: ' + err.message };
    }
    setStatus(`${payload.action} → HTTP ${res ? res.status : '—'}`);
    showJson(data);
    return data;
  }

  // -------- render helpers --------
  function renderPrediction(pred) {
    const meta = $('prediction-meta');
    const grid = $('prediction-grid');
    grid.innerHTML = '';

    if (!pred || !Array.isArray(pred.bytes)) {
      meta.textContent = 'No prediction.';
      return;
    }

    meta.textContent =
      `stopped=${pred.stopped} · stop_flag=0x${pred.stop_flag.toString(16).padStart(2,'0').toUpperCase()} · next_byte=0x${pred.next_byte.toString(16).padStart(2,'0').toUpperCase()}`;

    pred.bytes.forEach((b, i) => {
      const div = document.createElement('div');
      const isStop = i === 31;
      const isNext = i === 0;
      div.style.cssText = [
        'position:relative',
        'background:#1c232c',
        'border:1px solid #2a3038',
        'border-radius:8px',
        'padding:10px 4px 8px',
        'text-align:center',
        'font-family:monospace',
        'font-size:0.82rem'
      ].join(';');
      if (isStop && pred.stopped) {
        div.style.borderColor = '#3fb950';
        div.style.background  = '#12241a';
      } else if (isStop) {
        div.style.borderColor = '#d29922';
        div.style.background  = '#241d0e';
      } else if (isNext) {
        div.style.borderColor = '#58a6ff';
        div.style.background  = '#0f1922';
      }
      div.innerHTML =
        `<span style="position:absolute;top:3px;left:5px;font-size:0.58rem;color:#8b949e;">${i}</span>` +
        `<div style="font-weight:600;letter-spacing:0.3px;">0x${b.toString(16).padStart(2,'0').toUpperCase()}</div>` +
        (isStop ? `<span style="position:absolute;bottom:3px;right:5px;font-size:0.5rem;color:#8b949e;text-transform:uppercase;">stop</span>` :
         isNext ? `<span style="position:absolute;bottom:3px;right:5px;font-size:0.5rem;color:#8b949e;text-transform:uppercase;">next</span>` : '');
      grid.appendChild(div);
    });
  }

  function renderGeneration(gen) {
    const meta = $('generation-meta');
    const out  = $('generation-output');
    if (!gen || !Array.isArray(gen.generated)) {
      meta.textContent = 'No generation.';
      out.textContent = '—';
      return;
    }
    meta.textContent =
      `steps=${gen.steps} · stopped=${gen.stopped} · bytes=${gen.generated.length}`;
    out.textContent = gen.generated.length
      ? gen.generated.map(b => '0x' + b.toString(16).padStart(2,'0').toUpperCase()).join(' ')
      : '(empty — model stopped at step 1)';
  }

  // -------- button handlers --------
  $('btn-predict').onclick = async () => {
    const data = await callApi({
      action:  'predict',
      context: parseContext($('ctx-text').value)
    });
    if (data && data.ok) renderPrediction(data);
  };

  $('btn-train').onclick = async () => {
    const data = await callApi({
      action:  'train',
      context: parseContext($('ctx-text').value),
      target:  parseTarget($('target-text').value),
      epochs:  parseInt($('epochs').value, 10) || 40,
      lr:      parseFloat($('lr').value) || 0.35
    });
    if (data && data.ok) {
      // refresh prediction after training
      const after = await callApi({
        action:  'predict',
        context: parseContext($('ctx-text').value)
      });
      if (after && after.ok) renderPrediction(after);
    }
  };

  $('btn-generate').onclick = async () => {
    const data = await callApi({
      action:         'generate',
      context:        parseContext($('ctx-text').value),
      max_steps:      parseInt($('max-steps').value, 10) || 32,
      include_frames: $('include-frames').checked
    });
    if (data && data.ok) renderGeneration(data);
  };

  $('btn-reset').onclick = async () => {
    if (!confirm('Reset weights_ctx32.json? The model will be untrained (all zeros).')) return;
    await callApi({ action: 'reset' });
    // clear client displays
    $('prediction-meta').textContent = 'No prediction yet.';
    $('prediction-grid').innerHTML = '';
    $('generation-meta').textContent = 'No generation yet.';
    $('generation-output').textContent = '—';
  };
})();
</script>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_b16/index.php',
    'Source Code'
);
include_footer();
close_database();