<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Code tools of the administrator agent connection: when the result needs
 * code (print the filter through a hook, change a label, adjust a style),
 * the agent adds it as a snippet instead of sending the owner to functions.php.
 *
 * The channel keeps no code of its own and writes no file. A snippet lives
 * in the code snippets plugin the owner installed (Code Snippets, WPCode or
 * Woody Code Snippets), which stores it in the database, can switch it off
 * and has a safe mode. The channel installs and activates no plugin.
 *
 * Writing code is running code on the site, so it is locked three times:
 * the owner presses "Allow code snippets for this connection" in the HUSKY
 * settings (the permission lives inside the connection and dies with it);
 * the site must not forbid code editing; the user of the connection must be
 * allowed to add code himself. The whole code goes to the activity log.
 *
 * Only snippets created here are visible to the channel: a snippet the owner
 * made by hand is never listed, read, switched or deleted.
 */
final class HUSKY_AGENT_TOOLS_SNIPPETS {

	const PREVIEW_TTL    = 900;
	const PREVIEW_PREFIX = 'husky_agent_psnip_';
	const MAX_CODE       = 20000;
	const MAX_TITLE      = 60;

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		return array(
			$p . 'list_hooks'        => array(
				'title'       => 'HUSKY hooks and functions for code',
				'description' => 'The reference of the filters, actions and public functions that really exist in HUSKY, with their arguments and what they do. Search it before writing code: use only hooks and functions from this list, from WooCommerce and from WordPress. Never invent a hook name.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'search' => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
						'kind'   => array(
							'type' => 'string',
							'enum' => array( 'all', 'filter', 'action', 'function' ),
						),
						'limit'  => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
						),
						'offset' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'list_hooks' ),
			),
			$p . 'snippet_templates' => array(
				'title'       => 'Ready code snippets',
				'description' => 'Ready, tested snippets for common wishes (the filter above the product list, the filter in a slide-out panel, a sticky filter and others). Look here first: take a template when one fits, and write code of your own only when none does. Without "template" the list comes back, with it the code of one template.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'template' => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'snippet_templates' ),
			),
			$p . 'preview_snippet'   => array(
				'title'       => 'Preview a code snippet',
				'description' => 'Checks a future snippet and shows it, writing nothing: the title, the type, where it runs, the whole code and the syntax check. Give either "template" (a key from ' . $p . 'snippet_templates) or your own "code" with "type", "where", "title" (English, up to 60 characters) and "explain" (what the code does, in plain words). One snippet does one thing. The code must relate to the filter and how it is shown, must use only real hooks, and must do nothing when HUSKY is switched off (check function_exists or shortcode_exists). Show the owner the whole code and the explanation and wait for his consent before ' . $p . 'apply_snippet. The answer also says what is missing when a snippet cannot be added on this site (no snippets plugin, no permission for code).',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'template' => array(
							'type'      => 'string',
							'maxLength' => 60,
						),
						'code'     => array(
							'type'      => 'string',
							'maxLength' => self::MAX_CODE,
						),
						'type'     => array(
							'type' => 'string',
							'enum' => array( 'php', 'css', 'js' ),
						),
						'where'    => array(
							'type'        => 'string',
							'enum'        => array( 'front', 'admin', 'everywhere' ),
							'description' => 'The narrowest that fits: front (the storefront only) for almost everything about the filter.',
						),
						'title'    => array(
							'type'      => 'string',
							'maxLength' => self::MAX_TITLE,
						),
						'explain'  => array(
							'type'      => 'string',
							'maxLength' => 500,
						),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'preview_snippet' ),
			),
			$p . 'apply_snippet'     => array(
				'title'       => 'Add a code snippet',
				'description' => 'Creates the previewed snippet in the code snippets plugin of the site with the title "Claude: ...", switches it on and then opens the home page, the shop page and an admin address. When one of them answers with a server error the snippet is switched off again at once and the error comes back. Needs the permission "Allow code snippets for this connection" given by the owner in the HUSKY settings. Call it only after the owner saw the whole code and agreed.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'preview_id' => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
					),
					'required'             => array( 'preview_id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'apply_snippet' ),
			),
			$p . 'list_snippets'     => array(
				'title'       => 'Snippets added by the agent',
				'description' => 'The snippets created through the agent connection: title, type, on or off, when changed. Snippets the owner made himself are not listed and cannot be touched.',
				'readonly'    => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'with_code' => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'list_snippets' ),
			),
			$p . 'toggle_snippet'    => array(
				'title'       => 'Switch a snippet on or off',
				'description' => 'Switches one of the snippets added by the agent on or off. Switching on needs the permission for code and is followed by the same check of the site as a new snippet.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'     => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'active' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'id', 'active' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'toggle_snippet' ),
			),
			$p . 'delete_snippet'    => array(
				'title'       => 'Delete a snippet',
				'description' => 'Deletes one of the snippets added by the agent for good. Call it first without "confirm" to get its title and code back, and after the owner agreed again with confirm: true.',
				'readonly'    => false,
				'destructive' => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'      => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'confirm' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'delete_snippet' ),
			),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// reference

	public static function list_hooks( $args ) {

		$file   = __DIR__ . '/data/hooks.php';
		$data   = is_file( $file ) ? (array) include $file : array();
		$search = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';
		$kind   = isset( $args['kind'] ) ? (string) $args['kind'] : 'all';
		$limit  = isset( $args['limit'] ) ? intval( $args['limit'] ) : 30;
		$offset = isset( $args['offset'] ) ? intval( $args['offset'] ) : 0;
		$rows   = array();

		if ( 'function' !== $kind ) {
			foreach ( isset( $data['hooks'] ) ? (array) $data['hooks'] : array() as $name => $h ) {
				if ( 'all' !== $kind && $h['type'] !== $kind ) {
					continue;
				}
				if ( '' !== $search && false === strpos( strtolower( $name . ' ' . $h['description'] ), $search ) ) {
					continue;
				}
				$rows[] = array(
					'name'        => $name,
					'kind'        => $h['type'],
					'args'        => $h['args'],
					'description' => $h['description'],
					'where'       => $h['where'],
				);
			}
		}

		if ( 'all' === $kind || 'function' === $kind ) {
			foreach ( isset( $data['functions'] ) ? (array) $data['functions'] : array() as $name => $text ) {
				if ( '' !== $search && false === strpos( strtolower( $name . ' ' . $text ), $search ) ) {
					continue;
				}
				$rows[] = array(
					'name'        => $name,
					'kind'        => 'function',
					'description' => $text,
				);
			}
		}

		$total = count( $rows );

		return array(
			'total'  => $total,
			'offset' => $offset,
			'items'  => array_slice( $rows, $offset, $limit ),
			'more'   => $offset + $limit < $total,
			'note'   => 'A name with {suffix} is built at run time. Hooks of WooCommerce and WordPress are not listed here. In a snippet check that HUSKY is there (function_exists( \'woof\' ) or shortcode_exists( \'woof\' )) so the code does nothing when the plugin is off.',
		);
	}

	public static function templates_data() {
		static $data = null;
		if ( null === $data ) {
			$file = __DIR__ . '/data/snippet_templates.php';
			$data = is_file( $file ) ? (array) include $file : array();
		}
		return $data;
	}

	public static function snippet_templates( $args ) {

		$data = self::templates_data();
		$key  = isset( $args['template'] ) ? (string) $args['template'] : '';

		if ( '' !== $key ) {
			if ( ! isset( $data[ $key ] ) ) {
				return new WP_Error( 'bad_argument', 'There is no template "' . HUSKY_AGENT_TOOLS::data_text( $key ) . '". Templates: ' . implode( ', ', array_keys( $data ) ) . '.' );
			}
			$t = $data[ $key ];
			return array(
				'template' => $key,
				'title'    => HUSKY_AGENT_SNIPPETS::TITLE_PREFIX . $t['title'],
				'type'     => $t['type'],
				'where'    => $t['where'],
				'what'     => $t['what'],
				'needs'    => $t['needs'],
				'code'     => $t['code'],
				'remove'   => $t['remove'],
				'next'     => HUSKY_AGENT_TOOLS::PREFIX . 'preview_snippet {"template":"' . $key . '"}',
			);
		}

		$list = array();
		foreach ( $data as $k => $t ) {
			$list[] = array(
				'template' => $k,
				'title'    => $t['title'],
				'type'     => $t['type'],
				'what'     => $t['what'],
				'needs'    => $t['needs'],
			);
		}

		return array(
			'templates' => $list,
			'note'      => 'Take a template when one fits the wish of the owner. Write code of your own only when none does.',
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// the locks

	/**
	 * Everything that must hold before code is written, in the order the
	 * owner can act on it.
	 *
	 * @return array list of array( 'code' => ..., 'message' => ... ), empty when a snippet can be added
	 */
	public static function blockers() {

		$p   = HUSKY_AGENT_TOOLS::PREFIX;
		$out = array();

		$edit = HUSKY_AGENT_TOOLS_READ::code_editing();
		if ( $edit['forbidden'] ) {
			$out[] = array(
				'code'    => 'code_editing_forbidden',
				'message' => 'Editing code is forbidden on this site (' . implode( ', ', $edit['by'] ) . ' in wp-config.php). This connection adds no code here. Give the owner the code as a manual step: ' . $p . 'manual_step.',
			);
			return $out;
		}

		// the right an administrator needs to put code on the site himself
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			$out[] = array(
				'code'    => 'forbidden',
				'message' => 'The user of this connection may not add code to the site (it needs an administrator who may post unfiltered HTML). Give the owner the code as a manual step: ' . $p . 'manual_step.',
			);
			return $out;
		}

		$adapter = HUSKY_AGENT_SNIPPETS::active();

		if ( null === $adapter ) {
			$d    = HUSKY_AGENT_SNIPPETS::describe();
			$list = array();
			foreach ( isset( $d['recommended'] ) ? (array) $d['recommended'] : array() as $r ) {
				$list[] = $r['name'] . ' (' . $r['slug'] . ')';
			}
			$out[] = array(
				'code'    => 'no_snippets_plugin',
				'message' => 'This site has no supported code snippets plugin. Ask the owner to install and activate one of: ' . implode( ', ', $list ) . ' (Plugins > Add New), and call this again after he did: then you add the code yourself. If he does not want a plugin, give him the code as a manual step: ' . $p . 'manual_step. This connection installs no plugins.',
			);
			return $out;
		}

		$detect = $adapter->detect();
		if ( empty( $detect['usable'] ) ) {
			$out[] = array(
				'code'    => 'snippets_plugin_unusable',
				'message' => $adapter->name() . ' is active but cannot be used by this connection: ' . implode( ' ', (array) $detect['blockers'] ) . ' Otherwise give the owner the code as a manual step: ' . $p . 'manual_step.',
			);
			return $out;
		}

		if ( ! $adapter->can_manage() ) {
			$out[] = array(
				'code'    => 'forbidden',
				'message' => 'The user of this connection may not manage snippets in ' . $adapter->name() . '. Give the owner the code as a manual step: ' . $p . 'manual_step.',
			);
			return $out;
		}

		if ( ! HUSKY_AGENT_CONNECTION::get_flag( 'snippets' ) ) {
			$out[] = array(
				'code'    => 'snippets_not_allowed',
				'message' => 'Code snippets are not allowed for this connection yet. Ask the owner to open the HUSKY settings (WooCommerce > Settings > Products Filter), the tab "MCP Server", the sub-tab "Administrator agent", and press the button "Allow code snippets for this connection". The permission holds until the connection is closed. Then call this again.',
			);
		}

		return $out;
	}

	/**
	 * @return HUSKY_AGENT_SNIPPET_ADAPTER|WP_Error the adapter when code may be written now
	 */
	private static function gate() {

		$blockers = self::blockers();

		if ( $blockers ) {
			return new WP_Error( $blockers[0]['code'], $blockers[0]['message'] );
		}

		return HUSKY_AGENT_SNIPPETS::active();
	}

	/**
	 * The adapter for work with snippets that exist already (list, switch
	 * off, delete): no permission for new code is needed to take code away.
	 *
	 * @return HUSKY_AGENT_SNIPPET_ADAPTER|WP_Error
	 */
	private static function adapter_for_own() {

		$adapter = HUSKY_AGENT_SNIPPETS::active();

		if ( null === $adapter ) {
			return new WP_Error( 'no_snippets_plugin', 'This site has no active supported code snippets plugin, so there are no snippets of this connection to work with.' );
		}

		$detect = $adapter->detect();
		if ( empty( $detect['usable'] ) ) {
			return new WP_Error( 'snippets_plugin_unusable', $adapter->name() . ' cannot be used by this connection: ' . implode( ' ', (array) $detect['blockers'] ) );
		}

		if ( ! current_user_can( 'manage_options' ) || ! $adapter->can_manage() ) {
			return new WP_Error( 'forbidden', 'The user of this connection may not manage snippets in ' . $adapter->name() . '.' );
		}

		return $adapter;
	}

	private static function public_row( $s, $with_code = false ) {

		$row = array(
			'id'           => (string) $s['id'],
			'title'        => HUSKY_AGENT_TOOLS::data_text( $s['title'] ),
			'type'         => $s['type'],
			'where'        => $s['where'],
			'active'       => ! empty( $s['active'] ),
			'modified_gmt' => isset( $s['modified_gmt'] ) ? $s['modified_gmt'] : '',
		);

		if ( ! empty( $s['last_error'] ) ) {
			$row['last_error'] = HUSKY_AGENT_TOOLS::data_text( $s['last_error'] );
		}
		if ( ! empty( $s['edit_url'] ) ) {
			$row['edit_url'] = $s['edit_url'];
		}
		if ( $with_code ) {
			$row['code'] = (string) $s['code'];
		}

		return $row;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// preview and apply

	/**
	 * The snippet a call describes, checked.
	 *
	 * @return array|WP_Error title, type, where, code, explain, template
	 */
	private static function normalize( $args ) {

		$template = isset( $args['template'] ) ? (string) $args['template'] : '';

		if ( '' !== $template ) {
			$data = self::templates_data();
			if ( ! isset( $data[ $template ] ) ) {
				return new WP_Error( 'bad_argument', 'There is no template "' . HUSKY_AGENT_TOOLS::data_text( $template ) . '". Templates: ' . implode( ', ', array_keys( $data ) ) . '.' );
			}
			if ( isset( $args['code'] ) && '' !== trim( (string) $args['code'] ) ) {
				return new WP_Error( 'bad_argument', 'Give either "template" or "code", not both. To change a template, send its changed code as "code" with a title of your own.' );
			}
			$t = $data[ $template ];
			return array(
				'template' => $template,
				'title'    => $t['title'],
				'type'     => $t['type'],
				'where'    => $t['where'],
				'code'     => $t['code'],
				'explain'  => $t['what'],
				'needs'    => $t['needs'],
				'remove'   => $t['remove'],
			);
		}

		$code = isset( $args['code'] ) ? (string) $args['code'] : '';
		$type = isset( $args['type'] ) ? (string) $args['type'] : '';

		if ( '' === trim( $code ) || '' === $type ) {
			return new WP_Error( 'bad_argument', 'Give "template", or "code" together with "type", "title" and "explain".' );
		}

		$title = isset( $args['title'] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $args['title'] ) ) ) : '';
		// the prefix is added by the channel: the agent sends the description only
		if ( 0 === stripos( $title, trim( HUSKY_AGENT_SNIPPETS::TITLE_PREFIX ) ) ) {
			$title = trim( substr( $title, strlen( trim( HUSKY_AGENT_SNIPPETS::TITLE_PREFIX ) ) ) );
		}
		if ( '' === $title || strlen( $title ) > self::MAX_TITLE ) {
			return new WP_Error( 'bad_argument', '"title" is a short English description of what the snippet does, 1 to ' . self::MAX_TITLE . ' characters, for example "HUSKY filter above the product list".' );
		}

		$explain = isset( $args['explain'] ) ? trim( wp_strip_all_tags( (string) $args['explain'] ) ) : '';
		if ( '' === $explain ) {
			return new WP_Error( 'bad_argument', '"explain" is needed: one or two plain sentences about what the code does. It is shown to the owner and stored with the snippet.' );
		}

		// one opening tag in front is a habit, not an error: the snippet plugins store the body only
		if ( 'php' === $type ) {
			$code = preg_replace( '/^\s*<\?php\s+/', '', $code, 1 );
		}

		return array(
			'template' => '',
			'title'    => $title,
			'type'     => $type,
			'where'    => isset( $args['where'] ) ? (string) $args['where'] : 'front',
			'code'     => $code,
			'explain'  => $explain,
			'needs'    => '',
			'remove'   => '',
		);
	}

	public static function preview_snippet( $args ) {

		$p = HUSKY_AGENT_TOOLS::PREFIX;
		$s = self::normalize( $args );

		if ( is_wp_error( $s ) ) {
			return $s;
		}

		$lint = HUSKY_AGENT_SNIPPETS::lint( $s['code'], $s['type'] );

		if ( empty( $lint['ok'] ) ) {
			return new WP_Error( 'syntax_error', 'The code has a syntax problem' . ( ! empty( $lint['line'] ) ? ' on line ' . intval( $lint['line'] ) : '' ) . ': ' . $lint['message'] . ' Nothing was stored. Correct the code and make a new preview.' );
		}

		// a function or class that exists already is a fatal error at activation that nothing can catch
		if ( 'php' === $s['type'] ) {
			$names = HUSKY_AGENT_SNIPPETS::name_conflicts( $s['code'] );
			if ( empty( $names['ok'] ) ) {
				return new WP_Error( 'name_conflict', $names['message'] . ' Nothing was stored.' );
			}
		}

		$blockers = self::blockers();
		$adapter  = HUSKY_AGENT_SNIPPETS::active();
		$title    = HUSKY_AGENT_SNIPPETS::TITLE_PREFIX . $s['title'];

		$out = array(
			'title'      => $title,
			'type'       => $s['type'],
			'where'      => $s['where'],
			'what'       => $s['explain'],
			'code'       => $s['code'],
			'code_check' => 'No syntax errors.',
		);

		if ( '' !== $s['needs'] ) {
			$out['needs'] = $s['needs'];
		}

		// the plugin may not have this type or scope without writing a file
		if ( null !== $adapter && ( ! $blockers || 'snippets_not_allowed' === $blockers[0]['code'] ) ) {
			$supports = $adapter->supports();
			$scopes   = isset( $supports[ $s['type'] ] ) ? (array) $supports[ $s['type'] ] : array();
			if ( ! in_array( $s['where'], $scopes, true ) ) {
				return new WP_Error( 'bad_argument', $adapter->name() . ' cannot run a ' . strtoupper( $s['type'] ) . ' snippet with where="' . $s['where'] . '" without writing a file. Possible for ' . strtoupper( $s['type'] ) . ': ' . ( $scopes ? implode( ', ', $scopes ) : 'nothing' ) . '.' );
			}
			$out['plugin'] = $adapter->name();
		}

		if ( $blockers ) {
			$out['can_be_added'] = false;
			$out['missing']      = $blockers[0]['message'];
			$out['next']         = 'Nothing is written. ' . ( 'snippets_not_allowed' === $blockers[0]['code'] || 'no_snippets_plugin' === $blockers[0]['code'] ? 'Tell the owner what is missing, and make the preview again after he did it.' : 'Use ' . $p . 'manual_step to hand the code to the owner.' );
			return $out;
		}

		$id         = bin2hex( random_bytes( 8 ) );
		$connection = HUSKY_AGENT_SERVER::connection();
		$safe       = $adapter->safe_mode();

		set_transient(
			self::PREVIEW_PREFIX . $id,
			array(
				'connection' => (string) $connection['id'],
				'snippet'    => $s,
				'plugin'     => $adapter->key(),
			),
			self::PREVIEW_TTL
		);

		$out['preview_id']    = $id;
		$out['can_be_added']  = true;
		$out['valid_minutes'] = intval( self::PREVIEW_TTL / 60 );
		$out['if_site_breaks'] = $safe['text'];
		$out['next']          = 'Nothing is written yet. Show the owner the title, the whole code and what it does. With the first snippet of this session also tell him how to switch all snippets off if the site stops opening (if_site_breaks). After his consent call ' . $p . 'apply_snippet with preview_id.';

		return $out;
	}

	public static function apply_snippet( $args ) {

		$p  = HUSKY_AGENT_TOOLS::PREFIX;
		$id = (string) $args['preview_id'];

		if ( ! preg_match( '/^[a-f0-9]{16}$/', $id ) ) {
			return new WP_Error( 'unknown_preview', 'Unknown preview. Make one with ' . $p . 'preview_snippet.' );
		}

		$adapter = self::gate();
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}

		$preview    = get_transient( self::PREVIEW_PREFIX . $id );
		$connection = HUSKY_AGENT_SERVER::connection();

		if ( ! is_array( $preview ) || (string) $preview['connection'] !== (string) $connection['id'] ) {
			return new WP_Error( 'unknown_preview', 'This preview does not exist or has expired (a preview lives 15 minutes). Make a new one.' );
		}

		if ( $preview['plugin'] !== $adapter->key() ) {
			return new WP_Error( 'changed_since_preview', 'The code snippets plugin of the site changed after the preview. Make a new preview.' );
		}

		$s = $preview['snippet'];

		// checked again right before it is stored: nothing with a syntax error reaches the site
		$lint = HUSKY_AGENT_SNIPPETS::lint( $s['code'], $s['type'] );
		if ( empty( $lint['ok'] ) ) {
			return new WP_Error( 'syntax_error', 'The code has a syntax problem: ' . $lint['message'] . ' Nothing was stored.' );
		}

		if ( 'php' === $s['type'] ) {
			$names = HUSKY_AGENT_SNIPPETS::name_conflicts( $s['code'] );
			if ( empty( $names['ok'] ) ) {
				return new WP_Error( 'name_conflict', $names['message'] . ' Nothing was stored.' );
			}
		}

		delete_transient( self::PREVIEW_PREFIX . $id );

		// what the site answers before the change: a problem that is there already is not blamed on the snippet
		$before = HUSKY_AGENT_SNIPPETS::site_check();

		$note    = gmdate( 'Y-m-d' ) . '. ' . $s['explain'] . ' Created through the HUSKY administrator agent connection.';
		$created = $adapter->create(
			array(
				'title' => $s['title'],
				'type'  => $s['type'],
				'where' => $s['where'],
				'code'  => $s['code'],
				'note'  => $note,
			)
		);

		if ( is_wp_error( $created ) ) {
			return new WP_Error( 'write_failed', $adapter->name() . ' did not store the snippet: ' . $created->get_error_message() );
		}

		$sid     = (string) $created['id'];
		$changes = array(
			'plugin' => $adapter->name(),
			'id'     => $sid,
			'title'  => $created['title'],
			'type'   => $s['type'],
			'where'  => $s['where'],
			// the whole code goes to the log: the owner can see what exactly was added
			'code'   => $s['code'],
		);

		$on = $adapter->activate( $sid );

		if ( is_wp_error( $on ) ) {
			// it never ran: nothing is left behind
			$adapter->delete( $sid );
			return array(
				'added'   => false,
				'active'  => false,
				'problem' => $adapter->name() . ' refused to switch the snippet on: ' . $on->get_error_message(),
				'note'    => 'The snippet was not left on the site. The site was not affected. Correct the code and make a new preview.',
				'_log'    => array(
					'summary' => 'Snippet "' . $created['title'] . '" was refused at activation and removed: ' . $on->get_error_message(),
					'changes' => $changes,
				),
			);
		}

		$check = HUSKY_AGENT_SNIPPETS::site_check( $before );

		if ( empty( $check['ok'] ) ) {
			$off      = $adapter->deactivate( $sid );
			$problems = array();
			foreach ( (array) $check['checked'] as $c ) {
				if ( ! empty( $c['problem'] ) && empty( $c['before'] ) ) {
					$problems[] = $c['url'] . ' - ' . $c['problem'];
				}
			}
			$again = HUSKY_AGENT_SNIPPETS::site_check();
			return array(
				'added'        => true,
				'active'       => false,
				'switched_off' => ! is_wp_error( $off ),
				'problem'      => 'Right after the snippet was switched on the site answered with an error: ' . implode( '; ', $problems ) . '. The snippet was switched off again automatically.',
				'site_now'     => ! empty( $again['ok'] ) ? 'The site answers normally again.' : 'The site still answers with an error. Tell the owner at once how to switch all snippets off: ' . $adapter->safe_mode()['text'],
				'snippet_id'   => $sid,
				'note'         => 'The snippet stays in ' . $adapter->name() . ' switched off, so the owner can look at it. Delete it with ' . $p . 'delete_snippet, correct the code and make a new preview.',
				'_log'         => array(
					'summary' => 'Snippet "' . $created['title'] . '" (' . $sid . ') broke the site check and was switched off automatically: ' . implode( '; ', $problems ),
					'changes' => $changes,
				),
			);
		}

		$safe = $adapter->safe_mode();

		$out = array(
			'added'          => true,
			'active'         => true,
			'snippet_id'     => $sid,
			'title'          => $created['title'],
			'plugin'         => $adapter->name(),
			'site_check'     => 'The home page, the shop page and an admin address answer without a server error.',
			'how_to_remove'  => 'Switch it off or delete it: ' . $p . 'toggle_snippet / ' . $p . 'delete_snippet with id ' . $sid . ', or by hand in ' . $adapter->name() . ' (the snippet is called "' . $created['title'] . '").' . ( '' !== $s['remove'] ? ' ' . $s['remove'] : '' ),
			'if_site_breaks' => $safe['text'],
			'next'           => 'Tell the owner what was added, where to see it and how to remove it. Ask him to look at the shop page.',
			'_log'           => array(
				'summary' => 'Snippet "' . $created['title'] . '" (' . $sid . ', ' . strtoupper( $s['type'] ) . ', ' . $s['where'] . ') added to ' . $adapter->name() . ' and switched on.',
				'changes' => $changes,
			),
		);

		if ( ! empty( $created['edit_url'] ) ) {
			$out['edit_url'] = $created['edit_url'];
		}

		return $out;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// own snippets

	public static function list_snippets( $args ) {

		$adapter = HUSKY_AGENT_SNIPPETS::active();

		if ( null === $adapter ) {
			return array(
				'plugin'   => '',
				'snippets' => array(),
				'note'     => 'This site has no active supported code snippets plugin.',
			);
		}

		$own = self::adapter_for_own();
		if ( is_wp_error( $own ) ) {
			return $own;
		}

		$rows = array();
		foreach ( (array) $adapter->list_ours() as $s ) {
			$rows[] = self::public_row( $s, ! empty( $args['with_code'] ) );
		}

		return array(
			'plugin'   => $adapter->name(),
			'snippets' => $rows,
			'count'    => count( $rows ),
			'note'     => 'Only snippets created through the agent connection. Snippets the owner made himself are not shown.',
		);
	}

	public static function toggle_snippet( $args ) {

		$on = ! empty( $args['active'] );

		// switching on runs code: the full lock. Switching off only takes code away.
		$adapter = $on ? self::gate() : self::adapter_for_own();
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}

		$sid = (string) $args['id'];
		$s   = $adapter->get( $sid );

		if ( is_wp_error( $s ) ) {
			return self::own_error( $s );
		}

		if ( ! $on ) {
			$r = $adapter->deactivate( $sid );
			if ( is_wp_error( $r ) ) {
				return self::own_error( $r );
			}
			return array(
				'id'     => $sid,
				'active' => false,
				'title'  => HUSKY_AGENT_TOOLS::data_text( $s['title'] ),
				'_log'   => array( 'summary' => 'Snippet "' . $s['title'] . '" (' . $sid . ') switched off.' ),
			);
		}

		$before = HUSKY_AGENT_SNIPPETS::site_check();
		$r      = $adapter->activate( $sid );
		if ( is_wp_error( $r ) ) {
			$e = self::own_error( $r );
			return 'not_ours' === $e->get_error_code() ? $e : new WP_Error( 'activation_refused', $adapter->name() . ' refused to switch the snippet on: ' . $r->get_error_message() );
		}

		$check = HUSKY_AGENT_SNIPPETS::site_check( $before );

		if ( empty( $check['ok'] ) ) {
			$adapter->deactivate( $sid );
			$problems = array();
			foreach ( (array) $check['checked'] as $c ) {
				if ( ! empty( $c['problem'] ) && empty( $c['before'] ) ) {
					$problems[] = $c['url'] . ' - ' . $c['problem'];
				}
			}
			return array(
				'id'      => $sid,
				'active'  => false,
				'problem' => 'Right after the snippet was switched on the site answered with an error: ' . implode( '; ', $problems ) . '. The snippet was switched off again automatically.',
				'_log'    => array(
					'summary' => 'Snippet "' . $s['title'] . '" (' . $sid . ') broke the site check when switched on and was switched off automatically.',
					'changes' => array( 'code' => (string) $s['code'] ),
				),
			);
		}

		return array(
			'id'     => $sid,
			'active' => true,
			'title'  => HUSKY_AGENT_TOOLS::data_text( $s['title'] ),
			'_log'   => array(
				'summary' => 'Snippet "' . $s['title'] . '" (' . $sid . ') switched on.',
				'changes' => array( 'code' => (string) $s['code'] ),
			),
		);
	}

	public static function delete_snippet( $args ) {

		$adapter = self::adapter_for_own();
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}

		$sid = (string) $args['id'];
		$s   = $adapter->get( $sid );

		if ( is_wp_error( $s ) ) {
			return self::own_error( $s );
		}

		if ( empty( $args['confirm'] ) ) {
			$row            = self::public_row( $s, true );
			$row['deleted'] = false;
			$row['next']    = 'Nothing was deleted yet. Tell the owner which snippet goes, and after his consent call again with confirm: true. The deletion cannot be undone.';
			return $row;
		}

		$r = $adapter->delete( $sid );
		if ( is_wp_error( $r ) ) {
			return self::own_error( $r );
		}

		return array(
			'deleted' => true,
			'id'      => $sid,
			'title'   => HUSKY_AGENT_TOOLS::data_text( $s['title'] ),
			'_log'    => array(
				'summary' => 'Snippet "' . $s['title'] . '" (' . $sid . ') deleted.',
				'changes' => array( 'code' => (string) $s['code'] ),
			),
		);
	}

	/**
	 * A snippet of somebody else and a snippet that does not exist look the
	 * same from here: the channel does not tell which ids exist.
	 */
	private static function own_error( $e ) {

		if ( in_array( $e->get_error_code(), array( 'not_ours', 'not_found', 'snippet_not_found' ), true ) ) {
			return new WP_Error( 'not_ours', 'There is no snippet of this connection with that id. Call ' . HUSKY_AGENT_TOOLS::PREFIX . 'list_snippets. Snippets the owner made himself cannot be read or changed here.' );
		}

		return $e;
	}
}

HUSKY_AGENT_TOOLS::add_provider( 'HUSKY_AGENT_TOOLS_SNIPPETS' );
