( function () {
	'use strict';

	// The QR code is drawn in the browser, so the secret is never sent to another service.
	const box = document.getElementById( 'tsg-qr' );
	if ( box ) {
		const qr = window.qrcode( 0, 'M' );
		qr.addData( box.dataset.uri );
		qr.make();
		box.innerHTML = qr.createSvgTag( { cellSize: 5, margin: 20, scalable: true } );
	}

	const button = document.getElementById( 'tsg-download' );
	if ( button ) {
		button.addEventListener( 'click', () => {
			const text = document.getElementById( 'tsg-codes' ).textContent;
			const link = document.createElement( 'a' );
			link.href = URL.createObjectURL( new Blob( [ text + '\n' ], { type: 'text/plain' } ) );
			link.download = 'recovery-codes.txt';
			link.click();
			URL.revokeObjectURL( link.href );
		} );
	}
}() );
