/* HUSKY settings, MCP Server tab: the "Agent connection for the shop administrator" block.
   The switch, the link and the close button work at once, outside of the settings form. */
( function ( $ ) {
	'use strict';

	var cfg = window.woof_agent_admin;

	if ( ! cfg || ! $( '#woof_agent_block' ).length ) {
		return;
	}

	var $err = $( '#woof_agent_error' );

	function call( action, data, done ) {
		$err.hide();
		$.post( cfg.ajax, $.extend( { action: 'woof_agent_' + action, nonce: cfg.nonce }, data || {} ) )
			.done( function ( res ) {
				if ( res && res.success ) {
					render( res.data );
					if ( done ) {
						done( res.data );
					}
				} else {
					fail( res && res.data && res.data.message );
				}
			} )
			.fail( function ( xhr ) {
				var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
				fail( msg );
			} );
	}

	function fail( msg ) {
		$err.text( msg || cfg.failed ).show();
		// the switch shows what the server really has
		call_state_quiet();
	}

	function call_state_quiet() {
		$.post( cfg.ajax, { action: 'woof_agent_state', nonce: cfg.nonce } ).done( function ( res ) {
			if ( res && res.success ) {
				render( res.data );
			}
		} );
	}

	function render( state ) {
		cfg.state = state;
		$( '#husky_agent_enabled' ).prop( 'checked', !! state.enabled );
		$( '#woof_agent_on' ).toggle( !! ( state.enabled && state.secure ) );
		$( '#woof_agent_line' ).text( state.line );
		$( '#woof_agent_close' ).toggle( !! state.can_close );
		if ( ! state.can_close ) {
			hide_link();
		}
		// permission for code snippets: only while a connection is open
		$( '#woof_agent_snippets' ).toggle( !! state.can_close );
		// green while code is allowed, red while it is not
		$( '#woof_agent_snippets_line' ).text( state.snippets_line || '' ).toggleClass( 'woof-agent-yes', !! state.snippets ).toggleClass( 'woof-agent-no', ! state.snippets );
		$( '#woof_agent_snippets_allow' ).toggle( ! state.snippets );
		$( '#woof_agent_snippets_revoke' ).toggle( !! state.snippets );
		if ( state.log ) {
			render_log( state.log );
		}
		$( document ).trigger( 'woof_agent_state', [ state ] );
	}

	function render_log( rows ) {
		var $box = $( '#woof_agent_log' ).empty();
		if ( ! rows.length ) {
			$box.append( $( '<p/>' ).css( 'padding', '8px 10px' ).text( cfg.empty ) );
			return;
		}
		var $table = $( '<table class="widefat striped"/>' ), $head = $( '<tr/>' );
		$.each( cfg.cols, function ( i, c ) {
			$head.append( $( '<th/>' ).text( c ) );
		} );
		$table.append( $( '<thead/>' ).append( $head ) );
		var $body = $( '<tbody/>' );
		$.each( rows, function ( i, r ) {
			$body.append(
				$( '<tr/>' )
					.append( $( '<td class="woof-agent-time"/>' ).text( r.time ) )
					.append( $( '<td/>' ).text( r.tool ) )
					.append( $( '<td/>' ).text( r.outcome ) )
					.append( $( '<td/>' ).text( r.summary ) )
			);
		} );
		$box.append( $table.append( $body ) );
	}

	function hide_link() {
		// the secret leaves the page as well
		$( '#woof_agent_chat_url, #woof_agent_cc_cmd' ).val( '' );
		$( '#woof_agent_link' ).hide();
	}

	$( '#husky_agent_enabled' ).on( 'change', function () {
		call( 'toggle', { enabled: this.checked ? 1 : 0 } );
	} );

	$( '#woof_agent_create' ).on( 'click', function () {
		call( 'create', {}, function ( data ) {
			if ( data.link ) {
				$( '#woof_agent_chat_url' ).val( data.link.chat_url );
				$( '#woof_agent_cc_cmd' ).val( data.link.claude_code );
				$( '#woof_agent_link' ).show();
			}
		} );
	} );

	$( '#woof_agent_close' ).on( 'click', function () {
		call( 'close' );
	} );

	$( '#woof_agent_snippets_allow' ).on( 'click', function () {
		call( 'snippets', { allow: 1 } );
	} );

	$( '#woof_agent_snippets_revoke' ).on( 'click', function () {
		call( 'snippets', { allow: 0 } );
	} );

	$( '#woof_agent_link_hide' ).on( 'click', function ( e ) {
		e.preventDefault();
		hide_link();
	} );

	$( '#woof_agent_log_toggle' ).on( 'click', function ( e ) {
		e.preventDefault();
		var $row = $( '#woof_agent_log_row' );
		if ( $row.is( ':visible' ) ) {
			$row.hide();
		} else {
			$row.show();
			call( 'state' );
		}
	} );

	$( '#woof_agent_block' ).on( 'click', '.woof-agent-copy', function () {
		var $b = $( this ), f = document.getElementById( $b.data( 'target' ) ), t = $b.text();
		f.select();
		( navigator.clipboard ? navigator.clipboard.writeText( f.value ) : Promise.reject() )[ 'catch' ]( function () {
			document.execCommand( 'copy' );
		} ).then( function () {
			$b.text( cfg.copied );
			setTimeout( function () {
				$b.text( t );
			}, 1500 );
		} );
	} );

	// keep the status line fresh while the page is open and visible
	setInterval( function () {
		if ( ! document.hidden && cfg.state && cfg.state.enabled ) {
			call_state_quiet();
		}
	}, 60000 );

	window.woof_agent_call = call;
} )( jQuery );
