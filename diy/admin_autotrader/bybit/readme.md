Bybit AutoTrader Engine — Short README

/diy/admin_autotrader/bybit/engine.php is the admin-only backend controller for the Bybit Spot AutoTrader. It handles settings, the start/stop switch, one-cycle execution, and status JSON. The Bybit dashboard (/diy/admin_autotrader/bybit/) calls it.

Requirements

· PHP 8.1+ (uses never, str_contains, mb_substr)
· MySQL/MariaDB with GET_LOCK() (user locks)
· includes/reusable.php (provides $conn mysqli + session/auth) — missing → HTTP 500
· includes/settings_global.php
· bybit.php providing BybitClient with ping(), tickerPrice(), exchangeInfo(), account(), placeMarketOrder()
· Admin + login session (enforced by cfc_page_init())
· $_SESSION['csrf_token'] for all POSTs

First run

at_tables() auto-creates three tables if missing:

· autotrader_settings — per-pair config + position state
· autotrader_trades — trade log (with raw JSON + fee info)
· autotrader_control — single-row engine switch (id=1)

Actions

Action Method Effect
save_settings POST Validates and saves up to 10 pairs (coins[]: symbol, enabled, sell_percent 0.10–100, rebuy_percent 0.10–100, budget_usdt 5–100000). Disables all previously enabled pairs first, then upserts. Redirects ?saved=1.
start POST Requires ≥1 enabled pair; sets running=1. Redirects ?started=1.
stop POST Sets running=0. Redirects ?stopped=1.
run_cycle POST Requires running=1. Pings Bybit, iterates enabled pairs, runs one trade decision per pair under a per-symbol lock. Returns JSON {ok, messages[], last_run_at}.
status GET Returns JSON {ok, control, settings[], trades[]} (last 50 trades).

Every POST is CSRF-checked (at_require_csrf()). Unknown actions throw → JSON 400 or redirect with ?error=.

Trading logic (per pair, per run_cycle)

1. Acquire GET_LOCK('at_<sha256(symbol) truncated>', 0); skip if another cycle holds it.
2. Fetch ticker + exchangeInfo; reject non-TRADING pairs or non-USDC quotes.
3. Flat (position_qty <= 0) → market BUY budget_usdt USDC.
4. Scale-in if price <= entry_price × (1 − rebuy_percent/100) → market BUY budget_usdt USDC; average entry_price and entry_quote_cost.
5. Scale-out if price >= entry_price × (1 + sell_percent/100) → market SELL up to budget_usdt worth (capped by free base balance and current position, floored to exchange step size); realised PnL booked; if position remains, entry_price becomes the last sell price so the next target is measured from there.
6. Otherwise hold and report the next buy/sell thresholds.

Orders must return FILLED. Fills are recorded in autotrader_trades with an embedded _fee_info block (api_commission, api_commission_asset, calc_fee_usdc_1pct, quote_amount). Per-pair errors are written to autotrader_settings.last_error (truncated to 1000 chars) and surfaced in the cycle's JSON messages; the lock is always released in finally.

Operational notes

· USDC-quoted spot only. Budget, percentages, and symbols are validated (^[A-Z0-9]{5,20}$).
· Defaults (AT_DEFAULT_PAIRS): BTCUSDC, ETHUSDC, SOLUSDC, XRPUSDC, ADAUSDC, DOGEUSDC, LINKUSDC, LTCUSDC, AVAXUSDC, BNBUSDC — constant only, not auto-seeded.
· No scheduler. Run cycles by POSTing action=run_cycle (e.g. from the dashboard or a cron that performs an authenticated POST with CSRF). The engine is web-admin-only and "never uses a live Bybit URL".
· Isolation. Bybit and MintMe autotraders keep separate tables and positions.
· Include mode. Define AT_INCLUDE_ONLY before require-ing this file to load the helper functions without rendering or executing actions.

Quick curl example (authenticated, CSRF required)

```bash
# status (GET)
curl -s -b cookies.txt "https://your-site/diy/admin_autotrader/bybit/engine.php?action=status"

# run one cycle (POST, needs csrf_token from session)
curl -s -b cookies.txt -X POST \
  -d "action=run_cycle&csrf_token=$CSRF" \
  "https://your-site/diy/admin_autotrader/bybit/engine.php"
```
