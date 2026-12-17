<?php
/**
 * Single product shell.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Catazilo\Template_Engine::document_open();
catazilo_get_template( 'partials/single-content.php', array( 'product_id' => get_the_ID() ) );
Catazilo\Template_Engine::document_close();
