<?php
/**
 * Gerenciador de espaços personalizados e injeção automática em qualquer tema.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Slots {

	public const OPTION_KEY = 'pxv_custom_slots';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_pxv_save_slot', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_pxv_delete_slot', array( __CLASS__, 'handle_delete' ) );
		add_filter( 'pxv_slots', array( __CLASS__, 'merge_custom_slots' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'inject_into_content' ), 20 );
	}

	/**
	 * Modos de inserção automática disponíveis.
	 *
	 * @return array<string, string>
	 */
	public static function get_auto_modes(): array {
		return array(
			'none'           => __( 'Manual (shortcode ou PHP)', 'paradoxo-vitrine' ),
			'before_content' => __( 'Antes do texto da matéria', 'paradoxo-vitrine' ),
			'after_p_1'      => __( 'Após o 1º parágrafo', 'paradoxo-vitrine' ),
			'after_p_2'      => __( 'Após o 2º parágrafo', 'paradoxo-vitrine' ),
			'after_p_3'      => __( 'Após o 3º parágrafo', 'paradoxo-vitrine' ),
			'after_p_4'      => __( 'Após o 4º parágrafo', 'paradoxo-vitrine' ),
			'after_content'  => __( 'Final do texto da matéria', 'paradoxo-vitrine' ),
		);
	}

	/**
	 * @return array<string, array{label: string, min_height: int, recommended: string, auto_insert: string}>
	 */
	public static function get_custom_slots(): array {
		$raw = get_option( self::OPTION_KEY, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * @param array<string, mixed> $slots Espaços base.
	 * @return array<string, mixed>
	 */
	public static function merge_custom_slots( array $slots ): array {
		foreach ( self::get_custom_slots() as $slug => $meta ) {
			if ( ! is_array( $meta ) || empty( $meta['label'] ) ) {
				continue;
			}
			$slots[ sanitize_key( $slug ) ] = array(
				'label'       => (string) $meta['label'],
				'min_height'  => max( 0, (int) ( $meta['min_height'] ?? 90 ) ),
				'recommended' => (string) ( $meta['recommended'] ?? '' ),
				'auto_insert' => (string) ( $meta['auto_insert'] ?? 'none' ),
				'custom'      => true,
			);
		}
		return $slots;
	}

	public static function register_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PXV_CPT::POST_TYPE,
			__( 'Espaços — Paradoxo Vitrine', 'paradoxo-vitrine' ),
			__( 'Espaços', 'paradoxo-vitrine' ),
			'manage_options',
			'pxv-slots',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acesso negado.', 'paradoxo-vitrine' ) );
		}
		check_admin_referer( 'pxv_save_slot' );

		$raw_slug    = isset( $_POST['pxv_slot_slug'] ) ? (string) wp_unslash( $_POST['pxv_slot_slug'] ) : '';
		$slug        = sanitize_key( str_replace( '-', '_', $raw_slug ) );
		$label       = isset( $_POST['pxv_slot_label'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_slot_label'] ) ) : '';
		$min_height  = isset( $_POST['pxv_slot_min_h'] ) ? max( 0, min( 1200, (int) $_POST['pxv_slot_min_h'] ) ) : 90;
		$recommended = isset( $_POST['pxv_slot_rec'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_slot_rec'] ) ) : '';
		$auto_insert = isset( $_POST['pxv_slot_auto'] ) ? sanitize_key( wp_unslash( $_POST['pxv_slot_auto'] ) ) : 'none';
		$modes       = array_keys( self::get_auto_modes() );

		if ( '' !== $slug && '' !== $label ) {
			$custom          = self::get_custom_slots();
			$custom[ $slug ] = array(
				'label'       => $label,
				'min_height'  => $min_height,
				'recommended' => $recommended,
				'auto_insert' => in_array( $auto_insert, $modes, true ) ? $auto_insert : 'none',
			);
			update_option( self::OPTION_KEY, $custom, false );
			if ( class_exists( 'PXV_Cache' ) ) {
				PXV_Cache::purge( 'slot_saved' );
			}
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE . '&page=pxv-slots&saved=1' ) );
		exit;
	}

	public static function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acesso negado.', 'paradoxo-vitrine' ) );
		}
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'pxv_delete_slot_' . $slug );

		$custom = self::get_custom_slots();
		if ( isset( $custom[ $slug ] ) ) {
			unset( $custom[ $slug ] );
			update_option( self::OPTION_KEY, $custom, false );
			if ( class_exists( 'PXV_Cache' ) ) {
				PXV_Cache::purge( 'slot_deleted' );
			}
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE . '&page=pxv-slots&deleted=1' ) );
		exit;
	}

	/**
	 * Verifica se o conteúdo já contém manualmente o espaço (shortcode ou HTML renderizado).
	 */
	private static function content_has_slot( string $content, string $slug ): bool {
		$quoted = preg_quote( $slug, '/' );
		if ( preg_match( '/\[paradoxo_vitrine\b[^\]]*\bslot\s*=\s*["\']?' . $quoted . '["\']?(?=[\s\]])/i', $content ) ) {
			return true;
		}
		if ( preg_match( '/data-pxv-slot\s*=\s*["\']' . $quoted . '["\']/i', $content ) ) {
			return true;
		}
		if ( 'topo_1' === $slug && preg_match( '/\[paradoxo_vitrine\s*\]/i', $content ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Localiza os offsets finais (logo após `</p>`) apenas dos parágrafos de nível raiz,
	 * ignorando `<p>` aninhados em `blockquote`, `div`, `figure`, listas, tabelas e blocos crus.
	 *
	 * @return int[] Offsets de byte em ordem crescente.
	 */
	public static function find_top_level_paragraph_ends( string $html ): array {
		$ends       = array();
		$len        = strlen( $html );
		$pos        = 0;
		$block_depth = 0;
		$raw_tag    = '';
		$containers = array(
			'blockquote', 'div', 'figure', 'aside', 'section', 'article',
			'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th',
			'ul', 'ol', 'li', 'details', 'summary', 'form', 'fieldset',
			'nav', 'header', 'footer',
		);
		$raw_tags   = array( 'pre', 'code', 'script', 'style', 'noscript', 'textarea' );

		while ( $pos < $len ) {
			$lt = strpos( $html, '<', $pos );
			if ( false === $lt ) {
				break;
			}

			// Ignora comentários HTML e blocos Gutenberg (<!-- wp:... -->).
			if ( 0 === substr_compare( $html, '<!--', $lt, 4 ) ) {
				$comment_end = strpos( $html, '-->', $lt + 4 );
				$pos         = ( false === $comment_end ) ? $len : ( $comment_end + 3 );
				continue;
			}

			if ( ! preg_match( '/\G<(\/?)([a-zA-Z][a-zA-Z0-9]*)\b([^>]*)>/s', $html, $m, 0, $lt ) ) {
				$pos = $lt + 1;
				continue;
			}

			$is_close = ( '/' === $m[1] );
			$tag      = strtolower( $m[2] );
			$attrs    = $m[3];
			$is_self  = ( ! $is_close && '' !== $attrs && '/' === substr( rtrim( $attrs ), -1 ) );
			$tag_end  = $lt + strlen( $m[0] );
			$pos      = $tag_end;

			// Dentro de tag crua (<pre>, <script>, <style> etc.), só observa seu fechamento.
			if ( '' !== $raw_tag ) {
				if ( $is_close && $tag === $raw_tag ) {
					$raw_tag = '';
				}
				continue;
			}

			if ( ! $is_close && ! $is_self && in_array( $tag, $raw_tags, true ) ) {
				$raw_tag = $tag;
				continue;
			}

			if ( in_array( $tag, $containers, true ) ) {
				if ( $is_close ) {
					$block_depth = max( 0, $block_depth - 1 );
				} elseif ( ! $is_self ) {
					++$block_depth;
				}
				continue;
			}

			if ( 'p' === $tag && $is_close && 0 === $block_depth ) {
				$ends[] = $tag_end;
			}
		}

		return $ends;
	}

	/**
	 * Injeção automática opcional em matérias (`is_single()`), funcionando em qualquer tema.
	 *
	 * - Ignora espaços já presentes manualmente no conteúdo (shortcode ou `data-pxv-slot`).
	 * - Conta apenas parágrafos `<p>` de nível raiz.
	 * - Se não houver parágrafos suficientes para `after_p_N`, o espaço não é inserido.
	 */
	public static function inject_into_content( string $content ): string {
		if ( ! is_single() || ! in_the_loop() || ! is_main_query() || is_admin() || '' === trim( $content ) ) {
			return $content;
		}

		$by_mode = array();
		foreach ( PXV_CPT::get_slots() as $slug => $meta ) {
			$mode = (string) ( $meta['auto_insert'] ?? 'none' );
			if ( 'none' === $mode ) {
				continue;
			}
			$slug_key = (string) $slug;
			if ( self::content_has_slot( $content, $slug_key ) ) {
				continue;
			}
			$by_mode[ $mode ][] = $slug_key;
		}
		if ( empty( $by_mode ) ) {
			return $content;
		}

		$render_many = static function ( array $slugs ): string {
			ob_start();
			foreach ( $slugs as $s ) {
				PXV_Render::render_slot( $s );
			}
			return (string) ob_get_clean();
		};

		// Calcula todas as inserções de parágrafos no HTML original antes de modificar.
		$insertions = array();
		$has_p_mode = false;
		foreach ( array( 1, 2, 3, 4 ) as $n ) {
			if ( ! empty( $by_mode[ 'after_p_' . $n ] ) ) {
				$has_p_mode = true;
				break;
			}
		}

		if ( $has_p_mode ) {
			$p_ends = self::find_top_level_paragraph_ends( $content );
			foreach ( array( 1, 2, 3, 4 ) as $n ) {
				$key = 'after_p_' . $n;
				if ( empty( $by_mode[ $key ] ) || ! isset( $p_ends[ $n - 1 ] ) ) {
					continue;
				}
				$html = $render_many( $by_mode[ $key ] );
				if ( '' !== $html ) {
					$offset                = $p_ends[ $n - 1 ];
					$insertions[ $offset ] = ( $insertions[ $offset ] ?? '' ) . $html;
				}
			}

			if ( ! empty( $insertions ) ) {
				krsort( $insertions );
				foreach ( $insertions as $offset => $snippet ) {
					$content = substr_replace( $content, $snippet, $offset, 0 );
				}
			}
		}

		if ( ! empty( $by_mode['before_content'] ) ) {
			$content = $render_many( $by_mode['before_content'] ) . $content;
		}

		if ( ! empty( $by_mode['after_content'] ) ) {
			$content .= $render_many( $by_mode['after_content'] );
		}

		return $content;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$slots   = PXV_CPT::get_slots();
		$modes   = self::get_auto_modes();
		$custom  = self::get_custom_slots();
		$saved   = isset( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$deleted = isset( $_GET['deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="pxv-dash">
			<header class="pxv-brand-bar">
				<div>
					<div class="pxv-lockup">
						<span class="pxv-endorsement">PARADOXO</span>
						<span class="pxv-sep">|</span>
						<span class="pxv-wordmark">vitrine<span class="pxv-wordmark-dot">.</span></span>
					</div>
					<p class="pxv-brand-sub"><?php esc_html_e( 'Gerencie espaços reutilizáveis e inserção automática em qualquer tema WordPress.', 'paradoxo-vitrine' ); ?></p>
				</div>
				<div class="pxv-bar-actions">
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE . '&page=pxv-reports' ) ); ?>" class="pxv-btn pxv-btn--dark-outline"><?php esc_html_e( 'Relatórios', 'paradoxo-vitrine' ); ?></a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE ) ); ?>" class="pxv-btn pxv-btn--action"><?php esc_html_e( 'Campanhas', 'paradoxo-vitrine' ); ?></a>
				</div>
			</header>

			<?php if ( $saved ) : ?>
				<div class="pxv-insight pxv-insight--good" style="margin-bottom:14px;"><?php esc_html_e( 'Espaço salvo com sucesso.', 'paradoxo-vitrine' ); ?></div>
			<?php elseif ( $deleted ) : ?>
				<div class="pxv-insight" style="margin-bottom:14px;"><?php esc_html_e( 'Espaço removido.', 'paradoxo-vitrine' ); ?></div>
			<?php endif; ?>

			<section class="pxv-grid-2">
				<div class="pxv-card">
					<div class="pxv-card-head">
						<h2><?php esc_html_e( 'Espaços cadastrados', 'paradoxo-vitrine' ); ?></h2>
						<span class="pxv-tag"><?php echo esc_html( (string) count( $slots ) ); ?></span>
					</div>
					<div class="pxv-table-wrap">
						<table class="pxv-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Nome', 'paradoxo-vitrine' ); ?></th>
									<th><?php esc_html_e( 'Shortcode', 'paradoxo-vitrine' ); ?></th>
									<th><?php esc_html_e( 'Recomendado', 'paradoxo-vitrine' ); ?></th>
									<th><?php esc_html_e( 'Inserção', 'paradoxo-vitrine' ); ?></th>
									<th><?php esc_html_e( 'Ação', 'paradoxo-vitrine' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $slots as $slug => $meta ) : ?>
									<?php
									$mode   = (string) ( $meta['auto_insert'] ?? 'none' );
									$is_cus = isset( $custom[ $slug ] );
									$sc     = '[paradoxo_vitrine slot="' . $slug . '"]';
									$del    = $is_cus ? wp_nonce_url( add_query_arg( array( 'action' => 'pxv_delete_slot', 'slug' => $slug ), admin_url( 'admin-post.php' ) ), 'pxv_delete_slot_' . $slug ) : '';
									?>
									<tr>
										<td><strong><?php echo esc_html( (string) $meta['label'] ); ?></strong></td>
										<td><code><?php echo esc_html( $sc ); ?></code></td>
										<td><?php echo esc_html( (string) ( $meta['recommended'] ?? '—' ) ); ?></td>
										<td><span class="pxv-tag"><?php echo esc_html( $modes[ $mode ] ?? $modes['none'] ); ?></span></td>
										<td>
											<?php if ( $is_cus ) : ?>
												<a href="<?php echo esc_url( $del ); ?>" class="pxv-btn pxv-btn--sm" onclick="return confirm('<?php echo esc_js( __( 'Remover este espaço?', 'paradoxo-vitrine' ) ); ?>');"><?php esc_html_e( 'Remover', 'paradoxo-vitrine' ); ?></a>
											<?php else : ?>
												<span class="pxv-help"><?php esc_html_e( 'Padrão', 'paradoxo-vitrine' ); ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="pxv-card">
					<div class="pxv-card-head"><h2><?php esc_html_e( 'Adicionar / atualizar espaço', 'paradoxo-vitrine' ); ?></h2></div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:grid;gap:12px;">
						<input type="hidden" name="action" value="pxv_save_slot">
						<?php wp_nonce_field( 'pxv_save_slot' ); ?>

						<div class="pxv-field">
							<label for="pxv_slot_slug"><?php esc_html_e( 'Identificador (slug)', 'paradoxo-vitrine' ); ?></label>
							<input type="text" id="pxv_slot_slug" name="pxv_slot_slug" required placeholder="apos_segundo_paragrafo" pattern="[a-zA-Z0-9_-]+">
						</div>

						<div class="pxv-field">
							<label for="pxv_slot_label"><?php esc_html_e( 'Nome exibido', 'paradoxo-vitrine' ); ?></label>
							<input type="text" id="pxv_slot_label" name="pxv_slot_label" required placeholder="Banner dentro da matéria">
						</div>

						<div class="pxv-field">
							<label for="pxv_slot_min_h"><?php esc_html_e( 'Altura mínima anti-CLS (px)', 'paradoxo-vitrine' ); ?></label>
							<input type="number" id="pxv_slot_min_h" name="pxv_slot_min_h" value="90" min="0" max="1200">
						</div>

						<div class="pxv-field">
							<label for="pxv_slot_rec"><?php esc_html_e( 'Dimensão recomendada', 'paradoxo-vitrine' ); ?></label>
							<input type="text" id="pxv_slot_rec" name="pxv_slot_rec" placeholder="728 × 90 px">
						</div>

						<div class="pxv-field">
							<label for="pxv_slot_auto"><?php esc_html_e( 'Inserção automática (matérias)', 'paradoxo-vitrine' ); ?></label>
							<select id="pxv_slot_auto" name="pxv_slot_auto">
								<?php foreach ( $modes as $mk => $ml ) : ?>
									<option value="<?php echo esc_attr( $mk ); ?>"><?php echo esc_html( $ml ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="pxv-help"><?php esc_html_e( 'Conta apenas parágrafos de nível raiz. Se a matéria não tiver parágrafos suficientes, o espaço não será inserido.', 'paradoxo-vitrine' ); ?></p>
						</div>

						<button type="submit" class="pxv-btn pxv-btn--action" style="justify-content:center;"><?php esc_html_e( 'Salvar espaço', 'paradoxo-vitrine' ); ?></button>
					</form>
				</div>
			</section>
		</div>
		<?php
	}
}
