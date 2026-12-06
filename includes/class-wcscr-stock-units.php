<?php
defined( 'ABSPATH' ) || exit;

/**
 * Works out how much of the main (shared) stock one sold item uses.
 *
 * Example: variation "500 g" of a product whose stock is kept in kg -> 0.5 kg per item.
 *
 * Order of precedence:
 *  1. "Stock units per item" set on the variation (or simple product) by this plugin.
 *  2. The same field on the parent product.
 *  3. Auto-detected from the variation's attribute values / item name (500g, 1 kg, 2 L, 6 pcs, 1 dozen...).
 *  4. Otherwise 1 item = 1 unit.
 */
class WCSCR_Stock_Units {

	const META_MULTIPLIER = '_wcscr_stock_multiplier';
	const META_UNIT       = '_wcscr_stock_unit';

	private static $cache = array();

	/**
	 * @return array{0:float,1:string} [multiplier, unit label]
	 */
	public static function for_item( WC_Order_Item_Product $item ) {
		$product_id   = (int) $item->get_product_id();
		$variation_id = (int) $item->get_variation_id();
		$key          = $product_id . ':' . $variation_id . ':' . md5( $item->get_name() );

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		$result = null;

		foreach ( array_filter( array( $variation_id, $product_id ) ) as $id ) {
			$mult = get_post_meta( $id, self::META_MULTIPLIER, true );
			if ( '' !== $mult && is_numeric( $mult ) && (float) $mult > 0 ) {
				$unit   = (string) get_post_meta( $id, self::META_UNIT, true );
				$result = array( (float) $mult, '' !== $unit ? $unit : 'units' );
				break;
			}
		}

		if ( ! $result && 'yes' === WCSCR_Settings::get( 'auto_units' ) ) {
			$strings = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
				$strings[] = wp_strip_all_tags( (string) $meta->display_value );
			}
			if ( $variation_id ) {
				$strings[] = $item->get_name();
			}
			foreach ( $strings as $s ) {
				$parsed = self::parse( $s );
				if ( $parsed ) {
					$result = $parsed;
					break;
				}
			}
		}

		if ( ! $result ) {
			$result = array( 1.0, 'units' );
		}

		self::$cache[ $key ] = $result;
		return $result;
	}

	/**
	 * Parse "500g", "1.5 Kg", "1/2 kg", "250 ml", "2 Ltr", "6 pcs", "1 dozen".
	 *
	 * @return array{0:float,1:string}|null
	 */
	public static function parse( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( '' === $text ) {
			return null;
		}
		$pattern = '/(\d+\s*\/\s*\d+|\d+(?:[.,]\d+)?)\s*(kilograms?|kilos?|kgs?|grams?|gms?|gm|g|litres?|liters?|ltrs?|ltr|lt|l|ml|pieces?|pcs|pc|nos|dozens?|dz)(?![a-z])/i';
		if ( ! preg_match( $pattern, $text, $m ) ) {
			return null;
		}

		$num = $m[1];
		if ( false !== strpos( $num, '/' ) ) {
			list( $a, $b ) = array_map( 'floatval', explode( '/', str_replace( ' ', '', $num ) ) );
			$qty           = $b > 0 ? $a / $b : 0;
		} else {
			$qty = (float) str_replace( ',', '.', $num );
		}
		if ( $qty <= 0 ) {
			return null;
		}

		$u = $m[2];
		if ( preg_match( '/^(kilograms?|kilos?|kgs?)$/', $u ) ) {
			return array( $qty, 'kg' );
		}
		if ( preg_match( '/^(grams?|gms?|gm|g)$/', $u ) ) {
			return array( $qty / 1000, 'kg' );
		}
		if ( preg_match( '/^(litres?|liters?|ltrs?|ltr|lt|l)$/', $u ) ) {
			return array( $qty, 'L' );
		}
		if ( 'ml' === $u ) {
			return array( $qty / 1000, 'L' );
		}
		if ( preg_match( '/^(dozens?|dz)$/', $u ) ) {
			return array( $qty * 12, 'pcs' );
		}
		return array( $qty, 'pcs' );
	}

	/**
	 * "2.5 kg + 3 pcs" from [unit => qty].
	 */
	public static function format_map( array $map ) {
		$parts = array();
		foreach ( $map as $unit => $qty ) {
			if ( abs( $qty ) < 0.00001 ) {
				continue;
			}
			$parts[] = self::num( $qty ) . ' ' . $unit;
		}
		return $parts ? implode( ' + ', $parts ) : '0';
	}

	public static function num( $n ) {
		$n = round( (float) $n, 3 );
		return ( floor( $n ) == $n ) ? (string) (int) $n : rtrim( rtrim( number_format( $n, 3, '.', '' ), '0' ), '.' ); // phpcs:ignore
	}
}
