<?php
/**
 * Campo "Precio base en USD" en productos simples y variaciones.
 *
 * @package PreciosAlDia
 */

defined( 'ABSPATH' ) || exit;

/**
 * Muestra y guarda el precio base en USD.
 */
final class Precios_Al_Dia_Product_Fields {

	const FIELD = 'precios_al_dia_usd_price';

	/**
	 * Engancha los campos en la edición de productos.
	 */
	public static function register_hooks() {
		add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'render_simple_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_simple_field' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'render_variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation_field' ), 10, 2 );
	}

	/**
	 * Texto de ayuda del campo.
	 *
	 * @return string
	 */
	private static function help_text() {
		return __( 'If you fill it in, the plugin calculates the regular price in pesos with the selected rate, margin and rounding. Empty = this product is not updated.', 'piezalabs-usd-peso-price-updates' );
	}

	/**
	 * Campo en la pestaña General de productos simples.
	 */
	public static function render_simple_field() {
		global $product_object;
		$value = ( $product_object instanceof WC_Product ) ? (string) $product_object->get_meta( Precios_Al_Dia_Updater::META_KEY, true, 'edit' ) : '';

		echo '<div class="hide_if_external hide_if_grouped">';
		woocommerce_wp_text_input(
			array(
				'id'          => self::FIELD,
				'name'        => self::FIELD,
				'value'       => $value,
				'label'       => __( 'USD base price', 'piezalabs-usd-peso-price-updates' ),
				'placeholder' => __( 'e.g. 19.99', 'piezalabs-usd-peso-price-updates' ),
				'desc_tip'    => true,
				'description' => self::help_text(),
				'type'        => 'text',
				'data_type'   => '',
			)
		);
		echo '</div>';
	}

	/**
	 * Campo en cada variación.
	 *
	 * @param int     $loop           Índice de la variación en el formulario.
	 * @param array   $variation_data Datos de la variación.
	 * @param WP_Post $variation      Publicación de la variación.
	 */
	public static function render_variation_field( $loop, $variation_data, $variation ) {
		$value = (string) get_post_meta( $variation->ID, Precios_Al_Dia_Updater::META_KEY, true );
		woocommerce_wp_text_input(
			array(
				'id'            => self::FIELD . '_' . $loop,
				'name'          => self::FIELD . '[' . $loop . ']',
				'value'         => $value,
				'label'         => __( 'USD base price', 'piezalabs-usd-peso-price-updates' ),
				'placeholder'   => __( 'e.g. 19.99', 'piezalabs-usd-peso-price-updates' ),
				'desc_tip'      => true,
				'description'   => self::help_text(),
				'wrapper_class' => 'form-row form-row-full',
				'type'          => 'text',
				'data_type'     => '',
			)
		);
	}

	/**
	 * Guarda el campo de un producto simple (formulario de edición de producto).
	 *
	 * @param WC_Product $product Producto que WooCommerce está guardando.
	 */
	public static function save_simple_field( $product ) {
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $product->get_id() ) || ! isset( $_POST[ self::FIELD ] ) || ! is_scalar( $_POST[ self::FIELD ] ) ) {
			return;
		}
		$raw = sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		self::store( $product, $raw );
	}

	/**
	 * Guarda el campo de una variación (guardado por AJAX o junto con el producto).
	 *
	 * @param int $variation_id ID de la variación.
	 * @param int $loop         Índice de la variación en el formulario.
	 */
	public static function save_variation_field( $variation_id, $loop ) {
		$ajax_ok = isset( $_POST['security'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['security'] ) ), 'save-variations' );
		$form_ok = isset( $_POST['woocommerce_meta_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' );
		if ( ! $ajax_ok && ! $form_ok ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $variation_id ) || ! isset( $_POST[ self::FIELD ] ) || ! is_array( $_POST[ self::FIELD ] ) ) {
			return;
		}
		$values = wp_unslash( $_POST[ self::FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Se sanea abajo, valor por valor.
		if ( ! isset( $values[ $loop ] ) || ! is_scalar( $values[ $loop ] ) ) {
			return;
		}
		$raw       = sanitize_text_field( (string) $values[ $loop ] );
		$variation = wc_get_product( $variation_id );
		if ( $variation ) {
			self::store( $variation, $raw );
			$variation->save_meta_data();
		}
	}

	/**
	 * Valida y guarda el valor en la meta del producto. Vacío = se borra; inválido = se conserva el anterior y se avisa.
	 *
	 * @param WC_Product $product Producto o variación.
	 * @param string     $raw     Valor ingresado (ya saneado como texto).
	 */
	private static function store( $product, $raw ) {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			$product->delete_meta_data( Precios_Al_Dia_Updater::META_KEY );
			return;
		}
		$normalized = Precios_Al_Dia_Calculator::normalize_usd_input( $raw );
		if ( null === $normalized ) {
			if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
				WC_Admin_Meta_Boxes::add_error(
					sprintf(
						/* translators: %s: valor ingresado. */
						__( 'Invalid USD base price ("%s"): use a number greater than 0 with up to 4 decimals, for example 19.99. The previous value was kept.', 'piezalabs-usd-peso-price-updates' ),
						$raw
					)
				);
			}
			return;
		}
		$product->update_meta_data( Precios_Al_Dia_Updater::META_KEY, $normalized );
	}
}
