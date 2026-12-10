<?php
/**
 * OAuth 2.1 + PKCE + DCR endpoints (RFC 9728, RFC 8414, RFC 7591, RFC 7009).
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_OAuth {

	private Xophz_Compass_MCP_OAuth_Clients $clients;
	private Xophz_Compass_MCP_OAuth_Store $store;

	public function __construct(
		?Xophz_Compass_MCP_OAuth_Clients $clients = null,
		?Xophz_Compass_MCP_OAuth_Store $store = null
	) {
		$this->clients = $clients ?? new Xophz_Compass_MCP_OAuth_Clients();
		$this->store   = $store ?? new Xophz_Compass_MCP_OAuth_Store();
	}

	public static function canonical_url( string $path = '' ): string {
		$scheme = self::detect_scheme();
		$base   = rtrim( set_url_scheme( home_url( '/' ), $scheme ), '/' );
		if ( '' === $path || '/' === $path ) {
			return '' === $path ? $base : $base . '/';
		}
		return $base . '/' . ltrim( $path, '/' );
	}

	public function handle_template_redirect(): void {
		$path = $this->normalized_request_path();
		if ( '' === $path ) {
			return;
		}

		if (
			'/.well-known/oauth-protected-resource' === $path
			|| '/.well-known/oauth-protected-resource/wp-json/mcp/mcp-adapter-default-server' === $path
		) {
			$this->serve_metadata( $this->protected_resource_metadata() );
		}

		if (
			'/.well-known/oauth-authorization-server' === $path
			|| '/.well-known/openid-configuration' === $path
		) {
			$this->serve_metadata( $this->auth_server_metadata() );
		}

		if ( '/compass-mcp-oauth/authorize' === $path ) {
			$this->handle_authorize_request();
		}
	}

	public function register_rest_routes(): void {
		register_rest_route(
			'xophz-compass/v1',
			'/mcp/oauth/register',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_register_client' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'xophz-compass/v1',
			'/mcp/oauth/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_token' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'xophz-compass/v1',
			'/mcp/oauth/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_revoke' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function rest_register_client( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			return $this->oauth_response( array( 'error' => 'oauth_disabled', 'error_description' => 'MCP OAuth is disabled on this site.' ), 403 );
		}
		if ( ! $this->check_rate_limit( 'register', 20, 600 ) ) {
			return $this->oauth_response( array( 'error' => 'slow_down', 'error_description' => 'Registration rate limit exceeded.' ), 429 );
		}

		$json    = $request->get_json_params();
		$payload = is_array( $json ) && ! empty( $json ) ? $json : $request->get_params();
		$result  = $this->clients->register_client( is_array( $payload ) ? $payload : array() );

		if ( is_wp_error( $result ) ) {
			return $this->oauth_response(
				array(
					'error'             => $result->get_error_code(),
					'error_description' => $result->get_error_message(),
				),
				400
			);
		}

		return $this->oauth_response( $result, 201 );
	}

	public function rest_token( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			return $this->oauth_response( array( 'error' => 'oauth_disabled', 'error_description' => 'MCP OAuth is disabled on this site.' ), 403 );
		}
		if ( ! $this->check_rate_limit( 'token', 60, 300 ) ) {
			return $this->oauth_response( array( 'error' => 'slow_down', 'error_description' => 'Token endpoint rate limit exceeded.' ), 429 );
		}

		$creds  = $this->extract_client_credentials( $request );
		$client = $this->clients->get_client( $creds['client_id'] );

		if ( ! $client || ! $this->clients->verify_client_auth( $client, $creds['client_secret'] ) ) {
			return $this->oauth_response( array( 'error' => 'invalid_client', 'error_description' => 'Client authentication failed.' ), 401 );
		}

		$grant_type = sanitize_text_field( (string) $request->get_param( 'grant_type' ) );
		$resource   = esc_url_raw( (string) $request->get_param( 'resource' ) );
		$agent      = sanitize_text_field( (string) ( $request->get_header( 'user_agent' ) ?? '' ) );

		if ( 'authorization_code' === $grant_type ) {
			return $this->exchange_auth_code( $request, $client, $resource, $agent );
		}

		if ( 'refresh_token' === $grant_type ) {
			return $this->refresh_tokens( $request, $client, $resource );
		}

		return $this->oauth_response( array( 'error' => 'unsupported_grant_type', 'error_description' => 'Supported grants: authorization_code, refresh_token.' ), 400 );
	}

	public function rest_revoke( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			return $this->oauth_response( array( 'error' => 'oauth_disabled' ), 403 );
		}

		$token = (string) $request->get_param( 'token' );
		if ( '' !== $token ) {
			$this->store->revoke_token( $token );
		}

		return $this->oauth_response( array( 'revoked' => true ), 200 );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function protected_resource_metadata(): array {
		return array(
			'resource'                 => self::canonical_url( '/wp-json/mcp/mcp-adapter-default-server' ),
			'authorization_servers'    => array( self::canonical_url( '' ) ),
			'scopes_supported'         => Xophz_Compass_MCP_OAuth_Clients::ALLOWED_SCOPES,
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => get_bloginfo( 'name' ) . ' MCP Server',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function auth_server_metadata(): array {
		return array(
			'issuer'                                => self::canonical_url( '' ),
			'authorization_endpoint'                => self::canonical_url( '/compass-mcp-oauth/authorize' ),
			'token_endpoint'                        => self::canonical_url( '/wp-json/xophz-compass/v1/mcp/oauth/token' ),
			'registration_endpoint'                 => self::canonical_url( '/wp-json/xophz-compass/v1/mcp/oauth/register' ),
			'revocation_endpoint'                   => self::canonical_url( '/wp-json/xophz-compass/v1/mcp/oauth/revoke' ),
			'scopes_supported'                      => Xophz_Compass_MCP_OAuth_Clients::ALLOWED_SCOPES,
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported' => Xophz_Compass_MCP_OAuth_Clients::ALLOWED_AUTH_METHODS,
			'code_challenge_methods_supported'      => array( 'S256' ),
			'service_documentation'                 => self::canonical_url( '/wp-admin/admin.php?page=xophz-compass#/compass/connectors' ),
		);
	}

	/**
	 * @param array<string, mixed> $client
	 */
	private function exchange_auth_code( WP_REST_Request $request, array $client, string $resource, string $agent ): WP_REST_Response {
		$code          = (string) $request->get_param( 'code' );
		$redirect_uri  = (string) $request->get_param( 'redirect_uri' );
		$code_verifier = (string) $request->get_param( 'code_verifier' );

		if ( '' === $code || '' === $redirect_uri || '' === $code_verifier ) {
			return $this->oauth_response( array( 'error' => 'invalid_request', 'error_description' => 'code, redirect_uri, and code_verifier are required.' ), 400 );
		}

		$code_data = $this->clients->consume_auth_code( $code );
		if ( null === $code_data ) {
			return $this->oauth_response( array( 'error' => 'invalid_grant', 'error_description' => 'Authorization code is invalid or expired.' ), 400 );
		}

		if ( ! hash_equals( (string) $code_data['client_id'], (string) $client['client_id'] ) ) {
			return $this->oauth_response( array( 'error' => 'invalid_grant', 'error_description' => 'Client ID mismatch.' ), 400 );
		}

		if ( ! hash_equals( (string) $code_data['redirect_uri'], $redirect_uri ) ) {
			return $this->oauth_response( array( 'error' => 'invalid_grant', 'error_description' => 'redirect_uri mismatch.' ), 400 );
		}

		$bound_resource = (string) ( $code_data['resource'] ?? '' );
		if ( '' !== $resource && '' !== $bound_resource && ! hash_equals( rtrim( $bound_resource, '/' ), rtrim( $resource, '/' ) ) ) {
			return $this->oauth_response( array( 'error' => 'invalid_target', 'error_description' => 'Resource target mismatch.' ), 400 );
		}

		if ( ! Xophz_Compass_MCP_OAuth_Clients::verify_pkce_s256( $code_verifier, (string) $code_data['code_challenge'] ) ) {
			return $this->oauth_response( array( 'error' => 'invalid_grant', 'error_description' => 'PKCE verification failed.' ), 400 );
		}

		$tokens = $this->store->issue_tokens(
			(string) $client['client_id'],
			(string) ( $client['client_name'] ?? 'MCP Client' ),
			(int) $code_data['user_id'],
			is_array( $code_data['scopes'] ?? null ) ? $code_data['scopes'] : array( 'mcp:read' ),
			$bound_resource,
			$agent
		);

		return $this->oauth_response( $tokens, 200 );
	}

	/**
	 * @param array<string, mixed> $client
	 */
	private function refresh_tokens( WP_REST_Request $request, array $client, string $resource ): WP_REST_Response {
		$refresh_token = (string) $request->get_param( 'refresh_token' );
		$scope         = sanitize_text_field( (string) $request->get_param( 'scope' ) );
		if ( '' === $refresh_token ) {
			return $this->oauth_response( array( 'error' => 'invalid_request', 'error_description' => 'Missing refresh_token.' ), 400 );
		}

		$rotated = $this->store->rotate_refresh_token( $refresh_token, (string) $client['client_id'], $scope, $resource );
		if ( is_wp_error( $rotated ) ) {
			return $this->oauth_response(
				array(
					'error'             => $rotated->get_error_code(),
					'error_description' => $rotated->get_error_message(),
				),
				400
			);
		}

		return $this->oauth_response( $rotated, 200 );
	}

	private function handle_authorize_request(): void {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'X-Frame-Options: DENY' );

		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			$this->send_html( Xophz_Compass_MCP_Consent_View::render_error( 'MCP OAuth Disabled', 'OAuth 2.1 access is disabled on this site.' ), 403 );
		}

		$params = array(
			'client_id'             => sanitize_text_field( wp_unslash( $_REQUEST['client_id'] ?? '' ) ),
			'redirect_uri'          => wp_unslash( $_REQUEST['redirect_uri'] ?? '' ),
			'response_type'         => sanitize_text_field( wp_unslash( $_REQUEST['response_type'] ?? '' ) ),
			'scope'                 => sanitize_text_field( wp_unslash( $_REQUEST['scope'] ?? 'mcp:read' ) ),
			'state'                 => sanitize_text_field( wp_unslash( $_REQUEST['state'] ?? '' ) ),
			'code_challenge'        => sanitize_text_field( wp_unslash( $_REQUEST['code_challenge'] ?? '' ) ),
			'code_challenge_method' => sanitize_text_field( wp_unslash( $_REQUEST['code_challenge_method'] ?? '' ) ),
			'resource'              => esc_url_raw( wp_unslash( $_REQUEST['resource'] ?? '' ) ),
		);

		$client = $this->clients->get_client( $params['client_id'] );
		if ( ! $client || ! $this->clients->client_allows_redirect_uri( $client, $params['redirect_uri'] ) ) {
			$this->send_html( Xophz_Compass_MCP_Consent_View::render_error( 'Invalid Client or Redirect URI', 'The client_id or redirect_uri is not registered on this site.' ), 400 );
		}

		if ( 'code' !== $params['response_type'] || '' === $params['code_challenge'] || 'S256' !== $params['code_challenge_method'] ) {
			$this->redirect_oauth_error( $params['redirect_uri'], 'invalid_request', $params['state'] );
		}

		if ( ! is_user_logged_in() ) {
			$return_url = add_query_arg( array_filter( $params, static fn( $v ) => '' !== $v ), self::canonical_url( '/compass-mcp-oauth/authorize' ) );
			wp_safe_redirect( wp_login_url( $return_url ) );
			exit;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			$this->send_html( Xophz_Compass_MCP_Consent_View::render_error( 'Insufficient Permissions', 'Administrator access is required to connect external AI clients.' ), 403 );
		}

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			$this->process_authorize_post( $params );
		}

		$user = wp_get_current_user();
		$html = Xophz_Compass_MCP_Consent_View::render_consent_page(
			array(
				'client_name'      => $client['client_name'] ?? 'MCP Client',
				'redirect_host'    => (string) wp_parse_url( $params['redirect_uri'], PHP_URL_HOST ),
				'site_name'        => get_bloginfo( 'name' ),
				'site_host'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'user_login'       => $user->user_login,
				'allow_writes'     => Xophz_Compass_MCP_OAuth_Clients::are_writes_enabled(),
				'is_super_admin'   => is_super_admin(),
				'requested_scopes' => Xophz_Compass_MCP_OAuth_Clients::normalize_scopes( $params['scope'], is_super_admin() ),
				'action_url'       => self::canonical_url( '/compass-mcp-oauth/authorize' ),
				'nonce_html'       => wp_nonce_field( 'xophz_mcp_oauth_consent_' . $params['client_id'], '_wpnonce', true, false ),
				'hidden'           => $params,
			)
		);
		$this->send_html( $html, 200 );
	}

	/**
	 * @param array<string, string> $params
	 */
	private function process_authorize_post( array $params ): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'xophz_mcp_oauth_consent_' . $params['client_id'] ) ) {
			$this->send_html( Xophz_Compass_MCP_Consent_View::render_error( 'Session Expired', 'Security check failed. Close this window and retry from your AI app.' ), 403 );
		}

		if ( 'approve' !== sanitize_key( wp_unslash( $_POST['decision'] ?? 'deny' ) ) ) {
			$this->redirect_oauth_error( $params['redirect_uri'], 'access_denied', $params['state'] );
		}

		$raw_posted = isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] )
			? implode( ' ', array_map( 'sanitize_text_field', wp_unslash( $_POST['scopes'] ) ) )
			: 'mcp:read';
		$approved   = Xophz_Compass_MCP_OAuth_Clients::normalize_scopes( $raw_posted, is_super_admin() );

		$code = $this->clients->issue_auth_code(
			$params['client_id'],
			get_current_user_id(),
			$params['redirect_uri'],
			$params['code_challenge'],
			$approved,
			$params['resource']
		);

		wp_redirect( add_query_arg( array_filter( array( 'code' => $code, 'state' => $params['state'] ), static fn( $v ) => '' !== $v ), $params['redirect_uri'] ) );
		exit;
	}

	private function redirect_oauth_error( string $redirect_uri, string $error, string $state ): void {
		wp_redirect( add_query_arg( array_filter( array( 'error' => $error, 'state' => $state ), static fn( $v ) => '' !== $v ), $redirect_uri ) );
		exit;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function serve_metadata( array $payload ): void {
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Authorization' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		if ( 'OPTIONS' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			status_header( 204 );
			exit;
		}

		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			status_header( 404 );
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( array( 'error' => 'oauth_disabled' ) );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * @return array{client_id: string, client_secret: string}
	 */
	private function extract_client_credentials( WP_REST_Request $request ): array {
		$auth = (string) ( $request->get_header( 'authorization' ) ?? '' );
		if ( preg_match( '/^\s*Basic\s+(.+)$/i', $auth, $m ) ) {
			$decoded = base64_decode( trim( $m[1] ), true );
			if ( is_string( $decoded ) && str_contains( $decoded, ':' ) ) {
				$parts = explode( ':', $decoded, 2 );
				return array( 'client_id' => urldecode( $parts[0] ), 'client_secret' => urldecode( $parts[1] ) );
			}
		}

		return array(
			'client_id'     => sanitize_text_field( (string) $request->get_param( 'client_id' ) ),
			'client_secret' => (string) $request->get_param( 'client_secret' ),
		);
	}

	private function check_rate_limit( string $bucket, int $max_hits, int $window_sec ): bool {
		$ip    = (string) ( $_SERVER['REMOTE_ADDR'] ?? 'unknown' );
		$key   = 'xophz_mcp_rl_' . $bucket . '_' . hash( 'sha256', $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $max_hits ) {
			return false;
		}
		set_transient( $key, $count + 1, $window_sec );
		return true;
	}

	private function normalized_request_path(): string {
		$uri  = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && str_starts_with( ltrim( $path, '/' ), $home_path . '/' ) ) {
			$path = substr( ltrim( $path, '/' ), strlen( $home_path ) );
		}
		$trimmed = '/' . trim( $path, '/' );
		return '/' === $trimmed ? '' : $trimmed;
	}

	private static function detect_scheme(): string {
		if ( is_ssl() || 'https' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) ) {
			return 'https';
		}
		return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? 'https' : 'http';
	}

	/**
	 * @param array<string, mixed> $body
	 */
	private function oauth_response( array $body, int $status ): WP_REST_Response {
		$res = new WP_REST_Response( $body, $status );
		$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate' );
		$res->header( 'Pragma', 'no-cache' );
		return $res;
	}

	private function send_html( string $html, int $status ): void {
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $html;
		exit;
	}
}
