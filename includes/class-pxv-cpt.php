<?php
/**
 * Registro do CPT `pxv_item`, espaços configuráveis e metaboxes de campanha.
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
	}

	/**
	 * Lista de espaços disponíveis (extensível via filtro `pxv_slots`).
	 *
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
					'singular_name' => 'Item da Vitrine',
					'add_new_item'  => 'Adicionar Item',
					'edit_item'     => 'Editar Item',
					'all_items'     => 'Todos os Itens',
					'menu_name'     => 'Vitrine',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-megaphone',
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
			'Configuração do Espaço e Criativo',
			array( __CLASS__, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'pxv_save_meta', 'pxv_meta_nonce' );

		$slot        = (string) get_post_meta( $post->ID, '_pxv_slot', true );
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
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pxv_active">Status</label></th>
				<td>
					<select name="pxv_active" id="pxv_active">
						<option value="1" <?php selected( $status, '1' ); ?>>Ativo</option>
						<option value="0" <?php selected( $status, '0' ); ?>>Pausado</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_slot">Espaço</label></th>
				<td>
					<select name="pxv_slot" id="pxv_slot">
						<?php foreach ( $slots as $key => $meta ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $slot, $key ); ?>>
								<?php echo esc_html( $meta['label'] ); ?> (<?php echo esc_html( $key ); ?>)
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">Shortcode: <code>[paradoxo_vitrine slot="<?php echo esc_html( $slot ?: 'topo_1' ); ?>"]</code></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_device">Dispositivo</label></th>
				<td>
					<select name="pxv_device" id="pxv_device">
						<option value="all" <?php selected( $device, 'all' ); ?>>Todos</option>
						<option value="desktop" <?php selected( $device, 'desktop' ); ?>>Somente Desktop</option>
						<option value="mobile" <?php selected( $device, 'mobile' ); ?>>Somente Mobile</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_kind">Tipo de criativo</label></th>
				<td>
					<select name="pxv_kind" id="pxv_kind">
						<option value="image" <?php selected( $kind, 'image' ); ?>>Imagem própria + Link</option>
						<option value="code" <?php selected( $kind, 'code' ); ?>>Tag de terceiro (HTML/Script)</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_img_desktop">URL da imagem (Desktop)</label></th>
				<td><input type="url" class="large-text" name="pxv_img_desktop" id="pxv_img_desktop" value="<?php echo esc_attr( $img_desktop ); ?>" placeholder="https://.../banner.webp"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_img_mobile">URL da imagem (Mobile — opcional)</label></th>
				<td><input type="url" class="large-text" name="pxv_img_mobile" id="pxv_img_mobile" value="<?php echo esc_attr( $img_mobile ); ?>" placeholder="https://.../banner-mobile.webp"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_link_url">Link de destino</label></th>
				<td><input type="url" class="large-text" name="pxv_link_url" id="pxv_link_url" value="<?php echo esc_attr( $link_url ); ?>" placeholder="https://anunciante.com.br"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_alt">Texto alternativo (alt)</label></th>
				<td><input type="text" class="regular-text" name="pxv_alt" id="pxv_alt" value="<?php echo esc_attr( $alt_text ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pxv_code">Código / Tag de terceiro</label></th>
				<td>
					<textarea name="pxv_code" id="pxv_code" rows="6" class="large-text code"><?php echo esc_textarea( $third_party ); ?></textarea>
					<p class="description">Usado apenas quando o tipo for <strong>Tag de terceiro</strong> (requer permissão <code>unfiltered_html</code>).</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Período de veiculação</th>
				<td>
					<label>Início: <input type="date" name="pxv_start_date" value="<?php echo esc_attr( $start_date ); ?>"></label>
					&nbsp;&nbsp;
					<label>Fim: <input type="date" name="pxv_end_date" value="<?php echo esc_attr( $end_date ); ?>"></label>
					<p class="description">Deixe vazio para exibição contínua.</p>
				</td>
			</tr>
			<?php if ( class_exists( 'PXV_Share' ) && 'auto-draft' !== $post->post_status ) : ?>
				<tr>
					<th scope="row">Relatório do anunciante</th>
					<td>
						<input type="text" class="large-text" readonly value="<?php echo esc_attr( PXV_Share::get_report_url( $post->ID ) ); ?>" onclick="this.select();">
						<p class="description">Link somente leitura (sem login) para enviar ao anunciante.</p>
					</td>
				</tr>
			<?php endif; ?>
		</table>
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
			'cb'         => $cols['cb'] ?? '',
			'title'      => 'Campanha',
			'pxv_slot'   => 'Espaço',
			'pxv_kind'   => 'Tipo',
			'pxv_status' => 'Status',
			'pxv_dates'  => 'Período',
		);
	}

	public static function column_content( string $col, int $post_id ): void {
		if ( 'pxv_slot' === $col ) {
			echo '<code>' . esc_html( (string) get_post_meta( $post_id, '_pxv_slot', true ) ) . '</code>';
		} elseif ( 'pxv_kind' === $col ) {
			$kind = (string) get_post_meta( $post_id, '_pxv_kind', true );
			echo esc_html( 'code' === $kind ? 'Tag externa' : 'Imagem' );
		} elseif ( 'pxv_status' === $col ) {
			$active = (string) get_post_meta( $post_id, '_pxv_active', true );
			echo '1' === $active ? '<strong style="color:#15803d;">Ativo</strong>' : '<span style="color:#6b7280;">Pausado</span>';
		} elseif ( 'pxv_dates' === $col ) {
			$s = (string) get_post_meta( $post_id, '_pxv_start_date', true );
			$e = (string) get_post_meta( $post_id, '_pxv_end_date', true );
			echo esc_html( ( $s || $e ) ? ( $s ?: '∞' ) . ' → ' . ( $e ?: '∞' ) : 'Contínuo' );
		}
	}
}
