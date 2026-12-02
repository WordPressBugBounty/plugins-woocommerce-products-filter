<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Revision number and snapshots of the HUSKY settings.
 *
 * Revision: a counter that grows with every write of the settings - a save
 * from the settings page, a write through the administrator agent connection,
 * a rollback. A settings page remembers the number it was drawn with and
 * sends it back on save; a page with an older number is outdated and is not
 * saved, so it cannot wipe out what somebody else (the agent, another tab,
 * another administrator) wrote in the meantime.
 *
 * Snapshot: a full copy of the settings taken before a write. The last 20 are
 * kept, outside of the autoloaded options. Any snapshot can be restored.
 *
 * Shops that worked before this file existed need nothing: the counter starts
 * at 0 the first time it is asked for, and a page drawn before the update
 * (which sends no number) saves the way it always did.
 *
 * The option names start with husky_, not woof_: the settings export/import
 * of the plugin carries every woof_* option, and these must stay on their site.
 */
final class HUSKY_SETTINGS_HISTORY {

	const OPT_REVISION = 'husky_settings_revision';
	const OPT_INDEX    = 'husky_settings_snapshots';
	const OPT_DATA     = 'husky_settings_snapshot_';
	const KEEP         = 20;

	public static function init() {
		if ( is_admin() ) {
			add_action( 'wp_ajax_woof_settings_revision', array( __CLASS__, 'ajax_revision' ) );
			add_filter( 'heartbeat_received', array( __CLASS__, 'heartbeat' ), 10, 2 );
		}
	}

	/**
	 * The settings page asks for the number on the server: when the tab gets
	 * the focus back and right before the form is sent.
	 */
	public static function ajax_revision() {

		check_ajax_referer( 'woof_settings_revision', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}

		wp_send_json_success( self::answer_for_page() );
	}

	/**
	 * The same answer on the WordPress Heartbeat, for a page left open.
	 */
	public static function heartbeat( $response, $data ) {

		if ( isset( $data['husky_settings_revision'] ) && current_user_can( 'manage_woocommerce' ) ) {
			$response['husky_settings_revision'] = self::answer_for_page();
		}

		return $response;
	}

	private static function answer_for_page() {
		$state            = self::page_state();
		$state['message'] = self::stale_message();
		return $state;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// revision

	/**
	 * @return array n, time, source (human|agent), summary, snapshot, user
	 */
	public static function revision() {
		$r = get_option( self::OPT_REVISION, null );
		return ( is_array( $r ) ? $r : array() ) + array(
			'n'        => 0,
			'time'     => 0,
			'source'   => '',
			'summary'  => '',
			'snapshot' => '',
			'user'     => 0,
		);
	}

	public static function current() {
		return intval( self::revision()['n'] );
	}

	/**
	 * The settings were written: the number grows.
	 *
	 * @param string $source   human | agent
	 * @param string $summary  one line about the change
	 * @param string $snapshot id of the snapshot taken before the write
	 * @return int the new number
	 */
	public static function bump( $source, $summary = '', $snapshot = '' ) {

		$r = array(
			'n'        => self::current() + 1,
			'time'     => time(),
			'source'   => 'agent' === $source ? 'agent' : 'human',
			'summary'  => wp_strip_all_tags( (string) $summary ),
			'snapshot' => (string) $snapshot,
			'user'     => get_current_user_id(),
		);

		if ( false === get_option( self::OPT_REVISION, false ) ) {
			add_option( self::OPT_REVISION, $r, '', false );
		} else {
			update_option( self::OPT_REVISION, $r, false );
		}

		return $r['n'];
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// the state that is snapshotted

	/**
	 * Names of the standalone options of the Options tab.
	 */
	public static function option_ids() {

		$ids = array();

		if ( function_exists( 'woof' ) && woof() ) {
			foreach ( (array) woof()->get_options() as $def ) {
				if ( ! empty( $def['id'] ) && isset( $def['type'] ) && ! in_array( $def['type'], array( 'title', 'sectionend' ), true ) ) {
					$ids[] = $def['id'];
				}
			}
		}

		return $ids;
	}

	/**
	 * Everything the settings page saves, as it is stored now.
	 *
	 * @return array 'woof_settings' => array, 'options' => name => value (null = the option does not exist)
	 */
	public static function state() {

		$options = array();
		foreach ( self::option_ids() as $id ) {
			$v              = get_option( $id, null );
			$options[ $id ] = $v;
		}

		$settings = get_option( 'woof_settings', array() );

		return array(
			'woof_settings' => is_array( $settings ) ? $settings : array(),
			'options'       => $options,
		);
	}

	public static function hash( $state ) {
		return md5( maybe_serialize( $state ) );
	}

	/**
	 * Writes a state back, whole.
	 */
	public static function restore_state( $state ) {

		if ( ! is_array( $state ) || ! isset( $state['woof_settings'] ) || ! is_array( $state['woof_settings'] ) ) {
			return false;
		}

		foreach ( isset( $state['options'] ) && is_array( $state['options'] ) ? $state['options'] : array() as $id => $value ) {
			if ( ! in_array( $id, self::option_ids(), true ) ) {
				continue; // only the options the settings page owns
			}
			if ( null === $value ) {
				delete_option( $id );
			} else {
				update_option( $id, $value );
			}
		}

		update_option( 'woof_settings', $state['woof_settings'] );

		if ( function_exists( 'woof' ) && woof() ) {
			woof()->settings = $state['woof_settings'];
		}

		do_action( 'woof_settings_saved', $state['woof_settings'] );
		wp_cache_flush();

		return true;
	}

	/**
	 * How many top level keys differ between two states.
	 */
	public static function changed_keys( $a, $b ) {

		$n  = 0;
		$sa = isset( $a['woof_settings'] ) ? (array) $a['woof_settings'] : array();
		$sb = isset( $b['woof_settings'] ) ? (array) $b['woof_settings'] : array();

		foreach ( array_unique( array_merge( array_keys( $sa ), array_keys( $sb ) ) ) as $k ) {
			if ( ! array_key_exists( $k, $sa ) || ! array_key_exists( $k, $sb ) || maybe_serialize( $sa[ $k ] ) !== maybe_serialize( $sb[ $k ] ) ) {
				++$n;
			}
		}

		$oa = isset( $a['options'] ) ? (array) $a['options'] : array();
		$ob = isset( $b['options'] ) ? (array) $b['options'] : array();

		foreach ( array_unique( array_merge( array_keys( $oa ), array_keys( $ob ) ) ) as $k ) {
			if ( ( isset( $oa[ $k ] ) ? (string) $oa[ $k ] : null ) !== ( isset( $ob[ $k ] ) ? (string) $ob[ $k ] : null ) ) {
				++$n;
			}
		}

		return $n;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// snapshots

	/**
	 * @return array[] newest first: id, time, source, user, summary, hash, changed
	 */
	public static function snapshots() {
		$index = get_option( self::OPT_INDEX, array() );
		return is_array( $index ) ? array_values( $index ) : array();
	}

	/**
	 * Takes a snapshot of the settings as they are now.
	 *
	 * @param string $source  who is about to write: human | agent
	 * @param string $summary what is about to happen
	 * @param bool   $skip_if_same do nothing when the newest snapshot already holds this very state
	 * @return string snapshot id ('' when skipped or failed)
	 */
	public static function take( $source, $summary = '', $skip_if_same = false ) {

		$state = self::state();
		$hash  = self::hash( $state );
		$index = self::snapshots();

		if ( $skip_if_same && $index && $index[0]['hash'] === $hash ) {
			return (string) $index[0]['id'];
		}

		$id = gmdate( 'Ymd-His' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 6 );

		if ( ! add_option( self::OPT_DATA . $id, $state, '', false ) ) {
			return '';
		}

		array_unshift(
			$index,
			array(
				'id'      => $id,
				'time'    => time(),
				'source'  => 'agent' === $source ? 'agent' : 'human',
				'user'    => get_current_user_id(),
				'summary' => wp_strip_all_tags( (string) $summary ),
				'hash'    => $hash,
				'changed' => $index ? self::changed_from_previous( $state, $index[0]['id'] ) : 0,
			)
		);

		// the oldest ones go
		while ( count( $index ) > self::KEEP ) {
			$old = array_pop( $index );
			delete_option( self::OPT_DATA . $old['id'] );
		}

		if ( false === get_option( self::OPT_INDEX, false ) ) {
			add_option( self::OPT_INDEX, $index, '', false );
		} else {
			update_option( self::OPT_INDEX, $index, false );
		}

		return $id;
	}

	private static function changed_from_previous( $state, $previous_id ) {
		$prev = self::get( $previous_id );
		return $prev ? self::changed_keys( $prev, $state ) : 0;
	}

	/**
	 * @return array|null the stored state
	 */
	public static function get( $id ) {

		$id = (string) $id;

		if ( ! preg_match( '/^[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$/', $id ) ) {
			return null;
		}

		$state = get_option( self::OPT_DATA . $id, null );

		return is_array( $state ) && isset( $state['woof_settings'] ) ? $state : null;
	}

	/**
	 * Everything this class stored. For the uninstall routine.
	 */
	public static function uninstall() {
		foreach ( self::snapshots() as $s ) {
			delete_option( self::OPT_DATA . $s['id'] );
		}
		delete_option( self::OPT_INDEX );
		delete_option( self::OPT_REVISION );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// the settings page

	/**
	 * What an open settings page needs to know: the number on the server and
	 * who made the last change.
	 */
	public static function page_state() {

		$r = self::revision();

		$out = array(
			'n'       => intval( $r['n'] ),
			'source'  => $r['source'],
			'time'    => $r['time'] ? wp_date( get_option( 'time_format' ), intval( $r['time'] ) ) : '',
			'summary' => $r['summary'],
			'agent'   => '',
		);

		// a calm line while an agent connection is open
		if ( class_exists( 'HUSKY_AGENT_CONNECTION', false ) && 1 === intval( get_option( 'husky_agent_enabled', 0 ) ) ) {
			$c = HUSKY_AGENT_CONNECTION::get();
			if ( $c && 'active' === $c['status'] && ! empty( $c['last_used'] ) ) {
				/* translators: %s: minutes */
				$out['agent'] = sprintf( __( 'An administrator agent connection is active. Last activity %s min ago.', 'woocommerce-products-filter' ), number_format_i18n( floor( ( time() - intval( $c['last_used'] ) ) / 60 ) ) );
			}
		}

		return $out;
	}

	/**
	 * The message for an outdated page.
	 */
	public static function stale_message() {

		$r = self::revision();

		if ( 'agent' === $r['source'] ) {
			/* translators: 1: time, 2: what was changed */
			return sprintf( __( 'Settings were changed through the administrator agent connection at %1$s: %2$s. This page shows outdated values. Reload the page to see the current settings.', 'woocommerce-products-filter' ), wp_date( get_option( 'time_format' ), intval( $r['time'] ) ), '' !== $r['summary'] ? $r['summary'] : __( 'filter settings', 'woocommerce-products-filter' ) );
		}

		/* translators: %s: time */
		return sprintf( __( 'Settings were changed at %s in another tab or by another administrator. This page shows outdated values. Reload the page to see the current settings.', 'woocommerce-products-filter' ), wp_date( get_option( 'time_format' ), intval( $r['time'] ) ) );
	}
}
