<?php
/**
 * MCP Gateway Middleware: Bearer auth resolution, 401 RFC 9728 challenges,
 * CORS headers, OAuth scope verification, and Safe Mode guardrails.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_Guard {

	private Xophz_Compass_MCP_OAuth_Store $store;

	/** @var array<string, mixed>|null */
	private ?array $active_oauth_session = null;
	private string $auth_error           = '';

	public function __construct( ?Xophz_Compass_MCP_OAuth_Store $store = null ) {
		$this->store = $store ?? new Xophz_Compass_MCP_OAuth_Store();
	}

	/**
	 * Resolve WP user ID when a request presents a Compass OAuth Bearer token.
	 *
	 * @param int|false $user_id Current user ID from earlier filters.
	 * @return int|false
	 */
	public function filter_determine_current_user( $user_id ) {
		$bearer = $this->extract_bearer_token();
		if ( '' === $bearer || ! str_starts_with( $bearer, 'cmp_at_' ) ) {
			return $user_id;
		}

		if ( ! Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			$this->auth_error = 'invalid_token';
			return 0;
		}

		$session = $this->store->find_by_access_token( $bearer );
		if ( null === $session ) {
			$this->auth_error = 'invalid_token';
			return 0;
		}

		$this->active_oauth_session = $session;
		$this->auth_error           = '';
		$this->store->touch_session( (string) $session['session_id'] );

		return (int) $session['user_id'];
	}

	/**
	 * Authorize active OAuth Bearer sessions past cookie nonce checks and surface 401 on invalid tokens.
	 *
	 * @param mixed $result Current REST auth result.
	 * @return mixed
	 */
	public function filter_rest_authentication_errors( $result ) {
		if ( null !== $this->active_oauth_session ) {
			return true;
		}
		if ( '' !== $this->auth_error ) {
			return new WP_Error(
				'invalid_token',
				'OAuth access token is invalid or expired.',
				array( 'status' => 401 )
			);
		}
		return $result;
	}

	/**
	 * Attach RFC 9728 WWW-Authenticate on 401 MCP responses and no-store on OAuth routes.
	 *
	 * @param mixed           $result  WP_HTTP_Response or WP_Error.
	 * @param WP_REST_Server  $server  REST server instance.
	 * @param WP_REST_Request $request REST request instance.
	 * @return mixed
	 */
	public function filter_rest_post_dispatch( $result, $server, $request ) {
		if ( ! $result instanceof WP_HTTP_Response || ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route = $request->get_route();
		if ( str_starts_with( $route, '/xophz-compass/v1/mcp/oauth/' ) ) {
			$result->header( 'Cache-Control', 'no-store, no-cache, must-revalidate' );
			$result->header( 'Pragma', 'no-cache' );
			return $result;
		}

		if ( str_starts_with( $route, '/mcp/' ) && 401 === $result->get_status() && Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled() ) {
			$header = sprintf(
				'Bearer resource_metadata="%s", scope="mcp:read"',
				Xophz_Compass_MCP_OAuth::canonical_url( '/.well-known/oauth-protected-resource' )
			);
			if ( '' !== $this->auth_error ) {
				$header .= ', error="' . sanitize_key( $this->auth_error ) . '"';
			}
			$result->header( 'WWW-Authenticate', $header );
			$result->header( 'Cache-Control', 'no-store, no-cache, must-revalidate' );
		}

		return $result;
	}

	/**
	 * @param list<string> $headers
	 * @return list<string>
	 */
	public function filter_exposed_cors_headers( array $headers ): array {
		foreach ( array( 'MCP-Session-Id', 'WWW-Authenticate' ) as $extra ) {
			if ( ! in_array( $extra, $headers, true ) ) {
				$headers[] = $extra;
			}
		}
		return $headers;
	}

	/**
	 * @param list<string> $headers
	 * @return list<string>
	 */
	public function filter_allowed_cors_headers( array $headers ): array {
		foreach ( array( 'Authorization', 'Content-Type', 'MCP-Session-Id', 'MCP-Protocol-Version' ) as $extra ) {
			if ( ! in_array( $extra, $headers, true ) ) {
				$headers[] = $extra;
			}
		}
		return $headers;
	}

	/**
	 * Enforce OAuth token scopes and Safe Mode before mcp-adapter executes a tool.
	 *
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool slug.
	 * @param mixed  $mcp_tool  McpTool object.
	 * @param mixed  $server    McpServer object.
	 * @return mixed
	 */
	public function filter_pre_tool_call( $args, string $tool_name, $mcp_tool, $server ) {
		if ( null === $this->active_oauth_session ) {
			return $args;
		}

		$scopes = is_array( $this->active_oauth_session['scopes'] ?? null )
			? $this->active_oauth_session['scopes']
			: array();

		if ( ! in_array( 'mcp:read', $scopes, true ) ) {
			return new WP_Error( 'mcp_scope_denied', 'OAuth session lacks required mcp:read scope.' );
		}

		if ( in_array( $tool_name, array( 'mcp-adapter-discover-abilities', 'mcp-adapter-get-ability-info' ), true ) ) {
			return $args;
		}

		$ability_name = $this->resolve_ability_name( $tool_name, is_array( $args ) ? $args : array(), $mcp_tool );
		if ( '' === $ability_name ) {
			return $this->require_write_permission( $args, $scopes );
		}

		if ( str_starts_with( $ability_name, 'moving-castle/' ) && ! in_array( 'mcp:network', $scopes, true ) ) {
			return new WP_Error( 'mcp_scope_denied', 'Token lacks required mcp:network scope for Moving Castle abilities.' );
		}

		if ( self::is_ability_readonly( $ability_name ) ) {
			return $args;
		}

		return $this->require_write_permission( $args, $scopes );
	}

	public static function is_ability_readonly( string $ability_name ): bool {
		if ( '' === $ability_name || ! function_exists( 'wp_get_ability' ) ) {
			return false;
		}
		$ability = wp_get_ability( $ability_name );
		if ( ! $ability ) {
			return false;
		}
		$meta        = $ability->get_meta();
		$annotations = is_array( $meta['annotations'] ?? null ) ? $meta['annotations'] : array();
		if ( ! empty( $annotations['destructive'] ) ) {
			return false;
		}
		return true === ( $annotations['readonly'] ?? null ) || true === ( $annotations['readOnlyHint'] ?? null );
	}

	/**
	 * @param mixed        $args
	 * @param list<string> $scopes
	 * @return mixed
	 */
	private function require_write_permission( $args, array $scopes ) {
		if ( ! Xophz_Compass_MCP_OAuth_Clients::are_writes_enabled() ) {
			return new WP_Error(
				'mcp_safe_mode_blocked',
				'Read-Only Safe Mode is active. Enable MCP Write Access in Compass to run mutating tools.'
			);
		}
		if ( ! in_array( 'mcp:write', $scopes, true ) ) {
			return new WP_Error(
				'mcp_scope_denied',
				'Token lacks required mcp:write scope for mutating abilities.'
			);
		}
		return $args;
	}

	/**
	 * @param array<string, mixed> $args
	 * @param mixed                $mcp_tool
	 */
	private function resolve_ability_name( string $tool_name, array $args, $mcp_tool ): string {
		if ( 'mcp-adapter-execute-ability' === $tool_name ) {
			return is_string( $args['ability_name'] ?? null ) ? $args['ability_name'] : '';
		}
		if ( is_object( $mcp_tool ) && method_exists( $mcp_tool, 'get_observability_context' ) ) {
			$ctx = $mcp_tool->get_observability_context();
			return is_string( $ctx['ability_name'] ?? null ) ? $ctx['ability_name'] : '';
		}
		return '';
	}

	private function extract_bearer_token(): string {
		$header = '';
		if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = (string) wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] );
		} elseif ( ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$header = (string) wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
		} elseif ( function_exists( 'apache_request_headers' ) ) {
			$headers = apache_request_headers();
			$header  = (string) ( $headers['Authorization'] ?? $headers['authorization'] ?? '' );
		}

		if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $header, $m ) ) {
			return $m[1];
		}
		return '';
	}
}
