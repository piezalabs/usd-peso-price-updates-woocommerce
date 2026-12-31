<?php
/**
 * Plugin Name:       PiezaLabs USD to Peso Price Updates for WooCommerce
 * Description:       Updates the peso prices of your products every day from a base price in US dollars, using the official, MEP or blue dollar rate of Argentina or the dollar rate of Uruguay, Chile, Mexico, Colombia (TRM) or the Philippines. Includes preview, margin, rounding and protection against bad data.
 * Version:           1.4.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            PiezaLabs
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       piezalabs-usd-peso-price-updates
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

define( 'PRECIOS_AL_DIA_VERSION', '1.4.1' );
define( 'PRECIOS_AL_DIA_FILE', __FILE__ );
define( 'PRECIOS_AL_DIA_DIR', plugin_dir_path( __FILE__ ) );

require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-source-exception.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-calculator.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-rate-parser.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-settings.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-rate-source.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-messages.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-lock.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-updater.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-cron.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-product-fields.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-installments.php';
require_once PRECIOS_AL_DIA_DIR . 'includes/class-precios-al-dia-admin.php';

/**
 * Declara compatibilidad con las tablas de pedidos de alto rendimiento (HPOS).
 */
function precios_al_dia_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'precios_al_dia_declare_compatibility' );

/**
 * Indica si WooCommerce está activo y cargado.
 *
 * @return bool
 */
function precios_al_dia_is_woocommerce_active() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
}

/**
 * Indica si la plataforma es compatible: los cálculos usan enteros de 64 bits.
 *
 * @return bool
 */
function precios_al_dia_is_supported_platform() {
	return PHP_INT_SIZE >= 8;
}

/**
 * Arranca el plugin una vez cargados todos los plugins. Sin WooCommerce o en PHP de 32 bits solo muestra un aviso.
 */
function precios_al_dia_bootstrap() {
	// El ajuste de la programación se engancha siempre, para que apagar la opción desprograme el evento.
	Precios_Al_Dia_Cron::register_hooks();

	if ( ! precios_al_dia_is_supported_platform() ) {
		add_action( 'admin_notices', 'precios_al_dia_unsupported_platform_notice' );
		return;
	}
	if ( ! precios_al_dia_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'precios_al_dia_missing_woocommerce_notice' );
		return;
	}

	Precios_Al_Dia_Product_Fields::register_hooks();
	Precios_Al_Dia_Installments::register_hooks();
	Precios_Al_Dia_Admin::register_hooks();
	Precios_Al_Dia_Cron::ensure_schedule();
}
add_action( 'plugins_loaded', 'precios_al_dia_bootstrap' );

/**
 * Indica si el usuario actual puede administrar plugins y está en la pantalla Plugins: los avisos de dependencias
 * faltantes se muestran sólo ahí (Guideline 11 del directorio: no ocupar el resto del escritorio).
 *
 * @return bool
 */
function precios_al_dia_is_plugins_screen() {
	if ( ! current_user_can( 'activate_plugins' ) || ! function_exists( 'get_current_screen' ) ) {
		return false;
	}
	$screen = get_current_screen();
	return $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true );
}

/**
 * Aviso de administración cuando WooCommerce no está activo.
 */
function precios_al_dia_missing_woocommerce_notice() {
	if ( ! precios_al_dia_is_plugins_screen() ) {
		return;
	}
	echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'PiezaLabs USD to Peso Price Updates needs WooCommerce to be active. While WooCommerce is not active, the plugin does nothing.', 'piezalabs-usd-peso-price-updates' ) . '</p></div>';
}

/**
 * Aviso de administración en PHP de 32 bits (el plugin no hace nada).
 */
function precios_al_dia_unsupported_platform_notice() {
	if ( ! precios_al_dia_is_plugins_screen() ) {
		return;
	}
	echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'PiezaLabs USD to Peso Price Updates needs 64-bit PHP to calculate prices exactly. On this server the plugin does nothing.', 'piezalabs-usd-peso-price-updates' ) . '</p></div>';
}

register_activation_hook( __FILE__, array( 'Precios_Al_Dia_Cron', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Precios_Al_Dia_Cron', 'deactivate' ) );
