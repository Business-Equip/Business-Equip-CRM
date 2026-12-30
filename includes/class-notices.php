<?php
/**
 * Flash messages and form state carried across a redirect.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Stores messages per user in a short-lived transient.
 */
final class Notices {

	/**
	 * Seconds a flash message is kept.
	 */
	private const TTL = 120;

	/**
	 * Data pulled for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $current = null;

	/**
	 * Add a message to show after the next redirect.
	 *
	 * @param string $type    success|error.
	 * @param string $message Message text.
	 * @param string $url     Optional link shown after the message. Opens in a new tab.
	 * @param string $label   Text of the link.
	 * @return void
	 */
	public static function add( string $type, string $message, string $url = '', string $label = '' ): void {
		$flash               = self::stored();
		$flash['messages'][] = array(
			'type'    => $type,
			'message' => $message,
			'url'     => $url,
			'label'   => $label,
		);
		self::store( $flash );
	}

	/**
	 * Keep field errors and submitted values so the form can be shown again.
	 *
	 * @param array<string, string> $errors Column => message.
	 * @param array<string, mixed>  $old    Submitted values.
	 * @return void
	 */
	public static function set_form_state( array $errors, array $old ): void {
		$flash           = self::stored();
		$flash['errors'] = $errors;
		$flash['old']    = $old;
		self::store( $flash );
	}

	/**
	 * Messages for this request.
	 *
	 * @return array<int, array{type: string, message: string, url: string, label: string}>
	 */
	public static function messages(): array {
		return self::current()['messages'] ?? array();
	}

	/**
	 * Field errors for this request.
	 *
	 * @return array<string, string>
	 */
	public static function errors(): array {
		return self::current()['errors'] ?? array();
	}

	/**
	 * Submitted values for this request, or null if none.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function old(): ?array {
		return self::current()['old'] ?? null;
	}

	/**
	 * Load and clear the stored flash data once per request.
	 *
	 * @return array<string, mixed>
	 */
	private static function current(): array {
		if ( null === self::$current ) {
			self::$current = self::stored();
			delete_transient( self::key() );
		}

		return self::$current;
	}

	/**
	 * Stored flash data.
	 *
	 * @return array<string, mixed>
	 */
	private static function stored(): array {
		$flash = get_transient( self::key() );

		return is_array( $flash ) ? $flash : array();
	}

	/**
	 * Save flash data.
	 *
	 * @param array<string, mixed> $flash Data.
	 * @return void
	 */
	private static function store( array $flash ): void {
		set_transient( self::key(), $flash, self::TTL );
	}

	/**
	 * Transient key for the current user.
	 *
	 * @return string
	 */
	private static function key(): string {
		return 'be_crm_flash_' . get_current_user_id();
	}
}
