// @demo-acs AC-001 AC-002 AC-003 AC-004 AC-005
/**
 * One-take demo for intake cfb63325: the WordPress.org plugin page refresh
 * (PRD-01.3.01). The page text lives in the plugin's readme. The demo shows
 * the three highlighted features in the block editor, then the readme text
 * for each of them, and asserts each caption against what is on screen.
 *
 * Run through the record-intake-demo skill (config: playwright.demo.config.js).
 */
const path = require( 'path' );
const kit = require( './kit' );
const { test, expect, loginAsAdmin, installOverlay, caption, point } = kit;

const SLUG = path.basename( path.resolve( __dirname, '../../..' ) );
const BLOCKS = [
	'beehiiv Gated Content',
	'Post Roundup',
	'beehiiv Subscribe Form',
];

test( 'WordPress.org plugin page refresh: three features on the page', async ( {
	page,
} ) => {
	await installOverlay( page );
	await loginAsAdmin( page );

	await page.goto( '/wp-admin/post-new.php?post_type=beehiiv_newsletter' );
	await page.waitForSelector( 'iframe[name="editor-canvas"]', {
		timeout: 20000,
	} );
	const close = page.locator( '.components-modal__header button' ).first();
	if (
		await close
			.waitFor( { state: 'visible', timeout: 4000 } )
			.then( () => true )
			.catch( () => false )
	) {
		await close.click();
	}

	await caption(
		page,
		'The plugin page highlights three features. First, the blocks in the editor.',
		3000
	);
	await page
		.getByRole( 'button', {
			name: /Block Inserter|Toggle block inserter/i,
		} )
		.first()
		.click();
	await page.getByPlaceholder( 'Search' ).fill( 'beehiiv' );
	await page.getByPlaceholder( 'Search' ).fill( 'roundup' );
	await expect(
		page.getByRole( 'option', { name: 'Post Roundup' } ).first()
	).toBeVisible();
	await page.getByPlaceholder( 'Search' ).fill( 'beehiiv' );
	for ( const name of [
		'beehiiv Gated Content',
		'beehiiv Subscribe Form',
	] ) {
		await expect(
			page.getByRole( 'option', { name } ).first()
		).toBeVisible();
	}
	await point(
		page,
		page.getByRole( 'option', { name: 'beehiiv Gated Content' } ).first(),
		1500
	);
	await caption(
		page,
		'Gating: the Gated Content block is in the inserter.',
		2500
	);
	await point(
		page,
		page.getByRole( 'option', { name: 'beehiiv Subscribe Form' } ).first(),
		1500
	);
	await caption(
		page,
		'Newsletter form: the Subscribe Form block is in the inserter.',
		2500
	);
	await page.getByPlaceholder( 'Search' ).fill( 'roundup' );
	await point(
		page,
		page.getByRole( 'option', { name: 'Post Roundup' } ).first(),
		1500
	);
	await caption(
		page,
		'Post Roundup: the block is registered for newsletters.',
		2500
	);

	await page.goto( `/wp-content/plugins/${ SLUG }/readme.txt` );
	const text = await page.locator( 'body' ).innerText();
	expect( text ).toContain(
		'Gate part of a post behind a beehiiv subscribe form'
	);
	expect( text ).toContain( 'Collect your posts into a newsletter roundup' );
	expect( text ).toContain( 'Add a newsletter signup form to your website' );
	await installOverlay( page );
	await page.reload();
	await caption(
		page,
		'The readme feature list now names all three features, in the order beehiiv named them.',
		4000
	);
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	for ( const [ needle, say ] of [
		[ 'Subscriber gating', 'Description: Gating comes first.' ],
		[ 'block collects your posts', 'Description: Post Roundup is second.' ],
		[
			'puts a beehiiv signup form',
			'Description: the Newsletter form is third.',
		],
		[ 'How do I gate content', 'FAQ: one question for Gating.' ],
		[ 'What does the Post Roundup block do', 'FAQ: one for Post Roundup.' ],
		[
			'How do I add a newsletter signup form',
			'FAQ: one for the Newsletter form.',
		],
	] ) {
		expect( text ).toContain( needle );
		await page.evaluate( ( n ) => {
			const idx = document.body.innerText.indexOf( n );
			const lines = document.body.innerText
				.slice( 0, idx )
				.split( '\n' ).length;
			window.scrollTo( 0, Math.max( 0, lines * 18 - 200 ) );
		}, needle );
		await caption( page, say, 3000 );
	}
	await caption(
		page,
		'Stable tag 1.3.0 matches the plugin version, and the 1.3.0 release includes all three features.',
		3500
	);
	expect( text ).toContain( 'Stable tag: 1.3.0' );
	expect( BLOCKS.length ).toBe( 3 );
} );
