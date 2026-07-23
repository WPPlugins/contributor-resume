/**
 * Contributor Résumé — photo lightbox.
 *
 * Uses the native <dialog> element (created on demand, one per page). No
 * dependencies. Opens on click; closes on backdrop click, the close button or
 * Escape. When a gallery has more than one photo it gets previous/next
 * controls, a counter and left/right arrow-key navigation.
 */
( function () {
	'use strict';

	if ( typeof HTMLDialogElement === 'undefined' ) {
		return; // <dialog> unsupported: thumbnails still link nowhere-fancy.
	}

	var grids = document.querySelectorAll( '[data-cvr-lightbox]' );

	if ( ! grids.length ) {
		return;
	}

	var dialog = null;
	var imgEl;
	var capEl;
	var counterEl;
	var prevBtn;
	var nextBtn;
	var items = []; // Current gallery: [{ full, title, link }].
	var index = 0;

	function buildDialog() {
		dialog = document.createElement( 'dialog' );
		dialog.className = 'cvr-lightbox';
		dialog.innerHTML =
			'<button type="button" class="cvr-lightbox__close" aria-label="Close">&times;</button>' +
			'<button type="button" class="cvr-lightbox__nav cvr-lightbox__nav--prev" aria-label="Previous">&#8249;</button>' +
			'<button type="button" class="cvr-lightbox__nav cvr-lightbox__nav--next" aria-label="Next">&#8250;</button>' +
			'<figure class="cvr-lightbox__figure">' +
				'<img class="cvr-lightbox__img" alt="" />' +
				'<figcaption class="cvr-lightbox__cap"></figcaption>' +
			'</figure>' +
			'<span class="cvr-lightbox__counter" aria-hidden="true"></span>';
		document.body.appendChild( dialog );

		imgEl     = dialog.querySelector( '.cvr-lightbox__img' );
		capEl     = dialog.querySelector( '.cvr-lightbox__cap' );
		counterEl = dialog.querySelector( '.cvr-lightbox__counter' );
		prevBtn   = dialog.querySelector( '.cvr-lightbox__nav--prev' );
		nextBtn   = dialog.querySelector( '.cvr-lightbox__nav--next' );

		// Close on backdrop click (the dialog element itself) or the close button.
		dialog.addEventListener( 'click', function ( e ) {
			if ( e.target === dialog || e.target.classList.contains( 'cvr-lightbox__close' ) ) {
				dialog.close();
			}
		} );

		prevBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			show( index - 1 );
		} );

		nextBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			show( index + 1 );
		} );

		// Escape is handled natively; add left/right arrows for galleries.
		dialog.addEventListener( 'keydown', function ( e ) {
			if ( items.length < 2 ) {
				return;
			}
			if ( 'ArrowLeft' === e.key ) {
				e.preventDefault();
				show( index - 1 );
			} else if ( 'ArrowRight' === e.key ) {
				e.preventDefault();
				show( index + 1 );
			}
		} );
	}

	function show( i ) {
		var total = items.length;

		if ( ! total ) {
			return;
		}

		index = ( ( i % total ) + total ) % total; // Wrap around both ends.

		var item = items[ index ];

		imgEl.src = item.full || '';
		imgEl.alt = item.title || '';

		if ( item.link ) {
			capEl.innerHTML = '';
			var a = document.createElement( 'a' );
			a.href = item.link;
			a.target = '_blank';
			a.rel = 'nofollow noopener noreferrer';
			a.textContent = item.title || 'View on WordPress.org';
			capEl.appendChild( a );
		} else {
			capEl.textContent = item.title || '';
		}

		var multi = total > 1;
		prevBtn.hidden    = ! multi;
		nextBtn.hidden    = ! multi;
		counterEl.hidden  = ! multi;
		if ( multi ) {
			counterEl.textContent = ( index + 1 ) + ' / ' + total;
		}
	}

	function openGallery( list, i ) {
		if ( ! dialog ) {
			buildDialog();
		}
		items = list;
		show( i );
		dialog.showModal();
	}

	grids.forEach( function ( grid ) {
		var buttons = Array.prototype.slice.call( grid.querySelectorAll( '.cvr-photos__item' ) );
		var list = buttons.map( function ( b ) {
			return {
				full:  b.getAttribute( 'data-cvr-full' ),
				title: b.getAttribute( 'data-cvr-title' ),
				link:  b.getAttribute( 'data-cvr-link' )
			};
		} );

		grid.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '.cvr-photos__item' );
			if ( ! button ) {
				return;
			}
			var i = buttons.indexOf( button );
			openGallery( list, i < 0 ? 0 : i );
		} );
	} );
} )();
