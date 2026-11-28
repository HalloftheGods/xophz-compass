import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const ageGateClass = resolve(__dirname, '../includes/core/class-compass-age-gate.php');

function runPhp(snippet) {
  const bootstrap = `
    define('ABSPATH', '/tmp/');
    define('AUTH_SALT', 'test-age-gate-salt-12345');
    $GLOBALS['_transients'] = array();
    $GLOBALS['_user_meta'] = array();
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
    function is_wp_error($thing) { return $thing instanceof WP_Error; }
    function get_transient($key) { return $GLOBALS['_transients'][$key] ?? false; }
    function set_transient($key, $val, $ttl = 0) { $GLOBALS['_transients'][$key] = $val; return true; }
    function update_user_meta($uid, $key, $val) { $GLOBALS['_user_meta'][$uid][$key] = $val; return true; }
    require_once ${JSON.stringify(ageGateClass)};
    ${snippet}
  `;
  const out = execFileSync('php', ['-r', bootstrap], { encoding: 'utf8' });
  return JSON.parse(out);
}

test('rejects missing birth date with 400 requires_age_gate', () => {
  const res = runPhp(`
    $r = Xophz_Compass_Age_Gate::validate_request(array(), '', 13, 'client-missing', gmmktime(0,0,0,6,15,2026));
    echo json_encode(array(
      'is_err' => is_wp_error($r),
      'code' => $r->get_error_code(),
      'data' => $r->get_error_data(),
    ));
  `);
  assert.equal(res.is_err, true);
  assert.equal(res.code, 'age_gate_required');
  assert.equal(res.data.status, 400);
  assert.equal(res.data.requires_age_gate, true);
});

test('rejects under-13 neutrally, sets lockout, and blocks immediate adult retry without persisting DOB', () => {
  const res = runPhp(`
    $now = gmmktime(0, 0, 0, 6, 15, 2026);
    $first = Xophz_Compass_Age_Gate::validate_birth_date(2015, 3, 10, 13, 'minor-client', $now);
    $retry = Xophz_Compass_Age_Gate::validate_birth_date(1990, 1, 1, 13, 'minor-client', $now);
    echo json_encode(array(
      'first_code' => $first->get_error_code(),
      'first_msg' => $first->get_error_message(),
      'first_status' => $first->get_error_data()['status'],
      'retry_code' => $retry->get_error_code(),
      'retry_status' => $retry->get_error_data()['status'],
      'transients' => $GLOBALS['_transients'],
    ));
  `);
  assert.equal(res.first_code, 'age_gate_ineligible');
  assert.equal(res.first_status, 403);
  assert.equal(res.first_msg.includes('13'), false);
  assert.equal(res.retry_code, 'age_gate_ineligible');
  assert.equal(res.retry_status, 403);
  const serialized = JSON.stringify(res.transients);
  assert.equal(serialized.includes('2015'), false);
});

test('allows exact 13th birthday and conservative month/year checks, records minimal meta', () => {
  const res = runPhp(`
    $now = gmmktime(0, 0, 0, 6, 15, 2026);
    $exact13 = Xophz_Compass_Age_Gate::validate_birth_date(2013, 6, 15, 13, 'c1', $now);
    $conservativeSameMonth = Xophz_Compass_Age_Gate::validate_birth_date(2013, 6, null, 13, 'c2', $now);
    $prevMonth = Xophz_Compass_Age_Gate::validate_birth_date(2013, 5, null, 13, 'c3', $now);
    Xophz_Compass_Age_Gate::record_verification(42);
    echo json_encode(array(
      'exact13' => $exact13 === true,
      'conservative_blocked' => is_wp_error($conservativeSameMonth) && $conservativeSameMonth->get_error_code() === 'age_gate_ineligible',
      'prev_month' => $prevMonth === true,
      'meta' => $GLOBALS['_user_meta'][42],
    ));
  `);
  assert.equal(res.exact13, true);
  assert.equal(res.conservative_blocked, true);
  assert.equal(res.prev_month, true);
  assert.equal(typeof res.meta._xophz_age_verified_at, 'string');
  assert.equal(res.meta._xophz_age_verified_min, 13);
});

test('signed OAuth handoff token passes when valid and fails when tampered or expired', () => {
  const res = runPhp(`
    $now = gmmktime(0, 0, 0, 6, 15, 2026);
    $tok = Xophz_Compass_Age_Gate::issue_verified_token(13, 1800, $now);
    $tampered = substr($tok, 0, -2) . 'ff';
    $valid = Xophz_Compass_Age_Gate::verify_token($tok, 13, $now + 60);
    $expired = Xophz_Compass_Age_Gate::verify_token($tok, 13, $now + 3600);
    $bad = Xophz_Compass_Age_Gate::verify_token($tampered, 13, $now + 60);
    $viaReq = Xophz_Compass_Age_Gate::validate_request(array('age_gate_token' => $tok), '', 13, 'c4', $now + 60);
    echo json_encode(array(
      'valid' => $valid,
      'expired' => $expired,
      'bad' => $bad,
      'via_req' => $viaReq === true,
    ));
  `);
  assert.equal(res.valid, true);
  assert.equal(res.expired, false);
  assert.equal(res.bad, false);
  assert.equal(res.via_req, true);
});
