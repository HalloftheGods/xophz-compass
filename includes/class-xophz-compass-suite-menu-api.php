<?php
/**
 * Public Suite Menu REST API for My Remarkably Organized Suite.
 *
 * Exposes the WordPress navigation menu assigned to the
 * `remarkably_organized_suite` menu location (or a menu named
 * "My Remarkably Organized Suite") as a public, CORS-enabled JSON
 * feed at `/wp-json/xophz-compass/v1/suite-menu` so every subdomain
 * stays in sync from a single source of truth on mycompassconsulting.com.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Suite_Menu_API {

	const NAMESPACE = 'xophz-compass/v1';
	const ROUTE = '/suite-menu';
	const MENU_LOCATION = 'remarkably_organized_suite';
	const DEFAULT_LABEL = 'My Remarkably Organized Suite';

	/**
	 * Register the dedicated WP nav menu location so admins can edit
	 * the cross-subdomain bar from Appearance -> Menus.
	 */
	public function register_menu_location() {
		register_nav_menus(
			array(
				self::MENU_LOCATION => __( 'My Remarkably Organized Suite', 'xophz-compass' ),
			)
		);
	}

	/**
	 * Register the public read-only REST route.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_suite_menu' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'menu'     => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'location' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Attach public CORS and short-lived cache headers for the suite menu route.
	 *
	 * @param WP_HTTP_Response $result  Response object.
	 * @param WP_REST_Server   $server  Server instance.
	 * @param WP_REST_Request  $request Request object.
	 * @return WP_HTTP_Response
	 */
	public function filter_rest_post_dispatch( $result, $server, $request ) {
		$expected_route = '/' . self::NAMESPACE . self::ROUTE;
		if ( ! $request instanceof WP_REST_Request || $request->get_route() !== $expected_route ) {
			return $result;
		}

		if ( $result instanceof WP_HTTP_Response ) {
			$result->header( 'Access-Control-Allow-Origin', '*' );
			$result->header( 'Access-Control-Allow-Methods', 'GET, OPTIONS' );
			$result->header( 'Cache-Control', 'public, max-age=300, stale-while-revalidate=600' );
		}

		return $result;
	}

	/**
	 * Return the suite menu items from WordPress, or the canonical fallback list.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function get_suite_menu( WP_REST_Request $request ) {
		$menu_param     = (string) $request->get_param( 'menu' );
		$location_param = (string) $request->get_param( 'location' );
		$location       = '' !== $location_param ? $location_param : self::MENU_LOCATION;

		$menu_object = $this->resolve_menu_object( $menu_param, $location );
		$wp_items    = $menu_object ? wp_get_nav_menu_items( $menu_object->term_id ) : false;

		$items = array();
		if ( is_array( $wp_items ) && ! empty( $wp_items ) ) {
			foreach ( $wp_items as $item ) {
				if ( ! empty( $item->menu_item_parent ) && '0' !== (string) $item->menu_item_parent ) {
					continue;
				}
				$url   = isset( $item->url ) ? esc_url_raw( (string) $item->url ) : '';
				$label = isset( $item->title ) ? wp_strip_all_tags( (string) $item->title ) : '';
				if ( '' === $url || '' === $label ) {
					continue;
				}
				$items[] = array(
					'id'     => $this->derive_item_id( $item, $url, $label ),
					'label'  => $label,
					'url'    => $url,
					'target' => isset( $item->target ) ? sanitize_key( (string) $item->target ) : '',
				);
			}
		}

		$from_wordpress = ! empty( $items );
		if ( ! $from_wordpress ) {
			$items = $this->default_items();
		}

		$label = ( $from_wordpress && $menu_object && ! empty( $menu_object->name ) )
			? (string) $menu_object->name
			: self::DEFAULT_LABEL;

		return new WP_REST_Response(
			array(
				'label'     => $label,
				'source'    => $from_wordpress ? 'wordpress' : 'default',
				'location'  => $location,
				'updatedAt' => gmdate( 'c' ),
				'items'     => $items,
			),
			200
		);
	}

	/**
	 * Resolve a WP nav menu by explicit query param, theme location, or canonical menu name/slug.
	 *
	 * @param string $menu_param Explicit menu slug, name, or ID.
	 * @param string $location   Nav menu location slug.
	 * @return WP_Term|false
	 */
	private function resolve_menu_object( string $menu_param, string $location ) {
		if ( '' !== $menu_param ) {
			$explicit = wp_get_nav_menu_object( $menu_param );
			if ( $explicit ) {
				return $explicit;
			}
		}

		$locations = get_nav_menu_locations();
		if ( is_array( $locations ) && ! empty( $locations[ $location ] ) ) {
			$assigned = wp_get_nav_menu_object( (int) $locations[ $location ] );
			if ( $assigned ) {
				return $assigned;
			}
		}

		$fallback_names = array(
			self::DEFAULT_LABEL,
			'my-remarkably-organized-suite',
			'remarkably-organized-suite',
		);
		foreach ( $fallback_names as $candidate ) {
			$found = wp_get_nav_menu_object( $candidate );
			if ( $found ) {
				return $found;
			}
		}

		return false;
	}

	/**
	 * Derive a stable lowercase app id from a WP menu item's `suite-<id>` class,
	 * subdomain host, or title so subdomains can highlight the active app automatically.
	 *
	 * @param object $item  WP nav menu item.
	 * @param string $url   Sanitized item URL.
	 * @param string $label Item title.
	 * @return string
	 */
	private function derive_item_id( $item, string $url, string $label ): string {
		if ( ! empty( $item->classes ) && is_array( $item->classes ) ) {
			foreach ( $item->classes as $css_class ) {
				if ( is_string( $css_class ) && 0 === strpos( $css_class, 'suite-' ) ) {
					$slug = sanitize_key( substr( $css_class, 6 ) );
					if ( '' !== $slug ) {
						return $slug;
					}
				}
			}
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			$host_lower = strtolower( $host );
			if ( 'mycompassconsulting.com' === $host_lower || 'www.mycompassconsulting.com' === $host_lower ) {
				return 'consulting';
			}
			$parts = explode( '.', $host_lower );
			if ( count( $parts ) >= 3 ) {
				$subdomain = sanitize_key( $parts[0] );
				if ( '' !== $subdomain && 'www' !== $subdomain ) {
					return $subdomain;
				}
			}
		}

		return sanitize_title( $label );
	}

	/**
	 * Canonical 10-link fallback menu used until a menu is saved in Appearance -> Menus.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function default_items(): array {
		return array(
			array( 'id' => 'consulting', 'label' => 'Consulting', 'url' => 'https://mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'planner', 'label' => 'Planner', 'url' => 'https://planner.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'meetings', 'label' => 'Meetings', 'url' => 'https://meetings.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'study', 'label' => 'Study', 'url' => 'https://study.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'puzzles', 'label' => 'Puzzles', 'url' => 'https://puzzles.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'grimoire', 'label' => 'Grimoire', 'url' => 'https://grimoire.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'invoice', 'label' => 'Invoice', 'url' => 'https://invoice.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'quote', 'label' => 'Quote', 'url' => 'https://quote.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'inventory', 'label' => 'Inventory', 'url' => 'https://inventory.mycompassconsulting.com', 'target' => '' ),
			array( 'id' => 'forms', 'label' => 'Forms', 'url' => 'https://forms.mycompassconsulting.com', 'target' => '' ),
		);
	}
}
