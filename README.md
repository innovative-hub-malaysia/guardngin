# GuardNgin

Website care for WordPress: one standard, checked every month, on every maintained site.

## Plugin and dashboard

Not every website comes with SSH. The plugin does only what is possible inside WordPress, and is complete without SSH: everything on the command line is also on its admin page. What needs the server or the domain belongs to a dashboard outside the website (not built yet). Without that access, those points are a question to the hosting company.

| | Plugin | Dashboard |
|---|---|---|
| Works with | WordPress only | SSH, SFTP, hosting panel, DNS |
| Checks | all 15 modules | reads them with `wp guardngin check --format=json` |
| Solved there, by a fix or by a person | settings, plugins, themes, media library, pages, two rules in `uploads/.htaccess` | PHP version and values, files outside the media library, every other `.htaccess`, `wp-config.php`, database tables, cron job, DNS records |
| Website without SSH | everything | not possible: the text of the point says what to ask the hosting company for |

A point that nobody can solve inside WordPress has the key `where`: `hosting` or `dns`. The list is `GuardNgin_Tools::WHERE`, by status and id. No key = it can be solved in wp-admin, or there is nothing to do.
A new point goes in that list, or in the list of `tests/test-where.php`. Its text says what to ask the hosting company for, without a command line.
The admin page shows a label, and the alert has these points under their own heading at the end.

## Parts

| Path | What |
|---|---|
| `guardngin.php` | Start. Loads seven small files on every request, the checks only when needed. |
| `includes/class-guardngin-runner.php` | Rounds, results, history (12 rounds), alert email. |
| `includes/class-guardngin-job.php` | One module in pieces: steps, place, time limits. |
| `includes/class-guardngin-lock.php` | One check at a time, for the timer, the dashboard and the command line. |
| `includes/checks/*.php` | One file per module, class `GuardNgin_Check_<Name>` with `run()`, or `steps()` when it can take longer. |
| `includes/class-guardngin-fixes.php` | Automatic and one-click fixes, log, undo. |
| `includes/class-guardngin-formtest.php` | Test of Contact Form 7: its email never reaches the client. |
| `includes/class-guardngin-updates.php` | New versions from GitHub, only with the right signature. Failures come to us, not to the client. |
| `includes/class-guardngin-pictures.php` | New pictures: WebP copy, smaller original. |
| `includes/class-guardngin-rules.php` | The two rules in `uploads/.htaccess`: write, test on the website, put back. |
| `includes/class-guardngin-parents.php` | Reads the `.htaccess` files above uploads: which rewrite rules would not work for uploads any more. |
| `admin/` | Dashboard, Settings, History. |
| `bin/` | Build, sign and publish a release. Not in the zip. |
| `tests/` | `php tests/run.php`, or parts of it at the same time: `php tests/run.php pictures` (`third` and `fourth` need `second` before them). And the read-only run for a site without the plugin. |

A check returns items: `GuardNgin_Tools::item( id, status, title, detail, fix )`. The key `where` is added when the results are read.
Status: `ok`, `info`, `fix` (one click), `ask` (a person decides). The id never changes: history, alerts and the ignore list use it.
The title can go out by email, so it has no user names, paths or personal data. Those belong in the detail.

`GuardNgin_Tools::tip( id, title, detail, say )` is a recommendation: it would change how a page looks or what it says.
It has its own list on the dashboard with a sentence for the client. No fix button, not a problem, not in the alert.
A real bug (broken picture, link, form, an error) stays a normal problem.

## Time

Shared hosting stops PHP after 30 seconds. One request works for about 10 seconds and waits for nothing longer than 18 seconds after its start.
A step gets the job, keeps its place in `$job->data`, and returns its items, or null to go on in the next request. Do at least one piece of work before asking `GuardNgin_Job::more()`.
When PHP dies twice in the same step, the step is reported as "did not finish" and the round goes on.

## Form test

Contact Form 7 only, by itself and by hand. Other form plugins are listed on the dashboard as "not tested yet by GuardNgin": many of them send their email later, in another request, and then nobody knows any more that it was a test.

There are two kinds of test:

- **GuardNgin sends one**, once a month per form in the round of the timer, or after a click on "Send test" (`wp guardngin formtest <id>`). "Check now" only shows the last result. The request carries a secret that is valid for this one test, one hour at most. Only its hash is saved. It also has a spare field with the word `IHTEST`, so a form without a text field is known as a test when the secret cannot be read. Both fields are taken out of the request before Contact Form 7 reads it, so an add-on that saves entries does not save them.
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
- To add one to the list, read its source first and write the function that looks at its settings.

Before "Send test" the dashboard asks, with the names of the add-ons: they may still save the entry or send an email of their own.

No test at all, also not by hand, when an add-on of the form can send an email later: its code has a timer (`wp_schedule_`, `as_enqueue_`, `as_schedule_`) and an email (`wp_mail`, `PHPMailer`, `mail(`), or it cannot be read, such as code that is kept in the database. This is a search for words, so it also stops some add-ons that are harmless. "Redirection for Contact Form 7" 2.9.2 and 3.1.0 are stopped because of the licence code in them, 3.2.21 is not.

## Command line

Optional. The dashboard, Settings and History have the same functions, and "Check for updates" on the Plugins screen looks for a new version of GuardNgin.

```
wp guardngin check [--module=php,cache] [--format=json] [--problems] [--finish]
wp guardngin fix <id>
wp guardngin formtest <form id>
wp guardngin formauto <form id> on|off
wp guardngin log
wp guardngin undo <key>
wp guardngin set --test_email=you@example.com --approved_admins=anna,bob
```

The website can use another PHP than the command line. Then the PHP values come from the website, through a key that works once.

## Check a site without installing

Copy the folder outside the public folder, then `wp eval-file ~/gn-try/tests/readonly-run.php > ~/gn-try/out.json`, and delete the folder.
It writes no option and sends no email. It does open the pages, so the cache plugin saves them, as with any visitor.
Not possible this way: PHP values of the website, form test, email log.

## Rules

- GuardNgin may change settings. It never changes the content or the look of a page: that is a recommendation.
- A fix is automatic only when it is safe on every site and does not touch data of the client.
- Every fix writes the old value down, and undo refuses when somebody changed the value since.
- In a network only its administrator can use GuardNgin (`manage_network_options`). A new site gets its timer when GuardNgin is active for the whole network.
- The plugin is public: no client names, no passwords, no email addresses in the code.

## Pictures

For new uploads between two rounds. Old pictures are not touched.

- Only uploads of a logged-in user who may upload files, and only when that kind of user is also the author of the picture. Files that visitors send are never touched, also when they land in the media library. Pictures from an import without a user are left out too.
- An upload only goes into a queue (post meta `_guardngin_queue`). The timed job `guardngin_pictures` works on it, at most about 15 seconds per run, with the same lock as the checks.
- `photo.jpg` gets `photo.jpg.webp`, quality 80, only when it saves 10% or more. Setting `webp`, on.
- An existing copy stays, except when it shows an old picture. When a picture is replaced under the same name through WordPress, size and time of the picture are compared with the note in `_guardngin_copies`, the wrong copy goes at once and a new one is made. A file that is replaced by FTP is not noticed: delete its `.webp` by hand.
- The uploaded JPG itself becomes quality 82 with the same pixels, only when its quality was higher and it saves 10% or more. Setting `shrink`, off: it cannot be undone, and no copy of the old file stays on the server. A PNG itself is never changed.
- Written to a temporary file, opened again, compared in size, then moved in one step. A full disk or a broken picture leaves the original as it was.
- Never touched: files of visitors, backup and cache folders, `-unsmushed` files, GIF, SVG, animated PNG, CMYK, pictures turned by EXIF, more pixels than one run can take (about 32 million).
- When a picture is deleted, its `.webp` goes too, but only when the picture is really gone.
- No copies while nothing sends them to browsers. See the next part. Before the first test a new picture waits in the queue, and the timed job does the test itself.
- WP-Optimize, LiteSpeed Cache, Speed Optimizer (SiteGround) and Jetpack Boost do much more than pictures, so their picture switch counts: on = GuardNgin does nothing with new pictures.
- Another picture plugin is active: GuardNgin does nothing with new pictures and shows a recommendation. "Switch reSmush.it off" only deactivates it.
- With GD instead of Imagick the EXIF data and an sRGB profile are lost in the new files. A picture with another profile is left out.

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
| `uploads-no-php` | refuses PHP files in uploads (403) | no, one click |

- Both stand between `# BEGIN GuardNgin` and `# END GuardNgin`. All other lines stay. Undo of one keeps the other. The same block written by hand counts, and is left alone when it works.
- Lines of somebody else between the markers, or markers that are not one pair: GuardNgin does not write.
- Order: ask the website first (it may work already), keep the old content in the option `guardngin_rules_open`, write, ask again. Not good = the old content comes back, byte by byte. When PHP was killed, the first request after a minute does that.
- Every other byte stays, also CRLF and a last line without an end. The new content goes in a file beside it and takes the place in one step, so a full disk cannot empty the file.
- The old content is forgotten only when the file reads as before. Otherwise it is tried again after 1 and 10 minutes, 1 and 10 hours, then only by the checks. The point `files-htaccess` is red, and no other rule is written.
- One test takes 25 seconds at most. The rule counts only when the old content is still ours at the end: another request may have put it back.
- WebP is tested with one real picture and its copy, as a new and as an old browser, and the files must be the same bytes. Without a copy one is made for the test. It goes again when the rule does not work.
- PHP is tested with a name that does not exist: 403 is good. No PHP file is ever written.
- What did not work is kept in `guardngin_rules` and tried again after 90 days. A rule that a person took out with Undo does not come back by itself, and neither does one that a cache mixed up.
- Cache or CDN: a header of one in an answer (`cf-cache-status`, `x-cache`, `age` with `via` and others) = the rule for WebP is not written. After writing, the plain address is asked too, first as a new browser, then as an old one. When a later check sees an old browser get WebP twice while our rule is in, the rule goes out by itself (`webp-out` in History).
- In a network only the main site writes. Its rules count for all sites.
- With rewrite rules of its own, uploads does not follow the rewrite rules of the folders above it any more. So GuardNgin reads those files first. Known as harmless: the lines of WordPress, WP Rocket, All-In-One Security without its rule against hotlinks, our own, and redirects that ask only for https or the name of the website. Anything else, or a file that cannot be read: the timer writes nothing, a person sees the lines and decides with the button. Lines that come later are reported (`files-parents`), never changed.

## Limits of "Signs of a hack"

- **Known administrators** count only when a person confirmed them (dashboard or command line). After the installation, and when the picture for the comparison is lost, everybody has to be confirmed once.
- GuardNgin keeps `wp-content/guardngin/proof-<number>.php`, a file that says "this website was looked at before". It is outside the database and empty for visitors, and uninstall deletes it. When `wp-content` cannot be written there is none. Then a picture that was deleted in the database together with the results looks like a first check: the administrators have to be confirmed again, but nothing says why.
- The signatures use the security keys of `wp-config.php`. New keys, or a database that was put back, give one urgent event. The point goes away when all administrators are confirmed again.
- Somebody who can run PHP on the server can change everything, also GuardNgin. These checks find traces, they do not protect.
- Changes past WordPress are found by the next daily check, not at once.
- The database: settings, contents and the common page builders. Not comments, not the tables of other plugins, not what is only in the files of a theme.
- Spam is found by words and links, in the usual languages. Up to three links of a subject that fits the website, hidden as in a tab or a menu, are taken as normal. Text in the colour of the background is not seen.
- Many pages in the sitemap about something that spam likes are a question when the name, the menu and the old pages do not have the word itself: a lender called "ABC Credit" with ten pages about "pinjaman wang" gets it.
- Links that a visitor can see are normal when they fit the website, however many they are. A hidden frame of an unknown booking or partner service is a question, not a finding.
- Packed scripts are read when they use the common packer. Other ways to hide a script can stay unseen.
- "As Google" looks with the name of Google, not from its addresses. Google Search Console shows what Google really gets.

## Privacy

The email log keeps time, result and a masked address (`a***@example.com`). The subject only for form tests and GuardNgin's own emails.
Addresses that were not found are cut at `?`. The alert email has titles and numbers only.
From the last PHP error the dashboard shows 220 characters: the kind of error and its place in the code. Addresses, numbers, values in quotes, whole paths and the text of exceptions are taken out.

## Release

Change the version in `guardngin.php` (twice) and `readme.txt`, go through `QA-CHECKLIST.md`, then `bin/build-release.sh`. With `--publish` it signs the zip and makes the release.
A site installs only the asset `guardngin-<version>.zip` of a release, never the source archive of GitHub.

### When an update of GuardNgin fails

WordPress emails the administrator of the site about automatic updates, and that is the client. The result of GuardNgin, good or bad, is taken out of that email. Other plugins and themes keep theirs; when plugins and themes were updated together, that can be two emails.
A failure is kept in `guardngin_update_failed`. One minute later a timed job puts it on the dashboard (Updates and plugins) with the reason, and sends it to the alert address, once. No alert address: only the dashboard. It goes away after a good update, or after 14 days without a new failure.
Not covered: the debug email that only development versions of WordPress send.

### Signature

A release has two files: `guardngin-<version>.zip` and `guardngin-<version>.zip.sig`. Before WordPress unpacks an update, the plugin checks the signature (Ed25519) with `GuardNgin_Updates::PUBLIC_KEY`. Missing or wrong: nothing is installed, by itself or by a click. The version is part of what is signed, so an old zip cannot come back as a new version.

- Once: `php bin/make-key.php | <password store>`. The private key goes to stdout only, the public key to the screen. Put the public key in `PUBLIC_KEY`, before the first site gets the plugin.
- Every release: `bin/build-release.sh --publish` with the private key in the environment variable `GUARDNGIN_SIGNING_KEY`. Never in a file, never on GitHub.
- `PUBLIC_KEY` is empty: no updates at all, only "Upload plugin" by hand.
- Private key lost, or in wrong hands: make a new pair and upload the new version by hand on every site.
- Not covered: a zip that an administrator uploads by hand is not checked.

## Later, not in 1.0

- Make WebP copies of old pictures.
- The dashboard: all sites on one page, and the points with `where`.
- Form tests for Divi and other form plugins. Needs a way to know a test again in a later request.
- Pictures that are missing because a slider is empty: no file is missing, so no check can see it.
