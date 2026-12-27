<?php
/**
 * Painel moderno de relatórios e insights inteligentes dentro do WP Admin.
 * Zero bibliotecas externas (SVG + CSS moderno + JS nativo mínimo).
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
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

	public static function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, 'pxv-reports' ) ) {
			return;
		}
		$css_path = PXV_PLUGIN_DIR . 'assets/css/pxv-admin.css';
		if ( file_exists( $css_path ) ) {
			wp_enqueue_style( 'pxv-admin', PXV_PLUGIN_URL . 'assets/css/pxv-admin.css', array(), (string) filemtime( $css_path ) );
		}
	}

	/**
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

		$by_device = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT device,
				        SUM(impressions) AS impressions,
				        SUM(viewable) AS viewable,
				        SUM(clicks) AS clicks
				 FROM {$table} WHERE {$where_sql}
				 GROUP BY device",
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
			'totals'    => $totals,
			'by_device' => $by_device,
			'daily'     => $daily,
			'rows'      => $rows,
		);
	}

	/**
	 * Gera gráfico SVG leve com duas séries (impressões + visualizações reais).
	 *
	 * @param array<int, array<string, mixed>> $daily Dados diários.
	 */
	private static function render_svg_chart( array $daily ): string {
		if ( empty( $daily ) ) {
			return '<div class="pxv-empty">Ainda não há dados diários neste período.</div>';
		}
		$max = 1;
		foreach ( $daily as $d ) {
			$max = max( $max, (int) $d['impressions'], (int) $d['viewable'] );
		}
		$w     = 720;
		$h     = 175;
		$pad_b = 26;
		$pad_t = 12;
		$plot  = $h - $pad_b - $pad_t;
		$n     = count( $daily );
		$gap   = $w / max( 1, $n );
		$bw    = max( 6, min( 26, ( $gap * 0.36 ) ) );

		$svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Impressões e visualizações reais por dia">';
		for ( $i = 0; $i <= 3; $i++ ) {
			$y = $pad_t + ( $plot / 3 ) * $i;
			$svg .= '<line x1="0" y1="' . round( $y, 1 ) . '" x2="' . $w . '" y2="' . round( $y, 1 ) . '" stroke="#f1f5f9" stroke-width="1"/>';
		}
		foreach ( $daily as $idx => $d ) {
			$imp = (int) $d['impressions'];
			$vw  = (int) $d['viewable'];
			$clk = (int) $d['clicks'];
			$cx  = $gap * $idx + $gap / 2;

			$h1 = max( 2, ( $imp / $max ) * $plot );
			$h2 = max( 2, ( $vw / $max ) * $plot );
			$y1 = $pad_t + $plot - $h1;
			$y2 = $pad_t + $plot - $h2;

			$tip = esc_attr( $d['date'] . " — {$imp} impressões | {$vw} reais | {$clk} cliques" );
			$svg .= '<g><title>' . $tip . '</title>';
			$svg .= '<rect x="' . round( $cx - $bw - 1, 1 ) . '" y="' . round( $y1, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $h1, 1 ) . '" rx="3" fill="#0284c7"/>';
			$svg .= '<rect x="' . round( $cx + 1, 1 ) . '" y="' . round( $y2, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $h2, 1 ) . '" rx="3" fill="#38bdf8"/>';
			if ( $n <= 14 || 0 === $idx || $idx === $n - 1 || 0 === $idx % (int) ceil( $n / 7 ) ) {
				$lbl = substr( (string) $d['date'], 5 );
				$svg .= '<text x="' . round( $cx, 1 ) . '" y="' . ( $h - 6 ) . '" text-anchor="middle" font-size="10" fill="#94a3b8">' . esc_html( $lbl ) . '</text>';
			}
			$svg .= '</g>';
		}
		$svg .= '</svg>';
		return $svg;
	}

	/**
	 * Gera insights automáticos com base nas métricas do período.
	 *
	 * @param array<string, mixed> $data Dados.
	 * @return array<int, array{tone: string, text: string}>
	 */
	private static function build_insights( array $data ): array {
		$insights = array();
		$imp      = (int) ( $data['totals']['impressions'] ?? 0 );
		$vw       = (int) ( $data['totals']['viewable'] ?? 0 );
		$clk      = (int) ( $data['totals']['clicks'] ?? 0 );

		if ( 0 === $imp ) {
			$insights[] = array(
				'tone' => 'info',
				'text' => 'Assim que os leitores visualizarem seus espaços ativos, os insights automáticos aparecerão aqui.',
			);
			return $insights;
		}

		$view_rate = ( $vw / $imp ) * 100;
		if ( $view_rate >= 70 ) {
			$insights[] = array(
				'tone' => 'good',
				'text' => sprintf( 'Excelente viewability (%.1f%%): a maioria das impressões realmente entrou na tela do leitor.', $view_rate ),
			);
		} elseif ( $view_rate >= 45 ) {
			$insights[] = array(
				'tone' => 'info',
				'text' => sprintf( 'Viewability moderado (%.1f%%): banners mais altos na página tendem a elevar ainda mais a entrega real.', $view_rate ),
			);
		} else {
			$insights[] = array(
				'tone' => 'warn',
				'text' => sprintf( 'Viewability baixo (%.1f%%): considere mover o banner para uma posição acima da dobra ou sticky.', $view_rate ),
			);
		}

		$best_ctr = -1.0;
		$best_row = null;
		foreach ( $data['rows'] as $r ) {
			$ri = (int) $r['impressions'];
			if ( $ri <= 0 ) {
				continue;
			}
			$rc = ( (int) $r['clicks'] / $ri ) * 100;
			if ( $rc > $best_ctr ) {
				$best_ctr = $rc;
				$best_row = $r;
			}
		}
		if ( $best_row && $clk > 0 ) {
			$name       = get_the_title( (int) $best_row['item_id'] ) ?: '#' . (int) $best_row['item_id'];
			$insights[] = array(
				'tone' => 'good',
				'text' => sprintf( 'Melhor desempenho: "%s" no espaço %s (%s) com CTR de %.2f%%.', $name, $best_row['slot'], $best_row['device'], $best_ctr ),
			);
		}

		return $insights;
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
		fputcsv( $out, array( 'Campanha', 'ID', 'Espaco', 'Dispositivo', 'Impressoes', 'Visualizacoes_Reais', 'Viewability_%', 'Cliques', 'CTR_%' ) );
		foreach ( $data['rows'] as $r ) {
			$imp = (int) $r['impressions'];
			$vw  = (int) $r['viewable'];
			$clk = (int) $r['clicks'];
			$ctr = $imp > 0 ? round( ( $clk / $imp ) * 100, 2 ) : 0.0;
			$vr  = $imp > 0 ? round( ( $vw / $imp ) * 100, 1 ) : 0.0;
			fputcsv( $out, array( get_the_title( (int) $r['item_id'] ) ?: '#' . (int) $r['item_id'], (int) $r['item_id'], (string) $r['slot'], (string) $r['device'], $imp, $vw, $vr, $clk, $ctr ) );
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
		$tot_vr   = $tot_imp > 0 ? ( $tot_view / $tot_imp ) * 100 : 0.0;

		$desk_imp = 0;
		$mob_imp  = 0;
		foreach ( $data['by_device'] as $dv ) {
			if ( 'mobile' === $dv['device'] ) {
				$mob_imp = (int) $dv['impressions'];
			} else {
				$desk_imp = (int) $dv['impressions'];
			}
		}
		$dv_sum   = max( 1, $desk_imp + $mob_imp );
		$desk_pct = $tot_imp > 0 ? round( ( $desk_imp / $dv_sum ) * 100 ) : 0;
		$mob_pct  = $tot_imp > 0 ? ( 100 - $desk_pct ) : 0;

		$insights = self::build_insights( $data );
		$base_url = admin_url( 'edit.php?post_type=' . PXV_CPT::POST_TYPE . '&page=pxv-reports' );
		$csv_url  = wp_nonce_url(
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
		$periods  = array( 'today' => 'Hoje', '7d' => '7d', '30d' => '30d', '90d' => '90d' );
		?>
		<div class="pxv-dash">
			<header class="pxv-hero">
				<div class="pxv-hero-brand">
					<div class="pxv-hero-logo">
						<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l4-4 3 3 5-6"/></svg>
					</div>
					<div>
						<h1>Paradoxo Vitrine</h1>
						<p>Inteligência de campanhas, viewability real e desempenho por espaço &middot; <?php echo esc_html( $f['start'] . ' → ' . $f['end'] ); ?></p>
					</div>
				</div>
				<div class="pxv-hero-actions">
					<div class="pxv-pill-group" role="tablist" aria-label="Período">
						<?php foreach ( $periods as $pk => $pl ) : ?>
							<?php
							$purl = add_query_arg( array( 'range' => $pk, 'item_id' => $f['item_id'], 'slot' => $f['slot'] ), $base_url );
							?>
							<a class="pxv-pill<?php echo ( $f['range'] === $pk ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( $purl ); ?>"><?php echo esc_html( $pl ); ?></a>
						<?php endforeach; ?>
					</div>
					<a href="<?php echo esc_url( $csv_url ); ?>" class="pxv-btn pxv-btn--ghost">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
						CSV
					</a>
				</div>
			</header>

			<form method="get" class="pxv-filterbar">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( PXV_CPT::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="pxv-reports">
				<input type="hidden" name="range" value="<?php echo esc_attr( $f['range'] ); ?>">
				<select name="item_id" onchange="this.form.submit()">
					<option value="0">Todas as campanhas</option>
					<?php foreach ( $items as $it ) : ?>
						<option value="<?php echo esc_attr( (string) $it->ID ); ?>" <?php selected( $f['item_id'], (int) $it->ID ); ?>>
							<?php echo esc_html( $it->post_title ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<select name="slot" onchange="this.form.submit()">
					<option value="">Todos os espaços</option>
					<?php foreach ( $slots as $sk => $sm ) : ?>
						<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $f['slot'], $sk ); ?>>
							<?php echo esc_html( $sm['label'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . PXV_CPT::POST_TYPE ) ); ?>" class="pxv-btn pxv-btn--primary" style="margin-left:auto;">+ Nova campanha</a>
			</form>

			<section class="pxv-kpis">
				<div class="pxv-kpi">
					<div class="pxv-kpi-top">
						<span class="pxv-kpi-label">Impressões</span>
						<span class="pxv-kpi-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></span>
					</div>
					<div class="pxv-kpi-val"><?php echo esc_html( number_format_i18n( $tot_imp ) ); ?></div>
					<div class="pxv-kpi-sub">Total entregue no período</div>
				</div>
				<div class="pxv-kpi">
					<div class="pxv-kpi-top">
						<span class="pxv-kpi-label">Viewability real</span>
						<span class="pxv-kpi-icon pxv-kpi-icon--green"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg></span>
					</div>
					<div class="pxv-kpi-val"><?php echo esc_html( number_format_i18n( $tot_vr, 1 ) ); ?>%</div>
					<div class="pxv-kpi-sub"><?php echo esc_html( number_format_i18n( $tot_view ) ); ?> visíveis (≥50% por 1s)</div>
				</div>
				<div class="pxv-kpi">
					<div class="pxv-kpi-top">
						<span class="pxv-kpi-label">Cliques</span>
						<span class="pxv-kpi-icon pxv-kpi-icon--violet"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5"/></svg></span>
					</div>
					<div class="pxv-kpi-val"><?php echo esc_html( number_format_i18n( $tot_clk ) ); ?></div>
					<div class="pxv-kpi-sub">Interações registradas</div>
				</div>
				<div class="pxv-kpi">
					<div class="pxv-kpi-top">
						<span class="pxv-kpi-label">CTR médio</span>
						<span class="pxv-kpi-icon pxv-kpi-icon--amber"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg></span>
					</div>
					<div class="pxv-kpi-val"><?php echo esc_html( number_format_i18n( $tot_ctr, 2 ) ); ?>%</div>
					<div class="pxv-kpi-sub">Cliques ÷ Impressões</div>
				</div>
			</section>

			<section class="pxv-grid-2">
				<div class="pxv-card">
					<div class="pxv-card-head">
						<h2>Evolução diária</h2>
						<div class="pxv-legend">
							<span><i class="pxv-dot" style="background:#0284c7;"></i>Impressões</span>
							<span><i class="pxv-dot" style="background:#38bdf8;"></i>Viewable</span>
						</div>
					</div>
					<div class="pxv-chart-wrap">
						<?php echo self::render_svg_chart( $data['daily'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>

				<div class="pxv-card">
					<div class="pxv-card-head"><h2>Dispositivos & Insights</h2></div>
					<div class="pxv-split-row">
						<span><strong>Desktop</strong> &middot; <?php echo esc_html( number_format_i18n( $desk_imp ) ); ?></span>
						<span><?php echo esc_html( (string) $desk_pct ); ?>%</span>
					</div>
					<div class="pxv-split-row">
						<span><strong>Mobile</strong> &middot; <?php echo esc_html( number_format_i18n( $mob_imp ) ); ?></span>
						<span><?php echo esc_html( (string) $mob_pct ); ?>%</span>
					</div>
					<div class="pxv-split-bar" role="img" aria-label="Proporção desktop versus mobile">
						<div class="pxv-split-seg pxv-split-seg--desk" style="width:<?php echo esc_attr( (string) $desk_pct ); ?>%;"></div>
						<div class="pxv-split-seg pxv-split-seg--mob" style="width:<?php echo esc_attr( (string) $mob_pct ); ?>%;"></div>
					</div>

					<div class="pxv-insights">
						<?php foreach ( $insights as $ins ) : ?>
							<?php
							$icls = 'pxv-insight';
							if ( 'good' === $ins['tone'] ) {
								$icls .= ' pxv-insight--good';
							} elseif ( 'warn' === $ins['tone'] ) {
								$icls .= ' pxv-insight--warn';
							}
							?>
							<div class="<?php echo esc_attr( $icls ); ?>">
								<span><?php echo esc_html( $ins['text'] ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<section class="pxv-card">
				<div class="pxv-card-head">
					<h2>Desempenho por campanha</h2>
					<span class="pxv-badge"><?php echo esc_html( count( $data['rows'] ) . ' linha(s)' ); ?></span>
				</div>
				<div class="pxv-table-wrap">
					<table class="pxv-table">
						<thead>
							<tr>
								<th>Campanha</th>
								<th>Espaço</th>
								<th>Dispositivo</th>
								<th>Impressões</th>
								<th>Viewability</th>
								<th>Cliques</th>
								<th>CTR</th>
								<th>Compartilhar</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $data['rows'] ) ) : ?>
								<tr><td colspan="8" class="pxv-empty">Nenhum registro no período selecionado.</td></tr>
							<?php else : ?>
								<?php foreach ( $data['rows'] as $r ) : ?>
									<?php
									$iid   = (int) $r['item_id'];
									$imp   = (int) $r['impressions'];
									$vw    = (int) $r['viewable'];
									$clk   = (int) $r['clicks'];
									$ctr   = $imp > 0 ? ( $clk / $imp ) * 100 : 0.0;
									$vr    = $imp > 0 ? ( $vw / $imp ) * 100 : 0.0;
									$vcls  = $vr >= 70 ? 'pxv-badge--green' : ( $vr >= 45 ? 'pxv-badge--blue' : 'pxv-badge--amber' );
									$share = class_exists( 'PXV_Share' ) ? PXV_Share::get_report_url( $iid ) : '';
									?>
									<tr>
										<td><a href="<?php echo esc_url( get_edit_post_link( $iid ) ?: '#' ); ?>"><strong><?php echo esc_html( get_the_title( $iid ) ?: '#' . $iid ); ?></strong></a></td>
										<td><span class="pxv-badge pxv-badge--blue"><?php echo esc_html( (string) $r['slot'] ); ?></span></td>
										<td><span class="pxv-badge pxv-badge--violet"><?php echo esc_html( 'mobile' === $r['device'] ? 'Mobile' : 'Desktop' ); ?></span></td>
										<td><?php echo esc_html( number_format_i18n( $imp ) ); ?></td>
										<td><span class="pxv-badge <?php echo esc_attr( $vcls ); ?>"><?php echo esc_html( number_format_i18n( $vr, 1 ) ); ?>%</span></td>
										<td><?php echo esc_html( number_format_i18n( $clk ) ); ?></td>
										<td><strong><?php echo esc_html( number_format_i18n( $ctr, 2 ) ); ?>%</strong></td>
										<td>
											<?php if ( $share ) : ?>
												<button type="button" class="pxv-btn pxv-btn--sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?php echo esc_attr( wp_json_encode( $share ) ); ?>);this.textContent='Copiado!';var b=this;setTimeout(function(){b.textContent='Copiar link';},1800);">Copiar link</button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</section>
		</div>
		<?php
	}
}
