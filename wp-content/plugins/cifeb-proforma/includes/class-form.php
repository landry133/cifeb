<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formulaire visiteur : shortcode [cifeb_proforma_form].
 */
class CIFEB_PF_Form {

	public static function init() {
		add_shortcode( 'cifeb_proforma_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_cifeb_pf_submit', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_cifeb_pf_submit', array( __CLASS__, 'handle' ) );
	}

	public static function shortcode( $atts ) {
		wp_enqueue_style( 'cifeb-pf-front', CIFEB_PF_URL . 'assets/front.css', array(), CIFEB_PF_VERSION );
		wp_enqueue_script( 'cifeb-pf-front', CIFEB_PF_URL . 'assets/front.js', array(), CIFEB_PF_VERSION, true );
		wp_localize_script( 'cifeb-pf-front', 'CIFEB_PF', array( 'ajax' => admin_url( 'admin-ajax.php' ) ) );
		$atts = shortcode_atts( array( 'title' => 'Demande de facture proforma' ), $atts );

		ob_start();
		?>
		<div class="cifeb-pf-box">
			<h3 class="cifeb-pf-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<form class="cifeb-pf-form" method="post" novalidate>
				<input type="hidden" name="action" value="cifeb_pf_submit">
				<input type="hidden" name="ts" value="<?php echo esc_attr( time() ); ?>">
				<div class="cifeb-pf-hp" aria-hidden="true"><label>Ne pas remplir <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
				<div class="cifeb-pf-grid">
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-last_name">Nom <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-last_name" name="last_name" required maxlength="120">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-first_name">Prénom <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-first_name" name="first_name" required maxlength="120">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-company">Entreprise <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-company" name="company" required maxlength="255">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-email">E-mail <span class="req">*</span></label>
					<input type="email" id="cifeb-pf-email" name="email" required maxlength="190">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-theme">Thème de formation <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-theme" name="theme" required maxlength="255">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-location">Lieu de la formation <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-location" name="location" required maxlength="255">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-period">Période de formation <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-period" name="period" required maxlength="255">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-invoice_to">Facture adressée à <span class="req">*</span></label>
					<input type="text" id="cifeb-pf-invoice_to" name="invoice_to" required maxlength="255">
				</p>
				<p class="cifeb-pf-field">
					<label for="cifeb-pf-nb">Participants <em>(facultatif)</em></label>
					<input type="number" id="cifeb-pf-nb" name="participants" min="1" max="10000" step="1">
				</p>
				</div>
				<p class="cifeb-pf-actions"><button type="submit" class="cifeb-pf-btn">Envoyer ma demande</button></p>
				<div class="cifeb-pf-msg" role="alert" aria-live="polite"></div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function handle() {
		// Anti-spam : champ piège, délai minimal, limitation par IP.
		if ( ! empty( $_POST['website'] ) ) {
			wp_send_json_success( array( 'message' => 'Merci !' ) );
		}
		$ts = isset( $_POST['ts'] ) ? (int) $_POST['ts'] : 0;
		if ( $ts && ( time() - $ts ) < 2 ) {
			wp_send_json_error( array( 'message' => 'Veuillez réessayer dans un instant.' ) );
		}
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$tkey   = 'cifeb_pf_rl_' . md5( $ip );
		$hits   = (int) get_transient( $tkey );
		if ( $hits >= 5 ) {
			wp_send_json_error( array( 'message' => 'Trop de demandes envoyées. Réessayez plus tard.' ) );
		}

		$clean        = function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$last_name    = $clean( 'last_name' );
		$first_name   = $clean( 'first_name' );
		$location     = $clean( 'location' );
		$period       = $clean( 'period' );
		$invoice_to   = $clean( 'invoice_to' );
		$company      = isset( $_POST['company'] ) ? sanitize_text_field( wp_unslash( $_POST['company'] ) ) : '';
		$email        = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$theme        = isset( $_POST['theme'] ) ? sanitize_text_field( wp_unslash( $_POST['theme'] ) ) : '';
		$participants = isset( $_POST['participants'] ) && '' !== $_POST['participants'] ? absint( $_POST['participants'] ) : null;

		$errors = array();
		foreach ( array( 'last_name' => 'Le nom est obligatoire.', 'first_name' => 'Le prénom est obligatoire.', 'location' => 'Le lieu de la formation est obligatoire.', 'period' => 'La période de formation est obligatoire.', 'invoice_to' => 'Précisez à qui la facture est adressée.' ) as $k => $msg ) {
			if ( '' === $$k ) {
				$errors[ $k ] = $msg;
			}
		}
		if ( '' === $company ) {
			$errors['company'] = 'Le nom de l’entreprise est obligatoire.';
		}
		if ( ! is_email( $email ) ) {
			$errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
		}
		if ( '' === $theme ) {
			$errors['theme'] = 'Le thème de formation est obligatoire.';
		}
		if ( $errors ) {
			wp_send_json_error(
				array(
					'message' => 'Veuillez corriger les champs signalés.',
					'fields'  => $errors,
				)
			);
		}

		$id = CIFEB_PF_DB::insert(
			array(
				'last_name'    => $last_name,
				'first_name'   => $first_name,
				'company'      => $company,
				'location'     => $location,
				'period'       => $period,
				'invoice_to'   => $invoice_to,
				'email'        => $email,
				'theme'        => $theme,
				'participants' => $participants ? $participants : null,
				'ip'           => $ip,
			)
		);
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => 'Une erreur est survenue. Veuillez réessayer.' ) );
		}
		set_transient( $tkey, $hits + 1, HOUR_IN_SECONDS );
		// Réponse immédiate au visiteur, puis notification de l'admin (l'envoi SMTP peut être lent).
		$json = wp_json_encode( array( 'success' => true, 'data' => array( 'message' => 'Merci ! Votre demande a bien été enregistrée. Notre service comptabilité vous enverra votre facture proforma par e-mail.' ) ) );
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
		CIFEB_PF_Mailer::notify_admin( $id );
		exit;
	}
}
