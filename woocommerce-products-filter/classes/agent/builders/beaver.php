<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Beaver Builder adapter of the administrator agent connection: puts the
 * filter on a page built with Beaver Builder and takes it away again.
 *
 * The page is changed through Beaver Builder's own model (FLBuilderModel):
 * it creates the node, runs the update routine of the module and stores the
 * layout. What is inserted is its standard "HTML" module with a HUSKY
 * shortcode inside (Beaver Builder has no separate shortcode module and runs
 * shortcodes of the whole layout itself); no module of our own is registered.
 *
 * Before the change every Beaver Builder meta of the page is kept. The undo
 * writes it back byte for byte and drops the asset cache of the page, which
 * Beaver Builder rebuilds on the next view (its own cache files under
 * uploads/bb-plugin/cache).
 *
 * Verified on Beaver Builder Lite 2.11. The paid editions use the same
 * model; Beaver Themer layouts (shop and archives) are not handled.
 */
final class HUSKY_AGENT_BUILDER_BEAVER {

	const MIN_VERSION = '2.10.0';
	const MAX_MAJOR   = 2;

	// the module that holds the shortcode, and its setting
	const MODULE  = 'html';
	const SETTING = 'html';

	/**
	 * @return true|string true, or why pages of this Beaver Builder are not changed automatically
	 */
	public function supported() {

		if ( ! defined( 'FL_BUILDER_VERSION' ) || ! class_exists( 'FLBuilderModel' ) ) {
			return 'Beaver Builder is not active.';
		}

		$version = (string) FL_BUILDER_VERSION;

		// development copies carry a placeholder instead of a number
		if ( ! preg_match( '/^\d+\.\d+/', $version ) || version_compare( $version, self::MIN_VERSION, '<' ) || intval( $version ) > self::MAX_MAJOR ) {
			return 'Beaver Builder ' . $version . ' is not a version this connection was verified with (' . self::MIN_VERSION . ' to ' . self::MAX_MAJOR . '.x): the filter is not placed automatically, the owner gets a shortcode instead.';
		}

		foreach ( array( 'set_post_id', 'reset_post_id', 'get_layout_data', 'update_layout_data', 'add_module', 'add_row', 'delete_node', 'get_module_defaults', 'delete_all_asset_cache', 'slash_settings', 'is_builder_enabled', 'is_node_global' ) as $method ) {
			if ( ! method_exists( 'FLBuilderModel', $method ) ) {
				return 'This Beaver Builder does not have the programming interface the connection needs: the owner gets a shortcode instead.';
			}
		}

		if ( empty( FLBuilderModel::$modules[ self::MODULE ] ) ) {
			return 'The HTML module of Beaver Builder is switched off on this site.';
		}

		return true;
	}

	public function theme_templates() {
		return array();
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// reading

	/**
	 * The published layout: node id => node object.
	 */
	private function data( $post_id ) {
		$data = FLBuilderModel::get_layout_data( 'published', $post_id );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Children of a node in their order. Column groups are a technical level
	 * the owner does not see as an item of its own: they are passed through.
	 */
	private function children( $data, $parent ) {

		$list = array();

		foreach ( $data as $n ) {
			$p = isset( $n->parent ) && null !== $n->parent ? (string) $n->parent : '';
			if ( $p === (string) $parent ) {
				$list[] = $n;
			}
		}

		usort(
			$list,
			function ( $a, $b ) {
				return intval( isset( $a->position ) ? $a->position : 0 ) - intval( isset( $b->position ) ? $b->position : 0 );
			}
		);

		$out = array();
		foreach ( $list as $n ) {
			if ( 'column-group' === $n->type ) {
				$out = array_merge( $out, $this->children( $data, $n->node ) );
			} else {
				$out[] = $n;
			}
		}

		return $out;
	}

	private function plain( $v, $max = 48 ) {

		$s = HUSKY_AGENT_TOOLS::data_text( is_scalar( $v ) ? (string) $v : '' );
		$s = trim( preg_replace( '/\s+/', ' ', $s ) );

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s ) > $max ) {
			$s = mb_substr( $s, 0, $max - 1 ) . '...';
		}

		return $s;
	}

	private function label( $data, $n ) {

		$s = isset( $n->settings ) && is_object( $n->settings ) ? $n->settings : new stdClass();

		if ( 'module' === $n->type ) {
			$slug = isset( $s->type ) ? (string) $s->type : '';
			$mod  = isset( FLBuilderModel::$modules[ $slug ] ) ? FLBuilderModel::$modules[ $slug ] : null;
			$hint = '';
			foreach ( array( 'html', 'text', 'heading', 'title' ) as $key ) {
				if ( isset( $s->$key ) && is_string( $s->$key ) && '' !== trim( $s->$key ) ) {
					$hint = $this->plain( $s->$key );
					break;
				}
			}
			return ( $mod && ! empty( $mod->name ) ? $mod->name : ( '' !== $slug ? $slug : 'Unknown' ) ) . ' module' . ( '' !== $hint ? ' - "' . $hint . '"' : '' );
		}

		$inside = count( $this->children( $data, $n->node ) );

		if ( 'column' === $n->type ) {
			return 'Column' . ( isset( $s->size ) ? ' - width ' . $s->size . '%' : '' ) . ', ' . $inside . ' item' . ( 1 === $inside ? '' : 's' ) . ' inside';
		}

		if ( 'row' === $n->type ) {
			return 'Row - ' . $inside . ' column' . ( 1 === $inside ? '' : 's' );
		}

		return ucfirst( (string) $n->type );
	}

	public function summary( $post_id ) {

		$out = array(
			'products'   => '',
			'has_filter' => false,
		);

		if ( true !== $this->supported() ) {
			return $out;
		}

		foreach ( $this->data( $post_id ) as $n ) {
			if ( 'module' !== $n->type || ! isset( $n->settings ) ) {
				continue;
			}
			$code = '';
			foreach ( array( 'html', 'text' ) as $key ) {
				if ( isset( $n->settings->$key ) && is_string( $n->settings->$key ) ) {
					$code .= ' ' . $n->settings->$key;
				}
			}
			if ( preg_match( '/\[woof[\s\]]/', $code ) ) {
				$out['has_filter'] = true;
			}
			if ( '' === $out['products'] && preg_match( '/\[(woof_products|products|product_category|recent_products|sale_products|featured_products|best_selling_products|top_rated_products)[\s\]]/', $code, $m ) ) {
				$out['products'] = 'module with [' . $m[1] . ']';
			}
			if ( '' === $out['products'] && isset( $n->settings->type ) && in_array( $n->settings->type, array( 'woocommerce', 'post-grid' ), true ) ) {
				$out['products'] = 'Beaver Builder module "' . $n->settings->type . '"';
			}
		}

		return $out;
	}

	/**
	 * @return array|WP_Error
	 */
	public function structure( $post_id ) {

		$data = $this->data( $post_id );

		if ( ! $data ) {
			return new WP_Error( 'builder_data', 'The Beaver Builder layout of this page is empty.' );
		}

		$self  = $this;
		$build = function ( $parent ) use ( &$build, $self, $data ) {
			$out = array();
			foreach ( $self->children_public( $data, $parent ) as $i => $n ) {
				$row = array(
					'id'       => (string) $n->node,
					'position' => $i + 1,
					'what'     => $self->label_public( $data, $n ),
				);
				if ( 'column' === $n->type && ! FLBuilderModel::is_node_global( $n ) ) {
					$row['can_take_the_filter'] = true;
				}
				$inner = $build( $n->node );
				if ( $inner ) {
					$row['inside'] = $inner;
				}
				$out[] = $row;
			}
			return $out;
		};

		return array(
			'builder'   => 'Beaver Builder ' . FL_BUILDER_VERSION,
			'structure' => $build( '' ),
			'how'       => 'Use the id of a column marked can_take_the_filter as "target" and a position inside it (1 = first). "target": "page" with a position puts the filter into a new row of its own between the rows of the page.',
			'summary'   => $this->summary( $post_id ),
		);
	}

	public function children_public( $data, $parent ) {
		return $this->children( $data, $parent );
	}

	public function label_public( $data, $n ) {
		return $this->label( $data, $n );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// checking

	/**
	 * Meta rows of Beaver Builder exactly as stored: key => raw string.
	 */
	private function raw_meta( $post_id ) {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s ORDER BY meta_id", $post_id, $wpdb->esc_like( '_fl_builder' ) . '%' ) );
		$out  = array();

		foreach ( (array) $rows as $r ) {
			if ( ! isset( $out[ $r->meta_key ] ) ) {
				$out[ $r->meta_key ] = (string) $r->meta_value;
			}
		}

		return $out;
	}

	/**
	 * Everything that must hold before the page is touched.
	 *
	 * @return array|WP_Error the published layout
	 */
	private function ready( $post_id ) {

		$ok = $this->supported();
		if ( true !== $ok ) {
			return new WP_Error( 'builder_unsupported', $ok );
		}

		// Beaver Builder's model checks no rights itself
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'unfiltered_html' ) ) {
			return new WP_Error( 'forbidden', 'Changing a Beaver Builder page needs a user who may edit this page and post unfiltered HTML.' );
		}

		if ( ! FLBuilderModel::is_builder_enabled( $post_id ) ) {
			return new WP_Error( 'not_builder_page', 'This page is not built with Beaver Builder.' );
		}

		// somebody has the page open in an editor right now
		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post_id ) ) {
			return new WP_Error( 'builder_draft', 'This page is being edited by another user right now. The owner finishes that first.' );
		}

		$raw = $this->raw_meta( $post_id );

		// the editor works on a draft copy; when it differs, there are unpublished changes
		if ( isset( $raw['_fl_builder_draft'], $raw['_fl_builder_data'] ) && $raw['_fl_builder_draft'] !== $raw['_fl_builder_data'] ) {
			return new WP_Error( 'builder_draft', 'This page has unpublished changes in the Beaver Builder editor. The owner publishes or discards them first.' );
		}

		$data = $this->data( $post_id );
		if ( ! $data ) {
			return new WP_Error( 'builder_data', 'The Beaver Builder layout of this page is empty or cannot be read.' );
		}

		return $data;
	}

	/**
	 * @return array|WP_Error array( 'where' => text, 'target' => id, 'position' => 0-based )
	 */
	public function locate( $post_id, $target, $position ) {

		$data = $this->ready( $post_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$target   = (string) $target;
		$position = max( 1, intval( $position ) );

		if ( '' === $target || 'page' === $target ) {
			$rows = count( $this->children( $data, '' ) );
			$pos  = min( $position, $rows + 1 );
			return array(
				'target'   => 'page',
				'position' => $pos - 1,
				'where'    => 'a new row of its own, number ' . $pos . ' among the ' . $rows . ' row(s) of the page',
			);
		}

		if ( ! isset( $data[ $target ] ) ) {
			return new WP_Error( 'bad_argument', 'The page has no element with the id "' . HUSKY_AGENT_TOOLS::data_text( $target ) . '". Take the id from the structure of the page.' );
		}

		$node = $data[ $target ];

		if ( 'column' !== $node->type ) {
			return new WP_Error( 'bad_argument', 'The element "' . $this->label( $data, $node ) . '" cannot hold a module directly. Choose a column (marked can_take_the_filter).' );
		}

		// a saved (global) row or column is shared between pages: it is not changed from one page
		if ( FLBuilderModel::is_node_global( $node ) ) {
			return new WP_Error( 'bad_argument', 'This column belongs to a saved global element that is shared between pages. Choose another column or "page".' );
		}

		$count = count( $this->children( $data, $target ) );
		$pos   = min( $position, $count + 1 );

		return array(
			'target'   => $target,
			'position' => $pos - 1,
			'where'    => 'inside ' . $this->label( $data, $node ) . ', as item ' . $pos . ' of ' . ( $count + 1 ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// insert and undo

	private function backup( $post_id ) {

		$meta = array();
		foreach ( $this->raw_meta( $post_id ) as $key => $value ) {
			$meta[ $key ] = base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary safe storage of the raw rows
		}

		return array(
			'builder' => 'beaver',
			'version' => (string) FL_BUILDER_VERSION,
			'post_id' => intval( $post_id ),
			'meta'    => $meta,
		);
	}

	private function data_md5( $post_id ) {
		$raw = $this->raw_meta( $post_id );
		return isset( $raw['_fl_builder_data'] ) ? md5( $raw['_fl_builder_data'] ) : '';
	}

	public function state( $post_id ) {
		return $this->data_md5( $post_id );
	}

	public function changed_since( $post_id, $undo ) {
		return ! isset( $undo['after_md5'] ) || $undo['after_md5'] !== $this->data_md5( $post_id );
	}

	/**
	 * The editor of Beaver Builder works on a draft copy of the layout. When
	 * one exists it must follow, or the next "Publish" in the editor would
	 * silently bring the old layout back.
	 */
	private function sync_draft( $post_id, $had_draft ) {
		if ( $had_draft ) {
			FLBuilderModel::update_layout_data( FLBuilderModel::get_layout_data( 'published', $post_id ), 'draft', $post_id );
		}
		FLBuilderModel::delete_all_asset_cache( $post_id );
		wp_cache_delete( $post_id, 'post_meta' );
		clean_post_cache( $post_id );
	}

	/**
	 * Inserts Beaver Builder's HTML module with the shortcode.
	 *
	 * @return array|WP_Error array( 'undo' => data for undo(), 'element_id' => id, 'where' => text )
	 */
	public function insert( $post_id, $target, $position, $shortcode ) {

		$place = $this->locate( $post_id, $target, $position );
		if ( is_wp_error( $place ) ) {
			return $place;
		}

		$before    = array_keys( $this->data( $post_id ) );
		$backup    = $this->backup( $post_id );
		$had_draft = isset( $backup['meta']['_fl_builder_draft'] );
		$wrapper   = '';
		$extra     = 0;
		$error     = '';
		$module    = null;

		FLBuilderModel::set_post_id( $post_id );

		try {
			$parent = $place['target'];

			if ( 'page' === $parent ) {
				// a module cannot stand between the rows: it gets a row with one column of its own
				$row     = FLBuilderModel::add_row( '1-col', $place['position'] );
				$wrapper = is_object( $row ) && isset( $row->node ) ? (string) $row->node : '';
				$parent  = '';
				$fresh = $this->data( $post_id );
				foreach ( $fresh as $n ) {
					if ( 'column' === $n->type && isset( $n->parent, $fresh[ $n->parent ] ) && (string) $fresh[ $n->parent ]->parent === $wrapper ) {
						$parent = (string) $n->node;
						break;
					}
				}
				if ( '' === $wrapper || '' === $parent ) {
					$error = 'Beaver Builder did not create the row for the filter.';
				}
				$extra = 3; // row, column group, column
			}

			if ( '' === $error ) {
				$settings                    = FLBuilderModel::get_module_defaults( self::MODULE );
				$settings->{ self::SETTING } = (string) $shortcode;
				$module                      = FLBuilderModel::add_module( self::MODULE, $settings, $parent, 'page' === $place['target'] ? 0 : $place['position'] );
				if ( ! is_object( $module ) || empty( $module->node ) ) {
					$error = 'Beaver Builder did not create the module.';
				}
			}
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
		}

		FLBuilderModel::reset_post_id();

		$after = array_keys( $this->data( $post_id ) );
		$lost  = array_diff( $before, $after );
		$added = array_diff( $after, $before );

		// nothing may be lost and exactly our nodes may be new
		if ( '' !== $error || $lost || count( $added ) !== 1 + $extra ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Beaver Builder did not store the page as expected' . ( '' !== $error ? ' (' . $error . ')' : '' ) . '. The page was put back as it was.' );
		}

		$this->sync_draft( $post_id, $had_draft );

		$backup['after_md5']  = $this->data_md5( $post_id );
		$backup['element_id'] = (string) $module->node;
		$backup['wrapper_id'] = $wrapper;

		return array(
			'undo'       => $backup,
			'element_id' => (string) $module->node,
			'where'      => $place['where'],
		);
	}

	/**
	 * Takes out only the module the insert added (and the row made for it,
	 * when nothing else was put into that row since).
	 *
	 * @return array|WP_Error array( 'removed' => bool )
	 */
	public function remove( $post_id, $undo ) {

		$data = $this->ready( $post_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$id      = isset( $undo['element_id'] ) ? (string) $undo['element_id'] : '';
		$wrapper = isset( $undo['wrapper_id'] ) ? (string) $undo['wrapper_id'] : '';

		if ( '' === $id || ! isset( $data[ $id ] ) || 'module' !== $data[ $id ]->type ) {
			return array( 'removed' => false );
		}

		$backup    = $this->backup( $post_id );
		$had_draft = isset( $backup['meta']['_fl_builder_draft'] );
		$error     = '';

		FLBuilderModel::set_post_id( $post_id );

		try {
			FLBuilderModel::delete_node( $id );

			if ( '' !== $wrapper ) {
				$fresh   = $this->data( $post_id );
				$modules = 0;
				foreach ( $fresh as $n ) {
					if ( 'module' !== $n->type ) {
						continue;
					}
					// walk up to see whether this module sits inside our row
					$p = isset( $n->parent ) ? (string) $n->parent : '';
					for ( $i = 0; $i < 12 && '' !== $p && isset( $fresh[ $p ] ); $i++ ) {
						if ( $p === $wrapper ) {
							++$modules;
							break;
						}
						$p = isset( $fresh[ $p ]->parent ) ? (string) $fresh[ $p ]->parent : '';
					}
				}
				if ( 0 === $modules && isset( $fresh[ $wrapper ] ) ) {
					FLBuilderModel::delete_node( $wrapper );
				}
			}
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
		}

		FLBuilderModel::reset_post_id();

		if ( '' !== $error || isset( $this->data( $post_id )[ $id ] ) ) {
			$this->restore( $post_id, $backup );
			return new WP_Error( 'builder_save_failed', 'Beaver Builder did not remove the module' . ( '' !== $error ? ' (' . $error . ')' : '' ) . '. The page was left as it was.' );
		}

		$this->sync_draft( $post_id, $had_draft );

		return array( 'removed' => true );
	}

	/**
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

		foreach ( array_keys( $this->raw_meta( $post_id ) ) as $key ) {
			if ( ! isset( $backup['meta'][ $key ] ) ) {
				delete_metadata( 'post', $post_id, $key );
			}
		}

		foreach ( $backup['meta'] as $key => $b64 ) {
			$raw = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			// the layout is an array of objects: wp_slash() does not go into objects, Beaver Builder's own slashing does
			update_metadata( 'post', $post_id, $key, FLBuilderModel::slash_settings( maybe_unserialize( $raw ) ) );
		}

		FLBuilderModel::delete_all_asset_cache( $post_id );
		wp_cache_delete( $post_id, 'post_meta' );
		clean_post_cache( $post_id );

		$now  = $this->raw_meta( $post_id );
		$same = count( $now ) === count( $backup['meta'] );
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

HUSKY_AGENT_BUILDERS::register_adapter( 'beaver', 'HUSKY_AGENT_BUILDER_BEAVER' );
