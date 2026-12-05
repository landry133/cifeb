<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tableau de bord des inscriptions : indicateurs et graphiques.
 */
class CIFEB_INS_Dashboard {

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
		$range  = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
		$range  = in_array( $range, array( 7, 30, 90 ), true ) ? $range : 30;
		$c      = CIFEB_INS_DB::counts();
		$mail   = CIFEB_INS_DB::mail_counts();
		$rate   = $c['all'] ? round( $c['processed'] / $c['all'] * 100 ) : 0;
		$late   = CIFEB_INS_DB::new_older_than( 3 );
		$days   = CIFEB_INS_DB::per_day( $range );
		$months = CIFEB_INS_DB::per_month( 6 );
		$now    = current_time( 'timestamp' );
		$m0     = gmdate( 'Y-m-01 00:00:00', $now );
		$m1     = gmdate( 'Y-m-01 00:00:00', strtotime( '+1 month', strtotime( $m0 ) ) );
		$mp     = gmdate( 'Y-m-01 00:00:00', strtotime( '-1 month', strtotime( $m0 ) ) );
		$this_m = CIFEB_INS_DB::count_between( $m0, $m1 );
		$prev_m = CIFEB_INS_DB::count_between( $mp, $m0 );
		$trend  = $prev_m ? round( ( $this_m - $prev_m ) / $prev_m * 100 ) : null;
		$recent = CIFEB_INS_DB::query( array( 'per_page' => 6 ) )['rows'];
		$list   = admin_url( 'admin.php?page=cifeb-inscriptions-list' );
		$mnames = array( '01' => 'janv.', '02' => 'févr.', '03' => 'mars', '04' => 'avr.', '05' => 'mai', '06' => 'juin', '07' => 'juil.', '08' => 'août', '09' => 'sept.', '10' => 'oct.', '11' => 'nov.', '12' => 'déc.' );
		?>
		<div class="wrap cifeb-ins-wrap">
			<h1 class="wp-heading-inline">Inscriptions – Tableau de bord</h1>
			<a href="<?php echo esc_url( $list ); ?>" class="page-title-action">Voir toutes les inscriptions</a>
			<hr class="wp-header-end">

			<?php if ( $late ) : ?>
				<div class="notice notice-warning"><p><strong><?php echo (int) $late; ?> inscription(s)</strong> nouvelle(s) en attente de traitement depuis plus de 3 jours. <a href="<?php echo esc_url( add_query_arg( 'status', 'new', $list ) ); ?>">Les traiter</a></p></div>
			<?php endif; ?>
			<?php if ( $mail['failed'] ) : ?>
				<div class="notice notice-error"><p><strong><?php echo (int) $mail['failed']; ?> notification(s) e-mail non envoyée(s).</strong> Vérifiez le SMTP (Proforma CIFEB › Réglages) puis utilisez « Renvoyer la notification » dans le détail de l’inscription.</p></div>
			<?php endif; ?>

			<div class="cifeb-ins-kpis">
				<div class="cifeb-ins-kpi"><span class="n"><?php echo (int) $c['all']; ?></span><span class="l">Inscriptions reçues</span></div>
				<div class="cifeb-ins-kpi k-new"><span class="n"><?php echo (int) $c['new']; ?></span><span class="l">Nouvelles (à traiter)</span></div>
				<div class="cifeb-ins-kpi k-done"><span class="n"><?php echo (int) $c['processed']; ?></span><span class="l">Traitées</span></div>
				<div class="cifeb-ins-kpi"><span class="n"><?php echo (int) $rate; ?>&nbsp;%</span><span class="l">Taux de traitement</span></div>
				<div class="cifeb-ins-kpi"><span class="n"><?php echo (int) $this_m; ?></span><span class="l">Ce mois-ci
					<?php if ( null !== $trend ) : ?><em class="<?php echo $trend >= 0 ? 'up' : 'down'; ?>"><?php echo ( $trend >= 0 ? '▲ +' : '▼ ' ) . (int) $trend; ?>&nbsp;% vs mois précédent</em><?php endif; ?></span></div>
				<div class="cifeb-ins-kpi <?php echo $mail['failed'] ? 'k-bad' : 'k-done'; ?>"><span class="n"><?php echo (int) $mail['sent']; ?><small> / <?php echo (int) $c['all']; ?></small></span><span class="l">Notifications e-mail envoyées</span></div>
			</div>

			<div class="cifeb-ins-grid2">
				<div class="cifeb-ins-card cifeb-ins-span2">
					<div class="cifeb-ins-card-head">
						<h2>Évolution des inscriptions</h2>
						<span class="cifeb-ins-range">
							<?php foreach ( array( 7, 30, 90 ) as $r ) : ?>
								<a class="<?php echo $r === $range ? 'on' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-inscriptions&range=' . $r ) ); ?>"><?php echo (int) $r; ?> j</a>
							<?php endforeach; ?>
						</span>
					</div>
					<?php
					$series = array();
					foreach ( $days as $d => $v ) {
						$series[] = array( gmdate( 'd/m', strtotime( $d ) ), $v['total'], $v['done'] );
					}
					echo self::bar_chart( $series, $range > 30 ? 9 : ( $range > 7 ? 5 : 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
					<div class="cifeb-ins-legend"><span><i class="lg-total"></i>Inscriptions reçues</span><span><i class="lg-done"></i>dont traitées</span></div>
				</div>

				<div class="cifeb-ins-card">
					<h2>Répartition par statut</h2>
					<?php echo self::donut( $c ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-ins-card">
					<h2>6 derniers mois</h2>
					<?php
					$ms = array();
					foreach ( $months as $m => $v ) {
						$ms[] = array( $mnames[ substr( $m, 5, 2 ) ], $v['total'], $v['done'] );
					}
					echo self::bar_chart( $ms, 1, 260 ); // phpcs:ignore WordPress.Security.EscapeOutput
					?>
				</div>

				<div class="cifeb-ins-card">
					<h2>Formations les plus demandées</h2>
					<?php echo self::hbars( CIFEB_INS_DB::top( 'formation1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-ins-card">
					<h2>Institutions les plus actives</h2>
					<?php echo self::hbars( CIFEB_INS_DB::top( 'institution' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-ins-card">
					<h2>Modes de règlement choisis</h2>
					<?php echo self::hbars( CIFEB_INS_DB::top( 'payment_mode', 4 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-ins-card cifeb-ins-span2">
					<h2>Dernières inscriptions</h2>
					<?php if ( ! $recent ) : ?>
						<p class="cifeb-ins-empty">Aucune inscription reçue pour le moment.</p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th>Date</th><th>Institution</th><th>Participant</th><th>Formation</th><th>Statut</th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $recent as $r ) : ?>
								<tr>
									<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
									<td><strong><?php echo esc_html( $r->institution ); ?></strong></td>
									<td><?php echo esc_html( trim( $r->p_first_name . ' ' . $r->p_last_name ) ); ?></td>
									<td><?php echo esc_html( $r->formation1 ); ?></td>
									<td><span class="cifeb-ins-badge cifeb-ins-badge-<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( CIFEB_INS_DB::statuses()[ $r->status ] ?? $r->status ); ?></span></td>
									<td><a class="button button-small" href="<?php echo esc_url( $list ); ?>">Ouvrir</a></td>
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

	/** Histogramme SVG : série = [ [label, total, traitées], ... ]. */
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
		$o    = '<svg class="cifeb-ins-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Histogramme des inscriptions">';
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
			$o .= '<g><title>' . esc_html( $s[0] . ' : ' . $s[1] . ' inscription(s), ' . $s[2] . ' traitée(s)' ) . '</title>';
			if ( $s[1] > 0 ) {
				$o .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pt + $ch - $ht, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $ht, 1 ) . '" rx="2" class="b-total"/>';
			}
			if ( $s[2] > 0 ) {
				$o .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pt + $ch - $hs, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $hs, 1 ) . '" rx="2" class="b-done"/>';
			}
			$o .= '</g>';
			if ( 0 === $i % $label_every || ( $i === $n - 1 && 1 === $label_every ) ) {
				$o .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle" class="axis">' . esc_html( $s[0] ) . '</text>';
			}
		}
		return $o . '</svg>';
	}

	private static function donut( $c ) {
		$parts = array(
			'new'       => array( 'Nouvelles', $c['new'], '#f59e0b' ),
			'processed' => array( 'Traitées', $c['processed'], '#16a34a' ),
		);
		$total = max( 0, $c['all'] );
		$r     = 70;
		$circ  = 2 * M_PI * $r;
		$o     = '<div class="cifeb-ins-donut-wrap"><svg viewBox="0 0 200 200" class="cifeb-ins-donut" role="img" aria-label="Répartition par statut">';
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
		$o .= '<text x="100" y="104" text-anchor="middle" class="donut-n">' . (int) $total . '</text><text x="100" y="124" text-anchor="middle" class="axis">inscriptions</text></svg><ul class="cifeb-ins-donut-leg">';
		foreach ( $parts as $p ) {
			$pc = $total ? round( $p[1] / $total * 100 ) : 0;
			$o .= '<li><i style="background:' . $p[2] . '"></i>' . esc_html( $p[0] ) . ' <b>' . (int) $p[1] . '</b> <small>(' . $pc . '%)</small></li>';
		}
		return $o . '</ul></div>';
	}

	private static function hbars( $rows ) {
		if ( ! $rows ) {
			return '<p class="cifeb-ins-empty">Aucune donnée pour le moment.</p>';
		}
		$max = max( 1, (int) $rows[0]->c );
		$o   = '<ul class="cifeb-ins-hbars">';
		foreach ( $rows as $r ) {
			$o .= '<li><span class="lab" title="' . esc_attr( $r->label ) . '">' . esc_html( $r->label ) . '</span><span class="bar"><i style="width:' . (int) round( $r->c / $max * 100 ) . '%"></i></span><b>' . (int) $r->c . '</b></li>';
		}
		return $o . '</ul>';
	}
}
