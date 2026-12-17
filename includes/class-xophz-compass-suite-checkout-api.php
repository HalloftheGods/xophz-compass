<?php
/**
 * Central Stripe Checkout & License Authority for My Remarkably Organized Suite.
 *
 * Uses the existing `stripe_secret_key` connector on mycompassconsulting.com so all
 * suite subdomains (planner, grimoire, meetings, puzzles, study, inventory, quote,
 * forms, invoice) share one live Stripe configuration and store minted keys in the
 * central `compass_gatekeeper_licenses` ledger.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Suite_Checkout_API {

	const OPTION_LICENSES = 'compass_gatekeeper_licenses';
	const REST_NAMESPACE  = 'xophz-compass/v1';

	/**
	 * Authoritative server-side catalog of Pro Packs across the suite.
	 *
	 * @return array<string, array{name:string, amount_cents:int, prefix:string, origin:string, success_path:string}>
	 */
	public static function get_app_catalog(): array {
		return array(
			'planner'   => array(
				'name'         => 'My Remarkably Organized Planner - Pro',
				'amount_cents' => 2499,
				'prefix'       => 'RO-PLN-',
				'origin'       => 'https://planner.mycompassconsulting.com',
				'success_path' => '/success?session_id={CHECKOUT_SESSION_ID}',
			),
			'grimoire'  => array(
				'name'         => 'My Compass Grimoire - Pro Pack',
				'amount_cents' => 2499,
				'prefix'       => 'RO-GRM-',
				'origin'       => 'https://grimoire.mycompassconsulting.com',
				'success_path' => '/success?session_id={CHECKOUT_SESSION_ID}',
			),
			'meetings'  => array(
				'name'         => 'My Compass Meetings - Pro Pack',
				'amount_cents' => 2499,
				'prefix'       => 'RO-MTG-',
				'origin'       => 'https://meetings.mycompassconsulting.com',
				'success_path' => '/success?session_id={CHECKOUT_SESSION_ID}',
			),
			'puzzles'   => array(
				'name'         => 'My Compass Puzzles - Pro Pack',
				'amount_cents' => 2499,
				'prefix'       => 'RO-PZL-',
				'origin'       => 'https://puzzles.mycompassconsulting.com',
				'success_path' => '/success?session_id={CHECKOUT_SESSION_ID}',
			),
			'study'     => array(
				'name'         => 'My Compass Study - Pro Pack',
				'amount_cents' => 2499,
				'prefix'       => 'RO-STD-',
				'origin'       => 'https://study.mycompassconsulting.com',
				'success_path' => '/success?session_id={CHECKOUT_SESSION_ID}',
			),
			'inventory' => array(
				'name'         => 'My Compass Inventory - Pro Pack',
				'amount_cents' => 1900,
				'prefix'       => 'HOTG-INVLOG-',
				'origin'       => 'https://inventory.mycompassconsulting.com',
				'success_path' => '/?session_id={CHECKOUT_SESSION_ID}&checkout=success',
			),
			'quote'     => array(
				'name'         => 'My Compass Quote - Pro Pack',
				'amount_cents' => 1900,
				'prefix'       => 'HOTG-QTE-',
				'origin'       => 'https://quote.mycompassconsulting.com',
				'success_path' => '/?checkout=success&license_key={LICENSE_KEY}&session_id={CHECKOUT_SESSION_ID}',
			),
			'forms'     => array(
				'name'         => 'My Compass Forms - Pro Pack',
				'amount_cents' => 2900,
				'prefix'       => 'HOTG-FRM-',
				'origin'       => 'https://forms.mycompassconsulting.com',
				'success_path' => '/playground?checkout=success&license_key={LICENSE_KEY}&session_id={CHECKOUT_SESSION_ID}',
			),
			'invoice'   => array(
				'name'         => 'My Compass Invoice - Pro Pack',
				'amount_cents' => 1900,
				'prefix'       => 'HOTG-INV-',
				'origin'       => 'https://invoice.mycompassconsulting.com',
				'success_path' => '/?checkout=success&license_key={LICENSE_KEY}&session_id={CHECKOUT_SESSION_ID}',
			),
		);
	}

	public function register_routes(): void {
		add_filter( 'rest_authentication_errors', array( $this, 'bypass_cookie_check' ), 101 );

		register_rest_route(
			self::REST_NAMESPACE,
			'/suite-checkout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_create_checkout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/suite-license/verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_verify_license' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function bypass_cookie_check( $result ) {
		if ( is_wp_error( $result ) && 'rest_cookie_invalid_nonce' === $result->get_error_code() ) {
			$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
			if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
				$route = (string) $_SERVER['REQUEST_URI'];
			}
			if (
				false !== strpos( $route, '/xophz-compass/v1/suite-checkout' ) ||
				false !== strpos( $route, '/xophz-compass/v1/suite-license/verify' )
			) {
				return true;
			}
		}
		return $result;
	}

	public function filter_rest_post_dispatch( $response, $server, $request ) {
		$route = method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';
		if (
			0 !== strpos( $route, '/xophz-compass/v1/suite-checkout' ) &&
			0 !== strpos( $route, '/xophz-compass/v1/suite-license' )
		) {
			return $response;
		}
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'Access-Control-Allow-Origin', '*' );
			$response->header( 'Access-Control-Allow-Methods', 'POST, OPTIONS' );
			$response->header( 'Access-Control-Allow-Headers', 'Content-Type' );
		}
		return $response;
	}

	private function get_stripe_secret_key(): string {
		if ( class_exists( 'Xophz_Compass_Connector_Key' ) ) {
			return (string) Xophz_Compass_Connector_Key::get( 'stripe_secret_key' );
		}
		return '';
	}

	private function is_allowed_redirect_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( 'https' === $parts['scheme'] && ( 'mycompassconsulting.com' === $host || substr( $host, -24 ) === '.mycompassconsulting.com' ) ) {
			return true;
		}
		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return true;
		}
		return false;
	}

	private function generate_license_key( string $prefix ): string {
		$hex = strtoupper( bin2hex( random_bytes( 8 ) ) );
		return $prefix . substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 8 );
	}

	public function handle_create_checkout( WP_REST_Request $request ) {
		$secret_key = $this->get_stripe_secret_key();
		if ( '' === $secret_key ) {
			return new WP_REST_Response(
				array( 'error' => 'Stripe secret key is not configured on mycompassconsulting.com.' ),
				500
			);
		}

		$app     = sanitize_key( (string) $request->get_param( 'app' ) );
		$catalog = self::get_app_catalog();
		if ( ! isset( $catalog[ $app ] ) ) {
			return new WP_REST_Response(
				array( 'error' => 'Unknown suite app.' ),
				400
			);
		}

		$product     = $catalog[ $app ];
		$tier        = sanitize_key( (string) ( $request->get_param( 'tier' ) ?: 'pro' ) );
		$license_key = sanitize_text_field( (string) $request->get_param( 'licenseKey' ) );
		if ( '' === $license_key ) {
			$license_key = $this->generate_license_key( $product['prefix'] );
		}

		$raw_success = (string) $request->get_param( 'successUrl' );
		$raw_cancel  = (string) $request->get_param( 'cancelUrl' );
		$promo_id    = sanitize_text_field( (string) $request->get_param( 'promoId' ) );

		$default_success = $product['origin'] . str_replace(
			'{LICENSE_KEY}',
			rawurlencode( $license_key ),
			$product['success_path']
		);
		$success_url = $this->is_allowed_redirect_url( $raw_success ) ? $raw_success : $default_success;
		$cancel_url  = $this->is_allowed_redirect_url( $raw_cancel ) ? $raw_cancel : ( $product['origin'] . '/?checkout=cancelled' );

		$body = array(
			'mode'                                                     => 'payment',
			'payment_method_types[0]'                                  => 'card',
			'line_items[0][price_data][currency]'                      => 'usd',
			'line_items[0][price_data][product_data][name]'            => $product['name'],
			'line_items[0][price_data][product_data][description]'     => 'Access Key: ' . $license_key,
			'line_items[0][price_data][unit_amount]'                   => (string) $product['amount_cents'],
			'line_items[0][quantity]'                                  => '1',
			'success_url'                                              => $success_url,
			'cancel_url'                                               => $cancel_url,
			'metadata[app]'                                            => $app,
			'metadata[tier]'                                           => $tier,
			'metadata[licenseKey]'                                     => $license_key,
			'invoice_creation[enabled]'                                => 'true',
			'invoice_creation[invoice_data][custom_fields][0][name]'   => 'Access Key',
			'invoice_creation[invoice_data][custom_fields][0][value]'  => $license_key,
			'invoice_creation[invoice_data][description]'              => 'Thank you for purchasing ' . $product['name'] . '! Your Access Key is: ' . $license_key,
			'invoice_creation[invoice_data][metadata][licenseKey]'     => $license_key,
			'payment_intent_data[description]'                         => $product['name'] . ' Access Key: ' . $license_key,
		);

		if ( '' !== $promo_id ) {
			$body['discounts[0][promotion_code]'] = $promo_id;
		} else {
			$body['allow_promotion_codes'] = 'true';
		}

		$response = wp_remote_post(
			'https://api.stripe.com/v1/checkout/sessions',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $secret_key,
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => $body,
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response(
				array( 'error' => $response->get_error_message() ),
				502
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status >= 400 || empty( $data['url'] ) ) {
			$msg = $data['error']['message'] ?? 'Stripe rejected checkout session creation.';
			return new WP_REST_Response( array( 'error' => $msg ), 400 );
		}

		return new WP_REST_Response(
			array(
				'url'        => (string) $data['url'],
				'sessionId'  => (string) ( $data['id'] ?? '' ),
				'licenseKey' => $license_key,
			),
			200
		);
	}

	public function handle_verify_license( WP_REST_Request $request ) {
		$license_key = strtoupper( trim( sanitize_text_field( (string) ( $request->get_param( 'licenseKey' ) ?: $request->get_param( 'key' ) ?: '' ) ) ) );
		$session_id  = trim( sanitize_text_field( (string) $request->get_param( 'sessionId' ) ) );
		$device_id   = trim( sanitize_text_field( (string) ( $request->get_param( 'deviceId' ) ?: 'browser' ) ) );
		$app         = sanitize_key( (string) $request->get_param( 'app' ) );

		$all = get_option( self::OPTION_LICENSES, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}

		// 1. Instant post-checkout verification directly against Stripe when sessionId is provided.
		if ( '' !== $session_id ) {
			$secret_key = $this->get_stripe_secret_key();
			if ( '' === $secret_key ) {
				return new WP_REST_Response(
					array( 'error' => 'Stripe secret key is not configured on mycompassconsulting.com.' ),
					500
				);
			}

			$res = wp_remote_get(
				'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $session_id ),
				array(
					'headers' => array( 'Authorization' => 'Bearer ' . $secret_key ),
					'timeout' => 15,
				)
			);

			if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) >= 400 ) {
				return new WP_REST_Response( array( 'error' => 'Unable to verify Stripe checkout session.' ), 400 );
			}

			$session        = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$payment_status = (string) ( $session['payment_status'] ?? '' );
			if ( 'paid' !== $payment_status && 'no_payment_required' !== $payment_status ) {
				return new WP_REST_Response( array( 'error' => 'Payment not completed yet.' ), 402 );
			}

			$meta        = is_array( $session['metadata'] ?? null ) ? $session['metadata'] : array();
			$session_key = strtoupper( trim( sanitize_text_field( (string) ( $meta['licenseKey'] ?? $license_key ) ) ) );
			if ( '' === $session_key ) {
				return new WP_REST_Response( array( 'error' => 'Checkout session is missing licenseKey metadata.' ), 400 );
			}

			$license_key = $session_key;
			if ( ! isset( $all[ $license_key ] ) ) {
				$now                 = current_time( 'mysql' );
				$all[ $license_key ] = array(
					'license_key'       => $license_key,
					'app'               => sanitize_key( (string) ( $meta['app'] ?? $app ?: 'all' ) ),
					'tier'              => sanitize_key( (string) ( $meta['tier'] ?? 'pro' ) ),
					'email'             => isset( $session['customer_details']['email'] ) ? sanitize_email( (string) $session['customer_details']['email'] ) : null,
					'stripe_session_id' => $session_id,
					'max_devices'       => 0,
					'devices'           => array(),
					'status'            => 'active',
					'created_at'        => $now,
					'issued_at_ms'      => (int) round( microtime( true ) * 1000 ),
					'last_used_at'      => $now,
				);
			}
		}

		if ( '' === $license_key ) {
			return new WP_REST_Response( array( 'error' => 'License key is required.' ), 400 );
		}

		$record = $all[ $license_key ] ?? null;
		if ( ! is_array( $record ) ) {
			return new WP_REST_Response( array( 'error' => 'Invalid license key.' ), 404 );
		}

		if ( ( $record['status'] ?? '' ) !== 'active' ) {
			return new WP_REST_Response( array( 'error' => 'License key is inactive or revoked.' ), 403 );
		}

		$record_app = sanitize_key( (string) ( $record['app'] ?? 'all' ) );
		if ( '' !== $app && '' !== $record_app && 'all' !== $record_app && $record_app !== $app ) {
			return new WP_REST_Response( array( 'error' => 'License key is not valid for this application.' ), 403 );
		}

		$devices = is_array( $record['devices'] ?? null ) ? $record['devices'] : array();
		if ( '' !== $device_id && ! in_array( $device_id, $devices, true ) ) {
			$max = (int) ( $record['max_devices'] ?? 0 );
			if ( $max > 0 && count( $devices ) >= $max ) {
				return new WP_REST_Response( array( 'error' => "Device limit reached ({$max} devices)." ), 403 );
			}
			$devices[] = $device_id;
		}

		$record['devices']      = $devices;
		$record['last_used_at'] = current_time( 'mysql' );
		$all[ $license_key ]    = $record;
		update_option( self::OPTION_LICENSES, $all, false );

		return new WP_REST_Response(
			array(
				'valid'        => true,
				'licenseKey'   => $license_key,
				'tier'         => (string) ( $record['tier'] ?? 'pro' ),
				'app'          => $record_app ?: 'all',
				'devicesCount' => count( $devices ),
				'deviceLimit'  => (int) ( $record['max_devices'] ?? 0 ) > 0 ? (int) $record['max_devices'] : 999,
				'issuedAt'     => (int) ( $record['issued_at_ms'] ?? round( microtime( true ) * 1000 ) ),
				'validUntil'   => null,
			),
			200
		);
	}
}
