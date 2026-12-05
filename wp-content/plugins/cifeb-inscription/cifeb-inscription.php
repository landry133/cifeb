<?php
/**
 * Plugin Name: CIFEB Inscription
 * Description: Formulaire d'inscription aux formations (shortcode [cifeb_inscription_form]) : enregistrement en base, PDF généré, notification par e-mail avec le PDF joint, suivi en administration.
 * Version:     1.0.0
 * Text Domain: cifeb-inscription
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIFEB_INS_VERSION', '1.2.0' );
define( 'CIFEB_INS_FILE', __FILE__ );
define( 'CIFEB_INS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CIFEB_INS_URL', plugin_dir_url( __FILE__ ) );

// Dompdf est fourni par le module Proforma (même bibliothèque, pas de doublon).
if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
	$cifeb_ins_autoload = WP_PLUGIN_DIR . '/cifeb-proforma/vendor/autoload.php';
	if ( file_exists( $cifeb_ins_autoload ) ) {
		require_once $cifeb_ins_autoload;
	}
}

require_once CIFEB_INS_DIR . 'includes/class-schema.php';
require_once CIFEB_INS_DIR . 'includes/class-db.php';
require_once CIFEB_INS_DIR . 'includes/class-pdf.php';
require_once CIFEB_INS_DIR . 'includes/class-form.php';
require_once CIFEB_INS_DIR . 'includes/class-dashboard.php';
require_once CIFEB_INS_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'CIFEB_INS_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		CIFEB_INS_DB::maybe_upgrade();
		CIFEB_INS_Form::init();
		if ( is_admin() ) {
			CIFEB_INS_Admin::init();
		}
	}
);
