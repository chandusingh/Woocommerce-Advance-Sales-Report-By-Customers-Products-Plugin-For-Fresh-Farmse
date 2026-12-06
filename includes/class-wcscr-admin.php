<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin screen: WooCommerce → Sales Reports.
 */
class WCSCR_Admin {

	const SLUG = 'wcscr';
	const CAP  = 'manage_woocommerce';

	public static function tabs() {
		return array(
			'customers'         => 'Customers',
			'product_customers' => 'Product → Customers',
			'product_sales'     => 'Product Sales',
			'order_lines'       => 'Order Details',
			'settings'          => 'Settings',
			'about'             => 'About',
		);
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_export' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Advance Sales Report', 'Advance Sales Report', self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( empty( $_GET['page'] ) || self::SLUG !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'wcscr-admin', WCSCR_URL . 'assets/admin.css', array(), WCSCR_VERSION );
		wp_enqueue_script( 'wcscr-admin', WCSCR_URL . 'assets/admin.js', array( 'jquery', 'wc-enhanced-select' ), WCSCR_VERSION, true );
	}

	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'customers'; // phpcs:ignore WordPress.Security.NonceVerification
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'customers';
	}

	private static function build( $tab, array $req ) {
		$f = WCSCR_Reports::filters_from_request( $req );
		switch ( $tab ) {
			case 'product_customers':
				$r = WCSCR_Reports::product_customers( $f );
				break;
			case 'product_sales':
				$r = WCSCR_Reports::product_sales( $f );
				break;
			case 'order_lines':
				$r = WCSCR_Reports::order_lines( $f );
				break;
			default:
				$r = WCSCR_Reports::customers( $f );
		}
		return array( $f, $r );
	}

	/* ------------------------------ Export ------------------------------ */

	public static function maybe_export() {
		if ( empty( $_GET['page'] ) || self::SLUG !== $_GET['page'] || empty( $_GET['wcscr_export'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'You are not allowed to export reports.' );
		}
		check_admin_referer( 'wcscr_report' );

		$tab = self::current_tab();
		if ( in_array( $tab, array( 'settings', 'about' ), true ) ) {
			return;
		}
		$format    = 'xlsx' === $_GET['wcscr_export'] ? 'xlsx' : 'csv';
		list( $f, $report ) = self::build( $tab, wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in filters_from_request().
		$title = self::tabs()[ $tab ] . ' report';
		$title = str_replace( '→', 'to', $title );
		WCSCR_Exporter::send( $report, $format, $title, $f['range']['label'] );
	}

	/* ----------------------------- Settings ----------------------------- */

	public static function maybe_save_settings() {
		if ( empty( $_POST['wcscr_save_settings'] ) ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'wcscr_settings' );
		WCSCR_Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in save().
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&tab=settings&saved=1' ) );
		exit;
	}

	/* ------------------------------ Render ------------------------------ */

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab = self::current_tab();
		echo '<div class="wrap wcscr-wrap">';
		echo '<h1 class="wcscr-title">Advance Sales Report <span>by Customers &amp; Products</span></h1>';

		echo '<nav class="nav-tab-wrapper wcscr-tabs">';
		foreach ( self::tabs() as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab %s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $key ) ),
				$key === $tab ? 'nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'settings' === $tab ) {
			self::render_settings();
		} elseif ( 'about' === $tab ) {
			self::render_about();
		} else {
			self::render_report( $tab );
		}

		self::render_footer();
		echo '</div>';
	}

	private static function render_report( $tab ) {
		$req = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- read-only filters, sanitized in filters_from_request().
		list( $f, $report ) = self::build( $tab, $req );

		self::render_filters( $tab, $f, $req );

		if ( ! empty( $report['notice'] ) ) {
			echo '<div class="wcscr-empty">' . esc_html( $report['notice'] ) . '</div>';
			return;
		}

		echo '<p class="wcscr-period">Period: <strong>' . esc_html( $f['range']['label'] ) . '</strong> · Date based on: ' . esc_html( self::basis_label( $f['basis'] ) ) . ' · Statuses: ' . esc_html( implode( ', ', array_map( 'wc_get_order_status_name', $f['statuses'] ) ) ) . '</p>';

		if ( $report['summary'] ) {
			echo '<div class="wcscr-cards">';
			foreach ( $report['summary'] as $label => $val ) {
				echo '<div class="wcscr-card"><span>' . esc_html( $label ) . '</span><strong>' . wp_kses_post( self::cell( $val[0], $val[1] ) ) . '</strong></div>';
			}
			echo '</div>';
		}

		$rows = $report['rows'];
		if ( ! $rows ) {
			echo '<div class="wcscr-empty">No orders found for these filters.</div>';
			return;
		}

		$per   = (int) WCSCR_Settings::get( 'per_page' );
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$paged = isset( $req['paged'] ) ? max( 1, min( $pages, absint( $req['paged'] ) ) ) : 1;
		$slice = array_slice( $rows, ( $paged - 1 ) * $per, $per );

		echo '<div class="wcscr-table-wrap"><table class="widefat striped wcscr-table"><thead><tr>';
		foreach ( $report['columns'] as $key => $c ) {
			echo '<th class="col-' . esc_attr( $key ) . ' type-' . esc_attr( $c[1] ) . '">' . esc_html( $c[0] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $slice as $r ) {
			echo '<tr>';
			foreach ( $report['columns'] as $key => $c ) {
				echo '<td class="col-' . esc_attr( $key ) . ' type-' . esc_attr( $c[1] ) . '">' . wp_kses_post( self::cell( $r[ $key ] ?? '', $c[1], $key ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		if ( $pages > 1 ) {
			$args = $req;
			unset( $args['wcscr_export'], $args['_wpnonce'], $args['_wp_http_referer'] );
			echo '<div class="wcscr-pager">Showing ' . esc_html( ( ( $paged - 1 ) * $per + 1 ) . '–' . min( $total, $paged * $per ) . ' of ' . $total ) . ' rows (exports include all rows) ';
			for ( $p = 1; $p <= $pages; $p++ ) {
				if ( $pages > 12 && $p > 2 && $p < $pages - 1 && abs( $p - $paged ) > 2 ) {
					if ( 3 === $p || $pages - 2 === $p ) {
						echo '<span class="dots">…</span>';
					}
					continue;
				}
				$args['paged'] = $p;
				printf(
					'<a class="button %s" href="%s">%d</a>',
					$p === $paged ? 'button-primary' : '',
					esc_url( add_query_arg( array_map( fn( $v ) => is_array( $v ) ? array_map( 'rawurlencode', $v ) : rawurlencode( (string) $v ), $args ), admin_url( 'admin.php' ) ) ),
					(int) $p
				);
			}
			echo '</div>';
		} else {
			echo '<p class="wcscr-count">' . esc_html( $total ) . ' rows</p>';
		}
	}

	private static function cell( $v, $type, $key = '' ) {
		if ( '' === $v || null === $v ) {
			return '<span class="na">—</span>';
		}
		switch ( $type ) {
			case 'money':
				return wc_price( $v );
			case 'number':
				return esc_html( WCSCR_Stock_Units::num( $v ) . ( '% of sales' === $key ? '%' : '' ) );
			case 'int':
				return esc_html( (string) $v );
			default:
				if ( 'email' === $key && is_email( $v ) ) {
					return '<a href="mailto:' . esc_attr( $v ) . '">' . esc_html( $v ) . '</a>';
				}
				if ( 'phone' === $key ) {
					return '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $v ) ) . '">' . esc_html( $v ) . '</a>';
				}
				return esc_html( (string) $v );
		}
	}

	private static function basis_label( $b ) {
		$labels = array(
			'date_created'   => 'Order date',
			'date_paid'      => 'Paid date',
			'date_completed' => 'Completed date',
		);
		return $labels[ $b ] ?? $b;
	}

	private static function render_filters( $tab, array $f, array $req ) {
		$range  = $f['range']['preset'];
		$now_y  = (int) wp_date( 'Y' );
		$sel_m  = isset( $req['month'] ) ? absint( $req['month'] ) : (int) wp_date( 'n' );
		$sel_y  = isset( $req['year'] ) ? absint( $req['year'] ) : $now_y;
		$from   = isset( $req['from'] ) ? sanitize_text_field( $req['from'] ) : '';
		$to     = isset( $req['to'] ) ? sanitize_text_field( $req['to'] ) : '';
		$search = $f['search'];
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wcscr-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php wp_nonce_field( 'wcscr_report', '_wpnonce', false ); ?>

			<div class="wcscr-row">
				<label class="wcscr-field">
					<span>Date range</span>
					<select name="range" id="wcscr-range">
						<?php foreach ( WCSCR_Date_Range::presets() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $range, $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="wcscr-field wcscr-dep" data-show="month">
					<span>Month</span>
					<select name="month">
						<?php for ( $m = 1; $m <= 12; $m++ ) : ?>
							<option value="<?php echo (int) $m; ?>" <?php selected( $sel_m, $m ); ?>><?php echo esc_html( date_i18n( 'F', mktime( 0, 0, 0, $m, 1 ) ) ); ?></option>
						<?php endfor; ?>
					</select>
				</label>

				<label class="wcscr-field wcscr-dep" data-show="month year">
					<span>Year</span>
					<select name="year">
						<?php for ( $y = $now_y; $y >= $now_y - 10; $y-- ) : ?>
							<option value="<?php echo (int) $y; ?>" <?php selected( $sel_y, $y ); ?>><?php echo (int) $y; ?></option>
						<?php endfor; ?>
					</select>
				</label>

				<label class="wcscr-field wcscr-dep" data-show="custom">
					<span>From</span>
					<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>">
				</label>
				<label class="wcscr-field wcscr-dep" data-show="custom">
					<span>To</span>
					<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>">
				</label>

				<label class="wcscr-field">
					<span>Date based on</span>
					<select name="basis">
						<?php foreach ( array( 'date_created', 'date_paid', 'date_completed' ) as $b ) : ?>
							<option value="<?php echo esc_attr( $b ); ?>" <?php selected( $f['basis'], $b ); ?>><?php echo esc_html( self::basis_label( $b ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="wcscr-field wcscr-wide">
					<span>Order statuses</span>
					<select name="statuses[]" multiple class="wc-enhanced-select" data-placeholder="Order statuses">
						<?php foreach ( wc_get_order_statuses() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( in_array( $k, $f['statuses'], true ) ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>

			<div class="wcscr-row">
				<?php if ( 'customers' !== $tab ) : ?>
					<label class="wcscr-field wcscr-wide">
						<span>Products / variations<?php echo 'product_customers' === $tab ? ' <em>(required)</em>' : ''; ?></span>
						<select class="wc-product-search" multiple name="products[]" data-placeholder="Search product name or SKU…" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
							<?php
							foreach ( $f['products'] as $pid ) {
								$p = wc_get_product( $pid );
								if ( $p ) {
									echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( wp_strip_all_tags( $p->get_formatted_name() ) ) . '</option>';
								}
							}
							?>
						</select>
					</label>
					<label class="wcscr-field">
						<span>Categories</span>
						<select name="cats[]" multiple class="wc-enhanced-select" data-placeholder="Any category">
							<?php
							$terms = get_terms(
								array(
									'taxonomy'   => 'product_cat',
									'hide_empty' => false,
								)
							);
							if ( ! is_wp_error( $terms ) ) {
								foreach ( $terms as $t ) {
									echo '<option value="' . (int) $t->term_id . '" ' . selected( in_array( (int) $t->term_id, $f['categories'], true ), true, false ) . '>' . esc_html( $t->name ) . '</option>';
								}
							}
							?>
						</select>
					</label>
				<?php endif; ?>

				<?php if ( 'product_customers' === $tab ) : ?>
					<label class="wcscr-field">
						<span>Show</span>
						<select name="group">
							<option value="customer" <?php selected( $f['group'], 'customer' ); ?>>One row per customer</option>
							<option value="customer_product" <?php selected( $f['group'], 'customer_product' ); ?>>One row per customer + product</option>
						</select>
					</label>
				<?php endif; ?>

				<?php if ( 'product_sales' === $tab ) : ?>
					<label class="wcscr-field">
						<span>Show</span>
						<select name="view">
							<option value="variation" <?php selected( $f['view'], 'variation' ); ?>>Each variation separately</option>
							<option value="parent" <?php selected( $f['view'], 'parent' ); ?>>Parent product (variations combined)</option>
						</select>
					</label>
				<?php endif; ?>

				<label class="wcscr-field">
					<span>Search</span>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php echo 'product_sales' === $tab ? 'Product / SKU' : 'Name, phone, email, city, PIN'; ?>">
				</label>

				<?php if ( in_array( $tab, array( 'customers', 'product_customers' ), true ) ) : ?>
					<label class="wcscr-field wcscr-narrow">
						<span>Min. orders</span>
						<input type="number" min="0" name="min_orders" value="<?php echo $f['min_orders'] ? (int) $f['min_orders'] : ''; ?>" placeholder="Any">
					</label>
				<?php endif; ?>

				<label class="wcscr-field">
					<span>Sort by</span>
					<select name="orderby">
						<?php foreach ( self::sort_options( $tab ) as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['orderby'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<?php if ( in_array( $tab, array( 'customers', 'product_customers' ), true ) ) : ?>
					<label class="wcscr-check" title="Adds lifetime orders, spend, first order ever and last order ever for each customer. Slower on big lists.">
						<input type="checkbox" name="lifetime" value="1" <?php checked( $f['lifetime'] ); ?>> Include lifetime first/last order
					</label>
				<?php endif; ?>
			</div>

			<div class="wcscr-actions">
				<button type="submit" class="button button-primary">View report</button>
				<button type="submit" class="button" name="wcscr_export" value="csv"><span class="dashicons dashicons-media-spreadsheet"></span> Export CSV</button>
				<button type="submit" class="button" name="wcscr_export" value="xlsx"><span class="dashicons dashicons-media-spreadsheet"></span> Export Excel</button>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab ) ); ?>">Reset</a>
			</div>
		</form>
		<?php
	}

	private static function sort_options( $tab ) {
		switch ( $tab ) {
			case 'customers':
				return array(
					'spend'  => 'Total spend (high → low)',
					'orders' => 'Number of orders',
					'qty'    => 'Items qty',
					'last'   => 'Last order (newest)',
					'first'  => 'First order (oldest)',
					'name'   => 'Name (A → Z)',
				);
			case 'product_customers':
				return array(
					'qty'    => 'Qty bought (high → low)',
					'amount' => 'Amount',
					'orders' => 'Number of orders',
					'last'   => 'Last purchase (newest)',
					'first'  => 'First purchase (oldest)',
					'name'   => 'Name (A → Z)',
				);
			case 'product_sales':
				return array(
					'qty'       => 'Qty sold (high → low)',
					'amount'    => 'Net sales',
					'orders'    => 'Orders',
					'customers' => 'Customers',
					'product'   => 'Product name (A → Z)',
				);
			default:
				return array(
					'date_desc' => 'Newest first',
					'date_asc'  => 'Oldest first',
					'amount'    => 'Line amount',
					'qty'       => 'Qty',
				);
		}
	}

	private static function render_settings() {
		$s = WCSCR_Settings::get();
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>';
		}
		?>
		<form method="post" class="wcscr-settings">
			<?php wp_nonce_field( 'wcscr_settings' ); ?>
			<table class="form-table">
				<tr>
					<th>Default order statuses</th>
					<td>
						<?php foreach ( wc_get_order_statuses() as $k => $label ) : ?>
							<label class="wcscr-inline"><input type="checkbox" name="statuses[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $s['statuses'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<p class="description">Orders with these statuses count as sales by default. You can still change them on each report.</p>
					</td>
				</tr>
				<tr>
					<th>Default date basis</th>
					<td>
						<select name="date_basis">
							<?php foreach ( array( 'date_created', 'date_paid', 'date_completed' ) as $b ) : ?>
								<option value="<?php echo esc_attr( $b ); ?>" <?php selected( $s['date_basis'], $b ); ?>><?php echo esc_html( self::basis_label( $b ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th>Amounts</th>
					<td>
						<label><input type="checkbox" name="include_tax" value="1" <?php checked( 'yes', $s['include_tax'] ); ?>> Include tax in product / line amounts</label><br>
						<label><input type="checkbox" name="deduct_refund" value="1" <?php checked( 'yes', $s['deduct_refund'] ); ?>> Deduct refunded qty and amounts</label>
						<p class="description">Customer "Total spend" is always the order total (incl. shipping &amp; tax), minus refunds when the second option is on.</p>
					</td>
				</tr>
				<tr>
					<th>Stock units</th>
					<td>
						<label><input type="checkbox" name="auto_units" value="1" <?php checked( 'yes', $s['auto_units'] ); ?>> Auto-detect stock units from variation names (500g → 0.5 kg, 250 ml → 0.25 L, 1 dozen → 12 pcs)</label>
						<p class="description">For shared/attribute-based stock (for example a "WooCommerce Attribute Stock" setup where variations reduce one main stock), reports show how much main stock was used. You can set an exact value on any product or variation under <em>Inventory → Report: stock units per item</em>; that always wins over auto-detection.</p>
					</td>
				</tr>
				<tr>
					<th>Rows per page</th>
					<td><input type="number" name="per_page" min="10" max="1000" value="<?php echo (int) $s['per_page']; ?>"> <span class="description">On screen only. Exports always include every row.</span></td>
				</tr>
			</table>
			<p><button class="button button-primary" name="wcscr_save_settings" value="1">Save settings</button></p>
		</form>
		<?php
	}

	private static function render_about() {
		?>
		<div class="wcscr-about">
			<h2>WooCommerce Advance Sales Report By Customers &amp; Products</h2>
			<p>Built for <strong>Fresh Farmse</strong>. Version <?php echo esc_html( WCSCR_VERSION ); ?>.</p>
			<ul>
				<li><strong>Customers</strong> – everyone who ordered in a period with name, phone, email, address, number of orders, total spend, items, first &amp; last order date and order numbers.</li>
				<li><strong>Product → Customers</strong> – pick products (e.g. Strawberry, Jaggery) and get the list of customers who bought them, with qty, amount, first and last purchase.</li>
				<li><strong>Product Sales</strong> – qty sold, stock units used, net sales, orders and customers per product or variation.</li>
				<li><strong>Order Details</strong> – one row per order line with customer details, product, variation, qty and amounts.</li>
			</ul>
			<?php self::credits_block(); ?>
		</div>
		<?php
	}

	private static function credits_block() {
		?>
		<div class="wcscr-credits">
			<h3>Designed &amp; developed by</h3>
			<p><strong>Asha Webtech IT Solution Private Limited</strong><br>
			Chandrabhan Singh Dhakad<br>
			<a href="https://ashawebtechitsolutions.com/" target="_blank" rel="noopener">ashawebtechitsolutions.com</a><br>
			<a href="mailto:info@chandrabhansingh.in">info@chandrabhansingh.in</a><br>
			<a href="tel:+917024315567">+91 70243 15567</a> · <a href="tel:+919755121478">+91 97551 21478</a><br>
			Office No. 69, Ratan Colony, New Jail Road, Huzur, Bhopal – 462038, India</p>
		</div>
		<?php
	}

	private static function render_footer() {
		echo '<p class="wcscr-footer">Designed &amp; developed by <a href="https://ashawebtechitsolutions.com/" target="_blank" rel="noopener">Asha Webtech IT Solution Private Limited</a> · Chandrabhan Singh Dhakad · <a href="mailto:info@chandrabhansingh.in">info@chandrabhansingh.in</a> · +91 70243 15567</p>';
	}
}
