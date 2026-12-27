<?php
/**
 * Registro do CPT `pxv_item`, espaços configuráveis e CRUD refinado (Paradoxo Labs).
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_CPT {

	public const POST_TYPE = 'pxv_item';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'render_crud_brand_bar' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_validation_notices' ) );
	}

	/**
	 * Retorna a data atual (YYYY-MM-DD) no fuso horário configurado no WordPress.
	 */
	public static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Retorna uma data (YYYY-MM-DD) N dias antes da data atual no fuso do site.
	 */
	public static function date_minus_days( int $days ): string {
		$days = max( 0, $days );
		$dt   = current_datetime()->setTime( 0, 0, 0 );
		if ( $days > 0 ) {
			$dt = $dt->modify( "-{$days} days" );
		}
		return $dt->format( 'Y-m-d' );
	}

	/**
	 * Valida se uma string representa uma data real no formato ISO YYYY-MM-DD.
	 */
	public static function is_valid_date( string $date ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Verifica se uma campanha está dentro da janela de agendamento (data final inclusiva).
	 */
	public static function is_within_schedule( int $post_id, ?string $today = null ): bool {
		$today = $today ?? self::today();
		$start = trim( (string) get_post_meta( $post_id, '_pxv_start_date', true ) );
		$end   = trim( (string) get_post_meta( $post_id, '_pxv_end_date', true ) );

		if ( '' !== $start && self::is_valid_date( $start ) && $today < $start ) {
			return false;
		}
		if ( '' !== $end && self::is_valid_date( $end ) && $today > $end ) {
			return false;
		}
		return true;
	}

	/**
	 * Chave de transient para avisos de validação do usuário atual.
	 */
	private static function notice_transient_key(): string {
		return 'pxv_notices_' . get_current_user_id();
	}

	/**
	 * Registra um aviso de erro de validação para exibição após o salvamento.
	 */
	private static function add_validation_notice( string $message ): void {
		$key      = self::notice_transient_key();
		$existing = get_transient( $key );
		$messages = is_array( $existing ) ? $existing : array();
		$messages[] = $message;
		set_transient( $key, $messages, 60 );
	}

	/**
	 * Exibe e limpa avisos de validação registrados durante o salvamento da campanha.
	 */
	public static function render_validation_notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$key      = self::notice_transient_key();
		$messages = get_transient( $key );
		if ( empty( $messages ) || ! is_array( $messages ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $messages as $msg ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( (string) $msg ) . '</p></div>';
		}
	}

	/**
	 * Cabeçalho institucional Paradoxo nas telas de listagem e edição de campanhas.
	 */
	public static function render_crud_brand_bar(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || false !== strpos( (string) $screen->id, 'pxv-reports' ) || false !== strpos( (string) $screen->id, 'pxv-slots' ) ) {
			return;
		}
		$is_new      = ( 'add' === $screen->action );
		$reports_url = admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=pxv-reports' );
		?>
		<div class="pxv-brand-bar">
			<div>
				<div class="pxv-lockup">
					<span class="pxv-endorsement">PARADOXO</span>
					<span class="pxv-sep">|</span>
					<span class="pxv-wordmark">vitrine<span class="pxv-wordmark-dot">.</span></span>
				</div>
				<p class="pxv-brand-sub"><?php esc_html_e( 'Gerenciamento de espaços patrocinados, criativos próprios e tags externas.', 'paradoxo-vitrine' ); ?></p>
			</div>
			<div class="pxv-bar-actions">
				<a href="<?php echo esc_url( $reports_url ); ?>" class="pxv-btn pxv-btn--dark-outline"><?php esc_html_e( 'Relatórios', 'paradoxo-vitrine' ); ?></a>
				<?php if ( ! $is_new ) : ?>
					<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . self::POST_TYPE ) ); ?>" class="pxv-btn pxv-btn--action"><?php esc_html_e( '+ Nova campanha', 'paradoxo-vitrine' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @return array<string, array{label: string, min_height: int, recommended: string}>
	 */
	public static function get_slots(): array {
		$defaults = array(
			'topo_1'    => array( 'label' => __( 'Topo 1 (Horizontal)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 970 × 90 px' ),
			'topo_2'    => array( 'label' => __( 'Topo 2 (Horizontal)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 970 × 90 px' ),
			'meio_1'    => array( 'label' => __( 'Meio 1 (Horizontal)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 970 × 90 px' ),
			'meio_2'    => array( 'label' => __( 'Meio 2 (Horizontal)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 970 × 90 px' ),
			'interno_1' => array( 'label' => __( 'Interno 1 (Matéria)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 300 × 250 px' ),
			'interno_2' => array( 'label' => __( 'Interno 2 (Matéria)', 'paradoxo-vitrine' ), 'min_height' => 90, 'recommended' => '728 × 90 px ou 300 × 250 px' ),
			'lateral_1' => array( 'label' => __( 'Lateral 1 (Sidebar)', 'paradoxo-vitrine' ), 'min_height' => 250, 'recommended' => '300 × 250 px' ),
			'lateral_2' => array( 'label' => __( 'Lateral 2 (Sidebar)', 'paradoxo-vitrine' ), 'min_height' => 250, 'recommended' => '300 × 500 px ou 300 × 600 px' ),
		);

		return (array) apply_filters( 'pxv_slots', $defaults );
	}

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'                  => __( 'Vitrine', 'paradoxo-vitrine' ),
					'singular_name'         => __( 'Campanha', 'paradoxo-vitrine' ),
					'add_new'               => __( 'Nova campanha', 'paradoxo-vitrine' ),
					'add_new_item'          => __( 'Nova campanha', 'paradoxo-vitrine' ),
					'edit_item'             => __( 'Editar campanha', 'paradoxo-vitrine' ),
					'new_item'              => __( 'Nova campanha', 'paradoxo-vitrine' ),
					'view_item'             => __( 'Ver campanha', 'paradoxo-vitrine' ),
					'search_items'          => __( 'Pesquisar campanhas', 'paradoxo-vitrine' ),
					'not_found'             => __( 'Nenhuma campanha encontrada.', 'paradoxo-vitrine' ),
					'not_found_in_trash'    => __( 'Nenhuma campanha na lixeira.', 'paradoxo-vitrine' ),
					'all_items'             => __( 'Campanhas', 'paradoxo-vitrine' ),
					'menu_name'             => __( 'Vitrine', 'paradoxo-vitrine' ),
					'filter_items_list'     => __( 'Filtrar lista de campanhas', 'paradoxo-vitrine' ),
					'items_list_navigation' => __( 'Navegação da lista de campanhas', 'paradoxo-vitrine' ),
					'items_list'            => __( 'Lista de campanhas', 'paradoxo-vitrine' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-layout',
				'menu_position'   => 25,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'edit_post'          => 'manage_options',
					'read_post'          => 'manage_options',
					'delete_post'        => 'manage_options',
					'edit_posts'         => 'manage_options',
					'edit_others_posts'  => 'manage_options',
					'publish_posts'      => 'manage_options',
					'read_private_posts' => 'manage_options',
				),
			)
		);
	}

	public static function add_meta_boxes(): void {
		add_meta_box(
			'pxv_settings',
			__( 'Configuração da Campanha e Criativo', 'paradoxo-vitrine' ),
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'pxv_save_meta', 'pxv_meta_nonce' );

		$slot = (string) ( get_post_meta( $post->ID, '_pxv_slot', true ) ?: 'topo_1' );
		if ( metadata_exists( 'post', $post->ID, '_pxv_active' ) ) {
			$raw_active = (string) get_post_meta( $post->ID, '_pxv_active', true );
			$status     = ( '0' === $raw_active ) ? '0' : '1';
		} else {
			$status = '1';
		}
		$kind = (string) ( get_post_meta( $post->ID, '_pxv_kind', true ) ?: 'image' );
		$device      = (string) ( get_post_meta( $post->ID, '_pxv_device', true ) ?: 'all' );
		$img_desktop = (string) get_post_meta( $post->ID, '_pxv_img_desktop', true );
		$img_mobile  = (string) get_post_meta( $post->ID, '_pxv_img_mobile', true );
		$link_url    = (string) get_post_meta( $post->ID, '_pxv_link_url', true );
		$alt_text    = (string) get_post_meta( $post->ID, '_pxv_alt', true );
		$third_party = (string) get_post_meta( $post->ID, '_pxv_code', true );
		$start_date  = (string) get_post_meta( $post->ID, '_pxv_start_date', true );
		$end_date    = (string) get_post_meta( $post->ID, '_pxv_end_date', true );
		$slots       = self::get_slots();
		$rec_map     = array();
		foreach ( $slots as $sk => $sm ) {
			$rec_map[ $sk ] = (string) ( $sm['recommended'] ?? '' );
		}
		$current_rec = $rec_map[ $slot ] ?? '';
		$shortcode   = '[paradoxo_vitrine slot="' . $slot . '"]';
		?>
		<div class="pxv-form-grid">
			<div class="pxv-status-note">
				<?php esc_html_e( 'Dica de fluxo: o botão "Publicar/Atualizar" à direita salva o registro no WordPress. O seletor "Ativa / Pausada" abaixo controla se a campanha está sendo exibida no site.', 'paradoxo-vitrine' ); ?>
			</div>

			<div class="pxv-field">
				<span class="pxv-field-label"><?php esc_html_e( 'Veiculação', 'paradoxo-vitrine' ); ?></span>
				<div class="pxv-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Veiculação da campanha', 'paradoxo-vitrine' ); ?>">
					<label><input type="radio" name="pxv_active" value="1" <?php checked( $status, '1' ); ?>><span><?php esc_html_e( 'Ativa', 'paradoxo-vitrine' ); ?></span></label>
					<label><input type="radio" name="pxv_active" value="0" <?php checked( $status, '0' ); ?>><span><?php esc_html_e( 'Pausada', 'paradoxo-vitrine' ); ?></span></label>
				</div>
			</div>

			<div class="pxv-field">
				<span class="pxv-field-label"><?php esc_html_e( 'Tipo de criativo', 'paradoxo-vitrine' ); ?></span>
				<div class="pxv-seg" role="radiogroup" aria-label="<?php esc_attr_e( 'Tipo de criativo', 'paradoxo-vitrine' ); ?>">
					<label><input type="radio" name="pxv_kind" value="image" <?php checked( $kind, 'image' ); ?>><span><?php esc_html_e( 'Imagem própria', 'paradoxo-vitrine' ); ?></span></label>
					<label><input type="radio" name="pxv_kind" value="code" <?php checked( $kind, 'code' ); ?>><span><?php esc_html_e( 'Tag externa', 'paradoxo-vitrine' ); ?></span></label>
				</div>
			</div>

			<div class="pxv-field">
				<label for="pxv_slot"><?php esc_html_e( 'Espaço', 'paradoxo-vitrine' ); ?></label>
				<select name="pxv_slot" id="pxv_slot">
					<?php foreach ( $slots as $key => $meta ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $slot, $key ); ?>>
							<?php echo esc_html( $meta['label'] . ' (' . $key . ')' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<div class="pxv-shortcode-row">
					<code id="pxv_shortcode_val"><?php echo esc_html( $shortcode ); ?></code>
					<button type="button" class="pxv-btn pxv-btn--sm" id="pxv_copy_shortcode"><?php esc_html_e( 'Copiar', 'paradoxo-vitrine' ); ?></button>
				</div>
			</div>

			<div class="pxv-field">
				<label for="pxv_device"><?php esc_html_e( 'Dispositivo', 'paradoxo-vitrine' ); ?></label>
				<select name="pxv_device" id="pxv_device">
					<option value="all" <?php selected( $device, 'all' ); ?>><?php esc_html_e( 'Todos (Desktop + Mobile)', 'paradoxo-vitrine' ); ?></option>
					<option value="desktop" <?php selected( $device, 'desktop' ); ?>><?php esc_html_e( 'Somente Desktop', 'paradoxo-vitrine' ); ?></option>
					<option value="mobile" <?php selected( $device, 'mobile' ); ?>><?php esc_html_e( 'Somente Mobile', 'paradoxo-vitrine' ); ?></option>
				</select>
			</div>

			<div class="pxv-divider"></div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_img_desktop"><?php esc_html_e( 'Imagem Desktop', 'paradoxo-vitrine' ); ?></label>
				<div class="pxv-input-row">
					<input type="url" name="pxv_img_desktop" id="pxv_img_desktop" value="<?php echo esc_attr( $img_desktop ); ?>" placeholder="https://.../banner.webp">
					<button type="button" class="pxv-btn pxv-pick-media" data-target="pxv_img_desktop"><?php esc_html_e( 'Biblioteca', 'paradoxo-vitrine' ); ?></button>
				</div>
			</div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_img_mobile"><?php esc_html_e( 'Imagem Mobile (opcional)', 'paradoxo-vitrine' ); ?></label>
				<div class="pxv-input-row">
					<input type="url" name="pxv_img_mobile" id="pxv_img_mobile" value="<?php echo esc_attr( $img_mobile ); ?>" placeholder="https://.../banner-mobile.webp">
					<button type="button" class="pxv-btn pxv-pick-media" data-target="pxv_img_mobile"><?php esc_html_e( 'Biblioteca', 'paradoxo-vitrine' ); ?></button>
				</div>
			</div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_link_url"><?php esc_html_e( 'Link de destino', 'paradoxo-vitrine' ); ?></label>
				<input type="url" name="pxv_link_url" id="pxv_link_url" value="<?php echo esc_attr( $link_url ); ?>" placeholder="https://anunciante.com.br">
			</div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_alt"><?php esc_html_e( 'Texto alternativo (alt)', 'paradoxo-vitrine' ); ?></label>
				<input type="text" name="pxv_alt" id="pxv_alt" value="<?php echo esc_attr( $alt_text ); ?>" placeholder="<?php esc_attr_e( 'Nome do anunciante ou descrição curta', 'paradoxo-vitrine' ); ?>">
			</div>

			<div class="pxv-field pxv-field--full pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<div class="pxv-preview-box<?php echo $img_desktop ? '' : ' pxv-is-hidden'; ?>" id="pxv_preview_desktop">
					<?php if ( $img_desktop ) : ?>
						<img id="pxv_preview_img" src="<?php echo esc_url( $img_desktop ); ?>" alt="<?php esc_attr_e( 'Pré-visualização do criativo', 'paradoxo-vitrine' ); ?>">
					<?php endif; ?>
					<div class="pxv-preview-meta" id="pxv_preview_meta">
						<?php if ( $current_rec ) : ?>
							<?php echo esc_html( sprintf( __( 'Recomendado: %s', 'paradoxo-vitrine' ), $current_rec ) ); ?>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<div class="pxv-field pxv-field--full pxv-only-code<?php echo 'image' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_code"><?php esc_html_e( 'Tag de terceiro (HTML / Script)', 'paradoxo-vitrine' ); ?></label>
				<textarea name="pxv_code" id="pxv_code" rows="7" class="code" placeholder="<?php esc_attr_e( 'Cole aqui a tag oficial (ex.: Metrike, AdSense, GAM)', 'paradoxo-vitrine' ); ?>"><?php echo esc_textarea( $third_party ); ?></textarea>
				<p class="pxv-help"><?php esc_html_e( 'Entregue intacta para auditoria. O plugin extrai automaticamente preconnect no <head>. Requer permissão unfiltered_html. Atenção: ocultar por CSS não impede a execução de scripts de terceiros no navegador; prefira tags responsivas em "Todos".', 'paradoxo-vitrine' ); ?></p>
			</div>

			<div class="pxv-divider"></div>

			<div class="pxv-field">
				<label for="pxv_start_date"><?php esc_html_e( 'Início da veiculação', 'paradoxo-vitrine' ); ?></label>
				<input type="date" name="pxv_start_date" id="pxv_start_date" value="<?php echo esc_attr( $start_date ); ?>">
			</div>

			<div class="pxv-field">
				<label for="pxv_end_date"><?php esc_html_e( 'Fim da veiculação (inclusivo)', 'paradoxo-vitrine' ); ?></label>
				<input type="date" name="pxv_end_date" id="pxv_end_date" value="<?php echo esc_attr( $end_date ); ?>">
				<p class="pxv-help"><?php echo esc_html( sprintf( __( 'Deixe vazio para exibição contínua. Usa o fuso horário do site (%s); a data final permanece ativa até o fim do dia.', 'paradoxo-vitrine' ), wp_timezone_string() ) ); ?></p>
			</div>

			<?php if ( class_exists( 'PXV_Share' ) && 'auto-draft' !== $post->post_status ) : ?>
				<?php
				$share_on   = PXV_Share::is_enabled( $post->ID );
				$report_url = PXV_Share::get_report_url( $post->ID );
				$regen_url  = wp_nonce_url(
					add_query_arg(
						array(
							'action'  => 'pxv_regenerate_token',
							'post_id' => $post->ID,
						),
						admin_url( 'admin-post.php' )
					),
					'pxv_regen_token_' . $post->ID
				);
				?>
				<div class="pxv-field pxv-field--full">
					<span class="pxv-field-label"><?php esc_html_e( 'Link compartilhável para o anunciante (somente leitura)', 'paradoxo-vitrine' ); ?></span>
					<div class="pxv-seg" style="margin-bottom:8px;" role="radiogroup" aria-label="<?php esc_attr_e( 'Status do link compartilhável', 'paradoxo-vitrine' ); ?>">
						<label><input type="radio" name="pxv_share_enabled" value="0" <?php checked( ! $share_on ); ?>><span><?php esc_html_e( 'Desativado', 'paradoxo-vitrine' ); ?></span></label>
						<label><input type="radio" name="pxv_share_enabled" value="1" <?php checked( $share_on ); ?>><span><?php esc_html_e( 'Ativado', 'paradoxo-vitrine' ); ?></span></label>
					</div>
					<div class="pxv-input-row">
						<input type="text" readonly value="<?php echo esc_attr( $report_url ); ?>" onclick="this.select();">
						<button type="button" class="pxv-btn" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?php echo esc_attr( wp_json_encode( $report_url ) ); ?>);this.textContent='<?php echo esc_js( __( 'Copiado!', 'paradoxo-vitrine' ) ); ?>';var b=this;setTimeout(function(){b.textContent='<?php echo esc_js( __( 'Copiar', 'paradoxo-vitrine' ) ); ?>';},1800);"><?php esc_html_e( 'Copiar', 'paradoxo-vitrine' ); ?></button>
						<a href="<?php echo esc_url( $report_url ); ?>" target="_blank" rel="noopener noreferrer" class="pxv-btn"><?php esc_html_e( 'Abrir', 'paradoxo-vitrine' ); ?></a>
						<a href="<?php echo esc_url( $regen_url ); ?>" class="pxv-btn" onclick="return confirm('<?php echo esc_js( __( 'Gerar um novo link e invalidar o anterior?', 'paradoxo-vitrine' ) ); ?>');"><?php esc_html_e( 'Revogar', 'paradoxo-vitrine' ); ?></a>
					</div>
					<p class="pxv-help"><?php esc_html_e( 'Desativado por padrão. Ative apenas se quiser enviar o link desta campanha ao anunciante.', 'paradoxo-vitrine' ); ?></p>
				</div>
			<?php endif; ?>
		</div>

		<script>
		(function(){
			var recMap = <?php echo wp_json_encode( $rec_map ); ?>;
			var slotSel = document.getElementById('pxv_slot');
			var scVal = document.getElementById('pxv_shortcode_val');
			var copySc = document.getElementById('pxv_copy_shortcode');
			var prevBox = document.getElementById('pxv_preview_desktop');
			var prevMeta = document.getElementById('pxv_preview_meta');

			function updatePreviewMeta(){
				if (!prevMeta) return;
				var img = document.getElementById('pxv_preview_img');
				var rec = (slotSel && recMap[slotSel.value]) ? recMap[slotSel.value] : '';
				var parts = [];
				if (img && img.naturalWidth && img.naturalHeight) {
					parts.push(img.naturalWidth + ' × ' + img.naturalHeight + ' px');
				}
				if (rec) {
					parts.push(<?php echo wp_json_encode( __( 'Recomendado:', 'paradoxo-vitrine' ) ); ?> + ' ' + rec);
				}
				prevMeta.textContent = parts.join(' • ');
			}

			var initImg = document.getElementById('pxv_preview_img');
			if (initImg) {
				if (initImg.complete) updatePreviewMeta();
				else initImg.addEventListener('load', updatePreviewMeta);
			}

			if (slotSel) {
				slotSel.addEventListener('change', function(){
					if (scVal) scVal.textContent = '[paradoxo_vitrine slot="' + slotSel.value + '"]';
					updatePreviewMeta();
				});
			}

			if (copySc && scVal) {
				copySc.addEventListener('click', function(){
					if (navigator.clipboard) navigator.clipboard.writeText(scVal.textContent);
					copySc.textContent = <?php echo wp_json_encode( __( 'Copiado!', 'paradoxo-vitrine' ) ); ?>;
					setTimeout(function(){ copySc.textContent = <?php echo wp_json_encode( __( 'Copiar', 'paradoxo-vitrine' ) ); ?>; }, 1800);
				});
			}

			var radios = document.querySelectorAll('input[name="pxv_kind"]');
			function sync(){
				var checked = document.querySelector('input[name="pxv_kind"]:checked');
				var isCode = checked && checked.value === 'code';
				document.querySelectorAll('.pxv-only-image').forEach(function(el){ el.classList.toggle('pxv-is-hidden', isCode); });
				document.querySelectorAll('.pxv-only-code').forEach(function(el){ el.classList.toggle('pxv-is-hidden', !isCode); });
			}
			radios.forEach(function(r){ r.addEventListener('change', sync); });

			document.querySelectorAll('.pxv-pick-media').forEach(function(btn){
				btn.addEventListener('click', function(){
					if (!window.wp || !wp.media) return;
					var target = document.getElementById(btn.getAttribute('data-target'));
					var frame = wp.media({ title: 'Selecionar imagem', multiple: false, library: { type: 'image' } });
					frame.on('select', function(){
						var att = frame.state().get('selection').first().toJSON();
						if (target) {
							target.value = att.url;
							if (target.id === 'pxv_img_desktop' && prevBox) {
								prevBox.classList.remove('pxv-is-hidden');
								var oldImg = document.getElementById('pxv_preview_img');
								if (!oldImg) {
									oldImg = document.createElement('img');
									oldImg.id = 'pxv_preview_img';
									oldImg.alt = 'Pré-visualização do criativo';
									prevBox.insertBefore(oldImg, prevMeta);
								}
								oldImg.onload = updatePreviewMeta;
								oldImg.src = att.url;
							}
						}
					});
					frame.open();
				});
			});
		})();
		</script>
		<?php
	}

	public static function save_meta( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['pxv_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pxv_meta_nonce'] ) ), 'pxv_save_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) || self::POST_TYPE !== $post->post_type ) {
			return;
		}

		$slots  = array_keys( self::get_slots() );
		$slot   = isset( $_POST['pxv_slot'] ) ? sanitize_key( wp_unslash( $_POST['pxv_slot'] ) ) : 'topo_1';
		$active = ( isset( $_POST['pxv_active'] ) && '0' === (string) wp_unslash( $_POST['pxv_active'] ) ) ? '0' : '1';
		$kind   = ( isset( $_POST['pxv_kind'] ) && 'code' === (string) wp_unslash( $_POST['pxv_kind'] ) ) ? 'code' : 'image';
		$device = isset( $_POST['pxv_device'] ) ? sanitize_key( wp_unslash( $_POST['pxv_device'] ) ) : 'all';

		$img_desktop = isset( $_POST['pxv_img_desktop'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_img_desktop'] ) ) : '';
		$img_mobile  = isset( $_POST['pxv_img_mobile'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_img_mobile'] ) ) : '';

		update_post_meta( $post_id, '_pxv_slot', in_array( $slot, $slots, true ) ? $slot : 'topo_1' );
		update_post_meta( $post_id, '_pxv_active', $active );
		update_post_meta( $post_id, '_pxv_kind', $kind );
		update_post_meta( $post_id, '_pxv_device', in_array( $device, array( 'all', 'desktop', 'mobile' ), true ) ? $device : 'all' );
		update_post_meta( $post_id, '_pxv_img_desktop', $img_desktop );
		update_post_meta( $post_id, '_pxv_img_mobile', $img_mobile );
		self::store_image_dimensions( $post_id, 'desktop', $img_desktop );
		self::store_image_dimensions( $post_id, 'mobile', $img_mobile );
		update_post_meta( $post_id, '_pxv_link_url', isset( $_POST['pxv_link_url'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_link_url'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_alt', isset( $_POST['pxv_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_alt'] ) ) : '' );

		// Validação estrita de datas (formato YYYY-MM-DD real e ordem início <= fim).
		$raw_start = isset( $_POST['pxv_start_date'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['pxv_start_date'] ) ) ) : '';
		$raw_end   = isset( $_POST['pxv_end_date'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['pxv_end_date'] ) ) ) : '';
		$dates_ok  = true;

		if ( '' !== $raw_start && ! self::is_valid_date( $raw_start ) ) {
			self::add_validation_notice( __( 'Data de início inválida. Use uma data real no formato AAAA-MM-DD. O valor anterior foi mantido.', 'paradoxo-vitrine' ) );
			$dates_ok = false;
		}
		if ( '' !== $raw_end && ! self::is_valid_date( $raw_end ) ) {
			self::add_validation_notice( __( 'Data de fim inválida. Use uma data real no formato AAAA-MM-DD. O valor anterior foi mantido.', 'paradoxo-vitrine' ) );
			$dates_ok = false;
		}
		if ( $dates_ok && '' !== $raw_start && '' !== $raw_end && $raw_start > $raw_end ) {
			self::add_validation_notice( __( 'A data de início não pode ser posterior à data de fim. As datas anteriores foram mantidas.', 'paradoxo-vitrine' ) );
			$dates_ok = false;
		}
		if ( $dates_ok ) {
			update_post_meta( $post_id, '_pxv_start_date', $raw_start );
			update_post_meta( $post_id, '_pxv_end_date', $raw_end );
		}

		$share_on = ( isset( $_POST['pxv_share_enabled'] ) && '1' === (string) wp_unslash( $_POST['pxv_share_enabled'] ) ) ? '1' : '0';
		update_post_meta( $post_id, '_pxv_share_enabled', $share_on );

		if ( current_user_can( 'unfiltered_html' ) && isset( $_POST['pxv_code'] ) ) {
			update_post_meta( $post_id, '_pxv_code', (string) wp_unslash( $_POST['pxv_code'] ) );
		}

		if ( class_exists( 'PXV_Cache' ) ) {
			PXV_Cache::purge( 'campaign_saved' );
		}
	}

	/**
	 * Resolve e armazena dimensões intrínsecas de imagens locais da Biblioteca de Mídia.
	 */
	private static function store_image_dimensions( int $post_id, string $variant, string $url ): void {
		$w_key = '_pxv_img_' . $variant . '_w';
		$h_key = '_pxv_img_' . $variant . '_h';
		if ( '' === $url ) {
			delete_post_meta( $post_id, $w_key );
			delete_post_meta( $post_id, $h_key );
			return;
		}
		$att_id = attachment_url_to_postid( $url );
		if ( $att_id > 0 ) {
			$src = wp_get_attachment_image_src( $att_id, 'full' );
			if ( is_array( $src ) && ! empty( $src[1] ) && ! empty( $src[2] ) ) {
				update_post_meta( $post_id, $w_key, (int) $src[1] );
				update_post_meta( $post_id, $h_key, (int) $src[2] );
				return;
			}
		}
		delete_post_meta( $post_id, $w_key );
		delete_post_meta( $post_id, $h_key );
	}

	/**
	 * @param array<string, string> $cols Colunas.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		return array(
			'cb'          => $cols['cb'] ?? '',
			'pxv_preview' => __( 'Criativo', 'paradoxo-vitrine' ),
			'title'       => __( 'Campanha', 'paradoxo-vitrine' ),
			'pxv_slot'    => __( 'Espaço', 'paradoxo-vitrine' ),
			'pxv_kind'    => __( 'Tipo', 'paradoxo-vitrine' ),
			'pxv_status'  => __( 'Veiculação', 'paradoxo-vitrine' ),
			'pxv_stats'   => __( '30d (Imp / Cliques)', 'paradoxo-vitrine' ),
			'pxv_dates'   => __( 'Período', 'paradoxo-vitrine' ),
		);
	}

	public static function column_content( string $col, int $post_id ): void {
		if ( 'pxv_preview' === $col ) {
			$kind = (string) get_post_meta( $post_id, '_pxv_kind', true );
			$img  = (string) get_post_meta( $post_id, '_pxv_img_desktop', true );
			if ( 'code' === $kind ) {
				echo '<span class="pxv-tag">TAG</span>';
			} elseif ( $img ) {
				echo '<img src="' . esc_url( $img ) . '" alt="" style="width:68px;height:40px;object-fit:cover;border-radius:3px;border:1px solid #d4cfc3;display:block;">';
			} else {
				echo '<span class="pxv-tag">—</span>';
			}
		} elseif ( 'pxv_slot' === $col ) {
			echo '<span class="pxv-tag">' . esc_html( (string) get_post_meta( $post_id, '_pxv_slot', true ) ) . '</span>';
		} elseif ( 'pxv_kind' === $col ) {
			$kind = (string) get_post_meta( $post_id, '_pxv_kind', true );
			echo esc_html( 'code' === $kind ? __( 'Tag externa', 'paradoxo-vitrine' ) : __( 'Imagem', 'paradoxo-vitrine' ) );
		} elseif ( 'pxv_status' === $col ) {
			$raw    = get_post_meta( $post_id, '_pxv_active', true );
			$active = ( '1' === (string) $raw );
			if ( ! $active ) {
				echo '<span class="pxv-tag pxv-tag--warn">' . esc_html__( 'Pausada', 'paradoxo-vitrine' ) . '</span>';
			} elseif ( ! self::is_within_schedule( $post_id ) ) {
				echo '<span class="pxv-tag">' . esc_html__( 'Fora do período', 'paradoxo-vitrine' ) . '</span>';
			} else {
				echo '<span class="pxv-tag pxv-tag--ok">' . esc_html__( 'Ativa', 'paradoxo-vitrine' ) . '</span>';
			}
		} elseif ( 'pxv_stats' === $col ) {
			global $wpdb;
			$table = PXV_Metrics::table_name();
			$start = self::date_minus_days( 29 );
			$row   = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(impressions),0) AS imp, COALESCE(SUM(clicks),0) AS clk FROM {$table} WHERE item_id = %d AND date >= %s",
					$post_id,
					$start
				),
				ARRAY_A
			);
			$imp   = (int) ( $row['imp'] ?? 0 );
			$clk   = (int) ( $row['clk'] ?? 0 );
			$url   = admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=pxv-reports&item_id=' . $post_id );
			echo '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( number_format_i18n( $imp ) ) . '</strong> / ' . esc_html( number_format_i18n( $clk ) ) . '</a>';
		} elseif ( 'pxv_dates' === $col ) {
			$s = (string) get_post_meta( $post_id, '_pxv_start_date', true );
			$e = (string) get_post_meta( $post_id, '_pxv_end_date', true );
			echo esc_html( ( $s || $e ) ? ( $s ?: '∞' ) . ' → ' . ( $e ?: '∞' ) : __( 'Contínuo', 'paradoxo-vitrine' ) );
		}
	}
}
