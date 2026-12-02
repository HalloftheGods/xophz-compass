<?php
/**
 * MCP bridge: republishes Compass abilities through the native WordPress Abilities API
 * so the MCP Adapter (and the "MCP Access" screen) can see and serve them.
 *
 * Compass keeps its own registry (core abilities, the REST bridge and the
 * `compass_abilities_registry` filter). Only abilities registered with
 * wp_register_ability() reach MCP, so this class mirrors every executable Compass
 * ability into the native registry. Execution and permission checks still run through
 * Xophz_Compass_Aurora_Abilities, so MCP clients get exactly the same rules as North.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_Bridge {

	const CATEGORY = 'compass';

	/**
	 * Register the shared "compass" ability category.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Compass', 'xophz-compass' ),
				'description' => __( 'Compass tools and the plugins in its ecosystem.', 'xophz-compass' ),
			)
		);
	}

	/**
	 * Mirror every executable, non-native Compass ability into the Abilities API.
	 */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) || ! class_exists( 'Xophz_Compass_Aurora_Abilities' ) ) {
			return;
		}

		$seen = array();

		foreach ( Xophz_Compass_Aurora_Abilities::get_all( false ) as $ability ) {
			if ( empty( $ability['executable'] ) ) {
				continue;
			}

			$name = self::to_wp_name( (string) $ability['id'] );
			if ( '' === $name || isset( $seen[ $name ] ) ) {
				continue;
			}
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}
			$seen[ $name ] = true;

			$mutating = ! empty( $ability['mutating'] );
			$id       = (string) $ability['id'];

			wp_register_ability(
				$name,
				array(
					'label'               => (string) $ability['name'],
					'description'         => (string) $ability['description'],
					'category'            => self::CATEGORY,
					'input_schema'        => $ability['input_schema'],
					'execute_callback'    => static function ( $input = null ) use ( $id ) {
						return self::run( $id, $input );
					},
					'permission_callback' => static function () use ( $ability ) {
						return Xophz_Compass_Aurora_Abilities::check_permission( $ability );
					},
					'meta'                => array(
						'show_in_rest'   => true,
						'annotations'    => array(
							'readonly'    => ! $mutating,
							'destructive' => $mutating,
							'idempotent'  => ! $mutating,
						),
						'mcp'            => array(
							/**
							 * Filter whether a Compass ability is public on the MCP server.
							 * Admins can still hide it from the MCP Access screen.
							 *
							 * @param bool                 $public  Default true.
							 * @param array<string, mixed> $ability Normalized Compass ability.
							 */
							'public' => (bool) apply_filters( 'compass_mcp_expose_ability', true, $ability ),
						),
						'compass_bridge' => $id,
					),
				)
			);
		}
	}

	/**
	 * Run a Compass ability and convert its envelope into a WP return value.
	 *
	 * @param string $ability_id Compass ability ID.
	 * @param mixed  $input      Input from the Abilities API.
	 * @return mixed|WP_Error
	 */
	private static function run( string $ability_id, $input ) {
		$arguments = is_array( $input ) ? $input : array();
		$result    = Xophz_Compass_Aurora_Abilities::execute( $ability_id, $arguments );

		if ( empty( $result['ok'] ) ) {
			return new WP_Error(
				'compass_ability_failed',
				(string) ( $result['error'] ?? 'Ability failed.' )
			);
		}

		return $result['data'];
	}

	/**
	 * Convert a Compass ability ID into a valid Abilities API name (`namespace/name`).
	 * Returns '' when no valid name can be built.
	 */
	public static function to_wp_name( string $ability_id ): string {
		$parts = array();

		foreach ( explode( '/', strtolower( $ability_id ) ) as $segment ) {
			$segment = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $segment ), '-' );
			if ( '' !== $segment ) {
				$parts[] = $segment;
			}
		}

		if ( empty( $parts ) ) {
			return '';
		}
		if ( 1 === count( $parts ) ) {
			array_unshift( $parts, 'compass' );
		}

		return implode( '/', $parts );
	}
}
