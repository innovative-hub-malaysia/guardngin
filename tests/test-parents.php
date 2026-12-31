<?php
/**
 * Rewrite rules in the folders above uploads.
 *
 * @package GuardNgin
 */

/** What judge() says about some lines. @return array */
function parents( ...$lines ) {
	return GuardNgin_Parents::judge( implode( "\n", $lines ) );
}

$wordpress = array( '# BEGIN WordPress', '<IfModule mod_rewrite.c>', 'RewriteEngine On', 'RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]', 'RewriteBase /', 'RewriteRule ^index\.php$ - [L]', 'RewriteCond %{REQUEST_FILENAME} !-f', 'RewriteCond %{REQUEST_FILENAME} !-d', 'RewriteRule . /index.php [L]', '</IfModule>', '# END WordPress' );
$hotlink   = array( 'RewriteCond %{HTTP_REFERER} !^$', 'RewriteCond %{HTTP_REFERER} !^https://www\.example\.com [NC]', 'RewriteRule \.(gif|jpe?g?|png)$ - [F,NC,L]' );
$trace     = array( 'RewriteCond %{REQUEST_METHOD} ^(TRACE|TRACK)', 'RewriteRule .* - [F]' );

same( 'parents WordPress', array(), parents( ...$wordpress ) );
same( 'parents WordPress in a folder', array(), parents( 'RewriteRule . /shop/index.php [L]' ) );
same( 'parents network', array(), parents( 'RewriteRule ^([_0-9a-zA-Z-]+/)?wp-admin$ $1wp-admin/ [R=301,L]', 'RewriteCond %{REQUEST_FILENAME} -f [OR]', 'RewriteRule ^ - [L]', 'RewriteRule ^([_0-9a-zA-Z-]+/)?(wp-(content|admin|includes).*) $2 [L]', 'RewriteRule ^([_0-9a-zA-Z-]+/)?(.*\.php)$ $2 [L]' ) );
same( 'parents a plugin wrote in the block of WordPress', array( 'RewriteCond %{REQUEST_FILENAME} -s | RewriteRule ^wp-content/uploads/private/(.*)$ dl.php?file=$1 [L]' ), parents( '# BEGIN WordPress', 'RewriteCond %{REQUEST_FILENAME} -s', 'RewriteRule ^wp-content/uploads/private/(.*)$ dl.php?file=$1 [L]', '# END WordPress' ) );
same( 'parents WP Rocket', array(), parents( '# BEGIN WP Rocket v3.20', 'RewriteCond %{REQUEST_METHOD} GET', 'RewriteRule .* "%{DOCUMENT_ROOT}/wp-content/cache/wp-rocket/%{HTTP_HOST}%{REQUEST_URI}/index.html" [L]', '# END WP Rocket' ) );
same( 'parents All-In-One Security', array(), parents( '# BEGIN All In One WP Security', ...array_merge( $trace, array( '# END All In One WP Security' ) ) ) );
same( 'parents All-In-One Security against hotlinks', array( 'block "All In One WP Security"' ), parents( '# BEGIN All In One WP Security', ...array_merge( $trace, $hotlink, array( '# END All In One WP Security' ) ) ) );
same( 'parents hotlinks without a block', array( implode( ' | ', $hotlink ) ), parents( ...$hotlink ) );
same( 'parents another block, named once', array( 'block "Protect Uploads"' ), parents( '# BEGIN Protect Uploads', ...array_merge( $hotlink, $hotlink, array( '# END Protect Uploads' ) ) ) );
foreach ( array( 'RewriteCond %{HTTPS} off', 'RewriteCond %{HTTPS} !=on [NC]', 'RewriteCond %{HTTP_HOST} ^example\.com [NC]', 'RewriteCond %{HTTP:X-Forwarded-Proto} !https' ) as $if ) {
	same( "parents address: $if", array(), parents( $if, 'RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/[0-9a-zA-Z_-]+$', 'RewriteRule ^(.*)$ https://www.example.com/$1 [L,R=301]' ) );
}
same( 'parents https with the name', array(), parents( 'RewriteCond %{HTTPS} off', 'RewriteRule .* https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]' ) );
foreach ( array(
	'refuses'        => array( 'RewriteCond %{HTTP_HOST} evil', 'RewriteRule .* - [F]' ),
	'other question' => array( 'RewriteCond %{HTTPS} off', 'RewriteCond %{REMOTE_ADDR} ^1', 'RewriteRule .* https://www.example.com/ [R]' ),
	'no question'    => array( 'RewriteRule ^wp-content/uploads/(.*)$ https://cdn.example.com/$1 [R=302,L]' ),
	'names uploads'  => array( 'RewriteCond %{HTTP_HOST} ^www', 'RewriteRule ^wp-content/uploads/(.*)$ https://www.example.com/dl.php?f=$1 [R=302,L]' ),
	'not a redirect' => array( 'RewriteCond %{HTTP_HOST} x', 'RewriteRule .* /login.php [L]' ),
	'small letters'  => array( 'rewriterule .* - [F]' ),
	'two lines'      => array( 'RewriteRule \\', '.* - [F]' ),
) as $n => $lines ) {
	same( "parents $n", 1, count( parents( ...$lines ) ) );
}
same( 'parents two lines are one rule', array( 'RewriteRule .* - [F]' ), parents( 'RewriteRule \\', '.* - [F]' ) );
same( 'parents a rule that refuses, in the block of WP Rocket', array( 'block "WP Rocket"' ), parents( '# BEGIN WP Rocket', 'RewriteRule .* - [F,L]', '# END WP Rocket' ) );
$private = array( 'RewriteCond %{HTTP_COOKIE} !wordpress_logged_in', 'RewriteRule ^wp-content/uploads/private/ /login [R,L]' );
foreach ( array( 'WP Rocket v3', 'All In One WP Security', 'GuardNgin' ) as $name ) {
	same( "parents $name without its end", implode( ' | ', $private ), array_slice( parents( "# BEGIN $name", 'RewriteRule .* x [L]', ...$private ), -1 )[0] );
	same( "parents $name, twice, one end", 1, count( parents( "# BEGIN $name", 'RewriteRule .* x [L]', "# BEGIN $name", 'RewriteRule .* x [L]', "# END $name" ) ) );
	same( "parents $name, and another block before its end", 2, count( parents( "# BEGIN $name", 'RewriteRule .* x [L]', '# BEGIN Private', ...array_merge( $private, array( '# END Private', "# END $name" ) ) ) ) );
}
foreach ( array( GuardNgin_Parents::CONFIRM, file_get_contents( GUARDNGIN_DIR . 'README.md' ) ) as $n => $text ) {
	same( "parents 5G and 6G are named: $n", 1, preg_match( '~5G and 6G firewall rules of All-In-One Security~', $text ) );
}
same( 'parents no rewrite rules, or in a comment', array(), parents( 'Options -Indexes', '# RewriteRule .* - [F]', '<Files x.php>', 'Require all denied', '</Files>' ) );
