<?php
/**
 * Exporte les réglages WordPress du site LOCAL (table wp_options) vers un fichier JSON.
 * Usage : php export-settings.php <chemin/wp-load.php> <fichier-sortie.json>
 * Le fichier contient des secrets de plugins : il ne doit jamais être commité.
 */
if ( PHP_SAPI !== 'cli' || $argc < 3 ) {
	exit( "Usage : php export-settings.php <wp-load.php> <sortie.json>\n" );
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_USE_THEMES', false );
require $argv[1];
require __DIR__ . '/settings-rules.php';

global $wpdb;
$rows    = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options}" );
$options = array();
foreach ( $rows as $r ) {
	if ( cifeb_deploy_is_protected_option( $r->option_name ) ) {
		continue;
	}
	$options[ $r->option_name ] = array( 'v' => $r->option_value, 'a' => $r->autoload );
}
$json = wp_json_encode(
	array(
		'source_home' => untrailingslashit( get_option( 'home' ) ),
		'exported_at' => gmdate( 'c' ),
		'options'     => $options,
	)
);
if ( false === $json || false === file_put_contents( $argv[2], $json ) ) {
	fwrite( STDERR, "Échec de l'écriture du fichier.\n" );
	exit( 1 );
}
echo count( $options ) . " réglages exportés.\n";
