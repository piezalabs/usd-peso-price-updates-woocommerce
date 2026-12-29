<?php
/**
 * Textos legibles para los códigos de error, motivo y aviso.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Traduce los códigos estables de las clases puras a mensajes para la persona usuaria.
 */
final class Precios_Al_Dia_Messages {

	/**
	 * Mensaje de un error de la fuente.
	 *
	 * @param string $code Código.
	 * @param array  $data Datos extra.
	 * @return string
	 */
	public static function source_error( $code, array $data = array() ) {
		$text = self::source_text( $code, $data );
		// Los textos nombran dolarapi.com (así ya están traducidos): si la fuente es otra, se cambia el nombre.
		return isset( $data['service'] ) ? str_replace( 'dolarapi.com', (string) $data['service'], $text ) : $text;
	}

	/**
	 * Texto de cada código de error, con dolarapi.com como nombre del servicio.
	 *
	 * @param string $code Código.
	 * @param array  $data Datos extra.
	 * @return string
	 */
	private static function source_text( $code, array $data ) {
		$house = isset( $data['house'] ) ? (string) $data['house'] : '';
		switch ( $code ) {
			case 'timeout':
				/* translators: %d: segundos de espera. */
				return sprintf( __( 'dolarapi.com took more than %d seconds to respond.', 'piezalabs-usd-peso-price-updates' ), isset( $data['seconds'] ) ? (int) $data['seconds'] : 10 );
			case 'network':
				return __( 'Could not connect to dolarapi.com.', 'piezalabs-usd-peso-price-updates' );
			case 'http_status':
				/* translators: %d: código de estado HTTP. */
				return sprintf( __( 'dolarapi.com responded with HTTP error %d.', 'piezalabs-usd-peso-price-updates' ), isset( $data['status'] ) ? (int) $data['status'] : 0 );
			case 'invalid_json':
				return __( 'dolarapi.com returned a response that cannot be read.', 'piezalabs-usd-peso-price-updates' );
			case 'unexpected_format':
				return __( 'dolarapi.com returned an unexpected format.', 'piezalabs-usd-peso-price-updates' );
			case 'unknown_source':
				return __( 'The configured rate source is not valid.', 'piezalabs-usd-peso-price-updates' );
			case 'currency_mismatch':
				return sprintf(
					/* translators: 1: moneda de la cotización elegida, 2: moneda de la tienda, 3: monedas admitidas (códigos ISO). */
					__( 'The selected exchange rate is in %1$s but your store currency is %2$s. No price is changed until they match: choose the rate for your currency and save (supported: %3$s), or check the currency in WooCommerce > Settings.', 'piezalabs-usd-peso-price-updates' ),
					isset( $data['expected'] ) ? (string) $data['expected'] : '',
					isset( $data['store'] ) ? (string) $data['store'] : '',
					implode( ', ', array_unique( Precios_Al_Dia_Settings::SOURCE_CURRENCIES ) )
				);
			case 'missing_house':
				/* translators: %s: nombre de la cotización en dolarapi.com (oficial, bolsa, blue). */
				return sprintf( __( 'dolarapi.com does not report the "%s" rate.', 'piezalabs-usd-peso-price-updates' ), $house );
			case 'invalid_rate':
				/* translators: %s: nombre de la cotización en dolarapi.com. */
				return sprintf( __( 'The "%s" rate has an invalid selling value.', 'piezalabs-usd-peso-price-updates' ), $house );
			case 'invalid_date':
				/* translators: %s: nombre de la cotización en dolarapi.com. */
				return sprintf( __( 'The "%s" rate does not include a valid update date.', 'piezalabs-usd-peso-price-updates' ), $house );
			case 'stale_rate':
				return sprintf(
					/* translators: 1: nombre de la cotización, 2: cantidad de días. */
					__( 'The "%1$s" rate is outdated (more than %2$d days old).', 'piezalabs-usd-peso-price-updates' ),
					$house,
					isset( $data['days'] ) ? (int) $data['days'] : 4
				);
			case 'not_in_force':
				return __( 'The TRM for today is not available yet on datos.gov.co. The plugin tries again in the next daily update, or you can click "Update now" later.', 'piezalabs-usd-peso-price-updates' );
			case 'ambiguous_house':
				/* translators: %s: nombre de la cotización en dolarapi.com. */
				return sprintf( __( 'dolarapi.com reports the "%s" rate more than once with different values.', 'piezalabs-usd-peso-price-updates' ), $house );
			case 'future_date':
				/* translators: %s: nombre de la cotización en dolarapi.com. */
				return sprintf( __( 'The "%s" rate has an update date in the future.', 'piezalabs-usd-peso-price-updates' ), $house );
			case 'calc_error':
				return __( 'The rate or the settings do not allow valid prices to be calculated.', 'piezalabs-usd-peso-price-updates' );
			case 'apply_failed':
				return sprintf(
					/* translators: 1: cantidad de productos revertidos, 2: detalle técnico del error. */
					__( 'The update failed halfway through; %1$d products already changed were reverted. Details: %2$s', 'piezalabs-usd-peso-price-updates' ),
					isset( $data['reverted'] ) ? (int) $data['reverted'] : 0,
					isset( $data['detail'] ) ? (string) $data['detail'] : ''
				);
			case 'rollback_failed':
				return sprintf(
					/* translators: 1: productos que no se pudieron revertir, 2: detalle técnico. */
					__( 'The update failed halfway through and %1$d products could not be reverted: check them manually (listed below). Details: %2$s', 'piezalabs-usd-peso-price-updates' ),
					isset( $data['failed'] ) ? (int) $data['failed'] : 0,
					isset( $data['detail'] ) ? (string) $data['detail'] : ''
				);
			case 'lock_lost':
				$reverted = isset( $data['reverted'] ) ? (int) $data['reverted'] : 0;
				$review   = isset( $data['review'] ) ? (int) $data['review'] : 0;
				$state    = isset( $data['state'] ) ? (string) $data['state'] : 'lost';
				if ( 'owned' === $state ) {
					$text = __( 'The update stopped halfway through because the database did not let it renew its lock.', 'piezalabs-usd-peso-price-updates' );
				} elseif ( 'unknown' === $state ) {
					$text = __( 'The update stopped halfway through because the database did not let it confirm its lock, and it could not be confirmed whether another update ran meanwhile, so its changes were not reverted blindly.', 'piezalabs-usd-peso-price-updates' );
				} else {
					$text = __( 'The update lost its lock halfway through (it took too long) and another update may have run meanwhile, so its changes were not reverted blindly. If another update ran, its result was kept.', 'piezalabs-usd-peso-price-updates' );
				}
				$text .= ' ' . sprintf(
					/* translators: 1: productos revertidos, 2: productos a revisar. */
					__( '%1$d products were reverted and %2$d were left as they are for a manual review.', 'piezalabs-usd-peso-price-updates' ),
					$reverted,
					$review
				);
				if ( $review > 0 ) {
					$text .= ' ' . __( 'The products to review are listed under "Last error".', 'piezalabs-usd-peso-price-updates' );
				}
				return $text . ' ' . __( 'Run "Update now" again: prices are recalculated from their USD price, so this fixes them.', 'piezalabs-usd-peso-price-updates' );
			case 'unexpected':
				/* translators: %s: detalle técnico del error. */
				return sprintf( __( 'Unexpected error: %s', 'piezalabs-usd-peso-price-updates' ), isset( $data['detail'] ) ? (string) $data['detail'] : '' );
			case 'unsupported_platform':
				return __( 'PiezaLabs USD to Peso Price Updates requires 64-bit PHP.', 'piezalabs-usd-peso-price-updates' );
			case 'invalid_preview':
				return __( 'The saved preview is not valid and was discarded. Generate a new one.', 'piezalabs-usd-peso-price-updates' );
			case 'expired_preview':
				return __( 'The preview has expired. Generate a new one before applying.', 'piezalabs-usd-peso-price-updates' );
			default:
				return __( 'Unknown error while fetching the rate.', 'piezalabs-usd-peso-price-updates' );
		}
	}

	/**
	 * Mensaje del motivo de un ítem bloqueado o salteado.
	 *
	 * @param array $item Ítem planificado (con reason, change_pct).
	 * @param array $settings Ajustes usados.
	 * @return string
	 */
	public static function reason( array $item, array $settings ) {
		switch ( isset( $item['reason'] ) ? $item['reason'] : '' ) {
			case 'invalid_usd':
				return __( 'The USD base price is not valid, so it is not calculated.', 'piezalabs-usd-peso-price-updates' );
			case 'out_of_range':
				return __( 'The calculated price is too large, so it is not applied.', 'piezalabs-usd-peso-price-updates' );
			case 'non_positive':
				return __( 'The calculated price is not valid (zero or negative), so it is not applied.', 'piezalabs-usd-peso-price-updates' );
			case 'limit_exceeded':
				return sprintf(
					/* translators: 1: variación en %, 2: límite en %. */
					__( 'The %1$s%% change exceeds the %2$s%% limit per update, so it was not applied. Review it manually or raise the limit.', 'piezalabs-usd-peso-price-updates' ),
					self::signed_number( isset( $item['change_pct'] ) ? (float) $item['change_pct'] : 0.0 ),
					isset( $settings['max_change'] ) ? (string) $settings['max_change'] : ''
				);
			case 'unsupported_type':
				return __( 'This product type is not managed (only simple products and variations).', 'piezalabs-usd-peso-price-updates' );
			default:
				return '';
		}
	}

	/**
	 * Mensaje de un aviso de un ítem.
	 *
	 * @param string|null $code Código del aviso.
	 * @return string
	 */
	public static function warning( $code ) {
		switch ( $code ) {
			case 'sale_not_lower':
				return __( 'The sale price would end up equal to or higher than the regular price, so it was left unchanged. Review it.', 'piezalabs-usd-peso-price-updates' );
			case 'sale_zero':
				return __( 'The sale price is 0 (the product would be free), so it was not touched. Review it.', 'piezalabs-usd-peso-price-updates' );
			case 'invalid_sale':
				return __( 'The current sale price is not a valid number, so it was not touched.', 'piezalabs-usd-peso-price-updates' );
			default:
				return '';
		}
	}

	/**
	 * Etiqueta de un estado.
	 *
	 * @param string $status Estado.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			Precios_Al_Dia_Calculator::STATUS_CHANGE    => __( 'Changes', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::STATUS_UNCHANGED => __( 'Unchanged', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::STATUS_BLOCKED   => __( 'Blocked', 'piezalabs-usd-peso-price-updates' ),
			Precios_Al_Dia_Calculator::STATUS_SKIPPED   => __( 'Skipped', 'piezalabs-usd-peso-price-updates' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Formatea un número con signo y un decimal (por ejemplo +40.0).
	 *
	 * @param float $value Valor.
	 * @return string
	 */
	private static function signed_number( $value ) {
		return ( $value > 0 ? '+' : '' ) . number_format_i18n( $value, 1 );
	}
}
