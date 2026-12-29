<?php
use PHPUnit\Framework\TestCase;
use Rescue404\Matcher;

require_once __DIR__ . '/../includes/class-matcher.php';

final class MatcherTest extends TestCase {

	public static function pairs(): array {
		return array(
			'same'             => array( 'brew-coffee', 'brew-coffee', true ),
			'typo'             => array( 'brew-cofee-at-home', 'brew-coffee-at-home', true ),
			'old file name'    => array( 'about-us.html', 'about-us', true ),
			'other word order' => array( 'coffee-brewing-guide', 'guide-to-brewing-coffee', true ),
			'word added'       => array( 'brew-coffee', 'how-to-brew-coffee', true ),
			'unrelated'        => array( 'summer-sale', 'brew-coffee', false ),
			'one common word'  => array( 'coffee-machine-repair', 'coffee-shops-in-rome', false ),
			'other year'       => array( 'report-2023', 'report-2024', false ),
			'only "page" shared' => array( 'race-page', 'sample-page', false ),
			'nothing'          => array( '', 'brew-coffee', false ),
		);
	}

	/** @dataProvider pairs */
	public function test_suggests_only_likely_pages( string $broken, string $slug, bool $expected ): void {
		$this->assertSame( $expected, Matcher::score( $broken, $slug ) > Matcher::THRESHOLD, (string) Matcher::score( $broken, $slug ) );
	}
}
