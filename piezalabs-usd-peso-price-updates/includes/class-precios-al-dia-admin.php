<?php
/**
 * Pantalla de ajustes (WooCommerce > USD to Peso Prices) y acciones de vista previa y actualización.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Página de administración del plugin.
 */
final class Precios_Al_Dia_Admin {

	const PAGE               = 'precios-al-dia';
	const PRO_URL            = 'https://preciosaldia.piezalabs.com/#pro';
	const OPTION_GROUP       = 'precios_al_dia';
	const INSTALLMENTS_GROUP = 'precios_al_dia_installments';
	const CAPABILITY         = 'manage_woocommerce';
	const PREVIEW_TRANSIENT  = 'precios_al_dia_preview_';
	const NOTICE_TRANSIENT   = 'precios_al_dia_notice_';
	const PREVIEW_TTL        = 900;
	const PREVIEW_MAX_ROWS   = 300;

	/**
	 * Engancha menú, ajustes y acciones.
	 */
	public static function register_hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_filter( 'option_page_capability_' . self::OPTION_GROUP, array( __CLASS__, 'settings_capability' ) );
		add_filter( 'option_page_capability_' . self::INSTALLMENTS_GROUP, array( __CLASS__, 'settings_capability' ) );
		add_action( 'admin_post_precios_al_dia_preview', array( __CLASS__, 'handle_preview' ) );
		add_action( 'admin_post_precios_al_dia_apply_preview', array( __CLASS__, 'handle_apply_preview' ) );
		add_action( 'admin_post_precios_al_dia_update_now', array( __CLASS__, 'handle_update_now' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PRECIOS_AL_DIA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Agrega la subpágina bajo WooCommerce.
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'PiezaLabs USD to Peso Price Updates', 'piezalabs-usd-peso-price-updates' ),
			__( 'USD to Peso Prices', 'piezalabs-usd-peso-price-updates' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Registra la opción de ajustes con su saneamiento.
	 */
	public static function register_setting() {
		register_setting(
			self::OPTION_GROUP,
			Precios_Al_Dia_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Precios_Al_Dia_Settings', 'sanitize' ),
				'default'           => Precios_Al_Dia_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::INSTALLMENTS_GROUP,
			Precios_Al_Dia_Installments::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Precios_Al_Dia_Installments', 'sanitize' ),
				'default'           => Precios_Al_Dia_Installments::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Permite guardar los ajustes con manage_woocommerce (por ejemplo, el rol Gestor de tienda).
	 *
	 * @return string
	 */
	public static function settings_capability() {
		return self::CAPABILITY;
	}

	/**
	 * Enlace "Ajustes" en la lista de plugins.
	 *
	 * @param array $links Enlaces.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'piezalabs-usd-peso-price-updates' ) . '</a>' );
		return $links;
	}

	/**
	 * Verifica permisos y nonce de una acción; corta con error si fallan.
	 *
	 * @param string $action Nombre de la acción (también es la acción del nonce).
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'piezalabs-usd-peso-price-updates' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Acción "Vista previa": descarga la cotización y la guarda (con los ajustes) para este usuario, sin tocar precios.
	 */
	public static function handle_preview() {
		self::guard( 'precios_al_dia_preview' );
		$key      = self::PREVIEW_TRANSIENT . get_current_user_id();
		$settings = Precios_Al_Dia_Updater::run_settings( 'preview' );
		delete_transient( $key );
		try {
			$rate_info = Precios_Al_Dia_Rate_Source::fetch( $settings['source'] );
			// Se calcula una sola vez (sin escribir precios) y se guarda acotado para mostrarlo.
			$report = Precios_Al_Dia_Updater::preview( $rate_info, $settings, self::PREVIEW_MAX_ROWS );
		} catch ( Precios_Al_Dia_Source_Exception $e ) {
			// Una vista previa fallida no pisa el último resultado: solo queda como último error.
			$run = Precios_Al_Dia_Updater::record_error( $e->get_error_code(), $e->get_error_data(), 'preview', false );
			self::set_notice( 'error', self::error_notice_text( $run ) );
			self::redirect();
		} catch ( Throwable $e ) {
			$code = $e instanceof InvalidArgumentException ? 'calc_error' : 'unexpected';
			$run  = Precios_Al_Dia_Updater::record_error( $code, array( 'detail' => $e->getMessage() ), 'preview', false );
			self::set_notice( 'error', self::error_notice_text( $run ) );
			self::redirect();
		}
		set_transient(
			$key,
			array(
				'rate_info' => $rate_info,
				'settings'  => $settings,
				'report'    => $report,
				'created'   => time(),
			),
			self::PREVIEW_TTL
		);
		self::set_notice( 'info', __( 'Preview ready. No price was changed: check the table and, if it looks right, apply the changes.', 'piezalabs-usd-peso-price-updates' ) );
		self::redirect( '#precios-al-dia-preview' );
	}

	/**
	 * Acción "Aplicar estos cambios": aplica con la cotización y los ajustes guardados en la vista previa.
	 */
	public static function handle_apply_preview() {
		self::guard( 'precios_al_dia_apply_preview' );
		$key     = self::PREVIEW_TRANSIENT . get_current_user_id();
		$preview = get_transient( $key );
		if ( ! self::is_valid_preview( $preview ) ) {
			delete_transient( $key );
			self::set_notice( 'error', Precios_Al_Dia_Messages::source_error( false === $preview ? 'expired_preview' : 'invalid_preview' ) );
			self::redirect();
		}
		delete_transient( $key );
		$run = Precios_Al_Dia_Updater::apply_with_rate( $preview['rate_info'], $preview['settings'], 'preview' );
		self::notice_for_run( $run );
		self::redirect();
	}

	/**
	 * Acción "Actualizar ahora": descarga la cotización y aplica (misma ruta que el cron).
	 */
	public static function handle_update_now() {
		self::guard( 'precios_al_dia_update_now' );
		delete_transient( self::PREVIEW_TRANSIENT . get_current_user_id() );
		$run = Precios_Al_Dia_Updater::update_now( 'manual' );
		self::notice_for_run( $run );
		self::redirect();
	}

	/**
	 * Arma el aviso a partir del resultado de una ejecución.
	 *
	 * @param array $run Resultado.
	 */
	private static function notice_for_run( array $run ) {
		if ( 'ok' !== $run['status'] ) {
			self::set_notice( 'error', self::error_notice_text( $run ) );
			return;
		}
		$counts = $run['counts'];
		$text   = sprintf(
			/* translators: 1: cotización, 2: productos actualizados, 3: sin cambios, 4: bloqueados, 5: salteados. */
			__( 'Prices updated with the %1$s rate: %2$d changed, %3$d unchanged, %4$d blocked by the limit and %5$d skipped.', 'piezalabs-usd-peso-price-updates' ),
			self::format_rate( $run['rate'], isset( $run['source'] ) ? $run['source'] : '' ),
			$counts['change'],
			$counts['unchanged'],
			$counts['blocked'],
			$counts['skipped']
		);
		$type = ( $counts['blocked'] > 0 || $counts['skipped'] > 0 || $counts['warnings'] > 0 ) ? 'warning' : 'success';
		self::set_notice( $type, $text );
	}

	/**
	 * Texto del aviso de error de una ejecución.
	 *
	 * @param array $run Resultado con status error.
	 * @return string
	 */
	private static function error_notice_text( array $run ) {
		$error = isset( $run['error'] ) ? (string) $run['error'] : '';
		$code  = isset( $run['error_code'] ) ? (string) $run['error_code'] : '';
		if ( in_array( $code, array( 'apply_failed', 'rollback_failed', 'lock_lost' ), true ) ) {
			return $error; // El mensaje ya explica qué se revirtió.
		}
		/* translators: %s: detalle del error. */
		return sprintf( __( 'No price was changed. %s', 'piezalabs-usd-peso-price-updates' ), $error );
	}

	/**
	 * Lista de productos a revisar de una ejecución.
	 *
	 * @param array $run Resultado.
	 */
	private static function render_notable( array $run ) {
		if ( empty( $run['notable'] ) || ! is_array( $run['notable'] ) ) {
			return;
		}
		echo '<ul style="list-style:disc;margin-left:20px;">';
		foreach ( $run['notable'] as $item ) {
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $item['product_id'] ) ) . '">' . esc_html( $item['name'] ) . '</a>: ' . esc_html( $item['message'] ) . '</li>';
		}
		echo '</ul>';
		// La lista se corta en MAX_REPORTED ítems: el resto se informa con sus ids (guardados completos en el error).
		$total = isset( $run['review_count'] ) ? (int) $run['review_count'] : 0;
		$ids   = isset( $run['review_ids'] ) && is_array( $run['review_ids'] ) ? array_map( 'absint', $run['review_ids'] ) : array();
		$more  = $total - count( $run['notable'] );
		if ( $more > 0 ) {
			$rest = array_slice( $ids, count( $run['notable'] ) );
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: cantidad de productos no listados, 2: sus ids separados por comas. */
					__( 'And %1$d more products to review (product IDs: %2$s).', 'piezalabs-usd-peso-price-updates' ),
					$more,
					implode( ', ', $rest )
				)
			) . '</p>';
		}
	}

	/**
	 * Guarda un aviso para mostrar después de la redirección.
	 *
	 * @param string $type    success, info, warning o error.
	 * @param string $message Mensaje.
	 */
	private static function set_notice( $type, $message ) {
		set_transient(
			self::NOTICE_TRANSIENT . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			120
		);
	}

	/**
	 * Redirige a la pantalla del plugin y termina.
	 *
	 * @param string $fragment Ancla opcional.
	 */
	private static function redirect( $fragment = '' ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) . $fragment );
		exit;
	}

	/**
	 * Formatea la cotización con separadores locales.
	 *
	 * @param float $rate   Cotización.
	 * @param mixed $source Clave de la fuente: el peso filipino no se escribe con "$".
	 * @return string
	 */
	private static function format_rate( $rate, $source ) {
		// Hasta 4 decimales, los que usa el cálculo: con el peso mexicano o el uruguayo, el tercero cambia el precio.
		$decimals = strlen( rtrim( substr( number_format( (float) $rate, 4, '.', '' ), -4 ), '0' ) );
		return ( 'ph' === $source ? '₱ ' : '$ ' ) . number_format_i18n( (float) $rate, max( 2, $decimals ) );
	}

	/**
	 * Formatea una fecha/hora con el formato del sitio.
	 *
	 * @param int $timestamp Marca de tiempo.
	 * @return string
	 */
	private static function format_time( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}

	/**
	 * Precio para mostrar (o raya si está vacío).
	 *
	 * @param string $price Precio.
	 * @return string HTML seguro.
	 */
	private static function price_html( $price ) {
		if ( '' === (string) $price ) {
			return '&mdash;';
		}
		return wp_kses_post( wc_price( $price ) );
	}

	/**
	 * Etiqueta del origen de una ejecución.
	 *
	 * @param string $trigger Origen.
	 * @return string
	 */
	private static function trigger_label( $trigger ) {
		$labels = array(
			'manual'  => __( 'Update now', 'piezalabs-usd-peso-price-updates' ),
			'cron'    => __( 'Daily automatic update', 'piezalabs-usd-peso-price-updates' ),
			'preview' => __( 'Preview', 'piezalabs-usd-peso-price-updates' ),
		);
		return isset( $labels[ $trigger ] ) ? $labels[ $trigger ] : $trigger;
	}

	/**
	 * Verifica que la vista previa guardada tenga la forma esperada.
	 *
	 * @param mixed $preview Valor del transient.
	 * @return bool
	 */
	private static function is_valid_preview( $preview ) {
		if ( ! is_array( $preview ) || ! isset( $preview['rate_info'], $preview['settings'], $preview['report'] ) ) {
			return false;
		}
		$rate   = $preview['rate_info'];
		$report = $preview['report'];
		return is_array( $rate ) && isset( $rate['rate'], $rate['source'], $rate['updated_ts'], $rate['house'], $rate['updated_at'] )
			&& is_array( $preview['settings'] ) && isset( $preview['settings']['margin'], $preview['settings']['rounding'], $preview['settings']['max_change'] )
			&& is_array( $report ) && isset( $report['counts'], $report['rows'], $report['total'] ) && is_array( $report['rows'] );
	}

	/**
	 * Dibuja la pantalla completa.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'piezalabs-usd-peso-price-updates' ), '', array( 'response' => 403 ) );
		}
		$settings = Precios_Al_Dia_Settings::get();
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'PiezaLabs USD to Peso Price Updates', 'piezalabs-usd-peso-price-updates' ) . '</h1>';
		echo '<p>' . self::source_text( $settings['source'], 'intro' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado en source_text().

		settings_errors( 'general' ); // "Ajustes guardados".
		settings_errors( Precios_Al_Dia_Settings::OPTION );
		settings_errors( Precios_Al_Dia_Installments::OPTION );
		self::render_notice();
		self::render_currency_warning( $settings['source'] );
		self::render_settings_form( $settings );
		self::render_actions();
		self::render_preview();
		self::render_status();
		self::render_installments_form( Precios_Al_Dia_Installments::get() );
		self::render_pro_info();
		echo '</div>';
	}

	/**
	 * Texto que explica de dónde sale la cotización elegida, ya escapado.
	 *
	 * @param mixed  $source Fuente guardada (puede venir dañada de la base).
	 * @param string $place  "intro" (arriba de la pantalla) o "help" (debajo del selector).
	 * @return string
	 */
	private static function source_text( $source, $place ) {
		if ( 'co' === $source ) {
			return 'intro' === $place
				? esc_html__( 'Updates the regular price in pesos of products and variations that have a "USD base price", using the official TRM published by datos.gov.co. If the rate cannot be fetched or is outdated, no price is touched.', 'piezalabs-usd-peso-price-updates' )
				: esc_html__( 'The TRM in force today is used (Superintendencia Financiera de Colombia, published by datos.gov.co).', 'piezalabs-usd-peso-price-updates' ) . ' Fuente: Portal de Datos Abiertos www.datos.gov.co'; // Cita textual que piden sus condiciones de uso.
		}
		if ( 'ph' === $source ) {
			return 'intro' === $place
				? esc_html__( 'Updates the regular price in pesos of products and variations that have a "USD base price", using the average of central bank reference rates published by frankfurter.dev. If the rate cannot be fetched or is outdated, no price is touched.', 'piezalabs-usd-peso-price-updates' )
				: esc_html__( 'The average of the reference rates of several central banks is used, including Bangko Sentral ng Pilipinas (published by frankfurter.dev). It is a middle rate: use the margin if you buy dollars at a higher one.', 'piezalabs-usd-peso-price-updates' );
		}
		return 'intro' === $place
			? esc_html__( 'Updates the regular price in pesos of products and variations that have a "USD base price", using the selling rate published by dolarapi.com. If the rate cannot be fetched or is outdated, no price is touched.', 'piezalabs-usd-peso-price-updates' )
			: esc_html__( 'The selling rate published by dolarapi.com is used.', 'piezalabs-usd-peso-price-updates' );
	}

	/**
	 * Muestra (y consume) el aviso pendiente del usuario.
	 */
	private static function render_notice() {
		$key    = self::NOTICE_TRANSIENT . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		$type = in_array( $notice['type'], array( 'success', 'info', 'warning', 'error' ), true ) ? $notice['type'] : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	/**
	 * Avisa, sólo en esta pantalla, si la cotización guardada no es la de la moneda de la tienda.
	 *
	 * @param mixed $source Fuente guardada.
	 */
	private static function render_currency_warning( $source ) {
		try {
			Precios_Al_Dia_Settings::assert_currency( $source );
		} catch ( Precios_Al_Dia_Source_Exception $e ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( Precios_Al_Dia_Messages::source_error( $e->get_error_code(), $e->get_error_data() ) ) . '</p></div>';
		}
	}

	/**
	 * Formulario de ajustes.
	 *
	 * @param array $settings Ajustes actuales.
	 */
	private static function render_settings_form( array $settings ) {
		$name = Precios_Al_Dia_Settings::OPTION;
		echo '<h2>' . esc_html__( 'Settings', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( self::OPTION_GROUP );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="precios-al-dia-source">' . esc_html__( 'Exchange rate', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<select id="precios-al-dia-source" name="' . esc_attr( $name ) . '[source]">';
		foreach ( Precios_Al_Dia_Settings::selectable_sources( $settings['source'] ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $settings['source'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . self::source_text( $settings['source'], 'help' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado en source_text().

		echo '<tr><th scope="row"><label for="precios-al-dia-margin">' . esc_html__( 'Margin (%)', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<input type="text" inputmode="decimal" class="small-text" id="precios-al-dia-margin" name="' . esc_attr( $name ) . '[margin]" value="' . esc_attr( $settings['margin'] ) . '" />';
		echo '<p class="description">' . esc_html__( 'Price = USD base price × rate × (1 + margin / 100). It can be 0 or negative (greater than -100).', 'piezalabs-usd-peso-price-updates' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="precios-al-dia-rounding">' . esc_html__( 'Rounding', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<select id="precios-al-dia-rounding" name="' . esc_attr( $name ) . '[rounding]">';
		foreach ( Precios_Al_Dia_Settings::rounding_labels() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $settings['rounding'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="precios-al-dia-max-change">' . esc_html__( 'Maximum change per update (%)', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<input type="text" inputmode="decimal" class="small-text" id="precios-al-dia-max-change" name="' . esc_attr( $name ) . '[max_change]" value="' . esc_attr( $settings['max_change'] ) . '" />';
		echo '<p class="description">' . esc_html__( 'If the new price goes up or down by more than this percentage compared with the current one, that product is not updated and is reported. 0 = no limit.', 'piezalabs-usd-peso-price-updates' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Automatic update', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[auto_update]" value="1"' . checked( $settings['auto_update'], 'yes', false ) . ' /> ';
		echo esc_html__( 'Update prices once a day', 'piezalabs-usd-peso-price-updates' ) . '</label></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'piezalabs-usd-peso-price-updates' ) );
		echo '</form>';
	}

	/**
	 * Botones de vista previa y actualización inmediata.
	 */
	private static function render_actions() {
		$action_url = admin_url( 'admin-post.php' );
		echo '<h2>' . esc_html__( 'Update prices', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<p>' . esc_html__( 'Save your settings before generating the preview: the saved settings are used.', 'piezalabs-usd-peso-price-updates' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $action_url ) . '" style="display:inline-block;margin-right:8px;">';
		echo '<input type="hidden" name="action" value="precios_al_dia_preview" />';
		wp_nonce_field( 'precios_al_dia_preview' );
		submit_button( __( 'Preview', 'piezalabs-usd-peso-price-updates' ), 'primary', 'submit', false );
		echo '</form>';
		echo '<form method="post" action="' . esc_url( $action_url ) . '" style="display:inline-block;">';
		echo '<input type="hidden" name="action" value="precios_al_dia_update_now" />';
		wp_nonce_field( 'precios_al_dia_update_now' );
		submit_button( __( 'Update now', 'piezalabs-usd-peso-price-updates' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Tabla de vista previa (se recalcula con la cotización y los ajustes guardados en la vista previa; no escribe nada).
	 */
	private static function render_preview() {
		$key     = self::PREVIEW_TRANSIENT . get_current_user_id();
		$preview = get_transient( $key );
		if ( false === $preview ) {
			return;
		}
		if ( ! self::is_valid_preview( $preview ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html( Precios_Al_Dia_Messages::source_error( 'invalid_preview' ) ) . '</p></div>';
			return;
		}
		$rate_info = $preview['rate_info'];
		$settings  = $preview['settings'];
		$report    = $preview['report'];
		$sources   = Precios_Al_Dia_Settings::source_labels();
		$roundings = Precios_Al_Dia_Settings::rounding_labels();

		echo '<h2 id="precios-al-dia-preview">' . esc_html__( 'Preview', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: fuente, 2: cotización, 3: fecha de la cotización, 4: margen, 5: redondeo, 6: límite. */
				__( 'Rate used: %1$s %2$s (updated on %3$s). Margin: %4$s%%. Rounding: %5$s. Limit: %6$s%%.', 'piezalabs-usd-peso-price-updates' ),
				isset( $sources[ $rate_info['source'] ] ) ? $sources[ $rate_info['source'] ] : $rate_info['source'],
				self::format_rate( $rate_info['rate'], $rate_info['source'] ),
				self::format_time( $rate_info['updated_ts'] ),
				$settings['margin'],
				isset( $roundings[ $settings['rounding'] ] ) ? $roundings[ $settings['rounding'] ] : $settings['rounding'],
				$settings['max_change']
			)
		) . '</p>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: total, 2: cambian, 3: sin cambios, 4: bloqueados, 5: salteados, 6: minutos de validez. */
				__( '%1$d products with a USD base price: %2$d change, %3$d unchanged, %4$d blocked and %5$d skipped. This preview is valid for %6$d minutes.', 'piezalabs-usd-peso-price-updates' ),
				$report['total'],
				$report['counts']['change'],
				$report['counts']['unchanged'],
				$report['counts']['blocked'],
				$report['counts']['skipped'],
				(int) ( self::PREVIEW_TTL / 60 )
			)
		) . '</p>';
		echo '<p>' . esc_html__( 'When applying, each product is recalculated with this same rate and these settings (if you edited a product after the preview, its current price is used).', 'piezalabs-usd-peso-price-updates' ) . '</p>';
		if ( $report['total'] > count( $report['rows'] ) ) {
			/* translators: %d: cantidad de filas mostradas. */
			echo '<p>' . esc_html( sprintf( __( 'Showing the first %d rows; changes are applied to all products.', 'piezalabs-usd-peso-price-updates' ), count( $report['rows'] ) ) ) . '</p>';
		}

		// En pantallas angostas se desliza la tabla, no la página. El tabindex permite deslizarla con el teclado.
		echo '<div class="precios-al-dia-scroll" role="region" aria-labelledby="precios-al-dia-preview" tabindex="0" style="overflow-x:auto;max-width:100%;position:relative;">';
		echo '<table class="widefat striped"><thead><tr>';
		$headers = array(
			__( 'Product', 'piezalabs-usd-peso-price-updates' ),
			__( 'Variation', 'piezalabs-usd-peso-price-updates' ),
			__( 'USD', 'piezalabs-usd-peso-price-updates' ),
			__( 'Current price', 'piezalabs-usd-peso-price-updates' ),
			__( 'New price', 'piezalabs-usd-peso-price-updates' ),
			__( 'Current sale price', 'piezalabs-usd-peso-price-updates' ),
			__( 'New sale price', 'piezalabs-usd-peso-price-updates' ),
			__( 'Status', 'piezalabs-usd-peso-price-updates' ),
		);
		foreach ( $headers as $header ) {
			echo '<th scope="col">' . esc_html( $header ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $report['rows'] ) ) {
			echo '<tr><td colspan="8">' . esc_html__( 'There are no products with a USD base price. Enter it in the product\'s General tab or in each variation.', 'piezalabs-usd-peso-price-updates' ) . '</td></tr>';
		}
		foreach ( $report['rows'] as $row ) {
			$edit_id = $row['parent_id'] ? $row['parent_id'] : $row['product_id'];
			$detail  = trim( $row['reason_text'] . ' ' . $row['warning_text'] );
			echo '<tr>';
			echo '<td><a href="' . esc_url( (string) get_edit_post_link( $edit_id ) ) . '">' . esc_html( $row['name'] ) . '</a></td>';
			echo '<td>' . esc_html( $row['variation'] ) . '</td>';
			echo '<td>' . esc_html( $row['usd'] ) . '</td>';
			echo '<td>' . self::price_html( $row['old_regular'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() ya escapa con wp_kses_post().
			echo '<td>' . self::price_html( $row['new_regular'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() ya escapa con wp_kses_post().
			echo '<td>' . self::price_html( $row['old_sale'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() ya escapa con wp_kses_post().
			echo '<td>' . self::price_html( $row['new_sale'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price_html() ya escapa con wp_kses_post().
			echo '<td><strong>' . esc_html( Precios_Al_Dia_Messages::status_label( $row['status'] ) ) . '</strong>';
			if ( '' !== $detail ) {
				echo '<br />' . esc_html( $detail );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="precios_al_dia_apply_preview" />';
		wp_nonce_field( 'precios_al_dia_apply_preview' );
		submit_button( __( 'Apply these changes', 'piezalabs-usd-peso-price-updates' ) );
		echo '</form>';
	}

	/**
	 * Último resultado, último error y próxima ejecución automática.
	 */
	private static function render_status() {
		echo '<h2>' . esc_html__( 'Status', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$next = wp_next_scheduled( Precios_Al_Dia_Cron::HOOK );
		echo '<tr><th scope="row">' . esc_html__( 'Next automatic update', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
		echo esc_html( $next ? self::format_time( $next ) : __( 'Disabled', 'piezalabs-usd-peso-price-updates' ) );
		echo '</td></tr>';

		$run = get_option( Precios_Al_Dia_Updater::LAST_RUN_OPTION );
		echo '<tr><th scope="row">' . esc_html__( 'Last result', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
		if ( ! is_array( $run ) ) {
			echo esc_html__( 'No update has run yet.', 'piezalabs-usd-peso-price-updates' );
		} elseif ( 'ok' === $run['status'] ) {
			echo esc_html(
				sprintf(
					/* translators: 1: fecha, 2: origen, 3: cotización, 4: cambiaron, 5: sin cambios, 6: bloqueados, 7: salteados. */
					__( '%1$s (%2$s): rate %3$s. %4$d changed, %5$d unchanged, %6$d blocked, %7$d skipped.', 'piezalabs-usd-peso-price-updates' ),
					self::format_time( $run['time'] ),
					self::trigger_label( $run['trigger'] ),
					self::format_rate( $run['rate'], isset( $run['source'] ) ? $run['source'] : '' ),
					$run['counts']['change'],
					$run['counts']['unchanged'],
					$run['counts']['blocked'],
					$run['counts']['skipped']
				)
			);
			self::render_notable( $run );
		} else {
			echo esc_html(
				sprintf(
					/* translators: 1: fecha, 2: origen, 3: error. */
					__( '%1$s (%2$s): error. %3$s', 'piezalabs-usd-peso-price-updates' ),
					self::format_time( $run['time'] ),
					self::trigger_label( $run['trigger'] ),
					self::error_notice_text( $run )
				)
			);
			self::render_notable( $run );
		}
		echo '</td></tr>';

		$error = get_option( Precios_Al_Dia_Updater::LAST_ERROR_OPTION );
		if ( is_array( $error ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Last error', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
			echo esc_html( self::format_time( $error['time'] ) . ' (' . self::trigger_label( $error['trigger'] ) . '): ' . self::error_notice_text( $error ) );
			if ( $error !== $run ) {
				self::render_notable( $error ); // Por ejemplo, productos a revisar tras perder el bloqueo (lock_lost).
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Formulario de las cuotas sin interés.
	 *
	 * @param array $settings Ajustes de cuotas.
	 */
	private static function render_installments_form( array $settings ) {
		$name    = Precios_Al_Dia_Installments::OPTION;
		$example = number_format( 50000, 0, wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
		echo '<h2 id="precios-al-dia-installments">' . esc_html__( 'Interest-free installments next to the price', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<p>' . esc_html__( 'Shows the amount of each installment under the price. It is only text: it does not change prices, the cart or what is charged. Enter only the interest-free plans that your payment provider already offers in your store.', 'piezalabs-usd-peso-price-updates' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( self::INSTALLMENTS_GROUP );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Show installments', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[enabled]" value="yes"' . checked( $settings['enabled'], 'yes', false ) . ' /> ';
		echo esc_html__( 'Show interest-free installments in the store', 'piezalabs-usd-peso-price-updates' ) . '</label></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Plans', 'piezalabs-usd-peso-price-updates' ) . '</th><td>';
		for ( $i = 0; $i < Precios_Al_Dia_Installments::MAX_PLANS; $i++ ) {
			$plan = isset( $settings['plans'][ $i ] ) ? $settings['plans'][ $i ] : array(
				'count' => '',
				'min'   => '',
			);
			$row  = $name . '[plans][' . $i . ']';
			echo '<p><label>' . esc_html__( 'Installments', 'piezalabs-usd-peso-price-updates' ) . ' <input type="number" min="2" max="24" class="small-text" name="' . esc_attr( $row ) . '[count]" value="' . esc_attr( $plan['count'] ) . '" /></label> ';
			echo '<label>' . esc_html__( 'for prices from', 'piezalabs-usd-peso-price-updates' ) . ' <input type="text" inputmode="decimal" class="regular-text" style="width:10em;" name="' . esc_attr( $row ) . '[min_input]" value="' . esc_attr( wc_format_localized_price( $plan['min'] ) ) . '" placeholder="' . esc_attr( $example ) . '" /></label></p>';
		}
		echo '<p class="description">' . esc_html__( 'Each product shows only the plan with the most installments that its price reaches. Leave a row empty if you do not need it.', 'piezalabs-usd-peso-price-updates' ) . ' ';
		/* translators: %s: número de ejemplo con los separadores de la tienda. */
		echo esc_html( sprintf( __( 'Write prices with the separators of your store: fifty thousand is %s.', 'piezalabs-usd-peso-price-updates' ), $example ) ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="precios-al-dia-installments-where">' . esc_html__( 'Where', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<select id="precios-al-dia-installments-where" name="' . esc_attr( $name ) . '[where]">';
		echo '<option value="product"' . selected( $settings['where'], 'product', false ) . '>' . esc_html__( 'Only on the product page', 'piezalabs-usd-peso-price-updates' ) . '</option>';
		echo '<option value="everywhere"' . selected( $settings['where'], 'everywhere', false ) . '>' . esc_html__( 'Product page and product lists', 'piezalabs-usd-peso-price-updates' ) . '</option>';
		echo '</select><p class="description">' . esc_html__( 'If the variations of a product have different prices, the installments appear when the customer chooses one.', 'piezalabs-usd-peso-price-updates' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="precios-al-dia-installments-text">' . esc_html__( 'Text', 'piezalabs-usd-peso-price-updates' ) . '</label></th><td>';
		echo '<input type="text" class="large-text" id="precios-al-dia-installments-text" name="' . esc_attr( $name ) . '[text]" value="' . esc_attr( '' === $settings['text'] ? Precios_Al_Dia_Installments::default_text() : $settings['text'] ) . '" />';
		echo '<p class="description">' . esc_html__( '{installments} is the number of installments and {amount} the amount of each one. In Argentina, prices shown in installments must also state the total financial cost (CFTEA). Leave it empty to go back to the default text.', 'piezalabs-usd-peso-price-updates' ) . '</p></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Save installments', 'piezalabs-usd-peso-price-updates' ) );
		echo '</form>';
	}

	/**
	 * Qué suma el complemento Pro: un párrafo al pie de esta pantalla, sin avisos en el resto del panel (Guideline 11).
	 * No se muestra si el Pro ya está activo.
	 */
	private static function render_pro_info() {
		if ( defined( 'PRECIOS_AL_DIA_PRO_VERSION' ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Pro add-on', 'piezalabs-usd-peso-price-updates' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sold separately. It adds a price history where you can undo the last run, percentage adjustments by category for products priced in pesos, and price endings such as 990.', 'piezalabs-usd-peso-price-updates' ) . ' ';
		echo '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'See the Pro add-on', 'piezalabs-usd-peso-price-updates' ) . '</a></p>';
	}
}
