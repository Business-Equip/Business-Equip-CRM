<?php
/**
 * Read-only connection to the Xero Accounting API.
 *
 * Signs in with OAuth 2.0 (authorisation code flow). Only read permissions are
 * ever requested, a connection that carries any other permission is refused, and
 * the only request this class can send to Xero's accounting data is GET.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the connection details and tokens, and reads from Xero.
 */
final class Xero_Client {

	/**
	 * Option holding the connection. Secrets in it are encrypted.
	 */
	public const OPTION = 'be_crm_xero';

	/**
	 * Permissions asked for. All read-only; offline_access keeps the connection alive between visits.
	 */
	public const SCOPES = array( 'offline_access', 'accounting.invoices.read', 'accounting.contacts.read', 'accounting.settings.read' );

	/**
	 * Sign-in permissions Xero may add, which give no access to accounting data.
	 */
	private const HARMLESS_SCOPES = array( 'openid', 'profile', 'email' );

	private const AUTHORIZE_URL = 'https://login.xero.com/identity/connect/authorize';
	private const TOKEN_URL     = 'https://identity.xero.com/connect/token';
	private const REVOKE_URL    = 'https://identity.xero.com/connect/revocation';
	private const API_URL       = 'https://api.xero.com/';

	/**
	 * Records asked for at a time, and the most pages read. Xero allows up to 1,000 records.
	 */
	private const PAGE_SIZE = 500;
	private const MAX_PAGES = 200;

	/**
	 * Values in the option that are encrypted.
	 */
	private const SECRETS = array( 'client_secret', 'access_token', 'refresh_token' );

	/**
	 * The stored connection, with secrets decrypted.
	 *
	 * @return array{client_id: string, client_secret: string, access_token: string, refresh_token: string, expires_at: int, tenant_id: string, tenant_name: string, short_code: string, tenants: array<string, string>, connected_at: int}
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
				'tenant_id'     => '',
				'tenant_name'   => '',
				'short_code'    => '',
				'tenants'       => array(),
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
	 * Save the app's client ID and secret. Different details end the current connection.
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
	 * Whether Xero is connected and an organisation in it is chosen.
	 *
	 * @return bool
	 */
	public static function is_connected(): bool {
		$settings = self::settings();

		return '' !== $settings['refresh_token'] && '' !== $settings['tenant_id'];
	}

	/**
	 * Address Xero sends the user back to. It must be entered in the Xero app exactly as given here.
	 *
	 * @return string
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=be_crm_xero_callback' );
	}

	/**
	 * Address of Xero's sign-in and consent page.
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
				'scope'         => implode( ' ', self::SCOPES ),
				'state'         => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Finish connecting: swap the code from Xero for tokens and look up the Xero organisations.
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

		// Xero adds new permissions to those already given to an app, so an app also used elsewhere could bring write access.
		$extra = array_diff( $tokens['scopes'], self::SCOPES, self::HARMLESS_SCOPES );
		if ( $extra ) {
			self::revoke( $tokens['refresh_token'] );

			return new \WP_Error(
				'be_crm_xero_scope',
				/* translators: %s: list of permissions. */
				sprintf( __( 'Not connected: this Xero app already has more than read-only access (%s). Create a separate Xero app just for the CRM and use its details here.', 'business-equip-crm' ), implode( ', ', $extra ) )
			);
		}

		unset( $tokens['scopes'] );
		self::store( $tokens );

		$connections = self::get( 'connections', array(), false );
		if ( is_wp_error( $connections ) ) {
			self::disconnect();
			return $connections;
		}

		$tenants = array();
		foreach ( $connections as $connection ) {
			if ( is_array( $connection ) && 'ORGANISATION' === ( $connection['tenantType'] ?? '' ) ) {
				$tenants[ (string) $connection['tenantId'] ] = sanitize_text_field( (string) ( $connection['tenantName'] ?? '' ) );
			}
		}
		if ( ! $tenants ) {
			self::disconnect();
			return new \WP_Error( 'be_crm_xero_no_organisation', __( 'Not connected: no Xero organisation was chosen. Please try again and pick your organisation.', 'business-equip-crm' ) );
		}

		$previous = self::settings()['tenant_id'];
		self::store(
			array(
				'tenants'      => $tenants,
				'tenant_id'    => '',
				'tenant_name'  => '',
				'connected_at' => time(),
			)
		);

		if ( isset( $tenants[ $previous ] ) ) {
			self::choose_tenant( $previous );
		} elseif ( 1 === count( $tenants ) ) {
			self::choose_tenant( (string) array_key_first( $tenants ) );
		}

		return true;
	}

	/**
	 * Choose which of the connected Xero organisations to read.
	 *
	 * @param string $tenant_id Xero organisation (tenant) ID.
	 * @return bool False when it is not one of the connected ones.
	 */
	public static function choose_tenant( string $tenant_id ): bool {
		$tenants = self::settings()['tenants'];
		if ( ! isset( $tenants[ $tenant_id ] ) ) {
			return false;
		}

		self::store(
			array(
				'tenant_id'   => $tenant_id,
				'tenant_name' => $tenants[ $tenant_id ],
				'short_code'  => '',
			)
		);
		Xero_Sync::connected();

		// Needed for links that open the right organisation in Xero. Everything else works without it.
		$result = self::get( 'api.xro/2.0/Organisation' );
		if ( ! is_wp_error( $result ) ) {
			self::store( array( 'short_code' => sanitize_text_field( (string) ( $result['Organisations'][0]['ShortCode'] ?? '' ) ) ) );
		}

		return true;
	}

	/**
	 * End the connection here and at Xero. The client ID and secret are kept.
	 *
	 * @return void
	 */
	public static function disconnect(): void {
		$token = self::settings()['refresh_token'];
		if ( '' !== $token ) {
			self::revoke( $token );
		}

		self::store(
			array(
				'access_token'  => '',
				'refresh_token' => '',
				'expires_at'    => 0,
				'tenant_id'     => '',
				'tenant_name'   => '',
				'short_code'    => '',
				'tenants'       => array(),
				'connected_at'  => 0,
			)
		);
		Xero_Sync::clear();
	}

	/**
	 * Read from Xero. This is the only way the CRM calls the API, and it only sends GET requests.
	 *
	 * @param string                $path        Path, e.g. api.xro/2.0/Invoices.
	 * @param array<string, string> $query       Query parameters.
	 * @param bool                  $with_tenant Whether the request is for the chosen Xero organisation.
	 * @param int                   $since       Only records changed since this time, or 0 for all.
	 * @return array<int|string, mixed>|\WP_Error Decoded JSON.
	 */
	public static function get( string $path, array $query = array(), bool $with_tenant = true, int $since = 0 ) {
		$answer = self::fetch( $path, $query, $with_tenant, $since );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 304 === $answer['code'] ) {
			return array();
		}

		$body = json_decode( $answer['body'], true );

		return is_array( $body ) ? $body : self::failed( $answer['code'] );
	}

	/**
	 * Read an invoice as a PDF file, as Xero would send it to the customer.
	 *
	 * @param string $invoice_id Invoice ID.
	 * @return string|\WP_Error Contents of the file.
	 */
	public static function invoice_pdf( string $invoice_id ) {
		$answer = self::fetch( 'api.xro/2.0/Invoices/' . rawurlencode( $invoice_id ), array(), true, 0, 'application/pdf' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		return str_starts_with( $answer['body'], '%PDF' ) ? $answer['body'] : self::failed( $answer['code'] );
	}

	/**
	 * Send a GET request to Xero.
	 *
	 * @param string                $path        Path.
	 * @param array<string, string> $query       Query parameters.
	 * @param bool                  $with_tenant Whether the request is for the chosen Xero organisation.
	 * @param int                   $since       Only records changed since this time, or 0 for all.
	 * @param string                $accept      Type of answer wanted.
	 * @return array{code: int, body: string}|\WP_Error The code is 200 or 304.
	 */
	private static function fetch( string $path, array $query, bool $with_tenant, int $since, string $accept = 'application/json' ) {
		$url = self::API_URL . $path;
		if ( $query ) {
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$response = null;
		foreach ( array( false, true ) as $force_refresh ) {
			$token = self::access_token( $force_refresh );
			if ( is_wp_error( $token ) ) {
				return $token;
			}

			$headers = array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => $accept,
			);
			if ( $with_tenant ) {
				$headers['Xero-Tenant-Id'] = self::settings()['tenant_id'];
			}
			if ( $since > 0 ) {
				$headers['If-Modified-Since'] = gmdate( 'Y-m-d\TH:i:s', $since );
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 20,
					'headers' => $headers,
				)
			);

			// An access token can be turned down before it runs out: get a new one, once.
			if ( is_wp_error( $response ) || 401 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				break;
			}
		}

		if ( is_wp_error( $response ) ) {
			return self::unreachable();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code || 304 === $code ) {
			return array(
				'code' => $code,
				'body' => wp_remote_retrieve_body( $response ),
			);
		}

		if ( 401 === $code || 403 === $code ) {
			return new \WP_Error( 'be_crm_xero_denied', __( 'Xero refused access. Please reconnect Xero under Settings.', 'business-equip-crm' ) );
		}
		if ( 429 === $code ) {
			return new \WP_Error( 'be_crm_xero_limit', __( 'Xero\'s limit on the number of requests has been reached. Please try again later.', 'business-equip-crm' ) );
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
		return new \WP_Error( 'be_crm_xero_error', sprintf( __( 'Xero could not answer the request (error %d). Please try again later.', 'business-equip-crm' ), $code ) );
	}

	/**
	 * Read every page of a list from Xero.
	 *
	 * @param string                $name    Endpoint, which is also the name of the list in the answer.
	 * @param array<string, string> $query   Query parameters.
	 * @param callable              $on_page Receives the records of each page.
	 * @param int                   $since   Only records changed since this time, or 0 for all.
	 * @return int|\WP_Error Number of records there are, according to Xero.
	 */
	public static function get_pages( string $name, array $query, callable $on_page, int $since = 0 ) {
		$total = 0;
		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$query['page']     = (string) $page;
			$query['pageSize'] = (string) self::PAGE_SIZE;

			$result = self::get( 'api.xro/2.0/' . $name, $query, true, $since );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$rows   = array_values( array_filter( (array) ( $result[ $name ] ?? array() ), 'is_array' ) );
			$total += count( $rows );
			$on_page( $rows );

			// Without a page count, a page that is not full is the last one.
			$pages = (int) ( $result['pagination']['pageCount'] ?? ( count( $rows ) < self::PAGE_SIZE ? $page : $page + 1 ) );
			if ( ! $rows || $page >= $pages ) {
				return (int) ( $result['pagination']['itemCount'] ?? $total );
			}
		}

		// Never treat part of a list as all of it.
		return new \WP_Error( 'be_crm_xero_too_many', __( 'There are too many records in Xero to read.', 'business-equip-crm' ) );
	}

	/**
	 * A working access token. They last 30 minutes and are renewed with the refresh token.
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
			if ( 'be_crm_xero_grant' !== $tokens->get_error_code() ) {
				return $tokens;
			}

			// Another page view may have renewed the tokens at the same moment.
			wp_cache_delete( self::OPTION, 'options' );
			$latest = self::settings();
			if ( '' !== $latest['refresh_token'] && $latest['refresh_token'] !== $settings['refresh_token'] ) {
				return $latest['access_token'];
			}

			// The connection has ended: unused for 60 days, or removed in Xero. Keep the chosen organisation for reconnecting.
			self::store(
				array(
					'access_token'  => '',
					'refresh_token' => '',
					'expires_at'    => 0,
				)
			);
			return self::not_connected();
		}

		unset( $tokens['scopes'] );
		self::store( $tokens );

		return $tokens['access_token'];
	}

	/**
	 * Ask Xero's sign-in service for tokens.
	 *
	 * @param array<string, string> $body Request.
	 * @return array{access_token: string, refresh_token: string, expires_at: int, scopes: string[]}|\WP_Error
	 */
	private static function request_tokens( array $body ) {
		$response = self::identity_request( self::TOKEN_URL, $body );
		if ( is_wp_error( $response ) ) {
			return self::unreachable();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && ! empty( $data['access_token'] ) && ! empty( $data['refresh_token'] ) ) {
			return array(
				'access_token'  => (string) $data['access_token'],
				'refresh_token' => (string) $data['refresh_token'],
				'expires_at'    => time() + (int) ( $data['expires_in'] ?? 1800 ),
				'scopes'        => array_filter( explode( ' ', (string) ( $data['scope'] ?? '' ) ) ),
			);
		}

		$reason = is_array( $data ) ? (string) ( $data['error'] ?? '' ) : '';
		if ( 'invalid_grant' === $reason ) {
			return new \WP_Error( 'be_crm_xero_grant', __( 'Xero did not accept the sign-in. Please try connecting again.', 'business-equip-crm' ) );
		}
		if ( 'invalid_client' === $reason || 'unauthorized_client' === $reason ) {
			return new \WP_Error( 'be_crm_xero_client', __( 'Xero did not recognise the client ID and secret. Please check them under Settings.', 'business-equip-crm' ) );
		}

		/* translators: %d: HTTP status code. */
		return new \WP_Error( 'be_crm_xero_error', sprintf( __( 'Xero could not answer the request (error %d). Please try again later.', 'business-equip-crm' ), $code ) );
	}

	/**
	 * Cancel a refresh token, which also removes the app's connection in Xero.
	 *
	 * @param string $refresh_token Refresh token.
	 * @return void
	 */
	private static function revoke( string $refresh_token ): void {
		self::identity_request( self::REVOKE_URL, array( 'token' => $refresh_token ) );
	}

	/**
	 * Send a request to Xero's sign-in service, which has no access to accounting data.
	 *
	 * @param string                $url  Address.
	 * @param array<string, string> $body Form values.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function identity_request( string $url, array $body ) {
		$settings = self::settings();

		return wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
					'Authorization' => 'Basic ' . base64_encode( $settings['client_id'] . ':' . $settings['client_secret'] ),
				),
				'body'    => $body,
			)
		);
	}

	/**
	 * Error for when there is no working connection.
	 *
	 * @return \WP_Error
	 */
	private static function not_connected(): \WP_Error {
		return new \WP_Error( 'be_crm_xero_not_connected', __( 'The connection to Xero has ended. Please reconnect it under Settings.', 'business-equip-crm' ) );
	}

	/**
	 * Error for when Xero cannot be reached.
	 *
	 * @return \WP_Error
	 */
	private static function unreachable(): \WP_Error {
		return new \WP_Error( 'be_crm_xero_unreachable', __( 'Xero could not be reached. Please try again later.', 'business-equip-crm' ) );
	}
}
