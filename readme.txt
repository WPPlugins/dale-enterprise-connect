=== Dale Enterprise Connect for WooCommerce ===
Contributors: daleenterprise
Tags: woocommerce, invoicing, electronic invoicing, erp, billing
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects WooCommerce orders to Dale Enterprise (dalesuite.com) for invoicing and inventory.

== Description ==

Dale Enterprise Connect for WooCommerce securely connects your online sales to Dale Enterprise (https://dalesuite.com). Automatically issue electronic tax documents (DTE / e-Invoice), keep inventory synchronized in real time, and centralize the management of your physical and digital sales.

Dale Enterprise is the product published at dalesuite.com. It is not affiliated with WooCommerce or with other products that use the name Dale.

= Key Features =

* **Multi-Country Electronic Invoicing:** Native support for Chile (RUT, DTE 33 Invoice / DTE 39 Receipt with Mod-11), Peru (RUC / DNI), Colombia (NIT / ID DIAN), Ecuador (RUC / ID SRI), Venezuela (RIF / ID SENIAT), Dominican Republic (RNC / ID e-CF), and Panama (RUC / ID DGI).
* **Smart & Validated Checkout:** Single fiscal identification step at checkout, real-time RUT/Tax ID formatting, and automatic distinction between Consumer Receipt and Business Invoice.
* **Separate Fiscal & Shipping Address:** Allows businesses to specify a tax address different from the physical delivery address.
* **WooCommerce Order Panel:** Wide interactive MetaBox in order management with instant sync button and delivery traceability.
* **Full Compatibility:** Works with Classic Checkout, Gutenberg Checkout Blocks (Store API), and HPOS (High-Performance Order Storage).
* **Free to Download:** Direct connection with no per-sale commissions. Register at https://dalesuite.com/registro.

An active Dale Enterprise account and a verified connection channel are required. The service is hosted by Dale Enterprise and is subject to its terms of service and privacy policy.

== Installation ==

1. Install and activate WooCommerce on your WordPress site.
2. Upload this plugin from **Plugins > Add New > Upload Plugin**.
3. In your Dale Enterprise dashboard, activate the WooCommerce connection and copy the secure Endpoint URL and Webhook Secret.
4. Paste the credentials under **WooCommerce > Dale Enterprise** and save changes. Only HTTPS receiving addresses are stored.
5. Place a test order to verify real-time synchronization and electronic document issuance.

== Frequently Asked Questions ==

= Does this plugin replace WooCommerce? =
No. WooCommerce remains your online store and public catalog. Dale Enterprise handles electronic invoicing, inventory control, finances, and reporting for your business.

= Is a Dale Enterprise account required? =
Yes. This plugin connects your store to the Dale Enterprise service at https://dalesuite.com. You can register and start for free at https://dalesuite.com/registro. For support: soporte@dalesuite.com or Instagram @dale_sireyav.

= Which countries are supported for electronic invoicing? =
Chile, Peru, Colombia, Ecuador, Venezuela, Dominican Republic, and Panama.

= Does the plugin store customer data? =
Fiscal data entered at checkout (Tax ID, company name, business activity) is stored as WooCommerce order meta and transmitted to your Dale Enterprise account via a secure signed webhook. No data is shared with third parties.

== Changelog ==

= 0.4.1 =
* Renamed the plugin to Dale Enterprise Connect for WooCommerce so the listing identifies Dale Enterprise (dalesuite.com).
* Enqueued admin, checkout, and order scripts and styles.
* Required HTTPS receiving addresses and kept the previous value when a new address or secret is invalid.
* Verified nonces and WooCommerce management capability before privileged actions.
* Limited the missing-WooCommerce notice to the Plugins screen.
* Removed WordPress.org directory icons from the plugin package.

= 0.4.0 =
* Real-time manual sync with detailed status and plan diagnostics.
* Native support for 7 countries and fiscal validation at checkout.
* Official Dale Connect icon and informational panel with links to dalesuite.com.
* Fix in parent-company flow and product catalog auto-creation.

= 0.3.1 =
* Native validation for 7 Latin American countries with real-time tax ID formatting.
* Unified checkout compatible with Gutenberg Checkout Blocks and Classic Shortcode.
* Live AJAX session persistence to prevent data loss in Store API flows.
* Separation of fiscal tax address vs. physical shipping address.
* Wide MetaBox with instant manual AJAX sync.
* Configurable trigger status rules and draft vs. confirmed order mode.

= 0.1.2 =
* Compatibility with secure deployment endpoints and uninstall cleanup.

= 0.1.0 =
* Initial version with signed order connection and delivery.
