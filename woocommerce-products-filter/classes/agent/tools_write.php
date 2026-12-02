<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Tools of the administrator agent connection that change the HUSKY settings.
 *
 * Nothing is written without a preview and a confirmation: preview_settings
 * checks the changes against the settings schema and shows "was / becomes",
 * apply_settings writes exactly that preview, and only while the settings
 * are still the ones the preview was made for. A snapshot is taken before
 * every write and any snapshot can be restored, the rollback included.
 *
 * Only keys of the schema that are marked writable are accepted, and only
 * values that fit their type. The write itself goes through the functions the
 * settings page uses: HUSKY::store_settings() for the settings array,
 * WC_Admin_Settings::save_fields() for the standalone options, and the same
 * sanitizer for every value.
 */
final class HUSKY_AGENT_TOOLS_WRITE {

	const PREVIEW_TTL    = 900; // 15 minutes
	const PREVIEW_PREFIX = 'husky_agent_preview_';
	const MAX_CHANGES    = 100;

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		return array(
			$p . 'preview_settings' => array(
				'title'       => 'Preview a change of the settings',
				'description' => 'Checks a set of changes and shows what would change, writing nothing. Give "changes" (key and new value, keys as in ' . $p . 'get_settings) and/or "structure" (switch an element of the filter on or off, set its view, label or position). Returns a preview id, a "was / becomes" table with the labels and tabs of the admin, warnings and errors. Show the table and the warnings to the owner in his language and wait for his consent; then call ' . $p . 'apply_settings with the preview id. A preview lives 15 minutes.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'changes'   => array(
							'type'        => 'array',
							'maxItems'    => self::MAX_CHANGES,
							'description' => 'List of {"key": "...", "value": ...}. For a checkbox an empty value switches it off.',
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'key'   => array(
										'type'      => 'string',
										'maxLength' => 160,
									),
									'value' => array(
										'type' => array( 'string', 'number', 'integer', 'boolean', 'array', 'null' ),
									),
								),
								'required'             => array( 'key' ),
								'additionalProperties' => false,
							),
						),
						'structure' => array(
							'type'        => 'array',
							'maxItems'    => 60,
							'description' => 'List of {"element": "pa_color", "on": true, "view": "color", "label": "Colour", "position": 2}. "element" is a key from the structure block of ' . $p . 'get_settings; every other field is optional.',
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'element'  => array(
										'type'      => 'string',
										'maxLength' => 80,
									),
									'on'       => array( 'type' => 'boolean' ),
									'view'     => array(
										'type'      => 'string',
										'maxLength' => 60,
									),
									'label'    => array(
										'type'      => 'string',
										'maxLength' => 200,
									),
									'position' => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								),
								'required'             => array( 'element' ),
								'additionalProperties' => false,
							),
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'preview_settings' ),
			),
			$p . 'apply_settings'   => array(
				'title'       => 'Apply a previewed change',
				'description' => 'Writes the changes of a preview after the owner agreed. Needs the preview id and confirm_count: the number of keys the preview changes. Refuses when the settings were changed after the preview was made; make a new preview then. Before writing it takes a snapshot; afterwards HUSKY\'s own caches are cleared. Returns the snapshot id for a rollback and the new revision.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'preview_id'    => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'confirm_count' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'preview_id', 'confirm_count' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'apply_settings' ),
			),
			$p . 'list_snapshots'   => array(
				'title'       => 'List settings snapshots',
				'description' => 'Returns the last 20 snapshots of the HUSKY settings: when, who (the settings page or the agent), a short description, how many keys differed from the snapshot before.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'list_snapshots' ),
			),
			$p . 'rollback'         => array(
				'title'       => 'Roll the settings back to a snapshot',
				'description' => 'Returns all HUSKY settings to the state of a snapshot. Call it first without "confirm" to see how much would change, tell the owner, then call it again with confirm: true. A snapshot of the current settings is taken first, so a rollback can be rolled back.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'snapshot_id' => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'confirm'     => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'snapshot_id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'rollback' ),
			),
			$p . 'build_shortcode'  => array(
				'title'       => 'Build a shortcode',
				'description' => 'Builds a checked shortcode string and explains every attribute. Writes nothing and works even where the filter cannot be placed automatically. Without arguments it returns what the owner needs to place the filter himself: the [woof] shortcode for the current settings in one line, variants (vertical for a sidebar, horizontal above the products, a button for mobile devices) each in its own line, the name of the filter block and of the HUSKY widget, and the element of the page builder on this site that takes a shortcode.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'shortcode'  => array(
							'type'        => 'string',
							'maxLength'   => 60,
							'description' => 'Tag, woof by default.',
						),
						'attributes' => array(
							'type'        => 'object',
							'description' => 'Attribute => value, names as in ' . $p . 'get_shortcodes.',
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'build_shortcode' ),
			),
			$p . 'reset_section'    => array(
				'title'       => 'Reset a section to the defaults',
				'description' => 'Prepares a return of one section of the settings (a tab id or "options") to the default values. It only makes a preview, exactly like ' . $p . 'preview_settings; nothing is written until ' . $p . 'apply_settings is called with its id.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'section' => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
					),
					'required'             => array( 'section' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'reset_section' ),
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// checking a change against the schema

	/**
	 * One requested value, brought to the form it is stored in.
	 *
	 * @return array array( 'value' => string|array|null (null = remove the key) ) or array( 'error' => text )
	 */
	private static function normalize( $key, $entry, $value ) {

		$type = $entry['type'];

		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '';
		}

		switch ( $type ) {

			case 'checkbox':
				$on = (string) array_key_first( (array) $entry['values'] );
				if ( null === $value || '' === $value || '0' === (string) $value || 'off' === $value ) {
					return array( 'value' => null );
				}
				if ( is_scalar( $value ) ) {
					return array( 'value' => $on );
				}
				return array( 'error' => 'A checkbox takes true or false.' );

			case 'select':
				if ( ! is_scalar( $value ) ) {
					return array( 'error' => 'One value is expected.' );
				}
				$value = (string) $value;
				if ( ! array_key_exists( $value, (array) $entry['values'] ) ) {
					$allowed = array();
					foreach ( (array) $entry['values'] as $v => $label ) {
						$allowed[] = '"' . $v . '" (' . $label . ')';
					}
					return array( 'error' => 'The value "' . $value . '" is not allowed. Allowed: ' . implode( ', ', $allowed ) . '.' );
				}
				return array( 'value' => $value );

			case 'list':
				if ( ! is_array( $value ) ) {
					return array( 'error' => 'A list of values is expected.' );
				}
				$out = array();
				foreach ( $value as $v ) {
					if ( ! is_scalar( $v ) || ! array_key_exists( (string) $v, (array) $entry['values'] ) ) {
						return array( 'error' => 'The value "' . ( is_scalar( $v ) ? $v : '?' ) . '" is not allowed.' );
					}
					$out[] = (string) $v;
				}
				return array( 'value' => $out );

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return array( 'error' => 'A number is expected.' );
				}
				return array( 'value' => (string) ( $value + 0 ) );

			default: // text, textarea
				if ( null === $value ) {
					$value = '';
				}
				if ( ! is_scalar( $value ) ) {
					return array( 'error' => 'A text is expected.' );
				}
				// the very cleaning the settings page applies, by the place of the key in the settings
				$segments = explode( '.', $key );
				$last     = array_pop( $segments );
				$path     = 'option' === $entry['store'] ? '' : '/woof_settings' . ( $segments ? '/' . implode( '/', $segments ) : '' );
				$clean    = WOOF_HELPER::sanitize_array( array( $last => (string) $value ), $path );
				return array( 'value' => (string) $clean[ $last ] );
		}
	}

	/**
	 * The names behind the stars of a key must exist in this shop.
	 *
	 * @return string '' or what is wrong
	 */
	private static function check_stars( $entry ) {

		if ( empty( $entry['stars'] ) ) {
			return '';
		}

		$kinds = array_map( 'trim', explode( ',', isset( $entry['per'] ) ? $entry['per'] : '' ) );
		$tax   = '';

		foreach ( $entry['stars'] as $i => $name ) {

			$kind = isset( $kinds[ $i ] ) ? $kinds[ $i ] : '';

			if ( 'taxonomy' === $kind ) {
				if ( ! isset( woof()->get_taxonomies()[ $name ] ) ) {
					return '"' . $name . '" is not a product taxonomy of this shop.';
				}
				$tax = $name;
			} elseif ( 'term slug' === $kind ) {
				if ( '' === $tax || ! get_term_by( 'slug', $name, $tax ) ) {
					return 'The taxonomy "' . $tax . '" has no term with the slug "' . $name . '".';
				}
			} elseif ( 'meta key' === $kind ) {
				$meta = isset( woof()->settings['meta_filter'] ) && is_array( woof()->settings['meta_filter'] ) ? woof()->settings['meta_filter'] : array();
				if ( ! isset( $meta[ $name ] ) ) {
					return 'The meta field "' . $name . '" is not set up in the Meta Data tab.';
				}
			} else {
				return 'This key is edited on its own screen of the settings page.';
			}
		}

		return '';
	}

	/**
	 * Structure requests as plain key changes.
	 *
	 * @return array array( changes, errors )
	 */
	private static function structure_to_changes( $structure ) {

		$changes    = array();
		$errors     = array();
		$taxonomies = woof()->get_taxonomies();
		$items      = woof()->items_keys;
		$current    = HUSKY_AGENT_SCHEMA::structure();
		$order      = array_map(
			function ( $e ) {
				return $e['key'];
			},
			$current['elements']
		);
		$moved      = false;

		foreach ( $structure as $req ) {

			$el = (string) $req['element'];

			if ( isset( $taxonomies[ $el ] ) ) {

				if ( array_key_exists( 'on', $req ) ) {
					$changes[] = array(
						'key'   => 'tax.' . $el,
						'value' => $req['on'] ? '1' : '',
					);
				}
				if ( isset( $req['view'] ) ) {
					$changes[] = array(
						'key'   => 'tax_type.' . $el,
						'value' => $req['view'],
					);
				}
				if ( isset( $req['label'] ) ) {
					$changes[] = array(
						'key'   => 'custom_tax_label.' . $el,
						'value' => $req['label'],
					);
				}
			} elseif ( in_array( $el, $items, true ) && null !== HUSKY_AGENT_SCHEMA::entry( $el . '.show' ) ) {

				$show = HUSKY_AGENT_SCHEMA::stored( $el . '.show' );

				if ( isset( $req['view'] ) ) {
					// the price element keeps its view in the same field that switches it on
					if ( 'by_price' === $el ) {
						$changes[] = array(
							'key'   => 'by_price.show',
							'value' => $req['view'],
						);
					} elseif ( null !== HUSKY_AGENT_SCHEMA::entry( $el . '.view' ) ) {
						$changes[] = array(
							'key'   => $el . '.view',
							'value' => $req['view'],
						);
					} else {
						$errors[] = 'The element "' . $el . '" has no view to choose.';
					}
				}
				if ( array_key_exists( 'on', $req ) && ! ( 'by_price' === $el && isset( $req['view'] ) ) ) {
					$changes[] = array(
						'key'   => $el . '.show',
						'value' => $req['on'] ? ( intval( $show ) > 0 ? (string) $show : ( 'by_price' === $el ? '3' : '1' ) ) : '0',
					);
				}
				if ( isset( $req['label'] ) ) {
					$label_key = null !== HUSKY_AGENT_SCHEMA::entry( $el . '.title' ) ? $el . '.title' : ( null !== HUSKY_AGENT_SCHEMA::entry( $el . '.title_text' ) ? $el . '.title_text' : '' );
					if ( '' === $label_key ) {
						$errors[] = 'The element "' . $el . '" has no label to set.';
					} else {
						$changes[] = array(
							'key'   => $label_key,
							'value' => $req['label'],
						);
					}
				}
			} else {
				$errors[] = 'Unknown filter element "' . $el . '". Use a key from the structure block of ' . HUSKY_AGENT_TOOLS::PREFIX . 'get_settings.';
				continue;
			}

			if ( isset( $req['position'] ) ) {
				$order = array_values( array_diff( $order, array( $el ) ) );
				array_splice( $order, max( 0, min( count( $order ), intval( $req['position'] ) - 1 ) ), 0, array( $el ) );
				$moved = true;
			}
		}

		if ( $moved ) {
			$changes[] = array(
				'key'   => 'items_order',
				'value' => implode( ',', $order ),
			);
		}

		return array( $changes, $errors );
	}

	/**
	 * Checks a list of changes and works out what would be written.
	 *
	 * @return array rows (was / becomes), ops (what to write), errors, warnings
	 */
	private static function plan( $changes ) {

		$settings = get_option( 'woof_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$tabs     = HUSKY_AGENT_SCHEMA::tabs();
		$rows     = array();
		$ops      = array();
		$errors   = array();
		$same     = array();
		$seen     = array();

		foreach ( $changes as $change ) {

			$key = isset( $change['key'] ) ? trim( (string) $change['key'] ) : '';

			if ( '' === $key || false !== strpos( $key, '*' ) ) {
				$errors[] = 'A change needs a concrete key (no stars): "' . $key . '".';
				continue;
			}

			$entry = HUSKY_AGENT_SCHEMA::entry( $key );

			if ( null === $entry ) {
				$errors[] = '"' . $key . '" is not a HUSKY setting. Only keys of the settings schema can be written.';
				continue;
			}

			if ( isset( $entry['writable'] ) && ! $entry['writable'] ) {
				$errors[] = '"' . $key . '" cannot be changed through this connection. ' . ( isset( $entry['why'] ) ? $entry['why'] : '' );
				continue;
			}

			$star_problem = self::check_stars( $entry );
			if ( '' !== $star_problem ) {
				$errors[] = '"' . $key . '": ' . $star_problem;
				continue;
			}

			$norm = self::normalize( $key, $entry, array_key_exists( 'value', $change ) ? $change['value'] : null );
			if ( isset( $norm['error'] ) ) {
				$errors[] = '"' . $key . '" (' . $entry['label'] . '): ' . $norm['error'];
				continue;
			}

			// a view that belongs to a switched off extension cannot be used
			if ( 'tax_type.*' === $entry['pattern'] && ! isset( woof()->html_types[ $norm['value'] ] ) ) {
				$errors[] = '"' . $key . '": the view "' . $norm['value'] . '" belongs to an extension that is switched off. It is switched on the Extensions tab of the HUSKY settings.';
				continue;
			}

			$before = HUSKY_AGENT_SCHEMA::stored( $key, $entry, $settings );
			$after  = $norm['value'];

			if ( self::same( $before, $after ) ) {
				$same[] = $key;
				continue;
			}

			$seen[ $key ] = true;
			$label        = '' !== (string) $entry['label'] ? $entry['label'] : $key;
			if ( ! empty( $entry['stars'] ) ) {
				$label .= ' (' . implode( ', ', $entry['stars'] ) . ')';
			}

			$ops[ $key ] = array(
				'key'   => $key,
				'store' => $entry['store'],
				'value' => $after,
			);

			$rows[ $key ] = array(
				'key'     => $key,
				'label'   => $label,
				'tab'     => isset( $entry['tab'], $tabs[ $entry['tab'] ] ) ? $tabs[ $entry['tab'] ] : '',
				'was'     => self::show( $before, $entry ),
				'becomes' => self::show( $after, $entry ),
			);
		}

		$ops = array_values( $ops );

		return array(
			'rows'      => array_values( $rows ),
			'ops'       => $ops,
			'errors'    => $errors,
			'unchanged' => $same,
			'warnings'  => $errors ? array() : self::warnings( $ops, $settings ),
		);
	}

	private static function same( $before, $after ) {
		if ( null === $after ) {
			return null === $before || '' === $before || '0' === (string) ( is_scalar( $before ) ? $before : '1' );
		}
		if ( is_array( $after ) ) {
			return is_array( $before ) && array_values( $before ) === array_values( $after );
		}
		return null !== $before && is_scalar( $before ) && (string) $before === (string) $after;
	}

	/**
	 * A stored value the way the owner reads it: with the label of the choice.
	 */
	private static function show( $value, $entry ) {

		if ( null === $value ) {
			return 'checkbox' === $entry['type'] ? 'off' : '(not set)';
		}
		if ( 'checkbox' === $entry['type'] ) {
			return '' === (string) ( is_scalar( $value ) ? $value : '1' ) ? 'off' : 'on';
		}
		if ( is_array( $value ) ) {
			return implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}
		$value = (string) $value;
		if ( ! empty( $entry['values'] ) && isset( $entry['values'][ $value ] ) && (string) $entry['values'][ $value ] !== $value ) {
			return $value . ' (' . $entry['values'][ $value ] . ')';
		}
		return $value;
	}

	/**
	 * Things worth telling the owner before he agrees.
	 */
	private static function warnings( $ops, $settings ) {

		$w    = array();
		$new  = self::state_after( $ops, $settings );
		$opt  = function ( $id ) use ( $new ) {
			return isset( $new['options'][ $id ] ) ? (string) $new['options'][ $id ] : (string) get_option( $id, '' );
		};
		$s    = $new['settings'];
		$keys = array();
		foreach ( $ops as $op ) {
			$keys[ $op['key'] ] = $op['value'];
		}

		foreach ( $keys as $key => $value ) {

			if ( 0 === strpos( $key, 'tax.' ) && null !== $value ) {
				$tax   = substr( $key, 4 );
				$count = wp_count_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
				if ( ! is_wp_error( $count ) && 0 === intval( $count ) ) {
					$w[] = 'The taxonomy "' . $tax . '" has no terms with products: its block in the filter will be empty.';
				}
				if ( in_array( $tax, HUSKY_AGENT_TOOLS_READ::SERVICE_TAXONOMIES, true ) ) {
					$w[] = '"' . $tax . '" is a service taxonomy of WooCommerce (visibility marks), not something shoppers filter by.';
				}
			}

			if ( 0 === strpos( $key, 'tax_type.' ) ) {
				$tax = substr( $key, 9 );
				if ( 'select_hierarchy' === $value && ! is_taxonomy_hierarchical( $tax ) ) {
					$w[] = 'The view "Hierarchy drop-down" is meant for hierarchical taxonomies (categories); "' . $tax . '" is not hierarchical.';
				}
				if ( 'slider' === $value ) {
					$names = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'names', 'number' => 30 ) );
					if ( is_array( $names ) && count( array_filter( $names, 'is_numeric' ) ) < count( $names ) ) {
						$w[] = 'The view "Slider" needs terms that are numbers; "' . $tax . '" has terms that are not.';
					}
				}
				if ( in_array( $value, array( 'color', 'image' ), true ) ) {
					$w[] = 'The view "' . $value . '" of "' . $tax . '" shows ' . ( 'color' === $value ? 'colors' : 'images' ) . ' that the owner sets for each term in the options of that taxonomy on the Structure tab; terms without one show a placeholder.';
				}
				if ( empty( $s['tax'][ $tax ] ) ) {
					$w[] = 'The view of "' . $tax . '" changes, but the taxonomy itself is not switched on in the filter.';
				}
			}

			if ( in_array( $key, array( 'result_count_redraw', 'order_dropdown_redraw', 'per_page_redraw' ), true ) && '' !== (string) $value && '1' !== $opt( 'woof_try_ajax' ) ) {
				$w[] = '"' . $key . '" has no effect while "Try to ajaxify the shop" is off.';
			}

			if ( 'init_only_on' === $key && '' !== trim( (string) $value ) ) {
				$w[] = 'A filled "Init plugin on the next site pages only" stops HUSKY from starting on every other page: the filter and its shortcodes will not exist there.';
			}

			if ( 'disable_swoof_influence' === $key && '1' === (string) $value ) {
				$w[] = 'With the influence on the main query disabled, filtering by page reload works only on the product archive pages.';
			}

			if ( 'woof_try_ajax' === $key && '1' === (string) $value ) {
				$w[] = 'AJAX mode does not work with every theme: after switching it on check on the storefront that the product list is redrawn, and that the pager and the sorting still work.';
				if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
					$w[] = 'This is a block theme: a product list drawn by blocks (the Product Collection block of the catalog template) cannot be redrawn without a reload, so the filter reloads the page there even with AJAX mode on. AJAX works for a [woof_products] list on a page.';
				}
			}

			if ( 'woof_set_automatically' === $key && '0' !== (string) $value && function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
				$w[] = 'On a block theme the automatic filter relies on the compatibility hooks of the WooCommerce product blocks; placing the filter block into the catalog template is the dependable way.';
			}

			if ( 'per_page' === $key && intval( $value ) > 0 ) {
				$w[] = '"Products per page" applies only while a filter is active; the plain shop page keeps the number set in WooCommerce.';
			}
		}

		// counters depend on each other
		if ( array_intersect( array( 'woof_show_count', 'woof_show_count_dynamic', 'woof_hide_dynamic_empty_pos' ), array_keys( $keys ) ) ) {
			if ( '1' !== $opt( 'woof_show_count' ) && ( '1' === $opt( 'woof_show_count_dynamic' ) || '1' === $opt( 'woof_hide_dynamic_empty_pos' ) ) ) {
				$w[] = '"Dynamic recount" and "Hide empty terms" work only together with "Show count".';
			}
			if ( '1' === $opt( 'woof_show_count_dynamic' ) && intval( wp_count_posts( 'product' )->publish ) > 5000 && empty( $s['cache_count_data'] ) ) {
				$w[] = 'Dynamic recount counts products for every term on every page view; on this catalog (' . intval( wp_count_posts( 'product' )->publish ) . ' products) consider the counter cache (Advanced > Options).';
			}
		}

		if ( isset( $s['woof_turbo_mode']['enable'] ) && intval( $s['woof_turbo_mode']['enable'] ) && array_intersect( array( 'woof_show_count', 'woof_show_count_dynamic', 'woof_hide_dynamic_empty_pos' ), array_keys( $keys ) ) ) {
			$w[] = 'Turbo mode is on: it forces "Show count", "Dynamic recount" and "Hide empty terms" off on every request, so these changes will not last.';
		}

		return array_values( array_unique( $w ) );
	}

	/**
	 * The settings as they would be after the operations.
	 *
	 * @return array settings (the woof_settings array), options (standalone name => value)
	 */
	private static function state_after( $ops, $settings ) {

		$options = array();

		foreach ( $ops as $op ) {

			if ( 'option' === $op['store'] ) {
				$options[ $op['key'] ] = $op['value'];
				continue;
			}

			$segments = explode( '.', $op['key'] );
			$last     = array_pop( $segments );
			$node     = &$settings;

			foreach ( $segments as $seg ) {
				if ( ! isset( $node[ $seg ] ) || ! is_array( $node[ $seg ] ) ) {
					if ( null === $op['value'] ) {
						unset( $node );
						continue 2; // nothing to remove
					}
					$node[ $seg ] = array();
				}
				$node = &$node[ $seg ];
			}

			if ( null === $op['value'] ) {
				unset( $node[ $last ] );
			} else {
				$node[ $last ] = $op['value'];
			}
			unset( $node );
		}

		return array(
			'settings' => $settings,
			'options'  => $options,
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// preview and apply

	private static function make_preview( $changes, $what ) {

		$plan = self::plan( $changes );

		if ( $plan['errors'] ) {
			return array(
				'preview_id' => '',
				'errors'     => $plan['errors'],
				'message'    => 'Nothing was prepared: fix the errors and make the preview again. Nothing was written.',
			);
		}

		if ( ! $plan['ops'] ) {
			return array(
				'preview_id' => '',
				'changes'    => array(),
				'unchanged'  => $plan['unchanged'],
				'message'    => 'The settings already have these values: there is nothing to change.',
			);
		}

		$id         = bin2hex( random_bytes( 8 ) );
		$connection = HUSKY_AGENT_SERVER::connection();

		set_transient(
			self::PREVIEW_PREFIX . $id,
			array(
				'connection' => (string) $connection['id'],
				'revision'   => HUSKY_SETTINGS_HISTORY::current(),
				'ops'        => $plan['ops'],
				'rows'       => $plan['rows'],
				'what'       => $what,
				'created'    => time(),
			),
			self::PREVIEW_TTL
		);

		return array(
			'preview_id'    => $id,
			'changes'       => $plan['rows'],
			'count'         => count( $plan['ops'] ),
			'warnings'      => $plan['warnings'],
			'unchanged'     => $plan['unchanged'],
			'revision'      => HUSKY_SETTINGS_HISTORY::current(),
			'valid_minutes' => intval( self::PREVIEW_TTL / 60 ),
			'next'          => 'Nothing is written yet. Show the owner the changes (by label and tab) and the warnings, wait for his consent, then call ' . HUSKY_AGENT_TOOLS::PREFIX . 'apply_settings with preview_id and confirm_count = ' . count( $plan['ops'] ) . '.',
		);
	}

	public static function preview_settings( $args ) {

		$changes = isset( $args['changes'] ) && is_array( $args['changes'] ) ? $args['changes'] : array();
		$errors  = array();

		if ( ! empty( $args['structure'] ) && is_array( $args['structure'] ) ) {
			list( $more, $errors ) = self::structure_to_changes( $args['structure'] );
			$changes               = array_merge( $changes, $more );
		}

		if ( $errors ) {
			return array(
				'preview_id' => '',
				'errors'     => $errors,
				'message'    => 'Nothing was prepared: fix the errors and make the preview again. Nothing was written.',
			);
		}

		if ( ! $changes ) {
			return new WP_Error( 'bad_argument', 'Give "changes" or "structure".' );
		}

		return self::make_preview( $changes, 'settings' );
	}

	public static function apply_settings( $args ) {

		$id = (string) $args['preview_id'];

		if ( ! preg_match( '/^[a-f0-9]{16}$/', $id ) ) {
			return new WP_Error( 'bad_argument', 'Unknown preview. Make a preview first with ' . HUSKY_AGENT_TOOLS::PREFIX . 'preview_settings.' );
		}

		$preview    = get_transient( self::PREVIEW_PREFIX . $id );
		$connection = HUSKY_AGENT_SERVER::connection();

		// an expired preview and a preview of another connection look the same: unknown
		if ( ! is_array( $preview ) || (string) $preview['connection'] !== (string) $connection['id'] ) {
			return new WP_Error( 'unknown_preview', 'This preview does not exist or has expired (a preview lives 15 minutes). Make a new preview.' );
		}

		if ( intval( $args['confirm_count'] ) !== count( $preview['ops'] ) ) {
			return new WP_Error( 'wrong_count', 'confirm_count does not match: the preview changes ' . count( $preview['ops'] ) . ' key(s). Nothing was written.' );
		}

		if ( intval( $preview['revision'] ) !== HUSKY_SETTINGS_HISTORY::current() ) {
			delete_transient( self::PREVIEW_PREFIX . $id );
			return new WP_Error( 'settings_changed', 'The settings were changed after this preview was made (revision ' . intval( $preview['revision'] ) . ' then, ' . HUSKY_SETTINGS_HISTORY::current() . ' now). Nothing was written. Make a new preview and show it to the owner again.' );
		}

		$labels = array();
		foreach ( $preview['rows'] as $row ) {
			$labels[] = $row['label'];
		}
		$summary = count( $labels ) . ' setting(s): ' . implode( ', ', array_slice( $labels, 0, 6 ) ) . ( count( $labels ) > 6 ? ', ...' : '' );

		$snapshot = HUSKY_SETTINGS_HISTORY::take( 'agent', 'Before the agent changed ' . $summary );

		if ( '' === $snapshot ) {
			return new WP_Error( 'no_snapshot', 'The snapshot could not be stored, so nothing was written.' );
		}

		self::write( $preview['ops'] );

		$cleared  = HUSKY_AGENT_TOOLS_DIAG::do_clear_cache();
		$revision = HUSKY_SETTINGS_HISTORY::bump( 'agent', $summary, $snapshot );

		delete_transient( self::PREVIEW_PREFIX . $id );

		return array(
			'written'     => $preview['rows'],
			'count'       => count( $preview['ops'] ),
			'snapshot_id' => $snapshot,
			'revision'    => $revision,
			'caches'      => 'HUSKY caches cleared (' . $cleared['counter_rows_removed'] . ' counter rows, ' . $cleared['term_lists_removed'] . ' term lists).',
			'next'        => 'Tell the owner what was changed and that it can be undone: ' . HUSKY_AGENT_TOOLS::PREFIX . 'rollback with snapshot_id ' . $snapshot . '. A settings page that was open in his browser now shows outdated values and asks for a reload.',
			'_log'        => array(
				'summary' => 'Applied ' . $summary . '. Snapshot ' . $snapshot . ', revision ' . $revision . '.',
				'changes' => $preview['rows'],
			),
		);
	}

	/**
	 * Writes the operations of a preview with the functions of the settings page.
	 */
	private static function write( $ops ) {

		$settings = get_option( 'woof_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$after    = self::state_after( $ops, $settings );

		// the standalone options: the WooCommerce settings API, as on the settings page
		if ( $after['options'] ) {
			if ( ! class_exists( 'WC_Admin_Settings', false ) && function_exists( 'WC' ) ) {
				include_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
			}
			$defs = array();
			foreach ( (array) woof()->get_options() as $def ) {
				if ( ! empty( $def['id'] ) && array_key_exists( $def['id'], $after['options'] ) ) {
					$defs[] = $def;
				}
			}
			if ( class_exists( 'WC_Admin_Settings', false ) ) {
				WC_Admin_Settings::save_fields( $defs, $after['options'] );
			} else {
				foreach ( $after['options'] as $id => $value ) {
					update_option( $id, wc_clean( $value ) );
				}
			}
		}

		// the settings array: the one function that stores it
		if ( maybe_serialize( $after['settings'] ) !== maybe_serialize( $settings ) ) {
			woof()->store_settings( $after['settings'] );
			woof()->settings = $after['settings'];
		}

		wp_cache_flush();
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// snapshots and rollback

	public static function list_snapshots( $args ) {

		$out = array();

		foreach ( HUSKY_SETTINGS_HISTORY::snapshots() as $s ) {
			$user  = ! empty( $s['user'] ) ? get_userdata( intval( $s['user'] ) ) : null;
			$out[] = array(
				'snapshot_id'              => $s['id'],
				'taken_gmt'                => gmdate( 'Y-m-d H:i:s', intval( $s['time'] ) ),
				'taken_before_a_change_by' => 'agent' === $s['source'] ? 'the agent connection' : 'the settings page',
				'user'                     => $user ? HUSKY_AGENT_TOOLS::data_text( $user->user_login ) : '',
				'description'              => $s['summary'],
				'keys_changed_since_the_one_before' => intval( $s['changed'] ),
			);
		}

		return array(
			'snapshots' => $out,
			'count'     => count( $out ),
			'kept'      => HUSKY_SETTINGS_HISTORY::KEEP,
			'revision'  => HUSKY_SETTINGS_HISTORY::current(),
			'note'      => 'A snapshot holds the settings as they were right before the change it describes. Newest first.',
		);
	}

	public static function rollback( $args ) {

		$id    = (string) $args['snapshot_id'];
		$state = HUSKY_SETTINGS_HISTORY::get( $id );

		if ( null === $state ) {
			return new WP_Error( 'unknown_snapshot', 'There is no snapshot "' . HUSKY_AGENT_TOOLS::data_text( $id ) . '". Call ' . HUSKY_AGENT_TOOLS::PREFIX . 'list_snapshots.' );
		}

		$now     = HUSKY_SETTINGS_HISTORY::state();
		$changed = HUSKY_SETTINGS_HISTORY::changed_keys( $now, $state );

		if ( empty( $args['confirm'] ) ) {
			return array(
				'would_change' => $changed,
				'snapshot_id'  => $id,
				'message'      => 0 === $changed ? 'The settings already equal this snapshot: a rollback would change nothing.' : 'A rollback returns ALL HUSKY settings to this snapshot: ' . $changed . ' top level key(s) differ now. Everything changed after it, by the agent or on the settings page, is undone. Nothing was written. Tell the owner, and after his consent call again with confirm: true.',
			);
		}

		if ( 0 === $changed ) {
			return array(
				'rolled_back' => false,
				'message'     => 'The settings already equal this snapshot. Nothing was written.',
			);
		}

		$before = HUSKY_SETTINGS_HISTORY::take( 'agent', 'Before the rollback to snapshot ' . $id );

		if ( '' === $before ) {
			return new WP_Error( 'no_snapshot', 'The snapshot of the current settings could not be stored, so nothing was written.' );
		}

		HUSKY_SETTINGS_HISTORY::restore_state( $state );

		$cleared  = HUSKY_AGENT_TOOLS_DIAG::do_clear_cache();
		$revision = HUSKY_SETTINGS_HISTORY::bump( 'agent', 'rollback to snapshot ' . $id, $before );

		return array(
			'rolled_back'      => true,
			'keys_changed'     => $changed,
			'revision'         => $revision,
			'undo_snapshot_id' => $before,
			'caches'           => 'HUSKY caches cleared (' . $cleared['counter_rows_removed'] . ' counter rows).',
			'next'             => 'The settings are as they were in snapshot ' . $id . '. This rollback itself can be undone with snapshot_id ' . $before . '.',
			'_log'             => array(
				'summary' => 'Rollback to snapshot ' . $id . ', ' . $changed . ' key(s). Undo snapshot ' . $before . ', revision ' . $revision . '.',
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// reset a section

	public static function reset_section( $args ) {

		$section = sanitize_text_field( (string) $args['section'] );
		$tabs    = HUSKY_AGENT_SCHEMA::tabs();

		if ( 'options' !== $section && ! isset( $tabs[ $section ] ) ) {
			return new WP_Error( 'bad_argument', 'Unknown section "' . $section . '". Use "options" or a tab id: ' . implode( ', ', array_keys( $tabs ) ) . '.' );
		}

		$settings = get_option( 'woof_settings', array() );
		$changes  = array();

		foreach ( HUSKY_AGENT_SCHEMA::keys() as $pattern => $entry ) {

			$tab = isset( $entry['tab'] ) ? $entry['tab'] : '';

			if ( 'options' === $section ? 'option' !== $entry['store'] : $tab !== $section ) {
				continue;
			}
			if ( isset( $entry['writable'] ) && ! $entry['writable'] ) {
				continue;
			}
			// keys without a known default stay as they are
			if ( ! array_key_exists( 'default', $entry ) || null === $entry['default'] ) {
				continue;
			}

			if ( false === strpos( $pattern, '*' ) ) {
				$changes[] = array(
					'key'   => $pattern,
					'value' => $entry['default'],
				);
				continue;
			}

			// every stored value under the pattern goes back to the default
			foreach ( array_keys( self::stored_under( $pattern, is_array( $settings ) ? $settings : array() ) ) as $concrete ) {
				$e = HUSKY_AGENT_SCHEMA::entry( $concrete );
				if ( null !== $e && '' === self::check_stars( $e ) ) {
					$changes[] = array(
						'key'   => $concrete,
						'value' => $entry['default'],
					);
				}
			}
		}

		if ( ! $changes ) {
			return new WP_Error( 'nothing_to_reset', 'This section has no settings this connection can change.' );
		}

		if ( count( $changes ) > 400 ) {
			return new WP_Error( 'too_many', 'This section has too many values to reset at once.' );
		}

		$out            = self::make_preview( $changes, 'reset ' . $section );
		$out['section'] = 'options' === $section ? 'Options' : $tabs[ $section ];

		return $out;
	}

	private static function stored_under( $pattern, $settings ) {

		$out  = array();
		$walk = function ( $node, $segs, $path ) use ( &$walk, &$out ) {
			if ( ! $segs ) {
				$out[ implode( '.', $path ) ] = $node;
				return;
			}
			$seg = array_shift( $segs );
			if ( ! is_array( $node ) ) {
				return;
			}
			if ( '*' === $seg ) {
				foreach ( $node as $k => $child ) {
					$walk( $child, $segs, array_merge( $path, array( (string) $k ) ) );
				}
			} elseif ( array_key_exists( $seg, $node ) ) {
				$walk( $node[ $seg ], $segs, array_merge( $path, array( $seg ) ) );
			}
		};
		$walk( $settings, explode( '.', $pattern ), array() );

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// shortcodes

	/**
	 * @return string|WP_Error a shortcode string checked against the reference
	 */
	public static function compose( $tag, $attributes, &$explain = array() ) {

		$data = HUSKY_AGENT_TOOLS_READ::shortcodes_data();
		$tag  = sanitize_key( (string) $tag );

		if ( ! isset( $data[ $tag ] ) ) {
			return new WP_Error( 'bad_argument', 'Unknown shortcode "' . $tag . '". Known: ' . implode( ', ', array_keys( $data ) ) . '.' );
		}

		$known = isset( $data[ $tag ]['attributes'] ) && is_array( $data[ $tag ]['attributes'] ) ? $data[ $tag ]['attributes'] : array();
		$parts = array();

		foreach ( (array) $attributes as $name => $value ) {

			$name = (string) $name;

			if ( ! isset( $known[ $name ] ) ) {
				return new WP_Error( 'bad_argument', 'The shortcode [' . $tag . '] has no attribute "' . $name . '". Attributes: ' . ( $known ? implode( ', ', array_keys( $known ) ) : 'none' ) . '.' );
			}

			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}
			if ( is_array( $value ) ) {
				$value = implode( ',', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
			}
			if ( ! is_scalar( $value ) ) {
				return new WP_Error( 'bad_argument', 'The attribute "' . $name . '" needs a plain value.' );
			}

			$value   = trim( wp_strip_all_tags( (string) $value ) );
			$allowed = isset( $known[ $name ]['values'] ) && is_array( $known[ $name ]['values'] ) ? array_map( 'strval', $known[ $name ]['values'] ) : array();

			if ( $allowed && ! in_array( $value, $allowed, true ) ) {
				return new WP_Error( 'bad_argument', 'The attribute "' . $name . '" of [' . $tag . '] takes: ' . implode( ', ', $allowed ) . '.' );
			}

			// nothing that could close the shortcode or the attribute
			if ( preg_match( '/[\[\]"<>]/', $value ) ) {
				return new WP_Error( 'bad_argument', 'The value of "' . $name . '" has characters a shortcode attribute cannot hold: [ ] " < >' );
			}

			$parts[]          = $name . '="' . $value . '"';
			$explain[ $name ] = isset( $known[ $name ]['description'] ) ? $known[ $name ]['description'] : '';
		}

		return '[' . $tag . ( $parts ? ' ' . implode( ' ', $parts ) : '' ) . ']';
	}

	public static function build_shortcode( $args ) {

		$tag  = isset( $args['shortcode'] ) && '' !== $args['shortcode'] ? $args['shortcode'] : 'woof';
		$atts = isset( $args['attributes'] ) && is_array( $args['attributes'] ) ? $args['attributes'] : array();

		// asked for one concrete shortcode
		if ( $atts || 'woof' !== sanitize_key( $tag ) ) {
			$explain = array();
			$code    = self::compose( $tag, $atts, $explain );
			if ( is_wp_error( $code ) ) {
				return $code;
			}
			$data = HUSKY_AGENT_TOOLS_READ::shortcodes_data();
			return array(
				'shortcode'      => $code,
				'what_it_does'   => isset( $data[ sanitize_key( $tag ) ]['summary'] ) ? $data[ sanitize_key( $tag ) ]['summary'] : '',
				'attributes'     => $explain,
				'registered_now' => shortcode_exists( sanitize_key( $tag ) ),
				'note'           => 'Nothing was written. The owner pastes this line where the filter should appear.',
			);
		}

		return self::handover();
	}

	/**
	 * Everything the owner needs to place the filter himself.
	 */
	public static function handover() {

		$structure = HUSKY_AGENT_SCHEMA::structure();
		$builders  = array();

		foreach ( HUSKY_AGENT_BUILDERS::installed() as $b ) {
			if ( 'elementor-pro' === $b['key'] ) {
				continue;
			}
			$builders[] = array(
				'builder' => $b['name'],
				'element' => $b['shortcode_element'],
				'how'     => HUSKY_AGENT_BUILDERS::manual_hint( $b['key'] ),
			);
		}

		return array(
			'shortcode'       => '[woof]',
			'what_it_shows'   => 'The filter form with the settings of the plugin: ' . ( $structure['on'] ? implode( ', ', $structure['on'] ) : 'no element is switched on yet' ) . '.',
			'variants'        => array(
				array(
					'for'       => 'A sidebar or a narrow column (vertical)',
					'shortcode' => '[woof]',
					'note'      => 'One block under another. The same as the HUSKY widget prints.',
				),
				array(
					'for'       => 'Above the product list (horizontal, three columns)',
					'shortcode' => '[woof sid="flat_white woof_auto_3_columns"]',
					'note'      => 'The filter blocks stand side by side. Change 3 to 1, 2 or 4 for another number of columns.',
				),
				array(
					'for'       => 'Mobile devices: the filter folded behind an open button',
					'shortcode' => '[woof sid="mobile" mobile_mode="1"]',
					'note'      => 'On mobile devices the filter is hidden and a button opens it; on desktop it looks as usual. Put [woof_mobile] where the open button should stand: by itself [woof_mobile] prints only the empty place for that button.',
				),
				array(
					'for'       => 'A page with its own product list next to the filter',
					'shortcode' => '[woof_products per_page="12" columns="4" is_ajax="1"]',
					'note'      => 'The product list the filter controls on an ordinary page; put it under or beside [woof].',
				),
			),
			'block'           => array(
				'name'  => 'HUSKY Products Filter',
				'where' => 'In the block editor and in the site editor: add a block and search for "HUSKY". It prints the same filter as [woof].',
			),
			'widget'          => array(
				'name'  => 'HUSKY - Products Filter Professional for WooCommerce',
				'where' => 'Appearance > Widgets (classic themes): add it to the sidebar of the shop page.',
			),
			'page_builders'   => $builders,
			'auto_on_shop'    => 'Or without placing anything: "Set filter automatically" on the Options tab prints the filter above the products of the shop and category pages.',
			'note'            => 'Nothing was written and nothing was placed.',
		);
	}
}

HUSKY_AGENT_TOOLS::add_provider( 'HUSKY_AGENT_TOOLS_WRITE' );
