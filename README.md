# GuardNgin

Website care for WordPress: one standard, checked every month, on every site we maintain.

## Parts

| Path | What |
|---|---|
| `guardngin.php` | Start. Loads five small files on every request, the checks only when needed. |
| `includes/class-guardngin-runner.php` | Rounds, results, history (12 rounds), alert email. |
| `includes/checks/*.php` | One file per module, class `GuardNgin_Check_<Name>` with `run()`. |
| `includes/class-guardngin-fixes.php` | Automatic and one-click fixes, log, undo. |
| `includes/class-guardngin-formtest.php` | IHTEST: no form test reaches the client. |
| `admin/` | Dashboard, Settings, History. |
| `tests/` | `php tests/run.php`, and the read-only run for a site without the plugin. |

A check returns items: `GuardNgin_Tools::item( id, status, title, detail, fix )`.
Status: `ok`, `info`, `fix` (one click), `ask` (a person decides). The id never changes: history, alerts and the ignore list use it.

## Command line

```
wp guardngin check [--module=php,cache] [--format=json] [--problems] [--finish]
wp guardngin fix <id>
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

- A fix is automatic only when it is safe on every site and does not touch data of the client.
- Every fix writes the old value down, and undo refuses when somebody changed the value since.
- The plugin is public: no client names, no passwords, no email addresses in the code.

## Release

Change the version in `guardngin.php` (twice) and `readme.txt`, go through `QA-CHECKLIST.md`, then `bin/build-release.sh`.

## Later, not in 1.0

- Make WebP copies of pictures.
- Write `.htaccess` rules and security headers.
- A portal with all sites on one page.
- Form tests for Divi and other form plugins (now they are only listed).
- Pictures that are missing because a slider is empty: no file is missing, so no check can see it.
