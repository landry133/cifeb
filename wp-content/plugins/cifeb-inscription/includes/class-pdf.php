<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF du formulaire d'inscription rempli (3 pages, d'après le modèle CIFEB).
 */
class CIFEB_INS_PDF {

	private static function e( $s ) {
		return nl2br( esc_html( (string) $s ) );
	}

	private static function logo() {
		$p = CIFEB_INS_DIR . 'assets/logo-cifeb.png';
		return file_exists( $p ) ? 'data:image/png;base64,' . base64_encode( file_get_contents( $p ) ) : '';
	}

	/** Ligne « Libellé : valeur » (une ou deux paires). */
	private static function row( $r, $pairs ) {
		$o = '<table class="rw"><tr>';
		foreach ( $pairs as $i => $key ) {
			$label = CIFEB_INS_Schema::fields()[ $key ]['label'];
			$o    .= '<td class="lb">' . esc_html( $label ) . ' :</td><td class="vl">' . self::e( $r->$key ) . '</td>';
			if ( $i < count( $pairs ) - 1 ) {
				$o .= '<td class="gap"></td>';
			}
		}
		return $o . '</tr></table>';
	}

	private static function wide( $r, $key ) {
		$label = CIFEB_INS_Schema::fields()[ $key ]['label'];
		return '<div class="lw">' . esc_html( $label ) . ' :</div><div class="vw">' . ( '' !== (string) $r->$key ? self::e( $r->$key ) : '&nbsp;' ) . '</div>';
	}

	private static function header( $title ) {
		return '<table class="hd"><tr><td><img src="' . self::logo() . '" style="height:105px;margin:-18px 0 -20px -16px"></td></tr></table><div class="bar">' . esc_html( $title ) . '</div>';
	}

	public static function html( $r ) {
		$cond = CIFEB_INS_Schema::conditions();
		$foot = CIFEB_INS_Schema::footer_lines();
		$date = mysql2date( 'd/m/Y à H\hi', $r->created_at );

		$modes = '';
		foreach ( CIFEB_INS_Schema::payment_modes() as $m ) {
			$chosen = ( $r->payment_mode === $m );
			$modes .= '<li' . ( $chosen ? ' class="chosen"' : '' ) . '>' . esc_html( $m ) . ( $chosen ? ' &nbsp;<span class="tick">(mode choisi)</span>' : '' ) . '</li>';
		}

		ob_start();
		?>
<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>
	@page { margin: 26px 34px 78px 34px; }
	body { font-family: "Times", serif; font-size: 11.5px; color: #000; }
	table { border-collapse: collapse; width: 100%; }
	.hd td { padding: 0 0 6px 0; }
	.bar { background: #0b2a6b; color: #fff; text-align: center; font-weight: bold; font-size: 22px; padding: 7px 0; margin-bottom: 16px; }
	.sec { text-align: center; color: #1a56a3; font-weight: bold; font-size: 13px; margin: 8px 0 12px; }
	.col { width: 50%; vertical-align: top; padding: 0 10px; }
	.ci-h { color: #1a56a3; font-size: 12.5px; margin: 12px 0 4px; }
	.ci-sh { color: #1a56a3; font-size: 12px; margin: 8px 0 2px 14px; }
	.ci-p { margin: 0 0 6px; line-height: 1.35; font-size: 11.2px; }
	.ci-pb { font-weight: bold; font-size: 12px; }
	.ci-ul { margin: 0 0 6px 14px; padding: 0; font-size: 11.2px; line-height: 1.35; }
	.rw { margin: 7px 0; }
	.rw td { padding: 3px 0; vertical-align: bottom; }
	.lb { font-weight: bold; white-space: nowrap; padding-right: 8px !important; font-size: 12px; }
	.vl { border-bottom: 1px dotted #000; width: 100%; font-family: Helvetica, Arial, sans-serif; font-size: 11px; }
	.gap { width: 18px; }
	.lw { font-weight: bold; font-size: 12px; margin: 12px 0 2px; }
	.vw { border-bottom: 1px dotted #000; font-family: Helvetica, Arial, sans-serif; font-size: 11px; min-height: 16px; padding: 2px 0; }
	.mot { border: 1px dotted #000; padding: 8px; min-height: 120px; font-family: Helvetica, Arial, sans-serif; font-size: 11px; line-height: 1.5; margin-top: 4px; }
	.ul-h { color: #1a56a3; font-weight: bold; font-size: 13px; text-decoration: underline; margin: 18px 0 6px; }
	.note { font-size: 11.5px; line-height: 1.5; }
	.modes { margin: 4px 0 0 18px; padding: 0; font-weight: bold; line-height: 1.7; }
	.modes li.chosen { color: #0b2a6b; }
	.tick { color: #c8102e; font-size: 10px; font-style: italic; }
	.meta { margin-top: 22px; color: #1a56a3; font-style: italic; font-weight: bold; }
	.footer { position: fixed; bottom: -58px; left: 0; right: 0; text-align: center; font-size: 8.8px; line-height: 11px; color: #222; }
	.pn:after { content: counter(page); color: #4a78b5; font-weight: bold; font-size: 12px; }
</style></head><body>

<div class="footer"><span class="pn"></span><br><?php echo implode( '<br>', array_map( 'esc_html', $foot ) ); ?></div>

<?php echo self::header( 'FORMULAIRE D’INSCRIPTION' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<div class="sec">CONDITIONS GENERALES</div>
<table><tr>
	<td class="col"><?php echo CIFEB_INS_Schema::render_blocks( $cond[0] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
	<td class="col"><?php echo CIFEB_INS_Schema::render_blocks( $cond[1] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
</tr></table>

<div style="page-break-before:always"></div>
<?php echo self::header( 'INFORMATIONS DU CLIENT' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<?php
echo self::row( $r, array( 'institution' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'last_name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'first_name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'job' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'phone', 'whatsapp' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'email' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'address' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::wide( $r, 'convention_name' ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::wide( $r, 'invoice_to' ); // phpcs:ignore WordPress.Security.EscapeOutput
?>
<div class="ul-h">FACTURATION</div>
<div class="note">Une facture est envoyée au client dès réception du formulaire d’inscription.<br>Les pauses-café et déjeuners sont inclus dans les frais de nos formations.</div>
<div class="ul-h">REGLEMENT</div>
<ul class="modes"><?php echo $modes; // phpcs:ignore WordPress.Security.EscapeOutput ?></ul>
<div class="meta">Joindre obligatoirement pour chaque personne inscrite « INFORMATIONS DU PARTICIPANT ».</div>
<div class="note" style="margin-top:14px;font-size:10.5px;color:#444">Inscription n° <?php echo (int) $r->id; ?> reçue le <?php echo esc_html( $date ); ?> – conditions générales acceptées en ligne.</div>

<div style="page-break-before:always"></div>
<?php echo self::header( 'INFORMATIONS DU PARTICIPANT' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<div class="ul-h" style="margin-top:4px">FORMATION / CERTIFICATION</div>
<?php
echo self::row( $r, array( 'formation1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'dates1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'formation2' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'dates2' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
?>
<div class="ul-h">COORDONNEES</div>
<?php
echo self::row( $r, array( 'p_last_name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'p_first_name' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'p_phone', 'p_whatsapp' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'p_email' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'seniority' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'p_degree' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
echo self::row( $r, array( 'p_job' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
?>
<div class="lw">Motivations qui conduisent à cette demande d’inscription et thème(s) de formation qui intéresse(nt) plus particulièrement :</div>
<div class="mot"><?php echo self::e( $r->motivation ); ?></div>
</body></html>
		<?php
		return ob_get_clean();
	}

	public static function render( $r ) {
		$tmp = CIFEB_INS_DB::storage_dir() . '/tmp';
		if ( ! is_dir( $tmp ) ) {
			wp_mkdir_p( $tmp );
		}
		$opts = new Options();
		$opts->set( 'isRemoteEnabled', false );
		$opts->set( 'isPhpEnabled', false );
		$opts->set( 'defaultFont', 'Times' );
		$opts->set( 'tempDir', $tmp );
		$opts->set( 'fontCache', $tmp );
		$opts->set( 'chroot', array( CIFEB_INS_DIR, CIFEB_INS_DB::storage_dir() ) );
		$pdf = new Dompdf( $opts );
		$pdf->loadHtml( self::html( $r ), 'UTF-8' );
		$pdf->setPaper( 'A4', 'portrait' );
		$pdf->render();
		return $pdf->output();
	}

	/** Génère et enregistre le PDF ; retourne le nom de fichier ou '' en cas d'échec. */
	public static function generate( $id ) {
		$r = CIFEB_INS_DB::get( $id );
		if ( ! $r ) {
			return '';
		}
		try {
			$content = self::render( $r );
		} catch ( \Throwable $e ) {
			return '';
		}
		$name = $r->pdf_file ? basename( $r->pdf_file ) : sanitize_file_name( 'inscription-' . $r->id . '-' . wp_generate_password( 10, false ) . '.pdf' );
		file_put_contents( CIFEB_INS_DB::storage_dir() . '/' . $name, $content );
		CIFEB_INS_DB::update( $id, array( 'pdf_file' => $name ) );
		return $name;
	}

	public static function path( $r ) {
		if ( ! $r || ! $r->pdf_file ) {
			return '';
		}
		$p = CIFEB_INS_DB::storage_dir() . '/' . basename( $r->pdf_file );
		return file_exists( $p ) ? $p : '';
	}
}
