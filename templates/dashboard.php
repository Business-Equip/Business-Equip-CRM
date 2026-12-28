<?php
/**
 * Dashboard view.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{counts: array<string, int>, actions: array<int, object>, renewals: array<int, array{month: int, rows: array<int, array<string, mixed>>}>} $data
 */

use BusinessEquip\CRM\Entities;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\View;

defined( 'ABSPATH' ) || exit;

$be_crm_cards = array(
	'organisations' => __( 'Organisations', 'business-equip-crm' ),
	'contacts'      => __( 'Contacts', 'business-equip-crm' ),
	'projects'      => __( 'Projects', 'business-equip-crm' ),
	'products'      => __( 'Products', 'business-equip-crm' ),
	'actions'       => __( 'Open actions', 'business-equip-crm' ),
);
$be_crm_today = current_time( 'Y-m-d' );
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php esc_html_e( 'Dashboard', 'business-equip-crm' ); ?></h2>
</header>

<div class="be-crm__cards">
	<?php foreach ( $be_crm_cards as $be_crm_key => $be_crm_label ) : ?>
		<a class="be-crm__card" href="<?php echo esc_url( Router::url( $be_crm_key ) ); ?>">
			<span class="be-crm__card-count"><?php echo esc_html( number_format_i18n( $data['counts'][ $be_crm_key ] ?? 0 ) ); ?></span>
			<span class="be-crm__card-label"><?php echo esc_html( $be_crm_label ); ?></span>
		</a>
	<?php endforeach; ?>
</div>

<?php
/**
 * Fires on the dashboard, between the record counts and the panels.
 */
do_action( 'be_crm_dashboard' );
?>

<div class="be-crm__panels">
<section class="be-crm__panel">
	<h3><?php esc_html_e( 'Open actions', 'business-equip-crm' ); ?></h3>
	<p class="be-crm__panel-intro"><?php esc_html_e( 'Your to-do list across all clients, soonest due first. Overdue actions are shown in red.', 'business-equip-crm' ); ?></p>

	<?php if ( empty( $data['actions'] ) ) : ?>
		<p class="be-crm__empty"><?php esc_html_e( 'Nothing to do. Add actions from an organisation, project or product.', 'business-equip-crm' ); ?></p>
	<?php else : ?>
		<table class="be-crm__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Action', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Organisation', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Priority', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Due', 'business-equip-crm' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Status', 'business-equip-crm' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['actions'] as $be_crm_action ) : ?>
					<?php $be_crm_overdue = $be_crm_action->due_date && $be_crm_action->due_date < $be_crm_today; ?>
					<tr class="<?php echo $be_crm_overdue ? 'is-overdue' : ''; ?>">
						<td><a href="<?php echo esc_url( Router::url( 'actions', (int) $be_crm_action->id ) ); ?>"><?php echo esc_html( $be_crm_action->title ); ?></a></td>
						<td><?php echo esc_html( (string) $be_crm_action->organisation_name ); ?></td>
						<td><?php echo esc_html( ucfirst( $be_crm_action->priority ) ); ?></td>
						<td>
							<?php
							echo $be_crm_action->due_date
								? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $be_crm_action->due_date ) ) )
								: '&ndash;';
							?>
						</td>
						<td><?php \BusinessEquip\CRM\Action_Status::button( (array) $be_crm_action + array( 'status' => 'open' ), Router::url(), true ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>

<section class="be-crm__panel">
	<?php
	$be_crm_products = Entities::get( 'products' );
	$be_crm_months   = array_map( static fn( array $renewal ): string => Fields::months()[ $renewal['month'] ], $data['renewals'] );
	$be_crm_any      = array_filter( array_column( $data['renewals'], 'rows' ) );
	?>
	<h3><?php esc_html_e( 'Upcoming annual renewals', 'business-equip-crm' ); ?></h3>
	<p class="be-crm__panel-intro">
		<?php
		/* translators: 1: this month, 2: next month. */
		echo esc_html( sprintf( __( 'Active annual products renewing in %1$s and %2$s.', 'business-equip-crm' ), $be_crm_months[0], $be_crm_months[1] ) );
		?>
	</p>

	<?php if ( empty( $be_crm_any ) ) : ?>
		<p class="be-crm__empty"><?php esc_html_e( 'No renewals due.', 'business-equip-crm' ); ?></p>
	<?php else : ?>
		<?php foreach ( $data['renewals'] as $be_crm_index => $be_crm_renewal ) : ?>
			<?php if ( empty( $be_crm_renewal['rows'] ) ) : ?>
				<?php continue; ?>
			<?php endif; ?>
			<h4><?php echo esc_html( $be_crm_months[ $be_crm_index ] ); ?></h4>
			<?php
			View::output(
				'table',
				array(
					'entity'  => $be_crm_products,
					'rows'    => $be_crm_renewal['rows'],
					'columns' => array( 'name', 'organisation_id', 'product_type_id', 'platform_id', 'renewal_price' ),
				)
			);
			?>
		<?php endforeach; ?>
	<?php endif; ?>
</section>
</div>
