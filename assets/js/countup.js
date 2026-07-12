/**
 * Contributor Résumé — counter animation.
 *
 * The final number is always in the markup (SEO / no-JS safe); this only
 * animates from 0 when the counter scrolls into view. Honors
 * prefers-reduced-motion.
 */
( function () {
	'use strict';

	if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}

	var counters = document.querySelectorAll( '[data-cvr-animate="1"] [data-cvr-count]' );

	if ( ! counters.length || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}

	var DURATION = 800;

	function animate( node ) {
		var target = parseInt( node.getAttribute( 'data-cvr-count' ), 10 );

		if ( isNaN( target ) || target <= 0 ) {
			return;
		}

		var formatter = window.Intl && Intl.NumberFormat ? new Intl.NumberFormat( document.documentElement.lang || undefined ) : null;
		var start = null;

		function frame( ts ) {
			if ( null === start ) {
				start = ts;
			}

			var progress = Math.min( 1, ( ts - start ) / DURATION );
			// easeOutCubic: fast start, gentle landing.
			var eased = 1 - Math.pow( 1 - progress, 3 );
			var value = Math.round( target * eased );

			node.textContent = formatter ? formatter.format( value ) : String( value );

			if ( progress < 1 ) {
				window.requestAnimationFrame( frame );
			}
		}

		window.requestAnimationFrame( frame );
	}

	var observer = new IntersectionObserver(
		function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					observer.unobserve( entry.target );
					animate( entry.target );
				}
			} );
		},
		{ threshold: 0.4 }
	);

	counters.forEach( function ( node ) {
		observer.observe( node );
	} );
} )();
