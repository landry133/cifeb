<?php
/**
 * Plugin Name: CIFEB WhatsApp
 * Description: Bouton WhatsApp flottant (en bas à droite) pour lancer une conversation avec le numéro configuré.
 * Version:     1.0.0
 * Text Domain: cifeb-whatsapp
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIFEB_WA_VER', '1.0.0' );
define( 'CIFEB_WA_URL', plugin_dir_url( __FILE__ ) );

class CIFEB_WhatsApp {

	const OPTION = 'cifeb_wa_settings';

	public static function defaults() {
		return array(
			'enabled'  => '1',
			'number'   => '+2250102564124',
			'message'  => 'Bonjour CIFEB, je souhaite obtenir des informations sur vos formations.',
			'label'    => 'Discutez avec nous',
			'position' => 'right',
		);
	}

	public static function opts() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() );
	}

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 50 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cifeb_wa_save', array( __CLASS__, 'save' ) );
		register_activation_hook( CIFEB_WA_FILE, function () {
			add_option( self::OPTION, self::defaults() );
		} );
	}

	/** Numéro au format international sans « + » ni espaces. */
	public static function digits( $number ) {
		return preg_replace( '/\D+/', '', (string) $number );
	}

	public static function assets() {
		$o = self::opts();
		if ( '1' !== $o['enabled'] || '' === self::digits( $o['number'] ) ) {
			return;
		}
		wp_enqueue_style( 'cifeb-wa', CIFEB_WA_URL . 'assets/whatsapp.css', array(), CIFEB_WA_VER );
	}

	public static function render() {
		$o      = self::opts();
		$digits = self::digits( $o['number'] );
		if ( '1' !== $o['enabled'] || '' === $digits || is_admin() ) {
			return;
		}
		$url = 'https://wa.me/' . $digits;
		if ( '' !== trim( $o['message'] ) ) {
			$url .= '?text=' . rawurlencode( $o['message'] );
		}
		$side = 'left' === $o['position'] ? 'left' : 'right';
		?>
		<a class="cifeb-wa cifeb-wa-<?php echo esc_attr( $side ); ?>" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $o['label'] ? $o['label'] : 'WhatsApp' ); ?>">
			<span class="cifeb-wa-label"><?php echo esc_html( $o['label'] ); ?></span>
			<span class="cifeb-wa-icon" aria-hidden="true">
				<svg viewBox="0 0 32 32" width="30" height="30" focusable="false"><path fill="#fff" d="M16.003 3C9.38 3 4 8.38 4 15c0 2.35.68 4.63 1.97 6.6L4 29l7.6-1.94A11.93 11.93 0 0 0 16 27c6.62 0 12-5.38 12-12S22.62 3 16.003 3zm0 21.8c-1.9 0-3.76-.52-5.38-1.5l-.39-.23-4.51 1.15 1.2-4.4-.25-.4A9.77 9.77 0 0 1 6.2 15c0-5.42 4.4-9.82 9.8-9.82 5.42 0 9.82 4.4 9.82 9.82 0 5.4-4.4 9.8-9.82 9.8zm5.4-7.34c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.25-.46-2.38-1.47-.88-.78-1.47-1.75-1.64-2.05-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35z"/></svg>
			</span>
		</a>
		<?php
	}

	/* ---------- Réglages ---------- */

	public static function menu() {
		add_options_page( 'Bouton WhatsApp', 'WhatsApp', 'manage_options', 'cifeb-whatsapp', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = self::opts();
		?>
		<div class="wrap">
			<h1>Bouton WhatsApp flottant</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Réglages enregistrés.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cifeb_wa_save">
				<?php wp_nonce_field( 'cifeb_wa_save' ); ?>
				<table class="form-table">
					<tr><th>Afficher le bouton</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( $o['enabled'], '1' ); ?>> Oui, sur toutes les pages du site</label></td></tr>
					<tr><th><label for="wa-number">Numéro WhatsApp</label></th><td><input type="text" id="wa-number" name="number" value="<?php echo esc_attr( $o['number'] ); ?>" class="regular-text"><p class="description">Format international, avec l’indicatif pays (ex. +2250102564124).</p></td></tr>
					<tr><th><label for="wa-message">Message pré-rempli</label></th><td><textarea id="wa-message" name="message" rows="3" class="large-text"><?php echo esc_textarea( $o['message'] ); ?></textarea><p class="description">Texte déjà saisi dans WhatsApp quand le visiteur clique. Il peut le modifier.</p></td></tr>
					<tr><th><label for="wa-label">Libellé (au survol)</label></th><td><input type="text" id="wa-label" name="label" value="<?php echo esc_attr( $o['label'] ); ?>" class="regular-text"></td></tr>
					<tr><th>Position</th><td><select name="position"><option value="right" <?php selected( $o['position'], 'right' ); ?>>En bas à droite</option><option value="left" <?php selected( $o['position'], 'left' ); ?>>En bas à gauche</option></select></td></tr>
				</table>
				<?php submit_button( 'Enregistrer' ); ?>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé.', 403 );
		}
		check_admin_referer( 'cifeb_wa_save' );
		$number = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
		update_option(
			self::OPTION,
			array(
				'enabled'  => ! empty( $_POST['enabled'] ) ? '1' : '0',
				'number'   => $number,
				'message'  => isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '',
				'label'    => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
				'position' => ( isset( $_POST['position'] ) && 'left' === $_POST['position'] ) ? 'left' : 'right',
			)
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=cifeb-whatsapp&saved=1' ) );
		exit;
	}
}

define( 'CIFEB_WA_FILE', __FILE__ );
CIFEB_WhatsApp::init();
