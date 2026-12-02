<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}
// Ready, tested code snippets for the administrator agent connection. The agent takes one of these
// before writing code of its own. Every PHP snippet checks that HUSKY is there, so it is harmless
// when the plugin is switched off. Texts are read by an AI agent and are not translated.
// type: php | css | js; where: front | admin | everywhere.
return array(
	'filter_above_products' => array(
		'title'   => 'HUSKY filter above the product list',
		'type'    => 'php',
		'where'   => 'front',
		'what'    => 'Prints the filter in three columns above the products of the shop and of the product category pages, through the WooCommerce hook woocommerce_before_shop_loop.',
		'needs'   => 'A theme that draws the product archive with the standard WooCommerce hooks (classic themes). On a block theme use the filter block in the catalog template instead.',
		'code'    => "add_action(\n\t'woocommerce_before_shop_loop',\n\tfunction () {\n\t\t// nothing to print when HUSKY is switched off\n\t\tif ( ! shortcode_exists( 'woof' ) ) {\n\t\t\treturn;\n\t\t}\n\t\techo do_shortcode( '[woof sid=\"flat_white woof_auto_3_columns\"]' );\n\t},\n\t5\n);",
		'remove'  => 'Switch the snippet off or delete it. Do not combine it with "Set filter automatically" on the Options tab: the filter would be printed twice.',
	),
	'filter_slideout_panel' => array(
		'title'   => 'HUSKY filter in a slide-out panel',
		'type'    => 'php',
		'where'   => 'front',
		'what'    => 'Adds a handle at the edge of the screen on every storefront page; a click slides the filter out. Uses the [woof_slideout] shortcode of the Slideout extension.',
		'needs'   => 'The Slideout extension of HUSKY switched on (Extensions tab). Without it the snippet prints nothing.',
		'code'    => "add_action(\n\t'wp_footer',\n\tfunction () {\n\t\t// the shortcode exists only while HUSKY and its Slideout extension are on\n\t\tif ( ! shortcode_exists( 'woof_slideout' ) ) {\n\t\t\treturn;\n\t\t}\n\t\techo do_shortcode( '[woof_slideout]' );\n\t}\n);",
		'remove'  => 'Switch the snippet off or delete it.',
	),
	'term_count_plain'      => array(
		'title'   => 'HUSKY term counts without brackets',
		'type'    => 'php',
		'where'   => 'front',
		'what'    => 'Shows the number of products next to a filter term as a plain number instead of a number in brackets, through the HUSKY filter woof_term_count_format.',
		'needs'   => '"Show count" switched on (Options tab).',
		'code'    => "add_filter(\n\t'woof_term_count_format',\n\tfunction ( \$format ) {\n\t\t// %d is replaced by the number of products\n\t\treturn ' %d';\n\t}\n);",
		'remove'  => 'Switch the snippet off or delete it. The filter is simply not called when HUSKY is off.',
	),
	'filter_sticky_sidebar' => array(
		'title'   => 'HUSKY filter stays visible while scrolling',
		'type'    => 'css',
		'where'   => 'front',
		'what'    => 'Keeps the HUSKY widget in the sidebar on screen while the shopper scrolls a long product list (desktop widths only).',
		'needs'   => 'The filter placed as the HUSKY widget in a sidebar. The theme must not hide the overflow of the sidebar column.',
		'code'    => "@media (min-width: 993px) {\n\t.widget-woof {\n\t\tposition: sticky;\n\t\ttop: 24px;\n\t}\n}",
		'remove'  => 'Switch the snippet off or delete it.',
	),
	'filter_compact_titles' => array(
		'title'   => 'HUSKY filter with compact block titles',
		'type'    => 'css',
		'where'   => 'front',
		'what'    => 'Makes the titles of the filter blocks smaller and tightens the space between the blocks.',
		'needs'   => 'Nothing.',
		'code'    => ".woof_container h4 {\n\tfont-size: 15px;\n\tmargin: 0 0 6px;\n}\n.woof_container {\n\tmargin-bottom: 10px;\n}",
		'remove'  => 'Switch the snippet off or delete it.',
	),
	'scroll_to_products'    => array(
		'title'   => 'HUSKY scrolls to the products after filtering',
		'type'    => 'js',
		'where'   => 'front',
		'what'    => 'In AJAX mode, scrolls the page to the top of the product list after the filter redraws it. Listens to the HUSKY event woof_ajax_done.',
		'needs'   => '"Try to ajaxify the shop" switched on (Options tab).',
		'code'    => "( function () {\n\tif ( typeof jQuery === 'undefined' ) {\n\t\treturn;\n\t}\n\tjQuery( document ).on( 'woof_ajax_done', function () {\n\t\tvar list = document.querySelector( '#woof_results_by_ajax, ul.products' );\n\t\tif ( list ) {\n\t\t\tlist.scrollIntoView( { behavior: 'smooth', block: 'start' } );\n\t\t}\n\t} );\n} )();",
		'remove'  => 'Switch the snippet off or delete it.',
	),
);
