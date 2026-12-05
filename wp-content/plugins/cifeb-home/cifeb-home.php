<?php
/**
 * Plugin Name: CIFEB Accueil
 * Description: Barre de menu bleue avec logo sur toutes les pages, animations de la page d'accueil et bloc « derniers articles » (shortcode [cifeb_latest_posts]).
 * Version:     1.1.0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIFEB_HOME_URL', plugin_dir_url( __FILE__ ) );
define( 'CIFEB_HOME_VER', '1.9.5' );

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_enqueue_style( 'cifeb-home', CIFEB_HOME_URL . 'assets/home.css', array(), CIFEB_HOME_VER );
		wp_enqueue_style( 'cifeb-design', CIFEB_HOME_URL . 'assets/design.css', array( 'cifeb-home' ), CIFEB_HOME_VER );
		wp_enqueue_script( 'cifeb-home', CIFEB_HOME_URL . 'assets/home.js', array(), CIFEB_HOME_VER, true );
	},
	99
);

add_filter(
	'body_class',
	function ( $c ) {
		$c[] = 'cifeb-bar-on';
		if ( is_front_page() ) {
			$c[] = 'cifeb-home';
		}
		return $c;
	}
);

/**
 * Barre de menu bleue globale (logo + menu principal + réseaux + recherche).
 */
add_action(
	'wp_body_open',
	function () {
		if ( is_admin() || is_feed() ) {
			return;
		}
		$opt  = get_option( 'stm_option' );
		$opt  = is_array( $opt ) ? $opt : array();
		$logo = ! empty( $opt['logo']['url'] ) ? $opt['logo']['url'] : '';

		$socials = array();
		foreach ( array(
			'facebook'  => 'fa-facebook',
			'instagram' => 'fa-instagram',
			'linkedin'  => 'fa-linkedin',
			'whatsapp'  => 'fa-whatsapp',
		) as $key => $icon ) {
			if ( ! empty( $opt[ $key ] ) && '#' !== $opt[ $key ] ) {
				$socials[ $key ] = array( $opt[ $key ], $icon );
			}
		}
		?>
		<header class="cifeb-bar" id="cifeb-bar">
			<div class="cifeb-bar-inner">
				<a class="cifeb-bar-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="CIFEB – Accueil">
					<?php if ( $logo ) : ?>
						<img src="<?php echo esc_url( CIFEB_HOME_URL . 'assets/logo-white.png' ); ?>" alt="CIFEB" height="40">
					<?php else : ?>
						<span>CIFEB</span>
					<?php endif; ?>
				</a>
				<button type="button" class="cifeb-bar-toggle" aria-expanded="false" aria-controls="cifeb-nav" aria-label="Ouvrir le menu"><i></i><i></i><i></i></button>
				<nav class="cifeb-nav" id="cifeb-nav" aria-label="Menu principal">
					<?php
					wp_nav_menu(
						array(
							'theme_location' => 'primary',
							'container'      => false,
							'menu_class'     => 'cifeb-nav-list',
							'depth'          => 2,
							'fallback_cb'    => false,
						)
					);
					?>
					<div class="cifeb-bar-tools">
						<?php foreach ( $socials as $key => $s ) : ?>
							<a href="<?php echo esc_url( $s[0] ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( ucfirst( $key ) ); ?>"><i class="fa <?php echo esc_attr( $s[1] ); ?>"></i></a>
						<?php endforeach; ?>
						<button type="button" class="cifeb-bar-search-btn" aria-label="Rechercher" aria-expanded="false"><i class="fa fa-search"></i></button>
					</div>
					<form class="cifeb-bar-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" hidden>
						<input type="search" name="s" placeholder="Rechercher…" aria-label="Rechercher">
						<button type="submit">OK</button>
					</form>
				</nav>
			</div>
		</header>
		<?php
	},
	1
);

/**
 * [cifeb_about] : contenu de la page « Qui sommes-nous ? » (assets/about.html).
 * Les adresses sont calculées selon le site (local ou en ligne) :
 * {{UPLOADS}} = dossier des médias, {{HOME}} = adresse du site.
 */
add_shortcode(
	'cifeb_about',
	function () {
		$file = __DIR__ . '/assets/about.html';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$uploads = wp_upload_dir( null, false );
		return strtr(
			(string) file_get_contents( $file ),
			array(
				'{{UPLOADS}}' => untrailingslashit( set_url_scheme( $uploads['baseurl'], 'relative' ) ),
				'{{HOME}}'    => untrailingslashit( set_url_scheme( home_url(), 'relative' ) ),
			)
		);
	}
);

/**
 * [cifeb_latest_posts count="4" title="Dernières publications" words="22"]
 */
add_shortcode(
	'cifeb_latest_posts',
	function ( $atts ) {
		$a     = shortcode_atts(
			array(
				'count' => 4,
				'title' => 'Dernières publications',
				'words' => 22,
			),
			$atts
		);
		$query = new WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => max( 1, (int) $a['count'] ),
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		ob_start();
		?>
		<section class="cifeb-posts">
			<header class="cifeb-posts-head">
				<h2><?php echo esc_html( $a['title'] ); ?></h2>
				<?php $blog = (int) get_option( 'page_for_posts' ); ?>
				<?php if ( $blog ) : ?><a class="cifeb-posts-all" href="<?php echo esc_url( get_permalink( $blog ) ); ?>">Tous les articles →</a><?php endif; ?>
			</header>
			<?php if ( ! $query->have_posts() ) : ?>
				<p class="cifeb-posts-empty">Aucun article publié pour le moment.</p>
			<?php else : ?>
				<div class="cifeb-posts-grid">
					<?php
					while ( $query->have_posts() ) :
						$query->the_post();
						$excerpt = has_excerpt() ? get_the_excerpt() : wp_strip_all_tags( strip_shortcodes( get_the_content() ) );
						$excerpt = wp_trim_words( $excerpt, (int) $a['words'], '…' );
						?>
						<article class="cifeb-post-card">
							<a class="cifeb-post-thumb" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
								<?php if ( has_post_thumbnail() ) : ?>
									<?php the_post_thumbnail( 'medium_large', array( 'loading' => 'lazy', 'alt' => '' ) ); ?>
								<?php else : ?>
									<span class="cifeb-post-noimg">CIFEB</span>
								<?php endif; ?>
							</a>
							<div class="cifeb-post-body">
								<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date( 'j F Y' ) ); ?></time>
								<h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
								<?php if ( '' !== $excerpt ) : ?><p><?php echo esc_html( $excerpt ); ?></p><?php endif; ?>
								<a class="cifeb-post-more" href="<?php the_permalink(); ?>">Lire la suite →</a>
							</div>
						</article>
					<?php endwhile; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		wp_reset_postdata();
		return ob_get_clean();
	}
);
