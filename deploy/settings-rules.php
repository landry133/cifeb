<?php
/**
 * Règles communes à l'export (local) et à l'import (serveur) des réglages WordPress.
 * Une option « protégée » n'est jamais copiée du local vers le site en ligne :
 * elle dépend de l'environnement, contient un état d'exécution, une licence,
 * ou pourrait bloquer l'accès au site en ligne.
 */

function cifeb_deploy_is_protected_option( $name ) {
	static $exact = array(
		// Adresse et version propres à chaque environnement.
		'siteurl', 'home', 'db_version', 'initial_db_version', 'db_upgraded', 'fresh_site',
		'upload_path', 'upload_url_path', 'can_compress_scripts', 'https_detection_errors',
		// Clés de sécurité WordPress.
		'auth_key', 'auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt',
		'secure_auth_key', 'secure_auth_salt',
		// États d'exécution, régénérés automatiquement.
		'cron', 'rewrite_rules', 'recently_edited', 'recently_activated', 'admin_email_lifespan',
		'auto_updater.lock', 'core_updater.lock', 'finished_splitting_shared_terms',
		'_elementor_assets_data', '_elementor_global_css', 'elementor_log', 'elementor_remote_info_library',
		'wpo_cache_config', 'ulisting_listing_cron_time', 'newsletter_diagnostic_cron_calls',
		'pmpro_visits', 'pmpro_views', 'pmpro_logins', 'pmpro_addons', 'pmpro_addons_timestamp',
		'pmpro_library_conflicts',
	);
	if ( in_array( $name, $exact, true ) ) {
		return true;
	}
	$patterns = array(
		'/^_(site_)?transient_/',   // caches temporaires
		'/^ai1wm_/',                // All-in-One WP Migration
		'/^action_scheduler_/',     // files d'attente WooCommerce
		'/^fs_/',                   // licences Freemius
		'/^itsec/',                 // Solid Security : blocages IP, journaux, connexion
		'/^lws/i',                  // outils de l'hébergeur LWS
		'/^revslider[-_](update|additions)/',
		'/(^|_)lock(_|$)/',
		'/update_check/',
		'/_cron(_|$)/',
	);
	foreach ( $patterns as $p ) {
		if ( preg_match( $p, $name ) ) {
			return true;
		}
	}
	return false;
}
