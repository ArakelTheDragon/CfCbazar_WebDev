# CfCbazar `admin_b16` — 16-Bit Model API & Trainer UI

Documentation for the 16-bit supervised frequency/bigram model endpoint at `https://cfcbazar.cloud-ip.cc/diy/admin_b16/api.php` and its browser trainer/inspector interface at `https://cfcbazar.cloud-ip.cc/diy/admin_b16/index.php`[cite: 4].

---

## 1. Overview

`admin_b16` is a self-contained 16-bit (`int16`, `-32768..32767`) supervised model written in PHP 8.1+ with flat JSON storage under `/diy/admin_b16/data/`[cite: 4]. It is a frequency and bigram transition model—not a transformer and not reinforcement learning[cite: 4].

- **API Endpoint:** `https://cfcbazar.cloud-ip.cc/diy/admin_b16/api.php`[cite: 4]
- **Trainer / Inspector UI:** `https://cfcbazar.cloud-ip.cc/diy/admin_b16/index.php`
- **Storage Directory:** `/diy/admin_b16/data/` (`model_b16.json`, `history_b16.json`, `vocab_b16.json`, `model.lock`)[cite: 4]

---

## 2. File Layout

```text
/diy/admin_b16/
  api.php             16-bit in / 16-bit out API endpoint
  index.php           Browser UI for testing, training, retraining, and resetting the model
  readme.md           This file
  data/
    model_b16.json    Exact-state vote counts, bigram transitions, and last_token
    history_b16.json  Recorded training samples (up to 20,000 entries)
    vocab_b16.json    Token frequency table used for unigram fallback
    model.lock        Exclusive flock() target for read-modify-write locking
```[cite: 4]

Ensure `/diy/admin_b16/data/` is writable by the PHP process[cite: 4]. Writes use temporary files plus `rename()` with `0640` permissions, and malformed JSON is refused rather than overwritten[cite: 4].

---

## 3. API Actions (`api.php`)

Requests use `POST` with a JSON body (`ping`, `stats`, and `predict` also accept `?action=...` query parameters)[cite: 4].

| Action | Auth | Description |
|---|---|---|
| `ping` | Public | Health check returning `mode: "16in16out_llm"` and `native_bits: 16` |
| `stats` | Public | Returns `learned_states`, `coverage_percent`, `transitions`, `vocab_size`, `total_updates`, and `history_samples` |
| `predict` | Public | Accepts 16-bit `inputs` and optional `prev_token`; returns `out_bits`, `out_hex`, `out_dec`, `action` (`1..6`), `match_type`, `confidence`, and `ambiguous` |
| `learn` | Admin / `X-API-Key` | Trains a single `(inputs, output)` sample with optional `overwrite` boolean |
| `batch_learn` | Admin / `X-API-Key` | Trains `1..500` samples from `samples` array with optional `overwrite` boolean |
| `retrain` | Admin / `X-API-Key` | Replays `history_b16.json` on a fresh model and reports `retrained_from` and `skipped_rows` |
| `reset` | Admin / `X-API-Key` | Resets `model_b16.json`, `history_b16.json`, and `vocab_b16.json` to defaults[cite: 4] |

### Accepted 16-Bit Input / Output Formats
- Integer `0..65535`
- 16-character binary string (`0` and `1`)
- Hex string (`0x0000..0xFFFF` or `1..4` hex digits)
- Decimal string (`0..65535`)

### Prediction Resolution Order
1. **Exact state (`match_type: "exact"`):** Highest-voted token for the exact 16-bit input[cite: 4].
2. **Bigram (`match_type: "bigram"`):** Next-token transition from `prev_token` when supplied[cite: 4].
3. **Unigram (`match_type: "unigram"`):** Most frequent token in `vocab_b16.json`[cite: 4].
4. **Untrained (`match_type: "untrained"`):** Defaults to token `0` (`0x0000`, action `1`, confidence `0.0`)[cite: 4].

### Action Head (`1..6`)
`api.php` derives `action` from the low 3 bits of the 16-bit output token via `((v & 0x7) % 6) + 1`[cite: 4]:

| Action | Low 3 Bits | Example Token |
|---|---|---|
| `1` | `0b000` | `0x0000` |
| `2` | `0b001` | `0x0001` |
| `3` | `0b010` | `0x0002` |
| `4` | `0b011` | `0x0003` |
| `5` | `0b100` | `0x0004` |
| `6` | `0b101` | `0x0005`[cite: 4]

Low 3-bit values `6` (`0b110`) and `7` (`0b111`) alias to actions `1` and `2` under `% 6 + 1`, so use `0..5` in the low 3 bits when creating training samples[cite: 4].

---

## 4. Trainer & Inspector UI (`index.php`)

`https://cfcbazar.cloud-ip.cc/diy/admin_b16/index.php` provides a browser control panel over `api.php`:

- **Toolbar controls:** Run **Ping**, **Stats**, **Retrain History**, and **Reset Model**, and view the live status badge.
- **Auth header input:** Enter an optional `X-API-Key` (saved in `sessionStorage` for the browser session) when calling write actions (`learn`, `batch_learn`, `retrain`, `reset`) outside an active admin session[cite: 4].
- **Single sample panel:** Test **Predict** (with optional `prev_token`) or **Learn Sample** using a target 16-bit token or quick action preset (`0x0000`–`0x0005`), with an optional overwrite toggle[cite: 4].
- **Batch learn panel:** Submit a JSON array of `{"inputs": ..., "output": ...}` objects with optional vote overwrite[cite: 4].
- **Output inspector:** Shows a concise model stats summary and pretty-printed JSON for the latest API response.
