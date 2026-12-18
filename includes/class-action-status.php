<?php
/**
 * Completion tracking and the "Mark done" button for actions.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps actions.completed_at in step with the status and adds quick status buttons.
 */
final class Action_Status {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_saved', array( $this, 'sync_completed_at' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operation' ) );
		add_action( 'be_crm_single_actions', array( $this, 'single_button' ), 10, 2 );
	}

	/**
	 * Set completed_at when an action is done, clear it when reopened.
	 *
	 * @param string $entity_key Entity key.
	 * @param int    $id         Record ID.
	 * @return void
	 */
	public function sync_completed_at( string $entity_key, int $id ): void {
		if ( 'actions' !== $entity_key ) {
			return;
		}

		$repo   = Entities::get( 'actions' )->repository();
		$action = $repo->find( $id );
		if ( ! $action ) {
			return;
		}

		if ( 'done' === $action['status'] && empty( $action['completed_at'] ) ) {
			$repo->update( $id, array( 'completed_at' => current_time( 'mysql', true ) ) );
		} elseif ( 'done' !== $action['status'] && ! empty( $action['completed_at'] ) ) {
			$repo->update( $id, array( 'completed_at' => null ) );
		}
	}

	/**
	 * Register the toggle operation with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operation( array $operations ): array {
		$operations['action_status'] = array( $this, 'toggle' );

		return $operations;
	}

	/**
	 * Handle a "Mark done" / "Reopen" submission (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function toggle(): string {
		$id     = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$status = isset( $_POST['be_crm_status'] ) && 'open' === $_POST['be_crm_status'] ? 'open' : 'done'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$return = isset( $_POST['be_crm_return'] ) ? esc_url_raw( wp_unslash( $_POST['be_crm_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		$repo = Entities::get( 'actions' )->repository();
		if ( $id && $repo->find( $id ) ) {
			$repo->update( $id, array( 'status' => $status ) );
			$this->sync_completed_at( 'actions', $id );
			Notices::add(
				'success',
				'done' === $status ? __( 'Action marked as done.', 'business-equip-crm' ) : __( 'Action reopened.', 'business-equip-crm' )
			);
		}

		return '' !== $return ? $return : Router::url( 'actions', $id );
	}

	/**
	 * Echo a "Mark done" or "Reopen" button.
	 *
	 * @param array<string, mixed> $action     Action record.
	 * @param string               $return_url URL to return to.
	 * @param bool                 $small      Use the small button style.
	 * @return void
	 */
	public static function button( array $action, string $return_url, bool $small = false ): void {
		$done = 'done' === $action['status'];
		?>
		<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
			<?php Controller::form_fields( 'action_status' ); ?>
			<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $action['id'] ); ?>">
			<input type="hidden" name="be_crm_status" value="<?php echo esc_attr( $done ? 'open' : 'done' ); ?>">
			<input type="hidden" name="be_crm_return" value="<?php echo esc_url( $return_url ); ?>">
			<button type="submit" class="be-crm__button<?php echo $small ? ' be-crm__button--small' : ''; ?><?php echo $done ? '' : ' be-crm__button--primary'; ?>">
				<?php echo $done ? esc_html__( 'Reopen', 'business-equip-crm' ) : esc_html__( 'Mark done', 'business-equip-crm' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Show the button on an action's own page.
	 *
	 * @param Entity               $entity Entity being viewed.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function single_button( Entity $entity, array $record ): void {
		if ( 'actions' === $entity->key ) {
			self::button( $record, Router::with_from( Router::url( 'actions', (int) $record['id'] ) ) );
		}
	}
}
