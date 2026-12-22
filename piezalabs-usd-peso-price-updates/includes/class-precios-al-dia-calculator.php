<?php
/**
 * Cálculo de precios (lógica pura, sin dependencias de WordPress ni de WooCommerce).
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calcula el precio nuevo de cada producto a partir de su precio base en USD.
 *
 * Toda la aritmética es con enteros escalados para evitar errores de punto flotante
 * (por ejemplo 19.99 × 1630 × 1.35 = 43987 exacto):
 * - precio base USD y cotización: escala 1e4 (hasta 4 decimales);
 * - factor de margen: puntos básicos, (100 + margen%) × 100;
 * - precios en pesos: unidades mínimas según los decimales de la tienda (centavos con 2 decimales).
 */
final class Precios_Al_Dia_Calculator {

	const STATUS_CHANGE    = 'change';
	const STATUS_UNCHANGED = 'unchanged';
	const STATUS_BLOCKED   = 'blocked';
	const STATUS_SKIPPED   = 'skipped';

	const ROUND_NONE    = 'none';
	const ROUND_INTEGER = 'integer';
	const ROUND_UP_10   = 'up_10';
	const ROUND_UP_100  = 'up_100';
	const ROUND_UP_1000 = 'up_1000';

	/** Margen máximo admitido (en %), para acotar los enteros intermedios. */
	const MAX_MARGIN_PCT = 1000;

	/**
	 * Cotización escalada por 1e4.
	 *
	 * @var int
	 */
	private $rate_scaled;

	/**
	 * Factor de margen en puntos básicos: (100 + margen) × 100.
	 *
	 * @var int
	 */
	private $factor_bp;

	/**
	 * Modo de redondeo.
	 *
	 * @var string
	 */
	private $rounding;

	/**
	 * Límite de variación en puntos básicos (% × 100). 0 = sin límite.
	 *
	 * @var int
	 */
	private $limit_bp;

	/**
	 * Decimales de precio de la tienda (0 a 4).
	 *
	 * @var int
	 */
	private $decimals;

	/**
	 * Paso final opcional sobre cada precio ya redondeado (por ejemplo, terminaciones comerciales).
	 *
	 * @var callable|null
	 */
	private $finisher;

	/**
	 * Constructor.
	 *
	 * @param float|int|string $rate           Cotización (pesos por dólar), mayor a 0.
	 * @param float|int|string $margin_pct     Margen en %, mayor a -100 y hasta 1000.
	 * @param string           $rounding       Modo de redondeo (constantes ROUND_*).
	 * @param float|int|string $max_change_pct Límite de variación en % (0 = sin límite).
	 * @param int              $decimals       Decimales de precio de la tienda.
	 * @param callable|null    $finisher       Opcional: function( int $minor, int $decimals, int|null $cap ): int, que recibe
	 *                                         cada precio ya redondeado (en unidades mínimas) y devuelve el definitivo. Para
	 *                                         la oferta, $cap es el precio normal nuevo; para el normal, null. Un resultado que
	 *                                         no sea un entero positivo se ignora (queda el redondeado). El límite de variación
	 *                                         y la regla "oferta menor que el normal" se evalúan sobre el resultado.
	 *
	 * @throws InvalidArgumentException Si algún parámetro no es válido.
	 */
	public function __construct( $rate, $margin_pct, $rounding, $max_change_pct, $decimals, $finisher = null ) {
		$rate_scaled = self::to_scaled( $rate, 4 );
		if ( null === $rate_scaled || $rate_scaled <= 0 ) {
			throw new InvalidArgumentException( 'invalid_rate' );
		}
		$margin_bp = self::to_scaled( $margin_pct, 2 );
		if ( null === $margin_bp || $margin_bp <= -10000 || $margin_bp > self::MAX_MARGIN_PCT * 100 ) {
			throw new InvalidArgumentException( 'invalid_margin' );
		}
		if ( ! in_array( $rounding, self::rounding_modes(), true ) ) {
			throw new InvalidArgumentException( 'invalid_rounding' );
		}
		$limit_bp = self::to_scaled( $max_change_pct, 2 );
		if ( null === $limit_bp || $limit_bp < 0 ) {
			throw new InvalidArgumentException( 'invalid_limit' );
		}

		$this->rate_scaled = $rate_scaled;
		$this->factor_bp   = 10000 + $margin_bp;
		$this->rounding    = $rounding;
		$this->limit_bp    = $limit_bp;
		$this->decimals    = max( 0, min( 4, (int) $decimals ) );
		$this->finisher    = is_callable( $finisher ) ? $finisher : null;
	}

	/**
	 * Modos de redondeo válidos.
	 *
	 * @return string[]
	 */
	public static function rounding_modes() {
		return array( self::ROUND_NONE, self::ROUND_INTEGER, self::ROUND_UP_10, self::ROUND_UP_100, self::ROUND_UP_1000 );
	}

	/**
	 * Planifica el cambio de un producto o variación.
	 *
	 * @param mixed $usd_price     Precio base en USD.
	 * @param mixed $regular_price Precio normal actual en pesos ('' si no tiene).
	 * @param mixed $sale_price    Precio de oferta actual ('' si no tiene).
	 * @return array {
	 *     @type string      $status      change | unchanged | blocked | skipped.
	 *     @type string|null $reason      Código del motivo (blocked / skipped).
	 *     @type string|null $warning     Código de aviso (la oferta no se tocó, etc.).
	 *     @type float|null  $change_pct  Variación del precio normal en %, si había precio actual.
	 *     @type string      $old_regular Precio normal actual tal como vino.
	 *     @type string      $new_regular Precio normal calculado (o el actual si se saltea).
	 *     @type string      $old_sale    Oferta actual tal como vino.
	 *     @type string      $new_sale    Oferta resultante (o la actual si no se toca).
	 * }
	 */
	public function plan_item( $usd_price, $regular_price, $sale_price ) {
		$old_regular_str = self::to_string( $regular_price );
		$old_sale_str    = self::to_string( $sale_price );
		$result          = array(
			'status'      => self::STATUS_UNCHANGED,
			'reason'      => null,
			'warning'     => null,
			'change_pct'  => null,
			'old_regular' => $old_regular_str,
			'new_regular' => $old_regular_str,
			'old_sale'    => $old_sale_str,
			'new_sale'    => $old_sale_str,
		);

		$usd_scaled = self::to_scaled( $usd_price, 4 );
		if ( null === $usd_scaled || $usd_scaled <= 0 ) {
			$result['status'] = self::STATUS_SKIPPED;
			$result['reason'] = 'invalid_usd';
			return $result;
		}

		$raw = $this->raw_exact( $usd_scaled );
		if ( null === $raw ) {
			$result['status'] = self::STATUS_SKIPPED;
			$result['reason'] = 'out_of_range';
			return $result;
		}
		if ( 0 === $raw[0] && 0 === $raw[1] ) {
			$result['status'] = self::STATUS_SKIPPED;
			$result['reason'] = 'non_positive';
			return $result;
		}
		// El redondeo se aplica sobre el valor exacto (sin redondear antes a la unidad mínima).
		$new_minor = $this->finish( $this->round_exact( $raw[0], $raw[1], $raw[2] ), null );
		if ( null === $new_minor ) {
			$result['status'] = self::STATUS_SKIPPED;
			$result['reason'] = 'out_of_range';
			return $result;
		}
		if ( $new_minor <= 0 ) {
			$result['status'] = self::STATUS_SKIPPED;
			$result['reason'] = 'non_positive';
			return $result;
		}
		$old_minor = self::to_scaled( $old_regular_str, $this->decimals );
		if ( null !== $old_minor && $old_minor <= 0 ) {
			$old_minor = null; // Sin precio actual: se aplica sin límite.
		}

		$result['new_regular'] = $this->format_minor( $new_minor );

		if ( null !== $old_minor ) {
			$result['change_pct'] = round( ( $new_minor - $old_minor ) / $old_minor * 100, 1 );
			// Límite: |nuevo/actual − 1| > límite se bloquea; exactamente en el límite se aplica.
			$diff = abs( $new_minor - $old_minor );
			if ( $this->limit_bp > 0 && $diff * 10000 > $this->limit_bp * $old_minor ) {
				$result['status'] = self::STATUS_BLOCKED;
				$result['reason'] = 'limit_exceeded';
				return $result;
			}
		}

		$old_sale_minor = null;
		$new_sale_minor = null;
		if ( '' !== $old_sale_str ) {
			$old_sale_minor = self::to_scaled( $old_sale_str, $this->decimals );
			if ( 0 === $old_sale_minor ) {
				// Oferta en 0: el producto saldría gratis; no se escala ni se toca.
				$old_sale_minor    = null;
				$result['warning'] = 'sale_zero';
			} elseif ( null === $old_sale_minor || $old_sale_minor < 0 ) {
				$old_sale_minor    = null;
				$result['warning'] = 'invalid_sale';
			}
		}

		if ( null !== $old_sale_minor ) {
			$new_sale_minor = $old_sale_minor;
			if ( null !== $old_minor && $new_minor !== $old_minor ) {
				// Mismo factor (nuevo / actual) y mismo redondeo que el precio normal.
				$scaled_sale = $this->finish( $this->scale_sale( $old_sale_minor, $raw, $old_minor ), $new_minor );
				if ( null !== $scaled_sale && $scaled_sale > 0 && $scaled_sale < $new_minor ) {
					$new_sale_minor     = $scaled_sale;
					$result['new_sale'] = $this->format_minor( $new_sale_minor );
				} else {
					$result['warning'] = 'sale_not_lower';
				}
			} elseif ( $old_sale_minor >= $new_minor ) {
				// Precio normal sin cambios o sin precio actual: la oferta se deja como está, pero se avisa si no es menor.
				$result['warning'] = 'sale_not_lower';
			}
		}

		$changed          = ( $new_minor !== $old_minor ) || ( $new_sale_minor !== $old_sale_minor );
		$result['status'] = $changed ? self::STATUS_CHANGE : self::STATUS_UNCHANGED;
		return $result;
	}

	/**
	 * Aplica el paso final opcional a un precio ya redondeado.
	 *
	 * @param int|null $minor Precio redondeado en unidades mínimas (null = fuera de rango).
	 * @param int|null $cap   Para la oferta: precio normal nuevo; null para el precio normal.
	 * @return int|null
	 */
	private function finish( $minor, $cap ) {
		if ( null === $this->finisher || null === $minor || $minor <= 0 ) {
			return $minor;
		}
		$finished = call_user_func( $this->finisher, $minor, $this->decimals, $cap );
		return ( is_int( $finished ) && $finished > 0 ) ? $finished : $minor;
	}

	/**
	 * Valor exacto en unidades mínimas: usd × cotización × factor, como parte entera + fracción.
	 *
	 * @param int $usd_scaled USD escalado por 1e4.
	 * @return array{0: int, 1: int, 2: int}|null [parte entera, numerador de la fracción, denominador]; null si excede el rango.
	 */
	private function raw_exact( $usd_scaled ) {
		if ( $this->factor_bp <= 0 ) {
			return array( 0, 0, 1 );
		}
		if ( $usd_scaled > intdiv( PHP_INT_MAX, $this->rate_scaled ) ) {
			return null;
		}
		$product = $usd_scaled * $this->rate_scaled; // Escala 1e8.
		// valor = product × factor / 1e12 unidades; en unidades mínimas se divide por 10^(12 − decimales).
		$divisor  = 10 ** ( 12 - $this->decimals );
		$quotient = intdiv( $product, $divisor );
		$rest     = $product % $divisor;
		if ( $quotient > intdiv( PHP_INT_MAX, $this->factor_bp ) ) {
			return null;
		}
		$rest_product = $rest * $this->factor_bp; // < 1e12 × 110000: entra en 64 bits.
		$whole        = $quotient * $this->factor_bp;
		$extra        = intdiv( $rest_product, $divisor );
		if ( $whole > PHP_INT_MAX - $extra ) {
			return null;
		}
		return array( $whole + $extra, $rest_product % $divisor, $divisor );
	}

	/**
	 * Escala la oferta con el factor (nuevo sin redondeo / actual) y le aplica el redondeo configurado
	 * sobre el valor exacto: oferta × (entero + num / den) / actual, sin redondear antes el precio nuevo.
	 *
	 * Se descompone en oferta × entero / actual (cociente + resto) más oferta × num / (den × actual), y se
	 * suman las fracciones sobre el denominador común actual × den. Si ese denominador no entra en 64 bits
	 * (precios del orden de millones con la fracción completa), la fracción del precio nuevo se trunca a
	 * menos decimales: el error es menor a 10^-k unidades mínimas y solo cambia el resultado si el valor
	 * exacto cae a menos de ese margen de un borde de redondeo (irrelevante en la práctica).
	 *
	 * @param int                           $sale_minor Oferta actual en unidades mínimas.
	 * @param array{0: int, 1: int, 2: int} $new_raw    Precio nuevo exacto: [parte entera, numerador, denominador].
	 * @param int                           $old_minor  Precio actual en unidades mínimas (> 0).
	 * @return int|null Null si excede el rango.
	 */
	private function scale_sale( $sale_minor, array $new_raw, $old_minor ) {
		list( $whole, $numerator, $denominator ) = $new_raw;
		if ( $whole > 0 && $sale_minor > intdiv( PHP_INT_MAX, $whole ) ) {
			return null;
		}
		$product  = $sale_minor * $whole;
		$quotient = intdiv( $product, $old_minor );
		$rest     = $product % $old_minor;

		// Cota para que resto × den + oferta × num y 2 × (fracción) no desborden: (actual + oferta) × den ≤ MAX / 2.
		if ( $old_minor > intdiv( PHP_INT_MAX, 2 ) - $sale_minor ) {
			return null;
		}
		$bound = intdiv( intdiv( PHP_INT_MAX, 2 ), $old_minor + $sale_minor );
		while ( $denominator > $bound && $denominator > 1 ) {
			$numerator   = intdiv( $numerator, 10 );
			$denominator = intdiv( $denominator, 10 );
		}
		if ( $denominator > $bound ) {
			return null;
		}
		$common   = $old_minor * $denominator;
		$fraction = $rest * $denominator + $sale_minor * $numerator; // < (actual + oferta) × den.
		$carry    = intdiv( $fraction, $common );
		if ( $quotient > PHP_INT_MAX - $carry ) {
			return null;
		}
		return $this->round_exact( $quotient + $carry, $fraction % $common, $common );
	}

	/**
	 * Aplica el redondeo configurado a un valor exacto (parte entera + fracción) en unidades mínimas.
	 *
	 * @param int $whole       Parte entera (unidades mínimas, no negativa).
	 * @param int $numerator   Numerador de la fracción (0 ≤ numerador < denominador).
	 * @param int $denominator Denominador (> 0).
	 * @return int|null Null si el resultado excede el rango de enteros.
	 */
	private function round_exact( $whole, $numerator, $denominator ) {
		$half_up = ( 2 * $numerator >= $denominator ) ? 1 : 0;
		$unit    = 10 ** $this->decimals;
		switch ( $this->rounding ) {
			case self::ROUND_INTEGER:
				$step = $unit;
				break;
			case self::ROUND_UP_10:
				$step = 10 * $unit;
				break;
			case self::ROUND_UP_100:
				$step = 100 * $unit;
				break;
			case self::ROUND_UP_1000:
				$step = 1000 * $unit;
				break;
			default:
				return $whole > PHP_INT_MAX - $half_up ? null : $whole + $half_up;
		}
		if ( $whole > PHP_INT_MAX - $step ) {
			return null;
		}
		$rest = $whole % $step;
		$base = $whole - $rest;
		if ( self::ROUND_INTEGER === $this->rounding ) {
			// Al más cercano, mitad hacia arriba: rest + fracción ≥ step / 2.
			$gap = $step - 2 * $rest;
			$up  = $gap <= 0 || ( 1 === $gap && 2 * $numerator >= $denominator );
			return $up ? $base + $step : $base;
		}
		// Hacia arriba: solo queda igual si ya es múltiplo exacto (sin resto ni fracción).
		return ( 0 === $rest && 0 === $numerator ) ? $whole : $base + $step;
	}

	/**
	 * Formatea unidades mínimas como precio decimal con punto (formato interno de WooCommerce).
	 *
	 * @param int $minor Valor en unidades mínimas.
	 * @return string
	 */
	public function format_minor( $minor ) {
		if ( 0 === $this->decimals ) {
			return (string) $minor;
		}
		$unit = 10 ** $this->decimals;
		return intdiv( $minor, $unit ) . '.' . str_pad( (string) ( $minor % $unit ), $this->decimals, '0', STR_PAD_LEFT );
	}

	/**
	 * Convierte un valor escalar a string recortado ('' si es null o vacío).
	 *
	 * @param mixed $value Valor.
	 * @return string
	 */
	private static function to_string( $value ) {
		if ( null === $value || is_array( $value ) || is_object( $value ) || is_bool( $value ) ) {
			return '';
		}
		if ( is_float( $value ) ) {
			return rtrim( rtrim( sprintf( '%.6F', $value ), '0' ), '.' );
		}
		return trim( (string) $value );
	}

	/**
	 * Convierte un número (int, float o string con punto o coma decimal) a entero escalado por 10^digits,
	 * redondeando la mitad hacia arriba (en valor absoluto).
	 *
	 * @param mixed $value  Valor.
	 * @param int   $digits Cantidad de decimales de la escala.
	 * @return int|null Null si no es un número válido o excede el rango.
	 */
	public static function to_scaled( $value, $digits ) {
		$factor = 10 ** $digits;
		if ( is_int( $value ) ) {
			if ( abs( $value ) > intdiv( PHP_INT_MAX, $factor ) ) {
				return null;
			}
			return $value * $factor;
		}
		if ( is_float( $value ) ) {
			if ( ! is_finite( $value ) || abs( $value ) * $factor > 1e15 ) {
				return null;
			}
			return (int) round( $value * $factor );
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = str_replace( ',', '.', trim( $value ) );
		if ( ! preg_match( '/^(-?)(\d*)(?:\.(\d*))?$/', $value, $matches ) ) {
			return null;
		}
		$int_part  = ltrim( $matches[2], '0' );
		$frac_part = isset( $matches[3] ) ? $matches[3] : '';
		if ( '' === $matches[2] && '' === $frac_part ) {
			return null;
		}
		if ( strlen( $int_part ) > 13 ) {
			return null;
		}
		$padded = str_pad( $frac_part, $digits + 1, '0' );
		$kept   = substr( $padded, 0, $digits );
		$next   = (int) $padded[ $digits ];
		$scaled = (int) ( ( '' === $int_part ? '0' : $int_part ) . $kept );
		if ( $next >= 5 ) {
			++$scaled;
		}
		return '-' === $matches[1] ? -$scaled : $scaled;
	}

	/**
	 * Normaliza un precio en USD ingresado por el usuario ("19,99", "19.99", "20").
	 *
	 * @param mixed $value Valor ingresado.
	 * @return string|null Precio normalizado con punto decimal (hasta 4 decimales) o null si no es válido (> 0).
	 */
	public static function normalize_usd_input( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{1,9})(?:[.,](\d{1,4}))?$/', $value, $matches ) ) {
			return null;
		}
		$int_part  = ltrim( $matches[1], '0' );
		$int_part  = '' === $int_part ? '0' : $int_part;
		$frac_part = isset( $matches[2] ) ? rtrim( $matches[2], '0' ) : '';
		if ( '0' === $int_part && '' === $frac_part ) {
			return null;
		}
		return '' === $frac_part ? $int_part : $int_part . '.' . $frac_part;
	}

	/**
	 * Monto de cada cuota sin interés, hacia arriba para no mostrar nunca menos de lo que se paga (100,00 / 3 = 33,34).
	 *
	 * @param int $minor Precio en unidades mínimas.
	 * @param int $count Cantidad de cuotas (1 o más).
	 * @return int
	 */
	public static function installment_minor( $minor, $count ) {
		$rest = $minor % $count;
		return intdiv( $minor - $rest, $count ) + ( $rest > 0 ? 1 : 0 );
	}
}
