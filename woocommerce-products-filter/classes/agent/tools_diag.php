<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Diagnostic tools of the administrator agent connection: why the filter
 * shows what it shows. They read; the only one that changes anything is
 * clear_cache, and it touches HUSKY's own caches only.
 */
final class HUSKY_AGENT_TOOLS_DIAG {

	const MAX_CONDITIONS = 8;

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		$request_props = array(
			'url'    => array(
				'type'        => 'string',
				'maxLength'   => 2000,
				'description' => 'A page address of this shop with the filter parameters in it, exactly as the owner sees it in the browser. Use either url or params.',
			),
			'params' => array(
				'type'        => 'object',
				'description' => 'Filter parameters as they appear in the address: {"product_cat":"clothing","pa_size":"l,m","min_price":"10","max_price":"50","onsales":"salesonly"}. Values are term slugs, comma separated.',
			),
			'lang'   => array(
				'type'        => 'string',
				'maxLength'   => 12,
				'description' => 'Language code for a multilingual shop (WPML or Polylang). Omit for the default language.',
			),
		);

		return array(
			$p . 'explain_filter' => array(
				'title'       => 'Explain a filter result',
				'description' => 'Runs the storefront\'s own product query for a filtered page and explains the number: the final query arguments and SQL, how many products were found, and a breakdown from all published products down to the result (hidden from catalog, out of stock, each filter condition in turn), with the condition that removed the most. Runs as a guest, the way a shopper sees the shop. Changes nothing.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => $request_props + array(
						'mode' => array(
							'type'        => 'string',
							'enum'        => array( 'reload', 'ajax' ),
							'description' => 'Which storefront query to run. Omit to use the mode the shop is in ("Try to ajaxify the shop").',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'explain_filter' ),
			),
			$p . 'check_counter'  => array(
				'title'       => 'Check the number next to a filter term',
				'description' => 'Compares the number the filter shows next to a term with the number of products that really open when a shopper clicks it, and names the reason when they differ: counters without dynamic recount, an outdated counter cache, language, stock, catalog visibility, a parent category counted without its children. Answers complaints like "it says 10 but 2 open". Changes nothing.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'taxonomy' => array(
							'type'        => 'string',
							'maxLength'   => 64,
							'description' => 'Taxonomy slug, for example product_cat or pa_color.',
						),
						'term'     => array(
							'type'        => 'string',
							'maxLength'   => 200,
							'description' => 'Term slug (or its numeric id as a string).',
						),
					) + $request_props,
					'required'             => array( 'taxonomy', 'term' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'check_counter' ),
			),
			$p . 'health'         => array(
				'title'       => 'Check known causes of filter problems',
				'description' => 'Goes through the known causes of filter problems and reports each as "ok" or "attention" with an explanation: the "init plugin on the next site pages only" restriction, the option that disables the influence on the main query, a shop page built by a page builder, a caching plugin together with AJAX mode, a persistent object cache, age and size of HUSKY\'s own caches, Turbo mode data freshness, untranslated terms on a multilingual shop, unfinished plugin data updates. Changes nothing.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'health' ),
			),
			$p . 'log_tail'       => array(
				'title'       => 'Last PHP errors of the plugin',
				'description' => 'Returns the last lines of the PHP error log that mention the HUSKY plugin folder, at most 100. Lines about other plugins and WordPress itself are not returned. Says so when the log is switched off or cannot be read.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'lines' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 100,
							'description' => 'How many lines, 30 by default.',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'log_tail' ),
			),
			$p . 'clear_cache'    => array(
				'title'       => 'Clear HUSKY caches',
				'description' => 'Clears HUSKY\'s own caches: the counter cache table, the cached term lists and the cached price range. Caches of other plugins, of the theme and of the server are not touched. This is the only diagnostic tool that changes anything; it is written to the activity log.',
				'readonly'    => false,
				'handler'     => array( __CLASS__, 'clear_cache' ),
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// shared

	/**
	 * The request of a call: params first, the address second.
	 *
	 * @return array|WP_Error
	 */
	private static function request_of( $args ) {

		if ( isset( $args['params'] ) && is_array( $args['params'] ) && $args['params'] ) {
			return HUSKY_AGENT_FRONT::clean_request( $args['params'] );
		}

		if ( ! empty( $args['url'] ) ) {
			return HUSKY_AGENT_FRONT::request_from_url( $args['url'] );
		}

		return array();
	}

	private static function lang_of( $args ) {
		return isset( $args['lang'] ) ? sanitize_key( $args['lang'] ) : '';
	}

	/**
	 * Refuses catalogs where the diagnostic queries would take too long.
	 */
	private static function too_big() {
		$limit = intval( apply_filters( 'woof_agent_max_products_for_diagnostics', 200000 ) );
		$count = intval( wp_count_posts( 'product' )->publish );
		if ( $count > $limit ) {
			return new WP_Error( 'catalog_too_big', 'This catalog has ' . $count . ' products; the diagnostic query is limited to ' . $limit . ' to keep the shop responsive.' );
		}
		return null;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// explain_filter

	public static function explain_filter( $args ) {

		$big = self::too_big();
		if ( $big ) {
			return $big;
		}

		$request = self::request_of( $args );
		if ( is_wp_error( $request ) ) {
			return $request;
		}

		$mode       = isset( $args['mode'] ) ? $args['mode'] : '';
		$lang       = self::lang_of( $args );
		$conditions = HUSKY_AGENT_FRONT::conditions( $request );

		if ( count( $conditions ) > self::MAX_CONDITIONS ) {
			return new WP_Error( 'bad_argument', 'Too many conditions at once (' . count( $conditions ) . '). Explain at most ' . self::MAX_CONDITIONS . ' conditions per call.' );
		}

		$final = HUSKY_AGENT_FRONT::run( $request, $mode, $lang );
		$shop  = HUSKY_AGENT_FRONT::run( array(), $mode, $lang );

		// from all published products down to the plain shop page
		$published = intval( wp_count_posts( 'product' )->publish );
		$hide_oos  = 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' );
		$hidden    = HUSKY_AGENT_FRONT::count_marked( 'exclude-from-catalog' );
		$oos       = $hide_oos ? HUSKY_AGENT_FRONT::count_marked( 'outofstock' ) : 0;

		$steps   = array();
		$steps[] = array(
			'step'      => 'All published products',
			'removed'   => 0,
			'remaining' => $published,
		);
		$running = $published;

		$steps[] = array(
			'step'      => 'Hidden from the catalog (catalog visibility "search only" or "hidden")',
			'removed'   => $hidden,
			'remaining' => $running - $hidden,
		);
		$running -= $hidden;

		if ( $hide_oos ) {
			$steps[] = array(
				'step'      => 'Out of stock (WooCommerce hides out of stock items)',
				'removed'   => $oos,
				'remaining' => $running - $oos,
			);
			$running -= $oos;
		}

		// whatever else separates that arithmetic from the real shop query: language, a product that is
		// both hidden and out of stock, hooks of the theme or of other plugins, HUSKY's visibility option
		$other = $running - $shop['total'];
		if ( 0 !== $other ) {
			$steps[] = array(
				'step'      => self::other_note( $lang ),
				'removed'   => $other,
				'remaining' => $shop['total'],
			);
		}
		$running = $shop['total'];

		$steps[] = array(
			'step'      => 'The shop page without a filter (' . $shop['mode'] . ' mode)',
			'removed'   => 0,
			'remaining' => $shop['total'],
		);

		// each condition in turn, added to the ones before it
		$so_far  = array();
		$biggest = null;

		foreach ( $conditions as $c ) {

			foreach ( $c['keys'] as $key ) {
				$so_far[ $key ] = $request[ $key ];
			}

			$r     = HUSKY_AGENT_FRONT::run( $so_far, $mode, $lang );
			$alone = HUSKY_AGENT_FRONT::run( array_intersect_key( $request, array_flip( $c['keys'] ) ), $mode, $lang );

			$step = array(
				'step'              => 'Condition ' . HUSKY_AGENT_TOOLS::data_text( $c['label'] ),
				'removed'           => $running - $r['total'],
				'remaining'         => $r['total'],
				'alone_it_leaves'   => $alone['total'],
				'alone_it_removes'  => $shop['total'] - $alone['total'],
			);
			$steps[] = $step;
			$running = $r['total'];

			if ( null === $biggest || $step['alone_it_removes'] > $biggest['alone_it_removes'] ) {
				$biggest = $step;
			}
		}

		$out = array(
			'found'           => $final['total'],
			'mode'            => $final['mode'],
			'language'        => '' !== $lang ? $lang : 'default',
			'request'         => $final['request'],
			'per_page'        => $final['per_page'],
			'breakdown'       => $steps,
			'breakdown_check' => $running === $final['total'] ? 'The breakdown ends at the number found.' : 'The breakdown ends at ' . $running . ' while the full query finds ' . $final['total'] . ': the conditions interact (for example AND/OR logic between them).',
			'query'           => array(
				'post_status' => $final['post_status'],
				'tax_query'   => $final['tax_query'],
				'meta_query'  => $final['meta_query'],
				'orderby'     => $final['orderby'],
				'sql'         => $final['sql'],
			),
			'first_page_ids'  => $final['ids_on_page'],
			'notes'           => array(),
		);

		if ( $biggest ) {
			$out['removed_most'] = array(
				'condition' => $biggest['step'],
				'removes'   => $biggest['alone_it_removes'],
				'leaves'    => $biggest['alone_it_leaves'],
			);
		}

		$out['notes'][] = 'The result counts products, not variations. A variable product matches an attribute when the product itself carries the term; its variations are not counted separately.';

		if ( ! $conditions ) {
			$out['notes'][] = 'No filter conditions were given: this is the plain shop page.';
		}

		$other_mode = 'ajax' === $final['mode'] ? 'reload' : 'ajax';
		$out['notes'][] = 'This is the "' . $final['mode'] . '" query. The shop is in "' . HUSKY_AGENT_FRONT::mode() . '" mode. Pass mode="' . $other_mode . '" to see the other one: the two are built by different code and can differ.';

		return $out;
	}

	private static function other_note( $lang ) {

		$parts = array();

		if ( class_exists( 'SitePress' ) || function_exists( 'pll_current_language' ) ) {
			$parts[] = 'products of other languages';
		}
		if ( woof()->get_option( 'listen_catalog_visibility' ) ) {
			$parts[] = 'products hidden from search (HUSKY option "Listen catalog visibility" is on)';
		}
		$parts[] = 'overlap of the marks above';
		$parts[] = 'query changes made by the theme or other plugins';

		return 'Other differences between that arithmetic and the real shop query: ' . implode( ', ', $parts );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// check_counter

	public static function check_counter( $args ) {

		// terms are looked up and counted in the language that was asked for
		$restore = HUSKY_AGENT_FRONT::switch_language( self::lang_of( $args ) );

		try {
			return self::check_counter_in_language( $args );
		} finally {
			if ( $restore ) {
				call_user_func( $restore );
			}
		}
	}

	private static function check_counter_in_language( $args ) {

		global $wpdb;

		$big = self::too_big();
		if ( $big ) {
			return $big;
		}

		$tax = sanitize_key( (string) $args['taxonomy'] );
		// HUSKY may use a prefixed slug in the address for taxonomies that clash with WordPress query vars
		$tax        = woof()->uncheck_slug( $tax );
		$taxonomies = woof()->get_taxonomies();

		if ( ! isset( $taxonomies[ $tax ] ) ) {
			return new WP_Error( 'bad_argument', 'Unknown product taxonomy "' . $tax . '". Call ' . HUSKY_AGENT_TOOLS::PREFIX . 'list_taxonomies for the list.' );
		}

		$raw  = (string) $args['term'];
		// a slug first: attribute terms such as "2" or "16" have numeric slugs
		$term = get_term_by( 'slug', sanitize_title( $raw ), $tax );
		if ( ! $term && ctype_digit( $raw ) ) {
			$term = get_term( intval( $raw ), $tax );
		}

		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'bad_argument', 'No term "' . HUSKY_AGENT_TOOLS::data_text( $raw ) . '" in the taxonomy "' . $tax . '".' );
		}

		$request = self::request_of( $args );
		if ( is_wp_error( $request ) ) {
			return $request;
		}

		$lang     = self::lang_of( $args );
		$settings = woof()->settings;

		$show_count = (bool) intval( get_option( 'woof_show_count', 0 ) );
		$dynamic    = (bool) intval( get_option( 'woof_show_count_dynamic', 0 ) );
		$view       = isset( $settings['tax_type'][ $tax ] ) ? (string) $settings['tax_type'][ $tax ] : 'radio';
		$in_filter  = ! empty( $settings['tax'][ $tax ] );
		$behaviour  = in_array( $view, array( 'radio', 'select', 'select_hierarchy' ), true ) ? 'single' : 'multi';
		$cache_on   = ! empty( $settings['cache_count_data'] );

		// what a click on the term opens: the current request plus this term
		$key           = woof()->check_slug( $tax );
		$clicked       = $request;
		$already       = isset( $clicked[ $key ] ) && '' !== $clicked[ $key ] ? explode( ',', $clicked[ $key ] ) : array();
		$clicked[ $key ] = 'single' === $behaviour ? $term->slug : implode( ',', array_unique( array_merge( $already, array( $term->slug ) ) ) );
		$actual        = HUSKY_AGENT_FRONT::run( $clicked, '', $lang );

		// what the filter prints next to it
		$shown       = null;
		$fresh       = null;
		$shown_how   = '';
		$stored      = intval( $term->count );
		$term_arr    = array(
			'term_id'  => $term->term_id,
			'slug'     => $term->slug,
			'taxonomy' => $tax,
			'name'     => $term->name,
			'count'    => $stored,
			'parent'   => $term->parent,
		);

		if ( ! $show_count ) {
			$shown_how = 'Counters are switched off ("Show count" is No): the filter prints no number next to terms.';
		} elseif ( $dynamic ) {
			$captured = null;
			$capture  = function ( $query_args ) use ( &$captured ) {
				$captured = $query_args;
				return $query_args;
			};
			add_filter( 'woof_dynamic_count_attr', $capture, PHP_INT_MAX );
			$shown = self::as_guest_request( $request, function () use ( $term_arr, $behaviour ) {
				return intval( woof()->dynamic_count( $term_arr, $behaviour, '' ) );
			} );
			remove_filter( 'woof_dynamic_count_attr', $capture, PHP_INT_MAX );
			$shown_how = 'Dynamic recount is on: the number is counted for the current selection.';
			if ( $cache_on && is_array( $captured ) ) {
				// the same count without HUSKY's counter cache
				$captured['fields']        = 'ids';
				$captured['no_found_rows'] = true;
				$fresh                     = self::as_guest_request( $request, function () use ( $captured ) {
					$q = new WP_Query( $captured );
					return intval( $q->post_count );
				} );
			}
		} else {
			$shown     = $stored;
			$shown_how = 'Dynamic recount is off: the number is the stored count of the term (the WordPress term count), the same whatever else is selected.';
		}

		// facts for the reasons
		$tt_id = intval( $term->term_taxonomy_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$with_term = intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID WHERE p.post_type = 'product' AND p.post_status = 'publish' AND tr.term_taxonomy_id = %d", $tt_id ) ) );
		$marks     = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();
		$marked    = function ( $mark ) use ( $wpdb, $tt_id, $marks ) {
			if ( empty( $marks[ $mark ] ) ) {
				return 0;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return intval( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_relationships} v ON v.object_id = p.ID WHERE p.post_type = 'product' AND p.post_status = 'publish' AND tr.term_taxonomy_id = %d AND v.term_taxonomy_id = %d", $tt_id, intval( $marks[ $mark ] ) ) ) );
		};
		$hidden   = $marked( 'exclude-from-catalog' );
		$oos      = $marked( 'outofstock' );
		$children = is_taxonomy_hierarchical( $tax ) ? get_term_children( $term->term_id, $tax ) : array();
		$children = is_array( $children ) ? $children : array();

		$reasons = array();

		if ( null !== $shown && $shown !== $actual['total'] ) {

			if ( null !== $fresh && $fresh !== $shown ) {
				$reasons[] = array(
					'reason'  => 'outdated_counter_cache',
					'explain' => 'HUSKY\'s counter cache holds ' . $shown . ' for this combination, a fresh count gives ' . $fresh . '. The cache is older than the catalog. Clear it with ' . HUSKY_AGENT_TOOLS::PREFIX . 'clear_cache.',
				);
			}

			if ( ! $dynamic ) {
				$other = HUSKY_AGENT_FRONT::conditions( $request );
				$reasons[] = array(
					'reason'  => 'no_dynamic_recount',
					'explain' => 'Counters are static ("Dynamic recount" is off), so the number does not follow ' . ( $other ? 'the other selected filters (' . count( $other ) . ' selected now)' : 'stock, visibility or language rules of the shop query' ) . '. Switching "Dynamic recount" on (Options tab) makes the numbers match what opens.',
				);
				if ( $stored !== $with_term ) {
					$reasons[] = array(
						'reason'  => 'stored_term_count',
						'explain' => 'The stored term count is ' . $stored . ', while ' . $with_term . ' published products carry this term directly. WooCommerce and WordPress keep this number themselves and count by their own rules (for categories and tags WooCommerce counts visible products and includes child terms).',
					);
				}
			}

			if ( $hidden > 0 ) {
				$reasons[] = array(
					'reason'  => 'catalog_visibility',
					'explain' => $hidden . ' product(s) with this term are hidden from the catalog and never open on the shop page.',
				);
			}

			if ( $oos > 0 && 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
				$reasons[] = array(
					'reason'  => 'out_of_stock',
					'explain' => $oos . ' product(s) with this term are out of stock, and WooCommerce is set to hide out of stock items.',
				);
			}

			if ( $children && ! $dynamic ) {
				$reasons[] = array(
					'reason'  => 'parent_without_children',
					'explain' => 'This term has ' . count( $children ) . ' child term(s). A click opens products of the term and of all its children, while a stored count may cover the term alone or the whole branch depending on who keeps it.',
				);
			}

			if ( class_exists( 'SitePress' ) || function_exists( 'pll_current_language' ) ) {
				$reasons[] = array(
					'reason'  => 'language',
					'explain' => 'The shop is multilingual: the result contains only products of the current language (' . ( '' !== $lang ? $lang : 'default' ) . '), a stored term count can include other languages. Check the term in each language with the lang argument.',
				);
			}

			if ( 0 === strpos( $tax, 'pa_' ) ) {
				$reasons[] = array(
					'reason'  => 'variations',
					'explain' => 'This is a product attribute. Products are counted, not variations: a variable product counts once when it carries the term, whatever its variations are, and a variation that is out of stock does not remove its product.',
				);
			}

			if ( 'ajax' === $actual['mode'] && $dynamic ) {
				$reasons[] = array(
					'reason'  => 'two_queries',
					'explain' => 'In AJAX mode the product list and the counters are built by two different queries of HUSKY; they treat catalog visibility differently when the option "Listen catalog visibility" is ' . ( woof()->get_option( 'listen_catalog_visibility' ) ? 'on' : 'off' ) . '.',
				);
			}

			if ( ! $reasons ) {
				$reasons[] = array(
					'reason'  => 'unknown',
					'explain' => 'No known cause matched. Compare ' . HUSKY_AGENT_TOOLS::PREFIX . 'explain_filter for the clicked selection with the settings of the theme and other plugins that change product queries.',
				);
			}
		}

		return array(
			'taxonomy'              => $tax,
			'term'                  => array(
				'id'   => intval( $term->term_id ),
				'slug' => $term->slug,
				'name' => HUSKY_AGENT_TOOLS::data_text( $term->name ),
			),
			'shown_next_to_term'    => $shown,
			'shown_how'             => $shown_how,
			'opens_on_click'        => $actual['total'],
			'match'                 => null === $shown ? null : ( $shown === $actual['total'] ),
			'reasons'               => $reasons,
			'facts'                 => array(
				'taxonomy_is_in_the_filter'      => $in_filter,
				'view_type'                      => $view,
				'show_count'                     => $show_count,
				'dynamic_recount'                => $dynamic,
				'counter_cache_on'               => $cache_on,
				'count_without_cache'            => $fresh,
				'stored_term_count'              => $stored,
				'published_products_with_term'   => $with_term,
				'of_them_hidden_from_catalog'    => $hidden,
				'of_them_out_of_stock'           => $oos,
				'child_terms'                    => count( $children ),
				'storefront_mode'                => $actual['mode'],
				'request_after_click'            => $actual['request'],
			),
		);
	}

	/**
	 * Runs $fn with $request as the visitor's parameters, as a guest.
	 */
	private static function as_guest_request( $request, $fn ) {

		$saved_get = $_GET;     // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$saved_req = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user      = get_current_user_id();

		if ( HUSKY_AGENT_FRONT::conditions( $request ) ) {
			$request[ woof()->get_swoof_search_slug() ] = 1;
		}

		$_GET     = $request;
		$_REQUEST = $request;
		wp_set_current_user( 0 ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Discouraged -- the shop is read as a guest sees it; the user is restored below.
		HUSKY::$mcp_front_query = true;

		try {
			$result = $fn();
		} finally {
			HUSKY::$mcp_front_query = false;
			$_GET                   = $saved_get;
			$_REQUEST               = $saved_req;
			wp_set_current_user( $user ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Discouraged -- restores the user of the request.
			WOOF_REQUEST::del( 'woof_current_recount' );
			WOOF_REQUEST::del( 'woof_dyn_recount_going' );
			wp_reset_postdata();
		}

		return $result;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// health

	public static function health( $args ) {

		global $wpdb;

		$s      = woof()->settings;
		$checks = array();
		$add    = function ( $id, $ok, $title, $explain ) use ( &$checks ) {
			$checks[] = array(
				'id'      => $id,
				'status'  => $ok ? 'ok' : 'attention',
				'title'   => $title,
				'explain' => $explain,
			);
		};

		// 1. "Init plugin on the next site pages only"
		$init_only = isset( $s['init_only_on'] ) ? trim( (string) $s['init_only_on'] ) : '';
		if ( '' === $init_only ) {
			$add( 'init_only_on', true, 'Page restriction ("Init plugin on the next site pages only")', 'Empty: HUSKY starts on every page.' );
		} else {
			$reverse  = ! empty( $s['init_only_on_reverse'] );
			$shop_id  = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;
			$shop_url = $shop_id > 0 ? get_permalink( $shop_id ) : (string) get_post_type_archive_link( 'product' );
			$starts   = self::init_only_matches( $init_only, $reverse, $shop_url );
			$add(
				'init_only_on',
				$starts,
				'Page restriction ("Init plugin on the next site pages only")',
				( $starts ? 'The restriction is filled and still lets the shop page through.' : 'The restriction is filled and does NOT let the shop page through: HUSKY does not start on ' . $shop_url . ', the filter and its shortcodes do not exist there.' ) . ' Mode: ' . ( $reverse ? 'start everywhere except the listed addresses' : 'start only on the listed addresses' ) . '. Lines: ' . count( array_filter( array_map( 'trim', preg_split( '/\R/', $init_only ) ) ) ) . '. Advanced tab > Code.'
			);
		}

		// 2. no influence on the main query
		$no_influence = ! empty( $s['disable_swoof_influence'] );
		$add( 'disable_swoof_influence', ! $no_influence, 'Influence on the main product query', $no_influence ? 'The option that disables HUSKY\'s influence on the main query is ON (Advanced tab > Options): in reload mode the filter does not turn other pages into the product archive. Results can stay unfiltered on pages that are not the shop archive.' : 'HUSKY shapes the main query when a filter is applied (default).' );

		// 3. shop page made by a page builder
		$shop_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;
		$builder = $shop_id > 0 && class_exists( 'HUSKY_AGENT_BUILDERS' ) ? HUSKY_AGENT_BUILDERS::detect_post( $shop_id ) : '';
		$add( 'shop_page_builder', '' === $builder, 'Shop page and page builders', '' === $builder ? 'The shop page is not built by a page builder: WooCommerce draws the product archive itself.' : 'The page set as the shop is built with ' . $builder . '. Such a page is an ordinary page with its own product list, not the WooCommerce archive: the automatic filter and the main query do not apply. The filter and the product list must both be placed on the page ([woof] and [woof_products] or the builder\'s products element).' );

		// 4. caching plugin + AJAX
		$cache_plugins = class_exists( 'HUSKY_AGENT_TOOLS_READ' ) ? HUSKY_AGENT_TOOLS_READ::cache_plugins() : array();
		$ajax          = (bool) intval( get_option( 'woof_try_ajax', 0 ) );
		$add( 'page_cache_ajax', ! ( $cache_plugins && $ajax ), 'Page cache together with AJAX mode', $cache_plugins ? ( 'Caching found: ' . implode( ', ', $cache_plugins ) . '. ' . ( $ajax ? 'AJAX mode is on: a cached page keeps the security token of the filter for as long as the page cache lives; when that is longer than about 12 hours AJAX requests start to fail with "nonce error". Keep the page cache lifetime under 10 hours or exclude the shop pages.' : 'AJAX mode is off, filtered addresses are separate pages; make sure the cache does not ignore the query string or the /' . woof()->get_swoof_search_slug() . '/ part of the address.' ) ) : 'No page caching plugin detected.' );

		// 5. persistent object cache
		$ext_cache = (bool) wp_using_ext_object_cache();
		$add( 'object_cache', true, 'Persistent object cache', $ext_cache ? 'A persistent object cache is in use. HUSKY settings are read through it; after settings are changed outside of WordPress (a database import) flush the object cache.' : 'No persistent object cache.' );

		// 6. HUSKY's own caches
		$table = HUSKY::$query_cache_table;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows     = $exists ? intval( $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) ) : 0;
		$cache_on = ! empty( $s['cache_count_data'] );
		$auto     = isset( $s['cache_count_data_auto_clean'] ) ? (string) $s['cache_count_data_auto_clean'] : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$latest = $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation')" );
		$add(
			'counter_cache',
			! ( $cache_on && $rows > 0 && '' === $auto ),
			'HUSKY counter cache',
			$cache_on ? ( 'The counter cache is on and holds ' . $rows . ' stored counts. Rows have no age of their own: they live until the cache is cleared' . ( '' !== $auto ? ' (automatic cleaning: ' . $auto . ')' : ' and automatic cleaning is off, so numbers next to terms go stale after products change' ) . '. The catalog was last changed ' . ( $latest ? $latest . ' GMT' : 'never' ) . '.' ) : 'The counter cache is off: numbers next to terms are counted on every page view.' . ( $rows > 0 ? ' The table still holds ' . $rows . ' old rows.' : '' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$term_caches = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_woof\_terms\_cache\_%'" ) );
		$terms_on    = isset( $s['cache_terms'] ) && 1 === intval( $s['cache_terms'] );
		$add( 'terms_cache', ! ( $terms_on && $term_caches > 0 ), 'HUSKY terms cache', $terms_on ? 'Cached term lists are on, ' . $term_caches . ' stored. New or renamed terms appear in the filter only after the cache is cleared.' : 'The terms cache is off.' );

		// 7. Turbo mode
		$turbo = isset( $s['woof_turbo_mode']['enable'] ) && intval( $s['woof_turbo_mode']['enable'] );
		if ( $turbo ) {
			$dir   = trailingslashit( wp_upload_dir()['basedir'] ) . 'uploads_woof_turbo_mode';
			$files = is_dir( $dir ) ? glob( $dir . '/*.json' ) : array();
			$mtime = $files ? max( array_map( 'filemtime', $files ) ) : 0;
			$stale = $mtime && $latest && $mtime < strtotime( $latest . ' GMT' );
			$add( 'turbo_mode', $files && ! $stale, 'Turbo mode data', ! $files ? 'Turbo mode is on but its data file does not exist yet: the filter has nothing to search in. Generate it on Advanced > Turbo mode.' : ( 'Turbo mode is on. Its data file was written ' . gmdate( 'Y-m-d H:i:s', $mtime ) . ' GMT, the catalog was last changed ' . $latest . ' GMT.' . ( $stale ? ' The file is OLDER than the catalog: new products, prices and stock are not in it until it is updated.' : '' ) . ' Turbo mode also forces "Show count", "Dynamic recount" and "Hide empty terms" off.' ) );
		} else {
			$add( 'turbo_mode', true, 'Turbo mode data', 'Turbo mode is off.' );
		}

		// 8. multilingual: terms without a translation
		if ( class_exists( 'SitePress' ) || function_exists( 'pll_languages_list' ) ) {
			$missing = self::untranslated_terms();
			$add( 'translations', 0 === $missing['count'], 'Translations of filter terms', 0 === $missing['count'] ? 'Every term of the taxonomies used in the filter has a translation in every language.' : $missing['count'] . ' term(s) of the filter taxonomies have no translation in at least one language, so they do not appear in the filter there. Examples: ' . implode( ', ', $missing['examples'] ) . '.' );
		} else {
			$add( 'translations', true, 'Translations of filter terms', 'The shop is not multilingual (no WPML or Polylang).' );
		}

		// 9. versions and unfinished updates
		$first = intval( get_option( 'woof_first_init', 0 ) );
		$add( 'install_state', 1 === $first, 'Plugin data', 1 === $first ? 'The first setup of the plugin is complete. Plugin version ' . WOOF_VERSION . '; HUSKY keeps no separate database version, so there is nothing that can lag behind the code.' : 'The first setup of the plugin has not run yet (it runs on the first page view after activation).' );
		$add( 'cache_table', (bool) $exists, 'Counter cache table', $exists ? 'The table ' . $table . ' exists.' : 'The table ' . $table . ' does not exist. It is created when the settings page is opened; with the counter cache on, counters are recounted every time until then.' );

		// 10. counters need "Show count"
		$show    = (bool) intval( get_option( 'woof_show_count', 0 ) );
		$dynamic = (bool) intval( get_option( 'woof_show_count_dynamic', 0 ) );
		$hide    = (bool) intval( get_option( 'woof_hide_dynamic_empty_pos', 0 ) );
		$add( 'counters', ! ( ( $dynamic || $hide ) && ! $show ), 'Counters', 'Show count: ' . ( $show ? 'yes' : 'no' ) . ', dynamic recount: ' . ( $dynamic ? 'yes' : 'no' ) . ', hide empty terms: ' . ( $hide ? 'yes' : 'no' ) . '.' . ( ( $dynamic || $hide ) && ! $show ? ' "Dynamic recount" and "Hide empty terms" work only together with "Show count".' : '' ) );

		// 11. nothing is in the filter
		$in_filter = isset( $s['tax'] ) && is_array( $s['tax'] ) ? count( array_filter( $s['tax'] ) ) : 0;
		$add( 'structure', $in_filter > 0, 'Filter structure', $in_filter > 0 ? $in_filter . ' taxonomies are switched on in the filter.' : 'No taxonomy is switched on in the filter (Structure tab): the form shows only the non-taxonomy elements that are enabled.' );

		$attention = count( array_filter( $checks, function ( $c ) {
			return 'attention' === $c['status'];
		} ) );

		return array(
			'attention' => $attention,
			'checks'    => $checks,
		);
	}

	/**
	 * The same matching HUSKY::is_should_init() does, for one address.
	 */
	private static function init_only_matches( $init_only, $reverse, $url ) {

		$remove = array( 'https://', 'http://', '/' );
		$mask   = str_replace( $remove, '', trim( stripcslashes( $url ), ' /' ) );
		$init   = $reverse ? true : false;

		foreach ( explode( PHP_EOL, trim( $init_only ) ) as $pattern ) {

			$pattern  = str_replace( $remove, '', trim( stripcslashes( $pattern ), ' /' ) );
			$use_mask = true;

			if ( 0 === stripos( $pattern, '#' ) ) {
				$pattern  = trim( ltrim( $pattern, '#' ) );
				$use_mask = false;
			}

			if ( '' === $pattern ) {
				continue;
			}

			if ( $use_mask ) {
				$hit = (bool) @preg_match( '/(.+)?' . trim( $pattern ) . '(.+)?/', $mask ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an owner's pattern may be an invalid expression
			} else {
				$hit = ( explode( '?', $mask )[0] === $pattern );
			}

			if ( $hit ) {
				return ! $reverse;
			}
		}

		return $init;
	}

	private static function untranslated_terms() {

		$out   = array(
			'count'    => 0,
			'examples' => array(),
		);
		$taxes = isset( woof()->settings['tax'] ) && is_array( woof()->settings['tax'] ) ? array_keys( array_filter( woof()->settings['tax'] ) ) : array();

		if ( class_exists( 'SitePress' ) ) {
			$langs = array_keys( (array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) ) );
			foreach ( $taxes as $tax ) {
				if ( ! apply_filters( 'wpml_is_translated_taxonomy', false, $tax ) ) {
					continue;
				}
				$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 300 ) );
				foreach ( (array) $terms as $t ) {
					if ( ! is_object( $t ) ) {
						continue;
					}
					foreach ( $langs as $lang ) {
						if ( ! apply_filters( 'wpml_object_id', $t->term_id, $tax, false, $lang ) ) {
							++$out['count'];
							if ( count( $out['examples'] ) < 5 ) {
								$out['examples'][] = HUSKY_AGENT_TOOLS::data_text( $t->name ) . ' (' . $tax . ', no ' . $lang . ')';
							}
							break;
						}
					}
				}
			}
		} elseif ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_term' ) && function_exists( 'pll_is_translated_taxonomy' ) ) {
			$langs = (array) pll_languages_list();
			foreach ( $taxes as $tax ) {
				if ( ! pll_is_translated_taxonomy( $tax ) ) {
					continue;
				}
				$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'number' => 300, 'lang' => '' ) );
				foreach ( (array) $terms as $t ) {
					if ( ! is_object( $t ) ) {
						continue;
					}
					foreach ( $langs as $lang ) {
						if ( ! pll_get_term( $t->term_id, $lang ) ) {
							++$out['count'];
							if ( count( $out['examples'] ) < 5 ) {
								$out['examples'][] = HUSKY_AGENT_TOOLS::data_text( $t->name ) . ' (' . $tax . ', no ' . $lang . ')';
							}
							break;
						}
					}
				}
			}
		}

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// log_tail

	public static function log_tail( $args ) {

		$want = isset( $args['lines'] ) ? max( 1, min( 100, intval( $args['lines'] ) ) ) : 30;

		// where PHP writes errors on this site
		$file = '';
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			$file = is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
		}
		if ( '' === $file ) {
			$ini = (string) ini_get( 'error_log' );
			if ( '' !== $ini && 'syslog' !== $ini && 0 !== strpos( $ini, '/proc/' ) && 0 !== strpos( $ini, '/dev/' ) && 0 !== strpos( $ini, 'php://' ) ) {
				$file = $ini;
			}
		}

		if ( '' === $file ) {
			return array(
				'available' => false,
				'message'   => 'PHP error logging to a file is switched off on this site (WP_DEBUG_LOG is not set and PHP has no readable error log file). The owner can switch it on in wp-config.php with define( \'WP_DEBUG_LOG\', true ).',
				'lines'     => array(),
			);
		}

		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return array(
				'available' => false,
				'message'   => 'The PHP error log is set up but the file does not exist yet or cannot be read. No errors may have been written so far.',
				'lines'     => array(),
			);
		}

		// only the end of the file is read, whatever its size
		$size  = filesize( $file );
		$chunk = 512 * 1024;
		$fh    = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return array(
				'available' => false,
				'message'   => 'The PHP error log cannot be opened.',
				'lines'     => array(),
			);
		}
		if ( $size > $chunk ) {
			fseek( $fh, -$chunk, SEEK_END );
			fgets( $fh ); // drop the cut line
		}
		$data = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$needle = basename( untrailingslashit( WOOF_PATH ) );
		$found  = array();

		foreach ( preg_split( '/\R/', (string) $data ) as $line ) {
			if ( '' !== $line && false !== strpos( $line, '/plugins/' . $needle . '/' ) ) {
				// absolute server paths are of no use to the agent
				$found[] = substr( str_replace( array( ABSPATH, WP_CONTENT_DIR ), array( '', 'wp-content' ), $line ), 0, 1000 );
			}
		}

		$found = array_slice( $found, -$want );

		return array(
			'available' => true,
			'message'   => $found ? count( $found ) . ' line(s) that mention the HUSKY plugin folder, the newest last.' : 'The log has no lines that mention the HUSKY plugin folder' . ( $size > $chunk ? ' in its last 512 KB' : '' ) . '.',
			'lines'     => $found,
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// clear_cache

	public static function clear_cache( $args ) {
		$done = self::do_clear_cache();
		$done['_log'] = array(
			'summary' => 'HUSKY caches cleared: ' . $done['counter_rows_removed'] . ' counter rows, ' . $done['term_lists_removed'] . ' term lists, price range.',
		);
		return $done;
	}

	/**
	 * Clears HUSKY's own caches and nothing else. Also used after the agent
	 * writes settings.
	 */
	public static function do_clear_cache() {

		global $wpdb;

		$table = HUSKY::$query_cache_table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		$rows   = 0;

		if ( $exists ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$rows = intval( $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) );
			woof()->cache_count_data_clear();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_woof\_terms\_cache\_%'" );
		foreach ( (array) $names as $name ) {
			delete_transient( str_replace( '_transient_', '', $name ) );
		}

		woof()->woof_price_transient_clear();

		return array(
			'cleared'              => true,
			'counter_rows_removed' => $rows,
			'term_lists_removed'   => count( (array) $names ),
			'price_range'          => 'cleared',
			'not_touched'          => 'Caches of other plugins, the theme, the server and the browser. Turbo mode data and the search index of the text search are files and are updated on their own screens.',
		);
	}
}

HUSKY_AGENT_TOOLS::add_provider( 'HUSKY_AGENT_TOOLS_DIAG' );
