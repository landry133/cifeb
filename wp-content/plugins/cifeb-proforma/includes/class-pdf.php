<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Génération de la facture proforma en PDF (Dompdf).
 */
class CIFEB_PF_PDF {

	/* ---------- Montants ---------- */

	public static function totals( $data ) {
		$sub = 0.0;
		foreach ( (array) ( $data['lines'] ?? array() ) as $l ) {
			$sub += (float) $l['qty'] * (float) $l['pu'];
		}
		$disc = (float) ( $data['discount'] ?? 0 );
		if ( 'percent' === ( $data['discount_type'] ?? 'amount' ) ) {
			$disc = $sub * min( 100, $disc ) / 100;
		}
		$disc = min( $disc, $sub );
		return array(
			'subtotal' => round( $sub ),
			'discount' => round( $disc ),
			'net'      => round( $sub - $disc ),
		);
	}

	public static function money( $n ) {
		return number_format( (float) $n, 0, ',', ' ' );
	}

	/* ---------- Montant en lettres (français) ---------- */

	private static function lt100( $n, $final ) {
		$u = array( 'zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize' );
		$t = array( 2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante' );
		if ( $n < 17 ) {
			return $u[ $n ];
		}
		if ( $n < 20 ) {
			return 'dix-' . $u[ $n - 10 ];
		}
		if ( $n < 70 ) {
			$d = intdiv( $n, 10 );
			$r = $n % 10;
			if ( 0 === $r ) {
				return $t[ $d ];
			}
			return 1 === $r ? $t[ $d ] . ' et un' : $t[ $d ] . '-' . $u[ $r ];
		}
		if ( $n < 80 ) {
			return 71 === $n ? 'soixante et onze' : 'soixante-' . self::lt100( $n - 60, $final );
		}
		if ( 80 === $n ) {
			return $final ? 'quatre-vingts' : 'quatre-vingt';
		}
		return 'quatre-vingt-' . self::lt100( $n - 80, $final );
	}

	private static function lt1000( $n, $final ) {
		$h = intdiv( $n, 100 );
		$r = $n % 100;
		if ( 0 === $h ) {
			return self::lt100( $r, $final );
		}
		$p = 1 === $h ? 'cent' : self::lt100( $h, false ) . ' cent';
		if ( 0 === $r ) {
			return $p . ( $h > 1 && $final ? 's' : '' );
		}
		return $p . ' ' . self::lt100( $r, $final );
	}

	public static function words( $n ) {
		$n = (int) round( $n );
		if ( $n <= 0 ) {
			return 'zéro';
		}
		$parts = array();
		$g     = intdiv( $n, 1000000000 );
		$m     = intdiv( $n % 1000000000, 1000000 );
		$k     = intdiv( $n % 1000000, 1000 );
		$r     = $n % 1000;
		if ( $g ) {
			$parts[] = self::lt1000( $g, false ) . ' milliard' . ( $g > 1 ? 's' : '' );
		}
		if ( $m ) {
			$parts[] = self::lt1000( $m, false ) . ' million' . ( $m > 1 ? 's' : '' );
		}
		if ( $k ) {
			$parts[] = 1 === $k ? 'mille' : self::lt1000( $k, false ) . ' mille';
		}
		if ( $r ) {
			$parts[] = self::lt1000( $r, true );
		}
		return implode( ' ', $parts );
	}

	public static function amount_in_words( $n ) {
		$w = self::words( $n ) . ' francs CFA';
		return mb_strtoupper( mb_substr( $w, 0, 1 ) ) . mb_substr( $w, 1 );
	}

	/* ---------- HTML ---------- */

	private static function e( $s ) {
		return nl2br( esc_html( (string) $s ) );
	}

	private static function img( $file ) {
		$path = CIFEB_PF_DIR . 'assets/' . $file;
		if ( ! file_exists( $path ) ) {
			return '';
		}
		return 'data:image/png;base64,' . base64_encode( file_get_contents( $path ) );
	}

	public static function html( $req, $d ) {
		$s   = CIFEB_PF_Settings::all();
		$tot = self::totals( $d );
		$cur = $s['currency'];
		$dt  = ! empty( $d['date'] ) ? gmdate( 'd/m/Y', strtotime( $d['date'] ) ) : gmdate( 'd/m/Y', current_time( 'timestamp' ) );

		$extra = '';
		if ( ! empty( $d['location'] ) ) {
			$extra .= '<br><span class="sub">Lieu : ' . esc_html( $d['location'] ) . '</span>';
		}
		if ( ! empty( $d['period'] ) ) {
			$extra .= '<br><span class="sub">Période : ' . esc_html( $d['period'] ) . '</span>';
		}
		$rows = '';
		foreach ( (array) $d['lines'] as $l ) {
			$rows .= '<tr class="line"><td class="c">' . esc_html( (int) $l['qty'] ) . '</td><td>' . self::e( $l['participant'] ) . '</td><td>' . self::e( $l['theme'] ) . $extra . '</td><td class="r">' . self::money( $l['pu'] ) . '</td><td class="r">' . self::money( (float) $l['qty'] * (float) $l['pu'] ) . '</td></tr>';
		}

		$disc_label = 'Réduction';
		if ( 'percent' === ( $d['discount_type'] ?? '' ) && (float) $d['discount'] > 0 ) {
			$disc_label .= ' (' . rtrim( rtrim( number_format( (float) $d['discount'], 2, ',', '' ), '0' ), ',' ) . ' %)';
		}

		ob_start();
		?>
<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>
	@page { margin: 22px 30px 20px 30px; }
	body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #000; }
	table { border-collapse: collapse; width: 100%; }
	.serif { font-family: "Times", serif; }
	.mode { font-size: 22px; font-weight: bold; font-style: italic; color: #1f4fbf; }
	.meta { font-family: "Times", serif; font-size: 13px; line-height: 20px; }
	.red { color: #c00000; font-weight: bold; font-size: 12px; }
	.party { font-size: 12px; padding-top: 4px; }
	table.hd th { font-family: "Times", serif; font-size: 11.5px; font-weight: bold; text-align: center; padding: 6px 4px; border-top: 5px solid #000; border-left: 1px solid #000; border-bottom: 1px solid #000; }
	table.hd th.first, table.hd td.first { border-left: 0; }
	table.hd td { font-size: 11px; padding: 8px 5px; vertical-align: top; border-left: 1px solid #000; height: 42px; text-align: center; }
	table.hd { border-bottom: 3px solid #000; }
	table.items th { font-family: "Times", serif; font-size: 12px; font-weight: bold; padding: 8px 5px; border-top: 5px solid #000; border-bottom: 6px solid #000; text-align: center; }
	table.items td { padding: 5px; vertical-align: top; font-size: 11.5px; }
	table.items td.c { text-align: center; }
	table.items td.r { text-align: right; white-space: nowrap; }
	table.items td.pad { height: 70px; }
	.tot-l { border-top: 6px solid #000; vertical-align: top; padding: 14px 6px 0 6px; }
	.tot-r { border-top: 6px solid #000; width: 30%; vertical-align: top; padding: 0; }
	table.t { width: 100%; }
	table.t td { font-family: "Times", serif; font-weight: bold; font-size: 12px; padding: 9px 6px; text-align: center; }
	table.t td.v { text-align: right; width: 50%; border-left: 1px solid #000; }
	table.t tr.sep td { border-top: 5px solid #000; }
	.sub { font-size: 10px; color: #333; }
	.words { font-weight: bold; font-style: italic; font-size: 12px; }
	.pay { color: #d40000; font-weight: bold; font-style: italic; font-size: 11.5px; margin-top: 38px; }
	table.bank td { padding: 2px 6px; font-family: "Times", serif; font-size: 11px; text-align: center; }
	table.bank td.h { font-weight: bold; border-left: 5px solid #444; padding-bottom: 12px; }
	table.bank td.hl { text-align: left; font-weight: bold; font-style: italic; color: #c00000; width: 15%; }
	.iban { font-family: "Times", serif; font-weight: bold; font-size: 11.5px; border-left: 5px solid #444; padding: 3px 8px; }
	.accounting { text-align: right; font-weight: bold; font-family: "Times", serif; font-size: 13px; text-decoration: underline; margin-top: 55px; margin-right: 22px; }
	.footer { position: fixed; bottom: 0; left: 0; right: 0; text-align: center; font-family: "Times", serif; font-size: 9.3px; line-height: 12.5px; color: #333; }
</style></head><body>

<table><tr>
	<td style="width:50%"><img src="<?php echo self::img( 'logo-cifeb.png' ); ?>" style="height:125px;margin:-18px 0 -18px -14px"></td>
	<td style="width:50%;text-align:right"><img src="<?php echo self::img( 'logo-fdfp.png' ); ?>" style="height:90px"></td>
</tr></table>

<table style="margin-top:2px"><tr>
	<td style="width:55%;vertical-align:top;padding-top:10px"><span class="mode"><?php echo esc_html( $d['mode'] ); ?></span></td>
	<td class="meta" style="vertical-align:top">
		Pro forma N° : <?php echo esc_html( $d['number'] ); ?><br>
		Date de Facturation : <?php echo esc_html( $dt ); ?><br>
		Code Client : <?php echo esc_html( $d['client_code'] ); ?>
	</td>
</tr></table>

<table style="margin-top:14px"><tr>
	<td style="width:50%;vertical-align:top;padding-left:70px">
		<div class="red">Facturé à :</div>
		<div class="party"><?php echo self::e( $d['billed_to'] ); ?></div>
	</td>
	<td style="width:50%;vertical-align:top;padding-left:10px">
		<div class="red">Livré à :</div>
		<div class="party"><?php echo self::e( $d['delivered_to'] ); ?></div>
	</td>
</tr></table>

<table class="hd" style="margin-top:34px">
	<tr>
		<th class="first" style="width:17%">DEMANDÉ PAR</th>
		<th style="width:14%">VOTRE<br>COMMANDE N°</th>
		<th style="width:29%">E-MAIL &amp; CONTACTS<br>DU DEMANDEUR</th>
		<th style="width:17%">CLIENT</th>
		<th style="width:23%">CONDITIONS DE<br>PAIEMENT</th>
	</tr>
	<tr>
		<td class="first"><?php echo self::e( $d['requested_by'] ); ?></td>
		<td><?php echo self::e( $d['order_no'] ); ?></td>
		<td><?php echo self::e( $d['contacts'] ); ?></td>
		<td><?php echo self::e( $d['client_ref'] ); ?></td>
		<td><?php echo self::e( $d['payment_terms'] ); ?></td>
	</tr>
</table>

<table class="items" style="margin-top:10px">
	<tr>
		<th style="width:7%;text-align:left">QTÉ</th>
		<th style="width:25%">PARTICIPANT</th>
		<th style="width:37%">THÈME DE FORMATION</th>
		<th style="width:15%">P U</th>
		<th style="width:16%">MONTANT</th>
	</tr>
	<?php echo $rows; ?>
	<tr><td class="pad" colspan="5"></td></tr>
</table>

<table><tr>
	<td class="tot-l">
		<div class="words">Arrêter la présente pro forma à la somme de :<br><span style="font-weight:normal"><?php echo esc_html( self::amount_in_words( $tot['net'] ) ); ?></span></div>
		<div class="pay">Payer la facture par virement ou chèque de banque à l’ordre de <?php echo esc_html( $s['order_to'] ); ?></div>
	</td>
	<td class="tot-r">
		<table class="t">
			<tr><td>Sous-total</td><td class="v"><?php echo self::money( $tot['subtotal'] ); ?></td></tr>
			<tr class="sep"><td><?php echo esc_html( $disc_label ); ?></td><td class="v"><?php echo $tot['discount'] ? self::money( $tot['discount'] ) : ''; ?></td></tr>
			<tr class="sep"><td style="color:#c00000">Net à Payer</td><td class="v"><?php echo self::money( $tot['net'] ) . ' ' . esc_html( $cur ); ?></td></tr>
		</table>
	</td>
</tr></table>

<table class="bank" style="margin-top:34px">
	<tr>
		<td class="hl" rowspan="2">COORDONNEES<br>BANCAIRES CBI<br>CI</td>
		<td class="h">Code BIC</td><td class="h">Code Banque</td><td class="h">Code guichet</td><td class="h">N° de Cpte</td><td class="h">RIB</td>
	</tr>
	<tr>
		<td><?php echo esc_html( $s['bank_bic'] ); ?></td><td><?php echo esc_html( $s['bank_code'] ); ?></td><td><?php echo esc_html( $s['bank_guichet'] ); ?></td><td><?php echo esc_html( $s['bank_account'] ); ?></td><td><?php echo esc_html( $s['bank_rib'] ); ?></td>
	</tr>
</table>
<table style="margin-top:26px"><tr>
	<td style="width:15%;color:#c00000;font-weight:bold;font-style:italic;font-family:Times,serif;font-size:11px">IBAN</td>
	<td class="iban"><?php echo esc_html( $s['bank_iban'] ); ?></td>
</tr></table>

<div class="accounting">LA COMPTABILITE</div>

<div class="footer"><?php echo self::e( $s['footer'] ); ?></div>
</body></html>
		<?php
		return ob_get_clean();
	}

	/* ---------- Rendu / stockage ---------- */

	public static function render( $req, $data ) {
		$tmp = CIFEB_PF_DB::storage_dir() . '/tmp';
		if ( ! is_dir( $tmp ) ) {
			wp_mkdir_p( $tmp );
		}
		$opts = new Options();
		$opts->set( 'isRemoteEnabled', false );
		$opts->set( 'isPhpEnabled', false );
		$opts->set( 'defaultFont', 'Helvetica' );
		$opts->set( 'tempDir', $tmp );
		$opts->set( 'fontCache', $tmp );
		$opts->set( 'chroot', array( CIFEB_PF_DIR, CIFEB_PF_DB::storage_dir() ) );
		$pdf = new Dompdf( $opts );
		$pdf->loadHtml( self::html( $req, $data ), 'UTF-8' );
		$pdf->setPaper( 'A4', 'portrait' );
		$pdf->render();
		return $pdf->output();
	}

	/** Génère et enregistre le PDF ; retourne le nom de fichier. */
	public static function save( $req, $data ) {
		$content = self::render( $req, $data );
		$name    = $req->pdf_file ? basename( $req->pdf_file ) : sanitize_file_name( $data['number'] . '-' . wp_generate_password( 10, false ) . '.pdf' );
		file_put_contents( CIFEB_PF_DB::storage_dir() . '/' . $name, $content );
		return $name;
	}

	public static function path( $req ) {
		if ( ! $req || ! $req->pdf_file ) {
			return '';
		}
		$p = CIFEB_PF_DB::storage_dir() . '/' . basename( $req->pdf_file );
		return file_exists( $p ) ? $p : '';
	}
}
