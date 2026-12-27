<?php
/**
 * Renderização front-end cache-safe, anti-CLS e com preconnect único no <head>.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Render {

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_preconnects' ), 2 );
		add_shortcode( 'paradoxo_vitrine', array( __CLASS__, 'shortcode' ) );
	}

	public static function enqueue_styles(): void {
		$css_path = PXV_PLUGIN_DIR . 'assets/css/pxv-front.css';
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style(
				'pxv-front',
				PXV_PLUGIN_URL . 'assets/css/pxv-front.css',
				array(),
				(string) filemtime( $css_path )
			);
		}
	}

	/**
	 * Retorna os itens ativos (dentro do período) para um espaço.
	 *
	 * @return WP_Post[]
	 */
	public static function get_active_items( string $slot ): array {
		$query = new WP_Query(
			array(
				'post_type'      => PXV_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 10,
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => '_pxv_slot',
						'value' => sanitize_key( $slot ),
					),
					array(
						'key'   => '_pxv_active',
						'value' => '1',
					),
				),
			)
		);

		$today  = gmdate( 'Y-m-d' );
		$active = array();
		foreach ( $query->posts as $post ) {
			$start = (string) get_post_meta( $post->ID, '_pxv_start_date', true );
			$end   = (string) get_post_meta( $post->ID, '_pxv_end_date', true );
			if ( $start && $today < $start ) {
				continue;
			}
			if ( $end && $today > $end ) {
				continue;
			}
			$active[] = $post;
		}
		return $active;
	}

	/**
	 * Emite <link rel="preconnect"> único no <head> para domínios de tags de terceiros ativas.
	 */
	public static function print_preconnects(): void {
		$origins = array();
		foreach ( array_keys( PXV_CPT::get_slots() ) as $slot ) {
			foreach ( self::get_active_items( $slot ) as $item ) {
				if ( 'code' !== get_post_meta( $item->ID, '_pxv_kind', true ) ) {
					continue;
				}
				$code = (string) get_post_meta( $item->ID, '_pxv_code', true );
				if ( preg_match_all( '/https?:\/\/([^\/"\'\s>]+)/i', $code, $m ) ) {
					foreach ( $m[1] as $host ) {
						$origins[ 'https://' . strtolower( $host ) ] = true;
					}
				}
			}
		}

		foreach ( array_keys( $origins ) as $origin ) {
			printf( '<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url( $origin ) );
		}
	}

	/**
	 * Shortcode [paradoxo_vitrine slot="topo_1"].
	 *
	 * @param array<string, string> $atts Atributos.
	 */
	public static function shortcode( array $atts ): string {
		$atts = shortcode_atts( array( 'slot' => 'topo_1' ), $atts, 'paradoxo_vitrine' );
		ob_start();
		self::render_slot( (string) $atts['slot'] );
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza o HTML neutro e anti-CLS de um espaço.
	 */
	public static function render_slot( string $slot ): void {
		$slots = PXV_CPT::get_slots();
		if ( ! isset( $slots[ $slot ] ) ) {
			return;
		}

		$items = self::get_active_items( $slot );
		if ( empty( $items ) ) {
			return;
		}

		$min_h = (int) ( $slots[ $slot ]['min_height'] ?? 90 );
		$item  = $items[0];
		$kind  = (string) get_post_meta( $item->ID, '_pxv_kind', true );
		$dev   = (string) ( get_post_meta( $item->ID, '_pxv_device', true ) ?: 'all' );
		$cls   = 'pxv-slot pxv-slot--' . sanitize_html_class( $slot ) . ' pxv-dev--' . sanitize_html_class( $dev );

		echo '<div class="' . esc_attr( $cls ) . '" style="min-height:' . esc_attr( (string) $min_h ) . 'px;" data-pxv-item="' . esc_attr( (string) $item->ID ) . '" data-pxv-slot="' . esc_attr( $slot ) . '">';
		echo '<span class="pxv-caption">Publicidade</span>';

		if ( 'code' === $kind ) {
			// Tag de terceiro preservada intacta para auditoria.
			echo (string) get_post_meta( $item->ID, '_pxv_code', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$img_d = (string) get_post_meta( $item->ID, '_pxv_img_desktop', true );
			$img_m = (string) get_post_meta( $item->ID, '_pxv_img_mobile', true );
			$link  = (string) get_post_meta( $item->ID, '_pxv_link_url', true );
			$alt   = (string) get_post_meta( $item->ID, '_pxv_alt', true );
			if ( $img_d ) {
				$img_tag = '<picture>';
				if ( $img_m ) {
					$img_tag .= '<source media="(max-width: 767px)" srcset="' . esc_url( $img_m ) . '">';
				}
				$img_tag .= '<img class="pxv-media" src="' . esc_url( $img_d ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async"></picture>';

				if ( $link ) {
					echo '<a class="pxv-link" href="' . esc_url( $link ) . '" target="_blank" rel="sponsored noopener noreferrer">' . $img_tag . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					echo $img_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}

		echo '</div>';
	}
}
