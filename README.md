# Dale Enterprise Connect for WooCommerce — contributor guide

This directory is the distributable WordPress plugin. Dale Enterprise is a
hosted service at [dalesuite.com](https://dalesuite.com); the PHP in this
directory is released under GPL-2.0-or-later.

## Release checklist

1. Update the plugin header `Version`, the `VERSION` constant, `readme.txt`
   `Stable tag`, and its changelog in the same change.
2. Run `php -l dale-enterprise-connect.php` and `php -l uninstall.php`.
3. Test a new order and an order-status update with a valid Dale Enterprise
   channel. Confirm a successful delivery and, separately, the bounded retry
   path. When WooCommerce's Action Scheduler is available, deliveries must
   appear in its `dale-enterprise-connect` group.
4. Confirm that an invalid or non-HTTPS receiving address cannot be
   saved, and that no data is sent before a store administrator configures a
   channel.
5. Package only this directory's plugin files. Exclude `.git`, local editor
   files, test fixtures, credentials, and WordPress.org artwork.

Create the upload ZIP from the directory above this one so its top-level
directory is `dale-enterprise-connect/`:

```sh
zip -r dale-enterprise-connect.zip dale-enterprise-connect \
  -x 'dale-enterprise-connect/.git/*' \
  -x 'dale-enterprise-connect/.DS_Store' \
  -x 'dale-enterprise-connect/assets/icon-*.png' \
  -x 'dale-enterprise-connect/assets/icon.png'
```

## WordPress.org SVN submission

Import the plugin source into `/trunk`. Do **not** include directory artwork in
the plugin ZIP or in `/trunk`. Prepared icons currently live in
`integrations/wordpress/wporg-assets/` and are uploaded to the WordPress.org SVN
`/assets` directory only after the plugin is approved.

Prepare these exact PNG files before submission:

| SVN path | Exact dimensions |
| --- | --- |
| `/assets/banner-772x250.png` | 772 × 250 px |
| `/assets/banner-1544x500.png` | 1544 × 500 px |
| `/assets/icon-128x128.png` | 128 × 128 px |
| `/assets/icon-256x256.png` | 256 × 256 px |
| `/assets/screenshot-1.png` | 1200 × 900 px |

The banner and icon variants are the WordPress.org standard and must have the
filenames shown. WordPress.org does not impose a screenshot dimension; this
project standardizes `screenshot-1.png` at 1200 × 900 px so the readme and
submission package have a repeatable expectation. Add a `== Screenshots ==`
entry to `readme.txt` only when that asset is supplied.

Before submitting, review the WordPress Plugin Directory guidelines, verify
that the privacy section names dalesuite.com and the transmitted data, and
make the public description accurately state that a Dale Enterprise account
and configured channel are required.
