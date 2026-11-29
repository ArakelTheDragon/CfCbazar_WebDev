<?php
/**
 * CfCbazar 8-Bit MCU Intelligence — 8-In / 8-Out Hex Simulator
 * File path: /diy/admin_8bit/esp.php
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$projectRoot  = dirname(__DIR__, 2);
$reusablePath = $projectRoot . '/includes/reusable.php';
$settingsPath = $projectRoot . '/includes/settings_global.php';

if (!is_file($reusablePath)) {
    http_response_code(500);
    die('Error: /includes/reusable.php library missing.');
}

require_once $reusablePath;
if (is_file($settingsPath)) {
    require_once $settingsPath;
}

if (function_exists('enforce_https') && function_exists('checkSystemFlags') && function_exists('bootstrap')) {
    $NEED_SESSION = true;
    $NEED_LOGIN   = true;
    $NEED_ADMIN   = true;
    $NEED_CART    = false;
    $IS_FRONTEND  = false;
    $IS_BACKEND   = true;

    enforce_https();
    checkSystemFlags();
    if (bootstrap() !== 0) {
        exit(1);
    }
}

$pageTitle = '8-Bit In / 8-Bit Out Simulator — CfCbazar';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
<style>
  :root {
    --bg: #0f172a;
    --panel: #1e293b;
    --panel-2: #0b1220;
    --border: #334155;
    --text: #f8fafc;
    --muted: #94a3b8;
    --accent: #38bdf8;
    --ok: #22c55e;
    --warn: #f59e0b;
    --err: #ef4444;
    --lcd-bg: #84a98c;
    --lcd-ink: #102416;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    padding: 1.5rem 1rem 3rem;
    font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
    background: var(--bg);
    color: var(--text);
  }
  .wrap { max-width: 860px; margin: 0 auto; }
  .header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.25rem;
  }
  .header h1 { margin: 0; font-size: 1.3rem; }
  .sub { color: var(--muted); font-size: 0.88rem; margin-top: 0.25rem; }
  .status-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.35rem 0.75rem;
    border-radius: 999px;
    background: var(--panel);
    border: 1px solid var(--border);
    font-size: 0.84rem;
  }
  .dot { width: 9px; height: 9px; border-radius: 50%; background: var(--warn); }
  .dot.online { background: var(--ok); }
  .dot.offline { background: var(--err); }

  .grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.25rem;
    margin-bottom: 1.25rem;
  }
  @media (max-width: 760px) { .grid { grid-template-columns: 1fr; } }

  .card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 1.2rem;
  }
  .card h2 { margin: 0 0 0.85rem; font-size: 1rem; }
  label { display: block; font-size: 0.8rem; color: var(--muted); margin-bottom: 0.35rem; }
  input[type="text"] {
    width: 100%;
    padding: 0.6rem 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 1rem;
  }
  .hex-box {
    max-width: 140px;
    font-size: 1.5rem !important;
    font-weight: 700;
    letter-spacing: 0.18em;
    text-align: center;
    text-transform: uppercase;
  }
  .meta {
    margin: 0.85rem 0 1rem;
    padding: 0.65rem 0.8rem;
    background: var(--panel-2);
    border: 1px solid var(--border);
    border-radius: 8px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.86rem;
    display: flex;
    flex-wrap: wrap;
    gap: 0.9rem;
  }
  .actions { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center; }
  button {
    padding: 0.55rem 0.95rem;
    border-radius: 8px;
    border: 1px solid transparent;
    background: var(--accent);
    color: #062033;
    font-weight: 700;
    font-size: 0.86rem;
    cursor: pointer;
  }
  button.secondary {
    background: var(--panel-2);
    color: var(--text);
    border-color: var(--border);
    font-weight: 600;
  }
  button.warn {
    background: rgba(245, 158, 11, 0.16);
    color: #fde68a;
    border-color: rgba(245, 158, 11, 0.45);
    font-weight: 600;
  }
  .lcd-bezel {
    background: #172554;
    border: 2px solid #1e3a8a;
    border-radius: 12px;
    padding: 0.85rem;
    margin-bottom: 0.85rem;
  }
  .lcd-screen {
    background: var(--lcd-bg);
    color: var(--lcd-ink);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    border-radius: 6px;
    padding: 0.75rem 0.9rem;
    box-shadow: inset 0 2px 8px rgba(0, 0, 0, 0.35);
    letter-spacing: 0.15em;
    font-size: 1.05rem;
    font-weight: 700;
    line-height: 1.65;
  }
  .lcd-row { white-space: pre; overflow: hidden; }
  .learn-row {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 0.65rem;
    align-items: end;
  }
  .log-box {
    background: var(--panel-2);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 0.75rem;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.8rem;
    color: #cbd5e1;
    max-height: 160px;
    overflow-y: auto;
    white-space: pre-wrap;
  }
  .err { color: #fca5a5; font-size: 0.85rem; margin-top: 0.5rem; }
  .ok  { color: #86efac; font-size: 0.85rem; margin-top: 0.5rem; }
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <div>
      <h1>8-Bit In / 8-Bit Out Simulator</h1>
      <div class="sub">1 byte in (<code>00</code>–<code>FF</code>) → <code>api.php</code> → 1 byte out (single char)</div>
    </div>
    <div class="status-pill">
      <span id="apiDot" class="dot"></span>
      <span id="apiStatusText">Checking API…</span>
    </div>
  </div>

  <div class="grid">
    <div class="card">
      <h2>8-Bit Input (Hex)</h2>
      <label for="inHex">Input Byte (00–FF)</label>
      <input id="inHex" class="hex-box" type="text" maxlength="2" value="00" autocomplete="off" spellcheck="false">

      <div class="meta">
        <div>Bin: <strong id="inBin">00000000</strong></div>
        <div>Dec: <strong id="inDec">0</strong></div>
      </div>

      <div class="actions">
        <button id="btnPredict" type="button">Predict (8-Bit Out)</button>
        <button id="btnZero" type="button" class="secondary">00</button>
        <label style="display:inline-flex;align-items:center;gap:0.35rem;margin:0;cursor:pointer;">
          <input id="autoSend" type="checkbox" checked> Auto
        </label>
      </div>
      <div id="errBox" class="err"></div>
    </div>

    <div class="card">
      <h2>8-Bit Output &amp; LCD 16×2</h2>
      <div class="lcd-bezel">
        <div class="lcd-screen">
          <div id="lcdRow1" class="lcd-row">                </div>
          <div id="lcdRow2" class="lcd-row">                </div>
        </div>
      </div>
      <div class="meta" style="margin:0;">
        <div>Out Hex: <strong id="outHex">0x00</strong></div>
        <div>Out Bin: <strong id="outBin">00000000</strong></div>
        <div>Char: <strong id="outChar">—</strong></div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom: 1.25rem;">
    <h2>Train Current Input → Single Char (1 Byte)</h2>
    <form id="learnForm" class="learn-row">
      <div>
        <label for="targetChar">Target Character (1 character)</label>
        <input id="targetChar" type="text" maxlength="1" placeholder="A">
      </div>
      <div>
        <button type="submit" class="warn">Learn</button>
      </div>
    </form>
    <div id="okBox" class="ok"></div>
  </div>

  <div class="card">
    <h2>Log</h2>
    <div id="logBox" class="log-box">Ready.</div>
  </div>
</div>

<script>
(() => {
  const API_URL = 'api.php';
  const BLANK_ROW = ' '.repeat(16);

  const inHexEl    = document.getElementById('inHex');
  const inBinEl    = document.getElementById('inBin');
  const inDecEl    = document.getElementById('inDec');
  const outHexEl   = document.getElementById('outHex');
  const outBinEl   = document.getElementById('outBin');
  const outCharEl  = document.getElementById('outChar');
  const lcdRow1El  = document.getElementById('lcdRow1');
  const lcdRow2El  = document.getElementById('lcdRow2');
  const errBoxEl   = document.getElementById('errBox');
  const okBoxEl    = document.getElementById('okBox');
  const logBoxEl   = document.getElementById('logBox');
  const autoSendEl = document.getElementById('autoSend');
  const apiDotEl   = document.getElementById('apiDot');
  const apiStatusEl= document.getElementById('apiStatusText');

  function log(msg) {
    const ts = new Date().toLocaleTimeString();
    logBoxEl.textContent = `[${ts}] ${msg}\n` + logBoxEl.textContent;
  }

  function clearLcd() {
    lcdRow1El.textContent = BLANK_ROW;
    lcdRow2El.textContent = BLANK_ROW;
  }

  function parseHex8(raw) {
    const clean = String(raw || '').trim().replace(/^0x/i, '').toUpperCase();
    if (!/^[0-9A-F]{1,2}$/.test(clean)) return null;
    const dec = parseInt(clean, 16);
    return {
      hex: dec.toString(16).toUpperCase().padStart(2, '0'),
      bin: dec.toString(2).padStart(8, '0'),
      dec,
    };
  }

  function renderOutput(data) {
    const outHex = String(data.out_hex || '00').toUpperCase().padStart(2, '0');
    const outDec = parseInt(outHex, 16) & 0xff;
    const outBin = String(data.out_bits || outDec.toString(2).padStart(8, '0')).padStart(8, '0');
    const printable = (outDec >= 0x20 && outDec <= 0x7E) ? String.fromCharCode(outDec) : '';

    outHexEl.textContent = '0x' + outHex;
    outBinEl.textContent = outBin;
    outCharEl.textContent = printable ? `'${printable}'` : '(none)';

    clearLcd();
    if (printable) {
      lcdRow1El.textContent = printable.padEnd(16, ' ');
    }
  }

  function syncInputView() {
    const p = parseHex8(inHexEl.value);
    if (!p) {
      inBinEl.textContent = '????????';
      inDecEl.textContent = '?';
      return null;
    }
    inBinEl.textContent = p.bin;
    inDecEl.textContent = String(p.dec);
    return p;
  }

  async function callApi(payload) {
    const res = await fetch(API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (!res.ok || data.success === false) {
      throw new Error(data.error || `HTTP ${res.status}`);
    }
    return data;
  }

  async function pingApi() {
    try {
      await callApi({ action: 'ping' });
      apiDotEl.className = 'dot online';
      apiStatusEl.textContent = 'API Online';
    } catch (err) {
      apiDotEl.className = 'dot offline';
      apiStatusEl.textContent = 'API Offline';
      log(`Ping failed: ${err.message}`);
    }
  }

  async function runPredict() {
    errBoxEl.textContent = '';
    const p = syncInputView();
    if (!p) {
      errBoxEl.textContent = 'Enter 00–FF hex.';
      return;
    }
    try {
      const data = await callApi({ action: 'predict', inputs: p.bin });
      renderOutput(data);
      log(`IN 0x${p.hex} (${p.bin}) -> OUT 0x${data.out_hex} (${data.out_bits}) char='${data.char || ''}' [${data.match_type}]`);
    } catch (err) {
      errBoxEl.textContent = err.message;
      clearLcd();
      log(`Predict error: ${err.message}`);
    }
  }

  inHexEl.addEventListener('input', () => {
    const p = syncInputView();
    if (p && autoSendEl.checked && inHexEl.value.trim().length === 2) {
      runPredict();
    }
  });

  document.getElementById('btnPredict').addEventListener('click', runPredict);
  document.getElementById('btnZero').addEventListener('click', () => {
    inHexEl.value = '00';
    syncInputView();
    if (autoSendEl.checked) runPredict();
  });

  document.getElementById('learnForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    okBoxEl.textContent = '';
    errBoxEl.textContent = '';

    const p = syncInputView();
    if (!p) {
      errBoxEl.textContent = 'Enter a valid 8-bit hex input (00–FF).';
      return;
    }
    const ch = document.getElementById('targetChar').value;
    if (!ch || ch.length !== 1) {
      errBoxEl.textContent = 'Enter a single character (1 char).';
      return;
    }

    try {
      const data = await callApi({ action: 'learn', inputs: p.bin, char: ch });
      okBoxEl.textContent = `Learned 0x${p.hex} -> '${ch}' (0x${data.out_hex} / ${data.out_bits})`;
      log(`Learned IN 0x${p.hex} -> '${ch}' (0x${data.out_hex})`);
      await runPredict();
    } catch (err) {
      errBoxEl.textContent = err.message;
      log(`Learn error: ${err.message}`);
    }
  });

  clearLcd();
  syncInputView();
  pingApi();
  runPredict();
})();
</script>
</body>
</html>
 