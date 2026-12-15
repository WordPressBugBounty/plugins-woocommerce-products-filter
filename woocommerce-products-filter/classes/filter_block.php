<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * The "HUSKY Products Filter" block: the filter form for the block editor
 * and the site editor of block themes.
 *
 * The block has no settings of its own: it prints the usual [woof] shortcode
 * with the settings of the plugin, rendered on the server. Made the same way
 * as the husky/mcp-connect block (classes/mcp/widget.php): no build step, the
 * editor script is loaded only in the editor, nothing new reaches the
 * storefront of a shop that did not insert the block.
 */
final class HUSKY_FILTER_BLOCK {

	const BLOCK = 'husky/filter';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	public static function title() {
		return __( 'HUSKY Products Filter', 'woocommerce-products-filter' );
	}

	public static function register_block() {

		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'husky-filter-block',
			WOOF_LINK . 'js/filter_block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor' ),
			WOOF_VERSION,
			true
		);

		// the editor texts come from PHP, so they are translated with the plugin text domain
		wp_localize_script(
			'husky-filter-block',
			'husky_filter_block',
			array(
				'title'       => self::title(),
				'description' => __( 'The HUSKY products filter form with the settings of the plugin.', 'woocommerce-products-filter' ),
				'placeholder' => __( 'The products filter is shown here on the site. It uses the filter structure and the options from the HUSKY settings page.', 'woocommerce-products-filter' ),
			)
		);

		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => self::title(),
				'description'     => __( 'The HUSKY products filter form with the settings of the plugin.', 'woocommerce-products-filter' ),
				'category'        => 'widgets',
				'icon'            => 'filter',
				'keywords'        => array( 'filter', 'products', 'woocommerce', 'husky', 'woof' ),
				'editor_script'   => 'husky-filter-block',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'supports'        => array(
					'html'   => false,
					'anchor' => false,
				),
			)
		);
	}

	/**
	 * The same output as the [woof] shortcode inside the block wrapper.
	 * Empty where HUSKY itself is not started for the request (REST calls,
	 * pages excluded by "Init plugin on the next site pages only").
	 */
	public static function render_block( $attributes = array(), $content = '' ) {

		if ( ! shortcode_exists( 'woof' ) ) {
			return '';
		}

		$html = do_shortcode( '[woof]' );

		if ( '' === trim( (string) $html ) ) {
			return '';
		}

		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="wp-block-husky-filter"';

		// WordPress runs do_shortcode() over the block output once more: nothing a visitor
		// sent in the address may be read there as a shortcode
		return '<div ' . $wrapper . '>' . WOOF_HELPER::neutralize_shortcodes( $html ) . '</div>';
	}
}
