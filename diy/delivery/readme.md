# CfCbazar Digital Delivery Portal

A tiny, self-contained PHP page that lets eBay customers retrieve their
digital download link by entering their **order number**. Built for
CfCbazar Group and used at
<https://cfcbazar.8bit.ca/diy/delivery/index.php>.

No database, no framework, no Composer — just PHP 7.4+ and two JSON
files that the order-processing poller already writes.

---

## What it does

1. Customer types an eBay order number into the search box.
2. The portal looks it up in `completed_orders.json` (written by
   `admin_delivery/process_orders.php`).
3. If found, the correct download link is shown — always preferring the
   **current** URL from `sku_map.json`, with a delivery-time snapshot as
   fallback.
4. Clicking **Download now** routes through the portal so the click is
   logged to `completed.json` (per-order download counter) before the
   customer is redirected to the real file.

---

## Files it reads / writes

| File | Direction | Purpose |
|---|---|---|
| `../admin_delivery/completed_orders.json` | **read** | Orders the poller has fulfilled (source of truth) |
| `../admin_delivery/sku_map.json`          | **read** | Current SKU → `{name, link}` map |
| `./completed.json`                         | **write** | Per-order download counter & timestamps |

`completed_orders.json` is keyed by order number:

```json
{
  "12-34567-89012": {
    "order_id": "12-34567-89012",
    "sku": "EBOOK-001",
    "book_name": "CfCbazar Digital Guide",
    "download_link": "https://…/ebook_secure_link.pdf",
    "matched_by": "sku",
    "completed_at": "2025-01-15 12:34:56"
  }
}
