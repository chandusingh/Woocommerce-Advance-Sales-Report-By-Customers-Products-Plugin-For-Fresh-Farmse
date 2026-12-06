=== WooCommerce Advance Sales Report By Customers & Products ===
Contributors: ashawebtech
Tags: woocommerce, sales report, customer report, export, excel
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 6.0
WC tested up to: 9.5
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Date-wise customer, product-wise customer, product sales and order detail reports for WooCommerce with CSV and Excel export. Built for Fresh Farmse.

== Description ==

Four reports, each with month / year / custom date filters and CSV + Excel (.xlsx) export:

* **Customers** – name, phone, email, address, orders, total spend, items, first & last order date, order numbers, optional lifetime stats.
* **Product → Customers** – select products, variations or categories and list every customer who bought them, with qty, amount, first & last purchase.
* **Product Sales** – qty sold, refunds, stock units used, orders, customers, net sales, average price, current stock.
* **Order Details** – one row per order line with customer and product details.

Supports simple and variable products. For shared / attribute-based stock (for example 250 g, 500 g and 1 kg variations taking from one main stock) the reports show the stock units used (e.g. 2 × 500 g = 1 kg). Units are auto-detected from variation names or set per variation.

Compatible with WooCommerce HPOS.

Designed & developed by Asha Webtech IT Solution Private Limited – Chandrabhan Singh Dhakad – https://ashawebtechitsolutions.com/ – info@chandrabhansingh.in – +91 7024315567, +91 9755121478 – Office No. 69 Ratan Colony, New Jail Road, Huzur, Bhopal - 462038, India.

== Installation ==

1. Upload the plugin zip via Plugins → Add New → Upload Plugin.
2. Activate it.
3. Go to WooCommerce → Advance Sales Report.

== Frequently Asked Questions ==

= Does it change my stock or orders? =
No. It only reads order data.

= Which orders are counted? =
Completed, Processing and On hold by default. Change this per report or in Settings.

= Why is "Stock units" different from "Qty"? =
Qty is the number of items sold. Stock units is how much main stock those items used (for example 2 × 500 g = 1 kg).

== Changelog ==

= 1.0.0 =
* First release: Customers, Product → Customers, Product Sales and Order Details reports; CSV and XLSX export; stock-unit support for variations.
