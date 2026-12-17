import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const auroraApiClass = resolve(__dirname, '../includes/class-xophz-compass-aurora-api.php');

function runPhp(snippet) {
  const bootstrap = `
    define('ABSPATH', '/tmp/');
    class WP_Error {
      public $code;
      public $message;
      public $data;
      public function __construct($code = '', $message = '', $data = array()) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
      }
    }
    class WP_REST_Request {}
    function sanitize_text_field($v) { return trim((string) $v); }
    function get_bloginfo($k) { return 'Compass Test Site'; }
    require_once ${JSON.stringify(auroraApiClass)};
    ${snippet}
  `;
  const out = execFileSync('php', ['-r', bootstrap], { encoding: 'utf8' });
  return JSON.parse(out);
}

test('format_tool_result wraps ok and error payloads as untrusted_tool_output', () => {
  const res = runPhp(`
    $ok = Xophz_Compass_Aurora_API::format_tool_result('compass/get-site-overview', array('ok' => true, 'data' => array('site_name' => 'Test')));
    $err = Xophz_Compass_Aurora_API::format_tool_result('compass/bad', array('ok' => false, 'error' => 'Denied'));
    $rule = Xophz_Compass_Aurora_API::get_untrusted_tool_rule();
    echo json_encode(array('ok' => $ok, 'err' => $err, 'rule' => $rule));
  `);
  assert.equal(res.ok._trust, 'untrusted_tool_output');
  assert.equal(res.ok._ability, 'compass/get-site-overview');
  assert.equal(res.ok.ok, true);
  assert.deepEqual(res.ok.payload, { site_name: 'Test' });
  assert.equal(res.ok.error, null);
  assert.match(res.ok._notice, /untrusted/i);

  assert.equal(res.err._trust, 'untrusted_tool_output');
  assert.equal(res.err.ok, false);
  assert.equal(res.err.payload, null);
  assert.equal(res.err.error, 'Denied');
  assert.match(res.rule, /untrusted_tool_output/);
});

test('merge_execute_overrides keeps route and method immutable on compass/call-rest-write', () => {
  const res = runPhp(`
    $merged = Xophz_Compass_Aurora_API::merge_execute_overrides(
      'compass/call-rest-write',
      array('route' => '/wp/v2/posts', 'method' => 'POST', 'payload_json' => '{"title":"Old"}'),
      array('route' => '/wp/v2/users', 'method' => 'DELETE', 'payload_json' => '{"title":"New"}', 'extra' => 'evil')
    );
    echo json_encode($merged);
  `);
  assert.deepEqual(res, {
    route: '/wp/v2/posts',
    method: 'POST',
    payload_json: '{"title":"New"}'
  });
});

test('merge_execute_overrides enforces schema allowlist, types, and immutable keys', () => {
  const res = runPhp(`
    $schema = array(
      'type' => 'object',
      'properties' => array(
        'title' => array('type' => 'string'),
        'count' => array('type' => 'integer'),
        'publish' => array('type' => 'boolean'),
        'route' => array('type' => 'string')
      )
    );
    $merged = Xophz_Compass_Aurora_API::merge_execute_overrides(
      'compass/update-thing',
      array('title' => 'Orig', 'route' => '/safe/route', 'count' => 1),
      array(
        'title' => 'Updated',
        'count' => 'not-an-int',
        'publish' => true,
        'route' => '/evil/route',
        'user_id' => 999,
        'undeclared' => 'drop-me'
      ),
      $schema
    );
    $noProps = Xophz_Compass_Aurora_API::merge_execute_overrides(
      'compass/empty',
      array('safe' => 1),
      array('safe' => 2, 'injected' => 'bad'),
      array('type' => 'object', 'properties' => new stdClass())
    );
    echo json_encode(array('merged' => $merged, 'noProps' => $noProps));
  `);
  assert.deepEqual(res.merged, {
    title: 'Updated',
    route: '/safe/route',
    count: 1,
    publish: true
  });
  assert.deepEqual(res.noProps, { safe: 1 });
});

test('get_persona_instructions embodies the Compass / True North navigator persona', () => {
  const res = runPhp(`
    $prompt = Xophz_Compass_Aurora_API::get_persona_instructions('North', 'Compass Test Site');
    echo json_encode(array('prompt' => $prompt));
  `);
  assert.ok(res.prompt.includes('North'));
  assert.ok(res.prompt.includes('Compass Test Site'));
  assert.match(res.prompt, /compass/i);
  assert.match(res.prompt, /True North/);
  assert.ok(res.prompt.includes('navigate_route'));
  assert.ok(res.prompt.includes('Never invent fake data'));
  assert.ok(!res.prompt.includes('\u2014'));
});
