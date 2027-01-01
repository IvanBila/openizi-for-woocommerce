# OpenIzi Payments for WooCommerce

**English** | [Português](README.pt.md)

[![CI](https://github.com/IvanBila/openizi-for-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/IvanBila/openizi-for-woocommerce/actions/workflows/ci.yml)

WooCommerce payments in Mozambique through the Millennium bim [OpenIzi API](https://github.com/IvanBila/openizi).

This is not an official Millennium bim plugin.

> **Status:** tested with a simulated bank only. Test it in the bank's sandbox before you accept real payments.

![Payment options, confirmation request and service payment reference](docs/checkout.png)

## Payment options

| Option                | What the customer does                                     | Refund from WooCommerce |
| --------------------- | ---------------------------------------------------------- | ----------------------- |
| Referência IZI        | Confirms the payment on the phone (USSD)                   | Full amount             |
| QRCode SmartIZI       | Scans a QR code with the SmartIZI app                      | Full amount             |
| M-Pesa                | Enters the PIN on the phone                                | Full amount             |
| e-Mola                | Enters the PIN on the phone                                | Full amount             |
| Pagamento de Serviços | Pays an entity and reference at an ATM or in a banking app | No                      |

It works with the classic and the block checkout, in Portuguese and English.

## Requirements

- WordPress 6.5, WooCommerce 8.3 and PHP 7.4, or later
- Store currency set to Mozambican metical (MZN)
- A public HTTPS site
- An OpenIzi contract with Millennium bim: a subscription key and a contract code for each environment

## Installation

1. Download [openizi-for-woocommerce.zip](https://github.com/IvanBila/openizi-for-woocommerce/releases/latest/download/openizi-for-woocommerce.zip) from the latest release.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the ZIP and activate it.
3. Go to **WooCommerce → Settings → Payments → OpenIzi** and enter the sandbox key and contract code.
4. Select only the payment options in your contract.
5. Test each option, then switch the environment to production.

## Settings

Everything is set in WordPress, under **WooCommerce → Settings → Payments → OpenIzi**. No code is needed.

| Setting                         | Notes                                                                                            |
| ------------------------------- | ------------------------------------------------------------------------------------------------ |
| Subscription key, contract code | Issued by the bank, with separate fields for the sandbox and production                          |
| Payment options                 | Service payment references also need an entity                                                   |
| Logo URL                        | White version of the bank's official logo. The name is shown as text if empty                    |
| Sandbox simulator               | The order total sets the result: 250 or 500 fails, 300 or 400 is rejected, anything else is paid |
| Production URL                  | The bank's manual does not state it. Confirm it with the bank before going live                  |
| Entity, days to pay             | The 5-character entity assigned by the bank, and how long a reference stays valid                |

### Optional: credentials in `wp-config.php`

Developers who prefer to keep the credentials out of the database can define any of these constants. Each one replaces its field in the settings.

```php
define( 'OPENIZI_SANDBOX_SUBSCRIPTION_KEY', 'your-key' );
define( 'OPENIZI_SANDBOX_CONTRACT_CODE', '00000000' );
define( 'OPENIZI_PRODUCTION_SUBSCRIPTION_KEY', 'your-key' );
define( 'OPENIZI_PRODUCTION_CONTRACT_CODE', '00000000' );
```

## How a payment is confirmed

1. The plugin sends the payment request from the server. The browser never receives the credentials.
2. The bank notifies the site at `/wp-json/openizi/v1/notification`. Notifications are not signed, so they only trigger a check.
3. The plugin asks the bank for the payment status, and completes the order only if it is paid with the same amount and option.
4. Pending payments are also checked while the customer waits, and in the background if no notification arrives.

## When an order needs attention

WordPress shows a notice, and the order notes explain the reason.

| Situation                                 | What to do                                                         |
| ----------------------------------------- | ------------------------------------------------------------------ |
| The bank did not answer a payment request | Check with the bank before asking for another payment              |
| The order was paid twice                  | Refund the duplicate through the bank                              |
| The amount or order total does not match  | Check the payment with the bank, then complete or refund the order |
| The bank gave no final result after a day | Check the payment with the bank                                    |

Then choose **Mark OpenIzi payments as reviewed** in the order actions.

## Customisation

- Copy a file from `templates/openizi/` to `woocommerce/openizi/` in your theme to change its markup.
- Use the `openizi_base_url` and `openizi_notification_url` filters to change the API address or the address sent to the bank.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## Licence

[MIT](LICENSE). The names and trademarks of Millennium bim, M-Pesa and e-Mola belong to their owners.
