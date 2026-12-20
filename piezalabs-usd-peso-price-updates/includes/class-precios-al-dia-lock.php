<?php
/**
 * Bloqueo atómico de las corridas que escriben precios (compartido con complementos como Precios al Día Pro).
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bloqueo atómico basado en la clave única de wp_options (API pública estable).
 *
 * Toda corrida que escribe precios (botón "Actualizar ahora", vista previa aplicada, cron y las corridas de
 * complementos) debe tomar ESTE bloqueo antes de tocar un precio y soltarlo al terminar (en un finally):
 *
 *     $token = Precios_Al_Dia_Lock::acquire();
 *     if ( null === $token ) {
 *         // Otra corrida está escribiendo precios: no tocar nada.
 *     }
 *     try {
 *         // ... escribir precios; en corridas largas, entre lotes: Precios_Al_Dia_Lock::refresh( $token ) ...
 *     } finally {
 *         Precios_Al_Dia_Lock::release( $token );
 *     }
 *
 * No es reentrante: un segundo acquire() en la misma petición devuelve null. Quien ya lo tiene pasa el token a las
 * funciones internas en lugar de volver a tomarlo.
 *
 * Cómo es atómico:
 * - Tomarlo es un INSERT IGNORE de una fila propia (opción precios_al_dia_run_lock, autoload no): la clave única de
 *   option_name hace que solo una petición logre insertarla.
 * - El valor es "momento|token". Un bloqueo vencido (momento de hace TTL segundos o más, o más de TTL segundos en el
 *   futuro) o con un valor que no tiene ese formato (vacío, basura) se ROBA con un UPDATE condicional sobre el valor
 *   exacto leído (comparación binaria con CAST … AS BINARY, sin el operador BINARY deprecado en MySQL 8.0.27): de dos
 *   ladrones simultáneos solo uno puede cambiar la fila.
 * - Soltarlo y renovarlo también son condicionales sobre el valor exacto con el token propio: nunca se suelta ni se
 *   renueva el bloqueo de otra corrida.
 * - No usa el caché de objetos (todo por SQL directo y se borra la opción del caché tras cada operación): funciona
 *   igual con un caché de objetos persistente.
 *
 * Corridas largas: el dueño debe llamar a refresh() al menos una vez cada TTL segundos (el gratis lo hace después de
 * cada lote de 100 productos); si refresh() devuelve false, el bloqueo se perdió y la corrida debe abortar sin revertir a
 * ciegas: otra corrida pudo haber escrito precios entretanto (ver Precios_Al_Dia_Updater, código lock_lost).
 *
 * Compatibilidad con Precios al Día Pro 1.1.0 (usa el transient precios_al_dia_lock, no atómico): mientras se tiene el
 * bloqueo también se pone ese transient (LEGACY_TTL, renovado con refresh()), y si ya está puesto por otro se responde
 * que hay una corrida en curso. La exclusión con un complemento viejo es tan buena como su transient (no atómica);
 * entre corridas que usan esta clase es atómica.
 *
 * @since 1.0.1
 */
final class Precios_Al_Dia_Lock {

	/**
	 * Opción de wp_options que guarda el bloqueo.
	 *
	 * @since 1.0.1
	 */
	const OPTION = 'precios_al_dia_run_lock';

	/**
	 * Segundos tras los cuales un bloqueo no renovado se considera huérfano.
	 *
	 * @since 1.0.1
	 */
	const TTL = 600;

	/**
	 * Transient del bloqueo anterior (1.0.0), que respeta y marca para los complementos viejos.
	 *
	 * @since 1.0.1
	 */
	const LEGACY_TRANSIENT = 'precios_al_dia_lock';

	/**
	 * Duración del transient legado que pone el dueño: un poco menor que TTL, así cuando un bloqueo propio vence
	 * (dueño muerto) su transient ya venció y no impide recuperarlo.
	 *
	 * @since 1.0.1
	 */
	const LEGACY_TTL = 590;

	/**
	 * Código de las RuntimeException de "bloqueo perdido o en duda" (refresh() con la base de datos fallando, o una
	 * corrida que aborta porque refresh() devolvió false). Quien la captura no debe revertir a ciegas: otra corrida
	 * pudo haber escrito precios entretanto.
	 *
	 * @since 1.0.1
	 */
	const LOST_CODE = 4091;

	/**
	 * Intenta tomar el bloqueo.
	 *
	 * @since 1.0.1
	 *
	 * @return string|null Token (para refresh() y release()), o null si otra corrida lo tiene.
	 */
	public static function acquire() {
		global $wpdb;
		$token = wp_generate_password( 32, false, false );
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$value = time() . '|' . $token;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inserción atómica a propósito (sin caché).
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION, $value ) );
			self::forget_cache();
			if ( 1 === (int) $inserted ) {
				return self::after_acquire( $token );
			}
			$current = self::read();
			if ( null === $current ) {
				continue; // Se soltó entretanto: se vuelve a intentar.
			}
			if ( self::is_alive( $current ) ) {
				return null;
			}
			// Vencido o inválido: se roba solo si sigue siendo exactamente el valor leído.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Robo condicional atómico.
			$stolen = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", $value, self::OPTION, $current ) );
			self::forget_cache();
			if ( 1 === (int) $stolen ) {
				return self::after_acquire( $token );
			}
		}
		return null;
	}

	/**
	 * Renueva el momento del bloqueo propio (corridas largas) y confirma que se sigue teniendo.
	 *
	 * Solo cuenta como pérdida que el valor guardado ya no sea el de este token (lo soltaron o lo robaron). Un error de
	 * la base de datos (consulta que devuelve false: deadlock, conexión perdida) se reintenta una vez releyendo el valor;
	 * si persiste se lanza una excepción, porque no se sabe si el bloqueo sigue siendo propio.
	 *
	 * @since 1.0.1
	 *
	 * @param string|null $token Token devuelto por acquire().
	 * @return bool true si el bloqueo sigue siendo de este token; false si se perdió.
	 * @throws RuntimeException Si la base de datos falla dos veces seguidas (código LOST_CODE: el bloqueo queda en duda).
	 */
	public static function refresh( $token ) {
		global $wpdb;
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$current = self::owned_value( $token );
			if ( false === $current ) {
				continue; // Error al leer: se reintenta.
			}
			if ( null === $current ) {
				return false;
			}
			$value = time() . '|' . $token;
			if ( $value !== $current ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Renovación condicional atómica.
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", $value, self::OPTION, $current ) );
				self::forget_cache();
				if ( false === $updated ) {
					continue; // Error al actualizar: se relee y se reintenta.
				}
				if ( 1 !== (int) $updated ) {
					return false; // No coincidió: otro cambió el valor entre la lectura y el UPDATE.
				}
			}
			set_transient( self::LEGACY_TRANSIENT, 1, self::LEGACY_TTL );
			return true;
		}
		throw new RuntimeException( 'PiezaLabs USD to Peso Price Updates: database error while refreshing the update lock', (int) self::LOST_CODE );
	}

	/**
	 * Suelta el bloqueo, solo si sigue siendo el de este token. Soltar dos veces o con un token ajeno no hace nada.
	 *
	 * Primero borra el transient legado y después la fila: al revés, un acquire() que llegara entre las dos operaciones
	 * vería el transient todavía puesto y se excluiría solo (por ejemplo, el cron del día fallaría con "locked"). Si el
	 * borrado de la fila no coincide y la fila sigue existiendo (otro lo robó entretanto), se vuelve a poner el transient,
	 * que ahora es de ese otro; si la fila ya no existe, no.
	 *
	 * @since 1.0.1
	 *
	 * @param string|null $token Token devuelto por acquire().
	 * @return bool true si se soltó el bloqueo propio.
	 */
	public static function release( $token ) {
		global $wpdb;
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$current = self::owned_value( $token );
			if ( false === $current ) {
				continue; // Error al leer: se reintenta.
			}
			if ( null === $current ) {
				return false;
			}
			delete_transient( self::LEGACY_TRANSIENT );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Borrado condicional atómico.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $current ) );
			self::forget_cache();
			if ( false === $deleted ) {
				set_transient( self::LEGACY_TRANSIENT, 1, self::LEGACY_TTL ); // Sigue tomado: se reintenta.
				continue;
			}
			if ( 1 !== (int) $deleted ) {
				// No coincidió: si la fila existe es de otro (lo robó entretanto) y su marca vuelve; si ya no existe, no.
				$failed = false;
				$now    = self::read( $failed );
				if ( $failed || null !== $now ) {
					set_transient( self::LEGACY_TRANSIENT, 1, self::LEGACY_TTL );
				}
				return false;
			}
			return true;
		}
		return false;
	}

	/**
	 * Indica si hay una corrida en curso (bloqueo vigente o transient de un complemento viejo). Solo informativo:
	 * para escribir precios hay que usar acquire().
	 *
	 * @since 1.0.1
	 *
	 * @return bool
	 */
	public static function is_locked() {
		$current = self::read();
		return ( null !== $current && self::is_alive( $current ) ) || false !== get_transient( self::LEGACY_TRANSIENT );
	}

	/**
	 * Termina de tomar el bloqueo: si un complemento viejo tiene puesto el transient, lo suelta y responde null;
	 * si no, pone el transient para que los complementos viejos vean la corrida.
	 *
	 * @param string $token Token recién tomado.
	 * @return string|null
	 */
	private static function after_acquire( $token ) {
		if ( false !== get_transient( self::LEGACY_TRANSIENT ) ) {
			self::release_without_legacy( $token );
			return null;
		}
		set_transient( self::LEGACY_TRANSIENT, 1, self::LEGACY_TTL );
		return $token;
	}

	/**
	 * Suelta el bloqueo propio sin tocar el transient (que en este caso es de otro).
	 *
	 * @param string $token Token.
	 */
	private static function release_without_legacy( $token ) {
		global $wpdb;
		$current = self::owned_value( $token );
		if ( is_string( $current ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Borrado condicional atómico.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS BINARY) = CAST(%s AS BINARY)", self::OPTION, $current ) );
			self::forget_cache();
		}
	}

	/**
	 * Valor guardado si es el bloqueo de este token ("momento|token").
	 *
	 * @param mixed $token Token.
	 * @return string|null|false El valor si es propio; null si no lo es (o no hay bloqueo); false si falló la lectura.
	 */
	private static function owned_value( $token ) {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9]{32}\z/', $token ) ) {
			return null;
		}
		$failed  = false;
		$current = self::read( $failed );
		if ( $failed ) {
			return false;
		}
		if ( null === $current || 1 !== preg_match( '/^[1-9]\d{0,10}\|' . $token . '\z/', $current ) ) {
			return null;
		}
		return $current;
	}

	/**
	 * Lee el valor actual sin caché.
	 *
	 * @param bool $failed Se pone en true si la consulta falló (error de la base de datos).
	 * @return string|null null si no hay bloqueo (o falló la lectura); el valor (puede ser '') si hay una fila.
	 */
	private static function read( &$failed = false ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lectura del valor actual sin caché.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ), ARRAY_A );
		$failed = ! is_array( $rows ) || '' !== $wpdb->last_error;
		return ! $failed && isset( $rows[0] ) ? (string) $rows[0]['option_value'] : null;
	}

	/**
	 * Indica si un valor es un bloqueo vigente: "momento|token" con un momento entero válido (sin desbordes), no más
	 * de TTL segundos en el futuro y de hace menos de TTL segundos. Cualquier otro valor se trata como huérfano.
	 *
	 * @param string $value Valor de la opción.
	 * @return bool
	 */
	private static function is_alive( $value ) {
		if ( 1 !== preg_match( '/^([1-9]\d{0,10})\|[A-Za-z0-9]{1,64}\z/', $value, $match ) ) {
			return false;
		}
		$since = (int) $match[1];
		$now   = time();
		return $since <= $now + self::TTL && $now - $since < self::TTL;
	}

	/**
	 * Borra la opción del caché de objetos (se maneja por SQL directo).
	 */
	private static function forget_cache() {
		wp_cache_delete( self::OPTION, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ self::OPTION ] ) ) {
			unset( $notoptions[ self::OPTION ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}
}
