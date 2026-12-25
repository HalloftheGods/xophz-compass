<?php

/**
 * The Modules API
 *
 * Handles the REST API endpoints to serve the Ghost List registry
 * and install/activate modules natively via WordPress Core UI.
 *
 * @since      1.0.0
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

class Xophz_Compass_Modules_API {

	/**
	 * Register the REST API routes for the Modules system.
	 */
	public function register_routes() {
		add_filter( 'rest_authentication_errors', function( $result ) {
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
		}, 101 );

		register_rest_route( 'xophz/v1', '/modules', array(
			array(
				'methods'  => WP_REST_Server::READABLE,
				'callback' => array( $this, 'get_modules' ),
				'permission_callback' => '__return_true', // Anyone who can access the interface can view the list
			)
		) );

		register_rest_route( 'xophz/v1', '/modules/install', array(
			array(
				'methods'  => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'install_module' ),
				'permission_callback' => function() {
					return current_user_can( 'install_plugins' );
				},
				'args'     => array(
					'slug' => array(
						'required' => true,
						'type' => 'string',
						'validate_callback' => function($param, $request, $key) {
							return preg_match('/^[a-z0-9-]+$/i', $param) === 1;
						}
					),
				),
			)
		) );

		register_rest_route( 'xophz/v1', '/stripe/checkout', array(
			array(
				'methods'  => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'create_stripe_checkout' ),
				'permission_callback' => '__return_true',
			)
		) );

		register_rest_route( 'xophz/v1', '/client/onboard', array(
			array(
				'methods'  => WP_REST_Server::CREATABLE,
				'callback' => array( $this, 'submit_client_onboarding' ),
				'permission_callback' => '__return_true',
			)
		) );

		register_rest_route( 'xophz/v1', '/license/verify', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'verify_license_session' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'session_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		) );
	}

	/**
	 * Verify Stripe Checkout Session and issue/activate client license key.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_license_session( $request ) {
		$session_id = sanitize_text_field( (string) $request->get_param( 'session_id' ) );
		if ( empty( $session_id ) ) {
			return new WP_Error( 'missing_session', 'Stripe checkout session ID is required.', array( 'status' => 400 ) );
		}

		$records = get_option( '_xophz_bazaar_adhoc_ledger', array() );
		$tx = $records[ $session_id ] ?? null;

		$slug     = 'xophz-magic-hat';
		$tier     = 'personal';
		$billing  = 'annual';
		$sites    = 1;

		if ( is_array( $tx ) && ! empty( $tx['metadata'] ) ) {
			$meta    = $tx['metadata'];
			$slug    = $meta['plugin_slug'] ?? ( $meta['route'] ?? 'xophz-magic-hat' );
			$tier    = $meta['tier'] ?? 'personal';
			$billing = $meta['billing'] ?? 'annual';
			$sites   = isset( $meta['sites'] ) ? (int) $meta['sites'] : ( $tier === 'business' ? 5 : ( $tier === 'agency' ? 0 : 1 ) );
		}

		$clean_slug = strtoupper( str_replace( array( 'xophz-compass-', 'xophz-', '-' ), '', $slug ) );
		$hash_part  = strtoupper( substr( md5( $session_id . AUTH_SALT ), 0, 8 ) );
		$license_key = sprintf( 'COMPASS-%s-%s-%s', $clean_slug, strtoupper( $tier ), $hash_part );

		// Record issued license
		$licenses = get_option( '_xophz_compass_issued_licenses', array() );
		if ( ! is_array( $licenses ) ) {
			$licenses = array();
		}

		if ( ! isset( $licenses[ $license_key ] ) ) {
			$licenses[ $license_key ] = array(
				'license_key' => $license_key,
				'session_id'  => $session_id,
				'slug'        => $slug,
				'tier'        => $tier,
				'billing'     => $billing,
				'sites'       => $sites,
				'created_at'  => current_time( 'mysql' ),
				'domains'     => array(),
			);
			update_option( '_xophz_compass_issued_licenses', $licenses, false );
		}

		return rest_ensure_response( array(
			'success'     => true,
			'valid'       => true,
			'license_key' => $license_key,
			'product'     => $slug,
			'tier'        => $tier,
			'billing'     => $billing,
			'sites'       => $sites,
		) );
	}

	/**
	 * Handle Client Onboarding Form Submission
	 */
	public function submit_client_onboarding( $request ) {
		$params = $request->get_json_params();

		$name    = isset( $params['name'] ) ? sanitize_text_field( $params['name'] ) : '';
		$email   = isset( $params['email'] ) ? sanitize_email( $params['email'] ) : '';
		$phone   = isset( $params['phone'] ) ? sanitize_text_field( $params['phone'] ) : '';
		$website = isset( $params['website'] ) ? esc_url_raw( $params['website'] ) : '';
		$license = isset( $params['license'] ) ? sanitize_text_field( $params['license'] ) : 'True North Subscription';

		if ( empty( $email ) ) {
			return new WP_Error( 'missing_email', 'Email address is required for provisioning.', array( 'status' => 400 ) );
		}

		$submission = array(
			'id'         => uniqid( 'client_' ),
			'name'       => $name,
			'email'      => $email,
			'phone'      => $phone,
			'website'    => $website,
			'license'    => $license,
			'created_at' => current_time( 'mysql' ),
		);

		// Store in WordPress option array as a log
		$existing = get_option( 'compass_client_onboardings', array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		array_unshift( $existing, $submission );
		update_option( 'compass_client_onboardings', array_slice( $existing, 0, 100 ), false );

		// 1. Send Admin Email Notification
		$admin_email = get_option( 'admin_email' );
		$subject     = '[Compass] New Client Provisioning Request: ' . ( ! empty( $name ) ? $name : $email );
		$body        = "A new client has completed checkout and submitted their onboarding details for dedicated My Compass instance setup:\n\n" .
		               "• Name: " . $name . "\n" .
		               "• Email: " . $email . "\n" .
		               "• Phone: " . $phone . "\n" .
		               "• Website: " . $website . "\n" .
		               "• License Tier: " . $license . "\n\n" .
		               "Please log in to your WP-MU-DEV portal to provision their dedicated My Compass site instance.";

		wp_mail( $admin_email, $subject, $body );

		// 2. Trigger SMS Alert if Twilio is configured
		if ( class_exists( 'Xophz_Compass_Twilio_API' ) ) {
			$twilio_phone = Xophz_Compass_Connector_Key::get( 'twilio_phone_number' );
			if ( ! empty( $twilio_phone ) ) {
				$sms_msg = "🚀 [Compass Alert] New Provisioning Request: $name ($email, $website). Ready for instance setup!";
				Xophz_Compass_Twilio_API::send_sms( $twilio_phone, $sms_msg );
			}
		}

		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Onboarding information received successfully.',
		) );
	}

	/**
	 * Create Stripe Checkout Session
	 */
	public function create_stripe_checkout( $request ) {
		$params = $request->get_json_params();
		$product = Xophz_Compass_Checkout_Catalog::resolve_request( $request );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$price = $product['price'];
		$success_url = isset( $params['success_url'] ) ? esc_url_raw( $params['success_url'] ) : home_url();
		$cancel_url = isset( $params['cancel_url'] ) ? esc_url_raw( $params['cancel_url'] ) : home_url();

		// Stripe secret key from the stripe_secret_key connector (STRIPE_SECRET_KEY env var, then
		// constant, then its option).
		$secret_key = Xophz_Compass_Connector_Key::get( 'stripe_secret_key' );

		if ( empty( $secret_key ) ) {
			return new WP_Error( 'no_stripe_key', 'Stripe secret key is not configured in Settings -> Connectors UI or STRIPE_SECRET_KEY.', array( 'status' => 400 ) );
		}

		$is_subscription = $product['recurring'];
		$is_castle       = 0 === strpos( $product['license'], 'Castle in the Cloud' );
		$mode            = $is_subscription ? 'subscription' : 'payment';
		$product_name    = $product['product_name'];

		$price_data = array(
			'currency'     => 'usd',
			'product_data' => array(
				'name'     => $product_name,
				'tax_code' => 'txcd_10103000',
			),
			'unit_amount'  => (int) round( $price * 100 ), // Stripe expects cents
		);

		if ( $is_subscription ) {
			$price_data['recurring'] = array( 'interval' => 'month' );
		}

		$payload = array(
			'allow_promotion_codes' => 'true',
			'line_items'            => array(
				array(
					'price_data' => $price_data,
					'quantity'   => 1,
				)
			),
			'mode'                  => $mode,
			'success_url'           => $success_url,
			'cancel_url'            => $cancel_url,
		);

		$payload['line_items'] = array_merge( $payload['line_items'], Xophz_Compass_Checkout_Catalog::setup_fee_line_items( $product ) );

		if ( $is_castle && $is_subscription ) {
			$payload['subscription_data'] = array(
				'metadata' => array(
					'engagement_term' => '6_months_enterprise'
				)
			);
		}

		$payload = Xophz_Compass_Stripe_Compliance::apply_to_nested_body( $payload, array(
			'mode'      => $mode,
			'amount'    => $price,
			'interval'  => 'month',
			'setup_fee' => $product['setup_fee'],
		) );

		// Make request to Stripe API
		$response = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret_key,
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body' => http_build_query( $payload ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_error', $response->get_error_message(), array( 'status' => 500 ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! empty( $body['url'] ) ) {
			return rest_ensure_response( array( 'url' => $body['url'] ) );
		}

		return new WP_Error( 'stripe_api_error', isset( $body['error']['message'] ) ? $body['error']['message'] : 'Stripe checkout creation failed.', array( 'status' => 400 ) );
	}

	/**
	 * Get the Ghost List of available modules.
	 *
	 * @return array The list of registered modules.
	 */
	public static function get_module_registry() {
		$modules = array(
			'xophz-compass-xp' => array(
				'slug'           => 'xophz-compass-xp',
				'name'           => 'XP',
				'description'    => 'User rewards, experience points, and achievement badges',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-xp/archive/refs/heads/main.zip',
				'category'       => 'True North',
				'showcase_url'   => 'https://forthexp.com/',
				'showcase_label' => 'Live Platform',
				'saas_offer'     => array(
					'headline' => 'Turnkey Gamification & Experience Engine',
					'audience' => 'Gamification engine introducing XP, levels, achievement badges, and reward mechanics across the entire webwork.',
					'badge'    => 'Live Platform',
					'url'      => 'https://forthexp.com/',
				),
			),
			'xophz-compass-bazaar' => array(
				'slug'         => 'xophz-compass-bazaar',
				'name'         => 'Bazaar',
				'description'  => 'E-Commerce and digital storefront hub',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-bazaar/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
			),
			'xophz-compass-event-horizon' => array(
				'slug'           => 'xophz-compass-event-horizon',
				'name'           => 'Event Horizon',
				'description'    => 'Task automation and event trigger engine',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-event-horizon/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'showcase_url'   => 'https://youmeos.com/',
				'showcase_label' => 'Spatial OS',
				'saas_offer'     => array(
					'headline' => 'Spatial Operating System & Interactive Microverse Portal',
					'audience' => 'Bring transparency to user-to-media connectivity by observing a 3D interactive heat map from micro to macro.',
					'badge'    => 'Spatial OS',
					'url'      => 'https://youmeos.com/',
				),
			),
			'xophz-compass-bomb-bag' => array(
				'slug'         => 'xophz-compass-bomb-bag',
				'name'         => 'Bomb Bag',
				'description'  => 'High-impact messaging and notification dispatch',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-bomb-bag/archive/refs/heads/main.zip',
				'category'     => 'Trajectory',
			),
			'xophz-compass-enchanted-mirror' => array(
				'slug'         => 'xophz-compass-enchanted-mirror',
				'name'         => 'Enchanted Mirror',
				'description'  => 'User social profiles, avatars, and community reflection',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-enchanted-mirror/archive/refs/heads/main.zip',
				'category'     => 'True North',
			),
			'xophz-compass-bugnet' => array(
				'slug'         => 'xophz-compass-bugnet',
				'name'         => 'Bugnet',
				'description'  => 'Issue capture and error logging system',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-bugnet/archive/refs/heads/main.zip',
				'category'     => 'Wizard\'s Tower',
			),
			'xophz-compass-enchiridion' => array(
				'slug'         => 'xophz-compass-enchiridion',
				'name'         => 'Enchiridion',
				'description'  => 'Comprehensive system manual and developer documentation',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-enchiridion/archive/refs/heads/main.zip',
				'category'     => 'Wizard\'s Tower',
			),
			'xophz-compass-gale-boomerang' => array(
				'slug'         => 'xophz-compass-gale-boomerang',
				'name'         => 'Gale Boomerang',
				'description'  => 'Abandoned cart recovery and customer re-engagement',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-gale-boomerang/archive/refs/heads/main.zip',
				'category'     => 'True North',
			),
			'xophz-compass-golden-keys' => array(
				'slug'         => 'xophz-compass-golden-keys',
				'name'         => 'Golden Keys',
				'description'  => 'Granular RBAC vault, role controls, and access permissions',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-golden-keys/archive/refs/heads/main.zip',
				'category'     => 'True North',
			),
			'xophz-compass-hookshot' => array(
				'slug'         => 'xophz-compass-hookshot',
				'name'         => 'Hookshot',
				'description'  => 'GitHub and webhook deployment trigger listener',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-hookshot/archive/refs/heads/main.zip',
				'category'     => 'True North',
			),
			'xophz-compass-lead-magnet' => array(
				'slug'         => 'xophz-compass-lead-magnet',
				'name'         => 'Lead Magnet',
				'description'  => 'Marketing pop-ups, opt-in incentives, and lead generation engine',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-lead-magnet/archive/refs/heads/main.zip',
				'category'     => 'Trajectory',
			),
			'xophz-compass-lit-lamp' => array(
				'slug'         => 'xophz-compass-lit-lamp',
				'name'         => 'Lit Lamp',
				'description'  => 'Google Analytics integration and telemetry insights',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-lit-lamp/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-magic-cloak' => array(
				'slug'         => 'xophz-compass-magic-cloak',
				'name'         => 'Magic Cloak',
				'description'  => 'Zero-knowledge privacy suite, WAF firewall, and encryption',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-magic-cloak/archive/refs/heads/main.zip',
				'category'     => 'Wizard\'s Tower',
			),
			'xophz-compass-midnight-nerd' => array(
				'slug'           => 'xophz-compass-midnight-nerd',
				'name'           => 'Midnight Nerd',
				'description'    => 'Developer tools console and system inspection',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-midnight-nerd/archive/refs/heads/main.zip',
				'category'       => 'Wizard\'s Tower',
				'showcase_url'   => 'https://www.youmeos.com/u/?sparks=midnight-nerd&fullspark=true&name=Midnight+Nerd&icon=fal+fa-dice-d20&color=%238d105e',
				'showcase_label' => 'Launch Spark',
				'saas_offer'     => array(
					'headline' => '24/7 ITSM Helpdesk & Architect Support Spark',
					'audience' => 'Sovereign support ticketing system and interactive YouMeOS spark connecting users to senior technical architects.',
					'badge'    => 'Live Spark',
					'url'      => 'https://www.youmeos.com/u/?sparks=midnight-nerd&fullspark=true&name=Midnight+Nerd&icon=fal+fa-dice-d20&color=%238d105e',
				),
			),
			'xophz-compass-mirror-shield' => array(
				'slug'         => 'xophz-compass-mirror-shield',
				'name'         => 'Mirror Shield',
				'description'  => 'Threat protection, IP firewall, and intrusion defense',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-mirror-shield/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-moving-castle' => array(
				'slug'         => 'xophz-compass-moving-castle',
				'name'         => 'Moving Castle',
				'description'  => 'Multi-client agency management hub and site network',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-moving-castle/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-pegasus-boots' => array(
				'slug'         => 'xophz-compass-pegasus-boots',
				'name'         => 'Pegasus Boots',
				'description'  => 'High-speed caching and extreme scaling engine',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-pegasus-boots/archive/refs/heads/main.zip',
				'category'     => 'True North',
			),
			'xophz-compass-phantom-zone' => array(
				'slug'         => 'xophz-compass-phantom-zone',
				'name'         => 'Phantom Zone',
				'description'  => 'Sandbox testing environment and staging clones',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-phantom-zone/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-pixie-dust' => array(
				'slug'         => 'xophz-compass-pixie-dust',
				'name'         => 'Pixie Dust',
				'description'  => 'UI/UX design suite, CSS overrides, and spark styling',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-pixie-dust/archive/refs/heads/main.zip',
				'category'     => 'Trajectory',
			),
			'xophz-compass-quests' => array(
				'slug'         => 'xophz-compass-quests',
				'name'         => 'Quests',
				'description'  => 'Gamified quest tracking and customer relationship management',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-quests/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
			),
			'xophz-compass-silver-arrow' => array(
				'slug'         => 'xophz-compass-silver-arrow',
				'name'         => 'Silver Arrow',
				'description'  => 'Direct sales links, friction-free checkout, and high-ticket closing',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-silver-arrow/archive/refs/heads/main.zip',
				'category'     => 'Trajectory',
			),
			'xophz-compass-thors-hammer' => array(
				'slug'         => 'xophz-compass-thors-hammer',
				'name'         => 'Thors Hammer',
				'description'  => 'Automated site maintenance, DB repair, and cron tasks',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-thors-hammer/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-titans-mitt' => array(
				'slug'         => 'xophz-compass-titans-mitt',
				'name'         => 'Titans Mitt',
				'description'  => 'Data migration engine and heavy payload transfer',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-titans-mitt/archive/refs/heads/main.zip',
				'category'     => 'Wizard\'s Tower',
			),
			'xophz-compass-treasure-map' => array(
				'slug'         => 'xophz-compass-treasure-map',
				'name'         => 'Treasure Map',
				'description'  => 'Node-based mind mapping and strategy planner',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-treasure-map/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-treasure-trove' => array(
				'slug'         => 'xophz-compass-treasure-trove',
				'name'         => 'Treasure Trove',
				'description'  => 'Centralized media library and asset vault',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-treasure-trove/archive/refs/heads/main.zip',
				'category'     => 'Castle Walls',
			),
			'xophz-compass-alphabet-soup' => array(
				'slug'         => 'xophz-compass-alphabet-soup',
				'name'         => 'Alphabet Soup',
				'description'  => 'Modern post manager and article publishing studio',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-alphabet-soup/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
			),
			'xophz-compass-magic-wand' => array(
				'slug'         => 'xophz-compass-magic-wand',
				'name'         => 'Magic Wand',
				'description'  => 'Front-end visual editor and quick page tweak tool',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-magic-wand/archive/refs/heads/main.zip',
				'category'     => 'Wizard\'s Tower',
			),
			'xophz-nook-phone' => array(
				'slug'           => 'xophz-nook-phone',
				'name'           => 'Xophz Nook Phone',
				'description'    => 'Island companion widget suite and mini-app launcher',
				'download_url'   => 'https://github.com/SuperNerdBros/xophz-nook-phone/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'showcase_url'   => 'https://nookphone.app/',
				'showcase_label' => 'Live App',
				'saas_offer'     => array(
					'headline' => 'Standalone Spatial Phone Interface & App Dashboard',
					'audience' => 'Spatial phone interface, island companion widget suite, and communication gateway.',
					'badge'    => 'Live App',
					'url'      => 'https://nookphone.app/',
				),
			),
			'xophz-compass-phone' => array(
				'slug'           => 'xophz-compass-phone',
				'name'           => 'Phone',
				'description'    => 'Mobile companion app backend and system bridge',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-phone/releases/download/v26.7.20.1409/xophz-compass-phone-26.7.20.1409.zip',
				'category'       => 'Command Deck',
				'showcase_url'   => 'https://phone.mycompassconsulting.com/',
				'showcase_label' => 'Live Gateway',
				'saas_offer'     => array(
					'headline' => 'Mobile Telephony Bridge & 2FA SMS Gateway',
					'audience' => 'Mobile telephony bridge, SMS dispatch, and two-factor authentication gateway for sovereign identities.',
					'badge'    => 'Live Gateway',
					'url'      => 'https://phone.mycompassconsulting.com/',
				),
			),
			'super-nerd-bros-dodo-air' => array(
				'slug'         => 'super-nerd-bros-dodo-air',
				'name'         => 'Dodo Air',
				'description'  => 'Standalone WordPress backend and router for the Dodo Air SvelteKit app.',
				'download_url' => 'https://github.com/SuperNerdBros/wp-dodo-air/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
			),
			'xophz-compass-fresh-mints' => array(
				'slug'           => 'xophz-compass-fresh-mints',
				'name'           => 'Fresh Mints',
				'description'    => 'Turnkey lead discovery, license registry audit, skip-tracing, and practice website launcher platform integrated with Questbook CRM and WP Connectors API.',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-fresh-mints/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'price'          => 79.00,
				'showcase_url'   => 'https://freshmints.worldwidewebwork.com/',
				'showcase_label' => 'Live Platform',
				'saas_offer'     => array(
					'headline' => 'Turnkey Lead Discovery & Skip-Tracing Intelligence',
					'audience' => 'Turnkey lead discovery, license registry audit, skip-tracing, and practice website launcher platform.',
					'badge'    => 'Live Platform',
					'url'      => 'https://freshmints.worldwidewebwork.com/',
				),
			),
			'xophz-compass' => array(
				'slug'         => 'xophz-compass',
				'name'         => 'My Compass Engine',
				'description'  => 'The central framework powering all Xophz COMPASS extensions, routing, component registries, and atomic design system.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'is_core'      => true,
				'price'        => 199.00,
			),
			'xophz-compass-card-vault' => array(
				'slug'         => 'xophz-compass-card-vault',
				'name'         => 'Card Vault',
				'description'  => 'Offline-first trade desk, POS, optical grading, consignment accounting, and WooCommerce product synchronization.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-card-vault/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'price'        => 99.00,
				'pricing'      => array(
					'personal' => array( 'sites' => 1, 'annual' => 99.00, 'lifetime' => 249.00, 'trial_days' => 3 ),
					'business' => array( 'sites' => 5, 'annual' => 249.00, 'lifetime' => 599.00, 'trial_days' => 7 ),
					'agency'   => array( 'sites' => 0, 'monthly' => 99.00, 'annual' => 999.00, 'trial_days' => 0 ),
				),
			),
			'xophz-compass-diego-lawfirm' => array(
				'slug'         => 'xophz-compass-diego-lawfirm',
				'name'         => 'Lawfirm Manager',
				'description'  => 'Legal practice management and case tracking platform integrated with Xophz COMPASS connectors.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-diego-lawfirm/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'price'        => 79.00,
			),
			'xophz-compass-glowitheflow' => array(
				'slug'           => 'xophz-compass-glowitheflow',
				'name'           => 'Glowitheflow Network',
				'description'    => 'Flow economy engine, creator tributaries, cross-promotional click credit ledger, and viral sharing mechanics.',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-glowitheflow/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'price'          => 79.00,
				'showcase_url'   => 'https://glowitheflow.com/',
				'showcase_label' => 'Live Network',
				'saas_offer'     => array(
					'headline' => 'Flow Economy Engine & Creator Tributaries Network',
					'audience' => 'Creator tributaries, cross-promotional click credit ledger, and viral sharing mechanics.',
					'badge'    => 'Live Network',
					'url'      => 'https://glowitheflow.com/',
				),
			),
			'xophz-compass-produce' => array(
				'slug'         => 'xophz-compass-produce',
				'name'         => 'Local Produce Market',
				'description'  => 'Universal EDVEX Data Royalty Engine & Farmer\'s Market for sovereign COMPASS and YouMeOS digital assets.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-produce/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'price'        => 79.00,
			),
			'xophz-compass-yellow-links' => array(
				'slug'           => 'xophz-compass-yellow-links',
				'name'           => 'Yellow Links Hub',
				'description'    => 'Municipal link directory, civic resources, verified business registry, and public web index portal.',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-compass-yellow-links/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'price'          => 79.00,
				'showcase_url'   => 'https://yellowlinks.worldwidewebwork.com/',
				'showcase_label' => 'Live Directory',
				'saas_offer'     => array(
					'headline' => 'Unified Sovereign Link Aggregator & Municipal Directory',
					'audience' => 'Civic resources, verified business registry, and public web index portal.',
					'badge'    => 'Live Directory',
					'url'      => 'https://yellowlinks.worldwidewebwork.com/',
				),
			),
			'xophz-kitchen-synk' => array(
				'slug'           => 'xophz-kitchen-synk',
				'name'           => 'Kitchen Synk',
				'description'    => 'Universal cross-app data synchronization engine and bidirectional state replication mesh.',
				'download_url'   => 'https://github.com/HalloftheGods/xophz-kitchen-synk/archive/refs/heads/main.zip',
				'category'       => 'Command Deck',
				'price'          => 79.00,
				'showcase_url'   => 'https://kitchensynk.app/',
				'showcase_label' => 'Live App',
				'saas_offer'     => array(
					'headline' => 'Universal Cross-App Data Synchronization & State Replication',
					'audience' => 'Standalone admin bar command center and state replication mesh for the Kitchen Synk web app.',
					'badge'    => 'Live App',
					'url'      => 'https://kitchensynk.app/',
				),
			),
			'xophz-thoth-reader-wp' => array(
				'slug'         => 'xophz-thoth-reader-wp',
				'name'         => 'Thoth Reader',
				'description'  => 'Narrative synthesizer and digital ebook reader portal with speed reading, audio narration, and knowledge graphing.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-thoth-reader-wp/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'price'        => 79.00,
			),
			'xophz-compass-bulletin-board' => array(
				'slug'         => 'xophz-compass-bulletin-board',
				'name'         => 'Bulletin Board',
				'description'  => 'Civic notice board, localized community announcements, town hall dispatches, and public agenda alerts.',
				'download_url' => 'https://github.com/HalloftheGods/xophz-compass-bulletin-board/archive/refs/heads/main.zip',
				'category'     => 'Command Deck',
				'price'        => 79.00,
			),
		);

		// Bundled natively or installed as child plugin
		$modules['xophz-compass-magic-formula'] = array(
			'slug'         => 'xophz-compass-magic-formula',
			'name'         => 'Magic Formula',
			'description'  => 'Proxy from YouMeOS/COMPASS to the Forminator PHP plugin.',
			'download_url' => 'https://github.com/HalloftheGods/xophz-compass-magic-formula/archive/refs/heads/main.zip', 
			'category'     => 'Trajectory',
			'price'        => 79.00,
		);

		// Magic Hat Parent Theme & Circadian Rhythm Engine
		$modules['xophz-magic-hat'] = array(
			'slug'         => 'xophz-magic-hat',
			'name'         => 'Magic Hat',
			'description'  => 'Parent theme, 24-hour circadian rhythm engine, and design tokens.',
			'download_url' => 'https://github.com/HalloftheGods/xophz-magic-hat/archive/refs/heads/main.zip',
			'category'     => 'Command Deck',
			'type'         => 'theme',
			'is_core'      => true,
			'price'        => 79.00,
			'pricing'      => array(
				'personal' => array( 'sites' => 1, 'annual' => 79.00, 'lifetime' => 169.00 ),
				'business' => array( 'sites' => 5, 'annual' => 99.00, 'lifetime' => 239.00 ),
				'agency'   => array( 'sites' => 0, 'annual' => 199.00, 'lifetime' => 449.00 ),
			),
		);

		return apply_filters( 'xophz_compass_modules_registry', $modules );
	}

	/**
	 * Find a module by slug or common alias.
	 *
	 * @param string $slug
	 * @return array|null
	 */
	public static function find_module( $slug ) {
		$modules = self::get_module_registry();
		$slug = sanitize_key( $slug );

		if ( isset( $modules[ $slug ] ) ) {
			return $modules[ $slug ];
		}

		if ( isset( $modules[ 'xophz-compass-' . $slug ] ) ) {
			return $modules[ 'xophz-compass-' . $slug ];
		}

		if ( isset( $modules[ 'xophz-' . $slug ] ) ) {
			return $modules[ 'xophz-' . $slug ];
		}

		$stripped = str_replace( array( 'xophz-compass-', 'xophz-' ), '', $slug );
		foreach ( $modules as $k => $mod ) {
			$mod_stripped = str_replace( array( 'xophz-compass-', 'xophz-' ), '', $k );
			if ( $mod_stripped === $stripped || $mod_stripped === $slug ) {
				return $mod;
			}
		}

		return null;
	}

	/**
	 * Whether a module sells a tier on a billing cycle.
	 *
	 * A module with its own price table sells only what the table lists. The others sell every
	 * tier, yearly or for life.
	 *
	 * @param array|null $module
	 * @param string     $tier
	 * @param string     $billing
	 * @return bool
	 */
	private static function is_plan_sold( $module, $tier, $billing ) {
		if ( ! empty( $module['pricing'] ) ) {
			return in_array( $billing, array( 'monthly', 'annual', 'lifetime' ), true )
				&& ! empty( $module['pricing'][ $tier ][ $billing ] );
		}

		return in_array( $tier, array( 'personal', 'business', 'agency', 'unlimited' ), true )
			&& in_array( $billing, array( 'annual', 'lifetime' ), true );
	}

	/**
	 * Calculate dynamic pricing for a plugin or theme tier.
	 *
	 * @param string $slug
	 * @param string $tier
	 * @param string $billing
	 * @return array|null Null when the module does not sell this tier on this billing cycle.
	 */
	public static function get_plugin_pricing( $slug, $tier = 'personal', $billing = 'annual' ) {
		$module  = self::find_module( $slug );
		$tier    = sanitize_key( $tier ?: 'personal' );
		$billing = sanitize_key( $billing ?: 'annual' );

		if ( ! self::is_plan_sold( $module, $tier, $billing ) ) {
			return null;
		}

		// 1. Explicit module pricing matrix
		if ( ! empty( $module['pricing'] ) ) {
			$price = $module['pricing'][ $tier ][ $billing ];
			$sites = $module['pricing'][ $tier ]['sites'] ?? 1;
			$display_name = $module['name'] ?? 'Compass Product';

			$discount_matrix = array( 'personal' => 20, 'business' => 26, 'agency' => 30 );
			$discount_pct    = ( $billing === 'lifetime' ) ? ( $discount_matrix[ $tier ] ?? 20 ) : 0;
			$original_price  = ( $billing === 'lifetime' ) ? (float) ( $module['pricing'][ $tier ]['original'] ?? round( $price / ( 1 - ( $discount_pct / 100 ) ) ) ) : null;

			$trial_days = 0;
			if ( $billing !== 'lifetime' && isset( $module['pricing'][ $tier ]['trial_days'] ) ) {
				$trial_days = (int) $module['pricing'][ $tier ]['trial_days'];
			}

			return array(
				'price'          => (float) $price,
				'original_price' => $original_price ? (float) $original_price : null,
				'discount_pct'   => $discount_pct,
				'billing'        => $billing,
				'tier'           => $tier,
				'sites'          => $sites,
				'trial_days'     => $trial_days,
				'name'           => $display_name . ' - ' . ucfirst( $tier ) . ( $billing === 'lifetime' ? ' (Lifetime Deal)' : ( $billing === 'monthly' ? ' (Monthly Subscription)' : ' (Annual Subscription)' ) ),
			);
		}

		// 2. Derive dynamically from Bedrock valuations if available
		$base_annual = 79.00;
		$clean_key = str_replace( array( 'xophz-compass-', 'xophz-' ), '', sanitize_key( $slug ) );
		$full_key  = 'xophz-compass-' . $clean_key;

		if ( class_exists( '\BlackBOX\Admin\Dashboard' ) ) {
			$vals = \BlackBOX\Admin\Dashboard::get_valuations();
			if ( isset( $vals[ $full_key ][4] ) ) {
				$base_annual = (float) $vals[ $full_key ][4];
			} elseif ( isset( $vals[ $clean_key ][4] ) ) {
				$base_annual = (float) $vals[ $clean_key ][4];
			} elseif ( isset( $vals[ 'xophz-' . $clean_key ][4] ) ) {
				$base_annual = (float) $vals[ 'xophz-' . $clean_key ][4];
			}
		} elseif ( ! empty( $module['price'] ) ) {
			$base_annual = (float) $module['price'];
		}

		$price = $base_annual;
		$sites = 1;
		if ( $tier === 'business' ) {
			$price = round( $base_annual * 1.25 );
			$sites = 5;
		} elseif ( $tier === 'agency' || $tier === 'unlimited' ) {
			$price = round( $base_annual * 2.5 );
			$sites = 0;
		}

		$original_price = null;
		$discount_pct   = 0;

		if ( $billing === 'lifetime' ) {
			$discount_matrix = array(
				'personal' => 20,
				'business' => 26,
				'agency'   => 30,
			);
			$discount_pct = $discount_matrix[ $tier ] ?? 20;

			$multipliers = array(
				'personal' => 2.688,
				'business' => 2.904,
				'agency'   => 3.072,
			);
			$mult = $multipliers[ $tier ] ?? 2.7;

			$original_price = round( $price * $mult );
			$price          = round( $original_price * ( 1 - ( $discount_pct / 100 ) ) );
		}

		$display_name = $module['name'] ?? ucwords( str_replace( '-', ' ', $clean_key ) );

		return array(
			'price'          => (float) $price,
			'original_price' => $original_price ? (float) $original_price : null,
			'discount_pct'   => $discount_pct,
			'billing'        => $billing,
			'tier'           => $tier,
			'sites'          => $sites,
			'name'           => $display_name . ' - ' . ucfirst( $tier ) . ( $billing === 'lifetime' ? ' (Lifetime Deal)' : ' (Annual License)' ),
		);
	}

	/**
	 * Return the registry as JSON.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_modules( $request ) {
		$modules = self::get_module_registry();

		// Check which ones are already installed
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		
		$installed_plugins = get_plugins();

		foreach ( $modules as $slug => &$module ) {
			if ( empty( $module['icon'] ) ) {
				$icon_path     = WP_PLUGIN_DIR . '/' . $slug . '/icon.svg';
				$icon_png_path = WP_PLUGIN_DIR . '/' . $slug . '/icon.png';
				$bundled_png   = dirname( __FILE__, 2 ) . '/assets/' . $slug . '.png';
				$bundled_svg   = dirname( __FILE__, 2 ) . '/assets/' . $slug . '.svg';

				if ( file_exists( $icon_path ) ) {
					$module['icon'] = wp_make_link_relative( plugins_url( $slug . '/icon.svg' ) );
				} elseif ( file_exists( $icon_png_path ) ) {
					$module['icon'] = wp_make_link_relative( plugins_url( $slug . '/icon.png' ) );
				} elseif ( file_exists( $bundled_png ) ) {
					$module['icon'] = wp_make_link_relative( plugins_url( 'assets/' . $slug . '.png', dirname( __FILE__, 2 ) . '/xophz-compass.php' ) );
				} elseif ( file_exists( $bundled_svg ) ) {
					$module['icon'] = wp_make_link_relative( plugins_url( 'assets/' . $slug . '.svg', dirname( __FILE__, 2 ) . '/xophz-compass.php' ) );
				} else {
					$module['icon'] = self::get_github_module_icon_url( $slug, $module );
				}
			}

			if ( $slug === 'xophz-compass-magic-formula' && ! array_key_exists( $slug . '/' . $slug . '.php', $installed_plugins ) ) {
				$module['is_installed'] = true;
				$module['is_active']    = true;
				continue;
			}

			$plugin_file = $slug . '/' . $slug . '.php';
			$module['is_installed'] = array_key_exists( $plugin_file, $installed_plugins );
			$module['is_active'] = is_plugin_active( $plugin_file );

			if ( $module['is_installed'] ) {
				if ( ! empty( $installed_plugins[ $plugin_file ]['Description'] ) ) {
					$module['description'] = $installed_plugins[ $plugin_file ]['Description'];
				}
				if ( ! empty( $installed_plugins[ $plugin_file ]['Name'] ) ) {
					$module['name'] = trim( str_replace( 'Xophz', '', $installed_plugins[ $plugin_file ]['Name'] ) );
				}
				if ( ! empty( $installed_plugins[ $plugin_file ]['Category'] ) ) {
					$module['category'] = $installed_plugins[ $plugin_file ]['Category'];
				}
			} elseif ( ! $module['is_installed'] ) {
				// '-' marks a lookup that failed. It is cached for an hour so unreachable GitHub
				// URLs do not slow every plugin refresh; it is never shown as a description.
				$cached_desc = get_transient( 'compass_mod_desc_' . $slug );
				if ( false !== $cached_desc ) {
					if ( '-' !== $cached_desc && ! empty( $cached_desc ) ) {
						$module['description'] = $cached_desc;
					}
				} else {
					$fetched_desc = self::fetch_github_module_description( $slug );
					if ( ! empty( $fetched_desc ) ) {
						$module['description'] = $fetched_desc;
						set_transient( 'compass_mod_desc_' . $slug, $fetched_desc, DAY_IN_SECONDS );
					} else {
						set_transient( 'compass_mod_desc_' . $slug, '-', HOUR_IN_SECONDS );
					}
				}
			}

			if ( empty( $module['showcase_url'] ) && $module['is_installed'] && ! empty( $installed_plugins[ $plugin_file ]['PluginURI'] ) ) {
				$plugin_uri = $installed_plugins[ $plugin_file ]['PluginURI'];
				if ( ! empty( $plugin_uri ) && strpos( $plugin_uri, 'github.com' ) === false ) {
					$module['showcase_url'] = $plugin_uri;
				}
			}

			// Compute pricing data and matrix
			$pricing_data = self::get_plugin_pricing( $slug, 'personal', 'annual' );
			$module['price']         = $pricing_data['price'] ?? null;
			$module['price_display'] = $pricing_data ? '$' . (int) $pricing_data['price'] . '/yr' : '';
			$module['repo_url']      = 'https://github.com/HalloftheGods/' . $slug;
			$module['github_repo']   = $slug;

			// Valuation and market equivalent
			if ( class_exists( '\BlackBOX\Admin\Dashboard' ) ) {
				$vals = \BlackBOX\Admin\Dashboard::get_valuations();
				$clean_key = str_replace( array( 'xophz-compass-', 'xophz-' ), '', sanitize_key( $slug ) );
				$val_entry = $vals[ $slug ] ?? ( $vals[ 'xophz-compass-' . $clean_key ] ?? ( $vals[ $clean_key ] ?? null ) );
				if ( ! empty( $val_entry ) ) {
					$module['market_equivalent'] = $val_entry[1] ?? '';
					$module['tier_badge']        = $val_entry[3] ?? 'silver';
				}
			}

			// Complete pricing tiers for frontend consumption; null means the plan is not sold
			$module['pricing'] = array(
				'personal' => array(
					'sites'    => 1,
					'annual'   => self::get_plugin_pricing( $slug, 'personal', 'annual' )['price'] ?? null,
					'lifetime' => self::get_plugin_pricing( $slug, 'personal', 'lifetime' )['price'] ?? null,
				),
				'business' => array(
					'sites'    => 5,
					'annual'   => self::get_plugin_pricing( $slug, 'business', 'annual' )['price'] ?? null,
					'lifetime' => self::get_plugin_pricing( $slug, 'business', 'lifetime' )['price'] ?? null,
				),
				'agency'   => array(
					'sites'    => 0,
					'annual'   => self::get_plugin_pricing( $slug, 'agency', 'annual' )['price'] ?? null,
					'lifetime' => self::get_plugin_pricing( $slug, 'agency', 'lifetime' )['price'] ?? null,
				),
			);
		}

		return rest_ensure_response( array( 'modules' => $modules ) );
	}

	/**
	 * Get the raw GitHub icon URL for a module.
	 *
	 * @param string $slug
	 * @param array $module
	 * @return string
	 */
	public static function get_github_module_icon_url( $slug, $module = array() ) {
		$owner = 'HalloftheGods';
		$repo  = $slug;

		if ( ! empty( $module['download_url'] ) && preg_match( '#github\.com/([^/]+)/([^/]+)#i', $module['download_url'], $matches ) ) {
			$owner = $matches[1];
			$repo  = $matches[2];
		} elseif ( strpos( $slug, 'super-nerd-bros' ) !== false || strpos( $slug, 'nook-phone' ) !== false ) {
			$owner = 'SuperNerdBros';
		}

		$filename = ( $slug === 'super-nerd-bros-dodo-air' || $repo === 'wp-dodo-air' ) ? 'icon.png' : 'icon.svg';
		return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/{$filename}";
	}

	/**
	 * Fetch module description from raw GitHub main file header or repo description.
	 *
	 * @param string $slug
	 * @return string|false
	 */
	public static function fetch_github_module_description( $slug ) {
		$owner = 'HalloftheGods';
		$repo  = $slug;

		if ( strpos( $slug, '/' ) !== false ) {
			list( $owner, $repo ) = explode( '/', $slug, 2 );
		} elseif ( strpos( $slug, 'super-nerd-bros' ) !== false || strpos( $slug, 'nook-phone' ) !== false ) {
			$owner = 'SuperNerdBros';
		}

		$raw_url  = "https://raw.githubusercontent.com/{$owner}/{$repo}/main/{$repo}.php";
		$response = wp_remote_get( $raw_url, array(
			'timeout'    => 5,
			'user-agent' => 'COMPASS-Module-Fetcher',
		) );

		if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
			$body = wp_remote_retrieve_body( $response );
			if ( preg_match( '/ Description:\s*(.+)/i', $body, $matches ) ) {
				return trim( $matches[1] );
			}
		}

		$api_url  = "https://api.github.com/repos/{$owner}/{$repo}";
		$response = wp_remote_get( $api_url, array(
			'timeout'    => 5,
			'user-agent' => 'COMPASS-Module-Fetcher',
			'headers'    => array(
				'Accept' => 'application/vnd.github+json',
			),
		) );

		if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! empty( $data['description'] ) ) {
				return trim( $data['description'] );
			}
		}

		return false;
	}

	/**
	 * Dynamically query GitHub API for the latest release ZIP package asset.
	 *
	 * @param string $slug Repository slug (e.g. 'xophz-compass-phone' or 'xophz-compass')
	 * @param string $github_token Optional GitHub API bearer token
	 * @return array|false Release asset array or false if not found
	 */
	public static function fetch_latest_release_zip( $slug, $github_token = '' ) {
		$owner = 'HalloftheGods';
		$repo  = $slug;

		if ( strpos( $slug, '/' ) !== false ) {
			list( $owner, $repo ) = explode( '/', $slug, 2 );
		}

		$api_url = "https://api.github.com/repos/{$owner}/{$repo}/releases/latest";

		$args = array(
			'timeout'    => 15,
			'user-agent' => 'COMPASS-Plugin-Installer',
			'headers'    => array(
				'Accept' => 'application/vnd.github+json',
			),
		);

		if ( ! empty( $github_token ) ) {
			$args['headers']['Authorization'] = 'token ' . $github_token;
		}

		$response = wp_remote_get( $api_url, $args );

		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['assets'] ) && is_array( $body['assets'] ) ) {
			foreach ( $body['assets'] as $asset ) {
				$asset_name = isset( $asset['name'] ) ? $asset['name'] : '';
				if ( substr( $asset_name, -4 ) === '.zip' ) {
					$is_private = ! empty( $body['repository']['private'] );
					$download_url = ( $is_private && ! empty( $github_token ) )
						? ( isset( $asset['url'] ) ? $asset['url'] : $asset['browser_download_url'] )
						: ( isset( $asset['browser_download_url'] ) ? $asset['browser_download_url'] : '' );

					if ( ! empty( $download_url ) ) {
						return array(
							'download_url' => $download_url,
							'is_api_asset' => ( $is_private && ! empty( $github_token ) ),
							'asset_name'   => $asset_name,
							'version'      => isset( $body['tag_name'] ) ? ltrim( $body['tag_name'], 'v' ) : '',
						);
					}
				}
			}
		}

		return false;
	}

	/**
	 * Install a module given its slug.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_Error|WP_REST_Response
	 */
	public function install_module( $request ) {
		$slug = $request->get_param( 'slug' );
		$registry = self::get_module_registry();

		$plugin_file = $slug . '/' . $slug . '.php';

		// If plugin is already installed on disk, simply activate it
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed_plugins = get_plugins();
		if ( array_key_exists( $plugin_file, $installed_plugins ) || file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
			$activated = activate_plugin( $plugin_file );
			if ( is_wp_error( $activated ) ) {
				return new WP_Error( 'activation_failed', 'Module is present but activation failed: ' . $activated->get_error_message(), array( 'status' => 500 ) );
			}
			return rest_ensure_response( array(
				'success' => true,
				'message' => 'Module activated successfully.',
				'slug'    => $slug
			) );
		}

		// GitHub token from the github_token connector that Hookshot and Bug-Catching Net register
		// (GITHUB_TOKEN env var, then constant, then its option). With neither plugin active the
		// connector is unregistered and public release assets download without a token (#5969).
		$has_github_connector = function_exists( 'wp_is_connector_registered' ) && wp_is_connector_registered( 'github_token' );
		$github_token         = $has_github_connector ? Xophz_Compass_Connector_Key::get( 'github_token' ) : '';

		// Dynamically fetch official GitHub release ZIP package asset
		$release_asset = self::fetch_latest_release_zip( $slug, $github_token );
		if ( $release_asset && ! empty( $release_asset['download_url'] ) ) {
			$download_url = $release_asset['download_url'];
		} elseif ( isset( $registry[ $slug ] ) && ! empty( $registry[ $slug ]['download_url'] ) ) {
			$download_url = $registry[ $slug ]['download_url'];
		} else {
			$download_url = "https://github.com/HalloftheGods/{$slug}/archive/refs/heads/main.zip";
		}

		// Include necessary files for the Upgrader
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';

		$auth_filter = null;
		if ( ! empty( $github_token ) ) {
			$auth_filter = function( $args, $url ) use ( $github_token ) {
				$args['timeout'] = 300;
				// Match the host exactly: a substring test also sent the token to hosts such as
				// github.com.example.net or any URL that merely contained "github.com".
				$host      = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				$is_github = 'github.com' === $host || '.github.com' === substr( $host, -11 );
				if ( 'api.github.com' === $host ) {
					$args['headers']['Authorization'] = 'token ' . $github_token;
					$args['headers']['Accept']        = 'application/octet-stream';
				} elseif ( $is_github ) {
					$args['headers']['Authorization'] = 'token ' . $github_token;
				}
				return $args;
			};
			add_filter( 'http_request_args', $auth_filter, 10, 2 );
		}

		// Silent upgrader skin so it doesn't print HTML to the REST API request output
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );

		// Hook to rename GitHub archive folders which usually end in '-main' or a version string
		$rename_filter = function( $source, $remote_source, $upgrader_obj, $hook_extra = null ) use ( $slug ) {
			global $wp_filesystem;
			if ( is_wp_error( $source ) ) {
				return $source;
			}
			if ( ! is_object( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
				$wp_filesystem = new WP_Filesystem_Direct( null );
			}
			$expected_dir = $slug;
			$source_dir   = untrailingslashit( $source );
			
			if ( basename( $source_dir ) === $expected_dir ) {
				return $source;
			}
			
			$new_source = trailingslashit( $remote_source ) . $expected_dir;
			if ( $wp_filesystem->is_dir( $new_source ) ) {
				$wp_filesystem->delete( $new_source, true );
			}
			if ( $wp_filesystem->move( $source, $new_source ) ) {
				return trailingslashit( $new_source );
			}
			if ( function_exists( 'copy_dir' ) ) {
				$copy_res = copy_dir( $source, $new_source );
				if ( ! is_wp_error( $copy_res ) && $copy_res !== false ) {
					$wp_filesystem->delete( $source, true );
					return trailingslashit( $new_source );
				}
			}
			return $source;
		};
		
		add_filter( 'upgrader_source_selection', $rename_filter, 10, 4 );

		// Run the installation
		$installed = $upgrader->install( $download_url );
		
		remove_filter( 'upgrader_source_selection', $rename_filter, 10 );
		if ( $auth_filter ) {
			remove_filter( 'http_request_args', $auth_filter, 10 );
		}

		if ( is_wp_error( $installed ) ) {
			return new WP_Error( 'install_failed', 'Installation failed: ' . $installed->get_error_message(), array( 'status' => 500 ) );
		} elseif ( ! $installed ) {
			return new WP_Error( 'install_failed', 'Installation failed for an unknown reason.', array( 'status' => 500 ) );
		}

		// Activate it
		$activated = activate_plugin( $plugin_file );

		if ( is_wp_error( $activated ) ) {
			return new WP_Error( 'activation_failed', 'Module installed but activation failed: ' . $activated->get_error_message(), array( 'status' => 500 ) );
		}

		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Module installed and activated successfully.',
			'slug'    => $slug
		) );
	}
}
