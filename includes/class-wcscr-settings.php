<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings (stored in a single option).
 */
class WCSCR_Settings {

	const OPTION = 'wcscr_settings';

	public static function defaults() {
		return array(
			'statuses'      => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
			'date_basis'    => 'date_created',
			'include_tax'   => 'no',
			'deduct_refund' => 'yes',
			'auto_units'    => 'yes',
			'per_page'      => 100,
		);
	}

	public static function get( $key = null ) {
		$saved = get_option( self::OPTION, array() );
		$all   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		if ( null === $key ) {
			return $all;
		}
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function save( array $input ) {
		$valid_statuses = array_keys( wc_get_order_statuses() );
		$statuses       = isset( $input['statuses'] ) ? array_map( 'sanitize_text_field', (array) $input['statuses'] ) : array();
		$statuses       = array_values( array_intersect( $statuses, $valid_statuses ) );

		$data = array(
			'statuses'      => $statuses ? $statuses : self::defaults()['statuses'],
			'date_basis'    => in_array( $input['date_basis'] ?? '', array( 'date_created', 'date_paid', 'date_completed' ), true ) ? $input['date_basis'] : 'date_created',
			'include_tax'   => ! empty( $input['include_tax'] ) ? 'yes' : 'no',
			'deduct_refund' => ! empty( $input['deduct_refund'] ) ? 'yes' : 'no',
			'auto_units'    => ! empty( $input['auto_units'] ) ? 'yes' : 'no',
			'per_page'      => max( 10, min( 1000, absint( $input['per_page'] ?? 100 ) ) ),
		);
		update_option( self::OPTION, $data, false );
	}
}
