<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Définition unique des champs et du texte des conditions (formulaire, base, PDF, admin).
 */
class CIFEB_INS_Schema {

	/** Sections et champs. span : 1, 2 ou 3 colonnes de la grille. */
	public static function sections() {
		return array(
			'client'      => array(
				'title'  => 'Informations du client',
				'fields' => array(
					'institution'     => array( 'label' => 'Institution', 'type' => 'text', 'req' => true, 'span' => 2 ),
					'job'             => array( 'label' => 'Fonction', 'type' => 'text', 'req' => true ),
					'last_name'       => array( 'label' => 'Nom', 'type' => 'text', 'req' => true ),
					'first_name'      => array( 'label' => 'Prénom', 'type' => 'text', 'req' => true ),
					'email'           => array( 'label' => 'E-mail', 'type' => 'email', 'req' => true ),
					'phone'           => array( 'label' => 'Téléphone', 'type' => 'tel', 'req' => true ),
					'whatsapp'        => array( 'label' => 'WhatsApp', 'type' => 'tel', 'req' => false ),
					'address'         => array( 'label' => 'Adresse', 'type' => 'text', 'req' => true ),
					'convention_name' => array( 'label' => 'Nom à indiquer sur la convention de formation, si différent', 'type' => 'text', 'req' => false, 'span' => 2 ),
					'invoice_to'      => array( 'label' => 'Personne ou institution à qui la facture doit être adressée', 'type' => 'text', 'req' => true, 'span' => 2 ),
				),
			),
			'formation'   => array(
				'title'  => 'Formation / Certification',
				'fields' => array(
					'formation1' => array( 'label' => 'Intitulé 1', 'type' => 'text', 'req' => true, 'span' => 2 ),
					'dates1'     => array( 'label' => 'Date(s)', 'type' => 'text', 'req' => false ),
					'formation2' => array( 'label' => 'Intitulé 2', 'type' => 'text', 'req' => false, 'span' => 2 ),
					'dates2'     => array( 'label' => 'Date(s)', 'type' => 'text', 'req' => false ),
				),
			),
			'participant' => array(
				'title'  => 'Informations du participant',
				'fields' => array(
					'p_last_name'  => array( 'label' => 'Nom', 'type' => 'text', 'req' => true ),
					'p_first_name' => array( 'label' => 'Prénom', 'type' => 'text', 'req' => true ),
					'p_email'      => array( 'label' => 'E-mail', 'type' => 'email', 'req' => true ),
					'p_phone'      => array( 'label' => 'Cel', 'type' => 'tel', 'req' => true ),
					'p_whatsapp'   => array( 'label' => 'WhatsApp', 'type' => 'tel', 'req' => false ),
					'seniority'    => array( 'label' => 'Ancienneté', 'type' => 'text', 'req' => false ),
					'p_degree'     => array( 'label' => 'Formation (diplôme / niveau d’études)', 'type' => 'text', 'req' => false, 'span' => 2 ),
					'p_job'        => array( 'label' => 'Fonction actuellement occupée', 'type' => 'text', 'req' => true ),
					'motivation'   => array( 'label' => 'Motivations qui conduisent à cette demande d’inscription et thème(s) de formation qui vous intéresse(nt) plus particulièrement', 'type' => 'textarea', 'req' => true, 'span' => 3 ),
				),
			),
		);
	}

	public static function payment_modes() {
		return array(
			'Western Union, MoneyGram, Ria ou autres, à la réception de la facture',
			'Virement (RIB indiqué sur la facture)',
			'Chèque (à l’ordre de CIFEB)',
		);
	}

	public static function fields() {
		$all = array();
		foreach ( self::sections() as $s ) {
			$all = array_merge( $all, $s['fields'] );
		}
		return $all;
	}

	/** Conditions générales : blocs h / sh / p / pb / ul. Colonne 1 = sections 1-2, colonne 2 = sections 3-4. */
	public static function conditions() {
		return array(
			array(
				array( 'h', '1. FORMATION INTERBANQUE' ),
				array( 'p', 'Les formations interbanques que nous organisons réunissent des stagiaires de différentes institutions aux dates proposées dans notre calendrier. Nos sessions ne comportent pas plus de 15 participants de manière à faciliter les échanges et à partager des expériences professionnelles.' ),
				array( 'sh', 'a. Inscription' ),
				array( 'p', 'Pour les formations interbanques, une confirmation ainsi qu’une facture et un bon de commande vous seront adressés dès la réception du bulletin d’inscription daté et signé par une personne habilitée, accompagné de son règlement. Minimum 10 jours avant la tenue du séminaire, une convocation est envoyée directement à l’inscrivant ainsi qu’au participant, précisant le lieu, les horaires et les modalités d’accès.' ),
				array( 'sh', 'b. En fin de session' ),
				array(
					'ul',
					array(
						'Une attestation de présence est délivrée au participant.',
						'Une fiche d’évaluation est remplie par chaque stagiaire afin de confirmer la pertinence de la formation et peut être, sur demande, transmise à l’instigateur de la formation.',
						'Une attestation des acquis de compétences est également transmise à l’instigateur de la formation.',
					),
				),
				array( 'h', '2. FORMATION EN INTRA' ),
				array( 'p', 'Les formations en interne sont basées sur les programmes de ce catalogue qui peuvent être adaptés aux besoins spécifiques de chaque institution à des dates définies d’un commun accord. Chaque demande est traitée dans l’esprit d’un service « sur mesure ».' ),
				array( 'p', 'Il vous sera adressé une proposition de formation précisant :' ),
				array(
					'ul',
					array(
						'La formation et son programme ;',
						'La durée et la date d’intervention ;',
						'L’animateur ;',
						'Le lieu ;',
						'Les conditions financières.',
					),
				),
				array( 'p', 'Toute commande définitive est subordonnée à la réception d’un courrier de confirmation. L’envoi de la documentation et la mise au point des derniers détails se font 15 jours avant la tenue de la formation.' ),
			),
			array(
				array( 'h', '3. TARIF' ),
				array( 'p', 'Les prix pratiqués, hors taxes, sont valables jusqu’au 31 décembre de l’année en cours. Ils incluent les pauses-café et déjeuners, les frais pédagogiques et la documentation.' ),
				array( 'p', 'Toutes nos formations sont réglables d’avance à réception de la facture :' ),
				array( 'ul', array( 'Par chèque : à l’ordre de CIFEB ;', 'Par virement bancaire.' ) ),
				array( 'p', 'En cas de règlement par un organisme paritaire de votre choix, nous vous rappelons que si cet organisme ne règle pas dans les délais, nous vous demanderons de pallier son retard en procédant directement au paiement de la prestation et ce en qualité d’ordonnateur.' ),
				array( 'pb', 'Toute formation débutée est due en entier.' ),
				array( 'h', '4. CONDITIONS D’ANNULATION ET DE REPORT' ),
				array( 'p', 'Les annulations doivent nous être confirmées par écrit 7 jours ouvrables au moins avant la date de la formation. Dans le cas contraire, les frais de participation resteront dus en totalité et devront être payés. Néanmoins les participants initialement inscrits pourront se faire remplacer.' ),
				array( 'p', 'Pour toute annulation dans un délai supérieur à 7 jours, les reports seront possibles sur les 12 mois suivants.' ),
				array( 'p', '<strong>CIFEB</strong> se réserve le droit de reporter une session pour préserver un meilleur équilibre dans les groupes ou d’annuler pour des raisons générales d’organisation environ une semaine avant la date de la formation, et pourra proposer au stagiaire qui le désire, de reporter son inscription sur une autre session.', true ),
			),
		);
	}

	/** Rend une colonne de conditions en HTML (déjà échappé). */
	public static function render_blocks( $blocks ) {
		$o = '';
		foreach ( $blocks as $b ) {
			switch ( $b[0] ) {
				case 'h':
					$o .= '<h4 class="ci-h">' . esc_html( $b[1] ) . '</h4>';
					break;
				case 'sh':
					$o .= '<h5 class="ci-sh">' . esc_html( $b[1] ) . '</h5>';
					break;
				case 'p':
					$o .= '<p class="ci-p">' . ( ! empty( $b[2] ) ? wp_kses( $b[1], array( 'strong' => array() ) ) : esc_html( $b[1] ) ) . '</p>';
					break;
				case 'pb':
					$o .= '<p class="ci-p ci-pb">' . esc_html( $b[1] ) . '</p>';
					break;
				case 'ul':
					$o .= '<ul class="ci-ul">';
					foreach ( $b[1] as $li ) {
						$o .= '<li>' . esc_html( $li ) . '</li>';
					}
					$o .= '</ul>';
					break;
			}
		}
		return $o;
	}

	public static function footer_lines() {
		return array(
			'CIFEB (Cabinet International de Formation et d’Expertise Bancaire) SARL',
			'Bureau Afrique de l’Ouest – Abidjan – Cocody Angré Château - République de COTE D’IVOIRE',
			'RCCM : CI–ABJ–03-2021-B12-02424 / CC : 2142141 X / Cpte Bancaire BSIC : CI154 01001 000100077377 40 / BIC : BSAHCIAB',
			'Tel : +225 05 64 90 83 02 — +225 01 02 56 41 24 / Email : infos@cifeb.net / cifeb.commerciale@gmail.com',
		);
	}
}
