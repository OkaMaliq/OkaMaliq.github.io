<?php
/**
 * A user's two-step settings, and checking codes against them.
 *
 * @package TwoStepGuard
 */

namespace TwoStepGuard;

use WP_Error;

final class Account {

	const META         = '_two_step_guard';
	const META_PENDING = '_two_step_guard_pending';
	const MAX_FAILURES = 5;
	const LOCK_SECONDS = 15 * MINUTE_IN_SECONDS;
	const CODE_COUNT   = 10;

	public static function is_enabled( int $user_id ): bool {
		return ! empty( self::data( $user_id )['secret'] );
	}

	public static function codes_left( int $user_id ): int {
		return count( self::data( $user_id )['codes'] ?? array() );
	}

	/** Returns the secret being set up, creating one if there is none. */
	public static function pending_secret( int $user_id ): string {
		$secret = self::decrypt( (string) get_user_meta( $user_id, self::META_PENDING, true ) );
		if ( null === $secret ) {
			$secret = random_bytes( 20 );
			update_user_meta( $user_id, self::META_PENDING, self::encrypt( $secret ) );
		}
		return $secret;
	}

	/**
	 * Turns two-step login on, once the user proves that their app works.
	 *
	 * @return string[]|WP_Error New recovery codes.
	 */
	public static function enable( int $user_id, string $code ) {
		if ( self::is_enabled( $user_id ) ) {
			return new WP_Error( 'already_on', __( 'Two-step login is already on.', 'two-step-guard' ) );
		}
		$secret = self::pending_secret( $user_id );
		$step   = Totp::match( $secret, self::clean( $code ), 0, time() );
		if ( null === $step ) {
			return new WP_Error( 'wrong_code', __( 'That code is not right. Check that the time on your phone is correct, then try the newest code.', 'two-step-guard' ) );
		}
		list( $codes, $hashes ) = self::new_codes();
		update_user_meta(
			$user_id,
			self::META,
			array(
				'secret' => self::encrypt( $secret ),
				'last'   => $step,
				'codes'  => $hashes,
				'fails'  => 0,
				'locked' => 0,
			)
		);
		delete_user_meta( $user_id, self::META_PENDING );
		return $codes;
	}

	public static function disable( int $user_id ): void {
		delete_user_meta( $user_id, self::META );
		delete_user_meta( $user_id, self::META_PENDING );
	}

	/** @return string[] New recovery codes. The old ones stop working. */
	public static function replace_codes( int $user_id ): array {
		list( $codes, $hashes ) = self::new_codes();
		$data                   = self::data( $user_id );
		$data['codes']          = $hashes;
		update_user_meta( $user_id, self::META, $data );
		return $codes;
	}

	/**
	 * Checks an app code or a recovery code.
	 *
	 * A database lock makes simultaneous attempts wait for each other. Without it,
	 * parallel requests could get past the attempt limit or use one code twice.
	 *
	 * @return true|WP_Error
	 */
	public static function verify( int $user_id, string $input ) {
		global $wpdb;
		$lock = 'tsg_' . md5( DB_NAME . $wpdb->base_prefix ) . '_' . $user_id;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock cannot be cached.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return new WP_Error( 'busy', __( 'Please try again in a moment.', 'two-step-guard' ) );
		}
		try {
			// Another request may have changed the settings while this one waited.
			wp_cache_delete( $user_id, 'user_meta' );
			return self::verify_locked( $user_id, self::clean( $input ) );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function verify_locked( int $user_id, string $code ) {
		$data = self::data( $user_id );
		$now  = time();
		if ( empty( $data['secret'] ) ) {
			return new WP_Error( 'not_enabled', __( 'Two-step login is not on for this account.', 'two-step-guard' ) );
		}
		if ( $data['locked'] > $now ) {
			$minutes = (int) ceil( ( $data['locked'] - $now ) / MINUTE_IN_SECONDS );
			return new WP_Error(
				'locked',
				/* translators: %d: number of minutes. */
				sprintf( _n( 'Too many wrong codes. Try again in %d minute.', 'Too many wrong codes. Try again in %d minutes.', $minutes, 'two-step-guard' ), $minutes )
			);
		}

		$valid = false;
		if ( preg_match( '/^\d{6}$/', $code ) ) {
			$secret = self::decrypt( $data['secret'] );
			$step   = null === $secret ? null : Totp::match( $secret, $code, $data['last'], $now );
			if ( null !== $step ) {
				$data['last'] = $step;
				$valid        = true;
			}
		} else {
			$index = array_search( hash( 'sha256', $code ), $data['codes'], true );
			if ( false !== $index ) {
				unset( $data['codes'][ $index ] );
				$valid = true;
			}
		}

		if ( $valid ) {
			$data['fails'] = 0;
		} elseif ( ++$data['fails'] >= self::MAX_FAILURES ) {
			$data['fails']  = 0;
			$data['locked'] = $now + self::LOCK_SECONDS;
		}
		update_user_meta( $user_id, self::META, $data );

		return $valid ? true : new WP_Error( 'wrong_code', __( 'That code is not right, or it was already used.', 'two-step-guard' ) );
	}

	private static function data( int $user_id ): array {
		$data = get_user_meta( $user_id, self::META, true );
		return is_array( $data ) ? $data : array();
	}

	private static function clean( string $code ): string {
		return strtoupper( preg_replace( '/[\s\-]+/', '', $code ) );
	}

	/** Creates 80-bit random codes. Only their hashes are stored. */
	private static function new_codes(): array {
		$codes  = array();
		$hashes = array();
		for ( $i = 0; $i < self::CODE_COUNT; $i++ ) {
			$code     = Totp::base32( random_bytes( 10 ) );
			$codes[]  = implode( '-', str_split( $code, 4 ) );
			$hashes[] = hash( 'sha256', $code );
		}
		return array( $codes, $hashes );
	}

	/* Secrets are encrypted with a key from wp-config.php, so a leaked database alone does not reveal them. */

	private static function key(): string {
		return sodium_crypto_generichash( 'two-step-guard' . wp_salt( 'secure_auth' ) );
	}

	private static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Binary data in a text column.
	}

	private static function decrypt( string $stored ): ?string {
		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
		return false === $plain ? null : $plain;
	}
}
