import test from "node:test";
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { resolve, dirname } from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = dirname(fileURLToPath(import.meta.url));
const licenseApiClass = resolve(__dirname, "../includes/class-xophz-compass-license-api.php");

function runPhp(snippet) {
  const bootstrap = `
    define('ABSPATH', '/tmp/');
    $GLOBALS['_user_meta'] = array();
    $GLOBALS['_transients'] = array();
    $GLOBALS['_filters'] = array();
    $GLOBALS['_current_user_id'] = 7;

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
      public function __construct($data = null, $status = 200) {
        $this->data = $data;
        $this->status = $status;
      }
    }

    class WP_REST_Request {
      private $json = array();
      private $params = array();
      public function __construct($json = array(), $params = array()) {
        $this->json = $json;
        $this->params = $params;
      }
      public function get_json_params() { return $this->json; }
      public function get_param($key) { return $this->params[$key] ?? ($this->json[$key] ?? null); }
    }

    function is_wp_error($thing) { return $thing instanceof WP_Error; }
    function get_current_user_id() { return (int) $GLOBALS['_current_user_id']; }
    function sanitize_text_field($str) { return trim((string) $str); }
    function wp_salt($scheme = 'auth') { return 'unit-test-salt-' . $scheme; }
    function get_transient($k) { return $GLOBALS['_transients'][$k] ?? false; }
    function set_transient($k, $v, $ttl = 0) { $GLOBALS['_transients'][$k] = $v; return true; }
    function delete_transient($k) { unset($GLOBALS['_transients'][$k]); return true; }
    function get_user_meta($uid, $key, $single = false) {
      return $GLOBALS['_user_meta'][$uid][$key] ?? '';
    }
    function update_user_meta($uid, $key, $val) {
      $GLOBALS['_user_meta'][$uid][$key] = $val;
      return true;
    }
    function delete_user_meta($uid, $key) {
      unset($GLOBALS['_user_meta'][$uid][$key]);
      return true;
    }
    function apply_filters($tag, $value, ...$args) {
      if (isset($GLOBALS['_filters'][$tag])) {
        return call_user_func($GLOBALS['_filters'][$tag], $value, ...$args);
      }
      return $value;
    }

    require_once ${JSON.stringify(licenseApiClass)};
    ${snippet}
  `;
  const out = execFileSync("php", ["-r", bootstrap], { encoding: "utf8" });
  return JSON.parse(out);
}

test("rejects spoofed prefix keys with 403 and fails closed", () => {
  const res = runPhp(`
    $api = new Xophz_Compass_License_API();
    $r1 = $api->handle_verify(new WP_REST_Request(array('key' => 'PLDM-FAKE-1234')));
    $r2 = $api->handle_verify(new WP_REST_Request(array('key' => 'TITN-SPOOF-9999')));
    echo json_encode(array(
      's1' => $r1->status,
      'd1' => $r1->data,
      's2' => $r2->status,
      'd2' => $r2->data,
      'storedTier' => get_user_meta(7, '_youmeos_tier', true),
    ));
  `);
  assert.equal(res.s1, 403);
  assert.equal(res.d1.valid, false);
  assert.equal(res.d1.license.tier, "unverified");
  assert.equal(res.d1.license.verified, false);
  assert.equal(res.s2, 403);
  assert.equal(res.d2.valid, false);
  assert.equal(res.d2.license.tier, "unverified");
  assert.equal(res.storedTier, "");
});

test("accepts server-verified key, masks key, normalizes unknown tiers, and verifies HMAC signature", () => {
  const res = runPhp(`
    $GLOBALS['_filters']['xophz_compass_verify_license'] = function($val, $key) {
      if ($key === 'REAL-SERVER-KEY-8842') {
        return array('valid' => true, 'tier' => 'GOLD', 'status' => 'active');
      }
      return $val;
    };
    $api = new Xophz_Compass_License_API();
    $resp = $api->handle_verify(new WP_REST_Request(array('key' => 'REAL-SERVER-KEY-8842')));
    $lic = $resp->data['license'];
    $sigValid = Xophz_Compass_License_API::verify_license_signature(
      7,
      $lic['tier'],
      $lic['status'],
      $lic['verified_at'],
      $lic['signature']
    );
    $sigTampered = Xophz_Compass_License_API::verify_license_signature(
      7,
      'palladium',
      $lic['status'],
      $lic['verified_at'],
      $lic['signature']
    );
    echo json_encode(array(
      'status' => $resp->status,
      'valid' => $resp->data['valid'],
      'lic' => $lic,
      'sigValid' => $sigValid,
      'sigTampered' => $sigTampered,
      'unknownTier' => Xophz_Compass_License_API::normalize_tier('super-admin'),
      'shortMask' => Xophz_Compass_License_API::mask_key('ABC'),
    ));
  `);
  assert.equal(res.status, 200);
  assert.equal(res.valid, true);
  assert.equal(res.lic.key, "****-8842");
  assert.equal(res.lic.tier, "gold");
  assert.equal(res.lic.status, "active");
  assert.equal(res.lic.verified, true);
  assert.ok(res.lic.verified_at > 0);
  assert.equal(res.sigValid, true);
  assert.equal(res.sigTampered, false);
  assert.equal(res.unknownTier, "unverified");
  assert.equal(res.shortMask, "****");
});

test("enforces 429 rate limit after 10 license verification attempts", () => {
  const res = runPhp(`
    $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
    $api = new Xophz_Compass_License_API();
    for ($i = 0; $i < 10; $i++) {
      $attempt = $api->handle_verify(new WP_REST_Request(array('key' => 'PLDM-TRY-' . $i)));
    }
    $eleventh = $api->handle_verify(new WP_REST_Request(array('key' => 'PLDM-TRY-11')));
    echo json_encode(array(
      'isErr' => is_wp_error($eleventh),
      'code' => is_wp_error($eleventh) ? $eleventh->get_error_code() : null,
      'status' => is_wp_error($eleventh) ? ($eleventh->get_error_data()['status'] ?? null) : $eleventh->status,
    ));
  `);
  assert.equal(res.isErr, true);
  assert.equal(res.code, "compass_license_rate_limited");
  assert.equal(res.status, 429);
});
