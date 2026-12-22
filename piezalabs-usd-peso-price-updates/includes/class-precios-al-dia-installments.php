<?php
/**
 * Cuotas sin interés junto al precio ("6 cuotas sin interés de $ X"). Es sólo texto: no cambia precios, carrito ni cobro.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ajustes y texto de las cuotas.
 */
final class Precios_Al_Dia_Installments {

	const OPTION    = 'precios_al_dia_installments';
	const MAX_PLANS = 3;
	const MIN_COUNT = 2;
	const MAX_COUNT = 24;

	/**
	 * Engancha el texto al precio de la tienda.
	 */
	public static function register_hooks() {
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_price_html' ), 50, 2 );
	}

	/**
	 * Valores por defecto: apagado, porque sólo el comercio sabe qué cuotas le da su medio de pago.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled' => 'no',
			'where'   => 'product',
			'plans'   => array(),
			'text'    => '',
		);
	}

	/**
	 * Ajustes guardados completados con los valores por defecto.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$settings = array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
		if ( ! is_array( $settings['plans'] ) ) {
			$settings['plans'] = array();
		}
		return $settings;
	}

	/**
	 * Texto por defecto. Lo lee el cliente de la tienda, así que en un sitio en español sale en español aunque falte el
	 * paquete de idioma. Incluye el CFTEA, que la Res. SIC 4/2025 pide al mostrar cuotas.
	 *
	 * @return string
	 */
	public static function default_text() {
		if ( 0 === strpos( (string) get_locale(), 'es' ) ) {
			return '{installments} cuotas sin interés de {amount} (CFTEA 0,00 %)';
		}
		return '{installments} interest-free installments of {amount} (CFTEA 0.00%)';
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
		$clean   = array(
			'enabled' => empty( $input['enabled'] ) || 'no' === $input['enabled'] ? 'no' : 'yes',
			'where'   => isset( $input['where'] ) && 'everywhere' === $input['where'] ? 'everywhere' : 'product',
			'plans'   => self::sanitize_plans( isset( $input['plans'] ) ? $input['plans'] : array() ),
			'text'    => $current['text'],
		);

		if ( null === $clean['plans'] ) {
			$clean['plans'] = $current['plans'];
			self::add_error( 'plans', __( 'Installments must be a whole number from 2 to 24, and the minimum price a number equal to or greater than 0. The previous installment plans were kept.', 'piezalabs-usd-peso-price-updates' ) );
		}

		$text = isset( $input['text'] ) && is_scalar( $input['text'] ) ? sanitize_text_field( (string) $input['text'] ) : '';
		if ( '' === $text || self::default_text() === $text ) {
			$clean['text'] = '';
		} elseif ( false === strpos( $text, '{installments}' ) || false === strpos( $text, '{amount}' ) ) {
			self::add_error( 'text', __( 'The installments text must include {installments} and {amount}. The previous text was kept.', 'piezalabs-usd-peso-price-updates' ) );
		} else {
			$clean['text'] = $text;
		}
		return $clean;
	}

	/**
	 * Sanea los planes. Una fila sin cantidad de cuotas se descarta.
	 *
	 * @param mixed $rows Filas: count y min_input (formulario) o min (valor guardado).
	 * @return array|null Planes ordenados por cantidad de cuotas; null si algún valor es inválido.
	 */
	private static function sanitize_plans( $rows ) {
		$plans = array();
		foreach ( array_slice( is_array( $rows ) ? $rows : array(), 0, self::MAX_PLANS ) as $row ) {
			$count = is_array( $row ) && isset( $row['count'] ) && is_scalar( $row['count'] ) ? trim( (string) $row['count'] ) : '';
			if ( '' === $count ) {
				continue;
			}
			if ( ! preg_match( '/^\d{1,2}$/', $count ) || (int) $count < self::MIN_COUNT || (int) $count > self::MAX_COUNT ) {
				return null;
			}
			// El formulario manda min_input, escrito con los separadores de la tienda ("50.000" son cincuenta mil si el de miles es el
			// punto). min es el valor ya guardado y no se reinterpreta: WordPress sanea dos veces al crear la opción.
			if ( isset( $row['min_input'] ) ) {
				$min = is_scalar( $row['min_input'] ) ? trim( (string) $row['min_input'] ) : 'x';
				$min = '' === $min ? '0' : (string) wc_format_decimal( str_replace( wc_get_price_thousand_separator(), '', $min ) );
			} else {
				$min = isset( $row['min'] ) && is_scalar( $row['min'] ) ? (string) $row['min'] : '0';
			}
			if ( ! preg_match( '/^\d{1,12}(\.\d+)?$/', $min ) ) {
				return null;
			}
			$plans[ (int) $count ] = array(
				'count' => (int) $count,
				'min'   => $min,
			);
		}
		ksort( $plans );
		return array_values( $plans );
	}

	/**
	 * Agrega las cuotas debajo del precio.
	 *
	 * @param string     $html    HTML del precio.
	 * @param WC_Product $product Producto o variación.
	 * @return string
	 */
	public static function filter_price_html( $html, $product ) {
		if ( ! is_string( $html ) || '' === $html || ! $product instanceof WC_Product || ! self::is_storefront() ) {
			return $html;
		}
		$settings = self::get();
		if ( 'yes' !== $settings['enabled'] || ! $settings['plans'] ) {
			return $html;
		}
		if ( 'everywhere' !== $settings['where'] && ! self::is_main_product( $product ) ) {
			return $html;
		}
		$text = self::text_for( $product, $settings );
		// display:block además del <br>: el bloque de precio de WooCommerce oculta los <br> en los temas de bloques.
		return '' === $text ? $html : $html . '<br /><small class="precios-al-dia-installments" style="display:block">' . $text . '</small>';
	}

	/**
	 * Indica si la petición es de la tienda (no del escritorio, la API REST ni un feed).
	 *
	 * @return bool
	 */
	private static function is_storefront() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		return ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! is_feed();
	}

	/**
	 * Indica si es el producto de la página que se está viendo. Las variaciones cuentan siempre: su precio sólo se muestra
	 * al elegirlas (y puede llegar por AJAX, fuera de la página del producto).
	 *
	 * @param WC_Product $product Producto o variación.
	 * @return bool
	 */
	private static function is_main_product( $product ) {
		return $product->is_type( 'variation' ) || ( is_product() && (int) get_queried_object_id() === $product->get_id() );
	}

	/**
	 * Texto de las cuotas de un producto.
	 *
	 * @param WC_Product $product  Producto o variación.
	 * @param array      $settings Ajustes.
	 * @return string HTML seguro; vacío si no corresponde ningún plan.
	 */
	private static function text_for( $product, array $settings ) {
		$price = self::single_price( $product );
		$plan  = null === $price ? null : self::best_plan( $settings['plans'], $price );
		if ( null === $plan ) {
			return '';
		}
		$decimals = wc_get_price_decimals();
		$minor    = Precios_Al_Dia_Calculator::installment_minor( (int) round( $price * pow( 10, $decimals ) ), $plan['count'] );
		$text     = '' === $settings['text'] ? self::default_text() : $settings['text'];
		return strtr(
			esc_html( $text ),
			array(
				'{installments}' => (string) $plan['count'],
				'{amount}'       => wp_kses_post( wc_price( $minor / pow( 10, $decimals ) ) ),
			)
		);
	}

	/**
	 * Precio único que ve el cliente, con los mismos impuestos que el precio mostrado.
	 *
	 * @param WC_Product $product Producto o variación.
	 * @return float|null Null si no se vende acá, es una suscripción, no hay stock o el precio depende de la variación que se elija.
	 */
	private static function single_price( $product ) {
		if ( $product->is_type( array( 'grouped', 'external', 'subscription', 'variable-subscription', 'subscription_variation' ) ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return null;
		}
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$prices = isset( $prices['price'] ) ? array_unique( array_map( 'floatval', $prices['price'] ) ) : array();
			$price  = 1 === count( $prices ) ? (float) reset( $prices ) : 0.0;
		} else {
			$price = (float) wc_get_price_to_display( $product );
		}
		return $price > 0 ? $price : null;
	}

	/**
	 * Plan con más cuotas entre los que alcanza el precio.
	 *
	 * @param array $plans Planes guardados.
	 * @param float $price Precio.
	 * @return array|null
	 */
	private static function best_plan( array $plans, $price ) {
		$best = null;
		foreach ( $plans as $plan ) {
			if ( ! is_array( $plan ) || ! isset( $plan['count'], $plan['min'] ) || (int) $plan['count'] < self::MIN_COUNT ) {
				continue;
			}
			if ( $price >= (float) $plan['min'] && ( null === $best || (int) $plan['count'] > $best['count'] ) ) {
				$best = array( 'count' => (int) $plan['count'] );
			}
		}
		return $best;
	}

	/**
	 * Registra un error de validación para mostrarlo en la pantalla de ajustes.
	 *
	 * @param string $code    Código.
	 * @param string $message Mensaje.
	 */
	private static function add_error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'precios_al_dia_installments_' . $code, $message );
		}
	}
}
