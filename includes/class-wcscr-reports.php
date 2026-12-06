<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds the four reports. Each returns:
 *   [ 'columns' => [ key => [label, type] ], 'rows' => [ [key => value] ], 'summary' => [ label => value ] ]
 * type is one of: text, int, number, money, date.
 *
 * Orders are read with wc_get_orders() in batches, so it works with both classic
 * and HPOS order storage and does not depend on WooCommerce Analytics being synced.
 */
class WCSCR_Reports {

	const BATCH = 200;

	private static $product_cache = array();
	private static $cat_cache     = array();

	/* ------------------------------------------------------------------ */
	/* Filters                                                             */
	/* ------------------------------------------------------------------ */

	public static function filters_from_request( array $req ) {
		$settings = WCSCR_Settings::get();
		$valid    = array_keys( wc_get_order_statuses() );

		$statuses = isset( $req['statuses'] ) ? array_map( 'sanitize_text_field', (array) $req['statuses'] ) : $settings['statuses'];
		$statuses = array_values( array_intersect( $statuses, $valid ) );
		if ( ! $statuses ) {
			$statuses = $settings['statuses'];
		}

		$basis = isset( $req['basis'] ) ? sanitize_key( $req['basis'] ) : $settings['date_basis'];
		if ( ! in_array( $basis, array( 'date_created', 'date_paid', 'date_completed' ), true ) ) {
			$basis = 'date_created';
		}

		return array(
			'range'      => WCSCR_Date_Range::from_request( $req ),
			'statuses'   => $statuses,
			'basis'      => $basis,
			'products'   => isset( $req['products'] ) ? array_filter( array_map( 'absint', (array) $req['products'] ) ) : array(),
			'categories' => isset( $req['cats'] ) ? array_filter( array_map( 'absint', (array) $req['cats'] ) ) : array(),
			'search'     => isset( $req['s'] ) ? sanitize_text_field( wp_unslash( $req['s'] ) ) : '',
			'min_orders' => isset( $req['min_orders'] ) ? absint( $req['min_orders'] ) : 0,
			'orderby'    => isset( $req['orderby'] ) ? sanitize_key( $req['orderby'] ) : '',
			'group'      => ( isset( $req['group'] ) && 'customer_product' === $req['group'] ) ? 'customer_product' : 'customer',
			'view'       => ( isset( $req['view'] ) && 'parent' === $req['view'] ) ? 'parent' : 'variation',
			'lifetime'   => ! empty( $req['lifetime'] ),
			'tax'        => 'yes' === $settings['include_tax'],
			'refunds'    => 'yes' === $settings['deduct_refund'],
		);
	}

	/* ------------------------------------------------------------------ */
	/* 1. Customers report                                                 */
	/* ------------------------------------------------------------------ */

	public static function customers( array $f ) {
		$customers = array();
		$totals    = array(
			'orders'  => 0,
			'revenue' => 0.0,
			'items'   => 0.0,
		);

		self::each_order(
			$f,
			function ( WC_Order $order ) use ( &$customers, &$totals, $f ) {
				$key   = self::customer_key( $order );
				$date  = self::order_date( $order, $f['basis'] );
				$spend = self::order_spend( $order, $f );
				$qty   = 0.0;
				$units = array();

				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					$q    = self::item_qty( $order, $item_id, $item, $f );
					$qty += $q;
					list( $mult, $unit ) = WCSCR_Stock_Units::for_item( $item );
					$units[ $unit ]      = ( $units[ $unit ] ?? 0 ) + $q * $mult;
				}

				if ( ! isset( $customers[ $key ] ) ) {
					$customers[ $key ] = array(
						'orders'  => 0,
						'spend'   => 0.0,
						'qty'     => 0.0,
						'units'   => array(),
						'first'   => null,
						'last'    => null,
						'numbers' => array(),
					);
				}
				$c                    = &$customers[ $key ];
				$c['details']         = self::customer_details( $order ); // Latest order wins (orders come oldest first).
				$c['orders']++;
				$c['spend']          += $spend;
				$c['qty']            += $qty;
				$c['numbers'][]       = $order->get_order_number();
				foreach ( $units as $u => $v ) {
					$c['units'][ $u ] = ( $c['units'][ $u ] ?? 0 ) + $v;
				}
				if ( $date && ( ! $c['first'] || $date < $c['first'] ) ) {
					$c['first'] = $date;
				}
				if ( $date && ( ! $c['last'] || $date > $c['last'] ) ) {
					$c['last'] = $date;
				}
				unset( $c );

				$totals['orders']++;
				$totals['revenue'] += $spend;
				$totals['items']   += $qty;
			}
		);

		$rows = array();
		foreach ( $customers as $key => $c ) {
			if ( $f['min_orders'] && $c['orders'] < $f['min_orders'] ) {
				continue;
			}
			if ( $f['search'] && ! self::matches_search( $c['details'], $f['search'] ) ) {
				continue;
			}
			$row = self::detail_cells( $c['details'] ) + array(
				'orders'      => $c['orders'],
				'qty'         => $c['qty'],
				'stock_units' => WCSCR_Stock_Units::format_map( $c['units'] ),
				'spend'       => round( $c['spend'], 2 ),
				'aov'         => $c['orders'] ? round( $c['spend'] / $c['orders'], 2 ) : 0,
				'first'       => self::fmt_date( $c['first'] ),
				'last'        => self::fmt_date( $c['last'] ),
				'numbers'     => implode( ', ', $c['numbers'] ),
				'_first_ts'   => $c['first'] ? $c['first']->getTimestamp() : 0,
				'_last_ts'    => $c['last'] ? $c['last']->getTimestamp() : 0,
				'_key'        => $key,
			);
			if ( $f['lifetime'] ) {
				$row += self::lifetime_stats( $c['details'] );
			}
			$rows[] = $row;
		}

		$orderby = $f['orderby'] ? $f['orderby'] : 'spend';
		self::sort_rows( $rows, $orderby );

		$columns = self::detail_columns() + array(
			'orders'      => array( 'Orders (period)', 'int' ),
			'qty'         => array( 'Items qty', 'number' ),
			'stock_units' => array( 'Stock units', 'text' ),
			'spend'       => array( 'Total spend', 'money' ),
			'aov'         => array( 'Avg order value', 'money' ),
			'first'       => array( 'First order (period)', 'date' ),
			'last'        => array( 'Last order (period)', 'date' ),
			'numbers'     => array( 'Order numbers', 'text' ),
		);
		if ( $f['lifetime'] ) {
			$columns += array(
				'lt_orders' => array( 'Lifetime orders', 'int' ),
				'lt_spend'  => array( 'Lifetime spend', 'money' ),
				'lt_first'  => array( 'First order ever', 'date' ),
				'lt_last'   => array( 'Last order ever', 'date' ),
			);
		}

		$repeat = 0;
		foreach ( $rows as $r ) {
			if ( $r['orders'] > 1 ) {
				$repeat++;
			}
		}

		return array(
			'columns' => $columns,
			'rows'    => $rows,
			'summary' => array(
				'Customers'        => array( count( $rows ), 'int' ),
				'Repeat customers' => array( $repeat, 'int' ),
				'Orders'           => array( $totals['orders'], 'int' ),
				'Items sold'       => array( $totals['items'], 'number' ),
				'Revenue'          => array( $totals['revenue'], 'money' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* 2. Product -> customers report                                      */
	/* ------------------------------------------------------------------ */

	public static function product_customers( array $f ) {
		$columns = self::detail_columns();
		if ( 'customer_product' === $f['group'] ) {
			$columns += array(
				'product'   => array( 'Product', 'text' ),
				'variation' => array( 'Variation', 'text' ),
				'sku'       => array( 'SKU', 'text' ),
			);
		} else {
			$columns += array( 'product' => array( 'Products bought', 'text' ) );
		}
		$columns += array(
			'orders'      => array( 'Orders', 'int' ),
			'qty'         => array( 'Qty bought', 'number' ),
			'stock_units' => array( 'Stock units', 'text' ),
			'amount'      => array( 'Amount', 'money' ),
			'first'       => array( 'First purchase (period)', 'date' ),
			'last'        => array( 'Last purchase (period)', 'date' ),
			'numbers'     => array( 'Order numbers', 'text' ),
		);
		if ( $f['lifetime'] ) {
			$columns += array(
				'lt_orders' => array( 'Lifetime orders (all products)', 'int' ),
				'lt_spend'  => array( 'Lifetime spend (all products)', 'money' ),
				'lt_first'  => array( 'First order ever', 'date' ),
				'lt_last'   => array( 'Last order ever', 'date' ),
			);
		}

		if ( ! $f['products'] && ! $f['categories'] ) {
			return array(
				'columns' => $columns,
				'rows'    => array(),
				'summary' => array(),
				'notice'  => 'Search and select one or more products (or a category) to see who bought them.',
			);
		}

		$groups   = array();
		$orders   = array();
		$tot_qty  = 0.0;
		$tot_amt  = 0.0;
		$tot_unit = array();

		self::each_order(
			$f,
			function ( WC_Order $order ) use ( &$groups, &$orders, &$tot_qty, &$tot_amt, &$tot_unit, $f ) {
				$ckey    = self::customer_key( $order );
				$date    = self::order_date( $order, $f['basis'] );
				$details = null;

				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! $item instanceof WC_Order_Item_Product || ! self::item_matches( $item, $f ) ) {
						continue;
					}
					$details = $details ? $details : self::customer_details( $order );
					$q       = self::item_qty( $order, $item_id, $item, $f );
					$amt     = self::item_amount( $order, $item_id, $item, $f );
					list( $mult, $unit ) = WCSCR_Stock_Units::for_item( $item );
					$pid     = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
					$gkey    = 'customer_product' === $f['group'] ? $ckey . '|' . $pid : $ckey;

					if ( ! isset( $groups[ $gkey ] ) ) {
						$groups[ $gkey ] = array(
							'ckey'     => $ckey,
							'orders'   => array(),
							'qty'      => 0.0,
							'amount'   => 0.0,
							'units'    => array(),
							'first'    => null,
							'last'     => null,
							'products' => array(),
							'item'     => self::item_product_info( $item ),
						);
					}
					$g                          = &$groups[ $gkey ];
					$g['details']               = $details;
					$g['orders'][ $order->get_id() ] = $order->get_order_number();
					$g['qty']                  += $q;
					$g['amount']               += $amt;
					$g['units'][ $unit ]        = ( $g['units'][ $unit ] ?? 0 ) + $q * $mult;
					$g['products'][ $item->get_name() ] = true;
					if ( $date && ( ! $g['first'] || $date < $g['first'] ) ) {
						$g['first'] = $date;
					}
					if ( $date && ( ! $g['last'] || $date > $g['last'] ) ) {
						$g['last'] = $date;
					}
					unset( $g );

					$orders[ $order->get_id() ] = true;
					$tot_qty                   += $q;
					$tot_amt                   += $amt;
					$tot_unit[ $unit ]          = ( $tot_unit[ $unit ] ?? 0 ) + $q * $mult;
				}
			}
		);

		$rows      = array();
		$customers = array();
		foreach ( $groups as $g ) {
			if ( $f['search'] && ! self::matches_search( $g['details'], $f['search'] ) ) {
				continue;
			}
			if ( $f['min_orders'] && count( $g['orders'] ) < $f['min_orders'] ) {
				continue;
			}
			$row = self::detail_cells( $g['details'] );
			if ( 'customer_product' === $f['group'] ) {
				$row += array(
					'product'   => $g['item']['product'],
					'variation' => $g['item']['variation'],
					'sku'       => $g['item']['sku'],
				);
			} else {
				$row['product'] = implode( ', ', array_keys( $g['products'] ) );
			}
			$row += array(
				'orders'      => count( $g['orders'] ),
				'qty'         => $g['qty'],
				'stock_units' => WCSCR_Stock_Units::format_map( $g['units'] ),
				'amount'      => round( $g['amount'], 2 ),
				'first'       => self::fmt_date( $g['first'] ),
				'last'        => self::fmt_date( $g['last'] ),
				'numbers'     => implode( ', ', $g['orders'] ),
				'_first_ts'   => $g['first'] ? $g['first']->getTimestamp() : 0,
				'_last_ts'    => $g['last'] ? $g['last']->getTimestamp() : 0,
			);
			if ( $f['lifetime'] ) {
				$row += self::lifetime_stats( $g['details'] );
			}
			$rows[]                   = $row;
			$customers[ $g['ckey'] ] = true;
		}

		self::sort_rows( $rows, $f['orderby'] ? $f['orderby'] : 'qty' );

		return array(
			'columns' => $columns,
			'rows'    => $rows,
			'summary' => array(
				'Customers'   => array( count( $customers ), 'int' ),
				'Orders'      => array( count( $orders ), 'int' ),
				'Qty sold'    => array( $tot_qty, 'number' ),
				'Stock units' => array( WCSCR_Stock_Units::format_map( $tot_unit ), 'text' ),
				'Amount'      => array( $tot_amt, 'money' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* 3. Product sales report                                             */
	/* ------------------------------------------------------------------ */

	public static function product_sales( array $f ) {
		$products = array();
		$all_ord  = array();
		$tot      = array(
			'qty'    => 0.0,
			'amount' => 0.0,
		);

		self::each_order(
			$f,
			function ( WC_Order $order ) use ( &$products, &$all_ord, &$tot, $f ) {
				$ckey = self::customer_key( $order );
				$date = self::order_date( $order, $f['basis'] );
				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					if ( ( $f['products'] || $f['categories'] ) && ! self::item_matches( $item, $f ) ) {
						continue;
					}
					$parent_id = (int) $item->get_product_id();
					$var_id    = (int) $item->get_variation_id();
					$key       = ( 'parent' === $f['view'] || ! $var_id ) ? 'p' . $parent_id : 'v' . $var_id;
					if ( ! $parent_id && ! $var_id ) {
						$key = 'n' . md5( $item->get_name() );
					}

					$qty_gross = (float) $item->get_quantity();
					$q         = self::item_qty( $order, $item_id, $item, $f );
					$amt       = self::item_amount( $order, $item_id, $item, $f );
					list( $mult, $unit ) = WCSCR_Stock_Units::for_item( $item );

					if ( ! isset( $products[ $key ] ) ) {
						$info             = self::item_product_info( $item );
						$products[ $key ] = array(
							'product_id'   => $parent_id,
							'variation_id' => 'parent' === $f['view'] ? 0 : $var_id,
							'product'      => $info['product'],
							'variation'    => 'parent' === $f['view'] ? '' : $info['variation'],
							'sku'          => 'parent' === $f['view'] ? $info['parent_sku'] : $info['sku'],
							'type'         => $var_id ? ( 'parent' === $f['view'] ? 'Variable (all variations)' : 'Variation' ) : 'Simple',
							'category'     => self::category_names( $parent_id ),
							'qty_gross'    => 0.0,
							'qty'          => 0.0,
							'units'        => array(),
							'amount'       => 0.0,
							'orders'       => array(),
							'customers'    => array(),
							'first'        => null,
							'last'         => null,
							'stock'        => 'parent' === $f['view'] ? $info['parent_stock'] : $info['stock'],
						);
					}
					$p                          = &$products[ $key ];
					$p['qty_gross']            += $qty_gross;
					$p['qty']                  += $q;
					$p['amount']               += $amt;
					$p['units'][ $unit ]        = ( $p['units'][ $unit ] ?? 0 ) + $q * $mult;
					$p['orders'][ $order->get_id() ] = true;
					$p['customers'][ $ckey ]    = true;
					if ( $date && ( ! $p['first'] || $date < $p['first'] ) ) {
						$p['first'] = $date;
					}
					if ( $date && ( ! $p['last'] || $date > $p['last'] ) ) {
						$p['last'] = $date;
					}
					unset( $p );

					$all_ord[ $order->get_id() ] = true;
					$tot['qty']                 += $q;
					$tot['amount']              += $amt;
				}
			}
		);

		$rows = array();
		foreach ( $products as $p ) {
			$name = $p['product'] . ' ' . $p['variation'] . ' ' . $p['sku'];
			if ( $f['search'] && false === stripos( $name, $f['search'] ) ) {
				continue;
			}
			$rows[] = array(
				'product_id'   => $p['product_id'],
				'variation_id' => $p['variation_id'] ? $p['variation_id'] : '',
				'sku'          => $p['sku'],
				'product'      => $p['product'],
				'variation'    => $p['variation'],
				'type'         => $p['type'],
				'category'     => $p['category'],
				'qty_gross'    => $p['qty_gross'],
				'qty_refunded' => $p['qty_gross'] - $p['qty'],
				'qty'          => $p['qty'],
				'stock_units'  => WCSCR_Stock_Units::format_map( $p['units'] ),
				'orders'       => count( $p['orders'] ),
				'customers'    => count( $p['customers'] ),
				'amount'       => round( $p['amount'], 2 ),
				'avg_price'    => $p['qty'] > 0 ? round( $p['amount'] / $p['qty'], 2 ) : 0,
				'share'        => $tot['amount'] > 0 ? round( $p['amount'] / $tot['amount'] * 100, 2 ) : 0,
				'first'        => self::fmt_date( $p['first'] ),
				'last'         => self::fmt_date( $p['last'] ),
				'stock'        => $p['stock'],
				'_first_ts'    => $p['first'] ? $p['first']->getTimestamp() : 0,
				'_last_ts'     => $p['last'] ? $p['last']->getTimestamp() : 0,
			);
		}

		self::sort_rows( $rows, $f['orderby'] ? $f['orderby'] : 'qty' );

		return array(
			'columns' => array(
				'product_id'   => array( 'Product ID', 'int' ),
				'variation_id' => array( 'Variation ID', 'int' ),
				'sku'          => array( 'SKU', 'text' ),
				'product'      => array( 'Product', 'text' ),
				'variation'    => array( 'Variation', 'text' ),
				'type'         => array( 'Type', 'text' ),
				'category'     => array( 'Category', 'text' ),
				'qty_gross'    => array( 'Qty ordered', 'number' ),
				'qty_refunded' => array( 'Qty refunded', 'number' ),
				'qty'          => array( 'Net qty sold', 'number' ),
				'stock_units'  => array( 'Stock units used', 'text' ),
				'orders'       => array( 'Orders', 'int' ),
				'customers'    => array( 'Customers', 'int' ),
				'amount'       => array( 'Net sales', 'money' ),
				'avg_price'    => array( 'Avg price', 'money' ),
				'share'        => array( '% of sales', 'number' ),
				'first'        => array( 'First sale (period)', 'date' ),
				'last'         => array( 'Last sale (period)', 'date' ),
				'stock'        => array( 'Current stock', 'text' ),
			),
			'rows'    => $rows,
			'summary' => array(
				'Products / variations' => array( count( $rows ), 'int' ),
				'Orders'                => array( count( $all_ord ), 'int' ),
				'Net qty sold'          => array( $tot['qty'], 'number' ),
				'Net sales'             => array( $tot['amount'], 'money' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* 4. Order lines report                                               */
	/* ------------------------------------------------------------------ */

	public static function order_lines( array $f ) {
		$rows   = array();
		$orders = array();
		$tq     = 0.0;
		$ta     = 0.0;

		self::each_order(
			$f,
			function ( WC_Order $order ) use ( &$rows, &$orders, &$tq, &$ta, $f ) {
				$date    = self::order_date( $order, $f['basis'] );
				$details = self::customer_details( $order );
				if ( $f['search'] && ! self::matches_search( $details, $f['search'] ) && false === stripos( (string) $order->get_order_number(), $f['search'] ) ) {
					return;
				}
				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					if ( ( $f['products'] || $f['categories'] ) && ! self::item_matches( $item, $f ) ) {
						continue;
					}
					$info = self::item_product_info( $item );
					$q    = self::item_qty( $order, $item_id, $item, $f );
					$amt  = self::item_amount( $order, $item_id, $item, $f );
					list( $mult, $unit ) = WCSCR_Stock_Units::for_item( $item );

					$rows[] = array(
						'order'       => $order->get_order_number(),
						'date'        => self::fmt_date( $date ),
						'status'      => wc_get_order_status_name( $order->get_status() ),
						'name'        => $details['name'],
						'phone'       => $details['phone'],
						'email'       => $details['email'],
						'address'     => $details['address'],
						'city'        => $details['city'],
						'state'       => $details['state'],
						'postcode'    => $details['postcode'],
						'product'     => $info['product'],
						'variation'   => $info['variation'],
						'sku'         => $info['sku'],
						'qty'         => $q,
						'stock_units' => WCSCR_Stock_Units::num( $q * $mult ) . ' ' . $unit,
						'amount'      => round( $amt, 2 ),
						'order_total' => round( self::order_spend( $order, $f ), 2 ),
						'payment'     => $order->get_payment_method_title(),
						'_date_ts'    => $date ? $date->getTimestamp() : 0,
					);
					$orders[ $order->get_id() ] = true;
					$tq                        += $q;
					$ta                        += $amt;
				}
			}
		);

		self::sort_rows( $rows, $f['orderby'] ? $f['orderby'] : 'date_desc' );

		return array(
			'columns' => array(
				'order'       => array( 'Order #', 'text' ),
				'date'        => array( 'Date', 'date' ),
				'status'      => array( 'Status', 'text' ),
				'name'        => array( 'Customer name', 'text' ),
				'phone'       => array( 'Phone', 'text' ),
				'email'       => array( 'Email', 'text' ),
				'address'     => array( 'Address', 'text' ),
				'city'        => array( 'City', 'text' ),
				'state'       => array( 'State', 'text' ),
				'postcode'    => array( 'PIN / Postcode', 'text' ),
				'product'     => array( 'Product', 'text' ),
				'variation'   => array( 'Variation', 'text' ),
				'sku'         => array( 'SKU', 'text' ),
				'qty'         => array( 'Qty', 'number' ),
				'stock_units' => array( 'Stock units', 'text' ),
				'amount'      => array( 'Line amount', 'money' ),
				'order_total' => array( 'Order total', 'money' ),
				'payment'     => array( 'Payment method', 'text' ),
			),
			'rows'    => $rows,
			'summary' => array(
				'Orders'     => array( count( $orders ), 'int' ),
				'Order lines' => array( count( $rows ), 'int' ),
				'Qty'        => array( $tq, 'number' ),
				'Amount'     => array( $ta, 'money' ),
			),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	private static function each_order( array $f, callable $cb ) {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		$args = array(
			'type'    => 'shop_order',
			'status'  => $f['statuses'],
			'limit'   => self::BATCH,
			'orderby' => 'date',
			'order'   => 'ASC',
			'return'  => 'objects',
		);
		$date = WCSCR_Date_Range::to_query_value( $f['range'] );
		if ( $date ) {
			$args[ $f['basis'] ] = $date;
		}

		$page = 1;
		do {
			$args['page'] = $page;
			$orders       = wc_get_orders( $args );
			foreach ( $orders as $order ) {
				if ( $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ) {
					$cb( $order );
				}
			}
			$count = count( $orders );
			unset( $orders );
			$page++;
			if ( function_exists( 'wp_cache_flush_runtime' ) && 0 === $page % 10 ) {
				wp_cache_flush_runtime();
			}
		} while ( self::BATCH === $count );
	}

	private static function order_date( WC_Order $order, $basis ) {
		$d = null;
		if ( 'date_paid' === $basis ) {
			$d = $order->get_date_paid();
		} elseif ( 'date_completed' === $basis ) {
			$d = $order->get_date_completed();
		}
		if ( ! $d ) {
			$d = $order->get_date_created();
		}
		if ( ! $d ) {
			return null;
		}
		return ( new DateTimeImmutable( '@' . $d->getTimestamp() ) )->setTimezone( wp_timezone() );
	}

	private static function fmt_date( $d ) {
		return $d ? $d->format( 'Y-m-d H:i' ) : '';
	}

	private static function order_spend( WC_Order $order, array $f ) {
		$total = (float) $order->get_total();
		if ( $f['refunds'] ) {
			$total -= (float) $order->get_total_refunded();
		}
		return $total;
	}

	private static function item_qty( WC_Order $order, $item_id, WC_Order_Item_Product $item, array $f ) {
		$q = (float) $item->get_quantity();
		if ( $f['refunds'] ) {
			$q += (float) $order->get_qty_refunded_for_item( $item_id ); // Returned as a negative number.
		}
		return max( 0, $q );
	}

	private static function item_amount( WC_Order $order, $item_id, WC_Order_Item_Product $item, array $f ) {
		$amt = (float) $item->get_total();
		if ( $f['tax'] ) {
			$amt += (float) $item->get_total_tax();
		}
		if ( $f['refunds'] ) {
			$amt -= (float) $order->get_total_refunded_for_item( $item_id );
			if ( $f['tax'] ) {
				foreach ( $order->get_taxes() as $tax ) {
					$amt -= (float) $order->get_tax_refunded_for_item( $item_id, $tax->get_rate_id() );
				}
			}
		}
		return $amt;
	}

	private static function item_matches( WC_Order_Item_Product $item, array $f ) {
		$pid = (int) $item->get_product_id();
		$vid = (int) $item->get_variation_id();
		if ( $f['products'] && ( in_array( $pid, $f['products'], true ) || ( $vid && in_array( $vid, $f['products'], true ) ) ) ) {
			return true;
		}
		if ( $f['categories'] && $pid ) {
			$cats = self::category_ids( $pid );
			if ( array_intersect( $cats, $f['categories'] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function category_ids( $pid ) {
		if ( ! isset( self::$cat_cache[ $pid ] ) ) {
			$terms = get_the_terms( $pid, 'product_cat' );
			$ids   = array();
			$names = array();
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					$ids[]   = (int) $t->term_id;
					$names[] = $t->name;
					foreach ( get_ancestors( $t->term_id, 'product_cat', 'taxonomy' ) as $anc ) {
						$ids[] = (int) $anc; // Selecting a parent category includes its children.
					}
				}
			}
			self::$cat_cache[ $pid ] = array(
				'ids'   => array_values( array_unique( $ids ) ),
				'names' => $names,
			);
		}
		return self::$cat_cache[ $pid ]['ids'];
	}

	private static function category_names( $pid ) {
		if ( ! $pid ) {
			return '';
		}
		self::category_ids( $pid );
		return implode( ', ', self::$cat_cache[ $pid ]['names'] );
	}

	private static function product( $id ) {
		if ( ! $id ) {
			return null;
		}
		if ( ! array_key_exists( $id, self::$product_cache ) ) {
			$p                          = wc_get_product( $id );
			self::$product_cache[ $id ] = $p ? $p : null;
		}
		return self::$product_cache[ $id ];
	}

	private static function stock_text( $p ) {
		if ( ! $p ) {
			return '';
		}
		if ( $p->managing_stock() ) {
			return wc_stock_amount( $p->get_stock_quantity() ) . ( 'parent' === $p->get_manage_stock() ? ' (shared)' : '' );
		}
		return ucfirst( str_replace( 'instock', 'in stock', str_replace( 'outofstock', 'out of stock', $p->get_stock_status() ) ) );
	}

	private static function item_product_info( WC_Order_Item_Product $item ) {
		$parent    = self::product( $item->get_product_id() );
		$variation = $item->get_variation_id() ? self::product( $item->get_variation_id() ) : null;

		$attrs = array();
		foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
			$attrs[] = wp_strip_all_tags( $meta->display_key ) . ': ' . wp_strip_all_tags( (string) $meta->display_value );
		}

		$own = $variation ? $variation : $parent;
		return array(
			'product'      => $parent ? $parent->get_name() : $item->get_name(),
			'variation'    => $item->get_variation_id() ? implode( ', ', $attrs ) : '',
			'sku'          => $own ? $own->get_sku() : '',
			'parent_sku'   => $parent ? $parent->get_sku() : '',
			'stock'        => self::stock_text( $own ),
			'parent_stock' => self::stock_text( $parent ),
		);
	}

	private static function customer_key( WC_Order $order ) {
		$cid = (int) $order->get_customer_id();
		if ( $cid ) {
			return 'u' . $cid;
		}
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( $email ) {
			return 'e' . $email;
		}
		$phone = preg_replace( '/\D/', '', (string) $order->get_billing_phone() );
		if ( $phone ) {
			return 'p' . substr( $phone, -10 );
		}
		return 'o' . $order->get_id();
	}

	private static function customer_details( WC_Order $order ) {
		$countries = WC()->countries;
		$cid       = (int) $order->get_customer_id();

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( '' === $name ) {
			$name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		}
		if ( '' === $name && $cid ) {
			$u    = get_userdata( $cid );
			$name = $u ? $u->display_name : '';
		}

		$phone = (string) $order->get_billing_phone();
		if ( '' === $phone && method_exists( $order, 'get_shipping_phone' ) ) {
			$phone = (string) $order->get_shipping_phone();
		}

		$country = $order->get_billing_country() ? $order->get_billing_country() : $order->get_shipping_country();
		$state   = $order->get_billing_state() ? $order->get_billing_state() : $order->get_shipping_state();
		$states  = $country ? $countries->get_states( $country ) : array();

		$addr = array_filter( array( $order->get_billing_address_1(), $order->get_billing_address_2() ) );
		$city = $order->get_billing_city();
		$pin  = $order->get_billing_postcode();
		if ( ! $addr ) {
			$addr = array_filter( array( $order->get_shipping_address_1(), $order->get_shipping_address_2() ) );
			$city = $city ? $city : $order->get_shipping_city();
			$pin  = $pin ? $pin : $order->get_shipping_postcode();
		}

		$ship = array_filter(
			array(
				trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
				$order->get_shipping_address_1(),
				$order->get_shipping_address_2(),
				$order->get_shipping_city(),
				$order->get_shipping_postcode(),
			)
		);

		return array(
			'customer_id' => $cid,
			'type'        => $cid ? 'Registered' : 'Guest',
			'name'        => $name,
			'company'     => (string) $order->get_billing_company(),
			'phone'       => $phone,
			'email'       => (string) $order->get_billing_email(),
			'address'     => implode( ', ', $addr ),
			'city'        => (string) $city,
			'state'       => ( $state && isset( $states[ $state ] ) ) ? html_entity_decode( $states[ $state ] ) : (string) $state,
			'postcode'    => (string) $pin,
			'country'     => ( $country && isset( $countries->countries[ $country ] ) ) ? html_entity_decode( $countries->countries[ $country ] ) : (string) $country,
			'shipping'    => implode( ', ', $ship ),
		);
	}

	private static function detail_columns() {
		return array(
			'name'        => array( 'Customer name', 'text' ),
			'phone'       => array( 'Phone', 'text' ),
			'email'       => array( 'Email', 'text' ),
			'address'     => array( 'Address', 'text' ),
			'city'        => array( 'City', 'text' ),
			'state'       => array( 'State', 'text' ),
			'postcode'    => array( 'PIN / Postcode', 'text' ),
			'country'     => array( 'Country', 'text' ),
			'company'     => array( 'Company', 'text' ),
			'shipping'    => array( 'Shipping address', 'text' ),
			'type'        => array( 'Customer type', 'text' ),
			'customer_id' => array( 'Customer ID', 'int' ),
		);
	}

	private static function detail_cells( array $d ) {
		$out = array();
		foreach ( array_keys( self::detail_columns() ) as $k ) {
			$out[ $k ] = $d[ $k ] ?? '';
		}
		if ( ! $out['customer_id'] ) {
			$out['customer_id'] = '';
		}
		return $out;
	}

	private static function matches_search( array $d, $s ) {
		$hay = implode( ' ', array( $d['name'], $d['email'], $d['phone'], $d['city'], $d['postcode'], $d['state'], $d['address'] ) );
		return false !== stripos( $hay, $s );
	}

	private static function lifetime_stats( array $d ) {
		$args = array(
			'type'   => 'shop_order',
			'status' => WCSCR_Settings::get( 'statuses' ),
			'return' => 'objects',
			'limit'  => 1,
		);
		if ( $d['customer_id'] ) {
			$args['customer_id'] = $d['customer_id'];
		} elseif ( $d['email'] ) {
			$args['billing_email'] = $d['email'];
		} else {
			return array(
				'lt_orders' => '',
				'lt_spend'  => '',
				'lt_first'  => '',
				'lt_last'   => '',
			);
		}

		$first = wc_get_orders( $args + array( 'orderby' => 'date', 'order' => 'ASC' ) );
		$last  = wc_get_orders( $args + array( 'orderby' => 'date', 'order' => 'DESC' ) );

		$ids        = wc_get_orders( array_merge( $args, array( 'return' => 'ids', 'limit' => -1 ) ) );
		$spend      = 0.0;
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( $o ) {
				$spend += (float) $o->get_total() - (float) $o->get_total_refunded();
			}
		}

		$fd = $first ? $first[0]->get_date_created() : null;
		$ld = $last ? $last[0]->get_date_created() : null;
		return array(
			'lt_orders' => count( $ids ),
			'lt_spend'  => round( $spend, 2 ),
			'lt_first'  => $fd ? wp_date( 'Y-m-d H:i', $fd->getTimestamp() ) : '',
			'lt_last'   => $ld ? wp_date( 'Y-m-d H:i', $ld->getTimestamp() ) : '',
		);
	}

	private static function sort_rows( array &$rows, $orderby ) {
		$map = array(
			'spend'      => array( 'spend', -1 ),
			'amount'     => array( 'amount', -1 ),
			'orders'     => array( 'orders', -1 ),
			'qty'        => array( 'qty', -1 ),
			'last'       => array( '_last_ts', -1 ),
			'first'      => array( '_first_ts', 1 ),
			'name'       => array( 'name', 1 ),
			'product'    => array( 'product', 1 ),
			'customers'  => array( 'customers', -1 ),
			'date_desc'  => array( '_date_ts', -1 ),
			'date_asc'   => array( '_date_ts', 1 ),
		);
		if ( ! isset( $map[ $orderby ] ) ) {
			return;
		}
		list( $key, $dir ) = $map[ $orderby ];
		usort(
			$rows,
			function ( $a, $b ) use ( $key, $dir ) {
				$x = $a[ $key ] ?? '';
				$y = $b[ $key ] ?? '';
				$c = ( is_numeric( $x ) && is_numeric( $y ) ) ? ( $x <=> $y ) : strcasecmp( (string) $x, (string) $y );
				return $c * $dir;
			}
		);
	}
}
