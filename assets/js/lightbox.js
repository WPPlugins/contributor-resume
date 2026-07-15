/**
 * Contributor Résumé — photo lightbox.
 *
 * Uses the native <dialog> element (created on demand, one per page). No
 * dependencies. Opens on click, closes on backdrop click or Escape.
 */
( function () {
	'use strict';

	var grids = document.querySelectorAll( '[data-cvr-lightbox]' );

	if ( ! grids.length || typeof HTMLDialogElement === 'undefined' ) {
		return; // No galleries, or dialog unsupported: thumbnails still link nowhere-fancy.
	}

	var dialog = null;

	function buildDialog() {
		dialog = document.createElement( 'dialog' );
		dialog.className = 'cvr-lightbox';
		dialog.innerHTML =
			'<button type="button" class="cvr-lightbox__close" aria-label="Close">&times;</button>' +
			'<figure class="cvr-lightbox__figure">' +
				'<img class="cvr-lightbox__img" alt="" />' +
				'<figcaption class="cvr-lightbox__cap"></figcaption>' +
			'</figure>';
		document.body.appendChild( dialog );

		// Close on backdrop click (clicks on the dialog element itself, not its children).
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog || e.target.classList.contains( 'cvr-lightbox__close' ) ) {
				dialog.close();
			}
		} );
	}

	function open( full, title, link ) {
		if ( ! dialog ) {
			buildDialog();
		}

		var img = dialog.querySelector( '.cvr-lightbox__img' );
		var cap = dialog.querySelector( '.cvr-lightbox__cap' );

		img.src = full;
		img.alt = title || '';

		if ( link ) {
			cap.innerHTML = '';
			var a = document.createElement( 'a' );
			a.href = link;
			a.target = '_blank';
			a.rel = 'nofollow noopener noreferrer';
			a.textContent = title || 'View on WordPress.org';
			cap.appendChild( a );
		} else {
			cap.textContent = title || '';
		}

		dialog.showModal();
	}

	grids.forEach( function ( grid ) {
		grid.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '.cvr-photos__item' );
			if ( ! button ) {
				return;
			}
			open(
				button.getAttribute( 'data-cvr-full' ),
				button.getAttribute( 'data-cvr-title' ),
				button.getAttribute( 'data-cvr-link' )
			);
		} );
	} );
} )();
