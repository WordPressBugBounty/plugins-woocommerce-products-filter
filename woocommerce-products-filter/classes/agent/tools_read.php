<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Reading tools of the administrator agent connection: what shop this is,
 * what its products and taxonomies are, how HUSKY is set up and where the
 * filter is placed. Nothing here writes.
 *
 * Read are only HUSKY settings, facts about products and taxonomies and what
 * the tool descriptions list. No orders, no customers, no arbitrary options,
 * files or SQL.
 */
final class HUSKY_AGENT_TOOLS_READ {

	const SERVICE_TAXONOMIES = array( 'product_visibility', 'pos_product_visibility', 'product_type', 'product_shipping_class' );

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		return array(
			$p . 'describe_shop'   => array(
				'title'       => 'Describe the shop',
				'description' => 'Returns what this shop is: versions of WordPress, WooCommerce, HUSKY and PHP; the theme (block or classic, child theme); page builders found; languages (WPML or Polylang); caching; permalink structure; product numbers (published, by type, variations, out of stock, hidden from the catalog); code snippet plugins; whether code editing is forbidden on the site; whether the public MCP server is on. Call it once at the start of a session.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'describe_shop' ),
			),
			$p . 'list_taxonomies' => array(
				'title'       => 'List product taxonomies',
				'description' => 'Returns every product taxonomy and attribute: slug, name, number of terms, number of products, hierarchical or not, whether it is in the filter now and with which view. Service taxonomies of WooCommerce are marked.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'list_taxonomies' ),
			),
			$p . 'list_terms'      => array(
				'title'       => 'List terms of a taxonomy',
				'description' => 'Returns the terms of one product taxonomy with product counts, page by page (100 per page at most).',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'taxonomy' => array(
							'type'        => 'string',
							'maxLength'   => 64,
							'description' => 'Taxonomy slug from ' . $p . 'list_taxonomies.',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
						'search'   => array(
							'type'        => 'string',
							'maxLength'   => 100,
							'description' => 'Part of a term name.',
						),
					),
					'required'             => array( 'taxonomy' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'list_terms' ),
			),
			$p . 'list_meta_keys'  => array(
				'title'       => 'List product meta fields',
				'description' => 'Returns meta fields of products that could be used in the filter through the Meta Data extension: key, how many products have it, example values, whether the values look numeric. 50 keys per page, the most used first.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'page'             => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'include_internal' => array(
							'type'        => 'boolean',
							'description' => 'Also list keys that start with an underscore (internal fields of WooCommerce such as _weight or _sku).',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'list_meta_keys' ),
			),
			$p . 'get_settings'    => array(
				'title'       => 'Read HUSKY settings',
				'description' => 'Returns the current HUSKY settings by the settings schema: for each key the value, the type, the allowed values, the label and the tab where the owner finds it in the admin, and whether this connection may change it; with details also the default and a description. A separate block gives the filter structure: which elements are on, in which order, with which view and labels. Without arguments it returns an overview; ask for one section (a tab id, "structure", "options") or for single keys rather than for everything.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'section' => array(
							'type'        => 'string',
							'maxLength'   => 40,
							'description' => '"overview" (default: the filter structure, the Options tab and how many settings each tab has), "structure", "options", a tab id as returned in "tabs" (for example tabs-3), or "all".',
						),
						'details' => array(
							'type'        => 'boolean',
							'description' => 'Add the default, the description and the labels of the allowed values to every setting. Off by default to keep the answer short; single keys always come with details.',
						),
						'keys'    => array(
							'type'        => 'array',
							'maxItems'    => 50,
							'items'       => array(
								'type'      => 'string',
								'maxLength' => 120,
							),
							'description' => 'Only these keys, as named in the schema (for example per_page or by_price.show).',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'get_settings' ),
			),
			$p . 'list_extensions' => array(
				'title'       => 'List HUSKY extensions',
				'description' => 'Returns the extensions of HUSKY (the ext folder): which are on and what each one does.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'list_extensions' ),
			),
			$p . 'list_placements' => array(
				'title'       => 'Where the filter is placed',
				'description' => 'Returns where the filter is shown now and where it can go: the sidebars of the theme with their widgets and where a HUSKY widget already stands; pages and posts with HUSKY shortcodes or the filter block; whether the automatic filter on the shop page is on; which page is the shop; for a block theme the templates of the product catalog and whether the owner changed them; pages built with a page builder, which builder and which element shows products there; page builder templates for the shop and product archives.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'list_placements' ),
			),
			$p . 'get_shortcodes'  => array(
				'title'       => 'Reference of HUSKY shortcodes',
				'description' => 'Reference of the plugin shortcodes. Without arguments: the list of tags with one line about each and the names of their attributes. With a tag: its attributes with defaults, allowed values and an example.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'shortcode' => array(
							'type'        => 'string',
							'maxLength'   => 60,
							'description' => 'One tag, for example woof or woof_products. Omit for the whole list.',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'get_shortcodes' ),
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// describe_shop

	public static function cache_plugins() {

		$found = array();
		$known = array(
			'WP Rocket'               => defined( 'WP_ROCKET_VERSION' ),
			'W3 Total Cache'          => defined( 'W3TC' ),
			'WP Super Cache'          => function_exists( 'wp_cache_clear_cache' ) || defined( 'WPCACHEHOME' ),
			'LiteSpeed Cache'         => defined( 'LSCWP_V' ),
			'WP Fastest Cache'        => class_exists( 'WpFastestCache', false ),
			'SiteGround Optimizer'    => defined( 'SiteGround_Optimizer\VERSION' ) || class_exists( 'SiteGround_Optimizer\Supercacher\Supercacher', false ),
			'Cache Enabler'           => defined( 'CACHE_ENABLER_VERSION' ),
			'Hummingbird'             => defined( 'WPHB_VERSION' ),
			'Breeze'                  => defined( 'BREEZE_VERSION' ),
			'WP-Optimize'             => defined( 'WPO_VERSION' ),
			'Autoptimize'             => defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ),
			'FlyingPress'             => defined( 'FLYING_PRESS_VERSION' ),
			'Swift Performance'       => defined( 'SWIFT_PERFORMANCE_VER' ) || class_exists( 'Swift_Performance', false ) || class_exists( 'Swift_Performance_Lite', false ),
			'Surge'                   => function_exists( 'Surge\config' ),
			'WP_CACHE (advanced-cache.php)' => defined( 'WP_CACHE' ) && WP_CACHE,
		);

		foreach ( $known as $name => $on ) {
			if ( $on ) {
				$found[] = $name;
			}
		}

		// the drop-in alone says little when a named plugin is already listed
		if ( count( $found ) > 1 ) {
			$found = array_values( array_diff( $found, array( 'WP_CACHE (advanced-cache.php)' ) ) );
		}

		return $found;
	}

	private static function languages() {

		if ( class_exists( 'SitePress' ) ) {
			$langs = (array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) );
			return array(
				'plugin'    => 'WPML',
				'default'   => (string) apply_filters( 'wpml_default_language', '' ),
				'languages' => array_values( array_map( 'strval', array_keys( $langs ) ) ),
			);
		}

		if ( function_exists( 'pll_languages_list' ) ) {
			return array(
				'plugin'    => 'Polylang',
				'default'   => function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '',
				'languages' => array_values( array_map( 'strval', (array) pll_languages_list() ) ),
			);
		}

		return array(
			'plugin'    => '',
			'default'   => '',
			'languages' => array(),
		);
	}

	public static function code_editing() {

		$forbidden = array();
		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			$forbidden[] = 'DISALLOW_FILE_EDIT';
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$forbidden[] = 'DISALLOW_FILE_MODS';
		}

		return array(
			'forbidden' => (bool) $forbidden,
			'by'        => $forbidden,
		);
	}

	public static function describe_shop( $args ) {

		global $wpdb;

		$theme  = wp_get_theme();
		$parent = $theme->parent();
		$block  = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		// products by type, out of stock, hidden
		$types = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT t.slug, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type' INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE p.post_type = 'product' AND p.post_status = 'publish' GROUP BY t.slug" );
		foreach ( (array) $rows as $r ) {
			$types[ $r->slug ] = intval( $r->n );
		}

		$snippets = class_exists( 'HUSKY_AGENT_SNIPPETS' ) ? HUSKY_AGENT_SNIPPETS::describe() : array(
			'plugin'    => '',
			'supported' => false,
			'note'      => 'Code snippets are not available in this version of the connection.',
		);

		return array(
			'versions'      => array(
				'wordpress'   => get_bloginfo( 'version' ),
				'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'husky'       => WOOF_VERSION,
				'php'         => PHP_VERSION,
			),
			'site'          => array(
				'url'      => home_url( '/' ),
				'language' => get_locale(),
				'https'    => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			),
			'theme'         => array(
				'name'         => $theme->get( 'Name' ),
				'version'      => $theme->get( 'Version' ),
				'folder'       => $theme->get_stylesheet(),
				'kind'         => $block ? 'block theme (site editor, templates)' : 'classic theme (widgets, PHP templates)',
				'is_block'     => (bool) $block,
				'child_theme'  => $parent ? true : false,
				'parent'       => $parent ? $parent->get( 'Name' ) : '',
				'child_folder' => $parent ? 'wp-content/themes/' . $theme->get_stylesheet() : '',
			),
			'page_builders' => HUSKY_AGENT_BUILDERS::installed(),
			'multilingual'  => self::languages(),
			'cache'         => array(
				'plugins'                 => self::cache_plugins(),
				'persistent_object_cache' => (bool) wp_using_ext_object_cache(),
			),
			'permalinks'    => array(
				'structure' => (string) get_option( 'permalink_structure' ),
				'plain'     => '' === (string) get_option( 'permalink_structure' ),
			),
			'products'      => array(
				'published'           => intval( wp_count_posts( 'product' )->publish ),
				'by_type'             => $types,
				'variations'          => intval( wp_count_posts( 'product_variation' )->publish ),
				'out_of_stock'        => HUSKY_AGENT_FRONT::count_marked( 'outofstock' ),
				'hidden_from_catalog' => HUSKY_AGENT_FRONT::count_marked( 'exclude-from-catalog' ),
				'featured'            => HUSKY_AGENT_FRONT::count_marked( 'featured' ),
				'hide_out_of_stock'   => 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ),
				'per_page_on_shop'    => woof()->get_shop_per_page(),
			),
			'filter'        => array(
				'storefront_mode'        => HUSKY_AGENT_FRONT::mode(),
				'auto_filter_on_shop'    => intval( get_option( 'woof_set_automatically', 0 ) ),
				'settings_revision'      => HUSKY_AGENT_SERVER::settings_revision(),
				'public_mcp_server_on'   => HUSKY_MCP::enabled(),
			),
			'code_snippets' => $snippets,
			'code_editing'  => self::code_editing(),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// taxonomies and terms

	/**
	 * Product taxonomies an agent may read: what HUSKY itself offers.
	 */
	public static function taxonomies() {
		return woof()->get_taxonomies();
	}

	public static function list_taxonomies( $args ) {

		global $wpdb;

		$s   = woof()->settings;
		$out = array();

		// products per taxonomy in one query
		$counts = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT tt.taxonomy, COUNT(DISTINCT tr.object_id) AS n FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'product' AND p.post_status = 'publish' GROUP BY tt.taxonomy" );
		foreach ( (array) $rows as $r ) {
			$counts[ $r->taxonomy ] = intval( $r->n );
		}

		foreach ( self::taxonomies() as $slug => $tax ) {
			$terms = wp_count_terms( array( 'taxonomy' => $slug, 'hide_empty' => false ) );
			$out[] = array(
				'slug'         => $slug,
				'name'         => HUSKY_AGENT_TOOLS::data_text( $tax->labels->name ),
				'kind'         => 0 === strpos( $slug, 'pa_' ) ? 'attribute' : 'taxonomy',
				'hierarchical' => (bool) $tax->hierarchical,
				'terms'        => is_wp_error( $terms ) ? 0 : intval( $terms ),
				'products'     => isset( $counts[ $slug ] ) ? $counts[ $slug ] : 0,
				'in_filter'    => ! empty( $s['tax'][ $slug ] ),
				'view'         => isset( $s['tax_type'][ $slug ] ) ? (string) $s['tax_type'][ $slug ] : '',
				'service'      => in_array( $slug, self::SERVICE_TAXONOMIES, true ),
			);
		}

		return array(
			'taxonomies' => $out,
			'count'      => count( $out ),
			'note'       => 'Service taxonomies belong to WooCommerce itself (product visibility marks). "view" is the element type the filter uses for the taxonomy.',
		);
	}

	public static function list_terms( $args ) {

		$tax = sanitize_key( (string) $args['taxonomy'] );

		if ( ! isset( self::taxonomies()[ $tax ] ) ) {
			return new WP_Error( 'bad_argument', 'Unknown product taxonomy "' . $tax . '". Call ' . HUSKY_AGENT_TOOLS::PREFIX . 'list_taxonomies for the list.' );
		}

		$page     = isset( $args['page'] ) ? max( 1, intval( $args['page'] ) ) : 1;
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 100, intval( $args['per_page'] ) ) ) : 50;
		$query    = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
		);
		$count    = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
		);

		if ( ! empty( $args['search'] ) ) {
			$query['search'] = sanitize_text_field( $args['search'] );
			$count['search'] = $query['search'];
		}

		$total = wp_count_terms( $count );
		$total = is_wp_error( $total ) ? 0 : intval( $total );
		$terms = get_terms( $query );
		$out   = array();

		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$out[] = array(
				'id'     => intval( $t->term_id ),
				'slug'   => $t->slug,
				'name'   => HUSKY_AGENT_TOOLS::data_text( $t->name ),
				'parent' => intval( $t->parent ),
				'count'  => intval( $t->count ),
			);
		}

		return array(
			'taxonomy' => $tax,
			'terms'    => $out,
			'page'     => $page,
			'per_page' => $per_page,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $per_page ),
			'note'     => '"count" is the stored term count kept by WordPress and WooCommerce. Term names are shop data.',
		);
	}

	public static function list_meta_keys( $args ) {

		global $wpdb;

		$page     = isset( $args['page'] ) ? max( 1, intval( $args['page'] ) ) : 1;
		$internal = ! empty( $args['include_internal'] );
		$per_page = 50;
		$where    = $internal ? '' : "AND pm.meta_key NOT LIKE '\\_%'";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_key, COUNT(DISTINCT pm.post_id) AS n FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' AND p.post_status = 'publish' WHERE 1=1 {$where} GROUP BY pm.meta_key ORDER BY n DESC, pm.meta_key ASC LIMIT %d OFFSET %d",
				$per_page + 1,
				( $page - 1 ) * $per_page
			)
		);
		// phpcs:enable

		$rows = is_array( $rows ) ? $rows : array();
		$more = count( $rows ) > $per_page;
		$rows = array_slice( $rows, 0, $per_page );
		$out  = array();

		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$values  = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT LEFT(pm.meta_value, 80) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' AND p.post_status = 'publish' WHERE pm.meta_key = %s AND pm.meta_value <> '' LIMIT 5", $r->meta_key ) );
			$values  = is_array( $values ) ? $values : array();
			$numeric = $values && count( array_filter( $values, 'is_numeric' ) ) === count( $values );
			$serial  = $values && count( array_filter( $values, 'is_serialized' ) ) > 0;
			$out[]   = array(
				'key'           => $r->meta_key,
				'products'      => intval( $r->n ),
				'examples'      => array_map( array( 'HUSKY_AGENT_TOOLS', 'data_text' ), $values ),
				'looks_numeric' => $numeric,
				'serialized'    => $serial,
				'internal'      => 0 === strpos( $r->meta_key, '_' ),
			);
		}

		$in_filter = isset( woof()->settings['meta_filter'] ) && is_array( woof()->settings['meta_filter'] ) ? array_keys( woof()->settings['meta_filter'] ) : array();

		return array(
			'meta_filter_extension_on' => (bool) WOOF_EXT::is_ext_a( 'meta_filter' ),
			'already_in_filter'        => array_values( array_filter( $in_filter, function ( $k ) { return is_string( $k ) && 0 !== strpos( $k, '__' ); } ) ),
			'meta_keys'                => $out,
			'page'                     => $page,
			'has_more'                 => $more,
			'note'                     => 'Example values are shop data. Serialized values cannot be filtered. Keys starting with an underscore are internal fields of WooCommerce and other plugins.',
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// settings and extensions

	public static function get_settings( $args ) {

		$section = isset( $args['section'] ) ? sanitize_text_field( $args['section'] ) : 'overview';
		$details = ! empty( $args['details'] );
		$keys    = isset( $args['keys'] ) && is_array( $args['keys'] ) ? array_values( array_filter( $args['keys'], 'is_string' ) ) : array();

		$out = array(
			'revision' => HUSKY_AGENT_SERVER::settings_revision(),
			'tabs'     => HUSKY_AGENT_SCHEMA::tabs(),
		);

		if ( $keys ) {
			$out['settings'] = HUSKY_AGENT_SCHEMA::describe( array( 'keys' => $keys ) );
			return $out;
		}

		if ( 'structure' === $section ) {
			$out['structure'] = HUSKY_AGENT_SCHEMA::structure();
			return $out;
		}

		if ( 'overview' === $section || '' === $section ) {
			$out['structure']        = HUSKY_AGENT_SCHEMA::structure();
			$out['settings']         = HUSKY_AGENT_SCHEMA::describe(
				array(
					'section' => 'options',
					'details' => $details,
				)
			);
			$out['settings_per_tab'] = HUSKY_AGENT_SCHEMA::counts();
			$out['note']             = 'This is an overview: the filter structure and the Options tab. settings_per_tab says how many more settings each tab has; ask for a tab by its id.';
			return $out;
		}

		if ( 'all' === $section ) {
			$out['structure'] = HUSKY_AGENT_SCHEMA::structure();
			$out['settings']  = HUSKY_AGENT_SCHEMA::describe( array( 'details' => $details ) );
		} else {
			$known = array_merge( array( 'options' ), array_keys( HUSKY_AGENT_SCHEMA::tabs() ) );
			if ( ! in_array( $section, $known, true ) ) {
				return new WP_Error( 'bad_argument', 'Unknown section "' . $section . '". Use overview, structure, options, all or a tab id: ' . implode( ', ', array_keys( HUSKY_AGENT_SCHEMA::tabs() ) ) . '.' );
			}
			$out['settings'] = HUSKY_AGENT_SCHEMA::describe(
				array(
					'section' => $section,
					'details' => $details,
				)
			);
		}

		$out['note'] = 'Name settings to the owner by "label" and "tab", never by the key. "writable": false means this connection will not change the key.';

		return $out;
	}

	public static function list_extensions( $args ) {

		$out  = array();
		$dirs = woof()->get_ext_directories();

		foreach ( array( 'default', 'custom' ) as $group ) {
			foreach ( (array) $dirs[ $group ] as $path ) {
				$info  = WOOF_HELPER::parse_ext_data( $path . DIRECTORY_SEPARATOR . 'info.dat' );
				$info  = is_array( $info ) ? $info : array();
				$out[] = array(
					'folder'      => basename( $path ),
					'title'       => isset( $info['title'] ) ? HUSKY_AGENT_TOOLS::data_text( $info['title'] ) : basename( $path ),
					'description' => isset( $info['description'] ) ? HUSKY_AGENT_TOOLS::data_text( $info['description'] ) : '',
					'version'     => isset( $info['version'] ) ? (string) $info['version'] : '',
					'on'          => false !== WOOF_EXT::is_ext_activated( $path ),
					'always_on'   => WOOF_EXT::is_ext_system( $path ),
					'custom'      => 'custom' === $group,
					'docs'        => isset( $info['link'] ) ? esc_url_raw( $info['link'] ) : '',
				);
			}
		}

		return array(
			'extensions' => $out,
			'on'         => count( array_filter( $out, function ( $e ) {
				return $e['on'];
			} ) ),
			'note'       => 'Extensions marked always_on are part of the plugin. The others are switched on the Extensions tab of the HUSKY settings.',
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// placements

	/**
	 * Block templates of the product catalog on a block theme.
	 */
	public static function catalog_templates() {

		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() || ! function_exists( 'get_block_templates' ) ) {
			return array();
		}

		$slugs = self::catalog_template_slugs();
		$out   = array();

		foreach ( get_block_templates( array(), 'wp_template' ) as $t ) {
			if ( ! in_array( $t->slug, $slugs, true ) && 0 !== strpos( $t->slug, 'taxonomy-product_' ) && 0 !== strpos( $t->slug, 'taxonomy-pa_' ) ) {
				continue;
			}
			$out[] = array(
				'id'                   => $t->id,
				'name'                 => HUSKY_AGENT_TOOLS::data_text( $t->title ),
				'slug'                 => $t->slug,
				'comes_from'           => $t->source,
				'changed_by_the_owner' => 'custom' === $t->source,
				'has_filter_block'     => false !== strpos( (string) $t->content, 'wp:husky/filter' ) || (bool) preg_match( '/\[woof[\s\]]/', (string) $t->content ),
				'products_block'       => false !== strpos( (string) $t->content, 'wp:woocommerce/product-collection' ) ? 'Product Collection' : ( false !== strpos( (string) $t->content, 'wp:query' ) ? 'Query Loop' : ( false !== strpos( (string) $t->content, 'wp:woocommerce/legacy-template' ) ? 'Classic template' : '' ) ),
			);
		}

		return $out;
	}

	public static function catalog_template_slugs() {
		return array( 'archive-product', 'taxonomy-product_cat', 'taxonomy-product_tag', 'taxonomy-product_brand', 'taxonomy-product_attribute', 'product-search-results' );
	}

	public static function list_placements( $args ) {

		global $wp_registered_sidebars, $wp_registered_widgets, $wpdb;

		// sidebars and their widgets
		$sidebars = array();
		$assigned = wp_get_sidebars_widgets();

		foreach ( (array) $wp_registered_sidebars as $id => $sb ) {
			$widgets = array();
			foreach ( isset( $assigned[ $id ] ) ? (array) $assigned[ $id ] : array() as $pos => $wid ) {
				$base      = preg_replace( '/-\d+$/', '', (string) $wid );
				$widgets[] = array(
					'position' => $pos,
					'id'       => $wid,
					'type'     => isset( $wp_registered_widgets[ $wid ]['name'] ) ? HUSKY_AGENT_TOOLS::data_text( $wp_registered_widgets[ $wid ]['name'] ) : $base,
					'husky'    => 'woof_widget' === $base,
				);
			}
			$sidebars[] = array(
				'id'           => $id,
				'name'         => HUSKY_AGENT_TOOLS::data_text( $sb['name'] ),
				'widgets'      => $widgets,
				'has_husky'    => (bool) array_filter( $widgets, function ( $w ) {
					return $w['husky'];
				} ),
				'likely_shop'  => (bool) preg_match( '/shop|woo|product|store/i', $id . ' ' . $sb['name'] ),
			);
		}

		// pages and posts with HUSKY shortcodes or the filter block
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts} WHERE post_type IN ('page','post') AND post_status IN ('publish','draft','private','pending','future') AND ( post_content LIKE '%[woof%' OR post_content LIKE '%wp:husky/filter%' ) ORDER BY post_modified DESC LIMIT 100" );
		$content = array();
		foreach ( (array) $rows as $r ) {
			preg_match_all( '/\[(woof[a-z0-9_]*)/', $r->post_content, $m );
			$content[] = array(
				'id'         => intval( $r->ID ),
				'title'      => HUSKY_AGENT_TOOLS::data_text( $r->post_title ),
				'type'       => $r->post_type,
				'status'     => $r->post_status,
				'url'        => get_permalink( $r->ID ),
				'shortcodes' => array_values( array_unique( $m[1] ) ),
				'filter_block' => false !== strpos( $r->post_content, 'wp:husky/filter' ),
				'builder'    => HUSKY_AGENT_BUILDERS::detect_post( $r->ID ),
			);
		}

		// the shop page
		$shop_id = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;
		$auto    = intval( get_option( 'woof_set_automatically', 0 ) );
		$auto_is = array(
			0 => 'off',
			1 => 'on',
			2 => 'on, mobile devices only',
			3 => 'on, desktop only',
		);

		$out = array(
			'theme_kind'          => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? 'block' : 'classic',
			'auto_filter_on_shop' => array(
				'value'   => $auto,
				'meaning' => isset( $auto_is[ $auto ] ) ? $auto_is[ $auto ] : 'off',
				'note'    => 'Setting "Set filter automatically" on the Options tab: the filter is printed above the product list of the shop and category pages.',
			),
			'shop_page'           => array(
				'id'      => $shop_id > 0 ? $shop_id : 0,
				'title'   => $shop_id > 0 ? HUSKY_AGENT_TOOLS::data_text( get_the_title( $shop_id ) ) : '',
				'url'     => $shop_id > 0 ? get_permalink( $shop_id ) : (string) get_post_type_archive_link( 'product' ),
				'builder' => $shop_id > 0 ? HUSKY_AGENT_BUILDERS::detect_post( $shop_id ) : '',
			),
			'sidebars'            => $sidebars,
			'sidebars_note'       => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? 'This is a block theme: it shows no sidebars. Sidebars listed here are kept by WordPress from the previous classic theme and are not printed anywhere: use a template or a page instead of a widget.' : ( $sidebars ? 'Which sidebar the theme shows on the shop page is decided by the theme; "likely_shop" is a guess from the name. Ask the owner when it is not obvious.' : 'The theme registers no sidebars: use a page instead of a widget.' ),
			'content_with_filter' => $content,
			'block_templates'     => self::catalog_templates(),
			'builder_pages'       => self::builder_pages(),
			'builder_templates'   => self::builder_templates(),
			'filter_block'        => array(
				'name'  => 'husky/filter',
				'title' => class_exists( 'HUSKY_FILTER_BLOCK' ) ? 'HUSKY Products Filter' : '',
			),
			'widget'              => array(
				'title' => 'HUSKY - Products Filter Professional for WooCommerce',
			),
		);

		return $out;
	}

	/**
	 * Pages and posts built with a page builder, and what shows products on them.
	 */
	private static function builder_pages() {

		global $wpdb;

		$keys = array();
		foreach ( HUSKY_AGENT_BUILDERS::catalog() as $b ) {
			foreach ( array_keys( $b['meta'] ) as $k ) {
				$keys[] = $k;
			}
		}
		$in = "'" . implode( "','", array_map( 'esc_sql', array_unique( $keys ) ) ) . "'";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key IN ({$in}) AND pm.meta_value <> '' WHERE p.post_type IN ('page','post') AND p.post_status IN ('publish','draft','private') ORDER BY p.post_modified DESC LIMIT 60" );
		$out = array();

		foreach ( (array) $ids as $id ) {
			$key = HUSKY_AGENT_BUILDERS::detect_key( $id );
			if ( '' === $key ) {
				continue;
			}
			$adapter = HUSKY_AGENT_BUILDERS::adapter( $key );
			$row     = array(
				'id'               => intval( $id ),
				'title'            => HUSKY_AGENT_TOOLS::data_text( get_the_title( $id ) ),
				'type'             => get_post_type( $id ),
				'status'           => get_post_status( $id ),
				'url'              => get_permalink( $id ),
				'builder'          => HUSKY_AGENT_BUILDERS::catalog()[ $key ]['name'],
				'builder_key'      => $key,
				'products_shown_by' => '',
				'has_filter'       => false,
			);
			if ( $adapter && method_exists( $adapter, 'summary' ) ) {
				$sum                      = $adapter->summary( intval( $id ) );
				$row['products_shown_by'] = isset( $sum['products'] ) ? $sum['products'] : '';
				$row['has_filter']        = ! empty( $sum['has_filter'] );
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Page builder templates that apply to the shop and product archives
	 * (Elementor Pro Theme Builder).
	 */
	private static function builder_templates() {

		$out = array();

		foreach ( array_keys( HUSKY_AGENT_BUILDERS::catalog() ) as $key ) {
			$adapter = HUSKY_AGENT_BUILDERS::adapter( $key );
			if ( $adapter && method_exists( $adapter, 'theme_templates' ) ) {
				$out = array_merge( $out, (array) $adapter->theme_templates() );
			}
		}

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// shortcodes

	public static function shortcodes_data() {
		static $data = null;
		if ( null === $data ) {
			$file = __DIR__ . '/data/shortcodes.php';
			$data = is_file( $file ) ? (array) include $file : array();
		}
		return $data;
	}

	public static function get_shortcodes( $args ) {

		$data = self::shortcodes_data();
		$one  = isset( $args['shortcode'] ) ? trim( sanitize_key( $args['shortcode'] ) ) : '';

		if ( '' !== $one ) {
			if ( ! isset( $data[ $one ] ) ) {
				return new WP_Error( 'bad_argument', 'Unknown shortcode "' . $one . '". Known: ' . implode( ', ', array_keys( $data ) ) . '.' );
			}
			$data = array( $one => $data[ $one ] );
		}

		foreach ( $data as $tag => $def ) {
			$data[ $tag ]['registered_now'] = shortcode_exists( $tag );
			if ( '' === $one ) {
				// the list is short: the attributes of a tag come when it is asked for by name
				$data[ $tag ] = array(
					'summary'        => isset( $def['summary'] ) ? $def['summary'] : '',
					'extension'      => isset( $def['extension'] ) ? $def['extension'] : '',
					'attributes'     => isset( $def['attributes'] ) && is_array( $def['attributes'] ) ? array_keys( $def['attributes'] ) : array(),
					'registered_now' => $data[ $tag ]['registered_now'],
				);
			}
		}

		return array(
			'shortcodes' => $data,
			'note'       => 'registered_now is false when the extension of a shortcode is switched off. Attribute values with spaces need quotes.',
		);
	}
}

HUSKY_AGENT_TOOLS::add_provider( 'HUSKY_AGENT_TOOLS_READ' );
