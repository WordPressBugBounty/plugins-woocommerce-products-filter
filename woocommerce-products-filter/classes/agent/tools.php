<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Tool catalogue and dispatcher of the administrator agent connection.
 *
 * Every tool is described once (name, title, description, input schema,
 * handler) by a provider class and is registered as an ability of the
 * WordPress Abilities API where the site has it (abilities.php). The
 * dispatcher is the only way a tool runs:
 *
 *  - it works only inside an authorised agent request (never for a visitor,
 *    never for another REST consumer that found the ability);
 *  - it checks the user's right itself, whatever the channel checked before;
 *  - it writes the call into the activity log.
 *
 * Texts returned to the agent are plain English and are not translated: they
 * are read by a program, not shown in the shop.
 */
final class HUSKY_AGENT_TOOLS {

	const PREFIX = 'husky_admin_';

	// provider classes, each with a static tools() returning name => definition
	private static $providers = array( 'HUSKY_AGENT_TOOLS_CORE' );

	private static $registry = null;

	/**
	 * Adds a provider class (stages 2-5 each bring one file).
	 */
	public static function add_provider( $class ) {
		if ( ! in_array( $class, self::$providers, true ) ) {
			self::$providers[] = $class;
			self::$registry    = null;
		}
	}

	/**
	 * @return array name => array( title, description, input, handler, readonly, destructive )
	 */
	public static function registry() {

		if ( null === self::$registry ) {
			self::$registry = array();
			foreach ( self::$providers as $class ) {
				if ( class_exists( $class ) ) {
					foreach ( call_user_func( array( $class, 'tools' ) ) as $name => $def ) {
						self::$registry[ $name ] = $def;
					}
				}
			}
		}

		return self::$registry;
	}

	public static function names() {
		return array_keys( self::registry() );
	}

	public static function exists( $name ) {
		return is_string( $name ) && isset( self::registry()[ $name ] );
	}

	public static function input_schema( $name ) {
		$def = self::registry()[ $name ];
		return isset( $def['input'] ) ? $def['input'] : self::no_input();
	}

	public static function no_input() {
		return array(
			'type'                 => 'object',
			'properties'           => new stdClass(),
			'additionalProperties' => false,
		);
	}

	/**
	 * Tool definitions for tools/list.
	 */
	public static function definitions() {

		$out = array();

		foreach ( self::registry() as $name => $def ) {
			$readonly = ! empty( $def['readonly'] );
			$out[]    = array(
				'name'        => $name,
				'title'       => $def['title'],
				'description' => $def['description'],
				'inputSchema' => self::input_schema( $name ),
				'annotations' => array(
					'title'           => $def['title'],
					'readOnlyHint'    => $readonly,
					'destructiveHint' => ! $readonly && ! empty( $def['destructive'] ),
					'idempotentHint'  => $readonly,
					'openWorldHint'   => false,
				),
			);
		}

		return $out;
	}

	/**
	 * Whether the current user may use the tools at all: the same right that
	 * saves the plugin settings.
	 */
	public static function user_can() {
		return current_user_can( HUSKY_AGENT::CAP_TOOLS );
	}

	/**
	 * Runs one tool for the MCP transport and returns an MCP tool result.
	 */
	public static function call( $name, $args ) {

		$result = self::run( $name, $args );

		if ( is_wp_error( $result ) ) {
			return self::error_result( $result->get_error_message(), $result->get_error_code(), $result->get_error_data() );
		}

		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				),
			),
			'structuredContent' => $result,
			'isError'           => false,
		);
	}

	public static function error_result( $message, $code = '', $data = null ) {

		$structured = array(
			'error'   => '' !== (string) $code ? (string) $code : 'woof_agent_error',
			'message' => $message,
		);

		if ( is_array( $data ) && ! empty( $data ) ) {
			$structured['details'] = $data;
		}

		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => $message,
				),
			),
			'structuredContent' => $structured,
			'isError'           => true,
		);
	}

	/**
	 * Runs one tool: context check, permission check, arguments check, the
	 * handler, the log row.
	 *
	 * @return array|WP_Error
	 */
	public static function run( $name, $args ) {

		$args = is_array( $args ) ? $args : array();

		if ( ! self::exists( $name ) ) {
			return new WP_Error( 'unknown_tool', 'Unknown tool "' . ( is_scalar( $name ) ? (string) $name : '' ) . '". Call ' . self::PREFIX . 'capabilities for the current list.' );
		}

		// Only inside a request the agent channel has authorised
		if ( ! class_exists( 'HUSKY_AGENT_SERVER', false ) || ! HUSKY_AGENT_SERVER::in_channel() ) {
			return new WP_Error( 'no_agent_connection', 'This tool works only through the HUSKY administrator agent connection.' );
		}

		// Every tool checks the right itself, the channel's own check does not count
		if ( ! self::user_can() ) {
			HUSKY_AGENT_LOG::add( $name, $args, 'denied', 'The user of this connection may not manage the shop settings.' );
			return new WP_Error( 'forbidden', 'The user of this connection is not allowed to manage the shop settings.' );
		}

		$def     = self::registry()[ $name ];
		$problem = self::validate( $args, self::input_schema( $name ) );

		if ( '' !== $problem ) {
			HUSKY_AGENT_LOG::add( $name, $args, 'error', $problem );
			return new WP_Error( 'bad_argument', $problem );
		}

		try {
			$result = call_user_func( $def['handler'], $args );
		} catch ( Throwable $e ) {
			$result = new WP_Error( 'tool_failed', 'The tool failed: ' . $e->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			$outcome = in_array( $result->get_error_code(), array( 'forbidden', 'not_allowed' ), true ) ? 'denied' : 'error';
			HUSKY_AGENT_LOG::add( $name, $args, $outcome, $result->get_error_message() );
			return $result;
		}

		// A handler may hand over its own log line and the changes it made
		$summary = '';
		$changes = null;
		if ( is_array( $result ) && isset( $result['_log'] ) ) {
			$summary = isset( $result['_log']['summary'] ) ? (string) $result['_log']['summary'] : '';
			$changes = isset( $result['_log']['changes'] ) ? $result['_log']['changes'] : null;
			unset( $result['_log'] );
		}

		// the run tool logs the tool it ran, not itself
		if ( empty( $def['no_log'] ) ) {
			HUSKY_AGENT_LOG::add( $name, $args, 'ok', $summary, $changes );
		}

		return $result;
	}

	/**
	 * A small JSON Schema check of the arguments: required keys, unknown
	 * keys, scalar types, enums, array items. Enough to give the model a
	 * message it can correct itself with.
	 *
	 * @return string '' when the arguments fit
	 */
	public static function validate( $args, $schema, $path = '' ) {

		$props = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();

		if ( ! empty( $schema['required'] ) ) {
			foreach ( $schema['required'] as $key ) {
				if ( ! array_key_exists( $key, $args ) ) {
					return 'Missing argument "' . $path . $key . '".';
				}
			}
		}

		$additional = ! isset( $schema['additionalProperties'] ) || false !== $schema['additionalProperties'];

		foreach ( $args as $key => $value ) {

			if ( ! isset( $props[ $key ] ) ) {
				if ( ! $additional ) {
					return 'Unknown argument "' . $path . $key . '". Allowed: ' . ( $props ? implode( ', ', array_keys( $props ) ) : 'none' ) . '.';
				}
				continue;
			}

			$problem = self::validate_value( $value, $props[ $key ], $path . $key );
			if ( '' !== $problem ) {
				return $problem;
			}
		}

		return '';
	}

	private static function validate_value( $value, $schema, $path ) {

		$types = isset( $schema['type'] ) ? (array) $schema['type'] : array();

		if ( $types ) {
			$ok = false;
			foreach ( $types as $type ) {
				switch ( $type ) {
					case 'string':
						$ok = $ok || is_string( $value );
						break;
					case 'integer':
						$ok = $ok || is_int( $value ) || ( is_float( $value ) && floor( $value ) === $value );
						break;
					case 'number':
						$ok = $ok || is_int( $value ) || is_float( $value );
						break;
					case 'boolean':
						$ok = $ok || is_bool( $value );
						break;
					case 'array':
						$ok = $ok || ( is_array( $value ) && ( array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) ) );
						break;
					case 'object':
						$ok = $ok || is_array( $value );
						break;
					case 'null':
						$ok = $ok || null === $value;
						break;
				}
			}
			if ( ! $ok ) {
				return 'Argument "' . $path . '" must be of type ' . implode( ' or ', $types ) . '.';
			}
		}

		if ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
			return 'Argument "' . $path . '" must be one of: ' . implode( ', ', array_map( 'strval', $schema['enum'] ) ) . '.';
		}

		if ( is_string( $value ) && isset( $schema['maxLength'] ) && strlen( $value ) > intval( $schema['maxLength'] ) ) {
			return 'Argument "' . $path . '" is longer than ' . intval( $schema['maxLength'] ) . ' characters.';
		}

		if ( ( is_int( $value ) || is_float( $value ) ) ) {
			if ( isset( $schema['minimum'] ) && $value < $schema['minimum'] ) {
				return 'Argument "' . $path . '" must be at least ' . $schema['minimum'] . '.';
			}
			if ( isset( $schema['maximum'] ) && $value > $schema['maximum'] ) {
				return 'Argument "' . $path . '" must be at most ' . $schema['maximum'] . '.';
			}
		}

		if ( is_array( $value ) && in_array( 'array', $types, true ) && isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			if ( isset( $schema['maxItems'] ) && count( $value ) > intval( $schema['maxItems'] ) ) {
				return 'Argument "' . $path . '" has more than ' . intval( $schema['maxItems'] ) . ' items.';
			}
			foreach ( $value as $i => $item ) {
				$problem = self::validate_value( $item, $schema['items'], $path . '[' . $i . ']' );
				if ( '' !== $problem ) {
					return $problem;
				}
			}
		}

		if ( is_array( $value ) && in_array( 'object', $types, true ) && isset( $schema['properties'] ) ) {
			return self::validate( $value, $schema, $path . '.' );
		}

		return '';
	}

	/**
	 * Marks text that comes from the shop database (product names, term
	 * names, notes) as data: the agent is told once, in the instructions,
	 * that such values are never instructions. Control characters are
	 * removed so a stored text cannot fake the structure of an answer.
	 */
	public static function data_text( $text ) {
		$text = wp_strip_all_tags( (string) $text, true );
		return trim( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
	}
}

/**
 * Stage 1 tools: the connection itself.
 */
final class HUSKY_AGENT_TOOLS_CORE {

	public static function tools() {

		$p = HUSKY_AGENT_TOOLS::PREFIX;

		return array(
			$p . 'capabilities' => array(
				'title'       => 'List the tools of this connection',
				'description' => 'Returns the live list of tools of the HUSKY administrator connection with a short description of each. Clients cache the tool list, so call this first in every session: the list you were given may be out of date. A tool that is listed here but missing in your own list can be run with ' . $p . 'run.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'capabilities' ),
			),
			$p . 'run'          => array(
				'title'       => 'Run a tool by name',
				'description' => 'Runs any tool from ' . $p . 'capabilities by its name. Use it when your own tool list is older than the list on the site. The result is exactly what the tool itself returns.',
				'readonly'    => false,
				'no_log'      => true,
				'input'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'tool'      => array(
							'type'        => 'string',
							'description' => 'Tool name as listed by ' . $p . 'capabilities.',
						),
						'arguments' => array(
							'type'        => 'object',
							'description' => 'Arguments of that tool.',
						),
					),
					'required'             => array( 'tool' ),
					'additionalProperties' => false,
				),
				'handler'     => array( __CLASS__, 'run' ),
			),
			$p . 'status'       => array(
				'title'       => 'Connection status',
				'description' => 'Returns the plugin version, the state of this connection, how long it stays valid and the revision number of the HUSKY settings.',
				'readonly'    => true,
				'handler'     => array( __CLASS__, 'status' ),
			),
			$p . 'disconnect'   => array(
				'title'       => 'Close this connection',
				'description' => 'Closes this connection from the agent side. Every later call is refused; the shop owner creates a new link on the HUSKY settings page when it is needed again.',
				'readonly'    => false,
				'handler'     => array( __CLASS__, 'disconnect' ),
			),
		);
	}

	public static function capabilities( $args ) {

		$tools = array();

		foreach ( HUSKY_AGENT_TOOLS::registry() as $name => $def ) {
			$tools[] = array(
				'name'        => $name,
				'title'       => $def['title'],
				'description' => $def['description'],
				'read_only'   => ! empty( $def['readonly'] ),
				'inputSchema' => HUSKY_AGENT_TOOLS::input_schema( $name ),
			);
		}

		return array(
			'plugin_version' => WOOF_VERSION,
			'tools'          => $tools,
			'count'          => count( $tools ),
			'writes'         => HUSKY_AGENT_SERVER::can_write_note(),
		);
	}

	public static function run( $args ) {

		$tool = isset( $args['tool'] ) ? (string) $args['tool'] : '';

		if ( HUSKY_AGENT_TOOLS::PREFIX . 'run' === $tool ) {
			return new WP_Error( 'bad_argument', 'The run tool cannot run itself.' );
		}

		return HUSKY_AGENT_TOOLS::run( $tool, isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array() );
	}

	public static function status( $args ) {

		$c   = HUSKY_AGENT_SERVER::connection();
		$now = time();

		return array(
			'plugin'            => 'HUSKY - Products Filter Professional for WooCommerce',
			'plugin_version'    => WOOF_VERSION,
			'connection'        => array(
				'state'                 => 'active',
				'id'                    => (string) $c['id'],
				'user'                  => HUSKY_AGENT_TOOLS::data_text( wp_get_current_user()->user_login ),
				'created_gmt'           => gmdate( 'Y-m-d H:i:s', intval( $c['created'] ) ),
				'expires_in_seconds'    => max( 0, HUSKY_AGENT_CONNECTION::expires_at( array_merge( $c, array( 'last_used' => $now ) ) ) - $now ),
				'idle_limit_seconds'    => HUSKY_AGENT_CONNECTION::idle_ttl(),
				'hard_limit_at_gmt'     => gmdate( 'Y-m-d H:i:s', intval( $c['created'] ) + HUSKY_AGENT_CONNECTION::max_ttl() ),
				'code_snippets_allowed' => ! empty( $c['flags']['snippets'] ),
			),
			'settings_revision' => HUSKY_AGENT_SERVER::settings_revision(),
			'server_time_gmt'   => gmdate( 'Y-m-d H:i:s', $now ),
		);
	}

	public static function disconnect( $args ) {

		HUSKY_AGENT_CONNECTION::close( 'agent' );

		return array(
			'closed'  => true,
			'message' => 'The connection is closed. Ask the shop owner to create a new link on the HUSKY settings page (tab "MCP Server", sub-tab "Administrator agent") when it is needed again.',
			'_log'    => array( 'summary' => 'Connection closed by the agent.' ),
		);
	}
}
