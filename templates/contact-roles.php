<?php
/**
 * A contact's organisations, or an organisation's contacts, with role and dates.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     is_contact: bool,
 *     id: int,
 *     roles: array<int, array<string, mixed>>,
 *     contacts: array<int, array<string, mixed>>
 * } $data
 */

use BusinessEquip\CRM\Contact_Roles;
use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Entities;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_entity     = $data['entity'];
$be_crm_is_contact = $data['is_contact'];
$be_crm_other      = $be_crm_is_contact ? 'organisation_id' : 'contact_id';
$be_crm_other_key  = $be_crm_is_contact ? 'organisations' : 'contacts';
$be_crm_other_name = Entities::get( $be_crm_other_key );
$be_crm_count      = count( array_unique( array_column( $data['roles'], $be_crm_other ) ) );
$be_crm_new_role   = static fn( array $prefill ): string => Router::link_from_here(
	Contact_Roles::ENTITY,
	0,
	array(
		Router::DO_ARG      => 'new',
		Router::PREFILL_ARG => $prefill,
	)
);
?>
<section class="be-crm__section be-crm__roles">
	<header class="be-crm__section-header">
		<h3><?php echo esc_html( $be_crm_other_name->plural ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) $be_crm_count ); ?></span></h3>
		<div class="be-crm__header-actions">
			<?php if ( $be_crm_is_contact ) : ?>
				<a class="be-crm__button be-crm__button--small" href="<?php echo esc_url( $be_crm_new_role( array( 'contact_id' => $data['id'] ) ) ); ?>"><?php esc_html_e( 'Link to an organisation', 'business-equip-crm' ); ?></a>
			<?php else : ?>
				<a class="be-crm__button be-crm__button--small" href="<?php echo esc_url( $be_crm_new_role( array( 'organisation_id' => $data['id'] ) ) ); ?>"><?php esc_html_e( 'Link existing contact', 'business-equip-crm' ); ?></a>
				<a class="be-crm__button be-crm__button--small" href="
				<?php
				echo esc_url(
					Router::link_from_here(
						'contacts',
						0,
						array(
							Router::DO_ARG      => 'new',
							Router::PREFILL_ARG => array( 'organisation_id' => $data['id'] ),
						)
					)
				);
				?>
				"><?php esc_html_e( 'Add contact', 'business-equip-crm' ); ?></a>
			<?php endif; ?>
		</div>
	</header>

	<?php if ( empty( $data['roles'] ) ) : ?>
		<p class="be-crm__empty">
			<?php
			/* translators: %s: plural record type. */
			echo esc_html( sprintf( __( 'No %s yet.', 'business-equip-crm' ), strtolower( $be_crm_other_name->plural ) ) );
			?>
		</p>
	<?php else : ?>
		<div class="be-crm__table-wrap">
			<table class="be-crm__table">
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html( $be_crm_other_name->singular ); ?></th>
						<th scope="col"><?php esc_html_e( 'Role', 'business-equip-crm' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Email', 'business-equip-crm' ); ?></th>
						<?php if ( ! $be_crm_is_contact ) : ?>
							<th scope="col"><?php esc_html_e( 'Phone', 'business-equip-crm' ); ?></th>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Start date', 'business-equip-crm' ); ?></th>
						<th scope="col"><?php esc_html_e( 'End date', 'business-equip-crm' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Edit', 'business-equip-crm' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['roles'] as $be_crm_role ) : ?>
						<?php
						$be_crm_contact = $data['contacts'][ $be_crm_role['contact_id'] ] ?? array();
						$be_crm_is_main = (int) ( $be_crm_contact['organisation_id'] ?? 0 ) === (int) $be_crm_role['organisation_id'];
						$be_crm_ended   = ! Contact_Roles::is_current( $be_crm_role );
						$be_crm_edit    = $be_crm_role['id']
							? Router::link_from_here( Contact_Roles::ENTITY, (int) $be_crm_role['id'], array( Router::DO_ARG => 'edit' ) )
							: $be_crm_new_role(
								array(
									'contact_id'      => (int) $be_crm_role['contact_id'],
									'organisation_id' => (int) $be_crm_role['organisation_id'],
									'role'            => (string) $be_crm_role['role'],
								)
							);
						?>
						<tr<?php echo $be_crm_ended ? ' class="is-ended"' : ''; ?>>
							<td data-label="<?php echo esc_attr( $be_crm_other_name->singular ); ?>">
								<?php echo Fields::display( $be_crm_entity->field( $be_crm_other ), $be_crm_role[ $be_crm_other ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields::display() returns escaped HTML. ?>
								<?php if ( $be_crm_is_contact && $be_crm_is_main ) : ?>
									<span class="be-crm__badge"><?php esc_html_e( 'Main', 'business-equip-crm' ); ?></span>
								<?php endif; ?>
								<?php if ( Contact_Roles::is_primary( $be_crm_role ) ) : ?>
									<span class="be-crm__badge"><?php echo $be_crm_is_contact ? esc_html__( 'Primary contact', 'business-equip-crm' ) : esc_html__( 'Primary', 'business-equip-crm' ); ?></span>
								<?php endif; ?>
							</td>
							<?php
							// The address used at this organisation, else the contact's main one.
							$be_crm_email = empty( $be_crm_role['email'] ) ? ( $be_crm_contact['email'] ?? null ) : $be_crm_role['email'];
							$be_crm_cells = array(
								'role'  => array( $be_crm_entity->field( 'role' ), $be_crm_role['role'] ),
								'email' => array( $be_crm_entity->field( 'email' ), $be_crm_email ),
							);
							if ( ! $be_crm_is_contact ) {
								$be_crm_contacts       = Entities::get( 'contacts' );
								$be_crm_phone          = empty( $be_crm_contact['phone'] ) ? 'mobile' : 'phone';
								$be_crm_cells['phone'] = array( $be_crm_contacts->field( $be_crm_phone ), $be_crm_contact[ $be_crm_phone ] ?? null );
							}
							$be_crm_cells['start_date'] = array( $be_crm_entity->field( 'start_date' ), $be_crm_role['start_date'] );
							$be_crm_cells['end_date']   = array( $be_crm_entity->field( 'end_date' ), $be_crm_role['end_date'] );
							?>
							<?php foreach ( $be_crm_cells as $be_crm_cell ) : ?>
								<td data-label="<?php echo esc_attr( $be_crm_cell[0]['label'] ); ?>"><?php echo Fields::display( $be_crm_cell[0], $be_crm_cell[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields::display() returns escaped HTML. ?></td>
							<?php endforeach; ?>
							<td>
								<?php if ( $be_crm_role['id'] ) : ?>
									<a href="<?php echo esc_url( Router::link_from_here( Contact_Roles::ENTITY, (int) $be_crm_role['id'] ) ); ?>"><?php esc_html_e( 'View', 'business-equip-crm' ); ?></a>
									&nbsp;
								<?php endif; ?>
								<a href="<?php echo esc_url( $be_crm_edit ); ?>"><?php esc_html_e( 'Edit', 'business-equip-crm' ); ?></a>
								<?php
								// A contact's page offers another main organisation; an organisation's page another primary contact.
								$be_crm_can_switch = $be_crm_role['id'] && ! $be_crm_ended
									&& ( $be_crm_is_contact ? ! $be_crm_is_main : ! Contact_Roles::is_primary( $be_crm_role ) );
								?>
								<?php if ( $be_crm_can_switch ) : ?>
									&nbsp;
									<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
										<?php Controller::form_fields( $be_crm_is_contact ? 'role_make_main' : 'role_make_primary' ); ?>
										<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $be_crm_role['id'] ); ?>">
										<button type="submit" class="be-crm__button be-crm__button--small"><?php echo $be_crm_is_contact ? esc_html__( 'Make main', 'business-equip-crm' ) : esc_html__( 'Make primary', 'business-equip-crm' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
