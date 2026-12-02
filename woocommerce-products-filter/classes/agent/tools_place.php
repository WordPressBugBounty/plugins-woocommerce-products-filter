<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Placement tools of the administrator agent connection: the agent puts the
 * filter where the owner wants it, and can take it away again.
 *
 * Everything written here lives in the database: a widget in a sidebar, a
 * block in a page, a new draft page, a block in a template of a block theme,
 * a Shortcode element on a page of a page builder. No file is changed, no
 * plugin is installed or activated, no sidebar, menu or theme setting is
 * touched. Every placement has a preview, needs a confirmation (with the name
 * of the page or template when it is published), is written to the activity
 * log and to the placement history, and can be undone: the undo removes only
 * what the agent added.
 *
 * A page built with a page builder is changed only through the adapter of
 * that builder; its content is never written directly.
 */
final class HUSKY_AGENT_TOOLS_PLACE {

	const PREVIEW_TTL    = 900;
	const PREVIEW_PREFIX = 'husky_agent_pplace_';
	const OPT_INDEX      = 'husky_agent_placements';
	const OPT_DATA       = 'husky_agent_placement_';
	const KEEP           = 50;

	const BLOCK = '<!-- wp:husky/filter /-->';

	// where the owner posts a ticket for the developers; the plugin itself sends nothing there
	const SUPPORT_URL      = 'https://pluginus.net/support/forum/woof-woocommerce-products-filter/';
	const SUPPORT_REGISTER = 'https://pluginus.net/site-entrance/?action=register';

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		return array(
			$p . 'suggest_placement'      => array(
				'title'       => 'Suggest where to put the filter',
				'description' => 'Looks at the theme, the sidebars, the shop page and the page builders of this shop and returns two or three fitting ways to place the filter, each with a short explanation and the arguments for ' . $p . 'preview_placement. Before placing anything ask the owner once whether you should place the filter or whether he wants the shortcode to place it himself (' . $p . 'build_shortcode); remember the answer for the session.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'suggest_placement' ),
			),
			$p . 'page_structure'         => array(
				'title'       => 'Structure of a page builder page',
				'description' => 'Returns the structure of a page built with a page builder (sections, columns, containers, widgets) with readable names and ids, so the owner can say where the filter goes. When the builder has no automatic placement it returns the shortcode and the name of the builder element to paste it into.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'page_structure' ),
			),
			$p . 'preview_placement'      => array(
				'title'       => 'Preview a placement of the filter',
				'description' => 'Shows exactly what would change, writing nothing. "where" is one of: "widget" (sidebar, position) - the HUSKY widget in an existing sidebar of a classic theme; "page" (post_id, position: start, end or after_heading with heading) - the filter block in a page or post; "new_page" (title, optional products) - a new draft page with the filter and a product list; "products" is a [woof_products ...] shortcode for that list, for example with taxonomies="product_cat:ID" for a page of one category (give the filter shortcode the same taxonomies value); "template" (template id, position: before_products or after_title) - the filter block in a product catalog template of a block theme; "builder_page" (post_id, target, position) - a Shortcode element on a page of a page builder, target from ' . $p . 'page_structure. For a template the answer has the markup before and after. Show it to the owner, name the page or template, wait for his consent, then call ' . $p . 'apply_placement.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'where'     => array(
							'type' => 'string',
							'enum' => array( 'widget', 'page', 'new_page', 'template', 'builder_page' ),
						),
						'sidebar'   => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
						'post_id'   => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'template'  => array(
							'type'      => 'string',
							'maxLength' => 160,
						),
						'target'    => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'position'  => array(
							'type'        => array( 'string', 'integer' ),
							'description' => 'A number (1 = first) for a sidebar or a builder element; start, end or after_heading for a page; before_products or after_title for a template.',
						),
						'heading'   => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
						'title'     => array(
							'type'      => 'string',
							'maxLength' => 150,
						),
						'shortcode' => array(
							'type'        => 'string',
							'maxLength'   => 400,
							'description' => 'A HUSKY shortcode to place instead of the plain filter, as built by ' . $p . 'build_shortcode. Optional.',
						),
						'products'  => array(
							'type'        => 'string',
							'maxLength'   => 400,
							'description' => 'For new_page only: the [woof_products ...] shortcode of the product list of the page, as built by ' . $p . 'build_shortcode. Optional: without it the page lists all products, 12 per page, redrawn by AJAX.',
						),
					),
					'required'             => array( 'where' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'preview_placement' ),
			),
			$p . 'apply_placement'        => array(
				'title'       => 'Place the filter',
				'description' => 'Carries out a previewed placement after the owner agreed. For a published page or a template, confirm_name must be the name of that page or template exactly as the preview gave it: the owner confirmed that very page. Returns the placement id for an undo.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'preview_id'   => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'confirm_name' => array(
							'type'      => 'string',
							'maxLength' => 300,
						),
					),
					'required'             => array( 'preview_id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'apply_placement' ),
			),
			$p . 'list_placement_history' => array(
				'title'       => 'What the agent placed',
				'description' => 'Returns the placements made through this connection type: when, what, where, and whether it was undone.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'list_history' ),
			),
			$p . 'undo_placement'         => array(
				'title'       => 'Undo a placement',
				'description' => 'Removes what one placement added. Call it first without "confirm": the answer says what would be removed and warns when the page or template was edited after the placement. After the owner agreed call it again with confirm: true.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'placement_id' => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'confirm'      => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'placement_id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'undo_placement' ),
			),
			$p . 'manual_step'            => array(
				'title'       => 'A step for the owner to do by hand',
				'description' => 'The fallback for when something cannot be done automatically: returns ready text for the owner - what to paste, where exactly, how to check that it worked and how to remove it. Use it only when the automatic way is not available (no snippets plugin and the owner does not want one, code editing forbidden, a page builder without automatic placement).',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'what'    => array(
							'type' => 'string',
							'enum' => array( 'shortcode', 'code' ),
						),
						'code'    => array(
							'type'      => 'string',
							'maxLength' => 20000,
						),
						'type'    => array(
							'type' => 'string',
							'enum' => array( 'php', 'css', 'js' ),
						),
						'title'   => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'what' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'manual_step' ),
			),
			$p . 'recommend_plugins'      => array(
				'title'       => 'Plugins of the same author for other tasks',
				'description' => 'For a task HUSKY does not solve (product tables, several currencies, bulk editing of products, tables of posts, a filter for posts, chained drop-downs): returns the plugin of the same developer that does, with one line about it, its page on wordpress.org, how it works together with HUSKY and whether it is already installed on this site. Use it only when the owner really asks about such a task; never bring the subject up yourself. Nothing is installed by this connection.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'task' => array(
							'type'        => 'string',
							'maxLength'   => 300,
							'description' => 'What the owner asked for, in a few English words. Omit for the whole list.',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'recommend_plugins' ),
			),
			$p . 'support_ticket'         => array(
				'title'       => 'A ticket for the developers of the plugin',
				'description' => 'For a wish of the owner that this connection cannot fulfil: a tool refuses, there is no tool or setting for it, his page builder or theme is not supported, HUSKY has no such feature, or something looks like an error of the plugin. Returns a ready ticket (title and text in English, with the versions of this shop added), the address of the support forum of the developers and the steps for the owner. Nothing is sent: the owner signs up on the support site and posts the ticket himself. Look into ' . $p . 'capabilities and ' . $p . 'cases first, and offer it once for one wish.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'kind'   => array(
							'type'        => 'string',
							'enum'        => array( 'feature', 'question', 'problem' ),
							'description' => 'feature - something the plugin or this connection should learn to do (the usual case); question - how to do something; problem - something works wrong.',
						),
						'title'  => array(
							'type'        => 'string',
							'maxLength'   => 120,
							'description' => 'The title of the ticket, in English: what is wanted, in a few words.',
						),
						'wanted' => array(
							'type'        => 'string',
							'maxLength'   => 2000,
							'description' => 'What the owner wants to get, in English, written for a developer who has not seen your conversation: which page or part of the shop, which element of the filter, what the visitor should see or be able to do, with the owner\'s own example.',
						),
						'tried'  => array(
							'type'        => 'string',
							'maxLength'   => 2000,
							'description' => 'What you tried through this connection and what came back: the tools you called and the refusal or the result, in short. Optional.',
						),
						'why'    => array(
							'type'        => 'string',
							'maxLength'   => 1000,
							'description' => 'What it gives the shop: why the owner needs it. Optional.',
						),
					),
					'required'             => array( 'kind', 'title', 'wanted' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'support_ticket' ),
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// helpers

	/**
	 * A HUSKY shortcode to place, checked against the reference; '' means the plain filter.
	 *
	 * @return string|WP_Error
	 */
	private static function clean_shortcode( $code ) {

		$code = trim( (string) $code );

		if ( '' === $code ) {
			return '';
		}

		if ( ! preg_match( '/^\[([a-z_]+)((?:\s+[a-z_]+=(?:"[^"\[\]<>]*"|\'[^\'\[\]<>]*\'|[^\s"\'\[\]<>]+))*)\s*\]$/i', $code, $m ) ) {
			return new WP_Error( 'bad_argument', 'This is not one plain shortcode. Build it with ' . HUSKY_AGENT_TOOLS::PREFIX . 'build_shortcode.' );
		}

		$data = HUSKY_AGENT_TOOLS_READ::shortcodes_data();

		if ( ! isset( $data[ strtolower( $m[1] ) ] ) ) {
			return new WP_Error( 'bad_argument', 'Only shortcodes of HUSKY can be placed: [' . $m[1] . '] is not one.' );
		}

		return $code;
	}

	private static function fragment( $text, $at, $len = 0 ) {
		$from = max( 0, $at - 160 );
		return ( $from > 0 ? '...' : '' ) . substr( $text, $from, 160 + $len + 160 ) . ( $from + 320 + $len < strlen( $text ) ? '...' : '' );
	}

	private static function index() {
		$i = get_option( self::OPT_INDEX, array() );
		return is_array( $i ) ? array_values( $i ) : array();
	}

	private static function save_index( $index ) {
		if ( false === get_option( self::OPT_INDEX, false ) ) {
			add_option( self::OPT_INDEX, $index, '', false );
		} else {
			update_option( self::OPT_INDEX, $index, false );
		}
	}

	/**
	 * Remembers a placement and what is needed to undo it.
	 */
	private static function remember( $row, $undo ) {

		$id         = gmdate( 'Ymd-His' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 6 );
		$row['id']  = $id;
		$row['time'] = time();
		$row['user'] = get_current_user_id();
		$row['undone'] = false;

		add_option( self::OPT_DATA . $id, $undo, '', false );

		$index = self::index();
		array_unshift( $index, $row );

		while ( count( $index ) > self::KEEP ) {
			$old = array_pop( $index );
			delete_option( self::OPT_DATA . $old['id'] );
		}

		self::save_index( $index );

		return $id;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// suggest

	public static function suggest_placement( $args ) {

		$p       = HUSKY_AGENT_TOOLS::PREFIX;
		$places  = HUSKY_AGENT_TOOLS_READ::list_placements( array() );
		$block   = 'block' === $places['theme_kind'];
		$options = array();
		$shop    = $places['shop_page'];

		if ( '' !== $shop['builder'] ) {
			$options[] = array(
				'way'  => 'The shop page is built with ' . $shop['builder'],
				'why'  => 'The page set as the shop is an ordinary page of a page builder. The filter goes on that page next to its product list.',
				'next' => $p . 'page_structure with post_id ' . $shop['id'] . ', then ' . $p . 'preview_placement where=builder_page.',
			);
		}

		if ( $block ) {
			foreach ( $places['block_templates'] as $t ) {
				if ( 'archive-product' === $t['slug'] ) {
					$options[] = array(
						'way'  => 'The filter block in the template "' . $t['name'] . '"',
						'why'  => 'This is a block theme: the shop and category pages are drawn by this template. The filter block above its product list shows the filter on all of them.' . ( $t['has_filter_block'] ? ' The template already has the filter.' : '' ),
						'next' => $p . 'preview_placement {"where":"template","template":"' . $t['id'] . '","position":"before_products"}',
					);
				}
			}
		} else {
			$side = null;
			foreach ( $places['sidebars'] as $s ) {
				if ( $s['likely_shop'] ) {
					$side = $s;
					break;
				}
			}
			if ( null === $side && $places['sidebars'] ) {
				$side = $places['sidebars'][0];
			}
			if ( $side ) {
				$options[] = array(
					'way'  => 'The HUSKY widget in the sidebar "' . $side['name'] . '"',
					'why'  => 'A classic theme: a vertical filter beside the products is the usual place.' . ( $side['has_husky'] ? ' This sidebar already has the HUSKY widget.' : '' ) . ' Whether this sidebar is shown on the shop page is decided by the theme; ask the owner when unsure.',
					'next' => $p . 'preview_placement {"where":"widget","sidebar":"' . $side['id'] . '","position":1}',
				);
			}
		}

		$options[] = array(
			'way'  => 'The automatic filter above the products',
			'why'  => 'A setting of the plugin, nothing is placed: the filter is printed above the product list of the shop and category pages.' . ( $places['auto_filter_on_shop']['value'] ? ' It is on now (' . $places['auto_filter_on_shop']['meaning'] . ').' : '' ) . ( $block ? ' On a block theme it depends on the compatibility hooks of the WooCommerce blocks.' : '' ),
			'next' => $p . 'preview_settings {"changes":[{"key":"woof_set_automatically","value":"1"}]}',
		);

		$options[] = array(
			'way'  => 'A new page with the filter and a product list',
			'why'  => 'For a separate catalog page: created as a draft, the owner publishes it himself.',
			'next' => $p . 'preview_placement {"where":"new_page","title":"Catalog"}',
		);

		return array(
			'options'        => array_slice( $options, 0, 4 ),
			'already_placed' => array(
				'sidebars_with_the_widget' => array_values(
					array_map(
						function ( $s ) {
							return $s['name'];
						},
						array_filter(
							$places['sidebars'],
							function ( $s ) {
								return $s['has_husky'];
							}
						)
					)
				),
				'pages_with_the_filter'    => count( $places['content_with_filter'] ),
				'auto_filter'              => $places['auto_filter_on_shop']['meaning'],
			),
			'first_ask'      => 'Ask the owner whether you should place the filter or whether he prefers to get the shortcode and place it himself (' . $p . 'build_shortcode). Ask once per session.',
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// page builders

	/**
	 * A page or a post the current user may edit.
	 *
	 * @return WP_Post|WP_Error
	 */
	private static function editable_post( $post_id ) {

		$post = get_post( intval( $post_id ) );

		// only pages and posts: no products, orders, templates of other plugins
		if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || 'trash' === $post->post_status ) {
			return new WP_Error( 'bad_argument', 'There is no page or post with the id ' . intval( $post_id ) . '. Only pages and posts can take the filter.' );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'forbidden', 'The user of this connection may not edit this ' . $post->post_type . '.' );
		}

		return $post;
	}

	/**
	 * What to hand over when a builder page cannot be changed automatically.
	 */
	private static function builder_fallback( $key, $why, $shortcode = '' ) {
		$catalog = HUSKY_AGENT_BUILDERS::catalog();
		return array(
			'automatic'  => false,
			'why'        => $why,
			'shortcode'  => '' !== $shortcode ? $shortcode : '[woof]',
			'builder'    => isset( $catalog[ $key ] ) ? $catalog[ $key ]['name'] : '',
			'element'    => isset( $catalog[ $key ] ) ? $catalog[ $key ]['element'] : '',
			'how'        => HUSKY_AGENT_BUILDERS::manual_hint( $key ),
			'note'       => 'Nothing was written. Give the owner the shortcode and tell him which element of his page builder takes it. If he wants this connection to place the filter on such pages by itself, offer him a ticket for the developers: ' . HUSKY_AGENT_TOOLS::PREFIX . 'support_ticket.',
		);
	}

	public static function page_structure( $args ) {

		$post = self::editable_post( $args['post_id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$key = HUSKY_AGENT_BUILDERS::detect_key( $post->ID );

		if ( '' === $key ) {
			return array(
				'builder' => '',
				'note'    => 'This ' . $post->post_type . ' is not built with a page builder. Use ' . HUSKY_AGENT_TOOLS::PREFIX . 'preview_placement with where=page.',
				'title'   => HUSKY_AGENT_TOOLS::data_text( $post->post_title ),
			);
		}

		$adapter = HUSKY_AGENT_BUILDERS::adapter( $key );
		$auto    = HUSKY_AGENT_BUILDERS::automatic( $key );

		if ( true !== $auto ) {
			return self::builder_fallback( $key, $auto );
		}

		$tree = $adapter->structure( $post->ID );
		if ( is_wp_error( $tree ) ) {
			return self::builder_fallback( $key, $tree->get_error_message() );
		}

		$tree['automatic'] = true;
		$tree['page']      = array(
			'id'     => intval( $post->ID ),
			'title'  => HUSKY_AGENT_TOOLS::data_text( $post->post_title ),
			'status' => $post->post_status,
			'url'    => get_permalink( $post->ID ),
		);

		return $tree;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// planning a placement

	/**
	 * Works out a placement without writing anything.
	 *
	 * @return array|WP_Error plan: kind, name, needs_name, summary, details for the preview, data for apply
	 */
	private static function plan( $args ) {

		$where     = (string) $args['where'];
		$shortcode = self::clean_shortcode( isset( $args['shortcode'] ) ? $args['shortcode'] : '' );

		if ( is_wp_error( $shortcode ) ) {
			return $shortcode;
		}

		switch ( $where ) {

			case 'widget':
				return self::plan_widget( $args );

			case 'page':
				return self::plan_page( $args, $shortcode );

			case 'new_page':
				$title = isset( $args['title'] ) ? trim( wp_strip_all_tags( $args['title'] ) ) : '';
				if ( '' === $title ) {
					return new WP_Error( 'bad_argument', 'Give a title for the new page.' );
				}
				if ( ! current_user_can( 'edit_pages' ) ) {
					return new WP_Error( 'forbidden', 'The user of this connection may not create pages.' );
				}
				$filter = '' !== $shortcode ? "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->" : self::BLOCK;

				// the product list of the page: the default one, or the one the agent built for this page
				$list = '[woof_products per_page="12" columns="4" is_ajax="1"]';
				$note = '';
				if ( isset( $args['products'] ) && '' !== trim( (string) $args['products'] ) ) {
					$list = self::clean_shortcode( $args['products'] );
					if ( is_wp_error( $list ) ) {
						return $list;
					}
					if ( ! preg_match( '/^\[woof_products[\s\]]/', $list ) ) {
						return new WP_Error( 'bad_argument', '"products" is the product list of the page: a [woof_products ...] shortcode. Build it with ' . HUSKY_AGENT_TOOLS::PREFIX . 'build_shortcode {"shortcode":"woof_products", ...}.' );
					}
				}

				// a filter limited to some terms needs a list limited to the same terms, and the other way round
				$of = function ( $code ) {
					return preg_match( '/\staxonomies=(?:"([^"]*)"|\'([^\']*)\'|(\S+?))(?=[\s\]])/', (string) $code, $m ) ? trim( $m[1] . ( isset( $m[2] ) ? $m[2] : '' ) . ( isset( $m[3] ) ? $m[3] : '' ) ) : '';
				};
				if ( $of( $shortcode ) !== $of( $list ) ) {
					$note = ' Mind: the filter is limited to "' . $of( $shortcode ) . '" and the product list to "' . $of( $list ) . '" by their taxonomies attributes. They should be the same, or the counts of the filter and the products of the page will not agree.';
				}

				return array(
					'kind'       => 'new_page',
					'name'       => $title,
					'needs_name' => false,
					'summary'    => 'A new draft page "' . $title . '" with the filter and a product list (' . $list . '). It is not visible on the site until the owner publishes it.' . $note,
					'details'    => array( 'content' => $filter . "\n\n<!-- wp:shortcode -->\n" . $list . "\n<!-- /wp:shortcode -->" ),
					'state'      => '',
				);

			case 'template':
				return self::plan_template( $args );

			case 'builder_page':
				return self::plan_builder( $args, $shortcode );
		}

		return new WP_Error( 'bad_argument', 'Unknown place.' );
	}

	private static function plan_widget( $args ) {

		global $wp_registered_sidebars;

		$sidebar = isset( $args['sidebar'] ) ? (string) $args['sidebar'] : '';

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			// WordPress keeps the sidebars of the previous classic theme registered on a block theme, so their
			// widgets can be moved into template parts; the block theme itself never shows them
			$classic = (array) get_theme_mod( 'wp_classic_sidebars', array() );
			if ( empty( $wp_registered_sidebars ) || isset( $classic[ $sidebar ] ) || ! isset( $wp_registered_sidebars[ $sidebar ] ) ) {
				return new WP_Error( 'bad_argument', 'This is a block theme: it shows no sidebars (the ones WordPress lists are kept from the previous theme and are not printed anywhere). Put the filter block into the catalog template instead: where=template.' );
			}
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'forbidden', 'The user of this connection may not manage widgets.' );
		}

		// an existing sidebar only: none is created
		if ( '' === $sidebar || ! isset( $wp_registered_sidebars[ $sidebar ] ) || 'wp_inactive_widgets' === $sidebar ) {
			return new WP_Error( 'bad_argument', 'There is no sidebar "' . HUSKY_AGENT_TOOLS::data_text( $sidebar ) . '". Sidebars of this theme: ' . implode( ', ', array_keys( (array) $wp_registered_sidebars ) ) . '.' );
		}

		$all      = self::stored_sidebars();
		$current  = isset( $all[ $sidebar ] ) && is_array( $all[ $sidebar ] ) ? array_values( $all[ $sidebar ] ) : array();
		$position = isset( $args['position'] ) ? max( 1, min( count( $current ) + 1, intval( $args['position'] ) ) ) : count( $current ) + 1;
		$name     = HUSKY_AGENT_TOOLS::data_text( $wp_registered_sidebars[ $sidebar ]['name'] );

		return array(
			'kind'       => 'widget',
			'name'       => $name,
			'needs_name' => false,
			'summary'    => 'The HUSKY widget is added to the sidebar "' . $name . '" at position ' . $position . ' of ' . ( count( $current ) + 1 ) . '. The ' . count( $current ) . ' widget(s) already there keep their order.',
			'details'    => array(
				'sidebar'         => $sidebar,
				'position'        => $position,
				'widgets_now'     => $current,
				'has_husky_already' => (bool) preg_grep( '/^woof_widget-\d+$/', $current ),
			),
			'state'      => md5( wp_json_encode( $current ) ),
		);
	}

	private static function plan_page( $args, $shortcode ) {

		$post = self::editable_post( isset( $args['post_id'] ) ? $args['post_id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		// a page of a page builder is never written into directly
		$builder = HUSKY_AGENT_BUILDERS::detect_key( $post->ID );
		if ( '' !== $builder ) {
			$name = HUSKY_AGENT_BUILDERS::catalog()[ $builder ]['name'];
			return new WP_Error( 'builder_page', 'This ' . $post->post_type . ' is built with ' . $name . ': its content is not changed directly, that would break the page. Use where=builder_page (see ' . HUSKY_AGENT_TOOLS::PREFIX . 'page_structure), or give the owner the shortcode: ' . HUSKY_AGENT_BUILDERS::manual_hint( $builder ) );
		}

		$content  = (string) $post->post_content;
		$blocks   = function_exists( 'has_blocks' ) && has_blocks( $content );
		$piece    = '' !== $shortcode ? ( $blocks ? "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->" : $shortcode ) : ( $blocks || '' === trim( $content ) ? self::BLOCK : '[woof]' );
		$position = isset( $args['position'] ) ? (string) $args['position'] : 'start';
		$at       = 0;

		if ( 'end' === $position ) {
			$new = rtrim( $content ) . ( '' === trim( $content ) ? '' : "\n\n" ) . $piece;
			$at  = strlen( $new ) - strlen( $piece );
		} elseif ( 'after_heading' === $position ) {
			$heading = isset( $args['heading'] ) ? trim( (string) $args['heading'] ) : '';
			if ( '' === $heading ) {
				return new WP_Error( 'bad_argument', 'position after_heading needs "heading": the text of the heading.' );
			}
			$at = self::after_heading( $content, $heading, $blocks );
			if ( $at < 0 ) {
				return new WP_Error( 'bad_argument', 'The page has no heading with the text "' . HUSKY_AGENT_TOOLS::data_text( $heading ) . '".' );
			}
			$new = substr( $content, 0, $at ) . "\n\n" . $piece . substr( $content, $at );
			$at += 2;
		} elseif ( 'start' === $position ) {
			$new = $piece . ( '' === trim( $content ) ? '' : "\n\n" ) . ltrim( $content );
		} else {
			return new WP_Error( 'bad_argument', 'For a page the position is start, end or after_heading.' );
		}

		$title = HUSKY_AGENT_TOOLS::data_text( $post->post_title );

		return array(
			'kind'       => 'page',
			'name'       => $title,
			'needs_name' => 'publish' === $post->post_status,
			'summary'    => 'The filter is inserted into the ' . $post->post_type . ' "' . $title . '" (' . $post->post_status . ') at: ' . $position . ( 'after_heading' === $position ? ' "' . HUSKY_AGENT_TOOLS::data_text( $args['heading'] ) . '"' : '' ) . '. WordPress keeps a revision of the content before the change.',
			'details'    => array(
				'post_id'  => intval( $post->ID ),
				'inserted' => $piece,
				'new'      => $new,
				'old'      => $content,
				'url'      => get_permalink( $post->ID ),
				'after'    => self::fragment( $new, $at, strlen( $piece ) ),
				'has_filter_already' => (bool) preg_match( '/\[woof[\s\]]|wp:husky\/filter/', $content ),
			),
			'state'      => md5( $content ),
		);
	}

	/**
	 * Byte offset right after the heading with this text, -1 when there is none.
	 */
	private static function after_heading( $content, $heading, $blocks ) {

		$pattern = $blocks ? '/<!-- wp:heading.*?<!-- \/wp:heading -->/s' : '/<h[1-6][^>]*>.*?<\/h[1-6]>/is';

		if ( preg_match_all( $pattern, $content, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $hit ) {
				if ( false !== stripos( wp_strip_all_tags( $hit[0] ), $heading ) ) {
					return $hit[1] + strlen( $hit[0] );
				}
			}
		}

		return -1;
	}

	private static function plan_template( $args ) {

		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() || ! function_exists( 'get_block_template' ) ) {
			return new WP_Error( 'bad_argument', 'This is not a block theme: there are no block templates to change. Use where=widget or where=page.' );
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'forbidden', 'The user of this connection may not edit templates.' );
		}

		$id = isset( $args['template'] ) ? (string) $args['template'] : '';

		// only templates of the product catalog: the list the reading tool gives
		$allowed = array();
		foreach ( HUSKY_AGENT_TOOLS_READ::catalog_templates() as $t ) {
			$allowed[ $t['id'] ] = $t;
		}

		if ( ! isset( $allowed[ $id ] ) ) {
			return new WP_Error( 'bad_argument', 'Only templates of the product catalog can be changed (shop, category, tag, attribute, product search). Available: ' . ( $allowed ? implode( ', ', array_keys( $allowed ) ) : 'none' ) . '. The header, the footer, the front page and other templates are not changed by this connection.' );
		}

		$tpl = get_block_template( $id, 'wp_template' );
		if ( ! $tpl ) {
			return new WP_Error( 'bad_argument', 'The template "' . $id . '" cannot be read.' );
		}

		$content  = (string) $tpl->content;
		$position = isset( $args['position'] ) ? (string) $args['position'] : 'before_products';

		if ( false !== strpos( $content, 'wp:husky/filter' ) ) {
			return new WP_Error( 'already_there', 'The template "' . $allowed[ $id ]['name'] . '" already has the filter block.' );
		}

		if ( 'before_products' === $position ) {
			// in front of the row with the result count and the sorting when it is a group of its own, else in front of the product block
			$at = false;
			foreach ( array( '<!-- wp:woocommerce/product-collection', '<!-- wp:query ', '<!-- wp:woocommerce/legacy-template' ) as $needle ) {
				$at = strpos( $content, $needle );
				if ( false !== $at ) {
					break;
				}
			}
			if ( false === $at ) {
				return new WP_Error( 'bad_argument', 'This template has no product list block to put the filter in front of.' );
			}
		} elseif ( 'after_title' === $position ) {
			if ( ! preg_match( '/<!-- wp:query-title[^>]*?\/-->/', $content, $m, PREG_OFFSET_CAPTURE ) ) {
				return new WP_Error( 'bad_argument', 'This template has no archive title block. Use position before_products.' );
			}
			$at = $m[0][1] + strlen( $m[0][0] );
		} else {
			return new WP_Error( 'bad_argument', 'For a template the position is before_products or after_title.' );
		}

		// only the block is added: every other byte of the template stays
		$piece = 'after_title' === $position ? "\n\n" . self::BLOCK : self::BLOCK . "\n\n";
		$new   = substr( $content, 0, $at ) . $piece . substr( $content, $at );

		return array(
			'kind'       => 'template',
			'name'       => $allowed[ $id ]['name'],
			'needs_name' => true,
			'summary'    => 'The filter block is inserted into the template "' . $allowed[ $id ]['name'] . '" ' . ( 'after_title' === $position ? 'after the archive title' : 'in front of the product list' ) . '. Nothing else in the template changes. ' . ( 'custom' === $tpl->source ? 'The owner changed this template before; an undo returns that version.' : 'The template was not changed by the owner before; an undo returns it to the version of the theme.' ),
			'details'    => array(
				'template'   => $id,
				'was_custom' => 'custom' === $tpl->source,
				'inserted'   => $piece,
				'new'        => $new,
				'old'        => $content,
				'before'     => self::fragment( $content, $at ),
				'after'      => self::fragment( $new, $at, strlen( $piece ) ),
			),
			'state'      => md5( $content ),
		);
	}

	private static function plan_builder( $args, $shortcode ) {

		$post = self::editable_post( isset( $args['post_id'] ) ? $args['post_id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$key = HUSKY_AGENT_BUILDERS::detect_key( $post->ID );
		if ( '' === $key ) {
			return new WP_Error( 'bad_argument', 'This ' . $post->post_type . ' is not built with a page builder. Use where=page.' );
		}

		$adapter = HUSKY_AGENT_BUILDERS::adapter( $key );
		$code    = '' !== $shortcode ? $shortcode : '[woof]';

		// no adapter, or a version it was not verified with: the shortcode goes to the owner
		$auto = HUSKY_AGENT_BUILDERS::automatic( $key );
		if ( true !== $auto ) {
			return array(
				'kind'     => 'manual',
				'fallback' => self::builder_fallback( $key, $auto, $code ),
			);
		}

		$place = $adapter->locate( $post->ID, isset( $args['target'] ) ? $args['target'] : 'page', isset( $args['position'] ) ? $args['position'] : 1 );
		if ( is_wp_error( $place ) ) {
			// a reason of the builder itself (a newer draft, elements of a switched off add-on): the owner gets the shortcode
			if ( in_array( $place->get_error_code(), array( 'builder_draft', 'builder_unknown_elements', 'builder_data', 'builder_unsupported' ), true ) ) {
				return array(
					'kind'     => 'manual',
					'fallback' => self::builder_fallback( $key, $place->get_error_message(), $code ),
				);
			}
			return $place;
		}

		$title = HUSKY_AGENT_TOOLS::data_text( $post->post_title );
		$sum   = $adapter->summary( $post->ID );
		$name  = HUSKY_AGENT_BUILDERS::catalog()[ $key ]['name'];

		return array(
			'kind'       => 'builder_page',
			'name'       => $title,
			'needs_name' => 'publish' === $post->post_status,
			'summary'    => 'A ' . HUSKY_AGENT_BUILDERS::catalog()[ $key ]['element'] . ' of ' . $name . ' with ' . $code . ' is added to the ' . $post->post_type . ' "' . $title . '" (' . $post->post_status . '): ' . $place['where'] . '. It is saved by ' . $name . ' itself, which rebuilds its styles. The previous state of the page is kept for an undo.',
			'details'    => array(
				'post_id'   => intval( $post->ID ),
				'builder'   => $key,
				'target'    => $place['target'],
				'position'  => $place['position'] + 1,
				'shortcode' => $code,
				'url'       => get_permalink( $post->ID ),
				'products_on_the_page' => '' !== $sum['products'] ? $sum['products'] : 'No product list was found on this page: the filter needs one to act on ([woof_products] or [products] in a Shortcode element).',
				'has_filter_already'   => $sum['has_filter'],
			),
			'state'      => md5( $adapter->state( $post->ID ) . $post->post_status ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// preview and apply

	public static function preview_placement( $args ) {

		$plan = self::plan( $args );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		if ( 'manual' === $plan['kind'] ) {
			return $plan['fallback'];
		}

		$id         = bin2hex( random_bytes( 8 ) );
		$connection = HUSKY_AGENT_SERVER::connection();

		set_transient(
			self::PREVIEW_PREFIX . $id,
			array(
				'connection' => (string) $connection['id'],
				'args'       => $args,
				'kind'       => $plan['kind'],
				'name'       => $plan['name'],
				'needs_name' => $plan['needs_name'],
				'state'      => $plan['state'],
			),
			self::PREVIEW_TTL
		);

		$details = $plan['details'];
		unset( $details['new'], $details['old'], $details['widgets_now'] );

		$out = array(
			'preview_id'    => $id,
			'what'          => $plan['summary'],
			'details'       => $details,
			'valid_minutes' => intval( self::PREVIEW_TTL / 60 ),
			'next'          => 'Nothing is written yet. Tell the owner what will change and where, and wait for his consent. Then call ' . HUSKY_AGENT_TOOLS::PREFIX . 'apply_placement with preview_id' . ( $plan['needs_name'] ? ' and confirm_name "' . $plan['name'] . '" (the owner must have agreed to change exactly this one)' : '' ) . '.',
		);

		if ( $plan['needs_name'] ) {
			$out['confirm_name'] = $plan['name'];
		}

		return $out;
	}

	public static function apply_placement( $args ) {

		$id = (string) $args['preview_id'];

		if ( ! preg_match( '/^[a-f0-9]{16}$/', $id ) ) {
			return new WP_Error( 'unknown_preview', 'Unknown preview. Make one with ' . HUSKY_AGENT_TOOLS::PREFIX . 'preview_placement.' );
		}

		$preview    = get_transient( self::PREVIEW_PREFIX . $id );
		$connection = HUSKY_AGENT_SERVER::connection();

		if ( ! is_array( $preview ) || (string) $preview['connection'] !== (string) $connection['id'] ) {
			return new WP_Error( 'unknown_preview', 'This preview does not exist or has expired (a preview lives 15 minutes). Make a new one.' );
		}

		// a published page or a template: the owner agreed to this very one
		if ( $preview['needs_name'] ) {
			$given = isset( $args['confirm_name'] ) ? trim( (string) $args['confirm_name'] ) : '';
			if ( '' === $given || 0 !== strcasecmp( $given, trim( $preview['name'] ) ) ) {
				return new WP_Error( 'name_not_confirmed', 'This changes something published. confirm_name must be exactly "' . $preview['name'] . '": the name the owner agreed to. Nothing was written.' );
			}
		}

		// the plan is made again: what is written is what the site is now
		$plan = self::plan( $preview['args'] );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		if ( 'manual' === $plan['kind'] || $plan['state'] !== $preview['state'] ) {
			delete_transient( self::PREVIEW_PREFIX . $id );
			return new WP_Error( 'changed_since_preview', 'The place changed after the preview was made. Nothing was written. Make a new preview and show it to the owner again.' );
		}

		$d    = $plan['details'];
		$undo = array( 'kind' => $plan['kind'] );
		$row  = array(
			'kind'  => $plan['kind'],
			'what'  => $plan['summary'],
			'name'  => $plan['name'],
			'where' => '',
		);
		$log  = null;

		switch ( $plan['kind'] ) {

			case 'widget':
				$res = self::do_widget( $d );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$undo        += $res;
				$row['where'] = 'sidebar ' . $d['sidebar'];
				break;

			case 'page':
				$res = wp_update_post(
					array(
						'ID'           => $d['post_id'],
						'post_content' => wp_slash( $d['new'] ),
					),
					true
				);
				if ( is_wp_error( $res ) ) {
					return new WP_Error( 'write_failed', 'WordPress did not save the page: ' . $res->get_error_message() );
				}
				$stored = (string) get_post_field( 'post_content', $d['post_id'], 'raw' );
				$undo  += array(
					'post_id'  => $d['post_id'],
					'previous' => base64_encode( $d['old'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the bytes of the content before the change
					'inserted' => $d['inserted'],
					'after'    => md5( $stored ),
				);
				$row['where'] = $d['url'];
				$log          = array(
					'post_id'  => $d['post_id'],
					'inserted' => $d['inserted'],
				);
				break;

			case 'new_page':
				$new_id = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'draft',
						'post_title'   => $plan['name'],
						'post_content' => wp_slash( $d['content'] ),
					),
					true
				);
				if ( is_wp_error( $new_id ) ) {
					return new WP_Error( 'write_failed', 'WordPress did not create the page: ' . $new_id->get_error_message() );
				}
				$undo        += array( 'post_id' => intval( $new_id ) );
				$row['where'] = 'draft page #' . intval( $new_id );
				$log          = array(
					'post_id' => intval( $new_id ),
					'content' => $d['content'],
				);
				break;

			case 'template':
				$res = self::write_template( $d['template'], $d['new'] );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$tpl   = get_block_template( $d['template'], 'wp_template' );
				$undo += array(
					'template'   => $d['template'],
					'was_custom' => $d['was_custom'],
					'previous'   => base64_encode( $d['old'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'inserted'   => $d['inserted'],
					'after'      => md5( $tpl ? (string) $tpl->content : '' ),
				);
				$row['where'] = 'template ' . $d['template'];
				// the whole content of the template goes to the log: the owner can see what exactly was stored
				$log = array(
					'template' => $d['template'],
					'inserted' => $d['inserted'],
					'content'  => $tpl ? (string) $tpl->content : '',
				);
				break;

			case 'builder_page':
				$adapter = HUSKY_AGENT_BUILDERS::adapter( $d['builder'] );
				$res     = $adapter->insert( $d['post_id'], $d['target'], $d['position'], $d['shortcode'] );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$undo        += array(
					'post_id' => $d['post_id'],
					'builder' => $d['builder'],
					'data'    => $res['undo'],
				);
				$row['where'] = $d['url'];
				$log          = array(
					'post_id'    => $d['post_id'],
					'builder'    => $d['builder'],
					'element_id' => $res['element_id'],
					'shortcode'  => $d['shortcode'],
					'where'      => $res['where'],
				);
				break;
		}

		delete_transient( self::PREVIEW_PREFIX . $id );

		$placement = self::remember( $row, $undo );

		$out = array(
			'placed'       => true,
			'placement_id' => $placement,
			'what'         => $plan['summary'],
			'check'        => isset( $d['url'] ) ? 'Open ' . $d['url'] . ' and check that the filter is where the owner wanted it.' : ( 'new_page' === $plan['kind'] ? 'The page is a draft: the owner opens it in Pages, checks it and publishes it himself.' : 'Open the shop page and check that the filter is where the owner wanted it.' ),
			'next'         => 'Tell the owner what was placed and that it can be removed: ' . HUSKY_AGENT_TOOLS::PREFIX . 'undo_placement with placement_id ' . $placement . '.',
			'_log'         => array(
				'summary' => 'Placed: ' . $plan['summary'] . ' Placement ' . $placement . '.',
				'changes' => $log,
			),
		);

		if ( 'new_page' === $plan['kind'] ) {
			$out['edit_url'] = admin_url( 'post.php?post=' . intval( $undo['post_id'] ) . '&action=edit' );
		}

		return $out;
	}

	/**
	 * Adds an instance of the HUSKY widget to a sidebar. No other widget is
	 * touched or moved out of its order.
	 */
	private static function do_widget( $d ) {

		$stored    = get_option( 'widget_woof_widget', null );
		$instances = is_array( $stored ) ? $stored : array();
		$numbers   = array_filter( array_keys( $instances ), 'is_int' );
		$number    = $numbers ? max( $numbers ) + 1 : 2;

		// the defaults of the widget form
		$instances[ $number ] = array(
			'title'                    => '',
			'additional_text_before'   => '',
			'redirect'                 => '',
			'woof_start_filtering_btn' => 0,
			'ajax_redraw'              => 0,
			'dynamic_recount'          => -1,
			'btn_position'             => 'b',
			'mobile_mode'              => 0,
			'autosubmit'               => -1,
		);
		if ( ! isset( $instances['_multiwidget'] ) ) {
			$instances['_multiwidget'] = 1;
		}

		$id      = 'woof_widget-' . $number;
		$all     = self::stored_sidebars();
		$current = isset( $all[ $d['sidebar'] ] ) && is_array( $all[ $d['sidebar'] ] ) ? array_values( $all[ $d['sidebar'] ] ) : array();

		array_splice( $current, $d['position'] - 1, 0, array( $id ) );
		$all[ $d['sidebar'] ] = $current;

		update_option( 'widget_woof_widget', $instances );
		self::store_sidebars( $all );

		return array(
			'widget_id'   => $id,
			'number'      => $number,
			'sidebar'     => $d['sidebar'],
			// the widget had no stored instances at all before: the undo removes the option again
			'was_missing' => ! is_array( $stored ),
		);
	}

	/**
	 * The sidebars as they are stored. Not wp_get_sidebars_widgets(): that one
	 * passes the list through the "sidebars_widgets" filter, where themes and
	 * plugins (HUSKY too) add or hide sidebars for the current request; saving
	 * such a list would write their run time changes into the database.
	 */
	private static function stored_sidebars() {
		$all = get_option( 'sidebars_widgets', array() );
		return is_array( $all ) ? $all : array();
	}

	private static function store_sidebars( $all ) {

		global $_wp_sidebars_widgets;

		// the copy WordPress keeps for this request
		$_wp_sidebars_widgets = null;

		if ( ! isset( $all['array_version'] ) ) {
			$all['array_version'] = 3;
		}

		update_option( 'sidebars_widgets', $all );
	}

	/**
	 * Stores a template the way the site editor does: through the templates
	 * controller of the REST API, inside this request.
	 */
	private static function write_template( $id, $content ) {

		$request = new WP_REST_Request( 'POST', '/wp/v2/templates/' . $id );
		$request->set_param( 'content', $content );
		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			$err = $response->as_error();
			return new WP_Error( 'write_failed', 'WordPress did not save the template: ' . $err->get_error_message() );
		}

		return true;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// history and undo

	public static function list_history( $args ) {

		$out = array();

		foreach ( self::index() as $row ) {
			$user  = ! empty( $row['user'] ) ? get_userdata( intval( $row['user'] ) ) : null;
			$out[] = array(
				'placement_id' => $row['id'],
				'placed_gmt'   => gmdate( 'Y-m-d H:i:s', intval( $row['time'] ) ),
				'kind'         => $row['kind'],
				'what'         => $row['what'],
				'where'        => $row['where'],
				'user'         => $user ? HUSKY_AGENT_TOOLS::data_text( $user->user_login ) : '',
				'undone'       => ! empty( $row['undone'] ),
			);
		}

		return array(
			'placements' => $out,
			'count'      => count( $out ),
		);
	}

	public static function undo_placement( $args ) {

		$id    = (string) $args['placement_id'];
		$index = self::index();
		$at    = -1;

		foreach ( $index as $i => $row ) {
			if ( $row['id'] === $id ) {
				$at = $i;
				break;
			}
		}

		$undo = $at >= 0 && preg_match( '/^[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$/', $id ) ? get_option( self::OPT_DATA . $id, null ) : null;

		if ( $at < 0 || ! is_array( $undo ) ) {
			return new WP_Error( 'unknown_placement', 'There is no placement "' . HUSKY_AGENT_TOOLS::data_text( $id ) . '". Call ' . HUSKY_AGENT_TOOLS::PREFIX . 'list_placement_history.' );
		}

		if ( ! empty( $index[ $at ]['undone'] ) ) {
			return array(
				'undone'  => false,
				'message' => 'This placement was already undone.',
			);
		}

		$confirm = ! empty( $args['confirm'] );
		$res     = self::do_undo( $undo, $confirm );

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		if ( ! $confirm ) {
			$res['placement_id'] = $id;
			$res['next']         = 'Nothing was removed yet. Tell the owner what will be removed' . ( ! empty( $res['warning'] ) ? ' and the warning' : '' ) . ', and after his consent call again with confirm: true.';
			return $res;
		}

		$index[ $at ]['undone'] = true;
		self::save_index( $index );

		$res['undone'] = true;
		$res['_log']   = array( 'summary' => 'Placement ' . $id . ' undone: ' . $res['message'] );

		return $res;
	}

	/**
	 * @param bool $confirm false: only say what would happen
	 */
	private static function do_undo( $undo, $confirm ) {

		switch ( $undo['kind'] ) {

			case 'widget':
				$all   = self::stored_sidebars();
				$found = '';
				foreach ( $all as $sidebar => $widgets ) {
					if ( is_array( $widgets ) && in_array( $undo['widget_id'], $widgets, true ) ) {
						$found = $sidebar;
					}
				}
				if ( ! $confirm ) {
					return array( 'message' => '' !== $found ? 'The HUSKY widget ' . $undo['widget_id'] . ' is removed from the sidebar "' . $found . '". Other widgets are not touched.' : 'The widget is no longer in any sidebar: there is nothing to remove.' );
				}
				if ( '' !== $found ) {
					$all[ $found ] = array_values( array_diff( $all[ $found ], array( $undo['widget_id'] ) ) );
					self::store_sidebars( $all );
				}
				$instances = get_option( 'widget_woof_widget', array() );
				if ( is_array( $instances ) && isset( $instances[ $undo['number'] ] ) ) {
					unset( $instances[ $undo['number'] ] );
					if ( ! empty( $undo['was_missing'] ) && ! array_filter( array_keys( $instances ), 'is_int' ) ) {
						delete_option( 'widget_woof_widget' );
					} else {
						update_option( 'widget_woof_widget', $instances );
					}
				}
				return array( 'message' => 'The HUSKY widget was removed from the sidebar.' );

			case 'page':
				$post = get_post( $undo['post_id'] );
				if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
					return new WP_Error( 'gone', 'The page of this placement does not exist any more.' );
				}
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'forbidden', 'The user of this connection may not edit this page.' );
				}
				return self::undo_text(
					(string) $post->post_content,
					$undo,
					$confirm,
					'the ' . $post->post_type . ' "' . HUSKY_AGENT_TOOLS::data_text( $post->post_title ) . '"',
					function ( $content ) use ( $post ) {
						$r = wp_update_post(
							array(
								'ID'           => $post->ID,
								'post_content' => wp_slash( $content ),
							),
							true
						);
						return is_wp_error( $r ) ? $r : true;
					}
				);

			case 'new_page':
				$post = get_post( $undo['post_id'] );
				if ( ! $post || 'trash' === $post->post_status ) {
					return array( 'message' => 'The page is already gone.' );
				}
				if ( ! current_user_can( 'delete_post', $post->ID ) ) {
					return new WP_Error( 'forbidden', 'The user of this connection may not delete this page.' );
				}
				if ( ! $confirm ) {
					return array(
						'message' => 'The page "' . HUSKY_AGENT_TOOLS::data_text( $post->post_title ) . '" is moved to the trash.',
						'warning' => 'draft' !== $post->post_status ? 'The owner has published or changed this page since it was created (status: ' . $post->post_status . '). Moving it to the trash takes it off the site.' : '',
					);
				}
				wp_trash_post( $post->ID );
				return array( 'message' => 'The page was moved to the trash (it can be restored from there).' );

			case 'template':
				if ( ! current_user_can( 'edit_theme_options' ) ) {
					return new WP_Error( 'forbidden', 'The user of this connection may not edit templates.' );
				}
				$tpl = function_exists( 'get_block_template' ) ? get_block_template( $undo['template'], 'wp_template' ) : null;
				if ( ! $tpl ) {
					return new WP_Error( 'gone', 'The template of this placement cannot be read (was the theme changed?).' );
				}
				$current = (string) $tpl->content;
				// untouched since, and it had no version of the owner before: back to the version of the theme
				if ( empty( $undo['was_custom'] ) && md5( $current ) === $undo['after'] && 'custom' === $tpl->source && ! empty( $tpl->wp_id ) ) {
					if ( ! $confirm ) {
						return array( 'message' => 'The template returns to the version of the theme: the stored copy with the filter block is deleted.' );
					}
					wp_delete_post( intval( $tpl->wp_id ), true );
					return array( 'message' => 'The template is back to the version of the theme.' );
				}
				$id = $undo['template'];
				return self::undo_text(
					$current,
					$undo,
					$confirm,
					'the template "' . HUSKY_AGENT_TOOLS::data_text( $tpl->title ) . '"',
					function ( $content ) use ( $id ) {
						return HUSKY_AGENT_TOOLS_PLACE::write_template_public( $id, $content );
					}
				);

			case 'builder_page':
				$adapter = HUSKY_AGENT_BUILDERS::adapter( $undo['builder'] );
				$post    = get_post( $undo['post_id'] );
				if ( ! $adapter || ! $post ) {
					return new WP_Error( 'gone', 'The page or its page builder is not available any more.' );
				}
				$changed = $adapter->changed_since( $undo['post_id'], $undo['data'] );
				$title   = HUSKY_AGENT_TOOLS::data_text( $post->post_title );
				// edited in the builder since: only our element is taken out, through the builder, so the later edits stay
				if ( $changed ) {
					if ( ! $confirm ) {
						return array(
							'message' => 'Only the "HUSKY filter" element is taken out of the page "' . $title . '".',
							'warning' => 'The page was edited in the page builder after the filter was placed. Those edits are kept: only the element added by the agent is removed, the rest of the page stays as it is now.',
						);
					}
					$r = $adapter->remove( $undo['post_id'], $undo['data'] );
					if ( is_wp_error( $r ) ) {
						return $r;
					}
					return array( 'message' => $r['removed'] ? 'The "HUSKY filter" element was taken out of the page; the later edits were kept.' : 'The "HUSKY filter" element is no longer on the page: there was nothing to remove.' );
				}
				if ( ! $confirm ) {
					return array( 'message' => 'The page "' . $title . '" returns exactly to the state it had before the filter was added, and the page builder rebuilds its styles.' );
				}
				$r = $adapter->undo( $undo['post_id'], $undo['data'] );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				return array(
					'message'    => 'The page was returned to the state before the filter was added.',
					'same_bytes' => ! empty( $r['same_bytes'] ),
				);
		}

		return new WP_Error( 'bad_undo', 'This placement cannot be undone.' );
	}

	public static function write_template_public( $id, $content ) {
		return self::write_template( $id, $content );
	}

	/**
	 * Undo for a page or a template: the exact previous content when nothing
	 * changed since, otherwise only the inserted piece is taken out, so later
	 * edits of the owner stay.
	 */
	private static function undo_text( $current, $undo, $confirm, $name, $write ) {

		$previous = base64_decode( $undo['previous'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( md5( $current ) === $undo['after'] ) {
			if ( ! $confirm ) {
				return array( 'message' => 'The filter is removed from ' . $name . ': its content returns exactly to what it was before the placement.' );
			}
			$r = call_user_func( $write, $previous );
			return is_wp_error( $r ) ? $r : array( 'message' => 'The content of ' . $name . ' is back to what it was before the placement.' );
		}

		$count = substr_count( $current, trim( $undo['inserted'] ) );

		if ( 0 === $count ) {
			return $confirm ? array( 'message' => 'The filter is no longer in ' . $name . ': there was nothing to remove.' ) : array( 'message' => 'The filter block is no longer in ' . $name . ': somebody removed it already. Nothing will be changed.' );
		}

		if ( ! $confirm ) {
			return array(
				'message' => 'Only the filter block is taken out of ' . $name . '.',
				'warning' => ucfirst( $name ) . ' was edited after the filter was placed. Those edits are kept: only the filter block added by the agent is removed, the rest stays as it is now.',
			);
		}

		$pos = strpos( $current, trim( $undo['inserted'] ) );
		$new = substr( $current, 0, $pos ) . substr( $current, $pos + strlen( trim( $undo['inserted'] ) ) );
		$new = preg_replace( "/\n{3,}/", "\n\n", $new );
		$r   = call_user_func( $write, $new );

		return is_wp_error( $r ) ? $r : array( 'message' => 'The filter block was taken out of ' . $name . '; the later edits were kept.' );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// manual step and recommendations

	public static function manual_step( $args ) {

		$what  = (string) $args['what'];
		$theme = wp_get_theme();
		$child = (bool) $theme->parent();

		if ( 'shortcode' === $what ) {
			$out = HUSKY_AGENT_TOOLS_WRITE::handover();
			if ( ! empty( $args['post_id'] ) ) {
				$key = HUSKY_AGENT_BUILDERS::detect_key( intval( $args['post_id'] ) );
				if ( '' !== $key ) {
					$out['for_this_page'] = HUSKY_AGENT_BUILDERS::manual_hint( $key );
				}
			}
			$out['check']  = 'Open the page on the site: the filter form is shown where the shortcode was pasted.';
			$out['remove'] = 'Delete the pasted shortcode, block or widget.';
			return $out;
		}

		$code = isset( $args['code'] ) ? (string) $args['code'] : '';
		$type = isset( $args['type'] ) ? (string) $args['type'] : 'php';

		if ( '' === trim( $code ) ) {
			return new WP_Error( 'bad_argument', 'Give the code.' );
		}

		$title = HUSKY_AGENT_SNIPPETS::TITLE_PREFIX . ( isset( $args['title'] ) && '' !== trim( $args['title'] ) ? trim( wp_strip_all_tags( $args['title'] ) ) : 'HUSKY filter tweak' );
		$lint  = HUSKY_AGENT_SNIPPETS::lint( $code, $type );
		$ways  = array();

		$ways[] = array(
			'where' => 'A code snippets plugin (recommended)',
			'how'   => 'Install one of: Code Snippets, WPCode, Woody Code Snippets. Create a new ' . strtoupper( $type ) . ' snippet with the title "' . $title . '", paste the code, choose where it runs (' . ( 'php' === $type ? 'front end only' : 'site front end' ) . ') and activate it.',
		);

		if ( 'php' === $type ) {
			if ( $child ) {
				$ways[] = array(
					'where' => 'functions.php of the child theme',
					'how'   => 'Add the code at the end of wp-content/themes/' . $theme->get_stylesheet() . '/functions.php (not inside another function, after the opening <?php tag).',
				);
			} else {
				$ways[] = array(
					'where' => 'A child theme',
					'how'   => 'This site has no child theme. Do not put the code into functions.php of the theme itself: the change is lost with the next update of the theme. Use a snippets plugin, or create a child theme first.',
				);
			}
		} elseif ( 'css' === $type ) {
			$ways[] = array(
				'where' => 'Additional CSS',
				'how'   => 'Appearance > Customize > Additional CSS (classic themes) or Appearance > Editor > Styles > Additional CSS (block themes): paste the CSS and publish.',
			);
		}

		return array(
			'title'      => $title,
			'type'       => $type,
			'code'       => $code,
			'code_check' => $lint['ok'] ? 'The code has no syntax errors.' : 'Syntax problem: ' . $lint['message'] . ( $lint['line'] ? ' (line ' . $lint['line'] . ')' : '' ),
			'ways'       => $ways,
			'check'      => 'Open the shop page as a visitor and check that the change is there and the page has no errors.',
			'remove'     => 'Switch the snippet off or delete the pasted lines.',
			'note'       => 'Nothing was written. This is a step for the owner to do himself.',
		);
	}

	/**
	 * A text of the agent for a ticket: plain text, and never the secret of
	 * the connection, even when the agent pasted its own address by mistake.
	 */
	private static function ticket_text( $text, $one_line = false ) {

		$text = wp_strip_all_tags( (string) $text );
		$text = preg_replace( '~admin-mcp/[A-Za-z0-9_\-]{8,}~', 'admin-mcp/[removed]', $text );
		$text = preg_replace( '~Bearer\s+[A-Za-z0-9_\-\.]{8,}~i', 'Bearer [removed]', $text );
		$text = $one_line ? preg_replace( '/\s+/', ' ', $text ) : preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $text ) );

		return trim( $text );
	}

	/**
	 * The versions a developer asks for first. No address of the site, no
	 * names of users: the owner adds what he wants to tell.
	 */
	private static function ticket_shop() {

		$theme = wp_get_theme();
		$lines = array(
			'HUSKY ' . ( defined( 'WOOF_VERSION' ) ? WOOF_VERSION : '' ),
			'WordPress ' . get_bloginfo( 'version' ) . ', WooCommerce ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '?' ) . ', PHP ' . PHP_VERSION,
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (child theme of ' . $theme->parent()->get( 'Name' ) . ' ' . $theme->parent()->get( 'Version' ) . ')' : '' ) . ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? ', a block theme' : ', a classic theme' ),
		);

		$builders = array();
		foreach ( HUSKY_AGENT_BUILDERS::installed() as $b ) {
			$builders[] = $b['name'] . ' ' . $b['version'];
		}
		$lines[] = 'Page builders: ' . ( $builders ? implode( ', ', $builders ) : 'none' );

		$snippets = HUSKY_AGENT_SNIPPETS::describe();
		$lines[]  = 'Code snippets plugin: ' . ( '' !== $snippets['plugin'] ? $snippets['plugin'] . ' ' . $snippets['version'] : 'none' );

		$multi = array();
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$multi[] = 'WPML ' . ICL_SITEPRESS_VERSION;
		}
		if ( defined( 'POLYLANG_VERSION' ) ) {
			$multi[] = 'Polylang ' . POLYLANG_VERSION;
		}
		$lines[] = 'Site language: ' . get_locale() . ( $multi ? ', ' . implode( ', ', $multi ) : '' );

		return $lines;
	}

	/**
	 * A ready ticket for the developers and the steps for the owner. Read-only:
	 * the plugin makes no outside requests, the owner posts the ticket himself.
	 */
	public static function support_ticket( $args ) {

		$kinds = array(
			'feature'  => 'Feature request',
			'question' => 'Question',
			'problem'  => 'Problem',
		);
		$kind   = isset( $args['kind'] ) && isset( $kinds[ $args['kind'] ] ) ? (string) $args['kind'] : 'feature';
		$title  = self::ticket_text( isset( $args['title'] ) ? $args['title'] : '', true );
		$wanted = self::ticket_text( isset( $args['wanted'] ) ? $args['wanted'] : '' );
		$tried  = self::ticket_text( isset( $args['tried'] ) ? $args['tried'] : '' );
		$why    = self::ticket_text( isset( $args['why'] ) ? $args['why'] : '' );

		if ( '' === $title || '' === $wanted ) {
			return new WP_Error( 'bad_argument', 'Give the title of the ticket and what the owner wants.' );
		}

		// a ticket nobody can act on helps neither the owner nor the developers
		if ( strlen( $wanted ) < 60 ) {
			return new WP_Error( 'bad_argument', 'Describe what the owner wants in more detail: a developer who has not seen your conversation has to understand it. Say which page or part of the shop it is about, which element of the filter, what the visitor should see or be able to do, and give the owner\'s own example.' );
		}

		$text = array( 'Written with the help of an AI agent that works through the administrator agent connection of HUSKY (MCP).' );

		$text[] = "What is wanted\n" . $wanted;
		if ( '' !== $why ) {
			$text[] = "Why it is needed\n" . $why;
		}
		if ( '' !== $tried ) {
			$text[] = "What was tried through the agent connection\n" . $tried;
		}
		$text[] = "The shop\n- " . implode( "\n- ", self::ticket_shop() );

		return array(
			'ticket'          => array(
				'title' => $kinds[ $kind ] . ': ' . $title,
				'text'  => implode( "\n\n", $text ),
			),
			'support_url'     => self::SUPPORT_URL,
			'register_url'    => self::SUPPORT_REGISTER,
			'steps_for_owner' => array(
				'Open ' . self::SUPPORT_REGISTER . ' and sign up. If you already have an account on pluginus.net, log in.',
				'Open the support forum of the plugin, ' . self::SUPPORT_URL . ' , and start a new topic there.',
				'Paste the title and the text of the ticket as they are: they are in English, the language of the forum. Add the address of the shop and screenshots if you like.',
				'Do not post passwords or the connection link of the agent: other people can read the forum.',
				'The developers answer in that topic.',
			),
			'tell_owner'      => 'Say in his language: this cannot be done through the connection now, and the developers of the plugin take such requests on their support forum; they read every one, and wanted behaviour is added in coming versions of the plugin (no date can be promised). Show him the title and the text of the ticket, change them if he asks, and give him the steps. Whether to post it is his decision: do not insist, and do not offer it again for the same wish.',
			'note'            => 'Nothing was sent anywhere: the plugin makes no outside requests. The owner posts the ticket himself.',
		);
	}

	public static function plugins_data() {
		static $data = null;
		if ( null === $data ) {
			$file = __DIR__ . '/data/plugins.php';
			$data = is_file( $file ) ? (array) include $file : array();
		}
		return $data;
	}

	/**
	 * Whether a plugin of the list is active on this site.
	 */
	private static function plugin_state( $def ) {

		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$main = isset( $def['main_file'] ) ? (string) $def['main_file'] : '';
		$on   = '' !== $main && in_array( $main, $active, true );

		// a premium copy lives in another folder: the class or the constant tells
		if ( ! $on && ! empty( $def['detect']['class'] ) && class_exists( $def['detect']['class'], false ) ) {
			$on = true;
		}
		if ( ! $on && ! empty( $def['detect']['constant'] ) && defined( $def['detect']['constant'] ) ) {
			$on = true;
		}

		$installed = $on || ( '' !== $main && file_exists( WP_PLUGIN_DIR . '/' . $main ) );

		return array(
			'installed' => $installed,
			'active'    => $on,
		);
	}

	/**
	 * The words of a task that carry meaning, in a simple singular form.
	 */
	private static function task_words( $text ) {

		static $skip = array( 'a', 'an', 'the', 'of', 'to', 'in', 'on', 'for', 'with', 'and', 'or', 'by', 'at', 'as', 'is', 'my', 'i', 'we', 'me', 'our', 'you', 'your', 'want', 'need', 'show', 'how', 'can', 'do', 'make', 'let', 'their', 'its', 'it', 'one', 'from', 'each', 'several', 'many', 'whole', 'own', 'then', 'that', 'this', 'into', 'be', 'are', 'have', 'has', 'would', 'like', 'get', 'customer', 'visitor', 'shop', 'store', 'woocommerce', 'wordpress', 'site', 'another', 'once', 'all' );

		$out = array();

		foreach ( preg_split( '/[^a-z0-9]+/', strtolower( (string) $text ) ) as $w ) {
			if ( strlen( $w ) > 3 && 'ies' === substr( $w, -3 ) ) {
				$w = substr( $w, 0, -3 ) . 'y';
			} elseif ( strlen( $w ) > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
				$w = substr( $w, 0, -1 );
			}
			if ( '' !== $w && ! in_array( $w, $skip, true ) ) {
				$out[] = $w;
			}
		}

		return array_values( array_unique( $out ) );
	}

	public static function recommend_plugins( $args ) {

		$task = isset( $args['task'] ) ? strtolower( trim( wp_strip_all_tags( (string) $args['task'] ) ) ) : '';
		$have = self::task_words( $task );
		$out  = array();

		foreach ( self::plugins_data() as $key => $def ) {

			$score = 0;
			if ( '' !== $task ) {
				// a word that names the task by itself (currency, chained)
				foreach ( isset( $def['keywords'] ) ? (array) $def['keywords'] : array() as $word ) {
					if ( in_array( $word, $have, true ) ) {
						$score += 3;
					}
				}
				foreach ( (array) $def['tasks'] as $phrase ) {
					$phrase = strtolower( $phrase );
					if ( false !== strpos( $task, $phrase ) ) {
						$score += 5;
						continue;
					}
					// one common word is not a match: "table" alone does not say whether products or posts are meant
					$words = self::task_words( $phrase );
					$hits  = count( array_intersect( $words, $have ) );
					if ( $hits >= 2 || ( $hits > 0 && $hits === count( $words ) ) ) {
						$score += $hits;
					}
				}
				if ( 0 === $score ) {
					continue;
				}
			}

			$state = self::plugin_state( $def );
			$row   = array(
				'plugin'      => isset( $def['brand'] ) && '' !== $def['brand'] ? $def['brand'] : $def['name'],
				'full_name'   => $def['name'],
				'what'        => $def['what'],
				'page'        => $def['url'],
				'free'        => ! empty( $def['free'] ),
				'paid_version' => isset( $def['paid'] ) ? $def['paid'] : 'unknown',
				'paid_note'   => isset( $def['paid_note'] ) ? $def['paid_note'] : '',
				'same_developer_as_husky' => true,
				'installed'   => $state['installed'],
				'active'      => $state['active'],
				'with_husky'  => $def['with_husky'],
				'has_its_own_mcp_channel' => ! empty( $def['own_mcp'] ),
				'advice'      => $state['active'] ? 'It is already active on this site: do not suggest installing it, explain how to use it together with HUSKY.' : ( $state['installed'] ? 'It is installed but not active: the owner activates it himself on the Plugins page.' : 'Not installed. The owner installs it himself from the plugin page (Plugins > Add New, search by its name).' ),
				'_score'      => $score,
				'_priority'   => isset( $def['priority'] ) ? intval( $def['priority'] ) : 99,
			);
			$out[] = $row;
		}

		usort(
			$out,
			function ( $a, $b ) {
				return $a['_score'] === $b['_score'] ? $a['_priority'] - $b['_priority'] : $b['_score'] - $a['_score'];
			}
		);

		foreach ( $out as $i => $row ) {
			unset( $out[ $i ]['_score'], $out[ $i ]['_priority'] );
		}

		return array(
			'task'    => $task,
			'plugins' => array_slice( $out, 0, '' === $task ? 20 : 3 ),
			'rules'   => array(
				'Suggest a plugin only when the owner really asked about such a task; never bring it up yourself.',
				'Once per session for one task, as an option, without persuading.',
				'Say plainly that it is made by the same developer as HUSKY.',
				'When HUSKY itself solves the task, solve it with HUSKY and suggest nothing.',
				'When the plugin is already installed, explain how to use it together with HUSKY instead of suggesting to install it.',
				'Say when the plugin is free; do not hide a paid version when there is one.',
				'This connection installs nothing: the owner installs plugins himself.',
			),
			'note'    => $out ? '' : ( '' === $task ? '' : 'No plugin of this developer fits that task.' ),
		);
	}
}

HUSKY_AGENT_TOOLS::add_provider( 'HUSKY_AGENT_TOOLS_PLACE' );
