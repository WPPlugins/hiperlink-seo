/* Hiperlink SEO: internal link suggestions in the block editor's document panel (no build step). */
( function ( wp ) {
	var el = wp.element.createElement;
	var t = window.hiperlinkSeoLinks || {};
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	var Button = wp.components.Button;

	function insert( item ) {
		var be = wp.data.select( 'core/block-editor' );
		var link = document.createElement( 'a' );
		link.href = item.url;
		link.textContent = item.anchor || item.title;
		var block = wp.blocks.createBlock( 'core/paragraph', { content: link.outerHTML } );
		var selected = be.getSelectedBlockClientId();
		var index = selected ? be.getBlockIndex( selected ) + 1 : be.getBlockCount();
		wp.data.dispatch( 'core/block-editor' ).insertBlocks( block, index, selected ? be.getBlockRootClientId( selected ) : undefined );
	}

	function Suggestions() {
		var state = wp.element.useState( null );
		var items = state[ 0 ];
		var setItems = state[ 1 ];
		var copied = wp.element.useState( 0 );

		function find() {
			var editor = wp.data.select( 'core/editor' );
			setItems( 'loading' );
			wp.apiFetch( {
				path: '/hiperlink-seo/v1/link-suggestions/' + editor.getCurrentPostId(),
				method: 'POST',
				data: { title: editor.getEditedPostAttribute( 'title' ) || '', content: editor.getEditedPostContent() || '' }
			} ).then( setItems, function () { setItems( [] ); } );
		}

		var body;
		if ( 'loading' === items ) {
			body = el( 'p', null, t.loading );
		} else if ( items && ! items.length ) {
			body = el( 'p', null, t.none );
		} else if ( items ) {
			body = el( 'ul', null, items.map( function ( item ) {
				return el( 'li', { key: item.id, style: { marginBottom: '12px' } },
					el( 'a', { href: item.url, target: '_blank', rel: 'noopener' }, item.title ),
					el( 'br' ),
					el( 'small', null, ( t.reasons || {} )[ item.reason ] || '' ),
					el( 'br' ),
					el( Button, { variant: 'secondary', size: 'small', onClick: function () {
						navigator.clipboard.writeText( item.url ).then( function () { copied[ 1 ]( item.id ); } );
					} }, copied[ 0 ] === item.id ? t.copied : t.copy ),
					' ',
					el( Button, { variant: 'tertiary', size: 'small', onClick: function () { insert( item ); } }, t.insert )
				);
			} ) );
		}
		return el( Panel, { name: 'hiperlink-seo-link-suggestions', title: t.panel },
			el( 'p', null, t.help ),
			el( Button, { variant: 'secondary', onClick: find }, t.find ),
			body
		);
	}

	wp.plugins.registerPlugin( 'hiperlink-seo-link-suggestions', { render: Suggestions } );
}( window.wp ) );
