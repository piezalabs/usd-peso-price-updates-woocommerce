<?php
/**
 * Descarga de la cotización desde dolarapi.com, datos.gov.co (Colombia) o frankfurter.dev (Filipinas).
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

// Las excepciones de la fuente llevan códigos internos que nunca se imprimen: el mensaje se traduce y se escapa al mostrarlo.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Hace un único GET a la fuente y devuelve la cotización validada de la fuente elegida.
 */
final class Precios_Al_Dia_Rate_Source {

	const DEFAULT_URL = 'https://dolarapi.com/v1/dolares';
	const TIMEOUT     = 10;

	/**
	 * Fuente de otro país → URL de su lista. Las que no están acá (Argentina) usan DEFAULT_URL.
	 *
	 * @var array<string,string>
	 */
	const COUNTRY_URLS = array(
		'uy'       => 'https://uy.dolarapi.com/v1/cotizaciones',
		'uy_ebrou' => 'https://uy.dolarapi.com/v1/cotizaciones',
		'cl'       => 'https://cl.dolarapi.com/v1/cotizaciones',
		'mx'       => 'https://mx.dolarapi.com/v1/cotizaciones',
		// TRM oficial (Superintendencia Financiera de Colombia): las últimas 5 filas alcanzan para la vigente y la de mañana.
		'co'       => 'https://www.datos.gov.co/resource/32sa-8pi3.json?%24order=vigenciadesde%20DESC&%24limit=5',
		// Promedio de las cotizaciones de referencia que publican los bancos centrales, entre ellos el de Filipinas.
		'ph'       => 'https://api.frankfurter.dev/v2/rates?base=USD&quotes=PHP',
	);

	/**
	 * Servicio que se nombra en los errores de cada fuente. Las que no están acá usan dolarapi.com.
	 *
	 * @var array<string,string>
	 */
	const SERVICES = array(
		'co' => 'datos.gov.co',
		'ph' => 'frankfurter.dev',
	);

	/**
	 * Obtiene la cotización de venta validada.
	 *
	 * @param string $source_key Clave de la fuente (ver Precios_Al_Dia_Settings::source_labels()).
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int, source: string, fetched_at: int}
	 * @throws Precios_Al_Dia_Source_Exception Ante cualquier falla de red, formato o validación.
	 */
	public static function fetch( $source_key ) {
		// Antes de pedir nada: una cotización de otro país daría precios absurdos.
		Precios_Al_Dia_Settings::assert_currency( $source_key );

		try {
			return self::request( $source_key );
		} catch ( Precios_Al_Dia_Source_Exception $e ) {
			if ( ! isset( self::SERVICES[ $source_key ] ) ) {
				throw $e;
			}
			throw new Precios_Al_Dia_Source_Exception( $e->get_error_code(), array( 'service' => self::SERVICES[ $source_key ] ) + $e->get_error_data() );
		}
	}

	/**
	 * Pide la lista y elige la cotización.
	 *
	 * @param string $source_key Clave de la fuente.
	 * @return array Igual que fetch().
	 * @throws Precios_Al_Dia_Source_Exception Ante cualquier falla de red, formato o validación.
	 */
	private static function request( $source_key ) {
		/**
		 * Filtra la URL de la fuente de cotizaciones (útil para pruebas).
		 *
		 * @param string $url        URL de la lista de cotizaciones.
		 * @param string $source_key Clave de la fuente elegida (desde 1.2.0).
		 */
		$url = (string) apply_filters( 'precios_al_dia_source_url', isset( self::COUNTRY_URLS[ $source_key ] ) ? self::COUNTRY_URLS[ $source_key ] : self::DEFAULT_URL, $source_key );

		// wp_safe_remote_get() rechaza destinos locales o internos, también en las redirecciones.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 2,
				'user-agent'  => 'PreciosAlDia/' . PRECIOS_AL_DIA_VERSION . ' (WordPress plugin)',
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$message = strtolower( $response->get_error_message() );
			if ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'curl error 28' ) ) {
				throw new Precios_Al_Dia_Source_Exception( 'timeout', array( 'seconds' => self::TIMEOUT ) );
			}
			throw new Precios_Al_Dia_Source_Exception( 'network', array( 'detail' => $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			throw new Precios_Al_Dia_Source_Exception( 'http_status', array( 'status' => $status ) );
		}

		$list   = Precios_Al_Dia_Rate_Parser::decode( wp_remote_retrieve_body( $response ) );
		$picked = Precios_Al_Dia_Rate_Parser::pick( $list, $source_key, time() );

		$picked['source']     = $source_key;
		$picked['fetched_at'] = time();
		return $picked;
	}
}
