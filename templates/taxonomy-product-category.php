<?php
/**
 * Product category archive shell.
 *
 * @package Catazilo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Catazilo\Template_Engine::document_open();
catazilo_get_template( 'partials/archive-content.php' );
Catazilo\Template_Engine::document_close();
