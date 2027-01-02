<?php
/**
 * Make includes/words.json, the words of all points, from the word list of the brand (words.md):
 *
 *   php tests/make-words.php <words.md>
 *
 * The list is the truth, and it is not in this repository. Change a text there and run this again, never the JSON by hand.
 * tests/test-look.php makes the table once more and compares: GUARDNGIN_WORDS=<words.md> php tests/run.php look
 *
 * The list is also for people who are not in WordPress, where a point can be handed over. In the plugin nobody can do that, and the reader is
 * in WordPress already. So a few sentences of the steps are said in another way here. All of that is in the tables below, and
 * the script stops when one of them does not fit any more.
 *
 * @package GuardNgin
 */

/** Rows for what a website cannot say about itself. The plugin never makes these ids. */
const GN_NOT_HERE = array( 'down', 'title', 'blocked', 'updating', 'maintenance_on', 'maintenance_over', 'one_failed', 'not_looked', 'off', 'no_report', 'no_guard', 'late', 'events_left', 'events_stuck', 'first_report', 'not_connected', 'two_copies', 'ignored_unknown', 'clock', 'unread', 'ignored:* (gone)', 'ignored:*' );

/** Events and the endings of fixes: only a line in History, so they have no steps here. */
const GN_EVENTS = '~^(watch-|known-admin$|(hide-php|hsts|hsts-end|close-includes|close-logs|end-old-logins|aios-keys|cache-keys|cache-no-php|config-rights|file-rights|https-address|force-https|known-files|old-php-ini|more-memory|raise-values|backup-new|backup-old-files|cache-swap|security-swap) \(|rights-open$|left$|left-includes$|left-logs$|left-logs-over$|left-memory$|left-values$|left-https$|https$|point-kept$|others$|new-address$|new-address-not$|maillog-login \(over\)$)~';

/** From "Points that move to Needs you now": the plugin calls them "to do", on the page they need somebody now. */
const GN_NOW = array( 'forms-test-* (failed)', 'updates-hole-*', 'updates-hole-* (licence of WP Rocket)', 'updates-hole-* (not offered)', 'files-open-copies', 'security-ssl (ended)', 'security-ssl (today)', 'security-ssl (bad)', 'maillog-enquiries',
	// lane quiet
	'errors-php-now', 'errors-php-now (forms)', 'errors-php-now (saved)', 'errors-php-now (again and again)', 'forms-config-* (address)', 'pictures-space (used up)',
	// lane memory
	'php-memory (full)',
	// lane 155
	'errors-php-now (now and then)',
	// lane at-once
	'errors-timer-late',
);

/** "Senior, at once", and still no sign of a break-in. Every other one is a sign. */
const GN_NO_SIGN = array( 'watch-security-off', 'files-open-copies' );

/** Nobody knows if it is fine: GuardNgin could not look, or nobody has looked yet. Then the page never says "All caught up!". */
const GN_DARK = array( /* lane 170 */ 'security-home-page (own)', 'content-slow (own)', 'content-sitemap (own)', 'speed-answer (own)', 'speed-own-questions (no answer)', 'backup-account', 'not_told', 'not_told (stopped)', 'not_checked', 'not_checked (all)', 'not_read', 'not_read (days)', 'not_read (more)', '*-not-finished', 'security-admins (unread)', 'hacked-timers (unread)', 'hacked-google (closed)', 'hacked-google (unread)', 'hacked-sitemap (unread)', 'hacked-database', 'hacked-not-compared', 'security-config-copy (not checked)', 'files-plugins-unknown', 'updates-holes-unasked', 'updates-old-unasked', 'updates-holes-numbers', 'updates-holes-private', 'updates-unknown', 'updates-itself (no answer)', 'speed-rocket (not seen)', 'pictures-webp', 'forms-test-* (not finished)', 'forms-test-* (first click)', 'forms-test-* (not tested)', 'forms-other-robots', 'forms-other-*', 'email-way (not tested)', 'email-way (added)', 'vault (closed)', 'vault-unknown', 'vault-uncovered', 'php-prepend-missing (closed)', 'errors-php (no list)', 'house-leftovers (unread)', 'redirect-list (never)', 'redirect-dark (never)', 'content-404 (unread)',
	// lane 155
	'hacked-google (broke)',
	// join 160
	'security-ad-links (unread)', 'standard-*-dark', 'law-not-read',
	// lane true-points
	'backup-complete (far)', 'backup-number (far)', 'errors-php (deaf)', 'files-plugins (none)',
);

/**
 * What the list says to our team, and the plugin to the owner of the website: "you". And where nobody has to do anything, no
 * sentence asks for it. Each of them has to be in the list.
 */
const GN_HERE = array(
	'a colleague of the client'                            => 'a colleague',
	'lock out the client'                                  => 'lock people out',
	'the city of the client'                               => 'your city',
	'The client may be losing questions from new clients.' => 'You may be losing questions from new customers.',
	'The client may be losing questions or orders.'        => 'You may be losing questions or orders.',
	'The client can miss enquiries.'                       => 'You can miss enquiries.',
	'never goes to the client'                             => 'never goes to your mailbox for real questions',
	'The automatic test would reach the client.'           => 'The email of an automatic test would look like a real question to you.',
	'write to the client'                                  => 'write on WhatsApp',
	'did not reach the client'                             => 'did not reach you',
	'The client must hear about the old ones once.'        => 'Please read the old ones once.',
	'The client does not know about it.'                   => 'Perhaps you do not know about it yet.',
	'The client may never have seen them.'                 => 'You may never have seen them.',
	'The client misses an enquiry of that time?'           => 'You miss an enquiry of that time?',
	'The emails of the client go'                          => 'Your emails go',
	'When the client changed the'                          => 'When you changed your',
	'Perhaps the client, perhaps us'                       => 'Perhaps you, perhaps a colleague',
	'It belongs to the client.'                            => 'It belongs to you.',
	'until the client decides'                             => 'until you decide',
	'Does the client talk'                                 => 'Do you talk',
	'Only the client decides about comments'               => 'We show you how to sort them',
	'Somebody must press the link in the email. Until then the old address stays.' => 'The old address stays until somebody presses the link in the email.',
	' Another point says what to do.'                      => '',
	// lane look156
	'Somebody we do not know can manage this website'      => 'Somebody who is not in your list can manage this website',
	'so nobody knows if all administrators are ours'       => 'so nobody knows if a stranger is one of them',
	'Somebody we know can manage this website now'         => 'Somebody in your list can manage this website now',
	'This name is in the list of the people we know.'      => 'This name is in your list of known administrators.',
	'If it was not one of us'                              => 'If it was not you or a colleague',
	'The hosting company, one of us, or a stranger.'       => 'The hosting company, a colleague, or a stranger.',
	'so our rule stops them too'                           => 'so the rule of GuardNgin stops them too',
	'Passwords and data of clients'                        => 'Passwords and data of your customers',
	'New clients cannot find it'                           => 'New customers cannot find it',
	'Do we have the picture?'                              => 'Do you have the picture?',
	'Do we have the real picture?'                         => 'Do you have the real picture?',
	'The page addresses are not our usual ones'            => 'The page addresses are not the usual ones',
	'Emails from this company can land in Spam'            => 'Your emails can land in Spam',
	'a signature for the emails of this company'           => 'a signature for your emails',
	'Strangers can write in the name of this company'      => 'Strangers can write in your name',
	'{n} speed settings are not our usual ones'            => '{n} speed settings are not the recommended ones',
	'1 speed setting is not our usual one '                => '1 speed setting is not the recommended one ',
	'a list of clients'                                    => 'a list of customers',
	'The server refused our test.'                         => 'The server refused the test of GuardNgin.',
	'The server took our test email,'                      => 'The server took the test email of GuardNgin,',
	'newer than we recommend'                              => 'newer than GuardNgin recommends',
	'Copies from maintenance work.'                        => 'Old copies of plugins and WordPress.',
	'Tell the team. They compare the numbers in the point.' => 'Press **Need help?** and tell us. We compare the numbers.',
	'press nothing and tell the team'                      => 'press nothing of this. Press **Need help?** and tell us',
	'The main email address belongs to us, not to the owner' => 'The main email address of the website is not yours',
	'it must be one of the owner of the website'           => 'it must be yours',
	'It must be one of the owner.'                         => 'It must be yours.',
	'Somebody has to look at a settings file of PHP'       => 'A settings file of PHP needs a look',
);

/** "The same as above" says nothing where nothing is above. */
const GN_MEANS = array(
	'watch-admin-new'     => 'This account was made just now. An administrator can change and delete everything. It may be a colleague, or a stranger who broke in.',
	'watch-confirm'       => 'GuardNgin asks once. After that it warns only about new people.',
	'watch-file-uploads'  => 'It was found just now. This folder is for images. A file like this can run a program, and that is how many break-ins work.',
	'updates-themes'      => 'Old designs are a way in for strangers. A new version can change how the website looks.',
	'backup-complete'     => 'If something breaks, everything since then is lost.',
	'house-old-enquiries' => 'Nothing is lost. They stay here until they are in Form Vault.',
);

/** Titles that the plugin really writes, where the number of the list is in another place. Id in the list => title | detail. */
const GN_TITLES = array(
	'backup-complete'             => array( 'Last complete backup: {date} | {n} days old. {more}' ),
	'forms-test-* (failed)'       => array( '{form}: the test failed ({why})' ),
	'settings-address (no https)' => array( 'Site address: {url} | Both addresses are the same, but they do not start with https.' ),
	'security-ssl (bad and not used)' => array( 'The SSL certificate is not valid | {why} After that GuardNgin changes the website to https.' ),
	'security-https-redirect (elsewhere)' => array( 'http does not lead to https | It leads to another address: {url}. {more}' ),
	// lane 157: they stand before the row for all other holes. Nobody can do anything about the last one, so it is not "now".
	'updates-hole-* (licence of WP Rocket)' => array( 'Known security hole: {name} {version} | {more} Next step: open Settings > WP Rocket, {rest}' ),
	'updates-hole-* (not offered)' => array( 'Known security hole: {name} {version} | {more} Get it from the maker, and install it under {rest}' ),
	'updates-hole-* (page cache)' => array( 'Known security hole: {name} {version} | {more} GuardNgin looks again every night, {rest}' ),
	'updates-hole-* (goes)' => array( 'Known security hole: {name} {version} | GuardNgin deletes this plugin by itself, {rest}' ), // join holes
);

/** Ids of the plugin with a part that the list does not show. Id in the list => more ids. */
const GN_IDS = array(
	'*-not-finished'       => array( '*-not-finished-*' ),
	'hacked-not-compared'  => array( 'hacked-not-compared-uploads' ),
);

/** What a button does, behind the meaning of the point. From its first step in the list, or from the drawing. */
const GN_LINE = array(
	'security-registration' => 'The button turns it off.',
	'security-default-role' => 'The button corrects it.',
	'cache-bloat'           => 'Pages are slower for some minutes, then normal.',
	'files-uploads-rule'    => 'The button tests the website and goes back when something does not work.',
	'files-cache-rule'      => 'The button tests the website and goes back when something does not work.',
	'files-rights'          => 'The button tests the website and goes back when something does not work.',
	'security-config-mode'  => 'The button tests the website and goes back when something does not work.',
	'pictures-rule'         => 'The button tests the website and goes back when something does not work.',
	'security-php-version'  => 'The button tests the website and goes back when something does not work.',
	'security-hsts'         => 'The button tests the website and goes back when something does not work.',
	'security-includes'     => 'The button tests the website and goes back when something does not work.',
	'php-memory'            => 'The button tests the website and goes back when something does not work.', // lane memory
	'php-values'            => 'The button tests the website and goes back when something does not work.', // lane values
	'house-files-open'      => 'The button tests the website and goes back when something does not work.',
	'php-memory (full)'     => 'The button tests the website and goes back when something does not work.',
	'security-https-address' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (rule)' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (home)' => 'The button tests the website and goes back when something does not work.',
	'security-https-redirect (some)' => 'The button tests the website and goes back when something does not work.',
	'house-files'           => 'The button tests the website and goes back when something does not work.',
	'security-old-logins'   => 'These people must log in again.',
	'vault'                 => 'The button installs Form Vault, which keeps one.',
	'vault (failed)'        => 'The button tries it once more.',
	'vault-old'             => 'The button copies them and deletes nothing.',
	'vault-old (half)'      => 'The button goes on with it and deletes nothing.',
);

/** Words on the buttons: what happens. The other ones keep the title of their fix. */
const GN_BUTTONS = array(
	'registration-off'   => 'Turn off',
	'comments-off'       => 'Turn off',
	'comments-close'     => 'Close comments there', // lane less-notices
	'resmushit-off'      => 'Turn off',
	'rocket-bloat'       => 'Clear',
	'empty-temp-files'   => 'Clean up',
	'expired-transients' => 'Clean up',
	'old-downloads'      => 'Clean up',
	'visitor-files'      => 'Fix',
	'innodb'             => 'Fix',
	'default-role'       => 'Fix',
	'webp-rule'          => 'Fix',
	'uploads-no-php'     => 'Fix',
	'vault-install'      => 'Fix',
	'vault-import'       => 'Fix',
	'vault-partly-told'  => 'Somebody looked at them',
	'sells-yes'          => 'Yes, people can buy', // lane sells.
	'sells-no'           => 'No, it only shows products',
	'hide-php'           => 'Fix',
	'hsts'               => 'Fix',
	'hsts-end'           => 'Fix',
	'close-includes'     => 'Fix',
	'close-logs'         => 'Fix', // lane log
	'old-php-ini'        => 'Delete it', // lane log
	'https-address'      => 'Fix',
	'rocket-lists'       => 'Fix',
	'force-https'        => 'Fix',
	'known-files'        => 'Clean up',
	'end-old-logins'     => 'Fix',
	'aios-keys'          => 'Fix',
	'cache-no-php'       => 'Fix',
	'config-rights'      => 'Fix',
	'file-rights'        => 'Fix',
	// lane standard.
	'standard-aios'             => 'Fix',
	'standard-aios-install'     => 'Fix',
	'standard-aios-keep'        => 'Leave it',
	'standard-aios-back'        => 'Set back',
	'standard-aios-apps'        => 'Fix',
	'standard-aios-approval'    => 'Fix',
	'standard-aios-lock'        => 'Fix',
	'standard-aios-unlock'      => 'Fix',
	'standard-aios-ended'       => 'Fix', // lane score.
	'standard-login'            => 'Fix',
	'standard-login-back'       => 'Set back',
	'standard-login-anyway'     => 'Fix',
	'standard-firewall'         => 'Fix',
	'standard-firewall-keep'    => 'Leave it',
	'standard-firewall-back'    => 'Set back',
	'standard-firewall-files'   => 'Fix',
	'standard-updraft'          => 'Fix',
	'standard-updraft-install'  => 'Fix',
	// lane cache.
	'backup-new'         => 'Fix',
	'cache-swap'         => 'Fix',
	// lane security-switch
	'security-swap'      => 'Fix',
	'security-swap-yes'  => 'Fix',
	'cache-swap-shop'    => 'Fix',
	'rocket-looked'      => 'Looked at',
	'standard-rocket'      => 'Fix',
	'standard-rocket-keep' => 'Leave it',
	'standard-rocket-back' => 'Set back',
	'standard-rocket-css'  => 'Fix',
	'standard-rocket-js'   => 'Fix',
	// lane back.
	'standard-aios-leave'    => 'Leave it off',
	'standard-updraft-leave' => 'Leave it off',
	'standard-rocket-leave'  => 'Leave it off',
	'vault-leave'            => 'Leave it off',
	'cache-swap-on'          => 'Fix',
	// lane calm.
	'copies-close'       => 'Fix',
	'rocket-cdn-off'     => 'Fix',
	'gallery-defer'      => 'Fix',
	// lane quiet
	'privacy-page'       => 'Fix',
	'search-on'          => 'Let Google show it',
	'https-files'        => 'Fix',
	'still-start'        => 'Turn the animation off',
	'videos-later'       => 'Load videos later',
	// lane zoom.
	'access-help'        => 'Fix',
	'robot-off'          => 'Turn off',
	// lane memory
	'more-memory'        => 'Fix',
	'raise-values'       => 'Fix', // lane values
	'update-page'        => 'Use the GuardNgin page', // lane maintenance
	// lane rocket-own
	'rocket-combine'     => 'Fix',
	'rocket-sizes'       => 'Fix',
	'rocket-phones'      => 'Fix',
	// lane 155
	'mailbox-space'      => 'There is space again',
	'redirect-okay'      => 'They are right',
	// lane names
	'editor-off'         => 'Turn off',
	'public-name'        => 'Fix',
	'image-use'          => 'Use this image', // lane lost
	'copyright-year'     => 'Fix', // lane copyright-year
	'sender-own'         => 'Fix', // lane sender
);

/**
 * The questions in the pop-up before a fix, and before its Undo: lanes/151-look-words.md of the brand has the same list.
 *
 * ask = the title, a question that says what happens. {name} = the plugin. some = the title when the number is known, {n}, with its text texts, and one = for 1.
 * text = what people notice, yes = the word on the button. red = it deletes something for good. all = this text says everything that the
 * question of the point says. back = the text before Undo, without it: "...is taken back". GuardNgin_Words adds where Undo is.
 */
const GN_ASKS = array(
	// join 160: the standard, the cache plugin, backups, and what a website sells.
	'standard-aios' => array( 'ask' => 'Set up All-In-One Security?', 'text' => 'GuardNgin tests the website and goes back when something does not work. What somebody chose on purpose stays.', 'yes' => 'Set it up', 'back' => 'All-In-One Security has its settings from before again.' ),
	'standard-aios-keep' => array( 'ask' => 'Leave All-In-One Security as it is?', 'text' => 'GuardNgin does not change these settings any more, and does not ask again.', 'yes' => 'Leave it', 'back' => 'GuardNgin looks at these settings again.' ),
	'standard-aios-back' => array( 'ask' => 'Set All-In-One Security back to the standard?', 'text' => 'Somebody changed these settings. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it back', 'back' => 'The settings are as somebody changed them.' ),
	'standard-aios-again' => array( 'ask' => 'Set up All-In-One Security as it was?', 'text' => 'It gets the settings that it had before it was removed. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it up', 'back' => 'All-In-One Security has its settings from before again.' ),
	'standard-aios-approval' => array( 'ask' => 'Let new customers log in at once?', 'text' => 'Nobody has to approve a new account any more. Robots that made an account can log in too.', 'yes' => 'Let them log in', 'back' => 'New accounts wait for an approval again.' ),
	'standard-aios-lock' => array( 'ask' => 'Lock the login after wrong passwords?', 'text' => 'Perhaps all visitors have the same address here. Then one robot can lock everybody out for some time.', 'yes' => 'Lock it', 'back' => 'The login is not locked after wrong passwords any more.' ),
	'standard-aios-unlock' => array( 'ask' => 'Turn off the lock of the login page?', 'text' => 'Perhaps all visitors have the same address here, and one robot could lock everybody out.', 'yes' => 'Turn it off', 'back' => 'The login is locked after wrong passwords again.' ),
	'standard-aios-ended' => array( 'ask' => 'Turn off what does not fit any more?', 'text' => 'People can write comments or register here now, and some old settings would stop them.', 'yes' => 'Turn it off', 'back' => 'These settings are on again. They can stop comments or new accounts.' ),
	'standard-aios-apps' => array( 'ask' => 'Turn off passwords for apps?', 'text' => 'An app or another service that logs in with such a password cannot do it any more.', 'yes' => 'Turn them off', 'back' => 'Apps can log in with their own password again.' ),
	'standard-firewall' => array( 'ask' => 'Turn on the firewall?', 'text' => 'It stops many attacks before the website starts. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Turn it on', 'back' => 'The firewall is as it was before.' ),
	'standard-firewall-keep' => array( 'ask' => 'Leave the firewall as it is?', 'text' => 'GuardNgin does not change it any more, and does not ask again.', 'yes' => 'Leave it', 'back' => 'GuardNgin looks at the firewall again.' ),
	'standard-firewall-back' => array( 'ask' => 'Set the firewall back to the standard?', 'text' => 'Somebody changed it. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it back', 'back' => 'The firewall is as somebody changed it.' ),
	'standard-firewall-again' => array( 'ask' => 'Set up the firewall as it was?', 'text' => 'It gets the settings that it had before it was removed. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it up', 'back' => 'The firewall is as it was before.' ),
	'standard-firewall-files' => array( 'ask' => 'Turn on the firewall for other programs too?', 'text' => 'It can refuse what they get, for example a message about a payment. Try them after the click.', 'yes' => 'Turn it on', 'back' => 'The firewall is as it was before.' ),
	'standard-login' => array( 'ask' => 'Move the login address?', 'text' => 'The address stays the same. All-In-One Security takes care of it then, and the old plugin goes off.', 'yes' => 'Move it', 'back' => 'The old plugin takes care of the login address again. The address stays the same.' ),
	'standard-login-keep' => array( 'ask' => 'Leave the login page as it is?', 'text' => 'GuardNgin does not change it any more, and does not ask again.', 'yes' => 'Leave it', 'back' => 'GuardNgin looks at the login page again.' ),
	'standard-login-back' => array( 'ask' => 'Set the login page back to the standard?', 'text' => 'Somebody changed it. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it back', 'back' => 'The login page is as somebody changed it.' ),
	'standard-login-anyway' => array( 'ask' => 'Move the login address all the same?', 'text' => 'The address stays the same. Who opens wp-admin without a login can see another page than now.', 'yes' => 'Move it', 'back' => 'The old plugin takes care of the login address again. The address stays the same.' ),
	'standard-updraft' => array( 'ask' => 'Set up UpdraftPlus?', 'text' => 'It makes a backup every two weeks by itself then. The place where the backups go stays as it is.', 'yes' => 'Set it up' ),
	// GuardNgin decides about UpdraftPlus since 1.7.2.1: no point offers these any more, but a line in History can have the name.
	'standard-updraft-keep' => array( 'ask' => 'Leave UpdraftPlus as it is?', 'text' => 'GuardNgin sets the backup to its standard with each check, so this changes nothing any more.', 'yes' => 'Leave it', 'back' => 'Nothing changes: GuardNgin sets the backup to its standard with each check.' ),
	'standard-updraft-back' => array( 'ask' => 'Set UpdraftPlus back to the standard?', 'text' => 'Somebody changed these settings. All backups stay.', 'yes' => 'Set it back' ),
	'standard-updraft-number' => array( 'ask' => 'Change how many backups are kept?', 'text' => 'When the number is smaller, UpdraftPlus deletes the oldest ones after its next backup. Those do not come back.', 'yes' => 'Change it' ),
	'standard-updraft-again' => array( 'ask' => 'Set up UpdraftPlus as it was?', 'text' => 'It gets the settings that it had before it was removed. All backups stay.', 'yes' => 'Set it up' ),
	'standard-rocket' => array( 'ask' => 'Set up WP Rocket?', 'text' => 'GuardNgin tests the website and goes back when something does not work. What somebody chose on purpose stays.', 'yes' => 'Set it up', 'back' => 'WP Rocket has its settings from before again.' ),
	'standard-rocket-keep' => array( 'ask' => 'Leave WP Rocket as it is?', 'text' => 'GuardNgin does not change these settings any more, and does not ask again.', 'yes' => 'Leave it', 'back' => 'GuardNgin looks at these settings again.' ),
	'standard-rocket-back' => array( 'ask' => 'Set WP Rocket back to the standard?', 'text' => 'Somebody changed these settings. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it back', 'back' => 'The settings are as somebody changed them.' ),
	'standard-rocket-leave' => array( 'ask' => 'Leave WP Rocket off?', 'text' => 'Pages open slower without it. GuardNgin does not ask again.', 'yes' => 'Leave it off', 'back' => 'GuardNgin asks about WP Rocket again.' ),
	'standard-rocket-again' => array( 'ask' => 'Set up WP Rocket as it was?', 'text' => 'It gets the settings that it had before it was removed. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Set it up', 'back' => 'WP Rocket has its settings from before again.' ),
	'standard-rocket-css' => array( 'ask' => 'Load only the design that a page needs?', 'text' => 'Pages get smaller. Look at the menu, the forms and the sliders after 15 minutes, also on a phone.', 'yes' => 'Load only that', 'back' => 'Every page loads the whole design again.' ),
	'standard-rocket-js' => array( 'ask' => 'Load the scripts after the page?', 'text' => 'The text appears sooner. Try the menu, the forms and the sliders after that, also on a phone.', 'yes' => 'Load them later', 'back' => 'The scripts load together with the page again.' ),
	'standard-aios-install' => array( 'ask' => 'Install All-In-One Security?', 'text' => 'It is free. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Install it', 'back' => 'GuardNgin turns All-In-One Security off again. Nothing else protects the login then.' ),
	'standard-aios-leave' => array( 'ask' => 'Leave All-In-One Security off?', 'text' => 'GuardNgin does not bring it back, and does not ask again.', 'yes' => 'Leave it off', 'back' => 'GuardNgin asks about All-In-One Security again.' ),
	'standard-updraft-install' => array( 'ask' => 'Install UpdraftPlus?', 'text' => 'It is free, and makes the backups of this website. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Install it', 'back' => 'GuardNgin turns UpdraftPlus off again. All backups stay, and no new ones are made.' ),
	'standard-updraft-leave' => array( 'ask' => 'Leave UpdraftPlus off?', 'text' => 'Does something else make the backups? GuardNgin does not bring it back, and does not ask again.', 'yes' => 'Leave it off', 'back' => 'GuardNgin asks about UpdraftPlus again.' ),
	'vault-leave' => array( 'ask' => 'Leave Form Vault off?', 'text' => 'No copy of an enquiry is kept then. GuardNgin does not bring it back, and does not ask again.', 'yes' => 'Leave it off', 'back' => 'GuardNgin asks about Form Vault again.' ),
	'sells-yes' => array( 'ask' => 'Can people buy on this website?', 'text' => 'GuardNgin uses the rules for a shop then. Nothing on the website changes.', 'yes' => 'Yes, people can buy', 'back' => 'GuardNgin forgets your answer.' ),
	'sells-no' => array( 'ask' => 'Does this website only show products?', 'text' => 'GuardNgin leaves out what is only for shops. Nothing on the website changes.', 'yes' => 'Yes, it only shows them', 'back' => 'GuardNgin forgets your answer.' ),
	'cache-swap-on' => array( 'ask' => 'Turn on WP Rocket again?', 'text' => 'GuardNgin goes in small steps and tests the website after each one. It takes some minutes.', 'yes' => 'Turn it on' ),
	'rocket-looked' => array( 'ask' => 'Did you look at the website?', 'text' => 'Say yes only when the menu, the sliders and the forms are right, on a computer and on a phone.', 'yes' => 'Yes, all is well' ),
	'expired-transients' => array( 'ask' => 'Delete the old temporary data?', 'text' => 'WordPress does not need it any more. GuardNgin keeps no copy. This cannot be undone.', 'yes' => 'Delete it', 'red' => 1 ),
	'rocket-bloat'       => array( 'ask' => 'Clear the saved pages?', 'text' => 'Pages are slower for some minutes, then normal. The website makes them again by itself.', 'yes' => 'Clear them' ),
	'cache-keys'         => array( 'ask' => 'Clear the saved pages?', 'text' => 'The login keys changed, so forms on saved pages do not work. The website makes the pages again by itself.', 'yes' => 'Clear them' ),
	'default-role'       => array( 'ask' => 'Give new accounts the lowest role?', 'text' => 'New accounts cannot change anything on the website then. Accounts that are here already stay as they are.', 'yes' => 'Fix it', 'back' => 'New accounts get the role from before again.' ),
	'empty-temp-files'   => array( 'ask' => 'Delete the empty files?', 'text' => 'A backup or a test left them behind, and nothing is in them. This cannot be undone.', 'yes' => 'Delete them', 'red' => 1 ),
	'known-files'        => array( 'ask' => 'Delete the leftover files?', 'text' => 'The server left them behind, and nothing needs them. GuardNgin keeps a copy for 30 days.', 'yes' => 'Delete them', 'back' => 'GuardNgin puts the files back from its copy.' ),
	'visitor-files'      => array( 'ask' => 'Close the folder with files from visitors?', 'text' => 'Strangers cannot open these files any more. No file is deleted.', 'yes' => 'Close it', 'back' => 'The folder is open again. Anybody who knows an address in it can perhaps open the file.' ),
	'old-downloads'      => array( 'ask' => 'Delete the old downloads?', 'text' => 'They are old copies of plugins and WordPress. GuardNgin keeps no copy. This cannot be undone.', 'yes' => 'Delete them', 'red' => 1 ),
	'innodb'             => array( 'ask' => 'Change the old part of the database?', 'text' => 'It gets the newer kind, which does not break so easily. The website works as before.', 'yes' => 'Change it', 'back' => 'These tables get their old kind again. Nothing in them is lost.' ),
	'https-address'      => array( 'ask' => 'Use the safe address of the website?', 'text' => 'The website starts with https then. Everybody has to log in again, you too.', 'yes' => 'Use it', 'back' => 'The website uses the address without the lock again. Everybody has to log in again, you too.' ),
	'rocket-lists'       => array( 'ask' => 'Make the lists of WP Rocket new?', 'text' => 'They still have addresses without the lock. Pages can be slower for some minutes, then normal.', 'yes' => 'Make them new' ),
	'force-https'        => array( 'ask' => 'Send every visit to the safe address?', 'text' => 'Who comes with http gets the same page with https. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Send them', 'back' => 'The website uses the address without the lock again. Everybody has to log in again, you too.' ),
	'hide-php'           => array( 'ask' => 'Hide the PHP version?', 'text' => 'Strangers do not see any more which version the server uses. Visitors notice nothing.', 'yes' => 'Hide it', 'back' => 'The website shows its PHP version again.' ),
	'hsts'               => array( 'ask' => 'Tell browsers to use only the safe address?', 'text' => 'Browsers remember it for some time. So the website needs a good certificate all the time.', 'yes' => 'Tell them', 'back' => 'The website does not tell browsers any more to use only the safe address. Some remember it for a while.' ),
	'hsts-end'           => array( 'ask' => 'Take out the old line about the safe address?', 'text' => 'It is not needed any more. Visitors notice nothing.', 'yes' => 'Take it out' ),
	'close-includes'     => array( 'ask' => 'Close the inner files of WordPress?', 'text' => 'Strangers cannot open them directly any more. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Close them', 'back' => 'Strangers can open the inner files of WordPress again.' ),
	'close-logs'         => array( 'ask' => 'Close the lists of errors for strangers?', 'text' => 'Strangers cannot open them any more, and the hosting company still can. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Close them', 'back' => 'Strangers can open the lists of errors again.' ), // lane log
	'old-php-ini'        => array( 'ask' => 'Delete the old settings file?', 'text' => 'Nothing on the website needs it. GuardNgin keeps a copy for 30 days, and tests the website after that.', 'yes' => 'Delete it', 'back' => 'GuardNgin puts the file back from its copy. It is better without it.' ), // lane log
	'end-old-logins'     => array( 'ask' => 'End the old logins of administrators?', 'text' => 'These people have to log in again. Nothing else changes.', 'yes' => 'End them' ),
	'webp-rule'          => array( 'ask' => 'Send the small images to visitors?', 'text' => 'The images themselves stay as they are. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Send them', 'back' => 'Visitors get the big images again. All small copies stay on the server.' ),
	'webp-out'           => array( 'ask' => 'Stop sending the small images?', 'text' => 'Visitors get the big images again. All small copies stay on the server.', 'yes' => 'Stop it' ),
	// GuardNgin deletes them by itself, and its point has no button.
	'backup-old-files' => array( 'ask' => 'Delete the old backup files?', 'text' => 'UpdraftPlus does not know them any more. The newest complete backup stays. GuardNgin keeps no copy. This cannot be undone.', 'yes' => 'Delete them', 'red' => 1 ),
	// lane less-notices
	'comments-close'     => array( 'ask' => 'Close comments under old posts, pages and files?', 'text' => 'Visitors cannot write new comments there. Comments that are there stay, and new posts do not change.', 'yes' => 'Close them', 'back' => 'Visitors can write comments there again.' ),
	'comments-off'       => array( 'ask' => 'Turn off comments for new posts?', 'text' => 'Posts that are here already stay as they are, with their comments.', 'yes' => 'Turn them off', 'back' => 'The setting for new posts is as it was before.' ),
	'resmushit-off'      => array( 'ask' => 'Turn off the plugin reSmush.it?', 'text' => 'It is not deleted, and no image changes. You can turn it on again under Plugins.', 'yes' => 'Turn it off' ),
	'registration-off'   => array( 'ask' => 'Turn off new accounts?', 'text' => 'Strangers cannot make an account here any more. Accounts that are here already stay.', 'yes' => 'Turn them off', 'back' => 'Everybody can make an account on this website again.' ),
	'uploads-no-php'     => array( 'ask' => 'Stop programs in the image folder?', 'text' => 'Images and other files open as before. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Stop them', 'back' => 'A program in the image folder can run again.' ),
	'uploads-https'      => array( 'ask' => 'Use the safe address for images too?', 'text' => 'Who comes with http gets the same image with https. Visitors notice nothing.', 'yes' => 'Use it', 'back' => 'Images open without the lock again too.' ),
	'cache-no-php'       => array( 'ask' => 'Stop programs in the folder for saved pages?', 'text' => 'Saved pages and all other files open as before. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Stop them', 'back' => 'A program in the folder for saved pages can run again.' ),
	'aios-keys'          => array( 'ask' => 'Stop the change of the login keys?', 'text' => 'The forms go on working then. Everybody has to log in again, you too.', 'yes' => 'Stop it', 'back' => 'All-In-One Security changes the login keys again. Everybody has to log in again, you too.' ),
	'config-rights'      => array( 'ask' => 'Protect the file with the password?', 'text' => 'Others on the server cannot read it any more. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Protect it', 'back' => 'The file with the password gets its old rights again.' ),
	'file-rights'        => array( 'ask' => 'Stop others on the server from changing files?', 'text' => 'The website works as before. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Stop them', 'back' => 'The files get their old rights again.' ),
	'vault-install'      => array( 'ask' => 'Install Form Vault?', 'text' => 'It keeps a copy of every enquiry, so that none gets lost. The forms stay as they are.', 'yes' => 'Install it', 'back' => 'Form Vault goes off. The enquiries that it saved stay in the database.' ),
	'vault-import'       => array( 'ask' => 'Move the old enquiries into Form Vault?', 'text' => 'GuardNgin copies them and deletes nothing. It goes on by itself when there are many.', 'yes' => 'Move them', 'back' => 'Moving stops, and the old plugin goes on again. The enquiries that were copied stay in Form Vault.' ),
	'vault-told'         => array( 'ask' => 'Does the person who answers enquiries have all of these now?', 'text' => 'Say yes only when they got the complete list. This point goes away then.', 'yes' => 'Yes, all of them', 'all' => 1, 'back' => 'The point is on the dashboard again.' ),
	'vault-partly-told'  => array( 'ask' => 'Did somebody look at these enquiries?', 'text' => 'Say yes only when the person who answers enquiries has all of them. This point goes away then.', 'yes' => 'Yes', 'all' => 1, 'back' => 'The point is on the dashboard again.' ),
	'vault-past-told'    => array( 'ask' => 'Does the person who answers enquiries have all of these now?', 'text' => 'Say yes only when they got the complete list. This point goes away then.', 'yes' => 'Yes, all of them', 'all' => 1, 'back' => 'The point is on the dashboard again.' ),
	// lane 155
	'mailbox-space'      => array( 'ask' => 'Is there space in the mailbox again?', 'text' => 'Say yes only when somebody deleted old emails there, or when it got more space. This point comes back when the next enquiry is refused.', 'yes' => 'Yes, there is space', 'all' => 1, 'back' => 'The point is on the dashboard again.' ),
	'email-inbox'        => array( 'ask' => 'Did the test email arrive in the Inbox?', 'text' => 'GuardNgin writes down your answer.', 'yes' => 'Yes, in the Inbox', 'back' => 'GuardNgin forgets your answer. The one from before is back.' ),
	'email-spam'         => array( 'ask' => 'Did the test email land in Spam?', 'text' => 'GuardNgin writes down your answer.', 'yes' => 'Yes, in Spam', 'back' => 'GuardNgin forgets your answer. The one from before is back.' ),
	'email-nothing'      => array( 'ask' => 'Did you look in Spam too?', 'text' => 'Only when the test email is not there either, nothing arrived. GuardNgin writes that down.', 'yes' => 'Yes, nothing arrived', 'back' => 'GuardNgin forgets your answer. The one from before is back.' ),
	// lane calm.
	'copies-close'       => array( 'ask' => 'Close the folder with the security copies?', 'text' => 'Strangers cannot open these files any more. No file is deleted.', 'yes' => 'Close it', 'back' => 'The folder is open again. Anybody who knows an address in it can perhaps open the file.' ),
	'rocket-cdn-off'     => array( 'ask' => 'Turn off the service that nobody ordered?', 'text' => 'WP Rocket turned it on by itself, and it does nothing for this website. Visitors notice nothing.', 'yes' => 'Turn it off', 'back' => 'The CDN of WP Rocket is on again.' ),
	'gallery-defer'      => array( 'ask' => 'Fix the gallery?', 'one' => 'Fix the gallery on 1 page?', 'some' => 'Fix the gallery on {n} pages?', 'text' => 'The page loads its gallery at once, so that it always moves. Nothing else changes.', 'texts' => 'The pages load their gallery at once, so that it always moves. Nothing else changes.', 'yes' => 'Fix it', 'back' => 'The gallery loads later again, and it can stand still.' ),
	'suspect'            => array( 'ask' => 'Log everybody out now?', 'text' => 'You have to log in again too. Registration and application passwords will be off. Nothing is deleted.', 'yes' => 'Log everybody out', 'back' => 'Registration and application passwords will be as before. Everybody stays logged out.' ), // lane 170
	// lane quiet
	'https-files'        => array( 'ask' => 'Load images and files with the safe address?', 'text' => 'Browsers do not block them any more. The pages themselves are not changed.', 'yes' => 'Load them', 'back' => 'These images and files come over the old address again. Browsers may block some.' ),
	'still-start'        => array( 'ask' => 'Turn off the animation at the start of the home page?', 'text' => 'The first part appears at once then, without fading or sliding in. The page itself is not changed.', 'yes' => 'Turn it off', 'back' => 'The animation at the start of the home page is back.' ),
	'videos-later'       => array( 'ask' => 'Load videos only when somebody plays them?', 'text' => 'A video without a cover image shows an empty box until then. The pages themselves are not changed.', 'yes' => 'Load them later', 'back' => 'Videos load together with the page again.' ),
	'search-on'          => array( 'ask' => 'Let Google show this website?', 'text' => 'Is the website ready for visitors? Google can need days to forget a page again.', 'yes' => 'Let Google show it', 'back' => 'Google may not show this website any more. It can need days to forget a page.' ),
	'privacy-page'       => array( 'ask' => 'Choose the privacy policy page?', 'text' => 'WordPress and the forms can link to it then. The page itself is not changed.', 'yes' => 'Choose it', 'back' => 'The setting is as it was before. The page itself stays.' ),
	'known-admin'        => array( 'ask' => 'Do you know this person?', 'text' => 'Say yes only when you know who uses the account, and when it must be an administrator.', 'yes' => 'Yes, I do', 'back' => 'GuardNgin asks about this person again.' ),
	// lane zoom.
	'access-help'        => array( 'ask' => 'Help people who need larger letters or a screen reader?', 'text' => 'They can make pages larger on a phone, and hear the names of buttons. Nobody else sees a difference.', 'yes' => 'Help them', 'back' => 'People cannot make the pages larger with two fingers any more, and the names of buttons go.' ),
	'robot-off'          => array( 'ask' => 'Turn off the spam check that no form uses?', 'text' => 'Pages with a form open faster. Every form keeps the check that it has now.', 'yes' => 'Turn it off', 'back' => 'Pages with a form load the spam check of Google again.' ),
	// lane redirect.
	'redirect-found'     => array( 'ask' => 'Lead the old addresses to the right page?', 'text' => 'Visitors of an old address come to the page with the same name.', 'yes' => 'Lead them', 'back' => 'Visitors of these old addresses see "not found" again. GuardNgin does not lead them by itself any more.' ),
	'redirect-okay'      => array( 'ask' => 'Do you know all of these addresses?', 'text' => 'Say yes only when you have read the list. GuardNgin sends visitors to these websites again then.', 'yes' => 'Yes, all of them', 'all' => 1, 'back' => 'GuardNgin sends nobody to these websites any more, until somebody says yes again.' ), // lane 155
	'image-use'          => array( 'ask' => 'Use this image?', 'text' => 'Visitors see it on the page then. The page itself is not changed: the image gets a copy under the missing name.', 'yes' => 'Use it', 'back' => 'The copy is deleted, and the image is missing on the page again.' ), // lane lost
	'sender-own'         => array( 'ask' => 'Send the emails as your own domain?', 'text' => 'GuardNgin sends one test email to its own address first. What people read in an email stays the same.', 'yes' => 'Use my domain', 'back' => 'The server puts its own name into the emails again, where nobody sees it.' ), // lane sender
	'redirect-tidy'      => array( 'ask' => 'Put the list of redirects in order?', 'text' => 'Old addresses lead straight to the last page then, and none goes in a circle.', 'yes' => 'Put it in order', 'back' => 'The list of redirects is as it was before.' ),
	'redirect-move'      => array( 'ask' => 'Take over the redirects of the plugin Redirection?', 'text' => 'GuardNgin does them then, and Redirection goes off. Nothing is deleted.', 'yes' => 'Take them over', 'back' => 'The plugin Redirection is turned on again. The redirects that came from it go out of GuardNgin.' ),
	// lane clean.
	'clean-*'            => array( 'ask' => 'Delete what {name} left behind?', 'text' => 'No plugin and no design here uses it. A copy stays for 30 days.', 'yes' => 'Delete it', 'back' => 'GuardNgin puts everything back from its copy.' ),
	'clean-managewp'     => array( 'ask' => 'Remove ManageWP from this website?', 'text' => 'A copy stays for 30 days. But its keys are deleted for ever: after Undo you have to connect the website there again.', 'yes' => 'Remove it', 'all' => 1, 'back' => 'ManageWP is installed again. You have to connect the website there once more.' ),
	'managewp-keep'      => array( 'ask' => 'Keep ManageWP?', 'text' => 'Say yes only when somebody still needs it. GuardNgin does not remove it then.', 'yes' => 'Keep it', 'back' => 'GuardNgin removes ManageWP by itself again, after a fresh backup.' ),
	// lane 156
	'clean-* (whole)' => array( 'ask' => 'Delete {name} now?', 'text' => 'GuardNgin makes a copy first and tests the website after it. Undo works for 30 days.', 'yes' => 'Delete it', 'back' => 'GuardNgin puts it back from its copy, with its settings.' ),
	'goes-keep-*'     => array( 'ask' => 'Keep it?', 'text' => 'GuardNgin does not delete it by itself then.', 'yes' => 'Keep', 'back' => 'GuardNgin deletes it by itself again, after 24 hours at the earliest.' ),
	'weekly-backup'   => array( 'ask' => 'Make a backup every week?', 'text' => 'UpdraftPlus saves the files and the database once a week then, at night.', 'yes' => 'Set it', 'back' => 'UpdraftPlus has its old schedule again.' ),
	'backup-new'      => array( 'ask' => 'Make a new backup?', 'text' => 'UpdraftPlus makes it. That can take some minutes, and it goes on by itself.', 'yes' => 'Make a backup' ),
	'clean-* (moved)'    => array( 'ask' => 'Delete the old enquiries of {name}?', 'text' => 'They stay in Form Vault. A copy stays for 30 days.', 'yes' => 'Delete them', 'back' => 'GuardNgin puts the old enquiries back from its copy.' ),
	'moved-meant'        => array( 'ask' => 'Why are these enquiries not needed?', 'text' => 'The next person sees your reason.', 'yes' => 'Save', 'back' => 'GuardNgin asks about these enquiries again. What was deleted already has its own line in History.' ),
	// lane memory
	'more-memory'        => array( 'ask' => 'Give pages for visitors more memory?', 'text' => 'They get 256 MB, so they do not stop half-way. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Give it', 'back' => 'Pages for visitors have as much memory as before again. Some may stop half-way.' ),
	// lane names
	'editor-off'         => array( 'ask' => 'Turn off the editor for code?', 'text' => 'Nobody can change the files of plugins and designs inside WordPress then. Updates work as before.', 'yes' => 'Turn it off', 'back' => 'Administrators can change the code inside WordPress again.' ),
	'public-name'        => array( 'ask' => 'Give these people another public name?', 'text' => 'Visitors see the first and last name, or the name of the website. The login stays the same.', 'yes' => 'Change the public names', 'back' => 'The public name of this person is the login name again. GuardNgin does not change it any more.' ),
	// lane copyright-year
	'copyright-year'     => array( 'ask' => 'Write the present year in the copyright line?', 'text' => 'Only the year changes. GuardNgin compares the pages before and after.', 'yes' => 'Change the year', 'back' => 'The old year is back, and GuardNgin does not change it again by itself.' ),
	// lane values
	'raise-values'       => array( 'ask' => 'Raise the PHP values of this website?', 'text' => 'Larger uploads and backups come to their end then. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Raise them', 'back' => 'The website has the PHP values of the hosting company again. A large upload may stop half-way.' ),
	'update-page'        => array( 'ask' => 'Use the GuardNgin page for updates?', 'text' => 'Visitors see a calm page with your logo for the minutes of an update. The page that is there now is kept.', 'yes' => 'Use it', 'back' => 'Visitors see the page from before again during an update.' ), // lane maintenance
	// lane rocket-own
	'rocket-combine'     => array( 'ask' => 'Load the design in small files?', 'text' => 'A page loads only what it needs then. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Load small files', 'back' => 'WP Rocket puts all design files into one big file again.' ),
	'rocket-sizes'       => array( 'ask' => 'Add the missing sizes of images?', 'text' => 'Pages do not jump any more while they load. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Add them', 'back' => 'Pages can jump again while they load.' ),
	'rocket-phones'      => array( 'ask' => 'Load the whole design at once?', 'text' => 'Pages have their right width on a phone from the start. GuardNgin tests the website and goes back when something does not work.', 'yes' => 'Load it at once', 'back' => 'WP Rocket shows a page first with its short list of design rules again.' ),
	// lane security-switch
	'security-swap'      => array( 'ask' => 'Change to All-In-One Security?', 'text' => 'The new firewall is on and tested before the old plugin goes, with a copy. It takes about 20 minutes.', 'yes' => 'Change it', 'back' => 'The old plugin comes back with its settings and its firewall, and is switched on. It takes about 20 minutes.' ),
	'security-swap-yes'  => array( 'ask' => 'Change to All-In-One Security?', 'text' => 'The new firewall is on and tested before the old plugin goes, with a copy. It takes about 20 minutes.', 'yes' => 'Change it', 'back' => 'The old plugin comes back with its settings and its firewall, and is switched on. It takes about 20 minutes.' ),
	// lane cache-only
	'cache-swap'         => array( 'ask' => 'Change to WP Rocket?', 'text' => 'WP Rocket takes over and is tested. Then the old plugin goes, with a copy. It takes some minutes.', 'yes' => 'Change it', 'back' => 'The old plugin comes back with its settings and is switched on. It takes some minutes.' ),
	'cache-swap-shop'    => array( 'ask' => 'Change to WP Rocket in this shop?', 'text' => 'The object cache of the old plugin goes too. A large shop can be slower without it. The old plugin goes with a copy.', 'yes' => 'Change it', 'back' => 'The old plugin comes back with its settings and its object cache. It takes some minutes.' ),
);

/** Names of the parts, as in the drawing. "hacked" and "vault" are not in it. */
const GN_AREAS = array(
	'backup'       => 'Backup',
	'php'          => 'PHP',
	'cache'        => 'Cache',
	'updates'      => 'Updates',
	'security'     => 'Security',
	'hacked'       => 'Break-in check',
	'files'        => 'Files',
	'speed'        => 'Speed',
	'pictures'     => 'Images',
	'settings'     => 'Settings',
	'housekeeping' => 'Cleaning up',
	'email'        => 'Email records',
	'forms'        => 'Forms',
	'content'      => 'Content',
	'errors'       => 'Errors',
	'maillog'      => 'Sent emails',
	'vault'        => 'Enquiries',
	'law'          => 'Company and privacy', // lane law.
);

/** lane 155. The name of the button for all checks, the same as GuardNgin_Board::CHECK. */
const GN_CHECK = 'Check and fix';

/** How a sentence of the list is said in the plugin, in this order. {who} is our team, see gn_us(). */
const GN_SAY = array(
	'~^Still here [^?]+\? Press ~'                            => 'Press ',
	'~^Open GuardNgin(?: in WordPress)? and press ~'          => 'Press ',
	'~^Open GuardNgin(?: in WordPress)? and look at the list~' => 'Look at the list below',
	'~^Open GuardNgin in WordPress and read ~'                => 'Read below ',
	'~^Open GuardNgin in WordPress and look at each name~'    => 'Look at each name below',
	'~^Open the list in GuardNgin~'                           => 'Look at the list below',
	'~from the list in GuardNgin~'                            => 'from the list below',
	'~under (?:\*\*)?Details(?:\*\*)?\.$~'                       => 'below.',
	'~\*\*' . GN_CHECK . '\*\*~'                            => '**Check again**',
	'~(\*\*Check again\*\*) in GuardNgin~'                    => '$1',
	// The message to the hosting company is not in the plugin: our team sends it.
	'~Press \*\*Copy message\*\* and send it to the hosting company~' => 'Ask {who}',
	'~press \*\*Copy message\*\* and send it to the hosting company~' => 'ask {who}',
	'~Press \*\*Hand it over\*\* and write how many ~'        => 'Tell {who} how many ',
	'~Press \*\*Hand it over\*\*~'                            => 'Ask {who}',
	'~press \*\*Hand it over\*\*~'                            => 'ask {who}',
	'~\*\*It is all right\*\*~'                               => '**Ignore**',
	'~Open WordPress > ~'                                     => 'Open ',
	'~\*\*Form Vault\*\* in WordPress~'                       => '**Form Vault**',
);

/**
 * The rows of the list: ids, present titles, new text, meaning, steps, who.
 *
 * @param string $text words.md.
 * @return array
 */
function gn_rows( $text ) {
	$rows = array();
	$in   = false;
	foreach ( explode( "\n", $text ) as $line ) {
		if ( '| Id | Present title | New text | What it means | What to do | Who |' === $line ) {
			$in = true;
		} elseif ( '|' !== substr( $line, 0, 1 ) ) {
			$in = false;
		} elseif ( $in && 0 !== strpos( $line, '|---' ) ) {
			$cells = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
			if ( 6 !== count( $cells ) ) {
				throw new RuntimeException( 'Not six cells: ' . substr( $line, 0, 80 ) );
			}
			$rows[] = $cells;
		}
	}
	return $rows;
}

/**
 * How a text with a number is said when the number is 1: the table "One of them" of the list.
 *
 * @param string $text words.md.
 * @return array Text => text for one, empty = the text is right for one as well.
 */
function gn_ones( $text ) {
	$out = array();
	$in  = false;
	foreach ( explode( "\n", $text ) as $line ) {
		if ( '| With a number | One of them |' === $line ) {
			$in = true;
		} elseif ( '|' !== substr( $line, 0, 1 ) ) {
			$in = false;
		} elseif ( $in && 0 !== strpos( $line, '|---' ) ) {
			list( $more, $one ) = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
			$out[ $more ]       = '(the same)' === $one ? '' : $one;
		}
	}
	return $out;
}

/**
 * The steps for everybody, without those of the senior: these are in the details that the plugin writes itself.
 *
 * @param string $text Cell of the list.
 * @param string $id   First id of the row.
 * @param bool   $once The senior, at once: nobody else does anything here.
 * @return array text, and what is under it: check, all, formtest, ignore, know (the names, each with its button), or fix (the
 *               button of the point). free = only when the point has no button.
 */
function gn_steps( $text, $id, $once ) {
	$out = array();
	foreach ( explode( '<br>', $text ) as $n => $step ) {
		if ( 0 !== strpos( $step, ( $n + 1 ) . '. ' ) ) {
			throw new RuntimeException( "Not step $n: $step" );
		}
		$step = ltrim( strstr( $step, ' ' ) );
		if ( 0 === strpos( $step, 'Senior: ' ) ) {
			break;
		}
		$fix  = preg_match( '~^(?:Still here [^?]+\? )?Press \*\*(Fix|Turn off|Clear|Clean up)\*\* in GuardNgin~', $step ) || preg_match( '~[Pp]ress \*\*Use (?:this image|the GuardNgin page)\*\* in GuardNgin~', $step ) /* lane lost, lane maintenance */ || preg_match( '~press \*\*Turn off\*\* in GuardNgin~', $step );
		$all  = 0 === strpos( $id, 'not_' ) && false !== strpos( $step, '**' . GN_CHECK . '**' );
		$step = $all ? 'Press **' . GN_CHECK . '**.' : str_replace( ' in GuardNgin.', '.', preg_replace( array_keys( GN_SAY ), array_values( GN_SAY ), $step ) );
		$one  = array( 'text' => ucfirst( $step ) );
		if ( $fix ) {
			$one['do'] = 'fix';
		} elseif ( $all ) {
			$one['do'] = 'all';
		} elseif ( false !== strpos( $step, '**Check again**' ) ) {
			$one['do'] = 'check';
		} elseif ( false !== strpos( $step, '**Send test**' ) && 0 === strpos( $id, 'forms-' ) ) {
			$one['do'] = 'formtest';
		} elseif ( false !== strpos( $step, '**Ignore**' ) ) {
			$one['do'] = 'ignore';
		} elseif ( false !== strpos( $step, 'at each name below' ) ) {
			$one['do'] = 'know';
		}
		if ( 0 === strpos( $one['text'], 'No button? ' ) ) {
			$one['text'] = substr( $one['text'], 11 );
			$one['free'] = true;
		}
		$out[] = $one;
	}
	$out = gn_ask_once( $out );
	if ( $once ) {
		$last = end( $out );
		if ( 'Ask {who}.' !== $last['text'] ) {
			throw new RuntimeException( "The last step of $id is not to hand it over." );
		}
		$out[ count( $out ) - 1 ]['text'] = 'Ask {who} now.';
	}
	return $out;
}

/**
 * Our team is asked once, and with more than one way to it, it needs to know what the person saw.
 *
 * @param array $steps Steps.
 * @return array
 */
function gn_ask_once( $steps ) {
	$saw = 'Ask {who} and write what you saw.';
	$ask = preg_grep( '~(?:^|[:?] )ask \{who\}(?: today| and write what you saw)?\.$~i', array_column( $steps, 'text' ) );
	if ( count( $ask ) < 2 ) {
		return $steps;
	}
	$n = key( $ask );
	return array_merge( array_slice( $steps, 0, $n ), array( array( 'text' => 0 === strpos( $ask[ $n ], 'Ask' ) && ! in_array( $saw, $ask, true ) ? $ask[ $n ] : $saw ) ) );
}

/**
 * Our team has no name in the plugin, because the reader may be the client. There is a button for it, see GuardNgin_Help.
 *
 * @param string $text Step.
 * @return string
 */
function gn_us( $text ) {
	$say = static function ( $m ) {
		return ( ctype_upper( $m[1] ) ? 'Press' : 'press' ) . ' **Need help?**';
	};
	$text = preg_replace_callback( '~\b([Aa])sk \{who\}(?= and )~', $say, $text );
	$text = preg_replace_callback( '~\b([Aa])sk \{who\}( now| today|)(?=[.,])~', static function ( $m ) use ( $say ) {
		return $say( $m ) . $m[2] . ' and tell us';
	}, $text );
	$text = preg_replace_callback( '~\b([Tt])ell \{who\}(?= how many )~', static function ( $m ) use ( $say ) {
		return $say( $m ) . ' and tell us';
	}, $text );
	$text = str_replace( ' and press **Need help?** and tell us', ', press **Need help?** and tell us', $text );
	if ( false !== strpos( $text, '{who}' ) ) {
		throw new RuntimeException( 'Nobody knows how to say this: ' . $text );
	}
	return $text;
}

/**
 * The plugin says "image". The list may still say "picture": only the titles of the checks must, see GuardNgin_Words::IMAGE. All of these
 * are our own sentences, so the word itself can be changed here.
 *
 * @param string $text New text, meaning or step.
 * @return string
 */
function gn_image( $text ) {
	return preg_replace( array( '~\bA picture\b~', '~\ba picture\b~', '~\bPicture(s?)\b~', '~\bpicture(s?)\b~' ), array( 'An image', 'an image', 'Image$1', 'image$1' ), $text );
}

/**
 * The table.
 *
 * @param string $text words.md.
 * @return array rows, buttons, areas, asks.
 */
function gn_make( $text ) {
	$rows = array();
	$seen = array();
	$gone = array_filter( array_keys( GN_HERE ), static function ( $say ) use ( $text ) {
		return false === strpos( $text, $say );
	} );
	$text = strtr( $text, GN_HERE );
	$ones = gn_ones( $text );
	$used = array();
	foreach ( gn_rows( $text ) as list( $ids, $titles, $new, $means, $todo, $who ) ) {
		$ids = explode( ', ', trim( $ids, '`' ) );
		$new = trim( $new, '*' );
		if ( false !== strpos( $new, '{n}' ) ) {
			if ( ! isset( $ones[ $new ] ) ) {
				throw new RuntimeException( 'No form for one: ' . $new );
			}
			$used[] = $new;
		}
		if ( in_array( $ids[0], GN_NOT_HERE, true ) ) {
			$seen = array_merge( $seen, $ids );
			continue;
		}
		$once = '**Senior, at once**' === $who;
		$row  = array(
			'ids'    => $ids,
			'titles' => explode( '; ', $titles ),
			'text'   => $new,
			'means'  => isset( GN_MEANS[ $ids[0] ] ) ? GN_MEANS[ $ids[0] ] : $means,
		);
		if ( ! empty( $ones[ $new ] ) ) {
			$row['one'] = $ones[ $new ];
		}
		$steps = preg_match( GN_EVENTS, $ids[0] ) ? array() : gn_steps( $todo, $ids[0], $once );
		if ( $steps ) {
			$row['steps'] = $steps;
		}
		$row += array_filter(
			array(
				'sign' => $once && ! in_array( $ids[0], GN_NO_SIGN, true ),
				'now'  => in_array( $ids[0], GN_NOW, true ),
				'dark' => in_array( $ids[0], GN_DARK, true ),
				'line' => isset( GN_LINE[ $ids[0] ] ) ? GN_LINE[ $ids[0] ] : '',
			)
		);
		foreach ( $ids as $id ) {
			$row['ids']    = array_merge( $row['ids'], isset( GN_IDS[ $id ] ) ? GN_IDS[ $id ] : array() );
			$row['titles'] = array_merge( $row['titles'], isset( GN_TITLES[ $id ] ) ? GN_TITLES[ $id ] : array() );
		}
		foreach ( array_intersect( array( 'text', 'one', 'means', 'line' ), array_keys( $row ) ) as $cell ) {
			$row[ $cell ] = gn_image( $row[ $cell ] );
		}
		foreach ( $steps as $n => $step ) {
			$row['steps'][ $n ]['text'] = gn_us( gn_image( $step['text'] ) );
		}
		$all = gn_text( $row );
		if ( preg_match( '~\bsame (?:as above|steps)|the point with the same name|Hand it over|Copy message|Open GuardNgin|Innovative Hub|\*\* in GuardNgin~i', $all ) ) {
			throw new RuntimeException( $ids[0] . ' speaks about another row, or about a button that the plugin does not have: ' . $all );
		}
		$seen   = array_merge( $seen, $ids );
		$rows[] = $row;
	}
	$tables = array( GN_NOW, GN_NO_SIGN, GN_DARK, array_keys( GN_MEANS ), array_keys( GN_TITLES ), array_keys( GN_IDS ), array_keys( GN_LINE ) );
	$gone   = array_merge( $gone, array_diff( array_unique( array_merge( ...$tables ) ), $seen ), array_diff( array_keys( $ones ), $used ) );
	if ( $gone || count( $seen ) !== count( array_unique( $seen ) ) ) {
		throw new RuntimeException( 'Not in the list any more, or twice: ' . implode( ', ', $gone ) );
	}
	return array( 'rows' => $rows, 'buttons' => GN_BUTTONS, 'areas' => GN_AREAS, 'asks' => GN_ASKS );
}

/**
 * Everything that a person reads of a row.
 *
 * @param array $row Row.
 * @return string
 */
function gn_text( $row ) {
	return implode( ' ', array_merge( array( $row['text'], $row['means'] ), array_column( isset( $row['steps'] ) ? $row['steps'] : array(), 'text' ) ) );
}

/**
 * The table as text, one row on each line, so that a change is easy to see.
 *
 * @param array $table Table.
 * @return string
 */
function gn_json( $table ) {
	$line = static function ( $x ) {
		return json_encode( $x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	};
	$asks = array();
	foreach ( $table['asks'] as $fix => $ask ) {
		$asks[] = $line( $fix ) . ': ' . $line( $ask );
	}
	return "{\n\"made\": \"By tests/make-words.php from the word list of GuardNgin. Never change it by hand.\",\n\"rows\": [\n" . implode( ",\n", array_map( $line, $table['rows'] ) ) . "\n],\n\"buttons\": " . $line( $table['buttons'] ) . ",\n\"areas\": " . $line( $table['areas'] ) . ",\n\"asks\": {\n" . implode( ",\n", $asks ) . "\n}\n}\n";
}

if ( isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	if ( empty( $argv[1] ) || ! is_file( $argv[1] ) ) {
		fwrite( STDERR, "php tests/make-words.php <words.md>\n" );
		exit( 1 );
	}
	$table = gn_make( file_get_contents( $argv[1] ) );
	file_put_contents( dirname( __DIR__ ) . '/includes/words.json', gn_json( $table ) );
	echo count( $table['rows'] ) . " rows\n";
}
