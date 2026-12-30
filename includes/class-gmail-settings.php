<?php
/**
 * Gmail section of the Settings screen: connection details, connecting and disconnecting.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an administrator connect the CRM to a Gmail mailbox.
 */
final class Gmail_Settings {

	/**
	 * Capability needed to change the connection. Other CRM users only see its status.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * Seconds allowed for signing in to Google.
	 */
	private const STATE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_settings_sections', array( $this, 'section' ), 20 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
		add_action( 'admin_post_be_crm_gmail_callback', array( $this, 'callback' ) );
	}

	/**
	 * Address of the Gmail section on the Settings screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return Router::url( 'settings' ) . '#be-crm-gmail';
	}

	/**
	 * Whether the current user may change the connection.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return Plugin::current_user_can_manage() && current_user_can( self::CAPABILITY );
	}

	/**
	 * Show the Gmail section.
	 *
	 * @return void
	 */
	public function section(): void {
		$settings = Gmail_Client::settings();

		View::output(
			'gmail-settings',
			array(
				'can_manage'      => self::can_manage(),
				'client_id'       => $settings['client_id'],
				'has_secret'      => '' !== $settings['client_secret'],
				'has_credentials' => Gmail_Client::has_credentials(),
				'connected'       => Gmail_Client::is_connected(),
				'email'           => $settings['email'],
				'connected_at'    => (int) $settings['connected_at'],
				'redirect_uri'    => Gmail_Client::redirect_uri(),
			)
		);
	}

	/**
	 * Register the connection's form handlers.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		if ( self::can_manage() ) {
			$operations['gmail_save']       = array( $this, 'save' );
			$operations['gmail_connect']    = array( $this, 'connect' );
			$operations['gmail_disconnect'] = array( $this, 'disconnect' );
		}

		return $operations;
	}

	/**
	 * Save the client ID and secret (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function save(): string {
		$client_id = isset( $_POST['be_crm_gmail_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_gmail_client_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$secret    = isset( $_POST['be_crm_gmail_client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_gmail_client_secret'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		if ( '' === $client_id || ( '' === $secret && '' === Gmail_Client::settings()['client_secret'] ) ) {
			Notices::add( 'error', __( 'Please enter both the client ID and the client secret.', 'business-equip-crm' ) );
			return self::url();
		}

		Gmail_Client::save_credentials( $client_id, $secret );
		Notices::add( 'success', __( 'Gmail connection details saved.', 'business-equip-crm' ) );

		return self::url();
	}

	/**
	 * Send the user to Google to sign in and approve access (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function connect(): string {
		if ( ! Gmail_Client::has_credentials() ) {
			Notices::add( 'error', __( 'Please enter both the client ID and the client secret.', 'business-equip-crm' ) );
			return self::url();
		}

		$state = wp_generate_password( 40, false );
		set_transient(
			self::state_key(),
			array(
				'state'  => $state,
				'return' => self::url(),
			),
			self::STATE_TTL
		);

		// The controller only redirects to this site and hosts on this list.
		add_filter(
			'allowed_redirect_hosts',
			static fn( array $hosts ): array => array_merge( $hosts, array( 'accounts.google.com' ) )
		);

		return Gmail_Client::authorize_url( $state );
	}

	/**
	 * Handle the user coming back from Google.
	 *
	 * @return void
	 */
	public function callback(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'Sorry, you do not have permission to do that.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$expected = get_transient( self::state_key() );
		delete_transient( self::state_key() );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The state value, checked below, does the job of a nonce.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable

		if ( ! is_array( $expected ) || '' === $state || ! hash_equals( (string) $expected['state'], $state ) ) {
			wp_die( esc_html__( 'This Google sign-in has expired. Please go back to the CRM settings and press Connect to Gmail again.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		if ( '' === $code ) {
			Notices::add( 'error', __( 'Gmail was not connected: access was not approved.', 'business-equip-crm' ) );
		} else {
			$result = Gmail_Client::connect( $code );
			if ( is_wp_error( $result ) ) {
				Notices::add( 'error', $result->get_error_message() );
			} else {
				/* translators: %s: email address. */
				Notices::add( 'success', sprintf( __( 'Connected to %s in Gmail.', 'business-equip-crm' ), Gmail_Client::settings()['email'] ) );
			}
		}

		wp_safe_redirect( (string) $expected['return'] );
		exit;
	}

	/**
	 * End the connection (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function disconnect(): string {
		Gmail_Client::disconnect();
		Notices::add( 'success', __( 'Gmail disconnected.', 'business-equip-crm' ) );

		return self::url();
	}

	/**
	 * Transient key for the current user's sign-in.
	 *
	 * @return string
	 */
	private static function state_key(): string {
		return 'be_crm_gmail_state_' . get_current_user_id();
	}
}
