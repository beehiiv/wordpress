const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@playwright/test' );
const { loginAsAdmin } = require( '../utils/auth' );
const { openPostEditor } = require( '../utils/editor' );
const { wpCli, ensurePluginActive } = require( '../utils/wp-cli' );

/**
 * PRD: requirements/01-devops/3-deployment/wordpress-org-plugin-page-refresh.prd.md
 *
 * Only AC-004 and AC-005 are checked in a running WordPress: they compare what
 * the readme says against what the plugin actually registers and reports.
 * The rest of the PRD is static text, image files or a publishing process.
 */
const README = fs.readFileSync(
	path.resolve( __dirname, '../../../readme.txt' ),
	'utf8'
);

/**
 * Returns the bullet lines of the readme's "= Features =" section.
 */
function featureBullets() {
	const section = README.split( '= Features =' )[ 1 ].split( /\n= /, 1 )[ 0 ];
	return section
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '* ' ) )
		.map( ( line ) => line.slice( 2 ) );
}

test.describe( 'WordPress.org plugin page refresh', () => {
	test.beforeAll( () => {
		ensurePluginActive();
	} );

	test( 'AC-004: every block the readme features list names is registered in the editor under that name', async ( {
		page,
	} ) => {
		const bullets = featureBullets();
		const named = [
			{ readme: 'Gated Content block', block: 'beehiiv/gated-content' },
			{ readme: 'Post Roundup block', block: 'beehiiv/post-roundup' },
			{ readme: 'Subscribe Form block', block: 'beehiiv/subscribe-form' },
		];
		for ( const { readme } of named ) {
			expect(
				bullets.some( ( b ) => b.includes( readme ) ),
				`readme features list names the ${ readme }`
			).toBe( true );
		}

		const postId = wpCli(
			'post create --post_status=draft --post_title="QA E2E readme AC-004" --porcelain'
		);
		await loginAsAdmin( page );
		await openPostEditor( page, postId );
		const titles = await page.evaluate( () =>
			Object.fromEntries(
				window.wp.data
					.select( 'core/blocks' )
					.getBlockTypes()
					.map( ( b ) => [ b.name, b.title ] )
			)
		);
		for ( const { readme, block } of named ) {
			expect( titles[ block ], `${ block } is registered` ).toBeTruthy();
			// The readme's wording ("Gated Content block") must match the
			// title a user sees in the editor ("beehiiv Gated Content").
			const shortName = readme.replace( / block$/, '' );
			expect( titles[ block ] ).toContain( shortName );
		}
		wpCli( `post delete ${ postId } --force` );
	} );

	test( 'AC-005: readme keeps its required header fields and Stable tag equals the running plugin version', async () => {
		const header = README.split( /\n\n/, 1 )[ 0 ];
		expect( README.startsWith( '=== beehiiv ===' ) ).toBe( true );
		for ( const field of [
			'Contributors',
			'Tags',
			'Requires at least',
			'Tested up to',
			'Requires PHP',
			'Stable tag',
			'License',
		] ) {
			expect( header ).toMatch( new RegExp( `^${ field }: .+`, 'm' ) );
		}

		const stable = header.match( /^Stable tag: (.+)$/m )[ 1 ].trim();
		const slug = path.basename( path.resolve( __dirname, '../../..' ) );
		const version = wpCli( `plugin get ${ slug } --field=version` );
		expect( stable ).toBe( version );
	} );
} );
