=== OpenIzi Payments for WooCommerce ===
Contributors: ivanbila
Tags: woocommerce, mozambique, mpesa, emola, payments
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: MIT
License URI: https://opensource.org/license/mit

Accept M-Pesa, e-Mola, USSD IZI, SmartIZI and service payment references in Mozambique through the Millennium bim OpenIzi API.

== Description ==

Adds the Millennium bim OpenIzi payment options to the classic and block checkouts, in Portuguese and English. Requires an OpenIzi contract with the bank and a store in Mozambican metical (MZN).

This is not an official Millennium bim plugin.

= External service =

The plugin sends payment data to the OpenIzi API of Millennium bim (millenniumbim.co.mz): the order number, the amount, the chosen payment option, the address for notifications and, for mobile payments, the customer's phone number. It does so when a customer pays, when it checks a payment and when you refund one.

== Installation ==

1. Upload the plugin and activate it.
2. Go to WooCommerce > Settings > Payments > OpenIzi and enter the credentials issued by the bank.
3. Test each payment option in the sandbox before you switch to production.

== Changelog ==

= 1.0.1 =
* The SmartIZI QR code is drawn by the plugin itself, without a third-party library.

= 1.0.0 =
* First version.
