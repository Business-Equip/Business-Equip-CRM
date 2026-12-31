<?php
/**
 * Connection to a Gmail mailbox, used only to save drafts in it.
 *
 * Signs in with OAuth 2.0 (authorisation code flow). Google has no permission for
 * drafts alone: the narrowest one also allows sending. This class therefore has no
 * way to send. It can only ask for the mailbox's address and add a draft.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the connection details and tokens, and creates drafts.
 */
final class Gmail_Client {

	/**
	 * Option holding the connection. Secrets in it are encrypted.
	 */
	public const OPTION = 'be_crm_gmail';

	/**
	 * Permission asked for: "Manage drafts and send emails". It cannot read other mail.
	 */
	public const SCOPE = 'https://www.googleapis.com/auth/gmail.compose';

	private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
	private const TOKEN_URL     = 'https://oauth2.googleapis.com/token';
	private const REVOKE_URL    = 'https://oauth2.googleapis.com/revoke';
	private const PROFILE_URL   = 'https://gmail.googleapis.com/gmail/v1/users/me/profile';
	private const DRAFTS_URL    = 'https://gmail.googleapis.com/upload/gmail/v1/users/me/drafts?uploadType=media';

	/**
	 * Values in the option that are encrypted.
	 */
	private const SECRETS = array( 'client_secret', 'access_token', 'refresh_token' );

	/**
	 * The stored connection, with secrets decrypted.
	 *
	 * @return array{client_id: string, client_secret: string, access_token: string, refresh_token: string, expires_at: int, email: string, connected_at: int}
	 */
	public static function settings(): array {
		$stored = get_option( self::OPTION );
		$values = wp_parse_args(
			is_array( $stored ) ? $stored : array(),
			array(
				'client_id'     => '',
				'client_secret' => '',
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'email'         => '',
				'connected_at'  => 0,
			)
		);

		foreach ( self::SECRETS as $key ) {
			$values[ $key ] = Secrets::decrypt( (string) $values[ $key ], self::OPTION );
		}

		return $values;
	}

	/**
	 * Change some of the stored values.
	 *
	 * @param array<string, mixed> $changes Values to change.
	 * @return void
	 */
	private static function store( array $changes ): void {
		$values = array_merge( self::settings(), $changes );
		foreach ( self::SECRETS as $key ) {
			$values[ $key ] = Secrets::encrypt( (string) $values[ $key ], self::OPTION );
		}

		update_option( self::OPTION, $values, false );
	}

	/**
	 * Save the client ID and secret. A different client ID ends the current connection.
	 *
	 * @param string $client_id     Client ID.
	 * @param string $client_secret Client secret, or '' to keep the stored one.
	 * @return void
	 */
	public static function save_credentials( string $client_id, string $client_secret ): void {
		$current = self::settings();
		if ( $client_id !== $current['client_id'] ) {
			self::disconnect();
		}

		self::store(
			array(
				'client_id'     => $client_id,
				'client_secret' => '' !== $client_secret ? $client_secret : $current['client_secret'],
			)
		);
	}

	/**
	 * Whether the client ID and secret have been entered.
	 *
	 * @return bool
	 */
	public static function has_credentials(): bool {
		$settings = self::settings();

		return '' !== $settings['client_id'] && '' !== $settings['client_secret'];
	}

	/**
	 * Whether a mailbox is connected.
	 *
	 * @return bool
	 */
	public static function is_connected(): bool {
		return '' !== self::settings()['refresh_token'];
	}

	/**
	 * Address Google sends the user back to. It must be entered in the Google client exactly as given here.
	 *
	 * @return string
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=be_crm_gmail_callback' );
	}

	/**
	 * Address of Google's sign-in and consent page.
	 *
	 * @param string $state Random value that ties the answer to this user.
	 * @return string
	 */
	public static function authorize_url( string $state ): string {
		return self::AUTHORIZE_URL . '?' . http_build_query(
			array(
				'response_type' => 'code',
				'client_id'     => self::settings()['client_id'],
				'redirect_uri'  => self::redirect_uri(),
				'scope'         => self::SCOPE,
				'state'         => $state,
				// Google only gives a refresh token for offline access, and again only when consent is asked again.
				'access_type'   => 'offline',
				'prompt'        => 'select_account consent',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Link that opens the connected mailbox's drafts in Gmail.
	 *
	 * @return string
	 */
	public static function drafts_url(): string {
		return self::mailbox_url( 'drafts' );
	}

	/**
	 * Finish connecting: swap the code from Google for tokens and look up the mailbox's address.
	 *
	 * @param string $code Authorisation code.
	 * @return true|\WP_Error
	 */
	public static function connect( string $code ) {
		$tokens = self::request_tokens(
			array(
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::redirect_uri(),
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		if ( ! in_array( self::SCOPE, $tokens['scopes'], true ) || '' === $tokens['refresh_token'] ) {
			return new \WP_Error( 'be_crm_gmail_scope', __( 'Not connected: Google did not give permission to manage drafts. Please try again and allow it.', 'business-equip-crm' ) );
		}

		$previous = self::settings();
		unset( $tokens['scopes'] );
		self::store( $tokens );

		// This also shows whether the Gmail API is turned on.
		$profile = self::request( 'GET', self::PROFILE_URL );
		$email   = is_wp_error( $profile ) ? '' : sanitize_email( (string) ( $profile['emailAddress'] ?? '' ) );
		if ( '' === $email ) {
			self::store( array_intersect_key( $previous, array_flip( array( 'access_token', 'refresh_token', 'expires_at', 'email' ) ) ) );
			return is_wp_error( $profile ) ? $profile : self::failed( 200 );
		}

		self::store(
			array(
				'email'        => $email,
				'connected_at' => time(),
			)
		);

		return true;
	}

	/**
	 * End the connection here and at Google. The client ID and secret are kept.
	 *
	 * @return void
	 */
	public static function disconnect(): void {
		$token = self::settings()['refresh_token'];
		if ( '' !== $token ) {
			wp_remote_post(
				self::REVOKE_URL,
				array(
					'timeout' => 20,
					'body'    => array( 'token' => $token ),
				)
			);
		}

		self::store(
			array(
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'email'         => '',
				'connected_at'  => 0,
			)
		);
	}

	/**
	 * Save an email as a draft in the connected mailbox.
	 *
	 * @param string $message Whole email, in RFC 822 format.
	 * @return array{email: string, draft: string}|\WP_Error Links to the email once sent and to the draft until then, '' if Gmail did not say where it is.
	 */
	public static function create_draft( string $message ) {
		$result = self::request( 'POST', self::DRAFTS_URL, $message );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['id'] ) ) {
			return self::failed( 200 );
		}

		$thread = self::thread_number( (string) ( $result['message']['threadId'] ?? '' ) );
		if ( '' === $thread ) {
			return array(
				'email' => '',
				'draft' => '',
			);
		}

		return array(
			'email' => self::mailbox_url( 'all/thread-f:' . $thread ),
			'draft' => self::mailbox_url( 'all?compose=thread-f:' . $thread . '%2Bmsg-a:' . rawurlencode( (string) $result['id'] ) ),
		);
	}

	/**
	 * A conversation's number as Gmail's web addresses have it.
	 *
	 * The API gives it in hexadecimal. Gmail's website wants the same number in decimal,
	 * and says that the conversation could not be loaded otherwise.
	 *
	 * @param string $thread_id Thread ID from the API.
	 * @return string Decimal number, or '' if it is not a thread ID.
	 */
	public static function thread_number( string $thread_id ): string {
		$number = ctype_xdigit( $thread_id ) ? hexdec( $thread_id ) : 0;

		return is_int( $number ) && $number > 0 ? (string) $number : '';
	}

	/**
	 * Address of a place in the connected mailbox.
	 *
	 * @param string $place What comes after the #.
	 * @return string
	 */
	private static function mailbox_url( string $place ): string {
		return 'https://mail.google.com/mail/?authuser=' . rawurlencode( self::settings()['email'] ) . '#' . $place;
	}

	/**
	 * Send a request to the Gmail API. Only used with the two addresses above.
	 *
	 * @param string $method GET or POST.
	 * @param string $url    Address.
	 * @param string $body   Email, for a POST request.
	 * @return array<string, mixed>|\WP_Error Decoded JSON.
	 */
	private static function request( string $method, string $url, string $body = '' ) {
		$response = null;
		foreach ( array( false, true ) as $force_refresh ) {
			$token = self::access_token( $force_refresh );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$args = array(
				'method'  => $method,
				'timeout' => 60,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			);
			if ( 'POST' === $method ) {
				$args['headers']['Content-Type'] = 'message/rfc822';
				$args['body']                    = $body;
			}
			$response = wp_remote_request( $url, $args );

			// An access token can be turned down before it runs out: get a new one, once.
			if ( is_wp_error( $response ) || 401 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				break;
			}
		}

		if ( is_wp_error( $response ) ) {
			return self::unreachable();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $data ) ) {
			return $data;
		}

		$reason = is_array( $data ) ? (string) ( $data['error']['errors'][0]['reason'] ?? '' ) : '';
		if ( 'accessNotConfigured' === $reason ) {
			return new \WP_Error( 'be_crm_gmail_api_off', __( 'The Gmail API is not turned on in your Google Cloud project. Turn it on, wait a few minutes and try again.', 'business-equip-crm' ) );
		}
		if ( 429 === $code || str_contains( $reason, 'LimitExceeded' ) ) {
			return new \WP_Error( 'be_crm_gmail_limit', __( 'Gmail\'s limit on the number of requests has been reached. Please try again later.', 'business-equip-crm' ) );
		}
		if ( 401 === $code || 403 === $code ) {
			return new \WP_Error( 'be_crm_gmail_denied', __( 'Gmail refused access. Please reconnect Gmail under Settings.', 'business-equip-crm' ) );
		}

		return self::failed( $code );
	}

	/**
	 * A working access token. They last an hour and are renewed with the refresh token.
	 *
	 * @param bool $force Renew it even if it has not run out.
	 * @return string|\WP_Error
	 */
	private static function access_token( bool $force = false ) {
		$settings = self::settings();
		if ( '' === $settings['refresh_token'] ) {
			return self::not_connected();
		}
		if ( ! $force && '' !== $settings['access_token'] && $settings['expires_at'] > time() + MINUTE_IN_SECONDS ) {
			return $settings['access_token'];
		}

		$tokens = self::request_tokens(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $settings['refresh_token'],
			)
		);

		if ( is_wp_error( $tokens ) ) {
			if ( 'be_crm_gmail_grant' !== $tokens->get_error_code() ) {
				return $tokens;
			}

			// The connection has ended, for example because access was removed in the Google account.
			self::store(
				array(
					'access_token'  => '',
					'refresh_token' => '',
					'expires_at'    => 0,
				)
			);
			return self::not_connected();
		}

		// Google normally keeps the same refresh token and does not repeat it.
		unset( $tokens['scopes'] );
		if ( '' === $tokens['refresh_token'] ) {
			unset( $tokens['refresh_token'] );
		}
		self::store( $tokens );

		return $tokens['access_token'];
	}

	/**
	 * Ask Google's sign-in service for tokens.
	 *
	 * @param array<string, string> $body Request.
	 * @return array{access_token: string, refresh_token: string, expires_at: int, scopes: string[]}|\WP_Error
	 */
	private static function request_tokens( array $body ) {
		$settings = self::settings();
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => $body + array(
					'client_id'     => $settings['client_id'],
					'client_secret' => $settings['client_secret'],
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::unreachable();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && ! empty( $data['access_token'] ) ) {
			return array(
				'access_token'  => (string) $data['access_token'],
				'refresh_token' => (string) ( $data['refresh_token'] ?? '' ),
				'expires_at'    => time() + (int) ( $data['expires_in'] ?? 3600 ),
				'scopes'        => array_filter( explode( ' ', (string) ( $data['scope'] ?? '' ) ) ),
			);
		}

		$reason = is_array( $data ) ? (string) ( $data['error'] ?? '' ) : '';
		if ( 'invalid_grant' === $reason ) {
			return new \WP_Error( 'be_crm_gmail_grant', __( 'Google did not accept the sign-in. Please try connecting again.', 'business-equip-crm' ) );
		}
		if ( 'invalid_client' === $reason || 'unauthorized_client' === $reason ) {
			return new \WP_Error( 'be_crm_gmail_client', __( 'Google did not recognise the client ID and secret. Please check them under Settings.', 'business-equip-crm' ) );
		}

		return self::failed( $code );
	}

	/**
	 * Error for an answer that makes no sense or has no better explanation.
	 *
	 * @param int $code HTTP status code.
	 * @return \WP_Error
	 */
	private static function failed( int $code ): \WP_Error {
		/* translators: %d: HTTP status code. */
		return new \WP_Error( 'be_crm_gmail_error', sprintf( __( 'Gmail could not answer the request (error %d). Please try again later.', 'business-equip-crm' ), $code ) );
	}

	/**
	 * Error for when there is no working connection.
	 *
	 * @return \WP_Error
	 */
	private static function not_connected(): \WP_Error {
		return new \WP_Error( 'be_crm_gmail_not_connected', __( 'The connection to Gmail has ended. Please reconnect it under Settings.', 'business-equip-crm' ) );
	}

	/**
	 * Error for when Google cannot be reached.
	 *
	 * @return \WP_Error
	 */
	private static function unreachable(): \WP_Error {
		return new \WP_Error( 'be_crm_gmail_unreachable', __( 'Gmail could not be reached. Please try again later.', 'business-equip-crm' ) );
	}
}
