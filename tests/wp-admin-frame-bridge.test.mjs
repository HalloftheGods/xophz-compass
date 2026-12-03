import test from "node:test";
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { resolve, dirname } from "node:path";
import { fileURLToPath } from "node:url";

const __dirname = dirname(fileURLToPath(import.meta.url));
const adminClassPath = resolve(__dirname, "../admin/class-xophz-compass-admin.php");

function loadBridgeScript() {
  const phpCode = `
    define('ABSPATH', '/tmp/');
    require_once ${JSON.stringify(adminClassPath)};
    echo Xophz_Compass_Admin::get_wp_admin_frame_bridge_script();
  `;
  return execFileSync("php", ["-r", phpCode], { encoding: "utf8" });
}

test("wp-admin frame bridge script includes expected same-origin handshake protocol", () => {
  const script = loadBridgeScript();
  assert.ok(script.includes('id="compass-wp-admin-frame-bridge"'));
  assert.ok(script.includes("compass:wp-admin-frame"));
  assert.ok(script.includes("window.location.origin"));
  assert.ok(script.includes("beforeunload"));
  assert.ok(script.includes("DOMContentLoaded"));
  assert.ok(script.includes('"ping"'));
  assert.ok(script.includes('"history"'));
  assert.ok(script.includes('"reload"'));
});

test("wp-admin frame bridge never uses wildcard targetOrigin in postMessage", () => {
  const script = loadBridgeScript();
  assert.equal(/postMessage\([^,]+,\s*['"]\*['"]/.test(script), false);
});
