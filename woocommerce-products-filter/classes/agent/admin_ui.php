<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}

/**
 * "Agent connection for the shop administrator": the second sub-tab
 * ("Administrator agent") of the MCP Server tab of the HUSKY settings, next
 * to the sub-tab of the shop (public) server.
 *
 * Nothing here is part of the settings form: the switch, the link and the
 * close button work at once through their own requests, each checked for a
 * nonce and for the administrator right. The secret is shown one time, in
 * the answer to "Create connection link", and is not stored anywhere in a
 * readable form.
 */
final class HUSKY_AGENT_ADMIN_UI {

	const NONCE = 'woof_agent_admin';

	public static function init() {
		add_action( 'woof_mcp_tab_agent', array( __CLASS__, 'render_block' ) );
		foreach ( array( 'toggle', 'create', 'close', 'state', 'snippets' ) as $action ) {
			add_action( 'wp_ajax_woof_agent_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Only an administrator switches the channel and creates connections.
	 */
	public static function user_can_manage() {
		return current_user_can( HUSKY_AGENT::CAP_CREATE ) && current_user_can( HUSKY_AGENT::CAP_TOOLS );
	}

	private static function guard() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! self::user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Only an administrator can manage the agent connection.', 'woocommerce-products-filter' ) ), 403 );
		}
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// state for the block

	/**
	 * What the block shows: switch, connection line, latest log rows.
	 */
	public static function state( $with_log = false ) {

		$on = 1 === intval( get_option( HUSKY_AGENT::OPT_ENABLED, 0 ) );
		$c  = HUSKY_AGENT_CONNECTION::get();

		$state = array(
			'enabled'    => $on,
			'secure'     => HUSKY_AGENT::is_secure_site(),
			'connection' => 'none',
			'line'       => __( 'Not connected', 'woocommerce-products-filter' ),
			'can_close'  => false,
			'flags'      => array(),
		);

		if ( null !== $c && 'active' === $c['status'] ) {

			$state['can_close'] = true;
			$state['flags']     = array_keys( (array) $c['flags'] );
			$left               = max( 0, HUSKY_AGENT_CONNECTION::expires_at( $c ) - time() );

			if ( empty( $c['last_used'] ) ) {
				$state['connection'] = 'waiting';
				/* translators: %s: minutes */
				$state['line'] = sprintf( __( 'Link created, the agent has not connected yet. The link stays valid for %s min.', 'woocommerce-products-filter' ), number_format_i18n( ceil( $left / 60 ) ) );
			} else {
				$state['connection'] = 'connected';
				/* translators: %s: minutes */
				$state['line'] = sprintf( __( 'Connected, last activity %s min ago', 'woocommerce-products-filter' ), number_format_i18n( floor( ( time() - intval( $c['last_used'] ) ) / 60 ) ) );
			}

			$user = get_userdata( intval( $c['user_id'] ) );
			if ( $user ) {
				/* translators: %s: user login */
				$state['line'] .= ' ' . sprintf( __( '(works as %s)', 'woocommerce-products-filter' ), $user->user_login );
			}
		}

		// code snippets: a separate permission of the open connection, given here by hand
		$state['snippets']       = in_array( 'snippets', $state['flags'], true );
		$state['snippets_line']  = $state['snippets'] ? __( 'Code snippets are allowed for this connection until it is closed.', 'woocommerce-products-filter' ) : __( 'Code snippets are not allowed for this connection.', 'woocommerce-products-filter' );
		$state['snippets_block'] = self::snippets_blocked();

		if ( $with_log ) {
			$state['log'] = self::log_rows();
		}

		return $state;
	}

	/**
	 * Why code snippets cannot be allowed on this site at all; '' when they can.
	 */
	public static function snippets_blocked() {

		if ( ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return __( 'Editing code is forbidden on this site (DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS in wp-config.php), so the agent cannot add code snippets. It will give you the code to paste yourself.', 'woocommerce-products-filter' );
		}

		return '';
	}

	/**
	 * The time format of the site with seconds: several calls of the agent
	 * fall into one minute, and the log has to show their order.
	 */
	private static function time_format() {

		$format = (string) get_option( 'time_format' );

		if ( '' === $format ) {
			return 'H:i:s';
		}

		if ( ! preg_match( '/(?<!\\\\)s/', $format ) ) {
			$format = preg_replace( '/(?<!\\\\)i/', 'i:s', $format, 1 );
		}

		return $format;
	}

	private static function log_rows() {

		$rows = array();

		foreach ( HUSKY_AGENT_LOG::recent( 100 ) as $row ) {
			$rows[] = array(
				'time'    => get_date_from_gmt( $row['created'], get_option( 'date_format' ) . ' ' . self::time_format() ),
				'tool'    => $row['tool'],
				'outcome' => $row['outcome'],
				'summary' => $row['summary'],
			);
		}

		return $rows;
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// requests of the block

	public static function ajax_toggle() {

		self::guard();

		$on = ! empty( $_POST['enabled'] ) && '0' !== $_POST['enabled']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()

		if ( $on && ! HUSKY_AGENT::is_secure_site() ) {
			wp_send_json_error( array( 'message' => __( 'The agent connection needs HTTPS. Switch the site to HTTPS first.', 'woocommerce-products-filter' ) ), 400 );
		}

		if ( $on ) {
			update_option( HUSKY_AGENT::OPT_ENABLED, 1 );
		} else {
			// off means nothing exists: the open connection is closed as well
			HUSKY_AGENT_CONNECTION::close( 'disabled' );
			delete_option( HUSKY_AGENT::OPT_ENABLED );
		}

		wp_send_json_success( self::state( true ) );
	}

	public static function ajax_create() {

		self::guard();

		if ( 1 !== intval( get_option( HUSKY_AGENT::OPT_ENABLED, 0 ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Allow administrator agent connections first.', 'woocommerce-products-filter' ) ), 400 );
		}

		$res = HUSKY_AGENT_CONNECTION::create( get_current_user_id() );

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}

		$secret   = $res['secret'];
		$endpoint = HUSKY_AGENT::endpoint_url();

		$data = self::state( true );
		// the only moment the secret leaves the server
		$data['link'] = array(
			'chat_url'    => HUSKY_AGENT::endpoint_url_with_secret( $secret ),
			'claude_code' => 'claude mcp add --transport http husky-admin ' . $endpoint . ' --header "Authorization: Bearer ' . $secret . '"',
		);

		nocache_headers();
		wp_send_json_success( $data );
	}

	public static function ajax_close() {
		self::guard();
		HUSKY_AGENT_CONNECTION::close( 'admin' );
		wp_send_json_success( self::state( true ) );
	}

	public static function ajax_state() {
		self::guard();
		wp_send_json_success( self::state( true ) );
	}

	/**
	 * "Allow code snippets for this connection": writing code is running code
	 * on the site, so the agent never gets it with the link alone. The owner
	 * presses the button for the connection that is open now; the permission
	 * is kept inside the connection and goes away with it.
	 */
	public static function ajax_snippets() {

		self::guard();

		$allow = ! empty( $_POST['allow'] ) && '0' !== $_POST['allow']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard()

		if ( $allow ) {
			$blocked = self::snippets_blocked();
			if ( '' !== $blocked ) {
				wp_send_json_error( array( 'message' => $blocked ), 400 );
			}
			// the same right WordPress asks for to edit code in the admin
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				wp_send_json_error( array( 'message' => __( 'Your user may not add code to this site.', 'woocommerce-products-filter' ) ), 403 );
			}
		}

		if ( ! HUSKY_AGENT_CONNECTION::set_flag( 'snippets', $allow ) ) {
			wp_send_json_error( array( 'message' => __( 'There is no open connection. Create a connection link first.', 'woocommerce-products-filter' ) ), 400 );
		}

		HUSKY_AGENT_LOG::add( 'settings page', array(), 'ok', $allow ? 'Code snippets allowed for this connection by the administrator.' : 'Permission for code snippets taken back by the administrator.', null );

		wp_send_json_success( self::state( true ) );
	}

	// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	// the block

	public static function render_block() {

		$can   = self::user_can_manage();
		$state = self::state( false );
		$intro = __( 'This is a separate, private channel: your own AI agent (Claude Code, Claude chat or another MCP client) connects through it and sets the filter up for you. It is not related to the shop MCP server on the first tab, which shoppers use to find products. It is off until you switch it on, the link is shown once and stops working by itself.', 'woocommerce-products-filter' );

		if ( $can ) {
			// the version carries the time of the file: a browser never keeps the script of an earlier build
			$script = WOOF_PATH . 'js/agent_admin.js';
			wp_enqueue_script( 'woof-agent-admin', WOOF_LINK . 'js/agent_admin.js', array( 'jquery' ), WOOF_VERSION . '-' . ( is_file( $script ) ? filemtime( $script ) : 0 ), true );
			wp_localize_script(
				'woof-agent-admin',
				'woof_agent_admin',
				array(
					'ajax'   => admin_url( 'admin-ajax.php' ),
					'nonce'  => wp_create_nonce( self::NONCE ),
					'state'  => $state,
					'copied' => __( 'Copied', 'woocommerce-products-filter' ),
					'failed' => __( 'The request failed. Reload the page and try again.', 'woocommerce-products-filter' ),
					'empty'  => __( 'No calls yet.', 'woocommerce-products-filter' ),
					'cols'   => array(
						__( 'Time', 'woocommerce-products-filter' ),
						__( 'Tool', 'woocommerce-products-filter' ),
						__( 'Result', 'woocommerce-products-filter' ),
						__( 'Details', 'woocommerce-products-filter' ),
					),
				)
			);
		}
		?>
		<div class="woof-control-section woof-agent-block" id="woof_agent_block">

			<style>
				#woof_agent_block .woof-agent-table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #c3c4c7;margin:0 0 8px;}
				#woof_agent_block .woof-agent-table td{border:1px solid #dcdcde;padding:12px 14px;vertical-align:middle;text-align:left;}
				#woof_agent_block .woof-agent-table td.woof-agent-act{width:300px;}
				#woof_agent_block .woof-agent-table td.woof-agent-act .button{display:block;width:100%;box-sizing:border-box;margin:0;height:auto;min-height:46px;padding:12px 10px;line-height:1.35;white-space:normal;text-align:center;}
				#woof_agent_block .woof-agent-table td.woof-agent-act #woof_agent_close{margin-top:8px;}
				#woof_agent_block .woof-agent-table td p{margin:0;}
				#woof_agent_block .woof-agent-table td p + p{margin-top:6px;}
				#woof_agent_block .woof-agent-table td.woof-agent-wide{background:#f6f7f7;}
				#woof_agent_block .woof-agent-urlrow{display:flex;gap:8px;margin:4px 0 12px;}
				#woof_agent_block .woof-agent-urlrow input{flex:1 1 auto;font-family:Menlo,Consolas,monospace;font-size:12px;}
				#woof_agent_log td.woof-agent-time{white-space:nowrap;color:#008a20;}
				#woof_agent_block > h5{margin-bottom:15px;}
				#woof_agent_block .woof-agent-yes{color:#008a20;}
				#woof_agent_block .woof-agent-no{color:#b32d2e;}
				@media (max-width:782px){#woof_agent_block .woof-agent-table td{display:block;width:auto !important;}}
			</style>

			<h5><?php esc_html_e( 'Agent connection for the shop administrator', 'woocommerce-products-filter' ); ?></h5>

			<div class="woof-control-container">
				<div class="woof-control" style="width:100%;">

					<?php if ( ! $can ) : ?>

						<p class="description" style="margin:0 0 12px;"><?php echo esc_html( $intro ); ?></p>
						<p><strong><?php echo esc_html( $state['line'] ); ?></strong></p>
						<p class="description"><?php esc_html_e( 'Only an administrator can switch this channel on and create a connection link.', 'woocommerce-products-filter' ); ?></p>

					<?php else : ?>

						<table class="woof-agent-table">

							<tbody>
								<tr>
									<td class="woof-agent-act">
										<label>
											<input type="checkbox" id="husky_agent_enabled" <?php checked( $state['enabled'] ); ?> <?php disabled( ! $state['secure'] ); ?> />
											<?php esc_html_e( 'Allow administrator agent connections', 'woocommerce-products-filter' ); ?>
										</label>
									</td>
									<td>
										<p class="description"><?php echo esc_html( $intro ); ?></p>
										<?php if ( ! $state['secure'] ) : ?>
											<p class="description"><?php esc_html_e( 'The agent connection needs HTTPS: the secret of the link must not travel over a plain connection. Switch the site to HTTPS to use it.', 'woocommerce-products-filter' ); ?></p>
										<?php endif; ?>
									</td>
								</tr>
							</tbody>

							<tbody id="woof_agent_on" <?php echo $state['enabled'] && $state['secure'] ? '' : 'style="display:none;"'; ?>>

								<tr>
									<td class="woof-agent-act">
										<button type="button" class="button button-primary" id="woof_agent_create"><?php esc_html_e( 'Create connection link', 'woocommerce-products-filter' ); ?></button>
										<button type="button" class="button" id="woof_agent_close" <?php echo $state['can_close'] ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Close connection', 'woocommerce-products-filter' ); ?></button>
									</td>
									<td>
										<p><strong id="woof_agent_line"><?php echo esc_html( $state['line'] ); ?></strong></p>
										<p class="description"><?php esc_html_e( 'A new link closes the previous connection.', 'woocommerce-products-filter' ); ?></p>
									</td>
								</tr>

								<tr id="woof_agent_link" style="display:none;">
									<td colspan="2" class="woof-agent-wide">
										<p><strong><?php esc_html_e( 'Copy the link now. After you close this box or reload the page it cannot be shown again.', 'woocommerce-products-filter' ); ?></strong></p>

										<p><?php esc_html_e( 'Claude chat (Customize > Connectors > Add custom connector): paste this address, choose no sign-in.', 'woocommerce-products-filter' ); ?></p>
										<div class="woof-agent-urlrow">
											<input type="text" readonly id="woof_agent_chat_url" onclick="this.select();" />
											<button type="button" class="button woof-agent-copy" data-target="woof_agent_chat_url"><?php esc_html_e( 'Copy', 'woocommerce-products-filter' ); ?></button>
										</div>

										<p><?php esc_html_e( 'Claude Code: run this command in the terminal. The secret goes in a header, not in the address.', 'woocommerce-products-filter' ); ?></p>
										<div class="woof-agent-urlrow">
											<input type="text" readonly id="woof_agent_cc_cmd" onclick="this.select();" />
											<button type="button" class="button woof-agent-copy" data-target="woof_agent_cc_cmd"><?php esc_html_e( 'Copy', 'woocommerce-products-filter' ); ?></button>
										</div>

										<p class="description">
											<?php
											/* translators: 1: minutes of inactivity, 2: hours */
											echo esc_html( sprintf( __( 'Anybody who has this link can change the filter settings of the shop until it stops working: after %1$s minutes without calls, and in any case %2$s hours after it was created. Do not post it anywhere.', 'woocommerce-products-filter' ), number_format_i18n( round( HUSKY_AGENT_CONNECTION::idle_ttl() / 60 ) ), number_format_i18n( round( HUSKY_AGENT_CONNECTION::max_ttl() / 3600 ) ) ) );
											?>
											<a href="#" id="woof_agent_link_hide"><?php esc_html_e( 'Hide the link', 'woocommerce-products-filter' ); ?></a>
										</p>
									</td>
								</tr>

								<tr id="woof_agent_snippets" <?php echo $state['can_close'] ? '' : 'style="display:none;"'; ?>>
									<td class="woof-agent-act">
										<?php if ( '' === $state['snippets_block'] ) : ?>
											<button type="button" class="button" id="woof_agent_snippets_allow" <?php echo $state['snippets'] ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Allow code snippets for this connection', 'woocommerce-products-filter' ); ?></button>
											<button type="button" class="button" id="woof_agent_snippets_revoke" <?php echo $state['snippets'] ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Take the permission back', 'woocommerce-products-filter' ); ?></button>
										<?php endif; ?>
									</td>
									<td>
										<p><strong id="woof_agent_snippets_line" class="<?php echo $state['snippets'] ? 'woof-agent-yes' : 'woof-agent-no'; ?>"><?php echo esc_html( $state['snippets_line'] ); ?></strong></p>
										<?php if ( '' === $state['snippets_block'] ) : ?>
											<p class="description"><?php esc_html_e( 'With this permission the agent can add small pieces of code (PHP, CSS, JS) through your code snippets plugin. It shows you the code first. Allow it only when you asked the agent for something that needs code.', 'woocommerce-products-filter' ); ?></p>
										<?php else : ?>
											<p class="description"><?php echo esc_html( $state['snippets_block'] ); ?></p>
										<?php endif; ?>
									</td>
								</tr>

								<tr>
									<td class="woof-agent-act">
										<button type="button" class="button" id="woof_agent_log_toggle"><?php esc_html_e( 'Activity log', 'woocommerce-products-filter' ); ?></button>
									</td>
									<td>
										<p class="description"><?php esc_html_e( 'Everything the agent did through this channel: each call with its time and result, the latest first.', 'woocommerce-products-filter' ); ?></p>
									</td>
								</tr>

								<tr id="woof_agent_log_row" style="display:none;">
									<td colspan="2" style="padding:0;">
										<div id="woof_agent_log" style="max-height:320px;overflow:auto;"></div>
									</td>
								</tr>

							</tbody>

						</table>

						<?php do_action( 'husky_agent_block_controls', $state ); ?>

						<p class="description" id="woof_agent_error" style="color:#b32d2e;display:none;"></p>

					<?php endif; ?>

				</div>
			</div>
		</div>
		<?php
	}
}
