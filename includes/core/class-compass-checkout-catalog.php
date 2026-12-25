<?php
/**
 * Prices and billing terms for the public Stripe checkout routes.
 *
 * Those routes accept requests from anyone, so the request only says which
 * product is wanted. What it costs, and whether it renews, is decided here.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Checkout_Catalog {

	const ONBOARDING_FEE = 749.00;

	const DIY_PLANS = array( 'diy', 'selfhost', 'self-host', 'bare' );

	const PLAN_MODES = array( 'diy', 'selfhost', 'self-host', 'whiteglove', 'concierge', 'done-for-you', 'doneforyou' );

	/**
	 * Hosting tiers, all billed monthly: name, DIY price, WhiteGLOVE price, concierge hours.
	 */
	const HOSTING = array(
		'quantum'            => array( 'Quantum', 14.99, 149.00, 1 ),
		'bronze'             => array( 'Bronze', 34.99, 299.00, 2 ),
		'silver'             => array( 'Silver', 74.99, 399.00, 3 ),
		'silver-enhanced'    => array( 'Silver Enhanced', 99.99, 599.00, 4 ),
		'gold'               => array( 'Gold', 129.99, 799.00, 5 ),
		'gold-enhanced'      => array( 'Gold Enhanced', 242.40, 999.00, 6 ),
		'platinum'           => array( 'Platinum', 299.00, 1299.00, 7 ),
		'platinum-enhanced'  => array( 'Platinum Enhanced', 420.42, 1799.00, 10 ),
		'uranium'            => array( 'Uranium', 650.00, 2499.00, 10 ),
		'titanium'           => array( 'Titanium', 1250.00, 3499.00, 12 ),
		'palladium'          => array( 'Palladium', 2499.00, 4999.00, 20 ),
		'palladium-enhanced' => array( 'Palladium Enhanced', 4999.00, 4999.00, 30 ),
		'rhodium'            => array( 'Rhodium', 7500.00, 7500.00, 40 ),
		'iridium'            => array( 'Iridium', 10000.00, 10000.00, 50 ),
	);

	/**
	 * Products requested by title (`product_name` or `license`): price, renews monthly.
	 */
	const PRODUCTS = array(
		'Glassmorphic UI Kit (Single Site License)'             => array( 49.98, false ),
		'Glassmorphic UI Kit (Agency 5-Site License)'           => array( 149.98, false ),
		'Glassmorphic UI Kit (Unlimited Commercial License)'    => array( 399.98, false ),
		'Sovereign Ecosystem Engine (Monthly Subscription)'     => array( 99.98, true ),
		'Castle in the Cloud (3-Month Engagement Contract)'     => array( 3499.98, true ),
		'Castle in the Cloud (6-Month White-Glove Contract)'    => array( 3499.98, true ),
		'Chemical X: Single Developer License'                  => array( 27.00, false ),
		'Chemical X: Team Power Puff (Unlimited Lifetime)'      => array( 97.00, false ),
	);

	/**
	 * Resolve a checkout request to the product the server sells.
	 *
	 * @param WP_REST_Request $request Checkout request.
	 * @return array|WP_Error Keys: price, recurring, setup_fee, product_name, license, tier, is_diy.
	 */
	public static function resolve_request( $request ) {
		$tier = self::text( $request, 'tier' ) ?: self::text( $request, 'tier_id' );
		$tier = strtolower( $tier );

		if ( isset( self::HOSTING[ $tier ] ) ) {
			return self::hosting_plan( $tier, in_array( self::requested_plan( $request ), self::DIY_PLANS, true ) );
		}

		foreach ( array( 'product_name', 'license' ) as $key ) {
			$title = self::text( $request, $key );
			if ( isset( self::PRODUCTS[ $title ] ) ) {
				return self::product( $title );
			}
		}

		return new WP_Error( 'unknown_product', 'This product is not available for checkout.', array( 'status' => 400 ) );
	}

	/**
	 * Stripe line items for the one-time setup fee: one item, or none when the product has no fee.
	 * With no `recurring` key, Stripe bills it once, on the first invoice of the subscription.
	 *
	 * @param array $product Product from resolve_request().
	 * @return array Line items to append to the plan's own.
	 */
	public static function setup_fee_line_items( array $product ): array {
		if ( $product['setup_fee'] <= 0 ) {
			return array();
		}

		return array(
			array(
				'price_data' => array(
					'currency'     => 'usd',
					'product_data' => array( 'name' => 'White Glove Setup & Onboarding Fee' ),
					'unit_amount'  => (int) round( $product['setup_fee'] * 100 ),
				),
				'quantity'   => 1,
			),
		);
	}

	private static function hosting_plan( string $tier, bool $is_diy ): array {
		list( $name, $diy_price, $white_glove_price, $hours ) = self::HOSTING[ $tier ];

		return array(
			'price'        => $is_diy ? $diy_price : $white_glove_price,
			'recurring'    => true,
			'setup_fee'    => $is_diy ? 0.0 : self::ONBOARDING_FEE,
			'product_name' => 'YouMeOS Tesseract - ' . $name . ( $is_diy ? 'BOX (DIY)' : 'BOX (White Glove Concierge)' ),
			'license'      => 'Tesseract ' . $name . ( $is_diy ? 'BOX - DIY Bare Hosting' : 'BOX - White Glove Concierge (' . $hours . 'h Support)' ),
			'tier'         => $tier,
			'is_diy'       => $is_diy,
		);
	}

	private static function product( string $title ): array {
		list( $price, $recurring ) = self::PRODUCTS[ $title ];
		$is_branded = 0 === strpos( $title, 'Chemical X' );

		return array(
			'price'        => $price,
			'recurring'    => $recurring,
			'setup_fee'    => 0.0,
			'product_name' => $is_branded ? $title : 'My Compass - ' . $title,
			'license'      => $title,
			'tier'         => '',
			'is_diy'       => false,
		);
	}

	private static function requested_plan( $request ): string {
		foreach ( array( 'plan', 'tier_type', 'service', 'type' ) as $key ) {
			$plan = strtolower( self::text( $request, $key ) );
			if ( '' !== $plan ) {
				return $plan;
			}
		}
		$mode = strtolower( self::text( $request, 'mode' ) );
		return in_array( $mode, self::PLAN_MODES, true ) ? $mode : '';
	}

	private static function text( $request, string $key ): string {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
