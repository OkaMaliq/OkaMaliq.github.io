/** The editor panels. Uses the libraries that WordPress ships, so there is no build step. */
( function ( wp, rules ) {
	'use strict';

	const { createElement: el, Fragment, useEffect, useMemo, useState } = wp.element;
	const { useDispatch, useSelect } = wp.data;
	const { Button, PanelBody } = wp.components;
	const { PluginPrePublishPanel, PluginSidebar, PluginSidebarMoreMenuItem } = wp.editor;
	const { __, _n, sprintf } = wp.i18n;

	const NAME = 'publish-check';
	const MAX_LINKS = 20;
	const icon = el(
		wp.primitives.SVG,
		{ viewBox: '0 0 24 24', xmlns: 'http://www.w3.org/2000/svg' },
		el( wp.primitives.Path, { d: 'M4 5h16v1.5H4zM4 11h7v1.5H4zM4 17h5v1.5H4zM15.3 18.9l-3.6-3.6 1.1-1.1 2.5 2.5 5-5 1.1 1.1z' } )
	);

	/** Turns a link in the post into a full address, if it is on this site. */
	function onThisSite( url ) {
		try {
			const full = new URL( url, window.publishCheckHome );
			return ! url.startsWith( '#' ) && full.origin === new URL( window.publishCheckHome ).origin ? full.href : null;
		} catch ( error ) {
			return null;
		}
	}

	/** Asks the server which links on this site are broken, after typing pauses. */
	function useBrokenLinks( blocks ) {
		const [ broken, setBroken ] = useState( [] );
		const key = useMemo(
			() => JSON.stringify( rules.links( blocks ).filter( onThisSite ).slice( 0, MAX_LINKS ) ),
			[ blocks ]
		);
		useEffect( () => {
			const urls = JSON.parse( key );
			if ( ! urls.length ) {
				setBroken( [] );
				return;
			}
			let current = true;
			const timer = setTimeout( () => {
				wp.apiFetch( { path: '/publish-check/v1/links', method: 'POST', data: { urls: urls.map( onThisSite ) } } )
					.then( ( result ) => {
						if ( current ) {
							setBroken( urls.filter( ( url ) => result.broken.includes( onThisSite( url ) ) ) );
						}
					} )
					.catch( () => {} ); // The other checks still work without this one.
			}, 800 );
			return () => {
				current = false;
				clearTimeout( timer );
			};
		}, [ key ] );
		return broken;
	}

	function useProblems() {
		const post = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const type = select( 'core' ).getPostType( editor.getCurrentPostType() );
			return {
				title: editor.getEditedPostAttribute( 'title' ),
				needsImage: !! ( type && type.supports && type.supports.thumbnail ) && ! editor.getEditedPostAttribute( 'featured_media' ),
				blocks: select( 'core/block-editor' ).getBlocks(),
				palette: select( 'core/block-editor' ).getSettings().colors,
			};
		}, [] );
		const brokenLinks = useBrokenLinks( post.blocks );
		return useMemo(
			() => rules.run( { ...post, brokenLinks } ),
			[ post.title, post.needsImage, post.blocks, post.palette, brokenLinks ]
		);
	}

	function Problem( { problem } ) {
		const { selectBlock, updateBlockAttributes } = useDispatch( 'core/block-editor' );
		const isError = problem.level === 'error';
		return el(
			'li',
			{ className: 'publish-check-item is-' + problem.level },
			el( 'strong', null, isError ? __( 'Fix', 'publish-check' ) : __( 'Improve', 'publish-check' ) ),
			el( 'p', null, problem.message ),
			problem.clientId &&
				el( Button, { variant: 'link', onClick: () => selectBlock( problem.clientId ) }, __( 'Show me', 'publish-check' ) ),
			problem.fix &&
				el(
					Button,
					{ variant: 'secondary', size: 'small', onClick: () => updateBlockAttributes( problem.clientId, problem.fix.attributes ) },
					problem.fix.label
				)
		);
	}

	function Problems() {
		const problems = useProblems();
		const summary = problems.length
			/* translators: %d: number of things. */
			? sprintf( _n( '%d thing to look at', '%d things to look at', problems.length, 'publish-check' ), problems.length )
			: __( 'No problems found. Ready to publish!', 'publish-check' );
		return el(
			Fragment,
			null,
			el( 'p', { className: 'publish-check-summary', role: 'status' }, summary ),
			el(
				'ul',
				{ className: 'publish-check-list' },
				problems.map( ( problem, index ) => el( Problem, { key: ( problem.clientId || '' ) + problem.rule + index, problem } ) )
			)
		);
	}

	wp.plugins.registerPlugin( NAME, {
		icon,
		render: () =>
			el(
				Fragment,
				null,
				el( PluginSidebarMoreMenuItem, { target: NAME }, 'Publish Check' ),
				el( PluginSidebar, { name: NAME, title: 'Publish Check' }, el( PanelBody, null, el( Problems ) ) ),
				el( PluginPrePublishPanel, { title: 'Publish Check', initialOpen: true }, el( Problems ) )
			),
	} );
}( window.wp, window.publishCheckRules ) );
