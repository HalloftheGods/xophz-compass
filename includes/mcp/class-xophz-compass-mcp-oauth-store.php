<?php
/**
 * Hashed Bearer & refresh token session store for Compass MCP OAuth 2.1.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_OAuth_Store {

	const OPT_TOKENS         = 'xophz_compass_mcp_oauth_tokens';
	const ACCESS_TOKEN_TTL   = 3600;
	const REFRESH_TOKEN_TTL  = 2592000;
	const MAX_SESSIONS       = 100;
	const TOUCH_INTERVAL_SEC = 60;

	/**
	 * @param list<string> $scopes
	 * @return array<string, mixed>
	 */
	public function issue_tokens(
		string $client_id,
		string $client_name,
		int $user_id,
		array $scopes,
		string $resource = '',
		string $user_agent = ''
	): array {
		$now           = time();
		$session_id    = 'sess_' . bin2hex( random_bytes( 8 ) );
		$access_token  = 'cmp_at_' . bin2hex( random_bytes( 24 ) );
		$refresh_token = 'cmp_rt_' . bin2hex( random_bytes( 24 ) );

		$tokens                = $this->prune_expired_tokens( $this->load_tokens(), $now );
		$tokens[ $session_id ] = array(
			'session_id'      => $session_id,
			'client_id'       => $client_id,
			'client_name'     => $client_name,
			'user_id'         => $user_id,
			'scopes'          => array_values( $scopes ),
			'resource'        => $resource,
			'access_hash'     => hash( 'sha256', $access_token ),
			'access_expires'  => $now + self::ACCESS_TOKEN_TTL,
			'refresh_hash'    => hash( 'sha256', $refresh_token ),
			'refresh_expires' => $now + self::REFRESH_TOKEN_TTL,
			'created_at'      => $now,
			'last_used_at'    => 0,
			'user_agent'      => substr( sanitize_text_field( $user_agent ), 0, 120 ),
		);

		$this->save_tokens( $tokens );

		return array(
			'access_token'  => $access_token,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TOKEN_TTL,
			'refresh_token' => $refresh_token,
			'scope'         => implode( ' ', $scopes ),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function rotate_refresh_token(
		string $refresh_token,
		string $client_id,
		string $requested_scope = '',
		string $requested_resource = ''
	) {
		$now          = time();
		$refresh_hash = hash( 'sha256', $refresh_token );
		$tokens       = $this->load_tokens();

		foreach ( $tokens as $session_id => $session ) {
			if ( ! is_array( $session ) || empty( $session['refresh_hash'] ) ) {
				continue;
			}
			if ( ! hash_equals( (string) $session['refresh_hash'], $refresh_hash ) ) {
				continue;
			}
			if ( (int) ( $session['refresh_expires'] ?? 0 ) < $now ) {
				unset( $tokens[ $session_id ] );
				$this->save_tokens( $tokens );
				return new WP_Error( 'invalid_grant', 'Refresh token expired.', array( 'status' => 400 ) );
			}
			if ( ! hash_equals( (string) ( $session['client_id'] ?? '' ), $client_id ) ) {
				return new WP_Error( 'invalid_grant', 'Client mismatch on refresh token.', array( 'status' => 400 ) );
			}

			$bound_resource = (string) ( $session['resource'] ?? '' );
			if ( '' !== $requested_resource && '' !== $bound_resource && ! hash_equals( rtrim( $bound_resource, '/' ), rtrim( $requested_resource, '/' ) ) ) {
				return new WP_Error( 'invalid_target', 'Requested resource does not match grant.', array( 'status' => 400 ) );
			}

			$granted_scopes = is_array( $session['scopes'] ?? null ) ? $session['scopes'] : array( 'mcp:read' );
			if ( '' !== trim( $requested_scope ) ) {
				$narrowed = Xophz_Compass_MCP_OAuth_Clients::normalize_scopes( $requested_scope, true );
				foreach ( $narrowed as $scope_item ) {
					if ( ! in_array( $scope_item, $granted_scopes, true ) ) {
						return new WP_Error( 'invalid_scope', 'Requested scope exceeds original grant.', array( 'status' => 400 ) );
					}
				}
				$granted_scopes = $narrowed;
			}

			$new_access  = 'cmp_at_' . bin2hex( random_bytes( 24 ) );
			$new_refresh = 'cmp_rt_' . bin2hex( random_bytes( 24 ) );

			$session['scopes']          = array_values( $granted_scopes );
			$session['access_hash']     = hash( 'sha256', $new_access );
			$session['access_expires']  = $now + self::ACCESS_TOKEN_TTL;
			$session['refresh_hash']    = hash( 'sha256', $new_refresh );
			$session['refresh_expires'] = $now + self::REFRESH_TOKEN_TTL;

			$tokens[ $session_id ] = $session;
			$this->save_tokens( $this->prune_expired_tokens( $tokens, $now ) );

			return array(
				'access_token'  => $new_access,
				'token_type'    => 'Bearer',
				'expires_in'    => self::ACCESS_TOKEN_TTL,
				'refresh_token' => $new_refresh,
				'scope'         => implode( ' ', $granted_scopes ),
			);
		}

		return new WP_Error( 'invalid_grant', 'Invalid refresh token.', array( 'status' => 400 ) );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find_by_access_token( string $access_token ): ?array {
		if ( '' === $access_token ) {
			return null;
		}
		$now         = time();
		$access_hash = hash( 'sha256', $access_token );
		$tokens      = $this->load_tokens();

		foreach ( $tokens as $session ) {
			if ( ! is_array( $session ) || empty( $session['access_hash'] ) ) {
				continue;
			}
			if ( ! hash_equals( (string) $session['access_hash'], $access_hash ) ) {
				continue;
			}
			return ( (int) ( $session['access_expires'] ?? 0 ) >= $now ) ? $session : null;
		}

		return null;
	}

	public function touch_session( string $session_id ): void {
		$tokens = $this->load_tokens();
		if ( ! isset( $tokens[ $session_id ] ) || ! is_array( $tokens[ $session_id ] ) ) {
			return;
		}
		$now  = time();
		$last = (int) ( $tokens[ $session_id ]['last_used_at'] ?? 0 );
		if ( $now - $last < self::TOUCH_INTERVAL_SEC ) {
			return;
		}
		$tokens[ $session_id ]['last_used_at'] = $now;
		$this->save_tokens( $tokens );
	}

	public function revoke_token( string $token ): bool {
		if ( '' === $token ) {
			return false;
		}
		$digest = hash( 'sha256', $token );
		$tokens = $this->load_tokens();

		foreach ( $tokens as $session_id => $session ) {
			if ( ! is_array( $session ) ) {
				continue;
			}
			$hit_access  = ! empty( $session['access_hash'] ) && hash_equals( (string) $session['access_hash'], $digest );
			$hit_refresh = ! empty( $session['refresh_hash'] ) && hash_equals( (string) $session['refresh_hash'], $digest );
			if ( $hit_access || $hit_refresh ) {
				unset( $tokens[ $session_id ] );
				$this->save_tokens( $tokens );
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function list_sessions_for_user( int $user_id, bool $all_users = false ): array {
		$now    = time();
		$tokens = $this->prune_expired_tokens( $this->load_tokens(), $now );
		$list   = array();

		foreach ( $tokens as $session ) {
			if ( ! is_array( $session ) ) {
				continue;
			}
			$owner_id = (int) ( $session['user_id'] ?? 0 );
			if ( ! $all_users && $owner_id !== $user_id ) {
				continue;
			}
			$user   = function_exists( 'get_userdata' ) ? get_userdata( $owner_id ) : null;
			$list[] = array(
				'session_id'      => (string) ( $session['session_id'] ?? '' ),
				'client_id'       => (string) ( $session['client_id'] ?? '' ),
				'client_name'     => (string) ( $session['client_name'] ?? 'MCP Client' ),
				'user_id'         => $owner_id,
				'user_login'      => $user ? (string) $user->user_login : 'unknown',
				'scopes'          => is_array( $session['scopes'] ?? null ) ? array_values( $session['scopes'] ) : array(),
				'created_at'      => (int) ( $session['created_at'] ?? 0 ),
				'last_used_at'    => (int) ( $session['last_used_at'] ?? 0 ),
				'access_expires'  => (int) ( $session['access_expires'] ?? 0 ),
				'refresh_expires' => (int) ( $session['refresh_expires'] ?? 0 ),
			);
		}

		usort( $list, static fn( array $a, array $b ): int => $b['created_at'] <=> $a['created_at'] );
		return $list;
	}

	public function revoke_session_by_id( string $session_id, int $actor_user_id, bool $can_manage_all = false ): bool {
		$tokens = $this->load_tokens();

		if ( 'all' === $session_id ) {
			$changed = false;
			foreach ( $tokens as $id => $session ) {
				$owner_id = (int) ( $session['user_id'] ?? 0 );
				if ( $can_manage_all || $owner_id === $actor_user_id ) {
					unset( $tokens[ $id ] );
					$changed = true;
				}
			}
			if ( $changed ) {
				$this->save_tokens( $tokens );
			}
			return $changed;
		}

		if ( ! isset( $tokens[ $session_id ] ) || ! is_array( $tokens[ $session_id ] ) ) {
			return false;
		}

		$owner_id = (int) ( $tokens[ $session_id ]['user_id'] ?? 0 );
		if ( ! $can_manage_all && $owner_id !== $actor_user_id ) {
			return false;
		}

		unset( $tokens[ $session_id ] );
		$this->save_tokens( $tokens );
		return true;
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function load_tokens(): array {
		$raw = get_option( self::OPT_TOKENS, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * @param array<string, array<string, mixed>> $tokens
	 */
	private function save_tokens( array $tokens ): void {
		update_option( self::OPT_TOKENS, $tokens, false );
	}

	/**
	 * @param array<string, array<string, mixed>> $tokens
	 * @return array<string, array<string, mixed>>
	 */
	private function prune_expired_tokens( array $tokens, int $now ): array {
		$active = array();
		foreach ( $tokens as $id => $session ) {
			if ( ! is_array( $session ) || (int) ( $session['refresh_expires'] ?? 0 ) < $now ) {
				continue;
			}
			$active[ $id ] = $session;
		}
		if ( count( $active ) > self::MAX_SESSIONS ) {
			$active = array_slice( $active, -self::MAX_SESSIONS, null, true );
		}
		return $active;
	}
}
