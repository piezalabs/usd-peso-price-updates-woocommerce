<?php
/**
 * Recorrido de productos por lotes, vista previa y aplicación de precios.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calcula y aplica los precios nuevos de todos los productos con precio base en USD.
 */
final class Precios_Al_Dia_Updater {

	const META_KEY          = '_precios_al_dia_usd_price';
	const LAST_RUN_OPTION   = 'precios_al_dia_last_run';
	const LAST_ERROR_OPTION = 'precios_al_dia_last_error';
	/**
	 * Transient del bloqueo de 1.0.0. Desde 1.0.1 el bloqueo es Precios_Al_Dia_Lock; el transient solo se mantiene
	 * (lo pone y lo respeta Precios_Al_Dia_Lock) por compatibilidad con complementos que todavía lo usan.
	 *
	 * @deprecated 1.0.1 Usar Precios_Al_Dia_Lock.
	 */
	const LOCK_TRANSIENT = 'precios_al_dia_lock';
	const BATCH_SIZE     = 100;
	const MAX_REPORTED   = 50;

	/**
	 * Descarga la cotización y aplica los precios (ruta común de "Actualizar ahora" y del cron).
	 * Si la fuente falla no toca ningún precio y registra el error. Nunca deja escapar excepciones.
	 *
	 * @param string $trigger Origen: manual o cron.
	 * @return array Último resultado registrado.
	 */
	public static function update_now( $trigger ) {
		$settings = self::run_settings( $trigger );
		try {
			$rate_info = Precios_Al_Dia_Rate_Source::fetch( $settings['source'] );
		} catch ( Precios_Al_Dia_Source_Exception $e ) {
			return self::record_error( $e->get_error_code(), $e->get_error_data(), $trigger );
		} catch ( Throwable $e ) {
			return self::record_error( 'unexpected', array( 'detail' => $e->getMessage() ), $trigger );
		}
		return self::apply_with_rate( $rate_info, $settings, $trigger );
	}

	/**
	 * Ajustes de una corrida: los guardados, pasados por el filtro precios_al_dia_run_settings.
	 *
	 * El resultado se guarda tal cual en la vista previa y en el último resultado, así que "Aplicar estos cambios"
	 * usa exactamente los mismos ajustes que se previsualizaron (incluidos los datos que agregue otro plugin).
	 *
	 * @param string $context Origen: manual, cron o preview.
	 * @return array
	 */
	public static function run_settings( $context ) {
		$settings = Precios_Al_Dia_Settings::get();
		/**
		 * Filtra los ajustes con los que se calcula una corrida (vista previa, "Actualizar ahora" o cron).
		 *
		 * Permite agregar claves propias (se guardan con la vista previa y en el último resultado). Si el
		 * resultado no es un array o le faltan margin, rounding o max_change, se usan los ajustes guardados.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $settings Ajustes guardados (source, margin, rounding, max_change, auto_update).
		 * @param string $context  Origen: manual, cron o preview.
		 */
		$filtered = apply_filters( 'precios_al_dia_run_settings', $settings, $context );
		return self::is_complete_settings( $filtered ) ? $filtered : $settings;
	}

	/**
	 * Indica si un array de ajustes tiene las claves que usa el cálculo.
	 *
	 * @param mixed $settings Ajustes.
	 * @return bool
	 */
	private static function is_complete_settings( $settings ) {
		return is_array( $settings ) && isset( $settings['margin'], $settings['rounding'], $settings['max_change'] )
			&& is_scalar( $settings['margin'] ) && is_scalar( $settings['rounding'] ) && is_scalar( $settings['max_change'] );
	}

	/**
	 * Aplica los precios con una cotización ya validada y unos ajustes dados.
	 *
	 * Si algo falla a mitad de camino (por ejemplo, otro plugin lanza una excepción al guardar un producto),
	 * se revierten los productos ya modificados en esta corrida y se registra el error: no quedan precios a medias.
	 * Excepción: si la corrida perdió el bloqueo (tardó demasiado y otra lo tomó), solo se revierten los productos que
	 * siguen con el precio que puso esta corrida, y el error (lock_lost) va solo al último error, sin pisar el último
	 * resultado (que puede ser el de la otra corrida).
	 *
	 * @param array  $rate_info Cotización validada.
	 * @param array  $settings  Ajustes a usar.
	 * @param string $trigger   Origen: manual, cron o preview.
	 * @return array Último resultado registrado.
	 */
	public static function apply_with_rate( array $rate_info, array $settings, $trigger ) {
		// La moneda de la tienda pudo cambiar entre la vista previa y "Aplicar estos cambios".
		try {
			Precios_Al_Dia_Settings::assert_currency( isset( $rate_info['source'] ) ? $rate_info['source'] : '' );
		} catch ( Precios_Al_Dia_Source_Exception $e ) {
			return self::record_error( $e->get_error_code(), $e->get_error_data(), $trigger );
		}
		// Bloqueo atómico compartido (botón, vista previa aplicada, cron y complementos): una sola corrida escribe a la vez.
		$token = Precios_Al_Dia_Lock::acquire();
		if ( null === $token ) {
			return self::record_error( 'locked', array(), $trigger );
		}
		$journal = array();
		try {
			try {
				$report = self::process( $rate_info, $settings, true, 0, $journal, $token );
			} catch ( Throwable $e ) {
				if ( empty( $journal ) && $e instanceof InvalidArgumentException ) {
					// La calculadora rechazó la cotización o los ajustes antes de tocar nada.
					return self::record_error( 'calc_error', array(), $trigger );
				}
				if ( self::lock_was_lost( $e, $token ) ) {
					// Otra corrida pudo haber escrito precios entretanto: no se revierte a ciegas ni se pisa su resultado.
					$outcome = self::revert_after_lock_loss( $journal, $token );
					$data    = array(
						'reverted' => $outcome['reverted'],
						'review'   => $outcome['review_count'],
						'state'    => $outcome['state'],
					);
					$extra   = array(
						'review_count' => $outcome['review_count'],
						'review_ids'   => $outcome['review_ids'],
					);
					return self::record_error( 'lock_lost', $data, $trigger, false, $outcome['review'], $extra );
				}
				$failed = self::rollback( $journal );
				$data   = array(
					'reverted' => count( $journal ) - count( $failed ),
					'failed'   => count( $failed ),
					'detail'   => $e->getMessage(),
				);
				return self::record_error( empty( $failed ) ? 'apply_failed' : 'rollback_failed', $data, $trigger, true, $failed );
			}

			$run = array(
				'time'       => time(),
				'trigger'    => $trigger,
				'status'     => 'ok',
				'rate'       => $rate_info['rate'],
				'house'      => $rate_info['house'],
				'source'     => $rate_info['source'],
				'updated_at' => $rate_info['updated_at'],
				'settings'   => $settings,
				'counts'     => $report['counts'],
				'notable'    => $report['notable'],
			);
			update_option( self::LAST_RUN_OPTION, $run, false );
		} finally {
			// Toda salida (éxito, error de cálculo, excepción, reversión) suelta el bloqueo.
			Precios_Al_Dia_Lock::release( $token );
		}

		$changes = array();
		foreach ( $journal as $id => $entry ) {
			$changes[] = array(
				'product_id'  => (int) $id,
				'parent_id'   => (int) $entry['parent_id'],
				'name'        => (string) $entry['name'],
				'old_regular' => (string) $entry['regular'],
				'old_sale'    => (string) $entry['sale'],
				'new_regular' => (string) $entry['new_regular'],
				'new_sale'    => (string) $entry['new_sale'],
			);
		}
		/**
		 * Se dispara después de una corrida que terminó bien (botón, vista previa aplicada o cron), ya liberado el bloqueo.
		 *
		 * @since 1.0.0
		 *
		 * @param array $changes Productos y variaciones guardados, en el orden en que se guardaron: cada uno con
		 *                       product_id, parent_id (0 si no es variación), name, old_regular, old_sale,
		 *                       new_regular y new_sale (precios tal como quedaron guardados). Puede estar vacío.
		 * @param array $run     Resultado registrado (time, trigger, rate, house, source, updated_at, settings, counts, notable).
		 */
		try {
			do_action( 'precios_al_dia_prices_applied', $changes, $run );
		} catch ( Throwable $e ) {
			// Los precios ya quedaron guardados y la corrida registrada: un complemento que falla no la convierte en error.
			error_log( 'PiezaLabs USD to Peso Price Updates: a precios_al_dia_prices_applied listener failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return $run;
	}

	/**
	 * Calcula la vista previa sin escribir nada.
	 *
	 * @param array $rate_info Cotización validada.
	 * @param array $settings  Ajustes a usar.
	 * @param int   $max_rows  Máximo de filas a devolver (los conteos incluyen todo).
	 * @return array
	 * @throws InvalidArgumentException Si la calculadora rechaza la cotización o los ajustes.
	 */
	public static function preview( array $rate_info, array $settings, $max_rows = 500 ) {
		$journal = array();
		return self::process( $rate_info, $settings, false, $max_rows, $journal );
	}

	/**
	 * Registra un error: no se tocó ningún precio (o se revirtió lo tocado).
	 *
	 * @param string $code            Código del error.
	 * @param array  $data            Datos extra.
	 * @param string $trigger         Origen.
	 * @param bool   $update_last_run Si es false solo actualiza el último error (por ejemplo, una vista previa fallida).
	 * @param array  $notable         Ítems a mostrar en el informe (productos que requieren revisión).
	 * @param array  $extra           Datos extra a guardar con el error (por ejemplo, review_count y review_ids de lock_lost).
	 * @return array
	 */
	public static function record_error( $code, array $data, $trigger, $update_last_run = true, array $notable = array(), array $extra = array() ) {
		$message = 'locked' === $code
			? __( 'An update is already running. Try again in a few minutes.', 'piezalabs-usd-peso-price-updates' )
			: Precios_Al_Dia_Messages::source_error( $code, $data );

		$run = array(
			'time'       => time(),
			'trigger'    => $trigger,
			'status'     => 'error',
			'error_code' => $code,
			'error'      => $message,
			'notable'    => $notable,
		) + $extra;

		$keep_review = 'lock_lost' !== $code && self::has_pending_review();
		if ( $update_last_run ) {
			update_option( self::LAST_RUN_OPTION, $run, false );
		}
		if ( ! $keep_review ) {
			update_option( self::LAST_ERROR_OPTION, $run, false );
		}
		return $run;
	}

	/**
	 * Indica si el último error es una corrida que perdió el bloqueo y dejó productos para revisar, sin una corrida
	 * exitosa posterior. Mientras tanto, otros errores (por ejemplo "locked" del cron o una fuente caída) no lo pisan:
	 * van solo al último resultado, para no perder la lista de productos a revisar.
	 *
	 * @return bool
	 */
	private static function has_pending_review() {
		$error = get_option( self::LAST_ERROR_OPTION );
		if ( ! is_array( $error ) || ! isset( $error['error_code'], $error['time'] ) || 'lock_lost' !== $error['error_code'] || empty( $error['review_count'] ) ) {
			return false;
		}
		$last = get_option( self::LAST_RUN_OPTION );
		return ! ( is_array( $last ) && isset( $last['status'], $last['time'] ) && 'ok' === $last['status'] && (int) $last['time'] >= (int) $error['time'] );
	}

	/**
	 * Indica si la corrida falló por perder el bloqueo (o si, tras otro error, ya no se lo tiene): en ese caso otra
	 * corrida pudo haber escrito precios y no se puede revertir a ciegas.
	 *
	 * @param Throwable $e     Error que cortó la corrida.
	 * @param string    $token Token del bloqueo de la corrida.
	 * @return bool
	 */
	private static function lock_was_lost( $e, $token ) {
		if ( $e instanceof RuntimeException && Precios_Al_Dia_Lock::LOST_CODE === $e->getCode() ) {
			return true;
		}
		try {
			return ! Precios_Al_Dia_Lock::refresh( $token );
		} catch ( Throwable $refresh_error ) {
			return true;
		}
	}

	/**
	 * Estado del bloqueo de la corrida después de un problema: owned (sigue siendo propio: se renovó), lost (la fila ya
	 * no es de este token: otro lo tomó) o unknown (la base de datos no permite confirmarlo).
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function lock_state( $token ) {
		try {
			return Precios_Al_Dia_Lock::refresh( $token ) ? 'owned' : 'lost';
		} catch ( Throwable $e ) {
			return 'unknown';
		}
	}

	/**
	 * Tras perder el bloqueo (o quedar en duda), decide qué revertir sin pisar a otra corrida.
	 *
	 * - Si el bloqueo resulta seguir siendo propio (por ejemplo, la base de datos falló al renovarlo pero nadie lo
	 *   tomó), ninguna otra corrida escribió: se revierten los productos que siguen EXACTAMENTE con lo que guardó esta
	 *   corrida (normal y oferta); los que cambió alguien a mano quedan para revisar. Mientras revierte renueva el bloqueo
	 *   cada BATCH_SIZE productos: si lo pierde a mitad, deja de revertir y lista lo que falta.
	 * - Si no (otra corrida lo tomó, o no se puede confirmar), no se revierte nada: esa corrida pudo haber leído los
	 *   precios que dejó esta como base (por ejemplo, los dio por "sin cambios" o les aplicó su límite), así que
	 *   comparar el precio actual no alcanza para saber si revertirlos la pisa. Se listan para revisar a mano.
	 *
	 * @param array  $journal Cambios de la corrida (ver process()).
	 * @param string $token   Token del bloqueo de la corrida.
	 * @return array state (owned, lost o unknown: cómo terminó), reverted (cantidad), review_count (cantidad),
	 *               review (ítems para el informe, hasta MAX_REPORTED) y review_ids (todos los ids a revisar).
	 */
	private static function revert_after_lock_loss( array $journal, $token ) {
		$state   = self::lock_state( $token );
		$outcome = array(
			'state'        => $state,
			'reverted'     => 0,
			'review_count' => 0,
			'review'       => array(),
			'review_ids'   => array(),
		);
		// Se sincronizan los padres de TODAS las variaciones tocadas (revertidas o no): la corrida se cortó antes de su
		// sincronización final, y sincronizar solo lee los precios de las variaciones (no pisa a otra corrida).
		$parents = array();
		foreach ( $journal as $entry ) {
			if ( ! empty( $entry['parent_id'] ) ) {
				$parents[ (int) $entry['parent_id'] ] = true;
			}
		}
		$done = 0;
		foreach ( array_reverse( $journal, true ) as $id => $entry ) {
			if ( 'owned' === $state && $done > 0 && 0 === $done % self::BATCH_SIZE ) {
				$state = self::lock_state( $token ); // Revertir también escribe precios: se renueva el bloqueo por lotes.
			}
			$message = '';
			if ( 'owned' !== $state ) {
				$message = sprintf(
					/* translators: 1: precio normal anterior, 2: oferta anterior, 3: precio normal que puso la corrida, 4: oferta que puso la corrida. */
					__( 'Not reverted (another update may have taken over and relied on it): before this run it was %1$s (sale price: %2$s); this run set %3$s (sale price: %4$s).', 'piezalabs-usd-peso-price-updates' ),
					self::price_or_dash( $entry['regular'] ),
					self::price_or_dash( $entry['sale'] ),
					self::price_or_dash( isset( $entry['saved_regular'] ) ? $entry['saved_regular'] : $entry['new_regular'] ),
					self::price_or_dash( isset( $entry['saved_sale'] ) ? $entry['saved_sale'] : $entry['new_sale'] )
				);
			} else {
				++$done;
				try {
					clean_post_cache( $id );
					$product = wc_get_product( $id );
					if ( ! $product ) {
						continue;
					}
					$current_regular = (string) $product->get_regular_price( 'edit' );
					$current_sale    = (string) $product->get_sale_price( 'edit' );
					// Sin lo guardado (el guardado lanzó una excepción) se compara con lo que la corrida quiso guardar.
					$saved_regular = isset( $entry['saved_regular'] ) ? $entry['saved_regular'] : (string) $entry['new_regular'];
					$saved_sale    = isset( $entry['saved_sale'] ) ? $entry['saved_sale'] : (string) $entry['new_sale'];
					if ( $current_regular === $saved_regular && $current_sale === $saved_sale ) {
						$product->set_regular_price( $entry['regular'] );
						$product->set_sale_price( $entry['sale'] );
						$product->save();
						++$outcome['reverted'];
					} elseif ( $current_regular !== (string) $entry['regular'] || $current_sale !== (string) $entry['sale'] ) {
						$message = sprintf(
							/* translators: 1: precio normal anterior, 2: oferta anterior. */
							__( 'Not reverted: its price was changed again after this run (by another update or by hand). Before this run it was %1$s (sale price: %2$s).', 'piezalabs-usd-peso-price-updates' ),
							self::price_or_dash( $entry['regular'] ),
							self::price_or_dash( $entry['sale'] )
						);
					}
				} catch ( Throwable $e ) {
					$message = sprintf(
						/* translators: 1: precio normal anterior, 2: oferta anterior. */
						__( 'Could not revert: the previous price was %1$s (sale price: %2$s).', 'piezalabs-usd-peso-price-updates' ),
						self::price_or_dash( $entry['regular'] ),
						self::price_or_dash( $entry['sale'] )
					);
				}
			}
			if ( '' !== $message ) {
				++$outcome['review_count'];
				$outcome['review_ids'][] = (int) $id;
				if ( count( $outcome['review'] ) < self::MAX_REPORTED ) {
					$outcome['review'][] = array(
						'product_id' => $id,
						'name'       => $entry['name'],
						'status'     => 'error',
						'message'    => $message,
					);
				}
			}
		}
		foreach ( array_keys( $parents ) as $parent_id ) {
			try {
				WC_Product_Variable::sync( $parent_id );
				wc_delete_product_transients( $parent_id );
			} catch ( Throwable $e ) {
				continue;
			}
		}
		$outcome['state'] = $state;
		return $outcome;
	}

	/**
	 * Precio para mostrar en un mensaje ('-' si está vacío).
	 *
	 * @param mixed $price Precio.
	 * @return string
	 */
	private static function price_or_dash( $price ) {
		return '' !== (string) $price ? (string) $price : '-';
	}

	/**
	 * Revierte los productos modificados en una corrida fallida (en orden inverso).
	 *
	 * @param array $journal Cambios registrados: id => [precio normal anterior, oferta anterior, id del padre, nombre].
	 * @return array Ítems que no se pudieron revertir (para informarlos).
	 */
	private static function rollback( array $journal ) {
		$failed  = array();
		$parents = array();
		foreach ( array_reverse( $journal, true ) as $id => $entry ) {
			try {
				clean_post_cache( $id );
				$product = wc_get_product( $id );
				if ( ! $product ) {
					continue;
				}
				$product->set_regular_price( $entry['regular'] );
				$product->set_sale_price( $entry['sale'] );
				$product->save();
				if ( $entry['parent_id'] ) {
					$parents[ $entry['parent_id'] ] = true;
				}
			} catch ( Throwable $e ) {
				$failed[] = array(
					'product_id' => $id,
					'name'       => $entry['name'],
					'status'     => 'error',
					'message'    => sprintf(
						/* translators: 1: precio normal anterior, 2: oferta anterior. */
						__( 'Could not revert: the previous price was %1$s (sale price: %2$s).', 'piezalabs-usd-peso-price-updates' ),
						'' !== $entry['regular'] ? $entry['regular'] : '-',
						'' !== $entry['sale'] ? $entry['sale'] : '-'
					),
				);
			}
		}
		foreach ( array_keys( $parents ) as $parent_id ) {
			try {
				WC_Product_Variable::sync( $parent_id );
				wc_delete_product_transients( $parent_id );
			} catch ( Throwable $e ) {
				continue;
			}
		}
		return $failed;
	}

	/**
	 * Recorre los productos con precio base en USD, por lotes, y calcula (y opcionalmente aplica) los precios.
	 *
	 * @param array       $rate_info  Cotización validada.
	 * @param array       $settings   Ajustes.
	 * @param bool        $apply      Si es true guarda los cambios; si es false solo calcula.
	 * @param int         $max_rows   Máximo de filas a devolver (0 = ninguna).
	 * @param array       $journal    Se completa con los valores anteriores de cada producto antes de guardarlo (para revertir).
	 * @param string|null $lock_token Token del bloqueo (al aplicar): se renueva después de cada lote.
	 * @return array{counts: array, rows: array, notable: array, total: int}
	 * @throws RuntimeException Si al aplicar se perdió el bloqueo (código Precios_Al_Dia_Lock::LOST_CODE).
	 */
	private static function process( array $rate_info, array $settings, $apply, $max_rows, array &$journal, $lock_token = null ) {
		/**
		 * Filtra un paso final opcional que se aplica a cada precio ya redondeado (normal y oferta escalada).
		 *
		 * Firma del callable: function( int $minor, int $decimals, int|null $cap ): int. Recibe el precio en unidades
		 * mínimas; para la oferta, $cap es el precio normal nuevo (null para el normal). El límite de variación y la
		 * regla "oferta menor que el normal" se evalúan sobre el resultado. Sin callable (por defecto) no cambia nada.
		 *
		 * @since 1.0.0
		 *
		 * @param callable|null $finisher Paso final (null = ninguno).
		 * @param array         $settings Ajustes de la corrida.
		 */
		$finisher = apply_filters( 'precios_al_dia_price_finisher', null, $settings );
		$finisher = is_callable( $finisher ) ? $finisher : null;
		$decimals = wc_get_price_decimals();
		// Una calculadora por combinación de ajustes (normalmente una sola). Valida los ajustes de la corrida desde el inicio.
		$calculators = array();
		self::calculator_for( $calculators, $rate_info, $settings, $decimals, $finisher );

		$report  = array(
			'counts'  => array(
				Precios_Al_Dia_Calculator::STATUS_CHANGE  => 0,
				Precios_Al_Dia_Calculator::STATUS_UNCHANGED => 0,
				Precios_Al_Dia_Calculator::STATUS_BLOCKED => 0,
				Precios_Al_Dia_Calculator::STATUS_SKIPPED => 0,
				'warnings'                                => 0,
			),
			'rows'    => array(),
			'notable' => array(),
			'total'   => 0,
		);
		$parents = array();

		if ( $apply && function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}

		$page = 1;
		do {
			$ids = self::query_ids( $page );
			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					continue;
				}
				$item_settings = self::product_settings( $settings, $product );
				$calculator    = self::calculator_for( $calculators, $rate_info, $item_settings, $decimals, $finisher );
				$row           = self::plan_product( $calculator, $product, $item_settings );

				if ( $apply && Precios_Al_Dia_Calculator::STATUS_CHANGE === $row['status'] ) {
					// Se anota antes de guardar: si el guardado falla, también se revierte este producto.
					$journal[ $product->get_id() ] = array(
						'regular'     => $row['old_regular'],
						'sale'        => $row['old_sale'],
						'parent_id'   => $row['parent_id'],
						'name'        => $row['name'],
						'new_regular' => $row['new_regular'],
						'new_sale'    => $row['new_sale'],
					);
					$product->set_regular_price( $row['new_regular'] );
					if ( $row['new_sale'] !== $row['old_sale'] ) {
						$product->set_sale_price( $row['new_sale'] );
					}
					$product->save();
					// Lo que quedó guardado: tras perder el bloqueo solo se revierte si el producto sigue exactamente así.
					$journal[ $product->get_id() ]['saved_regular'] = (string) $product->get_regular_price( 'edit' );
					$journal[ $product->get_id() ]['saved_sale']    = (string) $product->get_sale_price( 'edit' );
					if ( $product->is_type( 'variation' ) ) {
						$parents[ $product->get_parent_id() ] = true;
					}
				}

				++$report['total'];
				++$report['counts'][ $row['status'] ];
				if ( '' !== $row['warning_text'] ) {
					++$report['counts']['warnings'];
				}
				if ( $max_rows > 0 && count( $report['rows'] ) < $max_rows ) {
					$report['rows'][] = $row;
				}
				$is_notable = in_array( $row['status'], array( Precios_Al_Dia_Calculator::STATUS_BLOCKED, Precios_Al_Dia_Calculator::STATUS_SKIPPED ), true ) || '' !== $row['warning_text'];
				if ( $is_notable && count( $report['notable'] ) < self::MAX_REPORTED ) {
					$report['notable'][] = array(
						'product_id' => $row['product_id'],
						'name'       => $row['name'],
						'status'     => $row['status'],
						'message'    => '' !== $row['reason_text'] ? $row['reason_text'] : $row['warning_text'],
					);
				}
			}
			++$page;
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			$batch_count = count( $ids );
			// Corridas largas: renueva el bloqueo después de cada lote para que no venza (ni lo roben) a mitad de camino.
			if ( $apply && null !== $lock_token && ! Precios_Al_Dia_Lock::refresh( $lock_token ) ) {
				throw new RuntimeException( esc_html__( 'The update lock was lost (the run took too long).', 'piezalabs-usd-peso-price-updates' ), (int) Precios_Al_Dia_Lock::LOST_CODE );
			}
		} while ( self::BATCH_SIZE === $batch_count );

		// Sincroniza el precio de los productos variables cuyas variaciones cambiaron.
		foreach ( array_keys( $parents ) as $parent_id ) {
			WC_Product_Variable::sync( $parent_id );
			wc_delete_product_transients( $parent_id );
		}

		return $report;
	}

	/**
	 * Ajustes efectivos de un producto: los de la corrida, pasados por el filtro precios_al_dia_product_settings.
	 *
	 * @param array      $settings Ajustes de la corrida.
	 * @param WC_Product $product  Producto o variación.
	 * @return array
	 */
	private static function product_settings( array $settings, $product ) {
		/**
		 * Filtra los ajustes con los que se calcula un producto o variación (por ejemplo, otro margen).
		 *
		 * Solo se usan margin, rounding y max_change; un resultado incompleto o que no sea array se ignora.
		 * Un valor que la calculadora rechace hace fallar la corrida (sin tocar precios o revirtiendo lo tocado).
		 *
		 * @since 1.0.0
		 *
		 * @param array      $settings Ajustes de la corrida.
		 * @param WC_Product $product  Producto simple o variación.
		 */
		$filtered = apply_filters( 'precios_al_dia_product_settings', $settings, $product );
		return self::is_complete_settings( $filtered ) ? $filtered : $settings;
	}

	/**
	 * Devuelve (creándola una sola vez) la calculadora para unos ajustes.
	 *
	 * @param array         $cache     Calculadoras ya creadas, por clave de ajustes.
	 * @param array         $rate_info Cotización validada.
	 * @param array         $settings  Ajustes (margin, rounding, max_change).
	 * @param int           $decimals  Decimales de la tienda.
	 * @param callable|null $finisher  Paso final opcional.
	 * @return Precios_Al_Dia_Calculator
	 * @throws InvalidArgumentException Si la calculadora rechaza la cotización o los ajustes.
	 */
	private static function calculator_for( array &$cache, array $rate_info, array $settings, $decimals, $finisher ) {
		$key = (string) $settings['margin'] . '|' . (string) $settings['rounding'] . '|' . (string) $settings['max_change'];
		if ( ! isset( $cache[ $key ] ) ) {
			$cache[ $key ] = new Precios_Al_Dia_Calculator(
				$rate_info['rate'],
				$settings['margin'],
				$settings['rounding'],
				$settings['max_change'],
				$decimals,
				$finisher
			);
		}
		return $cache[ $key ];
	}

	/**
	 * Devuelve un lote de IDs de productos y variaciones con precio base en USD.
	 *
	 * @param int $page Número de lote (desde 1).
	 * @return int[]
	 */
	private static function query_ids( $page ) {
		$query = new WP_Query(
			array(
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				// Consulta por meta acotada a las publicaciones que tienen precio base en USD, paginada por lotes.
				'meta_key'               => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'posts_per_page'         => self::BATCH_SIZE,
				'paged'                  => $page,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Planifica un producto y arma la fila para mostrar.
	 *
	 * @param Precios_Al_Dia_Calculator $calculator Calculadora configurada.
	 * @param WC_Product                $product    Producto o variación.
	 * @param array                     $settings   Ajustes.
	 * @return array
	 */
	private static function plan_product( Precios_Al_Dia_Calculator $calculator, $product, array $settings ) {
		$usd       = (string) $product->get_meta( self::META_KEY, true, 'edit' );
		$regular   = (string) $product->get_regular_price( 'edit' );
		$sale      = (string) $product->get_sale_price( 'edit' );
		$is_var    = $product->is_type( 'variation' );
		$parent_id = $is_var ? $product->get_parent_id() : 0;

		if ( $product->is_type( 'simple' ) || $is_var ) {
			$plan = $calculator->plan_item( $usd, $regular, $sale );
		} else {
			$plan = array(
				'status'      => Precios_Al_Dia_Calculator::STATUS_SKIPPED,
				'reason'      => 'unsupported_type',
				'warning'     => null,
				'change_pct'  => null,
				'old_regular' => $regular,
				'new_regular' => $regular,
				'old_sale'    => $sale,
				'new_sale'    => $sale,
			);
		}

		$name = $is_var ? get_the_title( $parent_id ) : $product->get_name( 'edit' );

		return array(
			'product_id'   => $product->get_id(),
			'parent_id'    => $parent_id,
			'name'         => $name,
			'variation'    => $is_var ? wc_get_formatted_variation( $product, true, false, false ) : '',
			'usd'          => $usd,
			'status'       => $plan['status'],
			'change_pct'   => $plan['change_pct'],
			'old_regular'  => $plan['old_regular'],
			'new_regular'  => $plan['new_regular'],
			'old_sale'     => $plan['old_sale'],
			'new_sale'     => $plan['new_sale'],
			'reason_text'  => Precios_Al_Dia_Messages::reason( $plan, $settings ),
			'warning_text' => Precios_Al_Dia_Messages::warning( $plan['warning'] ),
		);
	}
}
