<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface d'administration : tableau de bord, demandes, édition de la proforma, réglages.
 */
class CIFEB_PF_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_cifeb_pf_generate', array( __CLASS__, 'ajax_generate' ) );
		add_action( 'wp_ajax_cifeb_pf_send', array( __CLASS__, 'ajax_send' ) );
		add_action( 'admin_post_cifeb_pf_pdf', array( __CLASS__, 'stream_pdf' ) );
		add_action( 'admin_post_cifeb_pf_delete', array( __CLASS__, 'delete_request' ) );
		add_action( 'admin_post_cifeb_pf_save_settings', array( __CLASS__, 'save_settings' ) );
	}

	/* =========================================================
	 * Menus & assets
	 * ======================================================= */

	public static function menu() {
		$pending = CIFEB_PF_DB::counts()['pending'];
		$bubble  = $pending ? ' <span class="awaiting-mod">' . (int) $pending . '</span>' : '';
		add_menu_page( 'Proforma CIFEB', 'Proforma CIFEB' . $bubble, self::CAP, 'cifeb-pf', array( __CLASS__, 'page_dashboard' ), 'dashicons-media-spreadsheet', 26 );
		add_submenu_page( 'cifeb-pf', 'Tableau de bord', 'Tableau de bord', self::CAP, 'cifeb-pf', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'cifeb-pf', 'Demandes de proforma', 'Demandes' . $bubble, self::CAP, 'cifeb-pf-requests', array( __CLASS__, 'page_requests' ) );
		add_submenu_page( 'cifeb-pf', 'Réglages Proforma', 'Réglages', self::CAP, 'cifeb-pf-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'cifeb-pf' ) ) {
			return;
		}
		wp_enqueue_style( 'cifeb-pf-admin', CIFEB_PF_URL . 'assets/admin.css', array(), CIFEB_PF_VERSION );
		wp_enqueue_script( 'cifeb-pf-admin', CIFEB_PF_URL . 'assets/admin.js', array(), CIFEB_PF_VERSION, true );
		wp_localize_script(
			'cifeb-pf-admin',
			'CIFEB_PF',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'cifeb_pf' ),
			)
		);
	}

	private static function check() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
	}

	private static function pdf_url( $id, $download = false ) {
		return add_query_arg(
			array(
				'action'   => 'cifeb_pf_pdf',
				'id'       => (int) $id,
				'dl'       => $download ? 1 : 0,
				't'        => time(),
				'_wpnonce' => wp_create_nonce( 'cifeb_pf_pdf_' . (int) $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	private static function badge( $status ) {
		$labels = CIFEB_PF_DB::statuses();
		$label  = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
		return '<span class="cifeb-badge cifeb-badge-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/* =========================================================
	 * Tableau de bord
	 * ======================================================= */

	public static function page_dashboard() {
		self::check();
		$range = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
		$range = in_array( $range, array( 7, 30, 90 ), true ) ? $range : 30;
		$c     = CIFEB_PF_DB::counts();
		$rate  = $c['all'] ? round( $c['sent'] / $c['all'] * 100 ) : 0;
		$late  = CIFEB_PF_DB::pending_older_than( 3 );
		$days  = CIFEB_PF_DB::per_day( $range );
		$mons  = CIFEB_PF_DB::per_month( 6 );
		$top   = CIFEB_PF_DB::top_themes( 6 );
		$recent = CIFEB_PF_DB::query( array( 'per_page' => 6 ) )['rows'];
		$month_names = array( '01' => 'janv.', '02' => 'févr.', '03' => 'mars', '04' => 'avr.', '05' => 'mai', '06' => 'juin', '07' => 'juil.', '08' => 'août', '09' => 'sept.', '10' => 'oct.', '11' => 'nov.', '12' => 'déc.' );
		?>
		<div class="wrap cifeb-wrap">
			<h1 class="wp-heading-inline">Proforma CIFEB – Tableau de bord</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-pf-requests' ) ); ?>" class="page-title-action">Voir les demandes</a>
			<hr class="wp-header-end">

			<?php if ( $late ) : ?>
				<div class="notice notice-warning"><p><strong><?php echo (int) $late; ?> demande(s)</strong> en attente depuis plus de 3 jours.
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-pf-requests&status=pending' ) ); ?>">Les traiter</a></p></div>
			<?php endif; ?>

			<div class="cifeb-kpis">
				<div class="cifeb-kpi"><span class="n"><?php echo (int) $c['all']; ?></span><span class="l">Demandes reçues</span></div>
				<div class="cifeb-kpi k-pending"><span class="n"><?php echo (int) $c['pending']; ?></span><span class="l">En attente</span></div>
				<div class="cifeb-kpi k-generated"><span class="n"><?php echo (int) $c['generated']; ?></span><span class="l">Proforma générée (non envoyée)</span></div>
				<div class="cifeb-kpi k-sent"><span class="n"><?php echo (int) $c['sent']; ?></span><span class="l">Proforma envoyée par mail</span></div>
				<div class="cifeb-kpi"><span class="n"><?php echo (int) $rate; ?>&nbsp;%</span><span class="l">Taux de traitement</span></div>
				<div class="cifeb-kpi"><span class="n small"><?php echo esc_html( CIFEB_PF_PDF::money( CIFEB_PF_DB::sent_total() ) ); ?></span><span class="l">Montant proformas envoyées (<?php echo esc_html( CIFEB_PF_Settings::get( 'currency' ) ); ?>)</span></div>
			</div>

			<div class="cifeb-grid">
				<div class="cifeb-card cifeb-span2">
					<div class="cifeb-card-head">
						<h2>Évolution des demandes</h2>
						<span class="cifeb-range">
							<?php foreach ( array( 7, 30, 90 ) as $r ) : ?>
								<a class="<?php echo $r === $range ? 'on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-pf&range=' . $r ) ); ?>"><?php echo (int) $r; ?> j</a>
							<?php endforeach; ?>
						</span>
					</div>
					<?php
					$series = array();
					foreach ( $days as $d => $v ) {
						$series[] = array( gmdate( 'd/m', strtotime( $d ) ), $v['total'], $v['sent'] );
					}
					echo self::bar_chart( $series, $range > 30 ? 9 : ( $range > 7 ? 5 : 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
					<div class="cifeb-legend"><span><i class="lg-total"></i>Demandes reçues</span><span><i class="lg-sent"></i>dont proforma envoyée</span></div>
				</div>

				<div class="cifeb-card">
					<h2>Répartition par statut</h2>
					<?php echo self::donut( $c ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-card">
					<h2>6 derniers mois</h2>
					<?php
					$ms = array();
					foreach ( $mons as $m => $v ) {
						$ms[] = array( $month_names[ substr( $m, 5, 2 ) ], $v['total'], $v['sent'] );
					}
					echo self::bar_chart( $ms, 1, 260 ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
				</div>

				<div class="cifeb-card">
					<h2>Thèmes les plus demandés</h2>
					<?php if ( ! $top ) : ?>
						<p class="cifeb-empty">Aucune donnée pour le moment.</p>
					<?php else : ?>
						<?php $max = max( 1, (int) $top[0]->c ); ?>
						<ul class="cifeb-hbars">
							<?php foreach ( $top as $t ) : ?>
								<li><span class="lab" title="<?php echo esc_attr( $t->theme ); ?>"><?php echo esc_html( $t->theme ); ?></span>
									<span class="bar"><i style="width:<?php echo (int) round( $t->c / $max * 100 ); ?>%"></i></span>
									<b><?php echo (int) $t->c; ?></b></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>

				<div class="cifeb-card cifeb-span2">
					<h2>Dernières demandes</h2>
					<?php if ( ! $recent ) : ?>
						<p class="cifeb-empty">Aucune demande reçue pour le moment.</p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th>Date</th><th>Entreprise</th><th>Thème</th><th>Statut</th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $recent as $r ) : ?>
								<tr>
									<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
									<td><strong><?php echo esc_html( $r->company ); ?></strong><br><small><?php echo esc_html( $r->email ); ?></small></td>
									<td><?php echo esc_html( $r->theme ); ?></td>
									<td><?php echo self::badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
									<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-pf-requests&action=proforma&id=' . (int) $r->id ) ); ?>">Ouvrir</a></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/** Histogramme SVG : série = [ [label, total, envoyées], ... ]. */
	private static function bar_chart( $series, $label_every = 1, $h = 240 ) {
		$w   = 720;
		$pl  = 34;
		$pb  = 26;
		$pt  = 10;
		$max = 1;
		foreach ( $series as $s ) {
			$max = max( $max, $s[1] );
		}
		$step = max( 1, (int) ceil( $max / 4 ) );
		$max  = $step * 4;
		$n    = count( $series );
		$slot = ( $w - $pl - 8 ) / max( 1, $n );
		$bw   = max( 3, min( 38, $slot * 0.62 ) );
		$ch   = $h - $pb - $pt;
		$o    = '<svg class="cifeb-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Histogramme des demandes">';
		for ( $i = 0; $i <= 4; $i++ ) {
			$v  = $step * $i;
			$y  = $pt + $ch - ( $v / $max * $ch );
			$o .= '<line x1="' . $pl . '" x2="' . ( $w - 4 ) . '" y1="' . $y . '" y2="' . $y . '" class="grid"/>';
			$o .= '<text x="' . ( $pl - 6 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end" class="axis">' . $v . '</text>';
		}
		foreach ( $series as $i => $s ) {
			$x  = $pl + $slot * $i + ( $slot - $bw ) / 2;
			$ht = $s[1] / $max * $ch;
			$hs = $s[2] / $max * $ch;
			$o .= '<g><title>' . esc_html( $s[0] . ' : ' . $s[1] . ' demande(s), ' . $s[2] . ' envoyée(s)' ) . '</title>';
			if ( $s[1] > 0 ) {
				$o .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pt + $ch - $ht, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $ht, 1 ) . '" rx="2" class="b-total"/>';
			}
			if ( $s[2] > 0 ) {
				$o .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pt + $ch - $hs, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $hs, 1 ) . '" rx="2" class="b-sent"/>';
			}
			$o .= '</g>';
			if ( 0 === $i % $label_every || $i === $n - 1 && 1 === $label_every ) {
				$o .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle" class="axis">' . esc_html( $s[0] ) . '</text>';
			}
		}
		return $o . '</svg>';
	}

	private static function donut( $c ) {
		$parts = array(
			'pending'   => array( 'En attente', $c['pending'], '#f59e0b' ),
			'generated' => array( 'Proforma générée', $c['generated'], '#1b3f94' ),
			'sent'      => array( 'Envoyée', $c['sent'], '#16a34a' ),
		);
		$total = max( 0, $c['all'] );
		$r     = 70;
		$circ  = 2 * M_PI * $r;
		$o     = '<div class="cifeb-donut-wrap"><svg viewBox="0 0 200 200" class="cifeb-donut" role="img" aria-label="Répartition par statut">';
		$o    .= '<circle cx="100" cy="100" r="' . $r . '" fill="none" stroke="#eef1f6" stroke-width="26"/>';
		$off   = 0;
		if ( $total ) {
			foreach ( $parts as $p ) {
				if ( ! $p[1] ) {
					continue;
				}
				$len = $p[1] / $total * $circ;
				$o  .= '<circle cx="100" cy="100" r="' . $r . '" fill="none" stroke="' . $p[2] . '" stroke-width="26" stroke-dasharray="' . round( $len, 2 ) . ' ' . round( $circ - $len, 2 ) . '" stroke-dashoffset="' . round( -$off, 2 ) . '" transform="rotate(-90 100 100)"><title>' . esc_html( $p[0] . ' : ' . $p[1] ) . '</title></circle>';
				$off += $len;
			}
		}
		$o .= '<text x="100" y="104" text-anchor="middle" class="donut-n">' . (int) $total . '</text><text x="100" y="124" text-anchor="middle" class="axis">demandes</text></svg><ul class="cifeb-donut-leg">';
		foreach ( $parts as $p ) {
			$pc = $total ? round( $p[1] / $total * 100 ) : 0;
			$o .= '<li><i style="background:' . $p[2] . '"></i>' . esc_html( $p[0] ) . ' <b>' . (int) $p[1] . '</b> <small>(' . $pc . '%)</small></li>';
		}
		return $o . '</ul></div>';
	}

	/* =========================================================
	 * Liste des demandes
	 * ======================================================= */

	public static function page_requests() {
		self::check();
		if ( isset( $_GET['action'], $_GET['id'] ) && 'proforma' === $_GET['action'] ) {
			self::page_proforma( absint( $_GET['id'] ) );
			return;
		}

		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per    = 20;
		$res    = CIFEB_PF_DB::query( array( 'status' => $status, 'search' => $search, 'paged' => $paged, 'per_page' => $per ) );
		$counts = CIFEB_PF_DB::counts();
		$pages  = (int) ceil( $res['total'] / $per );
		$base   = admin_url( 'admin.php?page=cifeb-pf-requests' );
		?>
		<div class="wrap cifeb-wrap">
			<h1 class="wp-heading-inline">Demandes de proforma</h1>
			<hr class="wp-header-end">
			<?php self::notices(); ?>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo '' === $status ? 'current' : ''; ?>">Toutes <span class="count">(<?php echo (int) $counts['all']; ?>)</span></a> |</li>
				<?php
				$i = 0;
				foreach ( CIFEB_PF_DB::statuses() as $k => $label ) :
					$i++;
					?>
					<li><a href="<?php echo esc_url( add_query_arg( 'status', $k, $base ) ); ?>" class="<?php echo $status === $k ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $counts[ $k ]; ?>)</span></a><?php echo $i < 3 ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>
			<form method="get" class="search-box">
				<input type="hidden" name="page" value="cifeb-pf-requests">
				<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Entreprise, e-mail, thème…">
				<button class="button">Rechercher</button>
			</form>

			<table class="wp-list-table widefat fixed striped cifeb-table">
				<thead><tr>
					<th style="width:46px">N°</th><th style="width:110px">Date</th><th>Entreprise</th><th>Thème de formation</th>
					<th style="width:70px">Particip.</th><th style="width:130px">Statut</th><th style="width:120px">N° proforma</th><th style="width:300px">Actions</th>
				</tr></thead>
				<tbody>
				<?php if ( ! $res['rows'] ) : ?>
					<tr><td colspan="8" class="cifeb-empty">Aucune demande trouvée.</td></tr>
				<?php endif; ?>
				<?php foreach ( $res['rows'] as $r ) : ?>
					<tr>
						<td><?php echo (int) $r->id; ?></td>
						<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
						<td><strong><?php echo esc_html( $r->company ); ?></strong><?php echo $r->last_name ? '<br>' . esc_html( trim( $r->first_name . ' ' . $r->last_name ) ) : ''; ?><br><a href="mailto:<?php echo esc_attr( $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a></td>
						<td><?php echo esc_html( $r->theme ); ?><?php echo $r->location || $r->period ? '<br><small>' . esc_html( trim( $r->location . ( $r->location && $r->period ? ' · ' : '' ) . $r->period ) ) . '</small>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><?php echo $r->participants ? (int) $r->participants : '—'; ?></td>
						<td><?php echo self::badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<?php if ( $r->sent_at ) : ?><br><small>le <?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->sent_at ) ); ?></small><?php endif; ?></td>
						<td><?php echo $r->proforma_number ? esc_html( $r->proforma_number ) : '—'; ?></td>
						<td class="cifeb-actions">
							<a class="button button-primary" href="<?php echo esc_url( add_query_arg( array( 'action' => 'proforma', 'id' => $r->id ), $base ) ); ?>"><?php echo 'pending' === $r->status ? 'Faire la proforma' : 'Modifier la proforma'; ?></a>
							<?php if ( $r->pdf_file ) : ?>
								<button type="button" class="button cifeb-preview-btn" data-url="<?php echo esc_url( self::pdf_url( $r->id ) ); ?>" data-dl="<?php echo esc_url( self::pdf_url( $r->id, true ) ); ?>" data-title="<?php echo esc_attr( $r->proforma_number ); ?>">Aperçu</button>
							<?php endif; ?>
							<a class="button button-link-delete" onclick="return confirm('Supprimer définitivement cette demande ?');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cifeb_pf_delete&id=' . (int) $r->id ), 'cifeb_pf_delete_' . (int) $r->id ) ); ?>">Supprimer</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', $base ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $pages,
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php self::modals( false ); ?>
		<?php
	}

	private static function notices() {
		$map = array(
			'deleted' => array( 'success', 'Demande supprimée.' ),
			'saved'   => array( 'success', 'Réglages enregistrés.' ),
		);
		if ( isset( $_GET['msg'], $map[ $_GET['msg'] ] ) ) {
			$m = $map[ $_GET['msg'] ];
			echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . esc_html( $m[1] ) . '</p></div>';
		}
	}

	/* =========================================================
	 * Page « Faire la proforma »
	 * ======================================================= */

	private static function default_data( $req ) {
		if ( $req->proforma_data ) {
			$saved = json_decode( $req->proforma_data, true );
			if ( is_array( $saved ) ) {
				return $saved;
			}
		}
		$cl = CIFEB_PF_DB::get_client( $req->email, $req->company );
		$cl = is_array( $cl ) ? $cl : array();
		$g  = function ( $k, $default = '' ) use ( $cl ) {
			return isset( $cl[ $k ] ) && '' !== $cl[ $k ] ? $cl[ $k ] : $default;
		};
		return array(
			'from_client'   => (bool) $cl,
			'mode'          => $g( 'mode', CIFEB_PF_Settings::get( 'mode_default' ) ),
			'number'        => '',
			'date'          => gmdate( 'Y-m-d', current_time( 'timestamp' ) ),
			'client_code'   => $g( 'client_code' ),
			'billed_to'     => $req->invoice_to ? $req->invoice_to : $g( 'billed_to', $req->company ),
			'location'      => $req->location,
			'period'        => $req->period,
			'delivered_to'  => $g( 'delivered_to', $req->company ),
			'requested_by'  => $g( 'requested_by', trim( $req->first_name . ' ' . $req->last_name ) ),
			'order_no'      => '',
			'contacts'      => $g( 'contacts', $req->email ),
			'client_ref'    => $g( 'client_ref', $req->company ),
			'payment_terms' => $g( 'payment_terms' ),
			'lines'         => array(
				array(
					'qty'         => $req->participants ? (int) $req->participants : 1,
					'participant' => '',
					'theme'       => $req->theme,
					'pu'          => 0,
				),
			),
			'discount'      => 0,
			'discount_type' => 'amount',
		);
	}

	private static function sanitize_data( $post, $req ) {
		$t   = function ( $k ) use ( $post ) {
			return isset( $post[ $k ] ) ? sanitize_text_field( wp_unslash( $post[ $k ] ) ) : '';
		};
		$ta  = function ( $k ) use ( $post ) {
			return isset( $post[ $k ] ) ? sanitize_textarea_field( wp_unslash( $post[ $k ] ) ) : '';
		};
		$num = function ( $v ) {
			$v = str_replace( array( ' ', "\xC2\xA0" ), '', (string) $v );
			$v = str_replace( ',', '.', $v );
			return is_numeric( $v ) ? max( 0, (float) $v ) : 0;
		};
		$lines = array();
		if ( isset( $post['lines'] ) && is_array( $post['lines'] ) ) {
			foreach ( $post['lines'] as $l ) {
				if ( ! is_array( $l ) ) {
					continue;
				}
				$l   = wp_unslash( $l );
				$row = array(
					'qty'         => isset( $l['qty'] ) ? (int) $num( $l['qty'] ) : 0,
					'participant' => isset( $l['participant'] ) ? sanitize_textarea_field( $l['participant'] ) : '',
					'theme'       => isset( $l['theme'] ) ? sanitize_text_field( $l['theme'] ) : '',
					'pu'          => isset( $l['pu'] ) ? $num( $l['pu'] ) : 0,
				);
				if ( '' === $row['theme'] && '' === $row['participant'] && ! $row['pu'] ) {
					continue;
				}
				$lines[] = $row;
			}
		}
		$date = $t( 'date' );
		return array(
			'mode'          => $t( 'mode' ),
			'number'        => $t( 'number' ),
			'date'          => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : gmdate( 'Y-m-d', current_time( 'timestamp' ) ),
			'client_code'   => $t( 'client_code' ),
			'billed_to'     => $ta( 'billed_to' ),
			'delivered_to'  => $ta( 'delivered_to' ),
			'requested_by'  => $t( 'requested_by' ),
			'order_no'      => $t( 'order_no' ),
			'location'      => $t( 'location' ),
			'period'        => $t( 'period' ),
			'contacts'      => $ta( 'contacts' ),
			'client_ref'    => $t( 'client_ref' ),
			'payment_terms' => $t( 'payment_terms' ),
			'lines'         => $lines,
			'discount'      => isset( $post['discount'] ) ? $num( wp_unslash( $post['discount'] ) ) : 0,
			'discount_type' => ( isset( $post['discount_type'] ) && 'percent' === $post['discount_type'] ) ? 'percent' : 'amount',
		);
	}

	private static function mail_defaults( $req, $data ) {
		$s = CIFEB_PF_Settings::all();
		return array(
			'to'      => $req->email,
			'cc'      => $s['mail_cc'],
			'subject' => CIFEB_PF_Mailer::replace_vars( $s['mail_subject'], $req, $data ),
			'body'    => CIFEB_PF_Mailer::replace_vars( $s['mail_body'], $req, $data ),
		);
	}

	private static function page_proforma( $id ) {
		$req = CIFEB_PF_DB::get( $id );
		if ( ! $req ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>Demande introuvable.</p></div></div>';
			return;
		}
		$d       = self::default_data( $req );
		$has_pdf = (bool) CIFEB_PF_PDF::path( $req );
		$cur     = CIFEB_PF_Settings::get( 'currency' );
		$mail    = $has_pdf ? self::mail_defaults( $req, $d ) : array();
		?>
		<div class="wrap cifeb-wrap">
			<h1 class="wp-heading-inline">Faire la proforma – demande n°<?php echo (int) $req->id; ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-pf-requests' ) ); ?>" class="page-title-action">← Retour aux demandes</a>
			<hr class="wp-header-end">

			<div class="cifeb-reqbox">
				<div><span>Nom &amp; prénom</span><b><?php echo esc_html( trim( $req->first_name . ' ' . $req->last_name ) ); ?></b></div>
				<div><span>Entreprise</span><b><?php echo esc_html( $req->company ); ?></b></div>
				<div><span>E-mail</span><b><?php echo esc_html( $req->email ); ?></b></div>
				<div><span>Thème demandé</span><b><?php echo esc_html( $req->theme ); ?></b></div>
				<div><span>Lieu</span><b><?php echo esc_html( $req->location ); ?></b></div>
				<div><span>Période</span><b><?php echo esc_html( $req->period ); ?></b></div>
				<div><span>Facture adressée à</span><b><?php echo esc_html( $req->invoice_to ); ?></b></div>
				<div><span>Participants</span><b><?php echo $req->participants ? (int) $req->participants : 'non précisé'; ?></b></div>
				<div><span>Statut</span><b id="cifeb-status"><?php echo self::badge( $req->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></b></div>
			</div>

			<?php if ( ! empty( $d['from_client'] ) && ! $req->proforma_data ) : ?>
				<div class="notice notice-info inline"><p>Client déjà connu : les informations enregistrées lors de sa précédente proforma ont été reprises (code client, adresses, contacts…). Vous pouvez les modifier.</p></div>
			<?php endif; ?>

			<form id="cifeb-pf-form" data-id="<?php echo (int) $req->id; ?>" data-has-pdf="<?php echo $has_pdf ? 1 : 0; ?>" data-pdf="<?php echo esc_url( $has_pdf ? self::pdf_url( $req->id ) : '' ); ?>" data-dl="<?php echo esc_url( $has_pdf ? self::pdf_url( $req->id, true ) : '' ); ?>" data-mail="<?php echo esc_attr( wp_json_encode( $mail ) ); ?>" autocomplete="off">
				<div class="cifeb-cols">
					<div class="cifeb-card">
						<h2>En-tête de la facture</h2>
						<table class="form-table cifeb-ft">
							<tr><th>Type de formation</th><td><input type="text" name="mode" value="<?php echo esc_attr( $d['mode'] ); ?>" class="regular-text" placeholder="Présentiel/Visio"></td></tr>
							<tr><th>Pro forma N°</th><td><input type="text" name="number" value="<?php echo esc_attr( $d['number'] ); ?>" class="regular-text" placeholder="Automatique (ex. PF-<?php echo esc_attr( gmdate( 'Y' ) ); ?>-0001)"></td></tr>
							<tr><th>Date de facturation</th><td><input type="date" name="date" value="<?php echo esc_attr( $d['date'] ); ?>"></td></tr>
							<tr><th>Code client</th><td><input type="text" name="client_code" value="<?php echo esc_attr( $d['client_code'] ); ?>" class="regular-text"><p class="description">Mémorisé avec la fiche client pour les prochaines demandes.</p></td></tr>
							<tr><th>Lieu de la formation</th><td><input type="text" name="location" value="<?php echo esc_attr( $d['location'] ?? '' ); ?>" class="regular-text"></td></tr>
							<tr><th>Période de formation</th><td><input type="text" name="period" value="<?php echo esc_attr( $d['period'] ?? '' ); ?>" class="regular-text"></td></tr>
							<tr><th>Facturé à</th><td><textarea name="billed_to" rows="3" class="large-text"><?php echo esc_textarea( $d['billed_to'] ); ?></textarea></td></tr>
							<tr><th>Livré à</th><td><textarea name="delivered_to" rows="3" class="large-text"><?php echo esc_textarea( $d['delivered_to'] ); ?></textarea></td></tr>
						</table>
					</div>
					<div class="cifeb-card">
						<h2>Informations du demandeur</h2>
						<table class="form-table cifeb-ft">
							<tr><th>Demandé par</th><td><input type="text" name="requested_by" value="<?php echo esc_attr( $d['requested_by'] ); ?>" class="regular-text"></td></tr>
							<tr><th>Votre commande N°</th><td><input type="text" name="order_no" value="<?php echo esc_attr( $d['order_no'] ); ?>" class="regular-text"></td></tr>
							<tr><th>E-mail &amp; contacts du demandeur</th><td><textarea name="contacts" rows="3" class="large-text"><?php echo esc_textarea( $d['contacts'] ); ?></textarea></td></tr>
							<tr><th>Client</th><td><input type="text" name="client_ref" value="<?php echo esc_attr( $d['client_ref'] ); ?>" class="regular-text"></td></tr>
							<tr><th>Conditions de paiement</th><td><input type="text" name="payment_terms" value="<?php echo esc_attr( $d['payment_terms'] ); ?>" class="regular-text" placeholder="Ex. 50 % à la commande, solde avant formation"></td></tr>
						</table>
					</div>
				</div>

				<div class="cifeb-card">
					<h2>Lignes de la facture</h2>
					<table class="widefat cifeb-lines">
						<thead><tr><th style="width:80px">Qté</th><th style="width:24%">Participant(s)</th><th>Thème de formation</th><th style="width:130px">P.U. (<?php echo esc_html( $cur ); ?>)</th><th style="width:130px">Montant</th><th style="width:40px"></th></tr></thead>
						<tbody id="cifeb-lines">
							<?php foreach ( $d['lines'] as $i => $l ) : ?>
								<?php self::line_row( $i, $l ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
					<template id="cifeb-line-tpl"><?php self::line_row( '__i__', array( 'qty' => 1, 'participant' => '', 'theme' => '', 'pu' => '' ) ); ?></template>
					<p><button type="button" class="button" id="cifeb-add-line">+ Ajouter une ligne</button></p>

					<div class="cifeb-totals">
						<div><span>Sous-total</span><b id="t-sub">0</b></div>
						<div><span>Réduction
							<input type="number" step="any" min="0" name="discount" value="<?php echo esc_attr( $d['discount'] ? $d['discount'] : '' ); ?>" placeholder="0">
							<select name="discount_type"><option value="amount" <?php selected( $d['discount_type'], 'amount' ); ?>><?php echo esc_html( $cur ); ?></option><option value="percent" <?php selected( $d['discount_type'], 'percent' ); ?>>%</option></select>
						</span><b id="t-disc">0</b></div>
						<div class="net"><span>Net à payer</span><b id="t-net">0</b> <?php echo esc_html( $cur ); ?></div>
					</div>
				</div>

				<div class="cifeb-bar">
					<button type="submit" class="button button-primary button-hero" id="cifeb-generate">Enregistrer et générer l’aperçu PDF</button>
					<button type="button" class="button button-hero" id="cifeb-reopen" <?php echo $has_pdf ? '' : 'style="display:none"'; ?>>Revoir l’aperçu</button>
					<button type="button" class="button button-hero cifeb-send-open" id="cifeb-send-open" <?php echo $has_pdf ? '' : 'style="display:none"'; ?>>✉ Envoyer par e-mail</button>
					<span class="cifeb-dirty" id="cifeb-dirty" style="display:none">Modifications non enregistrées : régénérez le PDF avant l’envoi.</span>
				</div>
			</form>
		</div>
		<?php self::modals( true ); ?>
		<?php
	}

	private static function line_row( $i, $l ) {
		?>
		<tr class="cifeb-line">
			<td><input type="number" min="0" step="1" name="lines[<?php echo esc_attr( $i ); ?>][qty]" value="<?php echo esc_attr( $l['qty'] ); ?>" class="l-qty"></td>
			<td><textarea rows="2" name="lines[<?php echo esc_attr( $i ); ?>][participant]" placeholder="Noms des participants"><?php echo esc_textarea( $l['participant'] ); ?></textarea></td>
			<td><textarea rows="2" name="lines[<?php echo esc_attr( $i ); ?>][theme]"><?php echo esc_textarea( $l['theme'] ); ?></textarea></td>
			<td><input type="number" min="0" step="any" name="lines[<?php echo esc_attr( $i ); ?>][pu]" value="<?php echo esc_attr( $l['pu'] ? $l['pu'] : '' ); ?>" class="l-pu" placeholder="0"></td>
			<td class="l-amount">0</td>
			<td><button type="button" class="button-link-delete cifeb-del-line" title="Supprimer la ligne">✕</button></td>
		</tr>
		<?php
	}

	/** Popups : aperçu PDF + (optionnel) e-mail. */
	private static function modals( $with_mail ) {
		?>
		<div class="cifeb-modal" id="cifeb-modal-preview" hidden>
			<div class="cifeb-dialog cifeb-dialog-lg" role="dialog" aria-modal="true" aria-labelledby="cifeb-prev-title">
				<div class="cifeb-dialog-head"><h2 id="cifeb-prev-title">Aperçu de la proforma</h2><button type="button" class="cifeb-x" data-close aria-label="Fermer">×</button></div>
				<iframe id="cifeb-prev-frame" title="Aperçu PDF"></iframe>
				<div class="cifeb-dialog-foot">
					<button type="button" class="button" data-close>Fermer</button>
					<a class="button" id="cifeb-prev-dl" href="#">Télécharger le PDF</a>
					<?php if ( $with_mail ) : ?><button type="button" class="button button-primary" id="cifeb-prev-next">Continuer : envoyer par e-mail →</button><?php endif; ?>
				</div>
			</div>
		</div>
		<?php if ( $with_mail ) : ?>
		<div class="cifeb-modal" id="cifeb-modal-mail" hidden>
			<div class="cifeb-dialog" role="dialog" aria-modal="true" aria-labelledby="cifeb-mail-title">
				<div class="cifeb-dialog-head"><h2 id="cifeb-mail-title">Envoyer la proforma par e-mail</h2><button type="button" class="cifeb-x" data-close aria-label="Fermer">×</button></div>
				<div class="cifeb-dialog-body">
					<p><label>Destinataire<br><input type="email" id="m-to" class="large-text"></label></p>
					<p><label>Copie (Cc) – facultatif<br><input type="text" id="m-cc" class="large-text" placeholder="adresse1@…, adresse2@…"></label></p>
					<p><label>Objet<br><input type="text" id="m-subject" class="large-text"></label></p>
					<p><label>Message (modifiable)<br><textarea id="m-body" rows="11" class="large-text"></textarea></label></p>
					<p class="description">📎 La facture proforma en PDF sera jointe automatiquement.</p>
					<div id="m-result" class="cifeb-result" hidden></div>
				</div>
				<div class="cifeb-dialog-foot">
					<button type="button" class="button" id="m-preview">Revoir le PDF</button>
					<button type="button" class="button" data-close>Annuler</button>
					<button type="button" class="button button-primary" id="m-send">Envoyer l’e-mail</button>
				</div>
			</div>
		</div>
		<?php endif; ?>
		<?php
	}

	/* =========================================================
	 * AJAX : générer / envoyer
	 * ======================================================= */

	public static function ajax_generate() {
		check_ajax_referer( 'cifeb_pf', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$req = CIFEB_PF_DB::get( $id );
		if ( ! $req ) {
			wp_send_json_error( array( 'message' => 'Demande introuvable.' ) );
		}
		$data = self::sanitize_data( $_POST, $req ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $data['lines'] ) {
			wp_send_json_error( array( 'message' => 'Ajoutez au moins une ligne à la facture.' ) );
		}
		$tot = CIFEB_PF_PDF::totals( $data );
		if ( $tot['net'] <= 0 ) {
			wp_send_json_error( array( 'message' => 'Le montant net à payer est nul : renseignez les prix unitaires.' ) );
		}
		if ( '' === $data['number'] ) {
			$data['number'] = $req->proforma_number ? $req->proforma_number : CIFEB_PF_DB::next_number();
		}
		if ( '' === $data['mode'] ) {
			$data['mode'] = CIFEB_PF_Settings::get( 'mode_default' );
		}

		try {
			$file = CIFEB_PF_PDF::save( $req, $data );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Erreur lors de la génération du PDF : ' . $e->getMessage() ) );
		}

		$status = 'sent' === $req->status ? 'sent' : 'generated';
		CIFEB_PF_DB::update(
			$id,
			array(
				'proforma_number' => $data['number'],
				'proforma_data'   => wp_json_encode( $data ),
				'pdf_file'        => $file,
				'total'           => $tot['net'],
				'status'          => $status,
				'generated_at'    => current_time( 'mysql' ),
			)
		);
		// Mémorisation de la fiche client pour les prochaines demandes.
		CIFEB_PF_DB::save_client(
			$req->email,
			$req->company,
			$data['client_code'],
			array(
				'mode'          => $data['mode'],
				'billed_to'     => $data['billed_to'],
				'delivered_to'  => $data['delivered_to'],
				'requested_by'  => $data['requested_by'],
				'contacts'      => $data['contacts'],
				'client_ref'    => $data['client_ref'],
				'payment_terms' => $data['payment_terms'],
			)
		);

		$req = CIFEB_PF_DB::get( $id );
		wp_send_json_success(
			array(
				'number'     => $data['number'],
				'preview'    => self::pdf_url( $id ),
				'download'   => self::pdf_url( $id, true ),
				'mail'       => self::mail_defaults( $req, $data ),
				'status'     => self::badge( $status ),
				'net_to_pay' => CIFEB_PF_PDF::money( $tot['net'] ),
			)
		);
	}

	public static function ajax_send() {
		check_ajax_referer( 'cifeb_pf', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$req  = CIFEB_PF_DB::get( $id );
		$path = $req ? CIFEB_PF_PDF::path( $req ) : '';
		if ( ! $path ) {
			wp_send_json_error( array( 'message' => 'Générez d’abord la proforma (PDF introuvable).' ) );
		}
		$to      = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
		$cc      = isset( $_POST['cc'] ) ? sanitize_text_field( wp_unslash( $_POST['cc'] ) ) : '';
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body    = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => 'Adresse e-mail du destinataire invalide.' ) );
		}
		if ( '' === $subject || '' === trim( $body ) ) {
			wp_send_json_error( array( 'message' => 'L’objet et le message sont obligatoires.' ) );
		}
		$res = CIFEB_PF_Mailer::send_proforma( $to, $cc, $subject, $body, $path, 'Proforma-' . $req->proforma_number . '.pdf' );
		if ( true !== $res ) {
			wp_send_json_error( array( 'message' => 'Échec de l’envoi : ' . $res ) );
		}
		CIFEB_PF_DB::update(
			$id,
			array(
				'status'     => 'sent',
				'sent_at'    => current_time( 'mysql' ),
				'sent_count' => (int) $req->sent_count + 1,
			)
		);
		wp_send_json_success(
			array(
				'message' => 'E-mail envoyé à ' . $to . ' avec la proforma en pièce jointe.',
				'status'  => self::badge( 'sent' ),
			)
		);
	}

	/* =========================================================
	 * Actions admin-post
	 * ======================================================= */

	public static function stream_pdf() {
		self::check();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cifeb_pf_pdf_' . $id );
		$req  = CIFEB_PF_DB::get( $id );
		$path = $req ? CIFEB_PF_PDF::path( $req ) : '';
		if ( ! $path ) {
			wp_die( 'PDF introuvable.', 404 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$disp = ! empty( $_GET['dl'] ) ? 'attachment' : 'inline';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . $disp . '; filename="Proforma-' . sanitize_file_name( $req->proforma_number ) . '.pdf"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path );
		exit;
	}

	public static function delete_request() {
		self::check();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cifeb_pf_delete_' . $id );
		CIFEB_PF_DB::delete( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-pf-requests&msg=deleted' ) );
		exit;
	}

	/* =========================================================
	 * Réglages
	 * ======================================================= */

	public static function page_settings() {
		self::check();
		$s = CIFEB_PF_Settings::all();
		$f = function ( $k, $label, $type = 'text', $desc = '' ) use ( $s ) {
			echo '<tr><th><label for="s-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'textarea' === $type ) {
				echo '<textarea id="s-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" rows="6" class="large-text">' . esc_textarea( $s[ $k ] ) . '</textarea>';
			} else {
				$val = 'password' === $type ? '' : $s[ $k ];
				echo '<input type="' . esc_attr( $type ) . '" id="s-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '" class="regular-text"' . ( 'password' === $type ? ' autocomplete="new-password" placeholder="' . ( $s[ $k ] ? '•••••• (inchangé)' : '' ) . '"' : '' ) . '>';
			}
			if ( $desc ) {
				echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
			}
			echo '</td></tr>';
		};
		?>
		<div class="wrap cifeb-wrap">
			<h1>Réglages Proforma</h1>
			<?php self::notices(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cifeb_pf_save_settings">
				<?php wp_nonce_field( 'cifeb_pf_settings' ); ?>

				<div class="cifeb-card"><h2>Texte de l’e-mail d’accompagnement</h2>
					<p class="description">Variables disponibles : <code>{entreprise}</code> <code>{theme}</code> <code>{numero}</code> <code>{montant}</code> <code>{date}</code>. Le texte reste modifiable à chaque envoi.</p>
					<table class="form-table"><?php
						$f( 'mail_subject', 'Objet par défaut' );
						$f( 'mail_body', 'Message par défaut', 'textarea' );
						$f( 'mail_from_name', 'Nom de l’expéditeur' );
						$f( 'mail_from_email', 'E-mail de l’expéditeur', 'email' );
						$f( 'mail_cc', 'Copie (Cc) par défaut', 'text', 'Adresses séparées par une virgule.' );
					?></table></div>

				<div class="cifeb-card"><h2>Notifications</h2>
					<table class="form-table">
						<tr><th>Nouvelle demande</th><td><label><input type="checkbox" name="notify_admin" value="1" <?php checked( $s['notify_admin'], '1' ); ?>> Prévenir par e-mail à chaque nouvelle demande</label></td></tr>
						<?php $f( 'notify_email', 'Adresse de notification', 'email' ); ?>
					</table></div>

				<div class="cifeb-card"><h2>Facture : informations bancaires et pied de page</h2>
					<table class="form-table"><?php
						$f( 'mode_default', 'Type de formation par défaut' );
						$f( 'currency', 'Devise' );
						$f( 'order_to', 'Ordre du chèque / virement' );
						$f( 'bank_bic', 'Code BIC' );
						$f( 'bank_code', 'Code banque' );
						$f( 'bank_guichet', 'Code guichet' );
						$f( 'bank_account', 'N° de compte' );
						$f( 'bank_rib', 'Clé RIB' );
						$f( 'bank_iban', 'IBAN' );
						$f( 'footer', 'Pied de page', 'textarea' );
					?></table></div>

				<div class="cifeb-card"><h2>Serveur d’envoi (SMTP) – facultatif</h2>
					<p class="description">Laissez l’hôte vide pour utiliser la fonction mail() du serveur. Sur un poste local (WAMP), un SMTP est généralement nécessaire.</p>
					<table class="form-table"><?php
						$f( 'smtp_host', 'Hôte SMTP' );
						$f( 'smtp_port', 'Port' );
						?>
						<tr><th><label for="s-smtp_secure">Chiffrement</label></th><td><select id="s-smtp_secure" name="smtp_secure">
							<?php foreach ( array( '' => 'Aucun', 'tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL' ) as $k => $l ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['smtp_secure'], $k ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?></select></td></tr>
						<?php
						$f( 'smtp_user', 'Utilisateur' );
						$f( 'smtp_pass', 'Mot de passe', 'password' );
					?></table></div>

				<?php submit_button( 'Enregistrer les réglages' ); ?>
			</form>
			<p class="description">Shortcode à placer sur une page : <code>[cifeb_proforma_form]</code></p>
		</div>
		<?php
	}

	public static function save_settings() {
		self::check();
		check_admin_referer( 'cifeb_pf_settings' );
		$old = CIFEB_PF_Settings::all();
		$new = $old;
		$txt = array( 'mail_subject', 'mail_from_name', 'mail_cc', 'mode_default', 'currency', 'order_to', 'bank_bic', 'bank_code', 'bank_guichet', 'bank_account', 'bank_rib', 'bank_iban', 'smtp_host', 'smtp_port', 'smtp_user' );
		foreach ( $txt as $k ) {
			$new[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		foreach ( array( 'mail_body', 'footer' ) as $k ) {
			$new[ $k ] = isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		foreach ( array( 'mail_from_email', 'notify_email' ) as $k ) {
			$new[ $k ] = isset( $_POST[ $k ] ) ? sanitize_email( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		$new['notify_admin'] = ! empty( $_POST['notify_admin'] ) ? '1' : '0';
		$sec                 = isset( $_POST['smtp_secure'] ) ? sanitize_key( $_POST['smtp_secure'] ) : '';
		$new['smtp_secure']  = in_array( $sec, array( 'tls', 'ssl' ), true ) ? $sec : '';
		if ( isset( $_POST['smtp_pass'] ) && '' !== $_POST['smtp_pass'] ) {
			$new['smtp_pass'] = wp_unslash( $_POST['smtp_pass'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		update_option( CIFEB_PF_Settings::OPTION, $new );
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-pf-settings&msg=saved' ) );
		exit;
	}
}
