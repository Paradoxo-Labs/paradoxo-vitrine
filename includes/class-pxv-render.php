<?php
/**
 * Renderização front-end cache-safe, com seleção determinística por dispositivo,
 * reserva de espaço para reduzir CLS e preconnect único no <head>.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Render {

	/**
	 * Memoização por requisição para evitar consultas repetidas no mesmo carregamento.
	 *
	 * @var array<string, WP_Post[]>
	 */
	private static array $runtime_cache = array();

	/**
	 * Indica se algum anúncio de código de terceiro foi renderizado na requisição atual.
	 */
	private static bool $has_code_slots = false;

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_preconnects' ), 2 );
		add_action( 'wp_footer', array( __CLASS__, 'print_empty_slot_guard' ), 99 );
		add_shortcode( 'paradoxo_vitrine', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Limpa o cache em memória da requisição atual.
	 */
	public static function flush_runtime_cache(): void {
		self::$runtime_cache = array();
	}

	public static function enqueue_styles(): void {
		$css_path = PXV_PLUGIN_DIR . 'assets/css/pxv-front.css';
		if ( ! file_exists( $css_path ) ) {
			return;
		}
		$css = (string) file_get_contents( $css_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents_used
		if ( '' !== trim( $css ) ) {
			wp_register_style( 'pxv-front', false, array(), (string) filemtime( $css_path ) );
			wp_enqueue_style( 'pxv-front' );
			wp_add_inline_style( 'pxv-front', $css );
		}
	}

	/**
	 * Retorna os itens ativos (dentro do período no fuso local do site) para um espaço.
	 *
	 * A filtragem de agendamento ocorre na própria WP_Query para que campanhas futuras
	 * ou encerradas não empurrem campanhas válidas para fora do limite da consulta.
	 *
	 * @return WP_Post[]
	 */
	public static function get_active_items( string $slot ): array {
		$slot  = sanitize_key( $slot );
		$today = PXV_CPT::today();
		$ckey  = $slot . '|' . $today;

		if ( isset( self::$runtime_cache[ $ckey ] ) ) {
			return self::$runtime_cache[ $ckey ];
		}

		$limit = max( 1, (int) apply_filters( 'pxv_active_items_limit', 50, $slot ) );

		$query = new WP_Query(
			array(
				'post_type'              => PXV_CPT::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'orderby'                => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => '_pxv_slot',
						'value' => $slot,
					),
					array(
						'key'   => '_pxv_active',
						'value' => '1',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_pxv_start_date',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_pxv_start_date',
							'value'   => '',
							'compare' => '=',
						),
						array(
							'key'     => '_pxv_start_date',
							'value'   => $today,
							'compare' => '<=',
							'type'    => 'CHAR',
						),
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_pxv_end_date',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_pxv_end_date',
							'value'   => '',
							'compare' => '=',
						),
						array(
							'key'     => '_pxv_end_date',
							'value'   => $today,
							'compare' => '>=',
							'type'    => 'CHAR',
						),
					),
				),
			)
		);

		$active = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			if ( ! PXV_CPT::is_within_schedule( $post->ID, $today ) ) {
				continue;
			}
			$active[] = $post;
		}

		self::$runtime_cache[ $ckey ] = $active;
		return $active;
	}

	/**
	 * Seleciona deterministicamente quais itens serão renderizados no espaço sem depender
	 * de User-Agent no servidor (100% compatível com cache de página).
	 *
	 * Regra de prioridade e fallback:
	 * - Mais recente com `device = desktop` vence no desktop; senão usa `device = all`.
	 * - Mais recente com `device = mobile` vence no mobile; senão usa `device = all`.
	 * - Se só houver `all`, renderiza um único nó `.pxv-dev--all`.
	 * - Nunca renderiza dois anúncios visíveis simultaneamente no mesmo espaço e dispositivo.
	 *
	 * @param WP_Post[] $items Itens ativos ordenados do mais recente ao mais antigo.
	 * @return array<int, array{item: WP_Post, visibility: string}>
	 */
	public static function select_items_for_slot( array $items ): array {
		$desktop = null;
		$mobile  = null;
		$all     = null;

		foreach ( $items as $item ) {
			if ( ! $item instanceof WP_Post ) {
				continue;
			}
			$dev = sanitize_key( (string) ( get_post_meta( $item->ID, '_pxv_device', true ) ?: 'all' ) );
			if ( 'desktop' === $dev && null === $desktop ) {
				$desktop = $item;
			} elseif ( 'mobile' === $dev && null === $mobile ) {
				$mobile = $item;
			} elseif ( 'all' === $dev && null === $all ) {
				$all = $item;
			}

			if ( null !== $desktop && null !== $mobile && null !== $all ) {
				break;
			}
		}

		if ( null === $desktop && null === $mobile ) {
			return ( null !== $all )
				? array( array( 'item' => $all, 'visibility' => 'all' ) )
				: array();
		}

		$selected = array();
		if ( null !== $desktop ) {
			$selected[] = array( 'item' => $desktop, 'visibility' => 'desktop' );
		} elseif ( null !== $all ) {
			$selected[] = array( 'item' => $all, 'visibility' => 'desktop' );
		}

		if ( null !== $mobile ) {
			$selected[] = array( 'item' => $mobile, 'visibility' => 'mobile' );
		} elseif ( null !== $all ) {
			$selected[] = array( 'item' => $all, 'visibility' => 'mobile' );
		}

		return $selected;
	}

	/**
	 * Emite <link rel="preconnect"> único no <head> apenas para os criativos selecionados ativos.
	 */
	public static function print_preconnects(): void {
		$origins = array();
		foreach ( array_keys( PXV_CPT::get_slots() ) as $slot ) {
			$selected = self::select_items_for_slot( self::get_active_items( $slot ) );
			foreach ( $selected as $entry ) {
				$item = $entry['item'];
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
	 * Shortcode [paradoxo_vitrine] ou [paradoxo_vitrine slot="topo_1"].
	 *
	 * @param array<string, mixed>|string $atts Atributos recebidos do WordPress (pode ser string vazia).
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts( array( 'slot' => 'topo_1' ), $atts, 'paradoxo_vitrine' );
		$slot = sanitize_key( (string) $atts['slot'] );
		if ( '' === $slot ) {
			$slot = 'topo_1';
		}

		ob_start();
		self::render_slot( $slot );
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza um item específico dentro do contêiner do espaço.
	 */
	private static function render_item( WP_Post $item, string $slot, string $visibility, int $min_h ): void {
		$kind = (string) get_post_meta( $item->ID, '_pxv_kind', true );
		$cls  = 'pxv-slot pxv-slot--' . sanitize_html_class( $slot ) . ' pxv-dev--' . sanitize_html_class( $visibility );

		$style = $min_h > 0 ? 'min-height:' . $min_h . 'px;' : '';
		if ( 'code' !== $kind ) {
			$dw = (int) get_post_meta( $item->ID, '_pxv_img_desktop_w', true );
			$dh = (int) get_post_meta( $item->ID, '_pxv_img_desktop_h', true );
			$mw = (int) get_post_meta( $item->ID, '_pxv_img_mobile_w', true );
			$mh = (int) get_post_meta( $item->ID, '_pxv_img_mobile_h', true );
			if ( ( $dw > 0 && $dh > 0 ) || ( $mw > 0 && $mh > 0 ) ) {
				// Quando há dimensões intrínsecas conhecidas, prioriza width/height nativos para evitar reserva excessiva.
				$style = '';
			}
		}

		$kind_attr  = ( 'code' === $kind ) ? 'code' : 'image';
		$style_attr = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';
		echo '<div class="' . esc_attr( $cls ) . '"' . $style_attr . ' data-pxv-item="' . esc_attr( (string) $item->ID ) . '" data-pxv-slot="' . esc_attr( $slot ) . '" data-pxv-visibility="' . esc_attr( $visibility ) . '" data-pxv-kind="' . esc_attr( $kind_attr ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<span class="pxv-caption">' . esc_html__( 'Publicidade', 'paradoxo-vitrine' ) . '</span>';

		if ( 'code' === $kind ) {
			self::$has_code_slots = true;
			// Tag de terceiro preservada para auditoria (com substituição segura de macros legadas).
			// Nota: CSS display:none não impede execução de scripts de terceiros em elementos ocultos.
			$code = (string) get_post_meta( $item->ID, '_pxv_code', true );
			$host = (string) ( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ?: '' );
			$code = str_replace(
				array( '%%CACHEBUSTER%%', '%%REFERRER_URL_ESC%%', '%%SITE%%' ),
				array( (string) wp_rand( 100000, 99999999 ), rawurlencode( home_url( '/' ) ), rawurlencode( $host ) ),
				$code
			);
			echo $code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$img_d = (string) get_post_meta( $item->ID, '_pxv_img_desktop', true );
			$img_m = (string) get_post_meta( $item->ID, '_pxv_img_mobile', true );
			$link  = (string) get_post_meta( $item->ID, '_pxv_link_url', true );
			$alt   = (string) get_post_meta( $item->ID, '_pxv_alt', true );
			$dw    = (int) get_post_meta( $item->ID, '_pxv_img_desktop_w', true );
			$dh    = (int) get_post_meta( $item->ID, '_pxv_img_desktop_h', true );
			$mw    = (int) get_post_meta( $item->ID, '_pxv_img_mobile_w', true );
			$mh    = (int) get_post_meta( $item->ID, '_pxv_img_mobile_h', true );

			if ( $img_d || $img_m ) {
				$img_tag = '<picture>';
				if ( $img_m ) {
					$m_dims = ( $mw > 0 && $mh > 0 ) ? ' width="' . $mw . '" height="' . $mh . '"' : '';
					$img_tag .= '<source media="(max-width: 767px)" srcset="' . esc_url( $img_m ) . '"' . $m_dims . '>';
				}
				$fallback_src = $img_d ?: $img_m;
				$f_w          = $img_d ? $dw : $mw;
				$f_h          = $img_d ? $dh : $mh;
				$f_dims       = ( $f_w > 0 && $f_h > 0 ) ? ' width="' . $f_w . '" height="' . $f_h . '"' : '';
				$img_tag     .= '<img class="pxv-media" src="' . esc_url( $fallback_src ) . '" alt="' . esc_attr( $alt ) . '"' . $f_dims . ' loading="lazy" decoding="async"></picture>';

				if ( $link ) {
					echo '<a class="pxv-link" href="' . esc_url( $link ) . '" target="_blank" rel="sponsored noopener noreferrer">' . $img_tag . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					echo $img_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}

		echo '</div>';
	}

	/**
	 * Renderiza o HTML neutro de um espaço com seleção determinística por dispositivo.
	 */
	public static function render_slot( string $slot ): void {
		$slot  = sanitize_key( $slot );
		$slots = PXV_CPT::get_slots();
		if ( ! isset( $slots[ $slot ] ) ) {
			return;
		}

		$selected = self::select_items_for_slot( self::get_active_items( $slot ) );
		if ( empty( $selected ) ) {
			return;
		}

		$min_h = max( 0, (int) ( $slots[ $slot ]['min_height'] ?? 90 ) );
		foreach ( $selected as $entry ) {
			self::render_item( $entry['item'], $slot, $entry['visibility'], $min_h );
		}
	}

	/**
	 * Oculta automaticamente espaços de código de terceiros (ex.: iframes/tags externas)
	 * quando não renderizam nenhum criativo visível (campanha vazia, bloqueio ou erro de rede),
	 * reexibindo automaticamente caso o criativo chegue depois.
	 */
	public static function print_empty_slot_guard(): void {
		if ( ! self::$has_code_slots ) {
			return;
		}
		?>
		<script data-no-optimize="1" data-no-defer="1">
		(function () {
			var slots = document.querySelectorAll('.pxv-slot[data-pxv-kind="code"]');
			if (!slots.length) return;

			function hasCreative(slot) {
				var nodes = slot.querySelectorAll('iframe, img, ins, canvas, object, embed, svg');
				for (var i = 0; i < nodes.length; i++) {
					var rect = nodes[i].getBoundingClientRect();
					if (rect.width >= 20 && rect.height >= 20) return true;
				}
				return false;
			}

			function sync(slot) {
				if (hasCreative(slot)) {
					slot.classList.remove('pxv-slot--empty');
				} else {
					slot.classList.add('pxv-slot--empty');
				}
			}

			function start() {
				slots.forEach(function (slot) {
					setTimeout(function () { sync(slot); }, 2500);
					if (window.MutationObserver) {
						var mo = new MutationObserver(function () {
							if (hasCreative(slot)) {
								slot.classList.remove('pxv-slot--empty');
							}
						});
						mo.observe(slot, { childList: true, subtree: true, attributes: true });
					}
				});
			}

			if (document.readyState === 'complete') {
				start();
			} else {
				window.addEventListener('load', start, { once: true });
			}
		})();
		</script>
		<?php
	}
}
