<?php
/**
 * Daily, weekly and monthly time reports for invoicing.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the "Time reports" view and its CSV download.
 *
 * Time is grouped by client (organisation), then by project with its actions,
 * then actions without a project, then general time for the client.
 */
final class Time_Reports {

	/**
	 * View key.
	 */
	public const VIEW = 'reports';

	/**
	 * Query argument choosing the period: day, week or month.
	 */
	public const PERIOD_ARG = 'be_period';

	/**
	 * Query argument holding a date inside the period (Y-m-d).
	 */
	public const DATE_ARG = 'be_date';

	/**
	 * Query argument holding the first date of a custom range (Y-m-d).
	 */
	public const START_ARG = 'be_start';

	/**
	 * Query argument holding the last date of a custom range (Y-m-d).
	 */
	public const END_ARG = 'be_end';

	/**
	 * Query argument that lists each entry under its line.
	 */
	public const DETAIL_ARG = 'be_detail';

	/**
	 * Query argument that downloads the report as CSV.
	 */
	public const EXPORT_ARG = 'be_export';

	/**
	 * Filter columns the report accepts in be_f[...].
	 */
	private const FILTERS = array( 'organisation_id', 'user_id', 'billable', 'invoiced' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'maybe_export' ), 5 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Register the bulk "invoiced" operation with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['time_invoiced'] = array( $this, 'mark_invoiced' );

		return $operations;
	}

	/**
	 * Mark the chosen time entries as invoiced or not invoiced (nonce and capability already checked).
	 *
	 * The report posts the ticked entries (be_crm_ids[]) and every entry it shows
	 * (be_crm_all_ids). The button pressed (be_crm_bulk) says which to use and
	 * how: selected-1, selected-0, all-1 or all-0.
	 *
	 * @return string Redirect URL.
	 */
	public function mark_invoiced(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$bulk     = isset( $_POST['be_crm_bulk'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_bulk'] ) ) : '';
		$invoiced = str_ends_with( $bulk, '-1' ) ? 1 : 0;
		$scope    = str_starts_with( $bulk, 'all-' ) ? 'all' : 'selected';
		$return   = isset( $_POST['be_crm_return'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['be_crm_return'] ) ), '' ) : '';

		if ( 'all' === $scope ) {
			$raw = isset( $_POST['be_crm_all_ids'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_POST['be_crm_all_ids'] ) ) ) : array();
		} else {
			$raw = isset( $_POST['be_crm_ids'] ) && is_array( $_POST['be_crm_ids'] ) ? wp_unslash( $_POST['be_crm_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each ID is passed through absint() below.
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $raw ) ) ) );

		if ( empty( $ids ) ) {
			Notices::add( 'error', __( 'Tick the time entries to change first.', 'business-equip-crm' ) );
			return '' !== $return ? $return : self::url();
		}

		$count = self::set_invoiced( $ids, $invoiced );

		Notices::add(
			'success',
			sprintf(
				$invoiced
					/* translators: %s: number of time entries. */
					? _n( '%s time entry marked as invoiced.', '%s time entries marked as invoiced.', $count, 'business-equip-crm' )
					/* translators: %s: number of time entries. */
					: _n( '%s time entry marked as not invoiced.', '%s time entries marked as not invoiced.', $count, 'business-equip-crm' ),
				number_format_i18n( $count )
			)
		);

		return '' !== $return ? $return : self::url();
	}

	/**
	 * Set the invoiced flag on time entries.
	 *
	 * @param int[] $ids      Time entry IDs.
	 * @param int   $invoiced 1 or 0.
	 * @return int Number of entries found.
	 */
	public static function set_invoiced( array $ids, int $invoiced ): int {
		global $wpdb;

		$table        = Schema::table_name( 'time_entries' );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$now          = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; $placeholders holds only %d placeholders.
		$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id IN ( {$placeholders} )", array_merge( array( $table ), $ids ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET invoiced = %d, updated_at = %s WHERE id IN ( {$placeholders} )", array_merge( array( $table, $invoiced, $now ), $ids ) ) );
		// phpcs:enable

		self::sync_invoiced_amounts( $ids );

		return $found;
	}

	/**
	 * Fix the rate and amount of time entries when they are invoiced, and free them again when not.
	 *
	 * An invoiced entry keeps the hourly rate and amount it had when it was first
	 * marked as invoiced, so later rate changes do not alter invoiced work. An entry
	 * that is not invoiced is valued at the current rate.
	 *
	 * @param int[] $ids Time entry IDs, or an empty array for all entries.
	 * @return void
	 */
	public static function sync_invoiced_amounts( array $ids = array() ): void {
		global $wpdb;

		$ids    = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$only   = empty( $ids ) ? '' : ' AND t.id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )';
		$rate   = 'COALESCE( p.hourly_rate, o.hourly_rate )';
		$tables = array(
			Schema::table_name( 'time_entries' ),
			Schema::table_name( 'organisations' ),
			Schema::table_name( 'projects' ),
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom tables; $only holds only %d placeholders and $rate is fixed SQL.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i t
				LEFT JOIN %i o ON o.id = t.organisation_id
				LEFT JOIN %i p ON p.id = t.project_id
				SET t.invoiced_at = %s,
					t.invoiced_rate = {$rate},
					t.invoiced_amount = IF( t.billable = 1 AND {$rate} IS NOT NULL, ROUND( t.minutes / 60 * {$rate}, 2 ), 0 )
				WHERE t.invoiced = 1 AND t.invoiced_at IS NULL{$only}",
				array_merge( $tables, array( current_time( 'mysql', true ) ), $ids )
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i t SET t.invoiced_at = NULL, t.invoiced_rate = NULL, t.invoiced_amount = NULL WHERE t.invoiced = 0 AND t.invoiced_at IS NOT NULL{$only}",
				array_merge( array( $tables[0] ), $ids )
			)
		);
		// phpcs:enable
	}

	/**
	 * Period names.
	 *
	 * @return array<string, string>
	 */
	public static function periods(): array {
		return array(
			'day'   => __( 'Day', 'business-equip-crm' ),
			'week'  => __( 'Week', 'business-equip-crm' ),
			'month' => __( 'Month', 'business-equip-crm' ),
			'range' => __( 'Between dates', 'business-equip-crm' ),
		);
	}

	/**
	 * Quick choices of period, each as report arguments.
	 *
	 * @return array<string, array{label: string, args: array<string, string>}>
	 */
	public static function presets(): array {
		$timezone = wp_timezone();
		$today    = new \DateTimeImmutable( 'today', $timezone );
		$week     = self::period(
			array(
				'period' => 'week',
				'date'   => $today->format( 'Y-m-d' ),
			)
		);
		$year     = (int) $today->format( 'Y' );

		$presets = array(
			'today'      => array( __( 'Today', 'business-equip-crm' ), 'day', $today->format( 'Y-m-d' ) ),
			'yesterday'  => array( __( 'Yesterday', 'business-equip-crm' ), 'day', $today->modify( '-1 day' )->format( 'Y-m-d' ) ),
			'this_week'  => array( __( 'This week', 'business-equip-crm' ), 'week', $today->format( 'Y-m-d' ) ),
			'last_week'  => array( __( 'Last week', 'business-equip-crm' ), 'week', $week['previous']['date'] ),
			'this_month' => array( __( 'This month', 'business-equip-crm' ), 'month', $today->format( 'Y-m-d' ) ),
			'last_month' => array( __( 'Last month', 'business-equip-crm' ), 'month', $today->modify( 'first day of last month' )->format( 'Y-m-d' ) ),
		);

		$choices = array();
		foreach ( $presets as $key => $preset ) {
			$choices[ $key ] = array(
				'label' => $preset[0],
				'args'  => array(
					'period' => $preset[1],
					'date'   => $preset[2],
				),
			);
		}

		foreach (
			array(
				'this_year' => array( __( 'This year', 'business-equip-crm' ), $year ),
				'last_year' => array( __( 'Last year', 'business-equip-crm' ), $year - 1 ),
			) as $key => $preset
		) {
			$choices[ $key ] = array(
				'label' => $preset[0],
				'args'  => array(
					'period' => 'range',
					'start'  => $preset[1] . '-01-01',
					'end'    => $preset[1] . '-12-31',
				),
			);
		}

		return $choices;
	}

	/**
	 * URL of a report.
	 *
	 * @param array<string, mixed> $args Report arguments: period, date, filters, detail.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		$query = array();
		if ( ! empty( $args['period'] ) ) {
			$query[ self::PERIOD_ARG ] = $args['period'];
		}
		if ( 'range' === ( $args['period'] ?? '' ) ) {
			$query[ self::START_ARG ] = $args['start'] ?? '';
			$query[ self::END_ARG ]   = $args['end'] ?? '';
		} elseif ( ! empty( $args['date'] ) ) {
			$query[ self::DATE_ARG ] = $args['date'];
		}
		if ( ! empty( $args['filters'] ) ) {
			$query[ Router::FILTER_ARG ] = $args['filters'];
		}
		if ( ! empty( $args['detail'] ) ) {
			$query[ self::DETAIL_ARG ] = 1;
		}
		if ( ! empty( $args['export'] ) ) {
			$query[ self::EXPORT_ARG ] = 'csv';
		}

		return Router::url( self::VIEW, 0, $query );
	}

	/**
	 * Render the report view.
	 *
	 * @param string|null $output Output from earlier filters.
	 * @param string      $view   View key.
	 * @return string|null
	 */
	public function render( $output, string $view ) {
		if ( self::VIEW !== $view ) {
			return $output;
		}

		$request = self::request();
		$period  = self::period( $request );
		$entries = self::entries( $period['start'], $period['end'], $request['filters'] );

		return View::render(
			'time-report',
			array(
				'request' => $request,
				'period'  => $period,
				'clients' => self::group( $entries ),
				'totals'  => self::totals( $entries ),
			)
		);
	}

	/**
	 * Send the report as a CSV file when asked to.
	 *
	 * @return void
	 */
	public function maybe_export(): void {
		if ( self::VIEW !== Router::current_view() || 'csv' !== Router::query_text( self::EXPORT_ARG ) || ! Shortcode::is_crm_page() ) {
			return;
		}

		if ( ! Plugin::current_user_can_manage() ) {
			wp_die( esc_html__( 'Sorry, you do not have permission to do that.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$request = self::request();
		$period  = self::period( $request );
		$entries = self::entries( $period['start'], $period['end'], $request['filters'] );

		$filename = sprintf( 'time-report-%s-to-%s.csv', $period['start'], $period['end'] );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}

		// UTF-8 byte order mark so Excel reads £ and accented names correctly.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming a download.

		fputcsv(
			$out,
			array(
				__( 'Date', 'business-equip-crm' ),
				__( 'Client', 'business-equip-crm' ),
				__( 'Project', 'business-equip-crm' ),
				__( 'Action', 'business-equip-crm' ),
				__( 'Work done', 'business-equip-crm' ),
				__( 'Recorded for', 'business-equip-crm' ),
				__( 'Time (h:mm)', 'business-equip-crm' ),
				__( 'Hours', 'business-equip-crm' ),
				__( 'Billable', 'business-equip-crm' ),
				__( 'Hourly rate', 'business-equip-crm' ),
				__( 'Amount', 'business-equip-crm' ),
				__( 'Invoiced', 'business-equip-crm' ),
			),
			',',
			'"',
			''
		);

		foreach ( $entries as $entry ) {
			fputcsv(
				$out,
				array_map(
					array( self::class, 'csv_cell' ),
					array(
						$entry['work_date'],
						$entry['organisation_name'],
						$entry['project_name'],
						$entry['action_title'],
						$entry['description'],
						$entry['user_name'],
						Fields::format_duration( (int) $entry['minutes'] ),
						number_format( (int) $entry['minutes'] / 60, 2, '.', '' ),
						$entry['billable'] ? __( 'Yes', 'business-equip-crm' ) : __( 'No', 'business-equip-crm' ),
						null === $entry['rate'] ? '' : number_format( $entry['rate'], 2, '.', '' ),
						number_format( $entry['amount'], 2, '.', '' ),
						$entry['invoiced'] ? __( 'Yes', 'business-equip-crm' ) : __( 'No', 'business-equip-crm' ),
					)
				),
				',',
				'"',
				''
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming a download.
		exit;
	}

	/**
	 * Stop spreadsheet programs treating a cell as a formula.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_cell( $value ): string {
		$value = (string) $value;

		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
	}

	/**
	 * The report options in the current URL.
	 *
	 * @return array{period: string, date: string, start: string, end: string, filters: array<string, string>, detail: bool}
	 */
	public static function request(): array {
		$period = Router::query_text( self::PERIOD_ARG );
		if ( ! array_key_exists( $period, self::periods() ) ) {
			$period = 'week';
		}

		$today = current_time( 'Y-m-d' );
		$date  = self::valid_date( Router::query_text( self::DATE_ARG ) ) ?? $today;
		$start = self::valid_date( Router::query_text( self::START_ARG ) ) ?? substr( $date, 0, 8 ) . '01';
		$end   = self::valid_date( Router::query_text( self::END_ARG ) ) ?? $today;
		if ( $start > $end ) {
			[ $start, $end ] = array( $end, $start );
		}
		if ( 'range' === $period ) {
			// Switching from a range to a day, week or month starts from the range's first day.
			$date = $start;
		}

		$filters = array_intersect_key( Router::current_filters(), array_flip( self::FILTERS ) );
		foreach ( array( 'billable', 'invoiced' ) as $column ) {
			if ( isset( $filters[ $column ] ) && ! in_array( $filters[ $column ], array( '0', '1' ), true ) ) {
				unset( $filters[ $column ] );
			}
		}
		foreach ( array( 'organisation_id', 'user_id' ) as $column ) {
			if ( isset( $filters[ $column ] ) && ! absint( $filters[ $column ] ) ) {
				unset( $filters[ $column ] );
			}
		}

		return array(
			'period'  => $period,
			'date'    => $date,
			'start'   => $start,
			'end'     => $end,
			'filters' => $filters,
			'detail'  => '' !== Router::query_text( self::DETAIL_ARG ),
		);
	}

	/**
	 * A Y-m-d date, or null if the value is not a real date.
	 *
	 * @param string $value Value.
	 * @return string|null
	 */
	private static function valid_date( string $value ): ?string {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );

		return $parsed && $parsed->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * The day, week or month containing a date, or a custom range of dates.
	 *
	 * Previous and next are report arguments for the period before and after,
	 * e.g. array( 'date' => '2026-11-01' ), or start and end for a range.
	 *
	 * @param array<string, mixed> $request period, and date, or start and end for a range.
	 * @return array{period: string, start: string, end: string, label: string, previous: array<string, string>, next: array<string, string>, today: string}
	 */
	public static function period( array $request ): array {
		$period   = (string) ( $request['period'] ?? 'week' );
		$timezone = wp_timezone();
		$day      = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $request['date'] ?? '' ), $timezone );
		if ( ! $day ) {
			$day = new \DateTimeImmutable( 'today', $timezone );
		}

		if ( 'range' === $period ) {
			$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $request['start'] ?? '' ), $timezone );
			$end   = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) ( $request['end'] ?? '' ), $timezone );
			$start = $start ? $start : $day;
			$end   = $end ? $end : $start;
			$days  = (int) $start->diff( $end )->days + 1;

			return array(
				'period'   => 'range',
				'start'    => $start->format( 'Y-m-d' ),
				'end'      => $end->format( 'Y-m-d' ),
				'label'    => sprintf(
					/* translators: 1: first date, 2: last date. */
					__( '%1$s to %2$s', 'business-equip-crm' ),
					wp_date( 'j F Y', $start->getTimestamp(), $timezone ),
					wp_date( 'j F Y', $end->getTimestamp(), $timezone )
				),
				'previous' => array(
					'start' => $start->modify( '-' . $days . ' days' )->format( 'Y-m-d' ),
					'end'   => $start->modify( '-1 day' )->format( 'Y-m-d' ),
				),
				'next'     => array(
					'start' => $end->modify( '+1 day' )->format( 'Y-m-d' ),
					'end'   => $end->modify( '+' . $days . ' days' )->format( 'Y-m-d' ),
				),
				'today'    => current_time( 'Y-m-d' ),
			);
		}

		switch ( $period ) {
			case 'day':
				$start    = $day;
				$end      = $day;
				$previous = $day->modify( '-1 day' );
				$next     = $day->modify( '+1 day' );
				$label    = wp_date( 'l j F Y', $start->getTimestamp(), $timezone );
				break;

			case 'month':
				$start    = $day->modify( 'first day of this month' );
				$end      = $day->modify( 'last day of this month' );
				$previous = $start->modify( '-1 month' );
				$next     = $start->modify( '+1 month' );
				$label    = wp_date( 'F Y', $start->getTimestamp(), $timezone );
				break;

			default:
				$week_starts = (int) get_option( 'start_of_week', 1 );
				$offset      = ( (int) $day->format( 'w' ) - $week_starts + 7 ) % 7;
				$start       = $day->modify( '-' . $offset . ' days' );
				$end         = $start->modify( '+6 days' );
				$previous    = $start->modify( '-7 days' );
				$next        = $start->modify( '+7 days' );
				$label       = sprintf(
					/* translators: 1: first day of the week, 2: last day of the week. */
					__( 'Week of %1$s to %2$s', 'business-equip-crm' ),
					wp_date( 'j F Y', $start->getTimestamp(), $timezone ),
					wp_date( 'j F Y', $end->getTimestamp(), $timezone )
				);
		}

		return array(
			'period'   => $period,
			'start'    => $start->format( 'Y-m-d' ),
			'end'      => $end->format( 'Y-m-d' ),
			'label'    => (string) $label,
			'previous' => array( 'date' => $previous->format( 'Y-m-d' ) ),
			'next'     => array( 'date' => $next->format( 'Y-m-d' ) ),
			'today'    => current_time( 'Y-m-d' ),
		);
	}

	/**
	 * Time entries between two dates with their client, project, action and user names.
	 *
	 * @param string                $start   First date (Y-m-d).
	 * @param string                $end     Last date (Y-m-d).
	 * @param array<string, string> $filters organisation_id, user_id and/or billable.
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries( string $start, string $end, array $filters = array() ): array {
		global $wpdb;

		$sql    = 'SELECT t.*, o.name AS organisation_name, o.hourly_rate AS client_rate, p.name AS project_name, p.hourly_rate AS project_rate, a.title AS action_title, u.display_name AS user_name
			FROM %i t
			LEFT JOIN %i o ON o.id = t.organisation_id
			LEFT JOIN %i p ON p.id = t.project_id
			LEFT JOIN %i a ON a.id = t.action_id
			LEFT JOIN %i u ON u.ID = t.user_id
			WHERE t.work_date BETWEEN %s AND %s';
		$values = array(
			Schema::table_name( 'time_entries' ),
			Schema::table_name( 'organisations' ),
			Schema::table_name( 'projects' ),
			Schema::table_name( 'actions' ),
			$wpdb->users,
			$start,
			$end,
		);

		foreach ( self::FILTERS as $column ) {
			if ( isset( $filters[ $column ] ) && '' !== $filters[ $column ] ) {
				$sql     .= ' AND t.%i = %d';
				$values[] = $column;
				$values[] = (int) $filters[ $column ];
			}
		}

		$sql .= ' ORDER BY o.name ASC, t.organisation_id ASC, t.work_date ASC, t.id ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom tables; $sql holds only placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$row ) {
			$row['minutes']           = (int) $row['minutes'];
			$row['billable']          = (bool) (int) $row['billable'];
			$row['invoiced']          = (bool) (int) $row['invoiced'];
			$row['organisation_name'] = (string) ( $row['organisation_name'] ?? '' );
			$row['project_name']      = (string) ( $row['project_name'] ?? '' );
			$row['action_title']      = (string) ( $row['action_title'] ?? '' );
			$row['user_name']         = (string) ( $row['user_name'] ?? '' );
			if ( $row['invoiced'] && ! empty( $row['invoiced_at'] ) ) {
				// Invoiced work keeps the rate and amount it was invoiced at.
				$row['rate']   = null === $row['invoiced_rate'] ? null : (float) $row['invoiced_rate'];
				$row['amount'] = (float) $row['invoiced_amount'];
			} else {
				$row['rate']   = self::rate( $row );
				$row['amount'] = $row['billable'] && null !== $row['rate'] ? round( $row['minutes'] / 60 * $row['rate'], 2 ) : 0.0;
			}
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Hourly rate for an entry: the project's rate, else the client's rate.
	 *
	 * @param array<string, mixed> $row Entry with project_rate and client_rate.
	 * @return float|null Null when neither has a rate.
	 */
	public static function rate( array $row ): ?float {
		foreach ( array( 'project_rate', 'client_rate' ) as $column ) {
			if ( isset( $row[ $column ] ) && '' !== (string) $row[ $column ] ) {
				return (float) $row[ $column ];
			}
		}

		return null;
	}

	/**
	 * Format an amount of money.
	 *
	 * @param float $amount Amount in GBP.
	 * @return string
	 */
	public static function money( float $amount ): string {
		return '£' . number_format_i18n( $amount, 2 );
	}

	/**
	 * Total, billable and non-billable minutes, and the number of clients and entries.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries.
	 * @return array{minutes: int, billable: int, non_billable: int, amount: float, unpriced: int, invoiced: int, clients: int, entries: int, ids: int[]}
	 */
	public static function totals( array $entries ): array {
		$minutes  = 0;
		$billable = 0;
		$amount   = 0.0;
		$unpriced = 0;
		$invoiced = 0;
		$clients  = array();
		$ids      = array();
		foreach ( $entries as $entry ) {
			$minutes += $entry['minutes'];
			$ids[]    = (int) $entry['id'];
			if ( $entry['invoiced'] ) {
				$invoiced += $entry['minutes'];
			}
			if ( $entry['billable'] ) {
				$billable += $entry['minutes'];
				$amount   += $entry['amount'];
				if ( null === $entry['rate'] ) {
					$unpriced += $entry['minutes'];
				}
			}
			$clients[ (int) $entry['organisation_id'] ] = true;
		}

		return array(
			'minutes'      => $minutes,
			'billable'     => $billable,
			'non_billable' => $minutes - $billable,
			'amount'       => round( $amount, 2 ),
			'unpriced'     => $unpriced,
			'invoiced'     => $invoiced,
			'ids'          => $ids,
			'clients'      => count( $clients ),
			'entries'      => count( $entries ),
		);
	}

	/**
	 * Group entries by client, then project (with its actions), then actions
	 * without a project, then general time.
	 *
	 * Each client has: id, name, minutes, billable, groups. Each group has:
	 * type (project, action or general), id, label, minutes, billable, lines
	 * and entries. A project's lines are its actions plus "Other project work";
	 * each line has: type, id, label, minutes, billable, entries.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries, ordered by client name.
	 * @return array<int, array<string, mixed>>
	 */
	public static function group( array $entries ): array {
		$clients = array();

		foreach ( $entries as $entry ) {
			$org_id = (int) $entry['organisation_id'];
			if ( ! isset( $clients[ $org_id ] ) ) {
				$clients[ $org_id ] = self::bucket( 'client', $org_id, '' !== $entry['organisation_name'] ? $entry['organisation_name'] : __( '(Deleted organisation)', 'business-equip-crm' ) ) + array( 'groups' => array() );
			}
			$client = &$clients[ $org_id ];
			self::add( $client, $entry );

			$project_id = (int) $entry['project_id'];
			$action_id  = (int) $entry['action_id'];

			if ( $project_id ) {
				$key = 'project-' . $project_id;
				if ( ! isset( $client['groups'][ $key ] ) ) {
					$client['groups'][ $key ] = self::bucket( 'project', $project_id, $entry['project_name'] ) + array( 'lines' => array() );
				}
				$group = &$client['groups'][ $key ];
				self::add( $group, $entry, false );

				$line_key = $action_id ? 'action-' . $action_id : 'other';
				if ( ! isset( $group['lines'][ $line_key ] ) ) {
					$group['lines'][ $line_key ] = $action_id
						? self::bucket( 'action', $action_id, $entry['action_title'] )
						: self::bucket( 'other', 0, __( 'Other project work', 'business-equip-crm' ) );
				}
				self::add( $group['lines'][ $line_key ], $entry );
				unset( $group );
			} elseif ( $action_id ) {
				$key = 'action-' . $action_id;
				if ( ! isset( $client['groups'][ $key ] ) ) {
					$client['groups'][ $key ] = self::bucket( 'action', $action_id, $entry['action_title'] ) + array( 'lines' => array() );
				}
				self::add( $client['groups'][ $key ], $entry );
			} else {
				if ( ! isset( $client['groups']['general'] ) ) {
					$client['groups']['general'] = self::bucket( 'general', 0, __( 'General work (no project or action)', 'business-equip-crm' ) ) + array( 'lines' => array() );
				}
				self::add( $client['groups']['general'], $entry );
			}

			unset( $client );
		}

		$rank = array(
			'project' => 0,
			'action'  => 1,
			'general' => 2,
			'other'   => 3,
		);
		$sort = static function ( array $a, array $b ) use ( $rank ): int {
			return array( $rank[ $a['type'] ] ?? 1, strtolower( $a['label'] ) ) <=> array( $rank[ $b['type'] ] ?? 1, strtolower( $b['label'] ) );
		};

		foreach ( $clients as &$client ) {
			foreach ( $client['groups'] as &$group ) {
				uasort( $group['lines'], $sort );
				$group['lines'] = array_values( $group['lines'] );
			}
			unset( $group );
			uasort( $client['groups'], $sort );
			$client['groups'] = array_values( $client['groups'] );
		}
		unset( $client );

		return array_values( $clients );
	}

	/**
	 * An empty total.
	 *
	 * @param string $type  Bucket type.
	 * @param int    $id    Record ID, or 0.
	 * @param string $label Label.
	 * @return array<string, mixed>
	 */
	private static function bucket( string $type, int $id, string $label ): array {
		return array(
			'type'     => $type,
			'id'       => $id,
			'label'    => '' !== $label ? $label : __( '(Deleted)', 'business-equip-crm' ),
			'minutes'  => 0,
			'billable' => 0,
			'amount'   => 0.0,
			'entries'  => array(),
		);
	}

	/**
	 * Add an entry to a total.
	 *
	 * @param array<string, mixed> $bucket      Total to add to.
	 * @param array<string, mixed> $entry       Entry.
	 * @param bool                 $keep_entry  Whether to list the entry under this total.
	 * @return void
	 */
	private static function add( array &$bucket, array $entry, bool $keep_entry = true ): void {
		$bucket['minutes'] += $entry['minutes'];
		if ( $entry['billable'] ) {
			$bucket['billable'] += $entry['minutes'];
			$bucket['amount']   += $entry['amount'];
		}
		if ( $keep_entry && 'client' !== $bucket['type'] ) {
			$bucket['entries'][] = $entry;
		}
	}
}
