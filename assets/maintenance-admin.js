/* Hiperlink SEO: logo picker on the Maintenance tab (WordPress media library). */
( function () {
	var choose = document.getElementById( 'hl-mm-logo-choose' );
	var remove = document.getElementById( 'hl-mm-logo-remove' );
	var input = document.getElementById( 'hl-mm-logo' );
	var preview = document.getElementById( 'hl-mm-logo-preview' );
	if ( ! choose || ! window.wp || ! wp.media ) {
		return;
	}
	var frame;
	choose.addEventListener( 'click', function () {
		frame = frame || wp.media( { title: choose.dataset.title, library: { type: 'image' }, multiple: false } );
		frame.off( 'select' ).on( 'select', function () {
			var image = frame.state().get( 'selection' ).first().toJSON();
			var size = ( image.sizes && ( image.sizes.thumbnail || image.sizes.full ) ) || image;
			input.value = image.id;
			preview.innerHTML = '';
			var img = document.createElement( 'img' );
			img.src = size.url;
			img.alt = '';
			img.style.maxWidth = '150px';
			preview.appendChild( img );
		} );
		frame.open();
	} );
	remove.addEventListener( 'click', function () {
		input.value = '0';
		preview.innerHTML = '';
	} );
}() );
