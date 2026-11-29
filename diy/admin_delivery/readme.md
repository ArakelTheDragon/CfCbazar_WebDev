# CfCbazar eBay Order Processor

The backend half of the CfCbazar digital delivery pipeline. Polls eBay
for completed orders, emails the correct download link to each buyer,
sends an admin audit report, marks every order as **shipped** via the
Trading API, and records the order in a JSON file that the customer-facing
portal reads.

Lives at `/diy/admin_delivery/` on the server. No database, no Composer —
just PHP 7.4+ with cURL and SimpleXML.

---

## The pipeline in one diagram
eBay GetOrders ──► process_orders.php ──► mail.php ──► buyer email
│ └────► admin audit email
│
├──► CompleteSale (marks order as shipped)
│
├──► ebay_logs.json (audit log)
└──► completed_orders.json (portal lookup)

If **either email fails** or **CompleteSale fails**, nothing is recorded
and the order is retried on the next poll.

---

## Files

| File | Role |
|---|---|
| `process_orders.php`   | The poller. Point your cron at this. |
| `index.php`            | One-time eBay OAuth consent → writes `ebay_tokens.json` |
| `sku_map.json`         | SKU → `{name, link}` map, plus a `DEFAULT` fallback |
| `ebay_tokens.json`     | OAuth tokens (auto-refreshed by the poller) |
| `ebay_logs.json`       | Append-only audit log of processed orders |
| `completed_orders.json`| Keyed by order number — read by `/diy/delivery/index.php` |

`process_orders.php` reads `../../config.php` for:

```php
$eBayAppID;   // eBay app (client) ID
$eBayCertID;  // eBay cert (client secret)
$eBayDevID;   // eBay dev ID for the Trading API headers

Delivery resolution — strict SKU only
For each order, the poller reads the item's SKU and matches it against
sku_map.json:

text
SKU found in sku_map.json   → use that entry
SKU empty or not found      → use DEFAULT
Item ID is never used as a fallback
A miss is logged to error_log but the order still ships with the
DEFAULT link, so a missing SKU never blocks a paying customer.

sku_map.json shape
json
{
  "EBOOK-001": { "name": "CfCbazar Digital Guide", "link": "https://…/ebook.pdf" },
  "EBOOK-002": { "name": "Advanced Reselling",     "link": "https://…/adv.pdf"  },
  "DEFAULT":   { "name": "CfCbazar Digital Guide", "link": "https://…/ebook.pdf" }
}
Keys are normalized to uppercase + trimmed at load time, so
"ebook-001" and "EBOOK-001 " both hit the same entry. DEFAULT is
always required; if it's absent, a hard-coded fallback is used.

What the buyer sees
Subject: Your Download Link: <book name>

text
Thank you for your purchase from CfCbazar Group!

You can download your digital guide (<book name>) here:
<direct link from sku_map.json>

You can also download by typing in the order number here:
https://cfcbazar.8bit.ca/diy/delivery/index.php
Your order number is: <order id>

If you have any questions or experience issues downloading, feel free
to reply directly to this email.
The admin audit email ([Order Audit] Processed Order ID: …) includes
the item title, SKU, item ID, matched-by reason, raw + delivered email
addresses, price/tax/net breakdown, and both download URLs.

Email sending
All mail goes through mail.php at the project root via an internal
HTTP POST (cURL). The URL is auto-detected from $_SERVER, falling back
to https://cfcbazar.8bit.ca/mail.php. mail.php must return JSON with
{"success": true}; anything else counts as a failure and the order
is retried.

eBay masks buyer emails on most orders. When the raw buyer email is
empty or looks like an eBay alias, delivery is redirected to
cfcbazar@gmail.com so nothing is lost.

Idempotency
An order is skipped if it appears in either:

ebay_logs.json (audit log, keyed array with order_id field), or

completed_orders.json (object keyed by order number)

Deleting one file won't cause a re-delivery. Delete both to force
reprocessing of a specific order.

Install
Place these files under /diy/admin_delivery/.

Make sure ../../config.php defines $eBayAppID, $eBayCertID,
$eBayDevID.

Visit index.php once and complete the eBay OAuth consent flow —
this writes ebay_tokens.json with a refresh_token.

Confirm sku_map.json exists and has a DEFAULT entry.

Ensure the directory is writable by the PHP user (the poller writes
ebay_tokens.json, ebay_logs.json, and completed_orders.json).

Seal the JSON files from public HTTP access — see .htaccess below.

Run php process_orders.php once to confirm it returns
Polling complete: No new orders found.

Cron
The poller is stateful and safe to run on a schedule — every 10 minutes
is a good default:

cron
*/10 * * * * /usr/bin/php /home/USER/public_html/diy/admin_delivery/process_orders.php >> /home/USER/public_html/diy/admin_delivery/cron.log 2>&1
GetOrders looks back 3 days and OrderStatus=Completed, so late
eBay settlements are still picked up even after a temporary outage.

Security
Add to /diy/admin_delivery/.htaccess:

apache
<FilesMatch "\.(json|log|txt)$">
    Require all denied
</FilesMatch>
…so ebay_tokens.json, ebay_logs.json, and completed_orders.json
can't be fetched over HTTP. They contain OAuth secrets and every
buyer's order history, so this is not optional.

index.php should also be protected — either IP-restrict it or move it
behind basic auth once OAuth consent is complete:

apache
<Files "index.php">
    Require ip 203.0.113.42
</Files>
Additional defaults already in place:

OAuth access token is refreshed automatically 60 s before expiry and
written back to ebay_tokens.json

All API calls use CURLOPT_SSL_VERIFYPEER => true

30 s cURL timeout on eBay calls, 15 s on mail calls

XML escaping on all values injected into eBay requests

Troubleshooting
Symptom	Likely cause
OAuth tokens file … not found	Never ran index.php
Failed to refresh eBay OAuth access token	refresh_token revoked — re-run index.php
GetOrders Request Failed: HTTP 500	Usually $eBayDevID / $eBayAppID mismatch in config.php
Buyer got email, order not marked shipped	CompleteSale failed — check error_log for [process_orders] CompleteSale …
Order in ebay_logs.json but not in completed_orders.json	Poller died between writes — fix permissions on completed_orders.json
Portal says "Order records are temporarily unavailable"	completed_orders.json missing — nothing has been processed yet
Buyer email goes to cfcbazar@gmail.com unexpectedly	eBay masked the buyer's email (normal for most orders)
All diagnostic detail is written to PHP's error_log under the
[process_orders] prefix — grep process_orders /var/log/php*.log.

Companion service
The customer-facing lookup page lives at
/diy/delivery/index.php
and reads completed_orders.json. Any schema change to that file must
be mirrored there. See the delivery/ README for details.


