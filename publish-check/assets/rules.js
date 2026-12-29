/**
 * The checks. Plain functions with no editor code, so they can be tested in Node.
 *
 * Each problem has: rule, level ('error' or 'warning'), message, and, when it is
 * about one block, clientId. A problem may have a fix: { label, attributes }.
 */
( function ( root, factory ) {
	const i18n = root.wp && root.wp.i18n;
	const api = factory(
		i18n ? i18n.__ : ( text ) => text,
		i18n
			? i18n.sprintf
			: ( text, ...values ) => text.replace( /%(?:(\d)\$)?[sd]/g, ( all, n ) => ( n ? values[ n - 1 ] : values.shift() ) )
	);
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.publishCheckRules = api;
	}
}( typeof window === 'undefined' ? {} : window, function ( __, sprintf ) {
	'use strict';

	const MAX_PARAGRAPH_WORDS = 150;
	const VAGUE = [ 'click here', 'here', 'read more', 'more', 'learn more', 'link', 'this', 'this link', 'this page' ];

	/* ---------- Helpers ---------- */

	function flatten( blocks ) {
		return blocks.flatMap( ( block ) => [ block, ...flatten( block.innerBlocks || [] ) ] );
	}

	function decode( html ) {
		return html
			.replace( /&nbsp;|&#160;/g, ' ' )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.replace( /&quot;/g, '"' )
			.replace( /&#0?39;/g, "'" )
			.replace( /&amp;/g, '&' );
	}

	function toText( html ) {
		return decode( String( html || '' ).replace( /<br\s*\/?>/gi, ' ' ).replace( /<[^>]*>/g, '' ) ).replace( /\s+/g, ' ' ).trim();
	}

	/** Rich text of a block, whichever attribute it is kept in. */
	function richText( block ) {
		const { content, text, value, caption } = block.attributes;
		return [ content, text, value, caption ].filter( Boolean ).map( String ).join( ' ' );
	}

	function findLinks( block ) {
		if ( block.name === 'core/html' ) {
			return [];
		}
		const links = [];
		const pattern = /<a\b([^>]*)>([\s\S]*?)<\/a>/gi;
		for ( const [ , attributes, inner ] of richText( block ).matchAll( pattern ) ) {
			const href = /\bhref\s*=\s*(?:"([^"]*)"|'([^']*)')/i.exec( attributes );
			links.push( {
				url: href ? decode( href[ 1 ] ?? href[ 2 ] ).trim() : '',
				text: toText( inner ),
				hasImage: /<img\b/i.test( inner ),
			} );
		}
		if ( block.name === 'core/button' && toText( block.attributes.text ) ) {
			links.push( { url: String( block.attributes.url || '' ).trim(), text: toText( block.attributes.text ), button: true } );
		}
		return links;
	}

	function luminance( hex ) {
		const [ r, g, b ] = [ 1, 3, 5 ].map( ( at ) => {
			const value = parseInt( hex.slice( at, at + 2 ), 16 ) / 255;
			return value <= 0.04045 ? value / 12.92 : ( ( value + 0.055 ) / 1.055 ) ** 2.4;
		} );
		return 0.2126 * r + 0.7152 * g + 0.0722 * b;
	}

	/** Contrast ratio from WCAG 2: 1 (the same colour) to 21 (black on white). */
	function contrast( a, b ) {
		const [ dark, light ] = [ luminance( a ), luminance( b ) ].sort( ( x, y ) => x - y );
		return ( light + 0.05 ) / ( dark + 0.05 );
	}

	/** Finds the hex value of a theme colour or a custom one. Returns null if unknown. */
	function resolveColor( slug, custom, palette ) {
		let value = custom || '';
		const preset = slug || ( /^var:preset\|color\|(.+)$/.exec( value ) || [] )[ 1 ];
		if ( preset ) {
			value = ( palette.find( ( color ) => color.slug === preset ) || {} ).color || '';
		}
		const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/i.exec( value );
		if ( short ) {
			value = '#' + short.slice( 1 ).map( ( c ) => c + c ).join( '' );
		}
		return /^#[0-9a-f]{6}$/i.test( value ) ? value : null;
	}

	/* ---------- Rules ---------- */

	function checkImages( block, add ) {
		const { attributes: a, name } = block;
		const missing =
			( name === 'core/image' && ( a.url || a.id ) && ! toText( a.alt ) ) ||
			( name === 'core/media-text' && a.mediaType === 'image' && ! toText( a.mediaAlt ) );
		if ( missing ) {
			add( 'image-alt', 'error', __( 'Image has no description (alt text). People using a screen reader will not know what it shows.', 'publish-check' ) );
		}
	}

	function checkLinks( block, add ) {
		for ( const link of findLinks( block ) ) {
			if ( ! link.url || link.url === '#' ) {
				/* translators: %s: link text. */
				add( 'link-empty', 'error', sprintf( __( 'Link “%s” goes nowhere.', 'publish-check' ), link.text ) );
			} else if ( /^http:\/\//i.test( link.url ) && ! /^http:\/\/(localhost|127\.)/i.test( link.url ) ) {
				/* translators: %s: address. */
				add( 'link-insecure', 'warning', sprintf( __( 'Link is not secure. Try https: %s', 'publish-check' ), link.url ) );
			}
			if ( ! link.text && ! link.hasImage ) {
				add( 'link-no-text', 'error', __( 'Link has no text.', 'publish-check' ) );
			} else if ( ! link.button && VAGUE.includes( link.text.toLowerCase().replace( /[^\p{L}\p{N} ]/gu, '' ).trim() ) ) {
				/* translators: %s: link text. */
				add( 'link-vague', 'warning', sprintf( __( 'Link text “%s” does not say where it goes.', 'publish-check' ), link.text ) );
			}
		}
	}

	function checkText( block, add ) {
		const text = toText( richText( block ) );
		if ( /lorem ipsum/i.test( text ) || /\b(TODO|FIXME|TKTK|XXX)\b/.test( text ) ) {
			add( 'placeholder', 'error', __( 'Placeholder text was left in.', 'publish-check' ) );
		}
		if ( block.name === 'core/paragraph' && text.split( ' ' ).length > MAX_PARAGRAPH_WORDS ) {
			/* translators: %d: number of words. */
			add( 'long-paragraph', 'warning', sprintf( __( 'Long paragraph (%d words). Shorter ones are easier to read.', 'publish-check' ), text.split( ' ' ).length ) );
		}
	}

	function checkContrast( block, add, palette ) {
		const a = block.attributes;
		const custom = ( a.style && a.style.color ) || {};
		const text = resolveColor( a.textColor, custom.text, palette );
		const background = resolveColor( a.backgroundColor, custom.background, palette );
		if ( ! text || ! background || a.gradient || custom.gradient ) {
			return;
		}
		const ratio = contrast( text, background );
		// WCAG AA allows a lower ratio for large text, such as headings.
		const needed = block.name === 'core/heading' ? 3 : 4.5;
		if ( ratio < needed ) {
			/* translators: 1: contrast ratio, 2: contrast ratio. */
			add( 'contrast', 'error', sprintf( __( 'Text is hard to read on this background. Contrast is %1$s, and it should be at least %2$s.', 'publish-check' ), ( Math.floor( ratio * 10 ) / 10 ).toFixed( 1 ), needed ) );
		}
	}

	function checkHeadings( blocks, problems ) {
		let previous = 1; // The post title.
		for ( const { name, attributes, clientId } of blocks ) {
			if ( name !== 'core/heading' ) {
				continue;
			}
			const level = attributes.level || 2;
			const add = ( rule, severity, message, to ) =>
				problems.push( {
					rule,
					level: severity,
					message,
					clientId,
					/* translators: %d: heading level, from 1 to 6. */
					fix: to && { label: sprintf( __( 'Change to H%d', 'publish-check' ), to ), attributes: { level: to } },
				} );

			if ( ! toText( attributes.content ) ) {
				add( 'heading-empty', 'error', __( 'Heading is empty.', 'publish-check' ) );
				continue;
			}
			if ( level === 1 ) {
				add( 'heading-h1', 'warning', __( 'H1 is for the post title. Use H2 for sections.', 'publish-check' ), 2 );
				previous = 2;
				continue;
			}
			if ( level > previous + 1 ) {
				/* translators: 1: heading level, 2: heading level. */
				add( 'heading-skip', 'warning', sprintf( __( 'Heading jumps from H%1$d to H%2$d.', 'publish-check' ), previous, level ), previous + 1 );
			}
			previous = Math.min( level, previous + 1 );
		}
	}

	/**
	 * Runs every check.
	 *
	 * @param {Object}  post
	 * @param {string}  post.title
	 * @param {Array}   post.blocks         Blocks as the editor stores them.
	 * @param {boolean} post.needsImage     Whether a featured image is missing.
	 * @param {Array}   [post.palette]      Theme colours: { slug, color }.
	 * @param {Array}   [post.brokenLinks]  Addresses known to lead nowhere.
	 * @return {Array} Problems, errors first.
	 */
	function run( { title, blocks, needsImage, palette = [], brokenLinks = [] } ) {
		const all = flatten( blocks );
		const problems = [];

		if ( ! toText( title ) ) {
			problems.push( { rule: 'title', level: 'error', message: __( 'The post has no title.', 'publish-check' ) } );
		}
		if ( needsImage ) {
			problems.push( { rule: 'featured-image', level: 'warning', message: __( 'No featured image. It is often shown when the post is shared.', 'publish-check' ) } );
		}
		for ( const block of all ) {
			const add = ( rule, level, message ) => problems.push( { rule, level, message, clientId: block.clientId } );
			checkImages( block, add );
			checkLinks( block, add );
			checkText( block, add );
			checkContrast( block, add, palette );
			for ( const link of findLinks( block ) ) {
				if ( brokenLinks.includes( link.url ) ) {
					/* translators: %s: address. */
					add( 'link-broken', 'error', sprintf( __( 'Visitors cannot open this page on your site: %s', 'publish-check' ), link.url ) );
				}
			}
		}
		checkHeadings( all, problems );

		return problems.sort( ( a, b ) => ( a.level === b.level ? 0 : a.level === 'error' ? -1 : 1 ) );
	}

	function links( blocks ) {
		return [ ...new Set( flatten( blocks ).flatMap( findLinks ).map( ( link ) => link.url ).filter( Boolean ) ) ];
	}

	return { run, links, contrast };
} ) );
