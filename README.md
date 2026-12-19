# Lean Cart Recovery

Lightweight abandoned cart recovery for WooCommerce. Reminder emails are real WooCommerce emails. No upsells, no tracking, no bloat.

Requires at least 6.4 · Tested up to 7.2 · Requires PHP 7.4 · WC requires at least 8.0  
License: GPLv2 or later

## Install

Download the [latest release](https://github.com/erikkubica/lean-cart-recovery/releases/latest) zip and upload it under Plugins › Add New, or with Composer:

```bash
composer config repositories.lean-cart-recovery vcs https://github.com/erikkubica/lean-cart-recovery
composer require erikkubica/lean-cart-recovery
```

## Description
Lean Cart Recovery saves the cart of a shopper who typed their email on the checkout page and did not finish the order, then sends up to three reminder emails with a one-click link that restores the cart.

* Captures the cart once a valid email is entered on the classic checkout (logged-in customers automatically). Optional privacy notice under the email field.
* A cart counts as abandoned after a configurable idle time (default 60 minutes).
* Up to 3 reminders (default: 1 hour and 1 day after abandonment). Each is a standard WooCommerce email: edit subject, heading and text, preview it, override the template in your theme.
* Optional single-use percentage coupon per reminder, limited to the shopper's email, applied automatically by the link.
* Emails go out in the shopper's language and currency (WPML / WooCommerce Multilingual supported, not required).
* The recovery link restores the cart, pre-fills the email and name and opens the checkout.
* Orders close matching carts automatically. A cart is "recovered" only if the order came after a reminder or from the link, so stats are not inflated.
* WooCommerce > Abandoned carts: list with status filters, search, cart detail with a timeline, and a 30-day summary (abandoned, recovered, recovered revenue per currency).
* Optional store notification when a cart is recovered.
* Unsubscribe link in every email (plus List-Unsubscribe header), personal data export and erase, automatic deletion after a retention period.
* Runs on Action Scheduler (bundled with WooCommerce). HPOS compatible.

### Block checkout
The Checkout block has no place for the privacy notice, so carts are captured there only when the notice is turned off, or when you return true from the `lean_cart_recovery_capture_block_checkout` filter.

### Developers
Filters: `lean_cart_recovery_should_capture`, `lean_cart_recovery_do_not_track`, `lean_cart_recovery_steps`, `lean_cart_recovery_cart_snapshot`, `lean_cart_recovery_cart_item_data`, `lean_cart_recovery_email_cart_items`, `lean_cart_recovery_coupon`, `lean_cart_recovery_coupon_code`, `lean_cart_recovery_redirect`, `lean_cart_recovery_gdpr_notice`, `lean_cart_recovery_tick_interval`, `lean_cart_recovery_expire_after`, `lean_cart_recovery_capture_block_checkout`.

Actions: `lean_cart_recovery_captured` (row id), `lean_cart_recovery_recovered` (row id, order).

Templates: `emails/lean-cart-recovery-reminder.php`, `emails/lean-cart-recovery-recovered.php` and their `plain/` versions; copy to `yourtheme/woocommerce/emails/`.

WP-CLI: `wp lean-cart-recovery list [--status=<status>]`, `wp lean-cart-recovery run`, `wp lean-cart-recovery purge [--days=<days>]`.

## Installation
1. Install and activate. WooCommerce must be active.
2. Optional: adjust WooCommerce > Settings > Cart recovery and the reminder emails under WooCommerce > Settings > Emails.

It works with zero configuration: 60-minute cut-off, two reminders, privacy notice on, administrators and shop managers ignored, carts kept 90 days.

## Frequently Asked Questions
### Does it track visitors who never type their email?
No. Nothing is stored until a valid email is entered on the checkout (or the customer is logged in).

### Are emails sent from WP-Cron?
From Action Scheduler, every 15 minutes. Use `wp lean-cart-recovery run` to process now.

## Changelog
### 1.1.0
* Translations for 17 locales.

### 1.0.0
* First release.
