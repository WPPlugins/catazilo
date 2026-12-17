<?php
/**
 * CSV product import and export.
 *
 * Export: one product, selected products (bulk action) or all products,
 * streamed in pages so large catalogs do not exhaust memory.
 * Import: Upload → Map columns → Preview and validate → Options → Batches →
 * Summary with a downloadable error report.
 *
 * Column names are stable keys. Common alternative headers (such as
 * "Product title" or "Name") are recognized and mapped automatically.
 *
 * @package Catazilo
 */

namespace Catazilo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog CSV tools. Price and payment fields are intentionally absent.
 */
class Csv_Tools {
	const SCHEMA      = 2;
	const BATCH_SIZE  = 20;
	const MAX_BYTES   = 8388608; // 8 MB.
	const MAX_ROWS    = 20000;
	const MAX_LOG     = 2000;
	const ANNOTATED   = 'ANNOTATED EXAMPLE - DO NOT IMPORT';
	const DEMO_PREFIX = 'catazilo-demo-';

	/**
	 * Every column the importer understands: key => label.
	 *
	 * This is the single schema shared by the demo CSV, the empty template,
	 * the importer and all exports. The first block is the export and demo schema
	 * (TEMPLATE_COLUMNS, in the same order); the rest are optional extra columns
	 * that the importer accepts when a CSV contains them.
	 */
	const FIELDS = array(
		'title'              => 'Product title',
		'sku'                => 'SKU',
		'status'             => 'Status',
		'slug'               => 'Slug',
		'description'        => 'Full description',
		'short_description'  => 'Short description',
		'categories'         => 'Categories',
		'brands'             => 'Brands',
		'tags'               => 'Tags',
		'attributes'         => 'Attributes',
		'featured_image'     => 'Featured image',
		'gallery_images'     => 'Gallery images',
		'id'                 => 'Product ID',
		'featured_image_url' => 'Featured image URL',
		'gallery_image_urls' => 'Gallery image URLs',
		'menu_order'         => 'Menu order',
		'date'               => 'Published date',
		'meta'               => 'Meta (JSON)',
	);

	/**
	 * Columns of the demo CSV and the empty template, in order. Only "title"
	 * is required (for new products); every other column is optional and may
	 * be left empty or removed.
	 */
	const TEMPLATE_COLUMNS = array(
		'title',
		'sku',
		'status',
		'slug',
		'description',
		'short_description',
		'categories',
		'brands',
		'tags',
		'attributes',
		'featured_image',
		'gallery_images',
	);

	/**
	 * Alternative header spellings (normalized: lower case, single spaces).
	 */
	const HEADER_ALIASES = array(
		'product id'           => 'id',
		'product title'        => 'title',
		'title'                => 'title',
		'name'                 => 'title',
		'product name'         => 'title',
		'full description'     => 'description',
		'description html'     => 'description',
		'short description'    => 'short_description',
		'excerpt'              => 'short_description',
		'featured image'       => 'featured_image',
		'featured image id'    => 'featured_image',
		'image'                => 'featured_image',
		'image id'             => 'featured_image',
		'gallery images'       => 'gallery_images',
		'gallery image ids'    => 'gallery_images',
		'gallery'              => 'gallery_images',
		'brand'                => 'brands',
		'vendor'               => 'brands',
		'vendors'              => 'brands',
		'category'             => 'categories',
		'product categories'   => 'categories',
		'tag'                  => 'tags',
		'attribute'            => 'attributes',
		'product attributes'   => 'attributes',
	);

	/**
	 * The two example products of the demo CSV (TEMPLATE_COLUMNS order).
	 *
	 * Values are clean product data: no explanations in brackets. Image cells
	 * use the sample images bundled with the plugin (catazilo-demo-*.jpg),
	 * which the importer adds to the Media Library on first use, so the demo
	 * imports on any site. On your own products, use Media Library attachment
	 * IDs instead (see the field guide). Both rows are drafts so importing the
	 * demo never publishes example products.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function demo_rows() {
		return array(
			array(
				'title'             => 'Harbor Oak Rigid Core Vinyl Plank',
				'sku'               => 'CZ-DEMO-001',
				'status'            => 'draft',
				'slug'              => '',
				'description'       => "<p>Rigid core vinyl plank with a natural oak look and a 100% waterproof core.</p>\n<ul>\n<li>Click-lock floating installation</li>\n<li>Attached acoustic underlayment</li>\n</ul>",
				'short_description' => 'Waterproof rigid core plank with a warm oak visual.',
				'categories'        => 'Flooring > Vinyl Plank',
				'brands'            => 'Northwood Flooring',
				'tags'              => 'Waterproof|Pet Friendly',
				'attributes'        => 'Color: Beige|Gray; Thickness: 6.5 mm; Width: 7 in; Wear Layer: 20 mil',
				'featured_image'    => 'catazilo-demo-oak.jpg',
				'gallery_images'    => 'catazilo-demo-grain.jpg|catazilo-demo-white.jpg',
			),
			array(
				'title'             => 'Slate Gray Laminate, 12 mm',
				'sku'               => 'CZ-DEMO-002',
				'status'            => 'draft',
				'slug'              => '',
				'description'       => '<p>Scratch-resistant laminate, 7 1/2" wide and 48" long. Text with "quotes" and commas, like this, is kept exactly.</p>',
				'short_description' => 'Scratch-resistant laminate in a cool gray tone.',
				'categories'        => 'Flooring > Laminate',
				'brands'            => 'Coastline Floors',
				'tags'              => 'Scratch Resistant',
				'attributes'        => 'Color: Gray; Thickness: 12 mm',
				'featured_image'    => 'catazilo-demo-charcoal.jpg',
				'gallery_images'    => 'catazilo-demo-dove.jpg',
			),
		);
	}

	const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Set by find_image(): whether the last file name matched several images.
	 *
	 * @var bool
	 */
	private static $ambiguous = false;

	/**
	 * Export images as uploads-relative paths instead of attachment IDs.
	 *
	 * @var bool
	 */
	private static $portable_media = false;

	/**
	 * Import option: the file comes from another site, so numeric attachment
	 * IDs are ignored (they would point to unrelated images here).
	 *
	 * @var bool
	 */
	private static $ignore_ids = false;

	/**
	 * Import option: download images given as web addresses that are not in
	 * the Media Library yet.
	 *
	 * @var bool
	 */
	private static $download_images = false;

	/**
	 * Import option: address of the site the CSV was exported from. Numeric
	 * attachment IDs are then looked up on that site (public REST API) instead
	 * of in this Media Library.
	 *
	 * @var string
	 */
	private static $source_site = '';

	/**
	 * Rows per batch when images may be downloaded (each row can fetch several files).
	 */
	const DOWNLOAD_BATCH_SIZE = 4;

	/**
	 * Attachment meta key holding the address an image was downloaded from,
	 * so the same file is never downloaded twice.
	 */
	const SOURCE_URL_META = '_catazilo_source_url';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_catazilo_export_products', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_catazilo_export_template', array( __CLASS__, 'export_template' ) );
		add_action( 'admin_post_catazilo_demo_csv', array( __CLASS__, 'demo_csv' ) );
		add_action( 'admin_post_catazilo_import_errors', array( __CLASS__, 'error_report' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_post' ) );
		add_action( 'wp_ajax_catazilo_import_batch', array( __CLASS__, 'ajax_batch' ) );
		add_filter( 'bulk_actions-edit-' . catazilo_post_type(), array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . catazilo_post_type(), array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 20, 2 );
		add_action( 'post_submitbox_misc_actions', array( __CLASS__, 'submitbox_action' ) );
		add_action( 'admin_footer-edit.php', array( __CLASS__, 'list_toolbar' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'list_assets' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Field documentation (single source for the guide and the importer)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Documentation for every column.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function field_guide() {
		return array(
			'id'                 => array(
				'type'     => __( 'Integer', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'WordPress post ID of an existing product. Leave empty for new products.', 'catazilo' ),
				'example'  => '1234',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Used only when the ID belongs to a product whose slug, title or SKU also matches the row. An ID of another content type is rejected, so IDs from another site never overwrite unrelated products.', 'catazilo' ),
			),
			'title'              => array(
				'type'     => __( 'Text', 'catazilo' ),
				'required' => __( 'Required (for new products)', 'catazilo' ),
				'format'   => __( 'Plain text. Commas and quotes are fine when the cell is quoted (spreadsheet apps do this automatically).', 'catazilo' ),
				'example'  => 'Harbor Oak, 7" Plank',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Blank on an update keeps the current title.', 'catazilo' ),
			),
			'slug'               => array(
				'type'     => __( 'Text (URL slug)', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Lowercase letters, numbers and hyphens. Generated from the title when empty.', 'catazilo' ),
				'example'  => 'harbor-oak-7-plank',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Matches existing products. Product URLs are never changed unless a different slug is given for a product matched by ID or SKU.', 'catazilo' ),
			),
			'status'             => array(
				'type'     => __( 'Choice', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => 'publish | draft | pending | private',
				'example'  => 'publish',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'New products without a valid status are created as draft. Blank on an update keeps the current status.', 'catazilo' ),
			),
			'sku'                => array(
				'type'     => __( 'Text', 'catazilo' ),
				'required' => __( 'Optional (recommended)', 'catazilo' ),
				'format'   => __( 'Your unique product code.', 'catazilo' ),
				'example'  => 'HO-7-DEMO',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'The most reliable way to update products on repeated imports. If several products already share the SKU, the row is skipped for review.', 'catazilo' ),
			),
			'description'        => array(
				'type'     => __( 'HTML', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'HTML or plain text. Line breaks inside a quoted cell are kept.', 'catazilo' ),
				'example'  => '<p>Rigid core plank.</p><ul><li>Waterproof</li></ul>',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Unsafe markup is removed for users who cannot post unfiltered HTML.', 'catazilo' ),
			),
			'short_description'  => array(
				'type'     => __( 'HTML', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Short summary shown on cards and beside the gallery.', 'catazilo' ),
				'example'  => 'Waterproof rigid core plank.',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => '',
			),
			'categories'         => array(
				'type'     => __( 'Term list', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Category names. Separate several with |. Use > for a subcategory path.', 'catazilo' ),
				'example'  => 'Flooring > Vinyl Plank|Waterproof Floors',
				'multiple' => __( 'Yes, separated by |', 'catazilo' ),
				'notes'    => __( 'Existing categories are reused by name or slug under the same parent; missing ones are created. Replaces the product\'s categories when not blank.', 'catazilo' ),
			),
			'brands'             => array(
				'type'     => __( 'Term list', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Brand names or slugs, separated by |.', 'catazilo' ),
				'example'  => 'Northwood Demo|Coastline Demo',
				'multiple' => __( 'Yes, separated by |', 'catazilo' ),
				'notes'    => __( 'Existing brands are matched by name (ignoring case) or slug; missing brands are created once.', 'catazilo' ),
			),
			'tags'               => array(
				'type'     => __( 'Term list', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Tag names separated by |.', 'catazilo' ),
				'example'  => 'Waterproof|Pet Friendly',
				'multiple' => __( 'Yes, separated by |', 'catazilo' ),
				'notes'    => __( 'Existing tags are reused; missing tags are created.', 'catazilo' ),
			),
			'attributes'         => array(
				'type'     => __( 'Attribute list', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Name: value|value; Name: value. Separate attributes with ; and values with |.', 'catazilo' ),
				'example'  => 'Color: Beige|Gray; Thickness: 5 mm; Width: 7 1/4 in',
				'multiple' => __( 'Yes', 'catazilo' ),
				'notes'    => __( 'Attributes are matched by name or slug and created when missing (filterable and visible). Values are created as needed. Only the attributes named in the cell change. Values cannot contain ; or |.', 'catazilo' ),
			),
			'featured_image'     => array(
				'type'     => __( 'Media reference', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'One image: a Media Library attachment ID, the file name or uploads path (2026/11/oak.webp) of an image in the Media Library, or an image web address.', 'catazilo' ),
				'example'  => '123',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Attachment IDs belong to the site that exported them: on another site use file names or web addresses, or give the original site address on the import screen. Web addresses of other sites are downloaded only when you tick "Download images given as web addresses". Unresolved references are reported and skipped. Blank keeps the current image.', 'catazilo' ),
			),
			'featured_image_url' => array(
				'type'     => __( 'URL', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Web address of the featured image, used as a fallback.', 'catazilo' ),
				'example'  => 'https://example.com/wp-content/uploads/oak.jpg',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Used when the Featured image ID does not exist here or points to a different file.', 'catazilo' ),
			),
			'gallery_images'     => array(
				'type'     => __( 'Media references', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Images separated by |: attachment IDs, file names, uploads paths or web addresses, as for the featured image.', 'catazilo' ),
				'example'  => '123|456|789',
				'multiple' => __( 'Yes, separated by |', 'catazilo' ),
				'notes'    => __( 'Order is kept. The featured image and repeated files are left out automatically. Blank keeps the current gallery. Media files are never deleted.', 'catazilo' ),
			),
			'gallery_image_urls' => array(
				'type'     => __( 'URLs', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Image URLs separated by |, in the same order as Gallery images.', 'catazilo' ),
				'example'  => 'https://example.com/a.jpg|https://example.com/b.jpg',
				'multiple' => __( 'Yes, separated by |', 'catazilo' ),
				'notes'    => __( 'Used per position when the matching gallery ID does not exist here.', 'catazilo' ),
			),
			'menu_order'         => array(
				'type'     => __( 'Integer', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => __( 'Number used by the "Menu order" sort.', 'catazilo' ),
				'example'  => '10',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => '',
			),
			'date'               => array(
				'type'     => __( 'Date', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => 'YYYY-MM-DD HH:MM:SS',
				'example'  => '2025-03-01 09:00:00',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Publish date in the site time zone; affects "Newest first" sorting.', 'catazilo' ),
			),
			'meta'               => array(
				'type'     => __( 'JSON object', 'catazilo' ),
				'required' => __( 'Optional', 'catazilo' ),
				'format'   => '{"attribute_visibility":{"color":1,"thickness":0}}',
				'example'  => '{"attribute_visibility":{"color":1}}',
				'multiple' => __( 'No', 'catazilo' ),
				'notes'    => __( 'Supported custom fields that a single CSV cell cannot express. Only known keys are written; unknown keys are ignored and reported.', 'catazilo' ),
			),
		);
	}

	/**
	 * Custom fields carried in the meta column: JSON key => meta key.
	 *
	 * @return array<string, string>
	 */
	public static function meta_keys() {
		/**
		 * Filters custom fields exported in and imported from the meta column.
		 * Values must be scalars or arrays; keys not listed are never written.
		 *
		 * @param array<string, string> $keys JSON key => post meta key.
		 */
		return (array) apply_filters( 'catazilo_export_meta_keys', array( 'attribute_visibility' => catazilo_meta_key( 'attribute_visibility' ) ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Export
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Export endpoint: ?ids=1,2 (selected or one) or ?status=all|publish|...
	 *
	 * @return void
	 */
	public static function export() {
		check_admin_referer( 'catazilo_export_products' );
		$ids    = catazilo_sanitize_id_list( isset( $_REQUEST['ids'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['ids'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::$portable_media = isset( $_REQUEST['media'] ) && 'paths' === sanitize_key( wp_unslash( $_REQUEST['media'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $ids ) {
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) {
						return catazilo_post_type() === get_post_type( $id ) && current_user_can( 'edit_post', $id );
					}
				)
			);
			if ( ! $ids ) {
				wp_die( esc_html__( 'No exportable products were selected.', 'catazilo' ), '', array( 'response' => 400, 'back_link' => true ) );
			}
			self::stream_export( $ids, 'all' );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export products.', 'catazilo' ), '', array( 'response' => 403 ) );
		}
		self::stream_export( array(), in_array( $status, self::STATUSES, true ) ? $status : 'all' );
	}

	/**
	 * Header-only template.
	 *
	 * @return void
	 */
	public static function export_template() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export products.', 'catazilo' ) );
		}
		check_admin_referer( 'catazilo_export_template' );
		$output = self::open_download( 'catazilo-template.csv' );
		self::write_template_csv( $output, false );
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV download stream; WP_Filesystem cannot stream.
		exit;
	}

	/**
	 * Write the template header and, optionally, the two demo rows.
	 *
	 * This is the only place the demo CSV is produced. Every "Download Demo
	 * CSV" button (Import / Export screen and All Products toolbar) and the
	 * "Empty template" button call it, so they always match the importer.
	 *
	 * @param resource $output  Writable stream.
	 * @param bool     $with_demo Whether to include the two example products.
	 * @return void
	 */
	public static function write_template_csv( $output, $with_demo = true ) {
		fputcsv( $output, self::TEMPLATE_COLUMNS, ',', '"', '' );
		if ( ! $with_demo ) {
			return;
		}
		foreach ( self::demo_rows() as $row ) {
			$line = array();
			foreach ( self::TEMPLATE_COLUMNS as $column ) {
				$line[] = (string) ( $row[ $column ] ?? '' );
			}
			fputcsv( $output, $line, ',', '"', '' );
		}
	}

	/**
	 * Demo downloads: the importable demo CSV or the field guide. Both are
	 * generated from the schema in this class on every request; no static
	 * copy is read, so a download always matches the importer.
	 *
	 * @return void
	 */
	public static function demo_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import products.', 'catazilo' ) );
		}
		check_admin_referer( 'catazilo_demo_csv' );
		$variant = isset( $_GET['variant'] ) ? sanitize_key( wp_unslash( $_GET['variant'] ) ) : 'demo';

		if ( 'guide' === $variant ) {
			self::send_download_headers( 'catazilo-import-field-guide.md', 'text/markdown' );
			// Plain-text Markdown download (not HTML). Body is generated only from
			// plugin schema constants and translated strings — never from request input.
			// Stream via php://output so this is not an HTML echo context.
			$stream = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams the download body.
			if ( false !== $stream ) {
				fwrite( $stream, self::guide_markdown() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Plain-text attachment body.
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			exit;
		}

		$output = self::open_download( 'catazilo-demo.csv' );
		self::write_template_csv( $output, true );
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV download stream; WP_Filesystem cannot stream.
		exit;
	}

	/**
	 * Headers for a file download that must never be served from a cache
	 * (browser, proxy, LiteSpeed or CDN).
	 *
	 * @param string $filename     File name.
	 * @param string $content_type MIME type.
	 * @return void
	 */
	private static function send_download_headers( $filename, $content_type ) {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'Pragma: no-cache' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Content-Type: ' . $content_type . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Catazilo-Version: ' . CATAZILO_VERSION );
	}

	/**
	 * Field guide (Markdown) generated from field_guide() and demo_rows().
	 *
	 * @return string
	 */
	public static function guide_markdown() {
		$guide = self::field_guide();
		$cell  = static function ( $text ) {
			return str_replace( array( '|', "\n", "\r" ), array( '\\|', ' ', ' ' ), (string) $text );
		};
		$out   = array();
		$out[] = '# Catazilo — CSV import field guide';
		$out[] = '';
		$out[] = 'Catazilo ' . CATAZILO_VERSION . '. Generated by the plugin, so it always matches the importer.';
		$out[] = '';
		$out[] = '## Files';
		$out[] = '';
		$out[] = '- **catazilo-demo.csv** — one header row and two example products. Replace the example values with your own products (one product per row), keep the header row, and import the file.';
		$out[] = '- **catazilo-template.csv** ("Empty template") — the same header row with no products.';
		$out[] = '';
		$out[] = 'Only **title** is required for a new product. Every other column is optional: leave a cell empty, or delete the whole column. Columns are matched by their header name, so their order does not matter.';
		$out[] = '';
		$out[] = '## Columns in the demo and template';
		$out[] = '';
		$out[] = '| Column | Required? | What to enter | Example |';
		$out[] = '| --- | --- | --- | --- |';
		foreach ( self::TEMPLATE_COLUMNS as $key ) {
			$doc   = $guide[ $key ] ?? array();
			$out[] = '| `' . $key . '` | ' . $cell( $doc['required'] ?? '' ) . ' | ' . $cell( trim( ( $doc['format'] ?? '' ) . ' ' . ( $doc['notes'] ?? '' ) ) ) . ' | `' . $cell( $doc['example'] ?? '' ) . '` |';
		}
		$out[] = '';
		$out[] = '## Separators';
		$out[] = '';
		$out[] = '| Separator | Used in | Meaning |';
		$out[] = '| --- | --- | --- |';
		$out[] = '| `\\|` (pipe) | categories, brands, tags, gallery_images, attribute values | Separates several items. |';
		$out[] = '| `>` | categories | Parent > Child path, for example `Flooring > Vinyl Plank`. |';
		$out[] = '| `;` (semicolon) | attributes | Separates attributes. |';
		$out[] = '| `:` (colon) | attributes | Separates the attribute name from its values. |';
		$out[] = '';
		$out[] = 'Spaces around separators are ignored. Attribute values cannot contain `;` or `|`.';
		$out[] = '';
		$out[] = '## Categories and brands';
		$out[] = '';
		$out[] = '- One category: `Laminate`';
		$out[] = '- A subcategory: `Flooring > Laminate` (the parent is created if needed)';
		$out[] = '- Several categories: `Flooring > Laminate|Waterproof Floors`';
		$out[] = '- One brand: `Northwood Flooring`; several brands: `Northwood Flooring|Coastline Floors`';
		$out[] = '- Existing categories and brands are reused by name or slug; missing ones are created once.';
		$out[] = '';
		$out[] = '## Attributes';
		$out[] = '';
		$out[] = '- One attribute, one value: `Color: Gray`';
		$out[] = '- One attribute, several values: `Color: Beige|Gray`';
		$out[] = '- Several attributes: `Color: Beige|Gray; Thickness: 6.5 mm; Width: 7 in`';
		$out[] = '- Attributes and values that do not exist yet are created (visible and filterable). Only the attributes named in the cell are changed on an existing product.';
		$out[] = '';
		$out[] = '## Images';
		$out[] = '';
		$out[] = 'Each image cell accepts a Media Library attachment ID, the file name or uploads path of an image in the Media Library (`oak.webp`, `2026/11/oak.webp`), or an image web address. Gallery order is kept.';
		$out[] = '';
		$out[] = '### Images already in this Media Library';
		$out[] = '';
		$out[] = '1. Upload the images in **Media → Library**.';
		$out[] = '2. Click an image: its ID is the number after `item=` in the browser address (for example `upload.php?item=123` → ID `123`).';
		$out[] = '3. Enter one ID in `featured_image`, for example `123`.';
		$out[] = '4. Enter several IDs in `gallery_images`, separated by `|`, for example `124|125|126`. The order is kept; the featured image and repeated images are left out automatically.';
		$out[] = '';
		$out[] = 'An ID that is not an image on this site is reported as a warning on the preview and summary screens and skipped; the product is still imported. The demo CSV uses the sample images bundled with the plugin (`catazilo-demo-oak.jpg`, …), which are added to the Media Library the first time the demo is imported.';
		$out[] = '';
		$out[] = '### Images from another site';
		$out[] = '';
		$out[] = 'Attachment IDs are only valid on the site that exported them; the same number on another site is a different file or nothing. Choose one of these:';
		$out[] = '';
		$out[] = '- **Web addresses:** put the full image address in the cell (`https://example.com/wp-content/uploads/2026/11/oak.webp`) and tick **Download images given as web addresses**. Each file is downloaded once, added to this Media Library and reused on later imports.';
		$out[] = '- **IDs from the original site:** enter that site\'s address in **Original site address**. For every numeric ID the importer asks the original site\'s public REST API (`/wp/v2/media/{id}`) for the image address and downloads it. The original site must be online and its media must be public.';
		$out[] = '- **Copied uploads folder:** copy `wp-content/uploads` to the new site and register the files in its Media Library, export with **Images: File paths**, then tick **This file was exported from another site: ignore numeric attachment IDs** on the new site.';
		$out[] = '';
		$out[] = 'Nothing is downloaded unless you choose one of the first two options. Only image files (JPEG, PNG, GIF, WebP, AVIF) are accepted, and only from public web addresses.';
		$out[] = '';
		$out[] = '## Updating existing products and duplicates';
		$out[] = '';
		$out[] = 'Existing products are matched in this order: Product ID (exports only, and only when its slug, title or SKU also agrees), slug, SKU, then title plus identical attributes for rows without a SKU. Give each product a unique **sku** so re-importing a file updates products instead of creating duplicates. On the preview step choose: create and update (default), create new only, or update existing only. Blank cells keep the current values unless you choose to clear them.';
		$out[] = '';
		$out[] = '## Optional extra columns';
		$out[] = '';
		$out[] = 'Exports do not write these columns, and you do not need them. When a CSV contains them, they are imported.';
		$out[] = '';
		$out[] = '| Column | Required? | What to enter |';
		$out[] = '| --- | --- | --- |';
		foreach ( array_keys( self::FIELDS ) as $key ) {
			if ( in_array( $key, self::TEMPLATE_COLUMNS, true ) ) {
				continue;
			}
			$doc   = $guide[ $key ] ?? array();
			$out[] = '| `' . $key . '` | ' . $cell( $doc['required'] ?? '' ) . ' | ' . $cell( trim( ( $doc['format'] ?? '' ) . ' ' . ( $doc['notes'] ?? '' ) ) ) . ' |';
		}
		$out[] = '';
		$out[] = 'Headers may also be written with spaces or capitals (`Product title`, `Featured Image ID`) or end with "(Optional)" / "(Required)"; they are recognized. Columns the importer does not know are ignored.';
		$out[] = '';
		$out[] = '## Example rows (from the demo CSV)';
		$out[] = '';
		foreach ( self::demo_rows() as $index => $row ) {
			$out[] = '### Product ' . ( $index + 1 ) . ': ' . $row['title'];
			$out[] = '';
			foreach ( self::TEMPLATE_COLUMNS as $key ) {
				$value = (string) ( $row[ $key ] ?? '' );
				$out[] = '- `' . $key . '`: ' . ( '' === $value ? '*(empty — optional)*' : '`' . str_replace( array( "\n", '`' ), array( ' ', "'" ), $value ) . '`' );
			}
			$out[] = '';
		}
		return implode( "\n", $out ) . "\n";
	}

	/**
	 * Open php://output as a CSV download with a UTF-8 BOM (Excel friendly).
	 *
	 * @param string $filename File name.
	 * @return resource
	 */
	private static function open_download( $filename ) {
		self::send_download_headers( $filename, 'text/csv' );
		$output = fopen( 'php://output', 'wb' );
		if ( ! $output ) {
			exit;
		}
		fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 byte order mark on the php://output CSV download stream.
		return $output;
	}

	/**
	 * Stream products as CSV, 100 at a time.
	 *
	 * @param int[]  $ids    Selected IDs, empty for all.
	 * @param string $status Status filter for "all".
	 * @return void
	 */
	private static function stream_export( $ids, $status ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A full catalog export streams every product in one download request; the default 30-second limit would cut the file short on large catalogs.
		}
		$stamp = wp_date( 'Y-m-d-His' );
		if ( 1 === count( $ids ) ) {
			$name = 'catazilo-product-' . sanitize_title( (string) get_post_field( 'post_name', $ids[0] ) ?: (string) $ids[0] ) . '-' . $stamp . '.csv';
		} elseif ( $ids ) {
			$name = 'catazilo-selected-' . count( $ids ) . '-products-' . $stamp . '.csv';
		} else {
			$name = 'catazilo-' . ( 'all' === $status ? 'all' : $status ) . '-products-' . $stamp . '.csv';
		}

		$output = self::open_download( $name );
		fputcsv( $output, self::TEMPLATE_COLUMNS, ',', '"', '' );

		$args = array(
			'post_type'              => catazilo_post_type(),
			'post_status'            => $ids ? 'any' : ( 'all' === $status ? self::STATUSES : $status ),
			'posts_per_page'         => 100,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
			// An export must contain every product: SQL filters added by other plugins
			// (for example language or membership plugins) must not drop rows.
			'suppress_filters'       => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Intentional for complete exports, see above.
		);
		if ( $ids ) {
			$args['post__in'] = $ids;
		}
		$paged = 1;
		do {
			$args['paged'] = $paged;
			$query         = new \WP_Query( $args );
			foreach ( $query->posts as $post ) {
				fputcsv( $output, self::export_row( $post ), ',', '"', '' );
			}
			++$paged;
			// Release object cache entries of finished pages.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		} while ( $paged <= $query->max_num_pages );

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV download stream; WP_Filesystem cannot stream.
		exit;
	}

	/**
	 * Image reference for an export cell: the attachment ID, or with the
	 * "File paths" option the uploads-relative path ("2026/11/oak.webp"),
	 * which the importer resolves on any site with a copy of the uploads folder.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function export_image_reference( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( self::$portable_media ) {
			$file = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
			if ( '' !== $file ) {
				return $file;
			}
		}
		return (string) $attachment_id;
	}

	/**
	 * Build one export row in TEMPLATE_COLUMNS order (the same columns as the demo CSV).
	 *
	 * @param \WP_Post $post Product.
	 * @return string[]
	 */
	private static function export_row( $post ) {
		$categories = array();
		$terms      = get_the_terms( $post, catazilo_taxonomy( 'category' ) );
		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$names = array();
				foreach ( array_reverse( get_ancestors( $term->term_id, catazilo_taxonomy( 'category' ), 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, catazilo_taxonomy( 'category' ) );
					if ( $ancestor instanceof \WP_Term ) {
						$names[] = $ancestor->name;
					}
				}
				$names[]      = $term->name;
				$categories[] = implode( ' > ', $names );
			}
		}

		$names_of = static function ( $taxonomy ) use ( $post ) {
			$list = get_the_terms( $post, $taxonomy );
			return ( $list && ! is_wp_error( $list ) ) ? wp_list_pluck( $list, 'name' ) : array();
		};

		$attributes = array();
		foreach ( Attribute_Registry::all() as $attribute ) {
			$taxonomy = Attribute_Registry::taxonomy( $attribute['slug'] );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$values = $names_of( $taxonomy );
			if ( $values ) {
				$attributes[] = $attribute['name'] . ': ' . implode( '|', $values );
			}
		}

		$featured     = (int) get_post_thumbnail_id( $post );
		$gallery      = catazilo_get_gallery_ids( $post->ID );
		$gallery_urls = array();
		foreach ( $gallery as $id ) {
			$gallery_urls[] = (string) wp_get_attachment_url( $id );
		}

		$meta = array();
		foreach ( self::meta_keys() as $json_key => $meta_key ) {
			$value = get_post_meta( $post->ID, $meta_key, true );
			if ( '' !== $value && array() !== $value && null !== $value ) {
				$meta[ $json_key ] = $value;
			}
		}

		$values = array(
			'id'                 => (string) $post->ID,
			'title'              => $post->post_title,
			'slug'               => $post->post_name,
			'status'             => $post->post_status,
			'sku'                => (string) get_post_meta( $post->ID, catazilo_meta_key( 'sku' ), true ),
			'description'        => $post->post_content,
			'short_description'  => $post->post_excerpt,
			'categories'         => implode( '|', $categories ),
			'brands'             => implode( '|', $names_of( catazilo_taxonomy( 'brand' ) ) ),
			'tags'               => implode( '|', $names_of( catazilo_taxonomy( 'tag' ) ) ),
			'attributes'         => implode( '; ', $attributes ),
			'featured_image'     => $featured ? self::export_image_reference( $featured ) : '',
			'featured_image_url' => $featured ? (string) wp_get_attachment_url( $featured ) : '',
			'gallery_images'     => implode( '|', array_map( array( __CLASS__, 'export_image_reference' ), $gallery ) ),
			'gallery_image_urls' => implode( '|', $gallery_urls ),
			'menu_order'         => (string) (int) $post->menu_order,
			'date'               => $post->post_date,
			'meta'               => $meta ? (string) wp_json_encode( $meta ) : '',
		);

		$row = array();
		foreach ( self::TEMPLATE_COLUMNS as $key ) {
			$row[] = catazilo_csv_formula_safe( $values[ $key ] ?? '' );
		}
		return $row;
	}

	/*
	 * ---------------------------------------------------------------------
	 * List screen: bulk action, row action, toolbar
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Add "Export to CSV" to bulk actions.
	 *
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public static function bulk_actions( $actions ) {
		$actions['catazilo_export'] = __( 'Export selected to CSV', 'catazilo' );
		return $actions;
	}

	/**
	 * Stream the selected products. Runs before any admin output.
	 *
	 * @param string $sendback Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $post_ids Selected IDs.
	 * @return string
	 */
	public static function handle_bulk_action( $sendback, $action, $post_ids ) {
		if ( 'catazilo_export' !== $action ) {
			return $sendback;
		}
		$ids = array_values(
			array_filter(
				array_map( 'absint', (array) $post_ids ),
				static function ( $id ) {
					return $id && catazilo_post_type() === get_post_type( $id ) && current_user_can( 'edit_post', $id );
				}
			)
		);
		if ( ! $ids ) {
			return add_query_arg( 'catazilo_notice', 'export_empty', $sendback );
		}
		self::stream_export( $ids, 'all' );
		return $sendback;
	}

	/**
	 * Export URL for products.
	 *
	 * @param int[] $ids IDs.
	 * @return string
	 */
	public static function export_url( $ids = array(), $status = '' ) {
		$args = array( 'action' => 'catazilo_export_products' );
		if ( $ids ) {
			$args['ids'] = implode( ',', array_map( 'absint', $ids ) );
		}
		if ( $status ) {
			$args['status'] = $status;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'catazilo_export_products' );
	}

	/**
	 * "Export" row action.
	 *
	 * @param array<string, string> $actions Actions.
	 * @param \WP_Post              $post    Post.
	 * @return array<string, string>
	 */
	public static function row_action( $actions, $post ) {
		if ( catazilo_post_type() === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['catazilo_export'] = '<a href="' . esc_url( self::export_url( array( $post->ID ) ) ) . '">' . esc_html__( 'Export CSV', 'catazilo' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * "Export product" link in the Publish box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function submitbox_action( $post ) {
		if ( ! $post instanceof \WP_Post || catazilo_post_type() !== $post->post_type || 'auto-draft' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		echo '<div class="misc-pub-section catazilo-export-product"><span class="dashicons dashicons-download" aria-hidden="true"></span> <a href="' . esc_url( self::export_url( array( $post->ID ) ) ) . '">' . esc_html__( 'Export product (CSV)', 'catazilo' ) . '</a></div>';
	}

	/**
	 * Whether the current screen is the product list.
	 *
	 * @return bool
	 */
	private static function is_list_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'edit-' . catazilo_post_type() === $screen->id;
	}

	/**
	 * Script for the list screen toolbar and selected-count label.
	 *
	 * @return void
	 */
	public static function list_assets() {
		if ( ! self::is_list_screen() ) {
			return;
		}
		wp_enqueue_script( 'catazilo-list-tools', CATAZILO_URL . 'assets/js/product-list-tools.js', array(), CATAZILO_VERSION, true );
		wp_localize_script(
			'catazilo-list-tools',
			'cataziloListTools',
			array(
				/* translators: %d: number of selected products. */
				'selected' => __( '%d selected', 'catazilo' ),
				'none'     => __( 'Select at least one product to export.', 'catazilo' ),
			)
		);
	}

	/**
	 * Import | Export | Demo CSV controls and the export dialog.
	 *
	 * @return void
	 */
	public static function list_toolbar() {
		if ( ! self::is_list_screen() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$counts = wp_count_posts( catazilo_post_type() );
		?>
		<template id="catazilo-list-toolbar">
			<span class="catazilo-list-toolbar">
				<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=catazilo-import-export#catazilo-import' ) ); ?>"><?php esc_html_e( 'Import Products', 'catazilo' ); ?></a>
				<button type="button" class="page-title-action" data-catazilo-export-open><?php esc_html_e( 'Export Products', 'catazilo' ); ?></button>
				<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=catazilo_demo_csv&variant=demo' ), 'catazilo_demo_csv' ) ); ?>"><?php esc_html_e( 'Download Demo CSV', 'catazilo' ); ?></a>
			</span>
		</template>
		<dialog id="catazilo-export-dialog" class="catazilo-dialog" aria-labelledby="catazilo-export-dialog-title">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="catazilo_export_products" />
				<?php wp_nonce_field( 'catazilo_export_products', '_wpnonce', false ); ?>
				<input type="hidden" name="ids" value="" data-catazilo-export-ids />
				<h2 id="catazilo-export-dialog-title"><?php esc_html_e( 'Export products', 'catazilo' ); ?></h2>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Products to export', 'catazilo' ); ?></legend>
					<label class="catazilo-dialog-choice"><input type="radio" name="cz_scope" value="all" checked /> <?php esc_html_e( 'All products', 'catazilo' ); ?></label>
					<label class="catazilo-dialog-indent" for="catazilo-export-status"><?php esc_html_e( 'Status', 'catazilo' ); ?></label>
					<select id="catazilo-export-status" name="status" class="catazilo-dialog-indent">
						<option value="all"><?php esc_html_e( 'Any status', 'catazilo' ); ?></option>
						<?php foreach ( self::STATUSES as $status_key ) : ?>
							<?php $status_obj = get_post_status_object( $status_key ); ?>
							<option value="<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( sprintf( '%s (%d)', $status_obj ? $status_obj->label : $status_key, (int) ( $counts->$status_key ?? 0 ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="catazilo-dialog-choice"><input type="radio" name="cz_scope" value="selected" data-catazilo-export-selected /> <span data-catazilo-export-selected-label><?php esc_html_e( 'Selected products (0)', 'catazilo' ); ?></span></label>
				</fieldset>
				<label for="catazilo-export-media"><?php esc_html_e( 'Images', 'catazilo' ); ?></label>
				<select id="catazilo-export-media" name="media">
					<option value="ids"><?php esc_html_e( 'Attachment IDs (re-import on this site)', 'catazilo' ); ?></option>
					<option value="paths"><?php esc_html_e( 'File paths (move to another site with a copy of the uploads folder)', 'catazilo' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'CSV, UTF-8. Same columns as the demo CSV: title, SKU, status, slug, descriptions, categories, brands, tags, attributes, featured image and gallery images. The file can be imported again without creating duplicates. Images are never downloaded from other sites.', 'catazilo' ); ?></p>
				<p class="catazilo-dialog-error" role="alert" hidden data-catazilo-export-error></p>
				<div class="catazilo-dialog-actions">
					<button type="button" class="button" data-catazilo-export-close><?php esc_html_e( 'Cancel', 'catazilo' ); ?></button>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Download CSV', 'catazilo' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}

	/*
	 * ---------------------------------------------------------------------
	 * Import workflow
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Handle upload, mapping, options and non-JavaScript batch requests.
	 *
	 * @return void
	 */
	public static function handle_post() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'catazilo-import-export' !== $page ) {
			return;
		}
		self::cleanup_old_files();
		if ( empty( $_POST['catazilo_import_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['catazilo_import_action'] ) );
		check_admin_referer( 'catazilo_import_' . $action );

		if ( 'upload' === $action ) {
			self::handle_upload();
		} elseif ( 'map' === $action ) {
			self::handle_mapping();
		} elseif ( 'start' === $action ) {
			self::handle_start();
		} elseif ( 'batch' === $action ) {
			$state = self::process_batch( get_current_user_id() );
			self::save_state( $state );
			wp_safe_redirect( self::page_url( 'run' ) );
			exit;
		} elseif ( 'reset' === $action ) {
			self::reset_state();
			wp_safe_redirect( self::page_url() );
			exit;
		}
	}

	/**
	 * Import screen URL.
	 *
	 * @param string $step Step.
	 * @return string
	 */
	private static function page_url( $step = '' ) {
		$url = admin_url( 'admin.php?page=catazilo-import-export' );
		return ( $step ? add_query_arg( 'step', $step, $url ) : $url ) . '#catazilo-import';
	}

	/**
	 * AJAX batch.
	 *
	 * @return void
	 */
	public static function ajax_batch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to import products.', 'catazilo' ) ), 403 );
		}
		check_ajax_referer( 'catazilo_import_batch', 'nonce' );
		$state = self::process_batch( get_current_user_id() );
		self::save_state( $state );
		$public = $state;
		unset( $public['file'], $public['touched'], $public['map'] );
		$public['log_count'] = isset( $state['log'] ) ? count( $state['log'] ) : 0;
		unset( $public['log'], $public['preview'], $public['issues'] );
		wp_send_json_success( $public );
	}

	/**
	 * Current user's import state.
	 *
	 * @return array<string, mixed>
	 */
	public static function state() {
		$state = get_transient( self::state_key() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Persist the import state.
	 *
	 * @param array<string, mixed> $state State.
	 * @return void
	 */
	private static function save_state( $state ) {
		set_transient( self::state_key(), $state, 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Open the stored CSV with the detected delimiter.
	 *
	 * @param array<string, mixed> $state State.
	 * @return resource|false
	 */
	private static function open_file( $state ) {
		if ( empty( $state['file'] ) || ! is_string( $state['file'] ) ) {
			return false;
		}
		$dir  = self::import_dir( false );
		$real = realpath( $state['file'] );
		// Only files inside the protected import folder are ever read.
		if ( ! $dir || ! $real || 0 !== strpos( wp_normalize_path( $real ), wp_normalize_path( (string) realpath( $dir ) ) . '/' ) ) {
			return false;
		}
		$handle = fopen( $real, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return false;
		}
		// Skip a UTF-8 byte order mark (Excel, Google Sheets). Left in place it sits
		// before the first quote, and the first header would be read as "\"title\"".
		if ( "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			rewind( $handle );
		}
		return $handle;
	}

	/**
	 * Read one CSV record, converting Windows-1252 text to UTF-8 when the file is not UTF-8.
	 *
	 * @param resource             $handle File.
	 * @param array<string, mixed> $state  State.
	 * @return array<int, string>|false
	 */
	private static function read_row( $handle, $state ) {
		$row = fgetcsv( $handle, 0, (string) ( $state['delimiter'] ?? ',' ), '"', '' );
		if ( ! is_array( $row ) ) {
			return false;
		}
		if ( ! empty( $state['convert'] ) ) {
			$row = array_map(
				static function ( $cell ) {
					return mb_convert_encoding( (string) $cell, 'UTF-8', 'Windows-1252' );
				},
				$row
			);
		}
		return $row;
	}

	/**
	 * Step 1: store the upload, detect format, auto-map columns.
	 *
	 * @return void
	 */
	private static function handle_upload() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- Nonce and capability verified in handle_post() before this runs; the file array is validated field by field below.
		if ( empty( $_FILES['catazilo_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['catazilo_csv']['tmp_name'] ) ) {
			$code = isset( $_FILES['catazilo_csv']['error'] ) ? (int) $_FILES['catazilo_csv']['error'] : 0;
			self::redirect_error( in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? __( 'The file is larger than this server accepts.', 'catazilo' ) : __( 'Choose a CSV file to import.', 'catazilo' ) );
		}
		$file = $_FILES['catazilo_csv'];
		// phpcs:enable
		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		if ( ! str_ends_with( strtolower( $name ), '.csv' ) ) {
			self::redirect_error( __( 'Import files must be CSV files (.csv).', 'catazilo' ) );
		}
		$size = (int) filesize( $file['tmp_name'] );
		if ( $size < 1 ) {
			self::redirect_error( __( 'The CSV file is empty.', 'catazilo' ) );
		}
		if ( $size > self::MAX_BYTES ) {
			self::redirect_error( __( 'That CSV is larger than 8 MB. Split it into smaller files.', 'catazilo' ) );
		}
		$head = (string) file_get_contents( $file['tmp_name'], false, null, 0, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false !== strpos( $head, "\0" ) || 0 === strpos( $head, 'PK' ) || preg_match( '/^\s*<(\?php|html|!doctype)/i', $head ) ) {
			self::redirect_error( __( 'This file is not a CSV text file. Save the spreadsheet as "CSV UTF-8" and try again.', 'catazilo' ) );
		}

		$dir = self::import_dir();
		if ( ! $dir ) {
			self::redirect_error( __( 'The import folder could not be created.', 'catazilo' ) );
		}
		// Stored with WordPress's upload handler, directly in the protected
		// import folder (index.php + deny-all .htaccess), under a random name.
		$random_name = 'import-' . wp_generate_password( 16, false, false ) . '.csv';
		$to_imports  = static function ( $uploads ) use ( $dir ) {
			$uploads['path']   = $dir;
			$uploads['url']    = trailingslashit( $uploads['baseurl'] ) . 'catazilo/imports';
			$uploads['subdir'] = '/catazilo/imports';
			return $uploads;
		};
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		add_filter( 'upload_dir', $to_imports );
		$stored = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => array( 'csv' => 'text/csv' ),
				'unique_filename_callback' => static function () use ( $random_name ) {
					return $random_name;
				},
			)
		);
		remove_filter( 'upload_dir', $to_imports );
		if ( ! is_array( $stored ) || ! empty( $stored['error'] ) || empty( $stored['file'] ) ) {
			self::redirect_error( __( 'The CSV could not be stored.', 'catazilo' ) );
		}
		$target = (string) $stored['file'];

		$head_clean = preg_replace( '/^\xEF\xBB\xBF/', '', $head );
		$first_line = strtok( (string) $head_clean, "\r\n" );
		$delimiter  = ',';
		foreach ( array( ';', "\t" ) as $candidate ) {
			if ( substr_count( (string) $first_line, $candidate ) > substr_count( (string) $first_line, $delimiter ) ) {
				$delimiter = $candidate;
			}
		}
		$state = array(
			'stage'     => 'map',
			'file'      => $target,
			'name'      => $name,
			'delimiter' => $delimiter,
			'convert'   => ! mb_check_encoding( (string) $head_clean, 'UTF-8' ),
		);

		$handle  = self::open_file( $state );
		$headers = $handle ? self::read_row( $handle, $state ) : false;
		$rows    = 0;
		if ( $handle ) {
			while ( false !== ( $row = self::read_row( $handle, $state ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				if ( array_filter( $row, 'strlen' ) ) {
					++$rows;
				}
				if ( $rows > self::MAX_ROWS ) {
					break;
				}
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream reading the protected import file in batches; WP_Filesystem cannot stream.
		}
		if ( ! is_array( $headers ) || ! array_filter( $headers, 'strlen' ) ) {
			wp_delete_file( $target );
			self::redirect_error( __( 'The CSV does not contain a header row.', 'catazilo' ) );
		}
		$headers = array_map(
			static function ( $header ) {
				return sanitize_text_field( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header ) );
			},
			$headers
		);
		foreach ( $headers as $header ) {
			if ( false !== stripos( $header, self::ANNOTATED ) ) {
				wp_delete_file( $target );
				self::redirect_error( __( 'This is the annotated example. Its cells contain explanations, not product data. Import catazilo-demo.csv instead.', 'catazilo' ) );
			}
		}
		if ( $rows > self::MAX_ROWS ) {
			wp_delete_file( $target );
			/* translators: %d: maximum number of rows. */
			self::redirect_error( sprintf( __( 'The CSV has more than %d rows. Split it into smaller files.', 'catazilo' ), self::MAX_ROWS ) );
		}
		if ( 0 === $rows ) {
			wp_delete_file( $target );
			self::redirect_error( __( 'The CSV has a header row but no products.', 'catazilo' ) );
		}

		self::reset_state( false );
		$state['headers'] = $headers;
		$state['rows']    = $rows;
		$state['map']     = self::auto_map( $headers );
		self::save_state( $state );
		wp_safe_redirect( self::page_url( 'map' ) );
		exit;
	}

	/**
	 * Guess the field for each CSV header.
	 *
	 * @param string[] $headers Headers.
	 * @return array<string, int>
	 */
	public static function auto_map( $headers ) {
		$map = array();
		foreach ( $headers as $index => $header ) {
			$norm = self::normalize_header( $header );
			if ( '' === $norm ) {
				continue;
			}
			$key   = str_replace( ' ', '_', $norm );
			$field = '';
			if ( isset( self::FIELDS[ $key ] ) ) {
				$field = $key;
			} else {
				foreach ( self::FIELDS as $field_key => $label ) {
					if ( strtolower( $label ) === $norm ) {
						$field = $field_key;
						break;
					}
				}
				if ( '' === $field && isset( self::HEADER_ALIASES[ $norm ] ) ) {
					$field = self::HEADER_ALIASES[ $norm ];
				}
			}
			if ( '' !== $field && ! isset( $map[ $field ] ) ) {
				$map[ $field ] = (int) $index;
			}
		}
		return $map;
	}

	/**
	 * Normalize a CSV header for matching: drops a UTF-8 BOM, a trailing
	 * "(Optional)" / "(Required)" / "*" marker, case, and the difference
	 * between spaces, underscores and hyphens. "Featured Image ID (Optional)"
	 * becomes "featured image id".
	 *
	 * @param string $header Raw header.
	 * @return string
	 */
	public static function normalize_header( $header ) {
		$header = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header );
		$header = (string) preg_replace( '/\s*(\((optional|required|recommended)[^)]*\)|\*)\s*$/i', '', $header );
		return strtolower( trim( (string) preg_replace( '/[\s_\-]+/', ' ', $header ) ) );
	}

	/**
	 * Step 2: save the column map, validate every row, prepare the preview.
	 *
	 * @return void
	 */
	private static function handle_mapping() {
		$state = self::state();
		if ( empty( $state['headers'] ) || ! self::open_file( $state ) ) {
			self::redirect_error( __( 'The uploaded CSV is no longer available. Upload it again.', 'catazilo' ) );
		}
		$map   = array();
		$input = isset( $_POST['catazilo_map'] ) && is_array( $_POST['catazilo_map'] ) ? wp_unslash( $_POST['catazilo_map'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_post(); each value is cast below.
		$used  = array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( ! isset( $input[ $field ] ) || '' === $input[ $field ] ) {
				continue;
			}
			$index = absint( $input[ $field ] );
			if ( isset( $state['headers'][ $index ] ) ) {
				if ( isset( $used[ $index ] ) ) {
					/* translators: %s: CSV column name. */
					self::redirect_error( sprintf( __( 'The column "%s" is mapped to two fields. Map each column once.', 'catazilo' ), $state['headers'][ $index ] ), 'map' );
				}
				$used[ $index ] = true;
				$map[ $field ]  = $index;
			}
		}
		if ( ! array_intersect_key( $map, array_flip( array( 'title', 'id', 'slug', 'sku' ) ) ) ) {
			$state['map'] = $map;
			self::save_state( $state );
			self::redirect_error( __( 'Map the product title (or Product ID, Slug or SKU for updates) before continuing.', 'catazilo' ), 'map' );
		}
		$state['map']   = $map;
		$state['stage'] = 'preview';
		$state          = self::validate_file( $state );
		self::save_state( $state );
		wp_safe_redirect( self::page_url( 'preview' ) );
		exit;
	}

	/**
	 * Map a raw CSV record to field => value.
	 *
	 * @param array<int, string> $row Row.
	 * @param array<string, int> $map Map.
	 * @return array<string, string>
	 */
	private static function row_data( $row, $map ) {
		$data = array();
		foreach ( $map as $field => $index ) {
			$value = isset( $row[ $index ] ) ? trim( (string) $row[ $index ] ) : '';
			// Undo the spreadsheet formula guard added by exports ('=..., '+..., '-..., '@...).
			if ( preg_match( "/^'[=+\\-@\\t\\r]/", $value ) ) {
				$value = substr( $value, 1 );
			}
			$data[ $field ] = $value;
		}
		return $data;
	}

	/**
	 * Validate all rows; keep a sample for the preview.
	 *
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	private static function validate_file( $state ) {
		$handle  = self::open_file( $state );
		$issues  = array();
		$preview = array();
		$seen    = array();
		$errors  = 0;
		$line    = 1;
		if ( $handle ) {
			self::read_row( $handle, $state );
			while ( false !== ( $row = self::read_row( $handle, $state ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				++$line;
				if ( ! array_filter( $row, 'strlen' ) ) {
					continue;
				}
				$data = self::row_data( $row, $state['map'] );
				$v    = self::validate_row( $data );
				foreach ( array( 'slug', 'sku' ) as $key ) {
					if ( ! empty( $data[ $key ] ) ) {
						$k = $key . ':' . strtolower( $data[ $key ] );
						if ( isset( $seen[ $k ] ) ) {
							/* translators: 1: column, 2: earlier line number. */
							$v['warnings'][] = sprintf( __( 'Same %1$s as line %2$d; this row updates the same product.', 'catazilo' ), strtoupper( $key ), $seen[ $k ] );
						} else {
							$seen[ $k ] = $line;
						}
					}
				}
				if ( $v['errors'] ) {
					++$errors;
				}
				foreach ( array( 'errors' => 'error', 'warnings' => 'warning' ) as $bucket => $level ) {
					foreach ( $v[ $bucket ] as $message ) {
						if ( count( $issues ) < 500 ) {
							$issues[] = array( $line, $level, $message );
						}
					}
				}
				if ( count( $preview ) < 10 ) {
					$preview[] = array(
						'line'   => $line,
						'data'   => array_map(
							static function ( $value ) {
								return mb_substr( wp_strip_all_tags( $value ), 0, 140 );
							},
							$data
						),
						'errors' => count( $v['errors'] ),
					);
				}
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream reading the protected import file in batches; WP_Filesystem cannot stream.
		}
		$state['issues']       = $issues;
		$state['preview']      = $preview;
		$state['error_rows']   = $errors;
		$state['last_line']    = $line;
		return $state;
	}

	/**
	 * Validate one row without writing anything.
	 *
	 * @param array<string, string> $data        Row data.
	 * @param bool                  $check_media Whether to look up image references (preview step).
	 * @return array{errors: string[], warnings: string[]}
	 */
	public static function validate_row( $data, $check_media = true ) {
		$errors   = array();
		$warnings = array();
		$has_id   = '' !== ( $data['id'] ?? '' ) || '' !== ( $data['slug'] ?? '' ) || '' !== ( $data['sku'] ?? '' );
		if ( '' === ( $data['title'] ?? '' ) && ! $has_id ) {
			$errors[] = __( 'Missing product title.', 'catazilo' );
		}
		if ( '' !== ( $data['id'] ?? '' ) && ! ctype_digit( $data['id'] ) ) {
			$errors[] = __( 'Product ID must be a whole number.', 'catazilo' );
		}
		if ( '' !== ( $data['status'] ?? '' ) && ! in_array( strtolower( $data['status'] ), self::STATUSES, true ) ) {
			/* translators: %s: status value. */
			$warnings[] = sprintf( __( 'Unknown status "%s": new products become drafts and existing products keep their status.', 'catazilo' ), $data['status'] );
		}
		if ( '' !== ( $data['attributes'] ?? '' ) ) {
			foreach ( array_filter( array_map( 'trim', explode( ';', $data['attributes'] ) ), 'strlen' ) as $group ) {
				$pieces = explode( ':', $group, 2 );
				if ( count( $pieces ) < 2 || '' === trim( $pieces[0] ) ) {
					/* translators: %s: attribute text. */
					$errors[] = sprintf( __( 'Attribute "%s" must be written as Name: value.', 'catazilo' ), $group );
				} elseif ( ! array_filter( array_map( 'trim', explode( '|', $pieces[1] ) ), 'strlen' ) ) {
					/* translators: %s: attribute name. */
					$warnings[] = sprintf( __( 'Attribute "%s" has no values and is ignored.', 'catazilo' ), trim( $pieces[0] ) );
				} elseif ( strlen( substr( sanitize_title( trim( $pieces[0] ) ), 0, 20 ) ) < 1 ) {
					/* translators: %s: attribute name. */
					$errors[] = sprintf( __( 'Attribute name "%s" cannot be used.', 'catazilo' ), trim( $pieces[0] ) );
				}
			}
		}
		foreach ( array( 'featured_image', 'gallery_images' ) as $field ) {
			if ( '' === ( $data[ $field ] ?? '' ) ) {
				continue;
			}
			if ( ! $check_media ) {
				continue;
			}
			$url_field = 'featured_image' === $field ? 'featured_image_url' : 'gallery_image_urls';
			foreach ( array_filter( array_map( 'trim', explode( '|', $data[ $field ] ) ), 'strlen' ) as $ref ) {
				if ( ctype_digit( $ref ) && '' !== ( $data[ $url_field ] ?? '' ) ) {
					continue; // Resolved together with the fallback URL during import.
				}
				$why = '';
				if ( self::find_image( $ref, $why ) ) {
					continue;
				}
				// The plugin's own demo images are added on first import.
				if ( ! self::$ambiguous && preg_match( '/^' . preg_quote( self::DEMO_PREFIX, '/' ) . '[a-z]+\.jpg$/i', $ref ) ) {
					continue;
				}
				$warnings[] = sprintf(
					/* translators: 1: column, 2: image reference, 3: reason. */
					__( '%1$s "%2$s" will be skipped: %3$s', 'catazilo' ),
					'featured_image' === $field ? __( 'Featured image', 'catazilo' ) : __( 'Gallery image', 'catazilo' ),
					mb_substr( $ref, 0, 120 ),
					$why
				);
			}
		}
		if ( '' !== ( $data['meta'] ?? '' ) ) {
			$decoded = json_decode( $data['meta'], true );
			if ( ! is_array( $decoded ) ) {
				$warnings[] = __( 'Meta is not valid JSON and is ignored.', 'catazilo' );
			} else {
				$unknown = array_diff( array_keys( $decoded ), array_keys( self::meta_keys() ) );
				if ( $unknown ) {
					/* translators: %s: list of keys. */
					$warnings[] = sprintf( __( 'Unsupported meta keys are ignored: %s.', 'catazilo' ), implode( ', ', array_map( 'sanitize_key', $unknown ) ) );
				}
			}
		}
		if ( '' !== ( $data['date'] ?? '' ) && false === strtotime( $data['date'] ) ) {
			$warnings[] = __( 'Published date is not a valid date and is ignored.', 'catazilo' );
		}
		if ( '' !== ( $data['menu_order'] ?? '' ) && ! preg_match( '/^-?\d+$/', $data['menu_order'] ) ) {
			$warnings[] = __( 'Menu order must be a whole number and is ignored.', 'catazilo' );
		}
		return array(
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/**
	 * Step 4: options chosen on the preview screen; start processing.
	 *
	 * @return void
	 */
	private static function handle_start() {
		$state = self::state();
		if ( empty( $state['map'] ) || ! self::open_file( $state ) ) {
			self::redirect_error( __( 'The uploaded CSV is no longer available. Upload it again.', 'catazilo' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle_post().
		$mode = isset( $_POST['catazilo_mode'] ) ? sanitize_key( wp_unslash( $_POST['catazilo_mode'] ) ) : 'create_update';
		$from = isset( $_POST['catazilo_from'] ) ? absint( $_POST['catazilo_from'] ) : 0;
		$to   = isset( $_POST['catazilo_to'] ) ? absint( $_POST['catazilo_to'] ) : 0;
		$rows = isset( $_POST['catazilo_rows'] ) ? sanitize_key( wp_unslash( $_POST['catazilo_rows'] ) ) : 'all';
		$state['options'] = array(
			'mode'         => in_array( $mode, array( 'create_update', 'create_only', 'update_only' ), true ) ? $mode : 'create_update',
			'from'         => 'range' === $rows ? max( 2, $from ) : 0,
			'to'           => 'range' === $rows ? max( 2, $to ) : 0,
			'blank_clears' => ! empty( $_POST['catazilo_blank_clears'] ),
			'ignore_ids'   => ! empty( $_POST['catazilo_ignore_ids'] ),
			'download'     => ! empty( $_POST['catazilo_download_images'] ),
			'source_site'  => self::clean_source_site( isset( $_POST['catazilo_source_site'] ) ? sanitize_text_field( wp_unslash( $_POST['catazilo_source_site'] ) ) : '' ),
		);
		if ( isset( $_POST['catazilo_source_site'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['catazilo_source_site'] ) ) ) && '' === $state['options']['source_site'] ) {
			self::redirect_error( __( 'The original site address must be a public web address that starts with https:// or http://.', 'catazilo' ), 'preview' );
		}
		if ( '' !== $state['options']['source_site'] ) {
			// IDs from the original site are never matched against this Media Library.
			$state['options']['ignore_ids'] = true;
			$state['options']['download']   = true;
		}
		// phpcs:enable
		if ( $state['options']['to'] && $state['options']['to'] < $state['options']['from'] ) {
			self::redirect_error( __( 'The last row must not be before the first row.', 'catazilo' ), 'preview' );
		}
		$state['stage']     = 'run';
		$state['offset']    = 0;
		$state['processed'] = 0;
		$state['created']   = 0;
		$state['updated']   = 0;
		$state['skipped']   = 0;
		$state['failed']    = 0;
		$state['log']       = array();
		$state['touched']   = array();
		$state['done']      = false;
		$state['total']     = self::selected_total( $state );
		unset( $state['preview'], $state['issues'] );
		self::save_state( $state );
		wp_safe_redirect( self::page_url( 'run' ) );
		exit;
	}

	/**
	 * Number of data rows inside the chosen range.
	 *
	 * @param array<string, mixed> $state State.
	 * @return int
	 */
	private static function selected_total( $state ) {
		$from = (int) ( $state['options']['from'] ?? 0 );
		$to   = (int) ( $state['options']['to'] ?? 0 );
		if ( ! $from && ! $to ) {
			return (int) $state['rows'];
		}
		$last = (int) ( $state['last_line'] ?? ( (int) $state['rows'] + 1 ) );
		$to   = $to ? min( $to, $last ) : $last;
		return max( 0, $to - max( 2, $from ) + 1 );
	}

	/**
	 * Process the next batch while holding a per-user lock.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>
	 */
	public static function process_batch( $user_id ) {
		$lock = 'import_' . absint( $user_id );
		// A double-clicked button, a retried AJAX call or a second tab would
		// otherwise read the same offset and process rows twice.
		if ( ! catazilo_acquire_lock( $lock, 5 * MINUTE_IN_SECONDS ) ) {
			$state         = self::state();
			$state['busy'] = true;
			return $state;
		}
		try {
			return self::process_locked_batch();
		} finally {
			catazilo_release_lock( $lock );
		}
	}

	/**
	 * Add an entry to the run log.
	 *
	 * @param array<string, mixed> $state   State.
	 * @param int                  $line    Line.
	 * @param string               $title   Title.
	 * @param string               $result  failed|skipped.
	 * @param string               $message Message.
	 * @return void
	 */
	private static function log( &$state, $line, $title, $result, $message ) {
		if ( count( $state['log'] ) < self::MAX_LOG ) {
			$state['log'][] = array( (int) $line, mb_substr( (string) $title, 0, 120 ), $result, $message );
		}
	}

	/**
	 * Process the next rows.
	 *
	 * @return array<string, mixed>
	 */
	private static function process_locked_batch() {
		$state = self::state();
		unset( $state['busy'] );
		if ( empty( $state['map'] ) || 'run' !== ( $state['stage'] ?? '' ) ) {
			$state['done'] = true;
			return $state;
		}
		$state['touched'] = isset( $state['touched'] ) && is_array( $state['touched'] ) ? array_map( 'absint', $state['touched'] ) : array();
		$state['log']     = isset( $state['log'] ) && is_array( $state['log'] ) ? $state['log'] : array();
		$handle           = self::open_file( $state );
		if ( ! $handle ) {
			$state['done'] = true;
			self::log( $state, 0, '', 'failed', __( 'The import file is missing.', 'catazilo' ) );
			return $state;
		}

		self::read_row( $handle, $state );
		$skip = absint( $state['offset'] ?? 0 );
		for ( $i = 0; $i < $skip; $i++ ) {
			if ( false === self::read_row( $handle, $state ) ) {
				break;
			}
		}

		$from      = (int) ( $state['options']['from'] ?? 0 );
		$to        = (int) ( $state['options']['to'] ?? 0 );
		$processed = 0;
		$read      = 0;
		$finished  = false;
		$batch = empty( $state['options']['download'] ) ? self::BATCH_SIZE : self::DOWNLOAD_BATCH_SIZE;
		while ( $processed < $batch ) {
			$row = self::read_row( $handle, $state );
			if ( false === $row ) {
				$finished = true;
				break;
			}
			++$read;
			$line = $skip + $read + 1;
			if ( ( $from && $line < $from ) || ! array_filter( $row, 'strlen' ) ) {
				continue;
			}
			if ( $to && $line > $to ) {
				$finished = true;
				break;
			}
			++$processed;
			$data = self::row_data( $row, $state['map'] );
			try {
				$result = self::import_row( $data, $line, $state['touched'], (array) ( $state['options'] ?? array() ) );
			} catch ( \Throwable $e ) {
				$result = array( 'failed', $e->getMessage() );
			}
			$title = $data['title'] ?? ( $data['slug'] ?? '' );
			if ( 'created' === $result[0] || 'updated' === $result[0] ) {
				++$state[ $result[0] ];
				if ( ! empty( $result[1] ) ) {
					self::log( $state, $line, $title, 'warning', $result[1] );
				}
			} else {
				++$state[ 'skipped' === $result[0] ? 'skipped' : 'failed' ];
				self::log( $state, $line, $title, $result[0], $result[1] );
			}
		}
		if ( ! $finished && false === self::read_row( $handle, $state ) ) {
			$finished = true;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream reading the protected import file in batches; WP_Filesystem cannot stream.

		$state['offset']     = $skip + $read;
		$state['processed']  = (int) ( $state['processed'] ?? 0 ) + $processed;
		$state['done']       = $finished;
		if ( $finished ) {
			$state['stage'] = 'done';
			wp_delete_file( $state['file'] );
			unset( $state['file'] );
		}
		return $state;
	}

	/**
	 * Import one row.
	 *
	 * @param array<string, string> $data    Row data.
	 * @param int                   $line    Line number.
	 * @param int[]                 $touched Products written by this run.
	 * @param array<string, mixed>  $options Import options.
	 * @return array{0: string, 1: string} [created|updated|skipped|failed, message]
	 */
	private static function import_row( $data, $line, &$touched, $options ) {
		$mode             = $options['mode'] ?? 'create_update';
		$clears           = ! empty( $options['blank_clears'] );
		self::$ignore_ids      = ! empty( $options['ignore_ids'] );
		self::$download_images = ! empty( $options['download'] );
		self::$source_site     = (string) ( $options['source_site'] ?? '' );

		/**
		 * Filters one imported row before it is saved.
		 *
		 * @param array<string, string> $data Row data.
		 * @param int                   $line Line number.
		 */
		$data = apply_filters( 'catazilo_import_row', $data, $line );
		if ( ! is_array( $data ) ) {
			return array( 'skipped', __( 'Skipped by a filter.', 'catazilo' ) );
		}

		$validation = self::validate_row( $data, false );
		if ( $validation['errors'] ) {
			return array( 'failed', implode( ' ', $validation['errors'] ) );
		}

		$title = sanitize_text_field( $data['title'] ?? '' );
		$slug  = sanitize_title( $data['slug'] ?? '' );
		$sku   = sanitize_text_field( (string) ( $data['sku'] ?? '' ) );

		// ---- Matching -----------------------------------------------------
		$existing_id = 0;
		$raw_id      = absint( $data['id'] ?? 0 );
		if ( $raw_id ) {
			$existing = get_post( $raw_id );
			if ( $existing && catazilo_post_type() === $existing->post_type && 'trash' !== $existing->post_status ) {
				// IDs differ between sites: trust an ID only when something else agrees.
				$agrees = ( '' === $slug && '' === $title && '' === $sku )
					|| ( '' !== $slug && $slug === $existing->post_name )
					|| ( '' !== $title && Duplicate_Detector::title_key( $title ) === Duplicate_Detector::title_key( $existing->post_title ) )
					|| ( '' !== $sku && $sku === (string) get_post_meta( $raw_id, catazilo_meta_key( 'sku' ), true ) );
				if ( $agrees ) {
					$existing_id = $raw_id;
				}
			} elseif ( $existing && catazilo_post_type() !== $existing->post_type ) {
				return array( 'failed', __( 'The Product ID belongs to a different content type; nothing was changed.', 'catazilo' ) );
			}
		}
		if ( ! $existing_id && '' !== $slug ) {
			$by_slug = get_page_by_path( $slug, OBJECT, catazilo_post_type() );
			if ( $by_slug instanceof \WP_Post && 'trash' !== $by_slug->post_status ) {
				$existing_id = (int) $by_slug->ID;
			}
		}
		if ( '' !== $sku ) {
			if ( Duplicate_Detector::sku_ambiguous( $sku ) ) {
				return array( 'failed', __( 'Several products already use this SKU. Review duplicates before importing.', 'catazilo' ) );
			}
			$sku_match = Duplicate_Detector::unique_sku_id( $sku );
			if ( $sku_match && $existing_id && $sku_match !== $existing_id ) {
				return array( 'failed', __( 'ID/slug and SKU point to different products; row skipped for safety.', 'catazilo' ) );
			}
			if ( $sku_match && ! $existing_id ) {
				$existing_id = $sku_match;
			}
		}
		if ( ! $existing_id && '' === $sku && '' !== $title ) {
			$match = Duplicate_Detector::find_by_title_and_specs( $title, array_key_exists( 'attributes', $data ) ? (string) $data['attributes'] : null, $touched );
			if ( is_wp_error( $match ) ) {
				return array( 'failed', __( 'Several existing products have this name and no SKU; add a Product ID or SKU to update the right one.', 'catazilo' ) );
			}
			$existing_id = (int) $match;
		}
		if ( $raw_id && ! $existing_id && get_post( $raw_id ) && catazilo_post_type() === get_post_type( $raw_id ) ) {
			return array( 'failed', __( 'The Product ID belongs to a product with a different slug, title and SKU; row skipped so that product is not overwritten.', 'catazilo' ) );
		}

		if ( $existing_id && 'create_only' === $mode ) {
			return array( 'skipped', __( 'Product already exists (create-only mode).', 'catazilo' ) );
		}
		if ( ! $existing_id && 'update_only' === $mode ) {
			return array( 'skipped', __( 'No matching product (update-only mode).', 'catazilo' ) );
		}
		if ( ! $existing_id && '' === $title ) {
			return array( 'failed', __( 'No matching product, and a new product needs a title.', 'catazilo' ) );
		}

		// ---- Post fields --------------------------------------------------
		$html = static function ( $value ) {
			return current_user_can( 'unfiltered_html' ) ? (string) $value : wp_kses_post( (string) $value );
		};
		$postarr = array( 'post_type' => catazilo_post_type() );
		if ( '' !== $title ) {
			$postarr['post_title'] = $title;
		}
		foreach ( array( 'description' => 'post_content', 'short_description' => 'post_excerpt' ) as $field => $column ) {
			if ( ! array_key_exists( $field, $data ) ) {
				continue;
			}
			if ( '' !== $data[ $field ] || ! $existing_id || $clears ) {
				$postarr[ $column ] = $html( $data[ $field ] );
			}
		}
		$status = strtolower( (string) ( $data['status'] ?? '' ) );
		if ( in_array( $status, self::STATUSES, true ) ) {
			$postarr['post_status'] = $status;
		} elseif ( ! $existing_id ) {
			$postarr['post_status'] = 'draft';
		}
		if ( '' !== $slug ) {
			$postarr['post_name'] = $slug;
		}
		if ( isset( $data['menu_order'] ) && preg_match( '/^-?\d+$/', $data['menu_order'] ) ) {
			$postarr['menu_order'] = (int) $data['menu_order'];
		}
		if ( ! empty( $data['date'] ) && false !== strtotime( $data['date'] ) ) {
			$postarr['post_date']     = gmdate( 'Y-m-d H:i:s', (int) strtotime( $data['date'] ) );
			$postarr['post_date_gmt'] = get_gmt_from_date( $postarr['post_date'] );
			$postarr['edit_date']     = true;
		}

		if ( $existing_id ) {
			$postarr['ID'] = $existing_id;
			$result        = wp_update_post( wp_slash( $postarr ), true );
			$mode_done     = 'updated';
		} else {
			$result    = wp_insert_post( wp_slash( $postarr ), true );
			$mode_done = 'created';
		}
		if ( is_wp_error( $result ) || ! $result ) {
			return array( 'failed', is_wp_error( $result ) ? $result->get_error_message() : __( 'The product could not be saved.', 'catazilo' ) );
		}

		$post_id   = (int) $result;
		$touched[] = $post_id;
		$notes     = array();

		if ( array_key_exists( 'sku', $data ) && ( '' !== $sku || $clears ) ) {
			if ( '' === $sku ) {
				delete_post_meta( $post_id, catazilo_meta_key( 'sku' ) );
			} else {
				update_post_meta( $post_id, catazilo_meta_key( 'sku' ), $sku );
			}
		}

		// ---- Terms ----------------------------------------------------------
		$term_field = static function ( $field ) use ( $data, $clears ) {
			return array_key_exists( $field, $data ) && ( '' !== $data[ $field ] || $clears );
		};
		if ( $term_field( 'categories' ) ) {
			self::assign_categories( $post_id, $data['categories'] );
		}
		if ( $term_field( 'brands' ) ) {
			self::assign_flat_terms( $post_id, $data['brands'], catazilo_taxonomy( 'brand' ) );
		}
		if ( $term_field( 'tags' ) ) {
			self::assign_flat_terms( $post_id, $data['tags'], catazilo_taxonomy( 'tag' ) );
		}
		if ( ! empty( $data['attributes'] ) ) {
			self::assign_attributes( $post_id, $data['attributes'] );
		}

		// ---- Images (blank keeps current images unless explicitly requested) --
		if ( ! empty( $data['featured_image'] ) || ! empty( $data['featured_image_url'] ) ) {
			$why      = '';
			$featured = self::resolve_image( $data['featured_image'] ?? '', $data['featured_image_url'] ?? '', $post_id, $why );
			// Assign only a validated image attachment; never clear the current one on failure.
			if ( $featured && wp_attachment_is_image( $featured ) ) {
				if ( (int) get_post_thumbnail_id( $post_id ) !== $featured ) {
					set_post_thumbnail( $post_id, $featured );
				}
			} else {
				$notes[] = sprintf(
					/* translators: 1: image reference from the CSV, 2: reason. */
					__( 'Featured image "%1$s" skipped: %2$s The product was saved; its current featured image was not changed.', 'catazilo' ),
					mb_substr( (string) ( '' !== (string) ( $data['featured_image'] ?? '' ) ? $data['featured_image'] : $data['featured_image_url'] ), 0, 120 ),
					$why
				);
			}
		} elseif ( $clears && array_key_exists( 'featured_image', $data ) ) {
			delete_post_thumbnail( $post_id );
		}

		if ( ! empty( $data['gallery_images'] ) || ! empty( $data['gallery_image_urls'] ) ) {
			$refs    = '' !== ( $data['gallery_images'] ?? '' ) ? array_map( 'trim', explode( '|', $data['gallery_images'] ) ) : array();
			$urls    = '' !== ( $data['gallery_image_urls'] ?? '' ) ? array_map( 'trim', explode( '|', $data['gallery_image_urls'] ) ) : array();
			$gallery = array();
			$skipped = array();
			$count   = max( count( $refs ), count( $urls ) );
			for ( $i = 0; $i < $count; $i++ ) {
				$ref = (string) ( $refs[ $i ] ?? '' );
				if ( '' === $ref && '' === (string) ( $urls[ $i ] ?? '' ) ) {
					continue;
				}
				$why      = '';
				$image_id = self::resolve_image( $ref, $urls[ $i ] ?? '', $post_id, $why );
				if ( $image_id ) {
					$gallery[] = $image_id;
				} else {
					$skipped[] = sprintf( '"%s": %s', mb_substr( '' !== $ref ? $ref : (string) ( $urls[ $i ] ?? '' ), 0, 120 ), $why );
				}
			}
			if ( $gallery ) {
				update_post_meta( $post_id, catazilo_meta_key( 'gallery_ids' ), catazilo_unique_image_ids( $gallery, (int) get_post_thumbnail_id( $post_id ) ) );
			}
			if ( $skipped ) {
				$notes[] = ( $gallery
					? __( 'Some gallery images were skipped:', 'catazilo' )
					: __( 'No gallery image could be found, so the current gallery was not changed:', 'catazilo' ) ) . ' ' . implode( ' ', $skipped );
			}
		} elseif ( $clears && array_key_exists( 'gallery_images', $data ) ) {
			update_post_meta( $post_id, catazilo_meta_key( 'gallery_ids' ), array() );
		}

		// ---- Supported custom fields ------------------------------------------
		if ( ! empty( $data['meta'] ) ) {
			$decoded = json_decode( $data['meta'], true );
			if ( is_array( $decoded ) ) {
				foreach ( self::meta_keys() as $json_key => $meta_key ) {
					if ( ! array_key_exists( $json_key, $decoded ) ) {
						continue;
					}
					$value = $decoded[ $json_key ];
					if ( catazilo_meta_key( 'attribute_visibility' ) === $meta_key ) {
						$value = Product_Editor::sanitize_visibility( $value );
					} elseif ( is_array( $value ) ) {
						$value = map_deep( $value, 'sanitize_text_field' );
					} elseif ( is_scalar( $value ) ) {
						$value = sanitize_text_field( (string) $value );
					} else {
						continue;
					}
					update_post_meta( $post_id, $meta_key, $value );
				}
			}
		}

		return array( $mode_done, implode( ' ', array_merge( $validation['warnings'], $notes ) ) );
	}

	/**
	 * Assign hierarchical categories from paths ("Parent > Child|Other").
	 *
	 * @param int    $post_id Product ID.
	 * @param string $value   Value.
	 * @return void
	 */
	private static function assign_categories( $post_id, $value ) {
		$ids = array();
		foreach ( array_filter( array_map( 'trim', explode( '|', (string) $value ) ), 'strlen' ) as $path ) {
			$parent  = 0;
			$term_id = 0;
			foreach ( array_map( 'trim', explode( '>', $path ) ) as $name ) {
				$name = sanitize_text_field( $name );
				if ( '' === $name ) {
					continue;
				}
				$existing = term_exists( $name, catazilo_taxonomy( 'category' ), $parent );
				if ( $existing ) {
					$term_id = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
				} else {
					$created = wp_insert_term( $name, catazilo_taxonomy( 'category' ), array( 'parent' => $parent ) );
					if ( is_wp_error( $created ) ) {
						$term_id = (int) $created->get_error_data( 'term_exists' );
						if ( ! $term_id ) {
							break;
						}
					} else {
						$term_id = (int) $created['term_id'];
					}
				}
				$parent = $term_id;
			}
			if ( $term_id ) {
				$ids[] = $term_id;
			}
		}
		wp_set_object_terms( $post_id, array_values( array_unique( $ids ) ), catazilo_taxonomy( 'category' ), false );
	}

	/**
	 * Assign brands or tags by name or slug, creating missing terms once.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $value    Names separated by |.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	private static function assign_flat_terms( $post_id, $value, $taxonomy ) {
		$ids = array();
		foreach ( array_filter( array_map( 'trim', explode( '|', (string) $value ) ), 'strlen' ) as $name ) {
			$name = sanitize_text_field( $name );
			$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				$term = get_term_by( 'name', $name, $taxonomy );
			}
			if ( $term instanceof \WP_Term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			$created = wp_insert_term( $name, $taxonomy );
			if ( ! is_wp_error( $created ) ) {
				$ids[] = (int) $created['term_id'];
			} elseif ( $created->get_error_data( 'term_exists' ) ) {
				$ids[] = (int) $created->get_error_data( 'term_exists' );
			}
		}
		wp_set_object_terms( $post_id, array_values( array_unique( $ids ) ), $taxonomy, false );
	}

	/**
	 * Assign attributes written as "Name: value|value; Name: value".
	 *
	 * @param int    $post_id Product ID.
	 * @param string $value   Attribute string.
	 * @return void
	 */
	private static function assign_attributes( $post_id, $value ) {
		foreach ( array_filter( array_map( 'trim', explode( ';', (string) $value ) ), 'strlen' ) as $group ) {
			$pieces = explode( ':', $group, 2 );
			if ( count( $pieces ) < 2 ) {
				continue;
			}
			$name = sanitize_text_field( trim( $pieces[0] ) );
			$slug = self::attribute_slug( $name );
			if ( '' === $slug ) {
				continue;
			}
			$taxonomy = Attribute_Registry::taxonomy( $slug );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				Attribute_Registry::register_taxonomies();
			}
			$term_ids = array();
			foreach ( explode( '|', $pieces[1] ) as $term_name ) {
				$term_id = Attribute_Registry::ensure_term( $taxonomy, trim( $term_name ) );
				if ( $term_id ) {
					$term_ids[] = $term_id;
				}
			}
			if ( $term_ids ) {
				wp_set_object_terms( $post_id, array_values( array_unique( $term_ids ) ), $taxonomy, false );
			}
		}
	}

	/**
	 * Existing attribute slug for a name or slug, creating the attribute when new.
	 *
	 * @param string $name Attribute name or slug.
	 * @return string
	 */
	private static function attribute_slug( $name ) {
		$key = strtolower( trim( $name ) );
		foreach ( Attribute_Registry::all() as $slug => $attribute ) {
			if ( strtolower( $attribute['name'] ) === $key || $slug === sanitize_title( $name ) ) {
				return $slug;
			}
		}
		return Attribute_Registry::ensure( $name, sanitize_title( $name ) );
	}

	/**
	 * Whether a reference looks like an image file name (or an uploads-relative
	 * path such as "2026/11/oak.webp"). Spaces, brackets, accents and upper-case
	 * extensions are allowed; "|" is not, because it separates gallery items.
	 *
	 * @param string $reference Reference.
	 * @return bool
	 */
	private static function is_filename_reference( $reference ) {
		$reference = trim( (string) $reference );
		if ( '' === $reference || false !== strpos( $reference, '://' ) || 0 === strpos( $reference, '//' ) ) {
			return false;
		}
		return (bool) preg_match( '/^[^<>"|?*\\\\]+\.(jpe?g|png|gif|webp|avif)$/i', $reference );
	}

	/**
	 * Find an existing Media Library image for a CSV reference without
	 * changing anything. Accepts an attachment ID, a file name or an uploads
	 * URL of this site. External URLs are never downloaded.
	 *
	 * @param string $reference Attachment ID, file name or URL.
	 * @param string $reason    Set to a readable reason when nothing (or more than one image) matches.
	 * @return int Attachment ID, or 0.
	 */
	public static function find_image( $reference, &$reason = '' ) {
		$reference       = trim( (string) $reference );
		$reason          = '';
		self::$ambiguous = false;
		if ( '' === $reference ) {
			$reason = __( 'The cell is empty.', 'catazilo' );
			return 0;
		}
		if ( ctype_digit( $reference ) ) {
			$id = absint( $reference );
			if ( $id && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ) {
				return $id;
			}
			/* translators: %s: attachment ID. */
			$reason = sprintf( __( 'attachment ID %s is not an image in this Media Library.', 'catazilo' ), $reference );
			return 0;
		}
		if ( preg_match( '#^(https?:)?//#i', $reference ) ) {
			return self::find_image_by_url( $reference, $reason );
		}
		if ( self::is_filename_reference( $reference ) ) {
			return self::find_image_by_filename( $reference, '', $reason );
		}
		$reason = __( 'it is not an attachment ID, an image file name (.jpg, .jpeg, .png, .gif, .webp, .avif) or a Media Library URL.', 'catazilo' );
		return 0;
	}

	/**
	 * Image attachments whose stored file has this base name (case-insensitive),
	 * optionally inside one uploads sub-folder.
	 *
	 * @param string $basename File name.
	 * @param string $dir      Uploads-relative folder ("2026/11"), or '' for any.
	 * @return array<int, string> Attachment ID => stored relative file.
	 */
	private static function attachments_by_basename( $basename, $dir = '' ) {
		global $wpdb;
		$lower = strtolower( $basename );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( LOWER( meta_value ) = %s OR LOWER( meta_value ) LIKE %s ) LIMIT 50",
				$lower,
				'%/' . $wpdb->esc_like( $lower )
			)
		);
		$found = array();
		foreach ( (array) $rows as $row ) {
			$file = (string) $row->meta_value;
			$id   = (int) $row->post_id;
			if ( strtolower( wp_basename( $file ) ) !== $lower ) {
				continue;
			}
			if ( '' !== $dir && strtolower( trim( (string) dirname( $file ), '/.' ) ) !== strtolower( trim( $dir, '/' ) ) ) {
				continue;
			}
			if ( 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) ) {
				$found[ $id ] = $file;
			}
		}
		return $found;
	}

	/**
	 * Resolve a file name to exactly one image attachment.
	 *
	 * Tried in order; the first step that finds anything decides, and more
	 * than one match is reported as ambiguous instead of guessing:
	 *  1. the exact stored file name (ignoring upper/lower case);
	 *  2. the name WordPress gives the file on upload (spaces become hyphens,
	 *     unsafe characters are removed);
	 *  3. large uploads WordPress renamed to "-scaled"/"-rotated", accepted only
	 *     when the attachment's metadata records the given name as its original;
	 *  4. a generated size such as "oak-1024x683.webp", accepted only when that
	 *     size really belongs to the attachment.
	 *
	 * @param string $reference File name, or an uploads-relative path.
	 * @param string $dir       Restrict to this uploads sub-folder ('' = any).
	 * @param string $reason    Reason when 0 is returned.
	 * @return int
	 */
	private static function find_image_by_filename( $reference, $dir, &$reason ) {
		$reference = str_replace( '\\', '/', trim( (string) $reference ) );
		// Uploads-relative path: this site's own uploads folder first (wherever it
		// lives), then the default folder name used by most other sites' exports.
		$own_base = trim( (string) wp_parse_url( (string) wp_get_upload_dir()['baseurl'], PHP_URL_PATH ), '/' );
		if ( '' !== $own_base && false !== stripos( $reference, $own_base . '/' ) ) {
			$reference = substr( $reference, stripos( $reference, $own_base . '/' ) + strlen( $own_base ) + 1 );
		} else {
			$reference = (string) preg_replace( '#^.*?wp-content/uploads/#i', '', $reference );
		}
		if ( '' === $dir && false !== strpos( $reference, '/' ) ) {
			$dir = trim( (string) dirname( $reference ), '/' );
		}
		$name = wp_basename( $reference );

		$names = array( $name );
		$clean = sanitize_file_name( $name );
		if ( '' !== $clean && strtolower( $clean ) !== strtolower( $name ) ) {
			$names[] = $clean;
		}

		$decide = static function ( $ids ) use ( $name, &$reason ) {
			self::$ambiguous = count( $ids ) > 1;
			if ( 1 === count( $ids ) ) {
				return (int) array_key_first( $ids );
			}
			$reason = sprintf(
				/* translators: 1: file name, 2: number of images, 3: attachment IDs. */
				__( '"%1$s" matches %2$d different Media Library images (IDs %3$s). Enter the attachment ID or the full uploads URL to choose one.', 'catazilo' ),
				$name,
				count( $ids ),
				implode( ', ', array_keys( $ids ) )
			);
			return 0;
		};

		// 1 and 2: stored file name.
		foreach ( $names as $candidate ) {
			$ids = self::attachments_by_basename( $candidate, $dir );
			if ( $ids ) {
				return $decide( $ids );
			}
		}

		// 3: WordPress "big image" copies: name-scaled.ext / name-rotated.ext.
		$ids = array();
		foreach ( $names as $candidate ) {
			$dot = strrpos( $candidate, '.' );
			if ( false === $dot ) {
				continue;
			}
			foreach ( array( '-scaled', '-rotated' ) as $suffix ) {
				$variant = substr( $candidate, 0, $dot ) . $suffix . substr( $candidate, $dot );
				foreach ( self::attachments_by_basename( $variant, $dir ) as $id => $file ) {
					$meta     = wp_get_attachment_metadata( $id );
					$original = is_array( $meta ) && ! empty( $meta['original_image'] ) ? strtolower( (string) $meta['original_image'] ) : '';
					if ( in_array( $original, array_map( 'strtolower', $names ), true ) ) {
						$ids[ $id ] = $file;
					}
				}
			}
		}
		if ( $ids ) {
			return $decide( $ids );
		}

		// 4: generated image size, e.g. oak-1024x683.webp.
		if ( preg_match( '/^(.+)-\d+x\d+(\.[A-Za-z0-9]+)$/', $name, $m ) ) {
			$parents = array( $m[1] . $m[2], $m[1] . '-scaled' . $m[2] );
			foreach ( $parents as $parent ) {
				foreach ( self::attachments_by_basename( $parent, $dir ) as $id => $file ) {
					$meta = wp_get_attachment_metadata( $id );
					foreach ( ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) ? $meta['sizes'] : array() as $size ) {
						if ( isset( $size['file'] ) && strtolower( (string) $size['file'] ) === strtolower( $name ) ) {
							$ids[ $id ] = $file;
						}
					}
				}
			}
			if ( $ids ) {
				return $decide( $ids );
			}
		}

		$reason = '' !== $dir
			/* translators: 1: file name, 2: uploads folder. */
			? sprintf( __( 'no image named "%1$s" was found in the Media Library folder %2$s.', 'catazilo' ), $name, $dir )
			/* translators: %s: file name. */
			: sprintf( __( 'no image named "%s" was found in the Media Library. Upload it in Media → Add New, or use its attachment ID.', 'catazilo' ), $name );
		return 0;
	}

	/**
	 * Resolve a URL of this site's uploads folder to its image attachment.
	 * Any other URL is refused: external images are never downloaded.
	 *
	 * @param string $url    URL.
	 * @param string $reason Reason when 0 is returned.
	 * @return int
	 */
	private static function find_image_by_url( $url, &$reason ) {
		$url = trim( (string) $url );
		$id  = attachment_url_to_postid( $url );
		if ( $id && wp_attachment_is_image( $id ) ) {
			return (int) $id;
		}
		$uploads = wp_get_upload_dir();
		$base    = preg_replace( '#^https?:#i', '', untrailingslashit( (string) $uploads['baseurl'] ) );
		$path    = (string) preg_replace( '#[?\#].*$#', '', (string) preg_replace( '#^https?:#i', '', $url ) );
		if ( '' === $base || 0 !== stripos( $path, $base . '/' ) ) {
			/* translators: %s: URL. */
			$reason = sprintf( __( '"%s" is not an address in this site\'s Media Library (wp-content/uploads). External images are not downloaded; upload the image first, then use its attachment ID, file name or uploads URL.', 'catazilo' ), $url );
			return 0;
		}
		$relative = rawurldecode( substr( $path, strlen( $base ) + 1 ) );
		$dir      = trim( (string) dirname( $relative ), '/.' );
		return self::find_image_by_filename( wp_basename( $relative ), $dir, $reason );
	}

	/**
	 * Resolve an image reference for import, with the optional fallback URL
	 * column. Files are added to the Media Library only for the plugin's own
	 * demo images (catazilo-demo-*.jpg) and, when the person importing chose
	 * it, for image web addresses (see download_image()).
	 *
	 * @param string $reference Attachment ID, URL or file name.
	 * @param string $url       Fallback URL (featured_image_url / gallery_image_urls).
	 * @param int    $post_id   Product ID.
	 * @param string $reason    Reason when 0 is returned.
	 * @return int Attachment ID or 0.
	 */
	private static function resolve_image( $reference, $url, $post_id, &$reason = '' ) {
		$reference = trim( (string) $reference );
		$url       = trim( (string) $url );
		$reason    = '';

		// An ID from the original site: ask that site for the file's address.
		if ( '' !== self::$source_site && '' !== $reference && ctype_digit( $reference ) ) {
			$remote = self::source_media_url( (int) $reference, $reason );
			if ( '' === $remote ) {
				return 0;
			}
			$reference = $remote;
		}

		if ( self::$ignore_ids && '' !== $reference && ctype_digit( $reference ) ) {
			if ( '' === $url ) {
				/* translators: %s: attachment ID. */
				$reason = sprintf( __( 'attachment ID %s was ignored because the file comes from another site. Export with "File paths", or use file names.', 'catazilo' ), $reference );
				return 0;
			}
			$reference = '';
		}

		if ( '' !== $reference && ctype_digit( $reference ) && '' !== $url ) {
			// A row with both an ID and a fallback URL: the ID may come from
			// another site and point to a different file here, so the file
			// name must agree.
			$id = absint( $reference );
			if ( $id && wp_attachment_is_image( $id ) && catazilo_normalize_image_url( basename( (string) wp_get_attachment_url( $id ) ) ) === catazilo_normalize_image_url( basename( $url ) ) ) {
				return $id;
			}
			$reference = '';
		}

		$first_reason = '';
		foreach ( array_filter( array( $reference, $url ), 'strlen' ) as $candidate ) {
			$why = '';
			$id  = self::find_image( $candidate, $why );
			if ( $id ) {
				return $id;
			}
			if ( self::is_filename_reference( $candidate ) && ! self::$ambiguous ) {
				$demo = self::bundled_demo_image( $candidate, $post_id );
				if ( $demo ) {
					return $demo;
				}
			}
			if ( self::$download_images && preg_match( '#^https?://#i', $candidate ) ) {
				$downloaded = self::download_image( $candidate, $post_id, $why );
				if ( $downloaded ) {
					return $downloaded;
				}
			}
			if ( '' === $first_reason ) {
				$first_reason = $why;
			}
		}
		$reason = $first_reason;
		return 0;
	}

	/**
	 * Normalize the "original site address" import option.
	 *
	 * @param string $address Address typed by the user.
	 * @return string Site address without a trailing slash, or '' when invalid.
	 */
	private static function clean_source_site( $address ) {
		$address = trim( (string) $address );
		if ( '' === $address ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $address ) ) {
			$address = 'https://' . $address;
		}
		$address = esc_url_raw( untrailingslashit( $address ), array( 'http', 'https' ) );
		return ( '' !== $address && wp_http_validate_url( $address ) ) ? $address : '';
	}

	/**
	 * Address of an image on the original site, from that site's public
	 * REST API (GET /wp/v2/media/{id}). Results are cached for a day.
	 *
	 * @param int    $attachment_id Attachment ID on the original site.
	 * @param string $reason        Reason when '' is returned.
	 * @return string
	 */
	private static function source_media_url( $attachment_id, &$reason ) {
		$key    = 'catazilo_src_' . md5( self::$source_site . '|' . $attachment_id );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		// ?rest_route= works with and without pretty permalinks and in subdirectories.
		$endpoint = add_query_arg( 'rest_route', '/wp/v2/media/' . absint( $attachment_id ), self::$source_site . '/' );
		$response = wp_safe_remote_get(
			$endpoint,
			array(
				'timeout'     => 15,
				'redirection' => 3,
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: 1: attachment ID, 2: error message. */
			$reason = sprintf( __( 'image %1$d could not be looked up on the original site: %2$s', 'catazilo' ), $attachment_id, $response->get_error_message() );
			return '';
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$url  = is_array( $body ) ? (string) ( $body['source_url'] ?? '' ) : '';
		$mime = is_array( $body ) ? (string) ( $body['mime_type'] ?? '' ) : '';
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || '' === $url || 0 !== strpos( $mime, 'image/' ) ) {
			/* translators: %d: attachment ID. */
			$reason = sprintf( __( 'image %d was not found in the original site\'s public Media Library.', 'catazilo' ), $attachment_id );
			return '';
		}
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		set_transient( $key, $url, DAY_IN_SECONDS );
		return $url;
	}

	/**
	 * Image previously downloaded from this address.
	 *
	 * @param string $url Source address.
	 * @return int Attachment ID or 0.
	 */
	private static function attachment_by_source_url( $url ) {
		$found = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_key'               => self::SOURCE_URL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per image reference during an admin import; prevents duplicate downloads.
				'meta_value'             => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Add an image from a web address to the Media Library (import option).
	 *
	 * The same address is downloaded only once; an image already in this
	 * Media Library under the same file name is reused instead. Only image
	 * files are accepted, through WordPress's own download and media APIs
	 * (wp_safe_remote_get rules: no local or private network addresses).
	 *
	 * @param string $url     Image address.
	 * @param int    $post_id Product the image is attached to.
	 * @param string $reason  Reason when 0 is returned.
	 * @return int Attachment ID or 0.
	 */
	private static function download_image( $url, $post_id, &$reason ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			/* translators: %s: address. */
			$reason = sprintf( __( '"%s" is not a public web address.', 'catazilo' ), $url );
			return 0;
		}
		$name = sanitize_file_name( rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $name ) ) {
			/* translators: %s: address. */
			$reason = sprintf( __( '"%s" is not an image file (.jpg, .jpeg, .png, .gif, .webp, .avif).', 'catazilo' ), $url );
			return 0;
		}
		$existing = self::attachment_by_source_url( $url );
		if ( $existing ) {
			return $existing;
		}
		$why   = '';
		$local = self::find_image_by_filename( $name, '', $why );
		if ( $local ) {
			return $local;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			/* translators: 1: address, 2: error message. */
			$reason = sprintf( __( '"%1$s" could not be downloaded: %2$s', 'catazilo' ), $url, $tmp->get_error_message() );
			return 0;
		}
		// Check the bytes, not the address: a missing file often comes back as
		// an HTML error page with status 200.
		$mime = wp_get_image_mime( $tmp );
		if ( ! $mime || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ) {
			wp_delete_file( $tmp );
			/* translators: %s: address. */
			$reason = sprintf( __( '"%s" did not return an image (the site sent another kind of file, for example an error page). Check that the address opens the image in a browser.', 'catazilo' ), $url );
			return 0;
		}
		$file = array(
			'name'     => $name,
			'tmp_name' => $tmp,
		);
		$id = media_handle_sideload( $file, (int) $post_id );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			/* translators: 1: address, 2: error message. */
			$reason = sprintf( __( '"%1$s" could not be added to the Media Library: %2$s', 'catazilo' ), $url, $id->get_error_message() );
			return 0;
		}
		if ( ! wp_attachment_is_image( (int) $id ) ) {
			wp_delete_attachment( (int) $id, true );
			/* translators: %s: address. */
			$reason = sprintf( __( '"%s" is not a valid image.', 'catazilo' ), $url );
			return 0;
		}
		update_post_meta( (int) $id, self::SOURCE_URL_META, $url );
		return (int) $id;
	}

	/**
	 * Images bundled with the plugin for the demo CSV
	 * (catazilo-demo-oak.jpg → assets/demo/oak.jpg), added once.
	 *
	 * @param string $filename Reference.
	 * @param int    $post_id  Product ID.
	 * @return int
	 */
	private static function bundled_demo_image( $filename, $post_id ) {
		if ( ! preg_match( '/^' . preg_quote( self::DEMO_PREFIX, '/' ) . '([a-z]+)\.jpg$/', strtolower( $filename ), $m ) ) {
			return 0;
		}
		$source = CATAZILO_PATH . 'assets/demo/' . $m[1] . '.jpg';
		if ( ! is_readable( $source ) ) {
			return 0;
		}
		$upload = wp_upload_bits( strtolower( $filename ), null, (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => ucfirst( $m[1] ) . ' (Catazilo demo image)',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		if ( $metadata ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', ucfirst( $m[1] ) . ' demo sample' );
		return (int) $attachment_id;
	}

	/**
	 * Download the run log as CSV.
	 *
	 * @return void
	 */
	public static function error_report() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import products.', 'catazilo' ) );
		}
		check_admin_referer( 'catazilo_import_errors' );
		$state  = self::state();
		$output = self::open_download( 'catazilo-import-report-' . wp_date( 'Y-m-d-His' ) . '.csv' );
		fputcsv( $output, array( 'line', 'product', 'result', 'message' ), ',', '"', '' );
		foreach ( (array) ( $state['log'] ?? array() ) as $entry ) {
			fputcsv( $output, array_map( 'catazilo_csv_formula_safe', array_map( 'strval', (array) $entry ) ), ',', '"', '' );
		}
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV download stream; WP_Filesystem cannot stream.
		exit;
	}

	/**
	 * Delete the current import state and file.
	 *
	 * @param bool $delete_file Whether to delete the CSV.
	 * @return void
	 */
	private static function reset_state( $delete_file = true ) {
		$state = self::state();
		if ( $delete_file && ! empty( $state['file'] ) && self::open_file( $state ) ) {
			wp_delete_file( $state['file'] );
		}
		delete_transient( self::state_key() );
	}

	/**
	 * Remove import files older than one day.
	 *
	 * @return void
	 */
	private static function cleanup_old_files() {
		$dir = self::import_dir( false );
		if ( ! $dir || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*.csv' ) as $file ) {
			if ( $file && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Import directory inside uploads, blocked from public access.
	 *
	 * @param bool $create Whether to create the directory.
	 * @return string
	 */
	private static function import_dir( $create = true ) {
		$uploads = wp_upload_dir( null, $create );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'catazilo/imports';
		if ( ! $create ) {
			return $dir;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Transient key for the current user.
	 *
	 * @return string
	 */
	private static function state_key() {
		return 'catazilo_import_' . get_current_user_id();
	}

	/**
	 * Redirect back to the import screen with an error.
	 *
	 * @param string $message Error message.
	 * @param string $step    Step to return to.
	 * @return void
	 */
	private static function redirect_error( $message, $step = '' ) {
		set_transient( 'catazilo_admin_notice_' . get_current_user_id(), array( 'type' => 'error', 'message' => $message ), 60 );
		wp_safe_redirect( self::page_url( $step ) );
		exit;
	}
}
