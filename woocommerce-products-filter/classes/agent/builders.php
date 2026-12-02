<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Page builders as the administrator agent connection knows them.
 *
 * This file only recognises builders and the pages built with them, and
 * knows how each builder calls the element a shortcode goes into. Changing a
 * builder page is the job of an adapter (builders/<key>.php); a builder
 * without an adapter gets a shortcode and an explanation instead.
 */
final class HUSKY_AGENT_BUILDERS {

	// adapter classes by builder key, filled by the adapter files
	private static $adapters = array();

	public static function register_adapter( $key, $class ) {
		self::$adapters[ $key ] = $class;
	}

	/**
	 * @return object|null the adapter of a builder
	 */
	public static function adapter( $key ) {
		if ( isset( self::$adapters[ $key ] ) && class_exists( self::$adapters[ $key ] ) ) {
			$class = self::$adapters[ $key ];
			return new $class();
		}
		return null;
	}

	/**
	 * Known builders: how to see that one is installed, how a page built
	 * with it is marked, and the name of its element for a shortcode as the
	 * owner sees it in that builder.
	 */
	public static function catalog() {
		return array(
			'elementor'  => array(
				'name'      => 'Elementor',
				'version'   => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
				'element'   => 'Shortcode widget',
				'how'       => 'In the Elementor editor drag the "Shortcode" widget into the column or container and paste the shortcode into its field.',
				'meta'      => array( '_elementor_edit_mode' => 'builder' ),
			),
			'divi'       => array(
				'name'    => 'Divi',
				'version' => defined( 'ET_BUILDER_VERSION' ) ? ET_BUILDER_VERSION : '',
				'element' => 'Code module',
				'how'     => 'In the Divi Builder add a "Code" module to the row and paste the shortcode into its content field (a "Text" module works as well).',
				'meta'    => array( '_et_pb_use_builder' => 'on' ),
			),
			'wpbakery'   => array(
				'name'    => 'WPBakery Page Builder',
				'version' => defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : '',
				'element' => 'Text Block element',
				'how'     => 'In WPBakery add a "Text Block" element to the column and paste the shortcode into it (the "Raw HTML" element works as well).',
				'meta'    => array( '_wpb_vc_js_status' => 'true' ),
				'content' => '[vc_row',
			),
			'bricks'     => array(
				'name'    => 'Bricks',
				'version' => defined( 'BRICKS_VERSION' ) ? BRICKS_VERSION : '',
				'element' => 'Shortcode element',
				'how'     => 'In Bricks add the "Shortcode" element to the container and paste the shortcode into its field.',
				'meta'    => array( '_bricks_editor_mode' => 'bricks' ),
			),
			'beaver'     => array(
				'name'    => 'Beaver Builder',
				'version' => defined( 'FL_BUILDER_VERSION' ) ? FL_BUILDER_VERSION : '',
				'element' => 'HTML module',
				'how'     => 'In Beaver Builder drag the "HTML" module into the column and paste the shortcode into it (the "Text Editor" module works as well).',
				'meta'    => array( '_fl_builder_enabled' => '1' ),
			),
			'avada'      => array(
				'name'    => 'Avada Builder',
				'version' => defined( 'FUSION_BUILDER_VERSION' ) ? FUSION_BUILDER_VERSION : '',
				'element' => 'Text Block element',
				'how'     => 'In the Avada Builder add a "Text Block" element (or "Code Block") to the column and paste the shortcode into it.',
				'meta'    => array( 'fusion_builder_status' => 'active' ),
				'content' => '[fusion_builder_container',
			),
			'breakdance' => array(
				'name'    => 'Breakdance',
				'version' => defined( '__BREAKDANCE_VERSION' ) ? __BREAKDANCE_VERSION : '',
				'element' => 'Shortcode element',
				'how'     => 'In Breakdance add the "Shortcode" element to the section and paste the shortcode into its field.',
				'meta'    => array( '_breakdance_data' => '*' ),
			),
			'siteorigin' => array(
				'name'    => 'Page Builder by SiteOrigin',
				'version' => defined( 'SITEORIGIN_PANELS_VERSION' ) ? SITEORIGIN_PANELS_VERSION : '',
				'element' => 'SiteOrigin Editor widget',
				'how'     => 'In the SiteOrigin builder add a "SiteOrigin Editor" (or "Text") widget to the cell and paste the shortcode into it.',
				'meta'    => array( 'panels_data' => '*' ),
			),
			'oxygen'     => array(
				'name'    => 'Oxygen',
				'version' => defined( 'CT_VERSION' ) ? CT_VERSION : '',
				'element' => 'Shortcode element',
				'how'     => 'In Oxygen add the "Shortcode" element (Add > WordPress > Shortcode) and paste the shortcode into it.',
				'meta'    => array( 'ct_builder_shortcodes' => '*' ),
			),
		);
	}

	/**
	 * Builders installed on this site.
	 *
	 * @return array[] key, name, version, shortcode_element, automatic (bool)
	 */
	public static function installed() {

		$out = array();

		foreach ( self::catalog() as $key => $b ) {
			if ( '' === $b['version'] ) {
				continue;
			}
			$adapter = self::adapter( $key );
			$auto    = self::automatic( $key );
			$out[]   = array(
				'key'               => $key,
				'name'              => $b['name'],
				'version'           => $b['version'],
				'shortcode_element' => $b['element'],
				'automatic'         => true === $auto,
				'note'              => true === $auto ? 'The filter can be placed on pages of this builder automatically.' : $auto,
			);
		}

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$out[] = array(
				'key'               => 'elementor-pro',
				'name'              => 'Elementor Pro',
				'version'           => ELEMENTOR_PRO_VERSION,
				'shortcode_element' => 'Shortcode widget',
				'automatic'         => false,
				'note'              => 'Theme Builder templates of Elementor Pro are listed by the placements tool; the Pro parts were not verified by the plugin authors on a licensed copy.',
			);
		}

		return $out;
	}

	/**
	 * Whether the filter can be placed on pages of this builder automatically.
	 *
	 * @return true|string true, or the reason the owner gets a shortcode instead
	 */
	public static function automatic( $key ) {

		$adapter = self::adapter( $key );
		$ok      = $adapter ? $adapter->supported() : 'This connection has no automatic placement for this page builder: the owner gets a shortcode and where to paste it.';

		// A site owner can switch the automatic placement off for a builder: return the reason as a string
		$ok = apply_filters( 'woof_agent_builder_automatic', $ok, $key );

		return true === $ok ? true : (string) $ok;
	}

	/**
	 * Which builder built this post.
	 *
	 * @return string builder key, '' for none
	 */
	public static function detect_key( $post_id ) {

		$post_id = intval( $post_id );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return '';
		}

		foreach ( self::catalog() as $key => $b ) {
			foreach ( $b['meta'] as $meta_key => $expect ) {
				$value = get_post_meta( $post_id, $meta_key, true );
				if ( '*' === $expect ? ! empty( $value ) : ( (string) $value === (string) $expect ) ) {
					return $key;
				}
			}
			if ( ! empty( $b['content'] ) && false !== strpos( (string) $post->post_content, $b['content'] ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * @return string builder name, '' for none
	 */
	public static function detect_post( $post_id ) {
		$key = self::detect_key( $post_id );
		return '' === $key ? '' : self::catalog()[ $key ]['name'];
	}

	/**
	 * What to tell the owner when the filter cannot be placed automatically.
	 */
	public static function manual_hint( $key ) {
		$catalog = self::catalog();
		return isset( $catalog[ $key ] ) ? $catalog[ $key ]['how'] : 'Paste the shortcode into the element of your page builder that accepts shortcodes or text.';
	}
}
