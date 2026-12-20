<?php
/**
 * Ajustes del plugin (lectura, valores por defecto y saneamiento).
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Acceso a los ajustes guardados en la opción precios_al_dia_settings.
 */
final class Precios_Al_Dia_Settings {

	const OPTION = 'precios_al_dia_settings';

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'source'      => 'official',
			'margin'      => '0',
			'rounding'    => Precios_Al_Dia_Calculator::ROUND_NONE,
			'max_change'  => '30',
			'auto_update' => 'yes',
		);
	}

	/**
	 * Devuelve los ajustes actuales completados con los valores por defecto.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );
	}

	/**
	 * Indica si la actualización automática diaria está activada.
	 *
	 * @param array|null $settings Ajustes (si es null se leen los guardados).
	 * @return bool
	 */
	public static function auto_update_enabled( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get();
		return isset( $settings['auto_update'] ) && 'yes' === $settings['auto_update'];
	}

	/**
	 * Fuentes disponibles (clave → etiqueta).
	 *
	 * @return array
	 */
	public static function source_labels() {
		return array(
			'official' => __( 'Official dollar (selling)', 'piezalabs-usd-peso-price-updates' ),
			'mep'      => __( 'MEP / bolsa dollar (selling)', 'piezalabs-usd-peso-price-updates' ),
			'blue'     => __( 'Blue dollar (selling)', 'piezalabs-usd-peso-price-updates' ),
		);
	}

	/**
	 * Modos de redondeo (clave → etiqueta).
	 *
	 * @return array
	 */
	public static function rounding_labels() {
		return array(
			Precios_Al_Dia_Calculator::ROUND_NONE    => __( 'No rounding (to the store\'s decimals)', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::ROUND_INTEGER => __( 'To the nearest integer', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::ROUND_UP_10   => __( 'Up to the next multiple of 10', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::ROUND_UP_100  => __( 'Up to the next multiple of 100', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::ROUND_UP_1000 => __( 'Up to the next multiple of 1000', 'piezalabs-usd-peso-price-updates' ),
		);
	}

	/**
	 * Sanea los ajustes enviados desde el formulario. Un valor inválido conserva el anterior y deja un aviso.
	 *
	 * @param mixed $input Valores enviados.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = self::get();
		$input   = is_array( $input ) ? $input : array();
		$clean   = $current;

		$source          = isset( $input['source'] ) ? sanitize_key( $input['source'] ) : '';
		$clean['source'] = array_key_exists( $source, self::source_labels() ) ? $source : $current['source'];

		$rounding          = isset( $input['rounding'] ) ? sanitize_key( $input['rounding'] ) : '';
		$clean['rounding'] = in_array( $rounding, Precios_Al_Dia_Calculator::rounding_modes(), true ) ? $rounding : $current['rounding'];

		$margin = self::normalize_number( isset( $input['margin'] ) ? $input['margin'] : '' );
		if ( null === $margin || (float) $margin <= -100 || (float) $margin > Precios_Al_Dia_Calculator::MAX_MARGIN_PCT ) {
			self::add_error( 'margin', __( 'The margin must be a number greater than -100 and up to 1000 (for example 35 or 12.5). The previous value was kept.', 'piezalabs-usd-peso-price-updates' ) );
		} else {
			$clean['margin'] = $margin;
		}

		$max_change = self::normalize_number( isset( $input['max_change'] ) ? $input['max_change'] : '' );
		if ( null === $max_change || (float) $max_change < 0 || (float) $max_change > 1000 ) {
			self::add_error( 'max_change', __( 'The change limit must be a number between 0 and 1000 (0 = no limit). The previous value was kept.', 'piezalabs-usd-peso-price-updates' ) );
		} else {
			$clean['max_change'] = $max_change;
		}

		$auto                 = isset( $input['auto_update'] ) ? sanitize_text_field( (string) $input['auto_update'] ) : '';
		$clean['auto_update'] = in_array( $auto, array( 'yes', '1', 'on' ), true ) ? 'yes' : 'no';

		return $clean;
	}

	/**
	 * Normaliza un número con hasta 2 decimales (acepta coma o punto; admite signo negativo).
	 *
	 * @param mixed $value Valor.
	 * @return string|null
	 */
	private static function normalize_number( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = str_replace( ',', '.', trim( sanitize_text_field( (string) $value ) ) );
		if ( ! preg_match( '/^-?\d{1,4}(\.\d{1,2})?$/', $value ) ) {
			return null;
		}
		$number = (float) $value;
		return 0.0 === $number ? '0' : rtrim( rtrim( number_format( $number, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Registra un error de validación para mostrarlo en la pantalla de ajustes.
	 *
	 * @param string $code    Código.
	 * @param string $message Mensaje.
	 */
	private static function add_error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'precios_al_dia_' . $code, $message );
		}
	}
}
