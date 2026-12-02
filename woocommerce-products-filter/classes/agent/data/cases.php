<?php
if ( ! defined( 'ABSPATH' ) ) {
	die( 'No direct access allowed' );
}
// Recipes for the administrator agent connection: ready scenarios "how to do X" and "what to do when Y", on the level of the
// tools of the connection. The list tool gives id, title, summary and the address of the full text; the single tool gives one recipe.
// Texts are read by an AI agent and are not translated. The full texts live on the site (base_url . id . '/') and can change
// without a plugin release; this file stays short and stable.
// Keys of one recipe: n (number in the task list), group (setup, compatibility, problems, bundles), title, summary (one line),
// ask (what to ask the owner first), steps (in order, with tool names and argument examples as JSON), check (what to verify and
// with which tool), mistakes (typical errors), docs (existing documentation pages, each answered 200 on 2026-11-30),
// verified (stand = backed by a check in the stage reports, code = confirmed by reading the plugin code, docs = documentation only).
// Settings are named by the label and the tab of the admin screen, with the key of the settings schema in brackets.
return array(
	'base_url' => 'https://products-filter.com/agent/',
	'docs_url' => 'https://products-filter.com/documentation/',
	'cases'    => array(

		// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
		// setup

		'build-filter-from-scratch'  => array(
			'n'        => 1,
			'group'    => 'setup',
			'title'    => 'Build a filter for a shop from scratch',
			'summary'  => 'A new shop or an empty filter: switch on categories, two or three main attributes and price, then place the filter where the owner wants it.',
			'ask'      => array(
				'What the shop sells and which two or three attributes shoppers choose by (size, color, brand). Propose them from the catalog and let the owner correct.',
				'Where the filter should stand: beside the products, above them, or on a separate page.',
				'Place it myself or give you the shortcode? Ask once per session.',
			),
			'steps'    => array(
				'Read the shop: husky_admin_describe_shop (theme kind, page builders, product numbers), then husky_admin_get_settings without arguments for the current structure and the Options tab.',
				'Call husky_admin_list_taxonomies. Pick the category taxonomy and the attributes with the most products; skip the ones marked service. husky_admin_list_terms {"taxonomy":"pa_size"} shows whether the terms suit a filter.',
				'Propose the set to the owner in plain words: categories, two or three attributes, price. Do not switch on everything the shop has.',
				'Preview: husky_admin_preview_settings {"structure":[{"element":"product_cat","on":true,"view":"checkbox","position":1},{"element":"pa_size","on":true,"view":"label"},{"element":"by_price","on":true,"view":"3"}]}. Element keys and views come from the structure block.',
				'Show the owner the "was / becomes" table and the warnings in his language, naming settings by label and tab. Wait for his consent.',
				'Apply: husky_admin_apply_settings {"preview_id":"<id>","confirm_count":<count from the preview>}. Say what was changed and that husky_admin_rollback with the returned snapshot_id undoes it.',
				'Placement: ask "place it myself or give you the shortcode?". For the shortcode call husky_admin_build_shortcode without arguments and hand over its lines. Otherwise call husky_admin_suggest_placement and offer its options.',
				'Preview the chosen place with husky_admin_preview_placement, name the page, sidebar or template, wait for consent, then husky_admin_apply_placement {"preview_id":"<id>","confirm_name":"<name from the preview>"}. husky_admin_undo_placement removes it.',
			),
			'check'    => array(
				'husky_admin_get_settings {"section":"structure"}: the chosen elements are on, in the agreed order.',
				'husky_admin_explain_filter {"params":{"product_cat":"<a category slug>"}}: the number found is above zero and the breakdown ends at it.',
				'Ask the owner to open the shop page and choose one value in the filter.',
			),
			'mistakes' => array(
				'Switching on every attribute of the shop. Start with two or three; more can be added later.',
				'Writing without a preview, or applying with a confirm_count that was not taken from the preview: the call is refused.',
				'Naming a setting to the owner by its key. Use the label and the tab from the preview table.',
				'Placing the filter before the owner said where it should stand.',
				'Ignoring a warning of the preview, for example a taxonomy without products: its block in the filter will be empty.',
			),
			'docs'     => array(
				'https://products-filter.com/creating-first-filter/',
				'https://products-filter.com/documentation/',
			),
			'verified' => 'stand',
		),

		'attribute-swatches'         => array(
			'n'        => 2,
			'group'    => 'setup',
			'title'    => 'Show an attribute as labels, colors or images',
			'summary'  => 'Size as clickable labels, color as swatches, brand as pictures: change the view of a taxonomy that is in the filter.',
			'ask'      => array(
				'Which attribute, and which look: labels with the term names, color swatches or images.',
				'For colors: the color of each term as a hex code, or permission to propose colors from the term names.',
				'For images: the owner picks the pictures himself in the admin; this connection does not set them.',
			),
			'steps'    => array(
				'husky_admin_get_settings {"section":"structure"}: find the taxonomy, its current view and the list available_views. A view that is missing there belongs to an extension that is off.',
				'husky_admin_list_terms {"taxonomy":"pa_color"}: note the term slugs and how many terms there are.',
				'Preview the view: husky_admin_preview_settings {"structure":[{"element":"pa_color","on":true,"view":"color"}]}. The views are "label", "color" and "image" ("View of the taxonomy" on the Structure tab, key tax_type.*).',
				'For colors add the color of each term to the same preview: "changes":[{"key":"color.pa_color.red","value":"#cc0000"}] ("Color of a term" on the Structure tab, key color.*.*). The term slug must exist in that taxonomy.',
				'Show the "was / becomes" table and the warnings to the owner, wait for consent, then husky_admin_apply_settings with the preview id and confirm_count. Say that husky_admin_rollback undoes it.',
				'Images of terms are not writable through this connection. Tell the owner: Structure tab, the row of that taxonomy, button "toggle image terms" (it appears after the view is saved), "Select Image" for each term, then Save.',
				'A long list can be shortened with "Not toggled terms count" on the Structure tab (key not_toggled_terms_count.*): the rest hides behind a "Show more" button.',
			),
			'check'    => array(
				'husky_admin_get_settings {"keys":["tax_type.pa_color"]}: the value is the chosen view.',
				'husky_admin_explain_filter {"params":{"pa_color":"red"}}: the number of products a click on that swatch opens.',
				'Ask the owner to look at the filter on the shop page: every term has its color or picture.',
			),
			'mistakes' => array(
				'Choosing "color" or "image" and leaving terms without a color or a picture: the preview warns that such terms show a placeholder.',
				'Changing the view of a taxonomy that is not switched on in the filter. The preview warns; switch it on in the same call.',
				'Using a term name where the slug is needed in the key color.*.*.',
				'On a multilingual shop colors are stored by term slug: a translated term is a separate term and needs its own color.',
			),
			'docs'     => array(
				'https://products-filter.com/extencion/color/',
				'https://products-filter.com/extencion/image/',
				'https://products-filter.com/extencion/labels/',
			),
			'verified' => 'code',
		),

		'price-stock-sale'           => array(
			'n'        => 3,
			'group'    => 'setup',
			'title'    => 'Price slider, in stock and on sale filters',
			'summary'  => 'Add a price range slider and the "In stock" and "On sale" switches to the filter.',
			'ask'      => array(
				'Price as a slider, a drop-down of ranges, two inputs or radio buttons? The slider is the usual choice.',
				'Should "In stock" also look into the variations of variable products?',
			),
			'steps'    => array(
				'husky_admin_get_settings {"section":"structure"}: see whether by_price, by_instock and by_onsales are on and with which view.',
				'husky_admin_describe_shop: products.out_of_stock and products.hide_out_of_stock. When WooCommerce already hides out of stock items, an "In stock" filter changes nothing for shoppers; say so.',
				'Preview: husky_admin_preview_settings {"structure":[{"element":"by_price","on":true,"view":"3"},{"element":"by_instock","on":true,"view":"switcher"},{"element":"by_onsales","on":true,"view":"checkbox"}]}.',
				'Price views ("Search by Price" on the Structure tab, key by_price.show): 1 WooCommerce range slider, 2 drop-down, 3 ion range slider, 4 text inputs, 5 radio buttons. Views 2 and 5 need "Drop-down OR radio price filter ranges" (key by_price.ranges), for example 0-50,51-100,101-i.',
				'For variable products set "Search in variable produts" of the stock element (key by_instock.use_for) to "both" when the owner wants variations checked.',
				'Show the "was / becomes" table and the warnings, wait for consent, apply with husky_admin_apply_settings and the confirm_count of the preview. Say that husky_admin_rollback undoes it.',
				'On a large catalog also propose "Optimize price filter" on the Advanced > Options tab (key price_transient): the price range is stored and cleared when a product is saved.',
			),
			'check'    => array(
				'husky_admin_explain_filter {"params":{"min_price":"10","max_price":"50","onsales":"salesonly"}}: the number found and the breakdown by condition.',
				'husky_admin_explain_filter {"params":{"stock":"instock"}}: how many products the "In stock" switch leaves.',
				'Ask the owner to move the slider on the shop page and to switch "On sale" on.',
			),
			'mistakes' => array(
				'Expecting "In stock" to remove products when WooCommerce hides out of stock items already.',
				'Choosing the drop-down or radio price view without ranges.',
				'Expecting variations to be counted: the result counts products, a variable product matches when the product itself fits.',
			),
			'docs'     => array(
				'https://products-filter.com/extencion/in-stock-checkbox/',
				'https://products-filter.com/extencion/on-sales-checkbox/',
			),
			'verified' => 'code',
		),

		'text-search-autocomplete'   => array(
			'n'        => 4,
			'group'    => 'setup',
			'title'    => 'Text search with suggestions',
			'summary'  => 'A search field in the filter that looks in titles, descriptions and SKU and shows found products while the shopper types.',
			'ask'      => array(
				'Where to search: the title only, or also the description, the excerpt and the SKU.',
				'A placeholder text for the field, in the language of the shop.',
			),
			'steps'    => array(
				'husky_admin_get_settings {"keys":["by_text.show","by_text.autocomplete","by_text.behavior","by_text.min_symbols","by_text.max_posts","by_text.sku_compatibility","by_text.placeholder"]}: the current state with labels and allowed values.',
				'Preview: husky_admin_preview_settings {"changes":[{"key":"by_text.show","value":"1"},{"key":"by_text.autocomplete","value":"1"},{"key":"by_text.behavior","value":"title_or_content_or_excerpt"},{"key":"by_text.placeholder","value":"Search products..."}]}.',
				'Other options of the same element on the Structure tab: "+SKU" (key by_text.sku_compatibility), "+Taxonomies" (key by_text.taxonomy_compatibility), "Min symbols" (key by_text.min_symbols), "Per page" (key by_text.max_posts) for the number of suggestions.',
				'To move the field to the top of the filter add "structure":[{"element":"by_text","position":1}] to the same preview.',
				'Show the "was / becomes" table and the warnings, wait for consent, apply with husky_admin_apply_settings. Tell the owner that husky_admin_rollback undoes it.',
				'For a search field outside the filter (a header, a page) hand over a shortcode: husky_admin_build_shortcode {"shortcode":"woof_text_filter"}.',
				'On a large catalog propose "Use cache" of the text element (key by_text.use_cache).',
			),
			'check'    => array(
				'husky_admin_get_settings {"section":"structure"}: by_text is on and stands where agreed.',
				'husky_admin_explain_filter {"params":{"woof_text":"<a word from a product title>"}}: the number found is above zero.',
				'Ask the owner to type three letters into the field on the shop page: the list of suggestions opens.',
			),
			'mistakes' => array(
				'Confusing this element with the Quick search extension: Quick search works from a data file built in advance, and its settings are not writable through this connection.',
				'Leaving the placeholder in English on a shop in another language.',
				'Setting "Min symbols" very low on a large catalog: every key press starts a search.',
			),
			'docs'     => array(
				'https://products-filter.com/search-products-by-text/',
				'https://products-filter.com/extencion/searching-by-text/',
			),
			'verified' => 'code',
		),

		'ajax-mode'                  => array(
			'n'        => 5,
			'group'    => 'setup',
			'title'    => 'AJAX mode: when to switch it on and what to check in the theme',
			'summary'  => 'Filtering without a page reload. It works when the theme draws the product list with the standard WooCommerce hooks, and it needs a check on the storefront.',
			'ask'      => array(
				'Does the owner want results without a page reload, and can he test the shop page right after the change?',
			),
			'steps'    => array(
				'husky_admin_describe_shop: theme.is_block, page_builders, cache.plugins, filter.storefront_mode. husky_admin_list_placements: shop_page.builder and, on a block theme, block_templates with products_block.',
				'Decide. A classic theme whose product archive fires woocommerce_before_shop_loop and woocommerce_after_shop_loop: AJAX mode can be tried. A block theme with the Product Collection block or a shop page made by a page builder: keep the reload mode.',
				'Preview: husky_admin_preview_settings {"changes":[{"key":"woof_try_ajax","value":"1"}]} ("Try to ajaxify the shop" on the Options tab). Read the warnings: they name a block theme and say what to test.',
				'Show the "was / becomes" table and the warnings to the owner, wait for consent, apply with husky_admin_apply_settings. Tell him that husky_admin_rollback returns the reload mode.',
				'Set "Products per page" on the Advanced > Options tab (key per_page) to products.per_page_on_shop from husky_admin_describe_shop, so the list keeps its length after filtering and after reset.',
				'If the result count, the sorting drop-down or a per page selector of the theme stop updating, fill "Result count css selector", "Order dropdown css selector", "Per page css selector" on the Advanced > Options tab (keys result_count_redraw, order_dropdown_redraw, per_page_redraw).',
				'Run husky_admin_health and read the check "Page cache together with AJAX mode": a cached shop page must not live longer than about 10 hours, or the shop pages are excluded from the page cache.',
				'If the storefront check fails and no selector helps, roll back: the reload mode works with every theme.',
			),
			'check'    => array(
				'husky_admin_explain_filter {"params":{"onsales":"salesonly"},"mode":"ajax"} and the same with "mode":"reload": for a guest the two numbers should agree.',
				'Ask the owner to filter on the shop page as a guest: the product list changes without a reload, page 2 and the sorting still work.',
				'husky_admin_log_tail: no new lines after the test.',
			),
			'mistakes' => array(
				'Switching AJAX mode on for a block theme: the address changes but the Product Collection block is not redrawn.',
				'Leaving "Products per page" empty: in AJAX mode the list can take the WordPress "Blog pages show at most" number instead of the shop number.',
				'A theme with its own pagination markup: AJAX paging is bound to .woocommerce-pagination a.page-numbers and stops working when the theme prints something else.',
				'Testing only while logged in: an administrator sees private products on the plain page, the AJAX list takes published ones only.',
			),
			'docs'     => array(
				'https://products-filter.com/tab-options/',
				'https://products-filter.com/pagination-troubles-in-ajax-mode/',
			),
			'verified' => 'stand',
		),

		'counts-and-empty-terms'     => array(
			'n'        => 6,
			'group'    => 'setup',
			'title'    => 'Product counts, dynamic recount and hiding empty terms',
			'summary'  => 'Numbers next to filter terms that follow the current selection, and terms that would give no products hidden.',
			'ask'      => array(
				'Should shoppers see the numbers, or only have the empty terms hidden?',
			),
			'steps'    => array(
				'husky_admin_get_settings without arguments: read "Show count", "Dynamic recount" and "Hide empty terms" on the Options tab. husky_admin_health: the checks "Counters", "HUSKY counter cache" and "Turbo mode data".',
				'Explain the three levels: "Show count" prints the stored count of a term; "Dynamic recount" recounts it for the current selection; "Hide empty terms" hides terms that would give nothing. The second and the third work only together with the first.',
				'Preview: husky_admin_preview_settings {"changes":[{"key":"woof_show_count","value":"1"},{"key":"woof_show_count_dynamic","value":"1"},{"key":"woof_hide_dynamic_empty_pos","value":"1"}]}.',
				'If the owner wants empty terms hidden but no numbers, add "Hide terms count text" on the Advanced > Options tab: {"key":"hide_terms_count_txt","value":"1"}. Counting stays on, only the number text is hidden.',
				'Read the warnings. On a catalog above 5000 products the preview suggests the counter cache: "Cache dynamic recount number for each item in filter" on the Advanced > Options tab (key cache_count_data).',
				'Show the "was / becomes" table and the warnings, wait for consent, apply with husky_admin_apply_settings. Say that husky_admin_rollback undoes it.',
				'With the counter cache on tell the owner: stored counts live until the cache is cleared. The automatic cleaning period is a field next to that option that appears once the cache is on; it is not in the settings schema, so he sets it by hand.',
			),
			'check'    => array(
				'husky_admin_check_counter {"taxonomy":"product_cat","term":"<slug>"}: "match" is true and "shown_how" says that dynamic recount is on.',
				'husky_admin_check_counter {"taxonomy":"pa_size","term":"l","params":{"product_cat":"clothing"}}: the number follows the selection.',
				'Ask the owner to choose a category on the shop page: the numbers of the other blocks change and empty terms disappear.',
			),
			'mistakes' => array(
				'Switching on "Dynamic recount" or "Hide empty terms" without "Show count": they do nothing, the preview warns.',
				'Turbo mode is on: it forces these three options off on every request, so the change will not last. The preview warns.',
				'Counter cache on and automatic cleaning off: numbers go stale after products change. husky_admin_clear_cache clears them.',
				'Static counts of attributes ignore stock and catalog visibility: this is how stored term counts work, not an error of the filter.',
			),
			'docs'     => array(
				'https://products-filter.com/tab-options/',
				'https://products-filter.com/how-to-hide-empty-counts/',
			),
			'verified' => 'stand',
		),

		'filters-per-category'       => array(
			'n'        => 7,
			'group'    => 'setup',
			'title'    => 'Different filters for different categories',
			'summary'  => 'Show only the filter elements that make sense in each category: by hiding empty terms, by a separate shortcode per page, or by a rule of the Conditionals extension.',
			'ask'      => array(
				'Which categories need their own set, and which elements belong to each.',
				'Are these the standard category pages of the shop, or separate pages the owner built?',
				'Place it myself or give you the shortcode?',
			),
			'steps'    => array(
				'husky_admin_list_terms {"taxonomy":"product_cat"}: the categories with ids and slugs. husky_admin_get_settings {"section":"structure"}: what is in the filter now.',
				'Start with the way that needs no placement. With "Show count", "Dynamic recount" and "Hide empty terms" on (Options tab) a category page counts inside that category, so terms without products there are hidden. See the recipe counts-and-empty-terms.',
				'For a page of its own build the form: husky_admin_build_shortcode {"shortcode":"woof","attributes":{"tax_only":"pa_size,pa_color","by_only":"by_price","taxonomies":"product_cat:15"}}. tax_only and by_only choose the elements, taxonomies limits the counts to the category.',
				'Use the same taxonomies value in the product list of that page: husky_admin_build_shortcode {"shortcode":"woof_products","attributes":{"taxonomies":"product_cat:15","per_page":"12","is_ajax":"1"}}.',
				'On an existing page: husky_admin_preview_placement {"where":"page","post_id":<id>,"position":"start","shortcode":"<the woof line>"}, name the page, wait for consent, husky_admin_apply_placement. husky_admin_undo_placement removes it.',
				'A new page of one category: husky_admin_preview_placement {"where":"new_page","title":"...","shortcode":"<the woof line>","products":"<the woof_products line>"}. It is created as a draft; the owner publishes it.',
				'The standard category archives of a classic theme need code for a different form per category. Look at husky_admin_snippet_templates (filter_above_products), then husky_admin_preview_snippet with code that prints the right [woof tax_only=...] by is_product_category().',
				'Show the owner the whole code and what it does, wait for consent, then husky_admin_apply_snippet. If a snippet cannot be added on this site, hand the code over with husky_admin_manual_step {"what":"code","type":"php","code":"..."}.',
				'Rules of the Conditionals extension ("Data for default filter" on the Advanced > Conditionals tab, key woof_conditionals) show an element only after another one is selected, for example product_cat>pa_size. The key is not writable: the owner types the rule himself.',
			),
			'check'    => array(
				'husky_admin_list_placements: the page is listed in content_with_filter with its shortcodes.',
				'husky_admin_list_snippets: the snippet is listed and active, when one was added.',
				'Ask the owner to open each category or page: only the agreed elements are shown and filtering stays inside the category.',
			),
			'mistakes' => array(
				'Two filter forms on one page. The documentation allows one form per page: do not print a second one next to the automatic filter or a widget.',
				'Using term slugs in the taxonomies attribute: it takes term ids in the form taxonomy:id,id+taxonomy:id.',
				'A taxonomy listed in tax_only is shown even when it is switched off in the settings: check the list.',
				'Different taxonomies values in [woof] and [woof_products] on the same page: counts and results will not agree.',
			),
			'docs'     => array(
				'https://products-filter.com/how-to-show-different-filters-on-different-pages/',
				'https://products-filter.com/how-to-show-different-filters-per-category-in-woof-dynamic-filtering/',
				'https://products-filter.com/extencion/conditionals/',
				'https://products-filter.com/shortcode/woof/',
			),
			'verified' => 'code',
		),

		'mobile-filter'              => array(
			'n'        => 8,
			'group'    => 'setup',
			'title'    => 'Filter on mobile devices: a slide-out panel',
			'summary'  => 'On phones the filter hides behind a handle or a button and slides out on demand.',
			'ask'      => array(
				'On phones only, or the same panel on every device?',
				'Which side of the screen the handle sits on, and its text.',
				'For the shortcode variants: place it myself or give you the shortcode?',
			),
			'steps'    => array(
				'husky_admin_describe_shop (theme kind, cache.plugins) and husky_admin_list_placements (where the filter stands now, auto_filter_on_shop). husky_admin_get_settings {"section":"tabs-slideout"}: the Slideout settings with labels and allowed values.',
				'Settings only: husky_admin_preview_settings {"changes":[{"key":"woof_slideout_show","value":"1"},{"key":"woof_slideout_mobile","value":"1"},{"key":"woof_slideout_position","value":"left"},{"key":"woof_slideout_type_btn","value":"1"},{"key":"woof_slideout_txt","value":"Filter"}]}.',
				'What these do (Advanced > Slideout tab): "Global visibility" prints the panel with the filter on WooCommerce pages, "Mobile behavior" set to "Show only on mobile" limits it to phones, "Position" is the side, "Button as" text uses "Slideout text".',
				'Show the "was / becomes" table, wait for consent, apply with husky_admin_apply_settings. Say that husky_admin_rollback undoes it.',
				'If the desktop filter is the automatic one, keep it for desktop only: "Set filter automatically" on the Options tab (key woof_set_automatically) value "3" (Yes, but only for desktop). Otherwise phones get both the panel and the form.',
				'Alternative without the panel, a form that collapses on phones: hand over [woof sid="mobile" mobile_mode="1"] built with husky_admin_build_shortcode, and [woof_mobile] for the place of the open button.',
				'For a panel on pages that are not WooCommerce pages use the ready snippet: husky_admin_snippet_templates {"template":"filter_slideout_panel"}, husky_admin_preview_snippet {"template":"filter_slideout_panel"}, show the code, wait for consent, husky_admin_apply_snippet.',
			),
			'check'    => array(
				'husky_admin_get_settings {"keys":["woof_slideout_show","woof_slideout_mobile"]}: the values are as agreed.',
				'Ask the owner to open the shop page on a phone: the handle is there, the panel opens and a chosen value filters the list. On desktop the panel is absent.',
			),
			'mistakes' => array(
				'Mobile and desktop variants are chosen on the server by the device. A page cache that keeps one copy for all devices serves the wrong variant: the cache must keep separate mobile pages.',
				'The panel and the automatic filter both on for phones: the filter appears twice.',
				'mobile_mode without sid: the form does not collapse.',
				'The global panel is printed only on WooCommerce pages (shop, category, product). Other pages need the shortcode [woof_slideout].',
			),
			'docs'     => array(
				'https://products-filter.com/how-display-filter-on-mobile-devices/',
				'https://products-filter.com/extencion/slideout/',
			),
			'verified' => 'code',
		),

		'seo-urls'                   => array(
			'n'        => 9,
			'group'    => 'setup',
			'title'    => 'Readable addresses of filter results (SEO URL request)',
			'summary'  => 'Filter results get addresses like /shop/swoof/onsale/product_cat-clothing/ instead of a query string; titles and descriptions of such pages come from rules the owner adds.',
			'ask'      => array(
				'Does the owner want search engines to index filtered pages, or only tidy addresses?',
				'Should the word swoof in the address be replaced by another one?',
			),
			'steps'    => array(
				'husky_admin_describe_shop: permalinks.plain must be false, the extension needs permalinks. husky_admin_get_settings {"section":"tabs-url-request"}: "Enable/Disable", "Disable page indexing", "URL depth".',
				'husky_admin_list_extensions: the SEO URL request extension is listed as on (it is part of the plugin).',
				'If "Enable/Disable" is No: husky_admin_preview_settings {"changes":[{"key":"woof_url_request.enable","value":"1"}]} (Advanced > SEO URL request tab), show the table, wait for consent, husky_admin_apply_settings. husky_admin_rollback undoes it.',
				'Another word instead of swoof: "Search slug" on the Advanced > Options tab (key swoof_search_slug). Warn the owner that links with the old word stop matching. Never the letter "s", never the name of a taxonomy or a term, no digits at the end.',
				'"Disable page indexing" and "URL depth" (keys woof_url_request.page_index and woof_url_request.index_deep) are not writable through this connection. Tell the owner where they are: Advanced > SEO URL request.',
				'SEO rules (address pattern, title, description and text of a filtered page) are added by the owner on the same tab with "Add SEO rule"; they are not in the settings schema. Explain the pattern from the documentation, for example /color-{any}/.',
			),
			'check'    => array(
				'husky_admin_explain_filter {"url":"https://<shop>/shop/swoof/onsale/product_cat-clothing/"}: the request is recognised and the number matches the page.',
				'Ask the owner to choose a filter value on the shop page and to look at the address bar.',
			),
			'mistakes' => array(
				'Plain permalinks: the readable addresses do not work.',
				'Changing the search slug on a live shop without telling the owner that old links break.',
				'A page cache or a CDN that ignores the /swoof/ part of the address serves the unfiltered page; see the recipe cache-and-cdn.',
				'Promising titles and descriptions for filtered pages: they need SEO rules that only the owner can add.',
			),
			'docs'     => array(
				'https://products-filter.com/seo-links-for-products-search-results/',
				'https://products-filter.com/extencion/seo-url-request/',
			),
			'verified' => 'code',
		),

		'large-catalog-speed'        => array(
			'n'        => 10,
			'group'    => 'setup',
			'title'    => 'Large catalog: what to switch on for speed',
			'summary'  => 'Settings that keep the filter fast on thousands of products: the caches of HUSKY, a lighter counter mode, fewer pages where the plugin starts, Turbo mode.',
			'ask'      => array(
				'How often products and prices change (daily imports or rare edits): this decides how long caches may live.',
				'Is the setup of the shop finished? The caches are meant for a shop that is already live.',
			),
			'steps'    => array(
				'husky_admin_describe_shop: products.published and variations, cache.plugins, cache.persistent_object_cache. husky_admin_health: counter cache, terms cache, Turbo mode. husky_admin_get_settings {"section":"structure"}: how many elements are on.',
				'Preview the caches (Advanced > Options tab): husky_admin_preview_settings {"changes":[{"key":"cache_count_data","value":"1"},{"key":"cache_terms","value":"1"},{"key":"price_transient","value":"1"}]}: "Cache dynamic recount number for each item in filter", "Cache terms", "Optimize price filter".',
				'Optional in the same preview: "Optimize loading of HUSKY JavaScript files" (key optimize_js_files) and, for the text search, "Use cache" (key by_text.use_cache).',
				'If counts are not needed propose "Dynamic recount" = No on the Options tab (key woof_show_count_dynamic): it runs a count for every term on every page view.',
				'Show the "was / becomes" table and the warnings, wait for consent, apply with husky_admin_apply_settings. Say that husky_admin_rollback undoes it.',
				'Tell the owner about cache age: with the caches on, new products and terms reach counts and lists after the cache is cleared. The automatic cleaning period is a field next to each cache option that he sets by hand; husky_admin_clear_cache clears them at once.',
				'"Init plugin on the next site pages only" on the Advanced > Code tab (key init_only_on) keeps HUSKY off pages without a filter. Propose it only with the full list of addresses: on every other page the filter and its shortcodes stop existing.',
				'Turbo mode (Advanced > Turbo mode tab, key woof_turbo_mode.enable) is not writable here. The owner switches the extension on, enables it and builds its data file himself. It forces AJAX mode on and the counter options off, with a default limit of 15000 products.',
			),
			'check'    => array(
				'husky_admin_health: the cache checks say what is stored; no "attention" about the shop page being blocked by the page restriction.',
				'husky_admin_check_counter for one term after the change: "match" is true.',
				'Ask the owner to compare the time of the same filtered page before and after, as a guest.',
			),
			'mistakes' => array(
				'Switching the caches on while the catalog is still being filled: numbers and term lists look wrong until the cache is cleared.',
				'Counter cache or terms cache together with Turbo mode: the documentation says to keep them off then, and the settings page hides them.',
				'Filling "Init plugin on the next site pages only" without the shop and category addresses: the filter disappears there. husky_admin_health shows it.',
				'Above 200000 published products the diagnostic tools (husky_admin_explain_filter, husky_admin_check_counter) refuse to run, to keep the shop responsive.',
			),
			'docs'     => array(
				'https://products-filter.com/searching-is-slow/',
				'https://products-filter.com/extencion/turbo-mode/',
				'https://products-filter.com/how-to-speed-up-woof-text-filter-searches/',
			),
			'verified' => 'code',
		),

		// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
		// compatibility

		'wpml-polylang'              => array(
			'n'        => 11,
			'group'    => 'compatibility',
			'title'    => 'WPML and Polylang: what to set up and how labels are translated',
			'summary'  => 'A multilingual shop: check that the terms have translations, translate the labels of the filter and test the numbers in every language.',
			'ask'      => array(
				'Which languages must have a working filter.',
				'The translations of the filter labels the owner wants, per language.',
			),
			'steps'    => array(
				'husky_admin_describe_shop: multilingual.plugin, default and languages. husky_admin_health: the check "Translations of filter terms" counts the terms that have no translation in some language and gives examples.',
				'A term without a translation does not appear in the filter in that language. HUSKY has nothing to set here: the owner translates the terms in WPML or Polylang. Give him the examples from the health check.',
				'husky_admin_get_settings {"section":"structure"}: note the labels of the elements (custom labels of taxonomies, titles of the price and text elements, placeholders).',
				'Labels are translated in "WPML taxonomies labels translations" on the Advanced > Code tab, shown only while WPML or Polylang is active. One line per label: language, colon, the original label, ^, the translation. Example: es:Size^Tamano.',
				'That field is not in the settings schema of the connection: prepare the lines and let the owner paste and save them. With WPML the prefix is the language code; with Polylang the code compares it with the site locale (for example de_DE).',
				'Check the numbers per language: husky_admin_explain_filter {"params":{"product_cat":"<slug in that language>"},"lang":"de"} and husky_admin_check_counter {"taxonomy":"pa_size","term":"<slug>","lang":"de"}.',
				'If static counts differ between languages propose "Dynamic recount" on the Options tab (key woof_show_count_dynamic) with husky_admin_preview_settings: a stored term count can include other languages. Show the table, wait for consent, apply; husky_admin_rollback undoes it.',
			),
			'check'    => array(
				'husky_admin_health: "Translations of filter terms" is "ok" after the owner translated the terms.',
				'husky_admin_check_counter with "lang" for each language: "match" is true.',
				'Ask the owner to open the shop in each language and to read the block titles of the filter.',
			),
			'mistakes' => array(
				'Looking for a HUSKY setting when a term is missing in one language: the term has no translation.',
				'Checking a term of another language without the lang argument: the tools use the default language.',
				'Term colors are stored by term slug: translated terms need their own colors.',
				'After a change a translated page may still come from a page cache: HUSKY clears only its own caches.',
			),
			'docs'     => array(
				'https://products-filter.com/working-with-wpml/',
			),
			'verified' => 'code',
		),

		'cache-and-cdn'              => array(
			'n'        => 12,
			'group'    => 'compatibility',
			'title'    => 'Caching plugins and a CDN',
			'summary'  => 'How the filter lives with a page cache: what HUSKY clears itself, what the owner must purge, and what to exclude from the cache.',
			'ask'      => array(
				'Which cache plugin, server cache or CDN stores HTML pages, and how long a stored page lives.',
				'Can the owner change the settings of that cache himself? This connection cannot.',
			),
			'steps'    => array(
				'husky_admin_describe_shop: cache.plugins, cache.persistent_object_cache, filter.storefront_mode. A server cache or a CDN is not detected: ask the owner.',
				'husky_admin_health: the checks "Page cache together with AJAX mode", "Persistent object cache", "HUSKY counter cache" and "HUSKY terms cache".',
				'Tell the owner the rule: HUSKY clears only its own caches (counters, term lists, price range), automatically after settings are applied through this connection and on demand with husky_admin_clear_cache. The page cache of another plugin, of the server or of a CDN is never purged by HUSKY.',
				'So after every change of settings or of placement the owner purges the page cache himself. Say it each time you apply something on a shop with a cache.',
				'AJAX mode on: the page carries a security token of the filter. Keep the lifetime of cached shop pages under about 10 hours or exclude them from the cache, otherwise AJAX requests start to fail with "nonce error".',
				'Reload mode: filtered pages are separate addresses with a query string or with the /swoof/ part. The cache and the CDN must not ignore them. Read the current word with husky_admin_get_settings {"keys":["swoof_search_slug"]}.',
				'Device variants (the automatic filter for mobile or desktop only, mobile_mode, the Slideout "Mobile behavior") are chosen on the server. Use them only when the cache keeps separate mobile pages.',
				'These are settings of the cache plugin or of the CDN: this connection cannot change them. Explain them to the owner in plain words and name the addresses to exclude.',
			),
			'check'    => array(
				'After the owner purged the cache ask him to open the shop in a private window as a guest and to filter once.',
				'husky_admin_health again: the cache checks carry no new "attention".',
				'husky_admin_log_tail: no HUSKY errors.',
			),
			'mistakes' => array(
				'Saying "the cache is cleared" after husky_admin_clear_cache: only the caches of HUSKY are, the page cache is not.',
				'Judging the result while logged in: many caches skip logged in users, shoppers still get the old page.',
				'A long page cache lifetime together with AJAX mode.',
				'After settings were changed outside WordPress (a database import) a persistent object cache keeps the old values until it is flushed.',
			),
			'docs'     => array(),
			'verified' => 'code',
		),

		'page-builder-shop-page'     => array(
			'n'        => 13,
			'group'    => 'compatibility',
			'title'    => 'Shop page built with a page builder',
			'summary'  => 'The catalog is an ordinary page made in Elementor, Divi, Beaver Builder or another builder: put the filter next to its product list.',
			'ask'      => array(
				'Which page shows the products, and where on it the filter should stand (above the products, in the left column).',
				'Place it myself or give you the shortcode?',
			),
			'steps'    => array(
				'husky_admin_describe_shop: page_builders with the flag automatic. husky_admin_list_placements: shop_page.builder, builder_pages (builder, products_shown_by, has_filter) and builder_templates.',
				'Automatic placement exists for Elementor (free), Divi 4 and Beaver Builder. Every other builder (and Divi 5) gets the shortcode and the name of the element to paste it into. Templates of Elementor Pro and layouts of the Divi Theme Builder are listed but not changed.',
				'husky_admin_page_structure {"post_id":<id>}: sections, columns and widgets with ids. Show the owner the structure in plain words and agree on the place. Elements marked can_take_the_filter can hold the filter.',
				'Look at summary.products. The filter needs a product list on the same page: [woof_products] or [products] in a Shortcode element. Free Elementor has no product widgets of its own. Without a list the filter sends the shopper to the shop page.',
				'Preview: husky_admin_preview_placement {"where":"builder_page","post_id":<id>,"target":"<element id>","position":1}. "target":"page" puts the filter into a new container between the top level elements. "shortcode" places a built variant.',
				'If the answer has "automatic": false nothing can be placed: give the owner "shortcode", "element" and "how" from the answer (Divi: Code module; WPBakery: Text Block element; Bricks: Shortcode element).',
				'Otherwise tell the owner what is added and where, name the page, wait for consent, then husky_admin_apply_placement {"preview_id":"<id>","confirm_name":"<page title from the preview>"}. husky_admin_undo_placement removes it.',
				'For the hand-over at any moment: husky_admin_build_shortcode without arguments returns the [woof] line, its variants and the element of each installed builder; husky_admin_manual_step {"what":"shortcode","post_id":<id>} adds how to check and how to remove.',
			),
			'check'    => array(
				'husky_admin_page_structure again: summary.has_filter is true.',
				'husky_admin_explain_filter {"params":{"product_cat":"<slug>"},"mode":"ajax"}: this is the query of [woof_products]; compare its number with the page.',
				'Ask the owner to open the page and to choose a value: the list changes and the address stays on that page.',
			),
			'mistakes' => array(
				'Using where=page for a builder page: refused, the content of a builder page is never written directly.',
				'Unpublished changes in the builder editor, or elements of a switched off add-on on the page: the placement is refused and the owner gets the shortcode.',
				'The WooCommerce shop page itself cannot be edited with free Elementor: work with the page that really shows the products.',
				'A products widget of the builder (Elementor Pro and similar) is not filtered out of the box; the documentation has a compatibility snippet. Prefer [woof_products].',
				'Expecting "Set filter automatically" to work there: the health check says that on such a page the automatic filter and the main query of WooCommerce do not apply.',
			),
			'docs'     => array(
				'https://products-filter.com/make-page-builders-and-custom-template-filterable/',
				'https://products-filter.com/compatibility-with-elementor/',
				'https://products-filter.com/compatibility/',
			),
			'verified' => 'code',
		),

		'block-theme'                => array(
			'n'        => 14,
			'group'    => 'compatibility',
			'title'    => 'Block theme: where the filter block goes',
			'summary'  => 'A theme with the site editor has no sidebars: the filter block is inserted into the product catalog template, in front of the product list.',
			'ask'      => array(
				'On all catalog pages (shop and categories) or on one page only?',
				'Place it myself or give you the shortcode? In the editor the block is called "HUSKY Products Filter".',
			),
			'steps'    => array(
				'husky_admin_describe_shop: theme.is_block is true. husky_admin_list_placements: block_templates with id, name, changed_by_the_owner, has_filter_block and products_block.',
				'Call the template by the name the site editor shows (for example "Product Catalog"), not by its id. Tell the owner which pages it draws and whether he changed it before.',
				'Preview: husky_admin_preview_placement {"where":"template","template":"<id from block_templates>","position":"before_products"}. The other position is "after_title". The answer has the markup before and after.',
				'Tell the owner: the filter block is inserted in front of the product list of the template with that name, nothing else in it changes. Wait for his consent to change exactly this template.',
				'Apply: husky_admin_apply_placement {"preview_id":"<id>","confirm_name":"<template name from the preview>"}. Say that husky_admin_undo_placement takes the block out; a template he never changed returns to the version of the theme.',
				'Category, tag and attribute archives may use their own templates from the list. Repeat the preview for each one the owner wants, one consent per template.',
				'Keep the reload mode: check with husky_admin_get_settings that "Try to ajaxify the shop" (key woof_try_ajax) is No. AJAX mode does not redraw the Product Collection block.',
				'For filtering without a reload on a block theme propose a page with the filter and [woof_products]: husky_admin_preview_placement {"where":"new_page","title":"Catalog"} creates it as a draft that the owner publishes himself.',
			),
			'check'    => array(
				'husky_admin_list_placements: has_filter_block is true for the template.',
				'husky_admin_explain_filter {"params":{"onsales":"salesonly"},"mode":"reload"}: the number the shop page must show for that selection.',
				'Ask the owner to open the shop page: the filter stands above the products and a chosen value reloads the page with fewer products.',
			),
			'mistakes' => array(
				'Using where=widget: a block theme usually registers no sidebars.',
				'Trying to change the header, the footer or the front page: only templates of the product catalog can be changed.',
				'Applying without confirm_name or with another name: refused, the owner must have agreed to that very template.',
				'Switching AJAX mode on afterwards: the address changes, the product block stays as it was.',
				'The template already has the filter block: the preview answers already_there. Do not insert a second one.',
			),
			'docs'     => array(
				'https://products-filter.com/creating-first-filter/',
				'https://products-filter.com/shortcode/woof_products/',
			),
			'verified' => 'stand',
		),

		// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
		// problems

		'counter-mismatch'           => array(
			'n'        => 15,
			'group'    => 'problems',
			'title'    => 'The number next to a term differs from the products that open',
			'summary'  => 'The filter says 10 next to a category and 2 products open. Find the reason with the counter check before changing anything.',
			'ask'      => array(
				'Which term, and on which page or with which other values selected. The address from the browser is best.',
				'Was the owner logged in when he saw it?',
			),
			'steps'    => array(
				'Do not guess. husky_admin_check_counter {"taxonomy":"product_cat","term":"<slug>","url":"<address the owner sees>"} (or "params" instead of "url"; add "lang" on a multilingual shop).',
				'Read "shown_next_to_term", "opens_on_click", "match" and "reasons". Each reason has a code and an explanation; "facts" holds the numbers behind them.',
				'no_dynamic_recount, stored_term_count, parent_without_children, out_of_stock, catalog_visibility: the number is the stored term count and does not follow stock, visibility or the selection. Propose "Dynamic recount" on the Options tab; it needs "Show count".',
				'Preview it: husky_admin_preview_settings {"changes":[{"key":"woof_show_count","value":"1"},{"key":"woof_show_count_dynamic","value":"1"}]}, show the table, wait for consent, husky_admin_apply_settings. husky_admin_rollback undoes it.',
				'outdated_counter_cache: the counter cache is older than the catalog. Tell the owner and, after his consent, call husky_admin_clear_cache. Then advise an automatic cleaning period next to the cache option; he sets it by hand.',
				'language: repeat the check with "lang". variations: an attribute counts products, not variations. two_queries: in AJAX mode the list and the counters are built by two queries; look at "Listen catalog visibility" (Advanced > Options tab, key listen_catalog_visibility).',
				'unknown, or no reason: husky_admin_explain_filter for "request_after_click" from facts, once with "mode":"reload" and once with "mode":"ajax", then husky_admin_health. Explain the breakdown to the owner step by step.',
			),
			'check'    => array(
				'husky_admin_check_counter with the same arguments: "match" is true.',
				'Ask the owner to click the term as a guest in a private window and to compare.',
			),
			'mistakes' => array(
				'Clearing caches or switching options before running the check.',
				'Comparing while logged in as an administrator: the plain shop page can count private products that shoppers and the AJAX list do not get.',
				'Promising equal numbers with static counts: for attributes the stored count is kept without regard to stock and visibility.',
				'Turbo mode is on: it forces "Show count" and "Dynamic recount" off, so the change will not last.',
			),
			'docs'     => array(
				'https://products-filter.com/tab-options/',
				'https://products-filter.com/how-to-hide-empty-counts/',
			),
			'verified' => 'stand',
		),

		'filter-not-shown'           => array(
			'n'        => 16,
			'group'    => 'problems',
			'title'    => 'The filter does not appear on the shop or category page',
			'summary'  => 'The filter is set up but shoppers do not see it. Check the known causes in order: page restriction, empty structure, placement, device, page builder, cache.',
			'ask'      => array(
				'The address of the page where the filter is missing, and whether it is missing for everyone, only on phones or only for guests.',
				'Where the owner expects it: a sidebar, above the products, a block in the template.',
			),
			'steps'    => array(
				'husky_admin_health first. "Page restriction" at attention: "Init plugin on the next site pages only" (Advanced > Code tab, key init_only_on) does not let the shop page through, so HUSKY does not start there. "Filter structure" at attention: nothing is switched on.',
				'husky_admin_list_placements: a HUSKY widget in a sidebar (has_husky), a page with [woof] or the filter block, a template with has_filter_block, and the value of auto_filter_on_shop. If nothing is placed, that is the answer: go to placement.',
				'"Set filter automatically" on the Options tab (key woof_set_automatically) with value 2 or 3 shows the filter on one kind of device only. The automatic filter can also be collapsed behind a button: "Hide auto filter by default" on the Design tab (key woof_auto_hide_button).',
				'Widget placed but not visible: the theme decides which sidebar the shop page shows. likely_shop is a guess from the name; ask the owner which sidebar he sees on the shop page.',
				'shop_page.builder is not empty, or health reports "Shop page and page builders": the shop is an ordinary builder page, see the recipe page-builder-shop-page. On a block theme see block-theme: the block in the catalog template is the dependable way.',
				'husky_admin_log_tail: a PHP error of the plugin can stop the form from printing. husky_admin_describe_shop cache.plugins: an old stored page may still be served; the owner purges the page cache.',
				'Fix what was found with the matching preview tool (husky_admin_preview_settings or husky_admin_preview_placement), show the owner what changes, wait for consent, apply, and name the undo (husky_admin_rollback or husky_admin_undo_placement).',
			),
			'check'    => array(
				'husky_admin_health: no attention for the page restriction and for the structure.',
				'husky_admin_list_placements shows the placement the owner agreed to.',
				'Ask the owner to open the page as a guest in a private window, on desktop and on a phone.',
			),
			'mistakes' => array(
				'Placing the filter a second time when the first one is only hidden (collapsed, another device, a stored page).',
				'Emptying "Init plugin on the next site pages only" without asking: the owner may have limited the plugin on purpose. Propose to add the shop addresses instead.',
				'Assuming that the sidebar with the widget is the sidebar of the shop page.',
				'Forgetting category pages: a block theme can use another template for them.',
			),
			'docs'     => array(
				'https://products-filter.com/creating-first-filter/',
				'https://products-filter.com/how-to-show-or-hide-widget-only-on-selected-site-pages/',
			),
			'verified' => 'stand',
		),

		'layout-or-pagination-lost'  => array(
			'n'        => 17,
			'group'    => 'problems',
			'title'    => 'Product layout or pagination breaks after filtering',
			'summary'  => 'After a filter is applied the product grid changes its look, or the pager disappears or stops working. Usually AJAX mode and the theme do not fit together.',
			'ask'      => array(
				'What exactly changes: the columns, the product cards, the pager, the sorting; and on which page.',
				'Does it happen right after choosing a value, or after going to page 2?',
			),
			'steps'    => array(
				'husky_admin_describe_shop: theme, page_builders, filter.storefront_mode. husky_admin_list_placements: shop_page.builder and block_templates. husky_admin_health: "Influence on the main product query" and "Shop page and page builders".',
				'husky_admin_log_tail {"lines":50}: a PHP error during the filtered request can cut the page. husky_admin_explain_filter {"url":"<the filtered address>"}: "found" and "per_page" say how many pages there should be.',
				'AJAX mode: the redrawn list is printed by HUSKY with the standard WooCommerce product template and hooks. A theme or builder that draws its own grid looks different after the redraw; paging works only with the standard markup .woocommerce-pagination a.page-numbers.',
				'First fix to propose in AJAX mode: husky_admin_preview_settings {"changes":[{"key":"woof_try_ajax","value":"0"}]}. In reload mode the theme draws the filtered page itself. Show the table, wait for consent, apply; husky_admin_rollback undoes it.',
				'To keep AJAX mode: fill "Result count css selector", "Order dropdown css selector" and "Per page css selector" (Advanced > Options tab, keys result_count_redraw, order_dropdown_redraw, per_page_redraw) with the selectors of the theme.',
				'Too many or too few pages: compare "per_page" of husky_admin_explain_filter with products.per_page_on_shop of husky_admin_describe_shop and set "Products per page" on the Advanced > Options tab (key per_page) to the shop number.',
				'Reload mode on a page that is not the product archive: look at "Disable swoof influence" (Advanced > Options tab, key disable_swoof_influence). When it is Yes the filter does not turn other pages into the product archive and results can stay unfiltered there.',
				'A page with [woof_products]: columns and products per page are set in the shortcode. Build it with husky_admin_build_shortcode {"shortcode":"woof_products","attributes":{"columns":"3","per_page":"12","is_ajax":"1"}}.',
			),
			'check'    => array(
				'husky_admin_explain_filter in the mode of the shop: "found" and "per_page" match what the page shows.',
				'Ask the owner to filter, go to page 2, change the sorting and reset.',
				'husky_admin_log_tail: no new lines.',
			),
			'mistakes' => array(
				'Trying CSS fixes before checking the mode: in AJAX mode the markup itself differs.',
				'Block theme with AJAX mode: the Product Collection block is not redrawn at all.',
				'Editing theme files. Code goes only through husky_admin_snippet_templates, husky_admin_preview_snippet and husky_admin_apply_snippet, with husky_admin_manual_step as the fallback.',
				'"Products per page" applies only while a filter is active: the plain shop page keeps the number set in WooCommerce.',
			),
			'docs'     => array(
				'https://products-filter.com/pagination-troubles-in-ajax-mode/',
				'https://products-filter.com/how-to-fix-pagination-showing-too-many-pages-with-woof-filtering/',
				'https://products-filter.com/make-page-builders-and-custom-template-filterable/',
			),
			'verified' => 'code',
		),

		'filter-is-slow'             => array(
			'n'        => 18,
			'group'    => 'problems',
			'title'    => 'The filter works slowly',
			'summary'  => 'Filtering or the shop page takes seconds. Find what is expensive (counts, long term lists, text search, no caches) before switching anything.',
			'ask'      => array(
				'What is slow: opening the shop page, applying a filter, or typing in the text search.',
				'Since when, and what changed then (more products, a new attribute, a new plugin).',
			),
			'steps'    => array(
				'husky_admin_describe_shop: products.published, variations, versions.php, cache. husky_admin_health: counter cache, terms cache, Turbo mode, page restriction. husky_admin_log_tail: errors of the plugin.',
				'husky_admin_get_settings without arguments: "Dynamic recount" and "Hide empty terms" (Options tab) and the structure. husky_admin_list_taxonomies: the number of terms of each taxonomy in the filter. Dynamic recount runs a count for every term on every page view.',
				'Name the likely cost to the owner in plain words: many terms with dynamic counts, the price range computed each time, text search in descriptions, the plugin starting on every page.',
				'Propose the cheapest change first, as one preview: husky_admin_preview_settings {"changes":[{"key":"cache_count_data","value":"1"},{"key":"cache_terms","value":"1"},{"key":"price_transient","value":"1"}]} (Advanced > Options tab).',
				'If that is not enough: "Dynamic recount" = No (key woof_show_count_dynamic), fewer elements in the structure, a drop-down instead of a long checkbox list, "Use cache" for the text search (key by_text.use_cache).',
				'Show each table with its warnings, wait for consent, apply with husky_admin_apply_settings, say that husky_admin_rollback undoes it. Change one thing at a time so the owner can tell what helped.',
				'Turbo mode is for catalogs where this is not enough. It is not writable here: the owner enables it on the Advanced > Turbo mode tab and builds the data file. See the recipe large-catalog-speed for its limits.',
			),
			'check'    => array(
				'husky_admin_health: the caches are on and report stored rows after a few page views.',
				'husky_admin_check_counter for one term: "match" is still true with the cache on.',
				'Ask the owner to time the same filtered page before and after, as a guest.',
			),
			'mistakes' => array(
				'Blaming the filter without looking: a slow page can come from the theme, another plugin or the hosting. husky_admin_log_tail returns only lines about HUSKY.',
				'Switching every cache on at once and not telling the owner that counts and term lists now wait for a cache clear.',
				'Proposing database or server changes through this connection: it changes HUSKY settings only.',
			),
			'docs'     => array(
				'https://products-filter.com/searching-is-slow/',
				'https://products-filter.com/how-to-speed-up-woof-text-filter-searches/',
				'https://products-filter.com/extencion/turbo-mode/',
			),
			'verified' => 'code',
		),

		'count-differs-after-reset'  => array(
			'n'        => 19,
			'group'    => 'problems',
			'title'    => 'After reset the shop shows a different number of products',
			'summary'  => 'The plain shop page shows 12 products, after a filter and Reset it shows 10; or the total differs. The cause is in how the AJAX list is built.',
			'ask'      => array(
				'Which number differs: the products on one page, or the total in the result count.',
				'Was the owner logged in as an administrator when he compared?',
			),
			'steps'    => array(
				'husky_admin_describe_shop: filter.storefront_mode and products.per_page_on_shop. In reload mode a reset opens the plain shop page and the numbers always agree; the difference belongs to AJAX mode.',
				'husky_admin_get_settings {"keys":["per_page","listen_catalog_visibility","woof_try_ajax"]}.',
				'husky_admin_explain_filter without params, once with {"mode":"reload"} and once with {"mode":"ajax"}: compare "found" and "per_page". This is the plain shop page as a guest, built in both ways.',
				'Different products per page: "Products per page" (Advanced > Options tab, key per_page) is empty (-1) or is not the shop number. Preview {"changes":[{"key":"per_page","value":"<per_page_on_shop>"}]}, show the table and the warning, wait for consent, apply.',
				'Different total for a guest: "Listen catalog visibility" (Advanced > Options tab, key listen_catalog_visibility) is No, so the AJAX list also shows products hidden from the catalog. Propose Yes with husky_admin_preview_settings.',
				'Different total only while logged in: an administrator sees private products on the plain page, the AJAX list takes published ones only. Shoppers are not affected; explain it and ask him to compare in a private window.',
				'After husky_admin_apply_settings say what was changed and that husky_admin_rollback with the snapshot_id undoes it.',
			),
			'check'    => array(
				'husky_admin_explain_filter in both modes again: "found" and "per_page" agree.',
				'Ask the owner to filter, press Reset and count the products as a guest.',
			),
			'mistakes' => array(
				'Looking for the cause in counters or caches: this one is about the product list, not about the numbers next to terms.',
				'Setting "Products per page" to a number that differs from the shop page: the difference stays, only with other numbers.',
				'Promising the same total to a logged in administrator in AJAX mode.',
			),
			'docs'     => array(
				'https://products-filter.com/tab-options/',
			),
			'verified' => 'stand',
		),

		'new-products-not-found'     => array(
			'n'        => 20,
			'group'    => 'problems',
			'title'    => 'The filter does not see new products, terms or attributes',
			'summary'  => 'Products were added or an attribute was created, but the filter shows old numbers, misses terms or has no block for the attribute.',
			'ask'      => array(
				'What exactly is missing: a product in the results, a term in a block, or a whole attribute.',
				'An example: the product, and the term or attribute it should be found by.',
			),
			'steps'    => array(
				'husky_admin_health: "HUSKY counter cache", "HUSKY terms cache", "Turbo mode data" and, on a multilingual shop, "Translations of filter terms". They say whether stored data is older than the catalog.',
				'A whole attribute is missing: husky_admin_list_taxonomies. If it is listed with in_filter false, switch it on: husky_admin_preview_settings {"structure":[{"element":"pa_material","on":true,"view":"checkbox"}]}, table, consent, husky_admin_apply_settings; husky_admin_rollback undoes it.',
				'If the attribute is not in husky_admin_list_taxonomies at all, it is not a global attribute. Values typed into a product as a custom attribute are not a taxonomy and cannot be filtered: the owner creates the attribute under Products > Attributes and assigns its terms.',
				'A term is missing: husky_admin_list_terms {"taxonomy":"pa_material","search":"<name>"} shows whether it exists and its count. With the terms cache on the list is stored: tell the owner and, after his consent, husky_admin_clear_cache.',
				'Wrong numbers: husky_admin_check_counter for the term. The reason outdated_counter_cache means the counter cache: clear it the same way and advise an automatic cleaning period, which he sets by hand next to the cache option.',
				'A product missing from the results: husky_admin_explain_filter {"params":{"pa_material":"<term slug>"}} and read the breakdown: hidden from the catalog, out of stock, another language. "first_page_ids" lists what is found.',
				'Turbo mode: its data file is older than the catalog until it is rebuilt. husky_admin_clear_cache does not touch it; the owner updates it on the Advanced > Turbo mode tab. The data file of Quick search is updated on its own tab as well.',
			),
			'check'    => array(
				'husky_admin_health: the cache checks no longer report stale data.',
				'husky_admin_check_counter for the term: "match" is true; the product is among the results of husky_admin_explain_filter.',
				'Ask the owner to find the new product through the filter as a guest; on a shop with a page cache he purges it first.',
			),
			'mistakes' => array(
				'Clearing caches when the attribute is simply not switched on in the Structure tab.',
				'Expecting variations to be counted: a variable product matches an attribute when the product itself carries the term.',
				'Leaving the caches on with automatic cleaning off on a shop that adds products every day.',
				'A term without a translation is missing only in that language; see the recipe wpml-polylang.',
			),
			'docs'     => array(
				'https://products-filter.com/filtering-by-product-attribute-doesn-work/',
				'https://products-filter.com/extencion/turbo-mode/',
			),
			'verified' => 'code',
		),

		// ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
		// bundles with other plugins of the author

		'woot-product-table'         => array(
			'n'        => 21,
			'group'    => 'bundles',
			'title'    => 'WOOT product table filtered by the HUSKY filter',
			'summary'  => 'The owner wants products as a table (price list, quick order). WOOT, a free plugin of the same developer, shows the table and HUSKY filters it on the same page.',
			'ask'      => array(
				'On which page the table should stand, and which columns matter.',
				'With a page reload (the way the demo of the author works) or without a reload.',
				'Place the HUSKY form myself or give you both shortcodes?',
			),
			'steps'    => array(
				'Only when the owner asked about a table: husky_admin_recommend_plugins {"task":"product table"}. Read "installed", "active", "free", "with_husky" and "advice". Say that WOOT is free and made by the same developer as HUSKY.',
				'Not installed: give the link from "page" and stop there; the owner installs plugins himself. Already active: do not suggest installing it, go on with the pairing.',
				'Read: husky_admin_list_placements (where the form stands, which page is the shop), husky_admin_health (page restriction, Turbo mode), husky_admin_get_settings {"keys":["woof_autosubmit"]}.',
				'The rule: the HUSKY form and the table stand on one WordPress page (a page, not a post), and the table shortcode carries filter_provider="woof". HUSKY needs no setting. The pair is [woof] and [woot filter_provider="woof"].',
				'Take the [woof] line from husky_admin_build_shortcode. A table made in the WOOT constructor has an id: [woot id=N filter_provider="woof"]. This connection places only HUSKY shortcodes: the owner pastes the [woot] line himself.',
				'If he wants the form placed: husky_admin_preview_placement {"where":"page","post_id":<id>,"position":"start"}, name the page, wait for consent, husky_admin_apply_placement with confirm_name. husky_admin_undo_placement removes it.',
				'Without a reload: husky_admin_build_shortcode {"shortcode":"woof","attributes":{"ajax_redraw":"1","autosubmit":"1"}} next to the same [woot] line. Do not offer this variant with Turbo mode on or with a table in json mode.',
				'To leave one filter on the page add disable_filter_form=1 to the [woot] shortcode: the table hides its own filter form.',
			),
			'check'    => array(
				'Ask the owner to choose one value: the address gets the filter parameters and stays on the same page, the table shows only matching rows.',
				'husky_admin_explain_filter {"params":{"product_cat":"<slug>"},"mode":"ajax"} for the same selection: compare the number with the table.',
				'Two filters together, a price range alone, then Reset: after reset the table shows all products. Page 2 of the table keeps the filter.',
			),
			'mistakes' => array(
				'The attribute filter_provider="woof" missing or misspelled: the page reloads with the parameters and the table stays unfiltered. Check this first.',
				'The form on one page and the table on another: it works on the same page only.',
				'HUSKY does not start on that page because of "Init plugin on the next site pages only": husky_admin_health shows it.',
				'Counts next to filter terms do not know the rules of the table, for example a table of one category.',
				'Recommending WOOT when the owner did not ask about tables, or more than once per session.',
			),
			'docs'     => array(
				'https://products-filter.com/extencion/woocommerce-product-table/',
			),
			'verified' => 'code',
		),
	),
);
