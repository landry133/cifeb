<?php
/**
 * Plugin Name: CIFEB Proforma
 * Description: Demandes de proforma côté visiteur (shortcode), génération de factures proforma en PDF, aperçu en popup, envoi par e-mail et tableau de bord statistique.
 * Version:     1.0.0
 * Author:      CIFEB
 * Text Domain: cifeb-proforma
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIFEB_PF_VERSION', '1.0.0' );
define( 'CIFEB_PF_FILE', __FILE__ );
define( 'CIFEB_PF_DIR', plugin_dir_path( __FILE__ ) );
define( 'CIFEB_PF_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( CIFEB_PF_DIR . 'vendor/autoload.php' ) ) {
	require_once CIFEB_PF_DIR . 'vendor/autoload.php';
}

require_once CIFEB_PF_DIR . 'includes/class-settings.php';
require_once CIFEB_PF_DIR . 'includes/class-db.php';
require_once CIFEB_PF_DIR . 'includes/class-pdf.php';
require_once CIFEB_PF_DIR . 'includes/class-mailer.php';
require_once CIFEB_PF_DIR . 'includes/class-form.php';
require_once CIFEB_PF_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'CIFEB_PF_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		CIFEB_PF_DB::maybe_upgrade();
		CIFEB_PF_Mailer::init();
		CIFEB_PF_Form::init();
		if ( is_admin() ) {
			CIFEB_PF_Admin::init();
		}
	}
);
