<?php
/**
 * Métricas leves, agregadas por dia e compatíveis com cache de página.
 * Zero armazenamento de IP, cookies ou dados pessoais no banco.
 *
 * Limitação: contadores públicos enviados pelo navegador não substituem
 * métricas auditadas de faturamento (ex.: GAM, Metrike).
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Metrics {

	public const REST_NAMESPACE = 'paradoxo-vitrine/v1';

	/**
	 * Tamanho máximo aceito no corpo JSON do endpoint admin-ajax (bytes).
	 */
	private const MAX_PAYLOAD_BYTES = 1024;

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'pxv_daily';
	}

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_ajax_pxv_hit', array( __CLASS__, 'handle_ajax_hit' ) );
		add_action( 'wp_ajax_nopriv_pxv_hit', array( __CLASS__, 'handle_ajax_hit' ) );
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
				// Usa admin-ajax por padrão para funcionar mesmo quando plugins de segurança (ex.: AIOS) bloqueiam a REST API pública.
				'endpoint'   => esc_url_raw( admin_url( 'admin-ajax.php?action=pxv_hit' ) ),
				// GA4 desativado por padrão para preservar gestão de consentimento (CMP) do site.
				'ga4Enabled' => (bool) apply_filters( 'pxv_enable_ga4', false ),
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
		if ( ! self::is_allowed_origin() ) {
			return new WP_REST_Response( null, 403 );
		}
		$code = self::record_hit(
			(string) $request->get_param( 'event' ),
			(int) $request->get_param( 'item_id' ),
			(string) $request->get_param( 'slot' ),
			(string) $request->get_param( 'device' )
		);
		return new WP_REST_Response( null, $code );
	}

	/**
	 * Endpoint compatível com sites que bloqueiam a REST API pública (ex.: AIOS).
	 */
	public static function handle_ajax_hit(): void {
		$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		if ( 'POST' !== $method ) {
			status_header( 405 );
			exit;
		}
		if ( ! self::is_allowed_origin() ) {
			status_header( 403 );
			exit;
		}
		$raw = (string) file_get_contents( 'php://input', false, null, 0, self::MAX_PAYLOAD_BYTES + 1 );
		if ( '' === $raw || strlen( $raw ) > self::MAX_PAYLOAD_BYTES ) {
			status_header( 400 );
			exit;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			status_header( 400 );
			exit;
		}
		$code = self::record_hit(
			(string) ( $data['event'] ?? '' ),
			(int) ( $data['item_id'] ?? 0 ),
			(string) ( $data['slot'] ?? '' ),
			(string) ( $data['device'] ?? '' )
		);
		status_header( $code );
		exit;
	}

	/**
	 * Bloqueia apenas requisições claramente cross-origin quando o header Origin é enviado pelo navegador.
	 * Nota: Origin não substitui proteção antifraude em endpoints públicos.
	 */
	private static function is_allowed_origin(): bool {
		if ( (bool) apply_filters( 'pxv_allow_cross_origin', false ) ) {
			return true;
		}
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( '' === $origin ) {
			return true;
		}
		$origin_host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
		$site_host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $origin_host || '' === $site_host ) {
			return false;
		}
		return $origin_host === $site_host;
	}

	/**
	 * Controle proporcional de rajada por item/espaço/dispositivo/evento usando janela curta (60s)
	 * sem armazenar IP ou identificadores pessoais no banco.
	 */
	private static function check_rate_limit( string $event, int $item_id, string $slot, string $device ): bool {
		if ( ! (bool) apply_filters( 'pxv_enable_rate_limit', true ) ) {
			return true;
		}
		$window    = 60;
		$max_hits  = (int) apply_filters( 'pxv_rate_limit_max', 120, $event, $item_id, $slot, $device );
		$bucket_id = hash( 'sha256', $event . '|' . $item_id . '|' . $slot . '|' . $device );
		$key       = 'pxv_rl_' . substr( $bucket_id, 0, 24 );
		$current   = (int) get_transient( $key );

		if ( $current >= $max_hits ) {
			return false;
		}

		set_transient( $key, $current + 1, $window );
		return true;
	}

	/**
	 * Valida integralmente e registra um evento agregado diário.
	 *
	 * Público para facilitar testes automatizados com WordPress real.
	 */
	public static function record_hit( string $event, int $item_id, string $slot, string $device ): int {
		$event  = sanitize_key( $event );
		$slot   = sanitize_key( $slot );
		$device = sanitize_key( $device );

		if ( ! in_array( $event, array( 'impression', 'viewable', 'click' ), true ) ) {
			return 400;
		}
		if ( '' === $device ) {
			$device = 'desktop';
		}
		if ( ! in_array( $device, array( 'desktop', 'mobile' ), true ) ) {
			return 400;
		}

		$slots = PXV_CPT::get_slots();
		if ( ! isset( $slots[ $slot ] ) ) {
			return 400;
		}

		if ( $item_id <= 0 || PXV_CPT::POST_TYPE !== get_post_type( $item_id ) ) {
			return 404;
		}

		// Publicação, ativação, agendamento, associação campanha↔espaço e dispositivo.
		if ( 'publish' !== get_post_status( $item_id ) ) {
			return 409;
		}
		if ( '1' !== (string) get_post_meta( $item_id, '_pxv_active', true ) ) {
			return 409;
		}
		if ( ! PXV_CPT::is_within_schedule( $item_id ) ) {
			return 409;
		}
		$campaign_slot = sanitize_key( (string) get_post_meta( $item_id, '_pxv_slot', true ) );
		if ( $campaign_slot !== $slot ) {
			return 409;
		}
		$campaign_dev = sanitize_key( (string) ( get_post_meta( $item_id, '_pxv_device', true ) ?: 'all' ) );
		if ( 'all' !== $campaign_dev && $campaign_dev !== $device ) {
			return 409;
		}

		if ( ! self::check_rate_limit( $event, $item_id, $slot, $device ) ) {
			return 429;
		}

		$col_map = array(
			'impression' => 'impressions',
			'viewable'   => 'viewable',
			'click'      => 'clicks',
		);
		$col = $col_map[ $event ];

		global $wpdb;
		$table = self::table_name();
		$today = PXV_CPT::today();

		// Incremento atômico diário sem armazenar linha por visita nem dados pessoais.
		$result = $wpdb->query(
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

		if ( false === $result ) {
			return 500;
		}

		return 204;
	}
}
