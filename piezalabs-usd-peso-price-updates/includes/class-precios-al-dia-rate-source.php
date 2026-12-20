<?php
/**
 * Descarga de la cotización desde dolarapi.com.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

// Las excepciones de la fuente llevan códigos internos que nunca se imprimen: el mensaje se traduce y se escapa al mostrarlo.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Hace un único GET a dolarapi.com y devuelve la cotización validada de la fuente elegida.
 */
final class Precios_Al_Dia_Rate_Source {

	const DEFAULT_URL = 'https://dolarapi.com/v1/dolares';
	const TIMEOUT     = 10;

	/**
	 * Obtiene la cotización de venta validada.
	 *
	 * @param string $source_key Clave de la fuente (official, mep, blue).
	 * @return array{rate: float, house: string, updated_at: string, updated_ts: int, source: string, fetched_at: int}
	 * @throws Precios_Al_Dia_Source_Exception Ante cualquier falla de red, formato o validación.
	 */
	public static function fetch( $source_key ) {
		/**
		 * Filtra la URL de la fuente de cotizaciones (útil para pruebas).
		 *
		 * @param string $url URL de la lista de cotizaciones.
		 */
		$url = (string) apply_filters( 'precios_al_dia_source_url', self::DEFAULT_URL );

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
