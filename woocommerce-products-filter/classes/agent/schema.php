<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Settings schema of HUSKY for the administrator agent connection.
 *
 * data/schema.php lists every setting the settings page can save: where it is
 * stored, its type, the allowed values, the default, the label and the tab
 * the owner finds it on. The list was built from the real settings form, so
 * a key that is not in it is not a HUSKY setting.
 *
 * Reading uses the schema to describe the current values. Writing (stage 3)
 * accepts only keys of the schema that are marked writable, and only values
 * that fit the type.
 *
 * Key names: a standalone option is named as it is stored (woof_show_count);
 * a key inside the woof_settings option is its path with dots (per_page,
 * by_price.show). A star stands for a name that depends on the shop:
 * tax_type.* is one value per product taxonomy.
 */
final class HUSKY_AGENT_SCHEMA {

	private static $data = null;

	public static function data() {
		if ( null === self::$data ) {
			$file       = __DIR__ . '/data/schema.php';
			self::$data = is_file( $file ) ? (array) include $file : array();
			self::$data += array(
				'tabs' => array(),
				'keys' => array(),
			);
		}
		return self::$data;
	}

	public static function tabs() {
		return self::data()['tabs'];
	}

	public static function keys() {
		return self::data()['keys'];
	}

	/**
	 * The schema entry of a key: exact first, then the star patterns.
	 *
	 * @return array|null entry with 'pattern' (the schema key that matched) and 'stars' (the concrete names)
	 */
	public static function entry( $key ) {

		$keys = self::keys();

		if ( isset( $keys[ $key ] ) && false === strpos( $key, '*' ) ) {
			return $keys[ $key ] + array(
				'pattern' => $key,
				'stars'   => array(),
			);
		}

		$parts = explode( '.', $key );

		foreach ( $keys as $pattern => $entry ) {
			if ( false === strpos( $pattern, '*' ) ) {
				continue;
			}
			$pp = explode( '.', $pattern );
			if ( count( $pp ) !== count( $parts ) ) {
				continue;
			}
			$stars = array();
			foreach ( $pp as $i => $seg ) {
				if ( '*' === $seg ) {
					$stars[] = $parts[ $i ];
				} elseif ( $seg !== $parts[ $i ] ) {
					continue 2;
				}
			}
			return $entry + array(
				'pattern' => $pattern,
				'stars'   => $stars,
			);
		}

		return null;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// values

	/**
	 * The stored value of a concrete key (no stars).
	 *
	 * @return mixed null when nothing is stored
	 */
	public static function stored( $key, $entry = null, $settings = null ) {

		$entry = null === $entry ? self::entry( $key ) : $entry;

		if ( null === $entry ) {
			return null;
		}

		if ( 'option' === $entry['store'] ) {
			$v = get_option( $key, null );
			return null === $v ? null : $v;
		}

		$node = null === $settings ? get_option( 'woof_settings', array() ) : $settings;

		foreach ( explode( '.', $key ) as $seg ) {
			if ( ! is_array( $node ) || ! array_key_exists( $seg, $node ) ) {
				return null;
			}
			$node = $node[ $seg ];
		}

		return $node;
	}

	/**
	 * All stored values under a star pattern: concrete key => value.
	 */
	private static function stored_under( $pattern, $settings ) {

		$out   = array();
		$walk  = function ( $node, $segs, $path ) use ( &$walk, &$out ) {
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

	/**
	 * Settings by the schema with their current values.
	 *
	 * @param array $filter 'section' => tab id or 'options', 'keys' => list of keys
	 * @return array[] key => description
	 */
	public static function describe( $filter ) {

		$settings = get_option( 'woof_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$tabs     = self::tabs();
		$out      = array();

		if ( ! empty( $filter['keys'] ) ) {
			foreach ( $filter['keys'] as $key ) {
				$entry = self::entry( $key );
				if ( null === $entry ) {
					$out[ $key ] = array( 'error' => 'Not a HUSKY setting.' );
					continue;
				}
				$out[ $key ] = self::describe_one( $key, $entry, $settings, $tabs, true );
			}
			return $out;
		}

		foreach ( self::keys() as $pattern => $entry ) {

			if ( ! empty( $filter['section'] ) ) {
				$tab = isset( $entry['tab'] ) ? $entry['tab'] : '';
				if ( 'options' === $filter['section'] ? 'option' !== $entry['store'] : $tab !== $filter['section'] ) {
					continue;
				}
			}

			$entry += array(
				'pattern' => $pattern,
				'stars'   => array(),
			);

			$out[ $pattern ] = self::describe_one( $pattern, $entry, $settings, $tabs, ! empty( $filter['details'] ) );
		}

		return $out;
	}

	/**
	 * @param bool $details with the default, the description and labelled allowed values; without them a row is short
	 */
	private static function describe_one( $key, $entry, $settings, $tabs, $details = true ) {

		$row = array(
			'label'    => isset( $entry['label'] ) ? $entry['label'] : '',
			'tab'      => isset( $entry['tab'], $tabs[ $entry['tab'] ] ) ? $tabs[ $entry['tab'] ] : '',
			'type'     => $entry['type'],
			'default'  => isset( $entry['default'] ) ? $entry['default'] : null,
			'writable' => ! isset( $entry['writable'] ) || $entry['writable'],
		);

		if ( ! empty( $entry['values'] ) ) {
			// value and label pairs, written out so a list of numbers is not mistaken for positions
			$row['allowed'] = array();
			foreach ( $entry['values'] as $value => $label ) {
				$row['allowed'][] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
		}
		if ( ! empty( $entry['desc'] ) ) {
			$row['description'] = $entry['desc'];
		}
		if ( ! $details ) {
			unset( $row['description'], $row['default'] );
			if ( isset( $row['allowed'] ) ) {
				$row['allowed'] = array_map(
					function ( $a ) {
						return $a['value'];
					},
					$row['allowed']
				);
			}
		}
		if ( ! empty( $entry['per'] ) ) {
			$row['one_value_per'] = $entry['per'];
		}
		if ( ! $row['writable'] && ! empty( $entry['why'] ) ) {
			$row['not_writable_because'] = $entry['why'];
		}

		// secrets and code are never sent to the agent
		if ( ! empty( $entry['secret'] ) ) {
			$row['value'] = '(hidden)';
			return $row;
		}

		if ( false !== strpos( $key, '*' ) ) {
			$values = array();
			foreach ( self::stored_under( $key, $settings ) as $concrete => $value ) {
				$values[ $concrete ] = self::out_value( $value );
			}
			$row['values'] = $values;
		} else {
			$row['value'] = self::out_value( self::stored( $key, $entry, $settings ) );
		}

		return $row;
	}

	private static function out_value( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'out_value' ), $value );
		}
		if ( is_string( $value ) ) {
			return strlen( $value ) > 2000 ? substr( $value, 0, 2000 ) . '...' : $value;
		}
		return $value;
	}

	/**
	 * Number of settings on every tab, to choose a section by.
	 */
	public static function counts() {
		$tabs = self::tabs();
		$out  = array();
		foreach ( self::keys() as $entry ) {
			$tab = isset( $entry['tab'], $tabs[ $entry['tab'] ] ) ? $entry['tab'] : '';
			if ( '' !== $tab ) {
				$out[ $tab ] = isset( $out[ $tab ] ) ? $out[ $tab ] + 1 : 1;
			}
		}
		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// the filter structure

	/**
	 * Names of the non-taxonomy elements as the admin shows them.
	 */
	private static function item_titles() {
		$titles = array( 'by_price' => 'Search by Price' );
		if ( ! empty( WOOF_EXT::$includes['html_type_objects'] ) ) {
			foreach ( WOOF_EXT::$includes['html_type_objects'] as $key => $obj ) {
				$info = method_exists( $obj, 'get_ext_path' ) ? WOOF_HELPER::parse_ext_data( $obj->get_ext_path() . 'info.dat' ) : array();
				if ( is_array( $info ) && ! empty( $info['title'] ) ) {
					$titles[ $key ] = $info['title'];
				}
			}
		}
		return $titles;
	}

	/**
	 * The filter as the shopper gets it: every element in its order, on or
	 * off, with its view and its label.
	 */
	public static function structure() {

		$s          = get_option( 'woof_settings', array() );
		$s          = is_array( $s ) ? $s : array();
		$taxonomies = woof()->get_taxonomies();
		$items      = woof()->items_keys;
		$titles     = self::item_titles();

		$order = ! empty( $s['items_order'] ) ? explode( ',', $s['items_order'] ) : array_merge( $items, array_keys( $taxonomies ) );
		foreach ( array_merge( $items, array_keys( $taxonomies ) ) as $key ) {
			if ( ! in_array( $key, $order, true ) ) {
				$order[] = $key;
			}
		}

		$elements = array();
		$position = 0;

		foreach ( $order as $key ) {

			if ( in_array( $key, $items, true ) ) {

				$conf = isset( $s[ $key ] ) && is_array( $s[ $key ] ) ? $s[ $key ] : array();
				$show = isset( $conf['show'] ) ? $conf['show'] : 0;
				$row  = array(
					'key'      => $key,
					'kind'     => 'element',
					'name'     => isset( $titles[ $key ] ) ? HUSKY_AGENT_TOOLS::data_text( $titles[ $key ] ) : $key,
					'on'       => is_numeric( $show ) ? intval( $show ) > 0 : ! empty( $show ),
					'position' => ++$position,
				);
				if ( 'by_price' === $key ) {
					$types       = method_exists( woof(), 'get_price_filter_types' ) ? woof()->get_price_filter_types() : array();
					$row['view'] = isset( $types[ $show ] ) ? HUSKY_AGENT_TOOLS::data_text( $types[ $show ] ) : (string) $show;
				} elseif ( isset( $conf['view'] ) ) {
					$row['view'] = (string) $conf['view'];
				}
				foreach ( array( 'title', 'title_text', 'placeholder' ) as $t ) {
					if ( ! empty( $conf[ $t ] ) && is_string( $conf[ $t ] ) ) {
						$row[ 'title' === $t || 'title_text' === $t ? 'label' : $t ] = HUSKY_AGENT_TOOLS::data_text( $conf[ $t ] );
					}
				}
				$elements[] = $row;

			} elseif ( isset( $taxonomies[ $key ] ) ) {

				$custom     = isset( $s['custom_tax_label'][ $key ] ) ? (string) $s['custom_tax_label'][ $key ] : '';
				$excluded   = isset( $s['excluded_terms'][ $key ] ) ? (string) $s['excluded_terms'][ $key ] : '';
				$elements[] = array(
					'key'            => $key,
					'kind'           => 0 === strpos( $key, 'pa_' ) ? 'attribute' : 'taxonomy',
					'name'           => HUSKY_AGENT_TOOLS::data_text( $taxonomies[ $key ]->labels->name ),
					'on'             => ! empty( $s['tax'][ $key ] ),
					'position'       => ++$position,
					'view'           => isset( $s['tax_type'][ $key ] ) ? (string) $s['tax_type'][ $key ] : 'radio',
					'label'          => '' !== $custom ? HUSKY_AGENT_TOOLS::data_text( $custom ) : '',
					'show_title'     => ! isset( $s['show_title_label'][ $key ] ) || ! empty( $s['show_title_label'][ $key ] ),
					'logic'          => isset( $s['comparison_logic'][ $key ] ) ? (string) $s['comparison_logic'][ $key ] : 'OR',
					'excluded_terms' => $excluded,
					'service'        => in_array( $key, HUSKY_AGENT_TOOLS_READ::SERVICE_TAXONOMIES, true ),
				);
			}
		}

		$views = array();
		foreach ( (array) woof()->html_types as $k => $label ) {
			$views[ $k ] = HUSKY_AGENT_TOOLS::data_text( $label );
		}

		return array(
			'elements'        => $elements,
			'on'              => array_values( array_map( function ( $e ) {
				return $e['key'];
			}, array_filter( $elements, function ( $e ) {
				return $e['on'];
			} ) ) ),
			'available_views' => $views,
			'order_is_custom' => ! empty( $s['items_order'] ),
			'note'            => 'Elements that are off are listed too. The order is the order on the Structure tab; "view" is the element type of a taxonomy.',
		);
	}
}
