<?php
/**
 * Link público somente leitura por token para o anunciante acompanhar sua campanha.
 * Zero login necessário, isolamento estrito por token e noindex garantido.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Share {

	public static function init(): void {
		add_action( 'save_post_' . PXV_CPT::POST_TYPE, array( __CLASS__, 'ensure_token' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_public_report' ) );
	}

	public static function get_or_create_token( int $post_id ): string {
		$token = (string) get_post_meta( $post_id, '_pxv_share_token', true );
		if ( strlen( $token ) >= 24 ) {
			return $token;
		}
		$token = bin2hex( random_bytes( 16 ) );
		update_post_meta( $post_id, '_pxv_share_token', $token );
		return $token;
	}

	public static function ensure_token( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		self::get_or_create_token( $post_id );
	}

	public static function get_report_url( int $post_id ): string {
		return add_query_arg( 'pxv_report', self::get_or_create_token( $post_id ), home_url( '/' ) );
	}

	public static function maybe_render_public_report(): void {
		if ( ! isset( $_GET['pxv_report'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['pxv_report'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			status_header( 404 );
			wp_die( 'Relatório não encontrado.' );
		}

		$found = get_posts(
			array(
				'post_type'      => PXV_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'meta_key'       => '_pxv_share_token',
				'meta_value'     => $token,
				'fields'         => 'ids',
			)
		);

		if ( empty( $found ) ) {
			status_header( 404 );
			wp_die( 'Relatório não encontrado.' );
		}

		$item_id = (int) $found[0];
		$stored  = (string) get_post_meta( $item_id, '_pxv_share_token', true );
		if ( ! hash_equals( $stored, $token ) ) {
			status_header( 404 );
			wp_die( 'Relatório não encontrado.' );
		}

		global $wpdb;
		$table = PXV_Metrics::table_name();
		$days  = isset( $_GET['days'] ) ? max( 1, min( 365, (int) $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$end   = current_time( 'Y-m-d' );
		$start = gmdate( 'Y-m-d', strtotime( $end . ' -' . ( $days - 1 ) . ' days' ) );

		$totals = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(impressions),0) AS impressions,
				        COALESCE(SUM(viewable),0) AS viewable,
				        COALESCE(SUM(clicks),0) AS clicks
				 FROM {$table} WHERE item_id = %d AND date >= %s AND date <= %s",
				$item_id,
				$start,
				$end
			),
			ARRAY_A
		);

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT date, device, SUM(impressions) AS impressions, SUM(viewable) AS viewable, SUM(clicks) AS clicks
				 FROM {$table} WHERE item_id = %d AND date >= %s AND date <= %s
				 GROUP BY date, device ORDER BY date DESC, device ASC",
				$item_id,
				$start,
				$end
			),
			ARRAY_A
		);

		$tot_imp  = (int) ( $totals['impressions'] ?? 0 );
		$tot_view = (int) ( $totals['viewable'] ?? 0 );
		$tot_clk  = (int) ( $totals['clicks'] ?? 0 );
		$tot_ctr  = $tot_imp > 0 ? ( $tot_clk / $tot_imp ) * 100 : 0.0;

		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Cache-Control: no-store' );
		?>
		<!doctype html>
		<html lang="pt-BR">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<meta name="robots" content="noindex, nofollow">
			<title>Relatório — <?php echo esc_html( get_the_title( $item_id ) ); ?></title>
			<style>
				body{margin:0;padding:24px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f3f4f6;color:#111827}
				.wrap{max-width:880px;margin:0 auto;background:#fff;padding:24px;border-radius:8px;border:1px solid #e5e7eb}
				h1{margin:0 0 4px;font-size:1.5rem}
				.sub{margin:0 0 20px;color:#6b7280;font-size:.9rem}
				.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px}
				.card{background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;padding:14px}
				.lbl{font-size:.75rem;text-transform:uppercase;color:#6b7280}
				.val{font-size:1.6rem;font-weight:800;margin-top:4px}
				table{width:100%;border-collapse:collapse;font-size:.9rem}
				th,td{padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:left}
				th{background:#f9fafb;font-weight:700}
				.foot{margin-top:16px;font-size:.8rem;color:#6b7280}
			</style>
		</head>
		<body>
			<div class="wrap">
				<h1><?php echo esc_html( get_the_title( $item_id ) ); ?></h1>
				<p class="sub"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> &middot; Período: <?php echo esc_html( $start . ' a ' . $end ); ?> (<?php echo esc_html( (string) $days ); ?> dias)</p>
				<div class="grid">
					<div class="card"><div class="lbl">Impressões</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_imp ) ); ?></div></div>
					<div class="card"><div class="lbl">Visualizações reais</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_view ) ); ?></div></div>
					<div class="card"><div class="lbl">Cliques</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_clk ) ); ?></div></div>
					<div class="card"><div class="lbl">CTR</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_ctr, 2 ) ); ?>%</div></div>
				</div>
				<table>
					<thead><tr><th>Data</th><th>Dispositivo</th><th>Impressões</th><th>Visualizações reais</th><th>Cliques</th></tr></thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr><td colspan="5">Nenhum registro no período.</td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $r ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $r['date'] ); ?></td>
									<td><?php echo esc_html( 'mobile' === $r['device'] ? 'Mobile' : 'Desktop' ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $r['impressions'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $r['viewable'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $r['clicks'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
				<p class="foot">Relatório somente leitura gerado por <strong>Paradoxo Vitrine</strong>.</p>
			</div>
		</body>
		</html>
		<?php
		exit;
	}
}
