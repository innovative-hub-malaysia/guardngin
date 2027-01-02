# GuardNgin

Website care for WordPress: one standard, checked every night, on every maintained site.

## Plugin and dashboard

Not every website comes with SSH. The plugin does only what is possible inside WordPress, and is complete without SSH: everything on the command line is also on its admin page. What needs the server or the domain belongs to a dashboard outside the website (not built yet). Without that access, those points are a question to the hosting company.

| | Plugin | Dashboard |
|---|---|---|
| Works with | WordPress only | SSH, SFTP, hosting panel, DNS |
| Checks | all 18 modules | reads them with `wp guardngin check --format=json` |
| Solved there, by a fix or by a person | settings, plugins, themes, media library, pages, rules in the `.htaccess` of uploads, the cache folders, the public folder and wp-includes, rights of files where PHP runs as their owner | PHP version and values, files outside the media library, every other `.htaccess`, the text of `wp-config.php`, database tables, cron job, DNS records |
| Website without SSH | everything | not possible: the text of the point says what to ask the hosting company for |

A point that nobody can solve inside WordPress has the key `where`: `hosting` or `dns`. The list is `GuardNgin_Tools::WHERE`, by status and id. No key = it can be solved in wp-admin, or there is nothing to do.
A new point goes in that list, or in the list of `tests/test-where.php`. Its text says what to ask the hosting company for, without a command line.
The admin page shows a label, and the event of a new point has it in its data.

## Parts

| Path | What |
|---|---|
| `guardngin.php` | Start. Loads twenty small files on every request, the checks only when needed. Its autoloader finds every other class by its name, so whoever asks whether a class is loaded asks with `class_exists( 'GuardNgin_X', false )`, also before `method_exists()` and `is_callable()`. |
| `includes/class-guardngin-runner.php` | Rounds, results, history (30 rounds). Its table `RHYTHM` says what runs daily and what weekly. |
| `includes/class-guardngin-schedule.php` | The timers: every night a daily round, once a week the full one. |
| `includes/class-guardngin-quiet.php` | Work in the request of a visitor: prints nothing, throws nothing, errors go into the log of the server, also a warning in a file of WordPress that GuardNgin has called. New hooks go through `GuardNgin_Quiet::hook()`. After GuardNgin was switched off or deleted, `GuardNgin_Quiet::over()` keeps the rest of the same process quiet: no option comes back. |
| `includes/class-guardngin-events.php` | What happened on this website, for History and for reports. |
| `includes/class-guardngin-ignored.php` | Ignored points: what the person saw, and when ignoring ends. |
| `includes/class-guardngin-portal.php`, `-report.php`, `includes/wire.php` | The connection to GuardNgin Portal: key, code, timer and row on the dashboard. What is in a report. The rules that both sides share. |
| `includes/class-guardngin-text.php` | Error messages without the folders of the server. Every message of PHP or WordPress goes through it before somebody reads it or it is saved. |
| `includes/class-guardngin-watch.php` | Administrators, plugins, loader files and addresses: reports a change at once, and compares them every night with a signed record. |
| `includes/class-guardngin-record.php` | Every update, whoever did it: one line in History with the version before. |
| `includes/class-guardngin-holes.php` | Known security holes: asks the public lists, compares the versions. |
| `includes/class-guardngin-settings.php` | The few values that are kept, and the fixed ones. |
| `includes/class-guardngin-job.php` | One module in pieces: steps, place, time limits. |
| `includes/class-guardngin-lock.php` | One check at a time, for the timer, the dashboard and the command line. |
| `includes/checks/*.php` | One file per module, class `GuardNgin_Check_<Name>` with `run()`, or `steps()` when it can take longer. |
| `includes/class-guardngin-fixes.php` | Automatic and one-click fixes, log, undo. |
| `includes/class-guardngin-vault-link.php` | Form Vault, the only file that knows its functions, constants, hooks and table. All other code asks this one. |
| `includes/class-guardngin-vault.php` | Form Vault, the part for every request: did the email of an enquiry go out, and the timer of the import. |
| `includes/class-guardngin-vault-install.php` | Form Vault as a plugin of its own: download, signature, installation, and the way back when PHP dies in it. Can be deleted in one piece when its code is a part of GuardNgin. |
| `includes/class-guardngin-vault-past.php` | The look back: which saved enquiries had a failed email, and for which ones nobody can know it. |
| `includes/class-guardngin-vault-work.php` | Form Vault, the work: import of the old enquiries, Undo, the forms of the website. |
| `includes/class-guardngin-law.php` | Company details and privacy: the country of the website, and what a person has looked at and why it is all right. |
| `includes/class-guardngin-law-page.php` | Takes a page apart for this check: text, footer, links, forms, services that follow visitors, languages. |
| `includes/checks/law-my.php` | What the law of Malaysia asks for. One file like this for each country, named in `GuardNgin_Law::RULES`. |
| `includes/class-guardngin-way.php` | How the website sends its email, and whether it needs an SMTP plugin. |
| `includes/class-guardngin-formtest.php` | Tests of Contact Form 7 and Divi: their email never reaches the client. |
| `includes/class-guardngin-divitest.php` | Contact forms of Divi: finds them, and sends a test as a visitor. |
| `includes/class-guardngin-phpwas.php` | Values and modules of PHP from before a change of its version, and what is less since then (option `guardngin_php`). |
| `includes/class-guardngin-strong.php` | Who can do what an administrator can without the name: rights in the role (`wp_user_roles`) or written to the account. Also takes the written ones away when a person gives the account a role that only reads. |
| `includes/class-guardngin-ownrules.php` | A `.htaccess` in a folder of uploads: does it let files run as programs (sign `files-uploads-opened`), and does it have rewrite rules of its own? |
| `includes/class-guardngin-over.php` | PHP errors: does it still happen, or is it over? |
| `includes/class-guardngin-again.php` | Looks at the open points again: every hour, and when somebody opens the dashboard. |
| `includes/class-guardngin-named.php` | A missing image or link: does a page still name it? |
| `includes/class-guardngin-privacy.php` | Chooses the privacy page in the settings, when exactly one page is it. |
| `includes/class-guardngin-output.php` | Small changes of the finished page: https for own files, first section without animation, videos that wait. |
| `includes/class-guardngin-output-access.php`, `-robot.php`, `-gone.php`, `-look.php` | Larger letters and names for screen readers; the spam check that no form uses; saved pages after a plugin has gone; the step that turns the first two on. |
| `includes/class-guardngin-output-fix.php` | Switches them on and off, with a look at the pages before and after. |
| `includes/class-guardngin-updates.php` | New versions from GitHub, only with the right signature, always by itself. Emails of WordPress about updates. |
| `includes/class-guardngin-pictures.php` | New images: WebP copy. |
| `includes/class-guardngin-old-pictures.php` | Old images: WebP copies at night, and what all copies save. |
| `includes/class-guardngin-pictures-now.php` | The same work at once, for who presses "Make the rest now". |
| `includes/class-guardngin-below.php` | Folders in uploads with rules of their own: which way refuses PHP files there on this server, tried in a folder for a test. |
| `includes/class-guardngin-rules.php` | The two rules in `uploads/.htaccess`: write, test on the website for up to 12 seconds (LiteSpeed follows a new file late), put back. |
| `includes/class-guardngin-steps.php` | A change that needs several requests because the website is slow. |
| `includes/class-guardngin-htaccess.php` | Safe change of a `.htaccess` outside uploads: trial folder, kept old content, test, way back. |
| `includes/class-guardngin-cache-rule.php` | The rule in the cache folders: no PHP file opens there. It also names PHP files there that nobody knows: each time a person starts a check, and each night. The questions to the website come every 6 days. With a very large cache (a look of more than 30 seconds) the night leaves the files to those 6 days too. |
| `includes/class-guardngin-loader.php` | `advanced-cache.php`, `object-cache.php` and `db.php` of WP Super Cache, W3 Total Cache, LiteSpeed Cache, Hummingbird, Redis Object Cache and Speed Optimizer: known when the plugin is active and the file is the same as the copy in its folder. When wordpress.org's list for this version is known, the copy has to be in it. A file with the name of a cache plugin that is not its copy, or whose plugin is off or gone, is a notice and no sign of a break-in. WP Rocket, WP-Optimize, Breeze, Cache Enabler, SQLite and the memcached file of Speed Optimizer are put together in code: they count while their plugin is on, and the file of WP Rocket only when it is the one that WP Rocket announced or that the last look knew (`GuardNgin_Watch::knows_rocket()`). Code that was hidden, that a visitor sends or that comes from another server makes each of them a sign, and so does a file over 2 MB, which is not read. An empty file is no news for the comparison: WP Rocket leaves it when it goes off. |
| `includes/class-guardngin-rights.php` | Who on the server may change the files, and read `wp-config.php`. |
| `includes/class-guardngin-headers.php` | PHP version and HSTS, in the `.htaccess` of the public folder. |
| `includes/class-guardngin-https.php` | https for the whole website: both addresses, and the rule in the `.htaccess` of the public folder. |
| `includes/class-guardngin-includes.php` | `wp-includes/.htaccess`: no PHP file there opens directly. |
| `includes/class-guardngin-memory.php` | Gives pages for visitors 256 MB of memory: a small file in mu-plugins, or lines in `.user.ini`. See "Memory". |
| `includes/class-guardngin-values.php` | Raises PHP values that are too low (uploads, time, fields of a form) with lines in `.user.ini`, and proves it later. See "PHP values". |
| `includes/class-guardngin-maintenance.php` | The page that visitors see while WordPress updates: `wp-content/maintenance.php`. The same page closes the website for planned work. See "The page during an update". and "Emergency". |
| `includes/class-guardngin-suspect.php`, `admin/tab-emergency.php` | "I think this website was hacked", and the page with both buttons. See "Emergency". |
| `includes/class-guardngin-own-address.php` | Does the server see its own requests as 127.0.0.1? See "How the server sees its own requests". |
| `includes/class-guardngin-leftovers.php` | Files that PHP and OpenSSL left in the folders of WordPress: looks, compares with the backup, deletes. |
| `includes/class-guardngin-logs.php` | Closes `error_log` and `debug.log` for visitors. |
| `includes/class-guardngin-ini-rule.php` | Closes `.user.ini` and `php.ini` for visitors before PHP values are raised. |
| `includes/class-guardngin-old-ini.php` | An old `wp-content/php.ini` that opens closed functions goes by itself. |
| `includes/class-guardngin-logins.php` | Ends logins of administrators that are older than 7 days. |
| `includes/class-guardngin-return.php`, `includes/class-guardngin-return-work.php` | A standard plugin that somebody removed comes back. The first one is loaded in every request. |
| `includes/class-guardngin-rocket-fonts.php` | WP Rocket: fetches the files of the fonts before a visitor needs them. |
| `includes/class-guardngin-bar.php` | The speech bubble "Comments" in the bar at the top goes where nobody needs it. A check saves the answer, a page only reads it. |
| `includes/class-guardngin-rocket-own.php` | Settings of WP Rocket that GuardNgin changes: combined CSS, missing sizes of images, critical CSS. See "Settings of WP Rocket". |
| `includes/class-guardngin-page-css.php` | Reads the CSS of a page without a browser: the order of its files, and the widths on a phone. |
| `includes/class-guardngin-used-css.php` | Reduced CSS of WP Rocket: starts pages again that failed or that its queue has lost. |
| `includes/class-guardngin-login-keys.php` | Stops All-In-One Security from changing the login keys, and starts it again with Undo. |
| `includes/class-guardngin-parents.php` | Reads the `.htaccess` files above uploads: which rewrite rules would not work for uploads any more. |
| `includes/class-guardngin-words.php` | The words of a point on the screen, from `includes/words.json`. |
| `includes/class-guardngin-badge.php` | The Visor mark, and the badge under the login form. |
| `admin/class-guardngin-ui.php` | Menu, frame and parts of every page under GuardNgin. |
| `admin/class-guardngin-help.php` | The way to a person: "Need help?" on every page of GuardNgin, "Not sure? Ask us" in a point. The number for WhatsApp stands only here. |
| `admin/class-guardngin-board.php` | What the dashboard shows: the title with its ring, its places Overview, Recommendations and Images, and their groups. |
| `admin/class-guardngin-facts.php` | The long text of a check as facts with names, and without the tasks where the reader has none. |
| `admin/class-guardngin-history.php` | History: its places, filters and lines. |
| `admin/class-guardngin-admin.php`, `admin/tab-*.php` | The pages Dashboard and History, and what their buttons do. |
| `assets/pop.js` | The pop-up that asks before a button does something, and the panel of an area. No page uses a window of the browser for that. |
| `assets/ui.css` | Colours, sizes and parts for every page, all under the class `.gn`. `assets/admin.css` has only what the dashboard and History need. |
| `bin/` | Build, sign and publish a release. Not in the zip. |
| `tests/parts.txt`, `tests/known-*.txt` | The order of the code: its floors, and what breaks the four rules today (`test-arrows.php`, `test-doors.php`, `test-looks.php`). These lists may only get shorter. |
| `tests/` | `php tests/run.php`, or parts of it at the same time: `php tests/run.php pictures` (`third` and `fourth` need `second` before them). The part `loads` starts a fresh PHP with `guardngin.php` alone for each repair, timer and button: a class that nobody has loaded stops a website, and the other parts cannot see it. And the read-only run for a site without the plugin. |

A check returns items: `GuardNgin_Tools::item( id, status, title, detail, fix )`. The key `where` is added when the results are read.
Status: `ok`, `info`, `fix` (by itself, or one click when the fix is not automatic), `ask` (a person decides). The id never changes: history, events and the ignore list use it.
The title goes in an event and later into a report, so it has no user names, paths or personal data. Those belong in the detail.

`GuardNgin_Tools::tip( id, title, detail, say )` is a recommendation: it would change how a page looks or what it says.
It has its own row in the place "Recommendations" of the dashboard, with a sentence to send. Not a problem, not a thing to do, not an event.
A real bug (broken image, link, form, an error) stays a normal problem.
A tip can have a fix: then it has a button, and the sentence for the client stands beside it.

### Who can solve it

`GuardNgin_Tools::WHO` has the answer for every point: "you" (a person in wp-admin), "team" (we, the hosting company, who manages the domain, a developer) or "client". An id that is not in the list is for "you", so a new point can never get quiet by mistake. A check can say it itself with `who` in its item.

On the dashboard only "you" is a thing to do. Every other point stands under "Notice" and is not counted. An idea for the client stands under "Recommendations". No name of a company stands there, and no message for the hosting company: the reader can do nothing with them. So that the words fit, `GuardNgin_Facts::calm()` leaves out every sentence that asks for work ("Ask the hosting company ...", "Update the plugin ..."), and the fact "Needs". What it is stays, and so does a warning such as "Never delete these copies.". This is the one place for it: the checks write their texts as before. A WordPress version that is too old, a plugin that was closed, missing files of WordPress, an open log and a certificate that ends soon come first in the group. The command line and the data for reports keep everything: status and group as before, and `who`.

**The question before a point gets quiet: can an enquiry, an order, money or the backup be lost while nobody reads it?** Then it is not quiet, whoever solves it. Signs of a break-in, enquiries that get lost, open copies of a backup and a certificate with less than 7 days keep their group everywhere. `GuardNgin_Tools::LOUD` has the points of the hosting company that stay "To do". A check makes a point urgent with `now` in its item. `tests/test-loud.php` has one bad case for every quiet id that must still be loud, and a new quiet id without such a line fails by its name.

### A promise has an end

"GuardNgin does this by itself after the next check" is true for one round or two. At the end of each round of the timer `GuardNgin_Fixes::count_round()` counts the points that are still there although their fix is automatic (option `guardngin_fix_rounds`, id => rounds). After two, `judge()` adds `late` and `who` = team: another sentence, the reason of the last try, and a button. GuardNgin still tries it. The fixes in `GuardNgin_Fixes::DOORS` stay a thing to do, because something is open or an enquiry can get lost as long as they do not work. Gone once, a point begins at 0 again. Not counted: a round that a person started, a fix that a person took back, one that only a person starts now, one that is tried every night for a week, and a careful one in the round right after an update at daytime.

### Who solves a point

- GuardNgin does it by itself: no button, "GuardNgin does this by itself after the next check". While it waits (see below) it says why, and promises nothing for the next check.
- A button does it: the button is there, and nothing else is said.
- Nobody can do it here: under the title of a point in "Needs you now" and "To do" stands "For the hosting" or "For the domain" (`GuardNgin_Board::CAN`, from `GuardNgin_Tools::WHERE`). What a person solves in WordPress or on the website says nothing: it would be the same line under nearly every title. A notice does not say whose work it is, as before. A later version is never named.

### When the website breaks off by itself

A website with too little memory answers some visits with an error and others not. Then the test of a repair says nothing. `GuardNgin_Breaks` knows that, in one option (`guardngin_breaks`) for the whole website:

- Before the first repair of a round that tests the website or empties its page cache, the home page is asked two times, past the cache, and four times when the log has a full memory in the last day. An error of the server = all of these repairs wait, and their points say so. The answer counts for 10 minutes (good) or 30 minutes (bad), so there are no questions for each repair. Repairs in `FREE` do not wait. A new automatic fix waits until somebody writes it there, and `tests/test-breaks.php` asks for a decision.
- After a repair that failed while the website gave an error: the change is out already, and the website is asked up to four times without it. Still an error, or a full memory in the log since then = the repair was not the reason. There is no stop for 90 days, and the line in History says it. It is tried in the next two nights. When the third try fails too (`TRIES`) it counts as failed, 90 days, and is a point for a person: the website can break off and refuse the change as well. When the reason of the errors goes away (more memory), there is one more try.
- A check that gets an error 500 itself calls it "The website broke off" and not "a firewall", when something else says so too: another address with such an error in this request, the home page in the last half hour, or a full memory in the log of this minute (`GuardNgin_Breaks::is_itself()`). 503 alone does not count: a service in front of the website gives it too.
- No answer at all is not "breaks off": the server can forbid questions to itself. Then the repair says itself what it needs.
- What gives a page more memory (`FIRST`) is done before everything else and never waits. When it has worked, or when the point about the memory is gone for another reason, all that waited is tried in the same round.
- After a week of waiting the point is one for our team.
- The update to 1.5.5 frees what an older version switched off for 90 days because of such an error (`GuardNgin_Breaks::upgrade()`). The same error can also say that the server does not take the change. So these are tried at once only when the log has a full memory or the point about the memory is open. Otherwise they wait for the night (`night`), because visitors get that error again during the test.
- An error past the page cache, and then the page opens: that is a saved page only when it is the same once more (`GuardNgin_Over::once_more()`). Otherwise the website breaks off now and then, and the point says so. No answer, as from a slow website, is neither: nobody knows.

### When pages are slow

A page that no cache has saved can need 15 seconds on a real website, and a request of GuardNgin lives 26. `GuardNgin_Pace` remembers how long the last nine of these pages took (option `guardngin_pace`), measured in `GuardNgin_Tools::get()`.

- `need()`: twice the usual time, at least 12 and at most 20 seconds. So much must be left before a question of a test begins. With less the repair gives back `fresh` (nothing was changed, the next request begins with it) or goes on in its next step. `patience()` is the limit of one question: all the time that the request has when pages take long or nobody knows it, because it is asked only once. Use these in a new repair, never a number of seconds. A file that the server sends itself needs no more than 5. When only one page of a request can be slow, its question gets `MOST` at once: an answer of 20 seconds was seen on a real website.
- With less than the usual time left no page is asked at all (`is_late()`): a question that is cut off says nothing, and the website works for nobody.
- No answer in that time is "nobody knows", never "it does not work". The change goes back, and nobody asks again in this round, because WordPress still works on the page that nobody waits for. The next night tries it, for a week, and then it is for a person. A repair says it with `unsure`. An error, half a page or another content is an answer: then the usual days count.
- After every question the website rests for as long as its answer took, also between two requests (option `guardngin_rest`): `GuardNgin_Tools::get()` does it, and `GuardNgin_Pace::ask()` for a question of another kind, such as a form that is sent. Never ask the own website in another way, and never two addresses at once. What does not fit before a question, because the question needs the time itself, comes after it. A new request begins with the rest that is open (`settle()`), before its clock starts.
- No request sleeps longer than 3 seconds (`HOLD`), because a plan of a hosting has 2 or 3 places for PHP. With a longer rest the request ends: the next part is planned for the time when the rest is over, and after a breath of 3 seconds the website calls its own timer, which looks again and does nothing else while the rest goes on. Without a loopback the next visitor or the timer of the hosting starts the part. The command line takes the whole rest.
- `guardngin_rest` is written once per page of a timed round, and after every other question that took a second or more.
- A question without a limit of its own gets 12 seconds, and on a slow website as long as the request has the time (`usual_limit()`).
- After a question without an answer the rest is never shorter, also for a person.
- A change must not wait for its first question: `ready()` takes the rest before it. A rule whose test must be in one request takes all its rests after the test (`together()`). The public name does so too, and on a slow website it opens only as many pages before and after the change as its request has the time for, the home page always. How long they take at this moment counts for that, not only what is usual.
- With a change in place its test goes on at once: a long rest does not put the next step off (`GuardNgin_Steps::step()`), and the rests come after it. The same while an update has closed the website (`GuardNgin_Pace::closed()`, from `GuardNgin_Window::open()` to its end).
- A timer of its own that asks the website begins with `settle()`, and plans itself again when the rest is a long one. That is no try. A deletion does not call itself again for that before 20 seconds.
- A person in front of the screen waits 3 seconds at most between two questions. When the pages need 5 seconds or less, it is only a quarter of the answer (`SHARE`). After one without an answer, or when the timer has just asked a long one, the page of the person waits and asks again (`busy`), and no place on the server is taken.
- When two pages in a row need more than twice as long as the first ones of the round, or one gives no answer, or the website answers slower than usual after a part of a round, the round rests for 1, 2, 5 and then 10 minutes (`GuardNgin_Schedule::RESTS`). A good answer begins again with 1.
- "During class fetch: Uncaught  in" in the log of PHP is a request that something ended (`exit`) while a class was loaded, and no error of the code. Up to five in a day do not count, see `GuardNgin_Check_Errors::LEFT`.
- What an older version stopped because of such a test is tried once more after the update that brings this, see `GuardNgin_Schedule::upgrade()`.
- The same point twice without an answer is one line in History, as long as the words are the same. Other words are news.
- One error of the home page is a moment, and no closed website: `security-home-page` comes only when it never opened, after three errors or two questions without an answer.

A repair that opens pages before and after it changes a setting does it in steps (`GuardNgin_Steps`, as the `.htaccess` ones): `GuardNgin_Htaccess::work()` around it, `GuardNgin_Steps::ask()` for each page, and `GuardNgin_Steps::change()` for the change. Everything that the next request must not see in another way is a step too, such as the list of pages. Between two requests the change is there without a proof, and its old value stands in its line of the log (`open`):

- The next request comes at once, because GuardNgin calls the timer itself. No visitor is needed.
- When PHP is killed in the middle, the steps end. The next request that reaches WordPress after 90 seconds tests the change in one piece, three times at most, and then puts the old value back without a test (`GuardNgin_Fixes::finish_open()`).
- When the next step does not come for 5 minutes, the same happens. "Reaches WordPress" is a visitor whose page is not saved, a form, a robot, or the timer of the hosting. When nobody at all comes, nothing of GuardNgin runs, and nobody sees the change either, apart from pages that were saved in between.
- When GuardNgin is updated or switched off between two steps, the old value is back at once.
- When the requests come more than 2 minutes apart, the change does not begin.

### The saved pages go once in a round

Every time the page cache is emptied, the website makes all its pages again. So in a round a repair that changes what visitors get only leaves a mark (`GuardNgin_Once`, the timer `guardngin_pages_due`), and the cache is emptied one time when no repair is left, before the checks that follow. When nobody comes to the end of the round, the timer does it after 20 minutes. Its own test opens pages past the cache, so it needs no empty cache. While the website breaks off by itself the saved pages stay, and the next round or the next day does it. After three days (`MOST`) they go all the same: a website that breaks off every day would never show its repairs.

At once, as before: login keys have changed (forms in saved pages would not work), the move to https (its test opens saved pages too), everything that a person starts, and `GuardNgin_Once::LAST`, which deletes files that saved pages name or changes a setting of WP Rocket. Those run last in a round, so that this is the one time for all. Do not call `rocket_clean_domain()` in a new repair: call `GuardNgin_Output::fresh()`.

### What is over

Before GuardNgin warns, it looks whether it still happens.

- **PHP errors** (`GuardNgin_Over`). GuardNgin looks as a visitor who is not logged in and sends nothing. It does not see what stops for a member, in a cart or in a form. So pages that open prove little, and only time does: an error is over when it did not come back for 26 hours, or for one and a half times its longest pause when that is more. After its file was changed, updated or deleted one hour is enough, with the same rule for the pause. Until then it is a notice, "The file was changed after the last error. GuardNgin looks for one hour if it comes back", and "To do" again when it does. Errors in the minutes of an update belong to that update and are over 10 minutes after it. When GuardNgin has given PHP more memory and has tested it, every "Allowed memory size" with a smaller memory from before that is over at once. One that comes after it is another error. The home page, admin-ajax and the REST API must open too, and `wp-cron.php` for an error of the timer. Over = a notice with its date, gone after 7 days.
  - New lines since the last look or in the last hour: "To do", "The website still breaks off for some visitors". Quiet for some hours, but not long enough: a line for our team.
  - "Needs you now" (`errors-php-now`): visitors get an error page, the REST API or admin-ajax answers with an error (what visitors send gets lost), pages open only from the page cache, a page gives an error now and then, or it happened 5 times or more in the last hour.
  - An error that comes once a week or every 100 hours: "To do", "The website breaks off from time to time", until one and a half pauses are over, also when its last line is older than 7 days. Only pauses of up to 35 days count: two errors with 50 days between them are two single errors. The log is read back for 90 days. Many servers make a new log every day, so the option `guardngin_stops` keeps the last 5 different days of each error for 90 days, 50 errors at most: a sign made from its words, the kind of request, and the file when it is one of WordPress, a plugin or a theme. Never the text. Errors in the minutes of an update are not kept.
  - Something that a visitor sent (`sent` in `GuardNgin_Over::place()`): "To do" from the first time on, for 7 days or until the file is changed, because a question or an order can be lost. The log shows it for admin-ajax, admin-post, the REST API and a comment, and for a page only when the list of calls has Contact Form 7 taking a form, the forms of WooCommerce, or an email that goes out. Every other page: nobody knows whether something was sent, so the rule above counts.
  - A log that cannot be read is never "over". New rights for a file are no repair, and a change in the same second as the last error is none either.
- **Missing images and links** (`GuardNgin_Named`). Redirection keeps a line for 30 days. GuardNgin opens the address and every page that visitors came from. Nobody names it any more: a notice, gone 7 days after the last visit. Asked for again more than an hour after that: open again, because a script or the styles make the address.
- **Failed emails.** An email to the same address that went out later: a notice, "2 emails did not arrive. Emails work again since ...". Nobody sends them again, and the point says so. When one of them can be a question or an order (a visitor was there, or it came from a plugin for forms, orders or bookings), it stays "To do". The email of an enquiry is only over when Form Vault has the enquiry.
- **Emails without a receiver** (`maillog-nobody`). A plugin sends a report and nobody typed in an address: information, with the name of the plugin from the call stack. Not when a visitor was there or the plugin is one for forms, orders or bookings: that can be an enquiry that gets lost.
- **Enquiries that nobody got** (`GuardNgin_Way::again()`). A form or a form test sent its email after the newest of them, and nothing failed since: "To do", with "The email works again since <day>". Otherwise "Needs you now", also when a test was refused after that. When the address of the client was refused, a test proves nothing, because it goes to another address.
- **Every open point** (`GuardNgin_Again`) is looked at again about every hour (`guardngin_again`), and when somebody opens the dashboard and the answer is older than 10 minutes. Only cheap steps (`GuardNgin_Again::STEPS`). The known holes too, when GuardNgin updated something after their last check: a closed one is a notice, so nothing else would take it away before the next night. A heavy step has its turn when one of the files or pages in `seen` has changed. A step can ask `GuardNgin_Again::$now` and look only at what it has found. A calm point that waits for something says so with `waits` (`GuardNgin_Runner::waiting()`): always, until there is another backup, or from a day on. It is looked at here too when its step is cheap, and every night when it is not. This is no watch: it only looks whether an open point is still there. Something new is found by the round of the night. So a website whose space gets full at noon hears of it the next morning, and from then on the space is looked at every hour until there is enough again.
- **A new administration email that nobody has confirmed**: for 3 days a question to the client, then "To do". WordPress writes to the old address until then, and that mailbox can be gone. `guardngin_waiting` keeps a sign of it and the day, not the address.

### Changes of the finished page

`GuardNgin_Output` changes only what visitors get, never a page or a setting of the client, and before a page cache saves it. Off = everything as before, also in saved pages. When something is odd (no `</html>`, a feed, a file, PHP runs out of memory for the search) the page goes out as it was made. Only a whole page is changed: behind a byte order mark, white space and comments it begins with an HTML doctype or `<html>`. So JSON, XML and parts of a page that a plugin sends as `text/html` stay as they are.

- `https-files`, by itself: an address of this website with `http://` in `src`, `srcset`, `href` of styles, `poster` and `url()` becomes `https://`, only when the same file opens with https, and only on a website that is on https. Text, scripts and links to pages stay. Addresses of others are a notice.
- `still-start`, by a click: the first section of the home page in Divi appears at once.
- `videos-later`, by a click: a video that does not play by itself is loaded when somebody plays it.
- `access-help` (1.5.2), by itself: see below.
- `robot-off` (1.5.2), by itself: see below.
- Not covered: `http://` inside the style files that Divi keeps in `et-cache`.

**Larger letters, and names for screen readers** (`GuardNgin_Output_Access`). Nobody sees a difference, so there is no point for it, only the line in History with Undo. The step `content.help` opens the home page and one page of up to four kinds, and turns it on when one of them needs it.

- The line `viewport`: `user-scalable=no` and `maximum-scale` under 5 go. On a page that is wider than the screen, `user-scalable=no` also kept the page from getting smaller, and a fixed menu as wide as the screen. So `minimum-scale`, with the size at the start, comes in its place. A line that is not clear stays: another word, a fixed width, two words of the same kind.
- An iPhone makes the page larger by itself when somebody taps a field with letters under 16 px, unless the line forbids it. For two fingers it ignores the line. So a small script behind the line puts the old words back, only on iPhone and iPad. WP Rocket leaves it where it is (`rocket_delay_js_exclusions`, `rocket_excluded_inline_js_content`). A website with a `Content-Security-Policy` that forbids such a script keeps its line: then the value of the switch is 2.
- `role="main"` on `<div id="main-content">`, when it is there once and the page has no main part.
- Names: the two buttons of the search of Divi, the sum in a form of Divi (`aria-labelledby` to the question beside it, because Divi writes new numbers there after a wrong answer), and links to known networks that show only an image or an icon. "Search" and "Close search" only on a page in English.
- The page is read once with one pattern, and only the places that change are written. A comment, script, style or field without its end: the page goes out as it came. 500 KB: 2 to 3 ms, 13 ms where the server has switched off `pcre.jit`.

**The spam check of Google that no form uses** (`GuardNgin_Output_Robot`). Divi loads reCAPTCHA on every page with a form as soon as a key is saved, also when every form has the sum of Divi.

- It goes on only when a key is saved, a page loads it, and no text of a post (pages, Theme Builder, library), no widget and no preset has `use_spam_service` with anything but "off". A form of Divi 5 with any word about spam counts as "not clear".
- On every page that is made, the HTML of the forms decides: with the class `et_pb_recaptcha_enabled`, which the script of Divi looks for, the script stays. So a form that was found nowhere works too.
- When something with the check turned on is saved, the switch goes off at once, with the saved pages, and History says so. The next round looks again.
- Only the script of Divi is left out (`wp_dequeue_script`). It stays known, and Contact Form 7 has one of its own.

### After a plugin has gone (1.5.2)

`GuardNgin_Output_Gone`: 3 minutes after a plugin was switched off or deleted, GuardNgin empties the saved pages of WP Rocket, once for several plugins and not twice in 10 minutes. Then WP Rocket's notice about it goes, for every administrator. Not for GuardNgin itself, WP Rocket itself, and the plugins in `INSIDE`, which write nothing into a page. While WordPress updates something it waits. When all pages are emptied in another way before that, the timer goes.

- At most 3 times in 24 hours, and the same plugin once in 24 hours, or again when it was on for at least an hour in between. Otherwise a program that switches a plugin off and on would empty everything all day.
- What is not done because of that stays for a person: WP Rocket's notice with its button. WP Rocket shows it again only to the person who switched the plugin, and GuardNgin had closed it for every administrator. So GuardNgin opens it again for all of them, once until the next emptying.
- A plugin that is deleted after it was off for some time needs nothing: no page has it any more.
- The record is the option `guardngin_gone_at`. What is older than 24 hours does not count, and the round deletes an empty one.

## The dashboard

It has three places and the page Redirects, in a menu at the side (`GuardNgin_Board::side()`) with the code of the one in History (`GuardNgin_UI::side()`). On a phone they are one line on top, and "Recommendations" is "Ideas" there, so that all four fit.

- **Overview**: one title with the number of things to do, never a score, with the last and the next check under it. Then "Needs you now", "To do", "Notice" and "All areas". A group without anything in it is not there.
- **Recommendations**: every idea for the client in its own row (status `tip`, or a point with `who` = client). The menu has their number. They are no work that is open: "All caught up!" can stand, and they are never counted.
- **Images**, with the title "Image Optimization": what the small copies save, how far the work is, and the button to do the rest at once. An image point that somebody has to solve stands in the overview too.
- **Redirects** is a page of its own, with its own address and its line in the menu of WordPress. It shows the same menu, and has no tab at the top. Its number says how many things are to do there. They stand in the overview too.

The place is in the address (`&place=recommendations`), so reload, the back button and a link work. `#idea-<id>` behind it opens that row. Points with the same words are one thing. What GuardNgin does by itself is no thing to do: it says "GuardNgin is on it", under "Notice".

- A row has one sentence and one button or an arrow. Everything else is behind the arrow: facts with names, then sentences, then "Ignore".
- "All areas" is a table with one row for each area: a drawing, the name, and one word with a sign ("Good", "To do", "Notice", "Partly checked", "Not finished"). A row opens the area in a panel.
- The reader may be a person of the client. So no sentence speaks about "the client", only the place Recommendations does. The data and the command line keep their words, `GuardNgin_Words::PLAIN` changes them for the screen.
- The word is "image". The titles of the checks still say "picture": an ignored point is known by its title, and so are its words. `GuardNgin_Words::IMAGE` changes whole parts of our own sentences on the screen and in the table of the command line, never the single word, because a page or a plugin can have it in its name. `--format=json` and the reports have the title as it is saved. `tests/test-image.php` finds a sentence that was forgotten.

- First comes a sign of a break-in, then a website that may be closed, then what is urgent for another reason: a form that does not send, a known security hole, an old backup that anybody can download.
- "All caught up!" with the face stands there only when nothing is to do and every check could look. Notices do not change that, with one exception: as long as a known security hole is open (`updates-hole-*`), also one that GuardNgin closes by itself, it is "Nothing to do" with the clock. When nobody knows about a part, it is "Nothing to do" with a clock, and the line under it names the part. The rule is `is_dark()` in one place: a check that got no answer, one that did not finish, and every row of the word list with that meaning (`dark` in `words.json`, from `GN_DARK` in `tests/make-words.php`). `tests/test-look2.php` goes through all rows and fails when one of them lets the face smile. An ignored sign of a break-in, or another ignored point that needs somebody now, is named in the title. An area is not fine when one of its points is ignored, and "Break-in check" not when any area has a sign of a break-in.
- After an update of GuardNgin the kept results are from the version before (`version` in a result is missing or another one). A complete round starts 1 to 3 minutes after the update, in the usual pieces. As long as a module has no result of this version the first sentence says that the complete check is still to come, also with things to do, and without them it is "Nothing to do". A module that this round did not do is "1 check did not run" after it.
- A check that a person started and that broke off, without the server knowing it: the browser remembers it until the next round. Nothing is called good then: an area says "Was good", the good news is hidden, and without a thing to do the title is "Please check again".
- Every button that changes something asks in a pop-up of GuardNgin first, with one question, what happens, and whether there is Undo. The keyboard begins at the button that does it. Where something is deleted, or there is no Undo, it begins at "Cancel" (`care`). The questions are in `GN_ASKS`, and a fix without one fails in the tests.
- **History** has places at the side (Everything, Fixes, Website changes, Activity log, Checks, Emails), and above the lines the filters of that place and the time. All of them are in the address, so they work without JavaScript, and a link leads to the same view.
- The **Activity log** says who logged in and who changed what: content, media that was deleted, plugins, themes, users, menus, widgets, settings, an export. Only people who can work in wp-admin, never a visitor or a customer of a shop. It has names, never a value: no password, no text of a page, no email address. What GuardNgin does itself stands in the other places. `GuardNgin_Activity` has the names of the hooks and is loaded always, but none of them runs when a visitor opens a page. `GuardNgin_Noted` makes the lines, and `GuardNgin_Activities` has the table `guardngin_activity`: one write at the end of a request, and the number of a line only grows. No button empties it, and "Erase Personal Data" of WordPress takes out names, never lines.
- "Maintenance" in the Activity log is an account whose email address is at the domain of the "Author URI" in `guardngin.php`, and that a person has confirmed on the dashboard. It is written with the line, so it does not change later. A wrong password is nobody's work, whoever's account it was for. Work that the website does in the background with somebody's cookie (Action Scheduler) is WordPress' own.
- How long History stays: fixes and changes a year, what a check said, emails and internet addresses 90 days.
- A redirect that a person deletes, switches off or on, or changes is one line in History: the old address, the new one, and who did it. Several at once are one line. Before deleting, our pop-up asks. What GuardNgin itself changes there has its own lines.
- An administrator that nobody knows and changes from outside WordPress have no "Ignore". Their buttons are "I know this person" and "It is all right".

### What a check could not look at

A check that got no answer has found nothing, neither good nor bad. It says so in its item, with one field:

```php
$t::item( 'files-core', 'info', 'WordPress files could not be compared', 'Why.' ) + array( 'unknown' => 'try' );
```

- `try`: it can work the next time. The runner keeps the first day in `since`, and the next nights try that step again. The days belong to the step: another id, or a check that stopped in between, does not start them again. The dashboard says "Nothing to do", not "All caught up!", and what could not be checked. After 7 days it is a notice too. In "Break-in check" it is a point under "To do" after 2. A good answer has no such field, so it ends by itself.
- `never`: nobody can look here, for example into the files of a paid plugin. "All caught up!" can stand. The area says "Good, 1 not checked", and its panel has the sentence.
- A check does not have to say it itself. It reads folders, files, tables and other servers with `GuardNgin_Sight` or `GuardNgin_Tools`. They remember what gave no answer, and `GuardNgin_Runner::step()` puts the field on the step. A step may also stop with a `RuntimeException` when it gets no answer: the page then says what could not be read. Every other error is "A part of this check did not finish".
- A website has tens of thousands of files, and the disk of a busy server answers slowly. `GuardNgin_Tools::walk()` asks it once for each file and gives the answer to the check as the second argument. A check looks at the name first, and asks the disk only when the name matters. `tests/test-sight.php` counts these questions.
- `tests/test-sight.php` runs every step of every module without an answer from outside, with every folder and file closed, and with every query failing. A step may say `ok` there only when it stands in the list of that test, with the reason. The same test fails when a check reads a file in another way. It also collects every function of PHP that the checks and the classes for Form Vault call directly: each one needs a reason in the list `sight_direct()`, all others are asked with `GuardNgin_Sight::ask()`.
- `tests/test-truth.php` fails when a title says "could not", "cannot", "not checked", "not read" and has no such field.

**A file in mu-plugins that a known plugin writes is no sign, as long as it is exactly that** (`GuardNgin_Check_Security::written()`, `WRITTEN`): all of its code, without comments and spaces, must be the code that the plugin writes, and it must have the name that the plugin gives it. One line more, and it is a sign. The plugin is gone and its file stayed: a rest that does nothing. When a plugin writes another text in a new version, its new code comes into `WRITTEN` too.

**A `php.ini` or `.user.ini` in a folder of the website that opens what the hosting company has closed is a sign** (`GuardNgin_Check_Security::opened()`): "NONE", "Off" or nothing behind `disable_functions` or `open_basedir`, or a function such as `exec` as if it were a setting. One file that only has an empty line is a notice for our team (`security-php-look`), because most times nobody meant anything by it. It is a sign together with something else (`is_odd()`): another owner than WordPress (not the server itself), more than a day newer than every PHP file beside it, in more than one folder, or when the hosting company closes such functions here. The point says what is in the file, its day, and if PHP reads it at all (`reads()`). Looked at are the folders of WordPress, and every plugin, theme and folder in uploads, one level deep. Nothing is deleted.

**A sign of a break-in stays until a positive answer.** It goes only when its step came to its end, could look at everything, and does not name it any more, or as something that is fine (`GuardNgin_Runner::gaps()`). Who reads the reports of a website has to judge the same: a sign is over only in a report that has nothing under its id, also not with a harmless title, after its part of the check ran again. The row says "Seen on 3 November. GuardNgin could not look again since."

- Results that are older than 8 days, and a round that did not finish, are points under "To do".

### Words

The checks keep their technical titles: on the command line, in the events and in reports. The page shows them behind the arrow, and in front of them the words of `includes/words.json`: what is wrong for the visitor, what it means, at most 5 steps.

- Nobody writes that file by hand. `php tests/make-words.php <words.md>` makes it from the word list of the brand, which is not in this repository. `GUARDNGIN_WORDS=<words.md> php tests/run.php` compares both. A text with a number needs its form for 1 in the last table of the list, otherwise nothing is made.
- Private words must not be in this public repository, and the list of them neither: `GUARDNGIN_PRIVATE_WORDS=<file> php tests/run.php`. Without these two files the tests say SKIPPED.
- One id can have more rows, told apart by the title of the point: `house-visitor-files (open)`. A title that no row knows is never guessed when the row is only for a special case.
- An id without words is shown with its own title and the first sentence of its detail. Now every id has words, and the test `words: without words` finds a new one without them.

### The way to a person

`admin/class-guardngin-help.php` makes two links to a chat on WhatsApp: the button "Need help?" in the corner of every page of GuardNgin, and "Not sure? Ask us" in a point.

- No company has its name on the screen: the reader may be the client. Where a person is needed, the step is "Press **Need help?** and tell us.", and "now" stands in it for a sign of a break-in. `gn_us()` in `tests/make-words.php` makes these steps, and the word list of the brand stays as it is, because our team reads that one outside of WordPress. Sentences in the code say "our team" or "Need help?". What older versions have saved is shown in the new words, see `GuardNgin_Words::PLAIN`. The test part `help` goes through every text.
- The message has the address of the website in it and, from a point, the title that the person sees. Never who is logged in, an email address or a version.
- Nothing is loaded from WhatsApp. The drawing is an SVG in the plugin. Both links work without JavaScript.
- `GuardNgin_Help::WHATSAPP` is the only place of the number. Empty: no button and no link, and then the steps need other words.
- The button is never in the way: `assets/pop.js` hides it while a button, a link or a field of the page is under it. For somebody who comes to it with the keyboard it is there. It is away behind a pop-up, on a phone also during a short message. At the end of every page is room for it.

### A page from other code

```php
add_action( 'init', function () {
	if ( is_callable( array( 'GuardNgin_UI', 'add' ) ) ) {
		GuardNgin_UI::add( 'letters', array(
			'title' => 'Letters',
			'cap'   => 'manage_options',
			'slug'  => 'my-letters',         // Without it: a tab of the GuardNgin page.
			'count' => 'my_open_letters',    // A number for the badge, or leave it out.
			'show'  => 'my_letters_page',    // Prints what is inside the frame.
			'in'    => 'dashboard',          // Only for a page that stands in the menu at the side of this one and prints that menu itself: no tab at the top.
		) );
	}
} );
```

It gets the header with the mark, the tabs, the width of the page and "Need help?" in the corner. It stands in the menu of WordPress under GuardNgin too. So does a page without a `slug`, which is a tab. Rows, buttons, badges, folded areas and notices are the classes in `assets/ui.css`.

## Clean-up after removed plugins

`GuardNgin_Clean*`. `GuardNgin_Clean_List` has the names of tables, settings, timed jobs and folders of 25 plugins, measured with the real plugins from wordpress.org. What is not in the list is only shown.

An open sign of a break-in stops all of it. The sentence names the sign, and the point has a link to it (`stop` = its id, `GuardNgin_Clean_Proof::sign()`).

1. **Proof**: no folder of the plugin or its family is there, no plugin (also none that is switched off), theme, loader or saved snippet names what is left in its code (a file with another ending, such as `.module` or `.class`, counts when there is PHP in it), no page, widget or page builder has one of its short codes or blocks (`shows` in the list, unless another plugin answers it now), the option `guardngin_cache_old` does not name the plugin (then Undo of the change to WP Rocket still needs its rests), every file of code could be read (`GuardNgin_Clean_List::MENTIONS` has the plugins that only name it, for example UpdraftPlus in its list of tables to skip), and there is no open sign of a break-in.
2. **Copy** in the table `<prefix>guardngin_copy`: packed, read back, compared with SHA-256 of every packet, and again with the original before the end. Limits: 200 MB of rows and 50 MB packed for one plugin, 150 MB for all. What is larger stays, and the point tells it to the team: GuardNgin deletes only what it has copied itself and can bring back.
3. **Aside**: tables and folders get another name, settings go. GuardNgin compares again and tests the website. When something is not as before, or somebody wrote into a table meanwhile, everything goes back. Right before the settings go, and once more before the last step, GuardNgin asks again if the plugin is still gone. It is back, or nobody can look: everything goes back. Right before the last step every part must still be in the copy. Is one missing, everything goes back too.
4. **Delete**, and one line in History. It counts only what really went, and says "tested" only when a page was opened after it. The copy goes after 30 days.

**The copy knows its own age.** Beside it, in the same table, is a note (`thing` = 1000000): the whole job, and in `n` the time from which its 30 days count. It is written and read back before anything is moved, before the first table is deleted, and at the end. A copy goes only when the note and the list `guardngin_clean_jobs` both say that its days are over, in two looks at least a day apart (`seen` in the job): the clock of a server can be wrong for a moment. An option that the database did not give looks like an empty list, so GuardNgin asks for the list in a way that always has an answer. No answer: nothing is deleted. The list is gone: the job comes back out of the note, Undo works, and nothing is deleted in that request. The list is an old one, because somebody brought back only the table of settings: before every step `settle()` reads the note, and the note wins. Says it `gone` or `done`, no step before the last one runs any more, so nothing is written over the only copy. One limit: when the old table of settings comes back during the last step, the clean-up comes to its end, but a setting of the plugin that came back with that table stays. A copy without a note (made by 1.5.3 or older, and its list is gone too), or with one that nobody can read, stays 30 days from the day when GuardNgin finds it, and so does what is still moved aside for it. The point `house-copies-kept` shows such copies to the team, with their last day, and also one that should be gone and is not.

**Something disappears, or is made again, during the clean-up.** What GuardNgin has moved aside goes back to its place, with settings and timed jobs. What somebody else deleted stays in the copy for 30 days. Did somebody delete the copy or a part of it, what is aside goes back, and History says how many settings and timed jobs are missing. What somebody made again is never written over: the one from before stays aside (`<prefix>guardngin_old_...` or `wp-content/guardngin/clean/old-...`) for 30 days, and a setting or a timed job from before stays in the copy. History and `house-copies-kept` name them. A timed job that WordPress only ran meanwhile is the same one, and is not put back a second time. From the first deleted table on (`gone` in the job) it only goes forward, and Undo brings everything back. One exception: the copy or a part of it disappears while it deletes. Right before each thing goes, and once more at the end, every part of it must be in the copy. Is one missing, what is still aside goes back (`gone` is false from then on, in the note too), and what is left of the copy stays for 30 days: for the things that are deleted already it is the only one. History names them, and those that have no complete copy any more.

**The watch hears of every move** (`GuardNgin_Watch::moves()` and `turns()`), right before it, also when something comes back: Undo, a page that does not open any more, a kill in the middle. WordPress has no hook for a folder that is moved, and switching on and off is silent here. Without this the next check says "Changes made outside WordPress" about our own work, and nothing is deleted until a person answers. Only this one name is explained. The loader of ManageWP in mu-plugins may come back only as the last look knew it (`sum` in the job). The list of jobs is in the database, so the watch hears only of what has a seal from the time when the job was made (`seal()`, with the keys of wp-config.php and the key of the job): a changed folder, sum, `on` or `plugins` is reported. A job from before 1.5.12 has no seals: of that one only the loader is known, when it has exactly the code that ManageWP writes, and only until 2027-02-15 (`NO_SEALS`): then the last copy of such a job is gone. When PHP is killed before the move, the next request takes the word back (`unsay()`). One more field: `$job['seals'][] = GuardNgin_Clean::seal( $key, '<field>', $value )` when it is written down, and `GuardNgin_Clean::fits( $job, '<field>', $value )` before it is used. Never for a field that changes with every step. The watch does not know themes and the files inside a plugin: the check of the files compares those.

**Somebody else may use it**: another website with the same database, or a shared folder. Something that was written later than one day after the plugin went can be that, or the website was moved to another server and all times are new. Nobody can tell these two apart. So the point names it with its day and asks "Is it still installed somewhere that uses this database? Then do not delete it.", with a button: a person decides. Until then nothing of this plugin goes by itself, its settings and timed jobs neither. For a table the time is `UPDATE_TIME` of the database, for a folder the newest file in it. InnoDB forgets that time when the database starts again. Then the same question is asked, once for the whole plugin, and the point says that the time is not known. The database does not answer at all: nothing goes by itself until it does.

**The website was moved**: a job has whole paths of folders in it. Before every step `at_home()` puts the folders of this website in their place, so GuardNgin never writes into the old path, which can belong to another website now. Do the tables have another prefix than the job, GuardNgin stops, touches nothing, and keeps what it has for 30 days.

**Network**: a plugin that was on for the whole network comes back for the whole network. Old enquiries are not offered in a network, and an old form plugin is never switched off for other websites. All websites have the folder `wp-content/guardngin/clean` together, so each one counts only what it knows from its own list, its own copies or its own tables that are aside.

Every step can be killed. The lock of the dead request ends after 90 seconds at most (`GuardNgin_Lock`), and the first run of the timer `guardngin_clean_work` after that goes on.

After Undo everything stays, also at night. Only a clean-up that worked ends that, not a click that was refused. When GuardNgin is switched off in the middle, everything goes back first.

By itself, at night, whoever removed the plugin: tables, settings, timed jobs and folders of a plugin of the list that is gone. Settings and timed jobs alone rest for a day when something changed in the plugins folder in the last day. As soon as a table or a folder is part of it, all of it waits for 7 days after GuardNgin saw for the first time that the plugin is gone, and for 7 days after the last write since then: another website can use the same database or the same folder. For a table without a time in the database (InnoDB forgets it at each start) GuardNgin keeps the number of rows and the next number in `guardngin_clean_prints` and compares them after 7 days. While there is an open sign of a break-in all of it stays, because logs can be a proof. Folders of `SAFE` stay when a PHP file in them does something. Names in `VISITORS` (uploads of form plugins, shops, members, backups) always win: no rule takes such a folder, what is below it or what it is in. Unknown folders are only named.

ManageWP: the plugin, its loader, timed jobs and settings go by themselves at night, on every website. `GuardNgin_Goes_Backup::worker_kept()` is the only place that says no. First UpdraftPlus has to make a backup every week (`GuardNgin_Goes_Backup` sets that, and only that), and there has to be a complete one that is younger than 8 days and newer than the plugin. A click obeys the same rule. "Keep ManageWP", Undo and "Ignore" end it for ever, and in a network it never goes by itself. Its keys are deleted and are in no copy, so after Undo the website must be connected again.

`tests/clean-trial.php` runs every step on a trial website at 127.0.0.1 and kills PHP at a place with a name.

## What goes by itself

`GuardNgin_Goes*`. The same clean-up as above, with the same copy, test and Undo, and here the plugin or theme itself goes too. There is no second way of deleting. WordPress never runs the uninstall of the plugin, because then its settings would be gone before they are in a copy.

| What | When |
|---|---|
| File managers in wp-admin, also one that is switched on | The next night. With their tables, settings, timed jobs and own folders in uploads |
| A plugin that is switched off | The same day. Only its folder |
| A plugin that is switched on and that nobody needs (`UNNEEDED`) | The same day, when no page, widget, menu or other code uses it. Everything else on the list "better removed" only asks |
| WP Sitemap Page | The same day, with its page (`GuardNgin_Goes_Page`): a page that shows nothing but the list becomes a draft, its address leads to the home page, and the links to it go. One Undo for all of it. The page has more on it, a password, pages below it or a place in the settings: GuardNgin asks, and only the page can change that, no button and no `--yes` |
| A theme that nobody uses | The same day. Never the active one, its parent, the newest default theme, or the parent of a theme that is still here |
| The old plugin Redirection | When GuardNgin took its list over, and every address that was tested is right. Its lists of visits have data of visitors and are not in the copy |
| ManageWP | See above |

- **Never**: security plugins, by folder and by name (`SECURITY`, `SOUNDS`), plugins with enquiries, GuardNgin, UpdraftPlus, and a folder of which a part is in use.
- **24 hours**: what was not in use before GuardNgin came goes the same day. What somebody switched off, put here, updated or used as the theme of this website in the last 24 hours waits until they are over. Plugins: the list of WordPress (`recently_activated`), the events of GuardNgin, and the newest time of the folder and its main files. Themes: the hook `switch_theme`, the time that WordPress keeps with the widgets in `theme_mods_<theme>`, and the same times of the files. Nobody can read how old the files are: it waits. Nobody knows when a theme was replaced: it goes the same day. GuardNgin looks once a day and keeps what it saw in the option `guardngin_goes`. What is new in that list, a gap of 4 days or a clock that goes back: the 24 hours begin then. After a move of the whole website all files are new, so everything waits a day.
- **A new website**: the first check lets UpdraftPlus make the backup, when there is no fresh one. Nothing goes before it is complete and can be opened. The points say already then what goes, each with its "Keep".
- **Right before**: no sign of a break-in, a complete backup that is younger than 8 days and newer than the last change of the folder, nobody uses it, no file in the folder that came later than the plugin, and two good answers of every page that is tested. One of these is missing: nothing is deleted, and the next night looks again. It is asked once more right before the first change.
- **How many**: no limit, because a new website can have many of them. One goes after the other, and the website is tested after each one. Was one put back, because a page was not as before (`GuardNgin_Goes::halted()`), nothing more goes until the next night, ManageWP neither, and the point names it. In the nights after that it comes last, so it cannot stop the others for ever. What GuardNgin deletes does not make the backup too old for the next one: only the folder that goes must be older than the backup. What was just put back is newer, and no backup is made for that before the next night. The copies have their own limit: above 150 MB for all of them nothing goes until the oldest ones are 30 days old.
- **A person** sees it on the dashboard until it goes, with the day and the button "Keep". "Keep", Undo and "Ignore" end it. "Delete now" has the same conditions without the 24 hours. `wp guardngin fix clean-<name>` asks for `--yes` whenever it does not go by itself: somebody keeps it, its 24 hours are not over, or there is a reason in `plan()` (`stays`), such as a schema of Schema Pro that the SEO plugin does not write. What stops the button too, such as a page that shows something of it, also stops `--yes`, and the command says so. In a network nothing goes by itself.
- **A person checks** (the button, or `wp guardngin check --finish`): the check itself deletes nothing. When something can go, `GuardNgin_Goes::after_check()` lets the automatic round come a minute later, or 30 minutes later when one is at work. Known holes wait for the night all the same. `wp guardngin check` without `--finish` only looks.
- **The log of PHP** (`GuardNgin_Goes_Use::LOGS`: `error_log`, `php_errorlog`, `debug.log`) may come later than the plugin. It goes into the copy with the folder. One with `<?` in it keeps the folder. A folder with more than 50 MB stays, with a log too.
- **The backup**: GuardNgin starts one with UpdraftPlus when it needs one. ManageWP never counts as a backup. `GuardNgin_Goes_Set` opens the files of plugins and themes and reads the database to its last line. What is only in another storage, locked with a password or too large to read counts when UpdraftPlus says that it came to its end without an error, and then History says that GuardNgin could not open it.
- **Folders in uploads** (old backups of a file manager) go only when the uploads are in that backup, can be opened, and UpdraftPlus does not leave the folder out (`backup*`, `*backups` and the other rules in its settings). Else the folder stays, History names it, and the plugin goes without it.
- **Moved aside**: a file that a server could run gets a name without a dot (`gn-off-index%2Ephp`), so nobody can call it on nginx either. Undo and every way back give the names back. A folder that stays aside because PHP was lost has these names.
- `tests/test-goes.php` has a test for each of these conditions alone, and for PHP that is killed between every two steps.

## Login page

Under the login form stands "Protected by GuardNgin" (`GuardNgin_Badge::LINE`, the only place of these words), in the hook `login_footer`, so it is there also when another plugin has changed the address of the login. No version, no state of the website, no link, no request. The small window in wp-admin that asks for the password again does not have it.

## Reduced CSS of WP Rocket

Read in WP Rocket 3.24. A row `in-progress` is only taken further by one job in its queue (`rocket_saas_job_check_status`). When that job is lost, nothing looks at the row again: no cron, no visitor, and "Clear used CSS" keeps it. `failed` rows are started again by WP Rocket after three days.

- `GuardNgin_Used_Css` takes rows that are `failed`, `pending` or `in-progress` for more than an hour, unless `next_retry_time` is later or the queue still has their job. `to-submit` is WP Rocket's own queue: such a row is never touched, only counted after a day.
- It calls `add_url_to_the_queue()` of WP Rocket for one page. Where that does not exist, it makes the same change with one UPDATE for this id and status.
- 10 pages per run, 3 tries per page, one day apart. The next 10 only come after one of the first got through.
- When a page is ready, its saved copy is cleared, and with `rocket_clean_files()` those of the pages below its address, as when a post is saved. One event says how many pages got their CSS. Rows are never deleted.

## Settings of WP Rocket

Read in WP Rocket 3.24. `GuardNgin_Rocket_Own` changes five settings. None of them stands in `.htaccess` or in WP Rocket's config file, so WP Rocket does not write these files then.

- "Combine CSS" goes off by itself only where no other CSS stands between the files of any page that was looked at. WordPress puts inline CSS in front of the files of a theme on almost every website, so there it is mostly a button. The order without the one file is read at `?nowprocket=1`.
- When no page opens, nobody knows if WP Rocket really combines CSS (a new version keeps the setting and does nothing). Then the setting stays in the list of `speed-rocket`, and the next night looks again.
- "Add missing image dimensions" goes on by itself, unless an image would change its shape on a page that was looked at.
- "Load CSS asynchronously" is never changed without a person. `speed-phones` is there when the critical CSS makes a part narrower on a phone than the design does, for the same selector. Else it is only an idea.
- Before and after: the home page as a computer, and up to three pages as a phone. Not the same any more: the old value is back.

## No settings, no emails

There is no Settings page. What should be on is on, on every website: the automatic fixes, WebP copies, the form test, and the update of GuardNgin itself. Values that an older version saved for these are ignored and removed.

- Test address: the constant `GUARDNGIN_TEST_EMAIL` in `wp-config.php` wins, then the address that an older version saved. Without one a form is tested up to its email, the email is held, and the point says that sending was not tested.
- Known administrators: the button "I know this person" on the dashboard. It is in History, with who clicked, and can be undone there.
- A website that comes from 1.1 or 1.2 has a list of known administrators already. A name counts now only when a person confirmed it, because whoever can write into the database could have added one. So right after the update GuardNgin takes a first look and asks once: one point, never urgent, one button for all names of the old list. A person who logged in or changed the password meanwhile is still one of them. When another check runs at that moment, a round five minutes later does it. `wp guardngin set --approved_admins=...` does the same. An administrator who is not in the old list is urgent, and not in that button. When the record was deleted or changed there is no button for all.
- "It is all right", for changes made outside WordPress. It closes what is shown at that moment, a new change is reported again. It never confirms an administrator, and never closes the alarm that somebody changed what GuardNgin compares with.
- A point can be ignored on the dashboard, but not "Unknown administrators" and "Changes made outside WordPress". An id that somebody writes into the ignore list in the database is reported. When a website ignored one of the two with an older version, the update takes it out of the list, and the card says for 30 days why the point is back.
- An automatic fix that a person took out with Undo stays out.
- An ignored point hides, it does not switch its automatic fix off. Only a `careful` fix (see Rules) stays away then.
- **Ignoring ends by itself when the point changes** (`GuardNgin_Ignored`, option `guardngin_ignored`). The ids stand in the settings as before, and beside each one stands what the person saw. A sign of a break-in is quiet only for exactly
  that: the names of all files or places, also of the ones that the text leaves out, and what is in the files. The check gives this sum with `+ GuardNgin_Ignored::exact( $list, $paths, $job )`. Another point is here again when it says something
  else, when its number is higher, or when it cannot wait any more. It is decided when a check has something new, before that is saved, so a request that is killed never hides something.
  When a sign is gone, ignoring it is over too. A sign that was ignored with an older version, or from a result of an older version, is shown once more, because nobody knows what was seen then.
- **Every sign of a break-in needs that sum, or something new stays hidden after "Ignore".** `$list`: everything that was found, not only what the text names, and also what the text does not say (the whole row of the database, not the piece that is shown). `$paths`:
  the full path of each file and folder behind it. Never a name with a remark in brackets: "x (1).php" is a name. A folder counts with the names and the contents of all files below it. That can take more than one request: with `$job` it gives null then, and the check gives null too.
  Files over 20 MB, and everything after the first 20,000 files, count with their size and their times: the time of the last change (ctime) cannot be set back by whoever changed the file.
  `tests/test-signs.php` goes through every sign and every point that cannot wait: ignore it, change what is behind it, check, it must be here again. A new sign without a row in its table fails there.
- Stored results (`guardngin_results`) can be from an older version, or half, because PHP was killed. Read them only with `GuardNgin_Runner::results()` or `whole()`: these leave out what is no result, make every point complete, and what is missing is never good news. `tests/samples/results.json` has real ones of 1.1.0, 1.2.1, 1.3.9 and 1.4.0.
- An automatic fix has no button. It runs at the end of every round, and at once after "Check again" of one card: only for that card, and it is a round of its own, so the next night does not count it as tried. The card says "Fixed by itself". A button is there only when a person took the fix back, or when it did not work, and the point says why.

GuardNgin sends no email at all, only the tests of forms. It has no button for a test email either. Everything is on the dashboard, in History and in the events.
Emails of WordPress about automatic updates that went well are stopped, for all plugins, themes and WordPress itself: History has them. An email about a failed update stays, with only the failed ones in it, and never GuardNgin. Emails about passwords, addresses and accounts are never touched.

## Schedule

Every night between 1 and 5 o'clock at the website there is a round (`GuardNgin_Schedule::here()`: the time zone of WordPress when somebody has set it, else the one of the server, see "What is night" under Rules). The minute and the day of the weekly round come from the address of the website, so not all websites work at the same moment.

- Daily: what is quick and can be urgent. Weekly: everything. The table is `GuardNgin_Runner::RHYTHM`, by module or by `module.step`; what is not in it is weekly.
- A daily round has as many short pieces as it needs. Normally all of them together take less than a minute; 300 seconds of work is the limit. What is left then waits for the weekly round.
- The next night is planned anew each time, so summer time does not move it.
- After an update of GuardNgin a complete round comes 1 to 3 minutes later, at any time of the day, when somebody opens the website or a real cron job calls it. Nothing waits for it. Careful fixes, and https for the addresses, still wait for the night.
- "Check and fix" checks everything and then does every repair that needs nobody. The card at the top says what was repaired and what waits (`GuardNgin_Board::did()`).
- After work that takes seconds the list of timers is read again before something is planned (`GuardNgin_Schedule::read_timers()` and `at()`), because WordPress writes the whole list as the request knew it at its beginning.
- With a page cache visitors get saved pages, WordPress does not run, and nobody would start the next part. So the request of one part calls `wp-cron.php` for the next one by itself (`GuardNgin_Schedule::follow()` and `call()`): at its very end, when the lock `doing_cron` of WordPress is free again.
- It never waits for a part that comes later: only what is due now is called, after a breath. The look at the website and the breath take 2 seconds together (`BREATH`). A later part stands in the list of timers, and a visitor or a call of `wp-cron.php` starts it. Every request that waits takes a place from visitors.
- One website at a time on a server (`GuardNgin_Lock::pool()`): a lock with `flock` on `guardngin-<user id>.lock` in the folder of PHP for temporary files, for all websites of the same user. Only this user can read it (600 from the first moment; one with wider rights is replaced), because whoever can read a file can also lock it. Between two parts it is kept for 20 seconds, with a hash and no name. By that hash a website knows its own requests: a visitor who comes while it breathes does not make it wait. The others plan their timer 2 to 5 minutes later and hold nothing. After an hour a round goes on without the lock and without calls, one part for each visitor. The old images do that after 24 hours, for that night, and write one line in History (`old-pictures`). The test of a change never waits. When the lock cannot be made (no such folder, `open_basedir`, no `flock`), there are no calls at all. When GuardNgin is deleted, the file goes too, unless another website has it at that moment.
- Before each call it looks how the website answers (`feels()`): `admin-ajax.php` without an action, because no cache keeps that. More than a second and three times slower than usual, or no good answer: the next part comes 10 minutes later. The time and the code of an answer that was not good stay in the option (`bad`, `code`).
- After 4,000 calls a day (`guardngin_chain`) it ends. No call from a request that a visitor waits for: not with `ALTERNATE_WP_CRON`, not from a page. When the website cannot call itself, the visitors start the parts as before. A real cron job with `DISABLE_WP_CRON` works beside it.
- The first request of a night must still come from outside: a visitor whose page is not saved yet, a search engine, a cron job. On a website where nobody comes past the cache in a whole night there is no round.
- A round that is older than 3 hours and not over: the text about the timer on the dashboard and `wp guardngin log` say "did not finish". The next night does what was left.
- Every part of a round notes its end (`on`). A change over several requests does too, because the round waits for it. When nothing went on for 20 minutes, the same places say "The check has not gone on since ...", and why when GuardNgin knows it: an error with its code, no answer, slower than usual, or another website on the server. It asks nothing more for that. A request that died cannot call the next one, so the round waits for the next page that is not saved yet, or for a timer of the server. The hour in which it may wait for another website of the server (`WAIT`) does not count: the 20 minutes begin after it. For a round that an older version began they begin at the first look of this one (`seen`).

## Events

`GuardNgin_Events::all( $since )` gives what happened, newest first, for 90 days: a new problem, a problem that is gone, a fix, an update, an administrator. `wp guardngin log --events --since=<time>` gives the same as JSON.
Status: `urgent`, `todo` or `info`. The ids that are urgent are in `GuardNgin_Events::URGENT`. A title never has a name, an address or a path.

`GuardNgin_Events::own( $do, $why )` runs a piece of GuardNgin's own work: a fix, an undo, a form test. `is_own()` is true only inside that call, so our own changes make no noise. There is no option, constant or request field for it.

## Time

Shared hosting stops PHP after 30 seconds. One request of a check works for about 10 seconds and waits for nothing longer than 18 seconds after its work began. The start of WordPress comes on top: with 8 seconds for a page the longest request of a night had 26.8 seconds, and it was one of the checks.

A request also ends when its memory gets short: when less than a quarter of `memory_limit` is free (16 MB at least, 32 MB at most) and the work has added 4 MB since its first piece. The next one begins without what this one has collected. A website whose other plugins use nearly all of it is not helped by that, so there the work goes on. Such requests do not count as "it takes too long", and after 30 of them in one step only the time counts. `GuardNgin_Job::more( 6 )`, a question with a time of its own, never looks at the memory.

The search for plugins that use the address of a PHP file in a cache folder reads all code only once. After that every plugin and theme has a sum of its own (the times of the PHP and CSS files at its top), and only one that is new or has changed is read again. A new version of GuardNgin reads all of it once more.

A fix that waits for the server (the rules in uploads and in the cache folders) needs up to 25 seconds, so a round starts it only in the first second of a request. `GuardNgin_Job::left()` counts from the start of the request and ends at 26: later no other cache folder begins, and no question waits longer. A test that this cut short says nothing about the server: the rule goes out, and the next night tries it again.
A step gets the job, keeps its place in `$job->data`, and returns its items, or null to go on in the next request. Do at least one piece of work before asking `GuardNgin_Job::more()`.
When PHP dies twice in the same step, the step is reported as "did not finish" and the round goes on.

## Form test

Contact Form 7 and Divi 4 only, by itself and by hand. Divi by itself only after one click on each website, see "Forms of Divi". Other form plugins are listed on the dashboard as "not tested yet by GuardNgin", with the number of pages: many of them send their email later, in another request, and then nobody knows any more that it was a test.

A form whose page does not open, or that was not seen because such a page did not open, is "not tested" and comes again in each of the next 7 nights (`unknown` = `try`, `GuardNgin_Runner::missed()`), and the point says so. A page that gives an error 500 is asked a second time at once.

There are two kinds of test:

- **GuardNgin sends one**, once a month per form in a round of the timer, or after a click on "Send test" (`wp guardngin formtest <id>`). "Check and fix" only shows the last result. The request carries a secret that is valid for this one test, one hour at most. Only its hash is saved. For Contact Form 7 it also has a spare field with the word `IHTEST`, so a form without a text field is known as a test when the secret cannot be read. Both fields are taken out of the request before Contact Form 7 reads it, so an add-on that saves entries does not save them.
- **A person** fills in a form on the website, with a field that is `IHTEST` or starts with that word (`^\s*IHTEST\b`, any case). `Ihtest2` and "this is about IHTEST" are not. It counts only while Contact Form 7 is really working on a form, so nobody can use the word to stop a password email.

Every email of a test request goes to the test address only: To is replaced, Cc and Bcc are removed, and the mailer is emptied once more right before sending. An email that cannot be redirected is not sent at all. Without a test address nothing is sent.

- Not covered: an add-on that sends its own email later, in another request, or with other means than `wp_mail`. That is one reason why add-ons need a click first.
- The check against spam (reCAPTCHA, Turnstile, Akismet, word list) is skipped for GuardNgin's own test, and only for that. So the check against spam itself is not tested. The dashboard says so.
- A form with a field named like a login field (`log`, `pwd`, `user_login`, `user_pass`, `pass1`, `pass2`) is not tested by GuardNgin.
- The test is sent by the server, not by a browser, so scripts for ads or statistics on the page do not run.

- A test that failed is sent again every day by the timer until it works. So the point goes away by itself.

### Forms of Divi

The class `GuardNgin_Divitest`. The page is read fresh with its key, and the entry is sent as the script of Divi does it: all fields, the sum of the small captcha, and the list of the fields, which Divi compares with the form.

- **The first one waits for a click.** The test is new, so a person is there when it runs on a website for the first time. The point is work for our team (`who` = team), with the button "Test this form now, and every month by itself" beside "Send test", which sends only one (`wp guardngin formauto <id> on`). One click is for all forms of Divi on this website, also for later ones (`GuardNgin_Check_Forms::DIVI` in `guardngin_form_auto`). After it each form has the switch "Test this form automatically". A form with an add-on of a stranger has its own click as before, and that one is not enough for the others.
- **Closed by itself.** Divi knows no word for tests. So the two fields that start the form travel under another name (`guardngin_is_...`), and get their name back only in a request with the valid secret. Is the secret not known, for whatever reason, Divi sees no entry and sends nothing to anybody.
- Right before WordPress makes the page, the request looks which add-ons are connected there (`GuardNgin_Formtest::gate`). One that nobody has allowed, or a key that is too old: it ends there, before anything was sent.
- The text of the email says who gets a real one.
- Divi says "thank you" also when the server could not send the email. The email log of GuardNgin knows it.
- The same form on several pages (same fields, same address) counts once. Forms in the header, the footer and the library of Divi are found too. A form has a number from 1,000,000,000 on, made from its fields and its address: after a change it is a new form and is tested again.
- Not tested, and the point says why: reCAPTCHA or another service against robots, a field for a file, fields of an add-on, Divi 5.
- In forms with conditions all fields are filled in. A visitor sees some of them only after a choice.

### Forms with an add-on

When another plugin or hook also gets the entry, the test is not sent by itself. After one "Send test" that worked, the form gets the switch "Test this form automatically" (`wp guardngin formauto <id> on`).

- It goes off by itself when the form, its email or its list of add-ons changes. The dashboard says why.
- Only when every add-on of the form is on a short list of add-ons that are known to be quiet (`GuardNgin_Check_Forms::QUIET`), and only when the settings of that add-on for this form are quiet too. All others never get the switch. The code of an unknown add-on is not judged: there are too many ways to save or send something.
- Form Vault alone needs no click of its own: it is ours, it marks a test as one and tells nobody. The switch is on from the start, and a person can switch it off.
- On the list: "Redirection for Contact Form 7" (`wpcf7-redirect`), when the form has nothing but a redirect or a thank-you popup. Any other action, also one that is switched off or unknown, means no switch. Both layouts are read: settings on the form (`_wpcf7_redirect_*`, versions 1) and actions as posts (`wpcf7r_action`, versions 2 and 3). Another version, an error of the database or no redirect at all: no switch.
- Also on the list: Form Vault (`form-vault`, or `divi-form-vault` on older websites), version 2. It keeps a test in its own list, marked as a test, and tells nobody. Version 1 does not know tests: no switch. The same when other code listens to its hook `dfv_test_captured`.
- To add one to the list, read its source first and write the function that looks at its settings.

Before "Send test" the dashboard asks, with the names of the add-ons: they may still save the entry or send an email of their own.

No test at all, also not by hand, when an add-on of the form can send an email later: its code has a timer (`wp_schedule_`, `as_enqueue_`, `as_schedule_`) and an email (`wp_mail`, `PHPMailer`, `mail(`), or it cannot be read, such as code that is kept in the database. This is a search for words, so it also stops some add-ons that are harmless. "Redirection for Contact Form 7" 2.9.2 and 3.1.0 are stopped because of the licence code in them, 3.2.21 is not.

## Form Vault

Form Vault is our own plugin that keeps a copy of every enquiry on the website. Everything that GuardNgin asks it goes through `GuardNgin_Vault_Link` and its public functions (`form_vault_*`), each one with `function_exists()`: an older version has less, and then GuardNgin does less. No other file names its functions, constants, hooks or table; a test looks for that.

Is Form Vault there? What runs decides, not a folder and not the list of plugins. So a Form Vault that is a part of another plugin counts too: nothing is installed, and nobody is told to update it under Plugins. The form test sees it as the same add-on.

Later the code of Form Vault becomes a part of GuardNgin (its table, its options and all its names stay). On that day:

- Delete `includes/class-guardngin-vault-install.php`, the lines that name `GuardNgin_Vault_Install`, the fix `vault-install`, and `guardngin_vault_files` in `uninstall.php`. `tests/test-vault-inside.php` shows that all the rest works without them.
- Do what the README of Form Vault says under "Inside another plugin": load `includes/boot.php`, write the option `form_vault_home`, call its activation.

### Installation

A website with Contact Form 7 or a Divi form, and without Form Vault, gets it by itself, in a round of the timer (`vault-install`).

- The zip comes only from the release of `innovative-hub-malaysia/form-vault`. The address is made in the code, not taken from the answer of GitHub. Its `.sig` is checked with `GuardNgin_Updates::PUBLIC_KEY`. The signed text begins with `form-vault release`, so a zip of one plugin never passes for the other. Missing or wrong: nothing is unpacked. It goes to the disk piece by piece, 3 MB at most. The lowest version is the one that GuardNgin was tested with (`FIRST`); `bin/build-release.sh` warns when a newer one is out.
- The home page and one page with each kind of form (Divi, Contact Form 7) must answer 200 up to `</html>`, before and after it, past the page cache. Broken before: nothing is installed. Broken after: Form Vault is switched off again, and that is not tried again by itself.
- Before it is switched on, GuardNgin writes the time into the option `guardngin_vault` (`trial`). When PHP dies before the look at the pages, the first request after 3 minutes switches Form Vault off, before the later code of Form Vault runs.
- Folder `divi-form-vault`: the same plugin, nothing to install. A folder `form-vault` of somebody else is not touched.
- Before the first file is written, the site option `guardngin_vault_files` gets the version and the list of the files with their sizes. So a copy that is only half there (PHP was killed, the disk is full) is known as our own: GuardNgin fetches it again, checks the signature, replaces the whole folder and switches it on. One try a night. After seven that did not work there is a point for the team, and only its button tries again. With files of somebody else between them nothing is touched, and the point says so.
- An installation that did not work (GitHub or the website gives no answer, not enough time, a page that was broken before it) is tried again every night for a week, and the point is only information so long. At once a point for a person: a wrong signature, a folder that PHP may not write in, a website that forbids changes of files, and pages that were broken after it.
- A download that was stopped leaves `form-vault-*.tmp` in the temporary folder. Before each download GuardNgin deletes its own ones that are older than a day.
- The folder of the plugins, the folder of Form Vault or its main file cannot be read (no right, or the hosting company has switched off functions of PHP): the point says "could not look", never "not there" or "was deleted", and nothing is installed.
- A person switched it off or deleted it: it comes back once by itself, see "A plugin that somebody removed". After Undo it is a question.
- In a network the files are the same for all websites, the decision is not: each website remembers for itself whether Form Vault was ever on there (also from before GuardNgin, `dfv_version`) and whether GuardNgin did that. A copy that is not from GuardNgin is never switched on by itself.
- Undo switches it off. No enquiry is ever deleted.

### Enquiries whose email failed

- **New ones.** Contact Form 7 says itself what happened to its email. Divi does not, so GuardNgin looks at the emails of the same request. An email to the address that the visitor filled in is his own copy and does not count. The addresses are compared in memory and never saved.
  - All others were refused and none went out: "failed". A refused email without a known address: only when nothing else went out.
  - One was refused and another one went out: `vault-partly`, "One address did not get the email, and another one did". It is not urgent and never "nobody got the email". Form Vault has no mark for this, so it gets none.
  - "Sent" only when the email went to an address in the settings of the form. Do these not say it (a field, a filter): no mark.
- **Why, and is the mailbox full?** `GuardNgin_Mail_Why` puts the email log and the records of the mail plugins together: the log knows the mailbox (first letter and domain), the record has the words of the mail server. Of these words only the kind is kept (`GuardNgin_Maillog::why()`), never the text. The points about enquiries name it. When the newest enquiry failed because of a full mailbox, `vault-mailbox` is an urgent point, until an email reaches the same mailbox or a person presses "There is space again". A test does not count, because it goes to another mailbox. The mailbox of a visitor who wanted a copy never counts: the address has to be one of a form, or Form Vault says that nobody got this enquiry. Nobody wrote for 30 days: to do, not urgent. GuardNgin never opens a mailbox.
- **Full, or the limit of the sender?** "Mailbox full" needs a sign of the receiver: the code 4.2.2 or 5.2.2, or words that name the mailbox, the user or the recipient. Every other "quota" is the service that sends the emails: its limit is reached, and no email goes out. That is its own urgent point, `vault-limit`, without a button and without a word about deleting emails. Every email that goes out after it ends the point, a test too. To add a sentence of a mail server, add it to the table in `tests/test-mailbox.php` first.
- **The past.** Once, the saved enquiries (Form Vault, Divi Contact Form DB, CFDB7, Flamingo) are compared with the records of Easy WP SMTP, WP Mail SMTP, Post SMTP and FluentSMTP. The plugin can be gone, its table is enough. All of the time is read, in pieces of 5000 lines over several requests. Of a record only the time, the result and the proof are read, never a text.
- **What a record can know.** It covers the time from its first line to its last one. A missing number ends a period, because nobody knows what was in that line. A record of failures only (Easy WP SMTP, WP Mail SMTP) is also silent while its plugin is off. So a silence of more than 31 days (`SILENT`) is not covered, also when the numbers follow each other. It goes on until now only when that plugin sends the emails today, with the same limit. An empty record covers nothing. "No failed email found since 4 November 2026" is only about the enquiries in this time. All others have their own Info line: "Not known for 30 enquiries from before 4 November 2026: the record of emails starts there" (`vault-unknown`, `vault-uncovered`).
- **The time zone.** Post SMTP and FluentSMTP write the time of the website, and so do CFDB7 and "Advanced CF7 DB". Nobody keeps when a person changed the zone. But WordPress writes both times of each post, so `zone()` compares them, at the last change of each post. Only where posts show the zone of today, never more than 31 days apart, such a time counts. Before that, or with another zone in between: "Not known". A line there is no proof and gives no mark. 26 hours on both sides are left out, the most that two zones can differ. Summer time is no problem when a city is chosen in the settings: only the hour that comes twice in autumn is not known.
- **A failed email of a form without an enquiry.** Somebody deleted the enquiry, or the clock of the record is wrong, whatever the reason. The 26 hours around it are not known, never "No failed email found". When this is more than one of ten such lines (`ALONE`), the clock can be wrong: then all of that period of this record is not known, and nothing in it is a proof. One of ten or fewer: the others keep their proof, because one deleted enquiry says nothing about a hundred others. A line of a day without any saved enquiry does not count for the ten. An enquiry in the trash or in spam is still there.
- **Failed, for sure.** Only with a proof: the record says that the email came from the code of this kind of form (Easy WP SMTP, WP Mail SMTP) or that it went to an address of the forms (Post SMTP, FluentSMTP: MySQL compares, the address is not read), 15 seconds at most from the enquiry, and there is one such line for each enquiry around it. Contact Form 7 only when no form has a second email: that one could be the one that failed.
- **Possibly.** Every other failure 90 seconds at most from an enquiry: `vault-maybe`, "The time fits, more is not known". No button, nothing for the client, and Form Vault gets no mark and does not call them checked.
- **Each enquiry once, two people never as one.** Two entries are the same only when their texts are the same: in the old plugin at most 2 seconds apart, because it saved many of them twice, and between two plugins at most 90 seconds. In doubt they are two. Only checksums of the texts are compared, in the memory of that request, and only when two entries are that near. Nothing of it is saved or shown.
- What is not in Form Vault yet: GuardNgin keeps the seconds of the ones that were not sent. So Form Vault gets their marks also when somebody presses the button weeks later and the record is gone by then.
- "Sent" comes only from a record that says so (Post SMTP, FluentSMTP), with the same proof. Easy WP SMTP and WP Mail SMTP write only failures: no failure is "No failed email found", never "sent".
- Form Vault also gets the periods that were compared (`form_vault_mark_checked()`), the newest 95.
- The old enquiries and their plugin can be deleted after the move: the look back finds the same in Form Vault and in the record of the mail plugin.
- It looks back again when Form Vault says that an import is complete, when it has more old enquiries than before, and when an update gives it more of these functions. Then all periods are sent again.
- **One number.** When `form_vault_status()` has `unsent`, "Needs you now" shows that number, and a person closes it in Form Vault with "Done". Those of them where the server stopped while it was sending are not in the number, but in a sentence of their own. `vault-past` then shows only what is not in Form Vault. Without it GuardNgin counts itself, and has the button.

### The old plugins

"Divi Contact Form DB" and "Advanced CF7 DB": one point, one button, also when both are there. This needs Form Vault 2.2.0 (`GuardNgin_Vault_Link::IMPORT`), everything else works with 2.0 and 2.1, too. With an older one the point says that Form Vault needs its newest version, and has no button. It runs the import of Form Vault in pieces, the timer goes on with it. Form Vault says in `plugins` which of them have enquiries. Each of these is switched off, but only after a complete import of all of them. Undo switches them on again. When PHP is killed in the middle, Form Vault waits 5 minutes before it goes on, and History says that instead of "failed". The progress is the number of enquiries that are in Form Vault, also after that. After 30 tries without an answer it ends; waiting for these 5 minutes is no try.

Form Vault 2.3 (`GuardNgin_Vault_Link::FILES`) gives the files of "Advanced CF7 DB" to an administrator on the page of their enquiry, and deletes them together with it. The point about files of visitors says that then. When somebody starts the import a second time in Form Vault, its counter begins at 0 again: the point says "not finished", never that enquiries are missing.

When the plugin was deleted and only its tables are left, the point and the button are the same. It is always a click of a person. "Housekeeping" says nothing about the tables of "Advanced CF7 DB" while this button is there, so only one point asks. When all are in Form Vault, it says that. Nothing is ever deleted in them.

The look back does not read the tables of "Advanced CF7 DB". While they have enquiries that are not in Form Vault, it does not say that no failed email was found.

### The old enquiries after the move

`GuardNgin_Clean_Moved`. The point has a button only when all of this is true: the move is complete, `last_run` in the option `dfv_import_state` is more than 7 days old, a complete UpdraftPlus backup is newer than the move, and every old entry is in Form Vault. The backup is only one condition more: GuardNgin does not look for the enquiries in it. Every one is compared with Form Vault: number, form, time, and every text, byte for byte, under the name of its field, and each file in `uploads/advanced-cf7-upload` that it names must be on the server and be known to Form Vault. An enquiry that both plugins saved themselves counts when the texts are the same and the time differs by 5 minutes at most; each entry of Form Vault is used once. A line without a number, and a note that somebody wrote to an entry, count as missing. An entry in the trash counts as every other one. The same comparison runs again directly before the end, with the old tables moved aside.

Form Vault remembers in the option `dfv_import_copied` which old entries it had. An entry that is in there and in none of its rows was deleted in Form Vault. When these are the only ones that are missing, the point shows how many, their days and their forms (never what is in them) and has the button "These were deleted on purpose". The person writes a reason, and it stands in History. The option `guardngin_clean_meant` then keeps one checksum of exactly these entries: with one more, one less or one other letter it does not count, and the point asks again. After that the old ones go with the rest, under the same rules. Undo in History takes the confirmation back. An entry that is in Form Vault only as a form test (`is_spam` = 2) is asked about in the same way, because Form Vault deletes tests by itself after 30 days. Spam and every other status stay there, so they count as there. An entry that Form Vault never had, that has another text or time there, or that it also saved itself, is never called "deleted".

The click deletes the tables, posts, settings and the old plugin as in "Clean-up after removed plugins", with the same copy and the same Undo. The folder `uploads/advanced-cf7-upload` always stays, because Form Vault points to its files. It never runs by itself, not on a multisite, and not before version 1.6.0 (`GuardNgin_Clean_Moved::FROM`).

## How the website sends its email

The point `email-way`, so that nobody adds an SMTP plugin for nothing. "Accepted by the server" is not "arrived": only a person can say that, with one of the three buttons. A test is a form test, or the password email to oneself. GuardNgin sends one of its own only before it changes the hidden sender, see below.

- "No SMTP plugin is needed" comes only after somebody found the test in the Inbox. A plugin that is added after that is a "Look".
- Another way of sending starts without a test. A refused test takes the old answer away.
- The mailboxes are at Google or Microsoft and SPF does not name this server: "Look". What DNS does not say for sure is no alarm.
- The item has the field `email`, the same as `GuardNgin_Way::report()`: `id`, `way` (`website` or the name of the plugin), `needed` (`yes`, `no`, `unknown`), `tested_at` (seconds or null), `result` (`ok` = it arrived, `failed`, `unknown`).

### The hidden sender (envelope sender, Return-Path)

**Asleep since 1.5.10** (`GuardNgin_Sender::ASLEEP`): no hook, no point, no fix. On the first website the emails passed SPF, DKIM and DMARC with it and landed in Spam all the same, three of three, and none of them without it. The option and the Undo of 1.5.9 stay. Its tests go on with `GuardNgin_Sender::$awake`.

WordPress sets none, so the server writes its own: user@name-of-the-server. SPF looks only at this one, and then it says nothing about the domain of the website. `GuardNgin_Sender` sets it to an address of the same domain, right before the email goes out. The point is `email-sender`, the fix `sender-own` runs by itself, with Undo.

- Only for an email that PHP sends itself (`Mailer` is `mail`), that has no sender yet, and whose "From" has the domain of the website or one above it. For exactly this domain, SPF must allow every address of the server that is known. The check looks at that, not every email. Without an answer of DNS the old one counts for 30 days.
- It is an address that takes emails: a receiver of a form (Contact Form 7, Divi), else the administration email of WordPress. Not the one in "From" only because somebody typed it in: without a mailbox some mail servers refuse the email, PHP says yes, and the message about it gets lost. A mailbox that is full or was refused is left out. None left: it stays off, with a calm "Look".
- The option keeps only where the address stands and its sum (`box`), not the address. Somebody changes it in the form: nothing is set until the next check.
- A message about an email that cannot be delivered comes to this mailbox.
- Never where the host sets it itself (`-f` in `sendmail_path`, `mail.force_extra_parameters`, `sendmail_from`), or where a function of PHP is switched off that PHPMailer needs for it.
- "From", "Reply-To" and the receivers are never changed.
- WordPress 6.9 did this for every website, and 6.9.1 took it back, because some servers refused every email then. So GuardNgin first sends one test email to its own test address. Without such an address it stays off.
- An email that the server does not take switches it off at once. It is not sent a second time: PHP does not say whether the server took it, so it could arrive twice.
- PHPMailer is the same object for all emails of a request, and nobody empties its sender. So GuardNgin takes its own away after each email.
- Nobody can promise that an email does not land in Spam.

## Company details and privacy

The module `law` looks whether a website shows what the law of its country asks for: name and number of the company, the privacy policy, a word about privacy beside forms, what a shop has to say, services that follow visitors. It only reminds. It changes no page, writes no legal text, and never says that a website is lawful.

- **Once a week, at most 10 pages**, as a visitor sees them, also from the page cache. The link to a policy counts on every page that is opened, and the tenth page is kept for a policy. A page without an answer is tried again in the next nights: the pages of this week are kept in the option `guardngin_law` until then, so only that page is opened.
- **Not the website** (`is_door()`): a question whether the visitor is a robot, a login, "Loading...", an error with code 200 (also PHP that stopped in the middle of the page), "coming soon". Such a page is not read, as one with 403 or more than 1.5 MB, and nothing is said about it. It can be wrong about a very small website, so the point `law-door` has the button "Look at it anyway" (`wp guardngin law --ok=law-door`). That counts until the text of the page changes. GuardNgin tries again every night for a week, then once a week, and only then it is "To do". Broken HTML costs seconds, not minutes: `GuardNgin_Law_Page` goes over a page only once and takes at most 2,000 links and 60 forms.
- **Country**: the domain, the footer and WooCommerce have to agree. Else GuardNgin asks, and says nothing about the rest. Only Malaysia has rules so far. A new country is one file `includes/checks/law-<code>.php` and a row in `GuardNgin_Law::RULES`. A website of another country shows "Not looked at", never "Fine" (`whole` in the point).
- **"Not found" is never "missing"**: the patterns look for common words. In doubt the point says "please look". What cannot be read (an image in the footer, a PDF, a form of another service) is said openly. The parts of a privacy policy are looked for with words about names, phone numbers and forms (`PARTS`). Where no form, no form of another service and no shop was found, words about cookies and technical data count too (`AUTO`), and the point says so. Where the forms do not ask for a name, such as one for a newsletter, a sentence about the email address or the phone number is enough (`ASKED`). The check sees only forms and shops. When people write by WhatsApp, by email or in a chat window, it does not know that the policy has to speak of their names and numbers too. Every title of this check needs a row of its own in `words.md`, also when all is fine: without one the first row of the id speaks for it. A test looks for that.
- **Who**: every point has at most the status `ask`, never urgent. Only what a person can do in wp-admin in a minute is "To do" there. The others have `'who' => 'team'`.
- **"Looked at, all right"** needs a reason. It is kept with a sum of the text (`sum` of the point), and ends when the text or the finding changes. It ends also when the text beside a form changes, or the text of a link in the footer. The year behind the copyright, digits beside a form and links to posts and products do not count. These points have no "Ignore".
- **Nothing personal is kept**: of a page only the names of companies, sums, and words such as "email found". Email addresses and phone numbers are taken out of a reason. A name of a person cannot be found, so the box says "No names of people".
- **How often is it wrong?** `tests/law` has 48 footers and 20 policies of invented companies in English, Malay and Chinese, written by somebody who did not know the patterns. `LAW_MEASURE=<file>,<file> php tests/run.php law` prints every mistake in a file of the same form.

## Shop or only a catalog (1.6.0)

Many websites use WooCommerce only to show their products. Rules for a shop are wrong there. `GuardNgin_Sells` knows which one it is:

- `GuardNgin_Sells::kind()` = `shop`, `catalog`, `unknown`, or empty when WooCommerce is not on. `GuardNgin_Sells::is_shop()` = shop or unknown. Both only read one
  option (`guardngin_sells`), so they can be asked at any time. **Unknown counts as a shop.** What was seen 8 days ago or earlier counts as unknown.
- Every night the step `settings.sells` looks. **Shop:** a customer paid for an order in the last 12 months (one written by hand in wp-admin is no sign), or a payment
  method is on, the checkout is public and a product has a button to buy. **Catalog:** no payment method is on and no product has a price, or there was never an order,
  one of these two is so, and three products have no button. Everything else is unknown.
- A customer has ordered in the last 12 months and nobody has paid (on hold, pending, or a status of another plugin, such as one for quotes): never a catalog by
  itself, so the question comes. An order written by hand, one that failed or was cancelled, and a cart that is only at the checkout do not count.
- Orders are counted with the functions of WooCommerce, so both kinds of order tables work, and never more than 50 are asked for. Only whether there is one counts:
  nothing of a customer is saved, and of an order only the date of one that came after "No".
- **Large shops:** every sign is a question of its own, and between two of them GuardNgin looks whether the request still has time. Only one question is about all
  products (is there a price?), and nothing is sorted for it. For the rest the newest 100 are enough. Measured with 50,000 products and WooCommerce: 2,750 to
  52,750 lines read, before up to 2.5 million.
- An error of the database, or a product that does not open, is no answer. GuardNgin tries again for two nights, and asks only then. The question says what GuardNgin
  could not look at. WooCommerce is on in the list of plugins and did not start: no question, "GuardNgin could not look" with the reason, every night.
- The question stands in "To do" only when GuardNgin cannot tell: "Can people buy on this website?" with two buttons (`sells-yes`, `sells-no`), History and Undo. What a
  person says wins. "Yes" is never changed by GuardNgin. After "No" a paid order that is newer than the answer makes it a shop at once, and the question comes back with the
  date of that order. At night GuardNgin looks once more, for orders that a program has put there. One that is refunded by then does not count.
- A catalog gets a notice when pages of a shop are still open, visitors can make an account, or the header of Divi shows a cart. A shop that is one for sure, without a
  published checkout, gets a thing to do. GuardNgin changes no page, no setting of WooCommerce and no order.
- Other plugins where people buy, book or pay are not looked at.

## Connection to GuardNgin Portal

`GuardNgin_Portal::ADDRESS` is empty in this version. Then there is no field, no hook, no timer and no request. For a trial, put `define( 'GUARDNGIN_PORTAL', 'http://localhost:8020' );` into wp-config.php.

- **The website sends, and nothing comes back.** Of an answer only the number is read. No answer can change or install something here.
- Connect once, on the dashboard or with `wp guardngin connect <code>`. The website makes its own pair of keys. The private one is only in the database, never in a text, a log or an object cache.
- A report goes out after every round, a minute after an urgent event, after a check by hand, and when GuardNgin is switched off. Always by the timer, never while a visitor waits. No answer: again after 1, 2 and 4 hours.
- A copy of the website on another address sends nothing.
- What is in a report: `GuardNgin_Report`. Titles, numbers and versions. Never the text under a point, a name, an email address, an IP address, a path, the name of a form, or who did something. In the names and versions of plugins and themes also phone numbers, paths and login names are replaced.
- A new point with a title that is put together from pieces: `tests/test-portal.php` stops and asks for a decision. A new kind of id: add its beginning to `GuardNgin_Report::IDS`.
- `includes/wire.php` and `tests/samples/portal/` are the same files as in the repository of GuardNgin Portal. Change them there.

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
wp guardngin redirects --export=csv|htaccess|redirection
wp guardngin set --approved_admins=anna,bob
wp guardngin set --phone="012-345 6789" --whatsapp=none
wp guardngin updates holes [on|off]
wp guardngin updates status [--format=json]
wp guardngin updates install|undo|step <item>
wp guardngin backup [--dry-run] [--space=<MB> --used=<MB>]
wp guardngin law [--country=MY|auto] [--ok=<point> --reason=<text>] [--ok=law-door] [--again=<point>]
```

`log --since=`: a date in the time of the website (`2027-01-31`), with a time (`"2027-01-31 18:00"`), or seconds since 1970. Everything else ends with an error.

`formtest` and `formauto`: the number of a form of Contact Form 7, or the long number of a form of Divi behind `forms-test-`.

`keep` puts a point on the list of the button "Ignore", with the same limits: only a point of the last check that asks for something, and never `security-admins` or `hacked-changed`. The reason is only possible here. The dashboard shows it with the point, History has it too, and "Look at this again" forgets it.

The website can use another PHP than the command line. Then the PHP values come from the website, through a key that works once.

**Memory (`php-memory`)** is a step of its own, and the timer looks at it every night. That reads the error log, and a value that is there already. Only on the command line, and only while the last value was too low, the website is asked again, so a raise is seen in the same night. WordPress raises the memory to 256M for the timer and for wp-admin, so `guardngin.php` keeps the value from the moment when it is loaded (`GUARDNGIN_MEMORY`): that is what the server, `wp-config.php` and the plugins before GuardNgin give a visitor. The command line uses what the website said.

| What is known | The point |
|---|---|
| Less than 256M, and GuardNgin can raise it | Nothing to do: it is raised at once, see below |
| Less than 256M, and that did not work, or the hosting company has locked the value | "To do" |
| The same, and a line "Allowed memory size of ... exhausted" in the last 7 days | "Needs you now" |
| Enough, and a newer line shows less | "To do": some requests had less. It can be a command on the server with settings of its own, so nobody says that a page has less |
| Enough, and the line is from before that | A notice, until the line is 7 days old |
| Raised by GuardNgin, and a newer line has 256M or more | "To do" for a developer. GuardNgin does not go higher by itself |
| The value is not known (`ini_get` is switched off, empty or 0) | Only what the line says, "To do", and only for a day after the last one |

GuardNgin raises it (`more-memory`, `GuardNgin_Memory`), by a timer of its own (`guardngin_memory`):

- It is the first thing after an update, and in a request of the timer it runs in the same one: a website with too little can stop in any request. After that whenever the point is there. Every part of a round looks first, too (`before_round()`): with too little memory the round breaks off again and again, and rests 10 minutes each time. So that part only raises it, and the next one comes at once.
- First way: the file `mu-plugins/guardngin-memory.php`. WordPress loads it before all normal plugins. It raises the limit only when it is lower than 256M, needs nothing else, and does no harm when GuardNgin is gone. So it can be tested in the same minute.
- Second way, only when PHP does not let a file of WordPress change the value, or the folder is closed: three lines at the end of `.user.ini` in the public folder (or the name that the server uses). PHP stops at a mistake in that file, and after `[PATH=...]` the lines count only for that folder: then nothing is written. The option `guardngin_memory_copy` has the old file. PHP reads it again after `user_ini.cache_ttl` seconds, so the test comes later and the line in History stays open until then (`waits` = so many seconds; a repair that is held back because the website breaks off has `held`). The lines count for everything below that folder, also for another website in a subfolder that has no `.user.ini` of its own.
- The test: the website says in a new request what a page has now (`admin-ajax.php`, which no cache keeps), and the home page, one more page and the login answer as before, up to `</html>`. They are asked with `?guardngin=` and a number, so a saved copy proves nothing. Not more memory, or a page is worse: everything goes back. On a slow website the test needs several requests (`ROUNDS`).
- A website with too little memory breaks off in some requests and not in others, and GuardNgin with it. So every question is asked up to `ASKS` times, before the change and after it. A page that never gives a good answer before does not count. When any page broke off before, or the log says so, an error after the change proves nothing: it goes back as "no clear answer" and is tried again (10 minutes later, three times, then at night). When a second night ends with the same answer, only once a week from then on: each try writes the file and takes it away again. The next try is planned before the work begins.
- After that (`GuardNgin_Schedule::rested()`): the round does not rest any more, and the error of before is forgotten. And (`GuardNgin_Fixes::more_room()`, which calls `GuardNgin_Breaks::over()`): what was held back, and every automatic fix that did not work because the website broke off in its test (`GuardNgin_Breaks::SAID`, by its message), is tried again in the same round, or a round comes in a minute. Not what a person took back, not what only a person may start again, and not what failed for another reason.
- Locked with `php_admin_value`: nothing is written, and the point asks the hosting company. Never `wp-config.php`.
- The limit of the hosting account for all processes together is in no number that PHP can read. So the error log is read on: lines with 256M after the raise are a point of their own.
- Undo takes it away, and GuardNgin does not do it again by itself. Switched off or deleted: it goes too. Deleted by FTP: GuardNgin makes it again.
- The checks for `mu-plugins` know the file word for word (`is_ours()`). With one letter more it is a file like every other. When its text changes in a new version, `is_ours()` must know the old one too.
- A network: one for all websites, and only the main one does it.
- Back to 1.5.3 or older: deactivate GuardNgin first. An older version reports the file as one of somebody else, and leaves it there.

**PHP values (`php-values`)**: `post_max_size` and `upload_max_filesize` 128M, `max_input_time` and `max_execution_time` 300, `max_input_vars` 5000. The point says what PHP really has (`ini_get`), not what `.user.ini` says: that text can be without effect. `max_execution_time` is the one from the moment when GuardNgin was loaded (`GUARDNGIN_TIME`), because code changes it later. `GuardNgin_Values` raises them (`raise-values`), as the second way of the memory:

- Only values that are too low, that the server lets a folder change (`ini_get_all`, INI_PERDIR), and that stand nowhere higher in the same file. No limit is never touched: for PHP that is 0, and -1, in all of them but `max_input_vars`.
- Never `max_execution_time` (`LEAVE`): a page that hangs would keep a small server busy ten times longer, for every visitor. It is only a notice.
- The lines are the last ones in `.user.ini`, between `; BEGIN GuardNgin values` and `; END GuardNgin values`. Every line of somebody else stays. A link, a line that PHP cannot read, or `[PATH=...]`: nothing is written. The option `guardngin_values_copy` has the old text, its rights, and the values without effect (`kept`, tried again after 30 days).
- Before anything is written (`GuardNgin_Ini_Rule`), it asks for the file as a visitor. Without such a file a harmless comment stands there during the test. Does the server refuse it, no rule is needed. Does it give the file out, GuardNgin writes a rule for exactly the names `.user.ini` and `php.ini` at the top of the `.htaccess` in the public folder. The ways come one after the other: `Require all denied` (Apache), `Deny from all` in `FilesMatch` (LiteSpeed), a rewrite line. Each one is tried in a folder in uploads first. It stays only when the file is refused after it and the pages are as before. When no rule works, it asks whether rights for the owner only (0600) close the file. Without a proof nothing is written. A slow website needs several requests (`GuardNgin_Steps`).
- The rule goes when none of these files with content is there any more, in the public folder, the folder of WordPress, `wp-admin` or `wp-content`: after Undo, and at the end of each round. Lines of somebody else in them count too, and then Undo says that the files stay closed. Switched off or deleted: the rule goes in any case.
- At once after that it asks for the file as a visitor. Opens it: only the owner may read it from then on (0600), and it asks again. Still open: everything goes back.
- PHP reads the file again after `user_ini.cache_ttl`, often 300 seconds. So the line in History stays open (`waits`), and `guardngin_fix_open` comes a minute after that time, in a request of its own. Killed in between, the next request goes on. A value is lower than before, or a page is worse: everything goes back. A value without effect: only its line goes.
- The server itself gives enough later: the next check takes the line out (`trim()`), so it never holds a value down.
- What stays too low is a notice for our team, never "To do": nobody in WordPress can change it, and the website works.
- Undo, a network, switching off and deleting: as the memory. Both can have lines in the same file, and each takes only its own.

## Check a site without installing

Copy the folder outside the public folder, then `wp eval-file ~/gn-try/tests/readonly-run.php > ~/gn-try/out.json`, and delete the folder. Only one part: its name at the end, such as `backup`. An older GuardNgin is on the website: `wp --skip-plugins=guardngin eval-file ...`.
It writes no option and sends no email. It does open the pages, so the cache plugin saves them, as with any visitor.
Not possible this way: PHP values of the website, form test, email log.

## Rules

- GuardNgin may change settings. It never changes the content or the look of a page: that is a recommendation.
- A fix is automatic only when it is safe on every site and does not touch data of the client.
- A table or folder is "of a plugin that is gone" only when none of its known plugins is installed and no PHP file of the plugins, must-use plugins and themes names it. Plugins share tables: `tm_tasks` is used by All-In-One Security, WP-Optimize and Easy Updates Manager. A file or folder that cannot be read = not known, one Info line. UpdraftPlus and others name tables and folders of other plugins, so these are never reported beside them: that is the safe side.
- Tables for enquiries and orders without a single row in any table of that plugin are ordinary old tables: nobody has to be asked about them.
- Only posts that a visitor can open count (`GuardNgin_Tools::seen_types()`): posts of a plugin that is gone stay in the database.
- The library of a page builder (`GuardNgin_Tools::LIBRARY`) is never opened, also when its kind is "publicly queryable" for the preview in the editor. `sql_types( false, true )` has it all the same, for a look at the texts: a global part can be on many pages.
- A header, a footer or a template is shown by conditions, and no text in the database says where. So nothing in it is dropped because no page names it. `GuardNgin_Places::search()` opens the home page, up to three pages and the newest one of every other kind, until the parts are seen: every page once for all parts together, at most 10 pages and 60 seconds of work in one round (`find()` does the same for one part, for a click). The answers stay in the option `guardngin_places`, and the next check begins with these pages. Seen nowhere = the point says "its page is not known". A search that came to its limit goes on in the next round.
- Saved parts that nobody sees until something names them (`GuardNgin_Tools::NAMED`: the library of Divi, synced patterns) are dropped when nothing does. `GuardNgin_Places::pass()` reads all posts once for all parts, in blocks by ID, and keeps its place in the option `guardngin_parts`. `used()` gives the page, 0 (the page has to be found: a number in a shortcode can mean something else), null (nothing names it) or false (not known yet). In doubt a form is tested and never "on no page".
- Missing files in parts are the step `in_parts`, the last one of its module, so that nothing that happens there takes the result of the pages away.
- An address that is not found is one of two things. Most visitors, or at least three, came from a page of this website: something is broken there, `content-404-page` names the page and the date. Else it is an old address, `content-404`. A robot names itself as the page before, or asks for an address of signs only. Work in the dashboard is no visit, and a file in uploads that is there again is done.
- The mail servers of the domain are in the option `guardngin_mail_servers`, and GuardNgin compares them itself. Another order, other letters or no answer is no change. A change is a question for 30 days, with both answers and their dates.
- The size of the database is compared with an older one. When a table has changed from MyISAM to InnoDB since then, it needs more space for the same data, so the comparison starts again.
- When the login keys change (wp-config.php, or All-In-One Security with "salt postfix"), saved pages hold old form keys. Every request compares a sum of the keys, and the timed job `guardngin_keys` clears the cache of WP Rocket once, at most three times a day. When PHP stops in the middle, the timed job does it again; the request of a visitor never clears anything. For another page cache there is a line in History.
- `aios-keys` switches "Enable salt postfix" of All-In-One Security off when the only page cache is WP Rocket, and clears it in the same step. Two questions to the website in new requests, before and after: does All-In-One Security add something to the login keys, and does the home page answer 200? When they do not fit, the setting, its weekly timer and the page cache are put back. Not with the command of All-In-One Security, because that plans the weekly timer also when it switches off. The old values in `aiowps_salt_postfixes` stay for Undo. The next rounds take the weekly timer out once more, when a request of the same moment has planned it again. WP Rocket without a working cache (no `advanced-cache.php`, or `WP_CACHE` off) is no reason: there is no point then.
- WP Rocket clears its pages only once in a request, a second `rocket_clean_domain()` does nothing, and it remembers the folders of the first time. `GuardNgin_Fixes::rocket_pages()` clears them every time: use only this.
- `careful` in `GuardNgin_Fixes::all()`: a fix that people notice, here because everybody has to log in again. By itself it runs only in the round of the timer, between 1 and 6 o'clock at the website, not for an ignored point, and once: when somebody changes it back by hand, the point has a button and says why. The button and Undo ask first.
- What is night: `GuardNgin_Schedule::is_quiet()`, only for careful fixes. The time zone of WordPress when somebody has set it, as a city or as hours. Else the one of the server when it is not UTC: PHP says it, or the database. Else nobody knows it, and there is only the button. Since 1.3.6 the rounds and the old images go by the same time zone (`is_night()`). Only when nobody knows it they run from 1 to 6 o'clock UTC, and that can be the middle of the day there.
- A fix that changes something and then tests it calls `GuardNgin_Fixes::note()` before the change: the old and the new value are in its line in History then, and the line is open. When PHP is killed after that, the first request after 90 seconds plans the timed job `guardngin_fix_open`, and this one tests it: the line is closed as done, with Undo, or the old value comes back and the line says so. Killed there too, or stopped by an error, three times: the old value comes back without a test. When that stops three times as well, the line is closed and a person reads it. Until then the point says that GuardNgin is still testing. Nobody ends an open line without the lock, also not `deactivate()`: when another request has it, the note stays. `aios-keys`, `visitor-files`, `innodb`, `config-rights`, `file-rights` and `more-memory` do this. A change that can be tested only later answers with `waits` (seconds): its line stays open, the same timer goes on with it, and nobody reads that PHP was stopped. The rules in uploads (`guardngin_rules_open`), the rule in the cache folders (`guardngin_cache_open`), and the lines in .htaccess of the public folder and of wp-includes (`guardngin_htaccess_open`, `GuardNgin_Fixes::FILES`), have their own way back, and a fix never has both, and `cache-keys` is simply done again.
- Well-known plugins that are not on wordpress.org are in `GuardNgin_Tools::KNOWN`, with their exact main file. They have no official file list and no public update information, so the points about that only count them. A plugin in another folder is not one of them, whatever its name is.
- Every fix writes the old value down, and undo refuses when somebody changed the value since.
- A fix says "already in order" only when it has looked in the same call. The list of the last check can be empty because nobody has looked yet, and it can be old. So `cache-no-php` and `file-rights` look themselves when they have nothing (more) to do, and `visitor-files` asks the website again about folders that it remembers as closed. Not enough time for that, or no answer = "not done", never "already". A fix can answer `fresh`: nothing was changed, and the same fix runs once more in a request of its own. So `cache-no-php` does its look and its rule in two or more requests on a slow website, by the timer and by the open page. `tests/test-fresh.php` runs every fix on a website where nothing was checked, and a new fix needs a line there.
- In a network only its administrator can use GuardNgin (`manage_network_options`). A new site gets its timer when GuardNgin is active for the whole network.
- The plugin is public: no client names, no passwords, no email addresses in the code.

## Images

New uploads get their copy between two rounds, old images at night. See "Old images" below.

- Only uploads of a logged-in user who may upload files, and only when that kind of user is also the author of the image. Files that visitors send are never touched, also when they land in the media library. An image without any author, for example from `wp media import`, gets its copy at night. What the forms of visitors saved has no author either, and stays out by its folder. An image whose author may not upload files, such as a customer, is left out: the dashboard gives the number.
- An upload only goes into a queue (post meta `_guardngin_queue`). The timed job `guardngin_pictures` works on it, at most about 15 seconds per run, with the same lock as the checks. The row notes since when it waits. Is the timer lost (WordPress keeps all timers in one option, and two requests can overwrite each other), the round and the look every hour plan it again (`GuardNgin_Pictures::mend()`). A point comes only when the timer is there and did not run for a day: for the hosting company when timers of others are late too, otherwise for the team.
- A plugin that makes the sizes of an image again in every page: after three times with the same bytes, counted only in pages of visitors, there is an information for the team with the name of the plugin (`_guardngin_remade`). It ends a week after the last time.
- `photo.jpg` gets `photo.jpg.webp`, quality 80, only when it saves 10% or more.
- An existing copy stays, except when it shows an old image. When an image is replaced under the same name through WordPress, size and time of the image are compared with the note in `_guardngin_copies`, and when only the time is new, its md5 sum. An image that looks different but is younger than `SETTLE` seconds can be half-written by another visitor at this moment: nothing is deleted and no number goes away, the row in the queue gets `look`, and the timer looks up to four times before it decides. Otherwise the wrong copy goes at once and a new one is made. The same bytes again change nothing: the copy, the numbers and the queue stay. (A note of 1.4.1 has no sum, so each such image is made new once.) A file that is replaced by FTP keeps its old copy until the weekly count, which notices another size.
- The uploaded image itself is never changed.
- Written to a temporary file, opened again, compared in size, then moved in one step. A full disk or a broken image leaves the original as it was.
- Never touched: files of visitors, backup and cache folders, `-unsmushed` files, GIF, SVG, animated PNG, CMYK, images turned by EXIF, more pixels than one run can take (about 32 million).
- When an image is deleted, its `.webp` goes too, but only when the image is really gone.
- No copies while nothing sends them to browsers. See the next part. Before the first test a new image waits in the queue, and the timed job does the test itself.
- WP-Optimize, LiteSpeed Cache, Speed Optimizer (SiteGround) and Jetpack Boost do much more than images, so their image switch counts: on = GuardNgin does nothing with new images.
- Another image plugin is active: GuardNgin does nothing with new images and shows a recommendation. "Switch reSmush.it off" only deactivates it.
- With GD instead of Imagick the EXIF data and an sRGB profile are lost in the new files. An image with another profile is left out.

### Old images

- The timed job `guardngin_old_pictures` starts after the round of the night and works until 6 in the morning of the website: one part after the other, see "Schedule". When a part calls the next one, it begins no new file after 2 seconds and then takes a breath of 2 seconds: one place for PHP, and about half of the time. Otherwise (no calls, or by day) a part has 45 seconds at most, 15 of them for the images. Same rules and same function as for new uploads. Those have a timer of their own. At night they are in the same chain, at the latest when the old images are done.
- Only while browsers really get the copies, and while no other image plugin is active. There is no switch.
- **"Make the rest now"** (`GuardNgin_Pictures_Now`, for a person who may change something) starts the same parts at once, one after the other, also by day and when the page is closed. The same brakes count, with the 2 GB in a day for both together. It waits while UpdraftPlus makes a backup, while WordPress updates something, and during a round. "Stop" ends it after the image of this moment, and the night goes on with the rest after the next round. It ends by itself: everything is done, or the page says the reason in one sentence. No button when nothing is left, or when nothing could be done. The page asks every 4 seconds how far it is.
- A finished image has its numbers in `_guardngin_saved`: bytes that visitors get before and after, bytes of its copies, number of copies. An image without that note is still to do, so the job goes on where it stopped, whatever was added, deleted or made again.
- It stops for the night when the website is slower than usual for the third time (10 minutes of pause after the first two), when it does not answer, when the work is three times slower than usual, at the limit of the night (4 large proofs, so about 100 MB of new copies, or 2 GB written on the disk with all proofs), or with less than 1 GB free on the disk (100 MB on a small one).
- The limit of a hosting account is in no number that PHP can read. So the first part of a night makes no copies: the file `uploads/guardngin-space.tmp` must grow to 61 MB in at most 40 seconds, or to as much as the images that wait can need, 75 MB at most, and goes at once. 50 MB of that always stay free. The rest, 11 to 25 MB, is for the next copies. When that is used up and images still wait, there is a new proof, 4 in a night (`PROOFS`), so about 100 MB of copies. From the second one on only while the website is as fast as at the beginning of the night. The file is written in pieces of 256 KB. Every 2 seconds GuardNgin looks at the website, and a slower one ends the proof and the night. By day one proof is all. With 60 MB or less in that time the server is too slow, and there are no copies in this night. That is seen after 10 seconds. A file that somebody took away meanwhile, for example because GuardNgin was switched off, says nothing about the space.
- Before the other parts the same file must grow to three times the copies since the last such proof (8 to 20 MB), and the copies of the next minute take half of it at most. After four seconds a smaller proof is enough (at least 4 MB). All that is written in a night is counted, copies and proofs, because some hosting companies count it. Nothing is held between two parts.
- One copy that is larger than half of the proof waits for the next part, which proves enough for it. Copies over 10 MB are left out.
- The proof fails, or a copy cannot be written: nothing is written for a week, and the dashboard says that the space is nearly full. A full disk never counts as a fault of the image. New uploads then try again every hour.
- When nothing ran for three nights, because nobody opens the website then, it works by day in the same way, with five minutes of pause, and only in the background request of WordPress (not with `ALTERNATE_WP_CRON`).
- When it stops for the night, the points about images on the dashboard are counted again, from the database only.
- Each night begins with a look for images that have all their copies already, for example made on another computer. Only their numbers are noted, so thousands of them need some parts and no free space.
- How many nights are left ("115 of 128 images wait. About 2 more nights.") comes from the last three nights: images and seconds. Before the first night is over there is no number. A night that could not begin its work, because the website was slow, counts too.
- Once a week all finished images are measured again.
- `GuardNgin_Pictures::saved()` and `wp guardngin pictures` give the totals, and what the last night did and wrote. "Before" is what a visitor would get without WebP. The copies need extra space, so nothing here is saved space on the server.
- WordPress starts timed jobs when somebody opens the website. A real cron job of the hosting company is better for a website without visitors at night.

### After GuardNgin is deleted

The `.webp` copies stay in uploads, and so do the rules in `uploads/.htaccess`. The pages keep working. But nobody looks after the copies any more: an image that is replaced under the same name keeps showing its old copy.

There is no button that deletes the copies. To go back completely, first use Undo in History for the rule, clear the page cache, and then delete the copies, before GuardNgin is deleted. The last part needs access to the server: without it, ask the hosting company. Look at the list first, other plugins use the same names:

```
find wp-content/uploads \( -iname '*.jpg.webp' -o -iname '*.jpeg.webp' -o -iname '*.png.webp' \) -print
```

## The page during an update

While WordPress updates, the file `.maintenance` is there, and WordPress shows `wp-content/maintenance.php` to everybody, before the database and before any plugin. Without that file it is one line of text. WP Toolkit of a hosting panel writes one with links of its own.

- GuardNgin writes the file (`update-page`), with the name, the logo and the numbers in it. All PHP in it is the block `GuardNgin_Maintenance::HEAD`: status 503, `Retry-After`, no caching. Nothing of a request goes into it. Before it is written, PHP reads it once (`token_get_all`), and it is renamed into its place as a whole.
- The logo is the one of Divi or Extra, or else the one of WordPress, when it is a file in uploads that can be seen on white. Up to 100 KB it stands in the page, else its address. Without one: the name.
- The numbers: what a person filled in (Updates > "Visitors see your own page while WordPress updates", or `wp guardngin set`), or else the `tel:` and WhatsApp links of the home page, read every 6 days, and only when there is one of each kind. With several the one in the header and the footer counts, when it is one there. Links in comments never count: WordPress lets visitors write `tel:` there. No number, no button.
- The ring fills in 20 seconds, then the page asks for its own address, and opens it when the answer is not 503. A hidden tab waits. Without JavaScript the browser loads it again.
- `whose()`: the page of WP Toolkit is replaced by itself only when it is word for word the usual one (`KNOWN`, without its folder, icon and address). With other words or links in it, a person decides. A file of somebody else stays. A page of GuardNgin that somebody changed is not repaired in silence: it can be a sign of a break-in, and "Break-in check" says it too.
- It looks every day, because WP Toolkit writes its file again. The folder `wp-content/maintenance` belongs to WP Toolkit and is never touched.
- The page from before is in the option `guardngin_update_page`. Undo puts it back, and so does `uninstall.php`. Switching GuardNgin off leaves the page: it needs no plugin.
- When `HEAD` or the page changes in a new version, the next check writes the file again. It is known by its sum in the option, so also `HEAD` can change.
- `text( $until )` can say when planned work is over. Nothing uses it yet.

## Rules in uploads/.htaccess

| Fix | What it does | By itself |
|---|---|---|
| `webp-rule` | sends `photo.jpg.webp` for `photo.jpg` to browsers that accept WebP | yes |
| `uploads-no-php` | refuses PHP files in uploads (403) | yes, since 1.3.4 |
| `uploads-https` | leads http to https here too, when `force-https` is on | yes, since 1.4.1 |

- Both stand between `# BEGIN GuardNgin` and `# END GuardNgin`. All other lines stay. Undo of one keeps the other. The same block written by hand counts, and is left alone when it works.
- Lines of somebody else between the markers, or markers that are not one pair: GuardNgin does not write.
- Order: ask the website first (it may work already), keep the old content in the option `guardngin_rules_open`, write, ask again. Not good = the old content comes back, byte by byte. When PHP was killed, the first request after a minute does that.
- Every other byte stays, also CRLF and a last line without an end. The new content goes in a file beside it and takes the place in one step, so a full disk cannot empty the file.
- The old content is forgotten only when the file reads as before. Otherwise it is tried again after 1 and 10 minutes, 1 and 10 hours, then only by the checks. The point `files-htaccess` is red, and no other rule is written.
- One test takes 25 seconds at most. The rule counts only when the old content is still ours at the end: another request may have put it back.
- A server may follow a changed `.htaccess` late: LiteSpeed needed 6 seconds. After writing, GuardNgin asks every second until the answer is right, 12 seconds at most (`SLOW`); an error of the server ends that at once. All questions of one test together have 25 seconds (`LIMIT`): when the ones before took too long, the result is "could not be tested", never "this server does not follow". In the first 12 seconds after a rule was taken out, a check draws no conclusion and comes back in the next request.
- `Header set Content-Type image/webp env=(REDIRECT_)GNWEBP`: LiteSpeed remembers one type per address, so after an old browser it called the copy jpeg. The plain address is asked as a new, an old and again a new browser, and an image without a copy must stay what it is. A block from before 1.3.1 that passes this complete test stays byte by byte as it is, also when the rule for PHP files comes or goes beside it. Only when it fails, now or in a later check, the new lines go in. The older lines can be right now and then, so a good answer counts only after `SLOW` seconds there. When the new lines fail, the older block comes back and stays, and it is tried again after 90 days. Five minutes after the update to 1.3.1 GuardNgin tests an older block once; a complete round follows only when it fails.
- WebP is tested with one real image and its copy, as a new and as an old browser, and the files must be the same bytes. Without a copy one is made for the test. It goes again when the rule does not work.
- PHP is tested with a name that does not exist: 403 is good. No PHP file is ever written in uploads.
- What did not work is kept in `guardngin_rules` and tried again after 90 days. A rule that a person took out with Undo does not come back by itself, and neither does one that a cache mixed up.
- Cache or CDN: a header of one in an answer (`cf-cache-status`, `x-cache`, `age` with `via` and others) = the rule for WebP is not written. After writing, the plain address is asked too, first as a new browser, then as an old one. When a later check sees an old browser get WebP twice while our rule is in, the rule goes out by itself (`webp-out` in History).
- `uploads-https`: because of the next point but one, the rule of `force-https` in the public folder does not reach uploads once one of the other two rules is here, and images stayed open with http. So the same lines, with the same conditions, stand here too, between the rule for PHP files and the one for WebP. They come only while `force-https` of GuardNgin is on, and not alone: without another rule here the one above counts. Tested with a name that does not exist, over http (301 to the same address) and https (no redirect), and with a real image and its copy. They go with Undo of `force-https`, when GuardNgin is switched off, and with the last other rule. Not `RewriteOptions Inherit`: the rules from above would run after ours and see the address of the copy (`photo.jpg.webp`), and all other rules above would come along. The rules in the cache folders and in wp-includes use no mod_rewrite, so the ones above still count there.
- In a network only the main site writes. Its rules count for all sites.
- With rewrite rules of its own, uploads does not follow the rewrite rules of the folders above it any more. So GuardNgin reads those files first. Known as harmless: the lines of WordPress, WP Rocket, All-In-One Security without its rule against hotlinks, our own, redirects that ask only for https or the name of the website, and rules that can never concern uploads: a pattern that begins with `^wp-admin/` or `^wp-includes/` and has no second choice, and `!^wp-includes/ - [S=3]` (any number). This holds with every `RewriteBase` and in a subfolder, because Apache compares with the path below the folder of the `.htaccess`. It does not count when uploads itself lies in a folder with such a name. Anything else, or a file that cannot be read: the timer writes nothing, a person sees the lines and decides with the button. Lines that come later are reported (`files-parents`), never changed. The 5G and 6G firewall rules of All-In-One Security count as harmless, but they stop working for uploads too: they refuse odd requests, and in uploads there are only files that the server sends as they are.
- The rule for PHP files also refuses everything in a folder whose name ends in `.php`, images too. When uploads has such a folder, or too many folders to look at all, GuardNgin writes the rule only after a person has read that.
- A point with a question for a person (`confirm`) never runs by itself, also when an older version kept it as `fix`: `GuardNgin_Fixes::judge()`.

**Folders below uploads.** Apache does not hand rewrite rules down to a folder that has rewrite rules of its own. So there are more ways, and GuardNgin finds out which one this server knows (`GuardNgin_Below`). For some seconds it makes a folder `guardngin-test-...` in uploads, with a small PHP file that only says one word, below each way, and asks the website for it. uploads/.htaccess is not touched for that. In this order:

1. `require`: `<FilesMatch>` with `Require all denied` in uploads/.htaccess (`GuardNgin_Rules::BELOW`).
2. `deny`: `<FilesMatch>` with `Order allow,deny` and `Deny from all` (`GuardNgin_Rules::DENY`).
3. `own`: nothing in uploads/.htaccess reaches such a folder, so each open one gets our rewrite line in its own `.htaccess`, before everything else in it, between `# BEGIN GuardNgin` and `# END GuardNgin`. Only where `RewriteEngine On` is there already, and not where a rule lets files run.

The way that works there is written, tested again at its real place, and taken back when it does not work there. History names it ("Way: ..."). Why with real files: LiteSpeed looks at `<FilesMatch>` only for a file that is there, and says "not found" to a made-up name. Version 1.5.5 asked for a made-up one, so it took the lines out on every LiteSpeed server; its note about that (`below`) does not count any more. When no way works, GuardNgin tries again after 90 days (`ways`, and `notown` for each folder). A folder whose file somebody writes anew gets our line three times (`own`). Undo takes all of it out. When PHP is killed, the next check takes the line of an unfinished test and the folder for the test away (`GuardNgin_Below::mend()`).

The check looks at up to 5 folders with rules of their own: their rules are copied in such a folder for a test, and only when a PHP file opens there, the folder itself is asked for a made-up name. The answer is kept for 7 days, or until one of the files changes (`seen`).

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
- Known too are the PHP files that cache plugins write there by themselves: the ones of Autoptimize without static files (1.6.2 and later), and the page with the log of WP Super Cache (1.5.9 and later). `GuardNgin_Cache_Rule::OWN` has a sum of each whole file, with "%" in the few places that differ from website to website (`PLACES`), and only plain letters count there. One other byte, and it is a file that nobody knows. The name and the folder say nothing. The folder of the plugin has to be there too: without it the same file is one that nobody knows, because somebody could have left it, with a password of their own. A new version of such a plugin with another file needs a new sum. Visitors can need these files, so the rule is a question then.
- Two lists without any PHP in them count as harmless when the whole file is that list: the settings of Hummingbird (`wphb-cache.php`) and the websites of a network in W3 Total Cache (`blogs.php`).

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
- HSTS: 86400, after 7 days 2592000, after 30 more days 31536000. Never `includeSubDomains` or `preload`. Before each step: https address without a folder in it, certificate in order for 14 days (on the port of the address), http goes to https of the same name on the home page and on another page, home page 200. A problem with the certificate starts the time again. Not in a network, and not when another website is in a folder below (its own `wp-load.php`, or a folder named like a domain), because the file counts for that one too.
- HSTS of somebody else always wins. The line is `Header set ... "expr=-z %{resp:Strict-Transport-Security}"`: it only counts when nobody else sends the header, so there are never two, and a longer value is never replaced, not even for a moment. A server that does not know the condition gets `Header always setifempty`. One that does not know that either, or that sends the condition as a part of the value or an empty value, gets no line at all: a plain `Header always set` would hide HSTS of somebody else for good. That is information, not work, and it is tried again after 90 days. The trial finds out which. Each night the answer and the file are looked at: somebody else sends it too, then our line goes (without `max-age=0`, that would switch off the other one), and it does not come back while the other one is there and for 7 days after. With `setifempty` a server that adds its own `Header set` later sends two headers until the next night: accepted, because ours is the short one and goes then. A line for HSTS of somebody else in the file that is not sent (it can have a condition) is only named: GuardNgin changes nothing and adds none.
- Undo of HSTS sends `max-age=0` for 30 days, then the timer takes the line out. When somebody else sends HSTS, or the website answers with an error, the line goes at once. On a slow website there is no time for the whole test, so only the value of the line changes: the line itself works already.
- When GuardNgin is switched off or deleted the whole part goes at once, because nobody would take a last line out later. Lines of somebody else between our markers stay. Browsers then keep HSTS until their time is over, which does no harm while https works. History has the date, or, when the file could not be written, which lines are still in it.
- A result that did not work is tried again: a server that is late after 1 day, no answer after 6 days, a server that refuses after 90 days.
- No check of GuardNgin watches the `.htaccess` of the public folder. The file change detection of All-In-One Security does, and will name it once after each change.

`wp-includes/.htaccess` is a file of its own. `wp-tinymce.php` stays open, in an old network `ms-files.php` too. It is written only when `version.php` or `version.php/x` opens, and tested with both, with `jquery.min.js` and with the editor. The website is asked again every 6 days, the file itself is looked at every night. The check for files that do not belong to WordPress knows it only with exactly our content.

## An old settings file of PHP

`GuardNgin_Old_Ini`, point `security-php-old`, fix `old-php-ini`. An old break-in often leaves a `wp-content/php.ini` that opens what the hosting company has closed. It goes by itself, all others are only reported (`security-php-opened`).

- Only `wp-content/php.ini`, a real file with one name and the owner of WordPress, older than 90 days, and the only file of this kind on the website. A younger one can mean that somebody is here now, so it is only reported. Every line that is not empty and no remark must be a setting of `LINES` with a value that opens something, and `disable_functions = NONE` must be there. Small and large letters and spaces do not count.
- Not with another open sign of a break-in, and not when nobody looked for signs in the last 9 days. The point about this file does not stop it.
- Copy, comparison, the test of the pages, the way back and Undo are those of the leftover files below.
- After it, the notice `security-php-gone` stays for 30 days, with both days. It says "no other sign" only when Security, Files and Signs of a hack saw everything in the last 2 days.
- When the file comes back after that, it is a sign and stays: somebody writes it now. After Undo it stays too.

## Leftover files in the folders of WordPress

`GuardNgin_Leftovers`, point `house-files` in "Housekeeping", fix `known-files`. A file with another name that does not belong there stays in `files-core-extra` for a person, because it can be a hack.

| File | It goes only when |
|---|---|
| `error_log` in `wp-admin`, `wp-includes` or a folder below | The first line and the last lines are those of a log of PHP, nothing in the whole file that a log never has, no new line for 30 days, and it is not the log that PHP is told to use |
| `error_log` in the public folder, `wp-content/debug.log`, `wp-content/error_log` (`WHOLE`) | The same, also when PHP is told to write there: it makes the file again when it needs it. Not when `wp-content` is in another place. Another owner or a file larger than a copy only means that it stays. "Errors" says what goes wrong in them, so they never ask for anything here |
| `wp-admin/.rnd` | Exactly 1,024 bytes, no PHP code, and no PHP file of WordPress, the plugins, must-use plugins and themes names it |

- Both: a real file without a second name, no link on the way, the same owner as `wp-load.php`, not larger than 64 MB.
- The name alone says nothing. A sign of a hack (`SIGNS`): PHP code (each `<?`, because with `short_open_tag` PHP needs no space after it), or bytes that are no text. Such a file, a link, a second name or another owner is the point `house-files-false`, urgent, with the reason.
- What only means that nobody can judge it (`DOUBTS` and the like) is the calm point `house-files-unsure`: XML, more than 500 letters and numbers in one piece or 8 lines of them, a piece of more than 2,000 characters without a space, or more than half of the lines without a date and not of a stack trace, larger than 64 MB, another first or last line, a `.rnd` of another size. Measured on 13 real logs: at most 81 and 167 characters, and 11% of the lines. No fix and no click deletes a file of these two points.
- 30 days, because "Errors" counts the last 7 days with these logs, and somebody may want to read an older line. A log with a line of the last 24 hours is the point `house-files-log` with its last error: that must be repaired first. When all these lines are from commands on the server, there is nothing to repair, as in "Errors": the log only waits its 30 days. The last error is always one of PHP, with its day.
- Until it goes, no visitor can open it (`GuardNgin_Logs`, fix `close-logs`): a `<FilesMatch>` for exactly `error_log` and `debug.log`, between `# BEGIN GuardNgin logs` and `# END GuardNgin logs` in the public `.htaccess`. It is only written when a real log opens from outside, it is tried in a folder of its own first, and it stays only when that log is refused after it and the pages are as before. A kill, an update, switching off and Undo take out exactly these lines. Where the server does not follow it (Nginx), `house-files-open` asks the hosting company. That is something to do and not urgent.
- No such log for 30 days (`guardngin_logs_none`): the rule goes at the end of a round, with a line in History. Not when PHP or WordPress is told to write one.
- A log of the whole website that another user of the server owns stays closed, and `house-files-owner` says it. Nobody has to do anything.
- Only "Housekeeping" speaks about a file called `error_log` in these folders, whatever is in it. "Files" leaves it out, so there are never two cards about one file.
- `GuardNgin_Copies` makes the copy: gzip, name, rights, time and SHA-256, in one option for each file (`guardngin_copy_...`, not loaded at the start). It is read back, unpacked and compared before the file goes. Limits: 5 MB, 1 MB packed, 20 copies, and what `max_allowed_packet` allows. After 30 days the copy is deleted at the end of a round, with a line in History. Deleting GuardNgin deletes the copies too.
- A file that cannot have a copy must be in the newest complete backup of UpdraftPlus on the server, with the same size and SHA-256. Only the list of the zip and this one entry are read, nothing is unpacked. `house-files-backup` says why not. The free UpdraftPlus has no files of WordPress in its backup.
- The fix takes the names from the check, at most 2 days old, and looks at everything again before each file. It deletes one file by its full name, at most 20 in a round.
- Then the home page, one more page and the login must answer as before. If not, or when the next steps never come, the files come back (`guardngin_leftovers_open`).
- Undo puts the files back from their copies, never over a file that is there again. When a file could not come back and its copy is still there, the line in History stays open for it. A file from the backup zip has no Undo.
- History and the point say what was in the log (`tell()`). Only the words of PHP itself are shown, without personal data. A message that a plugin wrote itself is only counted. Of the lines `UDRPC` of UpdraftPlus the refused ones are counted; accepted ones are not in a log, and debug lines can hold keys, so no text of them is shown.

## A change in steps

`GuardNgin_Steps`, for `hide-php`, `hsts`, `close-includes`, `close-logs`, `https-address`, `force-https` and `known-files`. On shared hosting a page without a cache often needs 3 to 6 seconds, and one change has 10 to 25 questions.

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

**The addresses.** The old ones go into the option `guardngin_https_open` first, then `wp_update_urls_to_https()`, then every page cache that GuardNgin knows, the CSS files of Divi and the ready sitemaps of Yoast SEO and Rank Math are emptied (WordPress makes its own new each time). Test: the same pages, no file with http that a browser refuses, canonical, og:url and schema with https, two CSS files, an image, the login, wp-admin, and http from outside. Not good: the old addresses, and the caches once more. PHP was killed: the first request after 60 seconds puts them back.

**The rule.** First in the file, between `# BEGIN GuardNgin https` and `# END GuardNgin https`, with the safe change described above. It leads only when nothing says https: `HTTPS`, the port, and ten headers of proxies. A proxy that says nothing about http or https gets no redirect: a visit without https there costs less than a loop. The trial in a folder of its own has seen a loop before the file of the website is touched.

- "Already" only when a file of GuardNgin, the home page and another page with a question all lead to the same address with https in one step. It counts too when the redirect is a 302 or has the name of PHP in it, because hosting companies do that: the point is fine and says so, and no rule is tried. The home page alone says nothing: with a page as front page WordPress leads that one by itself (`redirect_canonical()`, header `X-Redirect-By: WordPress`), but no other page and no file. A host that does it before Apache counts.
- Many servers send files before Apache reads the `.htaccess`. When only files still open with http, the rule stays, and the point says so without work for anybody.
- Not led to https: everything but GET and HEAD, `/.well-known/`, `wp-cron.php`, `xmlrpc.php` and the answers of payment companies (`wc-api`). A 301 would lose what they send.
- A rule of somebody else that asks for https: nothing is written, the point names it. A rule that leads www to the name without it is not touched. When it comes first, http with www takes two steps.
- Somebody wrote between the markers or took them away: only the rule with its conditions goes, everything else stays. When the rule was changed so that it cannot be told, nothing is touched, and `security-htaccess` says so.
- Undo puts back the old addresses and takes the rule out, HSTS of GuardNgin first. HSTS of somebody else stays: those browsers keep to https, and that works without a loop, because https still opens.
- Switched off or deleted: the rule goes, the addresses stay https.

**Time.** See "A change in steps". The check itself has one request. When a slow website needs more than that, the point says "GuardNgin changes this", and the change looks at everything again before it begins.

**WP Rocket.** It keeps complete addresses in tables of its own (which fonts and images a page needs first), and "Clear cache" does not touch them. After `https-address`, its Undo, or a change that did not hold, WP Rocket empties the ones that have an address which is wrong now, with its own calls: `performance_hints_admin_controller`->`truncate_tables()` for the four lists, `rucss_admin_subscriber`->`truncate_used_css()` for the reduced CSS, before the saved pages are cleared. A table without such an address stays: WP Rocket would make the reduced CSS of all pages again for nothing. Somebody else changed the addresses: `security-https-rocket` counts ready entries that still have http, and the fix `rocket-lists` does the same. GuardNgin never writes in these tables. No such call in an older WP Rocket: nothing happens at all, and the point asks for an update. The addresses come back: they are in the pages. Then it is tried once more after 30 days, and after that there is only a notice for the team. The option `guardngin_rocket_lists` counts, because the log of the fixes forgets its oldest lines. Somebody who has corrected the cause can still call `wp guardngin fix rocket-lists`. The files with the reduced CSS are not read, only the address of their page.

**Old addresses.** `security-https-old` counts posts, settings and stored addresses of Yoast SEO that still have http. Nothing is replaced in the database. `guid` is never counted and must never change. Yoast makes its addresses new by itself when `home` changes.

`GuardNgin_Watch`, the time of the round and the name for the portal ignore http, https and www, so the change raises no alarm.

### Seen once after the update to 1.4.1

A sign of a break-in that somebody had closed as all right with "Ignore" is shown one more time, because older versions did not write down what the person saw. It is not a new sign: look at it again, and ignore it again when it is still all right. Other ignored points stay ignored. What was closed with "It is all right" (changes made outside WordPress) stays closed, and known administrators stay known.

### Back to 1.4.0 or older

Let a clean-up or its Undo come to its end first (`guardngin_clean_jobs` has it until then). The copies in the table `<prefix>guardngin_copy` stay, but only 1.4.1 or newer can use them, so use Undo before when you want something back. 1.4.1 to 1.5.3 delete every copy when they cannot read the list of jobs once. Ignored points stay ignored. The older versions do not look whether they have changed. A connection to GuardNgin Portal stops: use "Disconnect" before.

### Back to 1.3.9 or older

Nothing to do. The old dashboard shows the results that are there, and its next complete round makes them new. Form Vault stays on. Words, signs that stay and the days of "could not be checked" are only in 1.4.0.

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

Old logins: `session_tokens` of everybody with `manage_options`. The update has the old text as a condition, so a login of the same moment is not lost. The person who clicks "Check and fix" keeps the own login until the next night.

## Limits of "Break-in check"

- **Known administrators** count only when a person confirmed them (dashboard or command line). After the installation, and when the record for the comparison is lost, everybody has to be confirmed once. A confirmation is for the account that has the name then: an account with the same name that comes later past WordPress is unknown. That it logs in, or gets a new password, explains nothing.
- Who was administrator at the first look, when nobody was known yet, is in the signed record under `first`. A person confirms them one after the other, and until the last one the point stays calm: "not confirmed yet", with the names that are left. "Unknown administrators" is for everybody else: who came later, was away in between, or has the name on another account. After an alarm about the record nobody counts as there from the start, and neither when the record is from a version that did not keep this and was compared already: it does not say who was in the first one.
- GuardNgin keeps `wp-content/guardngin/proof-<number>.php`, a file that says "this website was looked at before". It is outside the database and empty for visitors, and uninstall deletes it. It has the number of the last record, so an old one that is put back is seen. When `wp-content` cannot be written there is none. Then an old record is not seen, and a record that was deleted in the database together with the results looks like a first check: the administrators have to be confirmed again, but nothing says why.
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

The email log keeps time, result and a masked address (`a***@example.com`). The subject only for form tests. An email that a form sends (Contact Form 7, Divi) also gets six random letters, the same for all emails of one request: they only count how many enquiries did not arrive. For that GuardNgin counts the enquiries of a time in Form Vault and Flamingo, and reads nothing of them.
Of an enquiry GuardNgin keeps only how many and when. To find second copies it compares checksums of the texts in memory, and keeps nothing of that. Its content, names and addresses stay in Form Vault.
Addresses that were not found are cut at `?`. The title of an event has no names, addresses and paths.
From the last PHP error the dashboard shows 220 characters: the kind of error and its place in the code. Addresses, numbers, values in quotes, whole paths and the text of exceptions are taken out.

Which PHP errors count: the place decides, never a word in the text. Every file of the website, its libraries and `wp-config.php` counts, also when it is not there any more. Not counted: programs outside of the website, and commands by clear marks (typed code, or a file of WP-CLI in the list of callers, packed or not). What a plugin brings along of WP-CLI is no such mark, and a timed job of the website counts also when the server starts it with WP-CLI. The libraries of the WP-CLI that runs the check are no part of the website. In doubt it counts. The point says of the others only that they look like maintenance work.

## Release

Change the version in `guardngin.php` (twice) and `readme.txt`, go through `QA-CHECKLIST.md`, then `bin/build-release.sh`. With `--publish` it signs the zip and makes the release.
**A bad release needs a higher version, never the old one again**: websites refuse a version that is older than one that they have seen, see "Signature". So repair it, raise the number, and publish that with `--urgent`.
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

- `.info` has the time of the release and "urgent", with a signature of its own. It says when a website installs, and that a release is not older than one that the website has seen. Missing or wrong: not urgent, the waiting time starts when the website saw the version, and then it is refused.
- **An older release is refused, also with a good signature.** Each website keeps the version and the signed time of the newest release that it has seen (site option `guardngin_newest`). So a stolen login at GitHub cannot bring an old hole back. For us it means: a release that is out is never taken back. When it is bad, make a higher version: websites that have seen the bad one do not take the one before. `bin/sign-release.php` stops when the clock of the computer is behind the files in the zip.
- The same for Form Vault, by its version only, because its releases have no signed time (`guardngin_vault_newest`).
- Once: `php bin/make-key.php | <password store>`. The private key goes to stdout only, the public key to the screen. Put the public key in `PUBLIC_KEY`, before the first site gets the plugin.
- Every release: `bin/build-release.sh --publish` with the private key in the environment variable `GUARDNGIN_SIGNING_KEY`. Never in a file, never on GitHub.
- `PUBLIC_KEY` is empty: no updates at all, only "Upload plugin" by hand.
- Private key lost, or in wrong hands: make a new pair and upload the new version by hand on every site.
- Not covered: a zip that an administrator uploads by hand is not checked.

## Standard plugins and settings (1.6.0)

`GuardNgin_Standard` compares the settings of a plugin with our standard and sets them. What a plugin needs is in one class of its own,
`class-guardngin-standard-<id>.php`: `aios`, `firewall`, `login`, `updraft`, `rocket`. `GuardNgin_Standard_Profile` says what every function has to do.

Only one change over several requests is open at a time: the settings of a plugin, the change of the cache plugin, or a change of `.htaccess` or the addresses
(`GuardNgin_Steps`). Each of them compares the website with how it was at its start, so it would take any other change for its own fault. The door for all is
`GuardNgin_Fixes::busy()`: every click and every Undo get a sentence meanwhile. The round of the night waits for the end (`GuardNgin_Runner::WAITS` at most), then the
next one has its turn. The clean-up after removed plugins has the same place: these two kinds never run beside each other.

The timers of these changes go through `GuardNgin_Schedule::may()` like the round: they take the lock of the server, so other websites of it wait, and the end of a request calls
the next one. Work that has begun never waits itself, or the website would stand there half changed. Only a new look at the settings does, and the clean-up as long as nothing is moved aside
(`GuardNgin_Clean::is_half()`). The test of the addresses of Redirection waits too, and goes on at once after each piece. A backup that GuardNgin has started
takes the lock too, as long as UpdraftPlus works in that request.

A plugin that GuardNgin itself has switched off (the old cache plugin, WPS Hide Login, the old plugin with the enquiries, Redirection) stays 30 days for Undo.
`GuardNgin_Fixes::kept()` knows them with their day. The points about plugins that are off say "kept until", and whoever builds a button that deletes plugins
has to leave them out.

Every list of active plugins goes through `GuardNgin_Plugin_List::change()`: WordPress writes the whole list back, and that would undo what somebody else has
switched off or on in the same moment.

- **By itself on every website:** settings of the kind "safe". They only make the website safer, and no visitor and no editor notices them. **By itself only on a new
  plugin:** the kind "new", where GuardNgin has installed the plugin or nobody has ever set it up. Else they are one list, and a person clicks once.
- **Steps:** the change is noted in the database, tried in a folder of its own when it is for `.htaccess`, written, read again, and the website is tested (home, another
  page, login, REST). Not as before two times: the old values come back, and this setting is never tried again. No answer: another night.
- **PHP is killed:** the next request goes on with the note. A step that broke off three times goes back.
- **Somebody changed a setting:** GuardNgin looks an hour after somebody has saved. Then it is a notice for 7 days with both values and the time. A safe one goes back once by
  itself. After that it stays.
- **The page:** after a work of several requests its part of the checks runs again (`part()`), or the page would show the old points until the next weekly round.
- **Plugins that GuardNgin switches on or off itself:** WordPress tells nobody about it (silent), so GuardNgin tells `GuardNgin_Watch`. Else it is a "change made outside WordPress", a sign of a break-in.
- **Undo** puts back what is still as GuardNgin has set it.

### Installation

All-In-One Security and UpdraftPlus come from wordpress.org, only when no other security or backup plugin is there. What happens when somebody removes them stands in the
next part. Every file is compared with the list of wordpress.org. One try a night, three in all, and a copy that is half there is repaired. A file that is not in the zip
is never touched. While the new plugin is tested, a note is in the database: when PHP dies then, the plugin is switched off again before anything else loads.
PHP dies before the files are compared: they are fetched and compared again.

- **Another plugin of the same kind:** `PLUGINS['others']` is the list of the known ones. Beside them nothing is installed, not with a click either.
- **One that nobody has thought of:** its name, its folder, its description, or its words on wordpress.org say security, firewall, malware, brute force, login limit or backup. Loader files of the hosting company count
  too. Then nothing is installed by itself, and a point for the team asks what it is. A click installs. wordpress.org is asked once for each plugin; without an answer it is another night.
- **A folder with the name of the plugin, and the plugin is not in it:** not touched, a point for the team.
- Plugins go on and off with `GuardNgin_Plugin_List`, so what somebody else changes in the list in the same moment stays.

### A plugin that somebody removed

All-In-One Security, UpdraftPlus and Form Vault come back by themselves, because a client can delete one by mistake. `GuardNgin_Return` notices it in every request
(two hooks, and one question for a file in the list of plugins that is gone), and its timer does the rest with `GuardNgin_Return_Work`, never the request of the person.

- **Deleted:** within an hour. **Only switched off:** after 24 hours, because people do that for a minute to look for a fault. The installation is the one from above, with all its
  conditions and tests. Worse than before: off again, a point for the team, no second try. It could not be installed: three tries, after an hour and then once a day.
  Deleted or switched off is looked at every time, because the files can go or come back without a word.
- **The folder of All-In-One Security is gone, and nobody did it in wp-admin:** after 24 hours. People who have locked themselves out do that to get in.
- **Away for more than 7 days:** a question with two buttons, "Fix" and "Leave it off" (`standard-<id>-leave`, `vault-leave`, both with Undo), whatever stood in the way until then. GuardNgin itself was
  off for more than two weeks: the same, because nobody knows when the plugin went.
- **The second time within 12 months:** the same question, so a plugin comes back by itself once in a year at most. Also when a person takes the installation back with Undo, and for a plugin that was
  gone before GuardNgin knew this rule. UpdraftPlus that was deleted before GuardNgin could look at it: a question too, because it can have been the paid version.
- **Not:** when GuardNgin itself switched it off, beside another plugin for the same work, in a network, during an update, a takeover or another change of GuardNgin, when files cannot be changed here
  (`DISALLOW_FILE_MODS` and so on: then a point for the team), and the free UpdraftPlus never in the place of a deleted paid one.
- **Its settings:** `guardngin_standard` holds what GuardNgin has seen last, and that does not change while the plugin is away. `standard-<id>-again` sets it, step by step and with the tests of every
  other change. The address of the login page stands in `guardngin_return` until it is back, and comes before everything else. It does not work in the test: `updates-back-login`.
  History says at which address people log in now. That text stays on the website: only titles leave it.
  Passwords, keys and the access to another storage are never kept: when the backups went to another place before, `backup-place` asks for that.
- **On the page:** while it is away one line says when it comes back. After that `updates-back` for 7 days, and History says who removed it and when.
- **WP Rocket:** GuardNgin cannot install it, so a deleted one is a point for the team. Switched off, with its files and its licence still there: on again after 24 hours with the small steps and
  tests of `GuardNgin_Cache_Swap` (`cache-swap-on`). Of its settings GuardNgin also keeps the lists of what it leaves alone (`GuardNgin_Return::LISTS`), without entries that look like a key or
  an email address. When somebody installs it again, they come back where its own lists are empty. The home page is opened before and after: worse, or no answer, and these lists are empty again,
  with a line in History that has them.

### All-In-One Security

- The login address stays, "salt postfix" stays off, and no address is blocked for ever.
- **The lock:** after 5 wrong passwords within 5 minutes nobody with the same internet address can log in, for up to 60 minutes. In an office that is everybody there. The rest of the website
  opens as before. The way back without wp-admin is one line in wp-config.php, and it goes away again when the reason is found: `define( 'AIOS_DISABLE_LOGIN_LOCKOUT', true );`
- **Behind a proxy** (Cloudflare, a firewall of the hosting company) PHP can see the address of the proxy instead of the one of the visitor. Then one robot locks everybody out.
  - Signs: headers of a proxy with another address (seen when somebody opens wp-admin, and when GuardNgin asks its own website), a visitor with an address inside the server, or at least 3 people who
    logged in lately, all with one address. A header that only one company sends (`CF-Connecting-IP` and its like) always counts, also when another header has the same address as `REMOTE_ADDR`.
  - **No sign is not "no proxy".** GuardNgin sets the lock by itself only after a person who may manage the website was in wp-admin without a sign. That counts for 30 days. No answer to its own
    question says nothing. Until then a notice, and after 7 nights a point for the team: log in once.
  - **A sign comes later:** a lock that GuardNgin has set by itself goes off at once (`standard-aios-unlock`), with the locks that run at that moment, because the setting alone does not end them. When this
    is broken off, the next night tries again. A lock that a person has set stays. In both cases a point names the setting of All-In-One Security. When that is right, the lock comes back by itself.
  - Kept are only names of headers and days (`guardngin_standard_proxy`), never an address.
- **New accounts that wait for an approval** are not a part of the standard, and GuardNgin never switches that on: a shop, a plugin that GuardNgin does not know, or the theme can make accounts, and then every
  customer waits. Where it is on already, GuardNgin leaves it alone. Can visitors make an account, a point has a button that switches it off (`standard-aios-approval`), urgent while accounts are waiting. Can nobody
  register and still accounts wait, a point for the team counts them and says what to do (`standard-aios-waiting`). While the approval is on, GuardNgin looks every night who waits.
- **Settings that fit only for a time:** no news feed (RSS) while there is no post; the small sum at "Lost your password?" while nobody has an account who does not work on the website; the one at the registration while
  there is no shop and no plugin with members; and two switches while nobody can write a comment: comments of robots go to Spam (`enable_spambot_detecting`), where nobody looks, and no comments through a proxy
  (`fw_forbid_proxy_comments`, only without a sign of a proxy), which the plugin throws away without a trace. When that ends, GuardNgin switches them off by itself (`standard-aios-ended`), the next night at the
  latest. Without an answer of the database nothing changes. The ones of a person stay.
  - Nobody can write a comment: closed for new posts, no post or page with open comments (images count where they have pages of their own), and no reviews of a shop. When somebody opens comments in Settings >
    Discussion, on one page, or as reviews of a shop, GuardNgin looks at once. When switching them off does not work then, it tries again after 45 minutes, up to six times in a day.
    What was opened without WordPress saving a page (in the database, by an import or a filter) is seen the next night.
- **Only for the score of the plugin:** the two lists of addresses (never locked, and blocked) are on and empty. They do nothing until somebody writes an address into them, and the texts say so. A person
  who switches one off is not asked, and GuardNgin does not switch it on again.
- **The login page says when the lock ends** (`GuardNgin_Login_Note`): "Too many login attempts. Please try again after 3:45 PM (in about 40 minutes)." The time is the one that the plugin keeps for this address, in the time
  zone and the format of the website. The same words for a name that exists and for one that does not. Also at a hidden login address, and from the wrong password on that made the lock. "Lost your password?" is not
  locked, so the page has a link to it. An address that is blocked for ever gets no words: the plugin sends it away before the login page.
- **6G is complete.** Its part "Block query strings" stops many questions for files of the server, SQL with a quote, PHP functions and scripts behind the question mark. It also refuses every address with `|`, `~`,
  `<` or `>` there, and names of advertisement campaigns can have them: they use only letters, numbers, - and _. The point `security-ad-links` asks the home page of every website once with such a link.
  Is it refused, the log of this firewall says whether visits were refused for their address in the last 7 days: nobody = fine, somebody = a point for the team, which goes away after 7 days without one. The log
  has no addresses, so an attacker counts too. GuardNgin leaves its own questions out (`guardngin_ad_links` has their times), and when its question of this moment is not in the log, the log says
  nothing: then, or with another firewall, the point stands for the team until somebody has looked at the names of the campaigns. One website without this part: `define( 'GUARDNGIN_6G_QUERIES', false );` in wp-config.php. What a person has chosen in the plugin stays.
  The other parts refuse every path with a comma, and every program that calls itself python. That can be the connection to a stock or bookkeeping program.
- **The time of a lock:** the plugin locks for 3 x "time of a lock" x (wrong passwords + 1), at most the longest lock. With 5, 30 minutes and a longest lock of a day
  that is 10 and a half hours for somebody who mistypes. So 60 minutes is the longest lock of the standard. When a person has chosen a longer one, GuardNgin asks.
- GuardNgin writes the file of the firewall and `.htaccess` itself, each one in one step. The plugin empties them first.
- **Early firewall:** `aios-bootstrap.php`, a line in `.htaccess` or `.user.ini`, and a loader in mu-plugins. wp-config.php is not changed. Everything is tried in a new
  folder first, because PHP reads `.user.ini` only every 5 minutes. On the way back the firewall goes out of `aios-bootstrap.php` first, that counts at
  once. **The file itself stays for ever:** PHP can still ask for it, and without it every page would stop.
- **When a website moves to another folder or server:** the line in `.user.ini` (or `.htaccess`) has the full path of the file, and at a new place every page is an error 500. In the new folder delete `.user.ini`
  (or the block "AIOWPSEC Firewall" in `.htaccess`), and then `aios-bootstrap.php`; when the website was opened there already, wait 5 minutes between the two. Then the point "Somebody changed settings of the
  early firewall" has a button that sets it up again. An Undo before the move is not needed, and after an Undo there is no button to set it up again.
  A path that survives a move does not help: the plugin writes the full one again when somebody opens wp-admin (tried with 5.5.1).
- **WPS Hide Login:** with both plugins on and the same address there is no login page at all. So one question to the database switches one off and the other on.
  GuardNgin does not do it when All-In-One Security has another address, an allow list or a secret word: a person could be locked out.
  The page that somebody gets at wp-admin without a login (`whl_redirect_admin`) moves too. When All-In-One Security cannot show the same one, a person clicks and reads what changes.
  The address stands in nothing that GuardNgin keeps: History says "the one of WPS Hide Login", and Undo reads it from the settings of that plugin, which stay.
- All-In-One Security tells no page cache to leave its login page out. GuardNgin does that (`DONOTCACHEPAGE`), because nobody can log in with a saved one.

### UpdraftPlus

- Every week, files and database together in one run, on the server of the website. **8 are kept, or 6, or 4** (`GuardNgin_Backup_Space`).
- **A schedule that is more frequent stays** (every day, every 12 hours, every few days), also when somebody clicks for the standard: a shop would lose orders. The question says so. Only one that is rarer than weekly, or none, becomes weekly by
  itself. The same rule for the space counts, but so many are kept that the website can go back 8 days at least: 8 of a daily backup, 16 of one every 12 hours. Where these do not fit, nothing is changed, and the team reads it. Somebody chooses another good schedule after GuardNgin: one line in History, no point.
- **Files weekly, database daily:** both stay, and each has a number of its own. Of the more frequent one 15 days are kept, so that the last two complete backups stay complete. UpdraftPlus puts both into one backup when they begin within 10 minutes, so
  GuardNgin lets a new schedule begin with the next run of the other half. A set that has only one half then is no incomplete backup (`half()`). No database schedule at all: it goes with the files.
- **Fewer copies: one rule**, because UpdraftPlus deletes the oldest ones, and nobody brings them back. GuardNgin lowers only a number that it has written itself (`mine()`), and only when two files of cPanel say that the copies do not fit. The two are
  at least 12 hours apart, and each one is newer than the last change in the folder of the backups (`look()`: `less`, `down`; `keeps()`). In every other case the number stays, and the team reads why: a command of cPanel or a person of the team has said
  it, the file is old, the backups go to another place too, another schedule needs fewer, or a damaged backup is gone. Each step down needs two new files, and after one step a new complete backup (`fewer`): only with that one UpdraftPlus deletes the oldest, and nobody can see before it whether the step was enough.
- **A number of a person** is every number that GuardNgin has not written itself, also when it is 8. Is it changed after GuardNgin, History says so in the next check, also while nobody knows the space. It is never lowered without a click. No room for it: a point for the
  team (`backup-room`). A person saves a number in the moment in which GuardNgin writes: the one of the person stays, History says it, and it is no failure. Only a
  profile with `theirs()` can tell this, because other plugins change a value while they save it.
- **How many fit:** what is in use without the backups + (number + 1) x the largest of the last three complete backups. The one more is the new one: UpdraftPlus deletes the oldest only after it.
  8 or 6 when that is at most 80% of the hosting account, 4 when it is at most 90%. Not even 4: nothing is changed, and a point for the team (`backup-room`) says what takes the space and how much is missing. A schedule that is
  there stays, one a month for example, and nothing else says it a second time.
  What is still to come may also take at most 90% of what is free on the disk of the server.
- **Who knows the space:** first a small file in the home folder of the account, `.cpanel/datastore/_Cpanel::Quota.pm__<account>`. There cPanel keeps what it shows under "Disk Usage": used, limit and left in bytes, and the same for the number of files.
  GuardNgin reads the disk quota of the account from cPanel in this file and opens nothing else in that folder. It must be a real file of the same owner, not a link, at most 1 KB, and the three numbers must fit together; else it counts as not there.
  The same when the files of the backups alone have more than what is in use, or more than the limit: then the numbers are in another unit, such as KB (`possible()`, also for the two programs).
  The home folder is the last folder above WordPress with the same owner. The same file in a folder below it is a copy from another place, and nobody reads it. May PHP not look so far up: nobody knows.
  Then cPanel's command (`uapi Quota get_quota_info`) and the program `quota`, 6 seconds at most. On servers with CageFS both do not work for a normal account. `disk_free_space()` is the whole server, so it is never taken for the account.
- **How old the file is:** it counts when it is at most 2 days old and newer than the last change in the folder of the backups. GuardNgin adds nothing to an older one and takes nothing off: it cannot know what UpdraftPlus has deleted since. Of an older one only the
  limit counts, up to 90 days: no number of backups goes up or down because of it, no backup is stopped, and GuardNgin looks again every night until cPanel has written a new one. Is nothing known from before, 4 are kept when they fit. After 90 days it
  counts as not there.
- **No limit** (0 or nothing in its place): only the free space on the disk of the server counts, see above. The number of files and its limit are only kept; no point is made of them.
- `wp guardngin backup --dry-run` asks and counts now, and changes nothing.
- **Nobody tells the space:** a person enters it once: the button "Enter the space" at the point `backup-account`, or `wp guardngin backup --space=<MB> --used=<MB>`. After 90 days it is asked for again, and earlier when the
  limit in the file of cPanel is another one than on that day. Until then: 4, and no schedule by itself when one backup has more than 2 GB or could not be measured. An answer that is missing one day never makes the number smaller.
- **GuardNgin looks again** once a week and after each finished backup, and every night while the numbers are old or too much was in use. It goes one step up, or one step down by the rule above (`standard-updraft-number`, with a line in History and Undo). With a place for
  the backups outside of the server a higher number is always a click: GuardNgin cannot see the space there.
- **When:** between midnight and 4 in the time zone of the website, one hour before the round of GuardNgin, so the minute is another one on each website. There is a complete backup already: 7 days after it. UpdraftPlus wants to take
  a time at night itself, but it counts the time zone twice, and in Malaysia that is a working day.
- **A timer that is gone** is set again, and never taken for the wish of a person: WordPress keeps all timers in one option, and two requests that write it in the same moment lose one.
- **Nothing is set** while UpdraftPlus makes a backup, or when another backup plugin is the one in use (UpdraftPlus without a schedule and without a backup in the last 30 days).
- **Before a weekly backup starts** UpdraftPlus asks GuardNgin (`updraftplus_boot_backup`): less free space than the last complete one has = it does not start, a line in History, and the point `backup-room`. Only new numbers stop a
  backup: the time of the folder is noted before UpdraftPlus opens its log (`begins()`). A full account stops the email and the website. "Backup Now" by a person is never stopped.
- **Damaged backups do not count.** When the disk was full, a zip has no end, and UpdraftPlus lists it all the same. At night `backup.whole` opens every file of every backup once: the list at the end of each zip, and the last line of
  the database. What was looked at is remembered by name, size and time. UpdraftPlus counts a damaged one, so GuardNgin sets its number higher by one. When it is gone, the number stays as long as all of them fit. Nothing is deleted because of it.
- **A backup without some files does not count either** (`GuardNgin_Backup_Names`). On a slow server the closing of one zip can take minutes, UpdraftPlus sees no sign of life and starts a second run beside the first, and both write. Then one zip is there
  twice and another one never came; all sizes are right, every file opens, and UpdraftPlus says "complete". So `backup.whole` compares names after it has opened the files: every file of uploads, plugins and themes that is an hour older than the
  backup (date and last change), that can be read and that UpdraftPlus does not leave out must be in a zip. Only the lists at the end of the zips are read. From 20 files or 25 MB on the part is not complete: UpdraftPlus loses whole portions (up to 500
  files or 25 MB) or whole zips (25 MB at least). Fewer are only mentioned. Each backup once, the newest first, up to 240 seconds a night; 200,000 names need about 3 MB of memory. Backups in another storage cannot be compared, and count as before.
  Nothing of an incomplete backup is deleted. The last complete one gets the mark "always keep" until a good one is there (`GuardNgin_Backup_New::hold()`), and no number goes down meanwhile. Deletions and updates wait until the newest one is compared, three days at most. An update with tables too large for a copy
  waits one night only, because it can close a known hole (`GuardNgin_Check_Backup::last_sure()`).
  Then GuardNgin has one new backup made by itself (`GuardNgin_Backup_New`). Are files missing in that one too, or in the weekly one that came in its place, there is no third by itself: a person reads to press **Need help?**, until a complete one
  comes. An older backup with missing files does not count and is no point. Before the new one starts, GuardNgin sets the largest size of a zip (`updraft_split_every`, 400 MB when nobody has set it) to 25 MB, or to 50 MB for a backup of more than
  5 GB, with one line in History. Only when two runs have crossed: a zip is there twice, or the log of UpdraftPlus has lines of an older run after a newer one began. PHP writes the whole zip once more at each closing, so a small one makes the silence shorter. It does
  not rule out that two runs cross. GuardNgin never takes the number back. Left `.tmp` files need nothing: UpdraftPlus deletes them itself twice a day when they are older than 12 hours (`updraftplus_clean_temporary_files`, tried with 1.26.17).
- **How old:** after 8 days without a complete backup GuardNgin has a new one made; that does not help = a point for the team. After 15 days a person in WordPress sees it too (`GuardNgin_Check_Backup::LATE`, `LOST`).
  A person wants one backup a month: 31 and 61 days.
- **Old files** that UpdraftPlus does not list any more: since 1.7.2.1 they go by themselves at the end of a round, without a point and without a button, with one line in History. Only when every rule of `GuardNgin_Backup_Old::why_not()` is met, asked again before each file: older than 90 days before GuardNgin came, older than every listed backup, and the newest listed backup is complete and was opened. What stays is only a fact for the team.
  there is no complete backup in the list: then the list itself can be what is lost.
- The free version cannot save wp-admin and wp-includes. The paid one can, and then it is in the standard too.

## Backup, cache plugins and WP Rocket (1.6.0)

### Can the newest backup be opened?

`GuardNgin_Backup_Look` reads the newest finished set of UpdraftPlus in portions: are all parts there, is every zip whole (its list at the end, and some files are unpacked and
compared), does the database end properly and has it the main tables, and is it much smaller than the set before? A backup in another storage, with a password, or too
large for one request is "could not look", never "fine".

- **Damaged, too old, or none at all:** GuardNgin asks UpdraftPlus for a new backup at night, when there is space. A file of the newest set that has another size than UpdraftPlus noted
  counts as damaged too, also when an older set is complete (`backup-damaged`). Older sets get the mark "always keep" first,
  so that a good one is not deleted for the new one, and the mark goes away after it. Only when that does not help too it is a point for a person.
- **Space:** `disk_free_space()` knows the disk, not what the hosting account may use. When cPanel says it, the free space is compared with the last complete backup. Otherwise a file grows up to the size of the backup (500 MB and 10 seconds at most) and is deleted at once, the
  same way as for old images. It cannot grow = no backup is started. Nobody knows = the backup is started, and the message says that GuardNgin cannot see the space.
- UpdraftPlus sends its own report when the website has set an address for it. GuardNgin sends none.

### WP Rocket in the place of another cache plugin

`GuardNgin_Cache_Others` knows ten plugins: their files, their lines in `.htaccess`, and which pages they never save. `GuardNgin_Cache_Swap` does the change by itself at night, or after a click, one small
step for each request: look, old one off in its own way, its lines out, test without any cache, WP Rocket on, its settings and lines, test again. `GuardNgin_Page_Test` compares the pages
with those from before, with all their CSS and JavaScript files.

- **Something is not as before, or PHP was killed three times in the same step:** the old plugin comes back, with its files and lines. A kill at any other moment: the next request goes on.
- WP Rocket is the only cache plugin. When it has the place of the old one, `GuardNgin_Goes` deletes the old one with a copy and its backup rule (`GuardNgin_Cache_Only`), and Undo brings it
  back. Without WP Rocket on the website the old one stays, and a point says so.
- `GuardNgin_Plugin_List::change()` is around every switch of a plugin: WordPress writes back the whole list of active plugins that it has read before. When a person switches GuardNgin or
  any other plugin off in the same moment, the old list would bring it back. Here only the one change goes into the list that is in the database at the moment of writing.
- **The website gives no answer to its own questions any more** (none in the whole request, and none to one more question): GuardNgin does not wait for more rounds, because each one holds a
  PHP process for up to a minute. It goes the way back without tests and says that somebody has to look at the website.
- Pages that the old one never saved are not saved by WP Rocket either. A rule that WP Rocket cannot express is named in History.
- A shop with an object cache is a question of its own, because the object cache goes too.
- A new `.htaccess` counts after 12 seconds, because a server can read it late. In that time only the home page is asked, so 3 seconds for a page are still possible.

### Standard settings of WP Rocket

`GuardNgin_Standard_Rocket` works in the frame of `GuardNgin_Standard`. What each setting is, and why, stands in `settings()`.

- WP Rocket is always ours, as UpdraftPlus (`firm()`, decided on 2 January 2027): all settings of the list, also those for CSS and JavaScript and the five switches of Divi, are set by themselves in every check, whoever has changed them. One step after the other, each with its test of the pages, and a step that makes a page worse goes back and is tried again after a month. `visible()` keeps Undo: what a person takes back with it stays like that on this website for good. What a browser does with a page nobody sees here, so `standard-rocket-look` tells our team to look once. It is a fact in the report, not a notice.
- **Fonts on the website itself** only when both addresses under Settings > General begin with https. WP Rocket makes the reduced CSS new after it.
  WP Rocket fetches the files of the fonts while a visitor waits for the first page (116 files took 101 seconds on a real website). So `GuardNgin_Rocket_Fonts` lets it fetch them before, in
  pieces, while the setting is still off for visitors. Only when they are there it is switched on. A page that gave no answer says nothing about its fonts: then another night.
  While a page is made WP Rocket asks Google nothing any more, neither for the CSS nor for the files (`GuardNgin_Standard_Timer::fonts()`). All files of an address are here: it gets the answer that
  Google gave to GuardNgin (`cache/fonts/<id>/google-fonts/guardngin`, 50 at most). If not, the page keeps the address of Google as without the setting, and the timer `guardngin_rocket_fonts` fetches
  the files 5 minutes later, 20 addresses at most. A file counts only when it is a whole font: its first bytes, and the length that it gives itself (WOFF2, WOFF, TrueType,
  OpenType, a collection, EOT). Another one, such as an error page or a file that was cut, is deleted and fetched again, and after some tries the page keeps the address of Google. Such a page has its own fonts as soon as WP Rocket makes it new. WP Rocket empties the addresses that it puts into the head itself when it gets no
  answer, so GuardNgin puts them back there (`head_again()`).
- **Divi galleries:** these pages get the mark `_rocket_exclude_defer_all_js` together with the setting, so they load their JavaScript as before. With a gallery in a template of
  the Theme Builder the setting is refused.
- **The test:** the address that visitors use against the same address with `?nowprocket`, one page of each kind, with all CSS and JavaScript files, and the home page as a phone. Worse two times:
  the old values come back.
- When a person saves the page of WP Rocket, it writes its small files and its lines in `.htaccess`. At night nobody does that, so GuardNgin does it, and tries the lines in a folder of their own first.
- `update_option( 'wp_rocket_settings' )` lets WP Rocket change more than was given. GuardNgin keeps only the names of its files and its licence from that.

## Redirects (1.5.0)

`GuardNgin_Redirects` is in every request and small. Everything else (`GuardNgin_Redirect_*`: list, test, slugs, care, move, out, rest) is loaded only when somebody works with the list. Table `<prefix>guardngin_redirects`, and `<prefix>guardngin_missed` for addresses that visitors do not find. At most 10 new ones in a minute come in, of visitors and of robots each (`GuardNgin_Redirect_Care::IN_A_MINUTE`), and old ones go once in a minute: one scanner cannot fill the list. An address that is in the list counts always.

- **For a visitor.** One hook on `template_redirect`, at -1000. A page that exists costs no question to the database, one that does not exist costs one, with an index. The only redirects in front of a page that exists come from the plugin Redirection. A redirect is never kept by a cache (`nocache_headers()`, `DONOTCACHEPAGE`).
- **Before it is saved** GuardNgin asks its own website: is there a page at the old address, does the new one open, does it go in a circle? `X-GuardNgin-Look` with a key of the website switches all redirects off for that one request. Another website is opened once, when a person saves it, and never at night.
- **Another website** needs a yes. The yes is kept with a sum over old and new address (`okay`), made with the security keys of the website (`GuardNgin_Watch::seal()`), so whoever can only write in the database cannot make it. Until 1.5.4 it had no secret: the first request after the update that is not one of a visitor makes the sums new. With new security keys no yes fits any more, and GuardNgin sends nobody there. That is never silent: the first request in wp-admin, of the timer or of WP-CLI sees it (`keys`, a mark of the keys in the option `guardngin_redirects`) and puts `redirect-keys` on the dashboard at once, with an event. Its button "They are right" is for all that stand in the point (30 at most, then the next ones), with Undo. Only those count that had a yes before and that nobody changed since (`guardngin_redirect_keys`, with a seal: a list without a fitting one counts as empty). Everything else stays `redirect-other`, a sign of a break-in without a button, and so do all of them when `redirect-other` was already there before the new keys. The same after going back to 1.5.4 by hand, because that version does not know the new sums. When somebody writes another address into the table past GuardNgin, the sum is wrong: nobody is sent there, and `redirect-other` is a sign of a break-in.
- **By itself at night** (`redirect-found`): asked on two days, exactly one page has the same last part, and this website itself proves the address: a page in the trash, an old name that WordPress remembers, `/kind/name/` of a kind that no plugin knows any more, a file of the media library, or a link on an own page or in a menu. Nothing that a request says is a proof, also not its `Referer`. Everything else is a suggestion on the page. 302 at first, 301 after 30 days, 25 in a night, 200 at most.
- **Killed at night.** `redirect-found` and `redirect-tidy` write their line in History before the first change (`GuardNgin_Fixes::note()`): the last id of the list, or the redirects as they were. A later request finds by that what was really done, and closes the line with an Undo for exactly these. Without the line nothing is changed.
- **Every hour** (`GuardNgin_Again`) the list only looks, at 20 redirects with a problem at most. It repairs nothing then.
- **From Redirection** (`GuardNgin_Redirect_Move`). The copies wait in the table with `active = 2`, where no visitor sees them. Every address is asked twice: as it is now, and with the copies. All the same: Redirection is switched off, and a part of the addresses is asked again. The page does it in pieces, and without the page the timer `guardngin_redirect_move_on` goes on, one website of a server at a time. What cannot be proven (conditions, a random post, its settings for https, www and headers) stops it before it begins.
- `guardngin_redirect_move` keeps the phase. After the change it is `done`, with a sum of the list of Redirection. `GuardNgin_Clean_List::ready()` asks for both: the tables of Redirection can be cleaned up only while its list is the one that was taken over.
- Somebody else changes the list of plugins in the same moment: see `GuardNgin_Plugin_List`. GuardNgin itself is switched off then, or after PHP was killed in the middle: Redirection is switched on again, after WordPress has written its list (`release()`).
- While another work over several requests is open (see "Standard plugins and settings"), the change waits in the phase `ready`, and the timer asks again. `redirect-found` and `redirect-tidy` wait for the next night.
- Undo compares both lists first. A plugin that was deleted and installed again has an empty list, and the redirects in GuardNgin are the only ones then. They stay.
- The plugin Redirection is active: GuardNgin makes no redirects by itself and counts no addresses.
- `uninstall.php` leaves the table with the redirects, unless `GUARDNGIN_REMOVE_ALL` is true in wp-config.php. Until 1.5.1 the page had a box for that. Who ticked it has the option `guardngin_redirect_leave`, and it still counts.
- **The list as a file**: `wp guardngin redirects --export=csv|htaccess|redirection` writes it to the screen. When the database gives no answer, it is an error and not half a list.
- **Pages not found** (`GuardNgin_Missing`). An address is worth a look from 10 visits of real browsers on 3 days in the last 30. The own list cannot tell visitors apart, so at most 4 visits of one day count. The list of the plugin Redirection can, so there they must come from 3 visitors. After a week without a visit it is over. Everything else is ignored, and the page says why in a few words: robots, programs, a guessed name, too few days. Our own tests (`GuardNgin_Own_Visit`) are not in the list. GuardNgin keeps the address, the day, the number, and whether somebody came from another website, for 30 days. Nothing about the visitor.
- A web server that answers "not found" for an image itself never asks WordPress. GuardNgin says so when such a redirect is saved.

### Back to 1.4.1 or older

The older version does not know the list, so no redirect works. Before that: History, Undo of "Take the redirects over from the plugin Redirection", or save the list with `wp guardngin redirects --export=redirection > redirects.json` and import that file in Redirection.

## Comments, copies of All-In-One Security, WP Rocket (1.4.1)

- `GuardNgin_Runner::MORE` adds steps of own files to a module: `cache` (`GuardNgin_Rocket_Look`), `content` (`GuardNgin_Idle`), `security` (`GuardNgin_Aios_Copies`). The files of the modules stay as they are.
- Comments: they go off by themselves only when nobody uses them. Every approved comment counts, also the reviews and lessons of other plugins, which have types and states of their own. Only what a program or the team writes is left out (pingbacks, notes of orders, logs, the sample of WordPress), and spam. A comment that waits for approval does not count, but the point says how many wait. A shop with reviews keeps comments, because a new product takes the same setting. A question that failed is never "no comment".
- Undo of it opens new posts again. Posts that were written in between keep their own setting, because nobody knows which of them a person has closed. The message says how many.
- `aiowps_backups` and `uploads/aios`: one file of each ending is asked for, because a server can refuse `.sql` and give out `.zip`. "Closed" needs a refusal for every one. Only the answer code is read, one byte at most. With only PHP files inside, GuardNgin writes a file of its own (`guardngin-test-*.txt`) for the question and deletes it after it. The rule is written under such a name first and then renamed, so it is there completely or not at all. It is taken out again when the server does not follow it. An `.htaccess` of somebody else is never changed, also not an empty one.
- RocketCDN goes off only when nobody has an account. An account counts also when WP Rocket has made a free one by itself, and an address that a person typed in counts as "own". Then nothing is changed.
- "Genuine" compares with nothing outside. Whether the licence is valid is asked from WP Rocket itself (`rocket_valid_key()`). It leaves an error for the next page of wp-admin with a "no", so GuardNgin takes that out again, and a read-only run does not ask. A foreign copy is found by the parts that such copies change. When a later version keeps these parts in another file, nothing is known, and there is no point. No list of files exists at its maker, so "no sign" is all that can be said. The key and the email address are never read into a text, an option or the log.
- Gallery: the pages get the same meta value as the box "Load JavaScript deferred" in the editor (`_rocket_exclude_defer_all_js`). Undo knows whether there was no value or an empty one.
- `GUARDNGIN_ROCKET=<folder>:<folder> php tests/run.php calm` tests that real copies of WP Rocket have no sign of a foreign one. WP Rocket is not in this repository.

## Known security holes are closed by themselves

Only plugins with a known hole, one at a time, with a way back. For normal updates and GuardNgin itself see "Normal updates, and GuardNgin itself". WordPress itself is updated as always: the guard needs its files.

**The switch** is `holes` in `guardngin_updates`. Missing means on. "Switch off" counts until somebody switches it on again, also over later versions and whatever the switch for normal updates says: `wp guardngin updates holes off`, or the button in the point `updates-close-holes`. The first night after the update of GuardNgin may do it already. `start` in `guardngin_update_holes` is when this came to the website (`GuardNgin_Schedule::upgrade()`): from then on GuardNgin counts its nights, see `late()`. Who deletes GuardNgin and installs it again begins new: `uninstall.php` takes the switch with it, so it is on again.

**Which version** (`GuardNgin_Update_Holes::look()`): the smallest finished one that closes all known holes and has none itself, from `https://downloads.wordpress.org/` only, also when it is a big version and also in a shop. A package that is not what wordpress.org said is left out, and after three of them only the newest is tried. When the chosen version did not work on this website, only the newest is tried after it: every try closes the website for a moment. What a person took back stays so.

**When not** (`GuardNgin_Update_Plan::decide()` and `gate()`, tables in `tests/test-update.php` and `tests/test-closing.php`):

| What | Then |
|---|---|
| It needs a newer PHP or WordPress, or there is no way back on this server | Nobody can install it here. The point says who can change that |
| No complete backup in the last 8 days that can be opened | It waits. The same new backup that a deletion needs is made for it (`GuardNgin_Update_Holes::needs_backup()`, point `updates-goes-backup`). When no new one can come (`GuardNgin_Goes_Backup::comes()`), a button |
| The backup is older than the last change of the plugin (`GuardNgin_Update_Holes::older()`, the same question as before a deletion) | It waits for a new backup, two days at the most, and only once for each installed version. Then it is updated without one, because the update keeps a copy of the old folder itself. The same at once when no new backup can come, or when the plugins are not in the backup |
| Nobody knows when it is night | A button |
| The website broke off by itself in the last half hour (`GuardNgin_Breaks::is_lately()`) | It waits, and a click is told the same: nobody could say whether the update was the reason |
| GuardNgin is going to delete this plugin (a file manager, a plugin that is off, reSmush.it), or is replacing Redirection (`GuardNgin_Redirect_Move::moves()`, for a day from `begun`) | No update. The notice says that it goes. When it does not go within a day (three days when no version closes the hole), it is a hole like all others. So it is when its deletion is at work for more than a day and does not end. The same after an Undo: what a person brought back is updated |
| A deletion or its Undo is at work, whole plugins and ManageWP (`GuardNgin_Clean::busy()`) | The update waits, by night and by click. The other way round a deletion waits for an open update (`GuardNgin_Goes::busy()`) |
| WooCommerce or WP Rocket, and something is deleted in the same night | One hour between them, in both directions. The 24 hours of `GuardNgin_Goes` for what is switched off do not count for holes |
| The files were changed, the plugin is closed on wordpress.org or not from there, it needs another plugin, every newer version has a hole, a network of websites | A button, with the reason |
| PHP has too little memory (`php-memory`), or nobody has looked at it yet | It waits. First the memory |
| A new PHP error, or a full memory, since the last update of this night | It waits for the next night |
| Somebody works on the website, or a form or an order has just come in (`GuardNgin_Update_Calm`) | It tries again every 5 minutes, until the night is over |
| More than 3 holes (`A_NIGHT`) | The most dangerous ones first, the others in the next nights. Each hole says its night, and the overview has one row with their number and the last night (`GuardNgin_Board::closes()`, from the key `soon` of the points). What a person clicks is not counted and not stopped |
| A person does not want to wait for the night | Each hole that waits has the button "Update now" under its date, the same one as everywhere (`GuardNgin_Update_Holes::at_once()`). It is not there when a click would not help: too little memory, a new PHP error, large tables without a backup of the last 24 hours, or nobody knows yet which version closes the hole. Without a complete backup of the last 8 days a person has to do it anyway, with the reason beside the button |
| The page is older than the click | The click looks again at the memory, new PHP errors and the backup of 8 days (`GuardNgin_Update_Holes::stops()`). Is one of them wrong now, nothing is installed, and the answer says which one and what to do. The big button names these reasons itself, its item ends with `|told-memory-backup`, and then they do not stop it. The command line is not stopped: `updates install` prints one line of warning with these reasons and goes on |
| What the page says | Only when: "GuardNgin updates it to 6.2.5 tonight." The reason stands there only when it is not the turn of the night (`turns()`, `why()`). The rule stands once, in `updates-close-holes`. "... plugins have a new version" leaves these plugins out (`GuardNgin_Update_Points::mine()`), so the check asks for the holes before it makes that list |
| WooCommerce and WP Rocket (`ALONE`) | Each in a night of its own, with no other update. WP Rocket after all others |
| A day without updates that a person has set (`wp guardngin updates days --add=11-11 --name=Sale`) | It waits, and the point says so. The days that GuardNgin brings (`GuardNgin_Update_Plan::DAYS`) do not count: nobody at this website has chosen them, and everybody can read how to break in |
| The tables of the plugin have more than 64 MB, and the last complete backup is older than 24 hours | It waits for a backup. That is no fault of the new version and not a try. This also counts for a click |
| The work of WP Rocket after the update was not ready in time | Once more after 7 days. After the second time there is a button, and no more tries at night for this version |
| A theme with a hole | No button. The point says where to update it: a new version can change how the whole website looks |

A paid plugin goes by itself only when its package comes from the server of its maker. The list is `MAKERS`, one line for each plugin whose code was read for it. The address of a package can have the licence in it: it is never shown, logged or kept. Without a package the point says who can do it. "Only with a valid licence" is said for the plugins in `MAKERS` only, for all others "WordPress does not offer it here. Get it from the maker".

**No good version yet**: the point says it, and has a button that switches the plugin off. GuardNgin looks at the pages before and after, and switches it on again when something is missing. When PHP is killed in between, the next request switches it on. GuardNgin never does this by itself. A page cache (`CACHES`) has no such button: without saved pages a small server breaks off. When no version without the hole exists anywhere, the point of a page cache is a notice, and GuardNgin looks again every night. When one exists and only its package is missing, the point stays under "Needs you now", with one next step.

**The window** (`GuardNgin_Window`) is one request, not more than four minutes. While it is open, visitors get the answer 503 with "Back in a minute", and only the test requests with a key see the new version.

1. `includes/guard.php` is copied to `wp-content/fatal-error-handler.php`. WordPress loads that file before the maintenance page, before all other files in wp-content and before all plugins. A test request proves that it answers. When the file exists already and is not ours, or it does not answer, nothing is updated.
2. The tables and options of the plugin are copied (`gnup_...`, up to 64 MB). Larger tables are not copied, and after a way back they stay as the new version has made them. So then there must be a complete backup of the last 24 hours, or nothing is installed.
3. The old folder is moved to `wp-content/guardngin/update`, WordPress' own upgrader installs the new version.
4. The same pages are opened again: a PHP error that ends the page, a white page, another status, most of the content gone, a form, the menu or a stylesheet gone, or the plugin switched off = back. On a website that sells, the cart and the checkout are among them.
5. Only this request can say that the new version stays. When it does not live any more, or needs too long, **the next visitor brings the old folder back**: the guard only changes names of folders. Then GuardNgin puts the tables back.

While it is open, no other request gets the lock of GuardNgin: the request that updates holds the file `lock` in that folder, and PHP lets it go when the request dies.

The old folder is kept in `wp-content/guardngin/versions` for 14 days, or until the next update of the same plugin. Undo puts only the files back. The tests do not see a broken layout, whether a form can be sent, or an order: `GuardNgin_Update_Parts::TOLD` says so wherever a text speaks of them.

**WooCommerce** changes its database after an update. Once that is done and new orders are there, only a backup brings the old one back. After an update for a known hole it does not begin by itself: the filter `woocommerce_enable_auto_update_db` says no for exactly this version (`woo` in `guardngin_update_holes`), and the point `updates-step-woocommerce` has a button. It copies the tables, does the step while the shop is closed, looks at the pages, and puts the tables back when something is wrong. More than 64 MB: only with a person on the server. Elementor does its step inside the window, as part of the update.

**WP Rocket** (`GuardNgin_Update_Rocket`) comes last in a night. In its first request in wp-admin after an update, also one of a visitor to admin-ajax.php, it empties all saved pages at once.

- GuardNgin lets it do this work inside the window, in a request of its own. The filter `rocket_clean_domain_urls` gives an empty list meanwhile, so no saved page goes. The folders with their styles and fonts (`min`, `fonts`) are out of the way and come back, because the saved pages load them.
- `advanced-cache.php`, `.htaccess` and the files in `wp-rocket-config` are copied first, and the way back brings them too.
- After it each page is opened once, one after the other, with a pause as long as the page has needed. The home page is looked at before, and after every five pages. A page that does not answer gets its old copy back, and it goes on ten minutes later. After six such pieces in a row, or three days, it ends: what is left, WP Rocket makes new when its time is over.
- Undo is the same the other way round: the older version does its work in the window too, the saved pages stay, and after it they are made new one by one. When that work is not ready in time or ends with an error, the new version stays.
- WP Rocket is not in this repository, and the tests use a stand-in with its names.
- Without a valid licence WordPress has no new version of WP Rocket. Then the point is under "Needs you now", with one next step: renew the licence in Settings > WP Rocket.

| Option | What |
|---|---|
| `guardngin_update_holes` | since when this is here, the version for each hole, and what waits |
| `guardngin_updates` | the switch `holes`, the switch `auto` for normal updates, and own days without updates |
| `guardngin_update_seen` | since when a version is offered (only while `auto` is on) |
| `guardngin_own_address` | does the server see its own requests as 127.0.0.1, and when it was asked. Never an address |
| `guardngin_update_log` | the last 60 updates with start, end, result and reason |
| `guardngin_update_job`, `_bad`, `_same` | the update of now, versions that did not work, and whether the installed files are the ones of wordpress.org |
| `guardngin_update_active`, `_wait` | when somebody was at work in wp-admin the last time, and why the night waited (only while an update waits) |
| `guardngin_update_rocket` | how far the saved pages are |

## Normal updates, and GuardNgin itself (1.7.0)

The way is the one of "Known security holes are closed by themselves": the same window, the same tests, the same way back. Here is only what is different. `GuardNgin_Way_Home::$all` is `true` since 1.7.0.

**The switch** is `auto` in `guardngin_updates`. Since 1.7.2.1 it is on everywhere until a person switches it off: `wp guardngin updates on`, `off`, `status`. There is no switch in wp-admin. Normal updates wait until one complete backup of the website was seen. With the switch off a night installs only what closes a known hole, and Form Vault, which has our signature and comes without a wait.

**Which update by itself** (`GuardNgin_Update_Plan::decide()`, a table in `tests/test-update.php`):

| What | Then |
|---|---|
| The switch is off | A button |
| People buy, book, pay or have a membership here (WooCommerce, or a plugin in `SHOPS`) | A button. WooCommerce does not count when `GuardNgin_Sells` says that the website is only a catalog. When nobody knows it, it counts |
| The first number of the version changes (6.2.5 > 7.0) | A button. Only Yoast SEO and Jetpack count every normal version like that and may take one step (`COUNTS`) |
| The second number changes for WooCommerce, Divi or a page builder (`CAREFUL`) | A button |
| The package is not from wordpress.org, the plugin is closed there, or a file of it was changed (`GuardNgin_Update_Same`) | A button, with the reason. Paid plugins too |
| A theme | A button: wordpress.org has no lists of their files |
| The new version is not 7 days old (`AGE`) | It waits, always. Each new version begins at its first day, also when there is one every week |
| A day without updates: the ones of `DAYS`, and own ones of this website | It waits |
| The security or cache plugin was changed, or All-In-One Security was installed, less than 12 hours ago (`GuardNgin_Standard::tonight()`) | It waits |
| 3 normal updates in this night (`A_NIGHT`) | The next night |
| Two versions did not work in this night (`STOP`) | The night is over for all |

**One big change in one night, and never two at the same time.** `GuardNgin_Standard::tonight( true )` also counts the normal updates of the last 12 hours, so the change of a plugin waits then (`GuardNgin_Fixes::rests()`). A known hole and the click of a person do not wait for another night. At the same moment nothing runs beside an update: `GuardNgin_Update::others()` stops an update, its Undo and a database step while GuardNgin deletes something, changes a plugin, tests redirects or a fix in several requests. The other way round `GuardNgin_Standard::others_work()` stops the long fixes, the year in the footer too, and `GuardNgin_Clean::work()` the clean-up.

**Who did it** is in the Activity log (`GuardNgin_Activity::did()`). The hooks of WordPress do not say it, because it is the own work of GuardNgin. The number of the person who clicked is kept with the update, so the name is right when the request of somebody else finishes it.

**Slow is not broken** (`GuardNgin_Window::compare()`). When a page needs too long with the new version, the version before gets the same test while the website is still closed. The version before comes back in every case. Is it quick, the new version is not installed again. Is it slow too, it was the website, and the new version may be tried again after 7 days. Two such nights in 30 days are a point for the team (`updates-slow`).

**GuardNgin itself** (`GuardNgin_Way_Home`). WordPress installs GuardNgin and Form Vault, and the same guard stands around it. It works from the update after 1.7.0 on, because the old version has to open the window.

- Whether a package is genuine is decided before that, in `GuardNgin_Updates::download()`, see "Signature". A package that is refused there is never unpacked, and no window opens for its files.
- A version that did not work is not installed again by WordPress. Was PHP killed in the middle, the server can be the reason: WordPress tries it again at its next time, and after the third kill of the same version only once a week (`KILLS`, `not_again()`). A newer version is tried at once.
- WordPress' own page for updates is up before our window opens. The guard and the file `note` (the time in that page) are written first: PHP killed at any later moment, and the next request takes exactly this page away, never the one of somebody else.

**The database behind after an update** (`GuardNgin_Update_Steps`): WooCommerce, Elementor and Elementor Pro. The step is done inside the window when it can be, with a copy of the tables. When a step stays unfinished for two hours, GuardNgin does it at night; in a shop, or when the switch is off, after a click. A step that broke a page is put back and not tried again for this version.

## Emergency (1.7.0)

### "I think this website was hacked"

- Order: the logins end, with one command to the database and before anything else is written. Then the old values are noted, the logins end once more, the list is saved, registration and application passwords go off. When PHP dies after the first command, no old login works any more. From the note on, a timer finishes the rest some minutes later, and whoever has logged in between is logged out once more by that. Before the note (some milliseconds) nobody finishes it: the old logins still have the name `guardngin_ended_sessions` then, so the page says that the last click did not finish, and a person clicks again. It never goes back.
- When a change of a plugin or of its settings is half done, the button waits and says so, before anybody is logged out (`GuardNgin_Suspect::waits()`). Its note has a seal made with the keys of wp-config.php. After a break-in people make new keys, and then nobody could bring that change to its end. It waits for 30 minutes at most. An update that is only prepared is forgotten.
- While registration and application passwords are closed by it, nothing is deleted (`GuardNgin_Clean_Proof::alarm()`), and no security or cache plugin is changed by itself.
- **The keys of the logins stay.** A cookie works only together with its session in the database, so an old or a forged one opens nothing after this. An own key through the filter `salt` was tried and taken out: a plugin that asks who is logged in while the plugins load, before GuardNgin, gets the answer with other keys, WordPress keeps "nobody" for the whole request, and every administrator gets a 403 in wp-admin.
- **wp-config.php is not touched.** New keys there would make the second code of All-In-One Security useless (it is locked with `AUTH_KEY`), so administrators could not log in any more, and other plugins could not read their saved passwords.
- What it does not do, and the page says so: somebody who knows a password of an administrator can log in again, and files, scheduled jobs and the keys of a shop stay. So the passwords come first, then the checks of GuardNgin.
- What WordPress knew about the old logins (time, address) stays in the database for 90 days under the name `guardngin_old_sessions`, then it goes. The page says so.
- The list comes from what GuardNgin has: History, the last results, new accounts of administrators, names of application passwords. An empty list proves nothing, and the page says so.
- "Log everybody out again" works once in ten minutes (`GuardNgin_Suspect::rests()`), or nobody could work on the repair. The first click, and one after a click that did not finish or did not work, never waits. `wp guardngin fix suspect` does not wait either.
- A second click, or a new try after a failure, never writes over the first list, nor over the old values. After "Open both again" a new click makes a new list, and the first one stays beside it for 90 days. "Open both again" works from these values, also when the line in History is gone. What a person has changed in between stays.
- In a shop a customer can still get an account with an order. That is left on, because orders could fail without it, and the message says so.
- Undo opens registration and application passwords. The logins stay ended.

### Maintenance page

- The page is the one of "The page during an update" (`GuardNgin_Maintenance`), with the same logo and buttons, and with the time of its end.
- One option with a start and an end. Every request compares the end with its own clock, so it ends without a timer. A start in the future and more than 24 hours count for nothing.
- `template_redirect` answers visitors with 503, `Retry-After` and headers that no cache may keep. The page cache is cleared at the start and at the end. GuardNgin opens the pages itself after that, and says when a cache outside WordPress still shows the old ones.
- Everything that is not a page for a visitor goes on: login, wp-admin, admin-ajax, wp-cron, REST, robots.txt, everything that is sent with POST, and the callbacks of shops (`wc-api`, `wc-ajax`).
- The rounds of GuardNgin wait until it is over, or they would report a closed website. A fix in which PHP died does not wait: it is finished some minutes later as always.

### The page, the button and updates together

None of them opens or closes the website for another one. `tests/test-together.php` has what can be tested without a website.

- The page of a person is an option (`guardngin_maintenance`), the short closing during an update is the guard in wp-content with its folder. There is no second `.maintenance`. An update copies neither this option nor puts it back, so the page stays on, with the same end, when an update works, goes back or is killed.
- During an update the guard answers first, before WordPress loads: "Back in a minute", 503, `Retry-After: 30`. After it visitors get the page of the person again, with its own `Retry-After`. Google gets 503 both times. For these seconds also the administrator, robots.txt and everything that is sent are refused.
- At night no update begins while the page is on (`GuardNgin_Update_Calm`): somebody works on the website. A person who presses the button for an update has decided it.
- The website gets through the page with the header `X-GuardNgin-Pass`. That is not `X-GuardNgin-Look`, which tells Elementor and WooCommerce to keep still. The tests of an update make the word fresh for each request, because somebody can switch the page on after the update began. Without that a good version would be taken back.
- The button "I think this website was hacked" and an update never run at the same time. While an update is open, no other request gets the lock of GuardNgin, also when that is older than its 90 seconds; and an update does not open while somebody else has it. Otherwise a way back that includes the database would bring the ended logins and the open registration back. In wp-admin the button waits by itself until the update is over (`ask()` in `assets/admin.js`); the command waits up to two minutes.
- WordPress asks nobody before it installs a new version of GuardNgin or Form Vault. Then GuardNgin waits up to ten seconds for its own work, and goes on in any case, because the website is closed already.
- After the button was used, the packed old versions stay for 30 days and not for 14: they can be evidence. Undo of an update is still offered for 14 days. When the website was hacked, an old version can bring a changed file back, so look at it first.

### How the server sees its own requests

`GuardNgin_Own_Address`. All-In-One Security asks one of four outside services for the public address when a request comes from 127.0.0.1 or ::1, on every such request, and waits up to 8 seconds for each service. On a server that calls itself in this way every test of GuardNgin is slow, and visitors notice nothing.

- When that plugin is active, and `AIOS_DISABLE_EXTERNAL_IP_ADDR` is not true, GuardNgin asks its own `wp-cron.php` once a day, with a key in the header `X-GuardNgin-Own` that works one time. The other end writes down only "local" or "not local", never an address. `wp-cron.php`, because the plugin does not ask the services there.
- "local" = the point `speed-own-questions` with the line for wp-config.php. GuardNgin does not write that line by itself. No answer = the point says that it is not known.
- Then four points that only say "slow" or "no answer in time" are a notice for the team and say that nobody knows whether visitors wait too (`calm()`, called by the runner behind every step): `content-slow`, `speed-answer`, `security-home-page`, `content-sitemap`. Another fault in them, such as 404, stays as it is.

## Later, not in 1.0

- The dashboard: all sites on one page, and the points with `where`.
- Form tests for Divi and other form plugins. Needs a way to know a test again in a later request.
- Images that are missing because a slider is empty: no file is missing, so no check can see it.
