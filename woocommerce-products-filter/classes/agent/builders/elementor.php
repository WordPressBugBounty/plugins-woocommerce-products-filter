<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Elementor adapter of the administrator agent connection: puts the filter
 * on a page built with Elementor and takes it away again.
 *
 * The page is changed through Elementor's own document API
 * ($document->save()), so Elementor itself validates the elements, rewrites
 * its copy of the content and drops its CSS and element caches. What is
 * inserted is Elementor's standard "Shortcode" widget with a HUSKY shortcode
 * inside; no widget of our own is registered.
 *
 * Before the save every Elementor meta of the page and its post_content are
 * kept. The undo writes them back byte for byte and lets Elementor rebuild
 * its caches. Nothing on disk is written by this class: the CSS file
 * Elementor regenerates is its own cache.
 *
 * Verified on Elementor (free) 4.4. Elementor Pro: the same code path is
 * used, and its Theme Builder templates are listed, but nothing of Pro was
 * run on a licensed copy by the plugin authors.
 */
final class HUSKY_AGENT_BUILDER_ELEMENTOR {

	// meta that is pure cache: never restored, only deleted so Elementor rebuilds it
	const CACHE_META = array( '_elementor_css', '_elementor_element_cache' );

	// element types that may hold a widget directly
	const WIDGET_PARENTS = array( 'container', 'column', 'e-flexbox', 'e-div-block' );

	const MIN_VERSION = '3.16.0';
	const MAX_MAJOR   = 4;

	/**
	 * @return true|string true, or why pages of this Elementor are not changed automatically
	 */
	public function supported() {

		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance ) ) {
			return 'Elementor is not active.';
		}

		if ( version_compare( ELEMENTOR_VERSION, self::MIN_VERSION, '<' ) || intval( ELEMENTOR_VERSION ) > self::MAX_MAJOR ) {
			return 'Elementor ' . ELEMENTOR_VERSION . ' is not a version this connection was verified with (' . self::MIN_VERSION . ' to ' . self::MAX_MAJOR . '.x): the filter is not placed automatically, the owner gets a shortcode instead.';
		}

		$el = \Elementor\Plugin::$instance;

		if ( empty( $el->documents ) || empty( $el->widgets_manager ) || empty( $el->elements_manager ) || ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			return 'This Elementor does not have the programming interface the connection needs: the owner gets a shortcode instead.';
		}

		if ( ! $el->widgets_manager->get_widget_types( 'shortcode' ) ) {
			return 'The Shortcode widget of Elementor is switched off on this site.';
		}

		return true;
	}

	private function el() {
		return \Elementor\Plugin::$instance;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// reading

	/**
	 * The stored tree of a page.
	 *
	 * @return array|WP_Error
	 */
	private function elements( $post_id ) {

		$raw = get_post_meta( $post_id, '_elementor_data', true );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return new WP_Error( 'builder_data', 'The Elementor data of this page is empty or in an old format.' );
		}

		$elements = json_decode( $raw, true );

		if ( ! is_array( $elements ) ) {
			return new WP_Error( 'builder_data', 'The Elementor data of this page cannot be read.' );
		}

		return $elements;
	}

	private function walk( $elements, $cb ) {
		foreach ( (array) $elements as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			call_user_func( $cb, $node );
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$this->walk( $node['elements'], $cb );
			}
		}
	}

	private function all_ids( $elements ) {
		$ids = array();
		$this->walk(
			$elements,
			function ( $node ) use ( &$ids ) {
				$ids[] = isset( $node['id'] ) ? (string) $node['id'] : '';
			}
		);
		return $ids;
	}

	/**
	 * Element types the running Elementor does not know (a widget of a
	 * switched off add-on). Elementor's save drops them without a word, so a
	 * page that has any is not touched.
	 */
	private function unknown_types( $elements ) {

		$unknown = array();
		$el      = $this->el();

		$this->walk(
			$elements,
			function ( $node ) use ( &$unknown, $el ) {
				$type = isset( $node['elType'] ) ? $node['elType'] : '';
				if ( 'widget' === $type ) {
					$w = isset( $node['widgetType'] ) ? $node['widgetType'] : '';
					if ( ! $el->widgets_manager->get_widget_types( $w ) ) {
						$unknown[] = 'widget "' . $w . '"';
					}
				} elseif ( ! $el->elements_manager->get_element_types( $type ) ) {
					$unknown[] = 'element "' . $type . '"';
				}
			}
		);

		return array_values( array_unique( $unknown ) );
	}

	private function plain( $v, $max = 48 ) {

		if ( is_array( $v ) ) {
			// the new (atomic) elements keep a value inside { "$$type": ..., "value": ... }
			$v = isset( $v['value'] ) ? $v['value'] : ( isset( $v['content'] ) ? $v['content'] : '' );
			return $this->plain( $v, $max );
		}

		$s = HUSKY_AGENT_TOOLS::data_text( (string) $v );
		$s = trim( preg_replace( '/\s+/', ' ', $s ) );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s ) > $max ) {
			$s = mb_substr( $s, 0, $max - 1 ) . '...';
		}

		return $s;
	}

	/**
	 * One line about an element as the owner sees it in the Elementor editor.
	 */
	private function label( $node ) {

		$s    = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
		$type = isset( $node['elType'] ) ? $node['elType'] : '';
		$bits = array();

		if ( 'widget' === $type ) {
			$w     = $this->el()->widgets_manager->get_widget_types( isset( $node['widgetType'] ) ? $node['widgetType'] : '' );
			$title = $w ? $w->get_title() : 'Unknown widget';
		} else {
			$e     = $this->el()->elements_manager->get_element_types( $type );
			$title = $e ? $e->get_title() : 'Unknown element';
		}

		// the name the owner gave it in the Structure panel
		$custom = isset( $node['editor_settings']['title'] ) ? $node['editor_settings']['title'] : ( isset( $s['_title'] ) ? $s['_title'] : '' );
		$custom = $this->plain( $custom );

		if ( 'container' === $type ) {
			if ( isset( $s['container_type'] ) && 'grid' === $s['container_type'] ) {
				$bits[] = 'grid';
			} else {
				$dir    = isset( $s['flex_direction'] ) ? (string) $s['flex_direction'] : '';
				$bits[] = ( '' === $dir || 0 === strpos( $dir, 'column' ) ) ? 'items one under another' : 'items side by side';
			}
		} elseif ( 'section' === $type ) {
			$bits[] = count( isset( $node['elements'] ) ? (array) $node['elements'] : array() ) . ' column(s)';
		} elseif ( 'column' === $type && isset( $s['_column_size'] ) ) {
			$bits[] = 'width ' . ( isset( $s['_inline_size'] ) && '' !== $s['_inline_size'] ? $s['_inline_size'] : $s['_column_size'] ) . '%';
		} elseif ( 'widget' === $type ) {
			$hints = array(
				'heading'     => 'title',
				'text-editor' => 'editor',
				'shortcode'   => 'shortcode',
				'button'      => 'text',
				'icon-box'    => 'title_text',
				'image-box'   => 'title_text',
				'e-heading'   => 'title',
				'e-paragraph' => 'paragraph',
				'e-button'    => 'text',
			);
			$wt    = isset( $node['widgetType'] ) ? $node['widgetType'] : '';
			if ( isset( $hints[ $wt ], $s[ $hints[ $wt ] ] ) ) {
				$bits[] = '"' . $this->plain( $s[ $hints[ $wt ] ] ) . '"';
			}
		}

		if ( 'widget' !== $type ) {
			$n      = count( isset( $node['elements'] ) ? (array) $node['elements'] : array() );
			$bits[] = $n . ' item' . ( 1 === $n ? '' : 's' ) . ' inside';
		}

		return $title . ( '' !== $custom ? ' "' . $custom . '"' : '' ) . ( $bits ? ' - ' . implode( ', ', $bits ) : '' );
	}

	/**
	 * What shows products on the page, and whether the filter is already there.
	 */
	public function summary( $post_id ) {

		$elements = $this->elements( $post_id );
		$out      = array(
			'products'   => '',
			'has_filter' => false,
		);

		if ( is_wp_error( $elements ) ) {
			return $out;
		}

		$this->walk(
			$elements,
			function ( $node ) use ( &$out ) {
				if ( ! isset( $node['elType'] ) || 'widget' !== $node['elType'] ) {
					return;
				}
				$wt   = isset( $node['widgetType'] ) ? $node['widgetType'] : '';
				$code = isset( $node['settings']['shortcode'] ) ? (string) $node['settings']['shortcode'] : ( isset( $node['settings']['editor'] ) && is_string( $node['settings']['editor'] ) ? $node['settings']['editor'] : '' );
				if ( preg_match( '/\[woof[\s\]]/', $code ) ) {
					$out['has_filter'] = true;
				}
				if ( '' === $out['products'] ) {
					if ( preg_match( '/\[(woof_products|products|product_category|recent_products|sale_products|featured_products|best_selling_products|top_rated_products)[\s\]]/', $code, $m ) ) {
						$out['products'] = 'Shortcode widget with [' . $m[1] . ']';
					} elseif ( in_array( $wt, array( 'woocommerce-products', 'wc-archive-products', 'woocommerce-product-related', 'loop-grid' ), true ) ) {
						$out['products'] = 'Elementor Pro widget "' . $wt . '"';
					}
				}
				if ( 'wp-widget-woof_widget' === $wt ) {
					$out['has_filter'] = true;
				}
			}
		);

		return $out;
	}

	/**
	 * The structure of a page for the owner: sections, columns, containers
	 * and widgets with readable names, and where a widget can be put.
	 *
	 * @return array|WP_Error
	 */
	public function structure( $post_id ) {

		$elements = $this->elements( $post_id );

		if ( is_wp_error( $elements ) ) {
			return $elements;
		}

		$self  = $this;
		$build = function ( $nodes ) use ( &$build, $self ) {
			$out = array();
			foreach ( (array) $nodes as $i => $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				$type  = isset( $node['elType'] ) ? $node['elType'] : '';
				$row   = array(
					'id'       => isset( $node['id'] ) ? (string) $node['id'] : '',
					'position' => $i + 1,
					'what'     => $self->label_public( $node ),
				);
				$inner = $build( isset( $node['elements'] ) && is_array( $node['elements'] ) ? $node['elements'] : array() );
				if ( in_array( $type, HUSKY_AGENT_BUILDER_ELEMENTOR::WIDGET_PARENTS, true ) ) {
					$row['can_take_the_filter'] = true;
				}
				if ( $inner ) {
					$row['inside'] = $inner;
				}
				$out[] = $row;
			}
			return $out;
		};

		return array(
			'builder'   => 'Elementor ' . ELEMENTOR_VERSION,
			'structure' => $build( $elements ),
			'how'       => 'Use the id of an element marked can_take_the_filter as "target" and a position inside it (1 = first). "target": "page" with a position puts the filter into a new container of its own between the top level elements.',
			'summary'   => $this->summary( $post_id ),
		);
	}

	public function label_public( $node ) {
		return $this->label( $node );
	}

	/**
	 * Theme Builder templates of Elementor Pro that draw the shop and the
	 * product archives. Read only, and not verified on a licensed copy.
	 */
	public function theme_templates() {

		if ( ! post_type_exists( 'elementor_library' ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 30,
				'meta_query'     => array(
					array(
						'key'     => '_elementor_template_type',
						'value'   => array( 'product-archive', 'archive', 'product', 'search-results' ),
						'compare' => 'IN',
					),
				),
			)
		);

		$out = array();

		foreach ( $posts as $p ) {
			$type       = (string) get_post_meta( $p->ID, '_elementor_template_type', true );
			$conditions = get_post_meta( $p->ID, '_elementor_conditions', true );
			$out[]      = array(
				'id'         => intval( $p->ID ),
				'title'      => HUSKY_AGENT_TOOLS::data_text( $p->post_title ),
				'builder'    => 'Elementor Pro Theme Builder',
				'type'       => $type,
				'status'     => $p->post_status,
				'conditions' => is_array( $conditions ) ? array_values( array_map( 'strval', array_filter( $conditions, 'is_scalar' ) ) ) : array(),
				'note'       => 'Listed for information. Templates of Elementor Pro were not verified by the plugin authors on a licensed copy.',
			);
		}

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// checking

	/**
	 * Everything that must hold before the page is touched.
	 *
	 * @return array|WP_Error array( document, elements )
	 */
	private function ready( $post_id ) {

		$ok = $this->supported();
		if ( true !== $ok ) {
			return new WP_Error( 'builder_unsupported', $ok );
		}

		// without these rights Elementor itself rewrites the content of the page on save
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			return new WP_Error( 'forbidden', 'Changing an Elementor page needs an administrator who may post unfiltered HTML: for other users Elementor filters the whole page on save.' );
		}

		$doc = $this->el()->documents->get( $post_id, false );

		if ( ! $doc || ! $doc->is_built_with_elementor() ) {
			return new WP_Error( 'not_builder_page', 'This page is not built with Elementor.' );
		}

		if ( ! $doc->is_editable_by_current_user() ) {
			return new WP_Error( 'forbidden', 'Elementor does not let this user edit this page. The WooCommerce shop page and the posts page cannot be edited with Elementor at all.' );
		}

		if ( $doc->get_newer_autosave() ) {
			return new WP_Error( 'builder_draft', 'This page has unpublished changes in the Elementor editor (a newer draft). The owner publishes or discards them first.' );
		}

		$elements = $this->elements( $post_id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}

		$unknown = $this->unknown_types( $elements );
		if ( $unknown ) {
			return new WP_Error( 'builder_unknown_elements', 'This page holds elements of an add-on that is not active now (' . implode( ', ', array_slice( $unknown, 0, 5 ) ) . '). Elementor would drop them on save, so the page is not changed. The owner activates the add-on, or places the shortcode by hand.' );
		}

		return array( $doc, $elements );
	}

	/**
	 * Finds the target and says in words where the filter would go.
	 *
	 * @return array|WP_Error array( 'where' => text, 'target' => id, 'position' => 0-based )
	 */
	public function locate( $post_id, $target, $position ) {

		$ready = $this->ready( $post_id );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$elements = $ready[1];
		$target   = (string) $target;
		$position = max( 1, intval( $position ) );

		if ( '' === $target || 'page' === $target ) {
			$pos = min( $position, count( $elements ) + 1 );
			return array(
				'target'   => 'page',
				'position' => $pos - 1,
				'where'    => 'a new container of its own, number ' . $pos . ' among the ' . count( $elements ) . ' top level element(s) of the page',
			);
		}

		$found = null;
		$this->walk(
			$elements,
			function ( $node ) use ( &$found, $target ) {
				if ( isset( $node['id'] ) && (string) $node['id'] === $target ) {
					$found = $node;
				}
			}
		);

		if ( null === $found ) {
			return new WP_Error( 'bad_argument', 'The page has no element with the id "' . HUSKY_AGENT_TOOLS::data_text( $target ) . '". Take the id from the structure of the page.' );
		}

		if ( ! in_array( isset( $found['elType'] ) ? $found['elType'] : '', self::WIDGET_PARENTS, true ) ) {
			return new WP_Error( 'bad_argument', 'The element "' . $this->label( $found ) . '" cannot hold a widget directly. Choose a container or a column (marked can_take_the_filter).' );
		}

		$count = count( isset( $found['elements'] ) ? (array) $found['elements'] : array() );
		$pos   = min( $position, $count + 1 );

		return array(
			'target'   => $target,
			'position' => $pos - 1,
			'where'    => 'inside ' . $this->label( $found ) . ', as item ' . $pos . ' of ' . ( $count + 1 ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// raw storage, for the undo

	/**
	 * Meta rows exactly as stored: key => raw string.
	 */
	private function raw_meta( $post_id ) {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND ( meta_key LIKE %s OR meta_key = '_wp_page_template' ) ORDER BY meta_id", $post_id, $wpdb->esc_like( '_elementor' ) . '%' ) );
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
			'builder' => 'elementor',
			'version' => ELEMENTOR_VERSION,
			'post_id' => intval( $post_id ),
			'content' => base64_encode( (string) get_post_field( 'post_content', $post_id, 'raw' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'meta'    => $meta,
		);
	}

	private function clear_cache( $post_id ) {

		delete_post_meta( $post_id, '_elementor_element_cache' );

		$css = \Elementor\Core\Files\CSS\Post::create( $post_id );
		$css->delete();
		$css->update();

		clean_post_cache( $post_id );

		// an Elementor editor that is open on this page learns that it changed behind its back (4.4+)
		if ( class_exists( '\Elementor\Modules\Mcp\Utils\Editor_Sync_State' ) && method_exists( '\Elementor\Modules\Mcp\Utils\Editor_Sync_State', 'set_mcp_mutation' ) ) {
			\Elementor\Modules\Mcp\Utils\Editor_Sync_State::set_mcp_mutation( intval( $post_id ) );
		}
	}

	private function data_md5( $post_id ) {
		$raw = $this->raw_meta( $post_id );
		return isset( $raw['_elementor_data'] ) ? md5( $raw['_elementor_data'] ) : '';
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// insert and undo

	private function new_id( $elements ) {
		$taken = array_flip( $this->all_ids( $elements ) );
		do {
			$id = substr( md5( uniqid( '', true ) . wp_rand() ), 0, 7 );
		} while ( isset( $taken[ $id ] ) );
		return $id;
	}

	/**
	 * Inserts Elementor's Shortcode widget with the shortcode.
	 *
	 * @return array|WP_Error array( 'undo' => data for undo(), 'element_id' => id, 'where' => text )
	 */
	public function insert( $post_id, $target, $position, $shortcode ) {

		$place = $this->locate( $post_id, $target, $position );
		if ( is_wp_error( $place ) ) {
			return $place;
		}

		list( $doc, $elements ) = $this->ready( $post_id );

		$backup = $this->backup( $post_id );
		$before = $this->all_ids( $elements );
		$new_id = $this->new_id( $elements );
		$widget = array(
			'id'         => $new_id,
			'elType'     => 'widget',
			'widgetType' => 'shortcode',
			'settings'   => array(
				'shortcode' => (string) $shortcode,
				'_title'    => 'HUSKY filter', // the name in the Structure panel of the editor
			),
			'elements'   => array(),
		);
		$extra  = 0;

		if ( 'page' === $place['target'] ) {
			// a widget cannot stand at the top level: it gets a wrapper of its own
			if ( $this->el()->experiments->is_feature_active( 'container' ) ) {
				$wrapper = array(
					'id'       => $this->new_id( array_merge( $elements, array( $widget ) ) ),
					'elType'   => 'container',
					'settings' => array(),
					'elements' => array( $widget ),
					'isInner'  => false,
				);
				$extra   = 1;
			} else {
				$col_id  = $this->new_id( array_merge( $elements, array( $widget ) ) );
				$wrapper = array(
					'id'       => $this->new_id( array_merge( $elements, array( $widget, array( 'id' => $col_id ) ) ) ),
					'elType'   => 'section',
					'settings' => array(),
					'isInner'  => false,
					'elements' => array(
						array(
							'id'       => $col_id,
							'elType'   => 'column',
							'settings' => array( '_column_size' => 100 ),
							'elements' => array( $widget ),
							'isInner'  => false,
						),
					),
				);
				$extra   = 2;
			}
			array_splice( $elements, $place['position'], 0, array( $wrapper ) );
		} else {
			$elements = $this->splice_into( $elements, $place['target'], $place['position'], $widget );
		}

		try {
			$ok = $doc->save( array( 'elements' => $elements ) ); // no 'settings' key: page settings and status stay as they are
		} catch ( \Throwable $e ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Elementor refused to save the page: ' . $e->getMessage() . ' The page was left as it was.' );
		}

		$saved = $this->elements( $post_id );
		$after = is_wp_error( $saved ) ? array() : $this->all_ids( $saved );
		$lost  = array_diff( $before, $after );
		$added = array_diff( $after, $before );

		// nothing may be lost and exactly our elements may be new
		if ( true !== $ok || $lost || count( $added ) !== 1 + $extra || ! in_array( $new_id, $added, true ) ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Elementor saved the page differently than expected (' . count( $lost ) . ' element(s) lost). The page was put back as it was.' );
		}

		$this->clear_cache( $post_id );

		$backup['after_md5']  = $this->data_md5( $post_id );
		$backup['element_id'] = $new_id;
		$backup['wrapper_id'] = isset( $wrapper ) ? $wrapper['id'] : '';

		return array(
			'undo'       => $backup,
			'element_id' => $new_id,
			'where'      => $place['where'],
		);
	}

	private function splice_into( $nodes, $target, $position, $widget ) {

		foreach ( $nodes as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( isset( $node['id'] ) && (string) $node['id'] === (string) $target ) {
				$children = isset( $node['elements'] ) && is_array( $node['elements'] ) ? $node['elements'] : array();
				array_splice( $children, min( $position, count( $children ) ), 0, array( $widget ) );
				$nodes[ $i ]['elements'] = $children;
				return $nodes;
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$nodes[ $i ]['elements'] = $this->splice_into( $node['elements'], $target, $position, $widget );
			}
		}

		return $nodes;
	}

	/**
	 * Whether the page is still the one the insert left.
	 */
	public function changed_since( $post_id, $undo ) {
		return ! isset( $undo['after_md5'] ) || $undo['after_md5'] !== $this->data_md5( $post_id );
	}

	/**
	 * A fingerprint of the stored page: a preview is valid while it stays the same.
	 */
	public function state( $post_id ) {
		return $this->data_md5( $post_id );
	}

	/**
	 * Takes out only the element the insert added (and the wrapper made for
	 * it, when nothing else was put into that wrapper since). For a page that
	 * was edited after the placement: the later edits stay.
	 *
	 * @return array|WP_Error array( 'removed' => bool )
	 */
	public function remove( $post_id, $undo ) {

		$ready = $this->ready( $post_id );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		list( $doc, $elements ) = $ready;

		$id      = isset( $undo['element_id'] ) ? (string) $undo['element_id'] : '';
		$wrapper = isset( $undo['wrapper_id'] ) ? (string) $undo['wrapper_id'] : '';
		$before  = $this->all_ids( $elements );

		if ( '' === $id || ! in_array( $id, $before, true ) ) {
			return array( 'removed' => false );
		}

		$backup   = $this->backup( $post_id );
		$elements = $this->drop( $elements, $id );

		// the wrapper goes too when it holds no widget any more
		if ( '' !== $wrapper ) {
			$left = 0;
			$self = $this;
			$this->walk(
				$elements,
				function ( $node ) use ( &$left, $wrapper, $self ) {
					if ( isset( $node['id'] ) && (string) $node['id'] === $wrapper ) {
						$self->walk(
							isset( $node['elements'] ) ? (array) $node['elements'] : array(),
							function ( $inner ) use ( &$left ) {
								if ( isset( $inner['elType'] ) && 'widget' === $inner['elType'] ) {
									++$left;
								}
							}
						);
					}
				}
			);
			if ( 0 === $left ) {
				$elements = $this->drop( $elements, $wrapper );
			}
		}

		$expected = $this->all_ids( $elements );

		try {
			$ok = $doc->save( array( 'elements' => $elements ) );
		} catch ( \Throwable $e ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Elementor refused to save the page: ' . $e->getMessage() . ' The page was left as it was.' );
		}

		$saved = $this->elements( $post_id );
		$after = is_wp_error( $saved ) ? array() : $this->all_ids( $saved );

		// exactly our elements may be gone
		if ( true !== $ok || array_diff( $expected, $after ) || array_diff( $after, $expected ) ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Elementor saved the page differently than expected. The page was put back as it was.' );
		}

		$this->clear_cache( $post_id );

		return array( 'removed' => true );
	}

	/**
	 * The tree without the element with this id (and everything inside it).
	 */
	private function drop( $nodes, $id ) {

		$out = array();

		foreach ( (array) $nodes as $node ) {
			if ( is_array( $node ) && isset( $node['id'] ) && (string) $node['id'] === (string) $id ) {
				continue;
			}
			if ( is_array( $node ) && ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$node['elements'] = $this->drop( $node['elements'], $id );
			}
			$out[] = $node;
		}

		return $out;
	}

	/**
	 * Puts every Elementor meta and the content of the page back as they
	 * were before the insert, byte for byte.
	 *
	 * @return array|WP_Error array( 'restored' => true, 'same_bytes' => bool )
	 */
	public function undo( $post_id, $undo ) {

		if ( ! is_array( $undo ) || ! isset( $undo['meta'], $undo['post_id'] ) || intval( $undo['post_id'] ) !== intval( $post_id ) ) {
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

		$current = $this->raw_meta( $post_id );

		// meta that appeared after the backup goes
		foreach ( array_keys( $current ) as $key ) {
			if ( ! isset( $backup['meta'][ $key ] ) && ! in_array( $key, self::CACHE_META, true ) ) {
				delete_post_meta( $post_id, $key );
			}
		}

		foreach ( $backup['meta'] as $key => $b64 ) {
			if ( in_array( $key, self::CACHE_META, true ) ) {
				continue;
			}
			$raw = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			// update_post_meta() unslashes and serializes: unserialize and slash give the same bytes back
			update_post_meta( $post_id, $key, wp_slash( maybe_unserialize( $raw ) ) );
		}

		$old = base64_decode( $backup['content'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( get_post_field( 'post_content', $post_id, 'raw' ) !== $old ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( $old ),
				)
			);
		}

		$this->clear_cache( $post_id );
		wp_cache_delete( $post_id, 'post_meta' );

		$now  = $this->raw_meta( $post_id );
		$same = true;
		foreach ( $backup['meta'] as $key => $b64 ) {
			if ( in_array( $key, self::CACHE_META, true ) ) {
				continue;
			}
			if ( ! isset( $now[ $key ] ) || base64_encode( $now[ $key ] ) !== $b64 ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$same = false;
			}
		}

		return array(
			'restored'   => true,
			'same_bytes' => $same && get_post_field( 'post_content', $post_id, 'raw' ) === $old,
		);
	}
}

HUSKY_AGENT_BUILDERS::register_adapter( 'elementor', 'HUSKY_AGENT_BUILDER_ELEMENTOR' );
