/**
 * Contributor Résumé: «Year in review» settings screen.
 *
 * The preview follows the form before saving: the style radios show one of
 * the three previews, the «What shows» boxes hide items with a class, and
 * the publishing options open their sub-options.
 */
( function () {
	'use strict';

	var form = document.querySelector( '[data-cresume-year-form]' );

	if ( ! form ) {
		return;
	}

	var previews = Array.prototype.slice.call( form.querySelectorAll( '[data-cresume-year-preview]' ) );

	function each( selector, fn ) {
		Array.prototype.forEach.call( form.querySelectorAll( selector ), fn );
	}

	function syncStyle() {
		var checked = form.querySelector( '[data-cresume-year-style]:checked' );
		var style = checked ? checked.value : 'passport';

		previews.forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-cresume-year-preview' ) !== style;
		} );
	}

	function syncShow() {
		each( '[data-cresume-year-show]', function ( box ) {
			var key = 'cvy-off-' + box.getAttribute( 'data-cresume-year-show' );

			previews.forEach( function ( el ) {
				el.classList.toggle( key, ! box.checked );
			} );
		} );
	}

	function syncPublish() {
		var checked = form.querySelector( '[data-cresume-year-publish]:checked' );
		var publish = checked ? checked.value : 'post';
		var auto = form.querySelector( '[data-cresume-year-auto]' );

		each( '[data-cresume-year-sub]', function ( el ) {
			var which = el.getAttribute( 'data-cresume-year-sub' );

			if ( 'auto' === which ) {
				el.hidden = ! ( auto && auto.checked );
			} else {
				el.hidden = which !== publish;
			}
		} );
	}

	form.addEventListener( 'change', function ( ev ) {
		var t = ev.target;

		if ( t.hasAttribute( 'data-cresume-year-style' ) ) {
			syncStyle();
		} else if ( t.hasAttribute( 'data-cresume-year-show' ) ) {
			syncShow();
		} else if ( t.hasAttribute( 'data-cresume-year-publish' ) || t.hasAttribute( 'data-cresume-year-auto' ) ) {
			syncPublish();
		}
	} );

	syncStyle();
	syncShow();
	syncPublish();
}() );
