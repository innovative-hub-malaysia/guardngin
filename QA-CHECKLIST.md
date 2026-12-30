# QA before a release

- [ ] `php -l` on all files, `php tests/run.php` = 0 failed
- [ ] Version is the same in the header, `GUARDNGIN_VERSION` and `readme.txt`
- [ ] Description in the header: 200 characters or less
- [ ] No client name, password or email address in the code
- [ ] New site: activate, no PHP message in `debug.log`
- [ ] Check now: all 14 modules finish
- [ ] Dashboard, Settings and History: open, no PHP message, also on a phone
- [ ] Fix, then Undo in History: the old value is back
- [ ] Ignore a point: it leaves the count
- [ ] Form with IHTEST, no test address: no email leaves, the log says "held"
- [ ] Form with IHTEST, with a test address, form has a Cc: only the test address gets it
- [ ] Form of a normal visitor: the client gets it
- [ ] Round by the timer: one alert, the next round without news sends none
- [ ] An editor cannot open the page, a visitor cannot use the AJAX actions
- [ ] Deactivate: no timer stays. Delete: no `guardngin` option stays
- [ ] Read-only run: the database is the same before and after
