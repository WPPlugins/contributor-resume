/**
 * Contributor Résumé — settings screen: source probe + page creation.
 */
( function ( $ ) {
	'use strict';

	// Sources come from PHP; GitHub only participates when a github username is typed.
	var SOURCES = cresumeAdmin.sources || [];

	function row( source ) {
		return $(
			'<li class="cresume-probe-row" data-source="' + source.id + '">' +
				'<span class="cresume-probe-status"><span class="spinner is-active"></span></span>' +
				'<span class="cresume-probe-label">' + source.label + '</span>' +
				'<span class="cresume-probe-summary">' + cresumeAdmin.i18n.checking + '</span>' +
			'</li>'
		);
	}

	function markRow( $row, status, summary, avatar ) {
		var icon = '✓';
		var cls = 'is-ok';

		if ( 'empty' === status ) {
			icon = '–';
			cls = 'is-empty';
		} else if ( 'ok' !== status ) {
			icon = '✗';
			cls = 'is-fail';
		}

		$row.addClass( cls );
		$row.find( '.cresume-probe-status' ).html(
			avatar ? '<img class="cresume-probe-avatar" src="' + avatar + '" alt="" width="24" height="24" /> ' + icon : icon
		);
		$row.find( '.cresume-probe-summary' ).text( summary );
	}

	function probeOne( source, username, github, $row ) {
		return $.post( cresumeAdmin.ajaxUrl, {
			action: 'cresume_probe',
			nonce: cresumeAdmin.nonce,
			source: source.id,
			username: username,
			github: github
		} ).done( function ( response ) {
			if ( response && response.success && response.data ) {
				markRow( $row, response.data.status, response.data.summary,
					response.data.details && response.data.details.avatar ? response.data.details.avatar : '' );

				// The wp.org profile lists a GitHub account and the field was
				// left empty: adopt it and probe it right away.
				if ( 'profile' === source.id && response.data.details && response.data.details.github_detected
					&& ! $.trim( $( '#cresume-github' ).val() ) ) {
					var detected = response.data.details.github_detected;
					$( '#cresume-github' ).val( detected );

					var ghSource = { id: 'github', label: cresumeAdmin.i18n.githubDetected || 'GitHub', github: true };
					var $ghRow = row( ghSource );
					$( '#cresume-probe-list' ).append( $ghRow );
					probeOne( ghSource, $.trim( $( '#cresume-wporg' ).val() ), detected, $ghRow );
				}
			} else {
				markRow( $row, 'unavailable', ( response && response.data && response.data.message ) || cresumeAdmin.i18n.genericFail );
			}
		} ).fail( function () {
			markRow( $row, 'unavailable', cresumeAdmin.i18n.genericFail );
		} );
	}

	function probeAll( username, github ) {
		var $panel = $( '#cresume-probe' );
		var $list = $( '#cresume-probe-list' );
		var $success = $( '#cresume-success' );

		$panel.prop( 'hidden', false );
		$list.empty();
		$success.prop( 'hidden', true );

		// Skip GitHub if no github username was given.
		var active = SOURCES.filter( function ( s ) {
			return ! s.github || !! github;
		} );

		var pending = active.length;

		active.forEach( function ( source ) {
			var $row = row( source );
			$list.append( $row );

			probeOne( source, username, github, $row ).always( function () {
				pending--;
				if ( 0 === pending ) {
					$success.prop( 'hidden', false );
				}
			} );
		} );
	}

	function reValues() {
		return {
			wporg: $.trim( $( '#cresume-wporg' ).val() ),
			github: $.trim( $( '#cresume-github' ).val() )
		};
	}

	// Re-check a single source row in the sources table.
	function recheckRow( $tr ) {
		var sourceId = $tr.data( 'source' );
		var source = { id: sourceId, github: 'github' === sourceId };
		var vals = reValues();
		var $statusCell = $tr.find( '.cresume-src-status' );

		$statusCell.html( '<span class="spinner is-active"></span>' );

		$.post( cresumeAdmin.ajaxUrl, {
			action: 'cresume_probe',
			nonce: cresumeAdmin.nonce,
			source: sourceId,
			username: vals.wporg,
			github: vals.github
		} ).done( function ( response ) {
			var status = ( response && response.success && response.data ) ? response.data.status : 'unavailable';
			var map = { ok: 'OK', empty: 'Empty', unavailable: 'Unavailable', pending: 'Not checked' };
			$statusCell.html( '<span class="cresume-chip cresume-chip--' + status + '">' + ( map[ status ] || status ) + '</span>' );
			$tr.find( '.cresume-src-age' ).text( 'just now' );
		} ).fail( function () {
			$statusCell.html( '<span class="cresume-chip cresume-chip--unavailable">Unavailable</span>' );
		} );
	}

	$( function () {
		$( '#cresume-check' ).on( 'click', function () {
			var vals = reValues();

			if ( ! vals.wporg ) {
				window.alert( cresumeAdmin.i18n.needUser );
				$( '#cresume-wporg' ).trigger( 'focus' );
				return;
			}

			probeAll( vals.wporg, vals.github );
		} );

		$( document ).on( 'click', '.cresume-recheck', function () {
			recheckRow( $( this ).closest( 'tr' ) );
		} );

		$( '#cresume-recheck-all' ).on( 'click', function () {
			$( '.cresume-sources-table tbody tr' ).each( function () {
				if ( $( this ).find( '.cresume-recheck' ).length ) {
					recheckRow( $( this ) );
				}
			} );
		} );

		// Restore defaults: confirm before submitting (it resets appearance and
		// sections, keeping usernames, token and the chosen page).
		$( '.cresume-restore-defaults' ).on( 'click', function ( e ) {
			if ( ! window.confirm( cresumeAdmin.i18n.confirmRestore ) ) {
				e.preventDefault();
			}
		} );

		$( '#cresume-create-page' ).on( 'click', function () {
			var $button = $( this );
			$button.prop( 'disabled', true ).text( cresumeAdmin.i18n.creating );

			$.post( cresumeAdmin.ajaxUrl, {
				action: 'cresume_create_page',
				nonce: cresumeAdmin.nonce
			} ).done( function ( response ) {
				if ( response && response.success && response.data.edit_url ) {
					window.location.href = response.data.edit_url;
				} else {
					window.alert( ( response && response.data && response.data.message ) || cresumeAdmin.i18n.genericFail );
					$button.prop( 'disabled', false ).text( $button.data( 'original' ) || 'Create my résumé page' );
				}
			} ).fail( function () {
				window.alert( cresumeAdmin.i18n.genericFail );
				$button.prop( 'disabled', false );
			} );
		} );

		// Create a résumé page from the settings picker (selects it in place).
		$( '#cresume-create-page-2' ).on( 'click', function () {
			var $button = $( this );
			var original = $button.text();
			$button.prop( 'disabled', true ).text( cresumeAdmin.i18n.creating );

			$.post( cresumeAdmin.ajaxUrl, {
				action: 'cresume_create_page',
				nonce: cresumeAdmin.nonce
			} ).done( function ( response ) {
				if ( response && response.success && response.data && response.data.page_id ) {
					var $select = $( '#cresume-page-id' );
					if ( ! $select.find( 'option[value="' + response.data.page_id + '"]' ).length ) {
						$select.append( $( '<option></option>' ).attr( 'value', response.data.page_id ).text( response.data.title ) );
					}
					$select.val( String( response.data.page_id ) );
					$( '#cresume-page-edit' ).attr( 'href', response.data.edit_url );
					$( '#cresume-page-links' ).prop( 'hidden', false );
					window.alert( cresumeAdmin.i18n.pageCreated );
				} else {
					window.alert( ( response && response.data && response.data.message ) || cresumeAdmin.i18n.genericFail );
				}
			} ).fail( function () {
				window.alert( cresumeAdmin.i18n.genericFail );
			} ).always( function () {
				$button.prop( 'disabled', false ).text( original );
			} );
		} );

		// ---- Live preview + sortable (Display panel) --------------------

		var previewTimer = null;

		// The résumé adapts to its container width (container queries), so a
		// narrow preview panel would show a different column layout than a real
		// page. In "desktop" mode we render it at a realistic page width (760px)
		// and scale it down to fit the panel, so the preview matches the front end.
		function fitPreview() {
			var frame = document.getElementById( 'cresume-preview-frame' );
			var preview = document.getElementById( 'cresume-preview' );
			if ( ! frame || ! preview ) {
				return;
			}

			if ( 'desktop' !== frame.getAttribute( 'data-viewport' ) ) {
				preview.style.width = '';
				preview.style.transform = '';
				frame.style.height = '';
				return;
			}

			var target = 760;
			var avail = frame.clientWidth;

			if ( ! avail || avail >= target ) {
				// The panel is already wide enough: render at natural width.
				preview.style.width = '';
				preview.style.transform = 'none';
				frame.style.height = '';
				return;
			}

			var scale = avail / target;
			preview.style.width = target + 'px';
			preview.style.transform = 'scale(' + scale + ')';
			frame.style.height = Math.ceil( preview.scrollHeight * scale ) + 'px';
		}

		function refreshPreview() {
			var $preview = $( '#cresume-preview' );
			if ( ! $preview.length ) {
				return;
			}

			$preview.addClass( 'is-loading' );

			// Post the form natively so the option arrives as a real nested array.
			var payload = $( '#cresume-settings-form' ).serialize() +
				'&action=cresume_preview&nonce=' + encodeURIComponent( cresumeAdmin.nonce );

			$.post( cresumeAdmin.ajaxUrl, payload ).done( function ( response ) {
				if ( response && response.success && response.data ) {
					$preview.html( response.data.html );
					// Re-fit once thumbnails load (they change the height).
					$preview.find( 'img' ).one( 'load', fitPreview );
				}
			} ).always( function () {
				$preview.removeClass( 'is-loading' );
				fitPreview();
			} );
		}

		function schedulePreview() {
			clearTimeout( previewTimer );
			previewTimer = setTimeout( refreshPreview, 250 );
		}

		if ( $( '#cresume-preview' ).length ) {
			// Initial render.
			refreshPreview();

			// Any control in the form updates the preview.
			$( '#cresume-settings-form' ).on( 'change input', 'input, select', schedulePreview );

			// Accent enable/disable when "use theme accent" toggles.
			$( '#cresume-theme-accent' ).on( 'change', function () {
				$( '#cresume-accent' ).prop( 'disabled', this.checked );
			} );

			// Radius value bubble.
			$( '#cresume-radius' ).on( 'input', function () {
				$( this ).siblings( '.cresume-range-val' ).text( this.value + 'px' );
			} );

			// Desktop / Mobile viewport toggle.
			$( '.cresume-viewport-toggle button' ).on( 'click', function () {
				var viewport = $( this ).data( 'viewport' );
				$( '.cresume-viewport-toggle button' ).removeClass( 'is-active' ).attr( 'aria-pressed', 'false' );
				$( this ).addClass( 'is-active' ).attr( 'aria-pressed', 'true' );
				$( '#cresume-preview-frame' ).attr( 'data-viewport', viewport );
				fitPreview();
			} );

			// Keep the scaled desktop preview fitting when the window resizes.
			var fitTimer = null;
			$( window ).on( 'resize', function () {
				clearTimeout( fitTimer );
				fitTimer = setTimeout( fitPreview, 150 );
			} );

			// Sortable sections: keep the hidden order field in sync.
			if ( $.fn.sortable ) {
				$( '#cresume-sections-sortable' ).sortable( {
					handle: '.cresume-drag',
					axis: 'y',
					update: function () {
						var order = $( '#cresume-sections-sortable .cresume-sortable-item' ).map( function () {
							return $( this ).data( 'section' );
						} ).get().join( ',' );
						$( '#cresume-section-order' ).val( order );
						schedulePreview();
					}
				} );
			}
		}

		// Validate GitHub token.
		$( '#cresume-validate-token' ).on( 'click', function () {
			var $status = $( '#cresume-token-status' );
			var token = $.trim( $( '#cresume-github-token' ).val() );

			$status.removeClass( 'is-ok is-fail' ).text( cresumeAdmin.i18n.checking );

			$.post( cresumeAdmin.ajaxUrl, {
				action: 'cresume_validate_token',
				nonce: cresumeAdmin.nonce,
				token: token
			} ).done( function ( response ) {
				if ( response && response.success ) {
					$status.addClass( 'is-ok' ).text( '✓ ' + response.data.message );
				} else {
					$status.addClass( 'is-fail' ).text( '✗ ' + ( ( response && response.data && response.data.message ) || cresumeAdmin.i18n.genericFail ) );
				}
			} ).fail( function () {
				$status.addClass( 'is-fail' ).text( '✗ ' + cresumeAdmin.i18n.genericFail );
			} );
		} );

		$( '#cresume-copy-shortcode' ).on( 'click', function () {
			var $button = $( this );
			var shortcode = $button.data( 'shortcode' );

			function done() {
				var original = $button.text();
				$button.text( cresumeAdmin.i18n.copied );
				setTimeout( function () {
					$button.text( original );
				}, 1500 );
			}

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( shortcode ).then( done );
			} else {
				var input = document.createElement( 'textarea' );
				input.value = shortcode;
				document.body.appendChild( input );
				input.select();
				document.execCommand( 'copy' );
				document.body.removeChild( input );
				done();
			}
		} );
	} );
} )( jQuery );
