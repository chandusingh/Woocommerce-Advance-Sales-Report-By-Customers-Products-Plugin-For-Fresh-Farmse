<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns the date filter (preset / month / year / custom) into a start and end time
 * in the store's timezone.
 */
class WCSCR_Date_Range {

	public static function presets() {
		return array(
			'today'      => 'Today',
			'yesterday'  => 'Yesterday',
			'last_7'     => 'Last 7 days',
			'last_30'    => 'Last 30 days',
			'this_month' => 'This month',
			'last_month' => 'Last month',
			'last_3m'    => 'Last 3 months',
			'last_6m'    => 'Last 6 months',
			'last_8m'    => 'Last 8 months',
			'last_12m'   => 'Last 12 months',
			'this_year'  => 'This year',
			'last_year'  => 'Last year',
			'month'      => 'Select month & year',
			'year'       => 'Select year',
			'custom'     => 'Custom date range',
			'all'        => 'All time',
		);
	}

	/**
	 * @param array $req Request values.
	 * @return array{start:?DateTimeImmutable,end:?DateTimeImmutable,label:string,preset:string}
	 */
	public static function from_request( array $req ) {
		$tz     = wp_timezone();
		$now    = new DateTimeImmutable( 'now', $tz );
		$today  = $now->setTime( 0, 0, 0 );
		$preset = isset( $req['range'] ) && array_key_exists( $req['range'], self::presets() ) ? $req['range'] : 'this_month';
		$start  = null;
		$end    = null;

		switch ( $preset ) {
			case 'today':
				$start = $today;
				$end   = $today;
				break;
			case 'yesterday':
				$start = $today->modify( '-1 day' );
				$end   = $start;
				break;
			case 'last_7':
				$start = $today->modify( '-6 days' );
				$end   = $today;
				break;
			case 'last_30':
				$start = $today->modify( '-29 days' );
				$end   = $today;
				break;
			case 'this_month':
				$start = $today->modify( 'first day of this month' );
				$end   = $today;
				break;
			case 'last_month':
				$start = $today->modify( 'first day of last month' );
				$end   = $today->modify( 'last day of last month' );
				break;
			case 'last_3m':
			case 'last_6m':
			case 'last_8m':
			case 'last_12m':
				$months = (int) preg_replace( '/\D/', '', $preset );
				$start  = $today->modify( 'first day of this month' )->modify( '-' . ( $months - 1 ) . ' months' );
				$end    = $today;
				break;
			case 'this_year':
				$start = $today->setDate( (int) $today->format( 'Y' ), 1, 1 );
				$end   = $today;
				break;
			case 'last_year':
				$y     = (int) $today->format( 'Y' ) - 1;
				$start = $today->setDate( $y, 1, 1 );
				$end   = $today->setDate( $y, 12, 31 );
				break;
			case 'month':
				$m     = max( 1, min( 12, absint( $req['month'] ?? $today->format( 'n' ) ) ) );
				$y     = self::sane_year( $req['year'] ?? $today->format( 'Y' ) );
				$start = $today->setDate( $y, $m, 1 );
				$end   = $start->modify( 'last day of this month' );
				break;
			case 'year':
				$y     = self::sane_year( $req['year'] ?? $today->format( 'Y' ) );
				$start = $today->setDate( $y, 1, 1 );
				$end   = $today->setDate( $y, 12, 31 );
				break;
			case 'custom':
				$start = self::parse_date( $req['from'] ?? '', $tz );
				$end   = self::parse_date( $req['to'] ?? '', $tz );
				if ( ! $start ) {
					$start = $today->modify( 'first day of this month' );
				}
				if ( ! $end ) {
					$end = $today;
				}
				if ( $end < $start ) {
					list( $start, $end ) = array( $end, $start );
				}
				break;
			case 'all':
				break;
		}

		if ( $end ) {
			$end = $end->setTime( 23, 59, 59 );
		}

		$label = 'All time';
		if ( $start && $end ) {
			$fmt   = get_option( 'date_format', 'd M Y' );
			$label = wp_date( $fmt, $start->getTimestamp() ) . ' – ' . wp_date( $fmt, $end->getTimestamp() );
		}

		return array(
			'start'  => $start,
			'end'    => $end,
			'label'  => $label,
			'preset' => $preset,
		);
	}

	/**
	 * Value for wc_get_orders() date args, as UTC timestamps "start...end".
	 */
	public static function to_query_value( array $range ) {
		if ( empty( $range['start'] ) || empty( $range['end'] ) ) {
			return null;
		}
		return $range['start']->getTimestamp() . '...' . $range['end']->getTimestamp();
	}

	private static function sane_year( $y ) {
		$y = absint( $y );
		return ( $y < 2000 || $y > 2100 ) ? (int) gmdate( 'Y' ) : $y;
	}

	private static function parse_date( $value, $tz ) {
		$value = sanitize_text_field( (string) $value );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $tz );
		return $d ? $d : null;
	}
}
