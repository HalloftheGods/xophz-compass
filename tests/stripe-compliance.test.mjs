import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../..');
const STRIPE_COMPLIANCE = path.join(ROOT_DIR, 'wp-content/plugins/xophz-compass/includes/core/class-compass-stripe-compliance.php');

function runPhp(code) {
  const bootstrap = `
    define('ABSPATH', '/');
    function home_url($p = '') { return 'https://example.com' . $p; }
    require '${STRIPE_COMPLIANCE}';
    ${code}
  `;
  const run = spawnSync('php', ['-r', bootstrap], { encoding: 'utf8' });
  assert.equal(run.status, 0, run.stderr || run.stdout);
  return JSON.parse(run.stdout);
}

test('subscription disclosures include upfront setup fee, recurring terms, and cancel info', () => {
  const res = runPhp(`
    $fields = Xophz_Compass_Stripe_Compliance::build_disclosure_fields([
      'mode' => 'subscription',
      'amount' => 299,
      'interval' => 'month',
      'setup_fee' => 749,
      'tos_url_configured' => false,
    ]);
    echo json_encode($fields);
  `);
  assert.match(res.custom_text.submit.message, /\$1,048\.00 today/);
  assert.match(res.custom_text.submit.message, /\$749\.00 one-time setup fee/);
  assert.match(res.custom_text.submit.message, /\$299\.00 per month/);
  assert.match(res.custom_text.submit.message, /Cancel any time via Billing Portal/);
  assert.match(res.custom_text.after_submit.message, /Cancel any time/);
  assert.equal(res.consent_collection, null);
});

test('one-time disclosures include non-recurring note and gated consent_collection when enabled', () => {
  const res = runPhp(`
    $fields = Xophz_Compass_Stripe_Compliance::build_disclosure_fields([
      'mode' => 'payment',
      'amount' => 149.98,
      'tos_url_configured' => true,
    ]);
    echo json_encode($fields);
  `);
  assert.match(res.custom_text.submit.message, /\$149\.98 one-time payment\. No recurring charges\./);
  assert.equal(res.custom_text.after_submit, undefined);
  assert.deepEqual(res.consent_collection, { terms_of_service: 'required' });
});

test('apply_to_flat_body and apply_to_nested_body map custom_text and consent_collection keys', () => {
  const res = runPhp(`
    $flat = Xophz_Compass_Stripe_Compliance::apply_to_flat_body(['mode' => 'subscription'], [
      'mode' => 'subscription',
      'amount' => 49,
      'interval' => 'yearly',
      'tos_url_configured' => true,
    ]);
    $nested = Xophz_Compass_Stripe_Compliance::apply_to_nested_body(['mode' => 'subscription'], [
      'mode' => 'subscription',
      'amount' => 49,
      'interval' => 'yearly',
      'tos_url_configured' => true,
    ]);
    echo json_encode(['flat' => $flat, 'nested' => $nested]);
  `);
  assert.match(res.flat['custom_text[submit][message]'], /\$49\.00 per year/);
  assert.ok(res.flat['custom_text[after_submit][message]']);
  assert.equal(res.flat['consent_collection[terms_of_service]'], 'required');
  assert.match(res.nested.custom_text.submit.message, /\$49\.00 per year/);
  assert.deepEqual(res.nested.consent_collection, { terms_of_service: 'required' });
});
