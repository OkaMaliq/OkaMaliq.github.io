# 404 Rescue

Records the broken links your visitors hit, suggests the right page for each, and redirects people there.

![404 Rescue in WordPress](docs/screenshot.png)

- **List of broken links**, with visit counts and the page that links to them
- **Suggested page** for each one, even when the address has a typo
- **One-click or bulk fix** with a permanent (301) redirect
- **Count of rescued visits**, so you can see that it helps

## Install

1. [Download rescue-404.zip](../rescue-404.zip?raw=true).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip and activate it.
3. Go to **Tools > 404 Rescue**. Broken links appear there as visitors hit them.

Requires WordPress 6.4+ and PHP 7.4+. Tested on WordPress 7.2 with PHP 8.3.

## How it works

- Suggestions compare words, allow one typo per word, and never mix up numbers such as 2023 and 2024.
- Redirects only run on missing pages, so they can never hide a page that works.
- Redirects that would loop are refused.
- Visits are counted in one atomic database query, so simultaneous visitors are all counted.
- Scans by hacking bots are left out, the list is limited to 2,000 addresses, and old entries are removed after 90 days.
- No IP addresses or query strings are stored.

## Good to know

A page cache that serves 404 pages itself will hide those visits from the plugin.

## Tests

```
composer install
composer test
composer lint
```

## License

[GPL-2.0-or-later](LICENSE)
