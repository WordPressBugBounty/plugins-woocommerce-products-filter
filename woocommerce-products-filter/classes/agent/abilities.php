<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * The tools of the administrator agent connection in the WordPress
 * Abilities API (core since 6.9).
 *
 * One ability per tool with the same input schema; the execute callback is
 * HUSKY_AGENT_TOOLS::run(), the handler the agent channel itself uses, and
 * the permission callback asks for the right that saves the plugin settings.
 *
 * These abilities are private. They are not marked public for MCP and are
 * not shown in REST, so they do not appear on the default server of the MCP
 * Adapter or in the WooCommerce MCP: only HUSKY's own administrator channel
 * runs them, and outside of an authorised agent request they refuse to run.
 * They exist only while the owner keeps the channel switched on.
 */
final class HUSKY_AGENT_ABILITIES {

	const CATEGORY = 'husky-admin-agent';

	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return; // WordPress older than 6.9: the channel works without abilities
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * husky_admin_get_settings => husky/admin-get-settings
	 */
	public static function ability_name( $tool ) {
		return 'husky/' . str_replace( '_', '-', substr( $tool, strlen( 'husky_' ) ) );
	}

	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'HUSKY administrator agent', 'woocommerce-products-filter' ),
				'description' => __( 'Set up the HUSKY products filter of this shop. Private: works only through the administrator agent connection of HUSKY.', 'woocommerce-products-filter' ),
			)
		);
	}

	public static function register_abilities() {

		foreach ( HUSKY_AGENT_TOOLS::registry() as $tool => $def ) {

			$readonly = ! empty( $def['readonly'] );

			wp_register_ability(
				self::ability_name( $tool ),
				array(
					'label'               => $def['title'],
					'description'         => $def['description'],
					'category'            => self::CATEGORY,
					'input_schema'        => HUSKY_AGENT_TOOLS::input_schema( $tool ),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => function ( $input = null ) use ( $tool ) {
						return HUSKY_AGENT_TOOLS::run( $tool, is_array( $input ) ? $input : array() );
					},
					'permission_callback' => array( __CLASS__, 'permission' ),
					'meta'                => array(
						'public'       => false,
						'show_in_rest' => false,
						'annotations'  => array(
							'readonly'    => $readonly,
							'destructive' => ! $readonly && ! empty( $def['destructive'] ),
							'idempotent'  => $readonly,
						),
						'mcp'          => array(
							'public' => false,
							'type'   => 'tool',
						),
					),
				)
			);
		}
	}

	/**
	 * The right that saves the plugin settings, and only inside an authorised
	 * agent request.
	 */
	public static function permission() {
		return HUSKY_AGENT_TOOLS::user_can() && class_exists( 'HUSKY_AGENT_SERVER', false ) && HUSKY_AGENT_SERVER::in_channel();
	}
}
