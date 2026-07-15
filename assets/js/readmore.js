/**
 * Contributor Résumé — collapsible bio (progressive enhancement).
 *
 * Long bios render fully by default; this script collapses them to a few
 * lines and adds an accessible Read more / Show less toggle. Without JS the
 * whole bio stays visible.
 */
( function () {
	'use strict';

	function init() {
		document.querySelectorAll( '[data-cvr-readmore]' ).forEach( function ( body ) {
			if ( body.dataset.cvrReadmoreDone ) {
				return;
			}
			body.dataset.cvrReadmoreDone = '1';

			body.classList.add( 'cvr-collapsed' );

			var toggle = document.createElement( 'button' );
			toggle.type = 'button';
			toggle.className = 'cvr-readmore-toggle';
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.textContent = body.dataset.cvrMore || 'Read more';

			toggle.addEventListener( 'click', function () {
				var collapsed = body.classList.toggle( 'cvr-collapsed' );
				toggle.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' );
				toggle.textContent = collapsed
					? ( body.dataset.cvrMore || 'Read more' )
					: ( body.dataset.cvrLess || 'Show less' );
			} );

			body.after( toggle );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
