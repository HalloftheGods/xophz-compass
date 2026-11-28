<?php
/**
 * Shared COPPA / Age-Gate Validator (Neutral DOB Check + OAuth Token Handoff)
 *
 * Enforces minimum-age verification (>= 13 by default) across public registration
 * and OAuth signup flows without hinting the age threshold or persisting minor PII.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Age_Gate {

	const MIN_AGE_YEARS     = 13;
	const LOCKOUT_SECONDS   = 900;
	const TOKEN_TTL_SECONDS = 1800;
	const META_VERIFIED_AT  = '_xophz_age_verified_at';
	const META_VERIFIED_MIN = '_xophz_age_verified_min';

	/**
	 * Build a hashed client identifier for temporary underage lockouts.
	 * Never stores raw IP addresses or minor PII.
	 */
	public static function client_lock_key( string $client_key = '' ): string {
		if ( '' === $client_key ) {
			$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
			$user_agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
			$client_key  = $remote_addr . '|' . substr( $user_agent, 0, 120 );
		}
		return 'xophz_age_lock_' . substr( hash( 'sha256', self::signing_secret() . '|' . $client_key ), 0, 32 );
	}

	/**
	 * Check whether a client is currently in a temporary underage lockout window.
	 */
	public static function is_locked_out( string $client_key = '' ): bool {
		if ( ! function_exists( 'get_transient' ) ) {
			return false;
		}
		return (bool) get_transient( self::client_lock_key( $client_key ) );
	}

	/**
	 * Set a temporary lockout transient after an underage attempt.
	 */
	public static function set_lockout( string $client_key = '', int $seconds = self::LOCKOUT_SECONDS ): void {
		if ( ! function_exists( 'set_transient' ) ) {
			return;
		}
		set_transient( self::client_lock_key( $client_key ), 1, max( 60, $seconds ) );
	}

	/**
	 * Neutral server-side birth date check.
	 *
	 * When birth_day is omitted, uses the last day of birth_month so underage
	 * users born in the current month are conservatively rejected until their birthday.
	 *
	 * @param mixed      $year          Four-digit birth year.
	 * @param mixed      $month         Birth month (1-12).
	 * @param mixed      $day           Optional birth day (1-31).
	 * @param int        $min_age       Minimum age in years (default 13).
	 * @param string     $client_key    Optional client fingerprint for lockout tracking.
	 * @param int|null   $now_timestamp Optional UTC unix timestamp for deterministic testing.
	 * @return true|WP_Error
	 */
	public static function validate_birth_date(
		$year,
		$month,
		$day = null,
		int $min_age = self::MIN_AGE_YEARS,
		string $client_key = '',
		?int $now_timestamp = null
	) {
		if ( self::is_locked_out( $client_key ) ) {
			return new WP_Error(
				'age_gate_ineligible',
				'We are unable to complete registration at this time.',
				array(
					'status'     => 403,
					'ineligible' => true,
				)
			);
		}

		$now      = null !== $now_timestamp ? $now_timestamp : time();
		$now_year = (int) gmdate( 'Y', $now );
		$now_mon  = (int) gmdate( 'n', $now );
		$now_day  = (int) gmdate( 'j', $now );

		$parsed_year  = is_numeric( $year ) ? (int) $year : 0;
		$parsed_month = is_numeric( $month ) ? (int) $month : 0;

		$has_valid_year  = $parsed_year >= 1900 && $parsed_year <= $now_year;
		$has_valid_month = $parsed_month >= 1 && $parsed_month <= 12;

		if ( ! $has_valid_year || ! $has_valid_month ) {
			return new WP_Error(
				'age_gate_required',
				'Please enter your date of birth to continue.',
				array(
					'status'            => 400,
					'requires_age_gate' => true,
				)
			);
		}

		$days_in_month = (int) gmdate( 't', gmmktime( 0, 0, 0, $parsed_month, 1, $parsed_year ) );
		if ( null !== $day && '' !== $day ) {
			$parsed_day = is_numeric( $day ) ? (int) $day : 0;
			if ( ! checkdate( $parsed_month, $parsed_day, $parsed_year ) ) {
				return new WP_Error(
					'age_gate_required',
					'Please enter a valid date of birth to continue.',
					array(
						'status'            => 400,
						'requires_age_gate' => true,
					)
				);
			}
			$effective_day = $parsed_day;
		} else {
			$effective_day = $days_in_month;
		}

		$age = $now_year - $parsed_year;
		if ( $now_mon < $parsed_month || ( $now_mon === $parsed_month && $now_day < $effective_day ) ) {
			$age--;
		}

		if ( $age < $min_age ) {
			self::set_lockout( $client_key );
			return new WP_Error(
				'age_gate_ineligible',
				'We are unable to complete registration at this time.',
				array(
					'status'     => 403,
					'ineligible' => true,
				)
			);
		}

		return true;
	}

	/**
	 * Validate a WP_REST_Request or associative array for age eligibility.
	 * Accepts either a signed OAuth handoff token (cookie or param) or birth_year + birth_month (or birth_date).
	 *
	 * @param WP_REST_Request|array $request
	 * @param string                $cookie_name Optional HttpOnly cookie holding a verified token.
	 * @param int                   $min_age     Minimum age in years.
	 * @param string                $client_key  Optional client fingerprint.
	 * @param int|null              $now         Optional UTC timestamp for testing.
	 * @return true|WP_Error
	 */
	public static function validate_request(
		$request,
		string $cookie_name = '',
		int $min_age = self::MIN_AGE_YEARS,
		string $client_key = '',
		?int $now = null
	) {
		$params = self::extract_params( $request );

		$token = '';
		if ( '' !== $cookie_name && isset( $_COOKIE[ $cookie_name ] ) && is_string( $_COOKIE[ $cookie_name ] ) ) {
			$token = trim( $_COOKIE[ $cookie_name ] );
		} elseif ( ! empty( $params['age_gate_token'] ) && is_string( $params['age_gate_token'] ) ) {
			$token = trim( $params['age_gate_token'] );
		}

		if ( '' !== $token && self::verify_token( $token, $min_age, $now ) ) {
			return true;
		}

		$year  = $params['birth_year'] ?? $params['birthYear'] ?? null;
		$month = $params['birth_month'] ?? $params['birthMonth'] ?? null;
		$day   = $params['birth_day'] ?? $params['birthDay'] ?? null;

		$iso = $params['birth_date'] ?? $params['birthDate'] ?? $params['dob'] ?? '';
		if ( ( null === $year || null === $month ) && is_string( $iso ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $iso ), $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
			$day   = (int) $m[3];
		}

		return self::validate_birth_date( $year, $month, $day, $min_age, $client_key, $now );
	}

	/**
	 * Issue a short-lived HMAC-SHA256 token proving age verification before an OAuth redirect.
	 */
	public static function issue_verified_token(
		int $min_age = self::MIN_AGE_YEARS,
		int $ttl = self::TOKEN_TTL_SECONDS,
		?int $now = null
	): string {
		$ts      = null !== $now ? $now : time();
		$payload = array(
			'v'   => 1,
			'min' => $min_age,
			'exp' => $ts + max( 60, $ttl ),
		);
		$encoded = rtrim( strtr( base64_encode( json_encode( $payload ) ), '+/', '-_' ), '=' );
		$sig     = hash_hmac( 'sha256', $encoded, self::signing_secret() );
		return $encoded . '.' . $sig;
	}

	/**
	 * Verify an HMAC-SHA256 age-gate handoff token.
	 */
	public static function verify_token(
		string $token,
		int $min_age = self::MIN_AGE_YEARS,
		?int $now = null
	): bool {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $parts[0], self::signing_secret() );
		if ( ! hash_equals( $expected, $parts[1] ) ) {
			return false;
		}

		$padded  = str_pad( strtr( $parts[0], '-_', '+/' ), strlen( $parts[0] ) % 4 === 0 ? strlen( $parts[0] ) : strlen( $parts[0] ) + 4 - ( strlen( $parts[0] ) % 4 ), '=' );
		$decoded = json_decode( (string) base64_decode( $padded, true ), true );
		if ( ! is_array( $decoded ) ) {
			return false;
		}

		$ts        = null !== $now ? $now : time();
		$exp       = (int) ( $decoded['exp'] ?? 0 );
		$token_min = (int) ( $decoded['min'] ?? 0 );

		return $exp >= $ts && $token_min >= $min_age;
	}

	/**
	 * Set an HttpOnly cookie carrying a verified age-gate token for OAuth callbacks.
	 */
	public static function set_verified_cookie(
		string $cookie_name,
		string $token,
		int $ttl = self::TOKEN_TTL_SECONDS
	): void {
		if ( headers_sent() ) {
			return;
		}
		$secure = function_exists( 'is_ssl' ) ? is_ssl() : false;
		setcookie(
			$cookie_name,
			$token,
			array(
				'expires'  => time() + max( 60, $ttl ),
				'path'     => '/',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $cookie_name ] = $token;
	}

	/**
	 * Record minimal age verification metadata on an allowed user account.
	 * Stores verification timestamp and threshold only (no raw DOB).
	 */
	public static function record_verification( int $user_id, int $min_age = self::MIN_AGE_YEARS ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}
		update_user_meta( $user_id, self::META_VERIFIED_AT, gmdate( 'c' ) );
		update_user_meta( $user_id, self::META_VERIFIED_MIN, $min_age );
	}

	/**
	 * Extract parameters from either a WP_REST_Request or a plain array.
	 */
	private static function extract_params( $request ): array {
		if ( is_array( $request ) ) {
			return $request;
		}
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) && ! empty( $json ) ) {
				return $json;
			}
		}
		if ( is_object( $request ) && method_exists( $request, 'get_params' ) ) {
			$params = $request->get_params();
			return is_array( $params ) ? $params : array();
		}
		return array();
	}

	/**
	 * Derive the HMAC secret from WordPress auth salts.
	 */
	private static function signing_secret(): string {
		if ( function_exists( 'wp_salt' ) ) {
			return (string) wp_salt( 'auth' );
		}
		if ( defined( 'AUTH_SALT' ) && '' !== (string) AUTH_SALT ) {
			return (string) AUTH_SALT;
		}
		return 'xophz-compass-age-gate-fallback';
	}
}
