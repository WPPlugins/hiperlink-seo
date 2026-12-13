/* Hiperlink SEO, copy attribution: copied text gets a blank line, the label and the page's address. No requests. */
( function () {
	var node = document.getElementById( 'hiperlink-seo-copy-data' );
	var c;
	try {
		c = node ? JSON.parse( node.textContent ) : null;
	} catch ( err ) {
		c = null;
	}
	if ( ! c || ! c.url || ! window.getSelection ) {
		return;
	}
	// Text copied while typing or from a form stays as it is.
	var SKIP = 'input,textarea,select,form,[contenteditable]:not([contenteditable="false"])';
	function skipped( n ) {
		var el = n && ( n.nodeType === 1 ? n : n.parentElement );
		return !! ( el && el.closest && el.closest( SKIP ) );
	}
	function esc( s ) {
		return String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
	}
	document.addEventListener( 'copy', function ( e ) {
		var sel = window.getSelection();
		if ( e.defaultPrevented || ! e.clipboardData || ! sel || sel.isCollapsed || ! sel.rangeCount ) {
			return;
		}
		if ( skipped( document.activeElement ) || skipped( sel.anchorNode ) || skipped( sel.focusNode ) ) {
			return;
		}
		var text = sel.toString();
		if ( text.replace( /\s+/g, ' ' ).trim().length < ( c.min || 40 ) ) {
			return;
		}
		var box = document.createElement( 'div' );
		for ( var i = 0; i < sel.rangeCount; i++ ) {
			box.appendChild( sel.getRangeAt( i ).cloneContents() );
		}
		var label = c.label ? c.label + ' ' : '';
		e.clipboardData.setData( 'text/plain', text.replace( /\s+$/, '' ) + '\n\n' + label + c.url );
		e.clipboardData.setData( 'text/html', box.innerHTML + '<p>' + esc( label ) + '<a href="' + esc( c.url ) + '">' + esc( c.url ) + '</a></p>' );
		e.preventDefault();
	} );
}() );
