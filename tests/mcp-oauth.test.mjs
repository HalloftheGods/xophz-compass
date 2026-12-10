import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const pluginRoot = resolve(__dirname, '..');

function runPhp(code) {
  const script = `
    define('ABSPATH', '/tmp/wp/');
    $GLOBALS['wp_options'] = [];
    $GLOBALS['wp_transients'] = [];
    $GLOBALS['wp_abilities'] = [];
    $GLOBALS['mock_ssl'] = true;

    class WP_Error {
      public $code;
      public $message;
      public $data;
      public function __construct($c = '', $m = '', $d = '') { $this->code = $c; $this->message = $m; $this->data = $d; }
      public function get_error_code() { return $this->code; }
      public function get_error_message() { return $this->message; }
    }
    class WP_HTTP_Response {
      public $data;
      public $status;
      public $headers = [];
      public function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; }
      public function get_status() { return $this->status; }
      public function header($k, $v) { $this->headers[$k] = $v; }
    }
    class WP_REST_Response extends WP_HTTP_Response {}
    class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; }
    class WP_REST_Request {
      private $route;
      private $params;
      private $headers;
      private $json;
      public function __construct($route = '', $params = [], $headers = [], $json = []) {
        $this->route = $route; $this->params = $params; $this->headers = $headers; $this->json = $json;
      }
      public function get_route() { return $this->route; }
      public function get_param($k) { return $this->params[$k] ?? ($this->json[$k] ?? null); }
      public function get_params() { return $this->params; }
      public function get_json_params() { return $this->json; }
      public function get_header($k) { return $this->headers[strtolower($k)] ?? null; }
    }
    class WP_Ability {
      private $name;
      private $meta;
      public function __construct($n, $m = []) { $this->name = $n; $this->meta = $m; }
      public function get_name() { return $this->name; }
      public function get_meta() { return $this->meta; }
    }

    function get_option($k, $default = false) { return $GLOBALS['wp_options'][$k] ?? $default; }
    function update_option($k, $v) { $GLOBALS['wp_options'][$k] = $v; return true; }
    function get_transient($k) { return $GLOBALS['wp_transients'][$k] ?? false; }
    function set_transient($k, $v) { $GLOBALS['wp_transients'][$k] = $v; return true; }
    function delete_transient($k) { unset($GLOBALS['wp_transients'][$k]); return true; }
    function rest_sanitize_boolean($v) { return filter_var($v, FILTER_VALIDATE_BOOLEAN); }
    function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
    function sanitize_text_field($s) { return trim(strip_tags((string)$s)); }
    function sanitize_key($s) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string)$s)); }
    function esc_url_raw($s) { return trim((string)$s); }
    function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
    function esc_attr($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
    function esc_url($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
    function wp_unslash($v) { return $v; }
    function is_ssl() { return (bool)$GLOBALS['mock_ssl']; }
    function home_url($p = '') { return 'https://www.hallofthegods.com' . ($p ? '/' . ltrim($p, '/') : ''); }
    function set_url_scheme($u, $s) { return preg_replace('#^https?://#i', $s . '://', $u); }
    function get_bloginfo($k) { return $k === 'name' ? 'Hall of the Gods' : ''; }
    function wp_get_ability($n) { return $GLOBALS['wp_abilities'][$n] ?? null; }
    function register_rest_route() {}
    function get_userdata($id) { return (object)['user_login' => 'user_' . $id]; }
    function is_wp_error($v) { return $v instanceof WP_Error; }

    $mcp = ${JSON.stringify(pluginRoot)} . '/includes/mcp/';
    require_once $mcp . 'class-xophz-compass-mcp-oauth-clients.php';
    require_once $mcp . 'class-xophz-compass-mcp-oauth-store.php';
    require_once $mcp . 'class-xophz-compass-mcp-consent-view.php';
    require_once $mcp . 'class-xophz-compass-mcp-oauth.php';
    require_once $mcp . 'class-xophz-compass-mcp-guard.php';
    require_once $mcp . 'class-xophz-compass-mcp-admin-api.php';

    ${code}
  `;
  const raw = execFileSync('php', ['-r', script], { encoding: 'utf8' });
  return JSON.parse(raw);
}

test('redirect_uri validation enforces HTTPS or loopback HTTP without fragments', () => {
  const res = runPhp(`
    echo json_encode([
      'claude' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('https://claude.ai/api/mcp/auth_callback'),
      'chatgpt' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('https://chatgpt.com/connector_platform_oauth_redirect'),
      'loopback_ip' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('http://127.0.0.1:43123/cb'),
      'loopback_host' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('http://localhost:8080/cb'),
      'http_remote' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('http://evil.example/cb'),
      'fragment' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('https://claude.ai/cb#frag'),
      'userinfo' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('https://user@claude.ai/cb'),
      'js' => Xophz_Compass_MCP_OAuth_Clients::validate_redirect_uri('javascript:alert(1)'),
    ]);
  `);
  assert.deepEqual(res, {
    claude: true,
    chatgpt: true,
    loopback_ip: true,
    loopback_host: true,
    http_remote: false,
    fragment: false,
    userinfo: false,
    js: false,
  });
});

test('PKCE S256 verification enforces valid verifier length, charset, and digest match', () => {
  const res = runPhp(`
    $v = 'CompassTestVerifierString_0123456789_ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $c = rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '=');
    echo json_encode([
      'valid' => Xophz_Compass_MCP_OAuth_Clients::verify_pkce_s256($v, $c),
      'mismatch' => Xophz_Compass_MCP_OAuth_Clients::verify_pkce_s256($v . 'X', $c),
      'too_short' => Xophz_Compass_MCP_OAuth_Clients::verify_pkce_s256('short', $c),
      'bad_char' => Xophz_Compass_MCP_OAuth_Clients::verify_pkce_s256(str_repeat('!', 48), $c),
    ]);
  `);
  assert.deepEqual(res, { valid: true, mismatch: false, too_short: false, bad_char: false });
});

test('DCR registers clients, issues single-use auth codes, hashes tokens, rotates and revokes', () => {
  const res = runPhp(`
    $clients = new Xophz_Compass_MCP_OAuth_Clients();
    $store = new Xophz_Compass_MCP_OAuth_Store();
    $oauth = new Xophz_Compass_MCP_OAuth($clients, $store);

    $regReq = new WP_REST_Request('/xophz-compass/v1/mcp/oauth/register', [], [], [
      'client_name' => 'Claude Desktop',
      'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
      'token_endpoint_auth_method' => 'none',
    ]);
    $regRes = $oauth->rest_register_client($regReq);
    $clientId = $regRes->data['client_id'];

    $verifier = 'ValidPKCEVerifier_0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $code = $clients->issue_auth_code($clientId, 42, 'https://claude.ai/api/mcp/auth_callback', $challenge, ['mcp:read', 'mcp:write']);

    $tokReq = new WP_REST_Request('/xophz-compass/v1/mcp/oauth/token', [
      'grant_type' => 'authorization_code',
      'client_id' => $clientId,
      'code' => $code,
      'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
      'code_verifier' => $verifier,
    ]);
    $tokRes = $oauth->rest_token($tokReq);
    $access1 = $tokRes->data['access_token'];
    $refresh1 = $tokRes->data['refresh_token'];

    // Auth code replay must fail.
    $replayRes = $oauth->rest_token($tokReq);

    // Raw token must NOT appear serialized in options.
    $rawOptionJson = json_encode($GLOBALS['wp_options']);
    $rawLeaked = str_contains($rawOptionJson, $access1) || str_contains($rawOptionJson, $refresh1);

    // Refresh token rotation invalidates old refresh token and issues new pair.
    $refReq = new WP_REST_Request('/xophz-compass/v1/mcp/oauth/token', [
      'grant_type' => 'refresh_token',
      'client_id' => $clientId,
      'refresh_token' => $refresh1,
    ]);
    $refRes = $oauth->rest_token($refReq);
    $access2 = $refRes->data['access_token'];
    $oldRefreshReuse = $oauth->rest_token($refReq);

    // Revoking clears session completely.
    $revReq = new WP_REST_Request('/xophz-compass/v1/mcp/oauth/revoke', ['token' => $access2]);
    $oauth->rest_revoke($revReq);
    $foundAfterRevoke = $store->find_by_access_token($access2);

    echo json_encode([
      'regStatus' => $regRes->status,
      'tokStatus' => $tokRes->status,
      'replayError' => $replayRes->data['error'] ?? null,
      'rawLeaked' => $rawLeaked,
      'rotStatus' => $refRes->status,
      'tokensChanged' => ($access1 !== $access2),
      'oldRefreshError' => $oldRefreshReuse->data['error'] ?? null,
      'foundAfterRevoke' => $foundAfterRevoke !== null,
    ]);
  `);
  assert.deepEqual(res, {
    regStatus: 201,
    tokStatus: 200,
    replayError: 'invalid_grant',
    rawLeaked: false,
    rotStatus: 200,
    tokensChanged: true,
    oldRefreshError: 'invalid_grant',
    foundAfterRevoke: false,
  });
});

test('MCP Guard enforces Safe Mode, mcp:write, mcp:network, WWW-Authenticate, and metadata', () => {
  const res = runPhp(`
    $store = new Xophz_Compass_MCP_OAuth_Store();
    $oauth = new Xophz_Compass_MCP_OAuth(new Xophz_Compass_MCP_OAuth_Clients(), $store);
    $guard = new Xophz_Compass_MCP_Guard($store);

    $GLOBALS['wp_abilities']['demo/read'] = new WP_Ability('demo/read', ['annotations' => ['readonly' => true]]);
    $GLOBALS['wp_abilities']['demo/write'] = new WP_Ability('demo/write', ['annotations' => ['readonly' => false]]);
    $GLOBALS['wp_abilities']['moving-castle/list-sites'] = new WP_Ability('moving-castle/list-sites', ['annotations' => ['readonly' => true]]);

    $tRead = $store->issue_tokens('c1', 'C1', 7, ['mcp:read']);
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $tRead['access_token'];
    $uidRead = $guard->filter_determine_current_user(0);

    $readOk = $guard->filter_pre_tool_call(['ability_name' => 'demo/read', 'parameters' => ['a' => 1]], 'mcp-adapter-execute-ability', null, null);
    $writeBlockedSafeMode = $guard->filter_pre_tool_call(['ability_name' => 'demo/write'], 'mcp-adapter-execute-ability', null, null);
    $netBlocked = $guard->filter_pre_tool_call(['ability_name' => 'moving-castle/list-sites'], 'mcp-adapter-execute-ability', null, null);

    Xophz_Compass_MCP_OAuth_Clients::set_writes_enabled(true);
    $writeBlockedScope = $guard->filter_pre_tool_call(['ability_name' => 'demo/write'], 'mcp-adapter-execute-ability', null, null);

    $tFull = $store->issue_tokens('c1', 'C1', 7, ['mcp:read', 'mcp:write', 'mcp:network']);
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $tFull['access_token'];
    $guardFull = new Xophz_Compass_MCP_Guard($store);
    $guardFull->filter_determine_current_user(0);
    $writeAllowed = $guardFull->filter_pre_tool_call(['ability_name' => 'demo/write', 'parameters' => ['x' => 9]], 'mcp-adapter-execute-ability', null, null);
    $netAllowed = $guardFull->filter_pre_tool_call(['ability_name' => 'moving-castle/list-sites'], 'mcp-adapter-execute-ability', null, null);

    // 401 challenge injection on /mcp/*
    unset($_SERVER['HTTP_AUTHORIZATION']);
    $unauthGuard = new Xophz_Compass_MCP_Guard($store);
    $res401 = $unauthGuard->filter_rest_post_dispatch(
      new WP_HTTP_Response(['code' => 'rest_forbidden'], 401),
      null,
      new WP_REST_Request('/mcp/mcp-adapter-default-server')
    );

    echo json_encode([
      'uidRead' => $uidRead,
      'readOk' => is_array($readOk) && $readOk['ability_name'] === 'demo/read',
      'safeModeCode' => ($writeBlockedSafeMode instanceof WP_Error) ? $writeBlockedSafeMode->get_error_code() : null,
      'netBlockedCode' => ($netBlocked instanceof WP_Error) ? $netBlocked->get_error_code() : null,
      'writeScopeCode' => ($writeBlockedScope instanceof WP_Error) ? $writeBlockedScope->get_error_code() : null,
      'writePreservesArgs' => is_array($writeAllowed) && ($writeAllowed['parameters']['x'] ?? null) === 9,
      'netAllowed' => is_array($netAllowed) && $netAllowed['ability_name'] === 'moving-castle/list-sites',
      'wwwAuth' => $res401->headers['WWW-Authenticate'] ?? '',
      'prm' => $oauth->protected_resource_metadata(),
      'asm' => $oauth->auth_server_metadata(),
    ]);
  `);
  assert.equal(res.uidRead, 7);
  assert.equal(res.readOk, true);
  assert.equal(res.safeModeCode, 'mcp_safe_mode_blocked');
  assert.equal(res.netBlockedCode, 'mcp_scope_denied');
  assert.equal(res.writeScopeCode, 'mcp_scope_denied');
  assert.equal(res.writePreservesArgs, true);
  assert.equal(res.netAllowed, true);
  assert.match(res.wwwAuth, /resource_metadata="https:\/\/www\.hallofthegods\.com\/\.well-known\/oauth-protected-resource"/);
  assert.equal(res.prm.resource, 'https://www.hallofthegods.com/wp-json/mcp/mcp-adapter-default-server');
  assert.equal(res.asm.authorization_endpoint, 'https://www.hallofthegods.com/compass-mcp-oauth/authorize');
});

test('Consent view escapes HTML cleanly and Admin API manages settings and sessions', () => {
  const res = runPhp(`
    function wp_get_abilities() { return $GLOBALS['wp_abilities']; }
    function current_user_can($c) { return $c === 'manage_options'; }
    function is_super_admin() { return true; }
    function get_current_user_id() { return 7; }

    $GLOBALS['wp_abilities']['demo/read'] = new WP_Ability('demo/read', ['annotations' => ['readonly' => true]]);
    $GLOBALS['wp_abilities']['demo/write'] = new WP_Ability('demo/write', ['annotations' => ['readonly' => false]]);

    $clients = new Xophz_Compass_MCP_OAuth_Clients();
    $store = new Xophz_Compass_MCP_OAuth_Store();
    $admin = new Xophz_Compass_MCP_Admin_API($clients, $store);

    $tok = $store->issue_tokens('c1', 'ChatGPT', 7, ['mcp:read']);
    $statusBefore = $admin->get_status()->data;

    $admin->update_settings(new WP_REST_Request('', ['oauth_enabled' => false, 'allow_writes' => true]));
    $settingsAfter = $admin->update_settings(new WP_REST_Request('', []));

    $sid = $statusBefore['sessions'][0]['session_id'] ?? '';
    $revoked = $admin->revoke_session(new WP_REST_Request('', ['session_id' => $sid]))->data;

    $html = Xophz_Compass_MCP_Consent_View::render_consent_page([
      'client_name' => '<script>xss</script>',
      'redirect_host' => 'claude.ai',
      'site_name' => 'Hall',
      'site_host' => 'www.hallofthegods.com',
      'user_login' => 'xopher',
      'allow_writes' => false,
      'is_super_admin' => true,
      'requested_scopes' => ['mcp:read', 'mcp:write'],
      'action_url' => 'https://www.hallofthegods.com/compass-mcp-oauth/authorize',
      'nonce_html' => '<input type="hidden" name="_wpnonce" value="abc" />',
      'hidden' => ['client_id' => 'c1'],
    ]);

    echo json_encode([
      'abilitiesTotal' => $statusBefore['abilities_count'],
      'readCount' => $statusBefore['read_abilities_count'],
      'writeCount' => $statusBefore['write_abilities_count'],
      'sessionsBefore' => count($statusBefore['sessions']),
      'oauthAfter' => $settingsAfter->data['oauth_enabled'],
      'writesAfter' => $settingsAfter->data['allow_writes'],
      'revokedFlag' => $revoked['revoked'],
      'sessionsAfter' => count($revoked['sessions']),
      'escapedScript' => !str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;xss&lt;/script&gt;'),
      'hasSafeModeBanner' => str_contains($html, 'Read-Only Safe Mode is Active'),
      'hasNetworkScope' => str_contains($html, 'mcp:network'),
      'noEmDash' => !str_contains($html, "\u{2014}"),
    ]);
  `);
    assert.deepEqual(res, {
    abilitiesTotal: 2,
    readCount: 1,
    writeCount: 1,
    sessionsBefore: 1,
    oauthAfter: false,
    writesAfter: true,
    revokedFlag: true,
    sessionsAfter: 0,
    escapedScript: true,
    hasSafeModeBanner: true,
    hasNetworkScope: true,
    noEmDash: true,
  });
});

test('Scope normalization includes mcp:read and REST auth/CORS filters behave properly', () => {
  const res = runPhp(`
    $store = new Xophz_Compass_MCP_OAuth_Store();
    $clients = new Xophz_Compass_MCP_OAuth_Clients();
    $oauth = new Xophz_Compass_MCP_OAuth($clients, $store);

    $writeOnlyNormalized = Xophz_Compass_MCP_OAuth_Clients::normalize_scopes('mcp:write');

    // Valid active OAuth session short-circuits rest_authentication_errors to true.
    $tok = $store->issue_tokens('c1', 'Claude', 9, ['mcp:read'], 'https://www.hallofthegods.com/wp-json/mcp/mcp-adapter-default-server');
    $guardValid = new Xophz_Compass_MCP_Guard($store);
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $tok['access_token'];
    $guardValid->filter_determine_current_user(0);
    $authValid = $guardValid->filter_rest_authentication_errors(null);

    // Invalid token yields WP_Error status 401.
    $guardBad = new Xophz_Compass_MCP_Guard($store);
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer cmp_at_nonexistent';
    $guardBad->filter_determine_current_user(0);
    $authBad = $guardBad->filter_rest_authentication_errors(null);
    unset($_SERVER['HTTP_AUTHORIZATION']);

    // Trailing slash difference in resource matches cleanly.
    $verifier = 'ValidPKCEVerifier_0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $reg = $oauth->rest_register_client(new WP_REST_Request('', [], [], [
      'client_name' => 'Slash Test',
      'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ]))->data;
    $code = $clients->issue_auth_code($reg['client_id'], 9, 'https://claude.ai/api/mcp/auth_callback', $challenge, ['mcp:read'], 'https://www.hallofthegods.com/wp-json/mcp/mcp-adapter-default-server/');
    $tokRes = $oauth->rest_token(new WP_REST_Request('', [
      'grant_type' => 'authorization_code',
      'client_id' => $reg['client_id'],
      'code' => $code,
      'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
      'code_verifier' => $verifier,
      'resource' => 'https://www.hallofthegods.com/wp-json/mcp/mcp-adapter-default-server',
    ]));

    $exposed = $guardValid->filter_exposed_cors_headers(['X-WP-Total']);

    echo json_encode([
      'normalized' => $writeOnlyNormalized,
      'authValid' => $authValid,
      'authBadCode' => ($authBad instanceof WP_Error) ? $authBad->get_error_code() : null,
      'authBadStatus' => ($authBad instanceof WP_Error) ? ($authBad->data['status'] ?? null) : null,
      'resourceSlashStatus' => $tokRes->status,
      'exposed' => $exposed,
    ]);
  `);
  assert.deepEqual(res.normalized, ['mcp:read', 'mcp:write']);
  assert.equal(res.authValid, true);
  assert.equal(res.authBadCode, 'invalid_token');
  assert.equal(res.authBadStatus, 401);
  assert.equal(res.resourceSlashStatus, 200);
  assert.equal(res.exposed.includes('MCP-Session-Id'), true);
  assert.equal(res.exposed.includes('WWW-Authenticate'), true);
});
