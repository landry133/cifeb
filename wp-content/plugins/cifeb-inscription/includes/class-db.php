<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table des inscriptions + réglages. Statuts : new (nouvelle), processed (traitée).
 */
class CIFEB_INS_DB {

	const VERSION = '1.0';
	const OPTION  = 'cifeb_ins_settings';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cifeb_inscriptions';
	}

	public static function settings_defaults() {
		return array(
			'recipients'  => 'formation@cifeb.net, cifeb.commerciale@gmail.com, commercial@cifeb.net',
			'send_copy'   => '0',
		);
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::settings_defaults() );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cols = '';
		foreach ( CIFEB_INS_Schema::fields() as $key => $f ) {
			$cols .= ( 'textarea' === $f['type'] ) ? "{$key} text,\n" : "{$key} varchar(255) DEFAULT NULL,\n";
		}
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			{$cols}payment_mode varchar(255) DEFAULT NULL,
			terms_accepted tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'new',
			pdf_file varchar(255) DEFAULT NULL,
			mail_sent tinyint(1) NOT NULL DEFAULT 0,
			mail_error text,
			ip varchar(64) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at),
			KEY email (email)
		) {$charset};"
		);
		update_option( 'cifeb_ins_db_version', self::VERSION );
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::settings_defaults() );
		}
		self::storage_dir();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'cifeb_ins_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	/** Dossier de stockage des PDF, protégé contre l'accès direct. */
	public static function storage_dir() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'cifeb-inscriptions';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		}
		if ( ! file_exists( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' );
		}
		return $dir;
	}

	public static function statuses() {
		return array(
			'new'       => 'Nouvelle',
			'processed' => 'Traitée',
		);
	}

	public static function insert( $data, $payment_mode, $ip ) {
		global $wpdb;
		$row                   = $data;
		$row['payment_mode']   = $payment_mode;
		$row['terms_accepted'] = 1;
		$row['status']         = 'new';
		$row['ip']             = $ip;
		$row['created_at']     = current_time( 'mysql' );
		return $wpdb->insert( self::table(), $row ) ? (int) $wpdb->insert_id : 0;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	public static function update( $id, $fields ) {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( $row && $row->pdf_file ) {
			$p = self::storage_dir() . '/' . basename( $row->pdf_file );
			if ( file_exists( $p ) ) {
				@unlink( $p );
			}
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	public static function query( $args ) {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'status' => '', 'search' => '', 'per_page' => 20, 'paged' => 1 ) );
		$where = array( '1=1' );
		$vals  = array();
		if ( $args['status'] && isset( self::statuses()[ $args['status'] ] ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( '' !== $args['search'] ) {
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$or   = array();
			foreach ( array( 'institution', 'last_name', 'first_name', 'email', 'p_last_name', 'p_first_name', 'formation1' ) as $c ) {
				$or[]   = "{$c} LIKE %s";
				$vals[] = $like;
			}
			$where[] = '(' . implode( ' OR ', $or ) . ')';
		}
		$w      = implode( ' AND ', $where );
		$csql   = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$w}";
		$total  = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $csql, $vals ) ) : $wpdb->get_var( $csql ) );
		$offset = max( 0, ( (int) $args['paged'] - 1 ) * (int) $args['per_page'] );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE {$w} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( (int) $args['per_page'], $offset ) ) ) );
		return array( 'rows' => $rows, 'total' => $total );
	}

	/** Inscriptions par jour sur N jours : total + traitées. */
	public static function per_day( $days ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', current_time( 'timestamp' ) ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT DATE(created_at) d, COUNT(*) c, SUM(status = %s) s FROM ' . self::table() . ' WHERE created_at >= %s GROUP BY DATE(created_at)', 'processed', $from . ' 00:00:00' ),
			OBJECT_K
		);
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', strtotime( "-{$i} days", current_time( 'timestamp' ) ) );
			$out[ $d ] = array( 'total' => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->c : 0, 'done' => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->s : 0 );
		}
		return $out;
	}

	public static function per_month( $months ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE_FORMAT(created_at, %s) m, COUNT(*) c, SUM(status = %s) s FROM ' . self::table() . ' WHERE created_at >= %s GROUP BY m',
				'%Y-%m',
				'processed',
				gmdate( 'Y-m-01', strtotime( '-' . ( $months - 1 ) . ' months', current_time( 'timestamp' ) ) ) . ' 00:00:00'
			),
			OBJECT_K
		);
		$out = array();
		for ( $i = $months - 1; $i >= 0; $i-- ) {
			$m         = gmdate( 'Y-m', strtotime( gmdate( 'Y-m-01', current_time( 'timestamp' ) ) . " -{$i} months" ) );
			$out[ $m ] = array( 'total' => isset( $rows[ $m ] ) ? (int) $rows[ $m ]->c : 0, 'done' => isset( $rows[ $m ] ) ? (int) $rows[ $m ]->s : 0 );
		}
		return $out;
	}

	/** Valeurs les plus fréquentes d'une colonne autorisée. */
	public static function top( $column, $limit = 6 ) {
		global $wpdb;
		if ( ! in_array( $column, array( 'formation1', 'institution', 'payment_mode' ), true ) ) {
			return array();
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT {$column} AS label, COUNT(*) c FROM " . self::table() . " WHERE {$column} IS NOT NULL AND {$column} <> '' GROUP BY {$column} ORDER BY c DESC, label ASC LIMIT %d", $limit ) );
	}

	public static function mail_counts() {
		global $wpdb;
		return array(
			'sent'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE mail_sent = 1' ),
			'failed' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE mail_sent = 0' ),
		);
	}

	public static function count_between( $from, $to ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE created_at >= %s AND created_at < %s', $from, $to ) );
	}

	public static function new_older_than( $days ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s AND created_at < %s', 'new', gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days", current_time( 'timestamp' ) ) ) ) );
	}

	public static function counts() {
		global $wpdb;
		$out = array( 'all' => 0, 'new' => 0, 'processed' => 0 );
		foreach ( (array) $wpdb->get_results( 'SELECT status, COUNT(*) c FROM ' . self::table() . ' GROUP BY status' ) as $r ) {
			if ( isset( $out[ $r->status ] ) ) {
				$out[ $r->status ] = (int) $r->c;
			}
			$out['all'] += (int) $r->c;
		}
		return $out;
	}
}
