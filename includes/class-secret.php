<?php
/**
 * Symmetric encryption for at-rest secrets (e.g. third-party API keys).
 *
 * Keys are derived per-site from the WordPress AUTH_KEY / SECURE_AUTH_KEY salts,
 * so a database dump alone never discloses a stored secret. Values are tagged
 * with a version prefix so plaintext (legacy / constant-provided) values are
 * transparently passed through on read.
 *
 * Prefers libsodium (bundled in PHP 7.2+), falling back to OpenSSL AES-256-GCM.
 *
 * @package EMCP_Tools
 * @since   3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypt / decrypt short secrets at rest.
 *
 * @since 3.1.0
 */
class EMCP_Tools_Secret {

	/** Token prefix marking an EMCP-encrypted value. */
	const PREFIX = 'emcps1:';

	/** WordPress's placeholder in wp-config-sample.php. */
	private const SAMPLE = 'put your unique phrase here';

	/** @var string[]|null AUTH_KEY and SECURE_AUTH_KEY. Tests replace them. */
	public static $constants = null;

	/** @var string|null Path of the key file. Tests replace it. */
	public static $file = null;

	/**
	 * AUTH_KEY and SECURE_AUTH_KEY as wp-config.php sets them, '' when it does not.
	 *
	 * @since 3.24.1
	 * @return string[]
	 */
	public static function constants(): array {
		return self::$constants ?? array( defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '', defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '' );
	}

	/**
	 * Pure: one of the two keys is set and is not WordPress's sample text.
	 *
	 * @since 3.24.1
	 * @param string $auth   AUTH_KEY.
	 * @param string $secure SECURE_AUTH_KEY.
	 * @return bool
	 */
	public static function is_private_key( string $auth, string $secure ): bool {
		return array() !== array_diff( array( trim( $auth ), trim( $secure ) ), array( '', self::SAMPLE ) );
	}

	/**
	 * Whether AUTH_KEY itself is private, which is all AI Chat's encryption uses, and
	 * so everything on this site is encrypted with keys from wp-config.php.
	 *
	 * @since 3.24.1
	 * @return bool
	 */
	public static function has_private_constants(): bool {
		return self::is_private_key( self::constants()[0], '' );
	}

	/**
	 * Whether what encrypt() returns now can be read only with a key outside the
	 * database. False when wp-config.php has none and the key file cannot be written.
	 *
	 * @since 3.24.1
	 * @return bool
	 */
	public static function has_private_key(): bool {
		return self::is_private_key( ...self::constants() ) || '' !== self::file_key( true );
	}

	/**
	 * The key for sites without keys in wp-config.php. It lies in a PHP file that prints
	 * nothing, because the keys WordPress makes up for such sites lie in the database,
	 * next to the secrets. A damaged file is left alone: a new key would lose the values.
	 *
	 * @since 3.24.1
	 * @param bool $create Write the file when there is none.
	 * @return string 64 hex characters, '' without one.
	 */
	public static function file_key( bool $create = false ): string {
		if ( null === self::$file && ! defined( 'WP_CONTENT_DIR' ) ) {
			return '';
		}
		$file = self::$file ?? rtrim( WP_CONTENT_DIR, '/\\' ) . '/emcp-key.php';
		for ( $try = 0; $try < 5; $try++ ) {
			clearstatcache( true, $file );
			if ( is_file( $file ) ) {
				$text = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				if ( is_string( $text ) && 1 === preg_match( '/^key:([0-9a-f]{64})$/m', $text, $m ) ) {
					return $m[1];
				}
				usleep( 20000 ); // Another request may be writing it.
				continue;
			}
			if ( ! $create ) {
				return '';
			}
			$handle = @fopen( $file, 'x' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- 'x' never replaces a key.
			if ( ! $handle ) {
				if ( is_file( $file ) ) {
					continue;
				}
				return '';
			}
			$text = "<?php exit; /* EMCP Tools encrypts saved keys with this. Without this file they must be entered again.\nkey:" . bin2hex( random_bytes( 32 ) ) . "\n*/\n";
			$done = strlen( $text ) === fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$done = fclose( $handle ) && $done; // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $done ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				return '';
			}
		}
		return '';
	}

	/**
	 * A raw 32-byte key.
	 *
	 * @param string $material What it is made from.
	 * @return string
	 */
	private static function derive( string $material ): string {
		$material .= 'emcp-tools-secret-v1';
		return function_exists( 'sodium_crypto_generichash' ) ? sodium_crypto_generichash( $material, '', 32 ) : hash( 'sha256', $material, true );
	}

	/**
	 * The key new values are encrypted with.
	 *
	 * @return string Raw 32-byte key.
	 */
	private static function key(): string {
		$constants = self::constants();
		if ( ! self::is_private_key( ...$constants ) ) {
			$file = self::file_key( true );
			if ( '' !== $file ) {
				return self::derive( $file );
			}
		}
		return self::derive( implode( '', $constants ) );
	}

	/**
	 * Every key a stored value can have: today's first, then the file's (wp-config.php
	 * got its keys later) and the public ones older versions used without keys.
	 *
	 * @return string[]
	 */
	private static function keys(): array {
		$file = self::file_key();
		return array_unique( array_merge( array( self::key() ), '' !== $file ? array( self::derive( $file ) ) : array(), array( self::derive( implode( '', self::constants() ) ), self::derive( '' ), self::derive( self::SAMPLE . self::SAMPLE ) ) ) );
	}

	/**
	 * The value encrypted with today's key, or null when nothing has to change.
	 *
	 * @since 3.24.1
	 * @param string $token Stored value.
	 * @return string|null
	 */
	public static function reseal( string $token ): ?string {
		if ( ! self::is_encrypted( $token ) || ! self::has_private_key() || '' !== self::open( $token, self::key() ) ) {
			return null;
		}
		$plain = self::decrypt_if_needed( $token );
		return '' === $plain || self::is_encrypted( $plain ) ? null : self::encrypt( $plain );
	}

	/**
	 * Encrypt a plaintext secret. Empty input returns '' (nothing to store).
	 *
	 * @param string $plain Plaintext secret.
	 * @return string Opaque token (or plaintext if no crypto backend exists).
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$key = self::key();

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
			return self::PREFIX . 's:' . base64_encode( $nonce . $cipher );
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $cipher ) {
				return self::PREFIX . 'o:' . base64_encode( $iv . $tag . $cipher );
			}
		}

		// No crypto backend available — store as-is rather than lose the key.
		return $plain;
	}

	/**
	 * Decrypt a token produced by encrypt(). A non-token (plaintext) value is
	 * returned unchanged so legacy/constant values keep working.
	 *
	 * @param string $token Stored value.
	 * @return string Plaintext, or '' when a real token fails to decrypt.
	 */
	public static function decrypt( string $token ): string {
		if ( ! self::is_encrypted( $token ) ) {
			return $token;
		}
		foreach ( self::keys() as $key ) {
			$plain = self::open( $token, $key );
			if ( '' !== $plain ) {
				return $plain;
			}
		}
		return '';
	}

	/**
	 * Open a token with one key.
	 *
	 * @param string $token Encrypted token.
	 * @param string $key   Raw key.
	 * @return string Plaintext, '' when the key does not fit.
	 */
	private static function open( string $token, string $key ): string {
		$body = substr( $token, strlen( self::PREFIX ) );
		$algo = substr( $body, 0, 2 );
		$data = base64_decode( substr( $body, 2 ), true );
		if ( false === $data || '' === $data ) {
			return '';
		}

		if ( 's:' === $algo && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$nb = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			if ( strlen( $data ) <= $nb ) {
				return '';
			}
			$plain = sodium_crypto_secretbox_open( substr( $data, $nb ), substr( $data, 0, $nb ), $key );
			return is_string( $plain ) ? $plain : '';
		}

		if ( 'o:' === $algo && function_exists( 'openssl_decrypt' ) ) {
			if ( strlen( $data ) <= 28 ) {
				return '';
			}
			$plain = openssl_decrypt( substr( $data, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $data, 0, 12 ), substr( $data, 12, 16 ) );
			return is_string( $plain ) ? $plain : '';
		}

		return '';
	}

	/**
	 * @param string $value Stored value.
	 * @return bool Whether the value is an EMCP-encrypted token.
	 */
	public static function is_encrypted( string $value ): bool {
		return 0 === strncmp( $value, self::PREFIX, strlen( self::PREFIX ) );
	}

	/**
	 * Decrypt when the value is a token; otherwise return it unchanged.
	 *
	 * Unwraps repeatedly (bounded) so a value that was accidentally encrypted
	 * more than once — e.g. a Settings-API sanitize callback that fired twice —
	 * still resolves to its real plaintext. Stops on the first non-token or on a
	 * decrypt failure.
	 *
	 * @param string $value Stored value (encrypted token or plaintext).
	 * @return string Plaintext.
	 */
	public static function decrypt_if_needed( string $value ): string {
		$guard = 0;
		while ( self::is_encrypted( $value ) && $guard++ < 8 ) {
			$next = self::decrypt( $value );
			if ( '' === $next ) {
				break;
			}
			$value = $next;
		}
		return $value;
	}
}
