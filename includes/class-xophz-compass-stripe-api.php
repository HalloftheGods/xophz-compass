<?php

/**
 * The Stripe Checkout API
 *
 * Handles the REST API endpoints to generate Stripe Checkout Sessions
 * for buying My Compass licenses or the Developer UI Kit.
 *
 * @since      1.0.0
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

class Xophz_Compass_Stripe_API {

	/**
	 * Register the REST API routes for Stripe.
	 */
	public function register_routes() {
		add_filter( 'rest_authentication_errors', array( $this, 'bypass_cookie_check_for_checkout' ), 101 );

		register_rest_route( 'xophz/v1', '/stripe/checkout', array(
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_checkout_session' ),
				'permission_callback' => '__return_true', // Allow public checkouts
				'args'                => array(
					'price' => array(
						'required' => true,
					),
					'license' => array(
						'required' => true,
						'type'     => 'string',
					),
					'success_url' => array(
						'required' => false,
						'type'     => 'string',
					),
					'cancel_url' => array(
						'required' => false,
						'type'     => 'string',
					),
					'product_name' => array(
						'required' => false,
						'type'     => 'string',
					),
					'tier' => array(
						'required' => false,
						'type'     => 'string',
					),
				),
			)
		) );

		register_rest_route( 'xophz/v1', '/stripe/billing-portal', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'create_billing_portal_session' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	/**
	 * Bypass rest_cookie_invalid_nonce for public Stripe checkout endpoints.
	 *
	 * @param WP_Error|null|bool $result
	 * @return WP_Error|null|bool
	 */
	public function bypass_cookie_check_for_checkout( $result ) {
		if ( is_wp_error( $result ) && $result->get_error_code() === 'rest_cookie_invalid_nonce' ) {
			$rest_route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? $GLOBALS['wp']->query_vars['rest_route'] : '';
			if ( empty( $rest_route ) && isset( $_SERVER['REQUEST_URI'] ) ) {
				$rest_route = $_SERVER['REQUEST_URI'];
			}
			if ( strpos( $rest_route, '/xophz/v1/stripe/checkout' ) !== false ) {
				return true;
			}
		}
		return $result;
	}

	/**
	 * Retrieve the Stripe secret key from the stripe_secret_key connector (STRIPE_SECRET_KEY env
	 * var, then constant, then its option). The retired xophz_compass_stripe_secret_key option is
	 * moved into the connector by Xophz_Compass_Credential_Migration.
	 */
	private function get_secret_key() {
		return Xophz_Compass_Connector_Key::get( 'stripe_secret_key' );
	}

	/**
	 * Create a Stripe Checkout Session.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_checkout_session( $request ) {
		$price = (float) $request->get_param( 'price' );
		$license = sanitize_text_field( (string) $request->get_param( 'license' ) );
		$product_name = sanitize_text_field( (string) $request->get_param( 'product_name' ) );
		$raw_success_url = (string) $request->get_param( 'success_url' );
		$success_url = esc_url_raw( $raw_success_url );
		if ( ! empty( $success_url ) && strpos( $success_url, '{CHECKOUT_SESSION_ID}' ) === false && strpos( $success_url, 'CHECKOUT_SESSION_ID' ) !== false ) {
			$success_url = str_replace( 'CHECKOUT_SESSION_ID', '{CHECKOUT_SESSION_ID}', $success_url );
		}
		$cancel_url = esc_url_raw( (string) $request->get_param( 'cancel_url' ) );
		$tier = sanitize_text_field( (string) $request->get_param( 'tier' ) );

		if ( empty( $product_name ) ) {
			if ( strpos( $license, 'Tesseract' ) === 0 || strpos( $license, 'YouMeOS' ) === 0 ) {
				$product_name = $license;
			} else {
				$product_name = 'My Compass - ' . $license;
			}
		}

		if ( empty( $success_url ) ) {
			$success_url = home_url( '/callback/stripe?status=success' . ( ! empty( $tier ) ? '&tier=' . urlencode( $tier ) : '' ) . '&session_id={CHECKOUT_SESSION_ID}' );
		}
		if ( empty( $cancel_url ) ) {
			$cancel_url = home_url( '/callback/stripe?status=cancel' . ( ! empty( $tier ) ? '&tier=' . urlencode( $tier ) : '' ) );
		}

		$secret_key = $this->get_secret_key();

		if ( empty( $secret_key ) || strpos( $secret_key, 'sk_test_Mock' ) === 0 ) {
			return new WP_Error( 'missing_stripe_key', 'Stripe Secret Key is not configured on the server.', array( 'status' => 500 ) );
		}

		$unit_amount = (int) round( $price * 100 );
		$license_lower = strtolower( $product_name . ' ' . $license );
		$is_white_glove = ( strpos( $license_lower, 'white glove' ) !== false || strpos( $license_lower, 'concierge' ) !== false );
		$is_subscription = ( strpos( $license_lower, 'month' ) !== false || strpos( $license_lower, '/mo' ) !== false || strpos( $license_lower, 'subscription' ) !== false || strpos( $license_lower, 'engine' ) !== false || strpos( $license_lower, 'sovereign' ) !== false || $price >= 99 );
		$mode = $is_subscription ? 'subscription' : 'payment';

		// Perform real Stripe checkout session creation
		$session_args = array(
			'payment_method_types' => array( 'card' ),
			'line_items' => array(
				array(
					'price_data' => array(
						'currency' => 'usd',
						'product_data' => array(
							'name' => $product_name
						),
						'unit_amount' => $unit_amount
					),
					'quantity' => 1
				)
			),
			'mode' => $mode,
			'allow_promotion_codes' => 'true',
			'success_url' => $success_url,
			'cancel_url' => $cancel_url
		);

		if ( $is_subscription ) {
			$session_args['line_items'][0]['price_data']['recurring'] = array(
				'interval' => 'month'
			);
		}

		if ( ! empty( $tier ) ) {
			$session_args['metadata'] = array(
				'tier' => $tier
			);
		}

		$extra_note = '';
		if ( $is_white_glove ) {
			$session_args['phone_number_collection'] = array(
				'enabled' => 'true'
			);
			$session_args['custom_fields'] = array(
				array(
					'key' => 'website_url',
					'label' => array(
						'type' => 'custom',
						'custom' => 'Current Website or Target Domain'
					),
					'type' => 'text',
					'optional' => 'false'
				)
			);
			$extra_note = 'Our systems engineering team will directly contact you via phone and email to coordinate your white glove setup.';
		}

		$session_args = Xophz_Compass_Stripe_Compliance::apply_to_nested_body( $session_args, array(
			'mode'              => $mode,
			'amount'            => $price,
			'interval'          => 'month',
			'extra_submit_note' => $extra_note,
		) );

		$response = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . trim( $secret_key ),
				'Content-Type'  => 'application/x-www-form-urlencoded'
			),
			'body' => http_build_query( $session_args ),
			'timeout' => 15
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_api_error', $response->get_error_message(), array( 'status' => 500 ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( isset( $body['error'] ) ) {
			return new WP_Error( 'stripe_checkout_error', $body['error']['message'], array( 'status' => 400 ) );
		}

		return rest_ensure_response( array(
			'id'      => $body['id'],
			'url'     => $body['url'],
			'is_mock' => false
		) );
	}

	/**
	 * Open a Stripe Customer Billing Portal session for online subscription cancellation.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_billing_portal_session( $request ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error( 'unauthorized', 'Authentication required.', array( 'status' => 401 ) );
		}

		$customer_id = Xophz_Compass_Stripe_Compliance::resolve_customer_id( $user_id );
		$return_url  = esc_url_raw( (string) ( $request->get_param( 'return_url' ) ?: home_url( '/#/pricing' ) ) );
		$portal      = Xophz_Compass_Stripe_Compliance::create_billing_portal_session( (string) $this->get_secret_key(), $customer_id, $return_url );

		return is_wp_error( $portal ) ? $portal : rest_ensure_response( $portal );
	}
}
