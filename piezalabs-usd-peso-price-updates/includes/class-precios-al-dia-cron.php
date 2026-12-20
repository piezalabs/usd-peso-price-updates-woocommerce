<?php
/**
 * Programación diaria con WP-Cron.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Programa, desprograma y ejecuta la actualización diaria.
 */
final class Precios_Al_Dia_Cron {

	const HOOK = 'precios_al_dia_daily_update';

	/**
	 * Engancha la ejecución del evento y la sincronización con la opción.
	 */
	public static function register_hooks() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'add_option_' . Precios_Al_Dia_Settings::OPTION, array( __CLASS__, 'on_option_added' ), 10, 2 );
		add_action( 'update_option_' . Precios_Al_Dia_Settings::OPTION, array( __CLASS__, 'on_option_updated' ), 10, 2 );
	}

	/**
	 * Al activar el plugin: crea los ajustes por defecto y programa el evento si la opción está activa.
	 */
	public static function activate() {
		if ( false === get_option( Precios_Al_Dia_Settings::OPTION, false ) ) {
			add_option( Precios_Al_Dia_Settings::OPTION, Precios_Al_Dia_Settings::defaults() );
		}
		self::sync_schedule( Precios_Al_Dia_Settings::get() );
	}

	/**
	 * Al desactivar el plugin: desprograma el evento.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Reprograma si la opción está activa y el evento falta (por ejemplo tras una actualización).
	 */
	public static function ensure_schedule() {
		if ( Precios_Al_Dia_Settings::auto_update_enabled() && ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Se ejecuta cuando se crea la opción de ajustes.
	 *
	 * @param string $option Nombre de la opción.
	 * @param mixed  $value  Valor.
	 */
	public static function on_option_added( $option, $value ) {
		self::sync_schedule( is_array( $value ) ? $value : array() );
	}

	/**
	 * Se ejecuta cuando cambian los ajustes.
	 *
	 * @param mixed $old_value Valor anterior.
	 * @param mixed $value     Valor nuevo.
	 */
	public static function on_option_updated( $old_value, $value ) {
		self::sync_schedule( is_array( $value ) ? $value : array() );
	}

	/**
	 * Programa o desprograma el evento según la opción de actualización automática.
	 *
	 * @param array $settings Ajustes.
	 */
	public static function sync_schedule( array $settings ) {
		if ( Precios_Al_Dia_Settings::auto_update_enabled( $settings ) ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				self::schedule();
			}
		} else {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Programa el evento diario a partir de mañana a las 10:00 (hora del sitio), cuando la cotización del día ya está publicada.
	 */
	private static function schedule() {
		$first = new DateTimeImmutable( 'tomorrow 10:00', wp_timezone() );
		wp_schedule_event( $first->getTimestamp(), 'daily', self::HOOK );
	}

	/**
	 * Callback del evento: misma ruta que "Actualizar ahora".
	 */
	public static function run() {
		if ( ! precios_al_dia_is_woocommerce_active() || ! precios_al_dia_is_supported_platform() || ! Precios_Al_Dia_Settings::auto_update_enabled() ) {
			return;
		}
		try {
			Precios_Al_Dia_Updater::update_now( 'cron' );
		} catch ( Throwable $e ) {
			// update_now() ya captura sus errores; esto es una red de seguridad para que el cron nunca termine en un error fatal.
			Precios_Al_Dia_Updater::record_error( 'unexpected', array( 'detail' => $e->getMessage() ), 'cron' );
		}
	}
}
