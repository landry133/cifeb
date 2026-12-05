<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Accès base de données : table des demandes de proforma.
 * Statuts : pending (en attente), generated (proforma générée), sent (envoyée).
 */
class CIFEB_PF_DB {

	const VERSION = '1.2';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cifeb_requests';
	}

	public static function clients_table() {
		global $wpdb;
		return $wpdb->prefix . 'cifeb_clients';
	}

	/** Fiche client mémorisée (par e-mail, à défaut par nom d'entreprise). Retourne un tableau ou null. */
	public static function get_client( $email, $company = '' ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::clients_table() . ' WHERE email = %s', strtolower( $email ) ) );
		if ( ! $row && '' !== $company ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::clients_table() . ' WHERE company = %s ORDER BY updated_at DESC LIMIT 1', $company ) );
		}
		if ( ! $row ) {
			return null;
		}
		$profile                = json_decode( (string) $row->profile, true );
		$profile                = is_array( $profile ) ? $profile : array();
		$profile['client_code'] = $row->client_code;
		return $profile;
	}

	public static function save_client( $email, $company, $code, $profile ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO ' . self::clients_table() . ' (email, company, client_code, profile, updated_at) VALUES (%s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE company = VALUES(company), client_code = VALUES(client_code), profile = VALUES(profile), updated_at = VALUES(updated_at)',
				strtolower( $email ),
				$company,
				$code,
				wp_json_encode( $profile ),
				current_time( 'mysql' )
			)
		);
	}

	public static function statuses() {
		return array(
			'pending'   => 'En attente',
			'generated' => 'Proforma générée',
			'sent'      => 'Envoyée',
		);
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			last_name varchar(120) DEFAULT NULL,
			first_name varchar(120) DEFAULT NULL,
			company varchar(255) NOT NULL,
			email varchar(190) NOT NULL,
			theme varchar(255) NOT NULL,
			location varchar(255) DEFAULT NULL,
			period varchar(255) DEFAULT NULL,
			invoice_to varchar(255) DEFAULT NULL,
			participants int(10) unsigned DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			proforma_number varchar(40) DEFAULT NULL,
			proforma_data longtext,
			pdf_file varchar(255) DEFAULT NULL,
			total decimal(16,2) DEFAULT NULL,
			sent_count int(10) unsigned NOT NULL DEFAULT 0,
			ip varchar(64) DEFAULT NULL,
			created_at datetime NOT NULL,
			generated_at datetime DEFAULT NULL,
			sent_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};"
		);
		$ctable = self::clients_table();
		dbDelta(
			"CREATE TABLE {$ctable} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			company varchar(255) NOT NULL,
			client_code varchar(60) DEFAULT NULL,
			profile longtext,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY client_code (client_code)
		) {$charset};"
		);
		update_option( 'cifeb_pf_db_version', self::VERSION );
		if ( false === get_option( CIFEB_PF_Settings::OPTION ) ) {
			add_option( CIFEB_PF_Settings::OPTION, CIFEB_PF_Settings::defaults() );
		}
		self::storage_dir();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'cifeb_pf_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}

	/** Dossier de stockage des PDF (protégé contre l'accès direct). */
	public static function storage_dir() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'cifeb-proforma';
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

	public static function insert( $data ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'last_name'    => $data['last_name'],
				'first_name'   => $data['first_name'],
				'company'      => $data['company'],
				'location'     => $data['location'],
				'period'       => $data['period'],
				'invoice_to'   => $data['invoice_to'],
				'email'        => $data['email'],
				'theme'        => $data['theme'],
				'participants' => $data['participants'],
				'status'       => 'pending',
				'ip'           => isset( $data['ip'] ) ? $data['ip'] : null,
				'created_at'   => current_time( 'mysql' ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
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
			$path = self::storage_dir() . '/' . basename( $row->pdf_file );
			if ( file_exists( $path ) ) {
				@unlink( $path );
			}
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/** Liste paginée avec filtre statut et recherche. */
	public static function query( $args ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'per_page' => 20,
				'paged'    => 1,
			)
		);
		$where = array( '1=1' );
		$vals  = array();
		if ( $args['status'] && isset( self::statuses()[ $args['status'] ] ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( '' !== $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(company LIKE %s OR email LIKE %s OR theme LIKE %s OR proforma_number LIKE %s OR last_name LIKE %s OR first_name LIKE %s)';
			array_push( $vals, $like, $like, $like, $like, $like, $like );
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$sql_where}";
		$total     = (int) ( $vals ? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) ) : $wpdb->get_var( $count_sql ) );
		$offset    = max( 0, ( (int) $args['paged'] - 1 ) * (int) $args['per_page'] );
		$sql       = 'SELECT * FROM ' . self::table() . " WHERE {$sql_where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( (int) $args['per_page'], $offset ) ) ) );
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	public static function counts() {
		global $wpdb;
		$out = array(
			'all'       => 0,
			'pending'   => 0,
			'generated' => 0,
			'sent'      => 0,
		);
		foreach ( (array) $wpdb->get_results( 'SELECT status, COUNT(*) c FROM ' . self::table() . ' GROUP BY status' ) as $r ) {
			if ( isset( $out[ $r->status ] ) ) {
				$out[ $r->status ] = (int) $r->c;
			}
			$out['all'] += (int) $r->c;
		}
		return $out;
	}

	/** Nombre de demandes par jour sur les N derniers jours (clé Y-m-d). */
	public static function per_day( $days ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', current_time( 'timestamp' ) ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(created_at) d, COUNT(*) c, SUM(status = %s) s FROM ' . self::table() . ' WHERE created_at >= %s GROUP BY DATE(created_at)',
				'sent',
				$from . ' 00:00:00'
			),
			OBJECT_K
		);
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', strtotime( "-{$i} days", current_time( 'timestamp' ) ) );
			$out[ $d ] = array(
				'total' => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->c : 0,
				'sent'  => isset( $rows[ $d ] ) ? (int) $rows[ $d ]->s : 0,
			);
		}
		return $out;
	}

	public static function per_month( $months ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE_FORMAT(created_at, %s) m, COUNT(*) c, SUM(status = %s) s FROM ' . self::table() . ' WHERE created_at >= %s GROUP BY m',
				'%Y-%m',
				'sent',
				gmdate( 'Y-m-01', strtotime( '-' . ( $months - 1 ) . ' months', current_time( 'timestamp' ) ) ) . ' 00:00:00'
			),
			OBJECT_K
		);
		$out = array();
		for ( $i = $months - 1; $i >= 0; $i-- ) {
			$m         = gmdate( 'Y-m', strtotime( gmdate( 'Y-m-01', current_time( 'timestamp' ) ) . " -{$i} months" ) );
			$out[ $m ] = array(
				'total' => isset( $rows[ $m ] ) ? (int) $rows[ $m ]->c : 0,
				'sent'  => isset( $rows[ $m ] ) ? (int) $rows[ $m ]->s : 0,
			);
		}
		return $out;
	}

	public static function top_themes( $limit = 6 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT theme, COUNT(*) c FROM ' . self::table() . ' GROUP BY theme ORDER BY c DESC, theme ASC LIMIT %d', $limit ) );
	}

	public static function sent_total() {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(total),0) FROM ' . self::table() . ' WHERE status = %s', 'sent' ) );
	}

	public static function pending_older_than( $days ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s AND created_at < %s',
				'pending',
				gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days", current_time( 'timestamp' ) ) )
			)
		);
	}

	/** Numéro de proforma séquentiel : PF-2026-0001. */
	public static function next_number() {
		$year = gmdate( 'Y', current_time( 'timestamp' ) );
		$key  = 'cifeb_pf_counter_' . $year;
		$n    = (int) get_option( $key, 0 ) + 1;
		update_option( $key, $n, false );
		return sprintf( 'PF-%s-%04d', $year, $n );
	}
}
