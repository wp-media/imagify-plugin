window.imagify = window.imagify || {};

jQuery.extend( window.imagify, {
	concat: ajaxurl.indexOf( '?' ) > 0 ? '&' : '?',
	log:    function( content ) {
		if ( undefined !== console ) {
			console.log( content ); // eslint-disable-line no-console
		}
	},
	info:   function( content ) {
		if ( undefined !== console ) {
			console.info( content ); // eslint-disable-line no-console
		}
	},
	openModal: function( $link ) {
		var target = $link.data( 'target' ) || $link.attr( 'href' ),
			$target = jQuery( target );

		// Remember the opener, to give the focus back to it when the modal closes.
		$target.data( 'imagifyOpener', $link.get( 0 ) );

		// Finish a running animation first (quick reopening, or two calls for one click like in the media grid): the modal would stay hidden until it ends.
		$target.stop( true, true ).css( 'display', 'flex' ).hide().fadeIn( 400 ).attr( {
			'aria-hidden': 'false',
			'tabindex':    '0'
		} ).trigger('focus').removeAttr( 'tabindex' ).addClass( 'modal-is-open' ).trigger( 'modalOpened.imagify' );

		jQuery( 'body' ).addClass( 'imagify-modal-is-open' );
	},
	template: function( id ) {
		if ( undefined === _ ) {
			// No need to load underscore everywhere if we don't use it.
			return '';
		}

		return _.memoize( function( data ) {
			var compiled,
				options = {
					evaluate:    /<#([\s\S]+?)#>/g,
					interpolate: /\{\{\{([\s\S]+?)\}\}\}/g,
					escape:      /\{\{([^}]+?)\}\}(?!\})/g,
					variable:    'data'
				};

			return function() {
				compiled = compiled || _.template( jQuery( '#tmpl-' + id ).html(), null, options );
				data     = data || {};
				return compiled( data );
			};
		} );
	}
} );


// Imagify light modal =============================================================================
(function($, d, w, undefined) { // eslint-disable-line no-unused-vars, no-shadow, no-shadow-restricted-names

	var inertElements = [],
		focusableParents = [],
		visibilityObserver;

	/**
	 * Undo what `isolateModal()` did.
	 */
	function releasePage() {
		if ( visibilityObserver ) {
			visibilityObserver.disconnect();
		}

		inertElements.forEach( function( element ) {
			element.inert = false;
		} );
		focusableParents.forEach( function( element ) {
			element.setAttribute( 'tabindex', '0' );
		} );

		inertElements = [];
		focusableParents = [];
	}

	/**
	 * Make the content of a container inert, except the given elements.
	 *
	 * @param {Element}   container The element to go through.
	 * @param {Element[]} kept      The elements that must stay usable.
	 */
	function makeInertExcept( container, kept ) {
		Array.prototype.forEach.call( container.children, function( child ) {
			if ( kept.indexOf( child ) > -1 || child.inert ) {
				return;
			}

			if ( ! kept.some( function( element ) {
				return child.contains( element );
			} ) ) {
				child.inert = true;
				inertElements.push( child );
				return;
			}

			// A parent of a kept element cannot be inert, but it can take the focus itself, like the WordPress media modal.
			if ( '0' === child.getAttribute( 'tabindex' ) ) {
				child.setAttribute( 'tabindex', '-1' );
				focusableParents.push( child );
			}

			makeInertExcept( child, kept );
		} );
	}

	/**
	 * Make the page behind the modal inert, so the focus cannot reach it.
	 * Catching the Tab key is not enough: the payment view is an iframe from another domain, its key events never get here.
	 *
	 * @param {Element} modal The modal being opened.
	 */
	function isolateModal( modal ) {
		// WordPress shows its "session expired" login form over the modal: keep it usable.
		var sessionExpired = d.getElementById( 'wp-auth-check-wrap' );

		releasePage();
		makeInertExcept( d.body, sessionExpired ? [ modal, sessionExpired ] : [ modal ] );

		// The modal can disappear without being closed, with the WordPress media modal that contains it: don't leave the page inert.
		visibilityObserver = new ResizeObserver( function() {
			if ( ! modal.getClientRects().length ) {
				releasePage();
				d.body.classList.remove( 'imagify-modal-is-open' );
				$( modal ).find( '.close-btn' ).trigger( 'click.imagify' );
			}
		} );
		visibilityObserver.observe( modal );
	}

	// Accessibility.
	$( '.imagify-modal' ).attr( 'aria-hidden', 'true' );

	$( d )
		// On click on modal trigger, open modal.
		.on( 'click.imagify', '.imagify-modal-trigger', function( e ) {
			e.preventDefault();
			w.imagify.openModal( $( this ) );
		} )
		.on( 'modalOpened.imagify', '.imagify-modal', function() {
			isolateModal( this );
		} )
		// On click on close button, close modal.
		.on( 'click.imagify', '.imagify-modal .close-btn', function() {
			var $modal = $( this ).closest( '.imagify-modal' ),
				modal    = $modal.get( 0 ),
				openerEl = $modal.data( 'imagifyOpener' );

			$modal.removeClass( 'modal-is-open' );

			// Before giving the focus back: an inert opener cannot take it.
			releasePage();

			// Give the focus back to the opener on every close, whatever the focused element is: after `Esc` or a click outside, the focus is on `<body>`, not inside the modal.
			if ( openerEl && d.body.contains( openerEl ) ) {
				openerEl.focus();
			}

			// Chrome blocks `aria-hidden` on an element that still contains the focused element: blur it when the opener could not take the focus (modal opened by code, or opener not focusable).
			if ( modal.contains( d.activeElement ) ) {
				d.activeElement.blur();
			}

			$modal.fadeOut( 400 ).attr( 'aria-hidden', 'true' ).trigger( 'modalClosed.imagify' );

			$( 'body' ).removeClass( 'imagify-modal-is-open' );
		} )
		// On click on dropped layer of modal, close modal.
		.on( 'click.imagify', '.imagify-modal', function( e ) {
			$( e.target ).filter( '.modal-is-open' ).find( '.close-btn' ).trigger( 'click.imagify' );
		} );

	// `Esc` key binding, close modal. Capture phase: when the modal is inside the WordPress media modal, `Esc` must not close both.
	d.addEventListener( 'keydown', function( e ) {
		var isForModal = 'Escape' === e.key && Array.prototype.some.call( d.querySelectorAll( '.imagify-modal.modal-is-open' ), function( modal ) {
			// Another dialog shown over the modal keeps its own `Esc`.
			return modal.contains( e.target ) || e.target.contains( modal );
		} );

		if ( isForModal ) {
			e.preventDefault();
			e.stopPropagation();
			$( '.imagify-modal.modal-is-open' ).find( '.close-btn' ).trigger( 'click.imagify' );
		}
	}, true );

} )(jQuery, document, window);
