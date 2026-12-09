# Chatwoot sync (local_chatwootsync)

Adds an optional WhatsApp consent checkbox to Moodle's self-registration form and, when a new user ticks it,
creates or updates their contact in [Chatwoot](https://www.chatwoot.com/) with the opt-in labels and
attributes. It also offers a webhook so that Chatwoot automation rules can record later opt-ins and opt-outs
requested from WhatsApp.

## What it does

- **Sign-up form**: adds the checkbox *"I want to receive communications about new courses and new content in
  my courses via WhatsApp (I can unsubscribe anytime)."*, unticked by default. Moodle's own form has no phone
  number, so the plugin also adds an optional **Phone** field (saved as the user's `phone1`), unless the site
  already puts one there. The checkbox needs a phone number: it stays disabled while the field is empty, and
  the form refuses an opt-in without one.
- **On account creation**: if the box was ticked and the new account's email and phone match the ones entered
  in the form (within five minutes), the plugin looks the contact up in Chatwoot by phone, creates it in the
  chosen inbox if it does not exist, sets the opt-in attributes (yes/no and date) and adds the opt-in label
  (removing the opt-out one).
- **Webhook** (`/local/chatwootsync/webhook.php?action=optin|optout&key=…`): for Chatwoot automation rules
  with the action *Send webhook event*, e.g. when an incoming WhatsApp message says "STOP". It switches the
  contact's labels and attributes. The exact URLs, with their secret, are shown on the settings page.
- **Never blocks registration**: if Chatwoot is unreachable or not configured, the account is created anyway
  and the error is reported through Moodle's developer debugging.

Accounts created any other way (administrators, uploads, web services, other authentication methods) are
never sent to Chatwoot.

## Requirements

- Moodle 4.5 to 5.3, PHP 8.1 or later.
- Self-registration enabled (*Site administration › Plugins › Authentication › Manage authentication ›
  Self registration*, usually *Email-based self-registration*).
- A Chatwoot account with an API access token, an inbox (for example a WhatsApp channel), two contact labels
  for opt-in and opt-out, and the contact custom attributes you want to fill in (opt-in, opt-in date, opt-out,
  opt-out date).

## Installation

1. Copy the plugin to `local/chatwootsync` in your Moodle code (`public/local/chatwootsync` from Moodle 5.1),
   or install it from *Site administration › Plugins › Install plugins*.
2. Visit *Site administration › Notifications* to finish the installation.

## Configuration

*Site administration › Plugins › Local plugins › Chatwoot sync*:

1. Enter the **Chatwoot base URL** (without a trailing slash), the **account ID** and the **API access token**,
   and save.
2. The page then loads from Chatwoot the lists to choose the **inbox**, the **opt-in and opt-out labels** and
   the **custom attributes**. Choose them and save.
3. To record opt-ins and opt-outs requested from WhatsApp, create two automation rules in Chatwoot
   (*Settings › Automation*), for incoming messages in that inbox that contain your opt-in or opt-out word,
   with the action *Send webhook event* and the URLs shown under *Opt-in and opt-out from Chatwoot*. Those
   URLs contain the webhook secret: anyone who has them can change the opt-in of any contact. Changing the
   secret requires updating the rules.

## Privacy

The plugin implements Moodle's Privacy API: it declares that the name, email address and phone number of users
who give consent are sent to the external Chatwoot instance. It stores no personal data in Moodle other than
the phone number in the user's own profile. Data held in Chatwoot must be managed there.

## Development

Continuous integration with [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on GitHub
Actions: code checks, PHPUnit and Grunt on Moodle 4.5, 5.1, 5.2 and 5.3, with PostgreSQL and MariaDB.

## License

2026 Studio LXD <hello@studiolxd.com>

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General
Public License as published by the Free Software Foundation, either version 3 of the License, or (at your
option) any later version. See [LICENSE](LICENSE).
