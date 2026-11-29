<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>CfCbazar – Sales</title>
<style>
  :root{
    --bg:#f5f7fa; --card:#fff; --line:#e3e8ef; --text:#1a2332;
    --muted:#6b7a90; --accent:#2563eb; --good:#059669;
  }
  *{box-sizing:border-box}
  body{margin:0;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
       background:var(--bg);color:var(--text);padding:24px}
  .wrap{max-width:1080px;margin:0 auto}
  h1{font-size:22px;margin:0 0 4px}
  .sub{color:var(--muted);font-size:13px;margin-bottom:20px}
  .bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:20px}
  select,button{font:inherit;padding:7px 12px;border:1px solid var(--line);
       border-radius:8px;background:#fff;cursor:pointer}
  button:hover{border-color:var(--accent);color:var(--accent)}
  .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));
       gap:12px;margin-bottom:24px}
  .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px}
  .card .label{font-size:12px;text-transform:uppercase;letter-spacing:.04em;
       color:var(--muted);font-weight:600}
  .card .value{font-size:26px;font-weight:700;margin-top:6px}
  .card .value.none{color:var(--muted);font-weight:500;font-size:20px}
  .panel{background:var(--card);border:1px solid var(--line);border-radius:12px;
       padding:16px;margin-bottom:20px;overflow-x:auto}
  .panel h2{font-size:15px;margin:0 0 12px}
  table{width:100%;border-collapse:collapse;font-size:14px;min-width:520px}
  th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--line)}
  th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
  td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
  td.none,span.none{color:var(--muted);font-style:italic}
  tbody tr:last-child td{border-bottom:none}
  .sku{font-family:ui-monospace,monospace;font-size:12px;color:var(--muted)}
  .daily{display:flex;flex-direction:column;gap:6px}
  .day{display:grid;grid-template-columns:90px 1fr 70px;gap:10px;align-items:center;
       font-size:13px}
  .track{background:#eef2f7;border-radius:5px;height:16px;overflow:hidden}
  .fill{background:var(--accent);height:100%;border-radius:5px;min-width:2px}
  .empty{color:var(--muted);padding:24px;text-align:center}
  .note{background:#eef4ff;border:1px solid #c7d7fb;color:#274690;
       padding:10px 14px;border-radius:8px;font-size:13px;margin-bottom:18px}
</style>
</head>
<body>
<div class="wrap">
  <h1>CfCbazar – Sales</h1>
  <div class="sub" id="rangeLabel"></div>

  <div class="bar">
    <label for="days">Period</label>
    <select id="days">
      <option value="7" selected>Last 7 days</option>
      <option value="30">Last 30 days</option>
      <option value="90">Last 90 days</option>
      <option value="3650">All time</option>
    </select>
    <button id="reload">↻ Reload</button>
    <span class="sub" id="src" style="margin:0"></span>
  </div>

  <div class="note">Prices are not configured yet — price and total columns show <strong>none</strong>.</div>

  <div class="cards" id="cards"></div>

  <div class="panel">
    <h2>By product</h2>
    <div id="byProduct"></div>
  </div>

  <div class="panel">
    <h2>By day</h2>
    <div id="byDay" class="daily"></div>
  </div>
</div>

<script>
/* ============================================================
   1) PRICES — leave empty for now (shows "none").
      When ready:  const PRICES = { "1204": 4.99, "1240": 3.99, ... };
   ============================================================ */
const CURRENCY = "USD";
const PRICES = {};          // ← empty on purpose
const NO_PRICE = "none";    // what to show when a price is missing

/* ============================================================
   2) Fallback data used if completed_orders.json cannot be fetched
      (e.g. opened via file://). Paste the full JSON here.
   ============================================================ */
const EMBEDDED = {
  "12-34567-89012": {
    "order_id": "12-34567-89012",
    "sku": "EBOOK-001",
    "book_name": "CfCbazar Digital Guide",
    "download_link": "https://cfcbazar.42web.io/downloads/ebook_secure_link.pdf",
    "matched_by": "sku",
    "completed_at": "2025-01-15 12:34:56"
  },
  "12-34567-89013": {
    "order_id": "12-34567-89013",
    "sku": "EBOOK-002",
    "book_name": "Advanced Reselling Handbook",
    "download_link": "https://cfcbazar.42web.io/downloads/adv_reselling_2025.pdf",
    "matched_by": "sku",
    "completed_at": "2025-01-15 13:02:11"
  },
  "12-34567-89014": {
    "order_id": "12-34567-89014",
    "sku": "",
    "book_name": "CfCbazar Digital Guide",
    "download_link": "https://cfcbazar.42web.io/downloads/ebook_secure_link.pdf",
    "matched_by": "default",
    "completed_at": "2025-01-15 14:47:33"
  },
  "12-34567-89015": {
    "order_id": "12-34567-89015",
    "sku": "BUNDLE-3X",
    "book_name": "CfCbazar Complete Bundle (3 Guides)",
    "download_link": "https://cfcbazar.42web.io/downloads/bundle_3x.zip",
    "matched_by": "sku",
    "completed_at": "2025-01-15 18:12:09"
  },
  "12-34567-89016": {
    "order_id": "12-34567-89016",
    "sku": "UNKNOWN-OLD-SKU",
    "book_name": "CfCbazar Digital Guide",
    "download_link": "https://cfcbazar.42web.io/downloads/ebook_secure_link.pdf",
    "matched_by": "default",
    "completed_at": "2025-01-16 09:30:52"
  },
  "27-15334-95077": {
    "order_id": "27-15334-95077",
    "sku": "1204",
    "book_name": "14 Easy Beginner Recipes – 5 to 30 Min Quick Everyday Meals Printable PDF",
    "download_link": "https://drive.google.com/drive/folders/13c1IpX6eBqxaRJK9gihWYDS6dklg15xg?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-10-31 03:01:15"
  },
  "04-15382-21685": {
    "order_id": "04-15382-21685",
    "sku": "1240",
    "book_name": "Resume Templates",
    "download_link": "https://drive.google.com/drive/folders/1-tmbVv1cDlCXXuvx1Qv27JXAi2j9Y8Fw?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-01 04:19:54"
  },
  "19-15364-03110": {
    "order_id": "19-15364-03110",
    "sku": "1204",
    "book_name": "14 Easy Beginner Recipes – 5 to 30 Min Quick Everyday Meals Printable PDF",
    "download_link": "https://drive.google.com/drive/folders/13c1IpX6eBqxaRJK9gihWYDS6dklg15xg?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-05 18:01:03"
  },
  "14-15376-92856": {
    "order_id": "14-15376-92856",
    "sku": "1295",
    "book_name": "5 Editable Resume Templates PPTX PowerPoint/Canva | Modern CV Template Bundle",
    "download_link": "https://drive.google.com/drive/folders/1RijLW7VgVDSwPBQnT4IX1ptycDEhyrpx?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-05 18:01:04"
  },
  "06-15393-78542": {
    "order_id": "06-15393-78542",
    "sku": "1295",
    "book_name": "5 Editable Resume Templates PPTX PowerPoint/Canva | Modern CV Template Bundle",
    "download_link": "https://drive.google.com/drive/folders/1RijLW7VgVDSwPBQnT4IX1ptycDEhyrpx?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-05 18:01:06"
  },
  "05-15407-03640": {
    "order_id": "05-15407-03640",
    "sku": "12100",
    "book_name": "Daily Goal Tracker Focus Planner",
    "download_link": "https://drive.google.com/drive/folders/10l9dEbjetB26XOoG19J5bItdv3Wt6K_B?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-07 06:07:24"
  },
  "20-15378-48205": {
    "order_id": "20-15378-48205",
    "sku": "1252",
    "book_name": "Minimalist Line Art Wall Print",
    "download_link": "https://drive.google.com/drive/folders/1012KuGgDoF9bQjExbNUwAR2w34pK0NQq?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-07 09:55:20"
  },
  "18-15386-71019": {
    "order_id": "18-15386-71019",
    "sku": "1240",
    "book_name": "Resume Templates",
    "download_link": "https://drive.google.com/drive/folders/1-tmbVv1cDlCXXuvx1Qv27JXAi2j9Y8Fw?usp=drive_link",
    "matched_by": "sku",
    "completed_at": "2026-11-08 14:15:10"
  }
};

/* ============================================================
   3) Logic
   ============================================================ */
const $ = id => document.getElementById(id);
const money = n => (n === null || n === undefined || isNaN(n))
                  ? `<span class="none">${NO_PRICE}</span>`
                  : n.toLocaleString(undefined,{style:"currency",currency:CURRENCY});
const parseDate = s => new Date(String(s).replace(" ", "T"));
const dayKey = d => d.toISOString().slice(0,10);

let ALL = {};

async function loadData(){
  try{
    const res = await fetch("completed_orders.json", {cache:"no-store"});
    if(!res.ok) throw new Error("HTTP " + res.status);
    ALL = await res.json();
    $("src").textContent = "source: completed_orders.json";
  }catch(e){
    ALL = EMBEDDED;
    $("src").textContent = "source: embedded data";
    console.warn("completed_orders.json not loaded:", e.message);
  }
  render();
}

function windowDates(days){
  const end = new Date();
  const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - (days - 1));
  return {start, end};
}

function priceFor(sku){
  if(!sku) return null;
  return Object.prototype.hasOwnProperty.call(PRICES, sku) ? PRICES[sku] : null;
}

function render(){
  const days = Number($("days").value);
  const {start, end} = windowDates(days);

  // ---- filter + normalise ----
  const orders = Object.values(ALL)
    .map(o => {
      const sku = (o.sku || "").trim();
      return { ...o, sku: sku || "(none)", date: parseDate(o.completed_at), price: priceFor(sku) };
    })
    .filter(o => !isNaN(o.date) && o.date >= start && o.date <= end)
    .sort((a,b) => b.date - a.date);

  const hasAnyPrice = orders.some(o => o.price !== null);
  const revenue = hasAnyPrice
    ? orders.reduce((s,o) => s + (o.price || 0), 0)
    : null;
  const avg = (hasAnyPrice && orders.length)
    ? revenue / orders.length
    : null;

  // ---- header ----
  const fmt = d => d.toLocaleDateString(undefined,{day:"2-digit",month:"short",year:"numeric"});
  $("rangeLabel").textContent = `${fmt(start)} → ${fmt(end)}  ·  ${orders.length} order(s)`;

  // ---- summary cards ----
  $("cards").innerHTML = [
    ["Number of sales", orders.length, ""],
    ["Revenue",         revenue !== null ? money(revenue) : "none", revenue !== null ? "" : "none"],
    ["Average order",   avg     !== null ? money(avg)     : "none", avg     !== null ? "" : "none"],
    ["Unique products", new Set(orders.map(o => o.sku)).size, ""]
  ].map(([label, value, cls]) =>
    `<div class="card"><div class="label">${label}</div>
     <div class="value ${cls}">${value}</div></div>`
  ).join("");

  // ---- per product ----
  const groups = new Map();
  for(const o of orders){
    const g = groups.get(o.sku) || {
      sku:o.sku, name:o.book_name, price:o.price, qty:0, total:0, priced:0
    };
    g.qty += 1;
    if(o.price !== null){ g.total += o.price; g.priced += 1; }
    groups.set(o.sku, g);
  }
  const rows = [...groups.values()].sort((a,b) => b.qty - a.qty);

  $("byProduct").innerHTML = rows.length ? `
    <table>
      <thead><tr>
        <th>Product</th><th>SKU</th>
        <th class="num">Price</th><th class="num">Amount</th><th class="num">Total</th>
      </tr></thead>
      <tbody>
      ${rows.map(r => `
        <tr>
          <td>${r.name}</td>
          <td class="sku">${r.sku}</td>
          <td class="num">${money(r.price)}</td>
          <td class="num">${r.qty}</td>
          <td class="num">${r.priced ? money(r.total) : `<span class="none">${NO_PRICE}</span>`}</td>
        </tr>`).join("")}
      </tbody>
      <tfoot><tr>
        <th colspan="3">Total</th>
        <th class="num">${orders.length}</th>
        <th class="num">${hasAnyPrice ? money(revenue) : `<span class="none">${NO_PRICE}</span>`}</th>
      </tr></tfoot>
    </table>` : `<div class="empty">No sales in this period.</div>`;

  // ---- per day ----
  const perDay = new Map();
  for(const o of orders){
    const k = dayKey(o.date);
    perDay.set(k, (perDay.get(k) || 0) + 1);
  }
  const dayList = [...perDay.entries()].sort((a,b) => a[0] < b[0] ? 1 : -1);
  const max = Math.max(1, ...dayList.map(d => d[1]));

  $("byDay").innerHTML = dayList.length ? dayList.map(([k, n]) => `
    <div class="day">
      <span>${new Date(k + "T00:00:00").toLocaleDateString(undefined,
        {weekday:"short",day:"2-digit",month:"short"})}</span>
      <div class="track"><div class="fill" style="width:${(n/max*100).toFixed(1)}%"></div></div>
      <span class="num">${n} sale${n > 1 ? "s" : ""}</span>
    </div>`).join("") : `<div class="empty">No sales in this period.</div>`;
}

$("days").addEventListener("change", render);
$("reload").addEventListener("click", loadData);
loadData();
</script>
</body>
</html>