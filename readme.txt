=== Email OTP & Two-Factor (2FA) for WooCommerce: ShivWeb Login Verification ===
Contributors: shivweb
Tags: email otp, otp login, 2fa, woocommerce, email verification
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free two-factor authentication (2FA) by email OTP for WordPress and WooCommerce logins, including the block checkout. No app, no API keys.

== Description ==

ShivWeb Login Verification is a free plugin that adds two-factor authentication (2FA) to WordPress and WooCommerce logins with a one-time password (OTP) sent by email. A user signs in with their password as usual, then types the code from their inbox. Someone who has stolen a password but cannot open the inbox stays locked out.

Your users don't need an authenticator app, and you don't need an SMS service, an account anywhere, or API keys. Codes go out through your site's own email, so the SMTP plugin you already use handles delivery.

Many people know this as two-step verification. It is one of the simplest ways to add login security to a WooCommerce store, because customers already have the one thing it needs: their email.

https://www.youtube.com/watch?v=-tv3M25RCyk

= How a login works =

1. The user enters their username and password as normal, on any login form.
2. The plugin emails them a one-time code and holds the session.
3. They type the code on a clean verification screen.
4. They continue exactly where they were going: My Account, the checkout, the dashboard or the page they asked for.

Until the code is entered, the session can't do anything else. It can't open other pages, call admin-ajax, use the REST API, post comments or place an order. The check runs on the server, so it can't be skipped by closing a popup or turning off JavaScript. The verification screen itself works without JavaScript too.


= What makes it different =

A code field added to one login form only protects that form. This plugin checks the session itself, on the server, after any login. That one design choice is why it covers logins that never show a form, like the WooCommerce block checkout, and why a held session can't sneak past through admin-ajax, the REST API or the comment form.

It is also built to be easy to trust. There is no account to create, no external service in the middle, no bundled libraries and no hidden upsell. There is no paid version and no monthly allowance of codes to use up, because every code goes out through your own mail setup. The settings fit on one screen, and the safety switches are there from the first minute.

= Who it's for =

* WooCommerce stores that want OTP verification for customer logins, without asking customers to install an app.
* Membership, course and community sites that want two-factor authentication for specific user roles.
* Agencies and freelancers who want simple login security on client sites, with a recovery path that can't lock the client out.
* Any site that wants email verification for new sign-ups, to stop spam registrations made with made-up email addresses.


= What your customers see =

After the password, customers see a short, calm page titled "Verify your email". It shows the address the code went to, partly masked, so they know which inbox to check. They type the six digits and continue.

If the email is slow, a "Send a new code" link appears after a short countdown. A "Log out" link is always there if they want to stop. When they get a code wrong, the message says so in plain words and the field is ready for another try.

The email itself is short: a greeting with their name, the code in large bold digits, how many minutes it stays valid, and a line saying they can ignore the message if they didn't try to sign in.

= Choose who needs a code =

Enforcement is role based. Tick the roles that should verify and leave the rest alone. Out of the box only the Customer role is selected, so a store can protect shopper accounts without changing how the team logs in. You can add Subscriber, Author, Editor, Shop manager, Administrator or any custom role your other plugins create.

Administrators are not asked for a code unless you tick that role. We suggest testing the flow with a customer account first, then adding your own role once you have seen it work.

= Two-factor authentication for WooCommerce =

The plugin was built for WooCommerce from the start, and it covers every place a customer can log in:

* the My Account login form
* the classic checkout's returning customer login
* the WooCommerce block checkout, which signs customers in through the Store API in the background
* wp-login.php and wp-admin

A code field added to the login form never appears in the block checkout, because the block checkout signs customers in without showing that form. This plugin checks the session after login, on the server. While a session is waiting for its code, the Store API refuses checkout requests, and a small script sends the shopper to the verification screen. After they verify, they land right back at checkout with their cart intact.

It also guards the less visible WooCommerce routes, such as wc-ajax requests and legacy wc-api callbacks, so a held session can't slip through a side door. Payment gateway callbacks that come server to server are not affected.

The plugin declares compatibility with WooCommerce's High-Performance Order Storage (HPOS) and the cart and checkout blocks. WooCommerce is optional: on a site without it, the plugin protects wp-login.php, wp-admin and every other login the same way.

= Email verification at registration =

You can also require new sign-ups to confirm their email address with a code. This is WooCommerce customer email verification that happens before the account is used, and it works on the WordPress register form and the WooCommerce My Account register form.

* On register forms, a small popup asks for the code before the account is created. A typo in the email address is caught on the spot.
* Checkout sign-ups can't be verified before the account exists, so they are verified right after, at the customer's first session.
* Accounts that never verify are removed automatically after a two-day grace period. Accounts with a WooCommerce order and accounts with editing rights are always kept.

Because the address has to receive a real code, this cuts down spam registrations and fake accounts made with made-up email addresses.

= Trusted devices =

Customers who log in often don't want a code every time. When they enter a code, they can tick "Trust this device", and that browser skips the code for as many days as you choose. Set it anywhere from 1 to 365 days, or set it to 0 to turn the option off.

The trust lives in a secure cookie on that one browser, and only hashed tokens are stored on your site. Logging in from a new browser or another computer still asks for a code.

= You can't lock yourself out =

Login security plugins are known for locking site owners out. This one is built to make that very hard:

* Codes stay off until you prove your site can send email. You send yourself a test code from the settings screen and enter it, and only then can the switch be turned on. A broken mailer can't lock everyone out.
* Administrators are not gated unless you choose that role.
* If anything goes wrong later, one line in wp-config.php or one WP-CLI command turns everything off and releases every held session at once.


= Why add a second step to your login =

Passwords leak all the time. People reuse the same password across shops, newsletters and forums, and when one of those sites is breached, attackers try the leaked email and password pairs everywhere else. Phishing emails, now often written with AI tools, trick people into typing their password on fake pages. Either way, the attacker ends up with a working password.

A second step changes that. With email OTP verification switched on, a correct password is no longer enough. The attacker also needs a fresh code that was just sent to the account owner's inbox, and that code expires within minutes.

For a WooCommerce store this protects what customers trust you with: their saved addresses, their order history and their account details. For membership, course and community sites it stops shared or leaked passwords from becoming shared accounts.

= Good habits for login security =

Email codes work best alongside a few simple habits:

* Send email through an SMTP plugin or a transactional email service, so codes arrive in seconds and don't land in spam.
* Start with the Customer role, watch a few real logins, then add other roles.
* Tell your customers before you switch it on, for example in a store notice or a short email, so the new step doesn't surprise them.
* Keep "Trust this device" short on stores where people share computers.
* Encourage everyone, and especially your team, to protect their email account with its own two-step login, since that inbox is now the second step.

= Rate limits and abuse protection =

Every way of requesting or entering a code has a limit, so the code screen can't be used to flood an inbox or guess codes:

* a cooldown between "Send a new code" requests
* a maximum number of codes per login attempt
* a lockout after too many wrong codes, for a time you choose
* a cap on how many codes one account can receive in a set window
* per email and per IP limits on the sign-up popup

Codes are generated with a secure random generator and stored only as keyed hashes, never in plain text. Each code expires after the number of minutes you set.

= Email that arrives =

Codes are sent through `wp_mail()`, the same way WordPress sends password resets. If you use an SMTP plugin or a transactional email service, the codes go through it automatically.

You can change the sender name and address, the subject and the message. The email body supports simple HTML and these placeholders: {otp}, {site_name}, {user_name}, {user_email} and {validity_minutes}. Every message on the verification screen can be changed too, so the wording matches your store.

= Works with your setup =

* WordPress login (wp-login.php) and the admin area
* WooCommerce My Account, classic checkout and block checkout
* social login and other plugins that log users in through WordPress's normal login
* Ultimate Member, BuddyPress, bbPress, Tutor LMS, Easy Digital Downloads, Dokan and ProfilePress, each tested through its own login form
* WPS Hide Login, LoginPress, Limit Login Attempts Reloaded and Loginizer, each tested running alongside
* the REST API and XML-RPC: for roles that need a code, logging in there with the main password is blocked, so apps and scripts use Application Passwords instead
* persistent session storage such as Redis
* any SMTP or transactional email plugin

= Lightweight and private =

The plugin does one job. It adds no custom database tables, writes no log files and calls no outside service to send codes. Its data is one settings option, a few small user meta entries and the WordPress session record, which is cleared when the user logs out. Uninstalling removes all of it.


= Privacy and personal data =

To send a code, the plugin uses the email address already saved on the user's account. It doesn't collect any new personal data, and codes are never stored in a readable form. The only cookie it sets is the optional "Trust this device" cookie, which holds a random token, not personal details.

Codes are sent from your own site through your own mail setup. No third party sees them. This keeps the plugin simple to cover in your privacy policy: the email address is used to send a security code, and that is all.

= Accessibility and mobile =

The verification screen is built to work for everyone. The code field is a proper labelled input, error messages are announced to screen readers, and the layout fits small phone screens. The field is marked as a one-time code, so phones show a number keypad and can offer to fill the code in from the email. The screen is also kept out of search engines.

= For developers =

* `SWLV_DISABLE_OTP` in wp-config.php turns enforcement off for emergencies.
* WP-CLI: `wp swlv status`, `wp swlv disable` and `wp swlv reset-user <id|login|email>`.
* Filters: `swlv_enforce` to switch enforcement off in code, `swlv_abandoned_account_max_age` and `swlv_delete_abandoned_account` to control the sign-up cleanup, and `swlv_registration_ip_send_limit` for the sign-up throttle.

= Settings at a glance =

Everything lives on one screen under Settings, then Email Verification:

* Require a code at login, protected by the test-code check
* Roles that need a code
* Verify email at registration
* Code length, from 4 to 8 digits
* How many minutes a code stays valid
* The wait before "Send a new code" works again
* How many codes one login attempt may request
* How many wrong tries are allowed, and how long the lockout lasts
* How many codes one account may receive in a set window
* How many days "Trust this device" lasts
* Sender name and address, email subject and email body
* Every message shown on the verification screen

= Features =

* Two-factor authentication with email OTP codes, no authenticator app
* Pick exactly which user roles must verify
* WooCommerce: My Account, classic checkout and block checkout
* Email verification for new registrations, with automatic cleanup
* Trusted devices, remembered for as many days as you choose
* Rate limits on resends, wrong attempts and codes per account
* Your own email template and on-screen messages
* No external service for codes, no API keys, no per-message fees
* Recovery through a wp-config.php constant or WP-CLI

= Recovery =

If you ever lock yourself out, add `define( 'SWLV_DISABLE_OTP', true );` to wp-config.php, or run `wp swlv disable` with WP-CLI. Both release every held session immediately. To unstick one user (send limit reached, mailbox typo), run `wp swlv reset-user <id|login|email>`.

= Usage data (opt-in) =

After activation, the plugin asks an administrator whether it may send a short weekly report to Shiv Web, the plugin author, at shivweb.com. Nothing is sent unless an administrator clicks Allow. The report holds the site address, the WordPress, PHP, WooCommerce and plugin versions, the site language and theme, and which plugin features are on. The admin email is added only if the administrator ticks a separate box. User accounts, customer data and login codes are never sent. You can switch it on or off at any time under Settings, Email Verification, in the "Help improve the plugin" section.

When you deactivate the plugin from the Plugins screen, a short optional survey asks why. Your answer is sent only if you click "Send and deactivate".

Both go to `https://shivweb.com/wp-json/shivweb-insights/v1/`. See the [Shiv Web privacy policy](https://shivweb.com/privacy-policy/).

= Translations =

The plugin is fully translation ready. You can help translate it into your language on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/shivweb-login-verification/).

== Installation ==

1. In your WordPress admin, go to Plugins, then Add New Plugin, and search for "ShivWeb Login Verification".
2. Install and activate the plugin. Nothing is enforced yet, so nobody's login changes.
3. Go to Settings, then Email Verification.
4. Choose the roles that should verify. Customer is selected by default.
5. Click "Send a test code to my email", check your inbox, and enter the code in the Test code field.
6. Tick "Require a code at login" and save.
7. Log in with a test account of a selected role to see the flow from your customer's side.

== Frequently Asked Questions ==

= How do I add two-factor authentication to WooCommerce? =

Install and activate the plugin, then go to Settings, then Email Verification. The Customer role is already selected. Send yourself a test code, enter it, tick "Require a code at login" and save. From then on, every customer who logs in on My Account, the classic checkout or the block checkout is asked for a code sent to their email.

= How do I set up 2FA in WordPress without WooCommerce? =

The steps are the same. Choose the roles that should verify, for example Subscriber, Author or Editor, prove email delivery with a test code, and switch it on. The plugin protects wp-login.php and wp-admin, and any login form that uses WordPress's normal login.

= Is this two-factor authentication? =

Yes, the email variant: the password is something the user knows, and the code proves control of their mailbox. It is the same email method WordPress's own Two-Factor plugin offers. An authenticator app is stronger in the strict sense, but an email code still stops anyone who only has the password, which is how most accounts are broken into.

= Is email two-factor authentication secure enough? =

For most stores and membership sites, yes. The common attacks on WordPress logins use leaked or guessed passwords, and an email code stops all of them, because the attacker would also need to get into the user's inbox within a few minutes. Codes are random, short-lived, limited in attempts, and stored only as keyed hashes. If an attacker controls a user's email account, they can read the code, so encourage users to protect their email with its own two-step login.

= Is this an OTP login or passwordless login? =

No. Users still log in with their password, and the code is a second step after it. The password stays the first line of defense and the code is the second.

= Do I need an authenticator app or an SMS service? =

No. The code goes to the user's email address, so there is nothing to install on a phone and nothing to pay per message.

= Can I require a code for administrators? =

Yes. Tick the Administrator role in the settings. We suggest doing this after you have tested the flow with another role, and making sure your site's email delivery is reliable. If anything ever goes wrong, the recovery options below release your login straight away.

= Does it work with the WooCommerce block checkout? =

Yes. The block checkout logs customers in over the Store API, which the plugin refuses for unverified sessions, and a small script guides the shopper to the verification screen. After verifying, they return to the checkout.

= Does it work with the classic checkout and My Account? =

Yes. Both use WordPress's normal login, so the customer is sent to the verification screen as soon as they log in and returns to the page they were on after entering the code.

= Can it stop spam registrations and fake accounts? =

It helps a lot against sign-ups made with made-up or mistyped email addresses. Turn on "Verify email at registration" and new accounts must confirm a code sent to their address. Sign-ups that never verify are removed automatically after two days, unless they have placed an order.

= Does it work with Ultimate Member, BuddyPress, bbPress, Tutor LMS, Easy Digital Downloads, Dokan and ProfilePress? =

Yes. Version 1.0.2 was tested with Ultimate Member 2.14.3, BuddyPress 14.5.7, bbPress 2.6.23, Tutor LMS 4.2.4, Easy Digital Downloads 3.7.3, Dokan Lite 5.3.8 and ProfilePress 4.18.2. With each one, a login through that plugin's own form leads to the code screen, its account and dashboard pages stay closed until the code is entered, and the user then lands where they were going. That includes the Tutor LMS login popup, the ProfilePress login form and the Easy Digital Downloads checkout login.

Tick the role those users have. Ultimate Member members, Tutor LMS students and Easy Digital Downloads customers are usually Subscribers, and Dokan vendors have their own vendor role. With "Verify email at registration" on, people who sign up through these plugins' forms are asked for a code when they sign up or at their first login. bbPress is the exception: its sign-up form sends WordPress's own set-password email instead.

= Does it work with WPS Hide Login, LoginPress, Limit Login Attempts Reloaded and Loginizer? =

Yes. Version 1.0.2 was tested alongside WPS Hide Login 1.9.20, LoginPress 7.0.0, Limit Login Attempts Reloaded 3.4.10 and Loginizer 2.1.4. With a hidden login address, logging in there leads to the code screen, and the screen's log out link uses the hidden address. LoginPress's styled login page and its email-only login both lead to the code screen. With a login limiter, the limiter checks the password first and the code comes after. Wrong codes do not use up the limiter's attempts, and a user the limiter has locked out is not sent a code.

= Does it work with social login plugins? =

Yes, if the social login plugin logs users in through WordPress's normal login, which most do. The session is held until the code is entered, the same as for a password login. Roles you don't select are not affected.

= What about the REST API, XML-RPC and mobile apps? =

For roles that need a code, logging in to the REST API or XML-RPC with the main password is blocked, because those requests can't show a code screen. Apps and scripts should use Application Passwords, which WordPress provides for exactly this, and those keep working.

= How long is a code valid, and how long is it? =

Both are up to you. Codes can be 4 to 8 digits long, 6 by default, and stay valid for 1 to 60 minutes, 5 by default. After it expires, the user can request a new code on the same screen.

= What happens if someone enters the wrong code too many times? =

After the number of wrong tries you set, 5 by default, the code is locked for the number of minutes you choose, 15 by default. The lock releases on its own. The account owner can still log in normally once it ends.

= Can customers skip the code on their own computer? =

Yes, if you allow trusted devices. When entering the code they can tick "Trust this device", and that browser won't be asked again for the number of days you set. Set the days to 0 to turn this off.

= Can I change the email text and the on-screen messages? =

Yes. The settings screen lets you change the sender name and address, the subject, the HTML body with placeholders such as {otp} and {site_name}, and every message shown on the verification screen.

= Are users already logged in affected when I switch it on? =

No. Sessions that were already logged in before you switched it on are left alone. Only new logins are asked for a code, so nobody is pushed out of their account the moment you save the settings.

= What does the customer see if they close the code screen? =

Nothing breaks. Their session stays on hold, so if they open any other page of your site they are sent back to the code screen. They can enter the code, ask for a new one, or log out.

= Can a customer log out from the code screen? =

Yes. A "Log out" link is always shown under the code field. Logging out ends the held session completely.

= How can I test it without affecting real customers? =

Create a test user with a role you don't use for anyone else, for example Subscriber on a store, and tick only that role. Log in as that user in a private browser window to see the full flow. When you are happy, tick Customer as well.

= Does "Verify email at registration" affect customers who already have an account? =

No. It only applies to new sign-ups from the moment you switch it on. Existing customers keep logging in as before, with or without a login code depending on your role settings.

= Which email address does the code go to? =

The email address saved on the user's account at that moment. If a customer changes their address in My Account, the next code goes to the new one.

= What happens if I deactivate the plugin? =

Nothing is enforced any more, and everyone logs in with just their password. Your settings are kept, so if you activate it again, it picks up where it left off.

= How do I turn it off for a while? =

Untick "Require a code at login" and save. If you can't reach the settings, use the wp-config.php constant or `wp swlv disable` from the recovery section above.

= Is there a paid version? =

No. Everything described on this page is included in the free plugin.

= Does it work with WooCommerce guest checkout? =

Yes. Guests don't log in, so they check out exactly as before and never see a code. The code step only applies when someone logs in to an account with one of the roles you selected.

= Can I ask for a code on every single login? =

Yes. Set "Trust devices for" to 0 days. The "Trust this device" option then disappears and every login asks for a fresh code.

= What happens if someone requests too many codes? =

Each login attempt can request only a few codes, with a short wait between them, and each account has a cap on codes within a time window you choose. When a limit is reached, the screen says so in plain words and the limit releases on its own. To clear it straight away for one user, run `wp swlv reset-user` with their ID, username or email.

= Does it stop bots that guess passwords? =

It stops them from getting in. A bot that guesses or buys a correct password still can't get past the code step, because the code goes to the real owner's inbox. The plugin doesn't count failed password attempts itself, so if you also want to slow down guessing, a login limit plugin can run alongside it.

= Does it work with custom login pages and page builder login forms? =

Yes, as long as the form logs people in through WordPress's normal login, which almost all of them do. The code step happens after the login, so it doesn't matter how the login form looks or where it sits.

= Can it send codes by SMS or WhatsApp? =

No. Codes go by email only. That keeps it free to run, with no SMS gateway, no phone numbers to collect and no per-message cost.

= What are the requirements? =

WordPress 6.5 or newer and PHP 8.1 or newer. WooCommerce is optional. Your site also needs to be able to send email, which you confirm with the test code before switching anything on.

= What if a customer can no longer open their email? =

Then they can't receive codes, so they can't finish logging in. An administrator can fix this in a minute: open the customer in Users, change their email address to one they can open, and save. The next code goes to the new address. To clear any send limits they hit in the meantime, run `wp swlv reset-user` for that account.

= Does it work behind Cloudflare or another CDN? =

Yes. Logged-in pages and the code screen aren't cached, and the sign-up popup's limits are built for proxies: the limit per visitor address is generous so customers behind the same network don't block each other, while each email address keeps its own strict limit.

= Can I see who verified or who failed? =

Not in this version. The plugin keeps no log files and no history of logins. Users who are locked out after too many wrong codes are released automatically when the lockout time ends.

= Does it change how my login form looks? =

No. Your login forms, My Account page and checkout stay exactly as they are. The plugin adds its own verification screen after the login, so there is nothing to style or place on your pages.

= Does it send email through its own service? =

No. All email goes through wp_mail(). Use any SMTP plugin you like for reliable delivery.

= What happens if email delivery breaks after I enable it? =

Affected users cannot verify, but you can always recover with the wp-config.php constant or WP-CLI, both documented above. Administrators are not gated by default.

= The code email is not arriving. What should I check? =

Check the spam folder first. The screen lets you request a new code after a short cooldown. If nothing arrives at all, the site's email delivery is the usual cause: the site owner can go to Settings, then Email Verification, and send themselves a test code. If that fails too, install an SMTP plugin and test again. A single stuck user can always be released with `wp swlv reset-user`.

= I enabled it, but nobody is asked for a code =

Three things are expected behavior here. Sessions that were already logged in before you enabled enforcement are never challenged, only new logins are. A browser remembered through "Trust this device" skips the code until the trust expires. And only the roles you ticked are gated, so check the role of the account you are testing with, and note that administrators are not gated by default.

= Will it slow down my site? =

No. The plugin does nothing for logged-out visitors, and for logged-in users it reads the session data WordPress already loads. It makes no outside requests to send codes, and it adds no database tables.

= Does it work on multisite? =

This version is built for single sites. On multisite, each site keeps its own settings, and the automatic cleanup of unverified sign-ups does not run. Network-wide settings are not part of this version.

= What data does the plugin store? =

Codes are never stored, not even hashed alone: only keyed hashes live inside the WordPress session record, and they disappear when the session ends. Beyond that the plugin keeps one settings option, per-user send counters and trusted-device hashes in user meta, short-lived self-expiring transients for registration challenges and rate limits, and one cookie for "Trust this device". It also keeps one option with your usage data choice. Codes and user data never leave your site. Uninstalling removes all of it. On shared computers, leave "Trust this device" unticked.

= Does the plugin send any data to you? =

Only if an administrator allows it. See "Usage data (opt-in)" above for exactly what is sent. Clicking "No thanks" on the notice, or never answering it, means nothing is sent.

= Is the plugin translated into my language? =

The plugin is translation ready, and translations are added by volunteers on translate.wordpress.org. Once a language is approved there, WordPress downloads it automatically for sites in that language.

= Is it tested with the latest WordPress? =

Yes. Each release is tested with the current version of WordPress and WooCommerce before it ships, including the login, checkout and sign-up flows. The "Tested up to" value at the top of this page shows the latest WordPress version it was checked against.

= Who builds this plugin, and where do I get help? =

ShivWeb Login Verification is built and maintained by Shiv Web (shivweb.com). For questions, ideas or bug reports, open a topic in the support forum on this page and you will get an answer from the developer.

= Where do I report security bugs found in this plugin? =

Please report security bugs found in the source code of the ShivWeb Login Verification plugin through the [Patchstack Vulnerability Disclosure Program](https://patchstack.com/database/vdp/348bed31-ed40-48f2-8b72-fdcf169fac16). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

== Screenshots ==

1. The verification screen a user sees after entering their password.
2. WooCommerce block checkout: a returning customer logs in, enters the emailed code and lands back at checkout with the cart intact.
3. The login code email.
4. Settings: choose which roles need a code. Turning it on takes a test code sent to your own inbox, so a broken mailer can't lock anyone out.
5. Email verification on the register form, before the account is created.

== Changelog ==

= 1.0.2 =
* New: Works on PHP 8.1 and on WordPress 6.5 or newer. Earlier versions needed PHP 8.2 and WordPress 7.0.
* Tested the login, My Account and block checkout flows on WordPress 6.5 with WooCommerce 9.4.5.

= 1.0.1 =
* New: Optional weekly usage report. Nothing is sent until an administrator clicks Allow.
* New: Optional short survey when you deactivate the plugin.
* Fix: Turning "Verify email at registration" off and on again could let the daily cleanup remove an active account with no orders. Logging in now clears the account's unverified tag while the setting is off.
* Fix: Sessions waiting for a code are now also held on WooCommerce ?wc-api= addresses.
* Fix: On busy shops the daily cleanup now reaches the oldest unverified sign-ups first.
* Fix: Behind Cloudflare or another proxy, the register popup no longer says "too many codes" for everyone after 15 sign-ups in an hour. Each email address is still limited to 5 codes an hour.
* Tested with WordPress 7.2.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Now works on PHP 8.1 and on WordPress 6.5 or newer.

= 1.0.1 =
Fixes a case where the daily cleanup could remove an active account. Adds an opt-in usage report.
