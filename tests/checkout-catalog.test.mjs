/**
 * Public Stripe checkout: the server owns every price and billing term (#8136).
 * Runs the real handlers on the host PHP with WordPress stubs and captures the
 * body each one would send to Stripe. Nothing leaves the machine.
 *
 *   node --test wp-content/plugins/xophz-compass/tests/checkout-catalog.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PLUGINS = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const COMPASS = path.join(PLUGINS, 'xophz-compass/includes');
const HOSTING_TIERS = path.join(PLUGINS, '../../apps/youmeos/app/sparks/tesseract/hosting-tiers.ts');

const HANDLERS = {
  'Compass modules': [path.join(COMPASS, 'class-xophz-compass-modules-api.php'), 'Xophz_Compass_Modules_API', 'create_stripe_checkout'],
  'Compass stripe': [path.join(COMPASS, 'class-xophz-compass-stripe-api.php'), 'Xophz_Compass_Stripe_API', 'create_checkout_session'],
  'Event Horizon': [path.join(PLUGINS, 'xophz-compass-event-horizon/public/class-xophz-compass-event-horizon-public.php'), 'Xophz_Compass_Event_Horizon_Public', 'handle_stripe_checkout'],
  Phone: [path.join(PLUGINS, 'xophz-compass-phone/includes/class-xophz-compass-phone-auth-rest.php'), 'Xophz_Compass_Phone_Auth_Rest', 'handle_stripe_checkout'],
};

const STUBS = `
  error_reporting(E_ALL & ~E_DEPRECATED);
  define('ABSPATH', '/'); define('WPINC', 'wp-includes');
  class WP_Error { public $code; public $data; function __construct($c = '', $m = '', $d = []) { $this->code = $c; $this->data = $d; } }
  class WP_REST_Server { const CREATABLE = 'POST'; const READABLE = 'GET'; }
  class WP_REST_Request { private $p; function __construct($p) { $this->p = $p; }
    function get_param($k) { return $this->p[$k] ?? null; } function get_json_params() { return $this->p; } function get_method() { return 'POST'; } }
  class Xophz_Compass_Connector_Key { static function get($k) { return 'sk_test_unit'; } }
  class Xophz_Compass_Event_Horizon_Connectors { static function get_key($k) { return 'sk_test_unit'; } }
  class Xophz_Compass_Phone_Connectors { static function get_key($k) { return 'sk_test_unit'; } }
  function add_action() {} function add_filter() {} function get_option($k, $d = false) { return $d; }
  function home_url($p = '') { return 'https://example.com' . $p; }
  function esc_url_raw($v) { return $v; } function sanitize_text_field($v) { return trim((string) $v); }
  function sanitize_key($v) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string) $v)); }
  function wp_unslash($v) { return $v; } function is_wp_error($v) { return $v instanceof WP_Error; }
  function rest_ensure_response($v) { return $v; }
  function wp_remote_post($u, $a) { parse_str($a['body'], $GLOBALS['sent']); return []; }
  function wp_remote_retrieve_response_code($r) { return 200; }
  function wp_remote_retrieve_body($r) { return '{"id":"cs_unit","url":"https://checkout.stripe.com/unit"}'; }
  require '${COMPASS}/core/class-compass-stripe-compliance.php';
  require '${COMPASS}/core/class-compass-checkout-catalog.php';
`;

function checkout([file, cls, method], params) {
  const script = `${STUBS}
    require '${file}';
    $handler = (new ReflectionClass('${cls}'))->newInstanceWithoutConstructor();
    $res = $handler->${method}(new WP_REST_Request(json_decode(stream_get_contents(STDIN), true)));
    echo "\\n@@" . json_encode(['error' => is_wp_error($res) ? $res->code : null, 'status' => is_wp_error($res) ? ($res->data['status'] ?? null) : 200, 'sent' => $GLOBALS['sent'] ?? null]);`;
  const run = spawnSync('php', ['-r', script], { encoding: 'utf8', input: JSON.stringify(params) });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout.split('@@').pop());
}

const amount = (sent, i = 0) => Number(sent.line_items[i].price_data.unit_amount);
const interval = (sent) => sent.line_items[0].price_data.recurring?.interval;
const KIT = 'Glassmorphic UI Kit (Unlimited Commercial License)';

for (const [name, handler] of Object.entries(HANDLERS)) {
  const opts = { skip: existsSync(handler[0]) ? false : 'plugin not checked out' };

  test(`${name}: a visitor price never replaces the plan price`, opts, () => {
    const { sent } = checkout(handler, { tier: 'palladium', plan: 'whiteglove', price: 1, license: 'x', product_name: 'x' });
    assert.equal(amount(sent), 499900);
    assert.equal(interval(sent), 'month');
    assert.match(sent.line_items[0].price_data.product_data.name, /PalladiumBOX/);
  });

  test(`${name}: WhiteGLOVE adds the one-time $749 onboarding fee and says so`, opts, () => {
    const { sent } = checkout(handler, { tier: 'silver', plan: 'whiteglove' });
    assert.equal(sent.mode, 'subscription');
    assert.equal(amount(sent), 39900);
    assert.equal(Object.keys(sent.line_items).length, 2);
    assert.equal(amount(sent, 1), 74900);
    assert.equal(Number(sent.line_items[1].quantity), 1);
    assert.equal(sent.line_items[1].price_data.recurring, undefined);
    assert.match(sent.custom_text.submit.message, /749/);
  });

  test(`${name}: DIY hosting under $99 bills every month`, opts, () => {
    const { sent } = checkout(handler, { tier: 'bronze', plan: 'diy', price: 34.99, license: 'Tesseract BronzeBOX - DIY Bare Hosting' });
    assert.equal(sent.mode, 'subscription');
    assert.equal(interval(sent), 'month');
    assert.equal(amount(sent), 3499);
    assert.equal(sent.line_items.length ?? Object.keys(sent.line_items).length, 1);
  });

  test(`${name}: a product sold by title keeps its price and stays one-time`, opts, () => {
    const { sent } = checkout(handler, { price: 1, license: KIT });
    assert.equal(sent.mode, 'payment');
    assert.equal(interval(sent), undefined);
    assert.equal(amount(sent), 39998);
    assert.equal(Object.keys(sent.line_items).length, 1);
  });

  test(`${name}: an unknown product is refused before Stripe is called`, opts, () => {
    const res = checkout(handler, { price: 5, license: 'Anything', product_name: 'Anything' });
    assert.equal(res.error, 'unknown_product');
    assert.equal(res.status, 400);
    assert.equal(res.sent, null);
  });

  test(`${name}: the Chemical X storefront request still works`, opts, () => {
    const { sent } = checkout(handler, { price: 97, product_name: 'Chemical X: Team Power Puff (Unlimited Lifetime)', license: 'Chemical X Team Power Puff License (device-1)' });
    assert.equal(sent.mode, 'payment');
    assert.equal(amount(sent), 9700);
  });
}

test('YouMeOS shows the same hosting prices the server charges', { skip: !existsSync(HOSTING_TIERS) }, () => {
  const src = readFileSync(HOSTING_TIERS, 'utf8');
  const shown = [...src.matchAll(/^    "id": "([a-z-]+)",[\s\S]*?"price": "\$([\d.]+)\/mo"[\s\S]*?"whiteGloveAmount": ([\d.]+)/gm)];
  assert.ok(shown.length >= 10, `only ${shown.length} tiers parsed`);
  for (const [, tier, diy, glove] of shown) {
    assert.equal(amount(checkout(HANDLERS['Compass modules'], { tier, plan: 'diy' }).sent), Math.round(diy * 100), `${tier} diy`);
    assert.equal(amount(checkout(HANDLERS['Compass modules'], { tier, plan: 'whiteglove' }).sent), glove * 100, `${tier} whiteglove`);
  }
});
