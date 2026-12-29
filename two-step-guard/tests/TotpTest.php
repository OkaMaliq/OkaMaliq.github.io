<?php
use PHPUnit\Framework\TestCase;
use TwoStepGuard\Totp;

require_once __DIR__ . '/../includes/class-totp.php';

final class TotpTest extends TestCase {

	const SECRET = '12345678901234567890';

	/** Test values published in RFC 6238, appendix B. */
	public static function rfc_values(): array {
		return array(
			array( 59, '94287082' ),
			array( 1111111109, '07081804' ),
			array( 1111111111, '14050471' ),
			array( 1234567890, '89005924' ),
			array( 2000000000, '69279037' ),
			array( 20000000000, '65353130' ),
		);
	}

	/** @dataProvider rfc_values */
	public function test_matches_the_standard( int $time, string $expected ): void {
		$this->assertSame( $expected, Totp::code( self::SECRET, intdiv( $time, 30 ), 8 ) );
	}

	public function test_accepts_one_step_of_clock_drift_only(): void {
		$now  = 1111111111;
		$step = intdiv( $now, 30 );
		foreach ( array( -2 => null, -1 => $step - 1, 0 => $step, 1 => $step + 1, 2 => null ) as $drift => $expected ) {
			$this->assertSame( $expected, Totp::match( self::SECRET, Totp::code( self::SECRET, $step + $drift ), 0, $now ) );
		}
	}

	public function test_a_code_works_once(): void {
		$step = intdiv( 1111111111, 30 );
		$this->assertNull( Totp::match( self::SECRET, Totp::code( self::SECRET, $step ), $step, 1111111111 ) );
	}

	public function test_base32_matches_rfc_4648(): void {
		$this->assertSame( 'MZXW6YTBOI', Totp::base32( 'foobar' ) );
		$this->assertSame( 'MZXW6', Totp::base32( 'foo' ) );
	}
}
