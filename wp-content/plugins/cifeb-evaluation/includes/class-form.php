<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formulaire public [cifeb_evaluation_form] + traitement.
 */
class CIFEB_EVA_Form {

	public static function init() {
		add_shortcode( 'cifeb_evaluation_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_cifeb_eva_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_cifeb_eva_submit', array( __CLASS__, 'handle' ) );
	}

	/** Groupe de boutons 1–4 (ou 0–10). */
	private static function scale( $key, $values, $labels = array() ) {
		$o = '<div class="cifeb-eva-scale" role="radiogroup" data-key="' . esc_attr( $key ) . '">';
		foreach ( $values as $v ) {
			$title = isset( $labels[ $v ] ) ? $labels[ $v ] : (string) $v;
			$o    .= '<label title="' . esc_attr( $title ) . '"><input type="radio" name="' . esc_attr( $key ) . '" value="' . (int) $v . '"><span>' . (int) $v . '</span></label>';
		}
		return $o . '</div>';
	}

	private static function legend( $labels ) {
		$parts = array();
		foreach ( $labels as $k => $l ) {
			$parts[] = '<b>' . (int) $k . '</b> = ' . esc_html( mb_strtolower( $l ) );
		}
		return '<p class="cifeb-eva-legend">(' . implode( ', ', $parts ) . ')</p>';
	}

	public static function shortcode( $atts ) {
		wp_enqueue_style( 'cifeb-eva-front', CIFEB_EVA_URL . 'assets/front.css', array(), CIFEB_EVA_VERSION );
		wp_enqueue_script( 'cifeb-eva-front', CIFEB_EVA_URL . 'assets/front.js', array(), CIFEB_EVA_VERSION, true );
		wp_localize_script( 'cifeb-eva-front', 'CIFEB_EVA', array( 'ajax' => admin_url( 'admin-ajax.php' ) ) );

		ob_start();
		?>
		<div class="cifeb-eva-box">
			<h3 class="cifeb-eva-title">Grille d’évaluation à chaud</h3>
			<p class="cifeb-eva-intro">Votre avis nous aide à améliorer nos formations. Merci de prendre quelques minutes pour remplir cette fiche.</p>
			<form class="cifeb-eva-form" method="post" novalidate>
				<input type="hidden" name="action" value="cifeb_eva_submit">
				<input type="hidden" name="ts" value="<?php echo esc_attr( time() ); ?>">
				<div class="cifeb-eva-hp" aria-hidden="true"><label>Ne pas remplir <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

				<fieldset class="cifeb-eva-fs">
					<legend>Informations générales</legend>
					<div class="cifeb-eva-grid">
						<p class="cifeb-eva-field"><label for="eva-participant">Participant <span class="req">*</span></label><input type="text" id="eva-participant" name="participant" required maxlength="190" autocomplete="name"></p>
						<p class="cifeb-eva-field"><label for="eva-email">E-mail <em>(facultatif)</em></label><input type="email" id="eva-email" name="email" maxlength="190" autocomplete="email"></p>
						<p class="cifeb-eva-field"><label for="eva-trainers">Intervenant(s) <span class="req">*</span></label><input type="text" id="eva-trainers" name="trainers" required maxlength="255"></p>
						<p class="cifeb-eva-field cifeb-eva-span3"><label for="eva-formation">Intitulé de la formation <span class="req">*</span></label><input type="text" id="eva-formation" name="formation" required maxlength="255"></p>
						<p class="cifeb-eva-field"><label for="eva-from">Formation déroulée du <span class="req">*</span></label><input type="date" id="eva-from" name="date_from" required></p>
						<p class="cifeb-eva-field"><label for="eva-to">au <em>(facultatif)</em></label><input type="date" id="eva-to" name="date_to"></p>
					</div>
				</fieldset>

				<fieldset class="cifeb-eva-fs">
					<legend>Pour quelle(s) raison(s) avez-vous suivi cette formation ?</legend>
					<p class="cifeb-eva-hint"><em>(Plusieurs réponses possibles)</em></p>
					<div class="cifeb-eva-reasons">
						<?php foreach ( CIFEB_EVA_Schema::reasons() as $k => $label ) : ?>
							<label><input type="checkbox" name="reasons[]" value="<?php echo esc_attr( $k ); ?>"> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<fieldset class="cifeb-eva-fs">
					<legend>Votre évaluation de la formation</legend>
					<p class="cifeb-eva-hint">Cochez une valeur en fonction de votre appréciation de l’organisation et du contenu de la formation.</p>
					<?php echo self::legend( CIFEB_EVA_Schema::criteria_scale() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="cifeb-eva-rows">
						<?php foreach ( CIFEB_EVA_Schema::criteria() as $k => $label ) : ?>
							<div class="cifeb-eva-row" data-q="<?php echo esc_attr( $k ); ?>">
								<div class="q"><?php echo esc_html( $label ); ?> <span class="req">*</span></div>
								<?php echo self::scale( $k, array( 1, 2, 3, 4 ), CIFEB_EVA_Schema::criteria_scale() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</div>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<fieldset class="cifeb-eva-fs">
					<legend>La qualité globale de la formation</legend>
					<div class="cifeb-eva-row cifeb-eva-row-overall" data-q="overall_score">
						<div class="q">Votre note globale sur 10 <span class="req">*</span><small>0 = très mauvaise, 10 = excellente</small></div>
						<?php echo self::scale( 'overall_score', range( 0, 10 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</div>
					<p class="cifeb-eva-field"><label for="eva-oc">Commentaires</label><textarea id="eva-oc" name="overall_comment" rows="4" maxlength="3000"></textarea></p>
				</fieldset>

				<fieldset class="cifeb-eva-fs">
					<legend>Votre satisfaction</legend>
					<p class="cifeb-eva-hint">Cochez une valeur en fonction de votre degré de satisfaction.</p>
					<?php echo self::legend( CIFEB_EVA_Schema::satisfaction_scale() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="cifeb-eva-rows">
						<?php foreach ( CIFEB_EVA_Schema::satisfaction() as $k => $label ) : ?>
							<div class="cifeb-eva-row" data-q="<?php echo esc_attr( $k ); ?>">
								<div class="q"><?php echo esc_html( $label ); ?> <span class="req">*</span></div>
								<?php echo self::scale( $k, array( 1, 2, 3, 4 ), CIFEB_EVA_Schema::satisfaction_scale() ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</div>
						<?php endforeach; ?>
					</div>
					<p class="cifeb-eva-field"><label for="eva-sc">Commentaires</label><textarea id="eva-sc" name="sat_comment" rows="4" maxlength="3000"></textarea></p>
				</fieldset>

				<p class="cifeb-eva-terms" data-q="certify"><label><input type="checkbox" name="certify" value="1" required> Je confirme que ces réponses reflètent mon avis ; la saisie de mon nom vaut signature du participant. <span class="req">*</span></label></p>
				<p class="cifeb-eva-actions"><button type="submit" class="cifeb-eva-btn">Envoyer mon évaluation</button></p>
				<div class="cifeb-eva-msg" role="alert" aria-live="polite"></div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function handle() {
		if ( ! empty( $_POST['website'] ) ) {
			wp_send_json_success( array( 'message' => 'Merci !' ) );
		}
		$ts = isset( $_POST['ts'] ) ? (int) $_POST['ts'] : 0;
		if ( $ts && ( time() - $ts ) < 5 ) {
			wp_send_json_error( array( 'message' => 'Veuillez prendre le temps de répondre, puis réessayez.' ) );
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$tkey = 'cifeb_eva_rl_' . md5( $ip );
		$hits = (int) get_transient( $tkey );
		if ( $hits >= 15 ) {
			wp_send_json_error( array( 'message' => 'Trop d’évaluations envoyées depuis cette adresse. Réessayez plus tard.' ) );
		}

		$txt = function ( $k ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$area = function ( $k ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$errors = array();
		$row    = array(
			'participant'     => $txt( 'participant' ),
			'email'           => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			'formation'       => $txt( 'formation' ),
			'trainers'        => $txt( 'trainers' ),
			'overall_comment' => $area( 'overall_comment' ),
			'sat_comment'     => $area( 'sat_comment' ),
			'ip'              => $ip,
		);
		foreach ( array( 'participant' => 'Le nom du participant', 'formation' => 'L’intitulé de la formation', 'trainers' => 'L’intervenant' ) as $k => $label ) {
			if ( '' === $row[ $k ] ) {
				$errors[ $k ] = 'Ce champ est obligatoire.';
			}
		}
		if ( '' !== $row['email'] && ! is_email( $row['email'] ) ) {
			$errors['email'] = 'Adresse e-mail invalide.';
		}
		$from = $txt( 'date_from' );
		$to   = $txt( 'date_to' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$errors['date_from'] = 'Date de début obligatoire.';
		}
		$row['date_from'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null;
		$row['date_to']   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : null;
		if ( $row['date_from'] && $row['date_to'] && $row['date_to'] < $row['date_from'] ) {
			$errors['date_to'] = 'La date de fin précède la date de début.';
		}

		$reasons = array();
		if ( isset( $_POST['reasons'] ) && is_array( $_POST['reasons'] ) ) {
			foreach ( wp_unslash( $_POST['reasons'] ) as $r ) {
				if ( is_string( $r ) && isset( CIFEB_EVA_Schema::reasons()[ $r ] ) ) {
					$reasons[] = $r;
				}
			}
		}
		$row['reasons'] = implode( ',', array_unique( $reasons ) );

		foreach ( array_merge( CIFEB_EVA_Schema::criteria(), CIFEB_EVA_Schema::satisfaction() ) as $k => $label ) {
			$v = isset( $_POST[ $k ] ) ? (int) $_POST[ $k ] : 0;
			if ( $v < 1 || $v > 4 ) {
				$errors[ $k ] = 'Merci de choisir une valeur.';
			}
			$row[ $k ] = ( $v >= 1 && $v <= 4 ) ? $v : null;
		}
		$score = ( isset( $_POST['overall_score'] ) && '' !== $_POST['overall_score'] ) ? (int) $_POST['overall_score'] : -1;
		if ( $score < 0 || $score > 10 ) {
			$errors['overall_score'] = 'Merci de donner une note de 0 à 10.';
		}
		$row['overall_score'] = ( $score >= 0 && $score <= 10 ) ? $score : null;
		if ( empty( $_POST['certify'] ) ) {
			$errors['certify'] = 'Merci de confirmer.';
		}

		if ( $errors ) {
			wp_send_json_error( array( 'message' => 'Veuillez compléter les éléments signalés.', 'fields' => $errors ) );
		}
		$id = CIFEB_EVA_DB::insert( $row );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => 'Une erreur est survenue. Veuillez réessayer.' ) );
		}
		set_transient( $tkey, $hits + 1, HOUR_IN_SECONDS );

		// Réponse immédiate au participant, puis envoi de la notification.
		$json = wp_json_encode( array( 'success' => true, 'data' => array( 'message' => 'Merci ! Votre évaluation a bien été enregistrée. Elle nous aidera à améliorer nos formations.' ) ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Length: ' . strlen( $json ) );
		header( 'Connection: close' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput
		flush();
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		ignore_user_abort( true );
		if ( '1' === (string) CIFEB_EVA_DB::settings()['notify'] ) {
			CIFEB_EVA_Mailer::notify( $id );
		}
		exit;
	}
}
