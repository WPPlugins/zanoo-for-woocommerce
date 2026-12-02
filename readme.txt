=== Zanoo for WooCommerce ===
Contributors: zanoo
Tags: whatsapp, abandoned cart, cod, order notifications, woocommerce
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WhatsApp order updates, abandoned cart reminders and cash-on-delivery confirmation for WooCommerce, with Zanoo.

== Description ==

Zanoo connects your WooCommerce store to the official WhatsApp Business Platform. Customers get their order confirmation, shipping and delivery updates on WhatsApp, shoppers who leave the checkout get a friendly reminder that brings their cart back, and cash-on-delivery buyers confirm their order with one tap before you ship.

This plugin is the store side of Zanoo. It adds:

* **A WhatsApp opt-in checkbox at checkout** (classic and block checkout). It is never ticked for the shopper; their choice is saved on the order.
* **Abandoned cart capture.** When a shopper types their phone number on the checkout, the cart is saved so Zanoo can send a reminder with a link that rebuilds the cart in one tap.
* **Order attribution.** Orders that come from a Zanoo WhatsApp link are marked, so you see the revenue each reminder recovered.
* **A WhatsApp chat button** on your store, with your number, message, colour and position.
* **Website form capture** for Contact Form 7, Elementor Pro Forms and WPForms: submissions with a phone number become leads in your Zanoo inbox.

What you can send with Zanoo (chosen in your Zanoo account):

* Order confirmation, shipped, out for delivery and delivered updates
* Cash-on-delivery confirmation with Confirm / Cancel buttons (fewer returned parcels)
* Abandoned cart reminders, with an optional single-use discount code
* Review requests after delivery
* Replies from your team in one shared inbox for WhatsApp and Instagram

= Requirements =

* A Zanoo account (https://zanoo.in). Message sending is part of a Zanoo plan; WhatsApp conversation charges from Meta apply.
* WooCommerce 7.0 or newer (the block checkout opt-in needs WooCommerce 8.9 or newer).
* HTTPS and pretty permalinks (WooCommerce only shares API keys over HTTPS).

== Installation ==

1. Install and activate the plugin from Plugins → Add New (search for "Zanoo"), or upload the zip.
2. Go to **WooCommerce → Zanoo (WhatsApp)** and press **Connect to Zanoo**.
3. Sign in to Zanoo (or create an account) and approve access on the WooCommerce page that opens.
4. You come back to the plugin page, connected. Pick your WhatsApp messages in Zanoo → Automations.

== Frequently Asked Questions ==

= Does the plugin send WhatsApp messages itself? =

No. Messages are sent by Zanoo through the official WhatsApp Business Platform. The plugin tells Zanoo about opt-ins, carts and form leads, and WooCommerce tells Zanoo about orders.

= Will shoppers get marketing messages without agreeing? =

No. Cart reminders and offers only go to shoppers who ticked the WhatsApp box (or messaged you first). Order updates go only to the buyer of that order. Anyone can reply STOP to stop messages.

= Can I stop saving carts before the WhatsApp box is ticked? =

Yes. Turn off "Save it even before the WhatsApp box is ticked" in the plugin settings. Carts are then saved only after the shopper agrees.

= How do I record WhatsApp consent with Contact Form 7, Elementor or WPForms? =

Add a checkbox (or an acceptance field) whose text mentions WhatsApp, for example "Send me updates on WhatsApp". When it is ticked, the lead is saved as opted in.

= What data leaves my store? =

To Zanoo only: the shopper's phone number, name, email, country, cart items and totals (for cart reminders), the order id and number (for checkout opt-ins), and form fields of forms with a phone number. No payment details. See "Privacy" below.

= How do I disconnect? =

Press Disconnect on the plugin page. To also remove Zanoo's access to your store, delete the "Zanoo" key under WooCommerce → Settings → Advanced → REST API, or remove the store in your Zanoo account.

= Is it compatible with High-Performance Order Storage (HPOS)? =

Yes, and with the block-based cart and checkout.

== External services ==

This plugin sends data to Zanoo (https://zanoo.in), a third-party service, once you connect your store:

* When a shopper enters a phone number at checkout: phone, name, email, country and cart contents, to https://api.zanoo.in, so a reminder can be sent if the order isn't finished. You can limit this to shoppers who ticked the WhatsApp box.
* When an order is placed with the WhatsApp box ticked: phone, name, email, order id and number.
* When a form with a phone number is submitted (Contact Form 7, Elementor Pro Forms, WPForms): the form's fields.

Saved carts are kept in your database for at most 30 days (7 days after an order). Zanoo's terms: https://zanoo.in/terms. Zanoo's privacy policy: https://zanoo.in/privacy. The plugin adds suggested text to Settings → Privacy, and registers a personal data eraser for saved carts.

The chat button links to wa.me (WhatsApp, Meta). It loads nothing from WhatsApp until the shopper clicks it.

== Screenshots ==

1. The plugin page before connecting: three steps and setup checks.
2. Connected, with the checkout opt-in, cart reminder, chat button and form settings.
3. The WhatsApp checkbox on the block checkout.
4. The chat button on a product page.
5. A cart reminder on WhatsApp with the "Complete order" button.

== Changelog ==

= 1.0.0 =
* First release: connect to Zanoo, checkout WhatsApp opt-in (classic and block checkout), abandoned cart capture and restore links, order attribution, WhatsApp chat button, Contact Form 7 / Elementor Pro Forms / WPForms capture.

== Upgrade Notice ==

= 1.0.0 =
First release.
