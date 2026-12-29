<?php
/**
 * Scores how alike two page addresses are. No WordPress dependencies.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Matcher {

	const THRESHOLD = 0.5;

	/** @return string[] The words in a slug, without file endings and very common words. */
	public static function words( string $slug ): array {
		$slug  = preg_replace( '/\.(html?|php|aspx?|jsp)$/i', '', $slug );
		$words = preg_split( '/[^\p{L}\p{N}%]+/u', mb_strtolower( $slug, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_diff( $words ? $words : array(), array( 'a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'for', 'page', 'post' ) );
		return array_values( array_unique( $words ) );
	}

	/** Returns 0 (nothing alike) to 1 (the same words). */
	public static function score( string $a, string $b ): float {
		$words_a = self::words( $a );
		$words_b = self::words( $b );
		if ( ! $words_a || ! $words_b ) {
			return 0.0;
		}
		// "report-2023" and "report-2024" are different pages, however alike they look.
		$numbers_a = array_filter( $words_a, 'is_numeric' );
		$numbers_b = array_filter( $words_b, 'is_numeric' );
		if ( $numbers_a && $numbers_b && ! array_intersect( $numbers_a, $numbers_b ) ) {
			return 0.0;
		}
		$left    = $words_b;
		$matches = 0;
		foreach ( $words_a as $word ) {
			foreach ( $left as $key => $other ) {
				if ( self::same_word( $word, $other ) ) {
					++$matches;
					unset( $left[ $key ] );
					break;
				}
			}
		}
		$overlap = 2 * $matches / ( count( $words_a ) + count( $words_b ) );
		similar_text( implode( '', $words_a ), implode( '', $words_b ), $percent );
		return 0.7 * $overlap + 0.3 * $percent / 100;
	}

	/** Allows one typo in words of five letters or more, but never in numbers. */
	private static function same_word( string $a, string $b ): bool {
		if ( $a === $b ) {
			return true;
		}
		return strlen( $a ) >= 5 && strlen( $a ) < 100 && strlen( $b ) < 100
			&& ! is_numeric( $a ) && ! is_numeric( $b ) && levenshtein( $a, $b ) <= 1;
	}
}
