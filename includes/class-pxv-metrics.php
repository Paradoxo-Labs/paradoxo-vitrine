<?php
/**
 * Métricas leves, agregadas por dia e compatíveis com cache de página.
 * Zero coleta de IP, cookies ou dados pessoais.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Metrics {

	public const REST_NAMESPACE = 'paradoxo-vitrine/v1';

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'pxv_daily';
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker' ) );
	}

	/**
	 * Cria a tabela agregada diária na ativação do plugin.
	 */
	public static function install_table(): void {
		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			date date NOT NULL,
			item_id bigint(20) unsigned NOT NULL,
			slot varchar(40) NOT NULL,
			device varchar(10) NOT NULL,
			impressions int(10) unsigned NOT NULL DEFAULT 0,
			viewable int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (date,item_id,slot,device),
			KEY item_date (item_id,date)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	public static function enqueue_tracker(): void {
		$js_path = PXV_PLUGIN_DIR . 'assets/js/pxv-track.js';
		if ( ! file_exists( $js_path ) ) {
			return;
		}
		wp_enqueue_script(
			'pxv-track',
			PXV_PLUGIN_URL . 'assets/js/pxv-track.js',
			array(),
			(string) filemtime( $js_path ),
			true
		);
		wp_localize_script(
			'pxv-track',
			'pxvConfig',
			array(
				'endpoint' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/hit' ) ),
			)
		);
	}

	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/hit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_hit' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'event'   => array(
						'required' => true,
						'type'     => 'string',
					),
					'item_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'slot'    => array(
						'required' => true,
						'type'     => 'string',
					),
					'device'  => array(
						'required' => false,
						'type'     => 'string',
					),
				),
			)
		);
	}

	public static function handle_hit( WP_REST_Request $request ): WP_REST_Response {
		$event   = sanitize_key( (string) $request->get_param( 'event' ) );
		$item_id = (int) $request->get_param( 'item_id' );
		$slot    = sanitize_key( (string) $request->get_param( 'slot' ) );
		$device  = ( 'mobile' === sanitize_key( (string) $request->get_param( 'device' ) ) ) ? 'mobile' : 'desktop';

		if ( ! in_array( $event, array( 'impression', 'viewable', 'click' ), true ) ) {
			return new WP_REST_Response( null, 400 );
		}
		if ( $item_id <= 0 || PXV_CPT::POST_TYPE !== get_post_type( $item_id ) ) {
			return new WP_REST_Response( null, 404 );
		}
		$slots = PXV_CPT::get_slots();
		if ( ! isset( $slots[ $slot ] ) ) {
			return new WP_REST_Response( null, 400 );
		}

		$col_map = array(
			'impression' => 'impressions',
			'viewable'   => 'viewable',
			'click'      => 'clicks',
		);
		$col = $col_map[ $event ];

		global $wpdb;
		$table = self::table_name();
		$today = current_time( 'Y-m-d' );

		// Incremento atômico diário sem armazenar linha por visita.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (date, item_id, slot, device, {$col})
				VALUES (%s, %d, %s, %s, 1)
				ON DUPLICATE KEY UPDATE {$col} = {$col} + 1",
				$today,
				$item_id,
				$slot,
				$device
			)
		);

		return new WP_REST_Response( null, 204 );
	}
}
