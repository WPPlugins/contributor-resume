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
 * uses .text() for them. The exceptions are the competitors: the search
 * (1.6.0) inserts the results as the server drew and escaped them
 * (Cresume_Stats_View::search_results()), and adding one, hiding a suggestion
 * or showing it again (1.6.1) puts back the parts of the view the server
 * redrew and escaped (Cresume_Stats_View::rival_parts()). Both are the same
 * HTML the page prints without JavaScript, and nothing of their own is added
 * to it: the notice of an action is built with textContent.
 */
( function () {
	'use strict';

	var cfg = window.cresumeStats || {};
	var i18n = cfg.i18n || {};

	// Set by initRivalSearch(): stops a search whose answer has not arrived and
	// returns how to run it again, or null when there was none.
	var stopSearch = null;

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

		initEqualBoxes();
	}

	/**
	 * Translations and version adoption the same height when they sit side by
	 * side (Fernando, 7 Nov 2026): neither changes with the data, and the taller
	 * one sets the height, so no box gets space it does not need beyond its
	 * neighbour's. Measured again when a box is moved, folded or the window
	 * changes width (the description of translations wraps).
	 */
	function initEqualBoxes() {
		var pair = [ 'cresume-stats-translations', 'cresume-stats-versions' ];
		var $ = window.jQuery;
		var timer = null;

		function inside( id ) {
			var box = document.getElementById( id );

			return box && ! box.classList.contains( 'closed' ) && ! box.classList.contains( 'hide-if-js' ) && box.offsetParent ? box.querySelector( '.inside' ) : null;
		}

		function equalize() {
			var a = inside( pair[ 0 ] );
			var b = inside( pair[ 1 ] );

			[ a, b ].forEach( function ( el ) {
				if ( el ) {
					el.style.minHeight = '';
				}
			} );

			if ( ! a || ! b || Math.abs( a.getBoundingClientRect().top - b.getBoundingClientRect().top ) > 2 ) {
				return;
			}

			var tallest = Math.max( a.offsetHeight, b.offsetHeight );

			a.style.boxSizing = b.style.boxSizing = 'border-box';
			a.style.minHeight = b.style.minHeight = tallest + 'px';
		}

		function later() {
			window.clearTimeout( timer );
			timer = window.setTimeout( equalize, 120 );
		}

		if ( ! document.getElementById( pair[ 0 ] ) || ! document.getElementById( pair[ 1 ] ) ) {
			return;
		}

		equalize();
		window.addEventListener( 'resize', later );

		if ( $ ) {
			$( document ).on( 'postbox-toggled postbox-moved postboxes-columnchange', later );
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
	 * plugin or theme of the Keywords, Alerts and Competitors views, and «Top
	 * 10 only» in Keywords. Choosing applies it, so their button is only for when scripts
	 * are off (core hides it, .hide-if-js).
	 */
	function initScale() {
		var group = document.querySelector( '.cresume-stats-scale' );
		var cookie = cfg.cookie || {};

		if ( ! group ) {
			return;
		}

		/**
		 * Show the chart and the note of one scale, and remember it in the
		 * cookie of the view (the server reads `scale` through an allowlist).
		 */
		function choose( scale ) {
			var wrap = document.querySelector( '.cresume-stats-wrap[data-prefs]' );

			Array.prototype.forEach.call( group.querySelectorAll( 'button[data-scale]' ), function ( button ) {
				button.setAttribute( 'aria-pressed', button.getAttribute( 'data-scale' ) === scale ? 'true' : 'false' );
			} );

			Array.prototype.forEach.call( document.querySelectorAll( '[data-scale-chart], [data-scale-note]' ), function ( node ) {
				node.hidden = ( node.getAttribute( 'data-scale-chart' ) || node.getAttribute( 'data-scale-note' ) ) !== scale;
			} );

			if ( wrap && cookie.name ) {
				var pairs = wrap.getAttribute( 'data-prefs' ).split( ';' ).filter( function ( pair ) {
					return pair && 0 !== pair.indexOf( 'scale=' );
				} );

				pairs.push( 'scale=' + scale );
				wrap.setAttribute( 'data-prefs', pairs.join( ';' ) );
				document.cookie = cookie.name + '=' + encodeURIComponent( wrap.getAttribute( 'data-prefs' ) ) +
					'; path=' + ( cookie.path || '/' ) +
					'; max-age=31536000; SameSite=Lax' +
					( 'https:' === window.location.protocol ? '; Secure' : '' );
			}
		}

		Array.prototype.forEach.call( group.querySelectorAll( 'button[data-scale]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				choose( button.getAttribute( 'data-scale' ) );
			} );
		} );
	}

	function initSwitcher() {
		[ 'cresume-stats-item-switch', 'cresume-stats-kwitem', 'cresume-stats-evitem', 'cresume-stats-rivitem' ].forEach( function ( id ) {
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

	/**
	 * Search WordPress.org while a competitor is typed (1.6.0). Without
	 * JavaScript the form is a GET of the same view and Enter shows the
	 * results; here the text is sent after a pause, an older request is
	 * cancelled, and Enter searches at once without leaving the page.
	 */
	function initRivalSearch() {
		var form = document.querySelector( '.cresume-stats-rival-search' );
		var input = form ? form.querySelector( 'input[name="rq"]' ) : null;
		var results = document.getElementById( 'cresume-stats-rival-results' );
		var status = document.getElementById( 'cresume-stats-rival-status' );
		var spinner = document.getElementById( 'cresume-stats-rival-spinner' );
		var min;
		var timer = null;
		var controller = null;
		var last;
		// A search typed or sent whose answer has not arrived, and the number of
		// the one that counts: an answer to an earlier one is dropped.
		var waiting = false;
		var current = 0;

		if ( ! form || ! input || ! results || ! status || ! cfg.rivalNonce || ! window.fetch ) {
			return;
		}

		min = parseInt( form.getAttribute( 'data-min' ), 10 ) || 2;
		last = input.value.trim();

		function clear() {
			while ( results.firstChild ) {
				results.removeChild( results.firstChild );
			}
		}

		// Visible while a search is on its way (1.6.1): without it nothing
		// says that typing does anything until the results arrive.
		function busy( on ) {
			if ( spinner ) {
				spinner.classList.toggle( 'is-active', on );
			}

			if ( on ) {
				results.setAttribute( 'aria-busy', 'true' );
			} else {
				results.removeAttribute( 'aria-busy' );
			}
		}

		function run( text ) {
			var body;
			var mine = ++current;

			if ( controller ) {
				controller.abort();
				controller = null;
			}

			waiting = text.length >= min;

			if ( ! waiting ) {
				busy( false );
				clear();
				status.textContent = '';

				return;
			}

			body = new window.FormData();
			body.append( 'action', 'cresume_stats_rival_search' );
			body.append( 'nonce', cfg.rivalNonce );
			body.append( 'item', form.getAttribute( 'data-item' ) || '' );
			body.append( 'rq', text );

			controller = window.AbortController ? new window.AbortController() : null;
			status.textContent = i18n.searching || '';
			busy( true );

			window
				.fetch( cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body,
					signal: controller ? controller.signal : undefined,
				} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( data ) {
					if ( mine !== current ) {
						return;
					}

					waiting = false;
					busy( false );

					if ( ! data || ! data.success || ! data.data ) {
						status.textContent = data && data.data && data.data.message ? String( data.data.message ) : i18n.failed || '';

						return;
					}

					// HTML drawn and escaped by Cresume_Stats_View::search_results().
					results.innerHTML = String( data.data.html || '' );
					status.textContent = String( data.data.status || '' );
				} )
				.catch( function ( error ) {
					if ( mine !== current || ( error && 'AbortError' === error.name ) ) {
						return;
					}

					waiting = false;
					busy( false );
					status.textContent = i18n.failed || '';
				} );
		}

		stopSearch = function () {
			if ( ! waiting ) {
				return null;
			}

			window.clearTimeout( timer );
			waiting = false;
			current++;

			if ( controller ) {
				controller.abort();
				controller = null;
			}

			busy( false );
			status.textContent = '';

			return function () {
				// A list that filled up has taken the search away.
				if ( form.isConnected ) {
					last = input.value.trim();
					run( last );
				}
			};
		};

		function changed() {
			var text = input.value.trim();

			window.clearTimeout( timer );

			if ( text === last ) {
				return;
			}

			last = text;

			// Emptied (by hand, with the ✕ of the field or with Esc): cleared at once.
			if ( '' === text ) {
				run( text );

				return;
			}

			waiting = true;
			timer = window.setTimeout( function () {
				run( text );
			}, 350 );
		}

		input.addEventListener( 'input', changed );
		// The ✕ of a search field fires «search», and not «input» everywhere.
		input.addEventListener( 'search', changed );

		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && '' !== input.value ) {
				event.preventDefault();
				input.value = '';
				changed();
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			window.clearTimeout( timer );
			last = input.value.trim();
			run( last );
		} );
	}

	/**
	 * «Show more» under the suggestions (1.6.1): the server draws up to
	 * SUGGESTIONS_MAX, the first ones visible and the rest with `hidden`;
	 * each click shows the next batch and moves the focus to the first of it.
	 * Without JavaScript the button is hidden (`hide-if-no-js`) and the first
	 * batch is what there is, as before. The click is listened to on the
	 * document, because adding or hiding a suggestion redraws the button
	 * (initRivalActions()).
	 */
	function initSuggestMore() {
		if ( ! document.getElementById( 'cresume-stats-rival-suggestions' ) ) {
			return;
		}

		document.addEventListener( 'click', function ( event ) {
			var button = event.target && event.target.closest ? event.target.closest( '#cresume-stats-suggest-more' ) : null;
			var list = document.getElementById( 'cresume-stats-suggest-list' );
			var waiting;
			var shown;
			var first = null;
			var i;

			if ( ! button || ! list ) {
				return;
			}

			waiting = list.querySelectorAll( '.cresume-stats-suggest-extra[hidden]' );
			shown = Math.min( suggestStep( button ), waiting.length );

			for ( i = 0; i < shown; i++ ) {
				waiting[ i ].hidden = false;

				if ( ! first ) {
					first = waiting[ i ].querySelector( 'a' );
				}
			}

			syncSuggestMore();

			if ( first ) {
				first.focus();
			}
		} );
	}

	/**
	 * How many suggestions each click of «Show more» shows.
	 *
	 * @param {Element} button The button.
	 * @return {number} Batch.
	 */
	function suggestStep( button ) {
		return parseInt( button.getAttribute( 'data-step' ), 10 ) || 12;
	}

	/**
	 * «Show more» says how many come next, and goes when none is left.
	 */
	function syncSuggestMore() {
		var button = document.getElementById( 'cresume-stats-suggest-more' );
		var list = document.getElementById( 'cresume-stats-suggest-list' );
		var left;

		if ( ! button ) {
			return;
		}

		left = list ? list.querySelectorAll( '.cresume-stats-suggest-extra[hidden]' ).length : 0;

		if ( left <= 0 ) {
			button.parentNode.hidden = true;

			return;
		}

		button.parentNode.hidden = false;
		button.textContent = ( i18n.showMore || '%s' ).replace( '%s', String( Math.min( suggestStep( button ), left ) ) );
	}

	/**
	 * Add a competitor, hide a suggestion or show it again without leaving
	 * the page (1.6.1), so the search and the suggestions stay where they
	 * were. The forms are the ones that work without JavaScript; here they go
	 * to admin-ajax.php, with the same nonce, and the reply brings the notice
	 * and the parts of the view redrawn from what is saved now: the heading
	 * with its count, the list, the suggestions and, if the list filled up,
	 * the notice that takes the place of the search. What was open stays
	 * open: the suggestions shown with «Show more», the hidden ones unfolded
	 * and the results of the search, with «Already a competitor» where it now
	 * is one. One action at a time. If the reply is not one (an expired nonce
	 * answers -1), the form is sent as before.
	 */
	function initRivalActions() {
		var suggestions = document.getElementById( 'cresume-stats-rival-suggestions' );
		var actions = { cresume_stats_rival_add: true, cresume_stats_rival_hide: true };
		var types = { success: true, info: true, warning: true, error: true };
		var pending = false;

		if ( ! suggestions || ! cfg.ajaxUrl || ! window.fetch || ! window.FormData ) {
			return;
		}

		function searchInput() {
			return document.getElementById( 'cresume-stats-rival-input' );
		}

		function busy( on ) {
			Array.prototype.forEach.call( document.querySelectorAll( '.cresume-stats-rivals' ), function ( card ) {
				card.classList.toggle( 'is-busy', on );

				if ( on ) {
					card.setAttribute( 'aria-busy', 'true' );
				} else {
					card.removeAttribute( 'aria-busy' );
				}
			} );
		}

		function notice( where, type, text ) {
			var target = document.getElementById( where.results ? 'cresume-stats-rival-notice' : 'cresume-stats-suggest-notice' );
			var div;
			var p;

			Array.prototype.forEach.call( document.querySelectorAll( '.cresume-stats-rival-notice' ), function ( box ) {
				while ( box.firstChild ) {
					box.removeChild( box.firstChild );
				}
			} );

			if ( ! target || ! text ) {
				return;
			}

			div = document.createElement( 'div' );
			div.className = 'notice inline notice-' + ( types[ type ] ? type : 'info' );
			p = document.createElement( 'p' );
			p.textContent = String( text );
			div.appendChild( p );
			target.appendChild( div );
		}

		// Where the action was: in the results, or which list of suggestions and which card.
		function place( form ) {
			var card = form.closest( 'li' );
			var list = card ? card.parentNode : null;

			return {
				results: !! form.closest( '#cresume-stats-rival-results' ),
				list: list && list.id ? list.id : '',
				index: list ? Array.prototype.indexOf.call( list.children, card ) : -1,
			};
		}

		// After the redraw the focus goes to what took the place of the button.
		function refocus( where ) {
			var list = where.list ? document.getElementById( where.list ) : null;
			var cards = [];
			var card;
			var target = null;
			var input = searchInput();

			if ( where.results ) {
				target = input || document.getElementById( 'cresume-stats-rival-title' );
			} else {
				if ( list ) {
					cards = Array.prototype.filter.call( list.children, function ( li ) {
						return ! li.hidden;
					} );
				}

				card = cards.length ? cards[ Math.min( Math.max( where.index, 0 ), cards.length - 1 ) ] : null;

				if ( card ) {
					target = card.querySelector( 'button:not([disabled])' ) || card.querySelector( 'a' );
				} else if ( 'cresume-stats-suggest-hidden-list' === where.list && document.querySelector( '#cresume-stats-suggest-hidden summary' ) ) {
					target = document.querySelector( '#cresume-stats-suggest-hidden summary' );
				}

				target = target || document.getElementById( 'cresume-stats-suggest-title' );
			}

			if ( target ) {
				target.focus();
			}
		}

		function apply( parts, where, text ) {
			var title = document.getElementById( 'cresume-stats-rival-title' );
			var current = document.getElementById( 'cresume-stats-rival-current' );
			var add = document.querySelector( '.cresume-stats-rival-add' );
			var results = document.getElementById( 'cresume-stats-rival-results' );
			var status = document.getElementById( 'cresume-stats-rival-status' );
			var input = searchInput();
			var list = document.getElementById( 'cresume-stats-suggest-list' );
			var shown = list ? list.querySelectorAll( '.cresume-stats-suggest-card:not([hidden])' ).length : 0;
			var details = document.getElementById( 'cresume-stats-suggest-hidden' );
			var open = !! ( details && details.open ) || 'cresume-stats-suggest-hidden-list' === where.list;
			var waiting;
			var visible;
			var i;

			// HTML drawn and escaped by Cresume_Stats_View::rival_parts().
			if ( title ) {
				title.innerHTML = String( parts.title || '' );
			}

			if ( current ) {
				current.innerHTML = String( parts.current || '' );
			}

			suggestions.innerHTML = String( parts.suggestions || '' );

			if ( parts.is_full && add ) {
				add.insertAdjacentHTML( 'afterend', String( parts.full || '' ) );
				add.parentNode.removeChild( add );
			} else if ( add && results && status && 'string' === typeof parts.results && input && input.value.trim() === text ) {
				results.innerHTML = parts.results;
				status.textContent = String( parts.status || '' );
			}

			// As many suggestions in sight as before: the next one moves up into the place of the one that went.
			list = document.getElementById( 'cresume-stats-suggest-list' );

			if ( list ) {
				visible = list.querySelectorAll( '.cresume-stats-suggest-card:not([hidden])' ).length;
				waiting = list.querySelectorAll( '.cresume-stats-suggest-extra[hidden]' );

				for ( i = 0; i < waiting.length && visible < shown; i++ ) {
					waiting[ i ].hidden = false;
					visible++;
				}
			}

			syncSuggestMore();

			details = document.getElementById( 'cresume-stats-suggest-hidden' );

			if ( details && open ) {
				details.open = true;
			}
		}

		function send( form, button ) {
			var where = place( form );
			var input = searchInput();
			var text = input ? input.value.trim() : '';
			var body = new window.FormData( form );
			var spinner = document.createElement( 'span' );
			// A search asked before this action would draw what there was before it.
			var searchAgain = stopSearch ? stopSearch() : null;

			body.append( 'rq', text );
			pending = true;
			busy( true );
			spinner.className = 'spinner is-active';

			if ( button ) {
				button.disabled = true;
				button.parentNode.insertBefore( spinner, button.nextSibling );
			}

			function done() {
				pending = false;
				busy( false );

				if ( spinner.parentNode ) {
					spinner.parentNode.removeChild( spinner );
				}

				if ( button ) {
					button.disabled = false;
				}
			}

			window
				.fetch( cfg.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: body,
				} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( data ) {
					if ( ! data || 'object' !== typeof data || ! data.data ) {
						throw new Error( 'No reply' );
					}

					return data;
				} )
				.then(
					function ( data ) {
						done();

						// The server has answered, so the action is not sent again: if
						// drawing the answer fails, the page is loaded again to show it.
						try {
							draw( data );
						} catch ( error ) {
							window.location.reload();

							return;
						}

						if ( searchAgain ) {
							searchAgain();
						}
					},
					function () {
						done();
						// No reply. HTMLFormElement.submit() does not fire «submit»: this is the form as before.
						window.HTMLFormElement.prototype.submit.call( form );
					}
				);

			function draw( data ) {
				if ( ! data.success ) {
					notice( where, 'error', data.data.message || i18n.failed || '' );

					return;
				}

				apply( data.data, where, text );
				notice( where, data.data.notice ? data.data.notice.type : '', data.data.notice ? data.data.notice.text : '' );
				refocus( where );
			}
		}

		document.addEventListener( 'submit', function ( event ) {
			var form = event.target;
			var field = form && form.querySelector ? form.querySelector( 'input[name="action"]' ) : null;

			if ( ! field || ! actions[ field.value ] || ! form.closest( '.cresume-stats-rivals' ) ) {
				return;
			}

			event.preventDefault();

			if ( pending ) {
				return;
			}

			send( form, event.submitter || form.querySelector( 'button[type="submit"]' ) );
		} );
	}

	initPrefs();
	initKeywordBox();
	initProgress();
	initBoxes();
	initChartTips();
	initSwitcher();
	initScale();
	initRivalSearch();
	initSuggestMore();
	initRivalActions();
}() );
