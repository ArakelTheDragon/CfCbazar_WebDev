# CfCbazar

PHP site: DIY tools, electronics guides, Sky fix articles, and browser games.
Point the host document root at this repo. How a page opens, the flags, the blocks, and GitHub sync are in ARCHITECTURE.md. Pages load the shared shell from `/assets/css/styles.css` and `/assets/js/scripts.js` (already in the repo). Keep those two paths at the site root.

Live copies: https://cfcbazar.cloud-ip.cc · https://cfcbazar.42web.io · https://cfcbazar.atwebpages.com · https://cc.free.bg

## What the server needs

- PHP 8.1+ with `mysqli`, `mbstring`, `json`, `session`, `fileinfo`, `curl`.
- MySQL or MariaDB. `config.php` always opens a connection, so every page below needs a database even if the tool itself does not query it.
- Apache (or nginx) with the repo as the web root. `.htaccess` blocks `/includes/` from the browser. Leave that block in place.
- PHP GD for `diy/photo-converter/`. Imagick is optional (SVG/TIFF). No Python, Node, Redis, or always-on worker is required for these pages.
- Writable by PHP: `diy/goal-tracker/data/`, `diy/mhr/data/`, `diy/photo/photos/`, `diy/mtool/messages.json`, `diy/numbers-lookup/numbers.json`, `diy/nutritions/nutrition.json`, `diy/search/` (`model.json`, `training_data.jsonl`).

No cron is required. `cron.php` only sends a test mail. `games/maze/` includes `cron_local.php`, which curls the Facebook autoposter and the eBay order job on the CfCbazar host. On your own host, delete that include unless you run those admin tools.

`composer.json` (`rubix/ml`) is not used by the pages in this list.

## Keys

`includes/secrets.php` is **not in this repo**. You make it. Pages never include it themselves. They include `includes/reusable.php`, which loads `config.php`, which loads `includes/secrets.php` and copies the constants into variables.

Create `/includes/secrets.php` (PHP 8 will fatal if a constant below is missing). Fill `DB_*`. Leave the rest as `''` unless that page needs them.

```php
<?php
declare(strict_types=1);
define('DB_HOST', 'localhost');
define('DB_USER', 'your_user');
define('DB_PASS', 'your_password');
define('DB_NAME', 'cfcbazar');
define('SMTP_HOST', '');
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('META_PRIVATE_KEY', '');
define('META_WALLET', '');
define('TOKEN_ADDRESS', '');
define('TOKEN_LOGIC_ADDRESS', '');
define('BSCSCAN_API_KEY', '');
define('MINTME_API_KEY', '');
define('MINTME_OAUTH_CLIENT_ID', '');
define('MINTME_OAUTH_CLIENT_SECRET', '');
define('MINTME_PRIVATE_KEY', '');
define('MINTME_WALLET', '');
define('OPENROUTER_API_KEY', '');
define('PAGE_ID', '');
define('PAGE_TOKEN', '');
define('API_VERSION', 'v19.0');
define('JSON_FILE', '');
define('API_KEY_SEARCH', '');
define('XAPIKEY', '');
define('XAPISECRET', '');
define('XACCESSTOKEN', '');
define('XACCESSTOKENSECRET', '');
define('OLLAMAKEY', '');
define('EBAYAPPID', '');
define('EBAYDEVID', '');
define('EBAYCERTID', '');
define('EBAYSIGNOLD', '');
define('EBAYSIGNNEW', '');
```

| Constant | Used by these pages | Where to get it |
|---|---|---|
| `DB_*` | Every page (via `config.php`) | Your host's MySQL. Create an empty database and a user. |
| `SMTP_*` | `contact.php` → `mail.php` | Your mail host (port 587, STARTTLS). Also install [PHPMailer](https://github.com/PHPMailer/PHPMailer) into `/PHPMailer/` — it is not shipped. Change the From address in `mail.php`. |
| `PAGE_ID`, `PAGE_TOKEN`, `API_VERSION` | Only if you keep `cron_local.php` (Facebook autoposter) | [developers.facebook.com](https://developers.facebook.com) — a Page access token. |
| `EBAYAPPID`, `EBAYDEVID`, `EBAYCERTID`, `EBAYSIGNOLD`, `EBAYSIGNNEW` | Only if you keep the eBay order job in `cron_local.php` | [developer.ebay.com](https://developer.ebay.com) app keys + RuName. |
| `OPENROUTER_API_KEY`, `API_KEY_SEARCH`, `OLLAMAKEY`, `XAPI*`, `BSCSCAN_API_KEY`, MintMe, token keys | Not used by the pages below | Leave blank. OpenRouter: [openrouter.ai/keys](https://openrouter.ai/keys). BscScan: [bscscan.com/myapikey](https://bscscan.com/apidashboard). X: [developer.x.com](https://developer.x.com). Ollama: a local [Ollama](https://ollama.com) host key if you run one. |

Tables only where a page dies or writes rows without them:

```sql
CREATE TABLE work_value (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  type ENUM('profession','product','service') NOT NULL,
  region VARCHAR(255) NOT NULL,
  hourly_usd DECIMAL(10,2) NOT NULL,
  hours DECIMAL(10,2) NOT NULL,
  total_usd DECIMAL(12,2) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL
);

CREATE TABLE short_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `long` TEXT NOT NULL,
  `short` VARCHAR(255) NOT NULL,
  clicks INT NOT NULL DEFAULT 0,
  email VARCHAR(255) NULL
);

CREATE TABLE click_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  short_id INT NOT NULL,
  ip VARCHAR(64), user_agent VARCHAR(255), referrer VARCHAR(255),
  platform VARCHAR(32), utm_source VARCHAR(255), created_at DATETIME
);

CREATE TABLE pages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255), slug VARCHAR(255), path VARCHAR(255),
  visits INT NOT NULL DEFAULT 0,
  created_at DATETIME, updated_at DATETIME
);
```

`diy/r/` also updates `workers.tokens_earned` when a short link has an owner email. Skip that table if you do not use WorkToken; the redirect still runs if that update fails quietly.

## Pages

Static means: shared CSS/JS + `reusable.php` only. No extra process and no API key.

### Site

| Path | What it is |
|---|---|
| `index.php` | Home hub. |
| `about.php` | About page. |
| `contact.php` | Contact form. Needs SMTP + PHPMailer (see Keys). |
| `info.php` | Strategy / directory notes. |
| `news.php` | 301 to `/diy/news/`. |
| `diy/news/` | News list from `diy/news/news.json`. |
| `help/` | Help center. `help/overview/` and `help/how-our-speed-test-works/` are the overview and speed-test explainer. |
| `help.php`, `terms.php`, `overview.php`, `how-our-speed-test-works.php`, `help/bit4/` | Not files in this repo. Overview and the speed-test page live under `help/`. |

### DIY tools (browser or local files)

| Path | What it is | Extra setup |
|---|---|---|
| `diy/nutritions/` | Calorie counter. Reads/writes `nutrition.json`. | Folder writable. |
| `diy/goal-tracker/` | Daily goals stored as one JSON file per email hash. | `data/` writable. No mail API. |
| `diy/r/` | URL shortener. Create link only when a session email exists. | MySQL tables above. No third-party key. |
| `diy/power/` | Power-use calculator. Browser only. | — |
| `diy/survival/` | Budget calculator. Browser only. | — |
| `diy/survival/business.php` | Business profit calculator. Saves in the browser. Also counts a row in `pages`. | `pages` table optional. |
| `diy/work_value/` | Work-rate table. Inserts `pending` rows; page lists `approved`. | `work_value` table required. |
| `diy/numbers-lookup/` | Number ↔ label directory in `numbers.json`. | File writable. Optional `users` row if you gate edits. |
| `diy/autodiag/` | In-browser CAN diagnostic emulator. | — |
| `diy/js-html-internetspeedtest/` | Browser speed test. (`diy/js_html_internetspeedtest/` is not a separate folder.) | — |
| `diy/pinglatency/` | Browser ping chart. History stays in `localStorage`. | — |
| `diy/internetdrop/` | Browser drop monitor. (`diy/internet-drop-monitor/` is not in this repo.) | — |
| `diy/speed/` | Browser download speed test against files on this host. | — |
| `diy/photo-converter/` | Upload and convert images. | PHP GD. Imagick for SVG/TIFF. |
| `diy/photo/` | Upload or look up a photo by reference number. | Writable `diy/photo/photos/`. |
| `diy/mtool/` | Store a short message, get a code. `messages.json`. | File writable. |
| `diy/organizer/` | Issue/task board. `localStorage` only. | — |
| `diy/btc-profit-calculator/` | Mining profit calculator. You type the numbers. No price API. | — |
| `diy/cfc-free-tv/` | Public-domain TV page. | — |
| `diy/simulator/` | Small in-page simulator shell. | — |
| `diy/search/` | Local word↔int64 model. `api.php` trains from `training_data.jsonl`. | Writable dir, enough PHP memory for `model.json`. No external key. |
| `diy/glh/` | 32-card browser game. CPU calls `/diy/admin_b8/api.php` (local JSON model in the repo). | — |
| `diy/mhr/` | Account/caller log stored in `diy/mhr/data/*.json`. | `data/` writable. Passwords are in that JSON, not an API. |
| `diy/python-alarm-wifi/` | Guide for a Python Wi-Fi drop alarm. | Not a server process. Run Python on the PC that should alarm. No key on this page. |

### Electronics and PIC guides (static)

No server install. The firmware is built on your bench (Arduino IDE / MPLAB), not on the web host.

| Path | What it is |
|---|---|
| `diy/opamp-voltage-reg-zener/` | Op-amp + zener regulator guide. |
| `diy/esp8266-flyingfish-glcd/` | ESP8266 + flying-fish sensor + 128×64 GLCD. |
| `diy/esp8266-repeater/` | ESP8266 repeater (mesh + NAPT). |
| `diy/esp8266-lcd/` | ESP8266 I2C LCD. |
| `diy/esp8266-ds18b20/` | ESP8266 + DS18B20. |
| `diy/lm2576-adjustable/` | LM2576HV adjustable supply. |
| `diy/lm317-basic/` | LM317 linear regulator. |
| `diy/bjt-motor-control-simple/` | 12 V motor with a Darlington BJT. |
| `diy/generic-template-kicad-lm2596-5V-circuit-and-pcb/` | KiCad LM2596 5 V board notes. There is no copy of this file at the repo root. |
| `diy/pic-assembler-light-a-led/` | PIC12F509: light an LED. |
| `diy/pic-assembler-flash-a-led/` | PIC: flash an LED. |
| `diy/pic-assembler-modular-code/` | PIC: modular assembly. |
| `diy/pic-assembler-reading-switches/` | PIC: read a switch. |
| `diy/pic_assembler_timer_zero/` | PIC: Timer0. |

### Sky guides (static)

No key. `diy/sky-fix/articles.json` is the index. Each article is its own PHP file.

| Path | What it is |
|---|---|
| `diy/sky-fix/` | Sky fix index. |
| `diy/sky-fix/sky-fix.php` | Article manager view. |
| `diy/sky-fix/bbc-one.php` | BBC One on Sky. |
| `diy/sky-fix/department-opening-times.php` | Department hours. |
| `diy/sky-fix/etcs-on-sky.php` | Early termination charges. |
| `diy/sky-fix/first-sky-bill.php` | First bill. |
| `diy/sky-fix/glass-and-stream-sound-out-of-sync-lyp-sync.php` | Glass/Stream lip sync. |
| `diy/sky-fix/how-to-download-a-proof-of-early-termination-charges-bill-breakdown.php` | ETC bill breakdown. |
| `diy/sky-fix/how-to-fix-a-freezing-sky-puck-or-glass-tv.php` | Freezing puck or Glass. |
| `diy/sky-fix/how-to-fix-a-sky-stream-puck-freezing.php` | Stream puck freezing. |
| `diy/sky-fix/how-to-fix-wifi-dropping.php` | Wi-Fi drops. |
| `diy/sky-fix/how-to-setup-your-full-fiber-broadband-and-landline.php` | Full fibre + landline setup. |
| `diy/sky-fix/landline-number-porting.php` | Number porting. |
| `diy/sky-fix/mvmnt-movement-app.php` | Movement app. |
| `diy/sky-fix/new-free-sky-os-upgrade-for-glass-and-stream.php` | Sky OS upgrade. |
| `diy/sky-fix/no-broadband-no-wifi-slow-speed.php` | No broadband / slow Wi-Fi. |
| `diy/sky-fix/premier-sports-on-sky.php` | Premier Sports. |
| `diy/sky-fix/server-authentication-on-an-ipad-and-iphone.php` | iPad/iPhone server auth. |
| `diy/sky-fix/sky-email-old-emails-not-showing.php` | Old Sky email missing. |
| `diy/sky-fix/sky-glass-and-sky-stream-stuck-on-software-update.php` | Stuck on software update. |
| `diy/sky-fix/sky-id.php` | Sky ID. |
| `diy/sky-fix/sky-mobile-and-talk-tariff-guide.php` | Mobile + Talk tariffs. |
| `diy/sky-fix/sky-mobile-tariff-guide.php` | Mobile tariffs. |
| `diy/sky-fix/sky-moving-home.php` | Moving home. |
| `diy/sky-fix/sky-return-euipment.php` | Return equipment. |
| `diy/sky-fix/sky-talk-tariff-guide.php` | Talk tariffs. |
| `diy/sky-fix/sky-yahoo-mail-can-not-sign-in.php` | Sky Yahoo sign-in. |
| `diy/sky-fix/sky-yearly-price-increase.php` | Yearly price rise. |
| `diy/sky-puck/` | Sky Stream puck and smart TV guide. |
| `diy/ebook-glass-stream-ts/` | Sky Glass / Stream troubleshooting ebook page. |
| `diy/sky-stream-datasheet/`, `diy/sky-stream-glass-guide/` | Not in this repo. |

### Games (browser)

All run in the browser. `games/slot/` and `games/wheel/` also increment `pages.visits` (table optional; the game still loads if the query fails). No API key.

| Path | What it is |
|---|---|
| `games/` | Games index. |
| `games/battle-fleet/` | Fleet duel. `games/battle.php` is not a file here. |
| `games/dino/` | Dino runner. |
| `games/flop/` | Flappy-style game. |
| `games/maze/` | Maze. Remove the `cron_local.php` include on your own host (see above). |
| `games/number/` | Equation challenge. |
| `games/slot/` | Slot machine. |
| `games/wheel/` | Wheel of fortune. |
| `games/word/` | Word guess. Dictionary is `games/word/words_dictionary.json`. `games/word.php` is not a separate file. |

Names in old links that are only a different spelling of a folder above: `diy/work-value` → `diy/work_value`, `diy/numbers` → `diy/numbers-lookup`.
