/**
 * End-to-end coverage for rebuilding the byline in the classic Authors meta box
 * and in Quick Edit.
 *
 * Both screens rebuild one row per co-author in the browser, and the hidden
 * `coauthors[]` inputs in those rows are what gets saved. js/co-authors-plus.js
 * isn't built or covered by the unit tests, so this needs a browser.
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { getSavedCoAuthors } = require( './helpers/co-authors' );
const { createCoAuthorUser } = require( './helpers/fixtures' );

const BYLINE = [ 'admin', 'B 100%', 'B %zz', 'Cleo Closer' ];

/**
 * The names shown in the rebuilt rows.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {import('@playwright/test').Locator} The name tags.
 */
function tags( page ) {
	return page.locator( '#coauthors-list .coauthor-tag' );
}

/**
 * The inputs that the open form submits as the byline.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {import('@playwright/test').Locator} The inputs.
 */
function submittedInputs( page ) {
	return page.locator(
		'#post input[name="coauthors[]"], .inline-editor input[name="coauthors[]"]'
	);
}

/**
 * Make building the second row fail, whatever the names are.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 */
async function failOnSecondRow( page ) {
	await page.route( '**/js/co-authors-plus.js*', async ( route ) => {
		const response = await route.fetch();
		const script = await response.text();

		await route.fulfill( {
			response,
			body: `( function( $ ) {
				var original = $.fn.autocomplete;
				var calls = 0;
				$.fn.autocomplete = function() {
					if ( this.hasClass( 'coauthor-suggest' ) && ++calls === 2 ) {
						throw new Error( 'Row failed' );
					}
					return original.apply( this, arguments );
				};
			} )( jQuery );\n${ script }`,
		} );
	} );
}

/**
 * Open Quick Edit for a post.
 *
 * @param {import('@playwright/test').Page} page   Playwright page.
 * @param {number}                          postId Post ID.
 * @return {Promise<import('@playwright/test').Locator>} The Quick Edit row.
 */
async function openQuickEdit( page, postId ) {
	const row = page.locator( `#post-${ postId }` );
	await row.hover();
	await row.locator( '.editinline' ).click();
	return page.locator( `#edit-${ postId }` );
}

/**
 * Save the open Quick Edit row and wait for it to close.
 *
 * @param {import('@playwright/test').Locator} quickEditRow The Quick Edit row.
 */
async function saveQuickEdit( quickEditRow ) {
	await quickEditRow.getByRole( 'button', { name: 'Update' } ).click();
	await expect( quickEditRow ).toBeHidden();
}

/**
 * Save the classic editor and wait for the confirmation.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 */
async function saveClassicEditor( page ) {
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#message' ) ).toContainText( 'Post updated' );
}

test.describe( 'Rebuilding the byline outside the block editor', () => {
	let postId;
	let pageErrors;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'cap-classic-editor' );

		const users = {
			e2epercent: 'B 100%',
			e2eoctet: 'B %zz',
			e2ecleo: 'Cleo Closer',
			e2eamp: 'Smith & Jones',
		};
		for ( const [ username, displayName ] of Object.entries( users ) ) {
			await createCoAuthorUser( requestUtils, { username, displayName } );
		}
	} );

	test.beforeEach( async ( { page, requestUtils } ) => {
		const post = await requestUtils.createPost( {
			title: 'Rebuild my byline',
			status: 'publish',
		} );
		postId = post.id;

		await requestUtils.rest( {
			method: 'POST',
			path: `/coauthors/v1/authors/${ postId }`,
			data: { new_authors: 'admin,e2epercent,e2eoctet,e2ecleo' },
		} );

		pageErrors = [];
		page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( 'cap-classic-editor' );
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllUsers();
	} );

	test( 'classic editor keeps names containing a percent sign', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);

		await expect( tags( page ) ).toHaveText( BYLINE );
		await expect( submittedInputs( page ) ).toHaveCount( BYLINE.length );

		// Editing a row and leaving it unchanged keeps the name as it was.
		await tags( page ).nth( 1 ).click();
		const input = page.locator( '#coauthors-list .coauthor-suggest' );
		await expect( input.nth( 1 ) ).toHaveValue( 'B 100%' );
		await input.nth( 1 ).blur();

		await saveClassicEditor( page );
		expect( await getSavedCoAuthors( requestUtils, postId ) ).toEqual(
			BYLINE
		);
		expect( pageErrors ).toEqual( [] );
	} );

	test( 'classic editor adds names containing a percent sign from search', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/coauthors/v1/authors/${ postId }`,
			data: { new_authors: 'admin' },
		} );
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);

		const names = [ 'admin' ];
		for ( const [ username, displayName ] of [
			[ 'e2epercent', 'B 100%' ],
			[ 'e2eoctet', 'B %zz' ],
		] ) {
			const suggest = page
				.locator( '#coauthors-list .coauthor-suggest' )
				.last();
			await suggest.click();
			await suggest.pressSequentially( username );
			await page
				.locator( 'ul.ui-autocomplete:visible li', {
					hasText: displayName,
				} )
				.click();

			names.push( displayName );
			await expect( tags( page ) ).toHaveText( names );
		}
		await expect( submittedInputs( page ) ).toHaveCount( names.length );

		await saveClassicEditor( page );
		expect( await getSavedCoAuthors( requestUtils, postId ) ).toEqual(
			names
		);
		expect( pageErrors ).toEqual( [] );
	} );

	test( 'classic editor shows names containing an ampersand as typed', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/coauthors/v1/authors/${ postId }`,
			data: { new_authors: 'admin' },
		} );
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);

		// WordPress stores this name as "Smith &amp; Jones".
		const suggest = page
			.locator( '#coauthors-list .coauthor-suggest' )
			.last();
		await suggest.click();
		await suggest.pressSequentially( 'e2eamp' );
		const suggestion = page.locator( 'ul.ui-autocomplete:visible li' );
		await expect( suggestion ).toHaveText( [ 'Smith & Jones' ] );
		await suggestion.click();
		await expect( tags( page ) ).toHaveText( [ 'admin', 'Smith & Jones' ] );

		await tags( page ).nth( 1 ).click();
		await expect(
			page.locator( '#coauthors-list .coauthor-suggest' ).nth( 1 )
		).toHaveValue( 'Smith & Jones' );
		expect( pageErrors ).toEqual( [] );
	} );

	test( 'classic editor shows a chosen name as text, not markup', async ( {
		admin,
		page,
	} ) => {
		const name = '<img src="x" onerror="window.capInjected = true">Evil';

		// Whatever the search returns, the name must not become markup.
		await page.route(
			/admin-ajax\.php\?.*action=coauthors_ajax_suggest/,
			( route ) =>
				route.fulfill( {
					json: [
						{
							id: 1,
							login: 'e2ecleo',
							label: name,
							value: name,
							email: 'e2ecleo@example.com',
							nicename: 'e2ecleo',
							avatar: '',
						},
					],
				} )
		);
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);

		// Editing an existing row replaces its name with the chosen one.
		await tags( page ).nth( 1 ).click();
		const input = page
			.locator( '#coauthors-list .coauthor-suggest' )
			.nth( 1 );
		await input.fill( '' );
		await input.pressSequentially( 'cleo' );
		await page.locator( 'ul.ui-autocomplete:visible li' ).click();

		// Core sends names encoded; raw markup is reduced to its text.
		await expect( tags( page ).nth( 1 ) ).toHaveText( 'Evil' );
		await expect(
			tags( page ).nth( 1 ).locator( 'img:not(.coauthor-gravatar)' )
		).toHaveCount( 0 );
		expect(
			await page.evaluate( () => window.capInjected )
		).toBeUndefined();
	} );

	test( 'Quick Edit keeps names containing a percent sign', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'edit.php' );
		const quickEditRow = await openQuickEdit( page, postId );

		await expect( tags( page ) ).toHaveText( BYLINE );
		await expect( submittedInputs( page ) ).toHaveCount( BYLINE.length );

		await saveQuickEdit( quickEditRow );
		expect( await getSavedCoAuthors( requestUtils, postId ) ).toEqual(
			BYLINE
		);
		expect( pageErrors ).toEqual( [] );
	} );

	test( 'classic editor saves the whole byline when a row cannot be rebuilt', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await failOnSecondRow( page );
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);
		expect( pageErrors ).toContain( 'Row failed' );
		await expect( submittedInputs( page ) ).toHaveCount( BYLINE.length );

		await saveClassicEditor( page );
		expect( await getSavedCoAuthors( requestUtils, postId ) ).toEqual(
			BYLINE
		);
	} );

	test( 'Quick Edit keeps the whole byline when a row cannot be rebuilt', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await failOnSecondRow( page );
		await admin.visitAdminPage( 'edit.php' );
		const quickEditRow = await openQuickEdit( page, postId );
		expect( pageErrors ).toContain( 'Row failed' );
		await expect( submittedInputs( page ) ).toHaveCount( 0 );

		await saveQuickEdit( quickEditRow );
		expect( await getSavedCoAuthors( requestUtils, postId ) ).toEqual(
			BYLINE
		);
	} );
} );
