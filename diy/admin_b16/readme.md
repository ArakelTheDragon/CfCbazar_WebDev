# `/diy/admin_b16/readme.md`

```markdown
# CfCbazar 16-bit Tiny LLM — `admin_b16`

A self-contained 16-bit language model API used as the CPU brain for
**GLH v3** (`/diy/glh/index.php`). No sidecar, no FFI, no external
inference server — `api.php` **is** the model. It learns from GLH
gameplay traces via explicit `learn` / `batch_learn` / `retrain` calls.

- **Endpoint:** `/diy/admin_b16/api.php`
- **Native type:** 16-bit signed integers (`int16`, range `-32768..32767`)
- **Contract:** one 16-bit input → one 16-bit output (16-in / 16-out)
- **Consumer:** `/diy/glh/index.php` calls `predict` once per CPU turn
- **Storage:** flat JSON files under `/diy/admin_b16/data/`

---

## 1. What this actually is

This is a **supervised 16-bit bigram language model** over GLH
situations, not a transformer. Be honest about that in the demo.

| It learns | It does not learn |
|---|---|
| A vote table: for each exact 16-bit input, the most frequent output token. | Partial input matches — `predict` is exact-only for the state table (no nearest-neighbor branch, unlike `admin_b8`). |
| A bigram table: for each output token, which token followed it. Used when the input is unseen but `prev_token` was supplied. | Long-range dependencies. It sees exactly one previous token. |
| A unigram prior: the most frequent token overall. Used when both the state and the bigram miss. | Reward. There is no Q-learning, no policy gradient. "Training" is supervised frequency counting. |
| Nothing automatically — you must call `learn`, `batch_learn`, or `retrain`. | Self-play. The endpoint never calls itself. |

The 16-bit width is the model's **native type**, not a quantization
afterthought. Every weight, vote, transition count, and token is stored
and clamped to `int16`. `?action=stats` reports `native_bits: 16`. There
is no 8-bit path, no `q4`/`q8`/`int8` fallback, no float weights.

---

## 2. File layout

```
/diy/
  admin_b8/
    api.php                     existing 8-bit classifier (unchanged, separate)
  admin_b16/
    api.php                     this endpoint
    readme.md                   this file
    data/                       created on first request
      model_b16.json            vote table + bigram transitions
      history_b16.json          append-only training samples
      vocab_b16.json            unigram prior
      model.lock                flock() target
  glh/
    index.php                   GLH v3, calls admin_b16/api.php
```

Permissions: `data/` must be writable by the PHP user. Files are written
atomically (`tmp` + `rename`) and `chmod 0640`. If `data/` is not
writable, every write action returns HTTP 500 and the existing files are
left untouched (invalid JSON is detected and refused, never overwritten).

---

## 3. Actions

All actions are `POST` with a JSON body. `ping`, `stats`, and `predict`
are public. `learn`, `batch_learn`, `retrain`, and `reset` require either
an admin session or the `X-API-Key` header matching `APIMANAGEMENT` from
`settings_global.php`.

| Action | Auth | Purpose |
|---|---|---|
| `ping` | none | Health check. Returns `mode: 16in16out_llm`, `native_bits: 16`. |
| `stats` | none | Coverage, transition count, vocab size, total updates. |
| `predict` | none | 16-bit input → 16-bit token → GLH action (1..6). |
| `learn` | admin / key | Train one sample. |
| `batch_learn` | admin / key | Train 1–500 samples. |
| `retrain` | admin / key | Replay `history_b16.json` on a fresh model. |
| `reset` | admin / key | Wipe model, history, and vocab. |

### 3.1 `predict`

```bash
curl -s -X POST https://your.site/diy/admin_b16/api.php \
  -H 'Content-Type: application/json' \
  -d '{"action":"predict","inputs":"1011001010100101","prev_token":null}'
```

Accepted `inputs` formats: 16-char binary string, `0x0000..0xFFFF`,
1–4 hex chars, or integer `0..65535`. `prev_token` is optional; it is the
`out_dec` returned by the previous `predict` on the same side. GLH sends
it automatically via `state.lastCpuToken`.

Response fields: `success`, `in_bits`, `in_hex`, `in_dec`, `out_bits`,
`out_hex`, `out_dec`, `action`, `match_type`, `confidence`, `ambiguous`,
`source`. `match_type` is one of `exact`, `bigram`, `unigram`,
`untrained`. `source` is one of `state`, `transition`, `vocab`,
`default`.

### 3.2 `learn`

```bash
curl -s -X POST https://your.site/diy/admin_b16/api.php \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: YOUR_APIMANAGEMENT_VALUE' \
  -d '{"action":"learn","inputs":"1011001010100101","output":"0x0005"}'
```

### 3.3 `batch_learn`

```bash
curl -s -X POST https://your.site/diy/admin_b16/api.php \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: YOUR_APIMANAGEMENT_VALUE' \
  -d '{
    "action": "batch_learn",
    "overwrite": false,
    "samples": [
      {"inputs":"1011001010100101","output":"0x0005"},
      {"inputs":"0000000000000001","output":"0x0000"},
      {"inputs":"1111111111111111","output":"0x0002"}
    ]
  }'
```

`overwrite: false` (default) accumulates votes — last-seen does not win,
majority does. `overwrite: true` resets the vote table for each input to
`{output: 1}` before recording, so the last submission wins.

### 3.4 `retrain`

```bash
curl -s -X POST https://your.site/diy/admin_b16/api.php \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: YOUR_APIMANAGEMENT_VALUE' \
  -d '{"action":"retrain"}'
```

Replays every row in `history_b16.json` through `b16_train()` on a fresh
model. The vote table is order-independent (it is a count). The bigram
table is order-dependent (`last_token` carries across samples), so replay
order matters for `transitions` — the endpoint preserves insertion order,
so the result is reproducible.

### 3.5 `reset`

```bash
curl -s -X POST https://your.site/diy/admin_b16/api.php \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: YOUR_APIMANAGEMENT_VALUE' \
  -d '{"action":"reset"}'
```

Wipes `model_b16.json`, `history_b16.json`, `vocab_b16.json` back to
`b16_defaults()`. Irreversible.

---

## 4. Token ↔ action mapping

`b16_token(v)` computes the GLH action from the low 3 bits of the 16-bit
token:

```
action = ((v & 0x7) % 6) + 1     // → 1..6
```

So to teach a specific action, pick a token whose low 3 bits are:

| GLH action | Meaning | Low 3 bits | Minimal token |
|---|---|---|---|
| 1 | Aggressive attack | `0b000` | `0x0000` |
| 2 | Defensive setup | `0b001` | `0x0001` |
| 3 | Regeneration | `0b010` | `0x0002` |
| 4 | Damage effect | `0b011` | `0x0003` |
| 5 | Play two cards | `0b100` | `0x0004` |
| 6 | Save mana | `0b101` | `0x0005` |

The high 13 bits are free. The bigram table uses them as distinct
symbols: `0x0000` and `0x0008` both decode to action 1, but the model
treats them as different tokens, which lets the transition table learn
"after action-1-variant-A, play action-5" separately from "after
action-1-variant-B, play action-3." Use distinct high bits if you want
the bigram layer to be more than a 6-state machine.

---

## 5. Training workflow

There are three ways to drive training. The model does **not** train
itself during play — GLH only calls `predict`. You must feed it samples.

### 5.1 Smoke test (manual `curl`)

1. Deploy `api.php`.
2. `?action=ping` → expect `"native_bits":16`.
3. `?action=learn` with one `(inputs, output)` pair.
4. `?action=stats` → `learned_states >= 1`, `total_updates >= 1`.
5. `?action=predict` with the same `inputs` → `match_type:"exact"`.

If step 5 returns `match_type:"untrained"`, the write failed silently
(check `data/` permissions and the PHP error log).

### 5.2 From real gameplay (the intended loop)

The GLH page ships with `predict` only. To turn on learning-from-play,
add three client-side pieces to `/diy/glh/index.php` (no PHP changes
needed):

**a. A bounded queue in `localStorage`.**

```js
const TRAIN_QUEUE_KEY = 'cfcbazar_glh_train_queue_v1';
function queueTrainingSample(bits, action, outcome) {
  const q = JSON.parse(localStorage.getItem(TRAIN_QUEUE_KEY) || '[]');
  q.push({ inputs: bits, action, outcome, at: Date.now() });
  localStorage.setItem(TRAIN_QUEUE_KEY, JSON.stringify(q.slice(-500)));
}
```

**b. Record the situation each CPU turn, in `playTurn` after
`pickCpuCards()` resolves.**

```js
const cpuBits = encodeSituation();
const cpuAction = Number((cpuChoice.info.match(/→ (\d)/) || [])[1]) || 1;
queueTrainingSample(cpuBits, cpuAction, 'ongoing');
```

**c. Resolve outcomes at the end of `resolveBoard()`.**

```js
if (state.status === 'finished') {
  const q = JSON.parse(localStorage.getItem(TRAIN_QUEUE_KEY) || '[]');
  for (const s of q) if (s.outcome === 'ongoing')
    s.outcome = state.winner === 'cpu' ? 'win'
              : state.winner === 'draw' ? 'draw' : 'lose';
  localStorage.setItem(TRAIN_QUEUE_KEY, JSON.stringify(q));
}
```

**d. Flush the queue to the API.** Only wins are uploaded by default.
With `overwrite: false`, each `learn` increments a vote; submitting
losses would teach the model that losing moves are also good, because
the vote table has no reward signal — only frequency.

```js
const ACTION_TOKEN = { 1: 0x0000, 2: 0x0001, 3: 0x0002,
                       4: 0x0003, 5: 0x0004, 6: 0x0005 };

async function flushTrainingQueue() {
  const q = JSON.parse(localStorage.getItem(TRAIN_QUEUE_KEY) || '[]');
  const useful = q.filter(s => s.outcome === 'win');
  if (!useful.length) return console.log('nothing to train');
  const samples = useful.map(s => ({
    inputs: s.inputs,
    output: '0x' + ACTION_TOKEN[s.action].toString(16).padStart(4, '0').toUpperCase()
  }));
  const res = await fetch('/diy/admin_b16/api.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'batch_learn', samples, overwrite: false })
  });
  const data = await res.json();
  console.log('trained', data);
  if (data.success) localStorage.removeItem(TRAIN_QUEUE_KEY);
}
```

Call `flushTrainingQueue()` from the DevTools console after a few
matches, or wire it to a toolbar button. There is no automatic upload.

### 5.3 Minimum viable training run

1. Deploy `/diy/admin_b16/api.php`, confirm `?action=ping`.
2. Play ~20 matches with the queue wiring from 5.2.
3. DevTools: `flushTrainingQueue()`. Expect
   `{trained_count: N, learned_states: …}`.
4. `?action=stats` — `learned_states` and `transitions` non-zero.
5. `?action=predict` with a known input — `match_type:"exact"`.
6. Play again. `#cpu-api-info` shows `exact` or `bigram` instead of
   `untrained`, and `#cpu-engine` reads `16-bit LLM (server)`.

---

## 6. `predict` resolution order

`b16_predict($model, $vocab, $input, $prevToken)` tries, in order:

1. **Exact state** — `model.states["$input"]` exists → argmax of its
   `votes` map. `match_type: "exact"`, `source: "state"`.
2. **Bigram** — `prev_token` is provided and
   `model.transitions["$prevToken"]` exists → argmax of its `next` map.
   `match_type: "bigram"`, `source: "transition"`.
3. **Unigram** — `vocab.tokens` is non-empty → most frequent token
   overall. `match_type: "unigram"`, `source: "vocab"`.
4. **Untrained** — returns token `0x0000` (action 1), `confidence: 0.0`.
   `match_type: "untrained"`, `source: "default"`.

There is **no nearest-neighbor branch**. If you need one, it does not
exist yet — `admin_b8` has it, `admin_b16` does not.

---

## 7. Auth model

- **Read actions** (`ping`, `stats`, `predict`) are public. GLH calls
  `predict` unauthenticated, as intended.
- **Write actions** require either:
  - a valid admin session (the same `bootstrap()` /
    `checkSystemFlags()` / `enforce_https()` path as `admin_b8`), or
  - `X-API-Key: <APIMANAGEMENT>` where `APIMANAGEMENT` comes from
    `settings_global.php` and is compared with `hash_equals`.

If `reusable.php` is missing or the bootstrap functions are unavailable,
write actions fail closed with HTTP 401. Read actions still work.

The GLH page **does not** embed the API key. It only calls `predict`,
which is public. Training is an out-of-band operation (curl, admin UI, or
DevTools console with the key held by the operator).

---

## 8. Operational notes

- **Storage size.** `model_b16.json` grows with the number of distinct
  inputs seen, not with the number of samples. At 65,536 possible inputs
  and 6 possible outputs per input, the worst case is ~65k × ~120 bytes ≈
  8 MB. `history_b16.json` is capped at 20,000 samples; at ~150 bytes per
  sample that is ~3 MB. `vocab_b16.json` is bounded by the number of
  distinct tokens, at most 65,536 × ~80 bytes ≈ 5 MB.
- **Concurrency.** Every request takes an exclusive `flock()` on
  `data/model.lock` for the full read-modify-write cycle. Concurrent
  writes serialize; concurrent reads block behind a write. If lock
  acquisition fails, the endpoint returns HTTP 503 with `Retry shortly`.
- **Atomicity.** Writes go to `<file>.tmp.<random>` then `rename()`. A
  crash mid-write leaves the previous file intact. Invalid JSON in any
  data file is detected on load and refused (HTTP 500), never overwritten
  — repair or restore the file, do not "just delete it" unless you mean
  to reset.
- **No rate limiting.** The endpoint does not throttle. If you expose
  `predict` publicly and expect abuse, put a per-IP limiter in front of
  it (nginx `limit_req` or a small PHP counter). GLH itself calls once per
  turn, which is cheap.
- **No self-play.** The model never calls itself. Training is always an
  explicit external call.

---

## 9. Relationship to `admin_b8`

`/diy/admin_b8/api.php` is a separate, untouched 8-bit classifier with
nearest-neighbor matching. It is **not** called by GLH v3 anymore. The
two endpoints share no code, no storage, and no auth — they are
independent. Keep `admin_b8` deployed if other pages use it; it is not
part of the 16-bit LLM demo.

Differences worth knowing:

| | `admin_b8` | `admin_b16` |
|---|---|---|
| Native width | 8-bit | 16-bit |
| Input space | 256 | 65,536 |
| Exact match | yes | yes |
| Nearest neighbor | yes (Hamming ≤ 1) | **no** |
| Bigram transitions | no | yes |
| Unigram prior | no (uses character vocabulary only) | yes |
| Ambiguity detection | yes | yes (exact only) |
| Consumer | other pages | GLH v3 |

---

## 10. The honest claim

For the demo, say this:

> GLH v3's CPU is driven by a 16-bit supervised language model running
> entirely in PHP on the server. It learns a vote table over 65,536
> possible 16-bit situations and a bigram transition table over output
> tokens, from winning action traces uploaded after play. It is not a
> transformer and it does not use reinforcement learning; it is a
> frequency-counting LM with a learned next-token distribution. The
> 16-bit width is its native type, not a quantization.

If the demo requires "LLM" to mean *transformer*, this endpoint is not
that. The alternative is a `llama-server` FP16 sidecar (SmolLM2-135M-
Instruct-f16 or Qwen2.5-0.5B-Instruct-f16), which is a real transformer
but a larger deployment and not "our own" model in any training sense.
Pick one and state it plainly; do not call this a transformer.
```

That's the complete README. It documents what the endpoint actually does, including the parts that are easy to overclaim — no nearest-neighbor matching, no reward signal, no self-play, no transformer — so the demo survives scrutiny.
