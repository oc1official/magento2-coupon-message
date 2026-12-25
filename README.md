# Furman_CouponMessage 2.0.1

Tells apart a discount code that does not exist from a code that is valid but whose cart does not meet the rule's conditions. Each case can show its own message, configurable separately for every store view.

Tested on Magento Open Source 2.4.8-p2 and on Mage-OS 4.2.0 (Magento 2.4.9). Requires PHP ~8.2, ~8.3 or ~8.4 (see `composer.json`).

---

## Problem

Magento's `Magento\Checkout\Controller\Cart\CouponPost` only checks whether the quote has a `coupon_code` after totals are recalculated. If the rule exists but the cart does not meet its conditions (for example, the cart contains only products from excluded categories), the code is dropped from the quote and the controller shows the same message as for a typo. The customer thinks the code is broken.

## What the module does

After the cart controller runs, a plugin checks the database to see whether the code exists and is valid. It returns one of four statuses:

| Status | Condition | Behaviour |
|---|---|---|
| `unknown` | Code does not exist, the rule has no coupon (no-coupon rule), the coupon type does not fit the rule (see below), the store's website or customer group is not in the rule, the rule is inactive, or the rule's start date (`from_date`) is after today | Native message (unchanged) |
| `not_applicable` | Rule is active, within its dates and limits, but the cart does not meet its conditions | Message from configuration |
| `expired` | Rule `to_date` is in the past | Message from configuration (or the native message if its switch is set to No) |
| `used_up` | Coupon `usage_limit` is reached, the per-customer coupon limit (`usage_per_customer`) is reached, or the rule's `uses_per_customer` is reached. `uses_per_coupon` is not checked | Message from configuration (or the native message if its switch is set to No) |

Coupon types must fit the rule, as Magento accepts them:

| Rule type | Coupon type that fits |
|---|---|
| Auto-generated coupon (`coupon_type` 3) | Generated (`type` 1) |
| Specific coupon with auto-generation (`coupon_type` 2, `use_auto_generation` 1) | Generated (`type` 1) |
| Specific coupon without auto-generation (`coupon_type` 2, `use_auto_generation` 0) | Manual (`type` 0) |

Any other combination is `unknown`.

The checks run in this order: an inactive rule, a coupon type that does not fit the rule, or a rule outside the website or customer group is `unknown` even when its dates have passed or its usage limit is used up.

A mistyped code keeps the native behaviour. This is intentional.

The module only replaces the native "The coupon code "…" is not valid." error for that code. Other messages are left alone.

---

## Installation

Option A, Composer. Composer installs the package only from a repository that provides it, so register that repository first. Then run:

```bash
composer config repositories.furman-coupon-message vcs https://github.com/oc1official/magento2-coupon-message
composer require furman/module-coupon-message
bin/magento module:enable Furman_CouponMessage
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

Option B, copy the module folder to `app/code/Furman/CouponMessage`, then run:

```bash
bin/magento module:enable Furman_CouponMessage
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

---

## Configuration

**Stores → Configuration → Furman → Coupon Code Messages → General Settings**

| Field | Scope |
|---|---|
| Enable Module | Default / Website / Store View |
| Message Type | Default / Website / Store View |
| Separate message for conditions not met | Default / Website / Store View |
| Message: code valid, cart does not meet conditions | Default / Website / Store View |
| Separate message for expired code | Default / Website / Store View |
| Message: code expired | Default / Website / Store View |
| Separate message for exhausted code | Default / Website / Store View |
| Message: usage limit reached | Default / Website / Store View |
| Diagnostic Logging | Default only |

To set a text for one store view, switch the scope in the scope switcher, clear **Use Default Value**, and enter the text.

An empty message field means the module's default translated text for that status (for example "This discount code has expired."). The native Magento message comes back only when the matching "Separate message for ..." switch is set to No. Message Type applies to the cart page. In checkout and the API, the message is always shown as an error.

---

## Cart, checkout, REST and GraphQL

- **Cart page** (`checkout/cart/couponPost`): the controller plugin replaces the native error, and the message type from configuration applies.
- **REST and GraphQL** (applying a coupon to a cart): the module plugs into `Magento\Quote\Api\CouponManagementInterface`, which both use. Only core's "The coupon code isn't valid. Verify the code and try again." error is replaced, and the replacement is passed on as an error. Any other error passes through unchanged. If the cart is missing or inactive, the module does nothing and logs nothing.
- **Successful apply and removal**: the module does not interfere. Removing a code shows the native message.

---

## What is disclosed about a code

The module turns the native message into a specific one, so an attacker can learn the status of any code they try:

- `unknown` vs. `not_applicable` vs. `expired` vs. `used_up` is visible to whoever enters the code.
- Magento itself reveals whether a code exists when the cart is empty. The module does not change this.
- The module does not limit the number of attempts. Enable CAPTCHA or a rate limit on the server to slow down guessing.

---

## Diagnostics

Enable **Diagnostic Logging** (Default scope only) and check:

```bash
tail -f var/log/furman_couponmessage.log
```

Each attempt writes a line with the detected status and whether the message was replaced (`action=replaced`) or left native (`action=native`). The line contains the **full coupon code** and the **customer ID** (or `guest`), so treat the log as sensitive. Turn logging off when you are done.

If a message does not change on the storefront, run `bin/magento cache:flush` and clear any page cache or CDN cache. Configuration messages are stored in the `config` cache.

---

## Limitations

- **Native message matching.** For the submitted code, the module removes every error whose text is identical to Magento's native "not valid" message, whichever module added it. Errors with different text are kept.
- **Scope of the rule.** A rule with an empty website list matches no store, so it is treated as `unknown` for every store. A rule is also `unknown` for a store whose website is not in its list.
- **Errors inside the plugin.** Any exception inside the plugin is caught and logged. The cart then keeps the native behaviour and does not break.
- **Rule interaction.** A higher-priority rule with "Discard subsequent rules" enabled, or a customer group excluded from the website, can stop this rule from applying. The module then reports `not_applicable`, even though the reason for the rejection is different.

---

## Uninstallation

```bash
bin/magento module:disable Furman_CouponMessage
bin/magento setup:di:compile
bin/magento cache:flush
```

To remove the saved settings, delete the rows in `core_config_data` whose `path` starts with `furman_couponmessage`.

---

## Tests

The unit tests run without Magento and without a server. They need PHPUnit 10 or newer:

```bash
phpunit --bootstrap Test/bootstrap-local.php Test/Unit
```

---

## Structure

```
Furman/CouponMessage/
├── .gitignore
├── registration.php
├── composer.json
├── LICENSE
├── README.md
├── etc/
│   ├── module.xml
│   ├── di.xml                       # controller plugin, API plugin, dedicated logger
│   ├── config.xml                   # default values
│   ├── acl.xml
│   └── adminhtml/
│       └── system.xml               # settings per scope
├── Model/
│   ├── Config.php                   # reads configuration for a store
│   ├── CouponEvaluator.php          # determines the code status
│   ├── MessageResolver.php          # picks the message for a status
│   └── Config/Source/
│       └── MessageType.php
├── Plugin/
│   ├── CouponPostPlugin.php         # cart controller
│   └── CouponManagementPlugin.php   # REST and GraphQL
├── Logger/
│   ├── Logger.php
│   └── Handler.php
├── Test/
│   ├── bootstrap-local.php          # autoload and minimal Magento stubs for local runs
│   └── Unit/
│       ├── I18nTest.php
│       ├── ModuleNameTest.php
│       ├── PackageTest.php
│       ├── Model/
│       │   ├── CouponEvaluatorTest.php
│       │   └── MessageResolverTest.php
│       └── Plugin/
│           ├── CouponManagementPluginTest.php
│           └── CouponPostPluginTest.php
└── i18n/
    ├── en_US.csv
    ├── en_GB.csv
    ├── pl_PL.csv
    └── de_DE.csv
```

---

## Author

Artur Furmańczyk. Licensed under the MIT License (see `LICENSE`).
