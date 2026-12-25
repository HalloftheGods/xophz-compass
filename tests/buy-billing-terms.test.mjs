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
  define('ABSPATH', '/'); define('WPINC', 'wp-includes');
  function apply_filters($hook, $value) { return $value; }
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
