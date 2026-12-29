const test = require( 'node:test' );
const assert = require( 'node:assert' );
const { run, links, contrast } = require( '../assets/rules.js' );

let id = 0;
const block = ( name, attributes = {}, innerBlocks = [] ) => ( { name: 'core/' + name, attributes, innerBlocks, clientId: 'b' + ++id } );
const check = ( blocks, extra = {} ) => run( { title: 'Title', needsImage: false, blocks, ...extra } );
const found = ( ...args ) => check( ...args ).map( ( problem ) => problem.rule );
const p = ( content ) => block( 'paragraph', { content } );
const h = ( level, content = 'Text' ) => block( 'heading', { level, content } );

test( 'a good post has no problems', () => {
	assert.deepEqual( found( [ h( 2 ), p( 'See <a href="https://example.com">our price list</a>.' ), h( 3 ), h( 2 ) ] ), [] );
} );

test( 'title and featured image', () => {
	assert.deepEqual( found( [], { title: ' ', needsImage: true } ), [ 'title', 'featured-image' ] );
} );

test( 'images need alt text, also inside other blocks', () => {
	const gallery = block( 'gallery', {}, [ block( 'image', { url: 'a.jpg', alt: '' } ), block( 'image', { url: 'b.jpg', alt: 'A cat' } ) ] );
	assert.deepEqual( found( [ gallery ] ), [ 'image-alt' ] );
	assert.deepEqual( found( [ block( 'image' ) ] ), [], 'an empty image block is not an image yet' );
} );

test( 'heading levels, with fixes', () => {
	const problems = check( [ h( 2 ), h( 4 ), h( 1 ), h( 2, '' ) ] );
	assert.deepEqual( problems.map( ( x ) => x.rule ), [ 'heading-empty', 'heading-skip', 'heading-h1' ] );
	assert.deepEqual( problems[ 1 ].fix.attributes, { level: 3 } );
	assert.deepEqual( problems[ 2 ].fix.attributes, { level: 2 } );
	assert.deepEqual( found( [ h( 3 ) ] ), [ 'heading-skip' ], 'the title is H1, so H3 first is a jump' );
} );

test( 'applying every heading fix leaves no heading problems', () => {
	const blocks = [ h( 4 ), h( 4 ), h( 1 ), h( 6 ), h( 2 ) ];
	for ( let turn = 0; turn < 10; turn++ ) {
		const next = check( blocks ).find( ( x ) => x.fix );
		if ( ! next ) {
			break;
		}
		Object.assign( blocks.find( ( b ) => b.clientId === next.clientId ).attributes, next.fix.attributes );
	}
	assert.deepEqual( found( blocks ), [] );
} );

test( 'links', () => {
	assert.deepEqual( found( [ p( '<a href="https://a.example">Click here!</a>' ) ] ), [ 'link-vague' ] );
	assert.deepEqual( found( [ p( '<a href="#">our prices</a>' ) ] ), [ 'link-empty' ] );
	assert.deepEqual( found( [ p( '<a href="#prices">our prices</a>' ) ] ), [] );
	assert.deepEqual( found( [ p( '<a href="http://a.example">our prices</a>' ) ] ), [ 'link-insecure' ] );
	assert.deepEqual( found( [ p( '<a href="https://a.example"> </a>' ) ] ), [ 'link-no-text' ] );
	assert.deepEqual( found( [ block( 'button', { text: 'Buy now' } ) ] ), [ 'link-empty' ] );
	assert.deepEqual( found( [ p( '<a href="/gone">our prices</a>' ) ], { brokenLinks: [ '/gone' ] } ), [ 'link-broken' ] );
} );

test( 'collects each link once, with entities decoded', () => {
	assert.deepEqual( links( [ p( '<a href="/x?a=1&amp;b=2">One</a> <a href="/x?a=1&amp;b=2">Two</a>' ) ] ), [ '/x?a=1&b=2' ] );
} );

test( 'placeholder text, but not ordinary words', () => {
	assert.deepEqual( found( [ p( 'Lorem ipsum dolor' ), p( 'TODO: add price' ) ] ), [ 'placeholder', 'placeholder' ] );
	assert.deepEqual( found( [ p( 'My todo list' ) ] ), [] );
} );

test( 'long paragraphs', () => {
	assert.deepEqual( found( [ p( 'word '.repeat( 151 ) ) ] ), [ 'long-paragraph' ] );
	assert.deepEqual( found( [ p( 'word '.repeat( 150 ) ) ] ), [] );
} );

test( 'contrast uses the WCAG formula', () => {
	assert.equal( contrast( '#000000', '#ffffff' ), 21 );
	assert.ok( contrast( '#777777', '#ffffff' ) < 4.5 && contrast( '#767676', '#ffffff' ) >= 4.5 );
} );

test( 'contrast with custom and theme colours', () => {
	const palette = [ { slug: 'pale', color: '#eee' } ];
	const custom = block( 'paragraph', { content: 'Hi', style: { color: { text: '#777', background: '#fff' } } } );
	const theme = block( 'paragraph', { content: 'Hi', textColor: 'pale', style: { color: { background: '#ffffff' } } } );
	const unknown = block( 'paragraph', { content: 'Hi', textColor: 'other', backgroundColor: 'pale' } );
	assert.deepEqual( found( [ custom, theme, unknown ], { palette } ), [ 'contrast', 'contrast' ] );
	assert.deepEqual( found( [ { ...custom, name: 'core/heading', attributes: { ...custom.attributes, level: 2 } } ] ), [], 'large text needs less' );
} );
