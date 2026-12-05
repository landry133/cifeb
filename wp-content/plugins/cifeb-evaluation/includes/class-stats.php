<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calcul et affichage des statistiques d'évaluation.
 */
class CIFEB_EVA_Stats {

	private static function avg( $arr ) {
		$arr = array_filter( $arr, function ( $v ) {
			return null !== $v;
		} );
		return $arr ? array_sum( $arr ) / count( $arr ) : null;
	}

	private static function f( $n, $d = 1 ) {
		return null === $n ? '—' : number_format( (float) $n, $d, ',', ' ' );
	}

	private static function pct( $part, $total ) {
		return $total ? round( $part / $total * 100 ) : 0;
	}

	/** Statistiques agrégées à partir des lignes. */
	public static function compute( $rows ) {
		$crit  = CIFEB_EVA_Schema::criteria();
		$sat   = CIFEB_EVA_Schema::satisfaction();
		$n     = count( $rows );
		$out   = array(
			'n'            => $n,
			'overall'      => null,
			'crit_avg'     => array(),
			'crit_global'  => null,
			'crit_ok_rate' => 0,
			'sat_dist'     => array(),
			'sat_avg'      => array(),
			'overall_dist' => array_fill( 0, 11, 0 ),
			'bands'        => array( 'excellent' => 0, 'good' => 0, 'average' => 0, 'weak' => 0 ),
			'reasons'      => array_fill_keys( array_keys( CIFEB_EVA_Schema::reasons() ), 0 ),
			'monthly'      => array(),
			'formations'   => array(),
			'trainers'     => array(),
			'comments'     => array(),
			'reco'         => 0,
			'reco_full'    => 0,
			'expect_ok'    => 0,
		);
		if ( ! $n ) {
			return $out;
		}

		$scores   = array();
		$crit_vals = array_fill_keys( array_keys( $crit ), array() );
		$sat_vals  = array_fill_keys( array_keys( $sat ), array() );
		$ok = 0;
		$tot = 0;
		foreach ( array_keys( $sat ) as $k ) {
			$out['sat_dist'][ $k ] = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0 );
		}
		foreach ( $rows as $r ) {
			if ( null !== $r->overall_score ) {
				$s        = (int) $r->overall_score;
				$scores[] = $s;
				$out['overall_dist'][ $s ]++;
				if ( $s >= 9 ) {
					$out['bands']['excellent']++;
				} elseif ( $s >= 7 ) {
					$out['bands']['good']++;
				} elseif ( $s >= 5 ) {
					$out['bands']['average']++;
				} else {
					$out['bands']['weak']++;
				}
			}
			foreach ( $crit as $k => $l ) {
				if ( null !== $r->$k ) {
					$crit_vals[ $k ][] = (int) $r->$k;
					$tot++;
					if ( (int) $r->$k >= 3 ) {
						$ok++;
					}
				}
			}
			foreach ( $sat as $k => $l ) {
				if ( null !== $r->$k ) {
					$sat_vals[ $k ][] = (int) $r->$k;
					$out['sat_dist'][ $k ][ (int) $r->$k ]++;
				}
			}
			foreach ( explode( ',', (string) $r->reasons ) as $rs ) {
				if ( isset( $out['reasons'][ $rs ] ) ) {
					$out['reasons'][ $rs ]++;
				}
			}
		}
		$out['overall'] = self::avg( $scores );
		foreach ( $crit as $k => $l ) {
			$out['crit_avg'][ $k ] = self::avg( $crit_vals[ $k ] );
		}
		$out['crit_global']  = self::avg( $out['crit_avg'] );
		$out['crit_ok_rate'] = self::pct( $ok, $tot );
		foreach ( $sat as $k => $l ) {
			$out['sat_avg'][ $k ] = self::avg( $sat_vals[ $k ] );
		}
		$out['reco']      = self::pct( array_sum( array_slice( $out['sat_dist']['s4'], 2, 2, true ) ), $n );
		$out['reco_full'] = self::pct( $out['sat_dist']['s4'][4], $n );
		$out['expect_ok'] = self::pct( $out['sat_dist']['s1'][3] + $out['sat_dist']['s1'][4], $n );

		// Mensuel, par formation, par intervenant.
		$monthly = array();
		$forms   = array();
		$trs     = array();
		foreach ( $rows as $r ) {
			$m = substr( $r->created_at, 0, 7 );
			$monthly[ $m ]['n']        = ( $monthly[ $m ]['n'] ?? 0 ) + 1;
			$monthly[ $m ]['scores'][] = $r->overall_score;
			$cavg                      = self::avg( array_map( function ( $k ) use ( $r ) {
				return $r->$k;
			}, array_keys( $crit ) ) );
			$f                         = $r->formation;
			$forms[ $f ]['n']          = ( $forms[ $f ]['n'] ?? 0 ) + 1;
			$forms[ $f ]['scores'][]   = $r->overall_score;
			$forms[ $f ]['crit'][]     = $cavg;
			$forms[ $f ]['reco']       = ( $forms[ $f ]['reco'] ?? 0 ) + ( (int) $r->s4 >= 3 ? 1 : 0 );
			foreach ( preg_split( '/\s*(?:,|;|\/|\+|\bet\b)\s*/iu', (string) $r->trainers, -1, PREG_SPLIT_NO_EMPTY ) as $t ) {
				$t                      = trim( $t );
				$key                    = mb_strtolower( $t );
				$trs[ $key ]['name']    = $trs[ $key ]['name'] ?? $t;
				$trs[ $key ]['n']       = ( $trs[ $key ]['n'] ?? 0 ) + 1;
				$trs[ $key ]['scores'][] = $r->overall_score;
				$trs[ $key ]['anim'][]  = $r->r8;
			}
			if ( '' !== trim( (string) $r->overall_comment ) || '' !== trim( (string) $r->sat_comment ) ) {
				$out['comments'][] = $r;
			}
		}
		ksort( $monthly );
		foreach ( $monthly as $m => $v ) {
			$out['monthly'][ $m ] = array( 'n' => $v['n'], 'avg' => self::avg( $v['scores'] ) );
		}
		foreach ( $forms as $f => $v ) {
			$out['formations'][] = array( 'name' => $f, 'n' => $v['n'], 'overall' => self::avg( $v['scores'] ), 'crit' => self::avg( $v['crit'] ), 'reco' => self::pct( $v['reco'], $v['n'] ) );
		}
		usort( $out['formations'], function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		} );
		foreach ( $trs as $v ) {
			$out['trainers'][] = array( 'name' => $v['name'], 'n' => $v['n'], 'overall' => self::avg( $v['scores'] ), 'anim' => self::avg( $v['anim'] ) );
		}
		usort( $out['trainers'], function ( $a, $b ) {
			return $b['n'] <=> $a['n'];
		} );
		$out['comments'] = array_slice( array_reverse( $out['comments'] ), 0, 6 );
		return $out;
	}

	/* ---------- Page ---------- */

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
		$formation = isset( $_GET['formation'] ) ? sanitize_text_field( wp_unslash( $_GET['formation'] ) ) : '';
		$days      = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 0;
		$days      = in_array( $days, array( 0, 30, 90, 365 ), true ) ? $days : 0;
		$rows      = CIFEB_EVA_DB::all( array( 'formation' => $formation, 'days' => $days ) );
		$s         = self::compute( $rows );
		$list      = admin_url( 'admin.php?page=cifeb-evaluations-list' );
		$crit_s    = CIFEB_EVA_Schema::criteria_short();
		$sat_s     = CIFEB_EVA_Schema::satisfaction_short();
		$all       = CIFEB_EVA_DB::total();
		?>
		<div class="wrap cifeb-eva-wrap">
			<h1 class="wp-heading-inline">Évaluations à chaud – Statistiques</h1>
			<a href="<?php echo esc_url( $list ); ?>" class="page-title-action">Voir les réponses</a>
			<hr class="wp-header-end">

			<form method="get" class="cifeb-eva-filters">
				<input type="hidden" name="page" value="cifeb-evaluations">
				<label>Formation
					<select name="formation">
						<option value="">Toutes les formations</option>
						<?php foreach ( CIFEB_EVA_DB::formations() as $f ) : ?>
							<option value="<?php echo esc_attr( $f ); ?>" <?php selected( $formation, $f ); ?>><?php echo esc_html( $f ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label>Période
					<select name="days">
						<?php foreach ( array( 0 => 'Toute la période', 30 => '30 derniers jours', 90 => '90 derniers jours', 365 => '12 derniers mois' ) as $v => $l ) : ?>
							<option value="<?php echo (int) $v; ?>" <?php selected( $days, $v ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<button class="button button-primary">Filtrer</button>
				<?php if ( $formation || $days ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cifeb-evaluations' ) ); ?>">Réinitialiser</a><?php endif; ?>
			</form>

			<?php if ( ! $s['n'] ) : ?>
				<div class="cifeb-eva-card"><p class="cifeb-eva-empty"><?php echo $all ? 'Aucune évaluation pour ces filtres.' : 'Aucune évaluation reçue pour le moment. Le formulaire est disponible via le shortcode [cifeb_evaluation_form].'; ?></p></div>
			<?php else : ?>

			<div class="cifeb-eva-kpis">
				<div class="cifeb-eva-kpi"><span class="n"><?php echo (int) $s['n']; ?></span><span class="l">Évaluations reçues</span></div>
				<div class="cifeb-eva-kpi" style="border-left-color:<?php echo esc_attr( CIFEB_EVA_Schema::color_for( ( $s['overall'] ?? 0 ) * 0.4 ) ); ?>"><span class="n"><?php echo esc_html( self::f( $s['overall'] ) ); ?><small> / 10</small></span><span class="l">Note globale moyenne</span></div>
				<div class="cifeb-eva-kpi" style="border-left-color:<?php echo esc_attr( CIFEB_EVA_Schema::color_for( (float) $s['crit_global'] ) ); ?>"><span class="n"><?php echo esc_html( self::f( $s['crit_global'], 2 ) ); ?><small> / 4</small></span><span class="l">Moyenne des 9 critères</span></div>
				<div class="cifeb-eva-kpi"><span class="n"><?php echo (int) $s['crit_ok_rate']; ?>&nbsp;%</span><span class="l">Avis « satisfaisant » ou mieux (critères)</span></div>
				<div class="cifeb-eva-kpi"><span class="n"><?php echo (int) $s['expect_ok']; ?>&nbsp;%</span><span class="l">Attentes initiales satisfaites</span></div>
				<div class="cifeb-eva-kpi"><span class="n"><?php echo (int) $s['reco']; ?>&nbsp;%</span><span class="l">Recommanderaient la formation<em><?php echo (int) $s['reco_full']; ?> % « tout à fait »</em></span></div>
			</div>

			<div class="cifeb-eva-grid2">
				<div class="cifeb-eva-card cifeb-eva-span2">
					<h2>Moyenne par critère <small>(sur 4)</small></h2>
					<?php echo self::crit_bars( $s['crit_avg'], $crit_s ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php
					$sorted = $s['crit_avg'];
					arsort( $sorted );
					$top = array_slice( $sorted, 0, 3, true );
					asort( $sorted );
					$low = array_slice( $sorted, 0, 3, true );
					?>
					<div class="cifeb-eva-insight">
						<div><b class="good">Points forts</b>
							<ul><?php foreach ( $top as $k => $v ) : ?><li><?php echo esc_html( $crit_s[ $k ] ); ?> <em><?php echo esc_html( self::f( $v, 2 ) ); ?></em></li><?php endforeach; ?></ul></div>
						<div><b class="bad">À améliorer en priorité</b>
							<ul><?php foreach ( $low as $k => $v ) : ?><li><?php echo esc_html( $crit_s[ $k ] ); ?> <em><?php echo esc_html( self::f( $v, 2 ) ); ?></em></li><?php endforeach; ?></ul></div>
					</div>
				</div>

				<div class="cifeb-eva-card">
					<h2>Répartition des notes globales</h2>
					<?php echo self::score_chart( $s['overall_dist'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::bands( $s['bands'], $s['n'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-eva-card">
					<h2>Satisfaction globale</h2>
					<?php echo self::stacked( $s['sat_dist'], $sat_s, $s['n'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-eva-card">
					<h2>Raisons de suivi de la formation</h2>
					<?php echo self::reason_bars( $s['reasons'], $s['n'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>

				<div class="cifeb-eva-card">
					<h2>Évolution mensuelle</h2>
					<?php echo self::monthly_chart( $s['monthly'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="cifeb-eva-legend"><span><i class="lg-n"></i>Nombre d’évaluations</span><span><i class="lg-avg"></i>Note moyenne /10</span></div>
				</div>

				<div class="cifeb-eva-card cifeb-eva-span2">
					<h2>Résultats par formation</h2>
					<table class="widefat striped cifeb-eva-tbl">
						<thead><tr><th>Formation</th><th class="c">Éval.</th><th class="c">Note /10</th><th class="c">Critères /4</th><th class="c">Recommandation</th></tr></thead>
						<tbody>
						<?php foreach ( $s['formations'] as $f ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( add_query_arg( 'formation', rawurlencode( $f['name'] ), admin_url( 'admin.php?page=cifeb-evaluations' ) ) ); ?>"><?php echo esc_html( $f['name'] ); ?></a></td>
								<td class="c"><?php echo (int) $f['n']; ?></td>
								<td class="c"><?php echo self::pill( self::f( $f['overall'] ), (float) $f['overall'] * 0.4 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
								<td class="c"><?php echo self::pill( self::f( $f['crit'], 2 ), (float) $f['crit'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
								<td class="c"><?php echo (int) $f['reco']; ?> %</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="cifeb-eva-card cifeb-eva-span2">
					<h2>Évaluation des intervenants</h2>
					<table class="widefat striped cifeb-eva-tbl">
						<thead><tr><th>Intervenant</th><th class="c">Éval.</th><th class="c">Animation /4</th><th class="c">Note globale /10</th></tr></thead>
						<tbody>
						<?php foreach ( $s['trainers'] as $t ) : ?>
							<tr>
								<td><?php echo esc_html( $t['name'] ); ?></td>
								<td class="c"><?php echo (int) $t['n']; ?></td>
								<td class="c"><?php echo self::pill( self::f( $t['anim'], 2 ), (float) $t['anim'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
								<td class="c"><?php echo self::pill( self::f( $t['overall'] ), (float) $t['overall'] * 0.4 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="cifeb-eva-card cifeb-eva-span2">
					<h2>Derniers commentaires</h2>
					<?php if ( ! $s['comments'] ) : ?>
						<p class="cifeb-eva-empty">Aucun commentaire pour le moment.</p>
					<?php else : ?>
						<ul class="cifeb-eva-comments">
							<?php foreach ( $s['comments'] as $c ) : ?>
								<li>
									<div class="meta"><strong><?php echo esc_html( $c->participant ); ?></strong> – <?php echo esc_html( $c->formation ); ?> <span><?php echo esc_html( mysql2date( 'd/m/Y', $c->created_at ) ); ?></span> <?php echo null !== $c->overall_score ? self::pill( (int) $c->overall_score . '/10', $c->overall_score * 0.4 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
									<?php if ( '' !== trim( (string) $c->overall_comment ) ) : ?><p><?php echo esc_html( $c->overall_comment ); ?></p><?php endif; ?>
									<?php if ( '' !== trim( (string) $c->sat_comment ) ) : ?><p><?php echo esc_html( $c->sat_comment ); ?></p><?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- Composants graphiques ---------- */

	public static function pill( $text, $avg4 ) {
		return '<span class="cifeb-eva-pill" style="background:' . esc_attr( CIFEB_EVA_Schema::color_for( (float) $avg4 ) ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function crit_bars( $avgs, $labels ) {
		$o = '<ul class="cifeb-eva-hbars">';
		foreach ( $avgs as $k => $v ) {
			$w  = null === $v ? 0 : round( $v / 4 * 100 );
			$o .= '<li><span class="lab">' . esc_html( $labels[ $k ] ) . '</span><span class="bar"><i style="width:' . (int) $w . '%;background:' . esc_attr( CIFEB_EVA_Schema::color_for( (float) $v ) ) . '"></i></span><b>' . esc_html( self::f( $v, 2 ) ) . '</b></li>';
		}
		return $o . '</ul>';
	}

	private static function reason_bars( $reasons, $n ) {
		$labels = CIFEB_EVA_Schema::reasons();
		$o      = '<ul class="cifeb-eva-hbars cifeb-eva-hbars-blue">';
		foreach ( $reasons as $k => $c ) {
			$p  = self::pct( $c, $n );
			$o .= '<li><span class="lab" title="' . esc_attr( $labels[ $k ] ) . '">' . esc_html( $labels[ $k ] ) . '</span><span class="bar"><i style="width:' . (int) $p . '%"></i></span><b>' . (int) $p . '%</b></li>';
		}
		return $o . '</ul>';
	}

	private static function score_chart( $dist ) {
		$w   = 520;
		$h   = 200;
		$pl  = 28;
		$pb  = 24;
		$pt  = 10;
		$max = max( 1, max( $dist ) );
		$ch  = $h - $pb - $pt;
		$slot = ( $w - $pl - 4 ) / 11;
		$bw   = $slot * 0.66;
		$o = '<svg class="cifeb-eva-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Répartition des notes globales">';
		for ( $i = 0; $i <= 2; $i++ ) {
			$v  = round( $max / 2 * $i, 1 );
			$y  = $pt + $ch - ( $i / 2 * $ch );
			$o .= '<line x1="' . $pl . '" x2="' . ( $w - 4 ) . '" y1="' . $y . '" y2="' . $y . '" class="grid"/><text x="' . ( $pl - 5 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end" class="axis">' . ( floor( $v ) == $v ? (int) $v : $v ) . '</text>';
		}
		foreach ( $dist as $score => $c ) {
			$x   = $pl + $slot * $score + ( $slot - $bw ) / 2;
			$ht  = $c / $max * $ch;
			$col = $score >= 9 ? '#15803d' : ( $score >= 7 ? '#16a34a' : ( $score >= 5 ? '#f59e0b' : '#dc2626' ) );
			$o  .= '<g><title>' . esc_html( 'Note ' . $score . ' : ' . $c . ' évaluation(s)' ) . '</title>';
			if ( $c > 0 ) {
				$o .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pt + $ch - $ht, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $ht, 1 ) . '" rx="2" fill="' . $col . '"/>';
			}
			$o .= '</g><text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h - 7 ) . '" text-anchor="middle" class="axis">' . (int) $score . '</text>';
		}
		return $o . '</svg>';
	}

	private static function bands( $b, $n ) {
		$defs = array(
			'excellent' => array( 'Excellente (9–10)', '#15803d' ),
			'good'      => array( 'Bonne (7–8)', '#16a34a' ),
			'average'   => array( 'Moyenne (5–6)', '#f59e0b' ),
			'weak'      => array( 'Faible (0–4)', '#dc2626' ),
		);
		$o = '<div class="cifeb-eva-bands">';
		foreach ( $defs as $k => $d ) {
			$p  = self::pct( $b[ $k ], $n );
			$o .= '<span style="flex:' . max( 0.0001, $p ) . ';background:' . $d[1] . '" title="' . esc_attr( $d[0] . ' : ' . $b[ $k ] ) . '"></span>';
		}
		$o .= '</div><ul class="cifeb-eva-bandleg">';
		foreach ( $defs as $k => $d ) {
			$o .= '<li><i style="background:' . $d[1] . '"></i>' . esc_html( $d[0] ) . ' <b>' . (int) $b[ $k ] . '</b> <small>(' . self::pct( $b[ $k ], $n ) . ' %)</small></li>';
		}
		return $o . '</ul>';
	}

	private static function stacked( $dist, $labels, $n ) {
		$cols  = array( 1 => '#dc2626', 2 => '#f59e0b', 3 => '#84cc16', 4 => '#15803d' );
		$scale = CIFEB_EVA_Schema::satisfaction_scale();
		$o     = '<div class="cifeb-eva-stack">';
		foreach ( $dist as $k => $d ) {
			$o .= '<div class="row"><span class="lab">' . esc_html( $labels[ $k ] ) . '</span><span class="track">';
			foreach ( $d as $v => $c ) {
				$p = self::pct( $c, $n );
				if ( $c > 0 ) {
					$o .= '<i style="flex:' . $c . ';background:' . $cols[ $v ] . '" title="' . esc_attr( $scale[ $v ] . ' : ' . $c . ' (' . $p . ' %)' ) . '">' . ( $p >= 9 ? $p . '%' : '' ) . '</i>';
				}
			}
			$o .= '</span></div>';
		}
		$o .= '</div><ul class="cifeb-eva-bandleg">';
		foreach ( $scale as $v => $l ) {
			$o .= '<li><i style="background:' . $cols[ $v ] . '"></i>' . esc_html( $l ) . '</li>';
		}
		return $o . '</ul>';
	}

	private static function monthly_chart( $monthly ) {
		if ( ! $monthly ) {
			return '<p class="cifeb-eva-empty">Aucune donnée.</p>';
		}
		$names = array( '01' => 'janv.', '02' => 'févr.', '03' => 'mars', '04' => 'avr.', '05' => 'mai', '06' => 'juin', '07' => 'juil.', '08' => 'août', '09' => 'sept.', '10' => 'oct.', '11' => 'nov.', '12' => 'déc.' );
		$monthly = array_slice( $monthly, -12, 12, true );
		$w   = 520;
		$h   = 220;
		$pl  = 28;
		$pr  = 28;
		$pb  = 26;
		$pt  = 12;
		$ch  = $h - $pb - $pt;
		$maxn = max( 1, max( array_column( $monthly, 'n' ) ) );
		$cnt  = count( $monthly );
		$slot = ( $w - $pl - $pr ) / max( 1, $cnt );
		$bw   = min( 36, $slot * 0.6 );
		$o    = '<svg class="cifeb-eva-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Évolution mensuelle">';
		for ( $i = 0; $i <= 2; $i++ ) {
			$y  = $pt + $ch - ( $i / 2 * $ch );
			$o .= '<line x1="' . $pl . '" x2="' . ( $w - $pr ) . '" y1="' . $y . '" y2="' . $y . '" class="grid"/><text x="' . ( $pl - 5 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end" class="axis">' . round( $maxn / 2 * $i ) . '</text><text x="' . ( $w - $pr + 5 ) . '" y="' . ( $y + 4 ) . '" class="axis avg">' . ( 5 * $i ) . '</text>';
		}
		$pts = array();
		$i   = 0;
		foreach ( $monthly as $m => $v ) {
			$x   = $pl + $slot * $i + $slot / 2;
			$ht  = $v['n'] / $maxn * $ch;
			$o  .= '<rect x="' . round( $x - $bw / 2, 1 ) . '" y="' . round( $pt + $ch - $ht, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $ht, 1 ) . '" rx="2" class="b-n"><title>' . esc_html( $m . ' : ' . $v['n'] . ' évaluation(s)' ) . '</title></rect>';
			if ( null !== $v['avg'] ) {
				$y     = $pt + $ch - ( $v['avg'] / 10 * $ch );
				$pts[] = round( $x, 1 ) . ',' . round( $y, 1 );
			}
			$o .= '<text x="' . round( $x, 1 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle" class="axis">' . esc_html( $names[ substr( $m, 5, 2 ) ] ) . '</text>';
			$i++;
		}
		if ( $pts ) {
			$o .= '<polyline points="' . implode( ' ', $pts ) . '" class="l-avg"/>';
			$i  = 0;
			foreach ( $monthly as $m => $v ) {
				if ( null !== $v['avg'] ) {
					$x  = $pl + $slot * $i + $slot / 2;
					$y  = $pt + $ch - ( $v['avg'] / 10 * $ch );
					$o .= '<circle cx="' . round( $x, 1 ) . '" cy="' . round( $y, 1 ) . '" r="4" class="d-avg"><title>' . esc_html( $m . ' : note moyenne ' . self::f( $v['avg'] ) . '/10' ) . '</title></circle>';
				}
				$i++;
			}
		}
		return $o . '</svg>';
	}
}
