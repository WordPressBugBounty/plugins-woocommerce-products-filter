/* HUSKY Products Filter block: prints the [woof] filter form, rendered on the server.
   The editor shows a placeholder: the filter needs the storefront scripts to look right. */
( function ( wp ) {
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var txt = window.husky_filter_block || {};
	var title = txt.title || 'HUSKY Products Filter';

	wp.blocks.registerBlockType( 'husky/filter', {
		apiVersion: 3,
		title: title,
		description: txt.description || '',
		icon: 'filter',
		category: 'widgets',
		keywords: [ 'filter', 'products', 'woocommerce', 'husky', 'woof' ],
		supports: { html: false, anchor: false },
		edit: function () {
			var style = {
				border: '1px dashed #949494',
				borderRadius: '4px',
				padding: '16px 18px',
				background: '#f6f7f7',
				color: '#1e1e1e'
			};
			var blockProps = wp.blockEditor.useBlockProps ? wp.blockEditor.useBlockProps( { style: style } ) : { style: style };
			return el(
				'div',
				blockProps,
				el( 'div', { style: { fontWeight: 700, marginBottom: '6px' } }, title ),
				el( 'div', { style: { fontSize: '13px' } }, txt.placeholder || '' )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
