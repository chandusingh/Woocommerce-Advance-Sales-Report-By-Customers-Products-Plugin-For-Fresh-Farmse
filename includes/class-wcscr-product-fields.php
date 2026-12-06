<?php
defined( 'ABSPATH' ) || exit;

/**
 * Adds optional "Stock units per item" + "Stock unit" fields to simple products and
 * to each variation, so reports can show how much of the shared/main stock was used.
 * Leave them empty to let the plugin auto-detect from the variation name (500g, 1kg...).
 */
class WCSCR_Product_Fields {

	public static function init() {
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'simple_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_simple' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 10, 2 );
	}

	public static function simple_fields() {
		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'                => WCSCR_Stock_Units::META_MULTIPLIER,
				'label'             => 'Report: stock units per item',
				'desc_tip'          => true,
				'description'       => 'Used by Sales Reports. How much main stock one item uses, e.g. 0.5 for a 500 g pack when stock is kept in kg. Leave empty to auto-detect.',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => WCSCR_Stock_Units::META_UNIT,
				'label'       => 'Report: stock unit',
				'placeholder' => 'kg, L, pcs…',
				'desc_tip'    => true,
				'description' => 'Unit label shown in reports.',
			)
		);
		echo '</div>';
	}

	public static function save_simple( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product save nonce.
		if ( isset( $_POST[ WCSCR_Stock_Units::META_MULTIPLIER ] ) ) {
			$product->update_meta_data( WCSCR_Stock_Units::META_MULTIPLIER, self::clean_num( wp_unslash( $_POST[ WCSCR_Stock_Units::META_MULTIPLIER ] ) ) );
		}
		if ( isset( $_POST[ WCSCR_Stock_Units::META_UNIT ] ) ) {
			$product->update_meta_data( WCSCR_Stock_Units::META_UNIT, sanitize_text_field( wp_unslash( $_POST[ WCSCR_Stock_Units::META_UNIT ] ) ) );
		}
		// phpcs:enable
	}

	public static function variation_fields( $loop, $variation_data, $variation ) {
		$mult = get_post_meta( $variation->ID, WCSCR_Stock_Units::META_MULTIPLIER, true );
		$unit = get_post_meta( $variation->ID, WCSCR_Stock_Units::META_UNIT, true );
		$auto = '';
		$name = wc_get_formatted_variation( wc_get_product( $variation->ID ), true, false );
		$p    = WCSCR_Stock_Units::parse( wp_strip_all_tags( (string) $name ) );
		if ( $p ) {
			$auto = 'Auto-detected: ' . WCSCR_Stock_Units::num( $p[0] ) . ' ' . $p[1];
		}

		woocommerce_wp_text_input(
			array(
				'id'                => WCSCR_Stock_Units::META_MULTIPLIER . "[{$loop}]",
				'name'              => WCSCR_Stock_Units::META_MULTIPLIER . "[{$loop}]",
				'value'             => $mult,
				'label'             => 'Report: stock units per item',
				'placeholder'       => $auto ? $auto : 'e.g. 0.5',
				'desc_tip'          => true,
				'description'       => 'How much main stock one of this variation uses (e.g. 0.5 for 500 g when stock is in kg). Leave empty to auto-detect from the variation name.',
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'wrapper_class'     => 'form-row form-row-first',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'            => WCSCR_Stock_Units::META_UNIT . "[{$loop}]",
				'name'          => WCSCR_Stock_Units::META_UNIT . "[{$loop}]",
				'value'         => $unit,
				'label'         => 'Report: stock unit',
				'placeholder'   => 'kg, L, pcs…',
				'wrapper_class' => 'form-row form-row-last',
			)
		);
	}

	public static function save_variation( $variation_id, $i ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the variation save nonce.
		if ( isset( $_POST[ WCSCR_Stock_Units::META_MULTIPLIER ][ $i ] ) ) {
			update_post_meta( $variation_id, WCSCR_Stock_Units::META_MULTIPLIER, self::clean_num( wp_unslash( $_POST[ WCSCR_Stock_Units::META_MULTIPLIER ][ $i ] ) ) );
		}
		if ( isset( $_POST[ WCSCR_Stock_Units::META_UNIT ][ $i ] ) ) {
			update_post_meta( $variation_id, WCSCR_Stock_Units::META_UNIT, sanitize_text_field( wp_unslash( $_POST[ WCSCR_Stock_Units::META_UNIT ][ $i ] ) ) );
		}
		// phpcs:enable
	}

	private static function clean_num( $v ) {
		$v = trim( (string) $v );
		return ( '' !== $v && is_numeric( $v ) && (float) $v > 0 ) ? (string) (float) $v : '';
	}
}
