<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notification e-mail à chaque nouvelle évaluation.
 */
class CIFEB_EVA_Mailer {

	public static $error = '';

	public static function init() {
		add_action(
			'wp_mail_failed',
			function ( $err ) {
				CIFEB_EVA_Mailer::$error = $err->get_error_message();
			}
		);
	}

	private static function recipients() {
		$s  = CIFEB_EVA_DB::settings();
		$to = array();
		foreach ( preg_split( '/[,;\s]+/', (string) $s['recipients'], -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
			if ( is_email( $m ) ) {
				$to[] = $m;
			}
		}
		return $to ? $to : array( get_option( 'admin_email' ) );
	}

	private static function from_headers() {
		$email = get_option( 'admin_email' );
		if ( class_exists( 'CIFEB_PF_Settings' ) ) {
			$pf = CIFEB_PF_Settings::get( 'mail_from_email' );
			if ( is_email( $pf ) ) {
				$email = $pf;
			}
		}
		return array( 'From: CIFEB – Évaluations <' . $email . '>' );
	}

	private static function badge( $text, $avg4 ) {
		return '<span style="display:inline-block;padding:2px 10px;border-radius:12px;background:' . esc_attr( CIFEB_EVA_Schema::color_for( (float) $avg4 ) ) . ';color:#fff;font-weight:bold">' . esc_html( $text ) . '</span>';
	}

	/** Envoie la notification ; retourne true ou un message d'erreur. */
	public static function notify( $id ) {
		$r = CIFEB_EVA_DB::get( $id );
		if ( ! $r ) {
			return 'Évaluation introuvable.';
		}
		$s     = CIFEB_EVA_DB::settings();
		$crit  = CIFEB_EVA_Schema::criteria_short();
		$vals  = array();
		foreach ( $crit as $k => $l ) {
			if ( null !== $r->$k ) {
				$vals[ $k ] = (int) $r->$k;
			}
		}
		$avg   = $vals ? array_sum( $vals ) / count( $vals ) : null;
		$low   = array_filter( $vals, function ( $v ) {
			return $v <= 2;
		} );
		$reco  = CIFEB_EVA_Schema::satisfaction_scale();
		$score = null === $r->overall_score ? null : (int) $r->overall_score;
		$alert = ( null !== $score && $score <= (int) $s['low_alert'] );

		$reasons = array();
		foreach ( explode( ',', (string) $r->reasons ) as $k ) {
			if ( isset( CIFEB_EVA_Schema::reasons()[ $k ] ) ) {
				$reasons[] = CIFEB_EVA_Schema::reasons()[ $k ];
			}
		}

		$row = function ( $label, $value ) {
			return '<tr><td style="border-bottom:1px solid #e3e6ec;color:#555;padding:6px 10px 6px 0">' . esc_html( $label ) . '</td><td style="border-bottom:1px solid #e3e6ec;padding:6px 0">' . $value . '</td></tr>';
		};
		$html  = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#222;max-width:640px">';
		$html .= '<p>Une nouvelle évaluation à chaud vient d’être enregistrée (n° ' . (int) $r->id . ').</p>';
		if ( $alert ) {
			$html .= '<p style="background:#fdecee;color:#a50d26;padding:8px 12px;border-radius:6px"><strong>Note faible</strong> : ' . (int) $score . '/10 – à examiner en priorité.</p>';
		}
		$html .= '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%">';
		$html .= $row( 'Participant', '<strong>' . esc_html( $r->participant ) . '</strong>' . ( $r->email ? ' – ' . esc_html( $r->email ) : '' ) );
		$html .= $row( 'Formation', '<strong>' . esc_html( $r->formation ) . '</strong>' );
		$html .= $row( 'Intervenant(s)', esc_html( (string) $r->trainers ) );
		$html .= $row( 'Période', esc_html( $r->date_from ? mysql2date( 'd/m/Y', $r->date_from ) . ( $r->date_to ? ' au ' . mysql2date( 'd/m/Y', $r->date_to ) : '' ) : '—' ) );
		$html .= $row( 'Note globale', null === $score ? '—' : self::badge( $score . ' / 10', $score * 0.4 ) );
		$html .= $row( 'Moyenne des critères', null === $avg ? '—' : self::badge( number_format( $avg, 2, ',', '' ) . ' / 4', $avg ) );
		$html .= $row( 'Recommanderait la formation', esc_html( $r->s4 ? $reco[ (int) $r->s4 ] : '—' ) );
		if ( $reasons ) {
			$html .= $row( 'Raisons de suivi', esc_html( implode( ' ; ', $reasons ) ) );
		}
		$html .= '</table>';
		if ( $low ) {
			$html .= '<p><strong>Critères jugés insatisfaisants ou peu satisfaisants :</strong></p><ul>';
			foreach ( $low as $k => $v ) {
				$html .= '<li>' . esc_html( $crit[ $k ] ) . ' – ' . (int) $v . '/4</li>';
			}
			$html .= '</ul>';
		}
		foreach ( array( 'Commentaires sur la qualité globale' => $r->overall_comment, 'Commentaires sur la satisfaction' => $r->sat_comment ) as $t => $c ) {
			if ( '' !== trim( (string) $c ) ) {
				$html .= '<p><strong>' . esc_html( $t ) . ' :</strong><br>' . nl2br( esc_html( $c ) ) . '</p>';
			}
		}
		$html .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=cifeb-evaluations-list' ) ) . '">Voir toutes les réponses</a> · <a href="' . esc_url( admin_url( 'admin.php?page=cifeb-evaluations' ) ) . '">Statistiques</a></p></div>';

		$subject = ( $alert ? '⚠ ' : '' ) . 'Nouvelle évaluation à chaud – ' . $r->formation . ' – ' . $r->participant . ( null !== $score ? ' (' . $score . '/10)' : '' );
		$headers = array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), self::from_headers() );
		if ( $r->email && is_email( $r->email ) ) {
			$headers[] = 'Reply-To: ' . $r->email;
		}

		// Le thème impose son nom d'expéditeur : on le remplace pour ces e-mails.
		$fn = function () {
			return 'CIFEB – Évaluations';
		};
		add_filter( 'wp_mail_from_name', $fn, 99 );
		self::$error = '';
		$ok          = wp_mail( self::recipients(), $subject, $html, $headers );
		remove_filter( 'wp_mail_from_name', $fn, 99 );

		$err = $ok ? '' : ( self::$error ? self::$error : 'Envoi impossible (vérifiez la configuration SMTP).' );
		CIFEB_EVA_DB::update( $id, array( 'mail_sent' => $ok ? 1 : 0, 'mail_error' => $err ) );
		return $ok ? true : $err;
	}
}
