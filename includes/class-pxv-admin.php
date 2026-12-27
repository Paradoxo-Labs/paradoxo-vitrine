<?php
/**
 * Painel de relatórios dentro do WP Admin + exportação CSV (zero bibliotecas externas).
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_pxv_export_csv', array( __CLASS__, 'export_csv' ) );
	}

	public static function register_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PXV_CPT::POST_TYPE,
			'Relatórios — Paradoxo Vitrine',
			'Relatórios',
			'manage_options',
			'pxv-reports',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Lê e sanitiza filtros da query string.
	 *
	 * @return array{range: string, start: string, end: string, item_id: int, slot: string}
	 */
	private static function get_filters(): array {
		$range   = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$item_id = isset( $_GET['item_id'] ) ? (int) $_GET['item_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slot    = isset( $_GET['slot'] ) ? sanitize_key( wp_unslash( $_GET['slot'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$end   = current_time( 'Y-m-d' );
		$days  = array( 'today' => 0, '7d' => 6, '30d' => 29, '90d' => 89 );
		$minus = $days[ $range ] ?? 29;
		$start = gmdate( 'Y-m-d', strtotime( $end . " -{$minus} days" ) );

		return array(
			'range'   => array_key_exists( $range, $days ) ? $range : '30d',
			'start'   => $start,
			'end'     => $end,
			'item_id' => $item_id,
			'slot'    => $slot,
		);
	}

	/**
	 * @param array{start: string, end: string, item_id: int, slot: string} $f Filtros.
	 * @return array<string, mixed>
	 */
	private static function query_data( array $f ): array {
		global $wpdb;
		$table = PXV_Metrics::table_name();

		$where  = array( 'date >= %s', 'date <= %s' );
		$params = array( $f['start'], $f['end'] );

		if ( $f['item_id'] > 0 ) {
			$where[]  = 'item_id = %d';
			$params[] = $f['item_id'];
		}
		if ( '' !== $f['slot'] ) {
			$where[]  = 'slot = %s';
			$params[] = $f['slot'];
		}
		$where_sql = implode( ' AND ', $where );

		$totals = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(impressions),0) AS impressions,
				        COALESCE(SUM(viewable),0) AS viewable,
				        COALESCE(SUM(clicks),0) AS clicks
				 FROM {$table} WHERE {$where_sql}",
				...$params
			),
			ARRAY_A
		);

		$daily = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT date,
				        SUM(impressions) AS impressions,
				        SUM(viewable) AS viewable,
				        SUM(clicks) AS clicks
				 FROM {$table} WHERE {$where_sql}
				 GROUP BY date ORDER BY date ASC",
				...$params
			),
			ARRAY_A
		);

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT item_id, slot, device,
				        SUM(impressions) AS impressions,
				        SUM(viewable) AS viewable,
				        SUM(clicks) AS clicks
				 FROM {$table} WHERE {$where_sql}
				 GROUP BY item_id, slot, device
				 ORDER BY impressions DESC",
				...$params
			),
			ARRAY_A
		);

		return array(
			'totals' => $totals,
			'daily'  => $daily,
			'rows'   => $rows,
		);
	}

	public static function export_csv(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Acesso negado.' );
		}
		check_admin_referer( 'pxv_export_csv' );

		$f    = self::get_filters();
		$data = self::query_data( $f );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="paradoxo-vitrine-' . $f['start'] . '-a-' . $f['end'] . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Campanha', 'ID', 'Espaco', 'Dispositivo', 'Impressoes', 'Visualizacoes_Reais', 'Cliques', 'CTR_%' ) );
		foreach ( $data['rows'] as $r ) {
			$imp = (int) $r['impressions'];
			$clk = (int) $r['clicks'];
			$ctr = $imp > 0 ? round( ( $clk / $imp ) * 100, 2 ) : 0.0;
			fputcsv(
				$out,
				array(
					get_the_title( (int) $r['item_id'] ) ?: '#' . (int) $r['item_id'],
					(int) $r['item_id'],
					(string) $r['slot'],
					(string) $r['device'],
					$imp,
					(int) $r['viewable'],
					$clk,
					$ctr,
				)
			);
		}
		fclose( $out );
		exit;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$f     = self::get_filters();
		$data  = self::query_data( $f );
		$slots = PXV_CPT::get_slots();
		$items = get_posts(
			array(
				'post_type'      => PXV_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$tot_imp  = (int) ( $data['totals']['impressions'] ?? 0 );
		$tot_view = (int) ( $data['totals']['viewable'] ?? 0 );
		$tot_clk  = (int) ( $data['totals']['clicks'] ?? 0 );
		$tot_ctr  = $tot_imp > 0 ? ( $tot_clk / $tot_imp ) * 100 : 0.0;

		$max_imp = 1;
		foreach ( $data['daily'] as $d ) {
			$max_imp = max( $max_imp, (int) $d['impressions'] );
		}

		$csv_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'pxv_export_csv',
					'range'   => $f['range'],
					'item_id' => $f['item_id'],
					'slot'    => $f['slot'],
				),
				admin_url( 'admin-post.php' )
			),
			'pxv_export_csv'
		);
		?>
		<div class="wrap">
			<h1>Relatórios — Paradoxo Vitrine</h1>

			<form method="get" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:16px 0;">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( PXV_CPT::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="pxv-reports">

				<select name="range">
					<option value="today" <?php selected( $f['range'], 'today' ); ?>>Hoje</option>
					<option value="7d" <?php selected( $f['range'], '7d' ); ?>>Últimos 7 dias</option>
					<option value="30d" <?php selected( $f['range'], '30d' ); ?>>Últimos 30 dias</option>
					<option value="90d" <?php selected( $f['range'], '90d' ); ?>>Últimos 90 dias</option>
				</select>

				<select name="item_id">
					<option value="0">Todas as campanhas</option>
					<?php foreach ( $items as $it ) : ?>
						<option value="<?php echo esc_attr( (string) $it->ID ); ?>" <?php selected( $f['item_id'], (int) $it->ID ); ?>>
							<?php echo esc_html( $it->post_title ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<select name="slot">
					<option value="">Todos os espaços</option>
					<?php foreach ( $slots as $sk => $sm ) : ?>
						<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $f['slot'], $sk ); ?>>
							<?php echo esc_html( $sm['label'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<button type="submit" class="button button-primary">Filtrar</button>
				<a href="<?php echo esc_url( $csv_url ); ?>" class="button">Exportar CSV</a>
			</form>

			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:16px 0;">
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;border-radius:4px;">
					<div style="color:#646970;font-size:12px;text-transform:uppercase;">Impressões</div>
					<div style="font-size:28px;font-weight:700;margin-top:4px;"><?php echo esc_html( number_format_i18n( $tot_imp ) ); ?></div>
				</div>
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;border-radius:4px;">
					<div style="color:#646970;font-size:12px;text-transform:uppercase;">Visualizações reais</div>
					<div style="font-size:28px;font-weight:700;margin-top:4px;"><?php echo esc_html( number_format_i18n( $tot_view ) ); ?></div>
				</div>
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;border-radius:4px;">
					<div style="color:#646970;font-size:12px;text-transform:uppercase;">Cliques</div>
					<div style="font-size:28px;font-weight:700;margin-top:4px;"><?php echo esc_html( number_format_i18n( $tot_clk ) ); ?></div>
				</div>
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;border-radius:4px;">
					<div style="color:#646970;font-size:12px;text-transform:uppercase;">CTR</div>
					<div style="font-size:28px;font-weight:700;margin-top:4px;"><?php echo esc_html( number_format_i18n( $tot_ctr, 2 ) ); ?>%</div>
				</div>
			</div>

			<?php if ( ! empty( $data['daily'] ) ) : ?>
				<div style="background:#fff;border:1px solid #dcdcde;padding:16px;border-radius:4px;margin-bottom:16px;">
					<h2 style="margin-top:0;font-size:14px;">Impressões por dia (<?php echo esc_html( $f['start'] . ' → ' . $f['end'] ); ?>)</h2>
					<div style="display:flex;align-items:flex-end;gap:4px;height:140px;padding-top:12px;overflow-x:auto;">
						<?php foreach ( $data['daily'] as $d ) : ?>
							<?php
							$imp = (int) $d['impressions'];
							$pct = max( 2, (int) round( ( $imp / $max_imp ) * 100 ) );
							?>
							<div title="<?php echo esc_attr( $d['date'] . ': ' . $imp . ' imp / ' . (int) $d['clicks'] . ' cliques' ); ?>" style="flex:1;min-width:10px;max-width:36px;height:<?php echo esc_attr( (string) $pct ); ?>%;background:#2271b1;border-radius:2px 2px 0 0;"></div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th>Campanha</th>
						<th>Espaço</th>
						<th>Dispositivo</th>
						<th>Impressões</th>
						<th>Visualizações reais</th>
						<th>Cliques</th>
						<th>CTR</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['rows'] ) ) : ?>
						<tr><td colspan="7">Nenhum registro no período selecionado.</td></tr>
					<?php else : ?>
						<?php foreach ( $data['rows'] as $r ) : ?>
							<?php
							$imp = (int) $r['impressions'];
							$clk = (int) $r['clicks'];
							$ctr = $imp > 0 ? ( $clk / $imp ) * 100 : 0.0;
							?>
							<tr>
								<td><strong><?php echo esc_html( get_the_title( (int) $r['item_id'] ) ?: '#' . (int) $r['item_id'] ); ?></strong></td>
								<td><code><?php echo esc_html( (string) $r['slot'] ); ?></code></td>
								<td><?php echo esc_html( 'mobile' === $r['device'] ? 'Mobile' : 'Desktop' ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $imp ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $r['viewable'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $clk ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $ctr, 2 ) ); ?>%</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
