<?php
/**
 * OAuth 2.1 client registration, PKCE S256 verification, and authorization code store.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_OAuth_Clients {

	const OPT_OAUTH_ENABLED     = 'xophz_compass_mcp_oauth_enabled';
	const OPT_ALLOW_WRITES      = 'xophz_compass_mcp_allow_writes';
	const OPT_CLIENTS           = 'xophz_compass_mcp_oauth_clients';
	const CODE_TRANSIENT_PREFIX = 'xophz_mcp_code_';
	const AUTH_CODE_TTL         = 180;
	const MAX_CLIENTS           = 200;

	const ALLOWED_SCOPES       = array( 'mcp:read', 'mcp:write', 'mcp:network' );
	const ALLOWED_AUTH_METHODS = array( 'none', 'client_secret_post', 'client_secret_basic' );

	public static function is_oauth_enabled(): bool {
		return rest_sanitize_boolean( get_option( self::OPT_OAUTH_ENABLED, true ) );
	}

	public static function set_oauth_enabled( bool $enabled ): void {
		update_option( self::OPT_OAUTH_ENABLED, $enabled ? '1' : '0', false );
	}

	public static function are_writes_enabled(): bool {
		return rest_sanitize_boolean( get_option( self::OPT_ALLOW_WRITES, false ) );
	}

	public static function set_writes_enabled( bool $enabled ): void {
		update_option( self::OPT_ALLOW_WRITES, $enabled ? '1' : '0', false );
	}

	/**
	 * @return list<string>
	 */
	public static function normalize_scopes( string $raw_scope, bool $allow_network = true ): array {
		$parts  = preg_split( '/\s+/', trim( $raw_scope ) );
		$scopes = array();

		if ( is_array( $parts ) ) {
			foreach ( $parts as $candidate ) {
				if ( '' === $candidate || ! in_array( $candidate, self::ALLOWED_SCOPES, true ) ) {
					continue;
				}
				if ( 'mcp:network' === $candidate && ! $allow_network ) {
					continue;
				}
				if ( ! in_array( $candidate, $scopes, true ) ) {
					$scopes[] = $candidate;
				}
			}
		}

		if ( ! in_array( 'mcp:read', $scopes, true ) ) {
			array_unshift( $scopes, 'mcp:read' );
		}

		return $scopes;
	}

	public static function validate_redirect_uri( string $uri ): bool {
		if ( '' === $uri || $uri !== trim( $uri ) || str_contains( $uri, '#' ) ) {
			return false;
		}

		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		$host   = strtolower( (string) $parts['host'] );

		if ( 'https' === $scheme ) {
			return true;
		}

		return 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );
	}

	public static function verify_pkce_s256( string $verifier, string $challenge ): bool {
		if ( '' === $verifier || '' === $challenge ) {
			return false;
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) ) {
			return false;
		}

		$digest   = hash( 'sha256', $verifier, true );
		$computed = rtrim( strtr( base64_encode( $digest ), '+/', '-_' ), '=' );

		return hash_equals( $challenge, $computed );
	}

	/**
	 * @param array<string, mixed> $payload Registration body.
	 * @return array<string, mixed>|WP_Error
	 */
	public function register_client( array $payload ) {
		$raw_uris = $payload['redirect_uris'] ?? null;
		if ( ! is_array( $raw_uris ) || empty( $raw_uris ) || count( $raw_uris ) > 10 ) {
			return new WP_Error(
				'invalid_redirect_uri',
				'redirect_uris must be a non-empty array of 1 to 10 valid URIs.',
				array( 'status' => 400 )
			);
		}

		$clean_uris = array();
		foreach ( $raw_uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::validate_redirect_uri( $uri ) ) {
				return new WP_Error(
					'invalid_redirect_uri',
					'Every redirect_uri must use https or loopback http without fragments.',
					array( 'status' => 400 )
				);
			}
			if ( ! in_array( $uri, $clean_uris, true ) ) {
				$clean_uris[] = $uri;
			}
		}

		$auth_method = is_string( $payload['token_endpoint_auth_method'] ?? null )
			? $payload['token_endpoint_auth_method']
			: 'none';
		if ( ! in_array( $auth_method, self::ALLOWED_AUTH_METHODS, true ) ) {
			return new WP_Error( 'invalid_client_metadata', 'Unsupported token_endpoint_auth_method.', array( 'status' => 400 ) );
		}

		$client_name = is_string( $payload['client_name'] ?? null ) ? sanitize_text_field( $payload['client_name'] ) : 'MCP Client';
		$client_name = '' !== $client_name ? substr( $client_name, 0, 120 ) : 'MCP Client';
		$now         = time();
		$client_id   = 'cmp_cli_' . bin2hex( random_bytes( 12 ) );

		$client_secret      = null;
		$client_secret_hash = '';
		if ( 'none' !== $auth_method ) {
			$client_secret      = 'cmp_sec_' . bin2hex( random_bytes( 24 ) );
			$client_secret_hash = hash( 'sha256', $client_secret );
		}

		$clients               = $this->load_clients();
		$clients[ $client_id ] = array(
			'client_id'                  => $client_id,
			'client_name'                => $client_name,
			'redirect_uris'              => $clean_uris,
			'token_endpoint_auth_method' => $auth_method,
			'client_secret_hash'         => $client_secret_hash,
			'issued_at'                  => $now,
		);
		if ( count( $clients ) > self::MAX_CLIENTS ) {
			$clients = array_slice( $clients, -self::MAX_CLIENTS, null, true );
		}
		update_option( self::OPT_CLIENTS, $clients, false );

		$response = array(
			'client_id'                  => $client_id,
			'client_name'                => $client_name,
			'redirect_uris'              => $clean_uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $auth_method,
			'scope'                      => implode( ' ', self::ALLOWED_SCOPES ),
			'client_id_issued_at'        => $now,
		);
		if ( null !== $client_secret ) {
			$response['client_secret']            = $client_secret;
			$response['client_secret_expires_at'] = 0;
		}

		return $response;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get_client( string $client_id ): ?array {
		if ( '' === $client_id ) {
			return null;
		}
		$clients = $this->load_clients();
		return isset( $clients[ $client_id ] ) && is_array( $clients[ $client_id ] ) ? $clients[ $client_id ] : null;
	}

	public function count_clients(): int {
		return count( $this->load_clients() );
	}

	/**
	 * @param array<string, mixed> $client
	 */
	public function client_allows_redirect_uri( array $client, string $redirect_uri ): bool {
		$allowed = is_array( $client['redirect_uris'] ?? null ) ? $client['redirect_uris'] : array();
		return '' !== $redirect_uri && in_array( $redirect_uri, $allowed, true );
	}

	/**
	 * @param array<string, mixed> $client
	 */
	public function verify_client_auth( array $client, string $client_secret ): bool {
		$method = (string) ( $client['token_endpoint_auth_method'] ?? 'none' );
		if ( 'none' === $method ) {
			return true;
		}
		$expected = (string) ( $client['client_secret_hash'] ?? '' );
		return '' !== $expected && '' !== $client_secret && hash_equals( $expected, hash( 'sha256', $client_secret ) );
	}

	/**
	 * @param list<string> $scopes
	 */
	public function issue_auth_code(
		string $client_id,
		int $user_id,
		string $redirect_uri,
		string $code_challenge,
		array $scopes,
		string $resource = ''
	): string {
		$code    = bin2hex( random_bytes( 24 ) );
		$key     = self::CODE_TRANSIENT_PREFIX . hash( 'sha256', $code );
		$payload = array(
			'client_id'      => $client_id,
			'user_id'        => $user_id,
			'redirect_uri'   => $redirect_uri,
			'code_challenge' => $code_challenge,
			'scopes'         => array_values( $scopes ),
			'resource'       => $resource,
			'expires_at'     => time() + self::AUTH_CODE_TTL,
		);
		set_transient( $key, $payload, self::AUTH_CODE_TTL );
		return $code;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function consume_auth_code( string $code ): ?array {
		if ( '' === $code ) {
			return null;
		}
		$key     = self::CODE_TRANSIENT_PREFIX . hash( 'sha256', $code );
		$payload = get_transient( $key );
		delete_transient( $key );

		if ( ! is_array( $payload ) || (int) ( $payload['expires_at'] ?? 0 ) < time() ) {
			return null;
		}
		return $payload;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function load_clients(): array {
		$raw = get_option( self::OPT_CLIENTS, array() );
		return is_array( $raw ) ? $raw : array();
	}
}
