<?php
/**
 * Every sign of a break-in, and every other point that cannot wait: somebody clicks "Ignore", and later something behind it changes.
 * Then it must be on the page again, also when the text of the point is the same as before.
 *
 * With the real checks. A new sign? Its check adds GuardNgin_Ignored::exact() to the point, and it gets a row in signs().
 *
 * @package GuardNgin
 */

foreach ( GN_Share::brings( 'holes', 'watch', 'ignored' ) as $gn_file ) {
	require_once $gn_file;
}

if ( ! function_exists( 'get_core_checksums' ) ) {
	/** The official files of WordPress. The check asks once. */
	function get_core_checksums() {
		$out = array();
		foreach ( signs_official() as $name => $text ) {
			$out[ $name ] = md5( $text );
		}
		return $out;
	}
	function get_locale() {
		return 'en_US';
	}
}
if ( ! function_exists( 'get_template_directory' ) ) {
	function get_template_directory() {
		return WP_CONTENT_DIR . '/themes/parent';
	}
}
if ( ! function_exists( 'get_stylesheet_directory' ) ) {
	function get_stylesheet_directory() {
		return WP_CONTENT_DIR . '/themes/child';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts() {
		return array();
	}
}

/** Files of WordPress: ten that a test changes, and the ones that the tests need. */
function signs_official() {
	$out = array();
	foreach ( array( 'wp-admin/includes/plugin.php', 'wp-admin/includes/update.php', WPINC . '/pluggable.php' ) as $name ) {
		$out[ $name ] = (string) file_get_contents( ABSPATH . $name );
	}
	for ( $i = 10; $i < 20; $i++ ) {
		$out[ "wp-admin/f$i.php" ] = "official $i";
	}
	return $out;
}

/** Hidden code. */
function signs_evil( $what = 'x' ) {
	return 'ev' . 'al(base64_' . "decode('" . base64_encode( $what ) . "'))";
}

/** Ten files in a folder. One of them has a name that looks like a remark. The text of a point does not name all of them. */
function signs_ten( $dir ) {
	for ( $i = 10; $i < 19; $i++ ) {
		put( "$dir/f$i.php", "<?php echo $i;" );
	}
	put( "$dir/f19 (1).php", '<?php echo 19;' );
}

/** What somebody can do with ten files, without another word in the point. */
function signs_files( $dir ) {
	return array(
		'other content in a file that the text names'  => static function () use ( $dir ) {
			put( "$dir/f10.php", IGNORED_EVIL );
		},
		'other content in one of "and 2 more"'         => static function () use ( $dir ) {
			put( "$dir/f18.php", IGNORED_EVIL );
		},
		'other content, a name with a bracket'         => static function () use ( $dir ) {
			put( "$dir/f19 (1).php", IGNORED_EVIL );
		},
		'another file in the place of one that is not named' => static function () use ( $dir ) {
			rename( "$dir/f18.php", "$dir/f18b.php" );
		},
	);
}

/** Rows of a table: eight with a finding, one of them long. $bad gives the finding. */
function signs_rows( $source, $name, $bad ) {
	$rows = array();
	for ( $i = 1; $i <= 8; $i++ ) {
		$rows[ $i * 3 ] = array( sprintf( $name, $i ), $bad . ' <p>Text ' . $i . '</p> ' . ( 8 === $i ? str_repeat( 'Long text. ', 60000 ) : '' ) . 'The end' );
	}
	$GLOBALS['wpdb']->table            = array( array(), array(), array() );
	$GLOBALS['wpdb']->table[ $source ] = $rows;
}

/** What somebody can do with these rows. The piece that the point shows stays the same. */
function signs_changed_rows( $source, $name, $bad ) {
	$end = static function ( $id, $text ) use ( $source ) {
		$GLOBALS['wpdb']->table[ $source ][ $id ][1] = str_replace( 'The end', $text, $GLOBALS['wpdb']->table[ $source ][ $id ][1] );
	};
	return array(
		'something else further down in a row'            => static function () use ( $end ) {
			$end( 3, signs_evil( 'other' ) );
		},
		'one letter at the end of a long row, not named'  => static function () use ( $end ) {
			$end( 24, 'The enD' );
		},
		'another row in the place of one that is not named' => static function () use ( $source, $name, $bad ) {
			unset( $GLOBALS['wpdb']->table[ $source ][24] );
			$GLOBALS['wpdb']->table[ $source ][30] = array( sprintf( $name, 8 ), $bad );
		},
	);
}

/** The email log: result of each email, one in an hour. */
function signs_mails( ...$list ) {
	$GLOBALS['options']['guardngin_mail_log'] = array();
	foreach ( $list as $n => $one ) {
		$GLOBALS['options']['guardngin_mail_log'][] = array( 'time' => $GLOBALS['signs_at'] + 3600 * $n, 'result' => $one, 'to' => 'a***@example.com', 'subject' => '' ) + ( 'sent' === $one ? array() : array( 'form' => 'a' ) );
	}
}

/** One step of a module, until it is done. */
function signs_step( $module, $step ) {
	return static function () use ( $module, $step ) {
		$job = new GuardNgin_Job();
		$n   = 0;
		do {
			$out = GuardNgin_Runner::step( $module, $step, $job );
		} while ( null === $out && ++$n < 2000 );
		return $out;
	};
}

/**
 * Every point that is a sign of a break-in or cannot wait.
 *
 * @return array Id => look: the check. was: makes what a person sees and ignores. then: what changes behind it => how.
 */
function signs() {
	$up      = WP_CONTENT_DIR . '/uploads';
	$no      = 'failed (login refused)';
	$evil    = '<script>' . signs_evil() . '</script>';
	$spam    = '<div style="display:none"><a href="https://a.example.net/">viagra</a></div>';
	$frame   = '<iframe width="0" height="0" src="https://b.example.top/"></iframe>';
	$google  = static function ( $words, $hosts ) {
		$GLOBALS['http']   = array();
		$GLOBALS['server'] = static function ( $url, $args ) use ( $words, $hosts ) {
			$links = '';
			foreach ( $hosts as $host ) {
				$links .= "<a href=\"https://$host/\">x</a> ";
			}
			return array( 'code' => 200, 'headers' => array(), 'body' => '<html><head><title>Example</title></head><body>' . ( false !== strpos( $args['user-agent'], 'Googlebot' ) ? " $words $links" : ' Text' ) . '</body></html>' );
		};
	};
	$sitemap = static function ( $hosts, $pages = array() ) {
		$map = '<urlset>';
		foreach ( $hosts as $host ) {
			$map .= "<url><loc>https://$host/a/</loc></url>";
		}
		foreach ( $pages as $page ) {
			$map .= "<url><loc>https://www.example.com/$page/</loc></url>";
		}
		$GLOBALS['http'] = array( 'https://www.example.com/robots.txt' => array( 200, '', 'Sitemap: https://www.example.com/map.xml' ), 'https://www.example.com/map.xml' => array( 200, '', "$map</urlset>" ) );
	};
	$timer   = static function ( $args ) {
		require_once put( WP_CONTENT_DIR . '/uploads/signs-timer.php', "<?php\nfunction signs_timer() {}\n" );
		$jobs = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$jobs[ "job_$i" ] = array( 'k' => array( 'args' => 7 === $i ? $args : array( signs_evil() ) ) );
		}
		$GLOBALS['cron']      = array( time() => $jobs + array( 'job_8' => array( 'k' => array( 'args' => array() ) ) ) );
		$GLOBALS['wp_filter'] = array( 'job_8' => (object) array( 'callbacks' => array( 10 => array( array( 'function' => 'signs_timer' ) ) ) ) );
	};
	$prepend = static function ( $path ) {
		return static function () use ( $path ) {
			return GuardNgin_Check_Php::judge( array( 'prepend' => $GLOBALS['signs_prepend'] ? $GLOBALS['signs_prepend'] : $path, 'version' => '8.3.1', 'memory_limit' => '256M', 'post_max_size' => '128M', 'upload_max_filesize' => '128M', 'max_execution_time' => '300', 'max_input_time' => '300', 'max_input_vars' => '5000', 'display_errors' => '', 'log_errors' => '1', 'zlib.output_compression' => '', 'modules' => array( 'imagick', 'opcache', 'igbinary', 'sodium' ) ) );
		};
	};
	$cache   = static function () {
		// lane loader: what the files say comes from the files, each time. Only the questions to the website are answered already.
		update_option( GuardNgin_Cache_Rule::STATE, array( 'cache' => array( 'time' => time(), 'runs' => false, 'opened' => array(), 'doubt' => array(), 'but' => array(), 'rest' => array(), 'php' => array() ) ) );
	};
	$form    = static function ( $wrong, $to, $more = '', $from = 'website' ) {
		Loud_Validator::$errors = array_fill_keys( array_filter( array( $wrong, $more ) ), array( array( 'message' => 'Invalid mailbox syntax is used.' ) ) );
		$GLOBALS['signs_form']  = new WPCF7_ContactForm( 9, array( 'text a' ), array( 'mail' => array( 'recipient' => $to, 'sender' => $from ) ) );
		unset( WPCF7_ContactForm::$all[9] );
	};
	$stops   = static function ( $pages, $text = 'Uncaught Error: a' ) {
		$GLOBALS['signs_over'] = array( array( 'day' => 1, 'week' => 1, 'list' => array( array( 'time' => time() - 600, 'text' => $text, 'file' => '/x/a.php', 'way' => 'page', 'kind' => '' ) ) ), $pages, '' );
	};
	$admin   = static function ( $login, $date ) {
		$GLOBALS['signs_hidden'] = array( (object) array( 'ID' => 9, 'user_login' => $login, 'user_registered' => $date ) );
	};
	$lost    = static function ( $p ) {
		$GLOBALS['signs_lost'] = array( 'n' => 2, 'told' => 0, 'out' => 0 ) + $p;
	};
	$holes   = static function ( ...$numbers ) {
		$all = array();
		foreach ( $numbers as $n => $number ) {
			$all[] = array( 'operator' => array( 'min_version' => "0.$n", 'min_operator' => 'ge', 'max_version' => '2.0', 'max_operator' => 'lt', 'unfixed' => '0' ), 'source' => array( array( 'id' => $number ) ) );
		}
		$other             = $GLOBALS['server'];
		$GLOBALS['server'] = static function ( $url, $args ) use ( $all, $other ) {
			return 'https://www.wpvulnerability.net/plugin/pretend/' === $url ? array( 'code' => 200, 'headers' => array(), 'body' => json_encode( array( 'error' => 0, 'data' => array( 'name' => 'x', 'plugin' => 'pretend', 'vulnerability' => $all ) ) ) ) : $other( $url, $args );
		};
	};

	return array(
		'files-uploads-php'      => array(
			'look' => signs_step( 'files', 'uploads' ),
			'was'  => static function () use ( $up ) {
				signs_ten( "$up/a" );
			},
			'then' => signs_files( "$up/a" ),
		),
		'files-cache-php'        => array(
			'look' => signs_step( 'files', 'cache_rule' ),
			'was'  => static function () use ( $cache ) {
				signs_ten( WP_CONTENT_DIR . '/cache' );
				for ( $i = 20; $i < 70; $i++ ) {
					put( WP_CONTENT_DIR . "/cache/f$i.php", "<?php echo $i;" );
				}
				$cache();
			},
			'then' => array(
				'a file that is not even in the list' => static function () {
					put( WP_CONTENT_DIR . '/cache/f69.php', IGNORED_EVIL );
				},
			) + signs_files( WP_CONTENT_DIR . '/cache' ),
		),
		'files-core-changed'     => array(
			'look' => signs_step( 'files', 'core' ),
			'was'  => static function () {
				for ( $i = 10; $i < 20; $i++ ) {
					put( ABSPATH . "wp-admin/f$i.php", "changed $i" );
				}
			},
			'then' => array(
				'other content in a file that the text names' => static function () {
					put( ABSPATH . 'wp-admin/f10.php', IGNORED_EVIL );
				},
				'other content in one of "and 2 more"'        => static function () {
					put( ABSPATH . 'wp-admin/f19.php', IGNORED_EVIL );
				},
			),
		),
		'files-core-extra'       => array(
			'look' => signs_step( 'files', 'core' ),
			'was'  => static function () {
				signs_ten( ABSPATH . WPINC . '/more' );
			},
			'then' => signs_files( ABSPATH . WPINC . '/more' ),
		),
		'files-plugins'          => array(
			'look' => signs_step( 'files', 'plugins' ),
			'was'  => static function () {
				$GLOBALS['plugins'] = array( 'one/one.php' => array( 'Name' => 'One', 'Version' => '1.0' ) );
				$GLOBALS['http']    = array( 'https://downloads.wordpress.org/plugin-checksums/one/1.0.json' => array( 200, '', json_encode( array( 'files' => array( 'one.php' => array( 'md5' => md5( 'one' ) ), 'gone.php' => array( 'md5' => 'x' ) ) ) ) ) );
				put( WP_PLUGIN_DIR . '/one/one.php', 'changed' );
				signs_ten( WP_PLUGIN_DIR . '/one/more' );
			},
			'then' => array(
				'other content in a file that was changed already' => static function () {
					put( WP_PLUGIN_DIR . '/one/one.php', IGNORED_EVIL );
				},
			) + signs_files( WP_PLUGIN_DIR . '/one/more' ),
		),
		'files-plugin-folders'   => array(
			'look' => signs_step( 'files', 'plugin_folders' ),
			'was'  => static function () {
				$GLOBALS['plugins'] = array( 'one/one.php' => array( 'Name' => 'One', 'Version' => '1.0' ) );
				signs_ten( WP_PLUGIN_DIR . '/old (2)' );
				put( WP_PLUGIN_DIR . '/old (2)/sub/deep/b.php', '<?php' );
				mkdir( WP_PLUGIN_DIR . '/none' );
			},
			'then' => array(
				'a new file in a folder in it'       => static function () {
					put( WP_PLUGIN_DIR . '/old (2)/sub/shell.php', IGNORED_EVIL );
				},
				'other content, two folders down'    => static function () {
					put( WP_PLUGIN_DIR . '/old (2)/sub/deep/b.php', IGNORED_EVIL );
				},
				'a hidden file in the folder that was empty' => static function () {
					put( WP_PLUGIN_DIR . '/none/.x', IGNORED_EVIL );
				},
			) + signs_files( WP_PLUGIN_DIR . '/old (2)' ),
		),
		'house-files-false'      => array(
			'look' => static function () {
				$job = new GuardNgin_Job();
				$n   = 0;
				do {
					$out = GuardNgin_Check_Housekeeping::known_files( $job );
				} while ( null === $out && ++$n < 500 );
				return $out;
			},
			'was'  => static function () {
				put( ABSPATH . 'wp-load.php', '<?php' ); // Whose files are these?
				put( ABSPATH . 'wp-admin/error_log', '<?php echo 1;' );
				put( ABSPATH . 'wp-admin/includes/error_log', '<?php echo 2;' );
			},
			'then' => array(
				'other content under the same name' => static function () {
					put( ABSPATH . 'wp-admin/includes/error_log', IGNORED_EVIL );
				},
				'another file in the place of one'  => static function () {
					rename( ABSPATH . 'wp-admin/includes/error_log', ABSPATH . WPINC . '/error_log' );
				},
				'a link to another file'            => static function () {
					unlink( ABSPATH . 'wp-admin/error_log' );
					symlink( ABSPATH . 'wp-admin/f10.php', ABSPATH . 'wp-admin/error_log' );
				},
			),
		),
		'files-open-copies'      => array(
			'look' => signs_step( 'files', 'open_files' ),
			'was'  => static function () {
				put( ABSPATH . 'backup (1).zip', 'one' );
			},
			'then' => array(
				'another copy with the same name' => static function () {
					put( ABSPATH . 'backup (1).zip', 'two' );
				},
			),
		),
		'security-hidden-admin'  => array(
			'look' => static function () {
				return GuardNgin_Check_Security::admins( $GLOBALS['signs_hidden'] );
			},
			'was'  => static function () use ( $admin ) {
				$admin( 'ghost', '2026-01-01 00:00:00' );
			},
			'then' => array(
				'another one'                 => static function () use ( $admin ) {
					$admin( 'spook', '2026-01-01 00:00:00' );
				},
				'a new one with the same name' => static function () use ( $admin ) {
					$admin( 'ghost', '2026-12-31 00:00:00' );
				},
			),
		),
		'security-home-page'     => array(
			'look' => signs_step( 'security', 'home_page' ),
			'was'  => static function () {
				$GLOBALS['http'] = array( 'https://www.example.com/' => array( 500, '' ) );
			},
			'then' => array(
				'another answer' => static function () {
					$GLOBALS['http'] = array( 'https://www.example.com/' => array( 403, '' ) );
				},
			),
		),
		'security-dropins'       => array(
			'look' => signs_step( 'security', 'loaders' ),
			'was'  => static function () {
				put( WP_CONTENT_DIR . '/db.php', '<?php echo 1;' );
			},
			'then' => array(
				'other content' => static function () {
					put( WP_CONTENT_DIR . '/db.php', IGNORED_EVIL );
				},
			),
		),
		'security-mu-plugins'    => array(
			'look' => signs_step( 'security', 'loaders' ),
			'was'  => static function () {
				signs_ten( WPMU_PLUGIN_DIR );
				put( WPMU_PLUGIN_DIR . '/more/deep/a.php', '<?php' );
			},
			'then' => array(
				'a new file in a folder in it'    => static function () {
					put( WPMU_PLUGIN_DIR . '/more/shell.php', IGNORED_EVIL );
				},
				'other content, two folders down' => static function () {
					put( WPMU_PLUGIN_DIR . '/more/deep/a.php', IGNORED_EVIL );
				},
			) + signs_files( WPMU_PLUGIN_DIR ),
		),
		// lane 155
		'files-uploads-opened'   => array(
			'look' => signs_step( 'files', 'uploads' ),
			'was'  => static function () use ( $up ) {
				for ( $i = 1; $i <= 8; $i++ ) {
					put( "$up/o$i/.htaccess", "AddType application/x-httpd-php .jpg\n" );
				}
			},
			'then' => array(
				'something else in one that is not named' => static function () use ( $up ) {
					put( "$up/o8/.htaccess", "AddType application/x-httpd-php .gif\n" );
				},
				'one more in the place of one'            => static function () use ( $up ) {
					rename( "$up/o8/.htaccess", "$up/o7/x" );
					put( "$up/o9/.htaccess", "AddType application/x-httpd-php .jpg\n" );
				},
			),
		),
		'security-php-opened'    => array(
			'look' => signs_step( 'security', 'loaders' ),
			'was'  => static function () {
				for ( $i = 1; $i <= 8; $i++ ) {
					put( WP_PLUGIN_DIR . "/p$i/php.ini", "disable_functions = NONE\n" );
				}
			},
			'then' => array(
				'it opens more'                             => static function () {
					put( WP_PLUGIN_DIR . '/p1/php.ini', "disable_functions = NONE\nexec = ON\n" );
				},
				'something else in one that is not named'   => static function () {
					put( WP_PLUGIN_DIR . '/p8/php.ini', "disable_functions = NONE\nauto_append_file = x\n" );
				},
				'one more in the place of one'              => static function () {
					rename( WP_PLUGIN_DIR . '/p8/php.ini', WP_PLUGIN_DIR . '/p8/.user.ini' );
				},
			),
		),
		'security-aios-firewall' => array(
			'look' => signs_step( 'security', 'firewall' ),
			'was'  => static function () {
				put( ABSPATH . 'aios-bootstrap.php', '<?php echo 1;' );
			},
			'then' => array(
				'other content' => static function () {
					put( ABSPATH . 'aios-bootstrap.php', IGNORED_EVIL );
				},
			),
		),
		'php-prepend'            => array(
			'look' => $prepend( "$up/x/first (1).php" ),
			'was'  => static function () use ( $up ) {
				put( "$up/x/first (1).php", '<?php echo 1;' );
				put( "$up/y/first (1).php", '<?php echo 1;' );
			},
			'then' => array(
				'other content'                   => static function () use ( $up ) {
					put( "$up/x/first (1).php", IGNORED_EVIL );
				},
				'the same name in another folder' => static function () use ( $up ) {
					$GLOBALS['signs_prepend'] = "$up/y/first (1).php";
				},
			),
		),
		'security-odd-options'   => array(
			'look' => signs_step( 'hacked', 'database' ),
			'was'  => static function () {
				signs_rows( 0, 'option_%d', signs_evil() );
			},
			'then' => signs_changed_rows( 0, 'option_%d', signs_evil() ),
		),
		'security-odd-content'   => array(
			'look' => signs_step( 'hacked', 'database' ),
			'was'  => static function () use ( $evil ) {
				signs_rows( 1, 'page', $evil );
			},
			'then' => array(
				'the row of the page builder of the same page' => static function () use ( $evil ) {
					$GLOBALS['wpdb']->table[2][7] = array( 'page 3', $evil );
				},
			) + signs_changed_rows( 1, 'page', $evil ),
		),
		'hacked-spam'            => array(
			'look' => signs_step( 'hacked', 'database' ),
			'was'  => static function () use ( $spam ) {
				signs_rows( 1, 'page', $spam );
			},
			'then' => signs_changed_rows( 1, 'page', $spam ),
		),
		'hacked-scripts'         => array(
			'look' => signs_step( 'hacked', 'database' ),
			'was'  => static function () use ( $frame ) {
				signs_rows( 2, 'page %d', $frame );
			},
			'then' => signs_changed_rows( 2, 'page %d', $frame ),
		),
		'hacked-timers'          => array(
			'look' => signs_step( 'hacked', 'timers' ),
			'was'  => static function () use ( $timer ) {
				$timer( array( signs_evil() ) );
			},
			'then' => array(
				'other code in one that is not named' => static function () use ( $timer ) {
					$timer( array( signs_evil( 'other' ) ) );
				},
				'other content in the file of one'    => static function () use ( $up ) {
					put( "$up/signs-timer.php", IGNORED_EVIL );
				},
			),
		),
		'hacked-google'          => array(
			'look' => signs_step( 'hacked', 'google' ),
			'was'  => static function () use ( $google ) {
				$google( 'casino', array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'e.example.net', 'f.example.net' ) );
			},
			'then' => array(
				'another website in the place of one that is not named' => static function () use ( $google ) {
					$google( 'casino', array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'e.example.net', 'g.example.net' ) );
				},
				'other words'                                           => static function () use ( $google ) {
					$google( 'viagra', array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'e.example.net', 'f.example.net' ) );
				},
			),
		),
		'hacked-sitemap'         => array(
			'look' => signs_step( 'hacked', 'sitemap' ),
			'was'  => static function () use ( $sitemap ) {
				$sitemap( array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'e.example.net' ), array( 'casino-1', 'togel-2', 'viagra-3' ) );
			},
			'then' => array(
				'another website in the place of one that is not named' => static function () use ( $sitemap ) {
					$sitemap( array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'f.example.net' ), array( 'casino-1', 'togel-2', 'viagra-3' ) );
				},
				'another page in the place of one that is not named'    => static function () use ( $sitemap ) {
					$sitemap( array( 'a.example.net', 'b.example.net', 'c.example.net', 'd.example.net', 'e.example.net' ), array( 'casino-1', 'togel-2', 'viagra-4' ) );
				},
			),
		),
		// lane memory. Every day one more error is the same point.
		'php-memory'             => array(
			'look' => static function () {
				return GuardNgin_Check_Php::room( $GLOBALS['signs_memory'], array( 'n' => ++$GLOBALS['signs_full'], 'last' => time() - 60, 'size' => 128 * MB_IN_BYTES ) );
			},
			'was'  => static function () {
				$GLOBALS['signs_memory'] = '128M';
				$GLOBALS['signs_full']   = 0;
			},
			'then' => array(
				'even less memory' => static function () {
					$GLOBALS['signs_memory'] = '64M';
				},
			),
		),
		'maillog-login'          => array(
			'look' => signs_step( 'maillog', 'run' ),
			'was'  => static function () use ( $no ) {
				signs_mails( 'sent', $no, $no );
			},
			'then' => array(
				'it worked, and is refused again' => static function () use ( $no ) {
					signs_mails( 'sent', $no, $no, 'sent', $no );
				},
			),
		),
		'maillog-enquiries'      => array(
			'look' => signs_step( 'maillog', 'run' ),
			'was'  => static function () use ( $no ) {
				signs_mails( 'sent', $no, 'sent' );
			},
			'then' => array(
				'the same number at another time' => static function () use ( $no ) {
					signs_mails( 'sent', 'sent', 'sent', $no, 'sent' );
				},
			),
		),
		'vault-unsent'           => array(
			'look' => signs_step( 'vault', 'unsent' ),
			'was'  => static function () {
				update_option( GuardNgin_Vault::UNSENT, '2|1000|2000' );
			},
			'then' => array(
				'two others' => static function () {
					update_option( GuardNgin_Vault::UNSENT, '2|2000|3000' );
				},
			),
		),
		'vault-past'             => array(
			'look' => static function () {
				$do = new ReflectionMethod( 'GuardNgin_Check_Vault', 'lost' );
				PHP_VERSION_ID < 80100 && $do->setAccessible( true );
				return array( $do->invoke( null, $GLOBALS['signs_lost'] ) );
			},
			'was'  => static function () use ( $lost ) {
				$lost( array( 'first' => 1000, 'last' => 2000 ) );
			},
			'then' => array(
				'two others' => static function () use ( $lost ) {
					$lost( array( 'first' => 1000, 'last' => 3000 ) );
				},
			),
		),
		'forms-config-*'         => array(
			'look' => static function () {
				class_exists( 'WPCF7_ConfigValidator', false ) || class_alias( 'Loud_Validator', 'WPCF7_ConfigValidator' );
				$do = new ReflectionMethod( 'GuardNgin_Check_Forms', 'on_page' );
				PHP_VERSION_ID < 80100 && $do->setAccessible( true );
				return $do->invoke( null, $GLOBALS['signs_form'], 7 );
			},
			'was'  => static function () use ( $form ) {
				$form( 'mail.recipient', 'client' );
			},
			'then' => array(
				'another wrong receiver'       => static function () use ( $form ) {
					$form( 'mail.recipient', 'boss' );
				},
				'the sender is wrong too'      => static function () use ( $form ) {
					$form( 'mail.recipient', 'client', 'mail.sender' );
				},
				'the sender is another one'    => static function () use ( $form ) {
					$form( 'mail.recipient', 'client', '', 'other' );
				},
			),
		),
		'errors-php-now'         => array(
			'look' => static function () {
				return GuardNgin_Over::items( ...$GLOBALS['signs_over'] );
			},
			'was'  => static function () use ( $stops ) {
				$stops( array( '*home page' => 'opens', '*post' => 'error' ) );
			},
			'then' => array(
				'another page'       => static function () use ( $stops ) {
					$stops( array( '*home page' => 'error', '*post' => 'opens' ) );
				},
				'one more behind it' => static function () use ( $stops ) {
					$stops( array( '*home page' => 'opens', '*post' => 'error', 'REST API' => 'error' ) );
				},
				'another error'      => static function () use ( $stops ) {
					$stops( array( '*home page' => 'opens', '*post' => 'error' ), 'Uncaught Error: b' );
				},
			),
		),
		// lane redirect
		'redirect-other'         => array(
			'look' => signs_step( 'content', 'redirects' ),
			'was'  => static function () {
				require_once __DIR__ . '/redirect-db.php';
				defined( 'DB_NAME' ) || define( 'DB_NAME', 'test' );
				$GLOBALS['wpdb'] = new Redirect_Db();
				GuardNgin_Redirect_List::ready();
				for ( $i = 1; $i <= 7; $i++ ) {
					$GLOBALS['wpdb']->query( "INSERT INTO wp_guardngin_redirects (k, t, old, new, created) VALUES ('k$i', '', '/a$i/', 'https://a.example.net/$i', '2026-01-01 00:00:00')" );
				}
			},
			'then' => array(
				'another website in the place of one that is not named' => static function () {
					$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET new = 'https://b.example.net/7' WHERE id = 7" );
				},
				'another page of the same website'                      => static function () {
					$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET new = 'https://a.example.net/x' WHERE id = 1" );
				},
				'another old address'                                   => static function () {
					$GLOBALS['wpdb']->query( "UPDATE wp_guardngin_redirects SET old = '/b7/' WHERE id = 7" );
				},
			),
		),
		'updates-hole-*'         => array(
			'look' => static function () {
				GuardNgin_Job::clock( null ); // These steps ask only when there is time for an answer.
				delete_option( GuardNgin_Holes::OPTION );
				return array_values( holes_round() );
			},
			'was'  => static function () use ( $holes ) {
				holes_site( array( 'pretend/pretend.php' => array( 'Pretend', '1.0', 'org', '3.0' ) ) );
				$holes( 'CVE-2026-1001' );
			},
			'then' => array(
				'one more that the same version solves'    => static function () use ( $holes ) {
					$holes( 'CVE-2026-1001', 'CVE-2026-1002' );
				},
				'another one that the same version solves' => static function () use ( $holes ) {
					$holes( 'CVE-2026-1002' );
				},
			),
		),
	);
}

/** A website without any of this, and a person who may change it. */
function signs_site() {
	GuardNgin_Runner::load( 'maillog' );
	foreach ( array_merge( glob( ABSPATH . '*.{php,zip}', GLOB_BRACE ), glob( ABSPATH . 'wp-admin/f*.php' ), glob( ABSPATH . '{wp-admin,wp-admin/includes,' . WPINC . '}/error_log', GLOB_BRACE ) ) as $file ) {
		unlink( $file );
	}
	wipe( ABSPATH . WPINC . '/more' );
	put( ABSPATH . 'wp-admin/includes/update.php', '<?php' );
	foreach ( signs_official() as $name => $text ) {
		put( ABSPATH . $name, $text );
	}
	$GLOBALS['sums']          = array_map( 'md5', signs_official() ); // The tests of the PHP logs have a list of their own.
	$sums                     = new ReflectionProperty( 'GuardNgin_Check_Files', 'sums' );
	PHP_VERSION_ID < 80100 && $sums->setAccessible( true );
	$sums->setValue( null, null );
	$GLOBALS['http']          = array();
	$GLOBALS['server']        = null;
	$GLOBALS['wp_filter']     = array();
	$GLOBALS['cron']          = array();
	$GLOBALS['signs_prepend'] = '';
	Loud_Validator::$errors   = array();
	$GLOBALS['signs_at']      = time() - 2 * DAY_IN_SECONDS;
	watched_site();
	$GLOBALS['stub_user'] = array( 'id' => 1, 'caps' => array( 'manage_options', 'manage_network_options' ) );
}

/** The point of this check now. */
function signs_look( $id, $one ) {
	clearstatcache();
	foreach ( $one['look']() as $i ) {
		if ( fnmatch( $id, $i['id'] ) && 'ok' !== $i['status'] ) {
			return $i;
		}
	}
	throw new LogicException( "$id is not there" );
}

group( 'signs: every point that cannot wait', static function () {
	$need = array_merge( GuardNgin_Events::URGENT, GuardNgin_Watch::URGENT );
	foreach ( json_decode( file_get_contents( GUARDNGIN_DIR . 'includes/words.json' ), true )['rows'] as $w ) {
		foreach ( empty( $w['sign'] ) && empty( $w['now'] ) ? array() : $w['ids'] as $id ) {
			$need[] = strtok( $id, ' ' );
		}
	}
	$need = array_unique( $need );
	// Lines of History: nobody can ignore them.
	$news = preg_grep( '~^(watch-.*|known-admin)$~', $need );
	$code = '';
	foreach ( glob( GUARDNGIN_DIR . 'includes/checks/*.php' ) as $file ) {
		$code .= file_get_contents( $file );
	}
	same( 'signs: what is only in History is no point of a check', array(), array_values( array_filter( $news, static function ( $id ) use ( $code ) {
		return false !== strpos( $code, "item( '$id'" );
	} ) ) );
	// Their title says everything, and another title is always shown again.
	$plain = array( 'security-ssl', 'forms-test-*', 'pictures-space', 'errors-timer-late' );
	same( 'signs: each one has a row in signs() of this test, and its check gives GuardNgin_Ignored::exact()', array(), array_values( array_diff( $need, $news, GuardNgin_Settings::FIRM, $plain, array_keys( signs() ) ) ) );
	same( 'signs: no row for something else', array(), array_values( array_diff( array_keys( signs() ), $need ) ) );
	foreach ( GuardNgin_Settings::FIRM as $id ) {
		ignored_site();
		ignored_keep( 'content', array( GuardNgin_Tools::item( $id, 'ask', 'x' ) ) );
		same( "signs: nobody can ignore $id", false, ignored_click( $id, 'content' )['ok'] );
	}
} );

foreach ( signs() as $signs_id => $signs_one ) {
	group( "signs: $signs_id", static function () use ( $signs_id, $signs_one ) {
		foreach ( $signs_one['then'] as $what => $then ) {
			signs_site();
			$signs_one['was']();
			$i = signs_look( $signs_id, $signs_one );
			same( "$signs_id: a person sees it, it cannot wait, and it has a sum", array( true, true ), array( '' !== GuardNgin_Ignored::kind( $i ), isset( $i['sum'] ) ) );
			ignored_keep( 'content', array( $i ) );
			ignored_click( $i['id'], 'content' );
			// Nothing has changed, and this time the check comes only a little further with each request.
			GuardNgin_Job::clock( 0.0 );
			$same = signs_look( $signs_id, $signs_one );
			GuardNgin_Job::clock( null );
			ignored_keep( 'content', array( $same ) );
			same( "$signs_id: quiet as long as it is the same", array( $i['id'] ), GuardNgin_Settings::get( 'ignored' ) );
			$then();
			$now = signs_look( $signs_id, $signs_one );
			ignored_keep( 'content', array( $now ) );
			same( "$signs_id: here again after: $what", array( array(), true ), array( GuardNgin_Settings::get( 'ignored' ), isset( GuardNgin_Runner::problems( GuardNgin_Runner::results() )[ $now['id'] ] ) ) );
		}
		signs_site();
	} );
}
$GLOBALS['wpdb'] = $GLOBALS['old_db'];

group( 'signs: what is in a file', static function () {
	$I    = 'GuardNgin_Ignored';
	$dir  = WP_CONTENT_DIR . '/what';
	$is   = static function ( $file ) use ( $I ) {
		clearstatcache();
		return $I::content( $file );
	};
	wipe( $dir );
	$file = put( "$dir/a.php", 'one' );
	touch( $file, 1000 );
	$was  = $is( $file );
	file_put_contents( $file, 'two' );
	touch( $file, 1000 );
	same( 'file: the same size and the time set back', false, $was === $is( $file ) );

	// Larger than what is read completely. Holes in the file cost no space.
	$large = "$dir/large.php";
	$write = static function ( $at, $text ) use ( $large ) {
		$f = fopen( $large, 'c+b' );
		fseek( $f, $at );
		fwrite( $f, $text );
		fclose( $f );
		touch( $large, 1000 );
	};
	$size  = $I::BYTES + 1000000;
	$write( $size - 1, 'x' );
	$was = $is( $large );
	same( 'large: the same', $was, $is( $large ) );
	foreach ( array( 'beginning' => 5, 'middle' => intdiv( $size, 2 ) + 5, 'end' => $size - 5 ) as $where => $at ) {
		$write( $at, 'evil' );
		$now = $is( $large );
		same( "large: another $where, the size and the time are as before", false, $was === $now );
		$was = $now;
	}
	// Between the pieces: only the time that nobody can set back says it. It counts in seconds.
	while ( time() <= filectime( $large ) ) {
		usleep( 50000 );
	}
	$write( 1000000, 'evil' );
	same( 'large: somewhere else', false, $was === $is( $large ) );

	chmod( $file, 0 );
	if ( ! is_readable( $file ) ) {
		$was = $is( $file );
		same( 'closed: it still says something', 1, preg_match( '~^ 3 1000 \d+ ~', $was ) );
		unlink( $file );
		put( $file, 'other' );
		chmod( $file, 0 );
		same( 'closed: another one', false, $was === $is( $file ) );
	}
	unlink( $file );

	// In a very large folder the last files are not read. Their times still say it.
	put( $file, 'one' );
	$was = $I::content( $file, false );
	same( 'not read: size and times', 1, preg_match( '~^ 3 \\d+ \\d+$~', $was ) );
	while ( time() <= filectime( $file ) ) {
		usleep( 50000 );
	}
	$time = filemtime( $file );
	put( $file, 'two' );
	touch( $file, $time );
	clearstatcache();
	same( 'not read: another content of the same size, and the time set back', false, $was === $I::content( $file, false ) );

	put( "$dir/x/b.php", 'one' );
	put( "$dir/y/b.php", 'one' );
	symlink( "$dir/x/b.php", "$dir/link.php" );
	symlink( "$dir/x", "$dir/z" );
	$was = array( $is( "$dir/link.php" ), $is( "$dir/z" ) );
	put( "$dir/x/b.php", 'two' );
	same( 'link: the file behind it', false, $was[0] === $is( "$dir/link.php" ) );
	unlink( "$dir/z" );
	symlink( "$dir/y", "$dir/z" );
	same( 'link: another folder', false, $was[1] === $is( "$dir/z" ) );
	same( 'nothing there', '   ', $is( "$dir/none" ) );
	wipe( $dir );
} );

group( 'signs: the sum', static function () {
	$I = 'GuardNgin_Ignored';
	same( 'sum: nothing found', array(), $I::exact( array(), array( ABSPATH ) ) );
	same( 'sum: the order does not count', $I::exact( array( 'a', 'b' ) ), $I::exact( array( 'b', 'a' ) ) );
	same( 'sum: two are never one', false, $I::exact( array( "a\nb" ) ) === $I::exact( array( 'a', 'b' ) ) );
	same( 'sum: broken letters count too', false, $I::exact( array( array( "\xff" ) ) ) === $I::exact( array( array( "\xfe" ) ) ) );
	same( 'sum: a name counts', false, $I::exact( array( 'x' => 'a' ) ) === $I::exact( array( 'y' => 'a' ) ) );
	// A large folder: every request reads a part, and the place is kept.
	$dir = WP_CONTENT_DIR . '/what';
	for ( $i = 0; $i < 300; $i++ ) {
		put( "$dir/" . $i % 7 . "/$i.php", "<?php echo $i;" );
	}
	$whole = $I::exact( array( 'x' ), array( $dir, "$dir/3/3.php" ) );
	$job   = new GuardNgin_Job();
	$n     = 0;
	GuardNgin_Job::clock( 0.0 );
	do {
		// As it is kept between two requests.
		$job->data = unserialize( serialize( $job->data ) );
		$sum       = $I::exact( array( 'x' ), array( $dir, "$dir/3/3.php" ), $job );
	} while ( null === $sum && ++$n < 1000 );
	GuardNgin_Job::clock( null );
	same( 'sum: in pieces it is the same', array( $whole, true ), array( $sum, $n > 300 ) );
	wipe( $dir );
} );

group( 'signs: more files than a check names', static function () {
	signs_site();
	$do = new ReflectionMethod( 'GuardNgin_Cache_Rule', 'read_folder' );
	PHP_VERSION_ID < 80100 && $do->setAccessible( true );
	for ( $i = 100; $i < 160; $i++ ) {
		put( WP_CONTENT_DIR . "/cache/f$i.php", "<?php echo $i;" );
	}
	$look = static function () use ( $do ) {
		$job       = new GuardNgin_Job();
		$job->data = array( 'at' => '', 'php' => array(), 'rest' => array(), 'but' => array() );
		$do->invoke( null, 'cache', $job );
		return $job->data;
	};
	$was = $look();
	put( WP_CONTENT_DIR . '/cache/f159.php', IGNORED_EVIL );
	$now = $look();
	same( 'more: 60 in a cache folder, the last one has changed', array( 50, $was['php'], 1, false ), array( count( $was['php'] ), $now['php'], count( $now['rest'] ), $was['rest'] === $now['rest'] ) );

	for ( $i = 1000; $i < 3010; $i++ ) {
		put( ABSPATH . WPINC . "/more/f$i.php", 'x' );
	}
	$core = signs()['files-core-extra'];
	$was  = signs_look( 'files-core-extra', $core );
	put( ABSPATH . WPINC . '/more/f3009.php', IGNORED_EVIL );
	$now = signs_look( 'files-core-extra', $core );
	same( 'more: 2010 beside WordPress, the last one has changed', array( $was['title'], false ), array( $now['title'], $was['sum'] === $now['sum'] ) );
	signs_site();

	// Files that are only counted, because nothing in them can run. There is one already.
	put( ABSPATH . WPINC . '/more/first.txt', 'x' );
	$n = GuardNgin_Ignored::count( signs_look( 'files-core-extra', $core )['title'] );
	for ( $i = 100; $i < 120; $i++ ) {
		put( ABSPATH . WPINC . "/more/f$i.txt", 'x' );
	}
	$was = signs_look( 'files-core-extra', $core );
	put( ABSPATH . WPINC . '/more/f119.txt', 'y' );
	$now = signs_look( 'files-core-extra', $core );
	same( 'more: 20 that are only counted, the last one has no name in the text and has changed', array( 'Files that do not belong to WordPress: ' . ( $n + 20 ), false, $was['title'], false ), array( $was['title'], strpos( $was['detail'], 'f119' ), $now['title'], $was['sum'] === $now['sum'] ) );
	signs_site();
	wipe( WP_CONTENT_DIR );
	$GLOBALS['wpdb'] = $GLOBALS['old_db'];
} );
