# Two-Step Guard

Protects WordPress logins with a 6-digit code from an authenticator app, plus recovery codes.

![Two-Step Guard in WordPress](docs/screenshot.png)

- **Works with any authenticator app** (Google, Microsoft, 1Password and others)
- **10 recovery codes** for a lost phone, each usable once
- **Require it by role**, for example for all administrators
- **Admin reset** for a user who is locked out
- **Blocks password logins through XML-RPC**, a common way around two-step login. Application passwords still work

## Install

1. [Download two-step-guard.zip](../two-step-guard.zip?raw=true).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip and activate it.
3. Go to **Users > Two-step login** (or **Profile > Two-step login**), scan the picture with your app and enter the code.

Requires WordPress 6.4+ and PHP 7.4+. Tested on WordPress 7.2 with PHP 8.3.

## How it works

- Codes follow the TOTP standard (RFC 6238) and are tested against its published values.
- The login cookie is only set after the second step, so a password alone never opens a session.
- Five wrong codes lock the second step for 15 minutes. A database lock makes parallel guesses count properly.
- A code cannot be used twice.
- App secrets are encrypted with a key from `wp-config.php`. Recovery codes are stored as hashes.
- The QR code is drawn in the browser, so the secret is never sent to another service.

## Good to know

Needs MySQL or MariaDB. If you lose both your phone and your recovery codes, and no other administrator can reset you, rename the plugin's folder to turn it off.

## Tests

```
composer install
composer test
composer lint
```

## License

[GPL-2.0-or-later](LICENSE)

QR codes: [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) by Kazuhiko Arase (MIT).
