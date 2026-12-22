<?php
/**
 * Desinstalación: borra opciones, transients, el evento programado y el precio base en USD de los productos.
 * Los precios en pesos quedan como están.
 *
 * @package PreciosAlDia
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Borra los datos del plugin en el sitio actual.
 */
function precios_al_dia_uninstall_site() {
	global $wpdb;

	delete_option( 'precios_al_dia_settings' );
	delete_option( 'precios_al_dia_installments' );
	delete_option( 'precios_al_dia_last_run' );
	delete_option( 'precios_al_dia_last_error' );
	delete_option( 'precios_al_dia_run_lock' );
	delete_transient( 'precios_al_dia_lock' );
	wp_clear_scheduled_hook( 'precios_al_dia_daily_update' );

	// Transients por usuario (vista previa y avisos): no hay forma de listarlos con la API, se borran por prefijo.
	$patterns = array(
		$wpdb->esc_like( '_transient_precios_al_dia_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_precios_al_dia_' ) . '%',
	);
	foreach ( $patterns as $pattern ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Limpieza única al desinstalar.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) );
	}

	// Precio base en USD de productos y variaciones.
	delete_post_meta_by_key( '_precios_al_dia_usd_price' );
}

if ( is_multisite() ) {
	// En multisitio se limpia cada sitio de la red.
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $precios_al_dia_site_id ) {
		switch_to_blog( $precios_al_dia_site_id );
		precios_al_dia_uninstall_site();
		restore_current_blog();
	}
} else {
	precios_al_dia_uninstall_site();
}
wp_cache_flush();
