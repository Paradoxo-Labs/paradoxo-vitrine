<?php
/**
 * Identidade Vitrine 1.0.0 — 02A / Deslocamento.
 *
 * Os SVGs oficiais em curvas são preservados em assets/brand/.
 * Proveniência e hashes: assets/brand/manifest.json e docs/marca.md.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Brand {

	public const VERSION = '1.0.0';

	/**
	 * Ativo controlado pelo plugin, com a versão da marca independente do plugin.
	 */
	public static function asset_url( string $file ): string {
		return add_query_arg( 'ver', self::VERSION, PXV_PLUGIN_URL . 'assets/brand/' . $file );
	}

	public static function stylesheet_url(): string {
		return add_query_arg( 'ver', PXV_VERSION, PXV_PLUGIN_URL . 'assets/css/pxv-brand.css' );
	}

	public static function enqueue_style(): void {
		wp_enqueue_style( 'pxv-brand', self::stylesheet_url(), array(), PXV_VERSION );
	}

	/**
	 * Assinatura única no painel e no relatório, com redução própria no celular.
	 * A fonte em curvas evita substituições tipográficas no logo.
	 */
	public static function render_logo(): void {
		?>
		<div class="pxv-brand-identity">
			<picture>
				<source media="print" srcset="<?php echo esc_url( self::asset_url( 'svg/vitrine-mono-preta.svg' ) ); ?>">
				<source media="(max-width: 480px)" srcset="<?php echo esc_url( self::asset_url( 'svg/simbolo-escura.svg' ) ); ?>">
				<img class="pxv-brand-logo" src="<?php echo esc_url( self::asset_url( 'svg/vitrine-escura.svg' ) ); ?>" width="605" height="200" alt="<?php esc_attr_e( 'Paradoxo Vitrine', 'paradoxo-vitrine' ); ?>" decoding="async">
			</picture>
			<span class="pxv-brand-compact-label" aria-hidden="true">Paradoxo Vitrine</span>
		</div>
		<?php
	}

	/**
	 * Favicons somente no relatório autônomo; o favicon do site não é alterado.
	 */
	public static function render_report_icons(): void {
		foreach ( array( 16, 32, 48 ) as $size ) {
			printf(
				'<link rel="icon" type="image/png" sizes="%1$dx%1$d" href="%2$s">' . "\n",
				$size,
				esc_url( self::asset_url( 'icons/vitrine-icon-escura-' . $size . '.png' ) )
			);
		}
	}
}
