<?php
/**
 * Handles form submissions from the [be_crm] screens.
 *
 * Forms post back to the page holding the shortcode. Submissions are handled
 * on template_redirect, before any output, then redirected (Post/Redirect/Get).
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Form submission controller.
 */
final class Controller {

	/**
	 * POST field naming the operation.
	 */
	public const OP_FIELD = 'be_crm_op';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle' ) );
	}

	/**
	 * Echo the hidden fields every CRM form needs.
	 *
	 * @param string $op Operation name.
	 * @return void
	 */
	public static function form_fields( string $op ): void {
		echo '<input type="hidden" name="' . esc_attr( self::OP_FIELD ) . '" value="' . esc_attr( $op ) . '">';
		wp_nonce_field( 'be_crm_' . $op, '_be_crm_nonce' );
		Router::from_field();
	}

	/**
	 * Dispatch a submitted form.
	 *
	 * @return void
	 */
	public function handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified below once the operation is known.
		if ( 'POST' !== $method || empty( $_POST[ self::OP_FIELD ] ) ) {
			return;
		}

		$op = sanitize_key( wp_unslash( $_POST[ self::OP_FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified below once the operation is known.

		if ( ! Plugin::current_user_can_manage() ) {
			wp_die( esc_html__( 'Sorry, you do not have permission to do that.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$nonce = isset( $_POST['_be_crm_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_be_crm_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'be_crm_' . $op ) ) {
			wp_die( esc_html__( 'This form has expired. Please go back, reload the page and try again.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$handlers = apply_filters(
			'be_crm_operations',
			array(
				'save'   => array( $this, 'save' ),
				'delete' => array( $this, 'delete' ),
			)
		);

		if ( ! isset( $handlers[ $op ] ) || ! is_callable( $handlers[ $op ] ) ) {
			return;
		}

		$redirect = (string) call_user_func( $handlers[ $op ] );

		wp_safe_redirect( '' !== $redirect ? $redirect : Router::url() );
		exit;
	}

	/**
	 * The entity named in the submission.
	 *
	 * @return Entity|null
	 */
	private function posted_entity(): ?Entity {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		$key = isset( $_POST['be_crm_entity'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_entity'] ) ) : '';

		return Entities::has( $key ) ? Entities::get( $key ) : null;
	}

	/**
	 * The record ID in the submission.
	 *
	 * @return int
	 */
	private function posted_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle().
		return isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0;
	}

	/**
	 * Create or update a record.
	 *
	 * @return string Redirect URL.
	 */
	public function save(): string {
		$entity = $this->posted_entity();
		if ( ! $entity ) {
			return Router::url();
		}

		$id   = $this->posted_id();
		$repo = $entity->repository();

		$existing = $id ? $repo->find( $id ) : null;
		if ( $id && ! $existing ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
			return Router::url( $entity->key );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in handle(); each field is sanitised by Fields::sanitize_input().
		$input = isset( $_POST['be_crm'] ) && is_array( $_POST['be_crm'] ) ? wp_unslash( $_POST['be_crm'] ) : array();
		$data  = Fields::sanitize_input( $entity, $input );

		$errors = Fields::validate( $entity, $data, $existing ?? array() );
		if ( ! empty( $errors ) ) {
			Notices::add( 'error', __( 'Please correct the highlighted fields.', 'business-equip-crm' ) );
			Notices::set_form_state( $errors, $data );
			return Router::with_from( Router::url( $entity->key, $id, array( Router::DO_ARG => $id ? 'edit' : 'new' ) ) );
		}

		if ( $id ) {
			/**
			 * Filters the validated values of an existing record just before they are saved.
			 *
			 * @param array<string, mixed> $data     New values.
			 * @param Entity               $entity   Entity.
			 * @param array<string, mixed> $existing Stored record.
			 */
			$data = (array) apply_filters( 'be_crm_update_data', $data, $entity, $existing );

			$ok = $repo->update( $id, $data );
		} else {
			$id = $repo->insert( $data );
			$ok = $id > 0;
		}

		if ( ! $ok ) {
			Notices::add( 'error', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ) );
			Notices::set_form_state( array(), $data );
			return Router::with_from( Router::url( $entity->key, $id, array( Router::DO_ARG => $id ? 'edit' : 'new' ) ) );
		}

		/* translators: %s: record type, e.g. Organisation. */
		Notices::add( 'success', sprintf( __( '%s saved.', 'business-equip-crm' ), $entity->singular ) );

		do_action( 'be_crm_saved', $entity->key, $id, $data );

		/**
		 * Filters where the user goes after saving a record.
		 *
		 * @param string $url    URL, by default the record's page.
		 * @param Entity $entity Entity.
		 * @param int    $id     Record ID.
		 */
		return (string) apply_filters( 'be_crm_saved_url', Router::with_from( Router::url( $entity->key, $id ) ), $entity, $id );
	}

	/**
	 * Delete a record, unless records that depend on it still exist.
	 *
	 * @return string Redirect URL.
	 */
	public function delete(): string {
		$entity = $this->posted_entity();
		$id     = $this->posted_id();
		if ( ! $entity || ! $id ) {
			return Router::url();
		}

		$repo   = $entity->repository();
		$record = $repo->find( $id );
		if ( ! $record ) {
			return Router::url( $entity->key );
		}

		$blockers = array();
		foreach ( $entity->children as $child ) {
			if ( empty( $child['blocks_delete'] ) ) {
				continue;
			}
			$child_entity = Entities::get( $child['entity'] );
			$count        = $child_entity->repository()->count_by( $child['foreign_key'], $id );
			if ( $count > 0 ) {
				$blockers[] = sprintf( '%d %s', $count, strtolower( 1 === $count ? $child_entity->singular : $child_entity->plural ) );
			}
		}

		if ( ! empty( $blockers ) ) {
			Notices::add(
				'error',
				sprintf(
					/* translators: 1: record name, 2: list of linked records. */
					__( '%1$s cannot be deleted because it still has %2$s. Delete or move those first.', 'business-equip-crm' ),
					$entity->title( $record ),
					wp_sprintf_l( '%l', $blockers )
				)
			);
			return Router::with_from( Router::url( $entity->key, $id ) );
		}

		foreach ( $entity->children as $child ) {
			$child_repo = Entities::get( $child['entity'] )->repository();
			if ( ! empty( $child['delete_with'] ) ) {
				$child_rows = $child_repo->query(
					array(
						'where'    => array( $child['foreign_key'] => $id ),
						'per_page' => 0,
					)
				)['rows'];
				foreach ( $child_rows as $child_row ) {
					$child_repo->delete( (int) $child_row['id'] );
					do_action( 'be_crm_deleted', $child['entity'], (int) $child_row['id'] );
				}
			} elseif ( empty( $child['blocks_delete'] ) ) {
				$child_repo->unlink( $child['foreign_key'], $id );
			}
		}

		$repo->delete( $id );

		do_action( 'be_crm_deleted', $entity->key, $id );

		/* translators: %s: record name. */
		Notices::add( 'success', sprintf( __( '%s deleted.', 'business-equip-crm' ), $entity->title( $record ) ) );

		// Go back to where the user came from (e.g. the organisation), or the list.
		return Router::back( $entity )['url'];
	}
}
