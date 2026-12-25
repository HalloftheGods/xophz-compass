/**
 * /buy/{module}/{tier}: the free trial comes from the module registry, never from the
 * visitor's query string (#8137). Runs the real resolver on the host PHP with WordPress stubs.
 *
 *   node --test wp-content/plugins/xophz-compass/tests/buy-billing-terms.test.mjs
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const INCLUDES = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../includes');

const SCRIPT = `
  error_reporting(E_ALL & ~E_DEPRECATED);
  define('ABSPATH', '/'); define('WPINC', 'wp-includes'); define('WP_CONTENT_DIR', '/nonexistent');
  function apply_filters($hook, $value) { return $value; }
  class WP_Error { public $error; public $status; function __construct($c, $m = '', $d = []) { $this->error = $c; $this->status = $d['status'] ?? null; } }
  function esc_html($v) { return htmlspecialchars((string) $v); } function esc_attr($v) { return esc_html($v); } function esc_url($v) { return esc_html($v); }
  function home_url($p = '') { return 'https://example.com' . $p; }
  function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
  function sanitize_key($v) { return preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string) $v)); }
  require '${INCLUDES}/class-xophz-compass-modules-api.php';
  require '${INCLUDES}/class-xophz-compass.php';
  [$segments, $query] = json_decode(stream_get_contents(STDIN), true);
  $compass = (new ReflectionClass('Xophz_Compass'))->newInstanceWithoutConstructor();
  echo '@@' . json_encode($compass->resolve_compass_buy_request(null, $segments, $query));`;

function resolve(route, query = {}) {
  const run = spawnSync('php', ['-r', SCRIPT], { encoding: 'utf8', input: JSON.stringify([route.split('/'), query]) });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout.split('@@').pop());
}

test('a visitor cannot lengthen the Card Vault trial', () => {
  const plan = resolve('card-vault/single-annual', { trial_days: '700' });
  assert.equal(plan.trial_days, 3);
  assert.equal(plan.metadata.trial_days, 3);
});

test('a visitor cannot add a trial to a module sold without one', () => {
  assert.equal(resolve('xophz-magic-hat/personal', { trial_days: '700' }).trial_days, 0);
});

test('the advertised Card Vault trials need no query parameter', () => {
  assert.equal(resolve('card-vault/single-annual').trial_days, 3);
  assert.equal(resolve('card-vault/team-annual').trial_days, 7);
});

test('a lifetime purchase has no trial or interval', () => {
  const plan = resolve('card-vault/team-lifetime', { trial_days: '700', interval: 'year' });
  assert.deepEqual([plan.mode, plan.trial_days, plan.interval], ['payment', 0, '']);
});

test('the interval follows the plan, not the query', () => {
  assert.equal(resolve('card-vault/node-monthly', { interval: 'year' }).interval, 'month');
});

test('the resolver leaves Stripe test mode to Bazaar, which checks who is asking (#8148)', () => {
  const plan = resolve('card-vault/team-annual', { test: '1', return_url: 'http://localhost:3000/' });
  assert.equal('force_test' in plan, false);
  assert.equal(plan.metadata.env, 'production');
});

const REFUSED = { error: 'plan_not_sold', status: 404 };

for (const [route, query] of [
  ['card-vault/team', { billing: 'foo' }],
  ['card-vault/node', { billing: 'foo' }],
  ['card-vault/team', { billing: 'sites' }],
  ['card-vault/team', { billing: 'trial_days' }],
  ['card-vault/team-monthly', {}],
  ['card-vault/node-lifetime', {}],
  ['card-vault/personal', { tier: 'foo' }],
  ['xophz-magic-hat/personal', { billing: 'monthly' }],
]) {
  test(`${route} ${JSON.stringify(query)} is not sold (#8149)`, () => {
    assert.deepEqual(resolve(route, query), REFUSED);
  });
}

test('every plan that is sold keeps its price (#8149)', () => {
  const sold = {
    'card-vault/single-annual': [99, 'year'],
    'card-vault/single-lifetime': [249, ''],
    'card-vault/team-annual': [249, 'year'],
    'card-vault/team-lifetime': [599, ''],
    'card-vault/node-monthly': [99, 'month'],
    'card-vault/turnkey-monthly': [99, 'month'],
    'card-vault/turnkey-annual': [999, 'year'],
    'card-vault/annual': [99, 'year'],
  };
  for (const [route, terms] of Object.entries(sold)) {
    const plan = resolve(route);
    assert.deepEqual([plan.price, plan.interval], terms, route);
  }
});

test('a module without its own price table sells annual and lifetime (#8149)', () => {
  assert.equal(resolve('xophz-compass-diego-lawfirm/business/annual').interval, 'year');
  assert.equal(resolve('xophz-compass-diego-lawfirm/business/lifetime').mode, 'payment');
  assert.deepEqual(resolve('xophz-compass-diego-lawfirm/business/monthly'), REFUSED);
});

test('the tier picker marks a plan that is not sold instead of pricing it (#8149)', () => {
  const run = spawnSync('php', ['-r', SCRIPT], { encoding: 'utf8', input: JSON.stringify([['card-vault'], {}]) });
  assert.equal(run.status, 0, run.stderr);
  const lifetime = run.stdout.match(/lifetime: \{\s*personal: (\S+),\s*business: (\S+),\s*agency: +(\S+),/);
  assert.deepEqual(lifetime?.slice(1), ['249', '599', 'null']);
  assert.doesNotMatch(run.stdout, /Warning|Notice/);
});
