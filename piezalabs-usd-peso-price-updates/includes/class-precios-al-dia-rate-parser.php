<?php
/**
 * Validación de las respuestas de dolarapi.com, datos.gov.co (TRM) y frankfurter.dev (lógica pura, sin dependencias de WordPress).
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
	 * Clave del ajuste → "casa" de dolarapi.com (Argentina).
	 *
	 * @var array<string,string>
	 */
	const HOUSES = array(
		'official' => 'oficial',
		'mep'      => 'bolsa',
		'blue'     => 'blue',
	);

	/**
	 * Fuentes de otros países: su lista no trae "casa", la cotización se reconoce por el campo "moneda".
	 * "country" sólo sirve para nombrar la cotización en los mensajes.
	 *
	 * @var array<string,array{quote: string, country: string}>
	 */
	const COUNTRY_QUOTES = array(
		'uy'       => array(
			'quote'   => 'USD',
			'country' => 'Uruguay',
		),
		'uy_ebrou' => array(
			'quote'   => 'USD-EBROU',
			'country' => 'Uruguay',
		),
		'cl'       => array(
			'quote'   => 'USD',
			'country' => 'Chile',
		),
		'mx'       => array(
			'quote'   => 'USD',
			'country' => 'México',
		),
	);

	/** Vigencia máxima creíble de una TRM, en días: la más larga (Semana Santa) dura 5. */
	const TRM_MAX_VALID_DAYS = 8;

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
	 * @param string $source_key Clave del ajuste (claves de HOUSES o de COUNTRY_QUOTES, "co" o "ph").
	 * @param int    $now        Marca de tiempo Unix de "ahora" (inyectable para pruebas).
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int}
	 * @throws Precios_Al_Dia_Source_Exception Si falta la casa o el dato no es válido o es viejo.
	 */
	public static function pick( array $rates, $source_key, $now ) {
		if ( 'co' === $source_key ) {
			return self::pick_trm( $rates, (int) $now );
		}
		if ( 'ph' === $source_key ) {
			return self::pick_average( $rates, 'PHP', 'Philippines USD', (int) $now );
		}
		if ( isset( self::HOUSES[ $source_key ] ) ) {
			$house = self::HOUSES[ $source_key ];
			$field = 'casa';
			$match = $house;
		} elseif ( isset( self::COUNTRY_QUOTES[ $source_key ] ) ) {
			$field = 'moneda';
			$match = self::COUNTRY_QUOTES[ $source_key ]['quote'];
			$house = self::COUNTRY_QUOTES[ $source_key ]['country'] . ' ' . $match;
		} else {
			throw new Precios_Al_Dia_Source_Exception( 'unknown_source', array( 'source' => (string) $source_key ) );
		}
		$entry = null;
		foreach ( $rates as $item ) {
			if ( ! is_array( $item ) || ! isset( $item[ $field ] ) || $match !== $item[ $field ]
				|| ( 'casa' === $field && array_key_exists( 'moneda', $item ) && 'USD' !== $item['moneda'] ) ) {
				continue;
			}
			if ( 'moneda' === $field && isset( $item['casa'] ) ) {
				// Las listas de otros países no traen "casa": si aparece, la respuesta es de otro servicio (por ejemplo, Argentina).
				throw new Precios_Al_Dia_Source_Exception( 'unexpected_format' );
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
	 * Extrae la TRM vigente (Colombia) de las filas de datos.gov.co. Cada fila trae su período de vigencia y la del día
	 * siguiente se publica la tarde anterior: se usa la que ya empezó a regir, nunca una futura.
	 *
	 * Si ninguna fila rige hoy no hay tolerancia de días: la fuente dejó de actualizarse. En un fin de semana largo la misma fila
	 * sigue vigente.
	 *
	 * @param array $rows Filas decodificadas (valor, unidad, vigenciadesde, vigenciahasta).
	 * @param int   $now  Marca de tiempo Unix de "ahora".
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int}
	 * @throws Precios_Al_Dia_Source_Exception Si no hay una TRM usable.
	 */
	private static function pick_trm( array $rows, $now ) {
		$house   = 'TRM Colombia';
		$current = null;
		$future  = false;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['valor'], $row['unidad'], $row['vigenciadesde'], $row['vigenciahasta'] ) || 'COP' !== $row['unidad'] ) {
				throw new Precios_Al_Dia_Source_Exception( 'unexpected_format' );
			}
			$from = self::parse_bogota_day( $row['vigenciadesde'] );
			$last = self::parse_bogota_day( $row['vigenciahasta'] );
			if ( null === $from || null === $last || $last < $from || $last - $from >= self::TRM_MAX_VALID_DAYS * 86400 ) {
				throw new Precios_Al_Dia_Source_Exception( 'invalid_date', array( 'house' => $house ) );
			}
			if ( $from > $now ) {
				$future = true;
				continue;
			}
			if ( null !== $current && $from === $current['from'] && $row['valor'] !== $current['value'] ) {
				throw new Precios_Al_Dia_Source_Exception( 'ambiguous_house', array( 'house' => $house ) );
			}
			if ( null === $current || $from > $current['from'] ) {
				$current = array(
					'from'  => $from,
					'until' => $last + 86400,
					'value' => $row['valor'],
				);
			}
		}
		if ( null === $current ) {
			throw new Precios_Al_Dia_Source_Exception( $future ? 'future_date' : 'missing_house', array( 'house' => $house ) );
		}
		// La fuente informa el valor como texto ("3405.82").
		if ( ! is_string( $current['value'] ) || ! preg_match( '/^\d{1,8}(\.\d{1,4})?$/D', $current['value'] )
			|| (float) $current['value'] <= 0 || (float) $current['value'] > self::MAX_RATE ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_rate', array( 'house' => $house ) );
		}
		if ( $now >= $current['until'] ) {
			throw new Precios_Al_Dia_Source_Exception(
				'not_in_force',
				array(
					'house'      => $house,
					'updated_at' => gmdate( 'c', $current['from'] ),
				)
			);
		}
		return array(
			'rate'       => (float) $current['value'],
			'house'      => $house,
			'updated_at' => gmdate( 'c', $current['from'] ),
			'updated_ts' => $current['from'],
		);
	}

	/**
	 * Extrae el promedio de bancos centrales de frankfurter.dev. Se pide un solo par de monedas: la respuesta tiene que ser
	 * exactamente esa fila; con cualquier otra cosa no se usa nada.
	 *
	 * @param array  $rows  Filas decodificadas (date, base, quote, rate).
	 * @param string $quote Moneda pedida (código ISO).
	 * @param string $house Nombre de la cotización para los mensajes.
	 * @param int    $now   Marca de tiempo Unix de "ahora".
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int}
	 * @throws Precios_Al_Dia_Source_Exception Si la fila no es la pedida, el valor no es válido o la fecha es vieja.
	 */
	private static function pick_average( array $rows, $quote, $house, $now ) {
		$row = 1 === count( $rows ) ? $rows[0] : null;
		if ( ! is_array( $row ) || ! isset( $row['base'], $row['quote'] ) || 'USD' !== $row['base'] || $quote !== $row['quote'] ) {
			throw new Precios_Al_Dia_Source_Exception( 'unexpected_format' );
		}
		$rate = isset( $row['rate'] ) ? $row['rate'] : null;
		// Es un promedio y puede traer más decimales que los 4 de la calculadora: se redondea acá.
		$rate = is_int( $rate ) || is_float( $rate ) ? round( (float) $rate, 4 ) : 0.0;
		if ( ! is_finite( $rate ) || $rate <= 0 || $rate > self::MAX_RATE ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_rate', array( 'house' => $house ) );
		}
		// Sólo informa el día; se cuenta desde su comienzo en UTC, que es el caso más estricto para la antigüedad.
		$date       = isset( $row['date'] ) ? $row['date'] : null;
		$updated_ts = is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) ? self::parse_date( $date . 'T00:00:00Z' ) : null;
		if ( null === $updated_ts ) {
			throw new Precios_Al_Dia_Source_Exception( 'invalid_date', array( 'house' => $house ) );
		}
		if ( $updated_ts - $now > self::MAX_FUTURE_SECONDS ) {
			throw new Precios_Al_Dia_Source_Exception( 'future_date', array( 'house' => $house ) );
		}
		if ( $now - $updated_ts > self::MAX_AGE_DAYS * 86400 ) {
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
			'rate'       => $rate,
			'house'      => $house,
			'updated_at' => gmdate( 'c', $updated_ts ),
			'updated_ts' => $updated_ts,
		);
	}

	/**
	 * Marca de tiempo del comienzo de un día de Colombia (UTC-5 todo el año).
	 *
	 * @param mixed $value Fecha de la fuente (por ejemplo "2026-12-22T00:00:00.000").
	 * @return int|null Null si no es una fecha válida.
	 */
	private static function parse_bogota_day( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2})T00:00:00(\.0+)?$/D', $value, $match ) ) {
			return null;
		}
		return self::parse_date( $match[1] . 'T00:00:00-05:00' );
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
