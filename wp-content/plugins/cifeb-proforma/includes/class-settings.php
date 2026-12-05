<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Réglages du module (stockés dans l'option cifeb_pf_settings).
 */
class CIFEB_PF_Settings {

	const OPTION = 'cifeb_pf_settings';

	public static function defaults() {
		return array(
			'mode_default'    => 'Présentiel/Visio',
			'payment_terms'   => '',
			'currency'        => 'FCFA',
			'order_to'        => 'CIFEB',
			'bank_bic'        => 'CORICIAB',
			'bank_code'       => 'CI166',
			'bank_guichet'    => '01020',
			'bank_account'    => '012930924101',
			'bank_rib'        => '85',
			'bank_iban'       => 'CI93 CI16 6010 2001 2930 9241 0185',
			'footer'          => "CIFEB (Cabinet International de Formation et d'Expertise Bancaire) SARL\nBureau Afrique de l'Ouest – Abidjan – Cocody Angré Château - République de COTE D'IVOIRE\nRCCM : CI–ABJ–03-2021-B12-02424 / CC : 2142141 X / Cpte Bancaire : 012930924101 85 – BIC : CORICIAB\nTel : (+225) 2722 576 575 — Mob : 0102 564 124 / Email : commercial@cifeb.net / cifeb.commerciale@gmail.com",
			'mail_from_name'  => 'CIFEB – La Comptabilité',
			'mail_from_email' => 'cifeb.commerciale@gmail.com',
			'mail_cc'         => '',
			'mail_subject'    => 'Votre facture proforma {numero} – CIFEB',
			'mail_body'       => "Bonjour,\n\nSuite à votre demande de formation « {theme} », veuillez trouver ci-joint la facture proforma n° {numero} d'un montant de {montant}, établie au nom de {entreprise}.\n\nNous restons à votre entière disposition pour tout complément d'information.\n\nCordialement,\nLa Comptabilité\nCIFEB – L'Expertise Bancaire",
			'notify_admin'    => '1',
			'notify_email'    => get_option( 'admin_email' ),
			'smtp_host'       => '',
			'smtp_port'       => '587',
			'smtp_secure'     => 'tls',
			'smtp_user'       => '',
			'smtp_pass'       => '',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : '';
	}
}
