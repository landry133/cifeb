<?php
/**
 * Plugin Name: CIFEB Newsletter Footer
 * Description: Mise en forme du formulaire du module Newsletter dans le pied de page.
 * Version:     1.1.0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
add_action(
	'wp_head',
	function () {
		echo '<style id="cifeb-newsletter-footer">
#footer_bottom .widget_newsletterwidget .tnp-field{margin:0 0 10px}
#footer_bottom .widget_newsletterwidget .tnp-field label{color:#fff;font-size:13px}
#footer_bottom .widget_newsletterwidget .tnp-field-firstname,#footer_bottom .widget_newsletterwidget .tnp-field-email{max-width:340px}
#footer_bottom .widget_newsletterwidget input.tnp-name,#footer_bottom .widget_newsletterwidget input.tnp-email{width:100%;box-sizing:border-box;padding:10px 12px;border:0;border-radius:4px;color:#222;background:#fff}
#footer_bottom .widget_newsletterwidget .tnp-privacy-field label{display:flex;gap:8px;align-items:flex-start}
#footer_bottom .widget_newsletterwidget input.tnp-submit{background:#c8102e;color:#fff;border:0;border-radius:4px;padding:10px 24px;cursor:pointer}
#footer_bottom .widget_newsletterwidget input.tnp-submit:hover{background:#a50d26}
</style>';
	},
	99
);
