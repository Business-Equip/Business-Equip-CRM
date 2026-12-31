<?php
/**
 * Encryption for connection details kept in the options table.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets with the site's own keys, so a copy of the database alone does not give access.
 */
final class Secrets {

	/**
	 * Encrypt a secret.
	 *
	 * @param string $value   Secret.
	 * @param string $context What it belongs to, such as the option name. Needed again to decrypt it.
	 * @return string
	 */
	public static function encrypt( string $value, string $context ): string {
		if ( '' === $value ) {
			return '';
		}

		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores binary data as text.
		return base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, self::key( $context ) ) );
	}

	/**
	 * Decrypt a secret.
	 *
	 * @param string $value   Encrypted secret.
	 * @param string $context What it belongs to, as given to encrypt().
	 * @return string '' if it cannot be read, for example because the keys in wp-config.php have changed.
	 */
	public static function decrypt( string $value, string $context ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Stored by encrypt().
		$raw = base64_decode( $value, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return '';
		}

		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key( $context )
		);

		return false === $plain ? '' : $plain;
	}

	/**
	 * Key for encrypting secrets, from the site's own keys in wp-config.php.
	 *
	 * @param string $context What the secret belongs to.
	 * @return string
	 */
	private static function key( string $context ): string {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . $context, true );
	}
}
