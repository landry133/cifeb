<?php
/**
 * Importe sur le site EN LIGNE les réglages exportés du site local.
 * Usage : php import-settings.php <chemin/wp-load.php> <reglages.json> [--apply] [--backup-dir=DIR]
 * Sans --apply : simulation, affiche seulement ce qui changerait.
 *
 * - Les adresses locales (http://localhost…/wordpress-cifeb) sont remplacées par celles du site.
 * - Les options protégées (settings-rules.php) ne sont jamais modifiées.
 * - Les plugins LWS actifs en ligne restent actifs.
 * - Les anciennes valeurs sont sauvegardées avant toute modification.
 * - Aucune option n'est supprimée en ligne.
 */
if ( PHP_SAPI !== 'cli' || $argc < 3 ) {
	exit( "Usage : php import-settings.php <wp-load.php> <reglages.json> [--apply] [--backup-dir=DIR]\n" );
}
$apply      = in_array( '--apply', $argv, true );
$backup_dir = __DIR__;
foreach ( $argv as $a ) {
	if ( 0 === strpos( $a, '--backup-dir=' ) ) {
		$backup_dir = substr( $a, 13 );
	}
}

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_USE_THEMES', false );
require $argv[1];
require __DIR__ . '/settings-rules.php';

$data = json_decode( (string) file_get_contents( $argv[2] ), true );
if ( empty( $data['options'] ) || empty( $data['source_home'] ) ) {
	fwrite( STDERR, "Fichier de réglages invalide.\n" );
	exit( 1 );
}

$src = untrailingslashit( $data['source_home'] );
$dst = untrailingslashit( get_option( 'home' ) );
if ( $src === $dst ) {
	fwrite( STDERR, "Source et destination identiques ($dst) : import refusé.\n" );
	exit( 1 );
}
$src_host = preg_replace( '#^https?:#', '', $src ); // //localhost:8085/wordpress-cifeb
$dst_host = preg_replace( '#^https?:#', '', $dst ); // //cifeb.net
$src_path = (string) wp_parse_url( $src, PHP_URL_PATH ); // /wordpress-cifeb
$dst_path = (string) wp_parse_url( $dst, PHP_URL_PATH ); // (vide)
$map      = array(
	$src                                    => $dst,
	str_replace( '/', '\/', $src )          => str_replace( '/', '\/', $dst ),
	$src_host                               => $dst_host,
	str_replace( '/', '\/', $src_host )     => str_replace( '/', '\/', $dst_host ),
);
// Adresses e-mail : wordpress@localhost -> wordpress@cifeb.net
$src_domain = (string) wp_parse_url( $src, PHP_URL_HOST );
$dst_domain = preg_replace( '/^www\./', '', (string) wp_parse_url( $dst, PHP_URL_HOST ) );
if ( '' !== $src_domain && '' !== $dst_domain && $src_domain !== $dst_domain ) {
	$map[ '@' . $src_domain ] = '@' . $dst_domain;
}
if ( '' !== $src_path && $src_path !== $dst_path ) {
	$map[ $src_path . '/wp-content/' ]                        = $dst_path . '/wp-content/';
	$map[ str_replace( '/', '\/', $src_path . '/wp-content/' ) ] = str_replace( '/', '\/', $dst_path . '/wp-content/' );
}

/** Remplace les adresses dans une valeur, y compris dans les tableaux et objets. */
function cifeb_deploy_replace( $value, $map ) {
	if ( is_string( $value ) ) {
		return strtr( $value, $map );
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $k => $v ) {
			$value[ $k ] = cifeb_deploy_replace( $v, $map );
		}
		return $value;
	}
	if ( is_object( $value ) && ! ( $value instanceof __PHP_Incomplete_Class ) ) {
		foreach ( get_object_vars( $value ) as $k => $v ) {
			$value->$k = cifeb_deploy_replace( $v, $map );
		}
	}
	return $value;
}

/** Transforme la valeur brute (texte stocké en base) pour le site de destination. */
function cifeb_deploy_convert_raw( $raw, $map ) {
	$needs = false;
	foreach ( array_keys( $map ) as $needle ) {
		if ( false !== strpos( $raw, $needle ) ) {
			$needs = true;
			break;
		}
	}
	if ( ! $needs ) {
		return $raw;
	}
	if ( is_serialized( $raw ) ) {
		$un = @unserialize( $raw );
		if ( false === $un && 'b:0;' !== $raw ) {
			return null; // valeur illisible : on ne touche pas
		}
		return serialize( cifeb_deploy_replace( $un, $map ) );
	}
	return strtr( $raw, $map );
}

global $wpdb;
$current = array();
foreach ( $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options}" ) as $r ) {
	$current[ $r->option_name ] = $r;
}

$changes = array();
$skipped = array();
foreach ( $data['options'] as $name => $opt ) {
	if ( cifeb_deploy_is_protected_option( $name ) ) {
		continue;
	}
	$new = cifeb_deploy_convert_raw( (string) $opt['v'], $map );
	if ( null === $new ) {
		$skipped[] = $name;
		continue;
	}
	if ( 'active_plugins' === $name && isset( $current[ $name ] ) ) {
		// Garder actifs en ligne les plugins de l'hébergeur LWS.
		$keep = array_filter( (array) maybe_unserialize( $current[ $name ]->option_value ), function ( $p ) {
			return 0 === stripos( $p, 'lws' );
		} );
		$list = array_values( array_unique( array_merge( (array) maybe_unserialize( $new ), $keep ) ) );
		sort( $list );
		$new = serialize( $list );
	}
	if ( isset( $current[ $name ] ) && $current[ $name ]->option_value === $new ) {
		continue;
	}
	$changes[ $name ] = array(
		'old'      => isset( $current[ $name ] ) ? $current[ $name ]->option_value : null,
		'new'      => $new,
		'autoload' => $opt['a'],
	);
}

echo ( $apply ? 'Import' : 'Simulation' ) . " vers $dst : " . count( $changes ) . " réglage(s) à mettre à jour.\n";
foreach ( $changes as $name => $c ) {
	echo '  ' . ( null === $c['old'] ? '+ ' : '~ ' ) . $name . "\n";
}
if ( $skipped ) {
	echo 'Ignorés (valeur illisible) : ' . implode( ', ', $skipped ) . "\n";
}
if ( ! $apply || ! $changes ) {
	exit( 0 );
}

// Sauvegarde des anciennes valeurs avant modification.
if ( ! is_dir( $backup_dir ) ) {
	mkdir( $backup_dir, 0700, true );
}
$backup = rtrim( $backup_dir, '/' ) . '/reglages-avant-' . gmdate( 'Ymd-His' ) . '.json';
$saved  = array();
foreach ( $changes as $name => $c ) {
	$saved[ $name ] = $c['old'];
}
if ( false === file_put_contents( $backup, wp_json_encode( $saved ) ) ) {
	fwrite( STDERR, "Impossible d'écrire la sauvegarde $backup : import annulé.\n" );
	exit( 1 );
}
chmod( $backup, 0600 );

foreach ( $changes as $name => $c ) {
	$autoload = in_array( $c['autoload'], array( 'no', 'off', 'auto-off' ), true ) ? 'no' : 'yes';
	if ( null === $c['old'] ) {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $c['new'], 'autoload' => $autoload ) );
	} else {
		$wpdb->update( $wpdb->options, array( 'option_value' => $c['new'] ), array( 'option_name' => $name ) );
	}
}

// Caches à reconstruire.
wp_cache_flush();
delete_option( 'rewrite_rules' );
if ( class_exists( '\Elementor\Plugin' ) ) {
	\Elementor\Plugin::$instance->files_manager->clear_cache();
}
do_action( 'wpfc_clear_all_cache', true );

echo "Terminé. Anciennes valeurs sauvegardées dans $backup\n";
