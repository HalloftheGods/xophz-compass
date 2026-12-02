import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const authApiClass = resolve(__dirname, '../includes/class-xophz-compass-auth-api.php');

function runPhp(snippet) {
  const bootstrap = `
    define('ABSPATH', '/tmp/');
    $GLOBALS['_transients'] = array();
    $GLOBALS['_filters'] = array();
    class WP_Error {
      public $code;
      public $message;
      public $data;
      public function __construct($code = '', $message = '', $data = array()) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
      }
      public function get_error_code() { return $this->code; }
      public function get_error_message() { return $this->message; }
      public function get_error_data() { return $this->data; }
    }
    class WP_REST_Response {
      public $data;
      public $status;
      public $headers = array();
      public function __construct($data = null, $status = 200) {
        $this->data = $data;
        $this->status = $status;
      }
      public function header($k, $v) { $this->headers[$k] = $v; }
    }
    function is_wp_error($thing) { return $thing instanceof WP_Error; }
    function get_transient($key) { return $GLOBALS['_transients'][$key] ?? false; }
    function set_transient($key, $val, $ttl = 0) { $GLOBALS['_transients'][$key] = $val; return true; }
    function delete_transient($key) { unset($GLOBALS['_transients'][$key]); return true; }
    function apply_filters($tag, $val) { return $val; }
    require_once ${JSON.stringify(authApiClass)};
    ${snippet}
  `;
  const out = execFileSync('php', ['-r', bootstrap], { encoding: 'utf8' });
  return JSON.parse(out);
}

test('allows attempts below threshold and blocks 6th failed attempt on same IP and username with 429', () => {
  const res = runPhp(`
    $now = 1700000000;
    for ($i = 0; $i < 4; $i++) {
      Xophz_Compass_Auth_API::record_failed_login_attempt('Alice', '203.0.113.10', $now + $i);
    }
    $beforeLimit = Xophz_Compass_Auth_API::check_login_rate_limit('alice', '203.0.113.10', $now + 10);
    Xophz_Compass_Auth_API::record_failed_login_attempt('alice', '203.0.113.10', $now + 10);
    $atLimit = Xophz_Compass_Auth_API::check_login_rate_limit('ALICE', '203.0.113.10', $now + 20);
    $otherUser = Xophz_Compass_Auth_API::check_login_rate_limit('bob', '203.0.113.10', $now + 20);
    $otherIp = Xophz_Compass_Auth_API::check_login_rate_limit('alice', '203.0.113.99', $now + 20);
    echo json_encode(array(
      'beforeLimit' => $beforeLimit === true,
      'atLimitErr' => is_wp_error($atLimit),
      'code' => is_wp_error($atLimit) ? $atLimit->get_error_code() : null,
      'data' => is_wp_error($atLimit) ? $atLimit->get_error_data() : null,
      'otherUserAllowed' => $otherUser === true,
      'otherIpAllowed' => $otherIp === true,
    ));
  `);
  assert.equal(res.beforeLimit, true);
  assert.equal(res.atLimitErr, true);
  assert.equal(res.code, 'compass_login_rate_limited');
  assert.equal(res.data.status, 429);
  assert.ok(res.data.retry_after > 0);
  assert.equal(res.otherUserAllowed, true);
  assert.equal(res.otherIpAllowed, true);
});

test('clear_login_rate_limit resets account bucket without wiping IP stuffing bucket', () => {
  const res = runPhp(`
    $now = 1700000000;
    for ($i = 0; $i < 5; $i++) {
      Xophz_Compass_Auth_API::record_failed_login_attempt('alice', '198.51.100.7', $now);
    }
    $blockedBeforeClear = is_wp_error(Xophz_Compass_Auth_API::check_login_rate_limit('alice', '198.51.100.7', $now + 5));
    Xophz_Compass_Auth_API::clear_login_rate_limit('alice', '198.51.100.7');
    $allowedAfterClear = Xophz_Compass_Auth_API::check_login_rate_limit('alice', '198.51.100.7', $now + 6) === true;

    for ($j = 0; $j < 15; $j++) {
      Xophz_Compass_Auth_API::record_failed_login_attempt('user_' . $j, '198.51.100.7', $now + 10);
    }
    $ipBlocked = Xophz_Compass_Auth_API::check_login_rate_limit('fresh_user', '198.51.100.7', $now + 20);
    echo json_encode(array(
      'blockedBeforeClear' => $blockedBeforeClear,
      'allowedAfterClear' => $allowedAfterClear,
      'ipBlockedErr' => is_wp_error($ipBlocked),
      'ipStatus' => is_wp_error($ipBlocked) ? $ipBlocked->get_error_data()['status'] : null,
    ));
  `);
  assert.equal(res.blockedBeforeClear, true);
  assert.equal(res.allowedAfterClear, true);
  assert.equal(res.ipBlockedErr, true);
  assert.equal(res.ipStatus, 429);
});

test('resets expired buckets once the 900s window elapses', () => {
  const res = runPhp(`
    $now = 1700000000;
    for ($i = 0; $i < 5; $i++) {
      Xophz_Compass_Auth_API::record_failed_login_attempt('alice', '198.51.100.22', $now);
    }
    $blocked = is_wp_error(Xophz_Compass_Auth_API::check_login_rate_limit('alice', '198.51.100.22', $now + 899));
    $expired = Xophz_Compass_Auth_API::check_login_rate_limit('alice', '198.51.100.22', $now + 901) === true;
    echo json_encode(array('blocked' => $blocked, 'expired' => $expired));
  `);
  assert.equal(res.blocked, true);
  assert.equal(res.expired, true);
});
