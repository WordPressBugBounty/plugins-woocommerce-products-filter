<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * The one administrator agent connection: secret, owner, lifetime.
 *
 * - The secret is 43 characters from a cryptographically secure source.
 *   Only its keyed hash is stored; the secret itself is shown once.
 * - One connection at a time: a new one closes the previous one.
 * - It dies after an idle period (60 minutes) and in any case 24 hours after
 *   it was created. A closed or expired connection never comes back: the hash
 *   is wiped, a new link is needed.
 * - It belongs to the user who created it and works only while that user
 *   exists and still may create connections.
 *
 * Also here: the guard against guessing the secret (10 wrong secrets from an
 * address block that address for 15 minutes) and the ceiling of calls per
 * minute for a valid connection.
 */
final class HUSKY_AGENT_CONNECTION {

	const OPTION = 'husky_agent_connection';

	const BF_ATTEMPTS = 10;
	const BF_WINDOW   = 900; // seconds: both the counting window and the block

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// lifetime

	public static function idle_ttl() {
		return max( 60, intval( apply_filters( 'woof_agent_idle_ttl', HOUR_IN_SECONDS ) ) );
	}

	public static function max_ttl() {
		return max( 60, intval( apply_filters( 'woof_agent_max_ttl', DAY_IN_SECONDS ) ) );
	}

	public static function calls_per_minute() {
		return max( 1, intval( apply_filters( 'woof_agent_calls_per_minute', 120 ) ) );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// storage

	private static function read() {
		$c = get_option( self::OPTION, null );
		return is_array( $c ) && ! empty( $c['id'] ) ? $c : null;
	}

	private static function write( $c ) {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $c, '', false ); // not autoloaded
		} else {
			update_option( self::OPTION, $c, false );
		}
	}

	private static function hash( $secret ) {
		return hash_hmac( 'sha256', (string) $secret, wp_salt( 'auth' ) );
	}

	/**
	 * When the connection stops working, as a unix time.
	 */
	public static function expires_at( $c ) {
		$last = ! empty( $c['last_used'] ) ? intval( $c['last_used'] ) : intval( $c['created'] );
		return min( $last + self::idle_ttl(), intval( $c['created'] ) + self::max_ttl() );
	}

	/**
	 * The stored connection with its current state. An active record that
	 * ran out of time or lost its user is closed here, for good.
	 *
	 * @return array|null id, user_id, created, last_used, status (active|closed), closed_reason, ...
	 */
	public static function get() {

		$c = self::read();

		if ( null === $c ) {
			return null;
		}

		if ( 'active' === $c['status'] ) {
			$reason = '';
			if ( time() >= self::expires_at( $c ) ) {
				$reason = 'expired';
			} elseif ( ! self::user_allowed( intval( $c['user_id'] ) ) ) {
				$reason = 'user';
			}
			if ( '' !== $reason ) {
				$c = self::close_record( $c, $reason );
			}
		}

		return $c;
	}

	public static function is_active() {
		$c = self::get();
		return null !== $c && 'active' === $c['status'];
	}

	/**
	 * The creator must exist and still be allowed to create connections.
	 */
	public static function user_allowed( $user_id ) {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		return $user && user_can( $user, HUSKY_AGENT::CAP_CREATE ) && user_can( $user, HUSKY_AGENT::CAP_TOOLS );
	}

	private static function close_record( $c, $reason ) {
		$c['status']        = 'closed';
		$c['closed_reason'] = $reason;
		$c['closed_at']     = time();
		$c['hash']          = ''; // never comes back
		$c['flags']         = array(); // session permissions die with the connection
		self::write( $c );
		return $c;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// life cycle

	/**
	 * A new connection for this user; the previous one is closed.
	 *
	 * @return array|WP_Error array( 'secret' => shown once, 'connection' => record )
	 */
	public static function create( $user_id ) {

		$user_id = intval( $user_id );

		if ( ! self::user_allowed( $user_id ) ) {
			return new WP_Error( 'woof_agent_forbidden', __( 'Only an administrator can create an agent connection.', 'woocommerce-products-filter' ) );
		}

		if ( ! HUSKY_AGENT::is_secure_site() ) {
			return new WP_Error( 'woof_agent_https', __( 'An agent connection needs HTTPS: the secret must not travel over a plain connection.', 'woocommerce-products-filter' ) );
		}

		$old = self::read();
		if ( null !== $old && 'active' === $old['status'] ) {
			self::close_record( $old, 'replaced' );
		}

		// 32 random bytes as URL-safe base64: 43 characters
		$secret = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		$c = array(
			'id'            => bin2hex( random_bytes( 6 ) ),
			'hash'          => self::hash( $secret ),
			'user_id'       => $user_id,
			'created'       => time(),
			'last_used'     => 0,
			'status'        => 'active',
			'closed_reason' => '',
			'closed_at'     => 0,
			'flags'         => array(), // per-session permissions, e.g. code snippets
		);

		self::write( $c );

		return array(
			'secret'     => $secret,
			'connection' => $c,
		);
	}

	/**
	 * Closes the active connection.
	 *
	 * @param string $reason admin | agent | replaced | disabled
	 */
	public static function close( $reason = 'admin' ) {
		$c = self::read();
		if ( null !== $c && 'active' === $c['status'] ) {
			self::close_record( $c, $reason );
			return true;
		}
		return false;
	}

	/**
	 * The active connection this secret opens, or null. Constant-time
	 * comparison; the state is evaluated first, so a closed or expired
	 * connection has no hash left to match.
	 */
	public static function authenticate( $secret ) {

		$secret = (string) $secret;

		if ( strlen( $secret ) < 43 || strlen( $secret ) > 128 ) {
			return null;
		}

		$c = self::get();

		if ( null === $c || 'active' !== $c['status'] || empty( $c['hash'] ) ) {
			return null;
		}

		return hash_equals( (string) $c['hash'], self::hash( $secret ) ) ? $c : null;
	}

	/**
	 * Marks the connection as used now. Written at most once in 20 seconds.
	 */
	public static function touch() {
		$c = self::read();
		if ( null !== $c && 'active' === $c['status'] && time() - intval( $c['last_used'] ) >= 20 ) {
			$c['last_used'] = time();
			self::write( $c );
		}
	}

	// per-session permissions (stage 4: code snippets)

	public static function get_flag( $name ) {
		$c = self::get();
		return null !== $c && 'active' === $c['status'] && ! empty( $c['flags'][ $name ] );
	}

	public static function set_flag( $name, $value ) {
		$c = self::get();
		if ( null === $c || 'active' !== $c['status'] ) {
			return false;
		}
		if ( $value ) {
			$c['flags'][ $name ] = time();
		} else {
			unset( $c['flags'][ $name ] );
		}
		self::write( $c );
		return true;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// guards

	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// Behind a proxy the owner decides which header holds the real address
		$ip = (string) apply_filters( 'woof_agent_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	private static function bf_key( $ip ) {
		return 'husky_agent_bf_' . md5( $ip );
	}

	private static function block_key( $ip ) {
		return 'husky_agent_block_' . md5( $ip );
	}

	public static function is_blocked( $ip ) {
		return (bool) get_transient( self::block_key( $ip ) );
	}

	/**
	 * One more wrong secret from this address.
	 */
	public static function register_failure( $ip ) {

		$state = get_transient( self::bf_key( $ip ) );

		if ( ! is_array( $state ) || time() - intval( $state['t'] ) > self::BF_WINDOW ) {
			$state = array(
				'n' => 0,
				't' => time(),
			);
		}

		++$state['n'];

		if ( $state['n'] >= self::BF_ATTEMPTS ) {
			set_transient( self::block_key( $ip ), time(), self::BF_WINDOW );
			delete_transient( self::bf_key( $ip ) );
			return;
		}

		set_transient( self::bf_key( $ip ), $state, self::BF_WINDOW );
	}

	/**
	 * Calls per minute of a valid connection.
	 *
	 * @return int seconds to wait, 0 when the call may go on
	 */
	public static function rate_wait( $connection_id ) {

		$key    = 'husky_agent_rl_' . md5( (string) $connection_id );
		$minute = intval( floor( time() / 60 ) );
		$state  = get_transient( $key );

		if ( ! is_array( $state ) || intval( $state['m'] ) !== $minute ) {
			$state = array(
				'm' => $minute,
				'n' => 0,
			);
		}

		++$state['n'];
		set_transient( $key, $state, 120 );

		return $state['n'] > self::calls_per_minute() ? max( 1, 60 - ( time() % 60 ) ) : 0;
	}
}
