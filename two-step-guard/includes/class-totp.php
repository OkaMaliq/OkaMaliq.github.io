<?php
/**
 * Time-based one-time passwords (RFC 6238). No WordPress dependencies.
 *
 * @package TwoStepGuard
 */

namespace TwoStepGuard;

final class Totp {

	const PERIOD   = 30;
	const DIGITS   = 6;
	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	public static function code( string $secret, int $step, int $digits = self::DIGITS ): string {
		$hash   = hash_hmac( 'sha1', pack( 'J', $step ), $secret, true );
		$offset = ord( $hash[19] ) & 0x0f;
		$number = unpack( 'N', substr( $hash, $offset, 4 ) )[1] & 0x7fffffff;
		return str_pad( (string) ( $number % ( 10 ** $digits ) ), $digits, '0', STR_PAD_LEFT );
	}

	/**
	 * Finds the time step that a code belongs to.
	 *
	 * One step either side is accepted, for phones whose clock is slightly off.
	 * Steps up to $last_used are refused, so a code works only once.
	 *
	 * @return int|null The matching step, or null if the code is wrong.
	 */
	public static function match( string $secret, string $code, int $last_used, int $now ): ?int {
		$current = intdiv( $now, self::PERIOD );
		$found   = null;
		for ( $step = $current - 1; $step <= $current + 1; $step++ ) {
			if ( hash_equals( self::code( $secret, $step ), $code ) && $step > $last_used ) {
				$found = $step;
			}
		}
		return $found;
	}

	public static function base32( string $bytes ): string {
		$bits = '';
		foreach ( str_split( $bytes ) as $byte ) {
			$bits .= str_pad( decbin( ord( $byte ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= self::ALPHABET[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}
		return $out;
	}
}
