<?php
/**
 * Is there space in the full mailbox again? GuardNgin asks the mail server, once a day, and sends no email. lane mailbox-again.
 *
 * Every email begins with two questions: "from whom" and "to whom". A full mailbox is often refused at the second one, before there is any
 * text. GuardNgin asks exactly these two, over the way that the emails of this website take (WordPress or its mail plugin says server and
 * login), and hangs up. So nobody gets anything, and no other service is asked.
 *
 * "Yes" alone is no proof. Many services say yes to every address and find out later that the mailbox is full. It counts only when the same
 * server has said "full" at this place before: to GuardNgin itself, or to the email that failed. For a record of a mail plugin, which does
 * not name the server, it has to be the server where the mailbox is.
 *
 * @package GuardNgin
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-guardngin-site.php';

/**
 * Class GuardNgin_Mail_Ask
 */
class GuardNgin_Mail_Ask {

	/** So often at most. Each time is a login at the mail server. */
	const EVERY = 20 * HOUR_IN_SECONDS;

	/** Seconds: to open the line, for everything with the mail server, and for the questions about its domain after that. */
	const OPEN = 4;
	const ALL  = 12;
	const DNS  = 3;

	/** More mailboxes than this are not asked. */
	const MOST = 5;

	/** The email log names so many receivers, and not more. */
	const NAMES = 3;

	/** What was asked last. time = of the last try. said = full, room or empty. at = time of this answer. server, sum = who was asked, and for whom. */
	const NOTHING = array( 'time' => 0, 'said' => '', 'at' => 0, 'server' => '', 'sum' => '' );

	/** For the tests: gives the object that sends. @var callable|null */
	public static $mailer = null;

	/**
	 * Ask, when it is time for it.
	 *
	 * @param array $full See GuardNgin_Mail_Why::full().
	 * @return bool Is it proven that there is space again? Then it is noted, as with the button of a person.
	 */
	public static function space( $full ) {
		$old = self::last();
		if ( GuardNgin_Site::readonly() || ( $old['time'] > time() - self::EVERY && $old['time'] <= time() ) || 'other' === $full['at'] || GuardNgin_Job::left() < self::ALL + self::DNS || ! GuardNgin_Job::more( 5 ) ) {
			return false;
		}
		$to = self::receivers( $full['to'] );
		if ( ! $to ) {
			return false;
		}
		// First the time: when PHP stops while it waits for the server, it does not do that again in an hour.
		GuardNgin_Vault::keep( array( 'asked' => array( 'time' => time() ) + $old ) );
		$end = GuardNgin_Rules::now() + self::ALL;
		try {
			$m = self::mailer( $end );
			if ( ! $m ) {
				return false;
			}
			$from   = '' !== trim( (string) $m->Sender ) ? $m->Sender : $m->From;
			$server = self::server( $m );
			$said   = self::ask( $m, $from, $to );
		} catch ( Throwable $e ) {
			return false; // No answer is no answer. The text of the error can hold addresses.
		}
		if ( '' === $said ) {
			return false;
		}
		$sum = substr( wp_hash( 'guardngin-mailbox ' . implode( ' ', $to ) ), 0, 12 );
		if ( 'room' === $said && ( ( 'full' === $old['said'] && $server === $old['server'] && $sum === $old['sum'] ) || ( '' !== $server && $server === $full['at'] ) || ( 'record' === $full['at'] && self::has_it( (string) $m->Host, $to ) ) ) ) {
			GuardNgin_Vault::keep( array( 'space' => time(), 'asked' => self::NOTHING ) );
			GuardNgin_Events::add( 'solved', 'vault-mailbox', 'info', 'There is space in the mailbox again', array( 'what' => 'GuardNgin asked the mail server, without sending an email. It takes emails for this mailbox again.', 'by' => GuardNgin_Solved::OTHER ) );
			return true;
		}
		GuardNgin_Vault::keep( array( 'asked' => array( 'time' => time(), 'said' => $said, 'at' => time(), 'server' => $server, 'sum' => $sum ) ) );
		return false;
	}

	/**
	 * Did the mail server refuse the receiver, before there was any text? These are the words of PHPMailer for it.
	 *
	 * @param string $error Error text.
	 * @return bool
	 */
	public static function at_receiver( $error ) {
		return false !== stripos( (string) $error, 'following recipients failed' );
	}

	/**
	 * For the email log: which server refused a receiver, before there was any text?
	 *
	 * @param mixed  $mailer PHPMailer.
	 * @param string $error  Error text. It names each refused address, and then ": ".
	 * @param array  $to     Receivers of the email, without the copies (Cc, Bcc).
	 * @return string See server(). "other" = it refused somebody that the log does not name, so there is nobody to ask for. Empty = not known.
	 */
	public static function at( $mailer, $error, $to ) {
		$server = self::server( $mailer );
		if ( '' === $server || ! self::at_receiver( $error ) ) {
			return '';
		}
		$is = '[^\s<>@,"]+@[a-z0-9.-]+';
		preg_match_all( "~$is~", strtolower( implode( ' ', array_filter( $to, 'is_string' ) ) ), $known );
		preg_match_all( "~$is(?=: )~", strtolower( $error ), $refused );
		foreach ( $refused[0] as $one ) {
			// Two of them stand there without a space: the end of the first answer is in front of the second address.
			$fits = array_filter(
				$known[0],
				static function ( $a ) use ( $one ) {
					return substr( $one, -strlen( $a ) ) === $a;
				}
			);
			if ( ! $fits ) {
				return 'other';
			}
		}
		return $refused[0] ? $server : 'other';
	}

	/**
	 * Short sum of the mail server that this website uses. It counts only for this web server: "localhost" is another
	 * one after a move.
	 *
	 * @param mixed $mailer PHPMailer.
	 * @return string Empty = the email does not go over a mail server.
	 */
	public static function server( $mailer ) {
		return is_object( $mailer ) && isset( $mailer->Mailer, $mailer->Host ) && 'smtp' === $mailer->Mailer && '' !== trim( (string) $mailer->Host ) ? substr( md5( strtolower( trim( (string) $mailer->Host ) ) . '|' . GuardNgin_Sender::host() ), 0, 12 ) : '';
	}

	/**
	 * What was asked last?
	 *
	 * @return array See NOTHING.
	 */
	public static function last() {
		$a = GuardNgin_Vault::state(); // In the request that updates GuardNgin this class can be the old one, and does not know the key.
		return ( isset( $a['asked'] ) && is_array( $a['asked'] ) ? $a['asked'] : array() ) + self::NOTHING;
	}

	/**
	 * For the point: what the mail server said after the last email that it refused.
	 *
	 * @param int $time Time of that email.
	 * @return string full, room, or empty.
	 */
	public static function said( $time ) {
		$a = self::last();
		return $a['at'] >= $time ? $a['said'] : '';
	}

	/**
	 * The mailboxes to ask for. Read from the forms each time, and never kept.
	 *
	 * @param string $names As in the email log: first letter and domain. Empty = not known, then it has to be right for all of them.
	 * @return string[] Empty = ask nobody: not every receiver is known, and the full mailbox can be the one that is missing.
	 */
	private static function receivers( $names ) {
		$all = GuardNgin_Vault_Past::addresses();
		if ( '' !== $names ) {
			$names = explode( ', ', strtolower( $names ) );
			if ( count( $names ) >= self::NAMES ) {
				return array(); // The log stops there, so there can be more of them.
			}
		}
		$all = array_values( array_unique( array_map( 'strtolower', array_filter( $all, 'is_email' ) ) ) );
		if ( is_array( $names ) ) {
			$masks = array_map( array( 'GuardNgin_Maillog', 'mask' ), $all );
			foreach ( array_count_values( $names ) as $name => $n ) {
				if ( count( array_keys( $masks, $name, true ) ) < $n ) {
					return array();
				}
			}
			$all = array_keys( array_intersect( array_combine( $all, $masks ), $names ) );
		}
		sort( $all );
		return count( $all ) <= self::MOST ? $all : array();
	}

	/**
	 * The object that sends, as WordPress and the mail plugin set it up for every email. It gets no receiver and no text.
	 *
	 * @param float $end When everything has to be over.
	 * @return object|null Null = the emails do not go over a mail server that can be asked.
	 */
	private static function mailer( $end ) {
		if ( self::$mailer ) {
			$m = call_user_func( self::$mailer );
		} else {
			foreach ( array( 'PHPMailer', 'SMTP', 'Exception' ) as $name ) {
				$file = ABSPATH . WPINC . '/PHPMailer/' . $name . '.php';
				if ( ! class_exists( 'PHPMailer\PHPMailer\\' . $name, false ) ) {
					if ( ! GuardNgin_Sight::is_file( $file ) ) {
						return null;
					}
					require_once $file;
				}
			}
			$m = new PHPMailer\PHPMailer\PHPMailer( true );
		}
		$m->isMail();
		$m->setFrom( GuardNgin_Sender_Look::from(), '', false );
		do_action_ref_array( 'phpmailer_init', array( &$m ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- of WordPress.
		GuardNgin_Sender::clear();
		if ( ! is_object( $m ) || ! isset( $m->Mailer, $m->Host ) || 'smtp' !== $m->Mailer || ! is_callable( array( $m, 'smtpConnect' ) ) || ! is_callable( array( $m, 'setSMTPInstance' ) ) ) {
			return null;
		}
		$m->SMTPDebug = 0;
		$m->setSMTPInstance( self::line( $end ) );
		return $m;
	}

	/**
	 * The line to the mail server, as PHPMailer has it, but with one clock for all steps. PHPMailer waits up to 5 minutes for each answer.
	 *
	 * @param float $end When everything has to be over.
	 * @return object
	 */
	private static function line( $end ) {
		// phpcs:disable WordPress.NamingConventions -- the names of PHPMailer.
		$line = new class() extends PHPMailer\PHPMailer\SMTP {

			/** When everything has to be over. @var float */
			public $end = 0;

			/** Seconds to open the line. PHP takes the same number for STARTTLS later. @var int */
			private $open = 0;

			/**
			 * How long may this step wait? Half of what is left, because it can wait two times: for the first letter, and for the end of the line.
			 *
			 * @return int
			 * @throws RuntimeException When the time is over. PHPMailer does not catch this one, so it does not go on with another server.
			 */
			private function most() {
				$left = $this->end - GuardNgin_Rules::now();
				if ( $left <= 0 ) {
					throw new RuntimeException( 'The mail server is too slow.' );
				}
				return (int) ceil( $left / 2 );
			}

			/**
			 * Open the line.
			 *
			 * @param string $host    Server.
			 * @param int    $port    Port.
			 * @param int    $timeout Not used.
			 * @param array  $options Options.
			 * @return bool
			 */
			public function connect( $host, $port = null, $timeout = 30, $options = array() ) {
				$this->open = min( GuardNgin_Mail_Ask::OPEN, $this->most() );
				return parent::connect( $host, $port, $this->open, $options );
			}

			/**
			 * From now on with TLS. The time for that is kept free while it waits for the answer before it.
			 *
			 * @return bool
			 */
			public function startTLS() {
				$this->end -= $this->open;
				try {
					return parent::startTLS();
				} finally {
					$this->end += $this->open;
				}
			}

			/**
			 * Wait for an answer.
			 *
			 * @return string
			 */
			protected function get_lines() {
				$this->Timeout   = $this->most();
				$this->Timelimit = $this->Timeout;
				return parent::get_lines();
			}

			/**
			 * Say goodbye, and do not wait for the answer.
			 *
			 * @param bool $close_on_error Not used.
			 * @return bool
			 */
			public function quit( $close_on_error = true ) {
				$this->connected() && $this->client_send( "QUIT\r\n", 'QUIT' );
				$this->close();
				return true;
			}
		};
		// phpcs:enable
		$line->end = $end;
		return $line;
	}

	/**
	 * The two questions. Never the third one ("here is the text"), so there is no email.
	 *
	 * @param object   $m    See mailer().
	 * @param string   $from Sender.
	 * @param string[] $to   Mailboxes.
	 * @return string full = one of them is full. room = it takes emails for all. Empty = nobody knows.
	 */
	private static function ask( $m, $from, $to ) {
		$smtp = $m->getSMTPInstance();
		$said = '';
		try {
			if ( $m->smtpConnect() && $smtp->mail( $from ) ) {
				foreach ( $to as $one ) {
					$said = '';
					if ( $smtp->recipient( $one ) ) {
						$said = 'room';
						continue;
					}
					$e    = (array) $smtp->getError() + array( 'smtp_code' => '', 'smtp_code_ex' => '', 'detail' => '' );
					$said = 'mailbox full' === GuardNgin_Maillog::why( trim( $e['smtp_code'] . ' ' . $e['smtp_code_ex'] . ' ' . $e['detail'] ) ) ? 'full' : '';
					break;
				}
			}
		} finally {
			$smtp->quit();
		}
		return $said;
	}

	/**
	 * Is this the server where the mailboxes are? The records of their domain (MX) say it.
	 *
	 * @param string   $host Mail server of this website, as in the settings.
	 * @param string[] $to   Mailboxes.
	 * @return bool False also when nobody knows.
	 */
	private static function has_it( $host, $to ) {
		$host = strtolower( preg_replace( '~^(?:ssl|tls)://|:\d+$~i', '', trim( $host ) ) );
		if ( '' === $host || false !== strpos( $host, ';' ) ) {
			return false;
		}
		$end = GuardNgin_Rules::now() + self::DNS;
		$ask = static function ( $name, $type ) use ( $end ) {
			if ( false !== filter_var( $name, FILTER_VALIDATE_IP ) ) {
				return array( $name );
			}
			if ( GuardNgin_Rules::now() >= $end ) {
				return array(); // Nobody can stop a question that runs, but there is no other one after it.
			}
			$r = GuardNgin_Sight::aside(
				static function () use ( $name, $type ) {
					return GuardNgin_Sight::dns( $name, $type, 'MX' === $type ? 'target' : 'ip' );
				}
			);
			return $r ? $r : array();
		};
		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			$here = $ask( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'A' );
		} else {
			$here = $ask( $host, 'A' );
		}
		foreach ( array_unique( array_map( static function ( $one ) {
			return substr( strrchr( $one, '@' ), 1 );
		}, $to ) ) as $domain ) {
			$there = array();
			foreach ( array_slice( $ask( $domain, 'MX' ), 0, 3 ) as $name ) {
				$there = array_merge( $there, $ask( $name, 'A' ) );
			}
			if ( ! array_intersect( $here, $there ) ) {
				return false;
			}
		}
		return true;
	}
}
