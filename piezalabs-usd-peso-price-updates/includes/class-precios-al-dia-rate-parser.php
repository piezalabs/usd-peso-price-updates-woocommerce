<?php
/**
 * Validación de la respuesta de dolarapi.com (lógica pura, sin dependencias de WordPress).
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

// Las excepciones de la fuente llevan códigos internos que nunca se imprimen: el mensaje se traduce y se escapa al mostrarlo.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Interpreta y valida la lista de cotizaciones. Ante cualquier dato dudoso lanza una excepción:
 * quien llama no debe tocar ningún precio.
 */
final class Precios_Al_Dia_Rate_Parser {

	/** Antigüedad máxima admitida de la cotización, en días. */
	const MAX_AGE_DAYS = 4;

	/** Tolerancia para fechas en el futuro (relojes desfasados), en segundos. */
	const MAX_FUTURE_SECONDS = 86400;

	/** Cotización máxima aceptada (pesos por dólar): por encima se considera un dato absurdo. */
	const MAX_RATE = 10000000;

	/**
	 * Clave del ajuste → "casa" de dolarapi.com.
	 *
	 * @var array<string,string>
	 */
	const HOUSES = array(
		'official' => 'oficial',
		'mep'      => 'bolsa',
		'blue'     => 'blue',
	);

	/**
	 * Decodifica el cuerpo JSON de la respuesta y verifica que sea una lista.
	 *
	 * @param string $body Cuerpo de la respuesta.
	 * @return array
	 * @throws Precios_Al_Dia_Source_Exception Si no es JSON válido o no es una lista.
	 */
	public static function decode( $body ) {
		if ( ! is_string( $body ) || '' === trim( $body ) ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_json' );
		}
		$data = json_decode( $body, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_json' );
		}
		if ( ! is_array( $data ) || ( array() !== $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) {
			throw new Precios_Al_Dia_Source_Exception( 'unexpected_format' );
		}
		return $data;
	}

	/**
	 * Extrae y valida la cotización de venta de la fuente elegida.
	 *
	 * @param array  $rates      Lista decodificada de cotizaciones.
	 * @param string $source_key Clave del ajuste (official, mep, blue).
	 * @param int    $now        Marca de tiempo Unix de "ahora" (inyectable para pruebas).
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int}
	 * @throws Precios_Al_Dia_Source_Exception Si falta la casa o el dato no es válido o es viejo.
	 */
	public static function pick( array $rates, $source_key, $now ) {
		if ( ! isset( self::HOUSES[ $source_key ] ) ) {
			throw new Precios_Al_Dia_Source_Exception( 'unknown_source', array( 'source' => (string) $source_key ) );
		}
		$house = self::HOUSES[ $source_key ];
		$entry = null;
		foreach ( $rates as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['casa'] ) || $house !== $item['casa']
				|| ( array_key_exists( 'moneda', $item ) && 'USD' !== $item['moneda'] ) ) {
				continue;
			}
			if ( null === $entry ) {
				$entry = $item;
				continue;
			}
			// Casa repetida: solo se acepta si informa la misma venta y la misma fecha; si no, el dato es ambiguo.
			$same_rate = isset( $item['venta'], $entry['venta'] ) && $item['venta'] === $entry['venta'];
			$same_date = isset( $item['fechaActualizacion'], $entry['fechaActualizacion'] ) && $item['fechaActualizacion'] === $entry['fechaActualizacion'];
			if ( ! $same_rate || ! $same_date ) {
				throw new Precios_Al_Dia_Source_Exception( 'ambiguous_house', array( 'house' => $house ) );
			}
		}
		if ( null === $entry ) {
			throw new Precios_Al_Dia_Source_Exception( 'missing_house', array( 'house' => $house ) );
		}

		$rate = isset( $entry['venta'] ) ? $entry['venta'] : null;
		if ( ! ( is_int( $rate ) || is_float( $rate ) ) || ! is_finite( (float) $rate ) || $rate <= 0 || $rate > self::MAX_RATE ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_rate', array( 'house' => $house ) );
		}
		// La calculadora trabaja con 4 decimales: una cotización que no se puede representar se rechaza acá.
		$rate_scaled = Precios_Al_Dia_Calculator::to_scaled( $rate, 4 );
		if ( null === $rate_scaled || $rate_scaled <= 0 ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_rate', array( 'house' => $house ) );
		}

		$updated_ts = self::parse_date( isset( $entry['fechaActualizacion'] ) ? $entry['fechaActualizacion'] : null );
		if ( null === $updated_ts ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_date', array( 'house' => $house ) );
		}
		if ( $updated_ts - (int) $now > self::MAX_FUTURE_SECONDS ) {
			throw new Precios_Al_Dia_Source_Exception( 'future_date', array( 'house' => $house ) );
		}
		if ( (int) $now - $updated_ts > self::MAX_AGE_DAYS * 86400 ) {
			throw new Precios_Al_Dia_Source_Exception(
				'stale_rate',
				array(
					'house'      => $house,
					'days'       => self::MAX_AGE_DAYS,
					'updated_at' => gmdate( 'c', $updated_ts ),
				)
			);
		}

		return array(
			'rate'       => (float) $rate,
			'house'      => $house,
			'updated_at' => gmdate( 'c', $updated_ts ),
			'updated_ts' => $updated_ts,
		);
	}

	/**
	 * Convierte la fecha ISO 8601 de la fuente en marca de tiempo Unix.
	 *
	 * @param mixed $value Fecha (por ejemplo "2026-11-30T14:00:00.000Z").
	 * @return int|null Null si no es una fecha válida.
	 */
	private static function parse_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value ) ) {
			return null;
		}
		try {
			$date = new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			return null;
		}
		$errors = DateTimeImmutable::getLastErrors();
		if ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) {
			return null;
		}
		return $date->getTimestamp();
	}
}
