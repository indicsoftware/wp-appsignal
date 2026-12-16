<?php
/**
 * Sensitive data scrubbing and payload normalization utilities.
 *
 * @package ErrorTrackingForAppSignal
 */

declare(strict_types=1);

namespace ErrorTrackingForAppSignal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scrubs secrets and enforces string/size limits required by AppSignal's Public Errors API.
 */
final class Scrub {

	/**
	 * Redaction placeholder.
	 */
	public const REDACTED = '[FILTERED]';

	/**
	 * Maximum length for individual string values in tags/params/environment.
	 */
	private const MAX_VALUE_LENGTH = 500;

	/**
	 * Maximum number of keys in a flat key-value map.
	 */
	private const MAX_MAP_KEYS = 50;

	/**
	 * Scrubs and flattens an associative map to string => string pairs for AppSignal tags/params/environment.
	 *
	 * @param array<string, mixed> $data        Raw key-value pairs.
	 * @param list<string>|null    $scrub_keys  Lowercase sensitive key substrings.
	 * @param int                  $max_keys    Maximum number of entries to keep.
	 * @return array<string, string>
	 */
	public static function map( array $data, ?array $scrub_keys = null, int $max_keys = self::MAX_MAP_KEYS ): array {
		$keys_to_scrub = $scrub_keys ?? Settings::scrub_keys();
		$result        = array();
		$count         = 0;

		foreach ( $data as $key => $value ) {
			if ( $count >= $max_keys ) {
				break;
			}

			$str_key = trim( (string) $key );
			if ( '' === $str_key ) {
				continue;
			}

			if ( self::is_sensitive_key( $str_key, $keys_to_scrub ) ) {
				$result[ $str_key ] = self::REDACTED;
				++$count;
				continue;
			}

			$normalized = self::stringify_value( $value, $keys_to_scrub );
			if ( null === $normalized ) {
				continue;
			}

			$result[ $str_key ] = self::truncate( $normalized, self::MAX_VALUE_LENGTH );
			++$count;
		}

		return $result;
	}

	/**
	 * Strips ABSPATH from a file path so stack traces show clean relative paths.
	 *
	 * @param string $path File path.
	 */
	public static function strip_abspath( string $path ): string {
		$normalized_path = str_replace( '\\', '/', $path );
		$normalized_root = str_replace( '\\', '/', ABSPATH );

		if ( 0 === strpos( $normalized_path, $normalized_root ) ) {
			return ltrim( substr( $normalized_path, strlen( $normalized_root ) ), '/' );
		}

		return $normalized_path;
	}

	/**
	 * Truncates a string safely without splitting UTF-8 characters when mbstring is available.
	 *
	 * @param string $value      Input string.
	 * @param int    $max_length Maximum length.
	 */
	public static function truncate( string $value, int $max_length ): string {
		if ( $max_length <= 0 ) {
			return '';
		}

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $value, 'UTF-8' ) <= $max_length ) {
				return $value;
			}

			return mb_substr( $value, 0, max( 1, $max_length - 3 ), 'UTF-8' ) . '...';
		}

		if ( strlen( $value ) <= $max_length ) {
			return $value;
		}

		return substr( $value, 0, max( 1, $max_length - 3 ) ) . '...';
	}

	/**
	 * Checks whether a key matches any configured sensitive substring.
	 *
	 * @param string       $key        Key name.
	 * @param list<string> $scrub_keys Lowercase sensitive key substrings.
	 */
	public static function is_sensitive_key( string $key, array $scrub_keys ): bool {
		$lower = strtolower( $key );

		foreach ( $scrub_keys as $needle ) {
			if ( '' !== $needle && false !== strpos( $lower, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Converts scalar, array, or object values into safe redacted strings.
	 *
	 * @param mixed        $value      Raw value.
	 * @param list<string> $scrub_keys Lowercase sensitive key substrings.
	 * @param int          $depth      Current recursion depth.
	 */
	private static function stringify_value( $value, array $scrub_keys, int $depth = 0 ): ?string {
		if ( null === $value ) {
			return null;
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_array( $value ) ) {
			if ( $depth >= 2 ) {
				return '[array]';
			}

			$scrubbed = self::scrub_nested_array( $value, $scrub_keys, $depth + 1 );
			$encoded  = wp_json_encode( $scrubbed );

			return is_string( $encoded ) ? $encoded : '[array]';
		}

		if ( is_object( $value ) ) {
			return '[object ' . get_class( $value ) . ']';
		}

		return '[resource]';
	}

	/**
	 * Recursively redacts nested arrays before JSON encoding.
	 *
	 * @param array<int|string, mixed> $items      Array to scrub.
	 * @param list<string>             $scrub_keys Sensitive key substrings.
	 * @param int                      $depth      Current depth.
	 * @return array<int|string, mixed>
	 */
	private static function scrub_nested_array( array $items, array $scrub_keys, int $depth ): array {
		$clean = array();
		$count = 0;

		foreach ( $items as $key => $val ) {
			if ( $count >= 20 ) {
				$clean['...'] = 'truncated';
				break;
			}

			if ( is_string( $key ) && self::is_sensitive_key( $key, $scrub_keys ) ) {
				$clean[ $key ] = self::REDACTED;
				++$count;
				continue;
			}

			if ( is_array( $val ) ) {
				$clean[ $key ] = $depth < 3
					? self::scrub_nested_array( $val, $scrub_keys, $depth + 1 )
					: '[array]';
			} elseif ( is_scalar( $val ) || null === $val ) {
				$clean[ $key ] = is_string( $val ) ? self::truncate( $val, 150 ) : $val;
			} elseif ( is_object( $val ) ) {
				$clean[ $key ] = '[object ' . get_class( $val ) . ']';
			} else {
				$clean[ $key ] = '[resource]';
			}

			++$count;
		}

		return $clean;
	}
}
