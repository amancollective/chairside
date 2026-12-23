=== Chairside ===
Tags: dental, membership plan, subscriptions, stripe, dentist
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell and renew dental membership plans on your practice's own site, with card payments through your own Stripe account.

== Description ==

Chairside helps a dental practice run an in-house membership plan for patients without insurance, on its own WordPress site.

**For patients**

* Plan cards with prices and what's included, and a sign-up form for the main member and family.
* They pay by card on Stripe's own secure page, and the plan renews by itself each month or year.
* A "My membership" page reached by a one-hour email link: their plan, member number, who's covered, what they've used this year, a printable member card, and a button to change their card or cancel on Stripe's page.
* Welcome email, renewal reminder before yearly plans renew, and a note if a payment fails.

**For the practice**

* Plans with a yearly or monthly price, a price per extra family member, and benefits like "2x Checkup and clean" that count uses each membership year.
* A member list with search, status filters, a rough monthly income figure and a CSV download.
* Each member's page: who's covered, benefits used with a Record visit button, notes and history, and cancel.
* Patients who pay at the front desk: add them yourself, record each payment, get reminders before they end, and they lapse when their time runs out.
* Emails to the practice for new members, failed payments and cancellations.
* Plans and sign-up blocks for the editor, and shortcodes: `[chairside_plans]`, `[chairside_join]`, `[chairside_account]`.

Payments go straight to the practice's own Stripe account. Chairside never sees or stores card numbers and charges no fee.

This plugin manages memberships and payments. It doesn't give dental, legal or tax advice, and the rules for membership plans differ by place: check what yours ask for, such as saying the plan is not insurance.

== Installation ==

1. Install and activate Chairside.
2. Add your plans in Chairside > Plans.
3. In Chairside > Settings, make the plans, join and member pages, check them, and publish them.
4. Paste your Stripe secret key. In Stripe, add the webhook address shown on the settings page with the events listed there, and paste its signing secret.
5. Keys can also go in wp-config.php as `CHAIRSIDE_STRIPE_KEY` and `CHAIRSIDE_WEBHOOK_SECRET`.

Without a Stripe key, the form still takes sign-ups and emails the practice to take the first payment at the desk.

== Frequently Asked Questions ==

= Who can see members? =

Administrators. To let front desk staff use Chairside, give them a capability with the `chairside_capability` filter, for example `add_filter( 'chairside_capability', fn() => 'edit_pages' );`.

= What happens if I change a plan's price? =

New members pay the new price. Stripe keeps charging existing members what they joined at.

= How do I delete a patient's details? =

Open the member and use "Delete this member's details" at the bottom. Stop card renewals first. Uninstalling keeps member records unless `CHAIRSIDE_DELETE_DATA` is set to true in wp-config.php.

== Services and privacy ==

Chairside sends data to Stripe (https://stripe.com) only when the practice adds a Stripe key:

* When a patient signs up, their email, plan name, price and a member number go to Stripe to open a Stripe Checkout page. The patient types their card details on Stripe's page.
* When a patient opens "Change card or cancel", their Stripe customer id goes to Stripe to open Stripe's customer page.
* When the practice stops a card membership, the subscription id goes to Stripe.
* Stripe sends payment events back to your site's webhook address.

Stripe's terms: https://stripe.com/legal/ssa and privacy policy: https://stripe.com/privacy

Member details (names, email, phone, dates of birth if you ask for them, and visits recorded) are stored in your WordPress database.

== Changelog ==

= 1.0.0 =
* First release.
