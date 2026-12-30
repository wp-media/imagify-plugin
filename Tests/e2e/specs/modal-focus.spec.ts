import { test, expect, type Page } from '@playwright/test';
import { loginAsAdmin } from '../fixtures/auth';
import { hasApiKey, wpCli } from '../fixtures/wp-cli';

/**
 * Press a key several times and return where the focus lands each time: 'inside' or 'outside' the open modal,
 * or 'none' when no element of the page has it (`<body>`, browser toolbar).
 */
async function pressAndLocateFocus( page: Page, key: string, times = 20 ): Promise<string[]> {
	const places: string[] = [];

	for ( let i = 0; i < times; i++ ) {
		await page.keyboard.press( key );
		places.push( await page.evaluate( () => {
			const active = document.activeElement;

			if ( ! active || active === document.body ) {
				return 'none';
			}
			return active.closest( '.imagify-modal.modal-is-open' ) ? 'inside' : 'outside';
		} ) );
	}

	return places;
}

/**
 * Tab and Shift+Tab never reach the page behind the modal, and do reach the modal.
 */
async function expectFocusTrapped( page: Page ) {
	for ( const key of [ 'Tab', 'Shift+Tab' ] ) {
		const places = await pressAndLocateFocus( page, key );

		expect( places, key ).not.toContain( 'outside' );
		expect( places, key ).toContain( 'inside' );
	}
}

/**
 * Upgrade modal — focus handling (#1062).
 *
 * Chrome logs "Blocked aria-hidden on an element because its descendant retained focus"
 * when `aria-hidden="true"` is set on an element that still contains the focused element.
 * `assets/js/admin.js` (closing a modal) and `assets/js/pricing-modal.js` (switching views)
 * must therefore move the focus out of the element before hiding it, and send it somewhere
 * useful:
 *   - when the modal closes, back to the element that opened it,
 *   - when a view is replaced by another one, into the new view.
 *
 * Like `pricing-modal-layout.spec.ts`, the upgrade modal only renders for an account in a
 * specific plan/quota state, so the spec skips when that state is not available.
 *
 * Related issue: #1062
 */
test.describe( 'Upgrade modal — focus handling (#1062)', () => {
	const MODAL = '#imagify-pricing-modal';
	// The settings-page CTA: the admin-bar "Upgrade Plan" item uses the same trigger classes but sits in a hidden hover submenu.
	const TRIGGER = '.imagify-upsell-cta[data-target="#imagify-pricing-modal"]';

	test.beforeEach( async ( { page } ) => {
		test.skip( ! hasApiKey(), 'IMAGIFY_TESTS_API_KEY not set — cannot reach an account/quota state that renders the upgrade modal' );

		// Chrome reports "Blocked aria-hidden" itself, not through `console.*`, so record the condition it blocks
		// directly: `aria-hidden="true"` set on an element that contains the focused element.
		await page.addInitScript( () => {
			const win = window as Window & { imagifyBlockedAriaHidden?: string[] };
			const setAttribute = Element.prototype.setAttribute;

			win.imagifyBlockedAriaHidden = [];
			Element.prototype.setAttribute = function ( name: string, value: string ) {
				if ( 'aria-hidden' === name && 'true' === String( value ) && this.contains( document.activeElement ) && document.activeElement !== document.body ) {
					win.imagifyBlockedAriaHidden?.push( this.id || this.className || this.tagName );
				}
				return setAttribute.call( this, name, value );
			};
		} );

		await loginAsAdmin( page );
		await page.goto( '/wp-admin/options-general.php?page=imagify' );
		await page.waitForLoadState( 'networkidle' );

		const triggerCount = await page.locator( TRIGGER ).count();
		test.skip( triggerCount === 0, 'Configured account\'s plan/quota state does not render the upgrade modal trigger (see Imagify_Views::get_user_info()) — needs a free-plan test account with quota remaining.' );
	} );

	/**
	 * Elements that got `aria-hidden="true"` while they contained the focused element.
	 */
	function blockedAriaHidden( page: Page ) {
		return page.evaluate( () => ( window as Window & { imagifyBlockedAriaHidden?: string[] } ).imagifyBlockedAriaHidden ?? [] );
	}

	/**
	 * Open the modal from its trigger and go to the payment view, by choosing a plan.
	 */
	async function openModalAndChoosePlan( page: Page ) {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();

		// The plans come from the Imagify API, wait for them to be listed.
		const planButton = page.locator( `${ MODAL } .imagify-payment-btn-select-plan` ).first();
		await expect( planButton ).toBeVisible( { timeout: 15000 } );
		await planButton.click();

		await expect( page.locator( '#imagify-payment-process-view' ) ).toBeVisible();
	}

	test( 'toggling monthly/yearly does not focus an element inside an aria-hidden view', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();

		const toggle = page.locator( '#imagify-toggle-plan' );
		await toggle.focus();
		await page.keyboard.press( 'Space' );

		await expect( toggle ).toBeFocused();
		await expect( page.locator( '#imagify-plans-selection-view' ) ).toHaveAttribute( 'aria-hidden', 'false' );
	} );

	test( 'choosing a plan moves the focus into the payment view', async ( { page } ) => {
		await openModalAndChoosePlan( page );

		await expect.poll( () => page.evaluate( () => {
			const view = document.querySelector( '#imagify-payment-process-view' );
			return !! view && view.contains( document.activeElement );
		} ) ).toBe( true );

		expect( await blockedAriaHidden( page ) ).toEqual( [] );
	} );

	test( 'closing with the close button gives the focus back to the trigger', async ( { page } ) => {
		await openModalAndChoosePlan( page );

		await page.locator( `${ MODAL } .close-btn` ).click();

		await expect( page.locator( MODAL ) ).toBeHidden();
		await expect( page.locator( TRIGGER ) ).toBeFocused();
		expect( await blockedAriaHidden( page ) ).toEqual( [] );
	} );

	test( 'closing with Esc gives the focus back to the trigger', async ( { page } ) => {
		await openModalAndChoosePlan( page );

		await page.keyboard.press( 'Escape' );

		await expect( page.locator( MODAL ) ).toBeHidden();
		await expect( page.locator( TRIGGER ) ).toBeFocused();
		expect( await blockedAriaHidden( page ) ).toEqual( [] );
	} );

	test( 'closing with a click outside gives the focus back to the trigger', async ( { page } ) => {
		await openModalAndChoosePlan( page );

		// The modal layer covers the whole viewport and the white box is centered: the left edge of the layer is outside the box.
		await page.locator( MODAL ).click( { position: { x: 5, y: 450 } } );

		await expect( page.locator( MODAL ) ).toBeHidden();
		await expect( page.locator( TRIGGER ) ).toBeFocused();
		expect( await blockedAriaHidden( page ) ).toEqual( [] );
	} );

	test( 'Tab stays in the modal on the plans view (#1383)', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( `${ MODAL } .imagify-payment-btn-select-plan` ).first() ).toBeVisible( { timeout: 15000 } );

		await expectFocusTrapped( page );
	} );

	test( 'Tab stays in the modal on the payment view (#1383)', async ( { page } ) => {
		await openModalAndChoosePlan( page );

		await expectFocusTrapped( page );
	} );
} );

/**
 * Focus trap of the modals that do not need an API key.
 *
 * Related issue: #1383
 */
test.describe( 'Modals — focus trap (#1383)', () => {
	const MODAL = '#imagify-analytics-info-modal';
	const TRIGGER = `.imagify-modal-trigger[href="${ MODAL }"]`;

	test.beforeEach( async ( { page } ) => {
		await loginAsAdmin( page );
		await page.goto( '/wp-admin/options-general.php?page=imagify' );
	} );

	test( 'Tab stays in the modal, and the page works again once it is closed', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();

		await expectFocusTrapped( page );

		// At once, not after the closing animation.
		expect( await page.evaluate( ( [ modal, trigger ] ) => {
			document.querySelector<HTMLElement>( `${ modal } .close-btn` )?.click();

			return {
				openerFocused: document.activeElement === document.querySelector( trigger ),
				inert: document.querySelectorAll( '[inert]' ).length,
			};
		}, [ MODAL, TRIGGER ] ) ).toEqual( { openerFocused: true, inert: 0 } );
	} );

	test( 'elements that are already inert stay inert after closing', async ( { page } ) => {
		await page.evaluate( () => document.querySelector( '#wpfooter' )?.setAttribute( 'inert', '' ) );

		await page.locator( TRIGGER ).click();
		await expect( page.locator( '#adminmenumain' ) ).toHaveAttribute( 'inert' );
		await page.keyboard.press( 'Escape' );

		await expect( page.locator( '#adminmenumain' ) ).not.toHaveAttribute( 'inert' );
		await expect( page.locator( '#wpfooter' ) ).toHaveAttribute( 'inert' );
	} );

	test( 'the page is released when the modal is removed without being closed', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( '#adminmenumain' ) ).toHaveAttribute( 'inert' );

		await page.evaluate( ( modal ) => document.querySelector( modal )?.remove(), MODAL );

		await expect( page.locator( '[inert]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'body' ) ).not.toHaveClass( /imagify-modal-is-open/ );
	} );

	test( 'the modal can be opened again while it is still fading out', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();

		// In one go, to be faster than the closing animation.
		await page.evaluate( ( [ modal, trigger ] ) => {
			document.querySelector<HTMLElement>( `${ modal } .close-btn` )?.click();
			document.querySelector<HTMLElement>( trigger )?.click();
		}, [ MODAL, TRIGGER ] );

		await page.waitForTimeout( 1000 );
		await expect( page.locator( MODAL ) ).toBeVisible();
		await expectFocusTrapped( page );
	} );

	test( 'Esc in a dialog shown over the modal does not close the modal', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();

		await page.evaluate( () => {
			const dialog = document.createElement( 'div' );

			dialog.innerHTML = '<button type="button">Other dialog</button>';
			dialog.addEventListener( 'keydown', () => dialog.remove() );
			document.body.append( dialog );
			dialog.querySelector( 'button' )?.focus();
		} );
		await page.keyboard.press( 'Escape' );

		await expect( page.getByRole( 'button', { name: 'Other dialog' } ) ).toHaveCount( 0 );
		await expect( page.locator( `${ MODAL }.modal-is-open` ) ).toBeVisible();
	} );

	test( 'the session expired dialog stays usable over the modal', async ( { page } ) => {
		await page.locator( TRIGGER ).click();
		await expect( page.locator( '#adminmenumain' ) ).toHaveAttribute( 'inert' );

		// WordPress removes this class when the session expires.
		await page.evaluate( () => document.querySelector( '#wp-auth-check-wrap' )?.classList.remove( 'hidden' ) );

		await expect( page.locator( '#wp-auth-check' ) ).toBeVisible();
		expect( await page.evaluate( () => !! document.querySelector( '#wp-auth-check-wrap' )?.closest( '[inert]' ) ) ).toBe( false );
	} );
} );

/**
 * In the media grid, the comparison modal is printed inside the WordPress media modal.
 *
 * Related issue: #1383
 */
test.describe( 'Comparison modal in the media grid — focus trap (#1383)', () => {
	const MODAL = '#imagify-comparison-modal';
	const TRIGGER = '#imagify-media-frame-comparison-btn';
	let attachmentId = '';

	test.beforeAll( () => {
		// An attachment that looks optimized and has a backup, so the "Compare" button is printed.
		attachmentId = wpCli( `eval '
			$upload = wp_upload_dir();
			$file   = $upload["path"] . "/imagify-focus-trap.jpg";
			copy( IMAGIFY_PATH . "assets/images/mushrooms-original.jpg", $file );
			$id = wp_insert_attachment( [ "post_mime_type" => "image/jpeg", "post_title" => "Imagify focus trap" ], $file );
			wp_update_attachment_metadata( $id, [ "width" => 1220, "height" => 350, "file" => _wp_relative_upload_path( $file ), "sizes" => [] ] );
			$backup = get_imagify_attachment_backup_path( $file );
			wp_mkdir_p( dirname( $backup ) );
			copy( $file, $backup );
			$size = [ "original_size" => 343040, "optimized_size" => 108544, "percent" => 68.36 ];
			update_post_meta( $id, "_imagify_data", [ "sizes" => [ "full" => [ "success" => true ] + $size ], "stats" => $size ] );
			update_post_meta( $id, "_imagify_status", "success" );
			update_post_meta( $id, "_imagify_optimization_level", 1 );
			echo $id;
		'` ).trim().split( '\n' ).pop() ?? '';
	} );

	test.afterAll( () => {
		if ( attachmentId ) {
			wpCli( `post delete ${ attachmentId } --force` );
		}
	} );

	test.beforeEach( async ( { page } ) => {
		await loginAsAdmin( page );
		await page.goto( '/wp-admin/upload.php?mode=grid' );
		await page.locator( `.attachment[data-id="${ attachmentId }"]` ).click();
		await page.locator( TRIGGER ).click();
		await expect( page.locator( MODAL ) ).toBeVisible();
	} );

	test( 'Tab stays in the modal', async ( { page } ) => {
		await expectFocusTrapped( page );
	} );

	test( 'Esc closes the comparison only, not the media modal', async ( { page } ) => {
		await page.locator( `${ MODAL } .close-btn` ).focus();
		await page.keyboard.press( 'Escape' );

		await expect( page.locator( MODAL ) ).toBeHidden();
		await expect( page.locator( '.media-modal' ) ).toBeVisible();
		await expect( page.locator( '.media-modal' ) ).toHaveAttribute( 'tabindex', '0' );
		await expect( page.locator( TRIGGER ) ).toBeFocused();
	} );

	test( 'the session expired dialog stays usable over the modal', async ( { page } ) => {
		await page.evaluate( () => document.querySelector( '#wp-auth-check-wrap' )?.classList.remove( 'hidden' ) );

		await expect( page.locator( '#wp-auth-check' ) ).toBeVisible();
		expect( await page.evaluate( () => !! document.querySelector( '#wp-auth-check' )?.closest( '[inert]' ) ) ).toBe( false );
	} );

	test( 'the page is released when the media modal closes with the comparison open', async ( { page } ) => {
		await page.goBack();

		await expect( page.locator( '.media-modal' ) ).toBeHidden();
		await expect( page.locator( '[inert]' ) ).toHaveCount( 0 );
		await expect( page.locator( '.imagify-modal.modal-is-open' ) ).toHaveCount( 0 );
	} );
} );
