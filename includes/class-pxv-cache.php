<?php
/**
 * Estratégia opcional de invalidação de cache de página e virada diária de agendamento.
 *
 * Não promete invalidação universal: integrações suportadas são acionadas apenas quando presentes.
 * Caches externos (CDN, Varnish, Nginx FastCGI) devem ouvir `pxv_cache_purged` ou usar TTL curto.
 *
 * @package paradoxo-vitrine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PXV_Cache {

	public const CRON_HOOK = 'pxv_daily_rollover';

	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'handle_daily_rollover' ) );
		add_action( 'trashed_post', array( __CLASS__, 'on_post_change' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_post_change' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_change' ) );
		add_action( 'init', array( __CLASS__, 'ensure_rollover_scheduled' ), 30 );
	}

	/**
	 * Garante que o evento diário de virada de agendamento esteja agendado.
	 */
	public static function ensure_rollover_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule_rollover();
		}
	}

	/**
	 * Agenda o evento próximo à meia-noite local do site (best-effort; depende do WP-Cron).
	 */
	public static function schedule_rollover(): void {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		$tz   = wp_timezone();
		$next = ( new DateTimeImmutable( 'tomorrow 00:01:00', $tz ) )->getTimestamp();
		wp_schedule_event( $next, 'daily', self::CRON_HOOK );
	}

	/**
	 * Remove o agendamento ao desativar o plugin.
	 */
	public static function unschedule_rollover(): void {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
			$timestamp = wp_next_scheduled( self::CRON_HOOK );
		}
	}

	/**
	 * Disparado diariamente pelo WP-Cron para limpar caches de página na virada de data.
	 */
	public static function handle_daily_rollover(): void {
		self::purge( 'daily_rollover' );
	}

	/**
	 * Reage a lixeira, restauração ou exclusão definitiva de uma campanha.
	 */
	public static function on_post_change( int $post_id ): void {
		if ( PXV_CPT::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		self::purge( 'campaign_status_change' );
	}

	/**
	 * Limpa cache em memória da requisição e aciona integrações conhecidas de cache de página.
	 *
	 * @return string[] Lista de integrações acionadas.
	 */
	public static function purge( string $reason = 'manual' ): array {
		if ( class_exists( 'PXV_Render' ) ) {
			PXV_Render::flush_runtime_cache();
		}

		$triggered = array();

		// Hook público para integrações externas (Cloudflare, Varnish, Nginx FastCGI etc.).
		do_action( 'pxv_cache_purged', $reason );

		/**
		 * Permite desativar a limpeza automática dos plugins de cache suportados.
		 *
		 * @param bool   $enabled Se deve acionar integrações nativas.
		 * @param string $reason  Motivo da invalidação.
		 */
		if ( ! apply_filters( 'pxv_auto_purge_page_cache', true, $reason ) ) {
			return $triggered;
		}

		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
			$triggered[] = 'litespeed';
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$triggered[] = 'wp_rocket';
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$triggered[] = 'w3tc';
		}

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$triggered[] = 'wp_super_cache';
		}

		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$triggered[] = 'wp_fastest_cache';
		}

		return $triggered;
	}
}
