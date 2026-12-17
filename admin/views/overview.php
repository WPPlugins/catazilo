<?php
/**
 * Dashboard view. Every number comes from WordPress data (see Admin_Overview::render_contents()).
 *
 * @package Catazilo
 *
 * @var bool     $embedded
 * @var int      $total
 * @var int      $published
 * @var int      $drafts
 * @var int      $pending
 * @var int      $private
 * @var int      $scheduled
 * @var int      $collections
 * @var int      $vendors
 * @var int      $tags
 * @var int|null $attributes
 * @var int      $missing_image
 * @var WP_Query $recent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Catazilo\Admin_Screens;

$catazilo_can_terms   = current_user_can( 'manage_categories' );
$catazilo_archive_url = get_post_type_archive_link( catazilo_post_type() );
$catazilo_stats       = array(
	array(
		'label' => __( 'Total products', 'catazilo' ),
		'value' => $total,
		'icon'  => 'box',
		'note'  => sprintf(
			/* translators: 1: pending count, 2: private count, 3: scheduled count. */
			__( '%1$d pending · %2$d private · %3$d scheduled', 'catazilo' ),
			$pending,
			$private,
			$scheduled
		),
		'url'   => admin_url( 'edit.php?post_type=' . catazilo_post_type() ),
	),
	array(
		'label' => __( 'Published', 'catazilo' ),
		'value' => $published,
		'icon'  => 'check',
		'tone'  => 'success',
		'url'   => admin_url( 'edit.php?post_type=' . catazilo_post_type() . '&post_status=publish' ),
	),
	array(
		'label' => __( 'Drafts', 'catazilo' ),
		'value' => $drafts,
		'icon'  => 'edit',
		'url'   => admin_url( 'edit.php?post_type=' . catazilo_post_type() . '&post_status=draft' ),
	),
	array(
		'label' => __( 'Missing featured image', 'catazilo' ),
		'value' => $missing_image,
		'icon'  => 'image',
		'tone'  => $missing_image > 0 ? 'warning' : 'success',
		'note'  => $missing_image > 0 ? __( 'These products show the placeholder image.', 'catazilo' ) : __( 'Every product has an image.', 'catazilo' ),
		'url'   => admin_url( 'edit.php?post_type=' . catazilo_post_type() ),
	),
	array(
		'label' => catazilo_catalog_label( 'collection' ),
		'value' => $collections,
		'icon'  => 'folder',
		'url'   => $catazilo_can_terms ? admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'category' ) . '&post_type=' . catazilo_post_type() ) : '',
	),
	array(
		'label' => catazilo_catalog_label( 'vendor' ),
		'value' => $vendors,
		'icon'  => 'award',
		'url'   => $catazilo_can_terms ? admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'brand' ) . '&post_type=' . catazilo_post_type() ) : '',
	),
	array(
		'label' => __( 'Tags', 'catazilo' ),
		'value' => $tags,
		'icon'  => 'tag',
		'url'   => $catazilo_can_terms ? admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'tag' ) . '&post_type=' . catazilo_post_type() ) : '',
	),
);
if ( null !== $attributes ) {
	$catazilo_stats[] = array(
		'label' => __( 'Attributes', 'catazilo' ),
		'value' => (int) $attributes,
		'icon'  => 'list',
		'url'   => $catazilo_can_terms ? admin_url( 'admin.php?page=catazilo-attributes' ) : '',
	);
}

$catazilo_actions = array(
	array( __( 'Add new product', 'catazilo' ), admin_url( 'post-new.php?post_type=' . catazilo_post_type() ), 'plus', current_user_can( 'edit_posts' ) ),
	array( __( 'All products', 'catazilo' ), admin_url( 'edit.php?post_type=' . catazilo_post_type() ), 'box', current_user_can( 'edit_posts' ) ),
	/* translators: %s: plural category label. */
	array( sprintf( __( 'Manage %s', 'catazilo' ), catazilo_catalog_label( 'collection' ) ), admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'category' ) . '&post_type=' . catazilo_post_type() ), 'folder', $catazilo_can_terms ),
	/* translators: %s: plural brand label. */
	array( sprintf( __( 'Manage %s', 'catazilo' ), catazilo_catalog_label( 'vendor' ) ), admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'brand' ) . '&post_type=' . catazilo_post_type() ), 'award', $catazilo_can_terms ),
	array( __( 'Tags', 'catazilo' ), admin_url( 'edit-tags.php?taxonomy=' . catazilo_taxonomy( 'tag' ) . '&post_type=' . catazilo_post_type() ), 'tag', $catazilo_can_terms ),
	array( __( 'Attributes', 'catazilo' ), admin_url( 'admin.php?page=catazilo-attributes' ), 'list', $catazilo_can_terms ),
	array( __( 'Import / Export', 'catazilo' ), admin_url( 'admin.php?page=catazilo-import-export' ), 'upload', current_user_can( 'manage_options' ) ),
	array( __( 'Product card design', 'catazilo' ), admin_url( 'admin.php?page=catazilo-settings&tab=catalog' ), 'grid', current_user_can( 'manage_options' ) ),
);
?>
<?php if ( empty( $embedded ) ) : ?>
<div class="wrap catazilo-admin catazilo-app">
<?php endif; ?>
<div class="catazilo-admin-dashboard">
	<div class="catazilo-admin-stats" role="list" aria-label="<?php esc_attr_e( 'Catalog at a glance', 'catazilo' ); ?>">
		<?php foreach ( $catazilo_stats as $stat ) : ?>
			<?php
			$catazilo_is_link = ! empty( $stat['url'] );
			$catazilo_class   = 'catazilo-admin-stat' . ( ! empty( $stat['tone'] ) ? ' is-' . $stat['tone'] : '' );
			?>
			<div role="listitem" class="catazilo-admin-stat-item">
				<?php if ( $catazilo_is_link ) : ?>
					<a class="<?php echo esc_attr( $catazilo_class ); ?>" href="<?php echo esc_url( $stat['url'] ); ?>">
				<?php else : ?>
					<div class="<?php echo esc_attr( $catazilo_class ); ?>">
				<?php endif; ?>
					<span class="catazilo-admin-stat-icon" aria-hidden="true"><?php Admin_Screens::icon( $stat['icon'] ); ?></span>
					<span class="catazilo-admin-stat-label"><?php echo esc_html( $stat['label'] ); ?></span>
					<span class="catazilo-admin-stat-value"><?php echo esc_html( number_format_i18n( (int) $stat['value'] ) ); ?></span>
					<?php if ( ! empty( $stat['note'] ) ) : ?>
						<span class="catazilo-admin-stat-note"><?php echo esc_html( $stat['note'] ); ?></span>
					<?php endif; ?>
				<?php if ( $catazilo_is_link ) : ?>
					</a>
				<?php else : ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="catazilo-admin-dashboard-grid">
		<section class="catazilo-admin-card catazilo-admin-recent" aria-labelledby="catazilo-admin-recent-title">
			<header class="catazilo-admin-card-head">
				<div>
					<h2 id="catazilo-admin-recent-title" class="catazilo-admin-card-title"><?php esc_html_e( 'Recently updated products', 'catazilo' ); ?></h2>
					<p class="catazilo-admin-card-desc"><?php esc_html_e( 'The six products edited most recently.', 'catazilo' ); ?></p>
				</div>
				<a class="catazilo-admin-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . catazilo_post_type() . '&orderby=modified&order=desc' ) ); ?>"><?php esc_html_e( 'View all', 'catazilo' ); ?> <span aria-hidden="true">&rarr;</span></a>
			</header>
			<?php if ( $recent->have_posts() ) : ?>
				<ul class="catazilo-admin-product-list">
					<?php
					while ( $recent->have_posts() ) :
						$recent->the_post();
						$product_id    = get_the_ID();
						$status        = get_post_status( $product_id );
						$status_object = get_post_status_object( $status );
						$edit_link     = current_user_can( 'edit_post', $product_id ) ? get_edit_post_link( $product_id ) : '';
						$view_link     = 'publish' === $status ? get_permalink( $product_id ) : get_preview_post_link( $product_id );
						$delete        = current_user_can( 'delete_post', $product_id ) ? wp_nonce_url(
							add_query_arg(
								array(
									'page'       => 'catazilo-settings',
									'tab'        => 'dashboard',
									'action'     => 'catazilo_trash_product',
									'product_id' => $product_id,
								),
								admin_url( 'admin.php' )
							),
							'catazilo_trash_product_' . $product_id
						) : '';
						$title = get_the_title( $product_id );
						$title = '' !== trim( $title ) ? $title : __( '(no title)', 'catazilo' );
						?>
						<li class="catazilo-admin-product-row">
							<span class="catazilo-admin-product-thumb">
								<?php
								if ( has_post_thumbnail( $product_id ) ) {
									echo get_the_post_thumbnail( $product_id, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) );
								} else {
									echo '<span class="catazilo-admin-product-thumb-empty" title="' . esc_attr__( 'No featured image', 'catazilo' ) . '">';
									Admin_Screens::icon( 'image' );
									echo '</span>';
								}
								?>
							</span>
							<span class="catazilo-admin-product-main">
								<?php if ( $edit_link ) : ?>
									<a class="catazilo-admin-product-title" href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $title ); ?></a>
								<?php else : ?>
									<span class="catazilo-admin-product-title"><?php echo esc_html( $title ); ?></span>
								<?php endif; ?>
								<span class="catazilo-admin-product-meta">
									<?php
									printf(
										/* translators: %s: human readable time difference. */
										esc_html__( 'Updated %s ago', 'catazilo' ),
										esc_html( human_time_diff( (int) get_post_modified_time( 'U', true, $product_id ), time() ) )
									);
									?>
								</span>
							</span>
							<span class="catazilo-admin-badge is-<?php echo esc_attr( sanitize_html_class( $status ) ); ?>"><?php echo esc_html( $status_object ? $status_object->label : $status ); ?></span>
							<span class="catazilo-admin-row-actions">
								<?php if ( $view_link ) : ?>
									<a href="<?php echo esc_url( $view_link ); ?>" target="_blank" rel="noopener"><?php echo 'publish' === $status ? esc_html__( 'View', 'catazilo' ) : esc_html__( 'Preview', 'catazilo' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?> <?php esc_html_e( '(opens in a new tab)', 'catazilo' ); ?></span></a>
								<?php endif; ?>
								<?php if ( $edit_link ) : ?>
									<a href="<?php echo esc_url( $edit_link ); ?>"><?php esc_html_e( 'Edit', 'catazilo' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
								<?php endif; ?>
								<?php if ( $delete ) : ?>
									<a class="is-danger" href="<?php echo esc_url( $delete ); ?>" data-catazilo-admin-confirm="<?php echo esc_attr( sprintf( /* translators: %s: product title. */ __( 'Move "%s" to the trash? You can restore it from the Trash view of the product list.', 'catazilo' ), $title ) ); ?>"><?php esc_html_e( 'Trash', 'catazilo' ); ?><span class="screen-reader-text"> <?php echo esc_html( $title ); ?></span></a>
								<?php endif; ?>
							</span>
						</li>
					<?php endwhile; ?>
					<?php wp_reset_postdata(); ?>
				</ul>
			<?php else : ?>
				<div class="catazilo-admin-empty">
					<span class="catazilo-admin-empty-icon" aria-hidden="true"><?php Admin_Screens::icon( 'box' ); ?></span>
					<p class="catazilo-admin-empty-title"><?php esc_html_e( 'No products yet', 'catazilo' ); ?></p>
					<p><?php esc_html_e( 'Add your first product, or import a CSV file from Import / Export.', 'catazilo' ); ?></p>
					<a class="catazilo-admin-btn catazilo-admin-btn-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . catazilo_post_type() ) ); ?>"><?php esc_html_e( 'Add New Product', 'catazilo' ); ?></a>
				</div>
			<?php endif; ?>
		</section>

		<aside class="catazilo-admin-card catazilo-admin-quick" aria-labelledby="catazilo-admin-quick-title">
			<header class="catazilo-admin-card-head">
				<div>
					<h2 id="catazilo-admin-quick-title" class="catazilo-admin-card-title"><?php esc_html_e( 'Quick actions', 'catazilo' ); ?></h2>
					<p class="catazilo-admin-card-desc"><?php esc_html_e( 'Jump to the catalog screens.', 'catazilo' ); ?></p>
				</div>
			</header>
			<ul class="catazilo-admin-quick-list">
				<?php foreach ( $catazilo_actions as $action ) : ?>
					<?php
					if ( empty( $action[3] ) ) {
						continue;
					}
					?>
					<li><a class="catazilo-admin-quick-link" href="<?php echo esc_url( $action[1] ); ?>"><span class="catazilo-admin-quick-icon" aria-hidden="true"><?php Admin_Screens::icon( $action[2] ); ?></span><span class="catazilo-admin-quick-text"><?php echo esc_html( $action[0] ); ?></span><span class="catazilo-admin-quick-arrow" aria-hidden="true">&rsaquo;</span></a></li>
				<?php endforeach; ?>
				<?php if ( $catazilo_archive_url && $published > 0 ) : ?>
					<li><a class="catazilo-admin-quick-link" href="<?php echo esc_url( $catazilo_archive_url ); ?>" target="_blank" rel="noopener"><span class="catazilo-admin-quick-icon" aria-hidden="true"><?php Admin_Screens::icon( 'external' ); ?></span><span class="catazilo-admin-quick-text"><?php esc_html_e( 'View catalog on site', 'catazilo' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'catazilo' ); ?></span></span><span class="catazilo-admin-quick-arrow" aria-hidden="true">&rsaquo;</span></a></li>
				<?php endif; ?>
			</ul>
		</aside>
	</div>
</div>
<?php if ( empty( $embedded ) ) : ?>
</div>
<?php endif; ?>
