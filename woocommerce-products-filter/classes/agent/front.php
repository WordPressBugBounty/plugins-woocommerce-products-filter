<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Runs the product query of the storefront for the diagnostic tools of the
 * administrator agent connection.
 *
 * The point is to execute the very code a shopper's visit executes, not a
 * copy of its logic: the shop address with the filter parameters is parsed by
 * WordPress, the main query runs with WooCommerce's and HUSKY's own hooks
 * (reload mode), or the [woof_products] query is built by HUSKY itself (AJAX
 * mode). The query runs as a guest, the way a shopper sees the shop, and
 * everything touched is put back afterwards.
 *
 * Nothing of the public MCP server is called here.
 */
final class HUSKY_AGENT_FRONT {

	// request keys that are not filter conditions
	const SERVICE_KEYS = array( 'swoof', 'paged', 'page', 'orderby', 'order', 'woof_ajax', 'really_curr_tax', 'product-page', 'lang' );

	/**
	 * The filter parameters of a storefront address: the query string, and the
	 * SEO form of the address when the "SEO URL request" extension can read it.
	 *
	 * @return array|WP_Error key => value, as HUSKY reads them from $_GET
	 */
	public static function request_from_url( $url ) {

		$url = trim( (string) $url );

		if ( '' === $url ) {
			return array();
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return new WP_Error( 'bad_argument', 'The address belongs to another site. Give an address of this shop or the filter parameters.' );
		}

		$request = array();
		$query   = (string) wp_parse_url( $url, PHP_URL_QUERY );
		if ( '' !== $query ) {
			wp_parse_str( $query, $request );
		}

		// /shop/swoof/color-red/onsale/ : the SEO URL extension knows how to read it
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$slug = woof()->get_swoof_search_slug();
		if ( false !== strpos( $path, '/' . $slug . '/' ) ) {
			$parsed = self::seo_request( $url );
			if ( is_array( $parsed ) ) {
				$request = array_merge( $parsed, $request );
			}
			$request[ $slug ] = 1;
		}

		return self::clean_request( $request );
	}

	/**
	 * The parser of the "SEO URL request" extension, when that extension is on.
	 */
	private static function seo_request( $url ) {

		if ( empty( WOOF_EXT::$includes['applications']['url_request'] ) || empty( WOOF_EXT::$includes['applications']['url_request']->url_parser ) ) {
			return null;
		}

		$parser = WOOF_EXT::$includes['applications']['url_request']->url_parser;

		if ( ! method_exists( $parser, 'get_search_request' ) || ! method_exists( $parser, 'parse_url_query' ) ) {
			return null;
		}

		$part = $parser->get_search_request( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$res  = '' !== (string) $part ? $parser->parse_url_query( $part ) : null;

		return is_array( $res ) ? $res : null;
	}

	/**
	 * Scalar strings only, the way HUSKY::get_request_data() keeps them.
	 */
	public static function clean_request( $request ) {

		$out = array();

		foreach ( (array) $request as $key => $value ) {
			if ( ! is_string( $key ) && ! is_int( $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = implode( ',', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
			}
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$key = sanitize_text_field( (string) $key );
			if ( '' === $key || strlen( $key ) > 100 ) {
				continue;
			}
			$out[ $key ] = sanitize_text_field( (string) $value );
		}

		return $out;
	}

	/**
	 * The conditions of a request, one per filter: price is one condition.
	 *
	 * @return array[] list of array( 'label' => ..., 'keys' => array of request keys )
	 */
	public static function conditions( $request ) {

		$out   = array();
		$price = array();

		foreach ( $request as $key => $value ) {
			if ( in_array( $key, self::SERVICE_KEYS, true ) || $key === woof()->get_swoof_search_slug() || '' === (string) $value ) {
				continue;
			}
			if ( 'min_price' === $key || 'max_price' === $key ) {
				$price[] = $key;
				continue;
			}
			$out[] = array(
				'label' => $key . '=' . $value,
				'keys'  => array( $key ),
			);
		}

		if ( $price ) {
			$out[] = array(
				'label' => 'price ' . ( isset( $request['min_price'] ) ? $request['min_price'] : '' ) . '..' . ( isset( $request['max_price'] ) ? $request['max_price'] : '' ),
				'keys'  => $price,
			);
		}

		return $out;
	}

	/**
	 * Which query the storefront uses: 'ajax' with "Try to ajaxify the shop", 'reload' otherwise.
	 */
	public static function mode() {
		return get_option( 'woof_try_ajax', 0 ) ? 'ajax' : 'reload';
	}

	/**
	 * Runs the storefront query for a request.
	 *
	 * @param array  $request filter parameters as in the address (without the search slug is fine)
	 * @param string $mode    'reload' | 'ajax' | '' (the shop's own mode)
	 * @param string $lang    language code for multilingual shops, '' for the default
	 * @return array total, sql, per_page, mode, tax_query, meta_query, post_status
	 */
	public static function run( $request, $mode = '', $lang = '' ) {

		$request = self::clean_request( $request );
		$mode    = in_array( $mode, array( 'reload', 'ajax' ), true ) ? $mode : self::mode();
		$slug    = woof()->get_swoof_search_slug();

		// a filtered request always carries the search slug, an empty one never does
		if ( self::conditions( $request ) ) {
			$request[ $slug ] = 1;
		} else {
			unset( $request[ $slug ] );
		}

		$saved = array(
			'get'     => $_GET,     // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'request' => $_REQUEST, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'user'    => get_current_user_id(),
			'uri'     => isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '', // phpcs:ignore
		);

		$restore_lang = self::switch_language( $lang );

		$_GET     = $request;
		$_REQUEST = $request;

		// the shop as a shopper sees it
		wp_set_current_user( 0 ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Discouraged -- the shop is read as a guest sees it; the user is restored below.
		HUSKY::$mcp_front_query = true;

		try {
			$out = 'ajax' === $mode ? self::run_ajax() : self::run_reload( $request );
		} finally {
			HUSKY::$mcp_front_query = false;
			$_GET                   = $saved['get'];
			$_REQUEST               = $saved['request'];
			$_SERVER['REQUEST_URI'] = $saved['uri'];
			wp_set_current_user( $saved['user'] ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Discouraged -- restores the user of the request.
			if ( $restore_lang ) {
				call_user_func( $restore_lang );
			}
			WOOF_REQUEST::del( 'woof_products_doing' );
			wp_reset_postdata();
			if ( function_exists( 'wc_reset_loop' ) ) {
				wc_reset_loop();
			}
		}

		$out['mode']    = $mode;
		$out['request'] = $request;

		return $out;
	}

	/**
	 * Reload mode: what WordPress does for a visit to the shop address with this query string.
	 */
	private static function run_reload( $request ) {

		global $wp, $wp_query, $wp_the_query;

		$saved = array(
			'vars'    => $wp->query_vars,
			'string'  => $wp->query_string,
			'request' => $wp->request,
			'rule'    => $wp->matched_rule,
			'query'   => $wp->matched_query,
			'q'       => $wp_query,
			'the'     => $wp_the_query,
		);

		$shop_id  = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;
		$shop_url = $shop_id > 0 ? get_permalink( $shop_id ) : get_post_type_archive_link( 'product' );
		$url      = add_query_arg( array_map( 'rawurlencode', $request ), $shop_url );
		$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
		$qs       = (string) wp_parse_url( $url, PHP_URL_QUERY );

		$_SERVER['REQUEST_URI'] = $path . ( '' !== $qs ? '?' . $qs : '' );

		try {
			$wp->parse_request();

			$vars = $wp->query_vars;

			// the shop page is the products archive, as WC_Query::pre_get_posts() makes it
			if ( $shop_id > 0 && ( ( ! empty( $vars['page_id'] ) && intval( $vars['page_id'] ) === $shop_id ) || ( ! empty( $vars['pagename'] ) && trim( $vars['pagename'], '/' ) === get_page_uri( $shop_id ) ) ) ) {
				unset( $vars['pagename'], $vars['page_id'], $vars['page'] );
				$vars['post_type'] = 'product';
			}

			$q            = new WP_Query();
			$wp_the_query = $q;
			$wp_query     = $q;
			$q->query( $vars );

			$out = self::describe( $q );
		} finally {
			$wp->query_vars    = $saved['vars'];
			$wp->query_string  = $saved['string'];
			$wp->request       = $saved['request'];
			$wp->matched_rule  = $saved['rule'];
			$wp->matched_query = $saved['query'];
			$wp_query          = $saved['q'];
			$wp_the_query      = $saved['the'];
		}

		return $out;
	}

	/**
	 * AJAX mode: the query of [woof_products], built by HUSKY.
	 */
	private static function run_ajax() {

		$args = woof()->woof_products( array( 'get_args_only' => true ) );

		$q = new WP_Query( $args );

		return self::describe( $q );
	}

	private static function describe( $q ) {
		return array(
			'total'       => intval( $q->found_posts ),
			'per_page'    => intval( $q->get( 'posts_per_page' ) ),
			'pages'       => intval( $q->max_num_pages ),
			'sql'         => self::compact_sql( (string) $q->request ),
			'tax_query'   => self::plain( $q->get( 'tax_query' ) ),
			'meta_query'  => self::plain( $q->get( 'meta_query' ) ),
			'post_status' => $q->get( 'post_status' ) ? $q->get( 'post_status' ) : 'publish (default for a guest)',
			'orderby'     => $q->get( 'orderby' ),
			'ids_on_page' => array_map( 'intval', wp_list_pluck( (array) $q->posts, 'ID' ) ),
		);
	}

	private static function compact_sql( $sql ) {
		return trim( preg_replace( '/\s+/', ' ', $sql ) );
	}

	private static function plain( $value ) {
		$json = wp_json_encode( $value );
		return is_string( $json ) ? json_decode( $json, true ) : array();
	}

	/**
	 * Switches WPML or Polylang to a language for the query.
	 *
	 * @return callable|null to switch back
	 */
	public static function switch_language( $lang ) {

		$lang = sanitize_key( (string) $lang );

		if ( '' === $lang ) {
			return null;
		}

		if ( class_exists( 'SitePress' ) ) {
			$current = apply_filters( 'wpml_current_language', null );
			do_action( 'wpml_switch_language', $lang );
			return function () use ( $current ) {
				do_action( 'wpml_switch_language', $current );
			};
		}

		if ( function_exists( 'PLL' ) && function_exists( 'pll_current_language' ) && isset( PLL()->model ) ) {
			$model = PLL()->model;
			$old   = isset( PLL()->curlang ) ? PLL()->curlang : null;
			$new   = $model->get_language( $lang );
			if ( $new ) {
				PLL()->curlang = $new;
				return function () use ( $old ) {
					PLL()->curlang = $old;
				};
			}
		}

		return null;
	}

	/**
	 * Published products that carry a product_visibility mark.
	 */
	public static function count_marked( $mark ) {

		global $wpdb;

		$ids = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();

		if ( empty( $ids[ $mark ] ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID WHERE p.post_type = 'product' AND p.post_status = 'publish' AND tr.term_taxonomy_id = %d", intval( $ids[ $mark ] ) ) ) );
	}
}
