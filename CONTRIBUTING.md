# Contributing

```bash
composer install
composer test                  # unit tests
composer bench                 # speed
php conformance/adapter.php    # used by the kit below
```

| Check | Command |
|---|---|
| Conformance, with a clone of the [hub](https://github.com/bodenberg/appdimens) | `python3 ../appdimens/conformance/run.py -- php conformance/adapter.php` |
| CSS against appdimens-web in Chromium, with a built clone and `npm i --no-save playwright` | `node tests/browser/compare.mjs ../appdimens-web` |
| Text recorded from appdimens-web | `node tools/web-fixtures.mjs ../appdimens-web` |
| Laravel | `composer require --dev -W orchestra/testbench`, then `vendor/bin/phpunit --testsuite laravel` |
| Symfony | `composer require --dev -W symfony/framework-bundle symfony/twig-bundle`, then `vendor/bin/phpunit --testsuite symfony` |
| WordPress, with WP-CLI and a database | `tests/wordpress/run.sh` |
| Static analysis | `composer require --dev phpstan/phpstan`, then `vendor/bin/phpstan` |

Do not commit the changes that `composer require` makes to `composer.json`.

The math follows the [specification](https://github.com/bodenberg/appdimens/blob/main/conformance/SPEC.md). Propose a
change to it in the hub first.
