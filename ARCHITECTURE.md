# CfCbazar architecture

The site is one PHP tree. A page opens the framework, draws blocks, and closes what it opened.

## Open and close

1. The page loads `includes/reusable.php`. That loads `config.php`, which opens `$conn`.
2. The page loads `includes/settings_global.php` for the default flags.
3. `cfc_page_init()` applies the page flags, starts the session when needed, and records the visit.
4. `render_header()` prints the shared head and navigation.
5. The page body is HTML, or calls such as `render_section()`.
6. The page ends with `cfc_footer()`, `include_footer()`, `close_database()`, and `?>`.

`close_database()` closes `$conn` and sets it to null. Include files that are loaded by other pages do not use a closing `?>`, so they do not print a blank line before the headers.

Copy `includes/template.php` when adding a page by hand. Do not leave a `<?php` block open.

## Page flags

Set these in the `cfc_page_init()` array, or as `$TO_BE_SYNCED_WITH_GIT = true;` above the rest of a library file. `declare(strict_types=1)` must stay the first statement when a file uses it.

| Flag | Meaning |
|---|---|
| `need_session`, `need_login`, `need_admin` | Who may open the page. Admin is user status 1. |
| `main_site` | A normal public page. |
| `additional_file` | A tool or system page, not a catalog article. |
| `to_be_backuped` | Include it in backups. |
| `to_be_synced_with_git` | `true` means `/system/github.php` may push the file. `false` means it never syncs. |

`config.php`, secrets, logs, and `system/management_api.php` stay `false` and are also blocked inside GitHub sync.

## Blocks

`includes/render_section.php` is the block library.

| Type | What it draws |
|---|---|
| `basic` / `text` | Title, lead, paragraphs, and bullet lines. |
| `cards_grid` | A grid of links. |
| `mixed_catalog` | The eBay rotator plus optional cards. |

`/system/exam.php` stores a sequence of those blocks and publishes `/built/<slug>/index.php`. Published pages only call `render_section()`. They are admin-only to build and public to read.

## GitHub sync

Open `/system/github.php` while logged in as an admin.

- A PHP file flagged `true` is pushed even if it is not on the allowlist.
- A PHP file flagged `false` is never pushed.
- Anything else follows `system/github_includes.txt` and `system/github_excludes.txt`.
- Allowlist mode syncs only matching paths, plus flagged pages. Blocklist mode syncs everything that is not excluded.
- Safety rules always drop `.env`, `vendor/`, `ebooks/`, `config.php`, tokens, and archives.

Preview before Push. Pull writes remote files over local ones for the same set of paths.

## What does not belong on the site

Shells, one-off dumps, training corpora, and old copies. Verification files for Google and Pinterest stay. Product ebooks stay in `ebooks/` and are not synced.
