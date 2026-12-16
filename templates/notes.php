<?php
/**
 * Notes panel shown under every record.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{entity: \BusinessEquip\CRM\Entity, record: array<string, mixed>, notes: array<int, array<string, mixed>>} $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<section class="be-crm__section be-crm__notes" id="be-crm-notes">
	<header class="be-crm__section-header">
		<h3><?php esc_html_e( 'Notes', 'business-equip-crm' ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) count( $data['notes'] ) ); ?></span></h3>
	</header>

	<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__note-form">
		<?php Controller::form_fields( 'note_add' ); ?>
		<input type="hidden" name="be_crm_entity" value="<?php echo esc_attr( $data['entity']->key ); ?>">
		<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['record']['id'] ); ?>">
		<label class="screen-reader-text" for="be-crm-note"><?php esc_html_e( 'New note', 'business-equip-crm' ); ?></label>
		<textarea id="be-crm-note" name="be_crm_note" rows="3" required placeholder="<?php esc_attr_e( 'Add a note…', 'business-equip-crm' ); ?>"></textarea>
		<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Add note', 'business-equip-crm' ); ?></button>
	</form>

	<?php if ( empty( $data['notes'] ) ) : ?>
		<p class="be-crm__empty"><?php esc_html_e( 'No notes yet.', 'business-equip-crm' ); ?></p>
	<?php else : ?>
		<ol class="be-crm__note-list">
			<?php foreach ( $data['notes'] as $be_crm_note ) : ?>
				<?php
				$be_crm_author = get_userdata( (int) $be_crm_note['created_by'] );
				$be_crm_time   = strtotime( $be_crm_note['created_at'] . ' UTC' );
				?>
				<li class="be-crm__note">
					<div class="be-crm__note-meta">
						<strong><?php echo esc_html( $be_crm_author ? $be_crm_author->display_name : __( 'Unknown user', 'business-equip-crm' ) ); ?></strong>
						<time datetime="<?php echo esc_attr( gmdate( 'c', $be_crm_time ) ); ?>">
							<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $be_crm_time ) ); ?>
						</time>
						<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
							<?php Controller::form_fields( 'note_delete' ); ?>
							<input type="hidden" name="be_crm_note_id" value="<?php echo esc_attr( (string) $be_crm_note['id'] ); ?>">
							<button type="submit" class="be-crm__link-button" data-confirm="<?php esc_attr_e( 'Delete this note?', 'business-equip-crm' ); ?>"><?php esc_html_e( 'Delete', 'business-equip-crm' ); ?></button>
						</form>
					</div>
					<div class="be-crm__note-body"><?php echo wp_kses_post( wpautop( esc_html( $be_crm_note['note'] ) ) ); ?></div>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</section>
