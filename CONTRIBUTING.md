# Contributing to Chairside

Thanks for helping. Chairside holds patients' details and takes their money, so changes must never log card data, trust an unsigned Stripe event, or charge twice.

## Before you start

- **Bugs:** open an issue. Say what you did, what you expected and what you saw, and which WordPress and PHP versions the site runs.
- **Ideas:** open an issue before writing code, so we can agree on the shape first.
- **Small fixes** (typos, docs, a clear bug) can go straight to a pull request.

## Working on the code

You need PHP 7.4+ and [Composer](https://getcomposer.org).

```bash
composer install
composer test-env   # the test site's database drop-in
composer test       # tests on a real WordPress
composer compat     # PHP 7.4 compatibility check
bash bin/build-zip.sh   # the installable zip, in dist/
```

| Path | What it does |
| --- | --- |
| `chairside.php` | Plugin header and autoloader |
| `includes/Join.php` | Plan cards, sign-up form, return from Stripe |
| `includes/Stripe.php` | Stripe calls and webhook signatures |
| `includes/Webhook.php` | Stripe events |
| `includes/Members.php` | Joining, paying, failing, ending |
| `includes/Account.php` | The patient's membership page |
| `includes/Renewals.php` | Daily reminders and lapsing |
| `includes/Admin.php` | The Chairside screens |
| `tests/` | Tests on a real WordPress with a pretend Stripe |
| `tests/` | Tests on a real WordPress. |

## Guidelines

- **Plain language.** Site owners and their visitors read every message. Say what to do, not what went wrong inside.
- **Escape on output, and check permissions and nonces on every form.**
- **No outside services unless the site owner turns them on**, and say in `readme.txt` what is sent where.
- Add or update tests with your change, and run `composer test` and `composer compat` before opening a pull request.

By contributing, you agree that your contribution is licensed under the [GPL-2.0-or-later](LICENSE).

## Be kind

Assume good intent, keep feedback about the work, and help newcomers. Harassment of any kind isn't welcome here.
