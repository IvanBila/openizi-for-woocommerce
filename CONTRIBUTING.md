# Contributing

Create a branch from `main` and open a pull request.

## Checks

The tests need MySQL and a WordPress folder with WooCommerce in `wp-content/plugins`.
The bank is simulated: no test calls the OpenIzi API.

> The tests erase the database they use. Give them an empty one.

```bash
composer install
composer lint

export WP_CORE_DIR=/path/to/wordpress
export WP_TESTS_DB_HOST=127.0.0.1 WP_TESTS_DB_NAME=wptest WP_TESTS_DB_USER=wp WP_TESTS_DB_PASSWORD=wp
composer test
```

## Rules

- Follow the [OpenIzi specification](https://github.com/IvanBila/openizi). Do not guess behaviour it does not cover.
- Complete an order only after `getPaymentStatus` reports it as paid. Notifications are not signed.
- Treat an unanswered payment request as possibly paid. Never repeat it automatically.
- Never log phone numbers, subscription keys or contract codes.
- Use placeholders in tests and documentation.

## Translations

Keep `README.md` and `README.pt.md` in step.

The source text is in English. After changing it, update the files in `languages/` with [WP-CLI](https://wp-cli.org):

```bash
wp i18n make-pot . languages/openizi-for-woocommerce.pot --exclude=tests,vendor
wp i18n update-po languages/openizi-for-woocommerce.pot languages/
wp i18n make-mo languages/
```

## Building the ZIP

```bash
git archive --prefix=openizi-for-woocommerce/ -o openizi-for-woocommerce.zip HEAD
```
