<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Administrator agent connection of HUSKY: bootstrap.
 *
 * A second MCP channel, separate from the public read-only server in
 * classes/mcp/: the shop owner connects his own AI agent (Claude Code, Claude
 * chat, any MCP client) and asks it to set the filter up. This channel is
 * private: it answers only to a temporary secret created on the settings
 * page, and every call runs as the WordPress user who created the connection.
 *
 * Nothing of the public server is used or changed here except read-only
 * helpers. Switched off (the default) means nothing exists: no REST route,
 * no abilities, no tables. The settings block exists either way.
 *
 * Files: connection.php (secret, lifetime, brute force guard), log.php
 * (activity log), tools.php (tool catalogue and dispatcher), server.php
 * (transport and JSON-RPC), abilities.php (WordPress Abilities API),
 * admin_ui.php (the block on the MCP Server tab); tools_read.php and
 * tools_diag.php (reading and diagnostics), tools_write.php (settings with a
 * preview and a rollback), tools_place.php (placing the filter), builders.php
 * and builders/*.php (page builders), snippets.php and tools_snippets.php
 * (code through a snippets plugin), guide.php (rules of work and recipes),
 * data/*.php (reference data).
 */
final class HUSKY_AGENT {

	const REST_NS    = 'husky/v1';
	const REST_ROUTE = '/admin-mcp';

	const OPT_ENABLED = 'husky_agent_enabled';

	// who may create a connection, and what every tool checks on its own
	const CAP_CREATE = 'manage_options';
	const CAP_TOOLS  = 'manage_woocommerce';

	// agent request detected for this PHP request
	private static $is_request = null;

	public static function init() {

		require_once __DIR__ . '/connection.php';
		require_once __DIR__ . '/log.php';

		if ( is_admin() ) {
			require_once __DIR__ . '/admin_ui.php';
			HUSKY_AGENT_ADMIN_UI::init();
		}

		if ( ! self::enabled() ) {
			return;
		}

		require_once __DIR__ . '/tools.php';
		require_once __DIR__ . '/server.php';
		require_once __DIR__ . '/abilities.php';
		// stage 2: reading the shop and diagnostics
		require_once __DIR__ . '/front.php';
		require_once __DIR__ . '/builders.php';
		require_once __DIR__ . '/schema.php';
		require_once __DIR__ . '/tools_read.php';
		require_once __DIR__ . '/tools_diag.php';
		// stage 3: writing the settings with a preview, a snapshot and a rollback
		require_once __DIR__ . '/tools_write.php';
		// stage 4: placing the filter, page builders, code through a snippets plugin.
		// Every file in builders/ registers the adapter of one page builder: a new
		// builder is a new file there and nothing else.
		foreach ( (array) glob( __DIR__ . '/builders/*.php' ) as $adapter_file ) {
			require_once $adapter_file;
		}
		require_once __DIR__ . '/snippets.php';
		require_once __DIR__ . '/tools_place.php';
		require_once __DIR__ . '/tools_snippets.php';
		// stage 5: the rules of work and the recipes the agent gets without asking the owner
		require_once __DIR__ . '/guide.php';

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		// The whole exchange is answered here, before the REST server matches the
		// route or reads the body: the secret is checked first, once, whatever
		// the request looks like. Priority 5: ahead of the core OPTIONS handler.
		add_filter( 'rest_pre_dispatch', array( 'HUSKY_AGENT_SERVER', 'pre_dispatch' ), 5, 3 );

		HUSKY_AGENT_ABILITIES::init();
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// state

	/**
	 * The owner switched the channel on, and the site can keep a secret in
	 * transit (HTTPS, or a local development host).
	 */
	public static function enabled() {
		return 1 === intval( get_option( self::OPT_ENABLED, 0 ) ) && self::is_secure_site();
	}

	/**
	 * HTTPS site, or localhost for development. Decided by the site address,
	 * never by a request header.
	 */
	public static function is_secure_site() {

		$home   = home_url();
		$scheme = strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) );

		if ( 'https' === $scheme ) {
			return true;
		}

		return self::is_local_host( (string) wp_parse_url( $home, PHP_URL_HOST ) );
	}

	public static function is_local_host( $host ) {
		$host = strtolower( trim( (string) $host, '[]' ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || '.localhost' === substr( $host, -10 );
	}

	/**
	 * Whether this very request arrived in a way that keeps the secret
	 * private: over HTTPS, or to a local development site.
	 */
	public static function is_secure_request() {
		return is_ssl() || self::is_local_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// addresses

	/**
	 * The endpoint for clients that send the secret in the Authorization header.
	 */
	public static function endpoint_url() {
		return rest_url( self::REST_NS . self::REST_ROUTE );
	}

	/**
	 * The endpoint with the secret inside the address, for clients that only
	 * have an address field (Claude chat custom connector).
	 */
	public static function endpoint_url_with_secret( $secret ) {

		$url = self::endpoint_url();

		if ( false !== strpos( $url, 'rest_route=' ) ) {
			// plain permalinks: the route itself carries the secret
			return add_query_arg( 'rest_route', '/' . self::REST_NS . self::REST_ROUTE . '/' . $secret, home_url( '/index.php' ) );
		}

		return untrailingslashit( $url ) . '/' . $secret;
	}

	/**
	 * The REST route of this request when it is ours: array( 'secret' => '' or
	 * the secret from the address ), otherwise null.
	 *
	 * @param string $route as WP_REST_Request::get_route() gives it
	 */
	public static function match_route( $route ) {

		$route = '/' . trim( (string) $route, '/' );
		$base  = '/' . self::REST_NS . self::REST_ROUTE;

		if ( $route === $base ) {
			return array( 'secret' => '' );
		}

		if ( 0 === strpos( $route, $base . '/' ) ) {
			$rest = substr( $route, strlen( $base ) + 1 );
			// one more segment only; anything else is not our route
			if ( '' !== $rest && false === strpos( $rest, '/' ) ) {
				return array( 'secret' => $rest );
			}
		}

		return null;
	}

	/**
	 * Whether this PHP request is addressed to the agent endpoint. Asked by
	 * HUSKY::init() and HUSKY::is_should_init() before 'init': HUSKY keeps its
	 * hands off REST requests, and the agent tools need its query machinery
	 * and extensions. Says nothing about the secret, which is checked later.
	 */
	public static function is_agent_request() {

		if ( null !== self::$is_request ) {
			return self::$is_request;
		}

		self::$is_request = false;

		if ( ! self::enabled() ) {
			return false;
		}

		$needle = self::REST_NS . self::REST_ROUTE;

		if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( null !== self::match_route( $route ) ) {
				self::$is_request = true;
				return true;
			}
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$pos  = strpos( $path, '/' . trim( rest_get_url_prefix(), '/' ) . '/' . $needle );

		if ( false !== $pos ) {
			$route = substr( $path, $pos + strlen( '/' . trim( rest_get_url_prefix(), '/' ) ) );
			if ( null !== self::match_route( $route ) ) {
				self::$is_request = true;
			}
		}

		return self::$is_request;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// routing

	public static function register_rest_routes() {

		// Requests are answered in HUSKY_AGENT_SERVER::pre_dispatch(). The route
		// is still registered with a permission callback, so anything that
		// reaches the REST server another way meets the same check.
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '(?:/(?P<key>[A-Za-z0-9_-]+))?',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( 'HUSKY_AGENT_SERVER', 'rest_callback' ),
				'permission_callback' => array( 'HUSKY_AGENT_SERVER', 'rest_permission' ),
				'show_in_index'       => false,
			)
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// uninstall

	/**
	 * Everything the channel ever stored. Called from woof_uninstall_cleanup().
	 */
	public static function uninstall() {

		global $wpdb;

		foreach ( array( self::OPT_ENABLED, 'husky_agent_connection', 'husky_agent_db', 'husky_agent_placements', 'husky_agent_snippets' ) as $option ) {
			delete_option( $option );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}husky_agent_log" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_husky\_agent\_%' OR option_name LIKE '\_transient\_timeout\_husky\_agent\_%' OR option_name LIKE 'husky\_agent\_placement\_%'" );
	}
}
