<?php
/**
 * Compass Admin REST API for MCP OAuth 2.1 configuration and session management.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_Admin_API {

	private Xophz_Compass_MCP_OAuth_Clients $clients;
	private Xophz_Compass_MCP_OAuth_Store $store;

	public function __construct(
		?Xophz_Compass_MCP_OAuth_Clients $clients = null,
		?Xophz_Compass_MCP_OAuth_Store $store = null
	) {
		$this->clients = $clients ?? new Xophz_Compass_MCP_OAuth_Clients();
		$this->store   = $store ?? new Xophz_Compass_MCP_OAuth_Store();
	}

	public function register_routes(): void {
		register_rest_route(
			'xophz-compass/v1',
			'/mcp/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			'xophz-compass/v1',
			'/mcp/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_settings' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			'xophz-compass/v1',
			'/mcp/sessions/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revoke_session' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	public function get_status(): WP_REST_Response {
		$counts = $this->count_public_abilities();

		return new WP_REST_Response(
			array(
				'oauth_enabled'         => Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled(),
				'allow_writes'          => Xophz_Compass_MCP_OAuth_Clients::are_writes_enabled(),
				'is_super_admin'        => is_super_admin(),
				'mcp_endpoint'          => Xophz_Compass_MCP_OAuth::canonical_url( '/wp-json/mcp/mcp-adapter-default-server' ),
				'resource_metadata'     => Xophz_Compass_MCP_OAuth::canonical_url( '/.well-known/oauth-protected-resource' ),
				'auth_server_metadata'  => Xophz_Compass_MCP_OAuth::canonical_url( '/.well-known/oauth-authorization-server' ),
				'authorize_endpoint'    => Xophz_Compass_MCP_OAuth::canonical_url( '/compass-mcp-oauth/authorize' ),
				'token_endpoint'        => Xophz_Compass_MCP_OAuth::canonical_url( '/wp-json/xophz-compass/v1/mcp/oauth/token' ),
				'registration_endpoint' => Xophz_Compass_MCP_OAuth::canonical_url( '/wp-json/xophz-compass/v1/mcp/oauth/register' ),
				'abilities_count'       => $counts['total'],
				'read_abilities_count'  => $counts['read'],
				'write_abilities_count' => $counts['write'],
				'registered_clients'    => $this->clients->count_clients(),
				'sessions'              => $this->store->list_sessions_for_user( get_current_user_id(), is_super_admin() ),
			),
			200
		);
	}

	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$oauth_param = $request->get_param( 'oauth_enabled' );
		if ( null !== $oauth_param ) {
			Xophz_Compass_MCP_OAuth_Clients::set_oauth_enabled( rest_sanitize_boolean( $oauth_param ) );
		}

		$writes_param = $request->get_param( 'allow_writes' );
		if ( null !== $writes_param ) {
			Xophz_Compass_MCP_OAuth_Clients::set_writes_enabled( rest_sanitize_boolean( $writes_param ) );
		}

		return new WP_REST_Response(
			array(
				'oauth_enabled' => Xophz_Compass_MCP_OAuth_Clients::is_oauth_enabled(),
				'allow_writes'  => Xophz_Compass_MCP_OAuth_Clients::are_writes_enabled(),
			),
			200
		);
	}

	public function revoke_session( WP_REST_Request $request ): WP_REST_Response {
		$session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );
		if ( '' === $session_id ) {
			return new WP_REST_Response( array( 'message' => 'session_id is required.' ), 400 );
		}

		$revoked = $this->store->revoke_session_by_id( $session_id, get_current_user_id(), is_super_admin() );

		return new WP_REST_Response(
			array(
				'revoked'  => $revoked,
				'sessions' => $this->store->list_sessions_for_user( get_current_user_id(), is_super_admin() ),
			),
			200
		);
	}

	/**
	 * @return array{total: int, read: int, write: int}
	 */
	private function count_public_abilities(): array {
		$total = 0;
		$read  = 0;
		$write = 0;

		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return compact( 'total', 'read', 'write' );
		}

		$has_exposure = class_exists( '\\WP\\MCP\\Abilities\\McpAbilityExposure' );
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! $ability instanceof \WP_Ability ) {
				continue;
			}
			if ( $has_exposure && ! \WP\MCP\Abilities\McpAbilityExposure::is_public( $ability ) ) {
				continue;
			}
			++$total;
			if ( Xophz_Compass_MCP_Guard::is_ability_readonly( $ability->get_name() ) ) {
				++$read;
			} else {
				++$write;
			}
		}

		return compact( 'total', 'read', 'write' );
	}
}
