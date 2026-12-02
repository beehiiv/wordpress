/**
 * Unit tests for the Post Roundup category/tag filter and pick-ordering helpers
 * (`src/js/blocks/post-roundup/utils.js`). Loaded the same way as post-roundup-utils.test.js.
 */
const assert = require( 'node:assert/strict' );
const { test, before } = require( 'node:test' );
const { readFileSync } = require( 'node:fs' );
const path = require( 'node:path' );

let utils;

before( async () => {
	const source = readFileSync(
		path.resolve( __dirname, '../../src/js/blocks/post-roundup/utils.js' ),
		'utf8'
	);
	utils = await import(
		'data:text/javascript;charset=utf-8,' + encodeURIComponent( source )
	);
} );

test( 'cleanTermIds keeps unique whole numbers above zero', () => {
	assert.deepEqual(
		utils.cleanTermIds( [ '4', 4, 0, -2, 'x', 7.9 ] ),
		[ 4, 7 ]
	);
	assert.deepEqual( utils.cleanTermIds( undefined ), [] );
	assert.deepEqual( utils.cleanTermIds( 'many' ), [] );
} );

test( 'getPreviewPath sends categories and tags in automatic mode only', () => {
	const base = { mode: 'auto', count: 3, uid: 'abc' };
	const path_ = decodeURIComponent(
		utils.getPreviewPath( 9, {
			...base,
			categories: [ 2, 5 ],
			tags: [ 8 ],
		} )
	);

	assert.ok( path_.includes( 'categories[]=2&categories[]=5' ) );
	assert.ok( path_.includes( 'tags[]=8' ) );
	assert.ok( ! utils.getPreviewPath( 9, base ).includes( 'categories' ) );
	assert.ok(
		! utils
			.getPreviewPath( 9, {
				mode: 'manual',
				posts: [ { id: 3 } ],
				categories: [ 2 ],
			} )
			.includes( 'categories' )
	);
} );

test( 'appendNewPicks puts a new pick at the bottom', () => {
	const [ a, b, c ] = [ { id: 1 }, { id: 2 }, { id: 3 } ];

	assert.deepEqual( utils.appendNewPicks( [ a, b ], [ c, a, b ] ), [
		a,
		b,
		c,
	] );
	assert.deepEqual( utils.appendNewPicks( [], [ a ] ), [ a ] );
	assert.deepEqual( utils.appendNewPicks( undefined, [ a ] ), [ a ] );
} );

test( 'appendNewPicks keeps the picker order after a drag or a removal', () => {
	const [ a, b, c ] = [ { id: 1 }, { id: 2 }, { id: 3 } ];

	assert.deepEqual( utils.appendNewPicks( [ a, b, c ], [ c, a, b ] ), [
		c,
		a,
		b,
	] );
	assert.deepEqual( utils.appendNewPicks( [ a, b, c ], [ a, c ] ), [ a, c ] );
} );

test( 'includeScheduled adds the scheduled flag to the search path', () => {
	assert.equal(
		utils.includeScheduled( 'wp/v2/search?search=x' ),
		'wp/v2/search?search=x&beehiiv_scheduled=1'
	);
	assert.equal(
		utils.includeScheduled( 'wp/v2/search' ),
		'wp/v2/search?beehiiv_scheduled=1'
	);
} );

test( 'getTermLabels adds the ID only to terms that share a name', () => {
	const labels = utils.getTermLabels( [
		{ id: 4, name: 'News' },
		{ id: 9, name: 'News' },
		{ id: 2, name: 'Travel' },
	] );

	assert.equal( labels.get( 4 ), 'News (#4)' );
	assert.equal( labels.get( 9 ), 'News (#9)' );
	assert.equal( labels.get( 2 ), 'Travel' );
} );
