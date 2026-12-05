<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Envoi des e-mails (proforma jointe) + configuration SMTP optionnelle.
 */
class CIFEB_PF_Mailer {

	public static $last_error = '';

	public static function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_smtp' ) );
		add_action(
			'wp_mail_failed',
			function ( $err ) {
				CIFEB_PF_Mailer::$last_error = $err->get_error_message();
			}
		);
	}

	public static function configure_smtp( $phpmailer ) {
		$s = CIFEB_PF_Settings::all();
		if ( '' === trim( $s['smtp_host'] ) ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $s['smtp_host'];
		$phpmailer->Port       = (int) $s['smtp_port'];
		$phpmailer->SMTPSecure = in_array( $s['smtp_secure'], array( 'tls', 'ssl' ), true ) ? $s['smtp_secure'] : '';
		$phpmailer->SMTPAutoTLS = (bool) $phpmailer->SMTPSecure;
		if ( '' !== $s['smtp_user'] ) {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $s['smtp_user'];
			$phpmailer->Password = $s['smtp_pass'];
		}
	}

	/** Remplace les variables {entreprise}, {theme}, {numero}, {montant}, {date}. */
	public static function replace_vars( $text, $req, $data ) {
		$tot = CIFEB_PF_PDF::totals( $data );
		return strtr(
			$text,
			array(
				'{entreprise}' => $req->company,
				'{theme}'      => $req->theme,
				'{numero}'     => $data['number'],
				'{montant}'    => CIFEB_PF_PDF::money( $tot['net'] ) . ' ' . CIFEB_PF_Settings::get( 'currency' ),
				'{date}'       => gmdate( 'd/m/Y', strtotime( $data['date'] ) ),
			)
		);
	}

	/**
	 * @return true|string true si envoyé, sinon message d'erreur.
	 */
	public static function send_proforma( $to, $cc, $subject, $body, $pdf_path, $attach_name = 'Proforma.pdf' ) {
		// Copie temporaire pour donner un nom propre à la pièce jointe.
		$tmp_dir  = CIFEB_PF_DB::storage_dir() . '/tmp';
		wp_mkdir_p( $tmp_dir );
		$tmp_dir .= '/' . wp_generate_password( 8, false );
		wp_mkdir_p( $tmp_dir );
		$tmp_file = $tmp_dir . '/' . sanitize_file_name( $attach_name );
		if ( copy( $pdf_path, $tmp_file ) ) {
			$pdf_path = $tmp_file;
		}
		$result = self::do_send( $to, $cc, $subject, $body, $pdf_path );
		if ( file_exists( $tmp_file ) ) {
			@unlink( $tmp_file );
			@rmdir( $tmp_dir );
		}
		return $result;
	}

	private static function do_send( $to, $cc, $subject, $body, $pdf_path ) {
		$s       = CIFEB_PF_Settings::all();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( is_email( $s['mail_from_email'] ) ) {
			$headers[] = 'From: ' . wp_specialchars_decode( $s['mail_from_name'] ) . ' <' . $s['mail_from_email'] . '>';
		}
		foreach ( preg_split( '/[,;\s]+/', (string) $cc, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
			if ( is_email( $c ) ) {
				$headers[] = 'Cc: ' . $c;
			}
		}
		$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#222">' . wpautop( esc_html( $body ) ) . '</div>';

		self::$last_error = '';
		$ok               = wp_mail( $to, $subject, $html, $headers, array( $pdf_path ) );
		if ( $ok ) {
			return true;
		}
		return self::$last_error ? self::$last_error : 'Le serveur n’a pas pu envoyer l’e-mail (vérifiez la configuration SMTP dans Réglages).';
	}

	public static function notify_admin( $id ) {
		$r = CIFEB_PF_DB::get( $id );
		$s = CIFEB_PF_Settings::all();
		if ( ! $r || '1' !== (string) $s['notify_admin'] || ! is_email( $s['notify_email'] ) ) {
			return;
		}
		$link = admin_url( 'admin.php?page=cifeb-pf-requests&action=proforma&id=' . (int) $id );
		$body = "Nouvelle demande de proforma n°{$id}

Nom : {$r->last_name}
Prénom : {$r->first_name}
Entreprise : {$r->company}
E-mail : {$r->email}
Thème : {$r->theme}
Lieu : {$r->location}
Période : {$r->period}
Facture adressée à : {$r->invoice_to}
Participants : " . ( $r->participants ? $r->participants : 'non précisé' ) . "

Faire la proforma : {$link}";
		$headers = array();
		if ( is_email( $s['mail_from_email'] ) ) {
			$headers[] = 'From: ' . wp_specialchars_decode( $s['mail_from_name'] ) . ' <' . $s['mail_from_email'] . '>';
		}
		wp_mail( $s['notify_email'], 'Nouvelle demande de proforma – ' . $r->company, $body, $headers );
	}
}
