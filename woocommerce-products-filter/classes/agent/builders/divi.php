<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Divi adapter of the administrator agent connection: puts the filter on a
 * page built with the Divi Builder (Divi 4) and takes it away again.
 *
 * Divi 4 keeps a page as shortcodes in the content of the post
 * ([et_pb_section][et_pb_row][et_pb_column][module]...) and saves it with an
 * ordinary post update; its caches are dropped by its own "save_post" hooks.
 * It has no document object to save through. So the adapter does what the
 * Divi Builder does on "Save": it writes the new content with
 * wp_update_post() and fires Divi's "et_save_post" action. What is inserted
 * is Divi's standard "Code" module with a HUSKY shortcode inside; its text is
 * produced by Divi's own serializer when that is loaded. The text is put into
 * the chosen column and every other byte of the page stays as it was.
 *
 * Before the save the content and the Divi meta of the page are kept; the
 * undo writes them back byte for byte. No file is written by this class: the
 * static CSS Divi regenerates is its own cache.
 *
 * Verified on Divi 4.18.0 (theme). Divi 5 stores pages in another format and
 * is refused. Layouts of the Divi Theme Builder are listed, not changed.
 */
final class HUSKY_AGENT_BUILDER_DIVI {

	const MIN_VERSION = '4.0.0';
	const MAX_MAJOR   = 4;

	const MODULE = 'et_pb_code';
	const LABEL  = 'HUSKY filter';

	// the levels of a layout; every other et_pb_ tag is a module
	const STRUCTURE = array( 'et_pb_section', 'et_pb_row', 'et_pb_row_inner', 'et_pb_column', 'et_pb_column_inner' );
	const COLUMNS   = array( 'et_pb_column', 'et_pb_column_inner' );

	private function version() {
		return defined( 'ET_BUILDER_PRODUCT_VERSION' ) ? (string) ET_BUILDER_PRODUCT_VERSION : ( defined( 'ET_BUILDER_VERSION' ) ? (string) ET_BUILDER_VERSION : '' );
	}

	/**
	 * @return true|string true, or why pages of this Divi are not changed automatically
	 */
	public function supported() {

		$version = $this->version();

		if ( '' === $version || ! function_exists( 'et_pb_is_pagebuilder_used' ) ) {
			return 'The Divi Builder is not active.';
		}

		if ( ! preg_match( '/^\d+\.\d+/', $version ) || version_compare( $version, self::MIN_VERSION, '<' ) || intval( $version ) > self::MAX_MAJOR ) {
			return 'Divi ' . $version . ' is not a version this connection was verified with (' . self::MIN_VERSION . ' to ' . self::MAX_MAJOR . '.x; Divi 5 stores pages in another format): the filter is not placed automatically, the owner gets a shortcode instead.';
		}

		return true;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// reading

	/**
	 * The layout as a flat list of nodes with their byte offsets in the content.
	 *
	 * @return array[] tag, attrs, open (offset of "["), open_end, close, close_end, parent (index or -1), depth
	 */
	private function scan( $content ) {

		$nodes = array();
		$stack = array();

		// Divi writes "]" inside an attribute as %93, so an opening tag ends at its first "]"
		if ( ! preg_match_all( '/\[(\/?)(et_pb_[a-z0-9_]+)((?:\s[^\]]*)?)\]/', $content, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $nodes;
		}

		foreach ( $m as $hit ) {

			$at    = $hit[0][1];
			$end   = $at + strlen( $hit[0][0] );
			$tag   = $hit[2][0];
			$attrs = isset( $hit[3][0] ) ? $hit[3][0] : '';

			if ( '/' === $hit[1][0] ) {
				// close the nearest open node of this tag; what was opened after it had no closing tag of its own
				for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
					if ( $nodes[ $stack[ $i ] ]['tag'] === $tag ) {
						$nodes[ $stack[ $i ] ]['close']     = $at;
						$nodes[ $stack[ $i ] ]['close_end'] = $end;
						$stack                              = array_slice( $stack, 0, $i );
						break;
					}
				}
				continue;
			}

			$nodes[] = array(
				'tag'       => $tag,
				'attrs'     => $attrs,
				'open'      => $at,
				'open_end'  => $end,
				'close'     => $end,
				'close_end' => $end,
				'parent'    => $stack ? $stack[ count( $stack ) - 1 ] : -1,
				'depth'     => count( $stack ),
			);

			// a self closing module has nothing inside
			if ( '/' !== substr( rtrim( $attrs ), -1 ) ) {
				$stack[] = count( $nodes ) - 1;
			}
		}

		return $nodes;
	}

	private function attr( $attrs, $name ) {
		return preg_match( '/\s' . preg_quote( $name, '/' ) . '="([^"]*)"/', $attrs, $m ) ? $m[1] : '';
	}

	/**
	 * Indexes of the children of a node (-1 = top level) that belong to the
	 * layout: sections, rows, columns, and the modules standing in a column.
	 */
	private function children( $nodes, $parent ) {

		$out = array();

		foreach ( $nodes as $i => $n ) {
			if ( $n['parent'] !== $parent ) {
				continue;
			}
			// items inside a module (accordion items, slides) are part of that module
			if ( $parent >= 0 && ! in_array( $nodes[ $parent ]['tag'], self::STRUCTURE, true ) ) {
				continue;
			}
			$out[] = $i;
		}

		return $out;
	}

	/**
	 * The address of a node the way Divi counts: "section.row.column".
	 */
	private function addresses( $nodes ) {

		$out  = array();
		$self = $this;
		$walk = function ( $parent, $prefix ) use ( &$walk, &$out, $nodes, $self ) {
			foreach ( $self->children_public( $nodes, $parent ) as $n => $i ) {
				$out[ $i ] = '' === $prefix ? (string) $n : $prefix . '.' . $n;
				if ( in_array( $nodes[ $i ]['tag'], HUSKY_AGENT_BUILDER_DIVI::STRUCTURE, true ) ) {
					$walk( $i, $out[ $i ] );
				}
			}
		};
		$walk( -1, '' );

		return $out;
	}

	public function children_public( $nodes, $parent ) {
		return $this->children( $nodes, $parent );
	}

	private function is_global( $nodes, $i ) {
		for ( $k = $i; $k >= 0; $k = $nodes[ $k ]['parent'] ) {
			if ( '' !== $this->attr( $nodes[ $k ]['attrs'], 'global_module' ) ) {
				return true;
			}
		}
		return false;
	}

	private function plain( $v, $max = 48 ) {

		$s = HUSKY_AGENT_TOOLS::data_text( wp_strip_all_tags( (string) $v ) );
		$s = trim( preg_replace( '/\s+/', ' ', $s ) );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s ) > $max ) {
			$s = mb_substr( $s, 0, $max - 1 ) . '...';
		}

		return $s;
	}

	private function module_name( $tag ) {

		// the name the owner sees in the Divi Builder. Divi loads its modules only for the requests of its own
		// screens; in any other request asking for a module fails inside Divi, so the answer is taken when it comes
		static $names = array();

		if ( ! array_key_exists( $tag, $names ) ) {
			$names[ $tag ] = '';
			if ( did_action( 'et_builder_ready' ) && class_exists( 'ET_Builder_Element' ) && method_exists( 'ET_Builder_Element', 'get_module' ) ) {
				try {
					$module = ET_Builder_Element::get_module( $tag );
					if ( is_object( $module ) && ! empty( $module->name ) ) {
						$names[ $tag ] = (string) $module->name;
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
		}

		if ( '' !== $names[ $tag ] ) {
			return $names[ $tag ];
		}

		$known = array(
			'et_pb_text'    => 'Text',
			'et_pb_code'    => 'Code',
			'et_pb_image'   => 'Image',
			'et_pb_blurb'   => 'Blurb',
			'et_pb_button'  => 'Button',
			'et_pb_shop'    => 'Woo Products',
			'et_pb_sidebar' => 'Sidebar',
			'et_pb_divider' => 'Divider',
		);

		return isset( $known[ $tag ] ) ? $known[ $tag ] : ucwords( str_replace( '_', ' ', preg_replace( '/^et_pb_/', '', $tag ) ) );
	}

	private function label( $nodes, $i, $content ) {

		$n      = $nodes[ $i ];
		$custom = $this->plain( html_entity_decode( $this->attr( $n['attrs'], 'admin_label' ), ENT_QUOTES ) );
		$kids   = count( $this->children( $nodes, $i ) );
		$global = '' !== $this->attr( $n['attrs'], 'global_module' ) ? ' (saved global element)' : '';

		switch ( $n['tag'] ) {
			case 'et_pb_section':
				$kind = 'on' === $this->attr( $n['attrs'], 'fullwidth' ) ? 'Fullwidth section' : ( 'on' === $this->attr( $n['attrs'], 'specialty' ) ? 'Specialty section' : 'Section' );
				return $kind . ( '' !== $custom && 'section' !== strtolower( $custom ) ? ' "' . $custom . '"' : '' ) . ' - ' . $kids . ' item' . ( 1 === $kids ? '' : 's' ) . ' inside' . $global;
			case 'et_pb_row':
			case 'et_pb_row_inner':
				return 'Row' . ( '' !== $custom && 'row' !== strtolower( $custom ) ? ' "' . $custom . '"' : '' ) . ' - ' . $kids . ' column' . ( 1 === $kids ? '' : 's' ) . $global;
			case 'et_pb_column':
			case 'et_pb_column_inner':
				$type = $this->attr( $n['attrs'], 'type' );
				return 'Column' . ( preg_match( '/^(\d+)_(\d+)$/', $type, $m ) ? ' - ' . $m[1] . '/' . $m[2] . ' width' : '' ) . ', ' . $kids . ' item' . ( 1 === $kids ? '' : 's' ) . ' inside';
		}

		$inner = substr( $content, $n['open_end'], max( 0, $n['close'] - $n['open_end'] ) );
		$hint  = '' !== $custom ? $custom : $this->plain( preg_replace( '/\[\/?et_pb_[^\]]*\]/', ' ', $inner ) );

		return $this->module_name( $n['tag'] ) . ' module' . ( '' !== $hint ? ' - "' . $hint . '"' : '' ) . $global;
	}

	public function label_public( $nodes, $i, $content ) {
		return $this->label( $nodes, $i, $content );
	}

	public function summary( $post_id ) {

		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$out     = array(
			'products'   => '',
			'has_filter' => (bool) preg_match( '/\[woof[\s\]]/', $content ),
		);

		if ( preg_match( '/\[(woof_products|products|product_category|recent_products|sale_products|featured_products|best_selling_products|top_rated_products)[\s\]]/', $content, $m ) ) {
			$out['products'] = 'module with [' . $m[1] . ']';
		} elseif ( false !== strpos( $content, '[et_pb_shop' ) ) {
			$out['products'] = 'Divi module "Woo Products" (et_pb_shop)';
		}

		return $out;
	}

	/**
	 * @return array|WP_Error
	 */
	public function structure( $post_id ) {

		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		$nodes   = $this->scan( $content );

		if ( ! $nodes ) {
			return new WP_Error( 'builder_data', 'The Divi layout of this page is empty.' );
		}

		$address = $this->addresses( $nodes );
		$self    = $this;
		$build   = function ( $parent ) use ( &$build, $self, $nodes, $address, $content ) {
			$out = array();
			foreach ( $self->children_public( $nodes, $parent ) as $n => $i ) {
				$row = array(
					'id'       => $address[ $i ],
					'position' => $n + 1,
					'what'     => $self->label_public( $nodes, $i, $content ),
				);
				if ( $self->takes_modules_public( $nodes, $i ) && ! $self->is_global_public( $nodes, $i ) ) {
					$row['can_take_the_filter'] = true;
				}
				if ( in_array( $nodes[ $i ]['tag'], HUSKY_AGENT_BUILDER_DIVI::STRUCTURE, true ) ) {
					$inner = $build( $i );
					if ( $inner ) {
						$row['inside'] = $inner;
					}
				}
				$out[] = $row;
			}
			return $out;
		};

		return array(
			'builder'   => 'Divi ' . $this->version(),
			'structure' => $build( -1 ),
			'how'       => 'Use the id of a column marked can_take_the_filter as "target" (ids are positions: section.row.column, counted from 0) and a position inside it (1 = first). "target": "page" with a position puts the filter into a new section of its own between the sections of the page.',
			'summary'   => $this->summary( $post_id ),
		);
	}

	public function is_global_public( $nodes, $i ) {
		return $this->is_global( $nodes, $i );
	}

	/**
	 * Whether a node is a column that holds modules directly. The wide column
	 * of a specialty section holds rows of its own: its inner columns take
	 * the modules.
	 */
	private function takes_modules( $nodes, $i ) {

		if ( ! in_array( $nodes[ $i ]['tag'], self::COLUMNS, true ) ) {
			return false;
		}

		if ( '' !== $this->attr( $nodes[ $i ]['attrs'], 'specialty_columns' ) ) {
			return false;
		}

		foreach ( $this->children( $nodes, $i ) as $k ) {
			if ( 'et_pb_row_inner' === $nodes[ $k ]['tag'] ) {
				return false;
			}
		}

		return true;
	}

	public function takes_modules_public( $nodes, $i ) {
		return $this->takes_modules( $nodes, $i );
	}

	/**
	 * Layouts of the Divi Theme Builder that are assigned to the shop and the
	 * product archives. Read only.
	 */
	public function theme_templates() {

		if ( ! post_type_exists( 'et_template' ) ) {
			return array();
		}

		$out = array();

		foreach ( get_posts(
			array(
				'post_type'      => 'et_template',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			)
		) as $p ) {
			$use = array_filter( array_map( 'strval', (array) get_post_meta( $p->ID, '_et_use_on', false ) ) );
			if ( ! preg_grep( '/woocommerce|product/', $use ) ) {
				continue;
			}
			$out[] = array(
				'id'         => intval( $p->ID ),
				'title'      => HUSKY_AGENT_TOOLS::data_text( $p->post_title ),
				'builder'    => 'Divi Theme Builder',
				'type'       => 'template',
				'status'     => $p->post_status,
				'conditions' => array_values( $use ),
				'note'       => 'Listed for information. Layouts of the Divi Theme Builder are not changed by this connection: the owner adds a Code module with the shortcode to the layout himself.',
			);
		}

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// checking

	/**
	 * Everything that must hold before the page is touched.
	 *
	 * @return array|WP_Error array( content, nodes )
	 */
	private function ready( $post_id ) {

		$ok = $this->supported();
		if ( true !== $ok ) {
			return new WP_Error( 'builder_unsupported', $ok );
		}

		// without the right for unfiltered HTML WordPress itself rewrites the content on save
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'unfiltered_html' ) ) {
			return new WP_Error( 'forbidden', 'Changing a Divi page needs a user who may edit this page and post unfiltered HTML.' );
		}

		if ( ! et_pb_is_pagebuilder_used( $post_id ) ) {
			return new WP_Error( 'not_builder_page', 'This page is not built with the Divi Builder.' );
		}

		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post_id ) ) {
			return new WP_Error( 'builder_draft', 'This page is being edited by another user right now. The owner finishes that first.' );
		}

		// the Divi Builder keeps unsaved work as an autosave of the post
		$post = get_post( $post_id );
		foreach ( (array) wp_get_post_revisions( $post_id, array( 'posts_per_page' => 5 ) ) as $rev ) {
			if ( false !== strpos( $rev->post_name, 'autosave' ) && strtotime( $rev->post_modified_gmt ) > strtotime( $post->post_modified_gmt ) && $rev->post_content !== $post->post_content ) {
				return new WP_Error( 'builder_draft', 'This page has unsaved changes in the Divi Builder (a newer autosave). The owner saves or discards them first.' );
			}
		}

		if ( 'on' === get_post_meta( $post_id, '_et_pb_use_ab_testing', true ) ) {
			return new WP_Error( 'builder_unsupported', 'A split test of Divi is running on this page. The page is not changed while it runs: the owner gets a shortcode instead.' );
		}

		$content = (string) $post->post_content;
		$nodes   = $this->scan( $content );

		if ( ! $nodes || 'et_pb_section' !== $nodes[0]['tag'] ) {
			return new WP_Error( 'builder_data', 'The Divi layout of this page is empty or cannot be read.' );
		}

		// every opened level of the layout must be closed, else the positions cannot be trusted
		foreach ( $nodes as $n ) {
			if ( in_array( $n['tag'], self::STRUCTURE, true ) && $n['close'] === $n['open_end'] && $n['close_end'] === $n['open_end'] ) {
				return new WP_Error( 'builder_data', 'The Divi layout of this page is not well formed (a section, row or column is not closed), so it is not changed.' );
			}
		}

		return array( $content, $nodes );
	}

	/**
	 * @return array|WP_Error array( 'where' => text, 'target' => id, 'position' => 0-based )
	 */
	public function locate( $post_id, $target, $position ) {

		$ready = $this->ready( $post_id );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		list( $content, $nodes ) = $ready;

		$target   = (string) $target;
		$position = max( 1, intval( $position ) );

		if ( '' === $target || 'page' === $target ) {
			$count = count( $this->children( $nodes, -1 ) );
			$pos   = min( $position, $count + 1 );
			return array(
				'target'   => 'page',
				'position' => $pos - 1,
				'where'    => 'a new section of its own, number ' . $pos . ' among the ' . $count . ' section(s) of the page',
			);
		}

		$index = array_search( $target, $this->addresses( $nodes ), true );

		if ( false === $index ) {
			return new WP_Error( 'bad_argument', 'The page has no element with the id "' . HUSKY_AGENT_TOOLS::data_text( $target ) . '". Take the id from the structure of the page.' );
		}

		if ( ! $this->takes_modules( $nodes, $index ) ) {
			return new WP_Error( 'bad_argument', 'The element "' . $this->label( $nodes, $index, $content ) . '" cannot hold a module directly. Choose a column marked can_take_the_filter.' );
		}

		if ( $this->is_global( $nodes, $index ) ) {
			return new WP_Error( 'bad_argument', 'This column belongs to a saved global element of the Divi Library that is shared between pages. Choose another column or "page".' );
		}

		$count = count( $this->children( $nodes, $index ) );
		$pos   = min( $position, $count + 1 );

		return array(
			'target'   => $target,
			'position' => $pos - 1,
			'where'    => 'inside ' . $this->label( $nodes, $index, $content ) . ' of ' . $this->label( $nodes, $nodes[ $index ]['parent'], $content ) . ', as item ' . $pos . ' of ' . ( $count + 1 ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// insert and undo

	/**
	 * The text of the Code module (and of a section around it), written by
	 * Divi's own serializer when it is loaded in this request.
	 */
	private function piece( $shortcode, $with_section ) {

		$v      = $this->version();
		$module = array(
			'type'    => self::MODULE,
			'attrs'   => array(
				'_builder_version' => $v,
				'admin_label'      => self::LABEL, // the name in the layers view of the builder
			),
			'content' => (string) $shortcode,
		);
		$tree   = array( $module );

		if ( $with_section ) {
			$tree = array(
				array(
					'type'    => 'et_pb_section',
					'attrs'   => array( '_builder_version' => $v ),
					'content' => array(
						array(
							'type'    => 'et_pb_row',
							'attrs'   => array( '_builder_version' => $v ),
							'content' => array(
								array(
									'type'    => 'et_pb_column',
									'attrs'   => array(
										'type'             => '4_4',
										'_builder_version' => $v,
									),
									'content' => array( $module ),
								),
							),
						),
					),
				),
			);
		}

		if ( function_exists( 'et_fb_process_to_shortcode' ) ) {
			try {
				$text = (string) et_fb_process_to_shortcode( $tree, array(), '', false );
				// the serializer must have kept our shortcode as it is
				if ( false !== strpos( $text, '[' . self::MODULE . ' ' ) && false !== strpos( $text, (string) $shortcode ) ) {
					return $text;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		// the same text by hand, for a request in which Divi did not load its builder functions
		$code = '[' . self::MODULE . ' _builder_version="' . $v . '" admin_label="' . self::LABEL . '"]' . $shortcode . '[/' . self::MODULE . ']';

		return $with_section ? '[et_pb_section fb_built="1" _builder_version="' . $v . '"][et_pb_row _builder_version="' . $v . '"][et_pb_column type="4_4" _builder_version="' . $v . '"]' . $code . '[/et_pb_column][/et_pb_row][/et_pb_section]' : $code;
	}

	/**
	 * Meta rows of Divi exactly as stored: key => raw string.
	 */
	private function raw_meta( $post_id ) {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s ORDER BY meta_id", $post_id, $wpdb->esc_like( '_et_' ) . '%' ) );
		$out  = array();

		foreach ( (array) $rows as $r ) {
			if ( ! isset( $out[ $r->meta_key ] ) ) {
				$out[ $r->meta_key ] = (string) $r->meta_value;
			}
		}

		return $out;
	}

	private function backup( $post_id ) {

		$meta = array();
		foreach ( $this->raw_meta( $post_id ) as $key => $value ) {
			$meta[ $key ] = base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary safe storage of the raw rows
		}

		return array(
			'builder' => 'divi',
			'version' => $this->version(),
			'post_id' => intval( $post_id ),
			'content' => base64_encode( (string) get_post_field( 'post_content', $post_id, 'raw' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'meta'    => $meta,
		);
	}

	public function state( $post_id ) {
		return md5( (string) get_post_field( 'post_content', $post_id, 'raw' ) );
	}

	public function changed_since( $post_id, $undo ) {
		return ! isset( $undo['after_md5'] ) || $undo['after_md5'] !== $this->state( $post_id );
	}

	/**
	 * Stores the content the way the Divi Builder does on "Save" and lets
	 * Divi drop its caches of the page.
	 *
	 * @return true|WP_Error
	 */
	private function save( $post_id, $content ) {

		$r = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $content ),
			),
			true
		);

		if ( is_wp_error( $r ) ) {
			return $r;
		}

		clean_post_cache( $post_id );

		if ( (string) get_post_field( 'post_content', $post_id, 'raw' ) !== $content ) {
			return new WP_Error( 'builder_save_failed', 'WordPress stored the content differently than it was sent.' );
		}

		// what Divi fires after its own save
		do_action( 'et_save_post', $post_id );

		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( $post_id, 'all' );
		}

		return true;
	}

	/**
	 * Inserts Divi's Code module with the shortcode.
	 *
	 * @return array|WP_Error array( 'undo' => data for undo(), 'element_id' => id, 'where' => text )
	 */
	public function insert( $post_id, $target, $position, $shortcode ) {

		$place = $this->locate( $post_id, $target, $position );
		if ( is_wp_error( $place ) ) {
			return $place;
		}

		list( $content, $nodes ) = $this->ready( $post_id );

		$backup = $this->backup( $post_id );
		$page   = 'page' === $place['target'];
		$piece  = $this->piece( $shortcode, $page );

		if ( $page ) {
			$tops = $this->children( $nodes, -1 );
			$at   = isset( $tops[ $place['position'] ] ) ? $nodes[ $tops[ $place['position'] ] ]['open'] : $nodes[ $tops[ count( $tops ) - 1 ] ]['close_end'];
		} else {
			$index = array_search( $place['target'], $this->addresses( $nodes ), true );
			$kids  = $this->children( $nodes, $index );
			$at    = isset( $kids[ $place['position'] ] ) ? $nodes[ $kids[ $place['position'] ] ]['open'] : $nodes[ $index ]['close'];
		}

		// only the new module is added: every other byte of the page stays
		$new = substr( $content, 0, $at ) . $piece . substr( $content, $at );

		// the layout must read the same as before plus exactly our nodes
		$before = count( $nodes );
		$after  = count( $this->scan( $new ) );
		if ( $after !== $before + ( $page ? 4 : 1 ) ) {
			return new WP_Error( 'builder_save_failed', 'The page would not read as expected after the change, so it was not changed.' );
		}

		$saved = $this->save( $post_id, $new );
		if ( is_wp_error( $saved ) ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'The page was not saved: ' . $saved->get_error_message() . ' It was put back as it was.' );
		}

		$backup['after_md5']  = md5( $new );
		$backup['element_id'] = self::LABEL;
		$backup['piece']      = base64_encode( $piece ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$backup['wrapper_id'] = $page ? 'section' : '';

		return array(
			'undo'       => $backup,
			'element_id' => self::MODULE . ' "' . self::LABEL . '"',
			'where'      => $place['where'],
		);
	}

	/**
	 * Takes out only the module the insert added (and the section made for
	 * it, when nothing else was put into that section since). For a page
	 * that was edited after the placement: the later edits stay.
	 *
	 * @return array|WP_Error array( 'removed' => bool )
	 */
	public function remove( $post_id, $undo ) {

		$ready = $this->ready( $post_id );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		list( $content, $nodes ) = $ready;

		$piece = isset( $undo['piece'] ) ? (string) base64_decode( $undo['piece'], true ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$from  = -1;
		$to    = -1;

		if ( '' !== $piece && 1 === substr_count( $content, $piece ) ) {
			// the text is still there as it was written
			$from = strpos( $content, $piece );
			$to   = $from + strlen( $piece );
		} else {
			// the builder saved the page since and rewrote the module: find it by its name
			foreach ( $nodes as $i => $n ) {
				if ( self::MODULE !== $n['tag'] || self::LABEL !== html_entity_decode( $this->attr( $n['attrs'], 'admin_label' ), ENT_QUOTES ) ) {
					continue;
				}
				if ( ! preg_match( '/\[woof[\s\]]/', substr( $content, $n['open_end'], max( 0, $n['close'] - $n['open_end'] ) ) ) ) {
					continue;
				}
				$from = $n['open'];
				$to   = $n['close_end'];
				// the section made for it goes too when it holds no other module
				if ( ! empty( $undo['wrapper_id'] ) ) {
					$section = $i;
					while ( $section >= 0 && 'et_pb_section' !== $nodes[ $section ]['tag'] ) {
						$section = $nodes[ $section ]['parent'];
					}
					$others = 0;
					foreach ( $nodes as $k => $m ) {
						if ( $k !== $i && ! in_array( $m['tag'], self::STRUCTURE, true ) && $m['open'] > $nodes[ $section ]['open'] && $m['open'] < $nodes[ $section ]['close'] ) {
							++$others;
						}
					}
					if ( $section >= 0 && 0 === $others ) {
						$from = $nodes[ $section ]['open'];
						$to   = $nodes[ $section ]['close_end'];
					}
				}
				break;
			}
		}

		if ( $from < 0 ) {
			return array( 'removed' => false );
		}

		$backup = $this->backup( $post_id );
		$saved  = $this->save( $post_id, substr( $content, 0, $from ) . substr( $content, $to ) );

		if ( is_wp_error( $saved ) ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'The page was not saved: ' . $saved->get_error_message() . ' It was left as it was.' );
		}

		return array( 'removed' => true );
	}

	/**
	 * @return array|WP_Error array( 'restored' => true, 'same_bytes' => bool )
	 */
	public function undo( $post_id, $undo ) {

		if ( ! is_array( $undo ) || ! isset( $undo['meta'], $undo['content'], $undo['post_id'] ) || intval( $undo['post_id'] ) !== intval( $post_id ) ) {
			return new WP_Error( 'bad_undo', 'The stored state does not belong to this page.' );
		}

		$ok = $this->supported();
		if ( true !== $ok ) {
			return new WP_Error( 'builder_unsupported', $ok );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', 'This user may not edit this page.' );
		}

		return $this->restore( $post_id, $undo );
	}

	private function restore( $post_id, $backup ) {

		$old = (string) base64_decode( $backup['content'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( (string) get_post_field( 'post_content', $post_id, 'raw' ) !== $old ) {
			$this->save( $post_id, $old );
		}

		// the meta of Divi as it was (the save hooks of Divi may have touched it)
		$now = $this->raw_meta( $post_id );
		foreach ( array_keys( $now ) as $key ) {
			if ( ! isset( $backup['meta'][ $key ] ) ) {
				delete_post_meta( $post_id, $key );
			}
		}
		foreach ( $backup['meta'] as $key => $b64 ) {
			$raw = (string) base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( ! isset( $now[ $key ] ) || $now[ $key ] !== $raw ) {
				update_post_meta( $post_id, $key, wp_slash( maybe_unserialize( $raw ) ) );
			}
		}

		wp_cache_delete( $post_id, 'post_meta' );
		clean_post_cache( $post_id );

		$now  = $this->raw_meta( $post_id );
		$same = count( $now ) === count( $backup['meta'] ) && (string) get_post_field( 'post_content', $post_id, 'raw' ) === $old;
		foreach ( $backup['meta'] as $key => $b64 ) {
			if ( ! isset( $now[ $key ] ) || base64_encode( $now[ $key ] ) !== $b64 ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$same = false;
			}
		}

		return array(
			'restored'   => true,
			'same_bytes' => $same,
		);
	}
}

HUSKY_AGENT_BUILDERS::register_adapter( 'divi', 'HUSKY_AGENT_BUILDER_DIVI' );
