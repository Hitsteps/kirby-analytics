# Changelog

## 1.0.1 - 2026-12-01
- The tracking code now loads from hitsteps.dev, our own branded domain, so it is easy to recognize in your page source and privacy tools.
- Pages that already carry a Hitsteps tracking code, from either hitsteps.dev or edgecdnplus.com, keep exactly one copy.

## 1.0.0 - 2026-12-01
- Initial release: adds the Hitsteps tracking code to the public pages of your Kirby site.
- Set the code in `config.php` (`hitsteps.analytics.code`) or with the `HITSTEPS_SITE_CODE` environment variable.
