<?php
use PHPUnit\Framework\TestCase;
use Rescue404\Path;

require_once __DIR__ . '/../includes/class-path.php';

final class PathTest extends TestCase {

	public static function addresses(): array {
		return array(
			array( '/Old-Page/?utm_source=x', '', '/old-page' ),
			array( 'https://example.com//a//b/', '', '/a/b' ),
			array( 'old-page', '', '/old-page' ),
			array( '//evil.example/page', '', '/evil.example/page' ),
			array( '/blog/old', '/blog', '/old' ),
			array( '/blogger/old', '/blog', '/blogger/old' ),
			array( '/caf%C3%A9', '', '/café' ),
			array( '/a%00b', '', '/ab' ),
			array( '/%ff', '', '' ),
			array( '/', '', '' ),
			array( '/' . str_repeat( 'a', 800 ), '', '' ),
		);
	}

	/** @dataProvider addresses */
	public function test_normalizes( string $url, string $base, string $expected ): void {
		$this->assertSame( $expected, Path::normalize( $url, $base ) );
	}

	public function test_ignores_bots_but_not_old_pages(): void {
		foreach ( array( '/.env', '/.git/config', '/wp-login.php', '/wp-admin/setup.php', '/backup.sql', '/blog/xmlrpc.php' ) as $path ) {
			$this->assertTrue( Path::is_noise( $path ), $path );
		}
		foreach ( array( '/about.php', '/index.html', '/my-post', '/environment' ) as $path ) {
			$this->assertFalse( Path::is_noise( $path ), $path );
		}
	}
}
