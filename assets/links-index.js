/* Hiperlink SEO: while a module tab is open, asks for one batch of the link index at a time and shows the progress. */
( function () {
	var box = document.getElementById( 'hiperlink-seo-links-progress' );
	if ( ! box || ! window.fetch ) {
		return;
	}
	var bar = box.querySelector( 'progress' );
	var text = box.querySelector( 'span' );
	function step() {
		var body = new FormData();
		body.append( 'action', box.dataset.action );
		body.append( '_ajax_nonce', box.dataset.nonce );
		fetch( box.dataset.url, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				if ( ! r || ! r.success ) {
					return;
				}
				bar.value = r.data.percent;
				text.textContent = r.data.running ? r.data.done + ' / ' + r.data.total : box.dataset.done;
				if ( r.data.running ) {
					setTimeout( step, 300 );
				} else {
					// The tab shows its results only for a complete index, so it is loaded again.
					setTimeout( function () { window.location.reload(); }, 800 );
				}
			} );
	}
	step();
}() );
