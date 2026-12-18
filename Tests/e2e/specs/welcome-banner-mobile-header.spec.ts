import { test, expect } from '@playwright/test';
import { loginAsAdmin } from '../fixtures/auth';
import { wpCli } from '../fixtures/wp-cli';
import { screenshotElement } from '../fixtures/screenshot';

/**
 * Welcome banner header on small screens.
 *
 * AC #1355: at 600px and below the logo and the headline stack, the headline
 * wraps in 3 lines at most, the dismiss button does not touch the logo or the
 * headline, and the desktop layout stays a single row.
 *
 * Same state setup as welcome-banner-full-width.spec.ts: the API key is
 * backed up and blanked server-side, and restored afterwards.
 *
 * Related issue: #1355
 */

const VIEWPORTS = [
	{ width: 320, stacked: true },
	{ width: 375, stacked: true },
	{ width: 440, stacked: true },
	{ width: 600, stacked: true },
	{ width: 782, stacked: false },
];

test.describe( 'Welcome banner header — small screens (#1355)', () => {
	test.beforeAll( () => {
		wpCli(
			`eval '$s = (array) get_option( "imagify_settings", [] ); update_option( "imagify_e2e_1355_api_key_backup", $s["api_key"] ?? "", false ); $s["api_key"] = ""; update_option( "imagify_settings", $s ); \\Imagify\\Notices\\Notices::renew_notice( "welcome-steps", get_user_by( "login", "admin" )->ID );'`,
		);
	} );

	test.afterAll( () => {
		wpCli(
			`eval '$s = (array) get_option( "imagify_settings", [] ); $s["api_key"] = (string) get_option( "imagify_e2e_1355_api_key_backup", "" ); update_option( "imagify_settings", $s ); delete_option( "imagify_e2e_1355_api_key_backup" ); \\Imagify\\Notices\\Notices::renew_notice( "welcome-steps", get_user_by( "login", "admin" )->ID );'`,
		);
	} );

	test.beforeEach( async ( { page } ) => {
		await loginAsAdmin( page );
	} );

	for ( const { width, stacked } of VIEWPORTS ) {
		test( `header layout at ${ width }px`, async ( { page } ) => {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( '/wp-admin/plugins.php', { waitUntil: 'networkidle' } );

			const banner   = page.locator( '.imagify-welcome' );
			const logo     = banner.locator( '.imagify-logo' );
			const baseline = banner.locator( '.baseline' );
			const dismiss  = banner.locator( '.imagify-welcome-remove' );

			await expect( banner ).toBeVisible();

			const logoBox     = await logo.boundingBox();
			const baselineBox = await baseline.boundingBox();
			const dismissBox  = await dismiss.boundingBox();

			expect( logoBox ).not.toBeNull();
			expect( baselineBox ).not.toBeNull();
			expect( dismissBox ).not.toBeNull();

			if ( stacked ) {
				// Headline sits below the logo and wraps in 3 lines at most.
				expect( baselineBox!.y ).toBeGreaterThanOrEqual( logoBox!.y + logoBox!.height );

				const lineHeight = await baseline.evaluate( ( el ) => parseFloat( getComputedStyle( el ).lineHeight ) || parseFloat( getComputedStyle( el ).fontSize ) * 1.4 );
				expect( baselineBox!.height ).toBeLessThanOrEqual( lineHeight * 3 + 1 );
			} else {
				// Desktop: logo and headline share one row.
				expect( baselineBox!.x ).toBeGreaterThanOrEqual( logoBox!.x + logoBox!.width );
			}

			// Stacked layout: the dismiss button never overlaps the headline or the logo.
			for ( const box of stacked ? [ logoBox!, baselineBox! ] : [] ) {
				const overlaps = dismissBox!.x < box.x + box.width
					&& dismissBox!.x + dismissBox!.width > box.x
					&& dismissBox!.y < box.y + box.height
					&& dismissBox!.y + dismissBox!.height > box.y;
				expect( overlaps ).toBe( false );
			}

			await screenshotElement( page, `welcome-banner-header-${ width }`, banner );
		} );
	}

	test( 'dismiss button still dismisses the banner at 440px', async ( { page } ) => {
		await page.setViewportSize( { width: 440, height: 900 } );
		await page.goto( '/wp-admin/plugins.php', { waitUntil: 'networkidle' } );

		const saved = page.waitForResponse( ( response ) => response.url().includes( 'admin-ajax.php' ) );

		await page.locator( '.imagify-welcome .imagify-welcome-remove' ).click();
		await saved;
		await expect( page.locator( '.imagify-welcome' ) ).toHaveCount( 0 );
		await page.goto( '/wp-admin/plugins.php', { waitUntil: 'networkidle' } );

		await expect( page.locator( '.imagify-welcome' ) ).toHaveCount( 0 );
	} );
} );
