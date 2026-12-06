/**
 * Contributor Résumé: year in review.
 *
 * Turns each passport into a book (one spread at a time, buttons, arrow keys
 * and folded corners) and counts the big figures up.
 * Without this script the passport pages stack one under the other. With
 * «reduce motion» there are no animations and numbers appear at once.
 */
( function () {
	'use strict';

	var reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	/* Number with the separator the server used ("2.075", "2,075", "2 075"). */
	function formatter( text ) {
		var m = String( text ).match( /\d([^\d])\d{3}(?!\d)/ );
		var sep = m ? m[ 1 ] : '';

		return function ( n ) {
			var s = String( n );
			return sep ? s.replace( /\B(?=(\d{3})+(?!\d))/g, sep ) : s;
		};
	}

	function countUp( els, timers ) {
		Array.prototype.forEach.call( els, function ( el ) {
			var target = parseInt( el.getAttribute( 'data-cvy-count' ), 10 );
			var original = el.getAttribute( 'data-cvy-text' ) || el.textContent;

			if ( isNaN( target ) ) {
				return;
			}

			el.setAttribute( 'data-cvy-text', original );

			if ( reduce ) {
				el.textContent = original;
				return;
			}

			var fmt = formatter( original );
			var start = null;
			var step = function ( t ) {
				if ( null === start ) {
					start = t;
				}
				var p = Math.min( 1, ( t - start ) / 1000 );
				var e = 1 - Math.pow( 1 - p, 3 );
				el.textContent = p < 1 ? fmt( Math.round( target * e ) ) : original;
				if ( p < 1 ) {
					window.requestAnimationFrame( step );
				}
			};

			el.textContent = fmt( 0 );
			timers.push( window.setTimeout( function () {
				window.requestAnimationFrame( step );
			}, 420 ) );
		} );
	}

	function book( root ) {
		var spreads = Array.prototype.slice.call( root.querySelectorAll( '.cvy-pp-spread' ) );
		var count = root.querySelector( '.cvy-pp-count' );
		var prevBtn = root.querySelector( '.cvy-pp-nav [data-go="prev"]' );
		var nextBtn = root.querySelector( '.cvy-pp-nav [data-go="next"]' );
		var current = 0;
		var timers = [];

		if ( spreads.length < 2 || ! count || ! prevBtn || ! nextBtn ) {
			return;
		}

		root.classList.remove( 'cvy-static' );
		root.classList.add( 'cvy-js' );

		function label( n ) {
			if ( 0 === n ) {
				return count.getAttribute( 'data-cover' ) || '';
			}
			return ( count.getAttribute( 'data-pages' ) || '%1$s / %3$s' )
				.replace( '%1$s', String( 2 * n - 1 ) )
				.replace( '%2$s', String( 2 * n ) )
				.replace( '%3$s', count.getAttribute( 'data-total' ) || '' );
		}

		function show( n, dir ) {
			n = Math.max( 0, Math.min( spreads.length - 1, n ) );
			timers.forEach( window.clearTimeout );
			timers = [];

			spreads.forEach( function ( s, k ) {
				s.hidden = k !== n;
				s.classList.remove( 'cvy-fwd', 'cvy-back', 'cvy-live' );
			} );

			var s = spreads[ n ];
			void s.offsetWidth; // Restart the animations.

			if ( ! reduce ) {
				if ( dir > 0 ) {
					s.classList.add( 'cvy-fwd' );
				}
				if ( dir < 0 ) {
					s.classList.add( 'cvy-back' );
				}
				s.classList.add( 'cvy-live' );
			}

			countUp( s.querySelectorAll( '[data-cvy-count]' ), timers );
			current = n;
			count.textContent = label( n );
			prevBtn.disabled = 0 === n;
			nextBtn.disabled = n === spreads.length - 1;
		}

		root.addEventListener( 'click', function ( ev ) {
			var b = ev.target.closest( '[data-go]' );
			if ( ! b || ! root.contains( b ) ) {
				return;
			}
			var d = 'next' === b.getAttribute( 'data-go' ) ? 1 : -1;
			show( current + d, d );
		} );

		root.addEventListener( 'keydown', function ( ev ) {
			if ( 'ArrowRight' === ev.key ) {
				show( current + 1, 1 );
			} else if ( 'ArrowLeft' === ev.key ) {
				show( current - 1, -1 );
			}
		} );

		if ( ! root.hasAttribute( 'tabindex' ) ) {
			root.setAttribute( 'tabindex', '0' );
		}

		show( 0, 0 );
	}

	function counters( root ) {
		var els = root.querySelectorAll( '[data-cvy-count]' );

		if ( ! els.length || reduce || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}

		var io = new window.IntersectionObserver( function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					io.disconnect();
					countUp( els, [] );
				}
			} );
		}, { threshold: 0.3 } );

		io.observe( root );
	}

	function init( scope ) {
		Array.prototype.forEach.call( ( scope || document ).querySelectorAll( '.cvy:not([data-cvy-ready])' ), function ( root ) {
			root.setAttribute( 'data-cvy-ready', '1' );

			if ( root.hasAttribute( 'data-cvy-book' ) ) {
				book( root );
			} else {
				counters( root );
			}
		} );
	}

	window.cresumeYearInit = init;

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
