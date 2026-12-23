<p align="center"><img src="assets/brand/chairside-logo-on-bg.png" alt="Chairside" width="420"></p>

# Chairside

**Dental membership plans, sold and renewed on the practice's own WordPress site.**

> **Early version.** Chairside's tests run on a real WordPress, but this release hasn't yet been tried with a live Stripe account. Please try it on a staging site first, and [open an issue](../../issues) if something doesn't work.

## What it does

- **Plans:** yearly or monthly price, a price per extra family member, and benefits such as
  `2x Checkup and clean` that count uses each membership year.
- **Sign-up:** `[chairside_plans]` and `[chairside_join]` (or the two blocks). The form collects the main
  member and family, then hands over to **Stripe Checkout** in subscription mode on the practice's own
  Stripe account. Honeypot, timing check and a per-address limit keep bots out.
- **Stripe events:** `POST /wp-json/chairside/v1/stripe`, signature-checked. Handles
  `checkout.session.completed`, `invoice.paid`, `invoice.payment_failed`,
  `customer.subscription.updated` and `customer.subscription.deleted`, and records each payment once.
  The return page also confirms with Stripe, so a membership starts even before the webhook is set up.
- **Member page:** `[chairside_account]`. A one-hour email link shows the plan, member number, benefits
  used, a printable card, and a button to Stripe's customer portal.
- **Front desk:** member list, search, filters, CSV, a page per member with Record visit, notes, desk
  payments, cancel (at Stripe, at the end of the paid time) and erase.
- **Daily:** renewal reminders for yearly and desk plans, and desk memberships lapse when their time is up.

## Install it

You need WordPress 6.5+ and PHP 7.4+.

1. Download the latest zip from the [Actions tab](../../actions) (the `chairside-zip` file on the newest
   green run), or build it with `bash bin/build-zip.sh`.
2. Plugins > Add New > Upload Plugin, choose the zip and activate it.
3. Chairside > Plans, then Chairside > Settings: make the pages, add the Stripe key and webhook.

## Developing

```bash
composer install
composer test-env
composer test
composer compat
```

Tests run on a real WordPress with a pretend Stripe, with SQLite by default (`WP_TESTS_DB=mysql` for
MySQL). GitHub Actions runs both databases on PHP 7.4 and 8.3.

## Licence

[GPL-2.0-or-later](LICENSE), like WordPress.
