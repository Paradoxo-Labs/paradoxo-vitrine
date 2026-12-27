<?php
/**
 * Link público somente leitura por token com identidade oficial Paradoxo Labs.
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
		add_action( 'admin_post_pxv_regenerate_token', array( __CLASS__, 'handle_regenerate_token' ) );
	}

	public static function regenerate_token( int $post_id ): string {
		$token = bin2hex( random_bytes( 16 ) );
		update_post_meta( $post_id, '_pxv_share_token', $token );
		return $token;
	}

	public static function handle_regenerate_token(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acesso negado.', 'paradoxo-vitrine' ) );
		}
		$post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'pxv_regen_token_' . $post_id );
		if ( $post_id > 0 && PXV_CPT::POST_TYPE === get_post_type( $post_id ) ) {
			self::regenerate_token( $post_id );
		}
		wp_safe_redirect( get_edit_post_link( $post_id, 'raw' ) ?: admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE ) );
		exit;
	}

	public static function is_enabled( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, '_pxv_share_enabled', true );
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
			wp_die( esc_html__( 'Relatório não encontrado.', 'paradoxo-vitrine' ), esc_html__( 'Não encontrado', 'paradoxo-vitrine' ), array( 'response' => 404 ) );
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
			wp_die( esc_html__( 'Relatório não encontrado.', 'paradoxo-vitrine' ), esc_html__( 'Não encontrado', 'paradoxo-vitrine' ), array( 'response' => 404 ) );
		}

		$item_id = (int) $found[0];
		$stored  = (string) get_post_meta( $item_id, '_pxv_share_token', true );
		if ( ! hash_equals( $stored, $token ) || ! self::is_enabled( $item_id ) ) {
			wp_die( esc_html__( 'Relatório não encontrado ou desativado.', 'paradoxo-vitrine' ), esc_html__( 'Não encontrado', 'paradoxo-vitrine' ), array( 'response' => 404 ) );
		}

		global $wpdb;
		$table = PXV_Metrics::table_name();
		$days  = isset( $_GET['days'] ) ? max( 1, min( 365, (int) $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$end   = PXV_CPT::today();
		$start = PXV_CPT::date_minus_days( $days - 1 );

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
		$tot_vr   = $tot_imp > 0 ? ( $tot_view / $tot_imp ) * 100 : 0.0;
		$font_url = PXV_PLUGIN_URL . 'assets/fonts/';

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
				@font-face{font-family:"Syne";font-weight:700;font-display:swap;src:url("<?php echo esc_url( $font_url . 'syne-700.ttf' ); ?>") format("truetype")}
				@font-face{font-family:"Space Mono";font-weight:400;font-display:swap;src:url("<?php echo esc_url( $font_url . 'space-mono-400.ttf' ); ?>") format("truetype")}
				body{margin:0;padding:24px;font-family:Arial,Helvetica,sans-serif;background:#f3f0e9;color:#19191b}
				.wrap{max-width:900px;margin:0 auto}
				.bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;background:#111112;color:#f3f0e9;padding:18px 22px;border-radius:6px;border-bottom:3px solid #ed2633;margin-bottom:16px}
				.brand{font-family:"Space Mono",monospace;font-size:11px;letter-spacing:.17em;text-transform:uppercase;color:#d6d3cb}
				.wm{font-family:"Syne",sans-serif;font-weight:700;font-size:22px;color:#fff}
				.dot{color:#ed2633}
				.btn{padding:7px 12px;border:1px solid #4f4f4b;border-radius:6px;background:transparent;color:#f3f0e9;font-size:12px;font-weight:700;cursor:pointer}
				.card{background:#fff;border:1px solid #dad6cc;border-radius:6px;padding:20px;margin-bottom:16px}
				h1{margin:0 0 4px;font-family:"Syne",sans-serif;font-size:1.45rem;color:#111112}
				.sub{margin:0;color:#62625e;font-size:.88rem}
				.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:16px}
				.kpi{background:#fff;border:1px solid #dad6cc;border-top:3px solid #111112;border-radius:6px;padding:16px}
				.kpi.acc{border-top-color:#c71020}
				.kpi.ok{border-top-color:#17613d}
				.lbl{font-family:"Space Mono",monospace;font-size:10.5px;text-transform:uppercase;letter-spacing:.08em;color:#62625e}
				.val{font-family:"Syne",sans-serif;font-size:1.85rem;font-weight:700;margin-top:6px;color:#111112}
				table{width:100%;border-collapse:collapse;font-size:.9rem}
				th{padding:10px;background:#f3f0e9;border-bottom:1px solid #dad6cc;text-align:left;font-family:"Space Mono",monospace;font-size:10.5px;text-transform:uppercase;color:#62625e}
				td{padding:10px;border-bottom:1px solid #e9e5dc}
				.foot{text-align:center;font-size:.78rem;color:#62625e;margin-top:16px}
				@media print{body{background:#fff;padding:0}.btn{display:none}}
			</style>
		</head>
		<body>
			<div class="wrap">
				<header class="bar">
					<div>
						<span class="brand">PARADOXO</span> &nbsp;<span style="color:#4f4f4b;">|</span>&nbsp; <span class="wm">vitrine<span class="dot">.</span></span>
					</div>
					<button type="button" class="btn" onclick="window.print()">Imprimir / PDF</button>
				</header>
				<div class="card">
					<h1><?php echo esc_html( get_the_title( $item_id ) ); ?></h1>
					<p class="sub"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> &middot; Período: <?php echo esc_html( $start . ' a ' . $end ); ?> (<?php echo esc_html( (string) $days ); ?> dias)</p>
				</div>
				<div class="grid">
					<div class="kpi"><div class="lbl">Impressões</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_imp ) ); ?></div></div>
					<div class="kpi ok"><div class="lbl">Viewability real</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_vr, 1 ) ); ?>%</div></div>
					<div class="kpi"><div class="lbl">Cliques</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_clk ) ); ?></div></div>
					<div class="kpi acc"><div class="lbl">CTR</div><div class="val"><?php echo esc_html( number_format_i18n( $tot_ctr, 2 ) ); ?>%</div></div>
				</div>
				<div class="card">
					<table>
						<thead><tr><th>Data</th><th>Dispositivo</th><th>Impressões</th><th>Reais</th><th>Cliques</th></tr></thead>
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
				</div>
				<p class="foot">Relatório somente leitura &middot; Paradoxo Vitrine &middot; Paradoxo Labs</p>
			</div>
		</body>
		</html>
		<?php
		exit;
	}
}
