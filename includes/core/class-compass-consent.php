<?php
/**
 * Shared Privacy & Cookie Consent Manager (Consent Mode v2 + GPC)
 *
 * Enforces opt-in defaults for analytics and marketing scripts across Compass
 * and companion plugins, and honors Global Privacy Control (Sec-GPC: 1).
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes/core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_Consent {

	const COOKIE_NAME        = 'xophz_consent';
	const LEGACY_COOKIE_NAME = 'youmeos_consent';

	/**
	 * Guard against duplicate Consent Mode v2 default script output.
	 *
	 * @var bool
	 */
	private static $defaults_emitted = false;

	/**
	 * Determine whether the incoming HTTP request carries Global Privacy Control.
	 */
	public static function is_gpc_enabled(): bool {
		if ( ! isset( $_SERVER['HTTP_SEC_GPC'] ) ) {
			return false;
		}
		return '1' === trim( (string) $_SERVER['HTTP_SEC_GPC'] );
	}

	/**
	 * Parse consent preferences from cookies, defaulting all non-essential categories to false.
	 *
	 * @return array{necessary:bool,analytics:bool,marketing:bool,personalization:bool,decided:bool}
	 */
	public static function get_preferences(): array {
		$defaults = array(
			'necessary'       => true,
			'analytics'       => false,
			'marketing'       => false,
			'personalization' => false,
			'decided'         => false,
		);

		$raw = '';
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) && '' !== (string) $_COOKIE[ self::COOKIE_NAME ] ) {
			$raw = (string) $_COOKIE[ self::COOKIE_NAME ];
		} elseif ( isset( $_COOKIE[ self::LEGACY_COOKIE_NAME ] ) && '' !== (string) $_COOKIE[ self::LEGACY_COOKIE_NAME ] ) {
			$raw = (string) $_COOKIE[ self::LEGACY_COOKIE_NAME ];
		}

		if ( '' !== $raw ) {
			if ( function_exists( 'wp_unslash' ) ) {
				$raw = wp_unslash( $raw );
			}
			$decoded = json_decode( rawurldecode( $raw ), true );
			if ( is_array( $decoded ) ) {
				$defaults['analytics']       = ! empty( $decoded['analytics'] );
				$defaults['marketing']       = ! empty( $decoded['marketing'] );
				$defaults['personalization'] = ! empty( $decoded['personalization'] );
				$defaults['decided']         = array_key_exists( 'decided', $decoded ) ? (bool) $decoded['decided'] : true;
			}
		}

		if ( self::is_gpc_enabled() ) {
			$defaults['analytics'] = false;
			$defaults['marketing'] = false;
		}

		return $defaults;
	}

	/**
	 * Check whether opt-in consent is currently granted for a category.
	 */
	public static function has_consent( string $category ): bool {
		$normalized = strtolower( trim( $category ) );
		if ( 'necessary' === $normalized || 'essential' === $normalized ) {
			return true;
		}
		if ( self::is_gpc_enabled() ) {
			return false;
		}
		$prefs = self::get_preferences();
		return ! empty( $prefs['decided'] ) && ! empty( $prefs[ $normalized ] );
	}

	/**
	 * Build Google Consent Mode v2 default-denied script markup.
	 */
	public static function render_consent_mode_defaults(): string {
		$analytics_granted = self::has_consent( 'analytics' );
		$marketing_granted = self::has_consent( 'marketing' );

		$script  = "<script data-xophz-consent=\"gcm-default\">\n";
		$script .= "window.dataLayer = window.dataLayer || [];\n";
		$script .= "window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };\n";
		$script .= "window.gtag('consent', 'default', {\n";
		$script .= "  ad_storage: 'denied',\n";
		$script .= "  ad_user_data: 'denied',\n";
		$script .= "  ad_personalization: 'denied',\n";
		$script .= "  analytics_storage: 'denied',\n";
		$script .= "  wait_for_update: 500\n";
		$script .= "});\n";

		if ( $analytics_granted || $marketing_granted ) {
			$analytics_state = $analytics_granted ? 'granted' : 'denied';
			$marketing_state = $marketing_granted ? 'granted' : 'denied';
			$script         .= "if (!navigator.globalPrivacyControl) {\n";
			$script         .= "  window.gtag('consent', 'update', {\n";
			$script         .= "    ad_storage: '" . $marketing_state . "',\n";
			$script         .= "    ad_user_data: '" . $marketing_state . "',\n";
			$script         .= "    ad_personalization: '" . $marketing_state . "',\n";
			$script         .= "    analytics_storage: '" . $analytics_state . "'\n";
			$script         .= "  });\n";
			$script         .= "}\n";
		}

		$script .= "</script>\n";
		return $script;
	}

	/**
	 * Echo Consent Mode v2 default-denied script once per public request.
	 */
	public static function echo_consent_mode_defaults(): void {
		if ( self::$defaults_emitted || ! empty( $GLOBALS['xophz_consent_mode_emitted'] ) ) {
			return;
		}
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		self::$defaults_emitted              = true;
		$GLOBALS['xophz_consent_mode_emitted'] = true;
		echo self::render_consent_mode_defaults();
	}
}
