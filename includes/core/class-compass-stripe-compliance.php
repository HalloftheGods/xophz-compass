<?php
/**
 * Shared Stripe ROSCA / Automatic Renewal Law Compliance Helper
 *
 * Centralizes recurring charge disclosures, cancellation instructions, gated
 * Stripe Terms of Service consent collection, and Billing Portal sessions.
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Stripe_Compliance {

	const DEFAULT_SUPPORT_EMAIL = 'x@mycompassconsulting.com';
	const MAX_CUSTOM_TEXT_LEN   = 490;

	/**
	 * Build Stripe Checkout disclosure fields and gated ToS consent collection.
	 *
	 * @param array $opts Options: mode, amount, interval, setup_fee, terms_url, refund_url, support_email, extra_submit_note, tos_url_configured.
	 * @return array{custom_text:array<string,array{message:string}>,consent_collection:array<string,string>|null}
	 */
	public static function build_disclosure_fields( array $opts ): array {
		$mode          = ( isset( $opts['mode'] ) && 'subscription' === $opts['mode'] ) ? 'subscription' : 'payment';
		$amount        = isset( $opts['amount'] ) ? (float) $opts['amount'] : 0.0;
		$setup_fee     = isset( $opts['setup_fee'] ) ? (float) $opts['setup_fee'] : 0.0;
		$raw_interval  = strtolower( trim( (string) ( $opts['interval'] ?? 'month' ) ) );
		$interval      = ( 'year' === $raw_interval || 'yearly' === $raw_interval ) ? 'year' : 'month';
		$terms_url     = ! empty( $opts['terms_url'] ) ? (string) $opts['terms_url'] : ( function_exists( 'home_url' ) ? home_url( '/terms/' ) : '/terms/' );
		$refund_url    = ! empty( $opts['refund_url'] ) ? (string) $opts['refund_url'] : ( function_exists( 'home_url' ) ? home_url( '/refund-policy/' ) : '/refund-policy/' );
		$support_email = ! empty( $opts['support_email'] ) ? (string) $opts['support_email'] : self::DEFAULT_SUPPORT_EMAIL;
		$extra_note    = trim( (string) ( $opts['extra_submit_note'] ?? '' ) );

		$tos_configured = array_key_exists( 'tos_url_configured', $opts )
			? ! empty( $opts['tos_url_configured'] )
			: ( function_exists( 'get_option' ) && ! empty( get_option( 'xophz_stripe_tos_url_configured', false ) ) );

		$custom_text = array();

		if ( 'subscription' === $mode ) {
			if ( $amount > 0 ) {
				$plan_label   = '$' . number_format( $amount, 2 );
				$today_total  = '$' . number_format( $amount + $setup_fee, 2 );
				$today_phrase = $setup_fee > 0
					? sprintf( '%s today (includes $%s one-time setup fee)', $today_total, number_format( $setup_fee, 2 ) )
					: $today_total . ' today';

				$submit_msg = sprintf(
					'You are charged %1$s. Your plan then renews automatically at %2$s per %3$s until you cancel. Cancel any time via Billing Portal or by emailing %4$s at least 1 day before renewal. Terms: %5$s | Refunds: %6$s.',
					$today_phrase,
					$plan_label,
					$interval,
					$support_email,
					$terms_url,
					$refund_url
				);
			} else {
				$submit_msg = sprintf(
					'Recurring subscription renews automatically each %1$s until you cancel. Cancel any time via Billing Portal or by emailing %2$s at least 1 day before renewal. Terms: %3$s | Refunds: %4$s.',
					$interval,
					$support_email,
					$terms_url,
					$refund_url
				);
			}

			$after_msg = sprintf(
				'Cancel any time via your Billing Portal or by emailing %s at least 1 day before your next billing date.',
				$support_email
			);
			$custom_text['after_submit'] = array( 'message' => self::clamp_message( $after_msg ) );
		} else {
			$amount_phrase = $amount > 0 ? '$' . number_format( $amount, 2 ) . ' one-time payment' : 'One-time payment';
			$submit_msg    = sprintf(
				'%1$s. No recurring charges. Terms: %2$s | Refunds: %3$s.',
				$amount_phrase,
				$terms_url,
				$refund_url
			);
		}

		if ( '' !== $extra_note ) {
			$submit_msg = $extra_note . ' ' . $submit_msg;
		}
		$custom_text['submit'] = array( 'message' => self::clamp_message( $submit_msg ) );

		return array(
			'custom_text'        => $custom_text,
			'consent_collection' => $tos_configured ? array( 'terms_of_service' => 'required' ) : null,
		);
	}

	/**
	 * Apply disclosures and ToS consent onto a flat form-encoded Stripe request array.
	 */
	public static function apply_to_flat_body( array $body, array $opts ): array {
		$fields = self::build_disclosure_fields( $opts );
		if ( ! empty( $fields['custom_text']['submit']['message'] ) ) {
			$body['custom_text[submit][message]'] = $fields['custom_text']['submit']['message'];
		}
		if ( ! empty( $fields['custom_text']['after_submit']['message'] ) ) {
			$body['custom_text[after_submit][message]'] = $fields['custom_text']['after_submit']['message'];
		}
		if ( ! empty( $fields['consent_collection']['terms_of_service'] ) ) {
			$body['consent_collection[terms_of_service]'] = $fields['consent_collection']['terms_of_service'];
		}
		return $body;
	}

	/**
	 * Apply disclosures and ToS consent onto a nested Stripe request array.
	 */
	public static function apply_to_nested_body( array $payload, array $opts ): array {
		$fields = self::build_disclosure_fields( $opts );
		if ( ! isset( $payload['custom_text'] ) || ! is_array( $payload['custom_text'] ) ) {
			$payload['custom_text'] = array();
		}
		$payload['custom_text'] = array_merge( $payload['custom_text'], $fields['custom_text'] );

		if ( ! empty( $fields['consent_collection'] ) ) {
			$payload['consent_collection'] = $fields['consent_collection'];
		}
		return $payload;
	}

	/**
	 * Resolve a stored Stripe Customer ID for a WordPress user across known meta keys.
	 */
	public static function resolve_customer_id( int $user_id, array $extra_keys = array() ): string {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return '';
		}
		$keys = array_unique( array_merge(
			$extra_keys,
			array(
				'_stripe_customer_id',
				'stripe_customer_id',
				'kitchensynk_stripe_customer_id',
				'xophz_stripe_customer_id',
			)
		) );
		foreach ( $keys as $meta_key ) {
			$val = trim( (string) get_user_meta( $user_id, $meta_key, true ) );
			if ( '' !== $val && 0 === strpos( $val, 'cus_' ) ) {
				return $val;
			}
		}
		return '';
	}

	/**
	 * Create a Stripe Billing Portal session for online click-to-cancel subscription management.
	 *
	 * @return array{url:string}|WP_Error
	 */
	public static function create_billing_portal_session( string $secret_key, string $customer_id, string $return_url ) {
		if ( '' === trim( $secret_key ) ) {
			return new WP_Error( 'missing_stripe_key', 'Stripe secret key is not configured.', array( 'status' => 500 ) );
		}
		if ( '' === trim( $customer_id ) ) {
			return new WP_Error( 'missing_customer_id', 'No active Stripe billing customer was found for this account.', array( 'status' => 404 ) );
		}

		$response = wp_remote_post( 'https://api.stripe.com/v1/billing_portal/sessions', array(
			'headers' => array(
				'Authorization' => 'Bearer ' . trim( $secret_key ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( array(
				'customer'   => trim( $customer_id ),
				'return_url' => $return_url,
			) ),
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_portal_error', $response->get_error_message(), array( 'status' => 500 ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['url'] ) ) {
			$msg = $data['error']['message'] ?? 'Unable to open Stripe Billing Portal.';
			return new WP_Error( 'stripe_portal_failed', $msg, array( 'status' => 400 ) );
		}

		return array( 'url' => (string) $data['url'] );
	}

	private static function clamp_message( string $message ): string {
		if ( strlen( $message ) <= self::MAX_CUSTOM_TEXT_LEN ) {
			return $message;
		}
		return substr( $message, 0, self::MAX_CUSTOM_TEXT_LEN - 3 ) . '...';
	}
}
