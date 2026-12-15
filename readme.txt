=== Demfilz GST Tax Invoices for WooCommerce ===
Contributors: demfilz
Tags: tax invoice, gst, australia, pdf invoice, abn
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Australian GST tax invoices and adjustment notes as PDFs for WooCommerce, with your ABN, the buyer's ABN, GST on every line and a GST register.

== Description ==

Demfilz GST Tax Invoices for WooCommerce turns every paid or invoiced order into a PDF headed "Tax invoice", laid out for Australian GST: your business name and ABN, the date of issue, a description, quantity and price for each item, the GST on each line, and the total GST. GST-free items are marked, and when every item is taxable the invoice says "Total price includes GST". The buyer's name, company, address and ABN are printed on every invoice, so the same layout works for sales over $1,000.

Refunds get adjustment notes. Each refund of an invoiced order gets its own numbered note that names the invoice it adjusts, the reason and the GST in the refund.

**What it does**

* Sequential invoice numbers with your own prefix and padding, for example INV-00042. Put {year} in the prefix to restart numbering each year. Each order gets one number, once. Numbers are never reused, and the next number can move forward (to follow on from another system) but never back.
* Issued automatically when an order reaches a status you choose. By default these are On hold (bank transfer), Processing and Completed. You can also issue one by hand from the order screen.
* Each document keeps the content it was issued with. Changing your settings or editing the order later does not rewrite an issued invoice.
* GST comes from your WooCommerce tax lines. If your prices include GST and WooCommerce taxes are switched off, it can work out GST as one eleventh of each taxable price, with GST-free tax classes and products set to tax status "None".
* Not registered for GST? Documents are headed "Invoice", show no GST, and say that no GST has been charged.
* The PDF is attached to the WooCommerce emails you pick: order on hold, processing, completed and order details. The refunded order email carries the adjustment note.
* Customers download their invoices from My Account > Orders and from the order page. Guests can download theirs from the order received page; a registered customer's documents need that customer to be logged in.
* On the orders list, a column shows each order's invoice number as a download link. Bulk actions issue invoices or download a batch as one PDF.
* A register under WooCommerce > Tax invoices lists every document issued in a period, with GST on invoices, GST on adjustment notes and the net. The list exports to CSV for your BAS working papers.
* Payment details such as your bank account or BPAY are printed only while an invoice has a balance due. A "PAID" mark shows once the order is paid.
* Works with Demfilz ABN Validation (buyer ABN), Demfilz Trade Accounts (purchase order number, due date, unpaid on-account orders) and Demfilz Gift Cards (gift card and store credit payments are shown as payments, not discounts, so GST stays right). You can also point it at any order meta key that holds the customer's ABN.
* Works with High-Performance Order Storage and with the classic order storage.

**What it does not do**

It prints what your store charged. Whether a product is taxable, and at what rate, is decided by your WooCommerce tax settings and your product setup. Check those with your accountant. The register helps with your BAS, but it does not replace your accounting records.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to WooCommerce > Settings > Tax invoices. Enter your business name, ABN and address, and choose a logo if you have one.
3. Choose how GST is worked out, the invoice prefix and the next number, the order statuses that issue invoices, and the emails that carry them.
4. Optional: add your payment details (bank account, BPAY) and a footer note.

== Frequently Asked Questions ==

= When is an invoice issued? =

When an order first reaches one of the statuses chosen in the settings. By default these are On hold, Processing and Completed. Staff can also issue one from the order screen ("Issue tax invoice now") or for several orders with the bulk action.

= Can an invoice number change? =

No. Once issued, an order's invoice keeps its number, date and content. If the order is changed afterwards, the order screen says so. Record a refund to issue an adjustment note.

= What happens when I refund an order? =

If the order has a tax invoice, the refund gets an adjustment note with its own number series (AN- by default). An itemised refund lists the refunded items. A refund of an amount only shows one line, and its GST follows the invoice's share of GST.

= What if an invoiced order is cancelled? =

If an order that already has a tax invoice is cancelled, the plugin issues an adjustment note for whatever refunds have not already adjusted, so the register does not count GST on a sale that did not go ahead. Cancelled, failed and refunded orders never get a new invoice, not even by hand. An order keeps one invoice number: if a cancelled order is made active again, the order screen says it has no current tax invoice, and the sale needs a new order or an invoice issued outside the store.

= Why does a cash on delivery invoice not say PAID? =

WooCommerce records a paid date as soon as a cash on delivery order is Processing, before any money arrives. The invoice treats such orders as unpaid until they are Completed. Developers can change the list with the `dgti_paid_on_completion_methods` filter.

= Where does the customer's ABN come from? =

From Demfilz ABN Validation when it is active. If another plugin stores the ABN, enter its order meta key in the settings, or use the `dgti_buyer_abn` filter.

= My prices include GST but WooCommerce taxes are off. =

Set "GST amounts come from" to "One eleventh of each taxable price". Put GST-free products in a tax class that you list as GST-free, or set their tax status to "None". Decide whether shipping includes GST.

= Can I change the look of the PDF? =

The layout is fixed in this version. Your logo, business details, payment details and footer note are printed on every document.

= Which characters can the PDF show? =

The PDF uses built-in fonts that cover English and Western European text. Letters outside that range, such as Chinese or Arabic names, are shown as question marks.

= What happens to invoices if I delete the plugin? =

They are kept, because businesses must generally keep tax records for five years. Tick "Delete every issued document and these settings" before deleting the plugin if you really want them gone.

= Does it send anything to another server? =

No. PDFs are made on your own server, and the plugin contacts no outside service.

== Screenshots ==

1. A tax invoice: seller and buyer ABN, GST per line, GST-free items marked, totals and payment details.
2. An adjustment note for a refund, naming the invoice it adjusts.
3. Settings: your business, GST, numbering, issuing and emails.
4. The order screen box with the invoice and its adjustment notes.
5. The register: documents issued in a period, GST totals and CSV export.
6. The customer's order page with the tax invoice and adjustment note downloads.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.

== Credits ==

PDF files are made with FPDF 1.9 by Olivier Plathey (http://www.fpdf.org), bundled in vendor/fpdf under its own permissive licence (see vendor/fpdf/license.txt), which is compatible with the GPL.
