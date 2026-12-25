# Changelog

All notable changes to this project will be documented in this file.

## [2026-12-25]

### Fixed
- **WhiteGLOVE checkout charges the advertised $749 setup fee (#8138)**: `POST /xophz/v1/stripe/checkout` (YouMeOS) and `Xophz_Compass_Stripe_API::create_checkout_session()` sent only the monthly plan to Stripe. Both now append `Xophz_Compass_Checkout_Catalog::setup_fee_line_items()`, a one-time line item, and the text above the pay button states the total due today. DIY plans and products sold by title have no fee. Event Horizon and Phone already charged it. Tests: `tests/checkout-catalog.test.mjs`.

## [2026-12-24]

### Security
- **`/buy/{module}` sells only listed plans (#8149)**: an unknown `billing` fell back to $79 a year (or $169 for life) on any tier, and a field name such as `billing=sites` was read as the price. `Xophz_Compass_Modules_API::get_plugin_pricing()` now returns null for a tier and cycle the module does not sell, and the buyer gets a 404 `plan_not_sold`. The tier picker shows "Not offered" for these, for example the Card Vault Agency lifetime plan it listed at $169, and `GET /xophz/v1/modules` returns a null price. Tests: `tests/buy-billing-terms.test.mjs`.
- **Public Stripe checkout ignores visitor prices (#8136)**: `POST /xophz/v1/stripe/checkout` used the `price` in the request, so any plan could be bought for any amount. `Xophz_Compass_Checkout_Catalog` (`includes/core/class-compass-checkout-catalog.php`) now decides price, name, setup fee and renewal. Unknown products get a 400 `unknown_product`. Event Horizon and Phone use the same class.
- **`/buy/{module}` no longer decides Stripe test mode (#8148)**: the resolver and the tier picker page leave it to Bazaar, which allows it for administrators and local installs only.
- **`/buy/{module}` ignores `trial_days` in the query string (#8137)**: `?trial_days=700` could give any module subscription a long free trial. `resolve_compass_buy_request()` now takes the trial only from the module registry. Tests: `tests/buy-billing-terms.test.mjs`.

### Fixed
- **Billing terms are no longer guessed from the title or price (#8136)**: DIY hosting under $99 now renews monthly instead of charging once. The $149.98 and $399.98 UI kits and the $97 Chemical X lifetime license are now one-time, as advertised, instead of monthly. Tests: `tests/checkout-catalog.test.mjs`.

## [2026-12-20]

### Fixed
- Deleted default forum boards no longer come back (#8070): `Xophz_Compass_Cafeteria_CPT::seed_default_boards()` ran on every `init` and re-inserted any missing default. It now seeds once per site (option `cafeteria_boards_seeded`, shared with `xophz-compass-bulletin-board`), and a site that already has boards is marked as seeded without inserting anything.

## [2026-12-15]

### Added
- Preload Compass Plugins in Admin Bootstrap: Added `Xophz_Compass_Admin::get_compass_plugins_data()` and `Xophz_Compass_Admin::get_stored_plugin_order()` in `admin/class-xophz-compass-admin.php`, injecting `'plugins'` and `'pluginOrder'` into `window.xophzCompassSettings` during `enqueue_scripts()` so the Compass plugins bottom sheet renders immediately without an initial AJAX skeleton delay.

## [2026-12-10]

### Added
- Native WordPress MCP OAuth 2.1 Gateway (#7973): Added `Xophz_Compass_MCP_OAuth`, `Xophz_Compass_MCP_OAuth_Clients`, `Xophz_Compass_MCP_OAuth_Store`, `Xophz_Compass_MCP_Consent_View`, `Xophz_Compass_MCP_Guard`, and `Xophz_Compass_MCP_Admin_API` in `includes/mcp/` implementing RFC 9728 Protected Resource Metadata, RFC 8414 Authorization Server Metadata, RFC 7591 Dynamic Client Registration, PKCE S256 consent screen (`/compass-mcp-oauth/authorize`), single-use auth codes, SHA-256 hashed Bearer/refresh tokens with rotation and revocation (`/xophz-compass/v1/mcp/oauth/{register,token,revoke}`), `mcp_adapter_pre_tool_call` scope (`mcp:read`, `mcp:write`, `mcp:network`) and Read-Only Safe Mode enforcement, plus Admin REST endpoints (`/xophz-compass/v1/mcp/{status,settings,sessions/revoke}`).
- Standalone Node + PHP unit tests for the MCP OAuth stack in `tests/mcp-oauth.test.mjs`.

## [2026-12-02]

### Added
- WP Admin Frame Bridge (#7940): Added `Xophz_Compass_Admin::output_wp_admin_frame_bridge()` in `admin/class-xophz-compass-admin.php` emitting the `compass:wp-admin-frame` same-origin `postMessage` handshake (`ready`, `navigating`, `ping`, `history`, `reload`) for embedded `wp-admin-frame` iframes.
- Server-Verified License API (#7941): Added `Xophz_Compass_License_API` (`includes/class-xophz-compass-license-api.php`) exposing authenticated `GET /xophz-compass/v1/license/status` and rate-limited `POST /xophz-compass/v1/license/verify` with tier/status allowlists, key masking, and HMAC payload signing; updated `Xophz_Compass_Admin::getCurrentUser()` to emit signed/masked server payloads.

## [2026-12-01]

### Added
- MCP Access: `Xophz_Compass_MCP_Bridge` mirrors every executable Compass ability (core, REST bridge, `compass_abilities_registry`) into the native WordPress Abilities API under the `compass` category, so the MCP Adapter serves them to AI clients. Read and write abilities are both exposed; writes carry `destructive` annotations and keep the same permission checks as North. Hide any ability from the MCP Access screen, or in code with the `compass_mcp_expose_ability` filter.

## [2026-11-22]

### Added
- Bazaar POS PWA Manifest: Added dedicated `/wp-json/xophz-compass/v1/pos-manifest` endpoint and `?app=pos` support.
- Scoped Cashier Role Gateway: Allowed users with `bazaar_sell` capability to access `admin.php?page=xophz-compass` so cashiers can access the POS without requiring `manage_options`.

## [2026-11-18]

### Fixed
- Fixed Setup Wizard repeatedly launching on root route navigation by persisting onboarding completion state to WordPress database options (`wp_options`).
- Automatically detect established WordPress installations (`fresh_site !== '1'`) so existing setups are not prompted with the onboarding wizard.
- Ensured "Skip Setup & Launch" and the final launch step synchronize completion state to both server options and `safeStorage`.

### Fixed
- Fixed ReferenceError urlParams scope issue in mount-app preventing application initialization.

### Added
- Bazaar Quick Add Scanner PWA Manifest: Added dedicated `/wp-json/xophz-compass/v1/scanner-manifest` endpoint and `?app=scanner` support.
- Custom Bazaar Scanner Icons: Added 192px and 512px maskable icon assets (`bazaar-scanner-icon.svg`, `bazaar-scanner-icon-192.png`, `bazaar-scanner-icon-512.png`).
- Direct Launcher Routing: Automatically launches directly into the Quick Add scanner view (`#/bazaar/quick-add`).
- Added Quick Add Scanner shortcut to main Compass manifest.

## [2026-11-16]

### Added
- Added vanity login and launch route for `/my-compass` (and `/compass`):
  - Automatically redirects unauthenticated visitors to `/wp-login.php` with `redirect_to` pre-populated to the Compass dashboard (`/wp-admin/admin.php?page=xophz-compass`).
  - Automatically redirects authenticated users directly into the Compass dashboard.
  - Implemented via `template_redirect` hook in `Xophz_Compass_Public` and registered in `class-xophz-compass.php`.

## [2026-11-07]

### Changed
- PWA Official Branding & Theme Color: Replaced fallback icons with the official Compass logo (`icon.png` 512x512 and `icon.svg` vector). Updated manifest and apple-touch-icon theme colors to `#1a1e22` to seamlessly match the Compass admin radial gradient background (#7336).

## [2026-11-06]

### Added
- PWA Manifest & Service Worker Endpoints: Added dynamic Web App Manifest endpoint at `xophz-compass/v1/admin-manifest` and service worker endpoint at `xophz-compass/v1/admin-sw` with `Service-Worker-Allowed: /wp-admin/` header.
- Early Browser Install Capture: Added head script in `class-xophz-compass-admin.php` intercepting `beforeinstallprompt` to preserve the event for Vue PWA prompt components (#7321).

## [2026-10-29]

### Security
- The `activate_plugin` and `deactivate_plugin` admin-ajax actions now require `activate_plugins` and a valid nonce. Before this, any logged-in user, Subscribers included, could activate or deactivate plugins, and a malicious page could do it through a visiting admin's browser. The `plugin` parameter must name an installed `<slug>/<slug>.php`, so it can no longer carry a path (#6778).
- New `Xophz_Compass_Security::enforce_spa_ajax( ...$capabilities )` guards admin-ajax handlers called by the SPA. It requires any one of the given capabilities and verifies the `wp_rest` nonce the SPA's shared client already sends as `X-WP-Nonce` (or a `_wpnonce` parameter). A bad nonce answers `403` with top-level code `rest_cookie_invalid_nonce`, which the SPA already treats as a stale nonce to refresh and retry. Pixie Dust, Enchiridion, Lit Lamp and Bazaar use it for their flagged handlers (#6778).

## [2026-10-10]

### Security
- Pinata credentials no longer ship in `admin/dist`. A bare `import.meta.env` read in the shared logger (`src/core/sys-logger.ts`) made Vite inline every `VITE_*` value, including the Pinata API key, secret and JWT, into the admin bundle, and `useWeb3Gateways` read `VITE_PINATA_JWT` to call Pinata from the browser. The bundle is rebuilt without them and the root build now fails on any secret-named env value in its output (`scripts/vite-secret-guard.js`). The old values remain in this repository's git history: rotate them at Pinata.
- The `/xophz/v1/connectors` routes (read and write) and `POST /xophz/v1/site-settings` now require `manage_options`. The connectors list returns `configured` and a masked `hint` (last four characters) instead of stored values, and a blank write keeps the stored key (#5938).
- `POST /xophz/v1/gemini/generate` sends the Gemini key in the `x-goog-api-key` header instead of `?key=` in the URL, so the key no longer lands in provider, proxy or HTTP debug logs. The caller-supplied model name is cut to model-id characters before it becomes part of the URL path (#5978, M1).
- The VAPID private key never leaves the server. `Xophz_Compass_Push_API::generate_vapid_keys()` returns only `publicKey` (it used to return `privateKey` too) and `POST /xophz-compass/v1/push/generate-keys` returns only the public key. The pair is read and written through the `compass_vapid_public_key`, `compass_vapid_private_key` and `compass_vapid_subject` connectors, which now declare `COMPASS_VAPID_PUBLIC_KEY`, `COMPASS_VAPID_PRIVATE_KEY` and `COMPASS_VAPID_SUBJECT` as constant and env names (the constants the class read by hand before). When an env var or constant sets the private key, generate-keys answers `409 vapid_keys_pinned` instead of writing a pair that would never be used, and the public-key route only auto-generates when neither key is set (#5978, M5).
- `test-rest.php` at the plugin root booted WordPress and removed Bomb Bag from `active_plugins` for anyone who requested its URL. It now answers 404 and exits unless it runs from the PHP CLI. It is kept until the owner approves deleting it (#5978, M10).
- `GET /xophz/v1/site-settings` stays public but returns `admin_email`, `users_can_register` and `default_role` only to users with `manage_options`. Anonymous callers and other roles get the site identity, language, timezone and date/time formats only. The admin onboarding flow, the route's only reader, is unaffected (#5978).
- `POST /xophz/v1/connectors` writes only the setting names that registered connectors declare. Any other option name (for example `default_role` or `admin_email`) answers `400 xophz_connector_unknown_setting` with the rejected names, and nothing in that request is written (#5978).
- One credential resolver. Every credential the core plugin reads (Gemini, Stripe, Twilio, VAPID, the GitHub token, Explee, the wizard key and the gateway key) now goes through `Xophz_Compass_Connector_Key::get()`: the connector's declared env var, then constant, then option. The hand-rolled option, constant, `getenv()` and `$_ENV` tiers in `Xophz_Compass_HTTP`, the Gemini proxy, the Stripe proxy, the modules API, the Twilio sender, the API Gateway, branding and the connectors list are gone. To keep every source that was in use, `google_gemini_api_key` now declares `GEMINI_API_KEY`, `stripe_secret_key` declares `STRIPE_SECRET_KEY` and `compass_wizard_key` declares `COMPASS_WIZARD_KEY`, and the gateway's `X-Compass-Gateway-Key` secret is the new `compass_gateway_token` connector (same option, `compass_gateway_token`, plus `COMPASS_GATEWAY_TOKEN`). `Xophz_Compass_HTTP::resolve_api_key()` keeps its signature but ignores `$fallback_options` and `$env_var_name`. The connectors list reports `configured` from the same resolver, so a key set by an environment variable shows as configured (#5978, M11).
- Module install reads the GitHub token from the `github_token` connector (registered by Hookshot and Bug-Catching Net) instead of the `GITHUB_TOKEN`/`GITHUB_PA_TOKEN` constants and the encrypted Bug-Catching Net option, and attaches it only to `github.com` and its subdomains by exact host match (a substring test also matched hosts such as `github.com.example.net`) (#5969, #5978).
- API Gateway providers name their credential with `auth_connector` (Explee: `explee_api_key`). A provider added through `compass_gateway_providers` with only `auth_option` is resolved through the registered connector that declares that option; any other option name is not read (#5978).
- `Xophz_Compass_Credential_Migration` (`includes/core/class-compass-credential-migration.php`, on `init` after core's connector init) moves credentials out of option names the plugin no longer reads: `ai_google_api_key`, `compass_gemini_api_key`, `xophz_gemini_api_key` and `gemini_api_key` into `google_gemini_api_key`; `compass_anthropic_api_key` into `anthropic`; `xophz_compass_stripe_secret_key` and `stripe_secret_key` into `stripe_secret_key`; `discord_client_id`, `discord_client_secret`, `google_client_id` and `google_client_secret` into the matching Discord and Google OAuth connectors. The first non-empty retired value fills the connector's option only when that option is empty. A retired option is deleted only when it is empty or equal to the connector value; a differing value stays for the owner to review. Finished connector ids are kept in `xophz_compass_legacy_credentials_migrated` (#5978, M11).

### Fixed
- Fresh Mints is approved for the `google`, `openai` and `anthropic` AI connectors, so the AI plugin no longer refuses its Gemini calls with `wpai_connector_not_approved` (#5950).
- Discord login works again on sites that hold the Discord credentials only in environment variables. Event Horizon reads them only through connectors since #5954, and the `discord_client_id`, `discord_client_secret`, `google_oauth_client_id` and `google_oauth_client_secret` connectors declared no constant or env names. They now declare `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` for both (#5978).
- AI connector approvals now also cover Super Nerd Bros Dodo Air, Card Vault, Yellow Links, Alphabet Soup and the Magic Hat theme (the AI plugin keys a theme by its directory slug, `xophz-magic-hat`). The Thoth Reader entry uses the plugin's real basename, `xophz-thoth-reader-wp/xophz-thoth-reader.php` (#5978).

### Added
- `POST /xophz/v1/passport/pin` (`includes/class-xophz-compass-passport-pin-api.php`): pins a validated `GlobalPlayerProfile` to IPFS through Pinata from the server and returns `{ cid }`. The JWT is read through the `pinata_jwt` connector; with none set the route answers `503 compass_pinata_not_configured`. Logged-in users, 10 pins per hour each.
- `Xophz_Compass_Connector_Key::get( $connector_id )` (`includes/core/class-compass-connector-key.php`, autoloaded): reads a connector credential with WordPress core's precedence (env var, then constant, then option) using the names the connector declares.
- The `pinata_jwt` connector declares `PINATA_JWT` as its constant and environment variable names.

## [2026-09-21]

### Added
- Magic Hat Circadian Rhythm Tokens: Refactored `[compass_catalog]`, `[compass_suite]`, and `[compass_plugins]` shortcode styling to dynamically bind to Magic Hat 24-hour circadian theme tokens (`--mh-color-card`, `--mh-color-border-muted`, `--mh-color-text-main`, `--mh-color-brand-base`, `--mh-radius-*`, `--mh-glass-blur-*`), replacing hardcoded light-mode colors.
- Dynamic Catalog REST Endpoint: Added `GET /wp-json/xophz-compass/v1/catalog` to provide real-time discovery of catalog plugins, module registry metadata, version status, and local asset icon URLs.
- Client-Side Live Sync: Added background hydration to the catalog script to synchronize cards with active plugin states and versions without page refreshes.

### Changed
- Checkout Routing: Updated catalog and modal buy buttons to route fulfillment to sovereign `https://mycompassconsulting.com/buy/my-compass/{key}` Bedrock checkout takeover links, normalizing plugin keys to match module registry keys.
- Local Icon Resolution: Enhanced logo resolution to prioritize local plugin SVG and PNG icons before remote fallbacks.

## [2026-09-18]

### Added
- Showcase & Online Portal Links: Added `showcase_url`, `showcase_label`, and `saas_offer` metadata to `Xophz_Compass_Modules_API::get_module_registry()` for 9 core modules (`xophz-nook-phone`, `xophz-compass-xp`, `xophz-kitchen-synk`, `xophz-compass-glowitheflow`, `xophz-compass-yellow-links`, `xophz-compass-fresh-mints`, `xophz-compass-phone`, `xophz-compass-event-horizon`, and `xophz-compass-midnight-nerd`).
- Plugin URI Fallback: Enhanced `get_modules()` to fallback to installed plugin `PluginURI` header when `showcase_url` is unconfigured.

### Changed
- Plugin Description: Updated plugin description in `xophz-compass.php` and `composer.json` to highlight navigating both site depths and the dungeons and dark corners of the unknown realm of the internet.

## [2026-09-13]

### Added
- Dev Proxy Multi-Base & PWA Asset Serving: Enhanced `Xophz_Compass_Dev_Proxy` to intercept and serve `sw.js` with `Service-Worker-Allowed: /` header, web app manifests (`manifest.webmanifest`, `manifest.json`), and static assets (`icons/`, `favicon.*`) directly from candidate directories or Vite proxy with proper MIME types.
- Homepage Deployment Routing: Added support for `xophz_compass_{slug}_load_mode === 'homepage'` in rewrite rules and template redirect interception, dynamically handling root `/`, `/sw.js`, and `/manifest.webmanifest`.
- Universal Companion Plugins REST API: Implemented `Xophz_Compass_Plugins_Manager_REST` under `compass/v1/plugins` extending `Xophz_Compass_REST_Controller` to discover, inspect, toggle, and configure all companion plugins via REST.
- Universal Plugin Registration: Added `compass_registered_plugins` filter and automatic `rest_api_init` routing to `Xophz_Compass_Plugin_Base` allowing all child plugins to be managed programmatically by external tools and AI agents.
- Central Abilities Catalog: Added `GET /compass/v1/plugins/abilities` exposing the aggregate `compass_abilities_registry` for AI agent self-discovery.

## [2026-09-12]

### Added
- Card Vault Tier Pricing Matrix: Configured Option C explicit pricing in `Xophz_Compass_Modules_API::get_module_registry()` for `xophz-compass-card-vault` (Personal: $99/yr or $249 Lifetime; Business: $249/yr or $599 Lifetime; Agency: $499/yr or $999 Lifetime).
- Compound Tier Route Resolution: Enhanced `resolve_compass_buy_request()` in `class-xophz-compass.php` to normalize single and team aliases as well as compound slug formats (`single-annual`, `team-annual`, `single-lifetime`, `team-lifetime`).

## [2026-09-10]

### Added
- Tiered Lifetime Discounts: Configured tiered lifetime deal discounts (Personal: 20% off, Business: 26% off, Agency: 30% off) modeled after OnePage Express pricing dynamics.
- Special Offer & Strikethrough Pricing: Added strikethrough original valuation pricing (`original-price`) and dynamic "Special Offer - X% OFF" badges (`price-offer-tag`) on checkout takeover cards.

### Changed
- Active Lifetime Pill Contrast: Updated `.switch-btn.active .lifetime-pill` to use solid black styling (`#05070a`) with cyan text (`#62c9ff`) to ensure high contrast against the active cyan toggle button.

## [2026-09-09]

### Added
- Ecosystem Module Registry Expansion: Registered 9 missing plugins in `Xophz_Compass_Modules_API::get_module_registry()` (`xophz-compass`, `card-vault`, `diego-lawfirm`, `glowitheflow`, `produce`, `yellow-links`, `kitchen-synk`, `thoth-reader-wp`, `bulletin-board`).
- Bedrock Checkout Takeover: Implemented `checkout-takeover-template.php` featuring smoky canvas wave physics, Annual vs Lifetime toggle, and 3-tier license selector when navigating to `/buy/my-compass/{slug}` without tier parameters.
- Enriched Modules REST API: Enhanced `GET /xophz/v1/modules` with live pricing matrix, market equivalent valuations, and repository metadata.
- Magic Hat Theme Registration: Registered Magic Hat in `Xophz_Compass_Modules_API::get_module_registry()` with 1/5/Unlimited and Annual/Lifetime pricing tiers.
- Pricing & Module Helpers: Added `find_module()` and `get_plugin_pricing()` to dynamically resolve module metadata and calculate tier pricing with Bedrock valuation fallbacks.
- License Verification API: Added `GET /xophz/v1/license/verify` to exchange Stripe checkout session IDs for client license keys.
- Return URL Security: Added `is_allowed_redirect_url()` and `get_allowed_redirect_hosts()` to `Xophz_Compass_Security` with ecosystem domain whitelisting.

### Changed
- Dynamic Buy Resolver: Connected `resolve_compass_buy_request()` to the `xophz_resolve_buy_request` filter in `class-xophz-compass.php` supporting `/buy/my-compass/{slug}` and `/buy/{slug}`, with automatic Bedrock takeover interception and test mode propagation.

## [2026-09-04]

### Fixed
- Menu Duplication: Added deduplication checks in `Xophz_Compass::add_submenu()` and `Xophz_Compass_Admin::sort_xophz_submenu_alphabetically()` to prevent child plugins and hooks from registering duplicate entries in the WordPress admin menu.

## [2026-05-01]

### Added
- Forminator Autofill System: Implemented `Xophz_Compass_Forminator_Autofill` to automatically retrieve a user's most recent submission and inject its historical data into a new Forminator form instance.
- Visual Notification: Added a glassmorphic/neon UI notification to inform users when a form has been automatically populated from previous data.

### Changed
- Registered `class-xophz-compass-forminator-autofill.php` within the core plugin loader logic (`class-xophz-compass.php`).
