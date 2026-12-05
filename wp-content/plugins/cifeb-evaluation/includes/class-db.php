<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table des évaluations.
 */
class CIFEB_EVA_DB {

	const VERSION = '1.1';
	const OPTION  = 'cifeb_eva_settings';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cifeb_evaluations';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cols = '';
		foreach ( array_keys( CIFEB_EVA_Schema::criteria() ) as $k ) {
			$cols .= "{$k} tinyint(1) unsigned DEFAULT NULL,\n";
		}
		foreach ( array_keys( CIFEB_EVA_Schema::satisfaction() ) as $k ) {
			$cols .= "{$k} tinyint(1) unsigned DEFAULT NULL,\n";
		}
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			participant varchar(190) NOT NULL,
			email varchar(190) DEFAULT NULL,
			formation varchar(255) NOT NULL,
			date_from date DEFAULT NULL,
			date_to date DEFAULT NULL,
			trainers varchar(255) DEFAULT NULL,
			reasons varchar(255) DEFAULT NULL,
			{$cols}overall_score tinyint(2) unsigned DEFAULT NULL,
			overall_comment text,
			sat_comment text,
			mail_sent tinyint(1) NOT NULL DEFAULT 0,
			mail_error text,
			ip varchar(64) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY formation (formation(100)),
			KEY created_at (created_at)
		) {$charset};"
		);
		update_option( 'cifeb_eva_db_version', self::VERSION );
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::settings_defaults() );
		}
	}

	public static function settings_defaults() {
		return array(
			'notify'     => '1',
			'recipients' => 'formation@cifeb.net, cifeb.commerciale@gmail.com, commercial@cifeb.net',
			'low_alert'  => '5',
		);
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::settings_defaults() );
	}

	public static function update( $id, $fields ) {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'cifeb_eva_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function insert( $row ) {
		global $wpdb;
		$row['created_at'] = current_time( 'mysql' );
		return $wpdb->insert( self::table(), $row ) ? (int) $wpdb->insert_id : 0;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/** Conditions WHERE communes (formation, période, recherche). */
	private static function where( $args ) {
		global $wpdb;
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['formation'] ) ) {
			$where[] = 'formation = %s';
			$vals[]  = $args['formation'];
		}
		if ( ! empty( $args['days'] ) ) {
			$where[] = 'created_at >= %s';
			$vals[]  = gmdate( 'Y-m-d H:i:s', strtotime( '-' . (int) $args['days'] . ' days', current_time( 'timestamp' ) ) );
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(participant LIKE %s OR formation LIKE %s OR trainers LIKE %s OR email LIKE %s)';
			array_push( $vals, $like, $like, $like, $like );
		}
		return array( implode( ' AND ', $where ), $vals );
	}

	public static function query( $args ) {
		global $wpdb;
		$args = wp_parse_args( $args, array( 'per_page' => 20, 'paged' => 1 ) );
		list( $w, $vals ) = self::where( $args );
		$csql   = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$w}";
		$total  = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $csql, $vals ) ) : $wpdb->get_var( $csql ) );
		$offset = max( 0, ( (int) $args['paged'] - 1 ) * (int) $args['per_page'] );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE {$w} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( (int) $args['per_page'], $offset ) ) ) );
		return array( 'rows' => $rows, 'total' => $total );
	}

	/** Toutes les lignes correspondant aux filtres (pour statistiques / export). */
	public static function all( $args = array() ) {
		global $wpdb;
		list( $w, $vals ) = self::where( $args );
		$sql = 'SELECT * FROM ' . self::table() . " WHERE {$w} ORDER BY created_at ASC, id ASC";
		return $vals ? $wpdb->get_results( $wpdb->prepare( $sql, $vals ) ) : $wpdb->get_results( $sql );
	}

	public static function formations() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT formation FROM ' . self::table() . ' ORDER BY formation ASC' );
	}

	public static function total() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}
}
