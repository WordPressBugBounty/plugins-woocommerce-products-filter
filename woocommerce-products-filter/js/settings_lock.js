/* HUSKY settings page: notices that the settings were changed somewhere else.
   The server refuses to save an outdated page whatever this script does; the script only
   makes it visible early: the panels fold, the save buttons go, a message offers a reload. */
var woof_settings_lock = ( function ( $ ) {
	'use strict';

	var cfg = window.woof_settings_lock_data || null;
	var stale = false;

	function page_revision() {
		return parseInt( $( '#husky_settings_revision' ).val(), 10 ) || 0;
	}

	function agent_line( text ) {
		var $line = $( '#woof_settings_agent_line' );
		if ( text && ! stale ) {
			$line.text( text ).show();
		} else {
			$line.hide();
		}
	}

	function lock( message ) {
		if ( stale ) {
			return;
		}
		stale = true;

		// the panels fold and cannot be used
		$( '#tabs.woof-tabs' ).css( { 'max-height': '0', overflow: 'hidden', opacity: 0.35, 'pointer-events': 'none' } ).attr( 'aria-hidden', 'true' );
		// no save button is left on the page
		$( '#mainform' ).find( 'input[name=save], button[name=save], .woocommerce-save-button, p.submit' ).hide();
		$( '#woof_settings_agent_line' ).hide();

		var $box = $( '#woof_settings_lock_notice' ).empty();
		$box.append( $( '<span/>' ).text( message + ' ' ) );
		$box.append(
			$( '<button type="button" class="button button-primary"/>' ).text( cfg.reload ).on( 'click', function () {
				window.location.reload();
			} )
		);
		$box.show();
		window.scrollTo( 0, 0 );
	}

	function take( state ) {
		if ( ! state ) {
			return;
		}
		if ( parseInt( state.n, 10 ) > page_revision() ) {
			lock( state.message );
		} else {
			agent_line( state.agent );
		}
	}

	function ask( done ) {
		if ( ! cfg || stale ) {
			if ( done ) {
				done();
			}
			return;
		}
		$.post( cfg.ajax, { action: 'woof_settings_revision', nonce: cfg.nonce } ).done( function ( res ) {
			if ( res && res.success ) {
				take( res.data );
			}
		} ).always( function () {
			if ( done ) {
				done();
			}
		} );
	}

	if ( cfg ) {
		$( function () {
			agent_line( cfg.state.agent );

			// a page left open learns it on the WordPress Heartbeat
			$( document ).on( 'heartbeat-send', function ( e, data ) {
				data.husky_settings_revision = page_revision();
			} );
			$( document ).on( 'heartbeat-tick', function ( e, data ) {
				if ( data && data.husky_settings_revision ) {
					take( data.husky_settings_revision );
				}
			} );

			// ... and at once when the tab gets the attention back
			document.addEventListener( 'visibilitychange', function () {
				if ( ! document.hidden ) {
					ask();
				}
			} );
			$( window ).on( 'focus', function () {
				ask();
			} );
		} );
	}

	return {
		// the answer of the save request: true when the server refused an outdated page
		is_stale_answer: function ( response ) {
			var data = response;
			if ( typeof response === 'string' ) {
				try {
					data = JSON.parse( response );
				} catch ( e ) {
					return false;
				}
			}
			if ( data && data.husky_stale ) {
				lock( data.message );
				return true;
			}
			return false;
		},
		is_stale: function () {
			return stale;
		},
		check: ask
	};
} )( jQuery );
