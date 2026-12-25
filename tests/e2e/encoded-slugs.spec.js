/**
 * End-to-end coverage for co-authors whose slug is stored percent-encoded.
 *
 * Non-ASCII slugs are stored that way, and the octets can also stand for
 * characters that are reserved in a URL. In each editing screen, the search
 * request must carry every slug whole in `existing_authors`, authors already on
 * the post must be left out of the results, and saving must keep the byline.
 */

const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	addCoAuthor,
	coAuthorChip,
	getCoAuthorNames,
	getSavedCoAuthors,
	openAuthorsPanel,
} = require( './helpers/co-authors' );

// The fixture plugin creates these.
const JAPANESE = {
	displayName: 'Encoded Yamada',
	slug: '%e5%b1%b1%e7%94%b0',
};
const RESERVED = {
	displayName: 'Encoded Reserved',
	slug: 'q%26a%3d1%2f2%3f3%234%2c5',
};
const ARABIC = {
	displayName: 'Encoded Muhammad',
	slug: '%d9%85%d8%ad%d9%85%d8%af',
};
const BYLINE = [ 'admin', JAPANESE.displayName, RESERVED.displayName ];
const EXISTING = [ 'admin', JAPANESE.slug, RESERVED.slug ].join( ',' );

/**
 * Wait for a co-author search request.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {string}                          text Text found in the request URL.
 * @param {string}                          key  Parameter holding the search text.
 * @param {string}                          term Search text.
 * @return {Promise<Object>} The request's query parameters.
 */
async function waitForSearch( page, text, key, term ) {
	const request = await page.waitForRequest( ( candidate ) => {
		const url = candidate.url();
		return (
			decodeURIComponent( url ).includes( text ) &&
			new URL( url ).searchParams.get( key ) === term
		);
	} );
	return Object.fromEntries( new URL( request.url() ).searchParams );
}

/**
 * Add an author with the classic autocomplete.
 *
 * @param {import('@playwright/test').Page}    page      Playwright page.
 * @param {import('@playwright/test').Locator} container Element holding the co-authors control.
 * @param {string}                             name      Display name.
 */
async function addClassicCoAuthor( page, container, name ) {
	const suggest = container.locator( '.coauthor-suggest' ).last();
	await suggest.click();
	await suggest.pressSequentially( name );
	await page
		.locator( 'ul.ui-autocomplete:visible li', { hasText: name } )
		.click();
	await expect(
		container.locator( '.coauthor-tag', { hasText: name } )
	).toBeVisible();
}

/**
 * Search with the classic autocomplete, and check the request and the results.
 *
 * @param {import('@playwright/test').Page}    page      Playwright page.
 * @param {import('@playwright/test').Locator} container Element holding the co-authors control.
 */
async function expectClassicSearch( page, container ) {
	const search = waitForSearch(
		page,
		'coauthors_ajax_suggest',
		'term',
		'Encoded'
	);
	const suggest = container.locator( '.coauthor-suggest' ).last();
	await suggest.click();
	await suggest.pressSequentially( 'Encoded' );

	const params = await search;
	expect( Object.keys( params ).sort() ).toEqual( [
		'_wpnonce',
		'action',
		'existing_authors',
		'post_type',
		'term',
	] );
	expect( params.existing_authors ).toBe( EXISTING );

	await expect( page.locator( 'ul.ui-autocomplete:visible li' ) ).toHaveText(
		[ ARABIC.displayName ]
	);
	await suggest.blur();
}

test.describe( 'Co-authors with a percent-encoded slug', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'cap-encoded-slugs' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
		await requestUtils.deleteAllUsers();
		await requestUtils.deactivatePlugin( 'cap-encoded-slugs' );
	} );

	test( 'work in the block editor', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await admin.createNewPost( { title: 'Encoded slugs' } );
		await editor.openDocumentSettingsSidebar();
		await openAuthorsPanel( page );
		await coAuthorChip( page, 'admin' ).waitFor();
		await addCoAuthor( page, JAPANESE.displayName );
		await addCoAuthor( page, RESERVED.displayName );

		const postId = await editor.publishPost();
		await expect
			.poll( () => getSavedCoAuthors( requestUtils, postId ) )
			.toEqual( BYLINE );

		await admin.editPost( postId );
		await editor.openDocumentSettingsSidebar();
		await openAuthorsPanel( page );
		await expect.poll( () => getCoAuthorNames( page ) ).toEqual( BYLINE );

		const search = waitForSearch(
			page,
			'coauthors/v1/search',
			'q',
			'Encoded'
		);
		const combobox = page.getByRole( 'combobox', {
			name: 'Select An Author',
		} );
		await combobox.click();
		await combobox.fill( 'Encoded' );
		const params = await search;
		expect(
			Object.keys( params ).filter(
				( key ) => ! [ 'rest_route', '_locale' ].includes( key )
			)
		).toEqual( [ 'q', 'existing_authors' ] );
		expect( params.existing_authors ).toBe( EXISTING );
		await expect(
			page.getByRole( 'option', { name: 'Encoded' } )
		).toHaveText( [ /^Encoded Muhammad/ ] );
	} );

	test( 'work in the classic editor', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( 'cap-classic-editor' );

		try {
			const { id } = await requestUtils.createPost( {
				title: 'Encoded slugs, classic',
				status: 'publish',
			} );
			const visit = () =>
				admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
			const box = page.locator( '#coauthors-edit' );

			await visit();
			await addClassicCoAuthor( page, box, JAPANESE.displayName );
			await addClassicCoAuthor( page, box, RESERVED.displayName );
			await page.locator( '#publish' ).click();
			await page.locator( '#message' ).waitFor();
			expect( await getSavedCoAuthors( requestUtils, id ) ).toEqual(
				BYLINE
			);

			// The saved co-authors survive a second save from the reloaded form.
			await visit();
			await expectClassicSearch( page, box );
			await page.locator( '#publish' ).click();
			await page.locator( '#message' ).waitFor();
			expect( await getSavedCoAuthors( requestUtils, id ) ).toEqual(
				BYLINE
			);
		} finally {
			await requestUtils.deactivatePlugin( 'cap-classic-editor' );
		}
	} );

	test( 'work in Quick Edit', async ( { admin, page, requestUtils } ) => {
		const { id } = await requestUtils.createPost( {
			title: 'Encoded slugs, Quick Edit',
			status: 'publish',
		} );
		const row = page.locator( `#post-${ id }` );
		const quickEdit = page.locator( `#edit-${ id }` );
		const open = async () => {
			await admin.visitAdminPage( 'edit.php' );
			await row.hover();
			await row.locator( '.editinline' ).click();
			await quickEdit.locator( '.coauthor-tag' ).first().waitFor();
		};
		const save = async () => {
			await quickEdit.getByRole( 'button', { name: 'Update' } ).click();
			await quickEdit.waitFor( { state: 'detached' } );
		};

		await open();
		await addClassicCoAuthor( page, quickEdit, JAPANESE.displayName );
		await addClassicCoAuthor( page, quickEdit, RESERVED.displayName );
		await save();
		expect( await getSavedCoAuthors( requestUtils, id ) ).toEqual( BYLINE );

		// The saved co-authors survive a second save from the reloaded list.
		await open();
		await expectClassicSearch( page, quickEdit );
		await save();
		expect( await getSavedCoAuthors( requestUtils, id ) ).toEqual( BYLINE );
	} );
} );
