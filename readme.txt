=== GuardNgin ===
Contributors: innovativehub
Tags: maintenance, health check, security, backup, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.6
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your website, cared for every day. GuardNgin watches over security, backups, speed and enquiry forms, and quietly fixes small problems, so you can focus on your business.

== Description ==

GuardNgin looks at 17 parts of a website: backup, PHP, cache, updates, security, signs of a hack, files, speed, images, settings, clean-up, email records, contact forms, content, errors, the email log, and enquiries with the website's email.

The dashboard says how many things there are to do: first what needs you now, then the rest, and what works well is one line. Each point says what is wrong for the visitors, what to do, and whom to ask. What GuardNgin does by itself is no work for you. What would change the look or the text of a page is a recommendation, and you decide. GuardNgin never does those by itself.

* Automatic fixes are few and safe, they are always on, and each one is written down. Changed settings can be put back.
* Nothing of the client is ever deleted by itself. Two kinds of files that the server left in the folders of WordPress are, when the backup holds them.
* Forms are tested once a month, Contact Form 7 and Divi 4 only, Divi after one click on each website. The email of a test goes to your own test address, not to the client, and an email that cannot be redirected is not sent. A form with an add-on waits for a click. After that worked, it can be switched to automatic, but only when the add-on is known to be quiet, such as a redirect to a thank-you page. Other form plugins are only listed.
* A website with Contact Form 7 or Divi forms gets our plugin Form Vault, which keeps a copy of every enquiry on the website. Only a version with the right signature is installed. Switch it off, and it stays off. GuardNgin says how many enquiries were saved while their email failed, never from whom.
* It says how the website sends its email, and whether an SMTP plugin is needed.
* New JPG and PNG uploads of your team get a WebP copy, files from visitors never. GuardNgin writes the rule that sends the copies to browsers in uploads/.htaccess, tests it, and takes it out again when the server does not follow it. Then no copies are made. The uploaded image itself is never changed. Old images get their copies slowly, at night, or at once with a button, and the dashboard shows how much smaller the images are for visitors. Quiet while another image plugin is active.
* Redirects from old addresses to new ones, in an own list. When the address of a page changes, the redirect is made by itself. Every one is tested before it is saved. The plugin Redirection is not needed any more: GuardNgin can take its list over. When GuardNgin is deleted, the redirects end, so save the list first: `wp guardngin redirects --export=csv`, `htaccess` or `redirection`.
* GuardNgin > Redirects also says which pages visitors did not find. An address is worth a look from 10 visits by real browsers on 3 days of the last 30. GuardNgin keeps the address, the day, and whether somebody came from another website, for 30 days. Nothing about the visitor.
* What cannot be solved inside WordPress (PHP, server files, database tables, DNS) has its own label, and the text says what to ask the hosting company for.
* A check every night, everything once a week, and open points every hour. What was repaired goes away by itself. No emails: the dashboard shows what is wrong, and History what happened.
* What a removed plugin left behind goes with one button, after a copy and a test. Its settings and timed jobs go by themselves after 30 days. Undo works for 30 days.
* It updates itself, only with the right signature.
* The email log keeps time, result and a masked address. The subject only for form tests.

It is made for sites with UpdraftPlus, WP Rocket, All-In-One Security, Contact Form 7 and Divi. Other sites work too, with fewer checks.

= Services it talks to =

* wordpress.org: official file lists, to find changed files, and which plugins were closed there or get no updates any more.
* wpvulnerability.net: known security holes. It gets the short names of the plugins and themes, and the version of WordPress, never the address of the website. Names that look made for this website are not sent.
* github.com: new versions of GuardNgin, and Form Vault. Only a version with the right signature is installed.
* The website itself: to look at the pages like a visitor, and like a visitor from Google.
* wa.me (WhatsApp): only when somebody clicks "Need help?" or "Not sure? Ask us". The link has the address of the website and the title of the point in it. Nothing is loaded from there before.

== Installation ==

1. Upload the zip in Plugins > Add New, and activate it.
2. GuardNgin > Dashboard > Check and fix.
3. Click "I know this person" for the administrators you know.

For the form test, in wp-config.php: `define( 'GUARDNGIN_TEST_EMAIL', 'you@example.com' );`

== Changelog ==

= 1.5.6 =

* While a check runs, the card shows it: a ring that fills, which part is being looked at, and "Checking" or "Waiting" beside every area. It is there too when the check runs by itself, and after you open the page again.
* "See recommendations" beside "Check and fix", when nothing is to do and there is something that you could improve.
* The version stands beside the name at the top.
* The page speaks to you, the owner of the website. Questions such as "Did the client say yes?" are gone, and a recommendation says what you can do and why.
* Websites that answer slowly get their repairs too: GuardNgin waits longer for an answer, works in several steps, and tries once more when a repair got no answer. No answer is not taken as "it does not work" any more.
* PHP files are refused also in folders of uploads that have rules of their own, now on LiteSpeed servers too. GuardNgin tries three ways, each tested on the website, and History says which one works here.
* The paid version of UpdraftPlus is known, and does not stand under the plugins that cannot be compared any more.
* History says when an administrator was deleted or lost the role, and who did it.

= 1.5.5 =

**For the owner of the website**

* The button is "Check and fix" now. At the top stands what GuardNgin repaired, what waits and why, and what comes in the next night.
* When your mailbox is full and new enquiries do not reach you, GuardNgin says so as urgent. Before, it only said that an email could not be sent.
* The same when the service that sends the emails has reached its limit.
* A point that only the hosting company or the domain can solve says so under its title. Where GuardNgin does it by itself, it says that no button is needed.
* While a page of your website breaks off now and then, GuardNgin does not change anything that it has to test, and comes back by itself when the website answers again. Before, such a repair was given up for 90 days.
* After a change of the PHP version: which values are lower than before, and which parts are missing.
* A form that could not be tested because its page broke off is tested again in the next nights.
* The saved pages are emptied once for all repairs of a round, not once for each.

**For the team**

* Everybody who can do what an administrator can counts as one, also with another role or with rights of their own. When a role gets such rights, that is an event.
* PHP files are refused in every folder of uploads, also in one with rewrite rules of its own. A server that does not allow these lines keeps the rule as it was. Look at pages, images and both forms on LiteSpeed right after the update.
* New signs of a break-in: a settings file of PHP that opens what the hosting company has closed, and rules in uploads that let other files run as programs.
* The loader file of ManageWP is no sign of a break-in, as long as its code is exactly the known one.
* A check that gets an error 500 says that the website broke off, and not that a firewall stood in the way.
* A signed release that is older than one the website has seen is refused, also for Form Vault. So a release is never taken back: a bad one needs a higher version.
* "Pages not found": at most ten new addresses in a minute, so one scanner cannot fill the list.
* The yes for a redirect to another website is made with the security keys of the website. After new keys it has to be given once more: GuardNgin says so at once, with one button for all of them.
* Memory: a website that never answers its own requests is tried once a week after the second night, not three times every night.

= 1.5.4 =

**For the owner of the website**

* When the server gives your pages too little memory, GuardNgin gives them more by itself. Too little memory is a common reason why a page stops half-way and shows an error. GuardNgin tests the website after that, and takes it back when a page does not open as before.
* After that GuardNgin does at once what it could not finish before, because pages had stopped.
* "Redirects" stands in the menu at the side of the dashboard, below "Images". On a phone all four stand in one line.
* Cleaning up after a removed plugin is more careful. GuardNgin looks again before every step, deletes nothing without a complete copy, and asks you first when another website may still use what the plugin left.

**For the team**

* Memory: 256 MB, by a small file in `mu-plugins`, or by three lines in `.user.ini` when PHP does not let a file change the value. No SSH is needed. When the hosting company has locked the value, GuardNgin changes nothing, and the point says what to ask for. Undo is in History. When GuardNgin is switched off or deleted, the file and the lines go too.
* It comes before every part of a round, so a website whose pages stop does not hold up the checks any more. Repairs that had failed only because a page stopped are tried again in the same round.
* More than 256 MB is never set. When pages need more than that, the point says so.
* The page "Redirects" has its old address, and its line in the menu of WordPress. Its number says how many things are to do there.
* Clean-up: a new point "GuardNgin keeps copies for 30 days" says what was kept and until when. Something that was written after the plugin went is a question for a person and never goes by itself.

= 1.5.3 =

**For the owner of the website**

* "Need help?" on every page of GuardNgin opens a chat with us on WhatsApp. "Not sure? Ask us" in a point opens the same chat, and the message names the point already. You read the message first, and you send it yourself.
* Takes the comments out of the bar at the top when comments are off.
* GuardNgin says it when pages have too little memory, and at once when a page broke off because of that. Before, it could look only at the memory of its own check, and that one has more.
* A check that stands still says so, since when, and why, when GuardNgin knows it.

**For the team**

* The number for WhatsApp stands in one place, `GuardNgin_Help::WHATSAPP`. Empty, there is no button and no link.
* No company name on the screen any more. The steps say "Press Need help? and tell us.", also in lines of History that older versions have saved. The author of the plugin stands in the list of plugins as before.
* The comments in the bar at the top, in wp-admin and on the website: they stay when new posts or a published post take comments, when one waits for approval, when readers have written some, in a shop with reviews, and when the database did not answer. A check decides it, at the latest after a week. The menu "Comments" stays.

= 1.5.2 =

**For the owner of the website**

* The page "Redirects" is calmer: the list comes first, "New redirect" opens in a window of its own, and pages that were not found are one short part.
* The menu has the order Dashboard, Redirects, History.
* The dashboard has three places: Overview, Recommendations, and Images. When the next check comes stands beside the last one.
* Images: a button makes the remaining small copies at once. Without it they come at night, as before.
* Visitors can make pages larger with two fingers on a phone. Screen readers find the main part of a page and say the names of buttons and links that show only an image.
* Pages with a form open faster: the spam check of Google that is saved in Divi is not loaded any more when no form uses it.

**For the team**

* Who deletes, switches off or changes a redirect is in History, with both addresses.
* After a plugin was switched off or deleted, the saved pages of WP Rocket are emptied by themselves, at most 3 times a day.
* Small copies that are still to come do not make an area "Partly checked" any more. Images without an author, from an import, get their copies too.
* The list of redirects as a file comes from the command line: `wp guardngin redirects --export=csv`, `htaccess` or `redirection`. The list stays in the database when GuardNgin is deleted. Where somebody ticked the box of before to delete it too, that still counts.

= 1.5.1 =

**For the owner of the website**

* The dashboard is calmer. When everything was looked at and nothing is to do, it says "All caught up!". What nobody here has to solve is one group, "Notice". All areas are in one table, and the images have a card of their own.
* A point that is opened says what was found, line by line. Ignore is a button, and it asks first.
* A window of GuardNgin, not of the browser, asks before a button does something, and says what happens.
* History is in four places now: fixes, changes, checks and emails, with filters and days.
* Addresses that are not found: only what enough real visitors ask for is a point. Robots, programs and tests are ignored, and a list on GuardNgin > Redirects says why.
* After a change of the website address GuardNgin makes the sitemap new and does what the button "Regenerate WP Rocket configuration files now" does, by itself and once.
* New images get their small copies also when WordPress loses the timer for them.
* An image that is replaced under the same name can show its old copy for a minute or two.
* When GuardNgin could not repair something in two rounds, it does not promise it any longer. The button is there, and the team is asked.

**For the team**

* After GuardNgin took over the redirects of the plugin Redirection, that plugin is kept for 14 days, so Undo works. A redirect that misses visitors only because of the slash at the end is corrected by itself. Visitors from advertisements arrive too, where they found nothing before.
* Repaired: one wrong redirect, or a page that went in a circle for one night, could change or switch off other redirects. Now GuardNgin changes only a few at once. When more look wrong, it changes none and says so.
* The tables of GuardNgin are InnoDB, also on a server that makes MyISAM tables when nobody says which.
* The messages for the hosting company are not in the plugin any more.
* A plugin that is deleted keeps its name in History.
* Timers: WordPress keeps all of them in one list, and two requests at the same moment can lose one. GuardNgin reads the list again before it writes, and plans a lost timer for images again in the next hour. "Images wait" counts from the day when the first one began to wait.
* A plugin that makes the sizes of an image again in every page: the same bytes change nothing any more, no copy is made again, and a notice names the plugin.
* Saved parts and templates of Divi, Elementor and other page builders are no pages: their address is "not found" for a visitor. GuardNgin does not open them, makes no redirects for them and counts no gallery in them. A form or a missing image in such a part belongs to the page that shows it. For headers, footers and templates that are shown by conditions GuardNgin opens the home page and some others until it sees the part. When it does not, the point says that the page is not known.
* That search is made once for all parts together, with 10 pages and one minute for each round. What the limit leaves open goes on in the next round, and no other result waits for it. Missing files in headers, footers and saved parts are a point of their own.
* A form in a synced pattern or in a widget, or in a saved part that a page shows with a shortcode, counts as a form on a page.
* Several visitors at once: an image file that another visitor is writing at this moment looked like a new image, and its copy was deleted and made again. Now the timer compares it a minute later.
* WP Rocket: after GuardNgin empties the folder with the minified files it looks at the home page once. When that names a file that is not there, the saved pages are cleared once more.
* The nightly check also says when the timer for new images does not run, or when WordPress does not take it.
* `wp guardngin log --since=` takes a date, a date with a time, or seconds. Anything else is an error, before it showed everything.

= 1.5.0 =

**For the owner of the website**

* Redirects are in GuardNgin now: when the address of a page changes, the old address leads to the new one by itself. Changed back: the redirect goes.
* An address that visitors still ask for leads to its page again, when it was here once or a page of the website still has a link to it, and exactly one page has the same name. With Undo.
* One plugin less: GuardNgin can take the list over from the plugin Redirection. Every address is tested before and after.

**For our team**

* New page "Redirects": old address, new address, for good or for some time, visits, a note. One by one, or many at once from lines or a CSV file. Before one is saved, GuardNgin tests it: the old address is no page, the new one opens, no circle, no chain, and another website only when a person says yes.
* A changed address counts for published pages, posts, products and categories, with everything below them.
* Addresses that visitors do not find: only the address, the day, and whether somebody came from another website. Nothing about the visitor, 30 days, without robots. GuardNgin makes a redirect by itself only when visitors asked on two days, for 30 days on trial, and never more than 200. Everything else is a suggestion with one click, or only a notice.
* Taking over from Redirection: it is only switched off when all answers are the same. With Undo. Conditions (login, browser, language and so on) cannot be taken over, then Redirection stays. Its log with IP addresses is never taken over. When it is deleted later and leaves tables behind, they can go with the button of the clean-up, but only when GuardNgin has every redirect that is in them.
* Undo of that looks first whether Redirection still has its list. When it does not, nothing is changed, and the redirects stay in GuardNgin.
* Every night: new addresses that do not open, circles, chains, and redirects to other websites that nobody confirmed. Nobody is sent there. Other websites are not opened for that. A redirect with a problem is looked at again every hour, and the point goes by itself when it is right.
* The same list over the REST API of WordPress, only for administrators.
* The list as CSV, as lines for .htaccess, and as a file for Redirection, for the day when a website moves away. When GuardNgin is deleted, its redirects end. The list stays in the database, unless somebody ticks the box.
* When PHP stops in the middle of a night, History still says which redirects were made, and Undo takes back exactly these.
* Files that do not belong to WordPress: what can be a PHP file, a link or a rule for the server comes first now, also with thousands of other files beside it. A point of this kind that was ignored can come back once.
* A check ends its request before the memory of PHP is full, and the next request goes on. After an update only the code of that plugin is read again, not the code of all plugins.

= 1.4.1 =

**For the owner of the website**

* Fewer warnings, and only about what still happens. What was repaired goes away by itself, most of it within an hour.
* What only we or the hosting company can do is no work for you any more. It stands in a calm block of its own.
* No text and no design is changed without a yes. After a yes, one click: the first part of the home page appears at once, videos load when somebody plays them, Google may show a website that was hidden. Each with Undo.
* Contact forms made with Divi are tested once a month too, after one click by our team on each website. The email of a test comes to us only.
* Images and styles that a page still asks for without https are loaded with https, and images lead to https like the pages do.
* The check of the night and the smaller images go on by themselves, also when nobody visits the website. They work in short parts, for one website of a server at a time, and make a pause when the website is slower than usual.
* Comments and pingbacks for new posts go off when nobody uses comments here. With reviews of a shop, or lessons of a course, they stay on. With Undo.
* The privacy page is chosen in the settings when there is exactly one.

**For our team**

* "To do" is only what a person in WordPress can do. What can lose an enquiry, an order or the backup is never quiet: a wrong receiver in a form, a disk that is almost full and a certificate with less than 7 days are urgent.
* PHP errors: over when they did not come back for more than a day. An error that comes again and again, also once a week or once a month, stays a thing to do, and many in an hour are urgent. When something broke off that a visitor sent, it is a thing to do from the first time on. After a repair of the file it is a notice, and a thing to do again when it comes back.
* Open points are looked at again every hour, and when somebody opens the dashboard.
* Forms: one that failed its test is tested every day until it works. A Divi form has the button "Test this form now, and every month by itself". Forms of Contact Form 7 with Form Vault need no click.
* Emails: enquiries that nobody got are urgent only while the email does not work. An email that a plugin sends to nobody, because no address is typed in, names the plugin.
* A new main email address that nobody has confirmed: the point says for how many days, and who has the link.
* What a removed plugin left behind (tables, settings, timed jobs, folders) goes with one button for each plugin, 24 plugins so far. GuardNgin first proves that nothing uses it, makes a copy and compares it, tests the website, and only then deletes. Undo works for 30 days. Settings and timed jobs of such a plugin go by themselves 30 days after it was deleted. Enquiries, files of visitors, orders and users are never part of it, and nothing is deleted while there is an open sign of a break-in.
* The remote control plugin that we do not use any more: remove it or keep it, with one click. Its keys are deleted and never copied.
* WP Rocket: its adverts for RocketCDN are hidden, and RocketCDN goes off where nobody has an account for it. Pages with a gallery of Divi load their scripts at once, because the gallery can stand still otherwise. Both with Undo. After a change to https its own lists of old addresses are made new. A new point asks whether it is a genuine copy with a licence, and never shows the licence.
* All-In-One Security: when visitors can open its copies of wp-config.php and .htaccess, GuardNgin closes the folder and tests it. With Undo.
* When Form Vault could not be installed, GuardNgin tries it again every night for a week before it asks a person.
* Backups: one number, how many are complete and of which days. Pages "not found": an address that opens again leaves the list. Files that prove a domain and folders of the hosting company are known now. A list of active plugins for which no page was found.
* The check of the files asks a slow disk only half as often. The rule for PHP files in the cache folders comes in short steps.
* A point that somebody ignored comes back when it changes, and says why. A new file is not hidden any more because an older one was ignored.
* Prepared, and switched off in this version: a website can send our team a signed report about its state.

**Seen once after the update**

* A sign of a break-in that somebody had closed as all right with "Ignore" is shown one more time, because older versions did not write down what the person saw. Look at it again, and ignore it again when it is still all right. Other ignored points stay as they are.
* The complete check starts some minutes after the update.

= 1.4.0 =
* A new dashboard. The first sentence says how many things there are to do. "Needs you now" comes first, then "To do", and everything that is fine is one line, "Working well". No score, no red numbers for things that GuardNgin does by itself.
* Every point says in plain words what is wrong for the visitors, what to do in at most five steps, and whom to ask. The technical text is under "Details".
* "All fine" stands there only when every check could look. When a file, a table, another server or a function of PHP gives no answer, the point says so, and GuardNgin tries again every night. After a week it is a thing to do, for signs of a break-in after two days.
* A sign of a break-in stays until a check has looked again and it is gone. A sign that no check can look at again has the button "It is repaired".
* An ignored point is not forgotten: the dashboard says how many there are and where. An ignored urgent point is named at the top.
* After an update of GuardNgin the complete check starts some minutes later, and not in the night. Until its end the first sentence says that it is still to come.
* Contact forms: Form Vault keeps a copy of every enquiry. GuardNgin installs it on websites with Contact Form 7 or Divi forms, looks back once for enquiries whose email failed, and says when a new one did not arrive by email.
* The enquiries of "Divi Contact Form DB" and "Advanced CF7 DB" move to Form Vault with one click. The old plugin is switched off only when all of them are there.
* How the website sends its email is a point of its own: whether an SMTP plugin is needed, and whether the test arrived.
* History shows who did something, and whether it was only tried.
* A small line "Protected by GuardNgin" under the login form.
* https: "http leads to https" is only said when the home page, another page and a file lead there. Before that the home page alone counted, and WordPress leads that one by itself. On such a website GuardNgin adds its rule the next night. Sitemaps of Yoast SEO and Rank Math get the new addresses at once.
* A fix ends in time before the server stops PHP, also on a slow website.
* A server on which the hosting company has switched off functions of PHP stops no check and no page any more.

= 1.3.9 =
* Old error logs of PHP in wp-admin and wp-includes, and the file .rnd of OpenSSL, are deleted at night when nothing uses them. Before that GuardNgin makes a copy in the database, reads it back and compares it. The website is tested, and Undo in History puts the files back for 30 days. A file over 5 MB must be in the newest complete backup on the server.
* Before such a log goes, the point and History say what is in it: how many messages, from when, the most frequent ones, and refused messages for the remote control of UpdraftPlus. Without personal data.
* A file that is called error_log and has PHP code in it is never deleted, and an urgent point says so. One that GuardNgin cannot judge, for example with packed data or larger than 64 MB, stays too, without an alarm.
* A new point says when visitors can read such a log.

= 1.3.8 =
* PHP files in the cache folders: on some websites the rule was taken out again although it worked, because the first page came slowly and the next one from the page cache. GuardNgin compares the right pages now, and tries it once more on these websites. After a real failure it tries again a week later, and not only after 90 days.
* "Already in order" is only said after GuardNgin has looked at that moment. Before that a fix could say it on a website that nobody had checked yet.
* The rule against PHP files in uploads and the smaller images: well-known rules for the folders of WordPress itself do not stop them any more.
* An image, a file or a link that is missing on a page of the website is a point of its own now, and it names the page. Before that it was only one of the "addresses that visitors do not find". Addresses that are only signs are robots.
* Images in a layout of the Divi library count only when a page uses the layout.
* Serious PHP errors: errors of commands that somebody typed on the server do not count, also with the tools of cPanel.
* The mail server of the domain: GuardNgin compares it itself, and asks only when it has changed, with the old one, the new one and the dates.
* The size of the database is compared from the beginning again after tables were changed to InnoDB, because they need more space then.
* Known PHP files in uploads: GuardNgin knows them and says so.
* Template files of Smarty, Twig and Blade in the cache folders are a calm point of their own with the names of the folders. GuardNgin cannot prove that such a file is what it looks like. With commands in it, it stays a question.
* A point about PHP files in the cache folders ends with the next check after the files are gone.
* Clearer words: on how many pages a form is that nobody has tested, and what counts as one image.
* A point can be ignored with a reason from the command line. The dashboard shows the reason.
* Rights of files: folders that hand on their group to new files stay as they are when the server would take that away. When wp-config.php is a link, the point says so.
* When PHP is stopped in the middle of a test, the test files go some minutes later, and what was finished before has its Undo.

= 1.3.7 =
* https for the whole website. When the certificate is there and the website still uses http, GuardNgin changes both addresses of WordPress to https at night. The next night every visit with http leads to https. Everybody logs in once more.
* Before that it looks at the certificate (name, date, signature, also for www), at the website with https, and at a proxy such as Cloudflare. Then it tests the home page, two more pages, an image and the login, and what the pages tell search engines. When something is not right, the old addresses come back at once. With Undo.
* When GuardNgin may not change it, the point says why.
* A slow website works too, up to 8 seconds for a page without a cache: https, HSTS, the version of PHP and the PHP files in wp-includes are tested in as many short steps as needed. When a step is missing, everything is as before after five minutes.
* Lines of GuardNgin in the file .htaccess that lost their first or last marker: the points, Undo and History say so now, and nobody else is blamed for them.
* One cause, one point: when only https is missing, the point about https says so and what GuardNgin does. The address in "Settings", HSTS and the sitemap in robots.txt do not repeat it.
* The point about the SSL certificate says what is wrong with it: ended, for another name, or not signed by somebody that browsers know.

= 1.3.6 =
* PHP files cannot be opened in the cache folders any more (WP Rocket, Divi, LiteSpeed Cache, Jetpack Boost, Hummingbird). GuardNgin writes the rule by itself, tests it on the website, and takes it out again when something is not as before. When a plugin needs PHP files there, a person decides. With Undo.
* wp-config.php: other accounts on the server cannot read it any more. GuardNgin sets stricter rights by itself, also for the copies that All-In-One Security makes. When the website does not answer after it, the old rights come back at once. With Undo.
* Files and folders that everybody on the server may change: GuardNgin takes this right away, and tests the website. Only the rights change, never what is in a file. For more than 500 files a person clicks. With Undo.
* When PHP runs as another user than the owner of the files, GuardNgin changes no rights, and says what to ask the hosting company for.
* The check at night uses the time zone of the server when nobody has set one in WordPress. Before that it could run in the middle of the day.
* A very large robots.txt or sitemap cannot fill the memory any more. GuardNgin reads the first part and says so.

= 1.3.4 =
* All-In-One Security with a page cache: GuardNgin switches "Enable salt postfix" off by itself, at night, and clears the page cache. With new login keys every week, forms on saved pages did not work. It tests this on the website and puts the setting back when something is wrong. Everybody has to log in once more after it. With Undo. Only with WP Rocket, for other page caches there is a button.
* The rule against PHP files in uploads is written by GuardNgin itself, when nobody has to decide anything. It is tested as before. After Undo it stays out.
* Websites without security keys in wp-config.php: no false alarm "Changes made outside WordPress" any more when All-In-One Security changes the login keys.
* robots.txt and the sitemap are two points now. The sitemap is opened, its addresses are counted, and a few of them are tried.
* New point: image files that are no images, such as a saved error page with the name logo.png. Nothing is changed or deleted.
* Addresses that visitors do not find: what robots guess does not count any more. A broken link on the website always counts.
* Serious PHP errors: errors of other programs on the server, and of commands that somebody typed there, do not count any more. The point says when the last one on the website was, and when all of them are from the time of an update.
* Emails that could not be sent: a refused login is only an information as soon as emails go out again. When enquiries came in that time, it is a question with their number. Every other failure stays a question.
* When PHP is stopped by the server in the middle of a fix, GuardNgin tests the change some minutes later. It keeps it with Undo, or puts the old value back.
* The page cache of WP Rocket is really cleared a second time after a change: a page that a visitor opened in between had old files or an old form key.
* Leftover folders: a folder is not "in use" any more only because another plugin knows the plugin with the same name.
* Plugins that cannot be compared, and plugins without update information: well-known plugins that are not on wordpress.org are counted, not named.
* Undo of the change to InnoDB names the tables that are not there any more.
* The address in the text of a PHP error is always cut out.

= 1.3.3 =
* The website does not show its PHP version any more. GuardNgin takes it out of every answer.
* HSTS: browsers remember that the website has https, and never open it without. GuardNgin starts with 1 day, and makes it longer after 7 and after 30 more days without a problem with the certificate. HSTS of the server or of a plugin is left alone: when it comes later, the line of GuardNgin goes. A server that cannot do this safely gets no HSTS from GuardNgin. Undo tells the browsers for 30 days to forget it.
* Both are lines in the file .htaccess of the website. GuardNgin tries them in a folder of their own first, then tests the home page, another page and the login. When something is not as before, the old file comes back at once.
* PHP files of WordPress in wp-includes cannot be opened directly any more. Tested on the website. With Undo.
* Logins of administrators that are older than 7 days end at night. They log in again.
* When GuardNgin is switched off, it takes all of these lines and files out again.

= 1.3.2 =
* Files that visitors sent: when the form plugin that kept them is gone, GuardNgin closes the folder, so that nobody can open them from outside. It tests this on the website. No file is deleted. With Undo.
* Database: tables of the old type MyISAM are changed to InnoDB by GuardNgin, some seconds each night, only with a complete backup. Tables with a full-text search and large ones stay as they are. With Undo.
* Old downloads from maintenance work in the home folder are deleted by themselves after a day.
* Old enquiries of the plugin Advanced CF7 DB are no work for the owner any more: they stay until they are in Form Vault.

= 1.3.1 =
* WebP copies and the rule for PHP files in uploads: some servers follow a new rule only after some seconds. GuardNgin waits for that now, up to 12 seconds. Websites where it gave up too early are tried once more by themselves.
* WebP copies: some servers called a copy jpeg. The rule has two new lines for that. A rule of before that works is not touched. Only when it fails the test, GuardNgin adds the new lines, tests them, and puts the old ones back when they do not work.
* Reduced CSS of WP Rocket: pages that failed or were lost on the way are started again by GuardNgin, up to three times, one day apart. Only when that does not help it asks you to look, with the names of the pages.

= 1.3.0 =
* New part: signs of a hack. Changes made outside WordPress, hidden code and spam links in the database, doubtful timed jobs, another page for Google, foreign addresses in robots.txt or the sitemap.
* Important changes are in History at once, with who made them: a new administrator, the security plugin switched off, another address of the website, a new plugin.
* Known security holes in WordPress, plugins and themes, also switched-off ones. Plugins that were closed on wordpress.org, or had no update for two years.
* Every update is in History, by a click or by itself, with the version before. An update that failed says so.
* Known administrators have to be confirmed once more, with one click for all: the list is now protected from somebody who can write into the database.
* New button: This is known, for changes made outside WordPress that are all right. It does not close an alarm about administrators, or about what GuardNgin compares with.
* Unknown administrators and changes made outside WordPress cannot be ignored any more. Where they were ignored, the dashboard says why they are back.
* No answer of GitHub is not shown as a failed update.
* Form test: Form Vault 2 is known to be quiet.
* Automatic fixes have no button any more. They run at once after "Check again" of one card, and the card says what was done.
* Tables and folders of plugins that are gone: what another plugin still uses, or the paid version of the same plugin, is not named any more. The files of all plugins and themes are searched first. Empty tables of a shop or form plugin are no visitor data.
* The page cache is cleared once by itself when the login keys of WordPress change, because every saved page then has an old form key and its form does not work.
* All-In-One Security: "salt postfix" must be off together with a page cache. It makes new login keys every week.
* A mailbox that refuses the login is urgent, and the point says what to do: the website then sends no email at all.
* No false alarm any more for the update cache of paid plugins, and for missing images in posts of a plugin that is gone.
* When the database cannot be written and errors are shown, GuardNgin prints nothing into the answer of a form any more. The error is in the log of the server.
* The form of a visitor never starts the question to GitHub for a new version.
* The points about images are counted again when the old images stop for the night.

= 1.2.1 =
* Old images get a WebP copy too, a few at a time every night. The dashboard shows how far it is, and how much smaller the images are for visitors.
* Before a night of copies it proves that at least 50 MB stay free for emails and orders. Not enough space, or a server that is too slow: no copies, and the dashboard says why.

= 1.2.0 =
* No Settings page any more. What should be on is on: automatic fixes, WebP copies, form tests, the update of GuardNgin.
* No alert emails. The dashboard shows what is wrong, and History what happened.
* A check every night, everything once a week, at a time of its own for each website.
* New button: I know this person, for an administrator that is not confirmed yet.
* GuardNgin always updates itself, spread over 48 hours. When WordPress puts the version before back, because the home page did not answer after an automatic update, a red point says so.
* Forms are tested also without a test address: up to the email, which is held.
* A red point when GuardNgin cannot update itself, with the reason.
* WordPress sends no email any more about automatic updates that went well. One about a failed update stays.
* The files of the firewall of All-In-One Security and Wordfence are known by their code, and no longer reported.
* The option to make an uploaded JPG smaller is gone. The uploaded image is never changed.

= 1.1.0 =
* WebP works by itself: GuardNgin writes the rule that sends the copies to browsers, tests it with a real image, and takes it out again when the server does not follow it. Then it makes no copies either.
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
* An image of which only the WebP copy is left is no longer called missing, when visitors still see it. It says to keep the copy.

= 1.0.0 =
* First version.
