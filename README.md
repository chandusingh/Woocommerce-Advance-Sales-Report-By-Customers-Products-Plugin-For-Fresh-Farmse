# WooCommerce Advance Sales Report By Customers & Products

**Custom WooCommerce plugin built for Fresh Farmse.**
It answers "who bought what, when, and how much?" with four reports. Every report has a date filter and exports to **CSV** and **Excel (.xlsx)**.

> Designed & developed by **[Asha Webtech IT Solution Private Limited](https://ashawebtechitsolutions.com/)** · Chandrabhan Singh Dhakad

![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-21759b) ![WooCommerce](https://img.shields.io/badge/WooCommerce-6.0%2B-96588a) ![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4) ![HPOS](https://img.shields.io/badge/HPOS-compatible-2e7d32) ![License](https://img.shields.io/badge/License-GPLv2%2B-blue)

---

## Features

### 1. Customers report
Lists every customer who ordered in the selected period, one row per customer:

| Customer details | Order data |
|---|---|
| Name, phone, email | Number of orders in the period |
| Address, city, state, PIN, country | Total spend and average order value |
| Company, shipping address | Items qty and stock units (e.g. `12.5 kg`) |
| Registered or guest, customer ID | First and last order date in the period |
| | All order numbers |
| | *Optional:* lifetime orders, lifetime spend, first order ever, last order ever |

Filters include **minimum orders** (for example `2` lists only repeat customers) and a search box for name, phone, email, city or PIN. Results can be sorted by spend, orders, qty, first order, last order or name.

### 2. Product → Customers report
Search for and select one or more **products or individual variations** (for example *Strawberry* or *Jaggery / Gud*) and/or **categories**. The report lists every customer who bought them:
- Customer name, phone, email and address
- Orders, qty bought, stock units and amount
- First and last purchase date in the period, plus order numbers
- **One row per customer**, or **one row per customer + product** (a product-wise list)

*Example:* everyone who bought strawberries from December to February. Choose **Custom date range** (1 Dec – 28 Feb), select Strawberry, then click **Export Excel**.

### 3. Product Sales report
One row per product or variation, or per parent product with all its variations combined:
- Qty ordered, qty refunded and net qty sold
- **Stock units used** (works with shared/attribute stock, see below)
- Orders, unique customers, net sales, average price and % of sales
- First and last sale date, current stock, SKU and category

### 4. Order Details report
One row per order line: order number, date, status, customer name, phone, email, address, product, variation, SKU, qty, stock units, line amount, order total and payment method.

### Date filters (all reports)
Today · Yesterday · Last 7 / 30 days · This month · Last month · Last 3 / 6 / 8 / 12 months · This year · Last year · **Select month & year** · **Select year** · **Custom date range** · All time

You can also choose:
- **Date based on:** order date, paid date or completed date
- **Order statuses:** default is Completed, Processing and On hold (change it per report or in Settings)

All dates use the store's timezone (WooCommerce → Settings → General).

### Exports
- **CSV:** UTF-8 with BOM, so ₹ and Hindi names open correctly in Excel
- **Excel (.xlsx):** real Excel file with a frozen, filterable header row and number-formatted amounts, plus a **Summary** sheet with the period and totals. No external library is needed. If the server lacks the PHP `zip` extension, an Excel-compatible `.xls` is sent instead.
- Exports always include **all rows**. The on-screen table is paginated.
- Cells are protected against spreadsheet formula injection, and phone numbers like `+91…` stay as they are.

---

## Variable products and shared / attribute stock

Fresh Farmse sells variations such as *Strawberry – 250 g / 500 g / 1 kg*. Stock is reduced from one **main stock** (for example through the *WooCommerce Attribute Stock* plugin). Selling 2 × 500 g therefore uses **1 kg** of stock, not "2".

The reports show both values:
- **Qty**: the number of items sold (2)
- **Stock units**: how much main stock those items used (1 kg)

The plugin works out stock units per item in this order:
1. **Product → Inventory → "Report: stock units per item"** on the variation. Each variation has two fields: *stock units per item* (e.g. `0.5`) and *unit* (e.g. `kg`).
2. The same field on the parent product.
3. **Auto-detection** from the variation's attribute value or name: `500g` → 0.5 kg, `1.5 Kg` → 1.5 kg, `1/2 kg` → 0.5 kg, `250 ml` → 0.25 L, `2 Ltr` → 2 L, `6 pcs` → 6 pcs, `1 dozen` → 12 pcs.
4. Otherwise, 1 item = 1 unit.

If a variation name has no weight in it (e.g. "Small box"), enter the value once in the variation's field and every report will use it.

> The plugin only **reads** order data. It never changes stock, orders or your Attribute Stock settings.

---

## Installation

**From a zip**
1. Download the latest release zip (or click **Code → Download ZIP** on GitHub).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and click **Activate**.
3. Open **WooCommerce → Advance Sales Report**.

> If you use GitHub's *Download ZIP*, the folder inside will be named after the repository. That is fine. WordPress loads it the same way.

**From Git**
```bash
cd wp-content/plugins
git clone https://github.com/<your-account>/<this-repo>.git woocommerce-advance-sales-report
```
Then activate the plugin under **Plugins**.

### Requirements
- WordPress 5.8+
- WooCommerce 6.0+ (compatible with HPOS / custom order tables and with legacy order storage)
- PHP 7.4+ (the PHP `zip` extension is recommended for .xlsx export)

Access: users with the `manage_woocommerce` capability (Administrators and Shop Managers).

---

## Settings
**WooCommerce → Advance Sales Report → Settings**
- Default order statuses
- Default date basis (order, paid or completed date)
- Include tax in product/line amounts
- Deduct refunded qty and amounts (on by default)
- Auto-detect stock units from variation names
- Rows per page on screen

How amounts are calculated:
- **Customer "Total spend"** = order total (including shipping and tax), minus refunds.
- **Product / line amount** = line total after discounts (excluding tax unless "Include tax" is on), minus refunds.

---

## Performance notes
- Orders are read in batches of 200 with `wc_get_orders()`. This works on every store and does not depend on WooCommerce Analytics being synced.
- Large ranges (tens of thousands of orders) take longer. Narrow the date range or the order statuses for faster results.
- *Include lifetime first/last order* runs extra queries per customer. Turn it on only when you need it.

---

## File structure
```
woocommerce-advance-sales-report/
├── woocommerce-advance-sales-report.php   Main plugin file (bootstrap, HPOS declaration)
├── uninstall.php                          Removes settings on delete
├── includes/
│   ├── class-wcscr-admin.php              Admin screen, filters, tables, export handler
│   ├── class-wcscr-reports.php            The four reports
│   ├── class-wcscr-date-range.php         Date presets / month / year / custom
│   ├── class-wcscr-stock-units.php        Stock-unit detection (500g → 0.5 kg)
│   ├── class-wcscr-product-fields.php     "Stock units per item" fields on products/variations
│   ├── class-wcscr-exporter.php           CSV + native XLSX writer
│   └── class-wcscr-settings.php           Settings storage
├── assets/  admin.css, admin.js
├── readme.txt                             WordPress-format readme
├── CHANGELOG.md
└── LICENSE                                GPLv2 or later
```

## Changelog
See [CHANGELOG.md](CHANGELOG.md).

---

## Credits & support

**Designed & developed by Asha Webtech IT Solution Private Limited**

- **Chandrabhan Singh Dhakad**
- Website: [ashawebtechitsolutions.com](https://ashawebtechitsolutions.com/)
- Email: [info@chandrabhansingh.in](mailto:info@chandrabhansingh.in)
- Phone: [+91 70243 15567](tel:+917024315567) · [+91 97551 21478](tel:+919755121478)
- Office No. 69, Ratan Colony, New Jail Road, Huzur, Bhopal – 462038, India

## License
GPLv2 or later. See [LICENSE](LICENSE).
