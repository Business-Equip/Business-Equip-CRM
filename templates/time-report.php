<?php
/**
 * Time report: time recorded in a day, week or month, by client.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     request: array{period: string, date: string, filters: array<string, string>, detail: bool},
 *     period: array{period: string, start: string, end: string, label: string, previous: string, next: string, today: string},
 *     clients: array<int, array<string, mixed>>,
 *     totals: array{minutes: int, billable: int, non_billable: int, clients: int, entries: int}
 * } $data
 */

use BusinessEquip\CRM\Entities;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\Time_Reports;

defined( 'ABSPATH' ) || exit;

$be_crm_request = $data['request'];
$be_crm_period  = $data['period'];
$be_crm_totals  = $data['totals'];
$be_crm_detail  = $be_crm_request['detail'];
$be_crm_args    = array(
	'period'  => $be_crm_request['period'],
	'date'    => $be_crm_request['date'],
	'start'   => $be_crm_period['start'],
	'end'     => $be_crm_period['end'],
	'filters' => $be_crm_request['filters'],
	'detail'  => $be_crm_detail,
);
$be_crm_time    = Entities::get( 'time_entries' );

/**
 * Echo the time, hours and billable cells for a total.
 *
 * @param int   $minutes  Minutes.
 * @param int   $billable Billable minutes.
 * @param float $amount   Value of the billable time.
 * @return void
 */
$be_crm_cells = static function ( int $minutes, int $billable, float $amount ): void {
	?>
	<td class="be-crm__num" data-label="<?php esc_attr_e( 'Time', 'business-equip-crm' ); ?>"><?php echo esc_html( Fields::format_duration( $minutes ) ); ?></td>
	<td class="be-crm__num" data-label="<?php esc_attr_e( 'Hours', 'business-equip-crm' ); ?>"><?php echo esc_html( Fields::decimal_hours( $minutes ) ); ?></td>
	<td class="be-crm__num" data-label="<?php esc_attr_e( 'Billable', 'business-equip-crm' ); ?>"><?php echo $billable > 0 ? esc_html( Fields::format_duration( $billable ) ) : '<span class="be-crm__muted">&ndash;</span>'; ?></td>
	<td class="be-crm__num" data-label="<?php esc_attr_e( 'Amount', 'business-equip-crm' ); ?>"><?php echo $amount > 0 ? esc_html( Time_Reports::money( $amount ) ) : '<span class="be-crm__muted">&ndash;</span>'; ?></td>
	<?php
};

/**
 * Echo one row per entry, when the detail option is on.
 *
 * @param array<int, array<string, mixed>> $entries Entries.
 * @param int                              $depth   Indent level.
 * @return void
 */
$be_crm_entry_rows = static function ( array $entries, int $depth ) use ( $be_crm_detail, $be_crm_cells ): void {
	if ( ! $be_crm_detail ) {
		return;
	}
	foreach ( $entries as $be_crm_entry ) {
		$be_crm_what = array_filter(
			array(
				wp_date( 'D j M', strtotime( $be_crm_entry['work_date'] . ' 12:00:00' ) ),
				$be_crm_entry['user_name'],
				'' !== $be_crm_entry['description'] ? $be_crm_entry['description'] : __( '(no description)', 'business-equip-crm' ),
			)
		);
		?>
		<tr class="be-crm__report-entry">
			<td class="be-crm__report-indent-<?php echo esc_attr( (string) $depth ); ?>">
				<label class="be-crm__report-pick be-crm__no-print">
					<input type="checkbox" name="be_crm_ids[]" value="<?php echo esc_attr( (string) $be_crm_entry['id'] ); ?>" data-bulk-item>
					<span class="screen-reader-text"><?php esc_html_e( 'Select', 'business-equip-crm' ); ?></span>
				</label>
				<a href="<?php echo esc_url( Router::url( 'time_entries', (int) $be_crm_entry['id'] ) ); ?>"><?php echo esc_html( implode( ' · ', $be_crm_what ) ); ?></a>
				<?php if ( $be_crm_entry['invoiced'] ) : ?>
					<span class="be-crm__pill be-crm__pill--done"><?php esc_html_e( 'Invoiced', 'business-equip-crm' ); ?></span>
				<?php endif; ?>
			</td>
			<?php $be_crm_cells( (int) $be_crm_entry['minutes'], $be_crm_entry['billable'] ? (int) $be_crm_entry['minutes'] : 0, (float) $be_crm_entry['amount'] ); ?>
		</tr>
		<?php
	}
};
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php esc_html_e( 'Time report', 'business-equip-crm' ); ?></h2>
	<div class="be-crm__header-actions be-crm__no-print">
		<a class="be-crm__button" href="<?php echo esc_url( Router::url( 'time_entries', 0, array( Router::DO_ARG => 'new' ) ) ); ?>"><?php esc_html_e( 'Record time', 'business-equip-crm' ); ?></a>
		<button type="button" class="be-crm__button" data-print><?php esc_html_e( 'Print', 'business-equip-crm' ); ?></button>
		<a class="be-crm__button" href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, array( 'export' => true ) ) ) ); ?>"><?php esc_html_e( 'Download CSV', 'business-equip-crm' ); ?></a>
	</div>
</header>

<nav class="be-crm__tabs be-crm__no-print" aria-label="<?php esc_attr_e( 'Report period', 'business-equip-crm' ); ?>">
	<?php foreach ( Time_Reports::periods() as $be_crm_key => $be_crm_label ) : ?>
		<a
			class="be-crm__tab<?php echo $be_crm_key === $be_crm_period['period'] ? ' is-active' : ''; ?>"
			href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, array( 'period' => $be_crm_key ) ) ) ); ?>"
			<?php echo $be_crm_key === $be_crm_period['period'] ? 'aria-current="page"' : ''; ?>
		><?php echo esc_html( $be_crm_label ); ?></a>
	<?php endforeach; ?>
</nav>

<div class="be-crm__report-period">
	<a class="be-crm__button be-crm__button--small be-crm__no-print" href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, $be_crm_period['previous'] ) ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'business-equip-crm' ); ?></a>
	<h3><?php echo esc_html( $be_crm_period['label'] ); ?></h3>
	<a class="be-crm__button be-crm__button--small be-crm__no-print" href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, $be_crm_period['next'] ) ) ); ?>"><?php esc_html_e( 'Next', 'business-equip-crm' ); ?> &rarr;</a>
	<?php if ( 'range' !== $be_crm_period['period'] && ( $be_crm_period['today'] < $be_crm_period['start'] || $be_crm_period['today'] > $be_crm_period['end'] ) ) : ?>
		<a class="be-crm__no-print" href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, array( 'date' => $be_crm_period['today'] ) ) ) ); ?>"><?php esc_html_e( 'Back to today', 'business-equip-crm' ); ?></a>
	<?php endif; ?>
</div>

<nav class="be-crm__presets be-crm__no-print" aria-label="<?php esc_attr_e( 'Quick periods', 'business-equip-crm' ); ?>">
	<?php foreach ( Time_Reports::presets() as $be_crm_preset ) : ?>
		<?php
		$be_crm_preset_period = Time_Reports::period( $be_crm_preset['args'] );
		$be_crm_is_current    = $be_crm_preset_period['start'] === $be_crm_period['start'] && $be_crm_preset_period['end'] === $be_crm_period['end'];
		?>
		<a
			class="be-crm__preset<?php echo $be_crm_is_current ? ' is-active' : ''; ?>"
			href="<?php echo esc_url( Time_Reports::url( array_merge( $be_crm_args, $be_crm_preset['args'] ) ) ); ?>"
			<?php echo $be_crm_is_current ? 'aria-current="true"' : ''; ?>
		><?php echo esc_html( $be_crm_preset['label'] ); ?></a>
	<?php endforeach; ?>
</nav>

<form class="be-crm__toolbar be-crm__no-print" method="get" action="<?php echo esc_url( Router::base_url() ); ?>">
	<input type="hidden" name="<?php echo esc_attr( Router::VIEW_ARG ); ?>" value="<?php echo esc_attr( Time_Reports::VIEW ); ?>">
	<input type="hidden" name="<?php echo esc_attr( Time_Reports::PERIOD_ARG ); ?>" value="<?php echo esc_attr( $be_crm_period['period'] ); ?>">

	<?php if ( 'range' === $be_crm_period['period'] ) : ?>
		<label for="be-crm-report-start"><?php esc_html_e( 'From', 'business-equip-crm' ); ?></label>
		<input type="date" id="be-crm-report-start" name="<?php echo esc_attr( Time_Reports::START_ARG ); ?>" value="<?php echo esc_attr( $be_crm_period['start'] ); ?>">
		<label for="be-crm-report-end"><?php esc_html_e( 'To', 'business-equip-crm' ); ?></label>
		<input type="date" id="be-crm-report-end" name="<?php echo esc_attr( Time_Reports::END_ARG ); ?>" value="<?php echo esc_attr( $be_crm_period['end'] ); ?>">
	<?php else : ?>
		<label for="be-crm-report-date"><?php esc_html_e( 'Date in period', 'business-equip-crm' ); ?></label>
		<input type="date" id="be-crm-report-date" name="<?php echo esc_attr( Time_Reports::DATE_ARG ); ?>" value="<?php echo esc_attr( $be_crm_request['date'] ); ?>">
	<?php endif; ?>

	<?php
	$be_crm_filters = array(
		'organisation_id' => __( 'All clients', 'business-equip-crm' ),
		'user_id'         => __( 'Everyone', 'business-equip-crm' ),
	);
	?>
	<?php foreach ( $be_crm_filters as $be_crm_column => $be_crm_all ) : ?>
		<?php $be_crm_field = $be_crm_time->field( $be_crm_column ); ?>
		<label class="screen-reader-text" for="be-crm-report-<?php echo esc_attr( $be_crm_column ); ?>"><?php echo esc_html( $be_crm_field['label'] ); ?></label>
		<select id="be-crm-report-<?php echo esc_attr( $be_crm_column ); ?>" name="<?php echo esc_attr( Router::FILTER_ARG . '[' . $be_crm_column . ']' ); ?>">
			<option value=""><?php echo esc_html( $be_crm_all ); ?></option>
			<?php foreach ( Fields::choices( $be_crm_field ) as $be_crm_value => $be_crm_choice ) : ?>
				<option value="<?php echo esc_attr( (string) $be_crm_value ); ?>" <?php selected( (string) $be_crm_value, $be_crm_request['filters'][ $be_crm_column ] ?? '' ); ?>><?php echo esc_html( $be_crm_choice['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php endforeach; ?>

	<label class="screen-reader-text" for="be-crm-report-billable"><?php esc_html_e( 'Billable', 'business-equip-crm' ); ?></label>
	<select id="be-crm-report-billable" name="<?php echo esc_attr( Router::FILTER_ARG . '[billable]' ); ?>">
		<option value=""><?php esc_html_e( 'Billable and non-billable', 'business-equip-crm' ); ?></option>
		<option value="1" <?php selected( '1', $be_crm_request['filters']['billable'] ?? '' ); ?>><?php esc_html_e( 'Billable only', 'business-equip-crm' ); ?></option>
		<option value="0" <?php selected( '0', $be_crm_request['filters']['billable'] ?? '' ); ?>><?php esc_html_e( 'Non-billable only', 'business-equip-crm' ); ?></option>
	</select>

	<label class="screen-reader-text" for="be-crm-report-invoiced"><?php esc_html_e( 'Invoiced', 'business-equip-crm' ); ?></label>
	<select id="be-crm-report-invoiced" name="<?php echo esc_attr( Router::FILTER_ARG . '[invoiced]' ); ?>">
		<option value=""><?php esc_html_e( 'Invoiced and not invoiced', 'business-equip-crm' ); ?></option>
		<option value="0" <?php selected( '0', $be_crm_request['filters']['invoiced'] ?? '' ); ?>><?php esc_html_e( 'Not invoiced yet', 'business-equip-crm' ); ?></option>
		<option value="1" <?php selected( '1', $be_crm_request['filters']['invoiced'] ?? '' ); ?>><?php esc_html_e( 'Invoiced only', 'business-equip-crm' ); ?></option>
	</select>

	<label class="be-crm__check">
		<input type="checkbox" name="<?php echo esc_attr( Time_Reports::DETAIL_ARG ); ?>" value="1" <?php checked( $be_crm_detail ); ?>>
		<?php esc_html_e( 'Show each entry', 'business-equip-crm' ); ?>
	</label>

	<button type="submit" class="be-crm__button"><?php esc_html_e( 'Show', 'business-equip-crm' ); ?></button>
	<?php if ( ! empty( $be_crm_request['filters'] ) || $be_crm_detail ) : ?>
		<?php
		$be_crm_clear = Time_Reports::url(
			array(
				'period' => $be_crm_period['period'],
				'date'   => $be_crm_request['date'],
				'start'  => $be_crm_period['start'],
				'end'    => $be_crm_period['end'],
			)
		);
		?>
		<a href="<?php echo esc_url( $be_crm_clear ); ?>"><?php esc_html_e( 'Clear', 'business-equip-crm' ); ?></a>
	<?php endif; ?>
</form>

<div class="be-crm__cards be-crm__report-totals">
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( Fields::format_duration( $be_crm_totals['minutes'] ) ); ?></span>
		<span class="be-crm__card-label">
			<?php
			/* translators: %s: decimal hours, e.g. 12.50. */
			echo esc_html( sprintf( __( 'Total time (%s hours)', 'business-equip-crm' ), Fields::decimal_hours( $be_crm_totals['minutes'] ) ) );
			?>
		</span>
	</div>
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( Fields::format_duration( $be_crm_totals['billable'] ) ); ?></span>
		<span class="be-crm__card-label">
			<?php
			/* translators: %s: decimal hours, e.g. 12.50. */
			echo esc_html( sprintf( __( 'Billable (%s hours)', 'business-equip-crm' ), Fields::decimal_hours( $be_crm_totals['billable'] ) ) );
			?>
		</span>
	</div>
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( Fields::format_duration( $be_crm_totals['non_billable'] ) ); ?></span>
		<span class="be-crm__card-label"><?php esc_html_e( 'Non-billable', 'business-equip-crm' ); ?></span>
	</div>
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( Time_Reports::money( $be_crm_totals['amount'] ) ); ?></span>
		<span class="be-crm__card-label"><?php esc_html_e( 'Billable value', 'business-equip-crm' ); ?></span>
	</div>
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( Fields::format_duration( $be_crm_totals['invoiced'] ) ); ?></span>
		<span class="be-crm__card-label"><?php esc_html_e( 'Invoiced', 'business-equip-crm' ); ?></span>
	</div>
	<div class="be-crm__card">
		<span class="be-crm__card-count"><?php echo esc_html( number_format_i18n( $be_crm_totals['clients'] ) ); ?></span>
		<span class="be-crm__card-label"><?php echo esc_html( _n( 'Client', 'Clients', $be_crm_totals['clients'], 'business-equip-crm' ) ); ?></span>
	</div>
</div>

<?php if ( $be_crm_totals['unpriced'] > 0 ) : ?>
	<p class="be-crm__notice be-crm__notice--warning be-crm__no-print">
		<?php
		/* translators: %s: hours and minutes. */
		echo esc_html( sprintf( __( '%s of billable time has no hourly rate, so it is not included in the billable value. Add an hourly rate to the client or project.', 'business-equip-crm' ), Fields::format_duration( $be_crm_totals['unpriced'] ) ) );
		?>
	</p>
<?php endif; ?>

<?php if ( ! empty( $data['clients'] ) ) : ?>
	<?php $be_crm_count = count( $be_crm_totals['ids'] ); ?>
<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__bulk-form">
	<?php \BusinessEquip\CRM\Controller::form_fields( 'time_invoiced' ); ?>
	<input type="hidden" name="be_crm_return" value="<?php echo esc_url( Time_Reports::url( $be_crm_args ) ); ?>">
	<input type="hidden" name="be_crm_all_ids" value="<?php echo esc_attr( implode( ',', $be_crm_totals['ids'] ) ); ?>">

	<div class="be-crm__bulk be-crm__no-print">
		<?php if ( $be_crm_detail ) : ?>
			<label class="be-crm__check">
				<input type="checkbox" data-select-all="[data-bulk-item]">
				<?php esc_html_e( 'Select all', 'business-equip-crm' ); ?>
			</label>
			<button type="submit" class="be-crm__button be-crm__button--small" name="be_crm_bulk" value="selected-1"><?php esc_html_e( 'Mark selected as invoiced', 'business-equip-crm' ); ?></button>
			<button type="submit" class="be-crm__button be-crm__button--small" name="be_crm_bulk" value="selected-0"><?php esc_html_e( 'Mark selected as not invoiced', 'business-equip-crm' ); ?></button>
			<span class="be-crm__muted">|</span>
		<?php endif; ?>
		<?php /* translators: %s: number of time entries. */ ?>
		<button type="submit" class="be-crm__button be-crm__button--small be-crm__button--primary" name="be_crm_bulk" value="all-1" data-confirm="<?php echo esc_attr( sprintf( _n( 'Mark %s time entry in this report as invoiced?', 'Mark all %s time entries in this report as invoiced?', $be_crm_count, 'business-equip-crm' ), number_format_i18n( $be_crm_count ) ) ); ?>">
			<?php
			/* translators: %s: number of time entries. */
			echo esc_html( sprintf( _n( 'Mark %s entry as invoiced', 'Mark all %s entries as invoiced', $be_crm_count, 'business-equip-crm' ), number_format_i18n( $be_crm_count ) ) );
			?>
		</button>
		<?php /* translators: %s: number of time entries. */ ?>
		<button type="submit" class="be-crm__button be-crm__button--small" name="be_crm_bulk" value="all-0" data-confirm="<?php echo esc_attr( sprintf( _n( 'Mark %s time entry in this report as not invoiced?', 'Mark all %s time entries in this report as not invoiced?', $be_crm_count, 'business-equip-crm' ), number_format_i18n( $be_crm_count ) ) ); ?>"><?php esc_html_e( 'Mark all as not invoiced', 'business-equip-crm' ); ?></button>
		<?php if ( ! $be_crm_detail ) : ?>
			<span class="be-crm__muted"><?php esc_html_e( 'Tick "Show each entry" to choose individual entries.', 'business-equip-crm' ); ?></span>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php if ( empty( $data['clients'] ) ) : ?>
	<p class="be-crm__empty"><?php esc_html_e( 'No time recorded in this period.', 'business-equip-crm' ); ?></p>
<?php endif; ?>

<?php foreach ( $data['clients'] as $be_crm_client ) : ?>
	<section class="be-crm__section be-crm__report-client">
		<header class="be-crm__section-header">
			<h3>
				<?php if ( $be_crm_client['id'] ) : ?>
					<a href="<?php echo esc_url( Router::url( 'organisations', (int) $be_crm_client['id'] ) ); ?>"><?php echo esc_html( $be_crm_client['label'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $be_crm_client['label'] ); ?>
				<?php endif; ?>
			</h3>
			<span class="be-crm__time-total">
				<?php
				/* translators: 1: hours and minutes, 2: decimal hours. */
				$be_crm_summary = sprintf( __( '%1$s (%2$s hours)', 'business-equip-crm' ), Fields::format_duration( $be_crm_client['minutes'] ), Fields::decimal_hours( $be_crm_client['minutes'] ) );
				if ( $be_crm_client['amount'] > 0 ) {
					$be_crm_summary .= ' · ' . Time_Reports::money( (float) $be_crm_client['amount'] );
				}
				echo esc_html( $be_crm_summary );
				?>
			</span>
		</header>

		<div class="be-crm__table-wrap">
			<table class="be-crm__table be-crm__report-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Project / action', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Time', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Hours', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Billable', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Amount', 'business-equip-crm' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $be_crm_client['groups'] as $be_crm_group ) : ?>
						<tr class="be-crm__report-group">
							<th scope="row">
								<?php
								$be_crm_prefix = array(
									'project' => __( 'Project:', 'business-equip-crm' ),
									'action'  => __( 'Action:', 'business-equip-crm' ),
								)[ $be_crm_group['type'] ] ?? '';
								?>
								<?php if ( '' !== $be_crm_prefix ) : ?>
									<span class="be-crm__muted"><?php echo esc_html( $be_crm_prefix ); ?></span>
								<?php endif; ?>
								<?php if ( $be_crm_group['id'] ) : ?>
									<a href="<?php echo esc_url( Router::url( 'project' === $be_crm_group['type'] ? 'projects' : 'actions', (int) $be_crm_group['id'] ) ); ?>"><?php echo esc_html( $be_crm_group['label'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $be_crm_group['label'] ); ?>
								<?php endif; ?>
							</th>
							<?php $be_crm_cells( (int) $be_crm_group['minutes'], (int) $be_crm_group['billable'], (float) $be_crm_group['amount'] ); ?>
						</tr>
						<?php $be_crm_entry_rows( $be_crm_group['entries'], 1 ); ?>

						<?php foreach ( $be_crm_group['lines'] as $be_crm_line ) : ?>
							<tr class="be-crm__report-line">
								<td class="be-crm__report-indent-1">
									<?php if ( 'action' === $be_crm_line['type'] && $be_crm_line['id'] ) : ?>
										<a href="<?php echo esc_url( Router::url( 'actions', (int) $be_crm_line['id'] ) ); ?>"><?php echo esc_html( $be_crm_line['label'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $be_crm_line['label'] ); ?>
									<?php endif; ?>
								</td>
								<?php $be_crm_cells( (int) $be_crm_line['minutes'], (int) $be_crm_line['billable'], (float) $be_crm_line['amount'] ); ?>
							</tr>
							<?php $be_crm_entry_rows( $be_crm_line['entries'], 2 ); ?>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<th scope="row">
							<?php
							/* translators: %s: client name. */
							echo esc_html( sprintf( __( 'Total for %s', 'business-equip-crm' ), $be_crm_client['label'] ) );
							?>
						</th>
						<?php $be_crm_cells( (int) $be_crm_client['minutes'], (int) $be_crm_client['billable'], (float) $be_crm_client['amount'] ); ?>
					</tr>
				</tfoot>
			</table>
		</div>
	</section>
<?php endforeach; ?>

<?php if ( ! empty( $data['clients'] ) ) : ?>
</form>
<?php endif; ?>
