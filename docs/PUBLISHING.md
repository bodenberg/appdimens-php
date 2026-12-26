# Publishing

Nothing is published yet. Publishing is a decision of the owner of the project.

## Before the package is published

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/bodenberg/appdimens-php" }],
    "require": { "bodenberg/appdimens": "dev-main" }
}
```

## Packagist

1. Merge into `main` with the CI green. The version is in `src/Version.php`, `wordpress/appdimens/appdimens.php` and
   `wordpress/appdimens/readme.txt`; the build of the plugin fails when they differ.
2. Create the tag `v3.3.0`. Composer reads versions from tags, so `composer.json` has none.
3. Sign in to [packagist.org](https://packagist.org) with GitHub and submit
   `https://github.com/bodenberg/appdimens-php`. The name `bodenberg/appdimens` reserves the vendor `bodenberg` for that
   account.
4. Let Packagist install its GitHub hook, so that new tags appear by themselves.

## WordPress plugin directory

This is optional, because the zip can be installed by hand. It needs a WordPress.org account, the zip sent at
<https://wordpress.org/plugins/developers/add/>, and a review by their team. They accept licenses compatible with the GPL.
Apache 2.0 is compatible with version 3 of the GPL, not with version 2, so ask them before you submit.
