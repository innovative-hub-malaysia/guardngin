=== GuardNgin ===
Contributors: innovativehub
Tags: maintenance, health check, security, backup, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks a WordPress website against one maintenance standard, fixes the safe things by itself, and reports the rest.

== Description ==

GuardNgin looks at 14 parts of a website: backup, PHP, cache, updates, security, files, speed, settings, clean-up, email records, contact forms, content, errors and the email log.

Every point is OK, Info, Fix (one click) or Look (a person decides).

* Automatic fixes are few and safe, each has its own switch, and each one is written down. Changed settings can be put back.
* Nothing of the client is ever deleted by itself.
* Contact forms are tested in every check. A form with the word IHTEST as a complete field goes to your own test address, not to the client. Without a test address that email is not sent.
* One email when something new is found. No email when nothing changed.
* The email log keeps time, subject and result. No text and no addresses.

It is made for sites with UpdraftPlus, WP Rocket, All-In-One Security, Contact Form 7 and Divi. Other sites work too, with fewer checks.

= Services it talks to =

* wordpress.org: official file lists, to find changed files.
* github.com: new versions of GuardNgin.
* Its own website: to look at the pages like a visitor.

== Installation ==

1. Upload the zip in Plugins > Add New, and activate it.
2. GuardNgin > Settings: test address, alert address, known administrators.
3. GuardNgin > Dashboard > Check now.

Optional in wp-config.php: `define( 'GUARDNGIN_TEST_EMAIL', 'you@example.com' );`

== Changelog ==

= 1.0.0 =
* First version.
