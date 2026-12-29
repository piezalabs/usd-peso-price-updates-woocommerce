<?php
/**
 * Excepción de la fuente de cotizaciones.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Error de la fuente de cotizaciones con un código estable (para traducir el mensaje en la capa de WordPress).
 */
class Precios_Al_Dia_Source_Exception extends Exception {

	/**
	 * Código estable del error (timeout, network, http_status, invalid_json, unexpected_format,
	 * unknown_source, missing_house, invalid_rate, invalid_date, stale_rate, not_in_force).
	 *
	 * @var string
	 */
	private $error_code;

	/**
	 * Datos extra para armar el mensaje (casa, estado HTTP, días, etc.).
	 *
	 * @var array
	 */
	private $error_data;

	/**
	 * Constructor.
	 *
	 * @param string $error_code Código estable.
	 * @param array  $error_data Datos extra.
	 */
	public function __construct( $error_code, array $error_data = array() ) {
		parent::__construct( (string) $error_code );
		$this->error_code = (string) $error_code;
		$this->error_data = $error_data;
	}

	/**
	 * Devuelve el código estable del error.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->error_code;
	}

	/**
	 * Devuelve los datos extra del error.
	 *
	 * @return array
	 */
	public function get_error_data() {
		return $this->error_data;
	}
}
