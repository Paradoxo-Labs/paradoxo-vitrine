<?php
/**
 * Plugin Name: Paradoxo Vitrine
 * Plugin URI: https://github.com/Paradoxo-Labs/paradoxo-vitrine
 * Description: Gerenciamento leve, gratuito e open-source de espaços patrocinados, banners próprios e tags de mídia — compatível com cache de página e reserva de espaço para reduzir saltos de layout (CLS).
 * Version: 1.5.1
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Paradoxo Labs
 * Author URI: https://github.com/Paradoxo-Labs
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PXV_VERSION', '1.5.1' );
define( 'PXV_PLUGIN_FILE', __FILE__ );
define( 'PXV_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PXV_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once PXV_PLUGIN_DIR . 'includes/class-pxv-brand.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-cpt.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-cache.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-slots.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-render.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-metrics.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-admin.php';
require_once PXV_PLUGIN_DIR . 'includes/class-pxv-share.php';

register_activation_hook( __FILE__, 'pxv_activate' );
register_deactivation_hook( __FILE__, 'pxv_deactivate' );

/**
 * Tarefas de ativação do plugin.
 */
function pxv_activate(): void {
	PXV_Metrics::install_table();
	PXV_Cache::schedule_rollover();
}

/**
 * Tarefas de desativação do plugin.
 */
function pxv_deactivate(): void {
	PXV_Cache::unschedule_rollover();
}

/**
 * Inicializa o plugin.
 */
function pxv_init(): void {
	load_plugin_textdomain( 'paradoxo-vitrine', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	PXV_CPT::init();
	PXV_Cache::init();
	PXV_Slots::init();
	PXV_Render::init();
	PXV_Metrics::init();
	PXV_Share::init();
	if ( is_admin() ) {
		PXV_Admin::init();
	}
}
add_action( 'plugins_loaded', 'pxv_init' );

/**
 * Helper público para temas exibirem um espaço cadastrado.
 */
function pxv_render_slot( string $slot ): void {
	PXV_Render::render_slot( $slot );
}
