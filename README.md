# DmLab_ProfitGa4

> The profit of every order, in Google Analytics 4.

[![CI](https://github.com/dmlab-work/module-profit-ga4/actions/workflows/ci.yml/badge.svg)](https://github.com/dmlab-work/module-profit-ga4/actions/workflows/ci.yml) [![codecov](https://codecov.io/gh/dmlab-work/module-profit-ga4/graph/badge.svg)](https://codecov.io/gh/dmlab-work/module-profit-ga4) [![Packagist Version](https://img.shields.io/packagist/v/dmlab/module-profit-ga4)](https://packagist.org/packages/dmlab/module-profit-ga4) [![Downloads](https://img.shields.io/packagist/dt/dmlab/module-profit-ga4)](https://packagist.org/packages/dmlab/module-profit-ga4) [![PHP](https://img.shields.io/packagist/dependency-v/dmlab/module-profit-ga4/php)](https://packagist.org/packages/dmlab/module-profit-ga4) [![License](https://img.shields.io/packagist/l/dmlab/module-profit-ga4)](LICENSE) ![Magento](https://img.shields.io/badge/Magento-2.4-orange)

Google Analytics 4 channel of [DmLab_ProfitCore](https://github.com/dmlab-work/module-profit-core). It adds the profit of an
order to your property as an event of its own, sent from the server. Revenue and purchases stay as your tag reports them,
and nothing about profit reaches the browser.

## Install
```bash
composer require dmlab/module-profit-ga4
bin/magento module:enable DmLab_ProfitCore DmLab_ProfitGa4
bin/magento setup:upgrade
```

## Requirements
Magento 2.4.7+ · PHP 8.2–8.5 · Magento cron · a Google tag of this property on the shop

## Set up
**Google Analytics**
1. Admin → Data streams → your web stream → Measurement Protocol API secrets: create a secret. This needs the Editor role.
2. Copy the measurement ID of the same stream. It must be the one your tag uses.

**Magento**: Stores → Configuration → DMLab → Profit → Google Analytics 4 (per website)

![Google Analytics 4 settings](.github/images/config.png)

3. Enter both and choose EU if your property collects data there. Save, then **Test Connection**.
4. Switch the channel on.

**Google Analytics** again

5. Admin → Custom definitions → Custom metrics: create the metric "Profit" with the event parameter `profit` and the unit
   Currency, as revenue data. If you like, add the calculated metric "Margin" = `{Profit} / {Purchase revenue}`.
6. After the next order look for `order_profit` in Realtime. The metric is filled in reports and explorations 24 to 48 hours
   later.

The connection test checks the format of a made-up message with Google's validation server, which does not check the
measurement ID or the secret. An order counts as sent as soon as Google received it; Google reports no errors after that.
Only step 6 shows that both values are right.

**Test Mode** does the same with real orders. Nothing is recorded, and these orders are not sent later.

## What is sent

| Event | When | `profit` | `transaction_id` |
|---|---|---|---|
| `order_profit` | once per order, with the time of the order | profit of the order; a loss is 0 | order number, as in the `purchase` of most tags |
| `order_profit_change` | after a refund or cancellation, up to 90 days after the order | the difference, usually negative | order number with a suffix |

- Both carry the `currency`, the base currency of the shop. Analytics cannot change an event, so the metric is the sum of
  both; a fully refunded order ends at 0.
- `order_profit` joins the session of the order, so profit can be split by source, campaign or landing page. Google does this
  only if the event arrives within 24 hours of the start of the session; an order that is sent later can stay without
  a source.
- `order_profit_change` belongs to no session. By day it stands on the day it is sent, by channel under "Unassigned".
  Profit by campaign is therefore the profit at the time of the order.
- Do not import `order_profit` into Google Ads if the
  [Google Ads channel](https://github.com/dmlab-work/module-profit-google-ads) is on: the profit would be counted twice.

## Consent
An order needs `analytics_storage`. How strict that is depends on the consent mode of the core:

| Core mode | Granted | Unknown | Denied |
|---|---|---|---|
| Only with consent | sent | not sent | not sent |
| Always, except after a refusal | sent | sent | not sent |
| Always | sent | sent | not sent |

Only the cookies `_ga` and `_ga_<ID>` of the tag are read and sent. No email, phone or IP address ever is.

## Limits
- An order without the cookie `_ga` is not sent (`no_identifier`): Analytics would not know whose it is.
- Without the session cookie the order is sent, but stands under "Unassigned".
- An order is sent up to 71 hours after it was placed. Google gives older events another time.
- A tag with its own cookie prefix, or a server container that renames the cookies, is not supported.
- Of a multi-address checkout at most one order is sent.
- After a change of the measurement ID, orders sent before are no longer corrected.
- If Google did not answer, the order waits as `unknown`, because a repeat could count twice. Release it with
  `bin/magento dmlab:profit:outbox:send --channel=ga4 --order=42 --accepted`, or send it again with `--force` instead of
  `--accepted`.

Failed requests are in `var/log/system.log`, without the secret and without personal data.

## Tests
```bash
vendor/bin/phpunit -c Test/Unit/phpunit.xml    # PHPUnit 11.5 / 12.5
vendor/bin/phpunit -c Test/Unit/phpunit9.xml   # PHPUnit 9, Magento 2.4.7
```
Integration tests: see `Test/Integration/phpunit.xml`. No test contacts Google.

## License

[OSL-3.0](LICENSE)
