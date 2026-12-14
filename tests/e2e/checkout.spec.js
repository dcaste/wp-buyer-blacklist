const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const fixture = JSON.parse( process.env.E2E_FIXTURE || '{}' );
const siteDir = process.env.E2E_SITE_DIR || '';
const orderCountScript = path.resolve( __dirname, 'order-count.php' );

function countOrdersForEmail( email ) {
	const output = execFileSync( 'php', [ orderCountScript, email ], {
		env: { ...process.env, WP_E2E_SITE_DIR: siteDir },
		encoding: 'utf8',
	} );
	return Number.parseInt( output.trim(), 10 );
}

async function addProductToCart( page ) {
	await page.goto( `/?add-to-cart=${ fixture.productId }` );
	await page.waitForLoadState( 'networkidle' );
}

async function fillClassicCheckout( page, email ) {
	await page.goto( fixture.classicCheckoutUrl );
	await page.locator( '#billing_first_name' ).fill( 'Alex' );
	await page.locator( '#billing_last_name' ).fill( 'Buyer' );
	await page.locator( '#billing_address_1' ).fill( '100 Main Street' );
	await page.locator( '#billing_city' ).fill( 'Los Angeles' );
	const stateSelect = page.locator( 'select#billing_state' );
	if ( ( await stateSelect.count() ) > 0 ) {
		await stateSelect.selectOption( 'CA' );
	}
	await page.locator( '#billing_postcode' ).fill( '90001' );
	const phone = page.locator( '#billing_phone' );
	if ( ( await phone.count() ) > 0 && ( await phone.isVisible() ) ) {
		await phone.fill( '5551234567' );
	}
	await page.locator( '#billing_email' ).fill( email );
}

async function fillBlockCheckout( page, email ) {
	await page.goto( fixture.blockCheckoutUrl );
	await page.locator( '#email' ).waitFor( { state: 'visible' } );
	await page.locator( '#email' ).fill( email );
	await page.locator( '#billing-first_name' ).fill( 'Alex' );
	await page.locator( '#billing-last_name' ).fill( 'Buyer' );
	await page.locator( '#billing-address_1' ).fill( '100 Main Street' );
	await page.locator( '#billing-city' ).fill( 'Los Angeles' );
	const stateSelect = page.locator( '#billing-state' );
	if ( ( await stateSelect.count() ) > 0 ) {
		const tagName = await stateSelect.evaluate( ( el ) => el.tagName );
		if ( tagName === 'SELECT' ) {
			await stateSelect.selectOption( 'CA' );
		} else {
			await stateSelect.fill( 'CA' );
		}
	}
	await page.locator( '#billing-postcode' ).fill( '90001' );
}

test.describe( 'Classic checkout enforcement', () => {
	test( 'allows a permitted Buyer to place an order', async ( { page } ) => {
		const email = 'permitted-classic@example.test';
		await addProductToCart( page );
		await fillClassicCheckout( page, email );

		await page.locator( '#place_order' ).click();

		await expect( page ).toHaveURL( /order-received/ );
		await expect( page.locator( 'body' ) ).toContainText(
			/Thank you\. Your order has been received/i
		);
		expect( countOrdersForEmail( email ) ).toBe( 1 );
	} );

	test( 'blocks a blacklisted Buyer with the configured message and creates no order', async ( {
		page,
	} ) => {
		await addProductToCart( page );
		await fillClassicCheckout( page, fixture.blockedEmail );

		await page.locator( '#place_order' ).click();

		await expect(
			page.locator(
				'.woocommerce-error, .wc-block-components-notice-banner.is-error, [role="alert"]'
			)
		).toContainText( fixture.blockMessage );
		expect( page.url() ).not.toContain( 'order-received' );
		expect( countOrdersForEmail( fixture.blockedEmail ) ).toBe( 0 );
	} );
} );

test.describe( 'Checkout Block enforcement', () => {
	test( 'allows a permitted Buyer to place an order', async ( { page } ) => {
		const email = 'permitted-block@example.test';
		await addProductToCart( page );
		await fillBlockCheckout( page, email );

		await page
			.locator( '.wc-block-components-checkout-place-order-button' )
			.click();

		await expect( page ).toHaveURL( /order-received/ );
		await expect( page.locator( 'body' ) ).toContainText(
			/Thank you\. Your order has been received/i
		);
		expect( countOrdersForEmail( email ) ).toBe( 1 );
	} );

	test( 'blocks a blacklisted Buyer with the configured message and creates no order', async ( {
		page,
	} ) => {
		await addProductToCart( page );
		await fillBlockCheckout( page, fixture.blockedEmail );

		await page
			.locator( '.wc-block-components-checkout-place-order-button' )
			.click();

		await expect(
			page.locator( '.wc-block-components-notice-banner.is-error' )
		).toContainText( fixture.blockMessage );
		expect( page.url() ).not.toContain( 'order-received' );
		expect( countOrdersForEmail( fixture.blockedEmail ) ).toBe( 0 );
	} );
} );
