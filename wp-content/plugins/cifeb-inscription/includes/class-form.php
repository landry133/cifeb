<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formulaire public [cifeb_inscription_form] + traitement + notification e-mail.
 */
class CIFEB_INS_Form {

	public static $mail_error = '';

	public static function init() {
		add_shortcode( 'cifeb_inscription_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_cifeb_ins_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_cifeb_ins_submit', array( __CLASS__, 'handle' ) );
		add_action(
			'wp_mail_failed',
			function ( $err ) {
				CIFEB_INS_Form::$mail_error = $err->get_error_message();
			}
		);
	}

	/* ---------- Affichage ---------- */

	private static function field( $key, $f ) {
		$id   = 'cifeb-ins-' . $key;
		$span = isset( $f['span'] ) ? (int) $f['span'] : 1;
		$out  = '<p class="cifeb-ins-field cifeb-ins-span' . $span . '">';
		$out .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . ( $f['req'] ? ' <span class="req">*</span>' : '' ) . '</label>';
		if ( 'textarea' === $f['type'] ) {
			$out .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '" rows="4"' . ( $f['req'] ? ' required' : '' ) . ' maxlength="3000"></textarea>';
		} else {
			$out .= '<input type="' . esc_attr( $f['type'] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $key ) . '"' . ( $f['req'] ? ' required' : '' ) . ' maxlength="255"' . ( 'tel' === $f['type'] ? ' inputmode="tel" autocomplete="tel"' : '' ) . '>';
		}
		return $out . '</p>';
	}

	public static function shortcode( $atts ) {
		wp_enqueue_style( 'cifeb-ins-front', CIFEB_INS_URL . 'assets/front.css', array(), CIFEB_INS_VERSION );
		wp_enqueue_script( 'cifeb-ins-front', CIFEB_INS_URL . 'assets/front.js', array(), CIFEB_INS_VERSION, true );
		wp_localize_script( 'cifeb-ins-front', 'CIFEB_INS', array( 'ajax' => admin_url( 'admin-ajax.php' ) ) );
		$cond = CIFEB_INS_Schema::conditions();

		ob_start();
		?>
		<div class="cifeb-ins-box">
			<h3 class="cifeb-ins-title">Formulaire d’inscription</h3>
			<p class="cifeb-ins-dl"><a href="<?php echo esc_url( CIFEB_INS_URL . 'assets/Formulaire-inscription-CIFEB.pdf' ); ?>" download="Formulaire-inscription-CIFEB.pdf" target="_blank" rel="noopener">⬇ Télécharger la fiche d’inscription vierge (PDF)</a></p>
			<form class="cifeb-ins-form" method="post" novalidate>
				<input type="hidden" name="action" value="cifeb_ins_submit">
				<input type="hidden" name="ts" value="<?php echo esc_attr( time() ); ?>">
				<div class="cifeb-ins-hp" aria-hidden="true"><label>Ne pas remplir <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

				<?php foreach ( CIFEB_INS_Schema::sections() as $sec ) : ?>
					<fieldset class="cifeb-ins-fs">
						<legend><?php echo esc_html( $sec['title'] ); ?></legend>
						<div class="cifeb-ins-grid">
							<?php
							foreach ( $sec['fields'] as $key => $f ) {
								echo self::field( $key, $f ); // phpcs:ignore WordPress.Security.EscapeOutput
							}
							?>
						</div>
					</fieldset>
				<?php endforeach; ?>

				<section class="cifeb-ins-cond" aria-labelledby="cifeb-ins-cond-h">
					<h4 id="cifeb-ins-cond-h" class="cifeb-ins-cond-title">CONDITIONS GÉNÉRALES</h4>
					<div class="cifeb-ins-cond-scroll" tabindex="0">
						<div class="cifeb-ins-cond-cols">
							<div><?php echo CIFEB_INS_Schema::render_blocks( $cond[0] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
							<div><?php echo CIFEB_INS_Schema::render_blocks( $cond[1] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
						</div>
					</div>
					<h4 class="ci-h cifeb-ins-sub">FACTURATION</h4>
					<p class="ci-p">Une facture est envoyée au client dès réception du formulaire d’inscription. Les pauses-café et déjeuners sont inclus dans les frais de nos formations.</p>
					<h4 class="ci-h cifeb-ins-sub">RÈGLEMENT</h4>
					<div class="cifeb-ins-pay">
						<?php foreach ( CIFEB_INS_Schema::payment_modes() as $i => $m ) : ?>
							<label><input type="radio" name="payment_mode" value="<?php echo esc_attr( $m ); ?>"> <?php echo esc_html( $m ); ?></label>
						<?php endforeach; ?>
					</div>
					<p class="ci-p"><em>Joindre obligatoirement pour chaque personne inscrite les « informations du participant » ci-dessus.</em></p>
				</section>

				<p class="cifeb-ins-terms">
					<label><input type="checkbox" name="terms" value="1" required> J’ai lu et j’accepte les conditions générales d’inscription. <span class="req">*</span></label>
				</p>
				<p class="cifeb-ins-actions"><button type="submit" class="cifeb-ins-btn">Envoyer mon inscription</button></p>
				<div class="cifeb-ins-msg" role="alert" aria-live="polite"></div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ---------- Traitement ---------- */

	public static function handle() {
		if ( ! empty( $_POST['website'] ) ) {
			wp_send_json_success( array( 'message' => 'Merci !' ) );
		}
		$ts = isset( $_POST['ts'] ) ? (int) $_POST['ts'] : 0;
		if ( $ts && ( time() - $ts ) < 3 ) {
			wp_send_json_error( array( 'message' => 'Veuillez réessayer dans un instant.' ) );
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$tkey = 'cifeb_ins_rl_' . md5( $ip );
		$hits = (int) get_transient( $tkey );
		if ( $hits >= 5 ) {
			wp_send_json_error( array( 'message' => 'Trop d’inscriptions envoyées depuis cette adresse. Réessayez plus tard.' ) );
		}

		$data   = array();
		$errors = array();
		foreach ( CIFEB_INS_Schema::fields() as $key => $f ) {
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
			$raw = is_string( $raw ) ? $raw : '';
			if ( 'textarea' === $f['type'] ) {
				$val = sanitize_textarea_field( $raw );
			} elseif ( 'email' === $f['type'] ) {
				$val = sanitize_email( $raw );
			} else {
				$val = sanitize_text_field( $raw );
			}
			$data[ $key ] = $val;
			if ( $f['req'] && '' === $val ) {
				$errors[ $key ] = 'Ce champ est obligatoire.';
			} elseif ( 'email' === $f['type'] && '' !== $val && ! is_email( $val ) ) {
				$errors[ $key ] = 'Adresse e-mail invalide.';
			} elseif ( 'tel' === $f['type'] && '' !== $val && ! preg_match( '/^[0-9+().\s-]{6,25}$/', $val ) ) {
				$errors[ $key ] = 'Numéro invalide (chiffres, +, espaces uniquement).';
			}
		}
		if ( empty( $_POST['terms'] ) ) {
			$errors['terms'] = 'Vous devez accepter les conditions générales.';
		}
		$mode = isset( $_POST['payment_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_mode'] ) ) : '';
		if ( '' !== $mode && ! in_array( $mode, CIFEB_INS_Schema::payment_modes(), true ) ) {
			$mode = '';
		}
		if ( $errors ) {
			wp_send_json_error(
				array(
					'message' => 'Veuillez corriger les champs signalés.',
					'fields'  => $errors,
				)
			);
		}

		$id = CIFEB_INS_DB::insert( $data, $mode, $ip );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => 'Une erreur est survenue. Veuillez réessayer.' ) );
		}
		set_transient( $tkey, $hits + 1, HOUR_IN_SECONDS );

		// Réponse immédiate au visiteur, puis génération du PDF et envoi du mail.
		$json = wp_json_encode( array( 'success' => true, 'data' => array( 'message' => 'Merci ! Votre inscription a bien été enregistrée. Notre équipe vous contactera très prochainement ; une facture vous sera adressée dès traitement de votre dossier.' ) ) );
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
		@set_time_limit( 120 );
		self::notify( $id );
		exit;
	}

	/* ---------- Notification ---------- */

	private static function from_headers() {
		$email = get_option( 'admin_email' );
		$name  = 'CIFEB – Inscriptions';
		if ( class_exists( 'CIFEB_PF_Settings' ) ) {
			$pf = CIFEB_PF_Settings::get( 'mail_from_email' );
			if ( is_email( $pf ) ) {
				$email = $pf;
			}
		}
		return array( 'From: ' . $name . ' <' . $email . '>' );
	}

	/** Génère le PDF (si besoin) et envoie la notification avec le PDF joint. Retourne true ou un message d'erreur. */
	public static function notify( $id ) {
		$r = CIFEB_INS_DB::get( $id );
		if ( ! $r ) {
			return 'Inscription introuvable.';
		}
		$path = CIFEB_INS_PDF::path( $r );
		if ( ! $path ) {
			CIFEB_INS_PDF::generate( $id );
			$r    = CIFEB_INS_DB::get( $id );
			$path = CIFEB_INS_PDF::path( $r );
		}
		$s    = CIFEB_INS_DB::settings();
		$to   = array();
		foreach ( preg_split( '/[,;\s]+/', (string) $s['recipients'], -1, PREG_SPLIT_NO_EMPTY ) as $m ) {
			if ( is_email( $m ) ) {
				$to[] = $m;
			}
		}
		if ( ! $to ) {
			$to[] = get_option( 'admin_email' );
		}

		// Copie du PDF avec un nom propre pour la pièce jointe.
		$attach   = array();
		$tmp_dir  = '';
		$tmp_file = '';
		if ( $path ) {
			$tmp_dir = CIFEB_INS_DB::storage_dir() . '/tmp/' . wp_generate_password( 8, false );
			wp_mkdir_p( $tmp_dir );
			$tmp_file = $tmp_dir . '/Inscription-CIFEB-' . (int) $r->id . '.pdf';
			$attach[] = copy( $path, $tmp_file ) ? $tmp_file : $path;
		}

		$rows = array(
			'Institution'      => $r->institution,
			'Contact'          => trim( $r->first_name . ' ' . $r->last_name ) . ' – ' . $r->job,
			'E-mail / Tél.'    => $r->email . ' / ' . $r->phone,
			'Participant'      => trim( $r->p_first_name . ' ' . $r->p_last_name ),
			'Formation (1)'    => $r->formation1 . ( $r->dates1 ? ' – ' . $r->dates1 : '' ),
			'Facture adressée' => $r->invoice_to,
		);
		$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#222"><p>Une nouvelle inscription vient d’être enregistrée sur le site (n° ' . (int) $r->id . ').</p><table cellpadding="6" style="border-collapse:collapse">';
		foreach ( $rows as $k => $v ) {
			$html .= '<tr><td style="border-bottom:1px solid #e3e6ec;color:#555">' . esc_html( $k ) . '</td><td style="border-bottom:1px solid #e3e6ec"><strong>' . esc_html( $v ) . '</strong></td></tr>';
		}
		$html .= '</table><p>' . ( $path ? 'Le formulaire complet est joint en PDF.' : 'Le PDF n’a pas pu être généré : consultez l’inscription dans l’administration.' ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=cifeb-inscriptions-list' ) ) . '">Ouvrir dans l’administration</a></p></div>';

		$headers   = array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), self::from_headers() );
		$headers[] = 'Reply-To: ' . $r->email;
		$subject   = 'Nouvelle inscription CIFEB – ' . $r->institution . ' – ' . trim( $r->p_first_name . ' ' . $r->p_last_name );

		// Le thème impose son propre nom d'expéditeur : on le remplace pour ces e-mails.
		$from_name = function () {
			return 'CIFEB – Inscriptions';
		};
		add_filter( 'wp_mail_from_name', $from_name, 99 );

		self::$mail_error = '';
		$ok               = wp_mail( $to, $subject, $html, $headers, $attach );
		$err              = $ok ? '' : ( self::$mail_error ? self::$mail_error : 'Envoi impossible (vérifiez la configuration SMTP).' );
		CIFEB_INS_DB::update( $id, array( 'mail_sent' => $ok ? 1 : 0, 'mail_error' => $err ) );

		// Copie de confirmation au client (option).
		if ( $ok && '1' === (string) $s['send_copy'] ) {
			$body = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.55;color:#222"><p>Bonjour ' . esc_html( $r->first_name ) . ',</p><p>Nous avons bien reçu votre inscription pour la formation « ' . esc_html( $r->formation1 ) . ' ». Vous trouverez ci-joint le récapitulatif de votre formulaire. Notre équipe vous contactera très prochainement et une facture vous sera adressée.</p><p>Cordialement,<br>CIFEB – L’Expertise Bancaire</p></div>';
			wp_mail( $r->email, 'Confirmation de votre inscription – CIFEB', $body, array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), self::from_headers() ), $attach );
		}

		remove_filter( 'wp_mail_from_name', $from_name, 99 );

		if ( $tmp_file && file_exists( $tmp_file ) ) {
			@unlink( $tmp_file );
			@rmdir( $tmp_dir );
		}
		return $ok ? true : $err;
	}
}
