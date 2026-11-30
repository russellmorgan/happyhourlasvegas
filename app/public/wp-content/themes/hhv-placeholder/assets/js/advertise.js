// Advertise page: "Let's talk" / "Book a round" open the contact dialog (blocks/advertise, inc/advertise.php).
// Without JavaScript the buttons go to the contact page instead.
( function () {
	var dialog = document.getElementById( 'hhv-talk' );
	if ( ! dialog || typeof dialog.showModal !== 'function' ) {
		return;
	}
	var topic = dialog.querySelector( '[data-hhv-talk-topic]' );
	var label = dialog.querySelector( '[data-hhv-talk-topic-label]' );
	var title = dialog.querySelector( '#hhv-talk-title' );
	document.querySelectorAll( '[data-hhv-talk]' ).forEach( function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			topic.value = a.dataset.hhvTalk;
			title.textContent = a.textContent.trim();
			label.textContent = a.dataset.hhvTalk;
			dialog.showModal();
			var first = dialog.querySelector( 'input:not([type=hidden]):not([tabindex="-1"])' );
			if ( first ) {
				first.focus();
			}
		} );
	} );
	dialog.querySelector( '[data-hhv-talk-close]' ).addEventListener( 'click', function () {
		dialog.close();
	} );
	dialog.addEventListener( 'click', function ( e ) {
		if ( e.target === dialog ) {
			dialog.close(); // Backdrop click where closedby="any" is unsupported.
		}
	} );
}() );
