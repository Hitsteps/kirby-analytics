# Hitsteps Analytics for Kirby

Watch live visitors, page activity and heatmaps for your Kirby site. Hitsteps Analytics adds your Hitsteps tracking code to the public pages of your site, so there is no template to edit.

![Hitsteps live visitors and visitor journey, example data](https://raw.githubusercontent.com/Hitsteps/kirby-analytics/main/docs/images/live-visitors.png)

![Hitsteps click heatmap on a page, example data](https://raw.githubusercontent.com/Hitsteps/kirby-analytics/main/docs/images/click-heatmap.png)

See each step for Kirby, including how to check your first visit, in the [Kirby install guide](https://www.hitsteps.com/plugin/?type=kirby).

## Requirements

- Kirby 4, 5 or 6
- PHP 8.1 or later (as your Kirby version requires)
- A Hitsteps account. [Create a Hitsteps account](https://www.hitsteps.com/register.php?utm_source=kirby&utm_medium=plugin&utm_campaign=kirby_plugin), add your website during setup and copy its site code. New accounts choose a plan and confirm a card to start the 7-day trial. Billing starts after the trial unless you cancel before it ends.

## Installation

With Composer:

```bash
composer require hitsteps/kirby-analytics
```

Or download the ZIP of the latest release, unpack it and put the `kirby-analytics` folder into `site/plugins/`.

Or as a Git submodule:

```bash
git submodule add https://github.com/Hitsteps/kirby-analytics.git site/plugins/kirby-analytics
```

## Setup

1. Copy your site code: the 32 characters that follow `code=` in the tracking code. During setup, Hitsteps shows it on the tracking code page after you add your website. With dashboard access, it is in the Tracking Code section of your Hitsteps site settings.
2. Put it in place of `YOUR_SITE_CODE` in `site/config/config.php` (your 37-character site code works too):

```php
<?php
return [
    'hitsteps.analytics.code' => 'YOUR_SITE_CODE',
];
```

3. Open your published site in a private window or on a phone where your visits are not excluded. Loading the code alone does not confirm a visit.
   - Signed up directly and still waiting to start your trial? Within seven days of signup, return to the tracking code page in Hitsteps. Look for “First visit recorded”.
   - Already have dashboard access? Open the live dashboard and look for your visit.

To keep the code out of your repository, leave the option out and set the `HITSTEPS_SITE_CODE` environment variable on your server instead. A domain-specific config file such as `config.example.com.php` keeps tracking on your live site only.

### Which hosts it counts

The code is bound to your site's own hosts: the URL in your Kirby config, your site root URL and every language URL. Tracking is only added when a request actually arrives at one of those hosts. `www` and the bare domain match as the same host.

If your Kirby site is reachable on a host that is not in your Kirby config (an alternate domain, a preview alias), declare it:

```php
<?php
return [
    'hitsteps.analytics.code' => 'YOUR_SITE_CODE',
    'hitsteps.analytics.hosts' => ['example.com', 'alias.example.com'],
];
```

A request for an unrecognized host gets no tracking code, and the reason is written to your PHP error log once. Because the code never silently applies elsewhere, a copy of your config that ends up on another domain cannot load that domain's analytics under your name.

In your Hitsteps dashboard, or on the tracking code page while your account is pending, make sure the code you copied belongs to the site you are viewing. The plugin can verify the code's format and binding, but only your Hitsteps account can confirm which code belongs to which site.

## What it adds

One script tag, placed before the closing `</head>` of your front-end HTML pages:

```html
<script data-cfasync="false" src="https://hitsteps.dev/code?code=YOUR_CODE" async></script>
```

The Panel, the API, content representations (JSON, XML, RSS), the error page, drafts and previews, pages reached on a host the code is not bound to, and pages that already contain a Hitsteps tracking code are left unchanged. Remove any Hitsteps code you pasted into your templates earlier, so each page keeps one copy.

Your consent popup, masking and privacy choices stay in your Hitsteps site settings. Mention Hitsteps in your privacy policy.

## Switching it off and removing it

To pause tracking, set `'hitsteps.analytics.enabled' => false` in your config (the strings `"0"`, `"false"`, `"off"` and `"no"` count as off too), or rename the plugin folder to `_kirby-analytics`. Any other value for `enabled` counts as off and is logged, so a typo cannot turn tracking back on by accident.

To remove it, run `composer remove hitsteps/kirby-analytics` or delete the `site/plugins/kirby-analytics` folder, then delete the `hitsteps.analytics.*` lines from your config.

If you use Kirby's page cache, empty `site/cache` after switching tracking on or off so cached pages follow at once.

## Support

support@hitsteps.com
