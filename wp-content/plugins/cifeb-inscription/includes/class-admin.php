<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administration : liste des inscriptions, popup de détails, PDF, réglages.
 */
class CIFEB_INS_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_cifeb_ins_details', array( __CLASS__, 'ajax_details' ) );
		add_action( 'wp_ajax_cifeb_ins_action', array( __CLASS__, 'ajax_action' ) );
		add_action( 'admin_post_cifeb_ins_pdf', array( __CLASS__, 'stream_pdf' ) );
		add_action( 'admin_post_cifeb_ins_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_cifeb_ins_save_settings', array( __CLASS__, 'save_settings' ) );
	}

	private static function check() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
	}

	public static function menu() {
		$new    = CIFEB_INS_DB::counts()['new'];
		$bubble = $new ? ' <span class="awaiting-mod">' . (int) $new . '</span>' : '';
		add_menu_page( 'Inscriptions CIFEB', 'Inscriptions' . $bubble, self::CAP, 'cifeb-inscriptions', array( 'CIFEB_INS_Dashboard', 'render' ), 'dashicons-id-alt', 27 );
		add_submenu_page( 'cifeb-inscriptions', 'Tableau de bord des inscriptions', 'Tableau de bord', self::CAP, 'cifeb-inscriptions', array( 'CIFEB_INS_Dashboard', 'render' ) );
		add_submenu_page( 'cifeb-inscriptions', 'Inscriptions', 'Toutes les inscriptions' . $bubble, self::CAP, 'cifeb-inscriptions-list', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'cifeb-inscriptions', 'Réglages des inscriptions', 'Réglages', self::CAP, 'cifeb-inscriptions-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'cifeb-inscriptions' ) ) {
			return;
		}
		wp_enqueue_style( 'cifeb-ins-admin', CIFEB_INS_URL . 'assets/admin.css', array(), CIFEB_INS_VERSION );
		wp_enqueue_script( 'cifeb-ins-admin', CIFEB_INS_URL . 'assets/admin.js', array(), CIFEB_INS_VERSION, true );
		wp_localize_script(
			'cifeb-ins-admin',
			'CIFEB_INS',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'cifeb_ins' ),
			)
		);
	}

	private static function pdf_url( $id, $download = false ) {
		return add_query_arg(
			array(
				'action'   => 'cifeb_ins_pdf',
				'id'       => (int) $id,
				'dl'       => $download ? 1 : 0,
				't'        => time(),
				'_wpnonce' => wp_create_nonce( 'cifeb_ins_pdf_' . (int) $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	private static function badge( $status ) {
		$labels = CIFEB_INS_DB::statuses();
		return '<span class="cifeb-ins-badge cifeb-ins-badge-' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	/* ---------- Liste ---------- */

	public static function page_list() {
		self::check();
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per    = 20;
		$res    = CIFEB_INS_DB::query( array( 'status' => $status, 'search' => $search, 'paged' => $paged, 'per_page' => $per ) );
		$counts = CIFEB_INS_DB::counts();
		$pages  = (int) ceil( $res['total'] / $per );
		$base   = admin_url( 'admin.php?page=cifeb-inscriptions-list' );
		?>
		<div class="wrap cifeb-ins-wrap">
			<h1 class="wp-heading-inline">Inscriptions aux formations</h1>
			<hr class="wp-header-end">
			<?php if ( isset( $_GET['msg'] ) && 'deleted' === $_GET['msg'] ) : ?><div class="notice notice-success is-dismissible"><p>Inscription supprimée.</p></div><?php endif; ?>
			<?php if ( isset( $_GET['msg'] ) && 'saved' === $_GET['msg'] ) : ?><div class="notice notice-success is-dismissible"><p>Réglages enregistrés.</p></div><?php endif; ?>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo '' === $status ? 'current' : ''; ?>">Toutes <span class="count">(<?php echo (int) $counts['all']; ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'status', 'new', $base ) ); ?>" class="<?php echo 'new' === $status ? 'current' : ''; ?>">Nouvelles <span class="count">(<?php echo (int) $counts['new']; ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'status', 'processed', $base ) ); ?>" class="<?php echo 'processed' === $status ? 'current' : ''; ?>">Traitées <span class="count">(<?php echo (int) $counts['processed']; ?>)</span></a></li>
			</ul>
			<form method="get" class="search-box">
				<input type="hidden" name="page" value="cifeb-inscriptions-list">
				<?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Institution, nom, e-mail, formation…">
				<button class="button">Rechercher</button>
			</form>

			<table class="wp-list-table widefat fixed striped cifeb-ins-table">
				<thead><tr>
					<th style="width:46px">N°</th><th style="width:110px">Date</th><th>Institution / client</th><th>Participant</th><th>Formation demandée</th>
					<th style="width:100px">Statut</th><th style="width:70px">E-mail</th><th style="width:330px">Actions</th>
				</tr></thead>
				<tbody>
				<?php if ( ! $res['rows'] ) : ?>
					<tr><td colspan="8" class="cifeb-ins-empty">Aucune inscription trouvée.</td></tr>
				<?php endif; ?>
				<?php foreach ( $res['rows'] as $r ) : ?>
					<tr data-id="<?php echo (int) $r->id; ?>">
						<td><?php echo (int) $r->id; ?></td>
						<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
						<td><strong><?php echo esc_html( $r->institution ); ?></strong><br><?php echo esc_html( trim( $r->first_name . ' ' . $r->last_name ) ); ?><br><a href="mailto:<?php echo esc_attr( $r->email ); ?>"><?php echo esc_html( $r->email ); ?></a></td>
						<td><?php echo esc_html( trim( $r->p_first_name . ' ' . $r->p_last_name ) ); ?><br><small><?php echo esc_html( $r->p_phone ); ?></small></td>
						<td><?php echo esc_html( $r->formation1 ); ?><?php echo $r->dates1 ? '<br><small>' . esc_html( $r->dates1 ) . '</small>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="cifeb-ins-status"><?php echo self::badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><?php echo $r->mail_sent ? '<span class="cifeb-ins-ok" title="Notification envoyée">✔</span>' : '<span class="cifeb-ins-ko" title="' . esc_attr( $r->mail_error ? $r->mail_error : 'Non envoyée' ) . '">✖</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="cifeb-ins-actions">
							<button type="button" class="button button-primary cifeb-ins-details" data-id="<?php echo (int) $r->id; ?>">Voir les détails</button>
							<?php if ( $r->pdf_file ) : ?>
								<button type="button" class="button cifeb-ins-pdfbtn" data-url="<?php echo esc_url( self::pdf_url( $r->id ) ); ?>" data-dl="<?php echo esc_url( self::pdf_url( $r->id, true ) ); ?>" data-title="n°<?php echo (int) $r->id; ?>">PDF</button>
							<?php endif; ?>
							<a class="button button-link-delete" onclick="return confirm('Supprimer définitivement cette inscription ?');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cifeb_ins_delete&id=' . (int) $r->id ), 'cifeb_ins_delete_' . (int) $r->id ) ); ?>">Supprimer</a>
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
								'base'      => add_query_arg( 'paged', '%#%', $base ),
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

		<div class="cifeb-ins-modal" id="cifeb-ins-modal-details" hidden>
			<div class="cifeb-ins-dialog" role="dialog" aria-modal="true" aria-labelledby="cifeb-ins-d-title">
				<div class="cifeb-ins-dhead"><h2 id="cifeb-ins-d-title">Détails de l’inscription</h2><button type="button" class="cifeb-ins-x" data-close aria-label="Fermer">×</button></div>
				<div class="cifeb-ins-dbody" id="cifeb-ins-d-body"></div>
				<div class="cifeb-ins-dfoot" id="cifeb-ins-d-foot">
					<button type="button" class="button" data-close>Fermer</button>
					<button type="button" class="button" id="cifeb-ins-regen">Régénérer le PDF</button>
					<button type="button" class="button" id="cifeb-ins-resend">Renvoyer la notification</button>
					<button type="button" class="button" id="cifeb-ins-toggle">Marquer comme traitée</button>
					<button type="button" class="button button-primary" id="cifeb-ins-viewpdf">Voir le PDF</button>
				</div>
			</div>
		</div>
		<div class="cifeb-ins-modal" id="cifeb-ins-modal-pdf" hidden>
			<div class="cifeb-ins-dialog cifeb-ins-dialog-lg" role="dialog" aria-modal="true" aria-labelledby="cifeb-ins-p-title">
				<div class="cifeb-ins-dhead"><h2 id="cifeb-ins-p-title">PDF de l’inscription</h2><button type="button" class="cifeb-ins-x" data-close aria-label="Fermer">×</button></div>
				<iframe id="cifeb-ins-frame" title="PDF de l’inscription"></iframe>
				<div class="cifeb-ins-dfoot">
					<button type="button" class="button" data-close>Fermer</button>
					<a class="button button-primary" id="cifeb-ins-dl" href="#">Télécharger le PDF</a>
				</div>
			</div>
		</div>
		<?php
	}

	/* ---------- AJAX ---------- */

	private static function ajax_guard() {
		check_ajax_referer( 'cifeb_ins', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Accès refusé.' ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$r  = CIFEB_INS_DB::get( $id );
		if ( ! $r ) {
			wp_send_json_error( array( 'message' => 'Inscription introuvable.' ) );
		}
		return $r;
	}

	private static function payload( $r ) {
		$sections = array();
		foreach ( CIFEB_INS_Schema::sections() as $sec ) {
			$rows = array();
			foreach ( $sec['fields'] as $key => $f ) {
				$rows[] = array(
					'label' => $f['label'],
					'value' => (string) $r->$key,
					'wide'  => ( isset( $f['span'] ) && (int) $f['span'] >= 2 ) || 'textarea' === $f['type'],
				);
			}
			$sections[] = array( 'title' => $sec['title'], 'rows' => $rows );
		}
		$sections[] = array(
			'title' => 'Suivi',
			'rows'  => array(
				array( 'label' => 'Mode de règlement choisi', 'value' => (string) $r->payment_mode, 'wide' => true ),
				array( 'label' => 'Conditions générales', 'value' => $r->terms_accepted ? 'Acceptées en ligne' : 'Non acceptées', 'wide' => false ),
				array( 'label' => 'Reçue le', 'value' => mysql2date( 'd/m/Y à H:i', $r->created_at ), 'wide' => false ),
				array( 'label' => 'Notification e-mail', 'value' => $r->mail_sent ? 'Envoyée avec le PDF' : ( 'Non envoyée' . ( $r->mail_error ? ' – ' . $r->mail_error : '' ) ), 'wide' => true ),
				array( 'label' => 'Adresse IP', 'value' => (string) $r->ip, 'wide' => false ),
			),
		);
		return array(
			'id'       => (int) $r->id,
			'title'    => 'Inscription n°' . (int) $r->id . ' – ' . $r->institution,
			'status'   => $r->status,
			'sections' => $sections,
			'pdf'      => $r->pdf_file ? self::pdf_url( $r->id ) : '',
			'download' => $r->pdf_file ? self::pdf_url( $r->id, true ) : '',
		);
	}

	public static function ajax_details() {
		$r = self::ajax_guard();
		wp_send_json_success( self::payload( $r ) );
	}

	/** Actions : regen, resend, toggle. */
	public static function ajax_action() {
		$r      = self::ajax_guard();
		$action = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$msg    = '';
		if ( 'regen' === $action ) {
			$name = CIFEB_INS_PDF::generate( $r->id );
			if ( ! $name ) {
				wp_send_json_error( array( 'message' => 'Échec de la génération du PDF.' ) );
			}
			$msg = 'PDF régénéré.';
		} elseif ( 'resend' === $action ) {
			$res = CIFEB_INS_Form::notify( $r->id );
			if ( true !== $res ) {
				wp_send_json_error( array( 'message' => 'Échec de l’envoi : ' . $res ) );
			}
			$msg = 'Notification renvoyée avec le PDF.';
		} elseif ( 'toggle' === $action ) {
			CIFEB_INS_DB::update( $r->id, array( 'status' => 'processed' === $r->status ? 'new' : 'processed' ) );
			$msg = 'Statut mis à jour.';
		} else {
			wp_send_json_error( array( 'message' => 'Action inconnue.' ) );
		}
		$r = CIFEB_INS_DB::get( $r->id );
		wp_send_json_success( array( 'message' => $msg, 'data' => self::payload( $r ), 'badge' => self::badge( $r->status ) ) );
	}

	/* ---------- admin-post ---------- */

	public static function stream_pdf() {
		self::check();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cifeb_ins_pdf_' . $id );
		$r    = CIFEB_INS_DB::get( $id );
		$path = $r ? CIFEB_INS_PDF::path( $r ) : '';
		if ( ! $path ) {
			wp_die( 'PDF introuvable.', 404 );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( ! empty( $_GET['dl'] ) ? 'attachment' : 'inline' ) . '; filename="Inscription-CIFEB-' . (int) $id . '.pdf"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path );
		exit;
	}

	public static function delete() {
		self::check();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'cifeb_ins_delete_' . $id );
		CIFEB_INS_DB::delete( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-inscriptions-list&msg=deleted' ) );
		exit;
	}

	/* ---------- Réglages ---------- */

	public static function page_settings() {
		self::check();
		$s = CIFEB_INS_DB::settings();
		?>
		<div class="wrap cifeb-ins-wrap">
			<h1>Réglages des inscriptions</h1>
			<?php if ( isset( $_GET['msg'] ) && 'saved' === $_GET['msg'] ) : ?><div class="notice notice-success is-dismissible"><p>Réglages enregistrés.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cifeb_ins_save_settings">
				<?php wp_nonce_field( 'cifeb_ins_settings' ); ?>
				<table class="form-table">
					<tr><th><label for="ins-rec">Destinataires de la notification</label></th><td><textarea id="ins-rec" name="recipients" rows="3" class="large-text"><?php echo esc_textarea( $s['recipients'] ); ?></textarea><p class="description">Adresses séparées par une virgule. Chaque nouvelle inscription leur est envoyée avec le PDF joint.</p></td></tr>
					<tr><th>Copie au client</th><td><label><input type="checkbox" name="send_copy" value="1" <?php checked( $s['send_copy'], '1' ); ?>> Envoyer aussi un accusé de réception avec le PDF à l’adresse e-mail du client</label></td></tr>
				</table>
				<?php submit_button( 'Enregistrer' ); ?>
			</form>
			<p class="description">Shortcode à placer sur une page : <code>[cifeb_inscription_form]</code><br>L’expéditeur et le serveur SMTP sont ceux configurés dans <em>Proforma CIFEB › Réglages</em>.</p>
		</div>
		<?php
	}

	public static function save_settings() {
		self::check();
		check_admin_referer( 'cifeb_ins_settings' );
		update_option(
			CIFEB_INS_DB::OPTION,
			array(
				'recipients' => isset( $_POST['recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['recipients'] ) ) : '',
				'send_copy'  => ! empty( $_POST['send_copy'] ) ? '1' : '0',
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=cifeb-inscriptions-settings&msg=saved' ) );
		exit;
	}
}
