<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administration : statistiques, réponses, détails, export CSV.
 */
class CIFEB_EVA_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_cifeb_eva_details', array( __CLASS__, 'ajax_details' ) );
		add_action( 'wp_ajax_cifeb_eva_resend', array( __CLASS__, 'ajax_resend' ) );
		add_action( 'admin_post_cifeb_eva_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_cifeb_eva_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_cifeb_eva_csv', array( __CLASS__, 'export_csv' ) );
	}

	private static function check() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
	}

	public static function menu() {
		add_menu_page( 'Évaluations à chaud', 'Évaluations', self::CAP, 'cifeb-evaluations', array( 'CIFEB_EVA_Stats', 'render' ), 'dashicons-star-filled', 28 );
		add_submenu_page( 'cifeb-evaluations', 'Statistiques des évaluations', 'Statistiques', self::CAP, 'cifeb-evaluations', array( 'CIFEB_EVA_Stats', 'render' ) );
		add_submenu_page( 'cifeb-evaluations', 'Réponses aux évaluations', 'Réponses', self::CAP, 'cifeb-evaluations-list', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'cifeb-evaluations', 'Réglages des évaluations', 'Réglages', self::CAP, 'cifeb-evaluations-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'cifeb-evaluations' ) ) {
			return;
		}
		wp_enqueue_style( 'cifeb-eva-admin', CIFEB_EVA_URL . 'assets/admin.css', array(), CIFEB_EVA_VERSION );
		wp_enqueue_script( 'cifeb-eva-admin', CIFEB_EVA_URL . 'assets/admin.js', array(), CIFEB_EVA_VERSION, true );
		wp_localize_script( 'cifeb-eva-admin', 'CIFEB_EVA', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'cifeb_eva' ) ) );
	}

	/* ---------- Liste ---------- */

	public static function page_list() {
		self::check();
		$formation = isset( $_GET['formation'] ) ? sanitize_text_field( wp_unslash( $_GET['formation'] ) ) : '';
		$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per       = 20;
		$res       = CIFEB_EVA_DB::query( array( 'formation' => $formation, 'search' => $search, 'paged' => $paged, 'per_page' => $per ) );
		$pages     = (int) ceil( $res['total'] / $per );
		$base      = admin_url( 'admin.php?page=cifeb-evaluations-list' );
		$reco      = CIFEB_EVA_Schema::satisfaction_scale();
		$csv       = wp_nonce_url( add_query_arg( array( 'action' => 'cifeb_eva_csv', 'formation' => rawurlencode( $formation ) ), admin_url( 'admin-post.php' ) ), 'cifeb_eva_csv' );
		?>
		<div class="wrap cifeb-eva-wrap">
			<h1 class="wp-heading-inline">Réponses aux évaluations</h1>
			<a href="<?php echo esc_url( $csv ); ?>" class="page-title-action">Exporter en CSV</a>
			<hr class="wp-header-end">
			<?php if ( isset( $_GET['msg'] ) && 'deleted' === $_GET['msg'] ) : ?><div class="notice notice-success is-dismissible"><p>Évaluation supprimée.</p></div><?php endif; ?>

			<form method="get" class="cifeb-eva-filters">
				<input type="hidden" name="page" value="cifeb-evaluations-list">
				<label>Formation
					<select name="formation">
						<option value="">Toutes les formations</option>
						<?php foreach ( CIFEB_EVA_DB::formations() as $f ) : ?>
							<option value="<?php echo esc_attr( $f ); ?>" <?php selected( $formation, $f ); ?>><?php echo esc_html( $f ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label>Recherche <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Participant, intervenant…"></label>
				<button class="button button-primary">Filtrer</button>
				<span class="cifeb-eva-count"><?php echo (int) $res['total']; ?> réponse(s)</span>
			</form>

			<table class="wp-list-table widefat fixed striped cifeb-eva-table">
				<thead><tr>
					<th style="width:110px">Date</th><th>Participant</th><th>Formation</th><th>Intervenant(s)</th>
					<th style="width:80px" class="c">Note /10</th><th style="width:90px" class="c">Critères /4</th><th style="width:130px">Recommande</th><th style="width:60px" class="c">E-mail</th><th style="width:190px">Actions</th>
				</tr></thead>
				<tbody>
				<?php if ( ! $res['rows'] ) : ?>
					<tr><td colspan="9" class="cifeb-eva-empty">Aucune évaluation trouvée.</td></tr>
				<?php endif; ?>
				<?php foreach ( $res['rows'] as $r ) : ?>
					<?php
					$vals = array();
					foreach ( array_keys( CIFEB_EVA_Schema::criteria() ) as $k ) {
						$vals[] = $r->$k;
					}
					$vals = array_filter( $vals, function ( $v ) {
						return null !== $v;
					} );
					$cavg = $vals ? array_sum( $vals ) / count( $vals ) : null;
					?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
						<td><strong><?php echo esc_html( $r->participant ); ?></strong><?php echo $r->email ? '<br><small>' . esc_html( $r->email ) . '</small>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><?php echo esc_html( $r->formation ); ?><?php echo $r->date_from ? '<br><small>du ' . esc_html( mysql2date( 'd/m/Y', $r->date_from ) ) . ( $r->date_to ? ' au ' . esc_html( mysql2date( 'd/m/Y', $r->date_to ) ) : '' ) . '</small>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><?php echo esc_html( $r->trainers ); ?></td>
						<td class="c"><?php echo null !== $r->overall_score ? CIFEB_EVA_Stats::pill( (int) $r->overall_score, $r->overall_score * 0.4 ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="c"><?php echo null !== $cavg ? CIFEB_EVA_Stats::pill( number_format( $cavg, 2, ',', '' ), $cavg ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><?php echo esc_html( $r->s4 ? $reco[ (int) $r->s4 ] : '—' ); ?></td>
						<td class="c" data-mail="<?php echo (int) $r->id; ?>"><?php echo $r->mail_sent ? '<span class="cifeb-eva-ok" title="Notification envoyée">✔</span>' : '<span class="cifeb-eva-ko" title="' . esc_attr( $r->mail_error ? $r->mail_error : 'Non envoyée' ) . '">✖</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="cifeb-eva-actions">
							<button type="button" class="button button-primary cifeb-eva-details" data-id="<?php echo (int) $r->id; ?>">Voir les réponses</button>
							<a class="button button-link-delete" onclick="return confirm('Supprimer définitivement cette évaluation ?');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cifeb_eva_delete&id=' . (int) $r->id ), 'cifeb_eva_delete_' . (int) $r->id ) ); ?>">Supprimer</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( array( 'paged' => '%#%', 'formation' => rawurlencode( $formation ), 's' => rawurlencode( $search ) ), $base ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $pages,
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>

		<div class="cifeb-eva-modal" id="cifeb-eva-modal" hidden>
			<div class="cifeb-eva-dialog" role="dialog" aria-modal="true" aria-labelledby="cifeb-eva-d-title">
				<div class="cifeb-eva-dhead"><h2 id="cifeb-eva-d-title">Détail de l’évaluation</h2><button type="button" class="cifeb-eva-x" data-close aria-label="Fermer">×</button></div>
				<div class="cifeb-eva-dbody" id="cifeb-eva-d-body"></div>
				<div class="cifeb-eva-dfoot"><span id="cifeb-eva-flash" class="cifeb-eva-flash"></span><button type="button" class="button" id="cifeb-eva-resend">Renvoyer la notification</button><button type="button" class="button button-primary" data-close>Fermer</button></div>
			</div>
		</div>
		<?php
	}

	/* ---------- AJAX détails ---------- */

	public static function ajax_details() {
		check_ajax_referer( 'cifeb_eva', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$r = CIFEB_EVA_DB::get( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		if ( ! $r ) {
			wp_send_json_error( array( 'message' => 'Évaluation introuvable.' ) );
		}
		$reasons = array();
		$labels  = CIFEB_EVA_Schema::reasons();
		foreach ( explode( ',', (string) $r->reasons ) as $k ) {
			if ( isset( $labels[ $k ] ) ) {
				$reasons[] = $labels[ $k ];
			}
		}
		$crit = array();
		foreach ( CIFEB_EVA_Schema::criteria() as $k => $l ) {
			$crit[] = array( 'label' => $l, 'value' => null === $r->$k ? null : (int) $r->$k );
		}
		$sat = array();
		foreach ( CIFEB_EVA_Schema::satisfaction() as $k => $l ) {
			$sat[] = array( 'label' => $l, 'value' => null === $r->$k ? null : (int) $r->$k );
		}
		wp_send_json_success(
			array(
				'id'         => (int) $r->id,
				'title'      => 'Évaluation n°' . (int) $r->id . ' – ' . $r->participant,
				'info'       => array(
					array( 'Participant', $r->participant ),
					array( 'E-mail', (string) $r->email ),
					array( 'Formation', $r->formation ),
					array( 'Intervenant(s)', (string) $r->trainers ),
					array( 'Déroulée du', $r->date_from ? mysql2date( 'd/m/Y', $r->date_from ) : '' ),
					array( 'Au', $r->date_to ? mysql2date( 'd/m/Y', $r->date_to ) : '' ),
					array( 'Reçue le', mysql2date( 'd/m/Y à H:i', $r->created_at ) ),
				),
				'reasons'    => $reasons,
				'criteria'   => $crit,
				'scale1'     => CIFEB_EVA_Schema::criteria_scale(),
				'overall'    => null === $r->overall_score ? null : (int) $r->overall_score,
				'oc'         => (string) $r->overall_comment,
				'satisf'     => $sat,
				'scale2'     => CIFEB_EVA_Schema::satisfaction_scale(),
				'sc'         => (string) $r->sat_comment,
			)
		);
	}

	public static function ajax_resend() {
		check_ajax_referer( 'cifeb_eva', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$res = CIFEB_EVA_Mailer::notify( $id );
		if ( true !== $res ) {
			wp_send_json_error( array( 'message' => 'Échec de l’envoi : ' . $res ) );
		}
		wp_send_json_success( array( 'message' => 'Notification renvoyée.', 'id' => $id ) );
	}

	/* ---------- Réglages ---------- */

	public static function page_settings() {
		self::check();
		$s = CIFEB_EVA_DB::settings();
		?>
		<div class="wrap cifeb-eva-wrap">
			<h1>Réglages des évaluations</h1>
			<?php if ( isset( $_GET['msg'] ) && 'saved' === $_GET['msg'] ) : ?><div class="notice notice-success is-dismissible"><p>Réglages enregistrés.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cifeb_eva_save_settings">
				<?php wp_nonce_field( 'cifeb_eva_settings' ); ?>
				<table class="form-table">
					<tr><th>Notification</th><td><label><input type="checkbox" name="notify" value="1" <?php checked( $s['notify'], '1' ); ?>> Envoyer un e-mail à chaque nouvelle évaluation</label></td></tr>
					<tr><th><label for="eva-rec">Destinataires</label></th><td><textarea id="eva-rec" name="recipients" rows="3" class="large-text"><?php echo esc_textarea( $s['recipients'] ); ?></textarea><p class="description">Adresses séparées par une virgule.</p></td></tr>
					<tr><th><label for="eva-low">Alerte note faible</label></th><td><input type="number" id="eva-low" name="low_alert" min="-1" max="10" value="<?php echo esc_attr( $s['low_alert'] ); ?>" class="small-text"> / 10<p class="description">Quand la note globale est inférieure ou égale à cette valeur, l’objet de l’e-mail commence par « ⚠ » et un bandeau d’alerte est ajouté. Mettez -1 pour désactiver.</p></td></tr>
				</table>
				<?php submit_button( 'Enregistrer' ); ?>
			</form>
			<p class="description">Shortcode du formulaire : <code>[cifeb_evaluation_form]</code><br>L’expéditeur et le serveur SMTP sont ceux configurés dans <em>Proforma CIFEB › Réglages</em>.</p>
		</div>
		<?php
	}

	public static function save_settings() {
		self::check();
		check_admin_referer( 'cifeb_eva_settings' );
		$low = isset( $_POST['low_alert'] ) ? (int) $_POST['low_alert'] : 5;
		update_option(
			CIFEB_EVA_DB::OPTION,
			array(
				'notify'     => ! empty( $_POST['notify'] ) ? '1' : '0',
				'recipients' => isset( $_POST['recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['recipients'] ) ) : '',
				'low_alert'  => (string) max( -1, min( 10, $low ) ),
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-evaluations-settings&msg=saved' ) );
		exit;
	}

	/* ---------- admin-post ---------- */

	public static function delete() {
		self::check();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cifeb_eva_delete_' . $id );
		CIFEB_EVA_DB::delete( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-evaluations-list&msg=deleted' ) );
		exit;
	}

	public static function export_csv() {
		self::check();
		check_admin_referer( 'cifeb_eva_csv' );
		$formation = isset( $_GET['formation'] ) ? sanitize_text_field( wp_unslash( rawurldecode( $_GET['formation'] ) ) ) : '';
		$rows      = CIFEB_EVA_DB::all( array( 'formation' => $formation ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="evaluations-cifeb-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$head = array( 'N°', 'Date', 'Participant', 'E-mail', 'Formation', 'Du', 'Au', 'Intervenant(s)', 'Raisons' );
		foreach ( CIFEB_EVA_Schema::criteria_short() as $l ) {
			$head[] = $l;
		}
		$head[] = 'Note globale /10';
		$head[] = 'Commentaires (qualité)';
		foreach ( CIFEB_EVA_Schema::satisfaction_short() as $l ) {
			$head[] = $l;
		}
		$head[] = 'Commentaires (satisfaction)';
		fputcsv( $out, $head, ';' );
		$reasons = CIFEB_EVA_Schema::reasons();
		foreach ( $rows as $r ) {
			$rs = array();
			foreach ( explode( ',', (string) $r->reasons ) as $k ) {
				if ( isset( $reasons[ $k ] ) ) {
					$rs[] = $reasons[ $k ];
				}
			}
			$line = array( $r->id, $r->created_at, $r->participant, $r->email, $r->formation, $r->date_from, $r->date_to, $r->trainers, implode( ' | ', $rs ) );
			foreach ( array_keys( CIFEB_EVA_Schema::criteria() ) as $k ) {
				$line[] = $r->$k;
			}
			$line[] = $r->overall_score;
			$line[] = $r->overall_comment;
			foreach ( array_keys( CIFEB_EVA_Schema::satisfaction() ) as $k ) {
				$line[] = $r->$k;
			}
			$line[] = $r->sat_comment;
			fputcsv( $out, $line, ';' );
		}
		fclose( $out );
		exit;
	}
}
