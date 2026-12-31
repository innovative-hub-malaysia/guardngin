# GuardNgin

Website care for WordPress: one standard, checked every night, on every maintained site.

## Plugin and dashboard

Not every website comes with SSH. The plugin does only what is possible inside WordPress, and is complete without SSH: everything on the command line is also on its admin page. What needs the server or the domain belongs to a dashboard outside the website (not built yet). Without that access, those points are a question to the hosting company.

| | Plugin | Dashboard |
|---|---|---|
| Works with | WordPress only | SSH, SFTP, hosting panel, DNS |
| Checks | all 16 modules | reads them with `wp guardngin check --format=json` |
| Solved there, by a fix or by a person | settings, plugins, themes, media library, pages, rules in the `.htaccess` of uploads, the cache folders, the public folder and wp-includes, rights of files where PHP runs as their owner | PHP version and values, files outside the media library, every other `.htaccess`, the text of `wp-config.php`, database tables, cron job, DNS records |
| Website without SSH | everything | not possible: the text of the point says what to ask the hosting company for |

A point that nobody can solve inside WordPress has the key `where`: `hosting` or `dns`. The list is `GuardNgin_Tools::WHERE`, by status and id. No key = it can be solved in wp-admin, or there is nothing to do.
A new point goes in that list, or in the list of `tests/test-where.php`. Its text says what to ask the hosting company for, without a command line.
The admin page shows a label, and the event of a new point has it in its data.

## Parts

| Path | What |
|---|---|
| `guardngin.php` | Start. Loads eleven small files on every request, the checks only when needed. |
| `includes/class-guardngin-runner.php` | Rounds, results, history (30 rounds). Its table `RHYTHM` says what runs daily and what weekly. |
| `includes/class-guardngin-schedule.php` | The timers: every night a daily round, once a week the full one. |
| `includes/class-guardngin-quiet.php` | Work in the request of a visitor: prints nothing, throws nothing, errors go into the log of the server, also a warning in a file of WordPress that GuardNgin has called. New hooks go through `GuardNgin_Quiet::hook()`. After GuardNgin was switched off or deleted, `GuardNgin_Quiet::over()` keeps the rest of the same process quiet: no option comes back. |
| `includes/class-guardngin-events.php` | What happened on this website, for History and for the portal. |
| `includes/class-guardngin-watch.php` | Administrators, plugins, loader files and addresses: reports a change at once, and compares them every night with a signed picture. |
| `includes/class-guardngin-record.php` | Every update, whoever did it: one line in History with the version before. |
| `includes/class-guardngin-holes.php` | Known security holes: asks the public lists, compares the versions. |
| `includes/class-guardngin-settings.php` | The few values that are kept, and the fixed ones. |
| `includes/class-guardngin-job.php` | One module in pieces: steps, place, time limits. |
| `includes/class-guardngin-lock.php` | One check at a time, for the timer, the dashboard and the command line. |
| `includes/checks/*.php` | One file per module, class `GuardNgin_Check_<Name>` with `run()`, or `steps()` when it can take longer. |
| `includes/class-guardngin-fixes.php` | Automatic and one-click fixes, log, undo. |
| `includes/class-guardngin-formtest.php` | Test of Contact Form 7: its email never reaches the client. |
| `includes/class-guardngin-updates.php` | New versions from GitHub, only with the right signature, always by itself. Emails of WordPress about updates. |
| `includes/class-guardngin-pictures.php` | New pictures: WebP copy. |
| `includes/class-guardngin-old-pictures.php` | Old pictures: WebP copies at night, and what all copies save. |
| `includes/class-guardngin-rules.php` | The two rules in `uploads/.htaccess`: write, test on the website for up to 12 seconds (LiteSpeed follows a new file late), put back. |
| `includes/class-guardngin-steps.php` | A change that needs several requests because the website is slow. |
| `includes/class-guardngin-htaccess.php` | Safe change of a `.htaccess` outside uploads: trial folder, kept old content, test, way back. |
| `includes/class-guardngin-cache-rule.php` | The rule in the cache folders: no PHP file opens there. |
| `includes/class-guardngin-rights.php` | Who on the server may change the files, and read `wp-config.php`. |
| `includes/class-guardngin-headers.php` | PHP version and HSTS, in the `.htaccess` of the public folder. |
| `includes/class-guardngin-https.php` | https for the whole website: both addresses, and the rule in the `.htaccess` of the public folder. |
| `includes/class-guardngin-includes.php` | `wp-includes/.htaccess`: no PHP file there opens directly. |
| `includes/class-guardngin-leftovers.php` | Files that PHP and OpenSSL left in the folders of WordPress: looks, compares with the backup, deletes. |
| `includes/class-guardngin-logins.php` | Ends logins of administrators that are older than 7 days. |
| `includes/class-guardngin-used-css.php` | Reduced CSS of WP Rocket: starts pages again that failed or that its queue has lost. |
| `includes/class-guardngin-login-keys.php` | Stops All-In-One Security from changing the login keys, and starts it again with Undo. |
| `includes/class-guardngin-parents.php` | Reads the `.htaccess` files above uploads: which rewrite rules would not work for uploads any more. |
| `admin/` | Dashboard, History. |
| `bin/` | Build, sign and publish a release. Not in the zip. |
| `tests/` | `php tests/run.php`, or parts of it at the same time: `php tests/run.php pictures` (`third` and `fourth` need `second` before them). And the read-only run for a site without the plugin. |

A check returns items: `GuardNgin_Tools::item( id, status, title, detail, fix )`. The key `where` is added when the results are read.
Status: `ok`, `info`, `fix` (by itself, or one click when the fix is not automatic), `ask` (a person decides). The id never changes: history, events and the ignore list use it.
The title goes in an event and later to the portal, so it has no user names, paths or personal data. Those belong in the detail.

`GuardNgin_Tools::tip( id, title, detail, say )` is a recommendation: it would change how a page looks or what it says.
It has its own list on the dashboard with a sentence for the client. No fix button, not a problem, not an event.
A real bug (broken picture, link, form, an error) stays a normal problem.

## Reduced CSS of WP Rocket

Read in WP Rocket 3.24. A row `in-progress` is only taken further by one job in its queue (`rocket_saas_job_check_status`). When that job is lost, nothing looks at the row again: no cron, no visitor, and "Clear used CSS" keeps it. `failed` rows are started again by WP Rocket after three days.

- `GuardNgin_Used_Css` takes rows that are `failed`, `pending` or `in-progress` for more than an hour, unless `next_retry_time` is later or the queue still has their job. `to-submit` is WP Rocket's own queue: such a row is never touched, only counted after a day.
- It calls `add_url_to_the_queue()` of WP Rocket for one page. Where that does not exist, it makes the same change with one UPDATE for this id and status.
- 10 pages per run, 3 tries per page, one day apart. The next 10 only come after one of the first got through.
- When a page is ready, its saved copy is cleared, and with `rocket_clean_files()` those of the pages below its address, as when a post is saved. One event says how many pages got their CSS. Rows are never deleted.

## No settings, no emails

There is no Settings page. What should be on is on, on every website: the automatic fixes, WebP copies, the form test, and the update of GuardNgin itself. Values that an older version saved for these are ignored and removed.

- Test address: the constant `GUARDNGIN_TEST_EMAIL` in `wp-config.php` wins, then the address that an older version saved. Without one a form is tested up to its email, the email is held, and the point says that sending was not tested.
- Known administrators: the button "I know this person" on the dashboard. It is in History, with who clicked, and can be undone there.
- A website that comes from 1.1 or 1.2 has a list of known administrators already. A name counts now only when a person confirmed it, because whoever can write into the database could have added one. So right after the update GuardNgin takes a first look and asks once: one point, never urgent, one button for all names of the old list. A person who logged in or changed the password meanwhile is still one of them. When another check runs at that moment, a round five minutes later does it. `wp guardngin set --approved_admins=...` does the same. An administrator who is not in the old list is urgent, and not in that button. When the picture was deleted or changed there is no button for all.
- "This is known", for changes made outside WordPress. It closes what is shown at that moment, a new change is reported again. It never confirms an administrator, and never closes the alarm that somebody changed what GuardNgin compares with.
- A point can be ignored on the dashboard, but not "Unknown administrators" and "Changes made outside WordPress". An id that somebody writes into the ignore list in the database is reported. When a website ignored one of the two with an older version, the update takes it out of the list, and the card says for 30 days why the point is back.
- An automatic fix that a person took out with Undo stays out.
- An ignored point hides, it does not switch its automatic fix off. Only a `careful` fix (see Rules) stays away then.
- An automatic fix has no button. It runs at the end of every round, and at once after "Check again" of one card: only for that card, and it is a round of its own, so the next night does not count it as tried. The card says "Fixed by itself". A button is there only when a person took the fix back, or when it did not work, and the point says why.

GuardNgin sends no email at all, only the tests of forms. Everything is on the dashboard, in History and in the events.
Emails of WordPress about automatic updates that went well are stopped, for all plugins, themes and WordPress itself: History has them. An email about a failed update stays, with only the failed ones in it, and never GuardNgin. Emails about passwords, addresses and accounts are never touched.

## Schedule

Every night between 1 and 5 o'clock at the website there is a round (`GuardNgin_Schedule::here()`: the time zone of WordPress when somebody has set it, else the one of the server, see "What is night" under Rules). The minute and the day of the weekly round come from the address of the website, so not all websites work at the same moment.

- Daily: what is quick and can be urgent. Weekly: everything. The table is `GuardNgin_Runner::RHYTHM`, by module or by `module.step`; what is not in it is weekly.
- A daily round has as many short pieces as it needs. Normally all of them together take less than a minute; 300 seconds of work is the limit. What is left then waits for the weekly round.
- The next night is planned anew each time, so summer time does not move it.
- "Check now" checks everything.

## Events

`GuardNgin_Events::all( $since )` gives what happened, newest first, for 90 days: a new problem, a problem that is gone, a fix, an update, an administrator. `wp guardngin log --events --since=<time>` gives the same as JSON.
Status: `urgent`, `todo` or `info`. The ids that are urgent are in `GuardNgin_Events::URGENT`. A title never has a name, an address or a path.

`GuardNgin_Events::own( $do, $why )` runs a piece of GuardNgin's own work: a fix, an undo, a form test. `is_own()` is true only inside that call, so our own changes make no noise. There is no option, constant or request field for it.

## Time

Shared hosting stops PHP after 30 seconds. One request of a check works for about 10 seconds and waits for nothing longer than 18 seconds after its work began. The start of WordPress comes on top: with 8 seconds for a page the longest request of a night had 26.8 seconds, and it was one of the checks.
A step gets the job, keeps its place in `$job->data`, and returns its items, or null to go on in the next request. Do at least one piece of work before asking `GuardNgin_Job::more()`.
When PHP dies twice in the same step, the step is reported as "did not finish" and the round goes on.

## Form test

Contact Form 7 only, by itself and by hand. Other form plugins are listed on the dashboard as "not tested yet by GuardNgin", with the number of pages: many of them send their email later, in another request, and then nobody knows any more that it was a test.

There are two kinds of test:

- **GuardNgin sends one**, once a month per form in a round of the timer, or after a click on "Send test" (`wp guardngin formtest <id>`). "Check now" only shows the last result. The request carries a secret that is valid for this one test, one hour at most. Only its hash is saved. It also has a spare field with the word `IHTEST`, so a form without a text field is known as a test when the secret cannot be read. Both fields are taken out of the request before Contact Form 7 reads it, so an add-on that saves entries does not save them.
- **A person** fills in a form on the website, with a field that is `IHTEST` or starts with that word (`^\s*IHTEST\b`, any case). `Ihtest2` and "this is about IHTEST" are not. It counts only while Contact Form 7 is really working on a form, so nobody can use the word to stop a password email.

Every email of a test request goes to the test address only: To is replaced, Cc and Bcc are removed, and the mailer is emptied once more right before sending. An email that cannot be redirected is not sent at all. Without a test address nothing is sent.

- Not covered: an add-on that sends its own email later, in another request, or with other means than `wp_mail`. That is one reason why add-ons need a click first.
- The check against spam (reCAPTCHA, Turnstile, Akismet, word list) is skipped for GuardNgin's own test, and only for that. So the check against spam itself is not tested. The dashboard says so.
- A form with a field named like a login field (`log`, `pwd`, `user_login`, `user_pass`, `pass1`, `pass2`) is not tested by GuardNgin.
- The test is sent by the server, not by a browser, so scripts for ads or statistics on the page do not run.

### Forms with an add-on

When another plugin or hook also gets the entry, the test is not sent by itself. After one "Send test" that worked, the form gets the switch "Test this form automatically" (`wp guardngin formauto <id> on`).

- It goes off by itself when the form, its email or its list of add-ons changes. The dashboard says why.
- Only when every add-on of the form is on a short list of add-ons that are known to be quiet (`GuardNgin_Check_Forms::QUIET`), and only when the settings of that add-on for this form are quiet too. All others never get the switch. The code of an unknown add-on is not judged: there are too many ways to save or send something.
- On the list: "Redirection for Contact Form 7" (`wpcf7-redirect`), when the form has nothing but a redirect or a thank-you popup. Any other action, also one that is switched off or unknown, means no switch. Both layouts are read: settings on the form (`_wpcf7_redirect_*`, versions 1) and actions as posts (`wpcf7r_action`, versions 2 and 3). Another version, an error of the database or no redirect at all: no switch.
- Also on the list: Form Vault (`form-vault`, or `divi-form-vault` on older websites), version 2. It keeps a test in its own list, marked as a test, and tells nobody. Version 1 does not know tests: no switch. The same when other code listens to its hook `dfv_test_captured`.
- To add one to the list, read its source first and write the function that looks at its settings.

Before "Send test" the dashboard asks, with the names of the add-ons: they may still save the entry or send an email of their own.

No test at all, also not by hand, when an add-on of the form can send an email later: its code has a timer (`wp_schedule_`, `as_enqueue_`, `as_schedule_`) and an email (`wp_mail`, `PHPMailer`, `mail(`), or it cannot be read, such as code that is kept in the database. This is a search for words, so it also stops some add-ons that are harmless. "Redirection for Contact Form 7" 2.9.2 and 3.1.0 are stopped because of the licence code in them, 3.2.21 is not.

## Command line

Optional. The dashboard and History have the same functions, and "Check for updates" on the Plugins screen looks for a new version of GuardNgin.

```
wp guardngin check [--module=php,cache] [--format=json] [--problems] [--finish]
wp guardngin fix <id>
wp guardngin formtest <form id>
wp guardngin formauto <form id> on|off
wp guardngin log [--events] [--since=<time>] [--limit=<number>]
wp guardngin undo <key>
wp guardngin keep <id> "<reason>"
wp guardngin pictures
wp guardngin set --approved_admins=anna,bob
```

`keep` puts a point on the list of the button "Ignore", with the same limits: only a point of the last check that asks for something, and never `security-admins` or `hacked-changed`. The reason is only possible here. The dashboard shows it with the point, History has it too, and "Look at this again" forgets it.

The website can use another PHP than the command line. Then the PHP values come from the website, through a key that works once.

## Check a site without installing

Copy the folder outside the public folder, then `wp eval-file ~/gn-try/tests/readonly-run.php > ~/gn-try/out.json`, and delete the folder.
It writes no option and sends no email. It does open the pages, so the cache plugin saves them, as with any visitor.
Not possible this way: PHP values of the website, form test, email log.

## Rules

- GuardNgin may change settings. It never changes the content or the look of a page: that is a recommendation.
- A fix is automatic only when it is safe on every site and does not touch data of the client.
- A table or folder is "of a plugin that is gone" only when none of its known plugins is installed and no PHP file of the plugins, must-use plugins and themes names it. Plugins share tables: `tm_tasks` is used by All-In-One Security, WP-Optimize and Easy Updates Manager. A file or folder that cannot be read = not known, one Info line. UpdraftPlus and others name tables and folders of other plugins, so these are never reported beside them: that is the safe side.
- Tables for enquiries and orders without a single row in any table of that plugin are ordinary old tables: nobody has to be asked about them.
- Only posts that a visitor can open count (`GuardNgin_Tools::seen_types()`): posts of a plugin that is gone stay in the database.
- An address that is not found is one of two things. Most visitors, or at least three, came from a page of this website: something is broken there, `content-404-page` names the page and the date. Else it is an old address, `content-404`. A robot names itself as the page before, or asks for an address of signs only. Work in the dashboard is no visit, and a file in uploads that is there again is done.
- The mail servers of the domain are in the option `guardngin_mail_servers`, and GuardNgin compares them itself. Another order, other letters or no answer is no change. A change is a question for 30 days, with both answers and their dates.
- The size of the database is compared with an older one. When a table has changed from MyISAM to InnoDB since then, it needs more space for the same data, so the comparison starts again.
- A layout in the library of Divi is a page only when a published post uses it, and then that post is named.
- When the login keys change (wp-config.php, or All-In-One Security with "salt postfix"), saved pages hold old form keys. Every request compares a sum of the keys, and the timed job `guardngin_keys` clears the cache of WP Rocket once, at most three times a day. When PHP stops in the middle, the timed job does it again; the request of a visitor never clears anything. For another page cache there is a line in History.
- `aios-keys` switches "Enable salt postfix" of All-In-One Security off when the only page cache is WP Rocket, and clears it in the same step. Two questions to the website in new requests, before and after: does All-In-One Security add something to the login keys, and does the home page answer 200? When they do not fit, the setting, its weekly timer and the page cache are put back. Not with the command of All-In-One Security, because that plans the weekly timer also when it switches off. The old values in `aiowps_salt_postfixes` stay for Undo. The next rounds take the weekly timer out once more, when a request of the same moment has planned it again. WP Rocket without a working cache (no `advanced-cache.php`, or `WP_CACHE` off) is no reason: there is no point then.
- WP Rocket clears its pages only once in a request, a second `rocket_clean_domain()` does nothing, and it remembers the folders of the first time. `GuardNgin_Fixes::rocket_pages()` clears them every time: use only this.
- `careful` in `GuardNgin_Fixes::all()`: a fix that people notice, here because everybody has to log in again. By itself it runs only in the round of the timer, between 1 and 6 o'clock at the website, not for an ignored point, and once: when somebody changes it back by hand, the point has a button and says why. The button and Undo ask first.
- What is night: `GuardNgin_Schedule::is_quiet()`, only for careful fixes. The time zone of WordPress when somebody has set it, as a city or as hours. Else the one of the server when it is not UTC: PHP says it, or the database. Else nobody knows it, and there is only the button. Since 1.3.6 the rounds and the old pictures go by the same time zone (`is_night()`). Only when nobody knows it they run from 1 to 6 o'clock UTC, and that can be the middle of the day there.
- A fix that changes something and then tests it calls `GuardNgin_Fixes::note()` before the change: the old and the new value are in its line in History then, and the line is open. When PHP is killed after that, the first request after 90 seconds plans the timed job `guardngin_fix_open`, and this one tests it: the line is closed as done, with Undo, or the old value comes back and the line says so. Killed there too, or stopped by an error, three times: the old value comes back without a test. When that stops three times as well, the line is closed and a person reads it. Until then the point says that GuardNgin is still testing. Nobody ends an open line without the lock, also not `deactivate()`: when another request has it, the note stays. `aios-keys`, `visitor-files`, `innodb`, `config-rights` and `file-rights` do this. The rules in uploads (`guardngin_rules_open`), the rule in the cache folders (`guardngin_cache_open`), and the lines in .htaccess of the public folder and of wp-includes (`guardngin_htaccess_open`, `GuardNgin_Fixes::FILES`), have their own way back, and a fix never has both, and `cache-keys` is simply done again.
- Well-known plugins that are not on wordpress.org are in `GuardNgin_Tools::KNOWN`, with their exact main file. They have no official file list and no public update information, so the points about that only count them. A plugin in another folder is not one of them, whatever its name is.
- Every fix writes the old value down, and undo refuses when somebody changed the value since.
- A fix says "already in order" only when it has looked in the same call. The list of the last check can be empty because nobody has looked yet, and it can be old. So `cache-no-php` and `file-rights` look themselves when they have nothing (more) to do, and `visitor-files` asks the website again about folders that it remembers as closed. Not enough time for that, or no answer = "not done", never "already". `tests/test-fresh.php` runs every fix on a website where nothing was checked, and a new fix needs a line there.
- In a network only its administrator can use GuardNgin (`manage_network_options`). A new site gets its timer when GuardNgin is active for the whole network.
- The plugin is public: no client names, no passwords, no email addresses in the code.

## Pictures

New uploads get their copy between two rounds, old pictures at night. See "Old pictures" below.

- Only uploads of a logged-in user who may upload files, and only when that kind of user is also the author of the picture. Files that visitors send are never touched, also when they land in the media library. Pictures from an import without a user are left out too: the dashboard gives their number.
- An upload only goes into a queue (post meta `_guardngin_queue`). The timed job `guardngin_pictures` works on it, at most about 15 seconds per run, with the same lock as the checks.
- `photo.jpg` gets `photo.jpg.webp`, quality 80, only when it saves 10% or more.
- An existing copy stays, except when it shows an old picture. When a picture is replaced under the same name through WordPress, size and time of the picture are compared with the note in `_guardngin_copies`, the wrong copy goes at once and a new one is made. A file that is replaced by FTP keeps its old copy until the weekly count, which notices another size.
- The uploaded picture itself is never changed.
- Written to a temporary file, opened again, compared in size, then moved in one step. A full disk or a broken picture leaves the original as it was.
- Never touched: files of visitors, backup and cache folders, `-unsmushed` files, GIF, SVG, animated PNG, CMYK, pictures turned by EXIF, more pixels than one run can take (about 32 million).
- When a picture is deleted, its `.webp` goes too, but only when the picture is really gone.
- No copies while nothing sends them to browsers. See the next part. Before the first test a new picture waits in the queue, and the timed job does the test itself.
- WP-Optimize, LiteSpeed Cache, Speed Optimizer (SiteGround) and Jetpack Boost do much more than pictures, so their picture switch counts: on = GuardNgin does nothing with new pictures.
- Another picture plugin is active: GuardNgin does nothing with new pictures and shows a recommendation. "Switch reSmush.it off" only deactivates it.
- With GD instead of Imagick the EXIF data and an sRGB profile are lost in the new files. A picture with another profile is left out.

### Old pictures

- The timed job `guardngin_old_pictures` starts after the round of the night and works until 6 in the morning of the website: one part of 45 seconds at most (15 of them for the pictures), then a minute of pause. Same rules and same function as for new uploads, which always go first.
- Only while browsers really get the copies, and while no other picture plugin is active. There is no switch.
- A finished picture has its numbers in `_guardngin_saved`: bytes that visitors get before and after, bytes of its copies, number of copies. A picture without that note is still to do, so the job goes on where it stopped, whatever was added, deleted or made again.
- It stops for the night when the home page or the work is three times slower than usual, when the home page does not answer, at the limit of the night, or with less than 1 GB free on the disk (100 MB on a small one).
- The limit of a hosting account is in no number that PHP can read. So the first part of a night makes no copies: the file `uploads/guardngin-space.tmp` must grow to 100 MB in at most 40 seconds, and goes at once. 50 MB of that always stay free. The rest is the limit of this night, 50 MB at most: a server with 2 MB a second proves about 80 MB, and then may write 30 MB. With 60 MB or less in that time the server is too slow, and there are no copies in this night. That is seen after 10 seconds.
- Before each other part the same file must grow to 20 MB, and the copies of that part take half of it at most. After four seconds a smaller proof is enough (at least 4 MB). Nothing is held between two parts.
- One copy that is larger than half of the proof waits for the next part, which proves enough for it. Copies over 10 MB are left out.
- The proof fails, or a copy cannot be written: nothing is written for a week, and the dashboard says that the space is nearly full. A full disk never counts as a fault of the picture. New uploads then try again every hour.
- When nothing ran for three nights, because nobody opens the website then, it works by day in the same way, with five minutes of pause, and only in the background request of WordPress (not with `ALTERNATE_WP_CRON`).
- When it stops for the night, the points about pictures on the dashboard are counted again, from the database only.
- Once a week all finished pictures are measured again.
- `GuardNgin_Pictures::saved()` and `wp guardngin pictures` give the totals. "Before" is what a visitor would get without WebP. The copies need extra space, so nothing here is saved space on the server.
- WordPress starts timed jobs when somebody opens the website. A real cron job of the hosting company is better for a website without visitors at night.

### After GuardNgin is deleted

The `.webp` copies stay in uploads, and so do the rules in `uploads/.htaccess`. The pages keep working. But nobody looks after the copies any more: a picture that is replaced under the same name keeps showing its old copy.

There is no button that deletes the copies. To go back completely, first use Undo in History for the rule, clear the page cache, and then delete the copies, before GuardNgin is deleted. The last part needs access to the server: without it, ask the hosting company. Look at the list first, other plugins use the same names:

```
find wp-content/uploads \( -iname '*.jpg.webp' -o -iname '*.jpeg.webp' -o -iname '*.png.webp' \) -print
```

## Rules in uploads/.htaccess

| Fix | What it does | By itself |
|---|---|---|
| `webp-rule` | sends `photo.jpg.webp` for `photo.jpg` to browsers that accept WebP | yes |
| `uploads-no-php` | refuses PHP files in uploads (403) | yes, since 1.3.4 |

- Both stand between `# BEGIN GuardNgin` and `# END GuardNgin`. All other lines stay. Undo of one keeps the other. The same block written by hand counts, and is left alone when it works.
- Lines of somebody else between the markers, or markers that are not one pair: GuardNgin does not write.
- Order: ask the website first (it may work already), keep the old content in the option `guardngin_rules_open`, write, ask again. Not good = the old content comes back, byte by byte. When PHP was killed, the first request after a minute does that.
- Every other byte stays, also CRLF and a last line without an end. The new content goes in a file beside it and takes the place in one step, so a full disk cannot empty the file.
- The old content is forgotten only when the file reads as before. Otherwise it is tried again after 1 and 10 minutes, 1 and 10 hours, then only by the checks. The point `files-htaccess` is red, and no other rule is written.
- One test takes 25 seconds at most. The rule counts only when the old content is still ours at the end: another request may have put it back.
- A server may follow a changed `.htaccess` late: LiteSpeed needed 6 seconds. After writing, GuardNgin asks every second until the answer is right, 12 seconds at most (`SLOW`); an error of the server ends that at once. All questions of one test together have 25 seconds (`LIMIT`): when the ones before took too long, the result is "could not be tested", never "this server does not follow". In the first 12 seconds after a rule was taken out, a check draws no conclusion and comes back in the next request.
- `Header set Content-Type image/webp env=(REDIRECT_)GNWEBP`: LiteSpeed remembers one type per address, so after an old browser it called the copy jpeg. The plain address is asked as a new, an old and again a new browser, and a picture without a copy must stay what it is. A block from before 1.3.1 that passes this complete test stays byte by byte as it is, also when the rule for PHP files comes or goes beside it. Only when it fails, now or in a later check, the new lines go in. The older lines can be right now and then, so a good answer counts only after `SLOW` seconds there. When the new lines fail, the older block comes back and stays, and it is tried again after 90 days. Five minutes after the update to 1.3.1 GuardNgin tests an older block once; a complete round follows only when it fails.
- WebP is tested with one real picture and its copy, as a new and as an old browser, and the files must be the same bytes. Without a copy one is made for the test. It goes again when the rule does not work.
- PHP is tested with a name that does not exist: 403 is good. No PHP file is ever written in uploads.
- What did not work is kept in `guardngin_rules` and tried again after 90 days. A rule that a person took out with Undo does not come back by itself, and neither does one that a cache mixed up.
- Cache or CDN: a header of one in an answer (`cf-cache-status`, `x-cache`, `age` with `via` and others) = the rule for WebP is not written. After writing, the plain address is asked too, first as a new browser, then as an old one. When a later check sees an old browser get WebP twice while our rule is in, the rule goes out by itself (`webp-out` in History).
- In a network only the main site writes. Its rules count for all sites.
- With rewrite rules of its own, uploads does not follow the rewrite rules of the folders above it any more. So GuardNgin reads those files first. Known as harmless: the lines of WordPress, WP Rocket, All-In-One Security without its rule against hotlinks, our own, redirects that ask only for https or the name of the website, and rules that can never concern uploads: a pattern that begins with `^wp-admin/` or `^wp-includes/` and has no second choice, and `!^wp-includes/ - [S=3]` (any number). This holds with every `RewriteBase` and in a subfolder, because Apache compares with the path below the folder of the `.htaccess`. It does not count when uploads itself lies in a folder with such a name. Anything else, or a file that cannot be read: the timer writes nothing, a person sees the lines and decides with the button. Lines that come later are reported (`files-parents`), never changed. The 5G and 6G firewall rules of All-In-One Security count as harmless, but they stop working for uploads too: they refuse odd requests, and in uploads there are only files that the server sends as they are.
- The rule for PHP files also refuses everything in a folder whose name ends in `.php`, pictures too. When uploads has such a folder, or too many folders to look at all, GuardNgin writes the rule only after a person has read that.
- A point with a question for a person (`confirm`) never runs by itself, also when an older version kept it as `fix`: `GuardNgin_Fixes::judge()`.

## Rule in the cache folders

`cache-no-php`, by itself: no PHP file opens in `cache`, `et-cache`, `litespeed`, `boost-cache` and `wphb-cache` in wp-content. Everything else in them opens as before.

- The rule stands between `# BEGIN GuardNgin` and `# END GuardNgin` in the `.htaccess` of each folder. It goes by the name of the file, so a saved page in a folder `index.php` still opens.
- Before that GuardNgin looks whether somebody needs PHP there: Autoptimize without static files, the address of a PHP file in a cache folder in the code of an active plugin or theme or on the front page, a deeper `.htaccess` that opens PHP, or a log of the server that says somebody opened one. Then it is a question for a person, and it names the reason.
- Test: a new folder `guardngin-test-...` in the cache folder, with a small PHP file that only prints a word and a text file. First with the rule in this test folder: the PHP file must be refused (`x.php/a` too), the text file must open. Then with the rule in the real folder: the same, and the home page with its CSS and up to four real files of the cache must open as before. This is the only place where GuardNgin writes a PHP file. It is there for some seconds.
- The home page is opened once before the first look, because PHP makes it at the first visit and the page cache gives it out after that. Compared are the code, the type without the charset, and whether there is something in it that can be read. The encoding does not count: the content is unpacked before it is compared. A file of the cache must have the same content as before, when the file itself is the same. Answers 0, 429, 502, 503 and 504 mean "no time", not "worse".
- Not good, or no clear answer = the rule goes out again. PHP was killed: the first request after 90 seconds takes it out, and the test folders too (`guardngin_cache_open`, with an empty name while there are only test folders). A folder whose rule was proven before the kill keeps it, and its line in History has the Undo already.
- What did not work is tried again after 6 days, because the server can have been late or ill. The same reason once more = after 90 days. On a server that does not follow the rule, or that gives out no file any more with it, only one folder is tested.
- "Clear cache" can delete the rule together with the files. The next daily round writes it again. While the first line in History still has its Undo there is no second one: the log has it, marked with `quiet` and `again`, so that the same round does not try it once more.
- After Undo it stays out. When GuardNgin is switched off or deleted a proven rule stays, and there is no Undo any more: take the part between the two markers out by hand. A rule that is not proven goes.
- PHP files in these folders that nobody knows are a point, `files-cache-php`: nothing is deleted. Known are files that stop at once or need WordPress, and compiled templates of Twig, Smarty (4 and 5) and Blade (Sage). For Smarty and Blade the name of the file must fit, the source of a Blade file must exist, and nothing in it may run commands, open files or read a request.

## Rights of files

`GuardNgin_Rights` only takes rights away, never the owner's right to read and write. It never changes an owner, a link, or a file of somebody else.

| Fix | What it does | By itself |
|---|---|---|
| `config-rights` | `wp-config.php` to 640 or stricter, also one folder higher. The copies that All-In-One Security makes of it to 600 | yes |
| `file-rights` | nobody but the owner may change files and folders: 666 and 664 to 644, 777 and 775 to 755 | yes, up to 500 of each kind |

- First the website is asked, in a request of its own, as which user its PHP runs (`posix_geteuid()`, or the owner of a new file) and whether it can open `wp-config.php`. Only when that is the owner of `wp-config.php` something is changed. Another user, or no clear answer: a person is asked, with the words for the hosting company. When only the group may write there, it is no point: the website can need that.
- After the change the same question again, twice when one answer is lost. No good answer = the old rights come back. Saved code of PHP would hide that `wp-config.php` cannot be read any more, so it is really opened.
- What is looked at: the folder of WordPress itself with the files in it, `wp-admin`, `wp-includes` and wp-content. Other folders beside them can be other websites. Folders of backups (by name, and the one of UpdraftPlus) and folders with their own `wp-load.php` or `wp-config.php` are left alone with everything in them, and only the folder itself is counted when everybody may change it. The same for a folder that hands on its group to new files (2777) when PHP is not in this group: the server would take that sign away at every change, and nobody but the server can give it back. In cache folders the right of the group does not count, those files are new every day.
- The group writes on purpose when a person put `FS_CHMOD_...` in `wp-config.php`, or when the main folder or wp-content gives its group to new files (2775). Then only "everybody" loses the right.
- What everybody may change is closed again whenever it comes back. When the group has its right back within 60 days, the server or a plugin gives it, and it is only information.
- More than 500 of one kind: a person clicks, 500 for each click, each with its own Undo. The list has folders, rights and names, about 6 KB for 500 files, and is in the option `guardngin_rights` and in the line in History.
- The check runs once a week, in portions. 37,000 files took 0.4 seconds on a computer with a fast disk.
- What everybody could change is one line in History, with the number and at most three names: somebody else on the server may have used it.
- Undo gives back the old rights of each file that still has the ones from GuardNgin. When GuardNgin is switched off or deleted the stricter rights stay. Not on Windows, and in a network only by the main site.

## Lines in the .htaccess of the public folder

A file there that the server does not accept answers 500 for everything, and then WordPress cannot repair it. So:

- Only `Header` lines in `<IfModule mod_headers.c>`, between `# BEGIN GuardNgin headers` and `# END GuardNgin headers`. Every other byte stays.
- Nothing is written on Nginx, in a network except by the main site, or when the file is missing, a link, not writable, larger than 200 KB, has half a pair of markers or lines of somebody else in our part.
- Order: ask the home page, another page and the login (no answer from one of them: stop, nothing is written); try the same lines in a new folder in uploads (`guardngin-try-...`, small text files, deleted after it); take the option `guardngin_htaccess_open` with `INSERT IGNORE`, so that only one process has it, and keep the old content there and in `.htaccess.guardngin` beside the file (rights 600 before the content goes in); compare the file once more under a lock; write a new file and rename it; ask the three pages again.
- The trial has a sign that the server read the new file: another type for the text file, or for lines that close files a second file that is closed. No sign after 10 seconds: nothing is known, nothing is written, next try tomorrow. Only an answer 500, or the sign without the wanted result, is "this server refuses" (90 days). What a trial showed is kept for 2 days in `guardngin_htaccess_tried`.
- One request of a change has 18 seconds for everything (`LIMIT`), because some hosts stop PHP after 30. A slow website needs more requests: see "A change in steps" below.
- Two processes: each one knows what it wrote itself. When the file is still that, the old content comes back. When it is not, only the own lines that this process changed go back. A process that wrote nothing puts nothing back.
- It stays only when the home page has the same title and the new header, the others the same code, and nobody wrote into the old file meanwhile. An answer that the old file could give too counts after 12 seconds only. Everything else: the old content comes back at once. When others changed the file meanwhile, only our part goes.
- Somebody wrote right behind our last marker (the file had no line end there): the own lines still go. A comment behind the marker gets a line of its own; anything else stays behind it, because it did not count until then. Without the markers, a line goes when it is there once and was not there before. When that cannot be told, nothing is touched and the note stays. Whatever is left of our part is a point, `security-htaccess`. A file that was there before is never deleted.
- PHP was killed: the first request after 60 seconds (after 5 minutes when the change waited between two requests) puts the old content back (`GuardNgin_Rules::finish()`). When every page answered 500, only a timer of the server that starts `wp-cron.php` without the web server could do that, or a person renames `.htaccess.guardngin`. The trial makes this nearly impossible.
- `X-Powered-By`: only when it shows `PHP/...`. `WP Rocket/...` in the same header is no point.
- HSTS: 86400, after 7 days 2592000, after 30 more days 31536000. Never `includeSubDomains` or `preload`. Before each step: https address without a folder in it, certificate in order for 14 days (on the port of the address), http goes to https of the same name, home page 200. A problem with the certificate starts the time again. Not in a network, and not when another website is in a folder below (its own `wp-load.php`, or a folder named like a domain), because the file counts for that one too.
- HSTS of somebody else always wins. The line is `Header set ... "expr=-z %{resp:Strict-Transport-Security}"`: it only counts when nobody else sends the header, so there are never two, and a longer value is never replaced, not even for a moment. A server that does not know the condition gets `Header always setifempty`. One that does not know that either, or that sends the condition as a part of the value or an empty value, gets no line at all: a plain `Header always set` would hide HSTS of somebody else for good. That is information, not work, and it is tried again after 90 days. The trial finds out which. Each night the answer and the file are looked at: somebody else sends it too, then our line goes (without `max-age=0`, that would switch off the other one), and it does not come back while the other one is there and for 7 days after. With `setifempty` a server that adds its own `Header set` later sends two headers until the next night: accepted, because ours is the short one and goes then. A line for HSTS of somebody else in the file that is not sent (it can have a condition) is only named: GuardNgin changes nothing and adds none.
- Undo of HSTS sends `max-age=0` for 30 days, then the timer takes the line out. When somebody else sends HSTS, or the website answers with an error, the line goes at once. On a slow website there is no time for the whole test, so only the value of the line changes: the line itself works already.
- When GuardNgin is switched off or deleted the whole part goes at once, because nobody would take a last line out later. Lines of somebody else between our markers stay. Browsers then keep HSTS until their time is over, which does no harm while https works. History has the date, or, when the file could not be written, which lines are still in it.
- A result that did not work is tried again: a server that is late after 1 day, no answer after 6 days, a server that refuses after 90 days.
- No check of GuardNgin watches the `.htaccess` of the public folder. The file change detection of All-In-One Security does, and will name it once after each change.

`wp-includes/.htaccess` is a file of its own. `wp-tinymce.php` stays open, in an old network `ms-files.php` too. It is written only when `version.php` or `version.php/x` opens, and tested with both, with `jquery.min.js` and with the editor. The website is asked again every 6 days, the file itself is looked at every night. The check for files that do not belong to WordPress knows it only with exactly our content.

## Leftover files in the folders of WordPress

`GuardNgin_Leftovers`, point `house-files` in "Housekeeping", fix `known-files`. A file with another name that does not belong there stays in `files-core-extra` for a person, because it can be a hack.

| File | It goes only when |
|---|---|
| `error_log` in `wp-admin`, `wp-includes` or a folder below | The first line and the last lines are those of a log of PHP, nothing in the whole file that a log never has, no new line for 7 days, and it is not the log that PHP is told to use |
| `wp-admin/.rnd` | Exactly 1,024 bytes, no PHP code, and no PHP file of WordPress, the plugins, must-use plugins and themes names it |

- Both: a real file without a second name, no link on the way, the same owner as `wp-load.php`, not larger than 64 MB.
- The name alone says nothing. A sign of a hack (`SIGNS`): PHP code (each `<?`, because with `short_open_tag` PHP needs no space after it), or bytes that are no text. Such a file, a link, a second name or another owner is the point `house-files-false`, urgent, with the reason.
- What only means that nobody can judge it (`DOUBTS` and the like) is the calm point `house-files-unsure`: XML, more than 500 letters and numbers in one piece or 8 lines of them, a piece of more than 2,000 characters without a space, or more than half of the lines without a date and not of a stack trace, larger than 64 MB, another first or last line, a `.rnd` of another size. Measured on 13 real logs: at most 81 and 167 characters, and 11% of the lines. No fix and no click deletes a file of these two points.
- 7 days and not 1, because "Errors" counts the last 7 days with these logs. A log with a line of the last 24 hours is the point `house-files-log` with its last error: that must be repaired first. When all these lines are from commands on the server, there is nothing to repair, as in "Errors": the log only waits its 7 days. The last error is always one of PHP, with its day. When visitors can read a log that stays, `house-files-open` says so. That is something to do and not urgent: on usual hosting every such log can be read.
- Idea, not built: a rule that closes exactly `error_log` and `debug.log`. `GuardNgin_Htaccess` has all that it needs: a `<FilesMatch "^(error_log|debug\.log)$">` in the part of GuardNgin in the public folder, tested with a log that was open before (403 after it) and with the pages as before.
- Only "Housekeeping" speaks about a file called `error_log` in these folders, whatever is in it. "Files" leaves it out, so there are never two cards about one file.
- `GuardNgin_Copies` makes the copy: gzip, name, rights, time and SHA-256, in one option for each file (`guardngin_copy_...`, not loaded at the start). It is read back, unpacked and compared before the file goes. Limits: 5 MB, 1 MB packed, 20 copies, and what `max_allowed_packet` allows. After 30 days the copy is deleted at the end of a round, with a line in History. Deleting GuardNgin deletes the copies too.
- A file that cannot have a copy must be in the newest complete backup of UpdraftPlus on the server, with the same size and SHA-256. Only the list of the zip and this one entry are read, nothing is unpacked. `house-files-backup` says why not. The free UpdraftPlus has no files of WordPress in its backup.
- The fix takes the names from the check, at most 2 days old, and looks at everything again before each file. It deletes one file by its full name, at most 20 in a round.
- Then the home page, one more page and the login must answer as before. If not, or when the next steps never come, the files come back (`guardngin_leftovers_open`).
- Undo puts the files back from their copies, never over a file that is there again. When a file could not come back and its copy is still there, the line in History stays open for it. A file from the backup zip has no Undo.
- History and the point say what was in the log (`tell()`). Only the words of PHP itself are shown, without personal data. A message that a plugin wrote itself is only counted. Of the lines `UDRPC` of UpdraftPlus the refused ones are counted; accepted ones are not in a log, and debug lines can hold keys, so no text of them is shown.

## A change in steps

`GuardNgin_Steps`, for `hide-php`, `hsts`, `close-includes`, `https-address`, `force-https` and `known-files`. On shared hosting a page without a cache often needs 3 to 6 seconds, and one change has 10 to 25 questions.

- The work is written as if it had all the time. Every question and every change is a step (`step()`, or `part()` for several with one result), and its result is kept in the option `guardngin_steps`. When less than 13 seconds of a request are left, the work stops before the next question. The next request does the work from the start: known steps give their result at once.
- So nothing outside a step may change what comes next: no time, no random word, no content of a file. That is the one rule for new code there.
- The 18 seconds count from the start of the request, because a slow website needs some of them for WordPress itself, but at least 15.5 are left for the longest step. So with 8 seconds for a page one request of a change can have up to 24 seconds; the longest one measured had 18.
- The change needs 15 seconds in its request, so the first question about the home page comes right after it. A website that is broken then gets the old content back in the same request.
- Who starts the next request: the timer, which calls `wp-cron.php` itself at the end of each one, or the open page of a person who clicked. When that page is closed, the timer goes on after half a minute. A round does nothing else until the change is ready.
- The way back: a change in place waits 5 minutes for its next step (`GAP`). Then the first visitor brings the old content back. When PHP was killed inside a request it is 60 seconds. The next try is after 6 days.
- A test that was interrupted (an update, switching off, a step that never came) says so in History, with the reason when GuardNgin knows it. Its point does not send anybody to the hosting company.
- A timer that came later than 2 minutes in this same work (`SELDOM`): the change does not begin, and the point says why.
- Two answers that need 9 seconds or more (`SLOWEST`; the texts say "up to 8"): nothing is changed, with the reason. One alone is a busy moment of the server. A question has 12 seconds, and one without an answer is asked twice.
- Meanwhile no other fix and no Undo begins, by a click, by a round or by the timer. Also the end of a fix in which PHP was killed waits (`GuardNgin_Schedule::finish_fix()`). Another version of GuardNgin, or switching it off, ends the work and puts everything back.
- Undo has one request and does not wait for a test that does not fit into it.

## https for the whole website

Two steps, `https-address` and `force-https`, never in the same night. Only the timer does the first one, because it ends every login. HSTS waits 7 more days.

**When.** One website (no network), both addresses with the same name, no folder, no port, not fixed in `wp-config.php`, no other WordPress in a folder below. The questions go the way of a visitor: name from the public DNS, not from the hosts file of the server (`way()`).

- The certificate must be good for a browser: the question to https is asked with the check of name, date and chain. 7 days or fewer left = wait. Certificates of 90 days renew when 30 are left, so a lower number means that the renewal has failed for weeks, and 60 would refuse most good websites. When the other name (with or without www) leads here, it needs a good certificate too. A wildcard counts.
- Home, one more page and one page with a form must be the same with https and with http: status, title, class of the body. No way back to http, no script or style with http from another website.
- PHP must know that the visitor has https (login form with https). Behind a proxy that does not say so ("Flexible"), wp-admin would lead to itself for ever.
- A random word in a file of uploads must come with https too: the same folder, not another website that looks like it.

**The addresses.** The old ones go into the option `guardngin_https_open` first, then `wp_update_urls_to_https()`, then every page cache that GuardNgin knows and the CSS files of Divi are emptied. Test: the same pages, no file with http that a browser refuses, canonical, og:url and schema with https, two CSS files, a picture, the login, wp-admin, and http from outside. Not good: the old addresses, and the caches once more. PHP was killed: the first request after 60 seconds puts them back.

**The rule.** First in the file, between `# BEGIN GuardNgin https` and `# END GuardNgin https`, with the safe change described above. It leads only when nothing says https: `HTTPS`, the port, and ten headers of proxies. A proxy that says nothing about http or https gets no redirect: a visit without https there costs less than a loop. The trial in a folder of its own has seen a loop before the file of the website is touched.

- Not led to https: everything but GET and HEAD, `/.well-known/`, `wp-cron.php`, `xmlrpc.php` and the answers of payment companies (`wc-api`). A 301 would lose what they send.
- A rule of somebody else that asks for https: nothing is written, the point names it. A rule that leads www to the name without it is not touched. When it comes first, http with www takes two steps.
- Somebody wrote between the markers or took them away: only the rule with its conditions goes, everything else stays. When the rule was changed so that it cannot be told, nothing is touched, and `security-htaccess` says so.
- Undo puts back the old addresses and takes the rule out, HSTS of GuardNgin first. HSTS of somebody else stays: those browsers keep to https, and that works without a loop, because https still opens.
- Switched off or deleted: the rule goes, the addresses stay https.

**Time.** See "A change in steps". The check itself has one request. When a slow website needs more than that, the point says "GuardNgin changes this", and the change looks at everything again before it begins.

**Old addresses.** `security-https-old` counts posts, settings and stored addresses of Yoast SEO that still have http. Nothing is replaced in the database. `guid` is never counted and must never change. Yoast makes its addresses new by itself when `home` changes.

`GuardNgin_Watch`, the time of the round and the name for the portal ignore http, https and www, so the change raises no alarm.

### Back to 1.3.8 or older

Nothing to do. The copies of deleted files (`guardngin_copies`, `guardngin_copy_...`) stay in the database, because the older versions do not know them. Use Undo before, when you want a file back.

### Back to 1.3.6 or older

Everything stays https and works. The older versions do not know the rule: take the part `GuardNgin https` out by hand if you must. The options `guardngin_https`, `guardngin_https_open` and `guardngin_steps` do nothing there.

### Back to 1.3.2 or older

These versions do not know the lines, so nobody would look after them. Best: Plugins > Deactivate GuardNgin first, and install the old version after that. Then nothing stays, only browsers remember HSTS (1, 30 or 365 days), so https must keep working.

When the old version was installed over a newer one, this stays, and no page breaks because of it:

- `.htaccess` of the public folder: everything from `# BEGIN GuardNgin headers` to `# END GuardNgin headers`. Take it out with the file manager of the hosting company. While the line for HSTS is there, it stays at its last step.
- `wp-includes/.htaccess`: delete it, but only when it starts with the text of GuardNgin.
- `.htaccess.guardngin` beside the first file, only after a change that was stopped: delete it.
- The options `guardngin_headers`, `guardngin_includes`, `guardngin_htaccess_open` and `guardngin_htaccess_tried`. They do nothing.

A change that is not proven yet goes back before the files of the plugin are replaced (`GuardNgin_Schedule::new_version()`), and in the first request of a new version.

Old logins: `session_tokens` of everybody with `manage_options`. The update has the old text as a condition, so a login of the same moment is not lost. The person who clicks "Check now" keeps the own login until the next night.

## Limits of "Signs of a hack"

- **Known administrators** count only when a person confirmed them (dashboard or command line). After the installation, and when the picture for the comparison is lost, everybody has to be confirmed once. A confirmation is for the account that has the name then: an account with the same name that comes later past WordPress is unknown. That it logs in, or gets a new password, explains nothing.
- GuardNgin keeps `wp-content/guardngin/proof-<number>.php`, a file that says "this website was looked at before". It is outside the database and empty for visitors, and uninstall deletes it. It has the number of the last picture, so an old one that is put back is seen. When `wp-content` cannot be written there is none. Then an old picture is not seen, and a picture that was deleted in the database together with the results looks like a first check: the administrators have to be confirmed again, but nothing says why.
- The signatures use the security keys of `wp-config.php`. Without them, the login keys that WordPress made itself, and never what a security plugin adds to them. New keys, or a database that was put back, give an urgent alarm. From then on nobody counts as known. It ends only when all administrators are confirmed again, one by one, and the check runs once more. What was changed before the alarm cannot be compared any more, so the point says what to look at (site address, administration email, security plugin, passwords of the administrators), and History keeps the values with which the comparison starts again.
- Somebody who can log in as an administrator can also confirm administrators. By a person who is not known that is urgent in History.
- Somebody who can run PHP on the server can change everything, also GuardNgin. These checks find traces, they do not protect.
- Changes made outside WordPress are found by the next daily check, not at once. Before WordPress 6.7, a password that was changed in the database is not found when that person asks for a new password before the check.
- The database: settings, contents and the common page builders. Not comments, not the tables of other plugins, not what is only in the files of a theme.
- Spam is found by words and links, in the usual languages. Up to three links of a subject that fits the website, hidden as in a tab or a menu, are taken as normal. Text in the colour of the background is not seen.
- Many pages in the sitemap about something that spam likes are a question when the name, the menu and the old pages do not have the word itself: a lender called "ABC Credit" with ten pages about "pinjaman wang" gets it.
- Links that a visitor can see are normal when they fit the website, however many they are. A hidden frame of an unknown booking or partner service is a question, not a finding.
- Packed scripts are read when they use the common packer. Other ways to hide a script can stay unseen.
- "As Google" looks with the name of Google, not from its addresses. Google Search Console shows what Google really gets.

## Privacy

The email log keeps time, result and a masked address (`a***@example.com`). The subject only for form tests. An email that a form sends (Contact Form 7, Divi) also gets six random letters, the same for all emails of one request: they only count how many enquiries did not arrive. In Form Vault and Flamingo GuardNgin counts the enquiries of a time, and reads nothing of them.
Addresses that were not found are cut at `?`. The title of an event has no names, addresses and paths.
From the last PHP error the dashboard shows 220 characters: the kind of error and its place in the code. Addresses, numbers, values in quotes, whole paths and the text of exceptions are taken out.

Which PHP errors count: the place decides, never a word in the text. Every file of the website, its libraries and `wp-config.php` counts, also when it is not there any more. Not counted: programs outside of the website, and commands by clear marks (typed code, or a file of WP-CLI in the list of callers, packed or not). What a plugin brings along of WP-CLI is no such mark, and a timed job of the website counts also when the server starts it with WP-CLI. The libraries of the WP-CLI that runs the check are no part of the website. In doubt it counts. The point says of the others only that they look like maintenance work.

## Release

Change the version in `guardngin.php` (twice) and `readme.txt`, go through `QA-CHECKLIST.md`, then `bin/build-release.sh`. With `--publish` it signs the zip and makes the release.
A site installs only the asset `guardngin-<version>.zip` of a release, never the source archive of GitHub.
The header `Update URI` is our repository, so WordPress never takes a plugin with the same name from wordpress.org for this one.

### GuardNgin always updates itself

There is no switch for it. On the Plugins screen the column says "Updates itself". The constant `GUARDNGIN_DISABLE_AUTO_UPDATE` of older versions has no effect any more.

- Not all websites at once: each one waits a time of its own after the release, from its address, 48 hours at most. So a mistake is seen on a few websites first.
- `define( 'GUARDNGIN_EARLY', true );` in `wp-config.php`: this website does not wait. For our first site.
- `bin/build-release.sh --publish --urgent`: no website waits. They ask twice a day, so it still takes up to 12 hours.
- A click on "update now" never waits.

It is a red point (`updates-itself`) when an update was refused or failed, when automatic updates or changes of files are switched off, when the folder is not writable, when GitHub gave no answer for 3 days, when a version waits for more than 7 days, and when WordPress put the version before back.

### When a new version breaks the website

Before a file changes, GuardNgin looks at the signature and that the version is newer, and WordPress at the versions of WordPress and PHP that it needs. Whether it works on this website is known only afterwards.

| Update | WordPress | What happens |
|---|---|---|
| by the timer | 6.6 and newer | WordPress opens the home page after the update. An error or no answer: it puts the version before back. |
| by the timer | 6.2 to 6.5 | nothing comes back by itself |
| by a click, or with WP-CLI | all | nothing comes back by itself: look at the website after the click |

Going back to 1.3.2 or older on a website without security keys in `wp-config.php`: those versions sign with the login keys together with what All-In-One Security adds to them. While "Enable salt postfix" is on there, they take everything that 1.3.4 has signed for changed: an urgent alarm "Changes made outside WordPress", and all administrators have to be confirmed once more. Nothing was changed, and with that setting off, or with own security keys, nothing happens.

Also not covered: a version that breaks only wp-admin or the login, and PHP that is killed during the update. Then the folder of the plugin must be replaced by SFTP or by the hosting company.

When WordPress put the version before back, the point is red, that version is not tried by the timer again, and the next one is. WordPress gives the same answer for a broken version and for a server that cannot open its own website. So a minute later GuardNgin opens the home page, now with the version before, and the point says which of the two it is.

This is why the websites wait 48 hours at most, and why our first site has `GUARDNGIN_EARLY`: look at that one first.

### Signature

A release has three files: `guardngin-<version>.zip`, `guardngin-<version>.zip.sig` and `guardngin-<version>.zip.info`. Before WordPress unpacks an update, the plugin checks the signature (Ed25519) with `GuardNgin_Updates::PUBLIC_KEY`. Missing or wrong: nothing is installed, by itself or by a click. The version is part of what is signed, so an old zip cannot come back as a new version.

Only a release counts, never a tag or a branch. When GitHub does not answer the question for the release, or the offer is not the zip of a release, that is no answer: nothing is tried and nothing is red, the next look decides. After three days without an answer the point says so.

- `.info` has the time of the release and "urgent", with a signature of its own. It only says when a website installs, never whether a zip is good. Missing or wrong: not urgent, and the waiting time starts when the website saw the version.
- Once: `php bin/make-key.php | <password store>`. The private key goes to stdout only, the public key to the screen. Put the public key in `PUBLIC_KEY`, before the first site gets the plugin.
- Every release: `bin/build-release.sh --publish` with the private key in the environment variable `GUARDNGIN_SIGNING_KEY`. Never in a file, never on GitHub.
- `PUBLIC_KEY` is empty: no updates at all, only "Upload plugin" by hand.
- Private key lost, or in wrong hands: make a new pair and upload the new version by hand on every site.
- Not covered: a zip that an administrator uploads by hand is not checked.

## Later, not in 1.0

- The dashboard: all sites on one page, and the points with `where`.
- Form tests for Divi and other form plugins. Needs a way to know a test again in a later request.
- Pictures that are missing because a slider is empty: no file is missing, so no check can see it.
