/**
 * Contributor Résumé — Stats screen.
 *
 * «Collect now», the progress of a running collection or quick look, the
 * keywords box and the remembered view. Every progress request also moves the
 * work forward on the server, so it finishes while this screen is open even
 * where WP-Cron is slow.
 *
 * Builds no HTML: server data only ever lands in textContent and in the
 * value/max of the <progress> element. The keyword chips are drawn by core's
 * tags box (wp-admin/js/tags-box.js), which uses .text() for them.
 */
( function () {
	'use strict';

	var cfg = window.cresumeStats || {};
	var i18n = cfg.i18n || {};

	/**
	 * Remember the period, type and sorting of this view in a cookie, so the
	 * screen opens the same way next time; «Reset view» forgets them. The
	 * server reads the cookie back through allowlists.
	 */
	function initPrefs() {
		var wrap = document.querySelector( '.cresume-stats-wrap[data-prefs]' );
		var cookie = cfg.cookie || {};

		if ( ! cookie.name ) {
			return;
		}

		function write( value, maxAge ) {
			document.cookie = cookie.name + '=' + encodeURIComponent( value ) +
				'; path=' + ( cookie.path || '/' ) +
				'; max-age=' + maxAge +
				'; SameSite=Lax' +
				( 'https:' === window.location.protocol ? '; Secure' : '' );
		}

		if ( wrap ) {
			write( wrap.getAttribute( 'data-prefs' ), 31536000 );
		}

		Array.prototype.forEach.call( document.querySelectorAll( '.cresume-stats-reset' ), function ( link ) {
			link.addEventListener( 'click', function () {
				write( '', 0 );
			} );
		} );
	}

	/**
	 * Keywords box: core's tags box, with the plugin's tags as suggestions.
	 */
	function initKeywordBox() {
		var form = document.querySelector( '.cresume-stats-kwbox' );
		var $ = window.jQuery;
		var box;

		if ( ! form || ! window.tagBox || ! $ ) {
			return;
		}

		box = $( '#' + form.getAttribute( 'data-tagsdiv' ) );
		window.tagBox.init();

		// tags-suggest would ask core for a taxonomy that does not exist here.
		box.find( 'input.newtag' ).each( function () {
			var input = $( this );

			if ( input.autocomplete && input.autocomplete( 'instance' ) ) {
				input.autocomplete( 'destroy' );
			}
		} );

		// Keep what is typed but not added yet, as core does when a post is saved.
		form.addEventListener( 'submit', function () {
			window.tagBox.flushTags( box, false, 1 );
		} );

		Array.prototype.forEach.call( form.querySelectorAll( '.cresume-stats-suggest' ), function ( suggestion ) {
			suggestion.addEventListener( 'click', function () {
				window.tagBox.flushTags( box, suggestion );
				suggestion.disabled = true;
			} );
		} );
	}

	/**
	 * «Collect now» and the progress line (also of a quick look, which has no
	 * «Collect now» button).
	 */
	function initProgress() {
		var button = document.getElementById( 'cresume-stats-collect' );
		var message = document.getElementById( 'cresume-stats-collect-msg' );
		var progress = document.getElementById( 'cresume-stats-progress' );
		var bar = document.getElementById( 'cresume-stats-bar' );
		var phase = document.getElementById( 'cresume-stats-phase' );
		var wasRunning = false;

		if ( ! cfg.ajaxUrl ) {
			return;
		}

		function say( text ) {
			if ( message ) {
				message.textContent = text || '';
			}
		}

		function enable( on ) {
			if ( button ) {
				button.disabled = ! on;
			}
		}

		function post( action ) {
			var body = new window.FormData();

			body.append( 'action', action );
			body.append( 'nonce', cfg.nonce );

			return window
				.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( response ) {
					return response.json();
				} );
		}

		function render( data ) {
			var total = parseInt( data.phase_total, 10 ) || 0;
			var done = parseInt( data.phase_done, 10 ) || 0;

			if ( progress ) {
				progress.hidden = ! data.running;
			}

			if ( bar ) {
				bar.max = Math.max( 1, total );
				bar.value = Math.min( done, Math.max( 1, total ) );
			}

			if ( phase ) {
				phase.textContent = data.progress_text || '';
			}

			enable( ! data.running );
		}

		function poll() {
			post( 'cresume_stats_status' )
				.then( function ( response ) {
					if ( ! response || ! response.success ) {
						say( i18n.failed );
						enable( true );
						return;
					}

					render( response.data );

					if ( response.data.running ) {
						wasRunning = true;
						window.setTimeout( poll, 3000 );
					} else if ( wasRunning ) {
						// Reload once so the panel shows the new figures.
						say( i18n.done );
						window.location.reload();
					}
				} )
				.catch( function () {
					window.setTimeout( poll, 10000 );
				} );
		}

		if ( button ) {
			button.addEventListener( 'click', function () {
				enable( false );
				say( i18n.starting );

				post( 'cresume_stats_collect' )
					.then( function ( response ) {
						if ( ! response || ! response.success ) {
							say( i18n.failed );
							enable( true );
							return;
						}

						say( response.data.message );
						render( response.data );

						if ( response.data.running ) {
							wasRunning = true;
							window.setTimeout( poll, 1500 );
						}
					} )
					.catch( function () {
						say( i18n.failed );
						enable( true );
					} );
			} );
		}

		// Work already running when the screen opens: follow it.
		if ( cfg.running ) {
			wasRunning = true;
			poll();
		}
	}

	initPrefs();
	initKeywordBox();
	initProgress();
}() );
