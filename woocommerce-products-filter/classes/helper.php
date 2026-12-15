<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

final class WOOF_HELPER {

	static $notices = array();

	// log test data while makes debbuging
	public static function log( $string ) {
		global $wp_filesystem;
		
		// Ensure WP_Filesystem is available
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}		
		
		WP_Filesystem();
		$log_file = WOOF_PATH . 'log.txt';
		$existing = $wp_filesystem->exists( $log_file ) ? $wp_filesystem->get_contents( $log_file ) : '';
		$wp_filesystem->put_contents( $log_file, $existing . $string . PHP_EOL, FS_CHMOD_FILE );
	}

	/**
	 * For HTML that WordPress scans for shortcodes once more after it is printed
	 * (block output, block widgets): square brackets become entities, so a value
	 * a visitor sent in the address can never be read as a shortcode. Browsers
	 * show the same text. Scripts and styles keep their brackets, there only an
	 * opening bracket in front of a registered shortcode name gets a space.
	 */
	public static function neutralize_shortcodes( $html ) {
		$html = (string) $html;
		if ( false === strpos( $html, '[' ) ) {
			return $html;
		}
		global $shortcode_tags;
		$tags = array();
		foreach ( array_keys( (array) $shortcode_tags ) as $tag ) {
			$tags[] = preg_quote( (string) $tag, '#' );
		}
		$tags = implode( '|', $tags );
		$out  = preg_replace_callback(
			'#(<(script|style)\b[^>]*>.*?</\2\s*>)|\[|\]#is',
			function ( $m ) use ( $tags ) {
				if ( ! empty( $m[1] ) ) {
					return '' === $tags ? $m[1] : preg_replace( '#\[(?=/?(?:' . $tags . ')(?![\w-]))#', '[ ', $m[1] );
				}
				return '[' === $m[0] ? '&#91;' : '&#93;';
			},
			$html
		);
		return null === $out ? str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $html ) : $out;
	}

	/**
	 * esc_attr() for a value that came with the request: square brackets go out
	 * as entities, so the value is never read as a shortcode by a later
	 * do_shortcode() pass over the page. The browser shows the same text.
	 */
	public static function esc_attr_no_shortcodes( $value ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_attr( (string) $value ) );
	}

	/**
	 * A price from the request: a number as it was typed, anything else as float.
	 */
	public static function sanitize_price( $value ) {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( '' === $value || preg_match( '/^-?\d+([.,]\d+)?$/', $value ) ) {
			return $value;
		}
		return (string) floatval( $value );
	}

	public static function escape( $value, $echo = false ) {
		if ( is_string( $value ) ) {
			if ( $echo ) {
				echo esc_html( $value );
			} else {
				return sanitize_text_field( esc_html( $value ) );
			}
		}
	}
	
	/**
	* Validate a view/type slug used to build an include path.
	* Allows only simple slug characters; rejects dots, slashes and
	* backslashes, so no directory-traversal sequence can pass. Returns ''
	* when the value is not a valid slug.
	*/
   public static function safe_view_slug( $value ) {
	   if ( is_string( $value ) && preg_match( '/^[a-z0-9_-]+$/i', $value ) ) {
		   return $value;
	   }
	   return '';
   }

	public static function get_server_var( $var ) {
		if ( ! isset( $_SERVER[ $var ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( urldecode( $_SERVER[ $var ] ) ) );// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	public static function safe_parse_str( $link ) {
		$query_array = array();
		if ( $link ) {
			parse_str( $link, $query_array );
		}
		
		return map_deep( wp_unslash( $query_array ), 'sanitize_text_field' );
	}

	/**
	 * Stored form of the "JavaScript code after AJAX is done" setting. The front prints it through
	 * html_entity_decode() and stripcslashes(), so the code takes the reverse steps here. The entities
	 * also carry <, > and % through sanitize_textarea_field(), which would cut them out of the code.
	 */
	public static function encode_js_setting( $code ) {
		$code = str_replace( '\\', '\\\\', $code );

		return str_replace( array( '&', '<', '>', '%' ), array( '&amp;', '&lt;', '&gt;', '&#37;' ), $code );
	}

	public static function sanitize_array( $array, $path = '' ) {

		$is_html     = array( 'override_no_products' );
		$is_textarea = array( 'init_only_on', 'custom_css_code', 'js_after_ajax_done', 'wpml_tax_labels', 'woof_conditionals', 'yoast_sitemap' );
		$is_js       = array();
		$is_slug     = array( 'search_view' ); // keys used to build include paths must be strict slugs

		// Nested multiline fields matched by their position in the settings tree,
		// because their key names are too generic to be whitelisted globally.
		$is_textarea_path = array( '~/seo_rules/[^/]+/[^/]+/description$~', '~^/woof_settings/mcp/(instructions|server_description|widget_text|allowed_origins|rl_ai_ranges)$~', '~^/mcp/(instructions|server_description|widget_text|allowed_origins|rl_ai_ranges)$~' );
		$is_html_path     = array( '~/seo_rules/[^/]+/[^/]+/text$~' );

		if ( is_array( $array ) && ! empty( $array ) ) {
			foreach ( $array as $key => $data ) {
				if ( is_array( $data ) ) {
					// Reassign the sanitized result: arrays are passed by value,
					// so without this the nested values were never sanitized.
					$array[ $key ] = self::sanitize_array( $data, $path . '/' . $key );
				} else {
					$raw_key  = $key;
					$key      = sanitize_text_field( $key );
					$key_path = $path . '/' . $key;
					// The value is stored under the sanitized key, so do not leave the raw key with the raw value
					if ( (string) $raw_key !== $key ) {
						unset( $array[ $raw_key ] );
					}
					if ( in_array( $key, $is_html ) || self::path_matches( $key_path, $is_html_path ) ) {
						$array[ $key ] = wp_kses_post( wp_unslash( $data ) );
					} elseif ( in_array( $key, $is_textarea ) || self::path_matches( $key_path, $is_textarea_path ) ) {
						$array[ $key ] = sanitize_textarea_field( $data );
					} elseif ( in_array( $key, $is_slug ) ) {
						// Strip anything that could form a traversal sequence.
						$array[ $key ] = preg_replace( '/[^a-z0-9_-]/i', '', (string) $data );
					} else {
						$array[ $key ] = sanitize_text_field( $data );
					}
				}
			}
		}

		return $array;
	}
	
	/**
	 * Check a settings-tree path like /woof_settings/woof_url_request/seo_rules/en/k1/text
	 * against a list of regular expressions.
	 */
	private static function path_matches( $key_path, $patterns ) {
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $key_path ) ) {
				return true;
			}
		}

		return false;
	}

	public static function sanitize_html_fields_array( $fiels ) {
		$array = array();
		foreach ( $fiels as $key => $data ) {
			$key           = sanitize_text_field( $key );
			$array[ $key ] = wp_kses( $data, wp_kses_allowed_html( 'post' ) );
		}
		return $array;
	}

	public static function parse_ext_data( $file_path ) {
		$info = array();
		if ( is_file( $file_path ) ) {
			if ( function_exists( 'parse_ini_file' ) ) {
				$info = parse_ini_file( $file_path );
			}

			if ( empty( $info ) ) {
				$array = file( $file_path );
				foreach ( $array as $val ) {
					if ( preg_match( '#^([^=]*)=([^=]*)$#isU', $val ) ) {
						list($key, $value)    = explode( '=', trim( $val ) );
						$info[ trim( $key ) ] = trim( $value, ' "' );
					}
				}
			}
		}
		return $info;
	}

	// for multi language strtolower
	// http://stackoverflow.com/questions/13288785/mb-strtolower-and-utf8-strings
	public static function strtolower( $string ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			$string = mb_strtolower( $string, 'UTF-8' );
		} else {
			$string = strtolower( $string );
		}

		return $string;
	}

	public static function get_terms( $taxonomy, $hide_empty = true, $get_childs = true, $selected = 0, $category_parent = 0 ) {
		static $collector = array();
		$lang_key         = ''; // WPML and Polylang compatibility
		if ( class_exists( 'SitePress' ) ) {
			// $lang_key = ICL_LANGUAGE_CODE;
			$lang_key = apply_filters( 'wpml_current_language', null );
		} elseif ( function_exists( 'pll_current_language' ) ) {
			$lang_key = (string) pll_current_language();
		}

		if ( isset( $collector[ $taxonomy ] ) ) {
			return $collector[ $taxonomy ];
		}

		// ***
		if ( isset( woof()->settings['cache_terms'] ) and intval( woof()->settings['cache_terms'] ) === 1 ) {
			$cache_key = 'woof_terms_cache_' . md5( $taxonomy . '-' . (int) $hide_empty . '-' . (int) $get_childs . '-' . (int) $selected . '-' . (int) $category_parent . '-' . $lang_key );
			if ( false !== ( $cats = get_transient( $cache_key ) ) ) {
				return $cats;
			}
		}
		// ***

		$args = array(
			'style'              => 'list',
			'show_count'         => 0,
			'hide_empty'         => $hide_empty,
			'use_desc_for_title' => 1,
			'child_of'           => 0,
			'hierarchical'       => true,
			'title_li'           => '',
			'show_option_none'   => '',
			'number'             => '',
			'echo'               => 0,
			'depth'              => 0,
			'current_category'   => $selected,
			'pad_counts'         => 0,
			'taxonomy'           => $taxonomy,
			'walker'             => 'Walker_Category',
		);

		// ***

		$orderby = apply_filters( 'woof_get_terms_orderby', $taxonomy );
		if ( ! empty( $orderby ) ) {
			if ( $orderby != $taxonomy ) {
				$args['orderby'] = $orderby;
			}
		}
		$order = apply_filters( 'woof_get_terms_order', $taxonomy, $orderby );
		if ( ! empty( $order ) ) {
			if ( $order != $taxonomy ) {
				$args['order'] = $order;
			}
		}

		// WPML compatibility
		if ( class_exists( 'SitePress' ) ) {
			// $args['lang'] = ICL_LANGUAGE_CODE;
			$args['lang'] = apply_filters( 'wpml_current_language', null );
		}

		$args = apply_filters( 'woof_get_terms_args', $args );

		$cats_objects = get_categories( $args );

		$cats = array();
		if ( ! empty( $cats_objects ) ) {
			foreach ( $cats_objects as $value ) {
				if ( is_object( $value ) and $value->category_parent == $category_parent ) {
					$cats[ $value->term_id ]            = array();
					$cats[ $value->term_id ]['term_id'] = $value->term_id;

					// non_latin_mode
					$cats[ $value->term_id ]['slug']     = urldecode( $value->slug );
					$cats[ $value->term_id ]['taxonomy'] = urldecode( $value->taxonomy );

					$cats[ $value->term_id ]['name']   = $value->name;
					$cats[ $value->term_id ]['count']  = $value->count;
					$cats[ $value->term_id ]['parent'] = $value->parent;
					if ( $get_childs ) {
						$cats[ $value->term_id ]['childs'] = self::assemble_terms_childs( $cats_objects, $value->term_id );
					}
				}
			}
		}

		// ***
		if ( isset( woof()->settings['cache_terms'] ) and intval( woof()->settings['cache_terms'] ) === 1 ) {
			$period = 0;

			$periods = array(
				0            => 0,
				'hourly'     => HOUR_IN_SECONDS,
				'twicedaily' => 12 * HOUR_IN_SECONDS,
				'daily'      => DAY_IN_SECONDS,
				'days2'      => 2 * DAY_IN_SECONDS,
				'days3'      => 3 * DAY_IN_SECONDS,
				'days4'      => 4 * DAY_IN_SECONDS,
				'days5'      => 5 * DAY_IN_SECONDS,
				'days6'      => 6 * DAY_IN_SECONDS,
				'days7'      => 7 * DAY_IN_SECONDS,
			);

			if ( isset( woof()->settings['cache_terms_auto_clean'] ) ) {
				$period = woof()->settings['cache_terms_auto_clean'];

				if ( ! $period ) {
					$period = 0;
				}
			}

			set_transient( $cache_key, $cats, $periods[ $period ] );
		}
		// ***

		$collector[ $taxonomy ] = $cats;
		return $cats;
	}

	// Multilingual (WPML, Polylang): the same term in the default language as array( 'term_id', 'slug' ).
	// Returns null if there is no multilingual plugin, the term is already in the default language
	// or it has no translation in the default language.
	public static function get_original_language_term( $term_id, $taxonomy ) {
		static $cache = array();

		$term_id = intval( $term_id );
		if ( $term_id <= 0 || empty( $taxonomy ) ) {
			return null;
		}

		$cache_key = $taxonomy . ':' . $term_id;
		if ( array_key_exists( $cache_key, $cache ) ) {
			return $cache[ $cache_key ];
		}

		$original_id = 0;
		if ( class_exists( 'SitePress' ) ) {
			$default_lang = apply_filters( 'wpml_default_language', null );
			if ( ! empty( $default_lang ) ) {
				$original_id = intval( apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $default_lang ) );
			}
		} elseif ( function_exists( 'pll_default_language' ) && function_exists( 'pll_get_term' ) ) {
			$default_lang = pll_default_language();
			if ( ! empty( $default_lang ) ) {
				$original_id = intval( pll_get_term( $term_id, $default_lang ) );
			}
		}

		$original = null;
		if ( $original_id > 0 && $original_id !== $term_id ) {
			// Read the slug directly: with WPML "Adjust IDs for multilingual functionality"
			// get_term() may return the term translated into the current language
			global $wpdb;
			$slug = $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE term_id = %d", $original_id ) );
			if ( null !== $slug ) {
				$original = array(
					'term_id' => $original_id,
					'slug'    => urldecode( $slug ), // non_latin_mode, as in get_terms()
				);
			}
		}

		$cache[ $cache_key ] = $original;
		return $original;
	}

	// just for get_terms
	private static function assemble_terms_childs( $cats_objects, $parent_id ) {
		$res = array();
		foreach ( $cats_objects as $value ) {
			if ( $value->category_parent == $parent_id ) {
				$res[ $value->term_id ]['term_id'] = $value->term_id;
				$res[ $value->term_id ]['name']    = $value->name;

				// non_latin_mode
				$res[ $value->term_id ]['slug']     = urldecode( $value->slug );
				$res[ $value->term_id ]['taxonomy'] = urldecode( $value->taxonomy );

				$res[ $value->term_id ]['count']  = $value->count;
				$res[ $value->term_id ]['parent'] = $value->parent;
				$res[ $value->term_id ]['childs'] = self::assemble_terms_childs( $cats_objects, $value->term_id );
			}
		}

		return $res;
	}

	// https://wordpress.org/support/topic/translated-label-with-wpml
	// for taxonomies labels translations
	public static function wpml_translate( $taxonomy_info, $string = '', $index = -1 ) {
		if ( empty( $string ) ) {
			if ( is_object( $taxonomy_info ) && isset( woof()->settings['custom_tax_label'] ) && isset( woof()->settings['custom_tax_label'][ $taxonomy_info->name ] ) ) {
				$string = stripcslashes( woof()->settings['custom_tax_label'][ $taxonomy_info->name ] );
			}
		}

		if ( empty( $string ) ) {
			if ( is_object( $taxonomy_info ) ) {
				// fix for WPML
				if ( isset( $taxonomy_info->labels->name ) and ! empty( $taxonomy_info->labels->name ) ) {
					$string = $taxonomy_info->labels->name;
				} else {
					$string = $taxonomy_info->label;
				}
			}
		}

		// ***
		$check_for_custom_label = false;
		if ( class_exists( 'SitePress' ) or class_exists( 'Polylang' ) ) {
			if ( class_exists( 'SitePress' ) ) {
				// $lang = ICL_LANGUAGE_CODE;
				$lang = apply_filters( 'wpml_current_language', null );
			}
			if ( class_exists( 'Polylang' ) ) {
				$lang = get_locale();
			}
			$woof_settings = get_option( 'woof_settings' );
			if ( isset( $woof_settings['wpml_tax_labels'] ) and ! empty( $woof_settings['wpml_tax_labels'] ) ) {
				$translations = $woof_settings['wpml_tax_labels'];

				if ( isset( $translations[ $lang ] ) ) {
					foreach ( $translations[ $lang ] as $k => $data ) {
						$translations[ $lang ][ self::strtolower( $k ) ] = $data;
					}
					if ( isset( $translations[ $lang ][ self::strtolower( trim( $string ) ) ] ) ) {
						$string = $translations[ $lang ][ self::strtolower( trim( $string ) ) ];
					} else {
						$check_for_custom_label = true;
					}
				} else {
					$check_for_custom_label = true;
				}
			} else {
				$check_for_custom_label = true;
			}
		}

		// +++
		if ( empty( $string ) ) {
			$check_for_custom_label = false;
		}

		// for hierarchy titles type of: name1+name2+name3^Title
		if ( $index != -1 ) {
			if ( stripos( $string, '+' ) ) {
				$tmp = explode( '+', $string );
				if ( isset( $tmp[ $index ] ) ) {
					$string = explode( '^', $tmp[ $index ] );
					$string = $string[0];
				}
			}
		}

		return apply_filters( 'woof_filter_title', $string, $taxonomy_info, $index );
	}

	public static function price_filter_e( $additional_taxes = '', $min = null, $max = null ) {
		global $_chosen_attributes, $wpdb, $wp, $WOOF;
		$request = woof()->get_request_data();
		if ( ! isset( $additional_taxes ) ) {
			$additional_taxes = '';
		}
		if ( $min === null && $max === null ) {
			$min = self::get_min_price( $additional_taxes );
			$max = self::get_max_price( $additional_taxes );
		}

		$min_price = woof()->is_isset_in_request_data( 'min_price' ) ? self::sanitize_price( $request['min_price'] ) : '';
		$max_price = woof()->is_isset_in_request_data( 'max_price' ) ? self::sanitize_price( $request['max_price'] ) : '';
		if ( wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_shop' ) && ! wc_prices_include_tax() ) {
			$tax_classes = array_merge( array( '' ), WC_Tax::get_tax_classes() );
			$class_max   = $max;
			$class_min   = $min;
			foreach ( $tax_classes as $tax_class ) {
				if ( $tax_rates = WC_Tax::get_rates( $tax_class ) ) {
					$class_max = ceil( $max + WC_Tax::get_tax_total( WC_Tax::calc_exclusive_tax( $max, $tax_rates ) ) );
					$class_min = floor( $min + WC_Tax::get_tax_total( WC_Tax::calc_exclusive_tax( $min, $tax_rates ) ) );
				}
			}
			$min = $class_min;
			$max = $class_max;
		}

		// ***
		$min_price = ( $min_price ) ?: $min;
		$max_price = ( $max_price ) ?: $max;

		if ( $min == $max ) {
			echo esc_attr( '' );
			return;
		}
		if ( '' == get_option( 'permalink_structure' ) ) {
			$form_action = remove_query_arg( array( 'page', 'paged' ), add_query_arg( $wp->query_string, '', home_url( $wp->request ) ) );
		} else {
			$form_action = preg_replace( '%\/page/[0-9]+%', '', home_url( trailingslashit( $wp->request ) ) );
		}
		?>

		<form method="get" action="<?php echo esc_attr( $form_action ); ?>">
			<div class="price_slider_wrapper">
				<div class="price_slider" style="display:none;"></div>
				<div class="price_slider_amount">
					<input type="text" id="min_price" name="min_price" value="<?php echo esc_attr( apply_filters( 'woocommerce_price_filter_widget_amount', $min_price ) ); ?>" data-min="<?php echo esc_attr( apply_filters( 'woocommerce_price_filter_widget_amount', $min ) ); ?>" placeholder="<?php esc_html_e( 'Min price', 'woocommerce-products-filter' ); ?>" /><input type="text" id="max_price" name="max_price" value="<?php echo esc_attr( apply_filters( 'woocommerce_price_filter_widget_amount', $max_price ) ); ?>" data-max="<?php echo esc_attr( apply_filters( 'woocommerce_price_filter_widget_amount', $max ) ); ?>" placeholder="<?php esc_html_e( 'Max price', 'woocommerce-products-filter' ); ?>" /><button type="submit" class="button"><?php esc_html_e( 'Filter', 'woocommerce-products-filter' ); ?></button>
					<div class="price_label" style="display:none;">
						<?php esc_html_e( 'Price:', 'woocommerce-products-filter' ); ?> <span class="from"></span> &mdash; <span class="to"></span>
					</div>
					<?php if ( get_search_query() ) { ?>
						<input type="hidden" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" />
					<?php } ?>
					<?php if ( isset( $_GET['post_type'] ) && ! empty( $_GET['post_type'] ) ) { ?>
						<input type="hidden" name="post_type" value="<?php echo esc_attr( sanitize_key( $_GET['post_type'] ) ); ?>" />
					<?php } ?>	

					<?php if ( isset( $_GET['product_cat'] ) && ! empty( $_GET['product_cat'] ) ) { ?>
						<input type="hidden" name="product_cat" value="<?php echo esc_attr( sanitize_key( $_GET['product_cat'] ) ); ?>" />
					<?php } ?>

					<?php if ( isset( $_GET['product_tag'] ) && ! empty( $_GET['product_tag'] ) ) { ?>
						<input type="hidden" name="product_tag" value="<?php echo esc_attr( sanitize_key( $_GET['product_tag'] ) ); ?>" />
					<?php } ?>	

					<?php if ( isset( $_GET['orderby'] ) && ! empty( $_GET['orderby'] ) ) { ?>
						<input type="hidden" name="orderby" value="<?php echo esc_attr( sanitize_key( $_GET['orderby'] ) ); ?>" />
					<?php } ?>
					<?php
					if ( $_chosen_attributes ) {
						foreach ( $_chosen_attributes as $attribute => $data ) {
							$taxonomy_filter = 'filter_' . str_replace( 'pa_', '', $attribute );
							?>
							<input type="hidden" name="<?php echo esc_attr( $taxonomy_filter ); ?>" value="<?php echo esc_attr( implode( ',', $data['terms'] ) ); ?>" />
							<?php if ( 'or' == $data['query_type'] ) { ?>
								<input type="hidden" name="<?php echo esc_attr( str_replace( 'pa_', 'query_type_', $attribute ) ); ?>" value="or" />
								<?php
							}
						}
					}
					?>

					<div class="clear"></div>
				</div>
			</div>	
		</form>	
		<?php
	}

	// drawing of native woo price filter
	// don't use it
	public static function price_filter( $additional_taxes = '' ) {
		global $_chosen_attributes, $wpdb, $wp, $WOOF;
		$request = woof()->get_request_data();

		$min_price = woof()->is_isset_in_request_data( 'min_price' ) ? self::sanitize_price( $request['min_price'] ) : '';
		$max_price = woof()->is_isset_in_request_data( 'max_price' ) ? self::sanitize_price( $request['max_price'] ) : '';

		// Remember current filters/search
		$fields = '';

		if ( get_search_query() ) {
			$fields .= '<input type="hidden" name="s" value="' . get_search_query() . '" />';
		}

		if ( ! empty( $_GET['post_type'] ) ) {
			$fields .= '<input type="hidden" name="post_type" value="' . esc_attr( sanitize_key( $_GET['post_type'] ) ) . '" />';
		}

		if ( ! empty( $_GET['product_cat'] ) ) {
			$fields .= '<input type="hidden" name="product_cat" value="' . esc_attr( sanitize_key( $_GET['product_cat'] ) ) . '" />';
		}

		if ( ! empty( $_GET['product_tag'] ) ) {
			$fields .= '<input type="hidden" name="product_tag" value="' . esc_attr( sanitize_key( $_GET['product_tag'] ) ) . '" />';
		}

		if ( ! empty( $_GET['orderby'] ) ) {
			$fields .= '<input type="hidden" name="orderby" value="' . esc_attr( sanitize_key( $_GET['orderby'] ) ) . '" />';
		}

		if ( $_chosen_attributes ) {
			foreach ( $_chosen_attributes as $attribute => $data ) {
				$taxonomy_filter = 'filter_' . str_replace( 'pa_', '', $attribute );

				$fields .= '<input type="hidden" name="' . sanitize_text_field( $taxonomy_filter ) . '" value="' . sanitize_text_field( implode( ',', $data['terms'] ) ) . '" />';

				if ( 'or' == $data['query_type'] ) {
					$fields .= '<input type="hidden" name="' . sanitize_text_field( str_replace( 'pa_', 'query_type_', $attribute ) ) . '" value="or" />';
				}
			}
		}
		if ( ! isset( $additional_taxes ) ) {
			$additional_taxes = '';
		}

		// ***
		$min = self::get_min_price( $additional_taxes );
		$max = self::get_max_price( $additional_taxes );

		if ( wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_shop' ) && ! wc_prices_include_tax() ) {
			$tax_classes = array_merge( array( '' ), WC_Tax::get_tax_classes() );
			$class_max   = $max;
			$class_min   = $min;
			foreach ( $tax_classes as $tax_class ) {
				if ( $tax_rates = WC_Tax::get_rates( $tax_class ) ) {
					$class_max = ceil( $max + WC_Tax::get_tax_total( WC_Tax::calc_exclusive_tax( $max, $tax_rates ) ) );
					$class_min = floor( $min + WC_Tax::get_tax_total( WC_Tax::calc_exclusive_tax( $min, $tax_rates ) ) );
				}
			}
			$min = $class_min;
			$max = $class_max;
		}

		// ***
		$min_price = ( $min_price ) ?: $min;
		$max_price = ( $max_price ) ?: $max;

		if ( $min == $max ) {
			echo esc_attr( '' );
			return;
		}

		if ( '' == get_option( 'permalink_structure' ) ) {
			$form_action = remove_query_arg( array( 'page', 'paged' ), add_query_arg( $wp->query_string, '', home_url( $wp->request ) ) );
		} else {
			$form_action = preg_replace( '%\/page/[0-9]+%', '', home_url( trailingslashit( $wp->request ) ) );
		}

		$price_slider_html = '<form method="get" action="' . sanitize_text_field( $form_action ) . '">
			<div class="price_slider_wrapper">
				<div class="price_slider" style="display:none;"></div>
				<div class="price_slider_amount">
					<input type="text" id="min_price" name="min_price" value="' . sanitize_text_field( apply_filters( 'woocommerce_price_filter_widget_amount', $min_price ) ) . '" data-min="' . sanitize_text_field( apply_filters( 'woocommerce_price_filter_widget_amount', $min ) ) . '" placeholder="' . esc_html__( 'Min price', 'woocommerce-products-filter' ) . '" />
					<input type="text" id="max_price" name="max_price" value="' . sanitize_text_field( apply_filters( 'woocommerce_price_filter_widget_amount', $max_price ) ) . '" data-max="' . sanitize_text_field( apply_filters( 'woocommerce_price_filter_widget_amount', $max ) ) . '" placeholder="' . esc_html__( 'Max price', 'woocommerce-products-filter' ) . '" />
					<button type="submit" class="button">' . esc_html__( 'Filter', 'woocommerce-products-filter' ) . '</button>
					<div class="price_label" style="display:none;">
						' . esc_html__( 'Price:', 'woocommerce-products-filter' ) . ' <span class="from"></span> &mdash; <span class="to"></span>
					</div>
					' . $fields . '
					<div class="clear"></div>
				</div>
			</div>
		</form>';

		$price_slider_data = array(
			'form_action' => sanitize_text_field( $form_action ),
			'min_price'   => sanitize_text_field( $min_price ),
			'max_price'   => sanitize_text_field( $max_price ),
			'fields'      => $fields,
		);

		echo wp_kses_post( apply_filters( 'woof_price_slider_html', $price_slider_html, $price_slider_data ) );
	}

	// for drop-down price filter
	public static function get_price2_filter_data( $additional_taxes = '' ) {
		// $woof_settings = get_option('woof_settings', array());
		$woof_settings = woof()->settings;

		if ( isset( $woof_settings['by_price']['ranges'] ) and ! empty( $woof_settings['by_price']['ranges'] ) ) {

			$res             = array();
			$request         = woof()->get_request_data();
			$res['selected'] = '';
			if ( isset( $request['min_price'] ) and isset( $request['max_price'] ) ) {
				$res['selected'] = $request['min_price'] . '-' . $request['max_price'];
			}

			// +++
			$r          = array(); // drop-doen options
			$rc         = array(); // count of items
			$ranges     = explode( ',', trim( $woof_settings['by_price']['ranges'] ) );
			$get        = $request;
			$max        = self::get_max_price();
			$show_count = get_option( 'woof_show_count', 0 );
			foreach ( $ranges as $value ) {
				$key = str_replace( 'i', $max, $value );
				// +++
				$tmp           = explode( '-', trim( $value ) );
				$wc_price_args = array();

				if ( class_exists( 'WOOCS' ) ) {
					$tmp[0] = apply_filters( 'woocs_exchange_value', $tmp[0] );
				}

				$tmp[0] = wc_price( floatval( $tmp[0] ), $wc_price_args );

				if ( isset( $tmp[1] ) && $tmp[1] != 'i' ) {
					if ( class_exists( 'WOOCS' ) ) {
						$tmp[1] = apply_filters( 'woocs_exchange_value', $tmp[1] );
					}
					$tmp[1] = wc_price( floatval( $tmp[1] ), $wc_price_args );
				} else {
					$tmp[1] = '&#8734;';
				}
				// just note to avoid
				$value = $tmp[0] . ' - ' . $tmp[1];
				// ***
				$v = explode( '-', $key );
				if ( ! isset( $v[1] ) ) {
					$v[1] = PHP_INT_MAX;
				}
				$_GET['min_price'] = floatval( $v[0] );
				$_GET['max_price'] = floatval( $v[1] );
				// ***
				if ( $v[0] >= $v[1] ) {
					continue;
				}

				// ***
				$r[ $key ] = $value;
				if ( $show_count ) {
					$rc[ $key ] = woof()->dynamic_count( null, 'none', $additional_taxes );
				} else {
					$rc[ $key ] = 0;
				}
			}
			$_GET = map_deep( wp_unslash( $get ), 'sanitize_text_field' );

			$ranges['options'] = $r;
			$ranges['count']   = $rc;
			// +++
			$res['ranges'] = $ranges;
			return $res;
		}

		return array();
	}

	public static function set_layered_nav_product_ids() {
		// after update to woo 2.6.x this function can be removed
		if ( WOOF_REQUEST::isset( 'woof_wp_query_ids' ) ) {
			if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) and WOOF_REQUEST::isset( 'predict_ids_and_continue' ) ) {
				// for relevant recounting of price range on cat page in AJAX mode
				WC()->query->layered_nav_product_ids = WOOF_REQUEST::get( 'woof_wp_query_ids' );
			}
		}
	}

	/**
	 * Get filtered min price for current products.
	 *
	 * @return int
	 * woocommerce native function from 2.6.0 version - added by HUSKY author
	 */
	// wp-content\plugins\woocommerce\includes\widgets\class-wc-widget-price-filter.php
	public static function get_filtered_price( $additional_taxes = '' ) {
		global $wpdb, $wp_the_query, $WOOF;

		$args      = $wp_the_query->query_vars;
		$tax_query = isset( $args['tax_query'] ) ? $args['tax_query'] : array();

		if ( is_object( $wp_the_query->tax_query ) ) {
			$tax_query = $wp_the_query->tax_query->queries; // fix for cat page
		}
		$meta_query = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
		// ++++
		// fix  for  adapt slider in shortcode
		// $tax_query = self::expand_additional_taxes_string($additional_taxes, $tax_query);
		$tax_query = woof()->get_tax_query( $additional_taxes );

		$current_term = woof()->get_really_current_term();
		if ( ! empty( $current_term ) && isset( $current_term->taxonomy ) ) {
			$tax_query[] = array(
				'taxonomy' => $current_term->taxonomy,
				'field'    => 'slug', // id
				'terms'    => $current_term->slug,
			);
		}

		// fix  if current query has more them  one taxonomy
		$temp_arr = array();
		// A non-string value (for example pa_color[]=red in the URL) must not reach explode()
		if ( isset( $args['taxonomy'] ) and isset( $args[ $args['taxonomy'] ] ) and is_string( $args[ $args['taxonomy'] ] ) and ! empty( $args[ $args['taxonomy'] ] ) ) {
			$temp_arr = explode( ',', $args[ $args['taxonomy'] ] );
			if ( ! $temp_arr or count( $temp_arr ) < 1 ) {
				$temp_arr = array();
			}
		}

		if ( ! empty( $args['taxonomy'] ) && ! empty( $args['term'] ) ) {
			$tax_query[] = array(
				'taxonomy' => $args['taxonomy'],
				'terms'    => ( empty( $temp_arr ) ) ? array( $args['term'] ) : $temp_arr,
				'field'    => 'slug',
			);
		}

		if ( ! empty( $meta_query ) and is_array( $meta_query ) ) {
			foreach ( $meta_query as $key => $query ) {
				if ( ! empty( $query['price_filter'] ) || ! empty( $query['rating_filter'] ) ) {
					unset( $meta_query[ $key ] );
				}
			}
		}
		// serialize($tax_query)();
		$meta_query = new WP_Meta_Query( $meta_query );
		$tax_query  = new WP_Tax_Query( $tax_query );

		$meta_query_sql = $meta_query->get_sql( 'post', $wpdb->posts, 'ID' );
		$tax_query_sql  = $tax_query->get_sql( $wpdb->posts, 'ID' );

		$sql  = "SELECT min( FLOOR( price_meta.meta_value + 0.0)  ) as min_price, max( CEILING( price_meta.meta_value + 0.0)  )as max_price FROM {$wpdb->posts} ";
		$sql .= " LEFT JOIN {$wpdb->postmeta} as price_meta ON {$wpdb->posts}.ID = price_meta.post_id " . $tax_query_sql['join'] . $meta_query_sql['join'];
		$sql .= " WHERE {$wpdb->posts}.post_type = 'product'
					AND {$wpdb->posts}.post_status = 'publish'
					AND price_meta.meta_key IN ('" . implode( "','", array_map( 'esc_sql', apply_filters( 'woocommerce_price_filter_meta_keys', array( '_price' ) ) ) ) . "')
					AND price_meta.meta_value > '' ";
		$sql .= $tax_query_sql['where'] . $meta_query_sql['where'];
		
		$sql  = apply_filters( 'woof_get_filtered_price_query', $sql );

		// The same price range is requested several times per page (min and max of every price filter),
		// so each distinct query runs only once per request
		static $request_cache = array();
		$data_key = md5( $sql . 'woof' );
		if ( array_key_exists( $data_key, $request_cache ) ) {
			return $request_cache[ $data_key ];
		}

		if ( isset( woof()->settings['price_transient'] ) and woof()->settings['price_transient'] ) {
			$data = get_transient( 'woof_min_max_prices' );

			if ( ! is_array( $data ) ) {
				$data = array();
			}

			if ( isset( $data[ $data_key ] ) ) {
				$request_cache[ $data_key ] = $data[ $data_key ];
				return $data[ $data_key ];
			}

            //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL built by WP_Meta_Query and WP_Tax_Query internals, not user input.
			$prices = $wpdb->get_row( $sql );

			$data[ $data_key ] = $prices;
			// one option holds every price range ever asked for: only the newest are kept
			$limit = max( 10, intval( apply_filters( 'woof_min_max_prices_cache_size', 200 ) ) );
			if ( count( $data ) > $limit ) {
				$data = array_slice( $data, -$limit, null, true );
			}
			set_transient( 'woof_min_max_prices', $data, 1 * 24 * 3600 ); // 1 day
		} else {
            //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL built by WP_Meta_Query and WP_Tax_Query internals, not user input.
			$prices = $wpdb->get_row( $sql );
		}

		$request_cache[ $data_key ] = $prices;
		return $prices;
	}

	public static function get_max_price( $additional_taxes = '' ) {
		global $wpdb;

		if ( version_compare( WOOCOMMERCE_VERSION, '2.6', '>' ) ) {
			$prices    = self::get_filtered_price( $additional_taxes );
			$max_price = $prices->max_price ?: 0;
		} else {
			// not supported
		}

		// If taxes are included and need to be shown with tax
		if ( wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_shop' ) ) {
			// Find the product with the highest price
			$product_id = $wpdb->get_var(
				$wpdb->prepare(
					"
            SELECT post_id 
            FROM {$wpdb->postmeta} 
            WHERE meta_key = '_price' 
            AND meta_value = %s
            LIMIT 1
        ",
					$max_price
				)
			);

			if ( $product_id ) {
				$product = wc_get_product( $product_id );
				if ( $product ) {
					// Get the price including taxes via the WooCommerce API
					$max_price = wc_get_price_including_tax( $product );
				}
			}
		}

		return apply_filters( 'woof_get_max_price', ceil( $max_price ), $additional_taxes );
	}

	public static function get_min_price( $additional_taxes = '' ) {
		global $wpdb;
		if ( version_compare( WOOCOMMERCE_VERSION, '2.6', '>' ) ) {
			$prices = self::get_filtered_price( $additional_taxes );
			$min    = floor( $prices->min_price ?: 0 );
		} else {
			self::set_layered_nav_product_ids();
			if ( 0 === sizeof( WC()->query->layered_nav_product_ids ) ) {
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Table names are WordPress globals, not user input.
				$min = floor(
					$wpdb->get_var(
						"SELECT min(meta_value + 0)
                FROM {$wpdb->posts}
                LEFT JOIN {$wpdb->postmeta} ON {$wpdb->posts}.ID = {$wpdb->postmeta}.post_id
                WHERE meta_key IN (\"" . implode( '","', apply_filters( 'woocommerce_price_filter_meta_keys', array( '_price', '_min_variation_price' ) ) ) . '")
                AND meta_value != ""'
					)
				);
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			} else {
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Table names are WordPress globals. Product IDs sanitized via absint().
				$min = floor(
					$wpdb->get_var(
						"SELECT min(meta_value + 0)
                FROM {$wpdb->posts}
                LEFT JOIN {$wpdb->postmeta} ON {$wpdb->posts}.ID = {$wpdb->postmeta}.post_id
                WHERE meta_key IN (\"" . implode( '","', apply_filters( 'woocommerce_price_filter_meta_keys', array( '_price', '_min_variation_price' ) ) ) . "\")
                AND meta_value != \"\"
                AND (
                    {$wpdb->posts}.ID IN (" . implode( ',', array_map( 'absint', WC()->query->layered_nav_product_ids ) ) . ")
                    OR (
                        {$wpdb->posts}.post_parent IN (" . implode( ',', array_map( 'absint', WC()->query->layered_nav_product_ids ) ) . ")
                        AND {$wpdb->posts}.post_parent != 0
                    )
                )"
					)
				);
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			}
		}
		return apply_filters( 'woof_get_min_price', $min, $additional_taxes );
	}

	// is customer look the site from mobile device
	public static function is_mobile_device() {
		return wp_is_mobile();
	}

	public static function show_admin_notice( $key ) {
		woof()->render_html_e( WOOF_PATH . 'views/notices/' . $key . '.php' );
	}

	public static function add_notice( $key ) {
		$notices   = get_option( 'woof_notices', array() );
		$is_hidden = false;
		if ( isset( $notices[ $key ] ) and $notices[ $key ] == 'hidden' ) {
			$is_hidden = true;
		}

		if ( ! $is_hidden ) {
			self::$notices[] = $key;
			$notices[]       = $key;
			update_option( 'woof_notices', $notices );
		}
	}

	public static function hide_admin_notices() {
		if ( isset( $_GET['woof_hide_notice'] ) && isset( $_GET['_wpnonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) ) ) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'woocommerce-products-filter' ) );
			}

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'Cheatin&#8217; huh?', 'woocommerce-products-filter' ) );
			}

			$key = sanitize_key( wp_unslash( $_GET['woof_hide_notice'] ) );
			unset( self::$notices[ $key ] );
			$notices         = get_option( 'woof_notices', array() );
			$notices[ $key ] = 'hidden';
			update_option( 'woof_notices', $notices );
		}
	}

	public static function draw_tooltipe( $title, $tooltip_text ) {
		if ( ! $tooltip_text or empty( $tooltip_text ) or $tooltip_text == 'none' ) {
			return '';
		}

		if ( ! isset( woof()->settings['use_tooltip'] ) ) {
			$show_tooltip = 1;
		} else {
			$show_tooltip = woof()->settings['use_tooltip'];
		}
		if ( ! $show_tooltip ) {
			return '';
		}

		$tooltip_text = self::wpml_translate( null, stripcslashes( wp_strip_all_tags( $tooltip_text ) ) );
		$toggle_image = ( ( isset( woof()->settings['woof_tooltip_img'] ) and ! empty( woof()->settings['woof_tooltip_img'] ) ) ? woof()->settings['woof_tooltip_img'] : WOOF_LINK . 'img/woof_info_icon.svg' );
		$current_id   = uniqid( 'woof_tooltip_content' );
		?>
		<img src="<?php echo esc_url( $toggle_image ); ?>" class="woof_tooltip_header" data-tooltip-content="#<?php echo esc_attr( $current_id ); ?>" alt="<?php esc_html_e( 'info', 'woocommerce-products-filter' ); ?>">
		<span class="woof_tooltip_templates">
			<span id="<?php echo esc_attr( $current_id ); ?>">
				<span class="woof_tooltip_title"><?php echo wp_kses_post( wp_unslash( $title ) ); ?></span>
				<span class="woof_tooltip_text"><?php echo wp_kses_post( wp_unslash( $tooltip_text ) ); ?></span>
			</span>
		</span>          
		<?php
	}

	public static function draw_title_toggle( $show, $block_is_closed ) {
		if ( ! $show ) {
			return '';
		}

		$condition   = 'closed';
		$toggle_type = ( ( isset( woof()->settings['toggle_type'] ) and ! empty( woof()->settings['toggle_type'] ) ) ? woof()->settings['toggle_type'] : 'text' );

		if ( $block_is_closed ) {
			$toggle_text  = ( ( isset( woof()->settings['toggle_closed_text'] ) and ! empty( woof()->settings['toggle_closed_text'] ) ) ? self::wpml_translate( null, woof()->settings['toggle_closed_text'] ) : '+' );
			$toggle_image = ( ( isset( woof()->settings['toggle_closed_image'] ) and ! empty( woof()->settings['toggle_closed_image'] ) ) ? woof()->settings['toggle_closed_image'] : WOOF_LINK . 'img/plus.svg' );
		} else {
			$toggle_text  = ( ( isset( woof()->settings['toggle_opened_text'] ) and ! empty( woof()->settings['toggle_opened_text'] ) ) ? self::wpml_translate( null, woof()->settings['toggle_opened_text'] ) : '-' );
			$toggle_image = ( ( isset( woof()->settings['toggle_opened_image'] ) and ! empty( woof()->settings['toggle_opened_image'] ) ) ? woof()->settings['toggle_opened_image'] : WOOF_LINK . 'img/minus.svg' );
			$condition    = 'opened';
		}

		if ( $toggle_type == 'text' or empty( $toggle_image ) ) {
			?>
			<a href="javascript: void(0);" title="<?php esc_html_e( 'toggle', 'woocommerce-products-filter' ); ?>" class="woof_front_toggle woof_front_toggle_<?php echo esc_attr( $condition ); ?>" data-condition="<?php echo esc_attr( $condition ); ?>"><?php echo esc_html( $toggle_text ); ?></a>
			<?php
		} else {
			?>
			<a href="javascript: void(0);" title="<?php esc_html_e( 'toggle', 'woocommerce-products-filter' ); ?>" class="woof_front_toggle woof_front_toggle_<?php echo esc_attr( $condition ); ?>" data-condition="<?php echo esc_attr( $condition ); ?>">
				<img src="<?php echo esc_url( $toggle_image ); ?>" alt="<?php esc_html_e( 'toggle', 'woocommerce-products-filter' ); ?>" />
			</a>
			<?php
		}
	}

	// for checkboxes,radio,colors,labels,images
	public static function draw_more_less_button( $type ) {
		// $type - color,radio,checkbox,label,image
		$args = array(
			'type' => isset( woof()->settings['more_less_type'] ) ? woof()->settings['more_less_type'] : 'text',
		);
		if ( 'image' == $args['type'] ) {
			$args['closed'] = isset( woof()->settings['more_less_opened_image'] ) ? woof()->settings['more_less_opened_image'] : '';
			$args['opened'] = isset( woof()->settings['more_less_closed_image'] ) ? woof()->settings['more_less_closed_image'] : '';

			if ( empty( $args['closed'] ) || empty( $args['opened'] ) ) {
				$args['type'] = 'text';
			}
		}

		if ( 'text' == $args['type'] ) {
			$args['closed'] = isset( woof()->settings['more_less_opened_text'] ) && ! empty( woof()->settings['more_less_opened_text'] ) ? woof()->settings['more_less_opened_text'] : esc_html__( 'Show more', 'woocommerce-products-filter' );
			$args['opened'] = isset( woof()->settings['more_less_closed_text'] ) && ! empty( woof()->settings['more_less_closed_text'] ) ? woof()->settings['more_less_closed_text'] : esc_html__( 'Show less', 'woocommerce-products-filter' );

			// translate
			$args['closed'] = self::wpml_translate( null, $args['closed'] );
			$args['opened'] = self::wpml_translate( null, $args['opened'] );
		}

		$args = apply_filters( 'woof_get_more_less_button_' . $type, $args );

		if ( $args['type'] == 'image' ) {
			?>
			<a href="javascript:void(0);" class="woof_open_hidden_li_btn" data-type="<?php echo esc_attr( $args['type'] ); ?>" data-state="closed" data-closed="<?php echo esc_attr( $args['closed'] ); ?>" data-opened="<?php echo esc_attr( $args['opened'] ); ?>"><img src="<?php echo esc_url( $args['closed'] ); ?>" alt="" /></a>
			<?php
		} else {
			?>
			<a href="javascript:void(0);" class="woof_open_hidden_li_btn" data-type="<?php echo esc_attr( $args['type'] ); ?>" data-state="closed" data-closed="<?php echo esc_attr( $args['closed'] ); ?>" data-opened="<?php echo esc_attr( $args['opened'] ); ?>"><?php echo esc_html( $args['closed'] ); ?></a>
			<?php
		}
	}

	public static function recurse_dirsize( $directory, $exclude = '' ) {
		$size      = 0;
		$directory = untrailingslashit( $directory );
		// ***
		if ( ! file_exists( $directory ) || ! is_dir( $directory ) || ! is_readable( $directory ) || $directory === $exclude ) {
			return false;
		}
		// ***
		if ( $handle = opendir( $directory ) ) {
			while ( ( $file = readdir( $handle ) ) !== false ) {
				$path = $directory . '/' . $file;
				if ( $file != '.' && $file != '..' ) {
					if ( is_file( $path ) ) {
						$size += filesize( $path );
					} elseif ( is_dir( $path ) ) {
						$handlesize = self::recurse_dirsize( $path, $exclude );
						if ( $handlesize > 0 ) {
							$size += $handlesize;
						}
					}
				}
			}
			closedir( $handle );
		}
		return $size;
	}

	public static function expand_additional_taxes_string( $additional_taxes, $res = array() ) {
		if ( ! empty( $additional_taxes ) ) {
			$t = explode( '+', $additional_taxes );
			if ( ! empty( $t ) and is_array( $t ) ) {
				foreach ( $t as $string ) {
					$tmp       = explode( ':', $string );
					$tax_slug  = $tmp[0];
					$tax_terms = explode( ',', $tmp[1] );
					$slugs     = array();
					foreach ( $tax_terms as $term_id ) {
						$term = get_term( intval( $term_id ), $tax_slug );
						if ( is_object( $term ) and ! is_wp_error( $term ) ) {
							$slugs[] = $term->slug;
						}
					}

					// ***
					if ( ! empty( $slugs ) ) {
						$res[] = array(
							'taxonomy' => $tax_slug,
							'field'    => 'slug', // id
							'terms'    => $slugs,
						);
					}
				}
			}
		}

		return $res;
	}

	public static function recursiveRemoval( &$array, $val ) {
		if ( is_array( $array ) ) {
			foreach ( $array as $key => &$arrayElement ) {
				if ( isset( $arrayElement['key'] ) and $arrayElement['key'] == $val ) {
					unset( $array[ $key ] );
				}
				if ( is_array( $arrayElement ) ) {
					self::recursiveRemoval( $arrayElement, $val );
				}
			}
		}
	}

	public static function check_new_ion_skin( $skin ) {
		$skins = array(
			'round'  => 'Round',
			'flat'   => 'skinFlat',
			'big'    => 'skinHTML5',
			'modern' => 'skinModern',
			// 'skinSimple' => 'skinSimple',
			'sharp'  => 'Sharp',
			'square' => 'Square',
		);

		// comp  with old  ion slider
		if ( ! isset( $skins[ $skin ] ) ) {

			if ( array_search( $skin, $skins ) !== false ) {
				$skin = array_search( $skin, $skins );
			} else {
				$skin = 'round';
			}
		}

		return $skin;
	}

	public static function generate_html_item( $type, $data, $content = '' ) {
		$item = '<' . $type;
		foreach ( $data as $key => $value ) {
			$item .= " {$key}='{$value}'";
		}

		if ( ! empty( $content ) or in_array( $type, array( 'textarea' ) ) ) {
			$item .= '>' . $content . "</{$type}>";
		} else {
			$item .= ' />';
		}

		return $item;
	}

	public static function generate_container_css_classes( $section_key ) {
		return apply_filters( 'woof_generate_container_css_classes', $section_key );
	}

	// Secret key of an external cron link: woof_settings[ $section ][ $field ] (Products Messenger: use_external_cron,
	// Turbo mode / Quick search / Statistics: cron_secret_key). A stored key is returned exactly as it is stored.
	// Without a stored key a random one is generated; it is stored at once when the settings block exists, otherwise
	// the settings page that shows it stores it with the next save.
	// Statistics accepted the fixed default 'woof_stat_updating' while no key was stored and the external cron was
	// selected. The first call on such a site stores that value as its key (its existing cron link keeps working); no
	// other site gets the fixed default.
	public static function get_cron_key( $section, $field = 'cron_secret_key' ) {
		$settings = get_option( 'woof_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( ! get_option( 'woof_cron_keys_checked', 0 ) ) {
			update_option( 'woof_cron_keys_checked', 1, false );
			if ( isset( $settings['woof_stat'] ) && is_array( $settings['woof_stat'] ) && empty( $settings['woof_stat']['cron_secret_key'] ) && isset( $settings['woof_stat']['cron_system'] ) && 1 === intval( $settings['woof_stat']['cron_system'] ) ) {
				$settings['woof_stat']['cron_secret_key'] = 'woof_stat_updating';
				self::store_cron_key( $settings, 'woof_stat', 'cron_secret_key' );
			}
		}

		if ( isset( $settings[ $section ][ $field ] ) && is_scalar( $settings[ $section ][ $field ] ) && ! empty( $settings[ $section ][ $field ] ) ) {
			return (string) $settings[ $section ][ $field ];
		}

		try {
			$key = bin2hex( random_bytes( 16 ) );
		} catch ( Exception $e ) {
			$key = wp_generate_password( 32, false );
		}

		if ( isset( $settings[ $section ] ) && is_array( $settings[ $section ] ) ) {
			$settings[ $section ][ $field ] = $key;
			self::store_cron_key( $settings, $section, $field );
		}

		return $key;
	}

	// Saves woof_settings with a new cron key and puts the key into the loaded settings too
	private static function store_cron_key( $settings, $section, $field ) {
		update_option( 'woof_settings', $settings );
		if ( function_exists( 'woof' ) && woof() && is_array( woof()->settings ) && isset( woof()->settings[ $section ] ) && is_array( woof()->settings[ $section ] ) ) {
			woof()->settings[ $section ][ $field ] = $settings[ $section ][ $field ];
		}
	}

	// Compares a cron key from a request with the expected key: byte for byte (hash_equals), without any sanitizing
	// of the given value that could make two different keys equal; empty and too short values never match
	public static function cron_key_matches( $expected, $given, $min_length = 1 ) {
		if ( ! is_scalar( $expected ) || ! is_string( $given ) ) {
			return false;
		}
		$expected = (string) $expected;
		if ( '' === $expected || '' === $given || strlen( $given ) < max( 1, (int) $min_length ) || strlen( $given ) > 256 ) {
			return false;
		}
		return hash_equals( $expected, $given );
	}

	// Minimum time between two runs of an external cron job with the given period (seconds): 90% of the period, so a
	// scheduler that calls a little early is never skipped, at most 90% of one hour (the shortest period the settings
	// offer), so an owner's schedule is never blocked
	public static function cron_min_interval( $period ) {
		$period = (int) $period;
		if ( $period <= 0 || $period > HOUR_IN_SECONDS ) {
			$period = HOUR_IN_SECONDS;
		}
		return max( 30, (int) floor( $period * 0.9 ) );
	}

	// true: the external cron job $name may run now (the run time is taken); false: it ran less than $interval seconds
	// ago, the call must do nothing. Check and update are one UPDATE query, so parallel calls cannot run together.
	public static function cron_run_allowed( $name, $interval ) {
		global $wpdb;
		$interval = (int) apply_filters( 'woof_external_cron_interval', (int) $interval, $name );
		if ( $interval <= 0 ) {
			return true;
		}
		$option = 'woof_cron_last_' . $name;
		$now    = time();
		if ( false === get_option( $option, false ) ) {
			add_option( $option, '0', '', 'no' );
		}
		// a stored time in the future (clock change) does not block either
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND ( CAST( option_value AS UNSIGNED ) <= %d OR CAST( option_value AS UNSIGNED ) > %d )", (string) $now, $option, $now - $interval, $now + $interval ) );
		wp_cache_delete( $option, 'options' );
		return 1 === (int) $taken;
	}
}
