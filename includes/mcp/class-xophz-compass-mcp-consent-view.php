<?php
/**
 * Starship-themed OAuth 2.1 consent and error screen HTML renderer.
 *
 * @package Xophz_Compass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Xophz_Compass_MCP_Consent_View {

	public static function render_error( string $title, string $message ): string {
		$body = '<div class="card">'
			. '<div class="badge badge-warn">Authorization Blocked</div>'
			. '<h1>' . esc_html( $title ) . '</h1>'
			. '<p class="lead">' . esc_html( $message ) . '</p>'
			. '</div>';

		return self::wrap_document( $title, $body );
	}

	/**
	 * @param array<string, mixed> $ctx Rendering context.
	 */
	public static function render_consent_page( array $ctx ): string {
		$client_name    = (string) ( $ctx['client_name'] ?? 'MCP Client' );
		$redirect_host  = (string) ( $ctx['redirect_host'] ?? '' );
		$site_name      = (string) ( $ctx['site_name'] ?? '' );
		$site_host      = (string) ( $ctx['site_host'] ?? '' );
		$user_login     = (string) ( $ctx['user_login'] ?? '' );
		$allow_writes   = ! empty( $ctx['allow_writes'] );
		$is_super_admin = ! empty( $ctx['is_super_admin'] );
		$requested      = is_array( $ctx['requested_scopes'] ?? null ) ? $ctx['requested_scopes'] : array( 'mcp:read' );
		$action_url     = (string) ( $ctx['action_url'] ?? '' );
		$nonce_html     = (string) ( $ctx['nonce_html'] ?? '' );
		$hidden         = is_array( $ctx['hidden'] ?? null ) ? $ctx['hidden'] : array();

		$safe_mode_html = $allow_writes
			? '<div class="notice notice-warn">Site Write Mode is ON: approved <code>mcp:write</code> sessions may invoke mutating WordPress abilities.</div>'
			: '<div class="notice notice-safe">Read-Only Safe Mode is Active: mutating tools stay blocked until enabled inside Compass.</div>';

		$hidden_html = '';
		foreach ( $hidden as $name => $val ) {
			$hidden_html .= '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $val ) . '" />';
		}

		$write_checked   = in_array( 'mcp:write', $requested, true ) ? ' checked' : '';
		$network_checked = in_array( 'mcp:network', $requested, true ) ? ' checked' : '';

		$scopes_html = '<label class="scope">'
			. '<input type="checkbox" name="scopes[]" value="mcp:read" checked disabled />'
			. '<input type="hidden" name="scopes[]" value="mcp:read" />'
			. '<span><strong>mcp:read</strong>: Discover and read abilities and site diagnostics</span>'
			. '</label>'
			. '<label class="scope">'
			. '<input type="checkbox" name="scopes[]" value="mcp:write"' . $write_checked . ' />'
			. '<span><strong>mcp:write</strong>: Execute state-changing abilities (when Write Mode is enabled)</span>'
			. '</label>';

		if ( $is_super_admin ) {
			$scopes_html .= '<label class="scope">'
				. '<input type="checkbox" name="scopes[]" value="mcp:network"' . $network_checked . ' />'
				. '<span><strong>mcp:network</strong>: Run Moving Castle multi-network inspection abilities</span>'
				. '</label>';
		}

		$body = '<form method="post" action="' . esc_url( $action_url ) . '" class="card">'
			. '<div class="badge">Compass AI Bridge</div>'
			. '<h1>Connect ' . esc_html( $client_name ) . '</h1>'
			. '<p class="lead">Grant OAuth 2.1 MCP access to <strong>' . esc_html( $site_name ) . '</strong> (' . esc_html( $site_host ) . ')</p>'
			. '<div class="meta">'
			. '<div><span>Account:</span> <strong>' . esc_html( $user_login ) . '</strong></div>'
			. '<div><span>Callback Host:</span> <code>' . esc_html( $redirect_host ) . '</code></div>'
			. '</div>'
			. $safe_mode_html
			. '<div class="scopes">' . $scopes_html . '</div>'
			. $nonce_html
			. $hidden_html
			. '<div class="actions">'
			. '<button type="submit" name="decision" value="deny" class="btn btn-deny">Deny</button>'
			. '<button type="submit" name="decision" value="approve" class="btn btn-approve">Approve &amp; Connect</button>'
			. '</div>'
			. '</form>';

		return self::wrap_document( 'Authorize ' . $client_name, $body );
	}

	private static function wrap_document( string $title, string $inner_html ): string {
		$css = 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;'
			. 'background:radial-gradient(circle at 20% 20%,rgba(98,201,255,.14),transparent 45%),#070b14;'
			. 'color:#e2e8f0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}'
			. '.card{width:100%;max-width:460px;padding:28px;border-radius:18px;'
			. 'background:rgba(15,23,42,.82);border:1px solid rgba(98,201,255,.28);'
			. 'box-shadow:0 20px 50px rgba(0,0,0,.55);backdrop-filter:blur(14px);}'
			. '.badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;'
			. 'letter-spacing:.08em;text-transform:uppercase;background:rgba(98,201,255,.16);color:#62c9ff;margin-bottom:12px;}'
			. '.badge-warn{background:rgba(248,113,113,.16);color:#f87171;}'
			. 'h1{margin:0 0 8px;font-size:22px;font-weight:700;color:#f8fafc;}'
			. '.lead{margin:0 0 18px;font-size:14px;line-height:1.5;color:#cbd5e1;}'
			. '.meta{padding:12px 14px;border-radius:12px;background:rgba(255,255,255,.04);font-size:13px;margin-bottom:14px;}'
			. '.meta div{display:flex;justify-content:space-between;gap:12px;padding:3px 0;}'
			. '.meta span{color:#94a3b8;} code{font-family:ui-monospace,monospace;color:#62c9ff;}'
			. '.notice{padding:10px 12px;border-radius:10px;font-size:12px;line-height:1.45;margin-bottom:16px;}'
			. '.notice-safe{background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.35);color:#86efac;}'
			. '.notice-warn{background:rgba(245,158,11,.14);border:1px solid rgba(245,158,11,.35);color:#fde68a;}'
			. '.scopes{display:flex;flex-direction:column;gap:10px;margin-bottom:22px;}'
			. '.scope{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:10px;'
			. 'background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);font-size:13px;cursor:pointer;}'
			. '.scope input{margin-top:3px;accent-color:#62c9ff;}'
			. '.actions{display:flex;justify-content:space-between;gap:12px;}'
			. '.btn{padding:10px 18px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;border:1px solid transparent;}'
			. '.btn-deny{background:transparent;color:#94a3b8;border-color:rgba(148,163,184,.3);}'
			. '.btn-approve{background:#62c9ff;color:#051424;}';

		return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8" />'
			. '<meta name="viewport" content="width=device-width,initial-scale=1" />'
			. '<title>' . esc_html( $title ) . '</title>'
			. '<style>' . $css . '</style></head><body>' . $inner_html . '</body></html>';
	}
}
