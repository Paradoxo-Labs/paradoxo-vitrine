<?php
/**
 * Registro do CPT `pxv_item`, espaços configuráveis e CRUD moderno com branding Paradoxo.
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
	}

	/**
	 * Cabeçalho institucional Paradoxo nas telas de listagem e edição de campanhas.
	 */
	public static function render_crud_brand_bar(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || false !== strpos( (string) $screen->id, 'pxv-reports' ) ) {
			return;
		}
		$reports_url = admin_url( 'edit.php?post_type=' . self::POST_TYPE . '&page=pxv-reports' );
		?>
		<div class="pxv-brand-bar">
			<div>
				<div class="pxv-lockup">
					<span class="pxv-endorsement">PARADOXO</span>
					<span class="pxv-sep">|</span>
					<span class="pxv-wordmark">vitrine<span class="pxv-wordmark-dot">.</span></span>
				</div>
				<p class="pxv-brand-sub">Gerenciamento de espaços patrocinados, criativos próprios e tags externas.</p>
			</div>
			<div class="pxv-bar-actions">
				<a href="<?php echo esc_url( $reports_url ); ?>" class="pxv-btn pxv-btn--dark-outline">Relatórios</a>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . self::POST_TYPE ) ); ?>" class="pxv-btn pxv-btn--action">+ Nova campanha</a>
			</div>
		</div>
		<?php
	}

	/**
	 * @return array<string, array{label: string, min_height: int}>
	 */
	public static function get_slots(): array {
		$defaults = array(
			'topo_1'    => array( 'label' => 'Topo 1 (Horizontal)', 'min_height' => 90 ),
			'topo_2'    => array( 'label' => 'Topo 2 (Horizontal)', 'min_height' => 90 ),
			'meio_1'    => array( 'label' => 'Meio 1 (Horizontal)', 'min_height' => 90 ),
			'meio_2'    => array( 'label' => 'Meio 2 (Horizontal)', 'min_height' => 90 ),
			'interno_1' => array( 'label' => 'Interno 1 (Matéria)', 'min_height' => 90 ),
			'interno_2' => array( 'label' => 'Interno 2 (Matéria)', 'min_height' => 90 ),
			'lateral_1' => array( 'label' => 'Lateral 1 (Sidebar)', 'min_height' => 250 ),
			'lateral_2' => array( 'label' => 'Lateral 2 (Sidebar)', 'min_height' => 250 ),
		);

		return (array) apply_filters( 'pxv_slots', $defaults );
	}

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => 'Vitrine',
					'singular_name' => 'Campanha',
					'add_new_item'  => 'Nova campanha',
					'edit_item'     => 'Editar campanha',
					'all_items'     => 'Campanhas',
					'menu_name'     => 'Vitrine',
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
			'Configuração da Campanha e Criativo',
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'pxv_save_meta', 'pxv_meta_nonce' );

		$slot        = (string) ( get_post_meta( $post->ID, '_pxv_slot', true ) ?: 'topo_1' );
		$status      = (string) ( get_post_meta( $post->ID, '_pxv_active', true ) ?: '1' );
		$kind        = (string) ( get_post_meta( $post->ID, '_pxv_kind', true ) ?: 'image' );
		$device      = (string) ( get_post_meta( $post->ID, '_pxv_device', true ) ?: 'all' );
		$img_desktop = (string) get_post_meta( $post->ID, '_pxv_img_desktop', true );
		$img_mobile  = (string) get_post_meta( $post->ID, '_pxv_img_mobile', true );
		$link_url    = (string) get_post_meta( $post->ID, '_pxv_link_url', true );
		$alt_text    = (string) get_post_meta( $post->ID, '_pxv_alt', true );
		$third_party = (string) get_post_meta( $post->ID, '_pxv_code', true );
		$start_date  = (string) get_post_meta( $post->ID, '_pxv_start_date', true );
		$end_date    = (string) get_post_meta( $post->ID, '_pxv_end_date', true );
		$slots       = self::get_slots();
		?>
		<div class="pxv-form-grid">
			<div class="pxv-field">
				<label>Status</label>
				<div class="pxv-seg">
					<label><input type="radio" name="pxv_active" value="1" <?php checked( $status, '1' ); ?>><span>Ativa</span></label>
					<label><input type="radio" name="pxv_active" value="0" <?php checked( $status, '0' ); ?>><span>Pausada</span></label>
				</div>
			</div>

			<div class="pxv-field">
				<label>Tipo de criativo</label>
				<div class="pxv-seg">
					<label><input type="radio" name="pxv_kind" value="image" <?php checked( $kind, 'image' ); ?>><span>Imagem própria</span></label>
					<label><input type="radio" name="pxv_kind" value="code" <?php checked( $kind, 'code' ); ?>><span>Tag externa</span></label>
				</div>
			</div>

			<div class="pxv-field">
				<label for="pxv_slot">Espaço</label>
				<select name="pxv_slot" id="pxv_slot">
					<?php foreach ( $slots as $key => $meta ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $slot, $key ); ?>>
							<?php echo esc_html( $meta['label'] ); ?> (<?php echo esc_html( $key ); ?>)
						</option>
					<?php endforeach; ?>
				</select>
				<p class="pxv-help">Shortcode: <code>[paradoxo_vitrine slot="<?php echo esc_html( $slot ); ?>"]</code></p>
			</div>

			<div class="pxv-field">
				<label for="pxv_device">Dispositivo</label>
				<select name="pxv_device" id="pxv_device">
					<option value="all" <?php selected( $device, 'all' ); ?>>Todos (Desktop + Mobile)</option>
					<option value="desktop" <?php selected( $device, 'desktop' ); ?>>Somente Desktop</option>
					<option value="mobile" <?php selected( $device, 'mobile' ); ?>>Somente Mobile</option>
				</select>
			</div>

			<div class="pxv-divider"></div>

			<div class="pxv-field pxv-field--full pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_img_desktop">Imagem Desktop</label>
				<div class="pxv-input-row">
					<input type="url" name="pxv_img_desktop" id="pxv_img_desktop" value="<?php echo esc_attr( $img_desktop ); ?>" placeholder="https://.../banner.webp">
					<button type="button" class="pxv-btn pxv-pick-media" data-target="pxv_img_desktop">Biblioteca</button>
				</div>
				<div class="pxv-preview-box<?php echo $img_desktop ? '' : ' pxv-is-hidden'; ?>" id="pxv_preview_desktop">
					<?php if ( $img_desktop ) : ?>
						<img src="<?php echo esc_url( $img_desktop ); ?>" alt="Pré-visualização">
					<?php endif; ?>
				</div>
			</div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_img_mobile">Imagem Mobile (opcional)</label>
				<div class="pxv-input-row">
					<input type="url" name="pxv_img_mobile" id="pxv_img_mobile" value="<?php echo esc_attr( $img_mobile ); ?>" placeholder="https://.../banner-mobile.webp">
					<button type="button" class="pxv-btn pxv-pick-media" data-target="pxv_img_mobile">Biblioteca</button>
				</div>
			</div>

			<div class="pxv-field pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_link_url">Link de destino</label>
				<input type="url" name="pxv_link_url" id="pxv_link_url" value="<?php echo esc_attr( $link_url ); ?>" placeholder="https://anunciante.com.br">
			</div>

			<div class="pxv-field pxv-field--full pxv-only-image<?php echo 'code' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_alt">Texto alternativo (alt)</label>
				<input type="text" name="pxv_alt" id="pxv_alt" value="<?php echo esc_attr( $alt_text ); ?>" placeholder="Nome do anunciante ou descrição curta">
			</div>

			<div class="pxv-field pxv-field--full pxv-only-code<?php echo 'image' === $kind ? ' pxv-is-hidden' : ''; ?>">
				<label for="pxv_code">Tag de terceiro (HTML / Script)</label>
				<textarea name="pxv_code" id="pxv_code" rows="7" class="code" placeholder="Cole aqui a tag oficial (ex.: Metrike, AdSense, GAM)"><?php echo esc_textarea( $third_party ); ?></textarea>
				<p class="pxv-help">Entregue intacta para auditoria. O plugin extrai automaticamente <code>preconnect</code> no <code>&lt;head&gt;</code>. Requer <code>unfiltered_html</code>.</p>
			</div>

			<div class="pxv-divider"></div>

			<div class="pxv-field">
				<label for="pxv_start_date">Início da veiculação</label>
				<input type="date" name="pxv_start_date" id="pxv_start_date" value="<?php echo esc_attr( $start_date ); ?>">
			</div>

			<div class="pxv-field">
				<label for="pxv_end_date">Fim da veiculação</label>
				<input type="date" name="pxv_end_date" id="pxv_end_date" value="<?php echo esc_attr( $end_date ); ?>">
				<p class="pxv-help">Deixe vazio para exibição contínua.</p>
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
					<label>Link compartilhável para o anunciante (somente leitura)</label>
					<div class="pxv-seg" style="margin-bottom:8px;">
						<label><input type="radio" name="pxv_share_enabled" value="0" <?php checked( ! $share_on ); ?>><span>Desativado</span></label>
						<label><input type="radio" name="pxv_share_enabled" value="1" <?php checked( $share_on ); ?>><span>Ativado</span></label>
					</div>
					<div class="pxv-input-row">
						<input type="text" readonly value="<?php echo esc_attr( $report_url ); ?>" onclick="this.select();">
						<button type="button" class="pxv-btn" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?php echo esc_attr( wp_json_encode( $report_url ) ); ?>);this.textContent='Copiado';var b=this;setTimeout(function(){b.textContent='Copiar';},1800);">Copiar</button>
						<a href="<?php echo esc_url( $report_url ); ?>" target="_blank" rel="noopener noreferrer" class="pxv-btn">Abrir</a>
						<a href="<?php echo esc_url( $regen_url ); ?>" class="pxv-btn" onclick="return confirm('Gerar um novo link e invalidar o anterior?');">Revogar</a>
					</div>
					<p class="pxv-help">Desativado por padrão. Ative apenas se quiser enviar o link desta campanha ao anunciante.</p>
				</div>
			<?php endif; ?>
		</div>

		<script>
		(function(){
			var radios = document.querySelectorAll('input[name="pxv_kind"]');
			function sync(){
				var isCode = document.querySelector('input[name="pxv_kind"]:checked')?.value === 'code';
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
							if (target.id === 'pxv_img_desktop') {
								var box = document.getElementById('pxv_preview_desktop');
								if (box) { box.classList.remove('pxv-is-hidden'); box.innerHTML = '<img src="' + att.url + '" alt="Pré-visualização">'; }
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
		$active = ( isset( $_POST['pxv_active'] ) && '0' === $_POST['pxv_active'] ) ? '0' : '1';
		$kind   = ( isset( $_POST['pxv_kind'] ) && 'code' === $_POST['pxv_kind'] ) ? 'code' : 'image';
		$device = isset( $_POST['pxv_device'] ) ? sanitize_key( wp_unslash( $_POST['pxv_device'] ) ) : 'all';

		update_post_meta( $post_id, '_pxv_slot', in_array( $slot, $slots, true ) ? $slot : 'topo_1' );
		update_post_meta( $post_id, '_pxv_active', $active );
		update_post_meta( $post_id, '_pxv_kind', $kind );
		update_post_meta( $post_id, '_pxv_device', in_array( $device, array( 'all', 'desktop', 'mobile' ), true ) ? $device : 'all' );
		update_post_meta( $post_id, '_pxv_img_desktop', isset( $_POST['pxv_img_desktop'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_img_desktop'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_img_mobile', isset( $_POST['pxv_img_mobile'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_img_mobile'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_link_url', isset( $_POST['pxv_link_url'] ) ? esc_url_raw( wp_unslash( $_POST['pxv_link_url'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_alt', isset( $_POST['pxv_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_alt'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_start_date', isset( $_POST['pxv_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_start_date'] ) ) : '' );
		update_post_meta( $post_id, '_pxv_end_date', isset( $_POST['pxv_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['pxv_end_date'] ) ) : '' );

		$share_on = ( isset( $_POST['pxv_share_enabled'] ) && '1' === $_POST['pxv_share_enabled'] ) ? '1' : '0';
		update_post_meta( $post_id, '_pxv_share_enabled', $share_on );

		if ( current_user_can( 'unfiltered_html' ) && isset( $_POST['pxv_code'] ) ) {
			update_post_meta( $post_id, '_pxv_code', (string) wp_unslash( $_POST['pxv_code'] ) );
		}
	}

	/**
	 * @param array<string, string> $cols Colunas.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		return array(
			'cb'          => $cols['cb'] ?? '',
			'pxv_preview' => 'Criativo',
			'title'       => 'Campanha',
			'pxv_slot'    => 'Espaço',
			'pxv_kind'    => 'Tipo',
			'pxv_status'  => 'Status',
			'pxv_dates'   => 'Período',
		);
	}

	public static function column_content( string $col, int $post_id ): void {
		if ( 'pxv_preview' === $col ) {
			$kind = (string) get_post_meta( $post_id, '_pxv_kind', true );
			$img  = (string) get_post_meta( $post_id, '_pxv_img_desktop', true );
			if ( 'code' === $kind ) {
				echo '<span class="pxv-tag">TAG</span>';
			} elseif ( $img ) {
				echo '<img src="' . esc_url( $img ) . '" alt="" style="width:68px;height:40px;object-fit:cover;border-radius:3px;border:1px solid #dad6cc;display:block;">';
			} else {
				echo '<span class="pxv-tag">—</span>';
			}
		} elseif ( 'pxv_slot' === $col ) {
			echo '<span class="pxv-tag">' . esc_html( (string) get_post_meta( $post_id, '_pxv_slot', true ) ) . '</span>';
		} elseif ( 'pxv_kind' === $col ) {
			$kind = (string) get_post_meta( $post_id, '_pxv_kind', true );
			echo esc_html( 'code' === $kind ? 'Tag externa' : 'Imagem' );
		} elseif ( 'pxv_status' === $col ) {
			$active = (string) get_post_meta( $post_id, '_pxv_active', true );
			echo '1' === $active ? '<span class="pxv-tag pxv-tag--ok">Ativa</span>' : '<span class="pxv-tag pxv-tag--warn">Pausada</span>';
		} elseif ( 'pxv_dates' === $col ) {
			$s = (string) get_post_meta( $post_id, '_pxv_start_date', true );
			$e = (string) get_post_meta( $post_id, '_pxv_end_date', true );
			echo esc_html( ( $s || $e ) ? ( $s ?: '∞' ) . ' → ' . ( $e ?: '∞' ) : 'Contínuo' );
		}
	}
}
