<?php
/**
 * Child categories.
 *
 * @package Catazilo
 *
 * @var array<string, mixed> $args Template arguments.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$parent = isset( $args['parent'] ) ? absint( $args['parent'] ) : 0;
$catazilo_category_args = array(
	'parent'        => $parent,
	'show_children' => false,
	'show_image'    => true,
	'show_count'    => true,
	'columns'       => (int) catazilo_get_settings()['category_columns'],
	'hide_empty'    => false,
);
echo Catazilo\Product_Presenter::categories( $catazilo_category_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Category cards are rendered by templates that escape every value.
