=== GuardNgin ===
Contributors: innovativehub
Tags: maintenance, health check, security, backup, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.7.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your website, cared for every day. GuardNgin watches over security, backups, speed and enquiry forms, and quietly fixes small problems, so you can focus on your business.

== Description ==

GuardNgin looks at 18 parts of a website: backup, PHP, cache, updates, security, signs of a hack, files, speed, images, settings, clean-up, email records, contact forms, content, errors, the email log, enquiries with the website's email, and company details with privacy.

The dashboard says how many things there are to do: first what needs you now, then the rest, and what works well is one line. Each point says what is wrong for the visitors, what to do, and whom to ask. What GuardNgin does by itself is no work for you. What would change the look or the text of a page is a recommendation, and you decide. GuardNgin never does those by itself.

* Automatic fixes are few and safe, they are always on, and each one is written down. Changed settings can be put back.
* Pages, images, enquiries and files of people are never deleted by GuardNgin itself. Two kinds of files that the server left in the folders of WordPress are, when the backup holds them.
* Plugins that are switched off, themes that nobody uses, and file managers go by themselves. Only after a complete backup, with a copy and a test of the website. "Keep" stops it, and Undo works for 30 days.
* Forms are tested once a month, Contact Form 7 and Divi 4 only, Divi after one click on each website. The email of a test goes to your own test address, not to your mailbox for real questions, and an email that cannot be redirected is not sent. A form with an add-on waits for a click. After that worked, it can be switched to automatic, but only when the add-on is known to be quiet, such as a redirect to a thank-you page. Other form plugins are only listed.
* A website with Contact Form 7 or Divi forms gets the plugin Form Vault, which keeps a copy of every enquiry on the website. Only a version with the right signature is installed. GuardNgin says how many enquiries were saved while their email failed, never from whom.
* It says how the website sends its email, and whether an SMTP plugin is needed.
* New JPG and PNG uploads of your team get a WebP copy, files from visitors never. GuardNgin writes the rule that sends the copies to browsers in uploads/.htaccess, tests it, and takes it out again when the server does not follow it. Then no copies are made. The uploaded image itself is never changed. Old images get their copies slowly, at night, or at once with a button, and the dashboard shows how much smaller the images are for visitors. Quiet while another image plugin is active.
* Redirects from old addresses to new ones, in an own list. When the address of a page changes, the redirect is made by itself. Every one is tested before it is saved. The plugin Redirection is not needed any more: GuardNgin can take its list over. When GuardNgin is deleted, the redirects end, so save the list first: `wp guardngin redirects --export=csv`, `htaccess` or `redirection`.
* GuardNgin > Redirects also says which pages visitors did not find. An address is worth a look from 10 visits by real browsers on 3 days of the last 30. GuardNgin keeps the address, the day, and whether somebody came from another website, for 30 days. Nothing about the visitor.
* What cannot be solved inside WordPress (PHP, server files, database tables, DNS) has its own label, and the text says what to ask the hosting company for.
* A check every night, everything once a week, and open points every hour. What was repaired goes away by itself. No emails: the dashboard shows what is wrong, and History what happened.
* What a removed plugin left behind goes with one button, after a copy and a test. Its settings and timed jobs go by themselves after 30 days. Undo works for 30 days.
* It updates itself, only with the right signature.
* A plugin with a known security hole gets the version that closes it, at night, with a way back. There is a button to switch this off.
* Normal updates of plugins can go by themselves too, 7 days after they came out. This is off until somebody switches it on for the website.
* When you think the website was hacked, one click logs everybody out and closes registration. A maintenance page closes the website for visitors for some hours, and ends by itself.
* The email log keeps time, result and a masked address. The subject only for form tests.

It is made for sites with UpdraftPlus, WP Rocket, All-In-One Security, Contact Form 7 and Divi. Other sites work too, with fewer checks.

= Services it talks to =

* wordpress.org: official file lists, to find changed files, which plugins were closed there or get no updates any more, and the new version of a plugin with a known security hole. All-In-One Security and UpdraftPlus are installed from there when the website has none.
* wpvulnerability.net: known security holes. It gets the short names of the plugins and themes, and the version of WordPress, never the address of the website. Names that look made for this website are not sent.
* github.com: new versions of GuardNgin, and Form Vault. Only a version with the right signature is installed.
* Google Fonts (fonts.googleapis.com and fonts.gstatic.com): only with WP Rocket, and only for fonts that the website loads from there already. Their files are saved on the website, so that visitors do not ask Google for them.
* The website itself: to look at the pages like a visitor, and like a visitor from Google.
* wa.me (WhatsApp): only when somebody clicks "Need help?" or "Not sure? Ask us". The link has the address of the website and the title of the point in it. Nothing is loaded from there before.

== Installation ==

1. Upload the zip in Plugins > Add New, and activate it.
2. GuardNgin > Dashboard > Check and fix.
3. Click "I know this person" for the administrators you know.

For the form test, in wp-config.php: `define( 'GUARDNGIN_TEST_EMAIL', 'you@example.com' );`

== Changelog ==

= 1.7.5 =

* What removed plugins left behind goes by itself, also when somebody else removed the plugin. A copy stays for 30 days. Tables and folders wait for 7 days, until it is certain that nothing writes into them any more.
* WP Rocket is always set to our standard, like UpdraftPlus. What a person takes back with Undo stays like that.
* Deleting unused plugins and themes is safer: GuardNgin sees more ways in which a theme uses a plugin that is off. When the website stops working without it, the next request brings it back.
* Updates wait for the backup to finish, and enquiries that arrive during an update are kept when the version before comes back.
* Two repairs at the same time can no longer stop each other half-way.
* Says when the timer of WordPress does not run.
* Points say only what GuardNgin has looked at. Images of another website are not reported as missing, and forms made with blocks or Elementor Pro are found.
* Points that you cannot do anything about are not shown any more.

= 1.7.4 =

* Tidied up inside: a check only looks now, and every repair starts in one place. Nothing changes on your website or on the pages of GuardNgin.

= 1.7.3 =

* Tidied up inside: every part of GuardNgin has its own place now. Nothing changes on your website or on the pages of GuardNgin.
* Two repairs that write into .htaccess in the same second can no longer undo each other.
* Backups: where an older version found too little storage, GuardNgin counts again with the smaller backups of today, and does not wait for a week.
* Backups with UpdraftPlus Premium: after a new schedule the next backup comes two weeks after the last good one, and not in the next night.

= 1.7.2.1 =

* Backups: GuardNgin always keeps UpdraftPlus in its standard. A backup every two weeks at night, and the last 4 are kept, 3 or 2 where there is less space.
* Backups are smaller: the other files of wp-content are only in them when something unknown is there. A backup that is smaller because GuardNgin cleaned up is no point any more.
* Old backup files that UpdraftPlus forgot are deleted by GuardNgin itself, when a newer complete backup is there.
* Updates by themselves are on, until a person switches them off on a website. The first ones come after the first complete backup. New versions of Form Vault come by themselves too.
* Recommendations name the pages, posts and files, each with a link to the place where you change it.
* New button: close comments under old posts, pages and files, with Undo.
* Points that you can do nothing about are not on the screen any more. Small clean-ups are one line a day in History.
* GuardNgin needs PHP 8.3 or newer.

= 1.7.2 =

* Tidied up inside, for faster and safer work on later versions. Nothing changes on your website or on the pages of GuardNgin.
* Login lock: GuardNgin no longer takes its own look at wp-admin for a visitor behind a proxy. The message "One robot can lock everybody out of the login page" goes away where that was the reason.

= 1.7.1 =

* A full mailbox: GuardNgin asks the mail server once a day, without sending an email, whether there is space again. Then the point goes by itself. Enquiries that did not arrive stay on the list.
* The size of the database does not count what GuardNgin itself keeps there, such as copies for Undo. The point says how much that is.
* Advertisement links: a test by the people who work on the website does not count as a visitor who was refused, and the address on the screen has its sign again.

= 1.7.0 =

* New page "Emergency". Do you think the website was hacked? One click logs everybody out, closes registration and application passwords, and writes down what changed in the last 14 days. Nothing is deleted, and one click opens both again. The list of the logins that ended (address and browser) is kept for 90 days.
* When GuardNgin is changing a plugin at that moment, the button asks you to click again some minutes later. It never waits longer than 30 minutes.
* As long as the emergency is on, GuardNgin deletes nothing and changes no security or cache plugin by itself: they can be a proof.
* Maintenance page, on the same page: for 1 to 24 hours, and it ends by itself. Visitors see a page with your logo, administrators see the website. Login, forms and payments keep working.
* Normal updates of plugins by itself, at night and with a way back. This is off on every website until somebody switches it on there. Only plugins of wordpress.org whose files nobody has changed, only a version that is 7 days old, and not more than 3 in one night.
* In a shop, and for a big new version, a person presses the button. A website that only shows its products is not a shop.
* One night belongs to one big change: a new security or cache plugin and normal updates never come in the same night. A known security hole does not wait for that.
* New versions of GuardNgin and Form Vault have the same way back: when one does not work, the version before is there again.
* A page is too slow after an update? GuardNgin tests the old version too. When that one is slow as well, the website was the reason, and GuardNgin tries the new version again after 7 days.
* The Activity log also has what GuardNgin does: updates, a version that was put back, and the emergency button, with the name of the person who clicked.
* All-In-One Security can ask an outside service each time the server opens its own website, and that can take 8 seconds. GuardNgin sees it, and says which line in wp-config.php ends it.

= 1.6.1 =

* History has an Activity log: who logged in and who changed pages, plugins, themes, users or settings. It has names, never a value, and no visitors.
* Activity, changes and repairs are kept for a year. Checks, emails and internet addresses are kept for 90 days.
* When a part of GuardNgin stops with an error again and again, it rests for some days and is tried again. Everything else goes on.
* After Undo of a changed security plugin GuardNgin says what came back and what is next, and switches All-In-One Security off by itself as soon as nothing needs it.
* History says each change once, and what did not work again and again is one line. On a phone Undo is under the text.
* What was not found about company details and privacy is one notice.
* GuardNgin compares each backup with the files of the website. When files are missing, it keeps the last complete backup and has a new one made.
* Really Simple Security that is used only for https stays on, and GuardNgin still changes Wordfence and others to All-In-One Security beside it.
* A change of the security plugin or the cache plugin waits for another night when GuardNgin installs an update in this one.
* All-In-One Security keeps its whole list of settings when GuardNgin switches it on.
* While a change of the security plugin waits, GuardNgin calls the website much less often, and the change also ends when nobody visits.
* When such a change is taken back half way, the old firewall runs before every page at once.

= 1.6.0.2 =

* Fixed: counters on Divi pages always appear. With WP Rocket, a page could open with some of its blocks hidden when one small file came late. The same for galleries, videos and sliders of Divi.

= 1.6.0.1 =

* Fixed: a login that a command on the server had made looked like a proxy, and GuardNgin took the lock after wrong passwords away. Only logins of people count now.
* Fixed: the year in the copyright line also changes on a shop that shows other related products on each visit.

= 1.6.0 =

* All-In-One Security is the security plugin of every website. GuardNgin puts it in the place of Wordfence, Solid Security, Defender, Sucuri, Loginizer, Limit Login Attempts Reloaded and Imunify Security by itself at night. One firewall is always on, each step is tested, and Undo is in History.
* A paid security plugin, or one with a second code at the login, is a question first.
* A change that waits for a backup begins in the first night after it, not at the next weekly check.
* No security plugin, or no backup? GuardNgin installs All-In-One Security and UpdraftPlus at night, sets them up and tests the website.
* All-In-One Security, UpdraftPlus and WP Rocket get safe settings in small steps. What somebody chose on purpose stays. Every step has Undo.
* Was one of them deleted or switched off? GuardNgin brings it back as it was, once in a year. "Leave it off" stops that.
* WPS Hide Login is not needed any more. The login address stays the same.
* Locked out after wrong passwords? The login page says until when. The longest lock is 60 minutes.
* When comments are opened, GuardNgin takes back the settings that would stop them.
* WP Rocket is the only cache plugin. GuardNgin puts it in the place of another one by itself at night and tests the pages. Then the old plugin goes with a copy, and Undo brings it back. When something is not right, the old one comes back by itself.
* WP Rocket is not on the website? Then the other cache plugin stays, and a point says so.
* A backup every week, and 8, 6 or 4 of them are kept, as many as fit on the server.
* GuardNgin opens every backup and looks whether it is whole. When the newest one is damaged or old, it makes a new one at night.
* Old backup files that UpdraftPlus does not know any more: one click deletes them, after you have read their names.
* Shop or only a catalog? GuardNgin sees whether people can buy on the website, and asks only when it cannot tell. A catalog gets no points for shops.
* New check for companies in Malaysia: does the website show the name and number of the company and a privacy policy? GuardNgin only reminds, and changes no page.
* New check: does the firewall refuse links of advertisements?
* Old enquiries that are all in Form Vault: one click deletes the old copies and the old plugin. When one is missing, nothing is deleted. Files of visitors always stay, and Undo works for 30 days.
* Were some of them deleted in Form Vault on purpose? Say so with one button and a reason.
* The copyright line gets the new year by itself in January, with Undo. A year in a file of the theme is only named, and a line of somebody else stays.
* While an update is at work, visitors see a clean page that says so.
* The notes of GuardNgin about a change of plugins have a seal. When somebody changes them in the database, GuardNgin stops and says so.
* The files in which Sucuri keeps its settings are no sign of a break-in any more.
* The test folder of GuardNgin is no sign of a break-in any more.
* Fixed: with WP Super Cache the year in the footer was not changed, and History said so six times.

= 1.5.19 =

* When WordPress has an empty list of new versions for a moment, GuardNgin reads it again, and an update that was prepared goes on. It does not count as a failed try any more.
* The updates of the night wait until the check of GuardNgin is over.

= 1.5.18 =

* After an update was taken back, GuardNgin does not wait for a new backup any more when the plugin is exactly what it was before. The same before it deletes a plugin.
* A new version that gives no answer three times, while the version before works, is not tried again. Each try closes the website for some minutes.
* Known security holes are closed in the same night also after a plugin was deleted, and when WordPress has no list of updates at that moment.

= 1.5.17 =

* WP Sitemap Page goes by itself, also when a page shows its list. The page becomes a draft, its address leads to the home page, and the links to it in menus, footer, widgets and texts go. One Undo brings everything back. When the page has more on it than the list, GuardNgin asks first.
* A redirect for a page that is a draft now counts also for people who are logged in.
* History says who solved a point: "Fixed by GuardNgin" or "Solved without GuardNgin". A point is solved only when the test of its repair is over.
* The plugin Redirection on a slow website: an address that does not answer in time is asked again, and one slow moment does not end the takeover any more. After three tries without an answer GuardNgin waits a week. Undo and Stop work all the time.
* The small files that cache plugins put into every page are known by what is in them, not by their name. So WP Rocket and others raise no false alarm, and a strange PHP file in a cache folder is seen at the next look.
* A deletion that is at work says so, with its step, in History, on the Dashboard and in the list of plugins of WordPress. It does not wait for the next visitor between its steps any more, so it is done much sooner.
* A repair that did not work has no tick in History any more.
* A check is easier on a slow website: after each question the website rests for as long as its answer took, GuardNgin never asks two addresses at once, and a round stops for some minutes when the pages get slower.
* A point is checked again right after Undo in History.
* The command line asks for --yes whenever a plugin or theme does not go by itself, and says why. The button for Schema Pro says before the click what Google does not get any more.
* A plugin or theme that stays because of a very large log of PHP says so, with the name of the log.
* New websites with forms get Form Vault 2.3.0 or newer.
* Files that visitors send with Form Vault: GuardNgin makes no other versions of these images, and a Divi form with such a field is tested too.
* A plugin that only changes emails does not stop the test of a form any more.

= 1.5.16.2 =

* An update that took longer than about 15 seconds was taken back, with the reason "gives no answer", although the website was fine: GuardNgin had no time left to open the pages, and counted that against the new version. The test after an update has its own time now.
* The first page after an update may need 30 seconds. A page that gives no answer is asked up to 5 times, and then the version before gets the same test. No answer never keeps a new version away for good any more: it is tried again after a week.
* What an older version of GuardNgin took back with this reason is tried once more by itself.
* The updates of a night go on when a check or a deletion is at work at the same time.

= 1.5.16.1 =

* Themes that nobody uses go at once on a website that had an older version of GuardNgin too. What the older version had noted kept them for one more day. The active theme, its parent and the newest default theme of WordPress always stay.

= 1.5.16 =

* GuardNgin closes known security holes in plugins by itself, at night. It installs the smallest version that closes them, from wordpress.org, or from the maker for WP Rocket. The first night after this version may do it already.
* At most 3 in one night, the most dangerous first. WooCommerce and WP Rocket each get a night of their own.
* GuardNgin looks at the pages before and after. When something is missing, or PHP stops in the middle, the version before comes back by itself. For 14 days a button under Updates brings it back too.
* No update without a complete backup of the last 8 days. When there is none, or somebody changed the plugin after it, GuardNgin lets UpdraftPlus make a new one first. For a plugin that was changed it waits two days at most: then it updates with its own copy of the old version.
* A plugin that GuardNgin is going to delete is not updated first. When it does not go within a day, its hole is closed.
* "Update now" closes a hole at once. "Switch this off" leaves the updates to you.
* No limit any more for how many unneeded plugins and themes go in one day. When one is put back, because a page was not as before, the others wait until the next night.
* "Check and fix" does it too: when an unneeded plugin or theme can go, GuardNgin begins with that in the next minutes, and not with the next automatic check.
* When GuardNgin put a plugin or theme back, its point says so at once. Before, it said that nothing is left.
* Themes that nobody uses go the same day too, after the complete backup, one after the other. One that was put here, updated or used as the theme of this website in the last 24 hours waits until they are over. The active theme, its parent and the newest default theme never go.
* The log that PHP writes into a folder (error_log) is no reason any more to keep an unneeded plugin or theme. It goes into the copy. With code in it, the folder stays.

= 1.5.15.1 =

* The plugin Redirection stayed when somebody had deleted a redirect in GuardNgin that did nothing: one that was switched off, or the second of two for the same address. It goes now. A redirect that works and is not in GuardNgin still keeps the plugin.

= 1.5.15 =

* GuardNgin replaces the plugin Redirection by itself. It copies the redirects, asks every address with both lists, and switches Redirection off only when every answer is the same. Then it asks up to 200 addresses once more and compares them with the answers from before. One is wrong: Redirection is on again at once, and the point names the address. All are right: the plugin and its list go the same day, with a copy. Undo brings back both, switched on as before.
* A redirect that GuardNgin cannot do, such as one that depends on a login: nothing is taken over, and the point says which one and why. Redirects to other websites need one click of a person, because an unknown name can come from a break-in.
* Redirection that was replaced with the button before goes too, without a day of waiting. What its addresses answered then is not known any more, so GuardNgin asks up to 200 of them and looks if each one does what its redirect says. One does not: nothing is switched, the plugin stays, and the point names the address.
* GuardNgin deletes reSmush.it by itself, with its settings. No image changes, and its copies of old originals stay.
* GuardNgin deletes Schema Pro by itself when Yoast SEO or Rank Math already tells Google what is on the pages. Addresses of social profiles are carried over. When it writes something that the SEO plugin does not, such as opening hours or FAQ, it stays and GuardNgin asks.
* On a new website the plugins that are not needed go in the first check already, when there is a fresh backup.
* History puts each new point to the check that found it. With two checks within five minutes, the earlier one took it, and the later one said "nothing new".

= 1.5.14.1 =

* "1 strange setting with hidden text" was a false alarm: GuardNgin found its own copy of the old page for updates, the one of the hosting company. It knows that copy now by its whole content. Anything else in that place is still a sign.

= 1.5.14 =

* PHP files that Autoptimize and WP Super Cache write into the cache by themselves are no sign of a break-in any more. GuardNgin knows them by their whole content, not by their name, and only while that plugin is there. One other letter in the file, and it is an unknown file again. Lists of Hummingbird and W3 Total Cache without any PHP in them count as harmless too.
* The administrators who were there from the start are confirmed one after the other. Until the last one GuardNgin says calmly "not confirmed yet", with the names that are left. "Unknown administrators" is only for somebody who came later.
* WP Rocket: GuardNgin switches off "Combine CSS" by itself where no other CSS can change its place by that. On all other websites there is a button. It looks at the pages before and after, and Undo is in History.
* WP Rocket: GuardNgin switches on "Add missing image dimensions" by itself when no image can change its shape by that. Pages do not jump any more while they load.
* WP Rocket: when the short design for the first look makes a part of a page too narrow on a phone, GuardNgin names the pages and has a button for it.

= 1.5.12 =

* While WordPress updates, visitors see a calm page of the website itself, with its logo or name and with buttons for a call and for WhatsApp. It opens the website again by itself when the update is over. Before, they saw one bare line of text, or the page of the hosting company.
* The numbers come from the home page. Updates > "Visitors see your own page while WordPress updates" has two fields for other ones.
* A page that somebody made for this website stays. The page of the hosting company is replaced only when it is word for word the usual one, and it is kept: Undo is in History, and it also comes back when GuardNgin is deleted.
* Undo of a deleted plugin no longer gives the warning "Changes made outside WordPress".
* The check after an update also comes when another plugin writes its old list of timers.

= 1.5.11 =

* Plugins that are switched off, and themes that nobody uses, go by themselves right after the backup, by day too. Nothing goes without a fresh complete backup. When there is none, GuardNgin lets UpdraftPlus make one at once. GuardNgin makes a copy, tests the website before and after it, and puts everything back when something is not as before. Undo works for 30 days.
* File managers in wp-admin go with the next check, also when they are switched on, with everything that belongs to them. They are a way in for hackers. Folders with files of people stay, and History names them.
* ManageWP goes by itself. Somebody still uses it? Press "Keep ManageWP". Before it goes, GuardNgin sets the backup of this website to every week and waits for a fresh one.
* The old plugin Redirection goes one day after GuardNgin took its redirects over.
* A plugin that is switched on goes only when GuardNgin finds no page, widget or other code that uses it, and only some small ones that nobody needs. About all others it asks.
* Security plugins never go, also not when they are switched off. Nor do GuardNgin, UpdraftPlus, plugins with enquiries, and the newest default theme.
* A plugin that somebody switched off, put here or updated less than 24 hours ago stays until they are over, also when that was before GuardNgin came. Themes stay for 24 hours after the first check, and after every change of the theme. The dashboard says the day, with the button "Keep". Keep and Undo end it for ever. In a network nothing goes by itself.
* A paid plugin goes too. History has its name and version, for when it has to be installed again.
* A backup that has to be made for this is started by GuardNgin with UpdraftPlus. It counts only when its files open. What lies only in another storage counts when UpdraftPlus says that it is complete, and History says that GuardNgin could not open it.
* At most 4 go in 12 hours. Old backups of a file manager stay when UpdraftPlus leaves their folder out of the backup.
* An old settings file of PHP, such as a php.ini in wp-content, holds back no plugin and no theme any more. Every other sign of a break-in still stops all deletions.
* A day is written in the same way everywhere, such as 31 January 2027. When a warning that was ignored is gone, History says its title.

= 1.5.10 =

* The website sends its emails through the sender of the server again, as before version 1.5.9. On the first website more emails landed in Spam with the new one.
* Before GuardNgin raises PHP values, it closes the files .user.ini and php.ini for visitors, and proves it. Without the proof it changes nothing.
* The night work on old images waits and goes on later when it had too little time to ask the website. It does not say any more that the website did not answer.
* When WordPress has deleted its expired data already, History has no line about it. It said "Deleted 0 expired entries" before.
* When PHP stops in the middle of a repair or its Undo, History still gets its line, and GuardNgin never repeats what a person took back.
* A confirmed administrator leaves the list at once, also on a slow website.
* What a repair that was interrupted leaves in the database is cleaned up.

= 1.5.9 =

* The website sends its emails as its own domain. Every email also has a sender that nobody sees, and until now the server put its own name there. Other mail servers can see now that your domain allows this. That helps, but nobody can promise that an email never lands in Spam.
* GuardNgin sends one test email to its own test address before. What people read in an email stays the same. When the server does not take it, everything stays as it was, and Undo is in History.
* When an email cannot be delivered, the message about it comes to a mailbox of your domain: one that gets the emails of a form, or the administration email. Without such a mailbox nothing changes.

= 1.5.8 =

* PHP values that are too low, for uploads and large forms, are raised by GuardNgin itself. It tests the website some minutes later, goes back when something does not work, and has Undo. Values that the hosting company keeps are a calm notice now.
* Folders that a removed plugin left behind go by themselves after 30 days, when only logs, saved pages or a downloaded list are in them: for WP-Optimize, Hummingbird, Smush and Really Simple Security. GuardNgin keeps a copy, and Undo brings them back. Files and enquiries of visitors are never touched.
* An old php.ini in wp-content that opens what the hosting company has closed is deleted, with a copy and Undo, and a notice says when.
* The rule that closes logs of PHP errors goes when there was no log for 30 days. A log that belongs to another user of the server is a calm notice.
* More repairs work on websites that answer slowly, in several short steps: the login keys of All-In-One Security, files that a page loads without https, help for people who need larger letters, and settings of WP Rocket. When one is interrupted, GuardNgin goes on later or puts the old value back.
* A visit that ended early while PHP loaded a file does not count as an error of the website any more, as long as there are only a few in a day.
* When visitors can read a log of PHP errors, the text names the button that closes it.

= 1.5.7 =

* The editor for plugin and design files inside WordPress is turned off by itself, when nobody has decided about it. Who steals a login cannot put bad code in there any more. Updates work as before, no file is changed, and Undo is in History.
* When the public name of somebody who works on the website is the login name, GuardNgin writes the first and last name there, or the name of the website. The login stays the same. Each person has an own Undo.
* Logs of PHP errors in the public folder: visitors cannot open them any more, and a log without a new line for 30 days is deleted, after a copy.
* An image is missing on a page, and the same image is here under almost the same name: GuardNgin shows it to you, and one click puts it back. With Undo.
* When somebody sends a form and the website answers with an error, GuardNgin says so, and whether the enquiry was saved. It keeps only the time, nothing of what was written.
* While a check runs, parts that wait for their turn do not stand under "To do" any more.

= 1.5.6 =

* While a check runs, the card shows it: a ring that fills, which part is being looked at, and "Checking" or "Waiting" beside every area. It is there too when the check runs by itself, and after you open the page again.
* "See recommendations" beside "Check and fix", when nothing is to do and there is something that you could improve.
* The version stands beside the name at the top.
* The page speaks to you now. A recommendation says what you can do and why.
* Websites that answer slowly get their repairs too: GuardNgin waits longer for an answer, works in several steps, and tries once more when a repair got no answer. No answer is not taken as "it does not work" any more.
* PHP files are refused also in folders of uploads that have rules of their own, now on LiteSpeed servers too. GuardNgin tries three ways, each tested on the website, and History says which one works here.
* The paid version of UpdraftPlus is known, and does not stand under the plugins that cannot be compared any more.
* History says when an administrator was deleted or lost the role, and who did it.

= 1.5.5 =

* The button is "Check and fix" now. At the top stands what GuardNgin repaired, what waits and why, and what comes in the next night.
* When your mailbox is full and new enquiries do not reach you, GuardNgin says so as urgent. Before, it only said that an email could not be sent.
* The same when the service that sends the emails has reached its limit.
* A point that only the hosting company or the domain can solve says so under its title. Where GuardNgin does it by itself, it says that no button is needed.
* While a page of your website breaks off now and then, GuardNgin does not change anything that it has to test, and comes back by itself when the website answers again. Before, such a repair was given up for 90 days.
* After a change of the PHP version: which values are lower than before, and which parts are missing.
* A form that could not be tested because its page broke off is tested again in the next nights.
* The saved pages are emptied once for all repairs of a round, not once for each.

= 1.5.4 =

* When the server gives your pages too little memory, GuardNgin gives them more by itself. Too little memory is a common reason why a page stops half-way and shows an error. GuardNgin tests the website after that, and takes it back when a page does not open as before.
* After that GuardNgin does at once what it could not finish before, because pages had stopped.
* "Redirects" stands in the menu at the side of the dashboard, below "Images". On a phone all four stand in one line.
* Cleaning up after a removed plugin is more careful. GuardNgin looks again before every step, deletes nothing without a complete copy, and asks you first when another website may still use what the plugin left.

= 1.5.3 =

* "Need help?" on every page of GuardNgin opens a chat with us on WhatsApp. "Not sure? Ask us" in a point opens the same chat, and the message names the point already. You read the message first, and you send it yourself.
* Takes the comments out of the bar at the top when comments are off.
* GuardNgin says it when pages have too little memory, and at once when a page broke off because of that. Before, it could look only at the memory of its own check, and that one has more.
* A check that stands still says so, since when, and why, when GuardNgin knows it.

= 1.5.2 =

* The page "Redirects" is calmer: the list comes first, "New redirect" opens in a window of its own, and pages that were not found are one short part.
* The menu has the order Dashboard, Redirects, History.
* The dashboard has three places: Overview, Recommendations, and Images. When the next check comes stands beside the last one.
* Images: a button makes the remaining small copies at once. Without it they come at night, as before.
* Visitors can make pages larger with two fingers on a phone. Screen readers find the main part of a page and say the names of buttons and links that show only an image.
* Pages with a form open faster: the spam check of Google that is saved in Divi is not loaded any more when no form uses it.

= 1.5.1 =

* The dashboard is calmer. When everything was looked at and nothing is to do, it says "All caught up!". What nobody here has to solve is one group, "Notice". All areas are in one table, and the images have a card of their own.
* A point that is opened says what was found, line by line. Ignore is a button, and it asks first.
* A window of GuardNgin, not of the browser, asks before a button does something, and says what happens.
* History is in four places now: fixes, changes, checks and emails, with filters and days.
* Addresses that are not found: only what enough real visitors ask for is a point. Robots, programs and tests are ignored, and a list on GuardNgin > Redirects says why.
* After a change of the website address GuardNgin makes the sitemap new and does what the button "Regenerate WP Rocket configuration files now" does, by itself and once.
* New images get their small copies also when WordPress loses the timer for them.
* An image that is replaced under the same name can show its old copy for a minute or two.
* When GuardNgin could not repair something in two rounds, it does not promise it any longer. The button is there, and the point says what to do.

= 1.5.0 =

* Redirects are in GuardNgin now: when the address of a page changes, the old address leads to the new one by itself. Changed back: the redirect goes.
* An address that visitors still ask for leads to its page again, when it was here once or a page of the website still has a link to it, and exactly one page has the same name. With Undo.
* One plugin less: GuardNgin can take the list over from the plugin Redirection. Every address is tested before and after.

= 1.4.1 =

* Fewer warnings, and only about what still happens. What was repaired goes away by itself, most of it within an hour.
* What only we or the hosting company can do is no work for you any more. It stands in a calm block of its own.
* No text and no design is changed without you. When you want it, one click: the first part of the home page appears at once, videos load when somebody plays them, Google may show a website that was hidden. Each with Undo.
* Contact forms made with Divi are tested once a month too, after one click. The email of a test never goes to your mailbox for real questions.
* Images and styles that a page still asks for without https are loaded with https, and images lead to https like the pages do.
* The check of the night and the smaller images go on by themselves, also when nobody visits the website. They work in short parts, for one website of a server at a time, and make a pause when the website is slower than usual.
* Comments and pingbacks for new posts go off when nobody uses comments here. With reviews of a shop, or lessons of a course, they stay on. With Undo.
* The privacy page is chosen in the settings when there is exactly one.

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
* Old downloads in the home folder, copies of plugins and WordPress, are deleted by themselves after a day.
* Old enquiries of the plugin Advanced CF7 DB are no work for you any more: they stay until they are in Form Vault.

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
