# Changelog

## 1.0.4 - 2026-12-23
- Load the tracker directly on sites that use Cloudflare Rocket Loader, so visitors who leave quickly are counted.

## 1.0.3 - 2026-12-15
- The setup guide now links to the 7-day Pro trial for new Hitsteps accounts.

## 1.0.2 - 2026-12-12
- The tracking code is now bound to your site's own hosts. It is only added for the resolved site URL, every language URL and any `hitsteps.analytics.hosts` you declare; a request on an unrecognized host gets no tracking code.
- A malformed configuration can no longer select the wrong analytics destination: a `hitsteps.analytics.code` that is not a string is refused instead of falling back to the `HITSTEPS_SITE_CODE` environment variable, and an `enabled` value that is neither true nor false counts as off and is logged.

## 1.0.1 - 2026-12-01
- The tracking code now loads from hitsteps.dev, our own branded domain, so it is easy to recognize in your page source and privacy tools.
- Pages that already carry a Hitsteps tracking code, from either hitsteps.dev or edgecdnplus.com, keep exactly one copy.

## 1.0.0 - 2026-12-01
- Initial release: adds the Hitsteps tracking code to the public pages of your Kirby site.
- Set the code in `config.php` (`hitsteps.analytics.code`) or with the `HITSTEPS_SITE_CODE` environment variable.
