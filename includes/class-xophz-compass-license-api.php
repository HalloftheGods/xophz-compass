<?php
/**
 * Server-Verified License API for Project Compass.
 *
 * Replaces prototype client-side key prefix matching and localStorage trust with
 * server-side verification, HMAC payload signing, and per-user/IP rate limiting.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_License_API {

	const VALID_TIERS = array(
		'black',
		'bronze',
		'silver',
		'gold',
		'platinum',
		'uranium',
		'titanium',
		'palladium',
		'unverified',
	);

	const VALID_STATUSES = array(
		'active',
		'expired',
		'none',
	);

	const VERIFY_MAX_ATTEMPTS = 10;
	const VERIFY_WINDOW_SECS  = 900;

	/**
	 * Register REST routes under xophz-compass/v1.
	 */
	public function register_routes(): void {
		register_rest_route(
			'xophz-compass/v1',
			'/license/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_status' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);

		register_rest_route(
			'xophz-compass/v1',
			'/license/verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_verify' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Normalize a license tier string against the strict server allowlist.
	 */
	public static function normalize_tier( string $tier ): string {
		$normalized = strtolower( trim( $tier ) );
		return in_array( $normalized, self::VALID_TIERS, true ) ? $normalized : 'unverified';
	}

	/**
	 * Normalize a license status string against the strict server allowlist.
	 */
	public static function normalize_status( string $status ): string {
		$normalized = strtolower( trim( $status ) );
		return in_array( $normalized, self::VALID_STATUSES, true ) ? $normalized : 'none';
	}

	/**
	 * Mask a license key so only the trailing 4 characters are exposed to the client.
	 */
	public static function mask_key( string $key ): string {
		$trimmed = trim( $key );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( strlen( $trimmed ) <= 4 ) {
			return '****';
		}
		return '****-' . substr( $trimmed, -4 );
	}

	/**
	 * Sign verified license attributes using WordPress auth salt HMAC-SHA256.
	 */
	public static function sign_license_payload(
		int $user_id,
		string $tier,
		string $status,
		int $verified_at
	): string {
		$secret  = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'compass-license-fallback-salt';
		$message = "{$user_id}|{$tier}|{$status}|{$verified_at}";
		return hash_hmac( 'sha256', $message, $secret );
	}

	/**
	 * Constant-time verification of a signed license payload.
	 */
	public static function verify_license_signature(
		int $user_id,
		string $tier,
		string $status,
		int $verified_at,
		string $signature
	): bool {
		if ( '' === $signature ) {
			return false;
		}
		$expected = self::sign_license_payload( $user_id, $tier, $status, $verified_at );
		return hash_equals( $expected, $signature );
	}

	private static function resolve_client_ip(): string {
		$cf_ip = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) : '';
		if ( '' !== $cf_ip && false !== filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
			return $cf_ip;
		}
		$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
		if ( '' !== $remote_ip && false !== filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) {
			return $remote_ip;
		}
		return '0.0.0.0';
	}

	private static function verify_bucket_key( int $user_id, string $ip ): string {
		return 'compass_lic_verify_' . md5( $user_id . '|' . strtolower( trim( $ip ) ) );
	}

	/**
	 * Read current sliding-window rate-limit bucket for license verification.
	 *
	 * @return array{count:int,expires_at:int}
	 */
	private static function read_verify_bucket( string $transient_key, int $now ): array {
		$raw = function_exists( 'get_transient' ) ? get_transient( $transient_key ) : false;
		if ( is_array( $raw ) && isset( $raw['count'], $raw['expires_at'] ) && (int) $raw['expires_at'] > $now ) {
			return array(
				'count'      => (int) $raw['count'],
				'expires_at' => (int) $raw['expires_at'],
			);
		}
		return array(
			'count'      => 0,
			'expires_at' => $now + self::VERIFY_WINDOW_SECS,
		);
	}

	/**
	 * Check whether license verification attempts for this user+IP exceeded the limit.
	 *
	 * @return true|WP_Error
	 */
	public static function check_verify_rate_limit( int $user_id, string $ip, ?int $now = null ) {
		$ts     = null !== $now ? $now : time();
		$bucket = self::read_verify_bucket( self::verify_bucket_key( $user_id, $ip ), $ts );

		if ( $bucket['count'] >= self::VERIFY_MAX_ATTEMPTS ) {
			return new WP_Error(
				'compass_license_rate_limited',
				'Too many license verification attempts. Please wait and try again.',
				array(
					'status'      => 429,
					'retry_after' => max( 1, $bucket['expires_at'] - $ts ),
				)
			);
		}

		return true;
	}

	/**
	 * Record a license verification attempt in the user+IP transient bucket.
	 */
	public static function record_verify_attempt( int $user_id, string $ip, ?int $now = null ): void {
		if ( ! function_exists( 'set_transient' ) ) {
			return;
		}
		$ts     = null !== $now ? $now : time();
		$key    = self::verify_bucket_key( $user_id, $ip );
		$bucket = self::read_verify_bucket( $key, $ts );
		$next   = array(
			'count'      => $bucket['count'] + 1,
			'expires_at' => $bucket['expires_at'],
		);
		$ttl    = max( 1, $bucket['expires_at'] - $ts );
		set_transient( $key, $next, $ttl );
	}

	/**
	 * Evaluate a candidate license key against trusted server authorities only.
	 *
	 * @return array{valid:bool,tier:string,status:string,error:string}
	 */
	public static function evaluate_license_key( string $key, int $user_id, string $device_id = '' ): array {
		$filtered = function_exists( 'apply_filters' )
			? apply_filters( 'xophz_compass_verify_license', null, $key, $user_id, $device_id )
			: null;

		if ( is_array( $filtered ) ) {
			$is_valid = ! empty( $filtered['valid'] );
			$tier     = self::normalize_tier( (string) ( $filtered['tier'] ?? 'unverified' ) );
			$default  = $is_valid ? 'active' : 'none';
			$status   = self::normalize_status( (string) ( $filtered['status'] ?? $default ) );
			return array(
				'valid'  => $is_valid && 'unverified' !== $tier,
				'tier'   => $tier,
				'status' => $status,
				'error'  => (string) ( $filtered['error'] ?? '' ),
			);
		}

		if ( class_exists( 'Gatekeeper_Licenses' ) && method_exists( 'Gatekeeper_Licenses', 'validate' ) ) {
			$gk = Gatekeeper_Licenses::validate( $key, $device_id );
			if ( is_array( $gk ) ) {
				$is_valid = ! empty( $gk['valid'] );
				$tier     = self::normalize_tier( (string) ( $gk['tier'] ?? 'unverified' ) );
				$default  = $is_valid ? 'active' : 'none';
				$status   = self::normalize_status( (string) ( $gk['status'] ?? $default ) );
				return array(
					'valid'  => $is_valid && 'unverified' !== $tier,
					'tier'   => $tier,
					'status' => $status,
					'error'  => (string) ( $gk['error'] ?? '' ),
				);
			}
		}

		return array(
			'valid'  => false,
			'tier'   => 'unverified',
			'status' => 'none',
			'error'  => 'License key could not be verified by server.',
		);
	}

	/**
	 * Build the normalized, signed server license payload for a WordPress user.
	 *
	 * @return array{key:string,tier:string,status:string,verified:bool,verified_at:int,signature:string}
	 */
	public static function get_user_license_payload( int $user_id ): array {
		$raw_tier    = function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, '_youmeos_tier', true ) : 'unverified';
		$raw_key     = function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, '_youmeos_license_key', true ) : '';
		$raw_status  = function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, '_youmeos_license_status', true ) : '';
		$verified_at = function_exists( 'get_user_meta' ) ? (int) get_user_meta( $user_id, '_youmeos_license_verified_at', true ) : 0;

		$tier            = self::normalize_tier( $raw_tier ?: 'unverified' );
		$fallback_status = '' === trim( $raw_key ) ? 'none' : 'active';
		$status          = self::normalize_status( $raw_status ?: $fallback_status );
		$verified        = ( 'active' === $status && 'unverified' !== $tier && $verified_at > 0 );
		$signature       = self::sign_license_payload( $user_id, $tier, $status, $verified_at );

		return array(
			'key'         => self::mask_key( $raw_key ),
			'tier'        => $tier,
			'status'      => $status,
			'verified'    => $verified,
			'verified_at' => $verified_at,
			'signature'   => $signature,
		);
	}

	/**
	 * GET /xophz-compass/v1/license/status
	 */
	public function handle_status(): WP_REST_Response {
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		return new WP_REST_Response(
			array(
				'license' => self::get_user_license_payload( $user_id ),
			),
			200
		);
	}

	/**
	 * POST /xophz-compass/v1/license/verify
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_verify( WP_REST_Request $request ) {
		$user_id   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$params    = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		$raw_key   = is_array( $params ) && isset( $params['key'] ) ? (string) $params['key'] : (string) $request->get_param( 'key' );
		$raw_dev   = is_array( $params ) && isset( $params['device_id'] ) ? (string) $params['device_id'] : (string) $request->get_param( 'device_id' );
		$key       = trim( sanitize_text_field( $raw_key ) );
		$device_id = trim( sanitize_text_field( $raw_dev ) );

		if ( '' === $key ) {
			if ( function_exists( 'delete_user_meta' ) ) {
				delete_user_meta( $user_id, '_youmeos_license_key' );
				delete_user_meta( $user_id, '_youmeos_license_verified_at' );
			}
			if ( function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, '_youmeos_tier', 'unverified' );
				update_user_meta( $user_id, '_youmeos_license_status', 'none' );
			}
			return new WP_REST_Response(
				array(
					'valid'   => true,
					'cleared' => true,
					'license' => self::get_user_license_payload( $user_id ),
				),
				200
			);
		}

		$ip         = self::resolve_client_ip();
		$rate_check = self::check_verify_rate_limit( $user_id, $ip );
		if ( is_wp_error( $rate_check ) ) {
			return $rate_check;
		}
		self::record_verify_attempt( $user_id, $ip );

		$result = self::evaluate_license_key( $key, $user_id, $device_id );
		if ( empty( $result['valid'] ) || 'unverified' === $result['tier'] ) {
			return new WP_REST_Response(
				array(
					'valid'   => false,
					'error'   => ! empty( $result['error'] ) ? $result['error'] : 'Invalid license key.',
					'license' => self::get_user_license_payload( $user_id ),
				),
				403
			);
		}

		$now = time();
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, '_youmeos_license_key', $key );
			update_user_meta( $user_id, '_youmeos_tier', $result['tier'] );
			update_user_meta( $user_id, '_youmeos_license_status', 'active' );
			update_user_meta( $user_id, '_youmeos_license_verified_at', $now );
		}

		return new WP_REST_Response(
			array(
				'valid'   => true,
				'license' => self::get_user_license_payload( $user_id ),
			),
			200
		);
	}
}
