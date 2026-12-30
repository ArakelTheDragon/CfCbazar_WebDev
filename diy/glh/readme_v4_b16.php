Here is a clean, unified `readme.md` covering both `[https://cfcbazar.cloud-ip.cc/diy/admin_b16/](https://cfcbazar.cloud-ip.cc/diy/admin_b16/)` and `[https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php](https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php)`, keeping the model's exact behavior and dev-focused simplicity clear.

```markdown
# CfCbazar `admin_b16` & GLH v4 Dev (`v4_b16.php`)

This setup pairs a self-contained **16-bit (`int16`) supervised frequency/bigram model API** at `https://cfcbazar.cloud-ip.cc/diy/admin_b16/` with a stripped-down browser dev test page at `https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php`[cite: 4, 5].

---

## 1. Architecture Overview

- **16-Bit Model API:** `https://cfcbazar.cloud-ip.cc/diy/admin_b16/api.php`[cite: 4, 5]
- **Trainer / Inspector UI:** `https://cfcbazar.cloud-ip.cc/diy/admin_b16/index.php`
- **GLH v4 Dev Page:** `https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php`
- **Data Storage:** `/diy/admin_b16/data/` (`model_b16.json`, `history_b16.json`, `vocab_b16.json`, `model.lock`)[cite: 4, 5]

`admin_b16` is a supervised vote + bigram + unigram counter over 16-bit unsigned values (`0..65535`) with `int16` clamping (`-32768..32767`) — not a transformer and not reinforcement learning[cite: 4, 5]. `v4_b16.php` is a minimal dev harness with no fallbacks or complex guards, calling `predict` once per turn[cite: 4].

---

## 2. File Layout

```text
/diy/
  admin_b16/
    api.php                 16-bit in / 16-bit out model endpoint
    index.php               Web UI for ping, stats, predict, learn, batch_learn, retrain, reset
    readme.md               This documentation
    data/
      model_b16.json        Per-state vote counts, bigram transitions, last_token
      history_b16.json      Recorded training samples (capped at 20,000)
      vocab_b16.json        Token frequency prior
      model.lock            Exclusive flock() file
  glh/
    v4_b16.php              Minimal dev test page for GLH v4

```

---

## 3. `admin_b16` API & Trainer UI

All endpoints accept `POST` with a JSON body (`ping`, `stats`, and `predict` also accept `?action=...`).

### Actions & Access

* `ping` (public): Returns service status, `mode: "16in16out_llm"`, and `native_bits: 16`.


* `stats` (public): Reports `learned_states`, `coverage_percent`, `transitions`, `vocab_size`, `total_updates`, and `history_samples`.


* `predict` (public): Takes a 16-bit `inputs` value (`0x0000..0xFFFF`, 1–4 hex chars, 16-bit binary string, or integer `0..65535`) and optional `prev_token`, returning `out_bits`, `out_hex`, `out_dec`, `action` (`1..6`), `match_type` (`exact`, `bigram`, `unigram`, `untrained`), `confidence`, and `ambiguous`.


* `learn` (admin session or `X-API-Key`): Trains one `(inputs, output)` pair and updates state votes, bigram transitions, and vocabulary counts.


* `batch_learn` (admin session or `X-API-Key`): Trains `1..500` samples with optional `overwrite` flag (`false` accumulates votes; `true` resets votes for each input to `{output: 1}`).


* `retrain` (admin session or `X-API-Key`): Replays `history_b16.json` onto a fresh model and reports `retrained_from` and `skipped_rows`.


* `reset` (admin session or `X-API-Key`): Clears `model_b16.json`, `history_b16.json`, and `vocab_b16.json`.



### 16-Bit Token to GLH Action Mapping

Actions `1..6` come from the low 3 bits of the 16-bit output token via `((v & 0x7) % 6) + 1`:

| Action | Low 3 Bits | Example Token |
| --- | --- | --- |
| `1` | `0b000` | `0x0000` |
| `2` | `0b001` | `0x0001` |
| `3` | `0b010` | `0x0002` |
| `4` | `0b011` | `0x0003` |
| `5` | `0b100` | `0x0004` |
| `6` | `0b101` | `0x0005` |

Low 3-bit values `6` (`0b110`) and `7` (`0b111`) alias to actions `1` and `2` under `% 6 + 1`, so stick to `0..5` in the low 3 bits when authoring training samples.

---

## 4. GLH v4 Dev Page (`https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php`)

* **Match setup:** Starts a 32-card shuffled deck with 5 starting cards per side (player and CPU), 8-card table cap per side, 1 card drawn per turn, and up to 2 player cards selectable per turn.
* **API call per turn:** Encodes table counts, low-HP flags, and turn number into a 16-bit string and posts `{ "action": "predict", "inputs": "<16-bit>", "prev_token": prevToken }` to `/diy/admin_b16/api.php`.


* **Dev behavior:** Displays the raw JSON response, advances `prev_token` from `data.out_dec`, plays CPU cards based on `data.action`, and applies simple turn damage without retry or fallback logic.



---

## 5. Quick Dev Workflow

1. Open `https://cfcbazar.cloud-ip.cc/diy/admin_b16/index.php` and click **Ping** and **Stats** to confirm `/diy/admin_b16/data/` is writable.
2. Enter an `X-API-Key` (if not already authenticated as admin), train one or more `(inputs, output)` samples via **Learn Sample** or **Send Batch Learn**, and test **Predict** with and without `prev_token`.


3. Open `https://cfcbazar.cloud-ip.cc/diy/glh/v4_b16.php`, select up to 2 cards from your hand, click **Play Turn**, and inspect the returned `action`, `match_type`, and `out_dec` in the API readout and turn log.



```

```
