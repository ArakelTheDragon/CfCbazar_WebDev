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

$url        = 'diy/admin_b16/index.php';
$parent_url = 'diy';
$title      = 'admin_b16 Trainer — 16-Bit Tiny LLM';
$template   = 'Generic';
$meta_title = 'admin_b16 Trainer | CfCbazar DIY';
$meta_desc  = 'Train, inspect, retrain, and reset the 16-bit supervised model at /diy/admin_b16/api.php for GLH.';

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
    <p><strong>Endpoint:</strong> <code>https://cfcbazar.cloud-ip.cc/diy/admin_b16/api.php</code> (16-bit in &rarr; 16-bit out, GLH action = <code>((out_dec &amp; 0x7) % 6) + 1</code>)</p>

    <div class="info-card" style="margin-bottom:14px;">
      <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px;">
        <button type="button" id="btn-ping">Ping</button>
        <button type="button" id="btn-stats">Stats</button>
        <button type="button" id="btn-retrain">Retrain History</button>
        <button type="button" id="btn-reset" style="background:#ef4444;color:#fff;">Reset Model</button>
        <span id="status-badge" style="margin-left:auto;font-family:monospace;font-size:0.85rem;">Ready</span>
      </div>
      <div>
        <label for="api-key" style="display:block;font-size:0.85rem;margin-bottom:4px;">Optional <code>X-API-Key</code> (used if not already in an admin session; low 3 bits 6 &amp; 7 alias to actions 1 &amp; 2)</label>
        <input type="password" id="api-key" placeholder="APIMANAGEMENT key (optional if admin logged in)" style="width:100%;max-width:440px;padding:6px 10px;">
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px;margin-bottom:14px;">
      <div class="info-card">
        <h2>Single Sample: Predict / Learn</h2>
        <div style="margin-bottom:8px;">
          <label for="in-val" style="display:block;font-size:0.85rem;">16-Bit Input (<code>0x0000..0xFFFF</code>, 16-bit bin, or <code>0..65535</code>)</label>
          <input type="text" id="in-val" value="0x1001" style="width:100%;padding:6px 10px;font-family:monospace;">
        </div>
        <div style="margin-bottom:8px;">
          <label for="prev-tok" style="display:block;font-size:0.85rem;">Optional <code>prev_token</code> for Bigram Predict</label>
          <input type="text" id="prev-tok" placeholder="e.g. 0x0000 or leave blank" style="width:100%;padding:6px 10px;font-family:monospace;">
        </div>
        <div style="margin-bottom:10px;">
          <label for="out-val" style="display:block;font-size:0.85rem;">Target 16-Bit Output Token (for <code>learn</code>)</label>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
            <input type="text" id="out-val" value="0x0000" style="width:130px;padding:6px 10px;font-family:monospace;">
            <select id="action-preset" style="padding:6px 8px;">
              <option value="0x0000">Act 1: Attack (0x0000)</option>
              <option value="0x0001">Act 2: Defense (0x0001)</option>
              <option value="0x0002">Act 3: Regen (0x0002)</option>
              <option value="0x0003">Act 4: Damage (0x0003)</option>
              <option value="0x0004">Act 5: Play 2 (0x0004)</option>
              <option value="0x0005">Act 6: Save Mana (0x0005)</option>
            </select>
          </div>
        </div>
        <div style="margin-bottom:10px;">
          <label style="font-size:0.85rem;"><input type="checkbox" id="learn-overwrite"> Overwrite state votes on learn</label>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" id="btn-predict">Predict</button>
          <button type="button" id="btn-learn">Learn Sample</button>
        </div>
      </div>

      <div class="info-card">
        <h2>Batch Learn (JSON Samples)</h2>
        <div style="margin-bottom:8px;">
          <label style="font-size:0.85rem;"><input type="checkbox" id="batch-overwrite"> Overwrite state votes for submitted inputs</label>
        </div>
        <textarea id="batch-json" rows="9" style="width:100%;padding:8px;font-family:monospace;font-size:0.82rem;">[
  {"inputs":"0x1000","output":"0x0000"},
  {"inputs":"0x2000","output":"0x0001"},
  {"inputs":"0x3080","output":"0x0002"}
]</textarea>
        <div style="margin-top:8px;">
          <button type="button" id="btn-batch">Send Batch Learn</button>
        </div>
      </div>
    </div>

    <div class="info-card">
      <h2>Model Stats Summary</h2>
      <div id="stats-summary" style="font-family:monospace;font-size:0.85rem;margin-bottom:10px;">No stats loaded yet.</div>
      <h3>API Response</h3>
      <pre id="api-output" style="padding:10px;border-radius:6px;background:rgba(0,0,0,0.25);overflow-x:auto;font-size:0.82rem;max-height:320px;">Waiting for action...</pre>
    </div>
  </div>
</main>

<script>
(() => {
  const API_URL = '/diy/admin_b16/api.php';
  const KEY_STORAGE = 'cfcbazar_b16_api_key';
  const $ = id => document.getElementById(id);

  try {
    const savedKey = sessionStorage.getItem(KEY_STORAGE);
    if (savedKey) $('api-key').value = savedKey;
  } catch (_) {}

  $('api-key').addEventListener('input', () => {
    try { sessionStorage.setItem(KEY_STORAGE, $('api-key').value.trim()); } catch (_) {}
  });

  $('action-preset').addEventListener('change', () => {
    $('out-val').value = $('action-preset').value;
  });

  function setStatus(msg) {
    $('status-badge').textContent = msg;
  }

  function showJson(obj) {
    $('api-output').textContent = JSON.stringify(obj, null, 2);
  }

  async function callApi(payload) {
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    };
    const key = $('api-key').value.trim();
    if (key) headers['X-API-Key'] = key;

    setStatus(`Calling ${payload.action}...`);
    const res = await fetch(API_URL, {
      method: 'POST',
      headers,
      body: JSON.stringify(payload)
    });
    const text = await res.text();
    let data;
    try {
      data = JSON.parse(text);
    } catch (_) {
      data = { success: false, http_status: res.status, raw: text };
    }
    setStatus(`${payload.action} -> HTTP ${res.status}`);
    showJson(data);
    return data;
  }

  async function loadStats() {
    const data = await callApi({ action: 'stats' });
    if (data && data.success && data.stats) {
      const st = data.stats;
      $('stats-summary').textContent =
        `states=${st.learned_states}/${st.possible_states} (${st.coverage_percent}%) | transitions=${st.transitions} | vocab=${st.vocab_size} | updates=${st.total_updates} | history=${st.history_samples}`;
    }
  }

  $('btn-ping').onclick = () => callApi({ action: 'ping' });
  $('btn-stats').onclick = loadStats;

  $('btn-predict').onclick = () => {
    const payload = {
      action: 'predict',
      inputs: $('in-val').value.trim()
    };
    const prev = $('prev-tok').value.trim();
    if (prev !== '') payload.prev_token = prev;
    callApi(payload);
  };

  $('btn-learn').onclick = async () => {
    await callApi({
      action: 'learn',
      inputs: $('in-val').value.trim(),
      output: $('out-val').value.trim(),
      overwrite: $('learn-overwrite').checked
    });
    await loadStats();
  };

  $('btn-batch').onclick = async () => {
    let samples;
    try {
      samples = JSON.parse($('batch-json').value);
    } catch (err) {
      showJson({ success: false, error: 'Invalid JSON in batch box: ' + err.message });
      return;
    }
    await callApi({
      action: 'batch_learn',
      samples,
      overwrite: $('batch-overwrite').checked
    });
    await loadStats();
  };

  $('btn-retrain').onclick = async () => {
    await callApi({ action: 'retrain' });
    await loadStats();
  };

  $('btn-reset').onclick = async () => {
    if (!confirm('Reset model_b16.json, history_b16.json, and vocab_b16.json?')) return;
    await callApi({ action: 'reset' });
    await loadStats();
  };

  loadStats();
})();
</script>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_b16/index.php',
    'Source Code'
);
include_footer();
close_database();
