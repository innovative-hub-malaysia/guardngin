=== GuardNgin ===
Contributors: innovativehub
Tags: maintenance, health check, security, backup, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checks a WordPress website against one maintenance standard, fixes the safe things by itself, and reports the rest.

== Description ==

GuardNgin looks at 15 parts of a website: backup, PHP, cache, updates, security, files, speed, pictures, settings, clean-up, email records, contact forms, content, errors and the email log.

Every point is OK, Info, Fix (one click) or Look (a person decides). What would change the look or the text of a page is a recommendation: a list with a sentence to send to the owner. GuardNgin never does those.

* Automatic fixes are few and safe, each has its own switch, and each one is written down. Changed settings can be put back.
* Nothing of the client is ever deleted by itself.
* Forms are tested once a month, Contact Form 7 only. The email of a test goes to your own test address, not to the client, and an email that cannot be redirected is not sent. A form with an add-on waits for a click. After that worked, it can be switched to automatic, but only when the add-on is known to be quiet, such as a redirect to a thank-you page. Other form plugins are only listed.
* New JPG and PNG uploads of your team get a WebP copy, files from visitors never. GuardNgin writes the rule that sends the copies to browsers in uploads/.htaccess, tests it, and takes it out again when the server does not follow it. Then no copies are made. It can also make the uploaded JPG smaller: off at first, because that cannot be undone. Quiet while another picture plugin is active.
* What cannot be solved inside WordPress (PHP, server files, database tables, DNS) has its own label, and the text says what to ask the hosting company for.
* One email when something new is found or a setting was fixed. No email when nothing changed.
* The email log keeps time, result and a masked address. The subject only for form tests and its own emails.

It is made for sites with UpdraftPlus, WP Rocket, All-In-One Security, Contact Form 7 and Divi. Other sites work too, with fewer checks.

= Services it talks to =

* wordpress.org: official file lists, to find changed files.
* github.com: new versions of GuardNgin. Only a version with the right signature is installed.
* The website itself: to look at the pages like a visitor.

== Installation ==

1. Upload the zip in Plugins > Add New, and activate it.
2. GuardNgin > Settings: test address, alert address, known administrators.
3. GuardNgin > Dashboard > Check now.

Optional in wp-config.php: `define( 'GUARDNGIN_TEST_EMAIL', 'you@example.com' );`

== Changelog ==

= 1.1.0 =
* WebP works by itself: GuardNgin writes the rule that sends the copies to browsers, tests it with a real picture, and takes it out again when the server does not follow it. Then it makes no copies either.
* It asks a person first when other rules in a folder above uploads, such as one against hotlinks, would not work there any more. Behind a CDN it writes no rule for WebP.
* New button: refuse PHP files in uploads. Tested on the website, with Undo.
* Points that cannot be solved inside WordPress have a label, and say what to ask the hosting company for.
* Texts about All-In-One Security say to install it first when it is not there.
* The round of the timer does not start the automatic updates of WordPress any more.
* A form that gets an add-on after a good test says at once that the automatic test stopped.
* Entries that other plugins save of a form test have no fields of GuardNgin in them.
* A slow page is called slow, not broken.
* The files readme.html, license.txt and wp-config-sample.php of WordPress are not called leftovers any more.
* GuardNgin stands between Plugins and Users in the menu.
* Clearer: names of add-ons, email addresses without a domain, a card where a problem is ignored, and a refused update of GuardNgin.

= 1.0.1 =
* A picture of which only the WebP copy is left is no longer called missing, when visitors still see it. It says to keep the copy.

= 1.0.0 =
* First version.
