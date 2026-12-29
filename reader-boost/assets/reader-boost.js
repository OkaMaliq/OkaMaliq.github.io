( function () {
	'use strict';

	const settings = window.readerBoost || {};
	const end = document.querySelector( '.reader-boost-end' );
	if ( ! end ) {
		return;
	}

	let bar = null;
	let button = null;
	let queued = false;

	if ( settings.progress ) {
		bar = document.createElement( 'div' );
		bar.className = 'reader-boost-progress';
		bar.setAttribute( 'aria-hidden', 'true' );
		document.body.append( bar );
	}

	if ( settings.backToTop ) {
		button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'reader-boost-top';
		button.hidden = true;
		button.setAttribute( 'aria-label', settings.topLabel );
		button.innerHTML =
			'<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 16V4M5 9l5-5 5 5"/></svg>';
		// Smooth scrolling comes from the stylesheet, which respects reduced motion.
		button.addEventListener( 'click', () => window.scrollTo( { top: 0 } ) );
		document.body.append( button );
	}

	function update() {
		queued = false;
		const scrolled = window.scrollY;

		if ( bar ) {
			// 100% is when the end of the post reaches the bottom of the window.
			const distance = end.getBoundingClientRect().top + scrolled - window.innerHeight;
			const progress = distance > 0 ? Math.min( 1, Math.max( 0, scrolled / distance ) ) : 1;
			bar.style.transform = 'scaleX(' + progress + ')';
		}
		if ( button ) {
			button.hidden = scrolled < window.innerHeight;
		}
	}

	function queue() {
		if ( ! queued ) {
			queued = true;
			window.requestAnimationFrame( update );
		}
	}

	window.addEventListener( 'scroll', queue, { passive: true } );
	window.addEventListener( 'resize', queue );
	window.addEventListener( 'load', queue );
	update();
}() );
