<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * Code snippets for the administrator agent connection.
 *
 * The connection never writes code to files. When the shop needs a few lines
 * of PHP, CSS or JS, they are stored as a snippet of the "code snippets"
 * plugin the owner installed himself: he sees them in that plugin's list,
 * can switch them off there, and that plugin's safe mode covers them.
 *
 * This file is the layer that talks to those plugins: one adapter class per
 * plugin behind one abstract class, and HUSKY_AGENT_SNIPPETS, which picks the
 * adapter and holds what does not depend on the plugin (the mark of our
 * snippets, the check of the code that runs nothing, the check of the site
 * after an activation).
 *
 * Rules every adapter keeps:
 *  - a snippet is always created inactive, activation is a separate step;
 *  - nothing that runs the code is called before our own lint passed;
 *  - only snippets carrying our tag are read with their code, switched or
 *    deleted; everything else in the plugin is somebody else's;
 *  - no snippet type or mode that makes the plugin write a file.
 *
 * The permission of the connection and DISALLOW_FILE_EDIT are checked by the
 * caller; an adapter only checks the capability of the snippets plugin.
 *
 * Texts returned here are plain English and are not translated: they are
 * read by the agent, which retells them to the owner in his language.
 */
abstract class HUSKY_AGENT_SNIPPET_ADAPTER {

	/**
	 * @return string 'code-snippets' | 'wpcode' | 'woody'
	 */
	abstract public function key();

	/**
	 * @return string name of the plugin as the owner knows it
	 */
	abstract public function name();

	/**
	 * @return string wordpress.org slug
	 */
	abstract public function slug();

	/**
	 * @return array active (bool), version, usable (bool), blockers (string[]), notes (string[])
	 */
	abstract public function detect();

	/**
	 * What can be added without writing a file.
	 *
	 * @return array php => front|admin|everywhere, css => front|admin, js => front|admin
	 */
	abstract public function supports();

	/**
	 * @return bool may the current user manage snippets in this plugin
	 */
	abstract public function can_manage();

	/**
	 * Creates a snippet, always inactive, marked as ours.
	 *
	 * @param array $snippet title, type (php|css|js), where (front|admin|everywhere), code, note
	 * @return array|WP_Error normalized snippet, see get()
	 */
	abstract public function create( $snippet );

	/**
	 * @return array|WP_Error normalized snippet; the error data has 'line' when it is known
	 */
	abstract public function activate( $id );

	/**
	 * @return array|WP_Error normalized snippet
	 */
	abstract public function deactivate( $id );

	/**
	 * Permanent.
	 *
	 * @return true|WP_Error
	 */
	abstract public function delete( $id );

	/**
	 * @return array|WP_Error id (string), title, type, where, code, active (bool), note, modified_gmt,
	 *                        last_error, edit_url, ours (bool)
	 */
	abstract public function get( $id );

	/**
	 * @return array[] normalized snippets created by this connection
	 */
	abstract public function list_ours();

	/**
	 * @return array url, constant, who, text
	 */
	abstract public function safe_mode();

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// shared by the adapters

	protected function detected( $active, $version, $blockers, $notes ) {
		return array(
			'active'   => (bool) $active,
			'version'  => (string) $version,
			'usable'   => $active && ! $blockers,
			'blockers' => array_values( $blockers ),
			'notes'    => array_values( $notes ),
		);
	}

	/**
	 * The first version whose programming interface was compared with the
	 * one the adapter was written for. An older one is refused even when the
	 * names happen to exist: nobody looked at how it behaves.
	 */
	protected function too_old( $version, $min ) {
		if ( '' === (string) $version || version_compare( $version, $min, '<' ) ) {
			return sprintf( '%1$s %2$s is older than %3$s, the oldest version this connection works with. Update the plugin.', $this->name(), '' === (string) $version ? '(unknown version)' : $version, $min );
		}
		return '';
	}

	protected function missing( $names ) {
		return sprintf( 'This copy of %1$s does not have the functions the connection relies on (missing: %2$s), so it is not used.', $this->name(), implode( ', ', $names ) );
	}

	/**
	 * Every operation starts here: the plugin is there, nothing blocks it,
	 * and the user may manage its snippets.
	 *
	 * @return true|WP_Error
	 */
	protected function guard() {

		$d = $this->detect();

		if ( ! $d['active'] ) {
			return new WP_Error( 'not_active', sprintf( '%s is not active on this site.', $this->name() ) );
		}

		if ( ! $d['usable'] ) {
			return new WP_Error( 'not_usable', sprintf( '%1$s cannot be used by this connection. %2$s', $this->name(), implode( ' ', $d['blockers'] ) ), array( 'blockers' => $d['blockers'] ) );
		}

		if ( ! $this->can_manage() ) {
			return new WP_Error( 'forbidden', sprintf( 'The WordPress user of this connection is not allowed to manage snippets in %s.', $this->name() ) );
		}

		return true;
	}

	/**
	 * Checks what the caller asked for before anything reaches the plugin.
	 *
	 * @return array|WP_Error title, type, where, code, note
	 */
	protected function prepare( $snippet ) {

		$snippet = is_array( $snippet ) ? $snippet : array();
		$type    = isset( $snippet['type'] ) ? strtolower( trim( (string) $snippet['type'] ) ) : '';
		$where   = isset( $snippet['where'] ) ? strtolower( trim( (string) $snippet['where'] ) ) : '';
		$support = $this->supports();

		if ( ! isset( $support[ $type ] ) ) {
			return new WP_Error( 'bad_type', sprintf( 'Unknown snippet type "%1$s". Possible: %2$s.', $type, implode( ', ', array_keys( $support ) ) ) );
		}

		if ( ! in_array( $where, $support[ $type ], true ) ) {
			return new WP_Error( 'bad_where', sprintf( '%1$s cannot run a %2$s snippet "%3$s" without writing a file. Possible for %2$s: %4$s.', $this->name(), $type, $where, implode( ', ', $support[ $type ] ) ) );
		}

		$title = HUSKY_AGENT_SNIPPETS::title( isset( $snippet['title'] ) ? $snippet['title'] : '' );

		if ( '' === $title ) {
			return new WP_Error( 'bad_title', 'The snippet needs a title: a short plain description of what it does (up to 60 characters).' );
		}

		$code  = HUSKY_AGENT_SNIPPETS::normalize_code( isset( $snippet['code'] ) ? $snippet['code'] : '', $type );
		$check = $this->check_code( $type, $code, false );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$note = isset( $snippet['note'] ) ? trim( sanitize_textarea_field( (string) $snippet['note'] ) ) : '';

		return array(
			'title' => $title,
			'type'  => $type,
			'where' => $where,
			'code'  => $code,
			'note'  => mb_substr( $note, 0, 500 ),
		);
	}

	/**
	 * Our own check of the code. It runs nothing.
	 *
	 * Names are checked only before an activation: an inactive snippet may
	 * sit next to a function that is gone by the time it is switched on.
	 *
	 * @return true|WP_Error
	 */
	protected function check_code( $type, $code, $with_names ) {

		$lint = HUSKY_AGENT_SNIPPETS::lint( $code, $type );

		if ( ! $lint['ok'] ) {
			return new WP_Error( 'lint_failed', $lint['message'] . ( $lint['line'] > 0 ? ' (line ' . $lint['line'] . ')' : '' ), array( 'line' => $lint['line'] ) );
		}

		if ( $with_names && 'php' === $type ) {
			$names = HUSKY_AGENT_SNIPPETS::name_conflicts( $code );
			if ( ! $names['ok'] ) {
				return new WP_Error( 'name_conflict', $names['message'] . ( $names['line'] > 0 ? ' (line ' . $names['line'] . ')' : '' ), array( 'line' => $names['line'] ) );
			}
		}

		return true;
	}

	protected function has_mark( $tags ) {
		foreach ( (array) $tags as $tag ) {
			if ( HUSKY_AGENT_SNIPPETS::TAG === strtolower( trim( (string) $tag ) ) ) {
				return true;
			}
		}
		return false;
	}

	protected function not_found( $id ) {
		return new WP_Error( 'not_found', sprintf( 'There is no snippet %1$s in %2$s (it may have been deleted or moved to the trash there).', (string) $id, $this->name() ), array( 'id' => (string) $id ) );
	}

	/**
	 * A snippet without our tag: nothing of it is given out, its code least of all.
	 */
	protected function not_ours( $id ) {
		return new WP_Error( 'not_ours', sprintf( 'Snippet %1$s in %2$s was not created by this connection (it does not carry the tag "%3$s"), so the connection neither reads its code nor changes it. The owner manages it in %2$s himself.', (string) $id, $this->name(), HUSKY_AGENT_SNIPPETS::TAG ), array( 'id' => (string) $id ) );
	}

	protected function normalized( $f ) {
		return array(
			'id'           => (string) $f['id'],
			'title'        => (string) $f['title'],
			'type'         => (string) $f['type'],
			'where'        => (string) $f['where'],
			'code'         => (string) $f['code'],
			'active'       => (bool) $f['active'],
			'note'         => (string) $f['note'],
			'modified_gmt' => (string) $f['modified_gmt'],
			'last_error'   => (string) $f['last_error'],
			'edit_url'     => (string) $f['edit_url'],
			'ours'         => (bool) $f['ours'],
		);
	}

	/**
	 * CSS and JS for the storefront, where the plugin has no file-free type
	 * of its own: an HTML snippet holding one <style> or <script> element.
	 */
	protected function wrap_tag( $code, $type ) {
		$tag = 'css' === $type ? 'style' : 'script';
		return '<' . $tag . ">\n" . $code . "\n</" . $tag . '>';
	}

	/**
	 * @return array|null type (css|js), code
	 */
	protected function unwrap_tag( $html ) {
		if ( preg_match( '/\A<(style|script)>\n(.*)\n<\/\1>\s*\z/s', (string) $html, $m ) ) {
			return array(
				'type' => 'style' === $m[1] ? 'css' : 'js',
				'code' => $m[2],
			);
		}
		return null;
	}

	/**
	 * CSS and JS for wp-admin, where the plugin can only print them from PHP:
	 * a PHP snippet that echoes the text on admin_head / admin_footer. The
	 * text sits in a nowdoc, so nothing in it is read as PHP.
	 */
	protected function wrap_for_admin( $code, $type ) {

		$tag  = 'css' === $type ? 'style' : 'script';
		$hook = 'css' === $type ? 'admin_head' : 'admin_footer';
		$mark = 'HUSKY_SNIPPET_BODY';
		$n    = 0;

		// the closing mark of a nowdoc must not occur in the text itself
		while ( false !== strpos( $code, $mark ) ) {
			++$n;
			$mark = 'HUSKY_SNIPPET_BODY_' . $n;
		}

		return '// ' . HUSKY_AGENT_SNIPPETS::TAG . ': ' . $type . ' for wp-admin. Generated wrapper, change only the lines between the two ' . $mark . " marks.\n"
			. "add_action( '" . $hook . "', static function () {\n"
			. "\techo \"<" . $tag . ">\\n\", <<<'" . $mark . "'\n"
			. $code . "\n"
			. $mark . "\n"
			. "\t, \"\\n</" . $tag . ">\\n\";\n"
			. '} );';
	}

	/**
	 * @return array|null type (css|js), code
	 */
	protected function unwrap_for_admin( $php ) {

		$pattern = '/\A\/\/ ' . preg_quote( HUSKY_AGENT_SNIPPETS::TAG, '/' ) . ': (css|js) for wp-admin\.[^\n]*\n'
			. 'add_action\( \'(?:admin_head|admin_footer)\', static function \(\) \{\n'
			. '\techo "<(?:style|script)>\\\\n", <<<\'(HUSKY_SNIPPET_BODY(?:_\d+)?)\'\n'
			. '(.*)\n'
			. '\2\n'
			. '\t, "\\\\n<\/(?:style|script)>\\\\n";\n'
			. '\} \);\s*\z/s';

		if ( preg_match( $pattern, (string) $php, $m ) ) {
			return array(
				'type' => $m[1],
				'code' => $m[3],
			);
		}

		return null;
	}

	/**
	 * Removes our tag from the plugin's tag list when the last snippet of
	 * ours is gone, so nothing of the connection stays behind.
	 */
	protected function drop_unused_tag( $taxonomy ) {

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return;
		}

		$term = get_term_by( 'slug', HUSKY_AGENT_SNIPPETS::TAG, $taxonomy );

		if ( $term && ! is_wp_error( $term ) ) {
			$left = get_objects_in_term( $term->term_id, $taxonomy );
			if ( is_array( $left ) && ! $left ) {
				wp_delete_term( $term->term_id, $taxonomy );
			}
		}
	}
}

/**
 * Code Snippets (code-snippets), free and Pro: own table, functions in the
 * namespace Code_Snippets.
 *
 * Its functions check neither the user nor the syntax (activate_snippet()
 * switches a snippet with a parse error on), so both are done here.
 */
final class HUSKY_AGENT_SNIPPET_ADAPTER_CODE_SNIPPETS extends HUSKY_AGENT_SNIPPET_ADAPTER {

	// 4.0.0 is where the classes Model\Snippet, Utils\Validator and Flat_Files\Snippet_Files appeared
	const MIN_VERSION = '4.0.0';

	public function key() {
		return 'code-snippets';
	}

	public function name() {
		return 'Code Snippets';
	}

	public function slug() {
		return 'code-snippets';
	}

	public function detect() {

		if ( ! defined( 'CODE_SNIPPETS_VERSION' ) ) {
			return $this->detected( false, '', array(), array() );
		}

		$version  = (string) CODE_SNIPPETS_VERSION;
		$blockers = array();
		$notes    = array();
		$missing  = array();

		foreach ( array( 'code_snippets', 'save_snippet', 'get_snippet', 'get_snippets', 'activate_snippet', 'deactivate_snippet', 'delete_snippet' ) as $function ) {
			if ( ! function_exists( 'Code_Snippets\\' . $function ) ) {
				$missing[] = 'Code_Snippets\\' . $function . '()';
			}
		}
		foreach ( array( 'Code_Snippets\\Model\\Snippet', 'Code_Snippets\\Utils\\Validator' ) as $class ) {
			if ( ! class_exists( $class ) ) {
				$missing[] = $class;
			}
		}

		$old = $this->too_old( $version, self::MIN_VERSION );

		if ( '' !== $old ) {
			$blockers[] = $old;
		} elseif ( $missing ) {
			$blockers[] = $this->missing( $missing );
		}

		// With this setting every create, update and activation also writes a
		// PHP file under wp-content/code-snippets, and snippets run from there.
		if ( class_exists( 'Code_Snippets\\Flat_Files\\Snippet_Files' ) && \Code_Snippets\Flat_Files\Snippet_Files::is_active() ) {
			$blockers[] = 'Code Snippets has "Enable File-Based Execution" switched on: with it every snippet is also written to a PHP file in wp-content/code-snippets, and this connection never writes code to files. To let the connection add snippets, an administrator opens Snippets > Settings in the WordPress admin, switches "Enable File-Based Execution" off and saves.';
		}

		if ( defined( 'CODE_SNIPPETS_SAFE_MODE' ) && CODE_SNIPPETS_SAFE_MODE ) {
			$notes[] = 'Code Snippets safe mode is on (the constant CODE_SNIPPETS_SAFE_MODE in wp-config.php): PHP snippets are stored but do not run until the constant is removed.';
		}

		if ( is_multisite() ) {
			$notes[] = 'This is a multisite network: the connection works only with the snippets of this site, never with network-wide ones.';
		}

		$notes[] = 'Code Snippets does not check PHP syntax on activation and does not switch a failing snippet off by itself; an error thrown while a snippet loads is swallowed silently (the snippet just does nothing), an error inside a hooked function breaks the page for visitors.';
		$notes[] = 'CSS and JS for the storefront are stored as content snippets with a <style> or <script> element (the CSS and JS types of this plugin need its Pro version), for wp-admin as an admin-only PHP snippet that prints the element.';

		return $this->detected( true, $version, $blockers, $notes );
	}

	public function supports() {
		return array(
			'php' => array( 'front', 'admin', 'everywhere' ),
			'css' => array( 'front', 'admin' ),
			'js'  => array( 'front', 'admin' ),
		);
	}

	public function can_manage() {

		// the plugin's own functions do not ask who is calling
		if ( function_exists( 'Code_Snippets\\code_snippets' ) && method_exists( \Code_Snippets\code_snippets(), 'current_user_can' ) ) {
			return (bool) \Code_Snippets\code_snippets()->current_user_can();
		}

		return current_user_can( (string) apply_filters( 'code_snippets_cap', 'manage_options' ) );
	}

	public function create( $snippet ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$in = $this->prepare( $snippet );
		if ( is_wp_error( $in ) ) {
			return $in;
		}

		list( $scope, $code ) = $this->to_storage( $in['type'], $in['where'], $in['code'] );

		// A Snippet object, not an array: save_snippet() reads a property before it converts.
		// network false: on a multisite "null" would be guessed from an admin screen we do not have.
		$saved = \Code_Snippets\save_snippet(
			new \Code_Snippets\Model\Snippet(
				array(
					'name'     => $in['title'],
					'desc'     => $in['note'],
					'code'     => $code,
					'tags'     => array( HUSKY_AGENT_SNIPPETS::TAG ),
					'scope'    => $scope,
					'priority' => 10,
					'active'   => false,
					'network'  => false,
				)
			)
		);

		if ( ! $saved || ! $saved->id ) {
			return new WP_Error( 'save_failed', 'Code Snippets could not store the snippet (the database write failed).' );
		}

		return $this->get( $saved->id );
	}

	public function activate( $id ) {

		$s = $this->load_ours( $id );
		if ( is_wp_error( $s ) ) {
			return $s;
		}

		if ( $s->active ) {
			return $this->to_normal( $s );
		}

		$n = $this->to_normal( $s );

		if ( ! in_array( $n['type'], array( 'php', 'css', 'js' ), true ) ) {
			return new WP_Error( 'bad_type', sprintf( 'The type of this snippet was changed in Code Snippets to "%s", which the connection does not activate. The owner activates it there himself.', $n['type'] ) );
		}

		$check = $this->check_code( $n['type'], $n['code'], true );

		// the wrapper of admin CSS/JS is PHP that will run: it is linted as stored, too
		if ( ! is_wp_error( $check ) && 'php' === $s->type && 'php' !== $n['type'] ) {
			$check = $this->check_code( 'php', (string) $s->code, false );
		}

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( 'php' === $s->type ) {
			// the plugin's check for names that exist already: false means nothing found
			$validator = new \Code_Snippets\Utils\Validator( (string) $s->code );
			$found     = $validator->validate();
			if ( $found ) {
				$line = is_array( $found ) && isset( $found['line'] ) ? intval( $found['line'] ) : 0;
				return new WP_Error( 'name_conflict', ( is_array( $found ) && isset( $found['message'] ) ? (string) $found['message'] : 'Code Snippets refused the code.' ) . ( $line > 0 ? ' (line ' . $line . ')' : '' ), array( 'line' => $line ) );
			}
		}

		// The return value says "failed" also when nothing changed, so the snippet is read back.
		$result = \Code_Snippets\activate_snippet( intval( $s->id ), false );
		$after  = \Code_Snippets\get_snippet( intval( $s->id ), false );

		if ( ! $after || ! $after->active ) {
			return new WP_Error( 'activation_failed', is_string( $result ) && '' !== $result ? wp_strip_all_tags( $result ) : 'Code Snippets did not activate the snippet.' );
		}

		return $this->to_normal( $after );
	}

	public function deactivate( $id ) {

		$s = $this->load_ours( $id );
		if ( is_wp_error( $s ) ) {
			return $s;
		}

		if ( $s->active ) {
			\Code_Snippets\deactivate_snippet( intval( $s->id ), false );
			$s = \Code_Snippets\get_snippet( intval( $s->id ), false );
			if ( ! $s || $s->active ) {
				return new WP_Error( 'deactivation_failed', 'Code Snippets did not deactivate the snippet.' );
			}
		}

		return $this->to_normal( $s );
	}

	public function delete( $id ) {

		$s = $this->load_ours( $id );
		if ( is_wp_error( $s ) ) {
			return $s;
		}

		if ( $s->locked ) {
			return new WP_Error( 'locked', 'The snippet is locked in Code Snippets, and a locked snippet cannot be deleted. The owner unlocks it there first.' );
		}

		\Code_Snippets\delete_snippet( intval( $s->id ), false );

		$after = \Code_Snippets\get_snippet( intval( $s->id ), false );

		if ( $after && $after->id ) {
			return new WP_Error( 'delete_failed', 'Code Snippets did not delete the snippet.' );
		}

		return true;
	}

	public function get( $id ) {

		$s = $this->load_ours( $id );

		return is_wp_error( $s ) ? $s : $this->to_normal( $s );
	}

	public function list_ours() {

		if ( is_wp_error( $this->guard() ) ) {
			return array();
		}

		$out = array();

		// no filter by tag in the plugin; the list is cached there, so this is cheap
		foreach ( \Code_Snippets\get_snippets( array(), false ) as $s ) {
			if ( $s->id && ! $s->trashed && $this->has_mark( $s->tags ) ) {
				$out[] = $this->to_normal( $s );
			}
		}

		return $out;
	}

	public function safe_mode() {

		$url = admin_url( '?snippets-safe-mode=1' );

		return array(
			'url'      => $url,
			'constant' => 'CODE_SNIPPETS_SAFE_MODE',
			'who'      => 'A logged-in user who may manage snippets (an administrator: capability manage_options). For anybody else the address changes nothing.',
			'text'     => sprintf( 'If the site stops opening after a snippet was added, log in as an administrator and open %s : the admin area loads with all PHP snippets of Code Snippets switched off, so the snippet can be deactivated; when logging in is impossible too, add the line define( \'CODE_SNIPPETS_SAFE_MODE\', true ); to wp-config.php.', $url ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

	/**
	 * @return object|WP_Error the plugin's Snippet, only when it is ours
	 */
	private function load_ours( $id ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$num = is_scalar( $id ) && ctype_digit( (string) $id ) ? intval( $id ) : 0;
		$s   = $num > 0 ? \Code_Snippets\get_snippet( $num, false ) : null;

		if ( ! $s || ! $s->id || $s->trashed ) {
			return $this->not_found( $id );
		}

		if ( ! $this->has_mark( $s->tags ) ) {
			return $this->not_ours( $id );
		}

		return $s;
	}

	/**
	 * The plugin keeps type and place in one value, the scope.
	 *
	 * @return array scope, code as stored
	 */
	private function to_storage( $type, $where, $code ) {

		if ( 'php' === $type ) {
			$scopes = array(
				'front'      => 'front-end',
				'admin'      => 'admin',
				'everywhere' => 'global',
			);
			return array( $scopes[ $where ], $code );
		}

		if ( 'admin' === $where ) {
			return array( 'admin', $this->wrap_for_admin( $code, $type ) );
		}

		// the free plugin stores its css/js scopes but never prints them
		return array( 'css' === $type ? 'head-content' : 'footer-content', $this->wrap_tag( $code, $type ) );
	}

	private function to_normal( $s ) {

		$scope = (string) $s->scope;
		$code  = (string) $s->code;
		$type  = (string) $s->type;
		$where = $scope;

		$php = array(
			'front-end' => 'front',
			'admin'     => 'admin',
			'global'    => 'everywhere',
		);

		if ( isset( $php[ $scope ] ) ) {
			$type  = 'php';
			$where = $php[ $scope ];
			$inner = 'admin' === $scope ? $this->unwrap_for_admin( $code ) : null;
			if ( $inner ) {
				$type = $inner['type'];
				$code = $inner['code'];
			}
		} elseif ( in_array( $scope, array( 'head-content', 'footer-content' ), true ) ) {
			$inner = $this->unwrap_tag( $code );
			if ( $inner ) {
				$type  = $inner['type'];
				$code  = $inner['code'];
				$where = 'front';
			}
		}

		$edit = method_exists( \Code_Snippets\code_snippets(), 'get_menu_url' ) ? \Code_Snippets\code_snippets()->get_menu_url( 'edit', 'admin' ) : admin_url( 'admin.php?page=edit-snippet' );

		return $this->normalized(
			array(
				'id'           => $s->id,
				'title'        => $s->name,
				'type'         => $type,
				'where'        => $where,
				'code'         => $code,
				'active'       => $s->active,
				'note'         => wp_strip_all_tags( (string) $s->desc ),
				'modified_gmt' => $s->modified,
				// the plugin keeps no record of a failure
				'last_error'   => '',
				'edit_url'     => add_query_arg( 'id', intval( $s->id ), $edit ),
				'ours'         => true,
			)
		);
	}
}

/**
 * WPCode (insert-headers-and-footers), Lite and Pro: post type "wpcode",
 * classes WPCode_Snippet and WPCode_Abilities_Snippets.
 *
 * WPCode has a switch of its own for tools like this one, "AI & Automation
 * Access". The adapter does not walk around it: while it is off, nothing is
 * written.
 */
final class HUSKY_AGENT_SNIPPET_ADAPTER_WPCODE extends HUSKY_AGENT_SNIPPET_ADAPTER {

	// 2.4.1 is where the "AI & Automation Access" switch and WPCode_Abilities_Snippets appeared
	const MIN_VERSION = '2.4.1';

	const POST_TYPE = 'wpcode';
	const TAGS      = 'wpcode_tags';

	public function key() {
		return 'wpcode';
	}

	public function name() {
		return 'WPCode';
	}

	public function slug() {
		return 'insert-headers-and-footers';
	}

	public function detect() {

		if ( ! defined( 'WPCODE_VERSION' ) || ! function_exists( 'wpcode' ) ) {
			return $this->detected( false, '', array(), array() );
		}

		$version  = (string) WPCODE_VERSION;
		$blockers = array();
		$notes    = array();
		$missing  = array();
		$wpcode   = wpcode();

		foreach ( array( 'WPCode_Snippet', 'WPCode_Abilities_Snippets', 'WPCode_Abilities_API' ) as $class ) {
			if ( ! class_exists( $class ) ) {
				$missing[] = $class;
			}
		}
		if ( class_exists( 'WPCode_Abilities_API' ) && ! method_exists( 'WPCode_Abilities_API', 'write_enabled' ) ) {
			$missing[] = 'WPCode_Abilities_API::write_enabled()';
		}
		if ( class_exists( 'WPCode_Abilities_Snippets' ) && ! method_exists( 'WPCode_Abilities_Snippets', 'execute_set_snippet_status' ) ) {
			$missing[] = 'WPCode_Abilities_Snippets::execute_set_snippet_status()';
		}
		// created by WPCode on plugins_loaded
		foreach ( array( 'settings', 'cache', 'error', 'execute' ) as $part ) {
			if ( ! isset( $wpcode->$part ) ) {
				$missing[] = 'wpcode()->' . $part;
			}
		}

		$old = $this->too_old( $version, self::MIN_VERSION );

		if ( '' !== $old ) {
			$blockers[] = $old;
		} elseif ( $missing ) {
			$blockers[] = $this->missing( $missing );
		}

		if ( $blockers ) {
			return $this->detected( true, $version, $blockers, $notes );
		}

		$simple = (bool) $wpcode->settings->get_option( 'headers_footers_mode' );

		if ( $simple ) {
			$blockers[] = 'WPCode works in its "Headers & Footers mode" (simple mode), in which code snippets are stored but never run. To use snippets, an administrator opens Settings > Header & Footer in the WordPress admin, switches the "Simple mode" toggle next to the "Save Changes" button off and presses "Save Changes".';
		}

		if ( function_exists( 'wpcode_testing_mode_enabled' ) && wpcode_testing_mode_enabled() ) {
			$blockers[] = 'WPCode testing mode is on: changes made now would go to its test copy and not to the live site. An administrator leaves testing mode in WPCode first.';
		}

		// WPCode's own gate for automated writes. Asked the way WPCode asks it, filter included.
		if ( ! WPCode_Abilities_API::write_enabled() ) {
			$blockers[] = $simple
				? 'The WPCode setting "AI & Automation Access" is off, so WPCode does not let connected tools add or change code. To allow it, an administrator opens Settings > Header & Footer in the WordPress admin, switches "AI & Automation Access" on and presses "Save Changes".'
				: 'The WPCode setting "AI & Automation Access" is off, so WPCode does not let connected tools add or change snippets. To allow it, an administrator opens Code Snippets > Settings in the WordPress admin (the "General Settings" tab), switches "AI & Automation Access" on and presses "Save Changes".';
		}

		if ( defined( 'WPCODE_SAFE_MODE' ) && WPCODE_SAFE_MODE ) {
			$notes[] = 'WPCode safe mode is on (the constant WPCODE_SAFE_MODE in wp-config.php): snippets are stored but do not run until the constant is removed.';
		}

		if ( $wpcode->settings->get_option( 'error_logging' ) ) {
			$notes[] = 'WPCode error logging is on: WPCode itself writes its log files to wp-content/uploads/wpcode-logs. That is its own log, snippets are not stored there.';
		}

		$notes[] = 'WPCode runs a PHP snippet once while it is being activated and refuses it when that run fails; later it switches a failing snippet off by itself only for a fatal error inside wp-admin, never for one on the storefront.';

		return $this->detected( true, $version, $blockers, $notes );
	}

	public function supports() {
		return array(
			'php' => array( 'front', 'admin', 'everywhere' ),
			'css' => array( 'front', 'admin' ),
			'js'  => array( 'front', 'admin' ),
		);
	}

	public function can_manage() {
		return current_user_can( 'wpcode_edit_snippets' ) && current_user_can( 'wpcode_activate_snippets' );
	}

	public function create( $snippet ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$in = $this->prepare( $snippet );
		if ( is_wp_error( $in ) ) {
			return $in;
		}

		// save() goes through wp_insert_post(), which unslashes: every text is slashed first
		$new = new WPCode_Snippet(
			array(
				'title'         => wp_slash( $in['title'] ),
				'code'          => wp_slash( $in['code'] ),
				'code_type'     => $in['type'],
				'location'      => $this->location( $in['type'], $in['where'] ),
				'auto_insert'   => 1,
				'insert_number' => 1,
				'priority'      => 10,
				'tags'          => array( HUSKY_AGENT_SNIPPETS::TAG ),
				'note'          => wp_slash( $in['note'] ),
				// inactive: an active save would run the code
				'active'        => false,
			)
		);

		$kept = $this->filters_keep();
		wpcode()->error->clear_errors();

		try {
			$id = $new->save();
		} finally {
			$this->filters_restore( $kept );
		}

		if ( ! is_int( $id ) || $id <= 0 ) {
			$why = (string) wpcode()->error->get_last_error_message();
			wpcode()->error->clear_errors();
			return new WP_Error( 'save_failed', 'WPCode did not store the snippet' . ( '' !== $why ? ': ' . wp_strip_all_tags( $why ) : '.' ) );
		}

		return $this->get( $id );
	}

	public function activate( $id ) {

		$post = $this->load_ours( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$n = $this->to_normal( $post );

		if ( $n['active'] ) {
			return $n;
		}

		if ( ! in_array( $n['type'], array( 'php', 'css', 'js' ), true ) ) {
			return new WP_Error( 'bad_type', sprintf( 'The type of this snippet was changed in WPCode to "%s", which the connection does not activate. The owner activates it in WPCode himself.', $n['type'] ) );
		}

		// Our lint first: what follows runs the code once inside this very request.
		$check = $this->check_code( $n['type'], $n['code'], true );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$result = $this->set_status( $post->ID, true );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$line = is_array( $data ) && ! empty( $data['line'] ) ? intval( $data['line'] ) : 0;
			return new WP_Error( 'activation_failed', 'WPCode did not activate the snippet: ' . wp_strip_all_tags( $result->get_error_message() ) . ( $line > 0 ? ' (line ' . $line . ')' : '' ), array( 'line' => $line ) );
		}

		if ( 'publish' !== get_post_status( $post->ID ) ) {
			return new WP_Error( 'activation_failed', 'WPCode did not activate the snippet.' );
		}

		return $this->to_normal( get_post( $post->ID ) );
	}

	public function deactivate( $id ) {

		$post = $this->load_ours( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( 'publish' === $post->post_status ) {
			$result = $this->set_status( $post->ID, false );
			if ( is_wp_error( $result ) || 'publish' === get_post_status( $post->ID ) ) {
				return new WP_Error( 'deactivation_failed', 'WPCode did not deactivate the snippet' . ( is_wp_error( $result ) ? ': ' . wp_strip_all_tags( $result->get_error_message() ) : '.' ) );
			}
		}

		return $this->to_normal( get_post( $post->ID ) );
	}

	public function delete( $id ) {

		$post = $this->load_ours( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( 'publish' === $post->post_status ) {
			$off = $this->deactivate( $id );
			if ( is_wp_error( $off ) ) {
				return $off;
			}
		}

		// WPCode has no delete of its own; its list screen does exactly this
		if ( ! wp_delete_post( $post->ID, true ) ) {
			return new WP_Error( 'delete_failed', 'WordPress did not delete the snippet.' );
		}

		// The storefront runs from a copy of the active snippets kept in an
		// option: without this a deleted snippet would keep running.
		wpcode()->cache->cache_all_loaded_snippets();

		if ( method_exists( wpcode()->error, 'clear_snippets_errors' ) ) {
			wpcode()->error->clear_snippets_errors();
		}

		$this->drop_unused_tag( self::TAGS );

		return true;
	}

	public function get( $id ) {

		$post = $this->load_ours( $id );

		return is_wp_error( $post ) ? $post : $this->to_normal( $post );
	}

	public function list_ours() {

		if ( is_wp_error( $this->guard() ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft' ),
				'numberposts'      => 200,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'tax_query'        => array(
					array(
						'taxonomy' => self::TAGS,
						'field'    => 'slug',
						'terms'    => array( HUSKY_AGENT_SNIPPETS::TAG ),
					),
				),
			)
		);

		$out = array();

		foreach ( $posts as $post ) {
			$out[] = $this->to_normal( $post );
		}

		return $out;
	}

	public function safe_mode() {

		$url = admin_url( '?wpcode-safe-mode=1' );

		return array(
			'url'      => $url,
			'constant' => 'WPCODE_SAFE_MODE',
			'who'      => 'A logged-in user who may activate WPCode snippets (capability wpcode_activate_snippets, which administrators have). For anybody else the address changes nothing.',
			'text'     => sprintf( 'If the site stops opening after a snippet was added, log in as an administrator and open %s : the admin area loads with all WPCode snippets switched off, so the snippet can be deactivated; when logging in is impossible too, add the line define( \'WPCODE_SAFE_MODE\', true ); to wp-config.php.', $url ),
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

	/**
	 * @return WP_Post|WP_Error the snippet post, only when it is ours
	 */
	private function load_ours( $id ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$num = is_scalar( $id ) && ctype_digit( (string) $id ) ? intval( $id ) : 0;

		// Another request may have changed the snippet meanwhile (WPCode records
		// an error, or switches the snippet off, from the page that failed):
		// what this request remembers of it is dropped.
		if ( $num > 0 ) {
			clean_post_cache( $num );
		}

		$post = $num > 0 ? get_post( $num ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'draft' ), true ) ) {
			return $this->not_found( $id );
		}

		$tags = wp_get_post_terms( $post->ID, self::TAGS, array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $tags ) || ! $this->has_mark( $tags ) ) {
			return $this->not_ours( $id );
		}

		return $post;
	}

	/**
	 * The WPCode location for a type and a place.
	 */
	private function location( $type, $where ) {

		$map = array(
			'php' => array(
				'front'      => 'frontend_only',
				'admin'      => 'admin_only',
				'everywhere' => 'everywhere',
			),
			'css' => array(
				'front' => 'site_wide_header',
				'admin' => 'admin_head',
			),
			'js'  => array(
				'front' => 'site_wide_footer',
				'admin' => 'admin_footer',
			),
		);

		return $map[ $type ][ $where ];
	}

	/**
	 * Activation and deactivation through WPCode's own guarded route: it
	 * checks the user, refuses names that exist already, runs PHP once on a
	 * copy and never leaves a snippet that failed switched on.
	 *
	 * @return array|WP_Error
	 */
	private function set_status( $post_id, $active ) {

		$api  = new WPCode_Abilities_Snippets();
		$kept = $this->filters_keep();

		try {
			$result = $api->execute_set_snippet_status(
				array(
					'id'     => intval( $post_id ),
					'active' => (bool) $active,
				)
			);
		} finally {
			$this->filters_restore( $kept );
		}

		clean_post_cache( intval( $post_id ) );

		return $result;
	}

	/**
	 * Every save of a WPCode snippet removes ALL callbacks of the core filter
	 * content_save_pre (kses among them) and, on WordPress 6.7+, puts nothing
	 * back. Whatever the connection saves later in the same request would go
	 * unfiltered, so the callbacks are remembered and returned.
	 */
	private function filters_keep() {
		global $wp_filter;
		return isset( $wp_filter['content_save_pre'] ) && is_object( $wp_filter['content_save_pre'] ) ? clone $wp_filter['content_save_pre'] : null;
	}

	private function filters_restore( $kept ) {
		global $wp_filter;
		if ( null !== $kept ) {
			$wp_filter['content_save_pre'] = $kept;
		}
	}

	private function to_normal( $post ) {

		// an int: WPCode_Snippet ignores a numeric string
		$s        = new WPCode_Snippet( intval( $post->ID ) );
		$type     = (string) $s->get_code_type();
		$location = (string) $s->get_location();
		$where    = $location;

		foreach ( array( 'front', 'admin', 'everywhere' ) as $place ) {
			if ( in_array( $type, array( 'php', 'css', 'js' ), true ) && in_array( $place, $this->supports()[ $type ], true ) && $this->location( $type, $place ) === $location ) {
				$where = $place;
			}
		}

		$error = $s->get_last_error();
		$last  = '';

		if ( is_array( $error ) && ! empty( $error['message'] ) ) {
			$line = ! empty( $error['error_line'] ) ? intval( $error['error_line'] ) : ( ! empty( $error['line'] ) ? intval( $error['line'] ) : 0 );
			$last = wp_strip_all_tags( (string) $error['message'] ) . ( $line > 0 ? ' (line ' . $line . ')' : '' );
		}

		return $this->normalized(
			array(
				'id'           => $post->ID,
				'title'        => $post->post_title,
				'type'         => $type,
				'where'        => $where,
				'code'         => $post->post_content,
				'active'       => 'publish' === $post->post_status,
				'note'         => wp_strip_all_tags( (string) $s->get_note() ),
				// WordPress leaves the GMT time of a fresh draft empty
				'modified_gmt' => '0000-00-00 00:00:00' === $post->post_modified_gmt ? get_gmt_from_date( $post->post_modified ) : $post->post_modified_gmt,
				'last_error'   => $last,
				'edit_url'     => $s->get_edit_url(),
				'ours'         => true,
			)
		);
	}
}

/**
 * Woody Code Snippets (insert-php): post type "wbcr-snippets", driven only
 * through its abilities (WordPress Abilities API, WordPress 6.9+).
 *
 * Woody registers its post type only inside wp-admin and REST requests. The
 * connection is a REST route, so its calls qualify; from WP-CLI or cron the
 * adapter reports itself as not usable.
 *
 * Woody's CSS and JS types always write a file to uploads/winp-css-js, so
 * they are never used: CSS and JS go into an HTML snippet. A PHP snippet has
 * no "storefront only" setting in Woody, so the condition is written as a
 * generated first line of the code.
 */
final class HUSKY_AGENT_SNIPPET_ADAPTER_WOODY extends HUSKY_AGENT_SNIPPET_ADAPTER {

	// 2.8.0 is where woody/upsert-snippet started to take tags, which carry our mark
	const MIN_VERSION = '2.8.0';

	const POST_TYPE = 'wbcr-snippets';
	const TAGS      = 'wbcr-snippet-tags';

	// generated first lines of a PHP snippet; get() takes them off again
	const LINE_FRONT = 'if ( is_admin() ) { return; } // husky-admin-channel: storefront only. Generated line, keep it first.';
	const LINE_ADMIN = 'if ( ! is_admin() ) { return; } // husky-admin-channel: wp-admin only. Generated line, keep it first.';

	public function key() {
		return 'woody';
	}

	public function name() {
		return 'Woody Code Snippets';
	}

	public function slug() {
		return 'insert-php';
	}

	public function detect() {

		if ( ! defined( 'WINP_PLUGIN_VERSION' ) || ! class_exists( 'WINP_Plugin' ) ) {
			return $this->detected( false, '', array(), array() );
		}

		$version  = (string) WINP_PLUGIN_VERSION;
		$blockers = array();
		$notes    = array();

		$old = $this->too_old( $version, self::MIN_VERSION );

		if ( '' !== $old ) {
			return $this->detected( true, $version, array( $old ), $notes );
		}

		if ( ! function_exists( 'wp_get_ability' ) || ! function_exists( 'wp_has_ability' ) ) {
			return $this->detected( true, $version, array( 'Woody Code Snippets is driven through the WordPress Abilities API, which this WordPress does not have (WordPress 6.9 or newer is needed).' ), $notes );
		}

		// Woody builds itself on init, and the abilities registry may not be asked earlier
		if ( ! did_action( 'init' ) ) {
			return $this->detected( true, $version, array( 'Woody Code Snippets is not loaded yet in this request (asked before the WordPress "init" step).' ), $notes );
		}

		$missing = array();

		foreach ( array( 'woody/upsert-snippet', 'woody/set-snippet-state', 'woody/get-snippet', 'woody/list-snippets' ) as $ability ) {
			if ( ! wp_has_ability( $ability ) ) {
				$missing[] = $ability;
			}
		}

		if ( $missing ) {
			$blockers[] = $this->missing( $missing );
		}

		if ( ! post_type_exists( self::POST_TYPE ) ) {
			$blockers[] = 'Woody Code Snippets makes its snippets available only inside wp-admin and REST requests; in this kind of request they cannot be created or changed.';
		}

		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			$blockers[] = 'The constant DISALLOW_UNFILTERED_HTML is set in wp-config.php: with it Woody Code Snippets does not run PHP, HTML and JS snippets at all, so a snippet added here would do nothing.';
		}

		if ( class_exists( 'WINP_Helper' ) && method_exists( 'WINP_Helper', 'is_safe_mode' ) && WINP_Helper::is_safe_mode() ) {
			$notes[] = 'Woody safe mode is on for this user: snippets do not run and cannot be activated until safe mode is switched off.';
		}

		$notes[] = 'Woody runs a PHP snippet once while it is being activated and refuses it when that run fails; it never switches a failing snippet off by itself, and an error thrown while an active PHP snippet loads makes every page of the site, wp-admin included, answer with an error until the snippet is deactivated or safe mode is used.';
		$notes[] = 'Woody has no "storefront only" or "wp-admin only" setting for PHP snippets: the connection writes that condition as a generated first line of the snippet. CSS and JS are stored as an HTML snippet with a <style> or <script> element, because the CSS and JS types of Woody always write a file.';

		return $this->detected( true, $version, $blockers, $notes );
	}

	public function supports() {
		return array(
			'php' => array( 'front', 'admin', 'everywhere' ),
			'css' => array( 'front', 'admin' ),
			'js'  => array( 'front', 'admin' ),
		);
	}

	public function can_manage() {

		// the post type capability really is spelled with a double "s"
		$type = get_post_type_object( self::POST_TYPE );
		$cap  = $type && isset( $type->cap->edit_posts ) ? $type->cap->edit_posts : 'edit_' . self::POST_TYPE . 's';

		return current_user_can( 'manage_options' ) && current_user_can( $cap );
	}

	public function create( $snippet ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$in = $this->prepare( $snippet );
		if ( is_wp_error( $in ) ) {
			return $in;
		}

		// the ability always creates inactive and does not run the code
		$input = $this->to_storage( $in['type'], $in['where'], $in['code'] ) + array(
			'title' => $in['title'],
			'tags'  => array( HUSKY_AGENT_SNIPPETS::TAG ),
		);

		if ( '' !== $in['note'] ) {
			$input['description'] = $in['note'];
		}

		$result = $this->ability( 'woody/upsert-snippet', $input );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'save_failed', 'Woody Code Snippets did not store the snippet: ' . wp_strip_all_tags( $result->get_error_message() ), array( 'plugin_code' => $result->get_error_code() ) );
		}

		if ( empty( $result['snippet']['id'] ) ) {
			return new WP_Error( 'save_failed', 'Woody Code Snippets did not store the snippet' . ( ! empty( $result['message'] ) ? ': ' . wp_strip_all_tags( (string) $result['message'] ) : '.' ) );
		}

		return $this->get( $result['snippet']['id'] );
	}

	public function activate( $id ) {

		$raw = $this->load_ours( $id );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$n = $this->to_normal( $raw );

		if ( $n['active'] ) {
			return $n;
		}

		if ( ! in_array( $n['type'], array( 'php', 'css', 'js' ), true ) ) {
			return new WP_Error( 'bad_type', sprintf( 'The type of this snippet was changed in Woody Code Snippets to "%s", which the connection does not activate. The owner activates it there himself.', $n['type'] ) );
		}

		// Our lint first: the ability below runs PHP once inside this very request.
		$check = $this->check_code( $n['type'], $n['code'], true );

		// the wrapper of admin CSS/JS is PHP that will run: it is linted as stored, too
		if ( ! is_wp_error( $check ) && 'php' === $raw['type'] && 'php' !== $n['type'] ) {
			$check = $this->check_code( 'php', (string) $raw['code'], false );
		}

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$result = $this->ability(
			'woody/set-snippet-state',
			array(
				'snippet_id' => intval( $raw['id'] ),
				'state'      => 'active',
			)
		);

		if ( is_wp_error( $result ) ) {
			$message = wp_strip_all_tags( $result->get_error_message() );
			$line    = preg_match( '/\bline (\d+)/i', $message, $m ) ? intval( $m[1] ) : 0;
			// the generated first line is not part of the code the caller knows
			if ( $line > 0 && $this->has_generated_line( (string) $raw['code'] ) ) {
				--$line;
				$message .= ' Woody counts the generated first line of the snippet: in the code itself this is line ' . $line . '.';
			}
			return new WP_Error( 'activation_failed', 'Woody Code Snippets did not activate the snippet: ' . $message, array( 'line' => $line ) );
		}

		$after = $this->load_ours( $id );

		if ( is_wp_error( $after ) ) {
			return $after;
		}

		if ( empty( $after['active'] ) ) {
			return new WP_Error( 'activation_failed', 'Woody Code Snippets did not activate the snippet.' );
		}

		return $this->to_normal( $after );
	}

	public function deactivate( $id ) {

		$raw = $this->load_ours( $id );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		if ( ! empty( $raw['active'] ) ) {
			$result = $this->ability(
				'woody/set-snippet-state',
				array(
					'snippet_id' => intval( $raw['id'] ),
					'state'      => 'inactive',
				)
			);
			$raw    = $this->load_ours( $id );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			if ( is_wp_error( $result ) || ! empty( $raw['active'] ) ) {
				return new WP_Error( 'deactivation_failed', 'Woody Code Snippets did not deactivate the snippet' . ( is_wp_error( $result ) ? ': ' . wp_strip_all_tags( $result->get_error_message() ) : '.' ) );
			}
		}

		return $this->to_normal( $raw );
	}

	public function delete( $id ) {

		$raw = $this->load_ours( $id );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		if ( ! empty( $raw['active'] ) ) {
			$off = $this->deactivate( $id );
			if ( is_wp_error( $off ) ) {
				return $off;
			}
		}

		// the trash ability never deletes for good; this is what the plugin's own "Delete permanently" does
		if ( ! wp_delete_post( intval( $raw['id'] ), true ) ) {
			return new WP_Error( 'delete_failed', 'WordPress did not delete the snippet.' );
		}

		$this->drop_unused_tag( self::TAGS );

		return true;
	}

	public function get( $id ) {

		$raw = $this->load_ours( $id );

		return is_wp_error( $raw ) ? $raw : $this->to_normal( $raw );
	}

	public function list_ours() {

		if ( is_wp_error( $this->guard() ) ) {
			return array();
		}

		$out  = array();
		$page = 1;

		do {
			$list = $this->ability(
				'woody/list-snippets',
				array(
					'tag'      => HUSKY_AGENT_SNIPPETS::TAG,
					'per_page' => 100,
					'page'     => $page,
				)
			);

			if ( is_wp_error( $list ) || empty( $list['snippets'] ) ) {
				break;
			}

			foreach ( $list['snippets'] as $row ) {
				// the list comes without code
				$one = $this->get( $row['id'] );
				if ( ! is_wp_error( $one ) ) {
					$out[] = $one;
				}
			}

			++$page;
		} while ( $page <= intval( $list['total_pages'] ) && $page <= 5 );

		usort(
			$out,
			static function ( $a, $b ) {
				return intval( $a['id'] ) - intval( $b['id'] );
			}
		);

		return $out;
	}

	public function safe_mode() {

		// The switch is a link with a nonce of one login session. It can be
		// made only for a user who is logged in with a cookie; the connection
		// has no such session, and a link made here would not work for the owner.
		$url = '';

		if ( class_exists( 'WINP_Helper' ) && method_exists( 'WINP_Helper', 'get_safe_mode_url' ) && function_exists( 'wp_get_session_token' ) && '' !== (string) wp_get_session_token() && current_user_can( 'manage_options' ) ) {
			$url = WINP_Helper::get_safe_mode_url( true );
		}

		return array(
			'url'      => $url,
			'constant' => '',
			'who'      => 'A logged-in administrator (capability manage_options). Safe mode works for one hour and only in the browser where it was switched on.',
			'text'     => 'If the site shows "There has been a critical error on this website" after a snippet was added, stay logged in as an administrator and press the "Enable Safe Mode" button on that error screen: all Woody snippets stop running for one hour in that browser, so the snippet can be deactivated; Woody has no wp-config.php switch, so when logging in is impossible, deactivate the Woody Code Snippets plugin itself (for example by renaming the folder wp-content/plugins/insert-php).',
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

	/**
	 * @return array|WP_Error
	 */
	private function ability( $name, $input ) {

		$ability = wp_get_ability( $name );

		if ( ! $ability ) {
			return new WP_Error( 'not_usable', sprintf( 'Woody Code Snippets does not offer "%s" in this request.', $name ) );
		}

		// runs Woody's own permission check and validates the input against its schema
		return $ability->execute( $input );
	}

	/**
	 * @return array|WP_Error the snippet as woody/get-snippet gives it, only when it is ours
	 */
	private function load_ours( $id ) {

		$ok = $this->guard();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$num = is_scalar( $id ) && ctype_digit( (string) $id ) ? intval( $id ) : 0;

		// Woody records the last error of a snippet from the page that failed,
		// in another request: what this request remembers of the post is dropped.
		if ( $num > 0 ) {
			clean_post_cache( $num );
		}

		$post = $num > 0 ? get_post( $num ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return $this->not_found( $id );
		}

		$raw = $this->ability( 'woody/get-snippet', array( 'snippet_id' => $num ) );

		if ( is_wp_error( $raw ) ) {
			return new WP_Error( 'read_failed', 'Woody Code Snippets did not give the snippet out: ' . wp_strip_all_tags( $raw->get_error_message() ) );
		}

		if ( ! $this->has_mark( isset( $raw['tags'] ) ? $raw['tags'] : array() ) ) {
			return $this->not_ours( $id );
		}

		return $raw;
	}

	private function has_generated_line( $code ) {
		return 0 === strpos( $code, self::LINE_FRONT . "\n" ) || 0 === strpos( $code, self::LINE_ADMIN . "\n" );
	}

	/**
	 * @return array type, scope, code and, for HTML, location as the ability takes them
	 */
	private function to_storage( $type, $where, $code ) {

		if ( 'php' === $type ) {
			$first = array(
				'front'      => self::LINE_FRONT . "\n",
				'admin'      => self::LINE_ADMIN . "\n",
				'everywhere' => '',
			);
			return array(
				'type'  => 'php',
				'scope' => 'everywhere',
				'code'  => $first[ $where ] . $code,
			);
		}

		if ( 'admin' === $where ) {
			return array(
				'type'  => 'php',
				'scope' => 'everywhere',
				'code'  => $this->wrap_for_admin( $code, $type ),
			);
		}

		// never Woody's own css/js types: they write a file even with "inline" linking
		return array(
			'type'     => 'html',
			'scope'    => 'auto',
			'location' => 'css' === $type ? 'header' : 'footer',
			'code'     => $this->wrap_tag( $code, $type ),
		);
	}

	private function to_normal( $raw ) {

		$type   = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		$scope  = isset( $raw['scope'] ) ? (string) $raw['scope'] : '';
		$code   = isset( $raw['code'] ) ? (string) $raw['code'] : '';
		$where  = 'auto' === $scope && ! empty( $raw['location'] ) ? (string) $raw['location'] : $scope;
		$offset = 0;

		if ( 'php' === $type && 'everywhere' === $scope ) {
			$inner = $this->unwrap_for_admin( $code );
			if ( $inner ) {
				$type  = $inner['type'];
				$code  = $inner['code'];
				$where = 'admin';
			} elseif ( 0 === strpos( $code, self::LINE_FRONT . "\n" ) ) {
				$code   = substr( $code, strlen( self::LINE_FRONT ) + 1 );
				$where  = 'front';
				$offset = 1;
			} elseif ( 0 === strpos( $code, self::LINE_ADMIN . "\n" ) ) {
				$code   = substr( $code, strlen( self::LINE_ADMIN ) + 1 );
				$where  = 'admin';
				$offset = 1;
			}
		} elseif ( 'html' === $type && 'auto' === $scope ) {
			$inner = $this->unwrap_tag( $code );
			if ( $inner && ( ( 'css' === $inner['type'] && 'header' === $where ) || ( 'js' === $inner['type'] && 'footer' === $where ) ) ) {
				$type  = $inner['type'];
				$code  = $inner['code'];
				$where = 'front';
			}
		}

		$last = '';

		// an error recorded before the code was changed says nothing about the code as it is now
		if ( ! empty( $raw['last_error'] ) && is_array( $raw['last_error'] ) && ! empty( $raw['last_error']['message'] ) && empty( $raw['last_error']['stale'] ) ) {
			$line = isset( $raw['last_error']['line'] ) ? intval( $raw['last_error']['line'] ) - $offset : 0;
			$last = wp_strip_all_tags( (string) $raw['last_error']['message'] ) . ( $line > 0 ? ' (line ' . $line . ( $offset ? ' of the code without the generated first line' : '' ) . ')' : '' );
		}

		return $this->normalized(
			array(
				'id'           => $raw['id'],
				'title'        => isset( $raw['title'] ) ? $raw['title'] : '',
				'type'         => $type,
				'where'        => $where,
				'code'         => $code,
				'active'       => ! empty( $raw['active'] ),
				'note'         => isset( $raw['description'] ) ? $raw['description'] : '',
				'modified_gmt' => isset( $raw['modified_gmt'] ) ? $raw['modified_gmt'] : '',
				'last_error'   => $last,
				'edit_url'     => admin_url( 'post.php?post=' . intval( $raw['id'] ) . '&action=edit' ),
				'ours'         => true,
			)
		);
	}
}

/**
 * The snippets layer as the connection uses it: which plugin is there, the
 * mark of our snippets, the check of the code, the check of the site.
 */
final class HUSKY_AGENT_SNIPPETS {

	// the mark of a snippet created by the connection: a tag in the snippets plugin
	const TAG = 'husky-admin-channel';

	// what the owner sees in the list of his snippets plugin
	const TITLE_PREFIX = 'Claude: ';

	const TITLE_LENGTH = 60;

	private static $adapters = null;

	/**
	 * @return HUSKY_AGENT_SNIPPET_ADAPTER[] key => adapter, in the order they are tried
	 */
	public static function adapters() {

		if ( null === self::$adapters ) {

			$list = array(
				'code-snippets' => new HUSKY_AGENT_SNIPPET_ADAPTER_CODE_SNIPPETS(),
				'wpcode'        => new HUSKY_AGENT_SNIPPET_ADAPTER_WPCODE(),
				'woody'         => new HUSKY_AGENT_SNIPPET_ADAPTER_WOODY(),
			);

			// a fourth snippets plugin is one class and this filter
			$list = apply_filters( 'woof_agent_snippet_adapters', $list );

			self::$adapters = array();

			foreach ( (array) $list as $key => $adapter ) {
				if ( $adapter instanceof HUSKY_AGENT_SNIPPET_ADAPTER ) {
					self::$adapters[ (string) $key ] = $adapter;
				}
			}
		}

		return self::$adapters;
	}

	/**
	 * @return HUSKY_AGENT_SNIPPET_ADAPTER|null the adapter of the first snippets plugin active on the site
	 */
	public static function active() {

		foreach ( self::adapters() as $adapter ) {
			$d = $adapter->detect();
			if ( ! empty( $d['active'] ) ) {
				return $adapter;
			}
		}

		return null;
	}

	/**
	 * What the agent is told about adding code on this site.
	 */
	public static function describe() {

		$adapter = self::active();

		if ( ! $adapter ) {

			$recommended = array();

			foreach ( self::adapters() as $a ) {
				$safe          = $a->safe_mode();
				$recommended[] = array(
					'name'      => $a->name(),
					'slug'      => $a->slug(),
					'safe_mode' => $safe['text'],
				);
			}

			return array(
				'plugin'      => '',
				'key'         => '',
				'version'     => '',
				'supported'   => false,
				'blockers'    => array(),
				'notes'       => array(),
				'supports'    => array(),
				'recommended' => $recommended,
				'note'        => 'No supported code snippets plugin is active on this site, so the connection cannot add code: it never writes code to files, only snippets of a snippets plugin the owner installed and activated himself.',
			);
		}

		$d     = $adapter->detect();
		$notes = $d['notes'];
		$also  = array();

		foreach ( self::adapters() as $a ) {
			if ( $a !== $adapter ) {
				$other = $a->detect();
				if ( ! empty( $other['active'] ) ) {
					$also[] = $a->name();
				}
			}
		}

		if ( $also ) {
			$notes[] = sprintf( 'Also active: %1$s. The connection works only with %2$s.', implode( ', ', $also ), $adapter->name() );
		}

		return array(
			'plugin'      => $adapter->name(),
			'key'         => $adapter->key(),
			'version'     => $d['version'],
			'supported'   => $d['usable'],
			'blockers'    => $d['blockers'],
			'notes'       => $notes,
			'supports'    => $d['usable'] ? $adapter->supports() : array(),
			'recommended' => array(),
			'note'        => $d['usable']
				? sprintf( 'Code is added as snippets of %s: created inactive, checked, then activated as a separate step, and only snippets created by this connection are touched.', $adapter->name() )
				: sprintf( '%s is active, but the connection cannot add code through it until the blockers are removed.', $adapter->name() ),
		);
	}

	/**
	 * The title of our snippet in the owner's plugin: the prefix and a short
	 * plain description.
	 *
	 * @return string '' when nothing is left of the description
	 */
	public static function title( $description ) {

		$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $description ) ) );

		if ( 0 === stripos( $text, trim( self::TITLE_PREFIX ) ) ) {
			$text = trim( substr( $text, strlen( trim( self::TITLE_PREFIX ) ) ) );
		}

		if ( '' === $text ) {
			return '';
		}

		return self::TITLE_PREFIX . trim( mb_substr( $text, 0, self::TITLE_LENGTH ) );
	}

	/**
	 * The code as the snippets plugins store it: a PHP body without the
	 * opening tag (one leading "<?php" and one trailing "?>" are taken off),
	 * unix line ends, no blank lines around.
	 */
	public static function normalize_code( $code, $type ) {

		$code = str_replace( array( "\r\n", "\r" ), "\n", (string) $code );

		if ( 0 === strpos( $code, "\xEF\xBB\xBF" ) ) {
			$code = substr( $code, 3 );
		}

		if ( 'php' === $type ) {
			$code = (string) preg_replace( '/\A\s*<\?php(?=\s|\z)/i', '', $code, 1 );
			$code = (string) preg_replace( '/\?>\s*\z/', '', $code, 1 );
		}

		// blank lines only: the indentation of the first line belongs to the code
		$code = (string) preg_replace( '/\A(?:[ \t]*\n)+/', '', $code );

		return rtrim( $code );
	}

	/**
	 * Checks code without running anything.
	 *
	 * PHP is parsed (never executed) and must be a plain body: no PHP tags
	 * and no HTML between them, because the plugins store and run it as PHP
	 * from the first character. CSS and JS must not close their own element
	 * or carry a PHP tag.
	 *
	 * @return array ok (bool), message, line (0 when unknown)
	 */
	public static function lint( $code, $type ) {

		$type = (string) $type;

		if ( ! in_array( $type, array( 'php', 'css', 'js' ), true ) ) {
			return self::linted( false, 'Unknown snippet type: it must be php, css or js.', 0 );
		}

		$code = self::normalize_code( $code, $type );

		if ( '' === $code ) {
			return self::linted( false, 'The snippet is empty.', 0 );
		}

		if ( 'php' !== $type ) {

			$closing = 'css' === $type ? '</style' : '</script';
			$at      = stripos( $code, $closing );

			if ( false !== $at ) {
				return self::linted( false, sprintf( 'The %1$s must not contain "%2$s": it would end the element the snippet is printed in. Give only the %1$s itself, without the HTML element around it.', strtoupper( $type ), $closing ), self::line_at( $code, $at ) );
			}

			if ( preg_match( '/<\?(?:php|=)/i', $code, $m, PREG_OFFSET_CAPTURE ) ) {
				return self::linted( false, sprintf( 'The %s must not contain a PHP tag: it is printed as it is and PHP inside it does not run.', strtoupper( $type ) ), self::line_at( $code, $m[0][1] ) );
			}

			return self::linted( true, '', 0 );
		}

		if ( ! function_exists( 'token_get_all' ) || ! defined( 'TOKEN_PARSE' ) ) {
			return self::linted( false, 'PHP on this server has no tokenizer extension, so the code cannot be checked without running it; PHP snippets are refused.', 0 );
		}

		$tags = 'The code must be plain PHP without "<?php", "<?" or "?>" tags and without HTML between them: the snippets plugin stores the body without the opening tag.';

		if ( preg_match( '/\A\s*<\?/', $code ) ) {
			return self::linted( false, $tags, 1 );
		}

		try {
			// parsed, never run; our "<?php" line shifts every line number by one
			$tokens = token_get_all( "<?php\n" . $code, TOKEN_PARSE );
		} catch ( ParseError $e ) {
			return self::linted( false, 'PHP syntax error: ' . $e->getMessage(), max( 1, $e->getLine() - 1 ) );
		} catch ( Error $e ) {
			return self::linted( false, 'PHP cannot compile the code: ' . $e->getMessage(), max( 1, $e->getLine() - 1 ) );
		}

		foreach ( $tokens as $i => $token ) {
			if ( $i > 0 && is_array( $token ) && in_array( $token[0], array( T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML ), true ) ) {
				return self::linted( false, $tags, max( 1, $token[2] - 1 ) );
			}
		}

		return self::linted( true, '', 0 );
	}

	/**
	 * Functions and classes the code declares at its top level that exist
	 * on the site already, or twice in the code itself. Such a declaration
	 * is a fatal error no try/catch stops, and two of the three plugins run
	 * the code inside our request while activating it. Runs nothing.
	 *
	 * @return array ok (bool), message, line
	 */
	public static function name_conflicts( $code ) {

		if ( ! function_exists( 'token_get_all' ) ) {
			return self::linted( true, '', 0 );
		}

		$tokens    = token_get_all( "<?php\n" . self::normalize_code( $code, 'php' ) );
		$count     = count( $tokens );
		$depth     = 0;
		$namespace = '';
		$seen      = array();
		$classes   = array( T_CLASS, T_INTERFACE, T_TRAIT );
		$skip      = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		$prev      = null;

		if ( defined( 'T_ENUM' ) ) {
			$classes[] = constant( 'T_ENUM' );
		}

		for ( $i = 0; $i < $count; $i++ ) {

			$token = $tokens[ $i ];

			if ( ! is_array( $token ) ) {
				if ( '{' === $token ) {
					++$depth;
				} elseif ( '}' === $token ) {
					--$depth;
				}
				$prev = $token;
				continue;
			}

			// "{$a}" and "${a}" inside a string open with their own token and close with a plain brace
			if ( T_CURLY_OPEN === $token[0] || T_DOLLAR_OPEN_CURLY_BRACES === $token[0] ) {
				++$depth;
				$prev = $token[0];
				continue;
			}

			if ( in_array( $token[0], $skip, true ) ) {
				continue;
			}

			$is_function = T_FUNCTION === $token[0] && T_USE !== $prev;
			$is_class    = in_array( $token[0], $classes, true ) && T_DOUBLE_COLON !== $prev && T_NEW !== $prev;

			if ( 0 === $depth && ( $is_function || $is_class || T_NAMESPACE === $token[0] ) ) {

				// the next token that says something
				$j = $i + 1;
				while ( $j < $count && ( '&' === $tokens[ $j ] || ( is_array( $tokens[ $j ] ) && ( in_array( $tokens[ $j ][0], $skip, true ) || '&' === $tokens[ $j ][1] ) ) ) ) {
					++$j;
				}
				$next = $j < $count ? $tokens[ $j ] : null;

				if ( T_NAMESPACE === $token[0] ) {
					// "namespace A\B;" names what follows; in "namespace A { }" the declarations sit one level deeper and are not looked at
					$name = '';
					while ( $j < $count && is_array( $tokens[ $j ] ) && ! in_array( $tokens[ $j ][0], $skip, true ) ) {
						$name .= $tokens[ $j ][1];
						++$j;
					}
					while ( $j < $count && is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], $skip, true ) ) {
						++$j;
					}
					if ( $j < $count && ';' === $tokens[ $j ] ) {
						$namespace = trim( $name, '\\' );
					}
				} elseif ( is_array( $next ) && T_STRING === $next[0] ) {

					$kind = $is_function ? 'function' : 'class';
					$name = ( '' !== $namespace ? $namespace . '\\' : '' ) . $next[1];
					$key  = $kind . ':' . strtolower( $name );
					$line = max( 1, $next[2] - 1 );

					if ( isset( $seen[ $key ] ) ) {
						return self::linted( false, sprintf( 'The code declares the %1$s %2$s twice, which is a fatal PHP error.', $kind, $name ), $line );
					}

					$seen[ $key ] = true;

					$exists = $is_function ? function_exists( $name ) : ( class_exists( $name, false ) || interface_exists( $name, false ) || trait_exists( $name, false ) );

					if ( $exists ) {
						return self::linted(
							false,
							$is_function
								? sprintf( 'The code declares the function %1$s, and a function with this name exists on this site already: activating the snippet would be a fatal PHP error. Rename the function or wrap the declaration in if ( ! function_exists( \'%1$s\' ) ) { ... }.', $name )
								: sprintf( 'The code declares %1$s, and a class with this name exists on this site already: activating the snippet would be a fatal PHP error. Rename it or wrap the declaration in if ( ! class_exists( \'%1$s\' ) ) { ... }.', $name ),
							$line
						);
					}
				}
			}

			$prev = $token[0];
		}

		return self::linted( true, '', 0 );
	}

	/**
	 * Asks the site for its own pages after an activation, as a visitor.
	 *
	 * None of the snippets plugins protects the storefront from a snippet
	 * that fails when it runs, so this is the only way to notice: the home
	 * page, the shop page and one admin-ajax call must answer, must not be
	 * the WordPress error screen and (pages) must not be cut off half way.
	 *
	 * @param array|null $before a result of this method taken before the change: a problem that was
	 *                           there already with the same status is reported but not blamed on the change
	 * @return array ok (bool), checked (array of url, status, problem), note
	 */
	public static function site_check( $before = null ) {

		$targets = array(
			array(
				'url'  => home_url( '/' ),
				'page' => true,
			),
		);

		if ( function_exists( 'wc_get_page_id' ) && function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( 'shop' ) > 0 ) {
			$shop = (string) wc_get_page_permalink( 'shop' );
			if ( '' !== $shop && untrailingslashit( $shop ) !== untrailingslashit( home_url( '/' ) ) ) {
				$targets[] = array(
					'url'  => $shop,
					'page' => true,
				);
			}
		}

		// answers 200 to a visitor (400 on some sites); a broken site answers 500 here too
		$targets[] = array(
			'url'  => admin_url( 'admin-ajax.php?action=heartbeat' ),
			'page' => false,
		);

		$known = array();

		if ( is_array( $before ) && ! empty( $before['checked'] ) && is_array( $before['checked'] ) ) {
			foreach ( $before['checked'] as $row ) {
				if ( is_array( $row ) && isset( $row['url'], $row['status'], $row['problem'] ) && '' !== $row['problem'] ) {
					$known[ $row['url'] ] = intval( $row['status'] );
				}
			}
		}

		$checked = array();
		$ok      = true;
		$old     = 0;

		foreach ( $targets as $target ) {

			$response = wp_remote_get(
				// a new address every time, so no page cache answers instead of the site
				add_query_arg( 'husky-snippet-check', time() . wp_rand( 100, 999 ), $target['url'] ),
				array(
					'timeout'     => 15,
					'redirection' => 3,
					// the site asks itself: a certificate made for the public name need not match
					'sslverify'   => false,
					'cookies'     => array(),
					'headers'     => array(
						'Cache-Control' => 'no-cache',
						'Pragma'        => 'no-cache',
					),
				)
			);

			$status  = 0;
			$problem = '';

			if ( is_wp_error( $response ) ) {
				$problem = 'No answer: ' . $response->get_error_message();
			} else {
				$status  = intval( wp_remote_retrieve_response_code( $response ) );
				$problem = self::page_problem( $status, (string) wp_remote_retrieve_body( $response ), (string) wp_remote_retrieve_header( $response, 'content-type' ), $target['page'] );
			}

			$row = array(
				'url'     => $target['url'],
				'status'  => $status,
				'problem' => $problem,
			);

			if ( '' !== $problem ) {
				if ( isset( $known[ $target['url'] ] ) && $known[ $target['url'] ] === $status ) {
					$row['before'] = true;
					++$old;
				} else {
					$ok = false;
				}
			}

			$checked[] = $row;
		}

		$note = '';

		if ( $old > 0 ) {
			$note = 'Problems marked "before" were there before the change and are not counted against it.';
			if ( count( $checked ) === $old ) {
				$note = 'Every address had the same problem before the change, so this check cannot tell whether the change broke anything.';
			}
		}

		return array(
			'ok'      => $ok,
			'checked' => $checked,
			'note'    => $note,
		);
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

	private static function linted( $ok, $message, $line ) {
		return array(
			'ok'      => (bool) $ok,
			'message' => (string) $message,
			'line'    => intval( $line ),
		);
	}

	private static function line_at( $code, $offset ) {
		return substr_count( substr( $code, 0, intval( $offset ) ), "\n" ) + 1;
	}

	/**
	 * @return string '' when the answer looks healthy
	 */
	private static function page_problem( $status, $body, $content_type, $is_page ) {

		if ( $status >= 500 ) {
			return 'HTTP ' . $status . ': the site answers with a server error.';
		}

		// the WordPress error screen: its text (English and the site language) or its markup
		$critical = 'There has been a critical error on this website';
		$local    = (string) __( 'There has been a critical error on this website.' );

		if ( false !== strpos( $body, $critical ) || ( '' !== $local && false !== strpos( $body, $local ) ) || ( false !== strpos( $body, 'id="error-page"' ) && false !== strpos( $body, 'wp-die-message' ) ) ) {
			return 'The answer is the WordPress "critical error" screen.';
		}

		if ( ! $is_page ) {
			return '';
		}

		// what PHP prints itself where errors are shown on screen
		if ( preg_match( '/<b>(?:Fatal error|Parse error)<\/b>:/', $body ) ) {
			return 'The page contains a PHP fatal error message.';
		}

		// a fatal error inside a hooked function after the output began: status 200, page ends half way
		if ( false !== stripos( $content_type, 'text/html' ) && false !== stripos( $body, '<html' ) && false === stripos( $body, '</html>' ) ) {
			return 'The page is cut off: it has no closing </html>, as after a PHP error in the middle of the output.';
		}

		return '';
	}
}
