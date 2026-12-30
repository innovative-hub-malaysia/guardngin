# GuardNgin

Website care for WordPress: one standard, checked every month, on every maintained site.

## Parts

| Path | What |
|---|---|
| `guardngin.php` | Start. Loads five small files on every request, the checks only when needed. |
| `includes/class-guardngin-runner.php` | Rounds, results, history (12 rounds), alert email. |
| `includes/class-guardngin-job.php` | One module in pieces: steps, place, time limits. |
| `includes/class-guardngin-lock.php` | One check at a time, for the timer, the dashboard and the command line. |
| `includes/checks/*.php` | One file per module, class `GuardNgin_Check_<Name>` with `run()`, or `steps()` when it can take longer. |
| `includes/class-guardngin-fixes.php` | Automatic and one-click fixes, log, undo. |
| `includes/class-guardngin-formtest.php` | IHTEST: no form test reaches the client. |
| `includes/class-guardngin-pictures.php` | New pictures: WebP copy, smaller original. |
| `admin/` | Dashboard, Settings, History. |
| `tests/` | `php tests/run.php`, and the read-only run for a site without the plugin. |

A check returns items: `GuardNgin_Tools::item( id, status, title, detail, fix )`.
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

A form test is a form where one field is `IHTEST` or starts with that word (`^\s*IHTEST\b`, any case). `Ihtest2` and "this is about IHTEST" are not.
Its email goes to the test address only: To is replaced, Cc and Bcc are removed. Without a test address nothing is sent.
It counts only for forms on the public website, not in wp-admin and not for login, registration or password forms.

GuardNgin sends this test by itself through Contact Form 7, once a month per form, in the round of the timer. "Check now" shows the last result.
When another plugin or hook also gets the entry (saved entries, CRM, webhook), it is not sent by itself: click "Send test", or `wp guardngin formtest <id>`.
The test is sent by the server, not by a browser, so scripts for ads or statistics on the page do not run.
Other form plugins are not supported yet. Do not send IHTEST through them: this was never proven in a real run.

## Command line

```
wp guardngin check [--module=php,cache] [--format=json] [--problems] [--finish]
wp guardngin fix <id>
wp guardngin formtest <form id>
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
- The plugin is public: no client names, no passwords, no email addresses in the code.

## Pictures

For new uploads between two rounds. Old pictures are not touched.

- An upload only goes into a queue (post meta `_guardngin_queue`). The timed job `guardngin_pictures` works on it, at most about 15 seconds per run, with the same lock as the checks.
- `photo.jpg` gets `photo.jpg.webp`, quality 80, only when it saves 10% or more. An existing copy is never overwritten. Setting `webp`, on.
- The uploaded JPG itself becomes quality 82 with the same pixels, only when its quality was higher and it saves 10% or more. Setting `shrink`, off: it cannot be undone, and no copy of the old file stays on the server. A PNG itself is never changed.
- Written to a temporary file, opened again, compared in size, then moved in one step. A full disk or a broken picture leaves the original as it was.
- Never touched: files of visitors, backup and cache folders, `-unsmushed` files, GIF, SVG, animated PNG, CMYK, pictures turned by EXIF, more pixels than one run can take (about 32 million).
- When a picture is deleted, its `.webp` goes too, but only when the picture is really gone.
- GuardNgin does not write the `.htaccess` rule that sends the copies. The check asks for a real picture as a new and as an old browser.
- Another picture plugin is active: GuardNgin does nothing with new pictures and shows a recommendation. "Switch reSmush.it off" only deactivates it.
- With GD instead of Imagick the EXIF data and an sRGB profile are lost in the new files. A picture with another profile is left out.

## Privacy

The email log keeps time, result and a masked address (`a***@example.com`). The subject only for form tests and GuardNgin's own emails.
Addresses that were not found are cut at `?`. The alert email has titles and numbers only.

## Release

Change the version in `guardngin.php` (twice) and `readme.txt`, go through `QA-CHECKLIST.md`, then `bin/build-release.sh`.
A site installs only the asset `guardngin-<version>.zip` of a release, never the source archive of GitHub.

## Later, not in 1.0

- Make WebP copies of old pictures.
- Write `.htaccess` rules and security headers.
- A portal with all sites on one page.
- Form tests for Divi and other form plugins (now they are only listed).
- Pictures that are missing because a slider is empty: no file is missing, so no check can see it.
