# Publish Check

Finds accessibility, link and writing problems in the block editor before a post goes live, with one-click fixes.

![Publish Check in WordPress](docs/screenshot.png)

- **Accessibility:** missing alt text, skipped heading levels, text that is hard to read on its background, vague links such as "click here"
- **Links:** broken links on your own site, links to drafts, empty and insecure links
- **Writing:** leftover placeholder text, very long paragraphs, missing title or featured image
- **Show me** jumps to the problem, and heading problems have a one-click fix

## Install

1. [Download publish-check.zip](../publish-check.zip?raw=true).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip and activate it.
3. Open a post and click the checklist icon at the top right. The results also show when you press **Publish**.

Requires WordPress 6.6+ and PHP 7.4+. Tested on WordPress 7.2 with PHP 8.3.

## How it works

- The checks are plain JavaScript functions, separate from the editor, so they can be tested on their own.
- Contrast uses the WCAG 2 formula and understands theme colors.
- Links are checked through a REST endpoint that only ever contacts your own site, which prevents server-side request forgery (SSRF).
- It uses the React libraries that WordPress ships, so there is no build step.

## Good to know

Links to other websites are not checked. Automatic checks find common problems, not every one.

## Tests

```
npm test
composer install
composer lint
```

## License

[GPL-2.0-or-later](LICENSE)
