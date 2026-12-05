<?php
/**
 * Plugin Name: CIFEB Évaluation à chaud
 * Description: Grille d'évaluation à chaud en formulaire (shortcode [cifeb_evaluation_form]), enregistrement en base, réponses en administration et statistiques détaillées.
 * Version:     1.0.0
 * Text Domain: cifeb-evaluation
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIFEB_EVA_VERSION', '1.1.0' );
define( 'CIFEB_EVA_FILE', __FILE__ );
define( 'CIFEB_EVA_DIR', plugin_dir_path( __FILE__ ) );
define( 'CIFEB_EVA_URL', plugin_dir_url( __FILE__ ) );

require_once CIFEB_EVA_DIR . 'includes/class-schema.php';
require_once CIFEB_EVA_DIR . 'includes/class-db.php';
require_once CIFEB_EVA_DIR . 'includes/class-mailer.php';
require_once CIFEB_EVA_DIR . 'includes/class-form.php';
require_once CIFEB_EVA_DIR . 'includes/class-stats.php';
require_once CIFEB_EVA_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'CIFEB_EVA_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		CIFEB_EVA_DB::maybe_upgrade();
		CIFEB_EVA_Mailer::init();
		CIFEB_EVA_Form::init();
		if ( is_admin() ) {
			CIFEB_EVA_Admin::init();
		}
	}
);
