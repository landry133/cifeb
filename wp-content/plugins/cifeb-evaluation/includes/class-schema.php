<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Définition unique de la grille (formulaire, base, administration, statistiques).
 */
class CIFEB_EVA_Schema {

	public static function reasons() {
		return array(
			'planned'   => 'Formation prévue par votre entreprise',
			'reinforce' => 'Utile pour renforcer vos compétences dans votre poste actuel',
			'newskills' => 'Utile pour acquérir de nouvelles compétences',
			'career'    => 'Utile pour votre évolution professionnelle',
		);
	}

	/** Critères notés de 1 à 4. */
	public static function criteria() {
		return array(
			'r1' => 'Communication des objectifs et du programme avant la formation',
			'r2' => 'Organisation et déroulement de la formation',
			'r3' => 'Composition du groupe (nombre de participants, niveaux homogènes)',
			'r4' => 'Adéquation des moyens matériels mis à disposition',
			'r5' => 'Conformité de la formation dispensée au programme',
			'r6' => 'Clarté du contenu',
			'r7' => 'Qualité des supports pédagogiques',
			'r8' => 'Animation de la formation par le ou les intervenants',
			'r9' => 'Progression de la formation (durée, rythme, alternance théorie/pratique)',
		);
	}

	/** Libellés courts pour les graphiques. */
	public static function criteria_short() {
		return array(
			'r1' => 'Objectifs & programme communiqués',
			'r2' => 'Organisation & déroulement',
			'r3' => 'Composition du groupe',
			'r4' => 'Moyens matériels',
			'r5' => 'Conformité au programme',
			'r6' => 'Clarté du contenu',
			'r7' => 'Supports pédagogiques',
			'r8' => 'Animation par les intervenants',
			'r9' => 'Progression (durée, rythme)',
		);
	}

	public static function criteria_scale() {
		return array( 1 => 'Insatisfaisant', 2 => 'Peu satisfaisant', 3 => 'Satisfaisant', 4 => 'Très satisfaisant' );
	}

	public static function satisfaction() {
		return array(
			's1' => 'La formation a-t-elle répondu à vos attentes initiales ?',
			's2' => 'Pensez-vous avoir atteint les objectifs pédagogiques prévus lors de la formation ?',
			's3' => 'Estimez-vous que la formation était en adéquation avec le métier ou les réalités du secteur ?',
			's4' => 'Recommanderiez-vous ce stage à une personne exerçant le même métier que vous ?',
		);
	}

	public static function satisfaction_short() {
		return array(
			's1' => 'Répond aux attentes initiales',
			's2' => 'Objectifs pédagogiques atteints',
			's3' => 'Adéquation au métier / secteur',
			's4' => 'Recommanderait le stage',
		);
	}

	public static function satisfaction_scale() {
		return array( 1 => 'Non, pas du tout', 2 => 'Non, pas vraiment', 3 => 'Oui, en partie', 4 => 'Oui, tout à fait' );
	}

	/** Couleur selon la note moyenne sur 4. */
	public static function color_for( $avg ) {
		if ( $avg >= 3.5 ) {
			return '#15803d';
		}
		if ( $avg >= 3 ) {
			return '#16a34a';
		}
		if ( $avg >= 2.5 ) {
			return '#f59e0b';
		}
		return '#dc2626';
	}
}
