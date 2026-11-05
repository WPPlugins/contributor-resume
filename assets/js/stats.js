/**
 * Contributor Résumé — Stats screen.
 *
 * «Collect now», the progress of a running collection or quick look, the
 * keywords box, the remembered view, the boxes of one plugin or theme (core's
 * postbox.js), the selector that opens another plugin or theme and the figure
 * shown when hovering a chart. Every progress
 * request also moves the work forward on the server, so it finishes while this
 * screen is open even where WP-Cron is slow.
 *
 * Builds no HTML: server data only ever lands in textContent, in the
 * value/max of the <progress> element and in numeric SVG attributes. The
 * keyword chips are drawn by core's tags box (wp-admin/js/tags-box.js), which
 * uses .text() for them.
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

	/**
	 * Boxes of one plugin or theme: core's postbox.js moves, folds and hides
	 * them, and saves the order per user.
	 */
	function initBoxes() {
		if ( window.postboxes && window.pagenow && document.getElementById( 'cresume-stats-boxes' ) ) {
			window.postboxes.add_postbox_toggles( window.pagenow );
		}
	}

	/**
	 * Figure of the nearest day when the pointer is over a chart. The points
	 * come from PHP as [x, y, label] in view box units, ordered by x.
	 */
	function initChartTips() {
		var svgNS = 'http://www.w3.org/2000/svg';

		Array.prototype.forEach.call( document.querySelectorAll( '.cresume-chart[data-points]' ), function ( figure ) {
			var svg = figure.querySelector( 'svg' );
			var points;
			var guide;
			var dot;
			var tip;

			try {
				points = JSON.parse( figure.getAttribute( 'data-points' ) );
			} catch ( e ) {
				return;
			}

			if ( ! svg || ! svg.getScreenCTM || ! Array.isArray( points ) || ! points.length ) {
				return;
			}

			guide = document.createElementNS( svgNS, 'line' );
			guide.setAttribute( 'class', 'cresume-chart-guide' );
			guide.setAttribute( 'y1', parseFloat( figure.getAttribute( 'data-top' ) ) || 0 );
			guide.setAttribute( 'y2', parseFloat( figure.getAttribute( 'data-bottom' ) ) || 0 );

			dot = document.createElementNS( svgNS, 'circle' );
			dot.setAttribute( 'class', 'cresume-chart-hover' );
			dot.setAttribute( 'r', '4' );

			svg.appendChild( guide );
			svg.appendChild( dot );

			tip = document.createElement( 'div' );
			tip.className = 'cresume-chart-tip';
			figure.appendChild( tip );

			function hide() {
				guide.style.display = 'none';
				dot.style.display = 'none';
				tip.hidden = true;
			}

			function nearest( x ) {
				var lo = 0;
				var hi = points.length - 1;
				var mid;

				while ( hi - lo > 1 ) {
					mid = Math.floor( ( lo + hi ) / 2 );

					if ( points[ mid ][ 0 ] < x ) {
						lo = mid;
					} else {
						hi = mid;
					}
				}

				return Math.abs( points[ lo ][ 0 ] - x ) <= Math.abs( points[ hi ][ 0 ] - x ) ? points[ lo ] : points[ hi ];
			}

			function show( event ) {
				var ctm = svg.getScreenCTM();
				var at = svg.createSVGPoint();
				var point;
				var screen;
				var box;
				var left;

				if ( ! ctm ) {
					return;
				}

				at.x = event.clientX;
				at.y = event.clientY;
				point = nearest( at.matrixTransform( ctm.inverse() ).x );

				guide.setAttribute( 'x1', point[ 0 ] );
				guide.setAttribute( 'x2', point[ 0 ] );
				dot.setAttribute( 'cx', point[ 0 ] );
				dot.setAttribute( 'cy', point[ 1 ] );
				guide.style.display = '';
				dot.style.display = '';

				at.x = point[ 0 ];
				at.y = point[ 1 ];
				screen = at.matrixTransform( ctm );
				box = figure.getBoundingClientRect();
				left = screen.x - box.left;

				tip.textContent = String( point[ 2 ] );
				tip.style.left = left + 'px';
				tip.style.top = ( screen.y - box.top ) + 'px';
				tip.classList.toggle( 'is-start', left < box.width * 0.2 );
				tip.classList.toggle( 'is-end', left > box.width * 0.8 );
				tip.hidden = false;
			}

			svg.addEventListener( 'pointermove', show );
			svg.addEventListener( 'pointerleave', hide );
			hide();
		} );
	}

	/**
	 * Controls that act on their own: another plugin or theme on its page, the
	 * plugin or theme of the Keywords and Alerts lists, and «Top 10 only» in
	 * Keywords. Choosing applies it, so their button is only for when scripts
	 * are off (core hides it, .hide-if-js).
	 */
	function initSwitcher() {
		[ 'cresume-stats-item-switch', 'cresume-stats-kwitem', 'cresume-stats-evitem' ].forEach( function ( id ) {
			autoSubmit( document.getElementById( id ) );
		} );

		submitOnChange( document.getElementById( 'cresume-stats-top10' ) );
	}

	/**
	 * Submit the form of a checkbox as soon as it changes. Unlike a <select>,
	 * nothing changes it by accident: a click or the space bar is a choice.
	 *
	 * @param {HTMLInputElement|null} box The checkbox, if it is on the page.
	 */
	function submitOnChange( box ) {
		if ( ! box || ! box.form ) {
			return;
		}

		box.addEventListener( 'change', function () {
			HTMLFormElement.prototype.submit.call( box.form );
		} );
	}

	/**
	 * Submit the form of a <select> when a choice is made. Arrow keys change a
	 * closed <select> in some browsers: a choice made with the keyboard waits
	 * for Enter, or every key press would leave the page.
	 *
	 * @param {HTMLSelectElement|null} select The selector, if it is on the page.
	 */
	function autoSubmit( select ) {
		var byKeyboard = false;

		if ( ! select || ! select.form ) {
			return;
		}

		// The method of the prototype: a field named «submit» would shadow form.submit.
		function go() {
			HTMLFormElement.prototype.submit.call( select.form );
		}

		select.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				go();

				return;
			}

			byKeyboard = true;
		} );

		select.addEventListener( 'pointerdown', function () {
			byKeyboard = false;
		} );

		select.addEventListener( 'change', function () {
			if ( ! byKeyboard ) {
				go();
			}
		} );
	}

	initPrefs();
	initKeywordBox();
	initProgress();
	initBoxes();
	initChartTips();
	initSwitcher();
}() );
