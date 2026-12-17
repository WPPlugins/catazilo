=== Catazilo - Product Catalog, Quote Requests & Filters ===
Contributors: slsdev
Tags: product catalog, catalog, quote request, product filter, brands
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 4.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A product catalog with categories, brands, galleries, specifications, filters and quote buttons. No prices, cart or checkout.

== Description ==

Catazilo turns WordPress into a product catalog for businesses that sell through quotes, showrooms or dealers instead of an online checkout. Add products with galleries and specifications, organize them by category, brand and tag, and let visitors filter the catalog and ask for a quote.

It does not add prices, a cart, checkout, payments, shipping, orders or stock, and it does not need WooCommerce or any other plugin.

= Products =

* A Products post type with a full description, a short description, a featured image, a sortable image gallery and an optional SKU.
* Hierarchical categories (with category images), brands and tags.
* Attributes such as Color, Thickness or Size, with reusable values, a per-product "visible on the product page" switch and an option to use each attribute as a catalog filter.
* A gallery manager in the product editor: thumbnail grid, drag-and-drop or keyboard reordering. Removing an image from a gallery never deletes the Media Library file.
* An attribute values manager (rename, delete, bulk edit, bulk delete, search) and "Add new values" in the product editor, without page reloads.

= Catalog =

* Product archive and category pages that work with block themes and classic themes.
* Four product card designs: Minimal, Modern Commerce, Editorial and Showcase.
* A filter sidebar (categories, brands, tags and attributes) with search, sorting and pagination, refreshed with AJAX. Filters still work without JavaScript.
* A quick view popup on product cards.

= Product pages =

* Four single product layouts: Split, Stacked, Gallery focus and Editorial.
* Image gallery with thumbnails, arrows, swipe, keyboard support and a full-screen viewer.
* Specifications, key facts, related products and breadcrumbs.
* "Get a quote" and "Check availability" buttons that link to pages you choose, plus phone, email and location details.
* Empty fields are left out completely: no empty boxes or headings.

= Display anywhere =

* Shortcodes: `[catazilo]` (a full catalog with fixed filters), `[catazilo_products]`, `[catazilo_product]`, `[catazilo_featured_products]`, `[catazilo_categories]` and `[catazilo_field]`.
* A Shortcode Generator in the settings with multi-select filters.
* Blocks: Products grid, Featured products, Single product and Product categories.
* A read-only REST API (`/wp-json/catazilo/v1/products`) and PHP functions for theme developers.

= Themes and page builders =

* Catazilo blocks are available in the block editor (Gutenberg). In Elementor, Divi, WPBakery Page Builder and any other builder that runs WordPress shortcodes, place a catalog or product list with the `[catazilo]` shortcodes.
* A theme's own `single-product.php` (child theme first, then parent theme), a Site Editor `single-product.html` template, or an Elementor Pro Theme Builder "Single" template is used automatically when present. Otherwise Catazilo uses its own layout.
* Product data for custom templates: the `[catazilo_field]` shortcode, a Block Bindings source (`catazilo/product`) and Elementor dynamic tags (Product field, Product image, Product gallery).
* Template files can be copied to `your-theme/catazilo/` and changed there.

= Import, export and SEO =

* CSV import and export of every product field (title, SKU, status, slug, descriptions, categories, brands, tags, attributes, featured image and gallery), with a downloadable demo file and field guide. Categories, brands, tags and attribute values are matched by name or slug and created when missing. Re-importing a file updates products by SKU or slug instead of creating duplicates.
* Images can be Media Library attachment IDs, file names, uploads paths or web addresses. Optionally, images given as web addresses, or as attachment IDs of the site the file was exported from, are downloaded into the Media Library. Gallery order is kept.
* Product and product category sitemaps that work with WordPress core sitemaps, Rank Math and Yoast SEO, without duplicate entries.
* Product structured data (schema.org Product, without prices) when no SEO plugin provides it.

= Privacy =

Catazilo does not track visitors and does not send data anywhere. It stores only the products, terms and settings you create in your own WordPress database.

Catazilo contacts another site only during a CSV import, and only when the administrator running the import chooses it: with "Download images given as web addresses" it downloads the image files named in the CSV, and with "Original site address" it reads image addresses from that site's public REST API (`/wp/v2/media/{id}`) and downloads those images. Nothing is sent to those sites except the requests for the files. No other remote requests are made.

== Installation ==

1. In your WordPress admin, go to Plugins → Add New Plugin and search for "Catazilo", or upload the plugin ZIP with Plugins → Add New Plugin → Upload Plugin.
2. Activate Catazilo.
3. Go to Catazilo → Add New Product to create your first product, or Catazilo → Import / Export to import a CSV file.
4. Open Catazilo → Settings to choose the card design, the single product layout, colors and the quote and contact links.
5. Visit /products/ to see the catalog. If the address shows "not found", open Settings → Permalinks and click Save once.

== Frequently Asked Questions ==

= Is WooCommerce required? =

No. Catazilo is a standalone catalog and does not need WooCommerce or any other plugin. It does not add prices, a cart or checkout.

= How are products created? =

Go to Catazilo → Add New Product. Enter the title, the full and short descriptions, a featured image, gallery images, an optional SKU, categories, brands, tags and specifications, then publish. You can also import many products at once from a CSV file.

= How are categories and brands assigned? =

In the product editor, tick categories in the Categories box and brands in the Brand box. Both boxes have an "Add New" link, so you can create a category or brand without leaving the product. Categories can also be managed under Catazilo → Categories and brands under Catazilo → Brands.

= How are product galleries managed? =

Use the Product Gallery box in the product editor. Click "Add Gallery Images" to choose images from the Media Library, drag thumbnails to reorder them (or focus an image and use Shift + arrow keys), and click × to remove an image from the gallery. Removing never deletes the image from the Media Library. The featured image is always shown first on the product page.

= How do product shortcodes work? =

`[catazilo]` shows a catalog with a filter sidebar. Restrict it with attributes, for example `[catazilo brand="mannington" category="vinyl" limit="12" columns="3"]`. Several values in one attribute mean "any of these" (`brand="a,b"`) and different attributes must all match. Any attribute slug works too, for example `thickness="5-mm,6-mm"`. Visitor filters only narrow this fixed selection. Build shortcodes visually in Catazilo → Settings → Shortcode Generator, which also lists every option.

= Can a theme override the single product template? =

Yes. If your theme (or child theme) has a `single-product.php` file, WordPress uses it for product pages, and Catazilo does not add its own sections to it. Block themes can add a `single-product.html` template in the Site Editor. To start from the Catazilo layout instead, copy files from the plugin's `templates` folder to `your-theme/catazilo/` and edit the copies.

= Is Elementor supported? =

Yes. Catazilo works on pages built with Elementor. With Elementor Pro, a Theme Builder "Single" template whose display conditions include products is used for product pages. Catazilo adds Elementor dynamic tags for product fields, the product image and the gallery; WooCommerce widgets are not needed. The `[catazilo]` shortcodes also work in Elementor's Shortcode widget.

= Does it work with Divi, WPBakery or other page builders? =

Yes. Add a catalog or product list to any page with the Catazilo shortcodes, using the builder's Shortcode, Code or Text module (for example the Divi Code module or the WPBakery Text Block). Use the Shortcode Generator in Catazilo → Settings to build the shortcode. In the block editor (Gutenberg), use the Catazilo blocks or the Shortcode block. The product archive, category and single product pages work with your theme whichever builder you use.

= How does CSV import work? =

Go to Catazilo → Import / Export, download the demo CSV and the field guide, fill in your products (only the title is required) and upload the file. The columns are `title, sku, status, slug, description, short_description, categories, brands, tags, attributes, featured_image, gallery_images`. Products are imported in small batches with a progress bar. Existing products are updated when their SKU or slug matches, and possible duplicates are listed for review. Problems are reported per row on the summary screen and in a downloadable error report.

= How are images imported from another site? =

Attachment IDs only exist on the site that exported them, so Catazilo never assumes an ID from another site is the same image here. Use web addresses or file names in the CSV and tick "Download images given as web addresses", or enter the original site's address so its attachment IDs are looked up through that site's public REST API and downloaded. Each file is downloaded once and reused on later imports. Only image files are accepted.

= How are password-protected products handled? =

A password-protected product is left out of the catalog, filters, shortcodes, blocks, the REST API, sitemaps and structured data. Its own page shows only the WordPress password form until the visitor enters the password.

= Can I add my own CSS? =

Catazilo has no Custom CSS box. Use Appearance → Customize → Additional CSS, the Site Editor's styles, or your (child) theme's stylesheet. Catazilo's colors and sizes can be changed in Catazilo → Settings.

= How do sitemap integrations work? =

Catazilo adds a products sitemap and a product categories sitemap. With Rank Math or Yoast SEO they are added to that plugin's sitemap index; otherwise they are added to the WordPress core sitemap. File names and on/off switches are in Catazilo → Settings → General → SEO Sitemap Settings. Product entries are never listed twice.

= Will plugin updates preserve existing data? =

Yes. Updates do not delete or rename products, categories, brands, attributes, images, galleries, SKUs or settings. Even deleting the plugin keeps your data unless you turn on "Delete data on uninstall" in the settings. Media Library files are never deleted by the plugin.

= Does Catazilo collect data or contact other sites? =

It does not track visitors or send data anywhere, and it does not load files from other sites on your pages. The only remote requests are image downloads during a CSV import, when the administrator turns that option on (see Privacy above).

= How do I translate Catazilo? =

All texts use the catazilo text domain. Translations from translate.wordpress.org are loaded automatically.

== Changelog ==

= 4.0.1 =
Security and output-handling fixes for the WordPress.org manual review.

* REST `catazilo/v1/products`: author-scoped draft/pending/future queries so `edit_posts` alone cannot enumerate other authors' non-public products via search or `X-WP-Total`; object-level `read_post` checks; password-protected products excluded; status only returned when the user can edit the product.
* Settings sanitizer: never puts raw slug input into validation messages; rejects malformed nested arrays.
* Request URI helper: rejects scheme/host smuggling, null bytes and CR/LF; rebuilds path+query via `wp_parse_url` for subdirectory installs.
* Composed HTML/SVG printed through `catazilo_kses_svg()` / `catazilo_kses_ui()` allowlists (gallery, filters, settings previews, single product fragments).
* CSV field-guide download streams plain Markdown with safe download headers.

= 4.0.0 =
First release of Catazilo, a rebuilt plugin with its own code and data structure.

* Products use the `catazilo_product` post type with `catazilo_category`, `catazilo_brand`, `catazilo_tag` and `catazilo_attr_*` taxonomies. REST namespace `catazilo/v1`, blocks `catazilo/*`, shortcode `[catazilo]`.
* CSV import of all twelve columns, matching or creating terms, updating existing products by SKU or slug, keeping gallery order, and reporting errors and warnings per row. A UTF-8 byte order mark at the start of the file is handled.
* Optional image download during import: from web addresses in the CSV, or by looking up the original site's attachment IDs through its public REST API.
* Password-protected, private and draft products are never listed or exposed by the catalog, shortcodes, blocks, the REST API, sitemaps or structured data.
* Product descriptions are filtered with wp_kses_post(); encoded markup in imported text stays text.
* Redirects are built from sanitized values and validated with wp_validate_redirect().
* Sitemap addresses come from WordPress core, Yoast SEO or Rank Math instead of fixed paths.
* Admin notices appear only on Catazilo screens.
* No Custom CSS setting: use the theme or Additional CSS instead.
