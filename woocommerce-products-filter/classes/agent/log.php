<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Activity log of the administrator agent connection.
 *
 * One row per tool call: time, user, connection, tool, shortened arguments
 * (never secrets), outcome (ok, denied, error) and, for calls that write,
 * what changed. The last 500 rows are kept. Stored in its own table, created
 * when the first row is written: a shop that never used the channel has none.
 */
final class HUSKY_AGENT_LOG {

	const KEEP       = 500;
	const DB_OPTION  = 'husky_agent_db';
	const DB_VERSION = '1';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'husky_agent_log';
	}

	private static function ensure_table() {

		global $wpdb;

		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return true;
		}

		$charset_collate = $wpdb->get_charset_collate();
		$table           = self::table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- CREATE TABLE with the table name and charset of $wpdb only, no user input; identifiers cannot be placeholders.
		$ok = $wpdb->query(
			"CREATE TABLE IF NOT EXISTS `{$table}` (
				`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				`created` datetime NOT NULL,
				`user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
				`connection_id` varchar(32) NOT NULL DEFAULT '',
				`tool` varchar(64) NOT NULL DEFAULT '',
				`args` text NOT NULL,
				`outcome` varchar(16) NOT NULL DEFAULT '',
				`summary` varchar(255) NOT NULL DEFAULT '',
				`changes` longtext NOT NULL,
				PRIMARY KEY (`id`)
			) {$charset_collate}"
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( false === $ok ) {
			return false;
		}

		update_option( self::DB_OPTION, self::DB_VERSION, false );

		return true;
	}

	/**
	 * Arguments as a short JSON string. Values under keys that look like
	 * secrets are replaced, long values are cut: the log is a trace of what
	 * was asked, not a store of payloads.
	 */
	public static function short_args( $args ) {

		$clean = self::redact( is_array( $args ) ? $args : array() );
		$json  = wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( ! is_string( $json ) ) {
			return '{}';
		}

		return strlen( $json ) > 2000 ? substr( $json, 0, 2000 ) . '...' : $json;
	}

	private static function redact( $value, $depth = 0 ) {

		if ( ! is_array( $value ) ) {
			return is_string( $value ) && strlen( $value ) > 300 ? substr( $value, 0, 300 ) . '...' : $value;
		}

		if ( $depth > 6 ) {
			return '...';
		}

		$out = array();
		foreach ( $value as $k => $v ) {
			if ( is_string( $k ) && preg_match( '/secret|password|passwd|pass$|token|authorization|api_?key|nonce/i', $k ) ) {
				$out[ $k ] = '***';
			} else {
				$out[ $k ] = self::redact( $v, $depth + 1 );
			}
		}

		return $out;
	}

	/**
	 * @param string $tool
	 * @param array  $args    tool arguments
	 * @param string $outcome ok | denied | error
	 * @param string $summary one line
	 * @param mixed  $changes what a writing call changed, stored in full
	 */
	public static function add( $tool, $args, $outcome, $summary = '', $changes = null ) {

		global $wpdb;

		if ( ! self::ensure_table() ) {
			return;
		}

		$connection = class_exists( 'HUSKY_AGENT_SERVER', false ) ? HUSKY_AGENT_SERVER::connection() : null;
		$changes    = null === $changes ? '' : ( is_string( $changes ) ? $changes : (string) wp_json_encode( $changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::table(),
			array(
				'created'       => gmdate( 'Y-m-d H:i:s' ),
				'user_id'       => get_current_user_id(),
				'connection_id' => is_array( $connection ) ? (string) $connection['id'] : '',
				'tool'          => substr( (string) $tool, 0, 64 ),
				'args'          => self::short_args( $args ),
				'outcome'       => substr( (string) $outcome, 0, 16 ),
				'summary'       => function_exists( 'mb_substr' ) ? mb_substr( (string) $summary, 0, 250 ) : substr( (string) $summary, 0, 250 ),
				'changes'       => $changes,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		// keep the last rows only; cheap, by primary key
		$id = intval( $wpdb->insert_id );
		if ( $id > self::KEEP && 0 === $id % 20 ) {
			$table = self::table();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id <= %d", $id - self::KEEP ) );
		}
	}

	/**
	 * The latest rows, newest first.
	 *
	 * @return array[] id, created (GMT), user_id, connection_id, tool, args, outcome, summary, changes
	 */
	public static function recent( $limit = 50, $with_changes = false ) {

		global $wpdb;

		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return array();
		}

		$limit = max( 1, min( self::KEEP, intval( $limit ) ) );
		$table = self::table();
		$cols  = 'id, created, user_id, connection_id, tool, args, outcome, summary' . ( $with_changes ? ', changes' : '' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM `{$table}` ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	public static function get_row( $id ) {

		global $wpdb;

		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			return null;
		}

		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", intval( $id ) ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}
}
