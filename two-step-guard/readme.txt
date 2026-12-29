=== Two-Step Guard ===
Tags: two-factor, 2fa, login, security, authenticator
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Protects WordPress logins with a 6-digit code from an authenticator app, plus recovery codes.

== Description ==

* Works with any authenticator app (Google, Microsoft, 1Password and others)
* 10 recovery codes for a lost phone, each usable once
* Require it by role, for example for all administrators
* Admin reset for a user who is locked out
* Blocks password logins through XML-RPC, a common way around two-step login. Application passwords still work

Needs MySQL or MariaDB. If you lose both your phone and your recovery codes, and no other administrator can reset you, rename the plugin's folder to turn it off.

QR codes: qrcode-generator by Kazuhiko Arase (MIT), https://github.com/kazuhikoarase/qrcode-generator

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin > Upload Plugin.
2. Choose two-step-guard.zip, install it and activate it.
3. Go to Users > Two-step login (or Profile > Two-step login), scan the picture with your app and enter the code.

== Changelog ==

= 1.0.0 =
* First release.
