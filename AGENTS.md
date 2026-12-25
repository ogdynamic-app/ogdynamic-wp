# AGENTS.md

## Quick Start

**This is a WordPress plugin** that connects to the ogdynamic SaaS for dynamic Open Graph image generation.

### Build & Run

- **PHP linting**: `composer lint:php`
- **PHP fix**: `composer fix:php`
- **Frontend dev mode**: `pnpm dev` (runs on `http://127.0.0.1:5173`)
- **Frontend build**: `pnpm build` (admin app + block editor bundle; block only: `pnpm build:block`, watch: `pnpm dev:block`)
- **Type check**: `pnpm typecheck`

### Development Flags

- Enable dev mode: `define( 'OGDYNAMIC_DEV', true );`
- Custom dev server: `define( 'OGDYNAMIC_DEV_SERVER', 'http://custom:5173' );`

## Architecture

### Entry Points

- **Plugin bootstrap**: `ogdynamic.php`
- **Singleton coordinator**: `includes/OGDynamic.php`
- **Admin UI**: `src/admin/main.ts` → Vue 3 app
- **REST API**: `ogdynamic/v1/*` routes in `includes/RestController.php`

### Key Components

| Component | Location | Purpose |
|-----------|----------|---------|
| `OAuth` | `includes/OAuth.php` | OAuth 2.0 with PKCE flow |
| `Template` | `includes/Template.php` | Post type → template mapping |
| `ImageGenerator` | `includes/ImageGenerator.php` | Dynamic image URL construction |
| `MetaTags` | `includes/MetaTags.php` | Output OG/Twitter meta tags |
| `Admin` | `includes/Admin.php` | Admin page & asset loading |
| `Block` | `includes/Block.php` | Registers/renders the `ogdynamic/canvas-image` block |
| `BlockController` | `includes/Controllers/BlockController.php` | Block REST endpoints (canvas proxy, generate & save) |
| `CartBanners` | `includes/CartBanners.php` | Cart banner model, CDN URL/markup builders, `[ogdynamic_cart_banner]` shortcode |
| `CartBannerSources` | `includes/Integrations/CartBannerSources.php` | Shared "abandoned cart data" source catalog + core (site) resolver |
| `SendContext` | `includes/Integrations/SendContext.php` | Normalized per-recipient send data (DTO) — integrations extract, resolution/formatting is centralized |
| `IntegrationManager` | `includes/Integrations/IntegrationManager.php` | Email-plugin integration registry (boots integrations, merges source declarations, dispatches send-time resolution) |
| `FunnelKitIntegration` | `includes/Integrations/FunnelKitIntegration.php` | Registers one FunnelKit merge tag per banner |
| `CartBountyIntegration` | `includes/Integrations/CartBountyIntegration.php` | Renders the banner assigned to each CartBounty recovery email at its chosen position |
| `WcapIntegration` | `includes/Integrations/WcapIntegration.php` | Renders the banner assigned to Abandoned Cart Lite (Tyche) around its emails' cart-contents block |
| `CartBannersController` | `includes/Controllers/CartBannersController.php` | Cart banner CRUD REST endpoints |
| `FeatureFlags` | `includes/FeatureFlags.php` | Usage-bitmask gate — unused features register no hooks and run no option queries (see "Performance gating") |

### Performance Gating (FeatureFlags)

Customer-facing requests must only execute what the customer actually uses — unused features register **no hooks at all**, not merely cheap ones. `FeatureFlags` mirrors "which features does this site use" into one **autoloaded** option (`ogdy_unused_features` — the plugin's *only* autoloaded option, so reading the mask never queries):

- **Inverted bitmask**: the int stores the bits **confirmed unused** (bit set = gated). This makes every unknown state fail open — a missing mask (legacy install, hand-deleted, garbage value → `(int)` cast gives 0), and a bit the stored mask predates (feature added by a plugin update before the next admin refresh) both mean "enabled". Gating requires positive proof.
- **Bits**: `OG_MAPPINGS = 1` (any `ogdy_mapping_*` row), `CART_BANNERS = 2` (any `ogdy_cart_banner_*` row), `CARTBOUNTY = 4` (a banner carries a `cartbounty` assignment), `OG_DEFAULT = 8` (a `ogdy_mapping_default` row exists — gates ImageGenerator's default-mapping fallback, so unmapped content types on sites without a default cost one query, not two), `WCAP = 16` (a banner carries a `wcap` assignment). Future integrations append bits (recompute truth per integration — never store what you can't recompute).
- **Refresh (admin-side only)**: when the plugin's own admin page loads (`load-toplevel_page_ogdynamic`, wired in `Admin::add_menu()` from the hook `add_menu_page()` returns — NOT every admin request), the model mutations (`Template::update_mapping()/delete_mapping()`/design-prune — which also refresh the OG_DEFAULT bit when the mutated type is `default` — and `CartBanners::save()/delete()`), and `register_activation_hook`. Frontend, cron, email sends, and other plugins' admin pages only ever read the mask. `refresh_all()` costs exactly 3 queries — a `LIMIT 1` mapping probe, the default-mapping read, and ONE banner scan (`CartBanners::scan_all()`, unguarded and unmemoized so it always reads truth) that both settles the banners bit and feeds the integration derivations; unchanged bits write nothing. The mask self-heals and can be deleted at any time.
- **Gates**: `OGDynamic::boot()` skips `MetaTags::register()` (OG bit) and `CartBanners::register_shortcode()` (banners bit) — no `wp_head` chain on unmapped sites; `IntegrationManager::register()` boots an integration only when available **and** its bit is enabled (an active-but-unused integration costs one availability check + one cached bit test — the point of the design, since the roadmap holds 10–20 integrations); `ImageGenerator::get_mapping_for_key()` attempts the default-mapping fallback only when the OG_DEFAULT bit is on. Read-guards in `Template::get_mapping()` and `CartBanners::get_all()/get()` are defense in depth.
- **Integration contract** (checked via `method_exists`, deliberately NOT on the `Integration` interface so third-party registrations can't fatal): static `feature_bit()` returns the gating bit (default `CART_BANNERS` when absent), static `is_used( array $banners )` derives usage from the already-loaded banner scan inside `refresh_all()`. FunnelKit shares `CART_BANNERS` (every banner registers a tag, so the bits would always be equal).
- **Deliberately ungated**: REST route registration (its `rest_api_init` hook never fires on page views; REST requests don't run under `is_admin()`) and `Block::register()` (the dynamic block must keep rendering on frontend; usage truth can't survive attachment deletion soundly).
- Full design rationale: `docs/feature-gating.md`.

### Data Flow

1. Admin sets template mappings per post type (stored as options)
2. On frontend: `MetaTags` → `ImageGenerator` → `Template::get_mapping()`. Mappings store the canvas' `width`/`height`; meta tags use the stored dims (null → standard 1200×630) and the Twitter image link is only emitted for Twitter-compatible sizes: 1200×630 renders the `intent=twitter` variant, 1200×600 (Twitter's recommended 2:1) reuses the `og:image` URL as-is, other sizes send just the `og:image` link
3. `ImageGenerator` resolves field values from post/term objects
4. Constructs URL `https://cdn.ogdynamic.com/c/{template_id}?{resolved_params}`; mappings store the canvas' `width`/`height` and only `type: canvas` mappings render — stored `type: design` mappings are pruned on read and the post type is treated as unmapped

### Template Sources (SaaS)

Templates are ogdynamic **canvases** (the design feature has been removed from the plugin):

- **Canvas**: user-designed in the SaaS canvas editor. List/detail via `GET v1/canvases`, `GET v1/canvases/{id}` (scope `canvases:read`). The index supports filters: `status` (lowercase enum, e.g. `public`), `width`/`height` (exact-match integers, 1–10000), and returns a **Laravel cursor pagination** response (`data[]` + `next_cursor`; page via `&cursor=…`). Both canvas pickers fetch `v1/canvases?status=public` page one and infinite-scroll (load the next page when the dropdown list is scrolled near its end or too short to scroll) — all public canvases are selectable, regardless of size. The block editor picker is a `ComboboxControl` wrapper (`CanvasCombobox` in `src/block/Edit.tsx`) whose shared paged store lives in `src/block/api.ts`; scroll position is re-anchored across page appends because ComboboxControl auto-selects the first suggestion when the list changes. Overridable fields come from `override_fields[]` — `{field, name, type, default}` where `field` is the layer's `fieldId` (the query-param name) and image-type layers take a URL value. Only **public** canvases render OG images; the mapping page warns when a saved mapping points to a private or non-1200×630 canvas (such canvases still load by id).

### API Endpoints

- `GET /ogdynamic/v1/connection` - Get connection status
- `POST /ogdynamic/v1/connection/oauth/start` - Start OAuth flow
- `DELETE /ogdynamic/v1/connection` - Disconnect
- `GET /ogdynamic/v1/templates` - List available templates
- `GET /ogdynamic/v1/templates/{post_type}` - Get template for post type
- `PUT /ogdynamic/v1/templates/{post_type}` - Update template mapping (optional `type`: `canvas` only, default `canvas`; optional `width`/`height` ints, default 1200/630, the canvas' dimensions)
- `DELETE /ogdynamic/v1/templates/{post_type}` - Remove template mapping
- `GET /ogdynamic/v1/block/canvases` - Public canvases for the block (`edit_posts`); accepts optional `cursor` and returns `data[]` + `next_cursor` (null when exhausted)
- `GET /ogdynamic/v1/block/canvases/{id}` - Canvas incl. `override_fields` for the block (`edit_posts`)
- `POST /ogdynamic/v1/block/generate` - `canvas_id`, `params` (flat string map), optional `post_id`, `alt`, `format` (`png`|`webp`|`jpeg`, default `png`); saves the rendered image to the media library (`edit_posts` + `upload_files`)
- `GET /ogdynamic/v1/cart-banners` - All banners (incl. their CartBounty assignments) with the source catalog and integration statuses; the CartBounty status carries the automation `emails` and banner `placements` lists for its dialog (`manage_options`)
- `POST /ogdynamic/v1/cart-banners` - Create banner: `name` (required), `image_id` (ULID — the SaaS `images` row id, which *is* the pointed-at row's own primary key), `image_type` (1 = canvas, 2 = slideshow, 3 = rule set), `map` (`{attr_key, key, value?}` — `key` is a source key, `custom`, or `''`), `link` (`recovery`|`none`|URL, default `recovery`), `display_width` (100–1200, default 600), `margin_top`/`margin_bottom` (0–200 px, default 0), optional `cartbounty` (`{email: int, placement: string}` or `null`) and `wcap` (`{position: 'above'|'below'}` or `null`), plus image snapshot `image_name`/`width`/`height` (0 for slideshows/rule sets — they have no dimensions) (`manage_options`)
- `PUT /ogdynamic/v1/cart-banners/{id}` - Update banner (same args; omitting `image_type`/`cartbounty`/`wcap` preserves the saved values, sending `null` for the assignments clears them; omitting `margin_top`/`margin_bottom` preserves the saved spacing). **The assignment args declare no `type`** — core's injected `rest_parse_request_arg` runs schema validation inside the sanitize step and rejects the clearing `null` against `type: object` before any custom validator runs; the custom `validate_callback`s own the whole shape check
- `DELETE /ogdynamic/v1/cart-banners/{id}` - Delete banner

### Canvas Image Block

`ogdynamic/canvas-image` (`blocks/canvas-image/block.json`, TypeScript/React source in `src/block/`, built by `vite.block.config.ts` into `dist/block/ogdynamic-block.{js,css}` as a classic IIFE script — `@wordpress/*` packages are externals mapped to `wp.*` globals, JSX uses the `createElement` pragma, script deps are declared in `Block::register_block()`).

- Editor: the inspector lists public canvases and the selected canvas' `override_fields`; typed values stay in local state and are only committed to the `params` attribute on blur, which is what changes the live preview `<img>` URL (`cdn/c/{id}?{params}`). A Format dropdown (PNG, WebP, JPEG) appends `config[format]=FORMAT` to the preview and render URLs for non-PNG choices. **Generate** posts to `POST /block/generate`. The block **type** (render callback) registers on every request — posts containing the block must keep rendering on the frontend — but the editor script/style registration is gated behind `is_admin()` (true wherever the block editor loads; a dynamic block enqueues only view scripts on the frontend, and this block has none), so public page views skip the bundle stat calls and script registry entries.
- Attributes JSON stores `canvasId`, `canvasName`, `params`, `width`, `height`, `format`, `alt`, `attachmentId`, `imageUrl`, `savedQuery`, `savedAt`. `savedQuery` is compared with the current params to show "Unsaved changes" and disable the button when nothing changed.
- Server: `BlockController` proxies `v1/canvases` with the stored OAuth token (editors never get the token; permission `edit_posts`, generate also needs `upload_files`). Generate sideloads the CDN image via `download_url()` + `media_handle_sideload()`, tags the attachment with `_ogdynamic_hash` / `_ogdynamic_canvas_id` / `_ogdynamic_params` / `_ogdynamic_source_url`, and reuses an existing attachment with the same hash (md5 of canvas id + canvas `updated_at` revision + sorted flat query) instead of downloading again — the reuse lookup queries the attachment's deterministic slug `ogd-{hash}` (indexed `wp_posts.post_name`; set on upload) and verifies the stored `_ogdynamic_hash` meta, never `wp_postmeta.meta_value` (unindexed, linear scan); a non-PNG `format` appends `config[format]=FORMAT` to the render URL and hash. Only public canvases are accepted.
- Frontend: `Block::render()` (dynamic block, `save` returns null) outputs `<figure>` + `wp_get_attachment_image()` of `attachmentId` (falls back to `imageUrl`); nothing is output until an image has been saved.

### Cart Recovery Banners (FunnelKit, CartBounty & Abandoned Cart Lite)

Personalized banner images for abandoned-cart emails. The admin menu/page label is **"Cart Recovery Banners"** — internal naming (route `/cart-banners`, `CartBanners` class, REST `/cart-banners`, option prefix) keeps the cart-banners wording. An **cart banner** pairs an ogdynamic image — canvas, slideshow (animated GIF), or rule set (condition-based image) — with a field mapping (each banner in its own option `ogdy_cart_banner_{12-hex id}` — the `Template::option_name()` pattern, so saves touch only their own row and uninstall's prefix sweep cleans them; the record stores `image_id`/`image_type`/`image_name`, and records saved before image-type support carry `canvas_id`/`canvas_name` only — `CartBanners::normalize()` fills the image fields on read in `get_all()`/`get()`, since a canvas is image type 1 and the image id *is* the canvas id, so legacy records stay valid canvas banners as-is and lose the legacy keys on their next save). Admin UI: `src/admin/views/CartBannersView.vue` (banner list; the per-banner "Use in FunnelKit" / "Use in CartBounty" / "Use in Abandoned Cart Lite" buttons — hidden while their plugin is inactive, checked when the banner is assigned — open `src/admin/components/UseBannerDialog.vue`, and each card badges its CartBounty and Abandoned Cart Lite assignments — only per-banner wiring is badged; FunnelKit registers a merge tag for every banner automatically, so it gets no badge) and `CartBannerEditView.vue` (unified image picker over all image types + field mapping + live preview), route `/cart-banners`. All buttons go through `src/admin/components/AppButton.vue` (`variant`: primary/secondary/danger/danger-solid, `size` md/lg/icon/hero, `to` renders a RouterLink, `href` an external link, extra classes merge onto the root) — never repeat raw button class strings; the only intentional exceptions are the CopyButton chip and status badges. The buttons and dialog titles carry each plugin's brand mark (`src/admin/assets/icons/funnelkit-mark.png` = FunnelKit's lettermark icon via Brandfetch, white made transparent, 64px PNG; `cartbounty-mark.svg` = the CartBounty wp.org cart icon vectorized — potrace-traced cart glyph on the measured purple gradient tile with baked-in corner radius, since CartBounty publishes no official symbol/SVG; Brandfetch's CartBounty asset is a wordmark only; `wcap-mark.png` = Tyche's wp.org plugin icon (cart + clock) resized to 64px); all are emitted as real asset files (`dist/admin/assets/{funnelkit-mark.png,cartbounty-mark.svg,wcap-mark.png}`, referenced by the chunks via `new URL(..., import.meta.url)` — `vite.config.ts` sets `assetsInlineLimit: 0` so imported assets are never inlined as data URIs).

- **Image types**: a banner points at any SaaS `images` row — `image_type` 1 = canvas, 2 = slideshow (animated GIF), 3 = rule set (condition-based image; the SaaS `ImageType` enum). The id **is** the pointed-at row's own primary key, so it renders as-is: `CartBanners::IMAGE_PATHS` maps the types to CDN paths `/c/{id}`, `/g/{id}`, `/r/{id}` (all take the same flat query params); an unknown/missing type falls back to the canvas path. `width`/`height` are stored 0 for slideshows/rule sets (no dimensions). The editor picker lists **all** types from `GET v1/images?include=imageable` (cursor-paged; `imageable` is opt-in — without the include rows carry only `id`/`type`/`name`, and the picker needs the card for canvas dimensions and the "Private" badge, which is canvas-only since only canvas `imageable` carries `status`). The mappable fields come from **per-type** endpoints — `GET v1/canvases/{id}/fields` (canvas layers), `GET v1/slideshows/{id}/fields` (the frames' union; labels hint "(frames 1, 2, …)"), and `GET v1/rule-sets/{id}/fields`, which answers a per-outcome contract rather than a flat list: rules in priority order, each with the URL params its conditions match on (`type: "param"`, hint "(rule param)") and its target image's own dynamic fields, then the default target (`null` while the default is a draft). The editor flattens that contract into one deduped field list — one entry per query key, first outcome carrying the key wins, since the render URL sends one value per key no matter which outcome serves the request. The block editor stays canvas-only by design. OAuth scope unchanged — the images and per-type fields endpoints all sit under `canvases:read`.
- **Merge tags**: `FunnelKitIntegration` (available when `BWFAN_Merge_Tag_Loader` exists) hooks `bwfan_merge_tags_loaded` and registers **one FunnelKit merge tag per banner** under the group "ogdynamic": `{{ogd_cart_banner_{id}}}` — pasted directly into the email body. **Gotcha: FunnelKit's email-editor merge-tags picker is event-scoped** (`get_all_events_merge_tags()` builds its list from each event's declared `get_merge_tag_groups()` whitelist), so third-party groups like ours never appear there even though the tags are fully registered and render when pasted — the "Use in FunnelKit" dialog therefore leads with copy-and-paste and does not mention the picker. Registration reads only the local option — **no SaaS calls** — so it is cheap and cron-safe (FunnelKit sends via ActionScheduler/cron; `IntegrationManager::register()` boots from `OGDynamic::boot()` on every request, gated by the integration's FeatureFlags bit — see "Performance Gating"). Per-banner tags use `class_alias(BannerTag::class, 'OgdFkTag_{ID}')` (`BannerTag extends \BWFAN_Merge_Tag`, loadable only while FunnelKit is active) — but the banner payload is passed to each instance via `BannerTag::$next_banner` at registration time because **PHP 8.5 resolves `static::class` on an aliased class to the original class name** (a static map keyed by `static::class` — the pattern the countdownbuilder plugin uses — collapses every alias onto one entry there), and `get_slug()` is overridden with the tag name so registry slugs stay unique per banner.
- **Send time** (`BannerTag::parse_shortcode()`): merge tags receive per-recipient data via `BWFAN_Merge_Tag_Loader::get_data()` — `cart_details` (fallback `BWFAN_Model_Abandonedcarts::get()` via `cart_abandoned_id`), `contact_id`, `is_preview`. The tag returns the full email-safe `<img>` markup (`CartBanners::image_markup()`), optionally wrapped in the cart recovery URL. URL-only rendering: the CDN renders at email open, zero send-time downloads.
- **Source architecture (integration-agnostic by design)**: the banner mapping stores abstract source keys (`customer_first_name`, `product_title`, …) defined in the **shared catalog** `Integrations/CartBannerSources.php` — never integration-specific data — so saved mappings stay portable across integrations. Each `Integration` declares `resolvable_sources()` (which catalog keys it can fill) and `send_context()` (extracts its plugin's send-time data into a normalized **`SendContext`** DTO — extraction only). Resolution and presentation live once in `SendContext`: `from_array()` sanitizes/casts every field (single validation point; unknown keys ignored, unparseable values dropped), `get( $key )` formats per catalog key (names `ucwords`-capitalized, prices `wc_price`-formatted with the cart currency, full name joined) — integrations cannot drift apart in presentation. `IntegrationManager::sources()` builds the mapping-UI dropdown as core sources (site name/tagline, resolved from plain WP data with no integration) **plus the union of active integrations' declared keys** — deactivating an integration honestly shrinks the dropdown, while REST map validation accepts the *full* catalog (banners saved earlier stay editable). At render time `IntegrationManager::resolve_sources( $keys )` batches a whole mapping into **one** context build: core first, then the first active integration whose context carries data (an integration mid-send has data; the others build empty contexts). The context is deliberately **not memoized across the request** — batch senders render several recipients per process, and a cached context would leak one recipient's data into the next email. Within **one banner render** it is built exactly once and threaded through: the callers (`render_shortcode()`, `BannerTag`, `CartBountyIntegration::render_banner()`, `WcapIntegration::render_banner()`) fetch `IntegrationManager::context()`, pass it to `CartBanners::resolve_params()` as the second argument, and hand `$context->recovery_url()` to `image_markup()` via `args['recovery_url']` so the recovery link costs no second build (direct `image_markup()` callers without a context still get the in-method fallback build).
- **Attribute overrides**: any tag attr named like an image field overrides that param for the send, e.g. `{{ogd_cart_banner_abc coupon="SAVE10"}}`; `link`/`width`/`alt` override the saved settings. In the FunnelKit builder (`is_preview`) the banner renders the **plain image with its designed default field values** — no recipient data is substituted in previews (placeholder person/product values would mislead users into thinking they are real content).
- **Universal shortcode**: `[ogdynamic_cart_banner id="…" width alt link key="value" …]` (registered while the banners FeatureFlags bit is enabled) — outside a send, dynamic sources resolve empty and canvas defaults render; non-reserved attrs become params.
- **Sources catalog** (`Integrations/CartBannerSources.php`, shared): Customer first/last/full name, Cart total/items count, First product title/price/image (URL — image-type fields)/SKU, Site name/tagline. Map entries may also be `custom` (static value) or `''` (image default). Only whitelisted sources resolve — email addresses never enter URLs. FunnelKit's context builder lives in `Integrations/FunnelKit/Sources.php`; a future integration implements the `Integration` interface (availability, init, `resolvable_sources()`, `send_context()`) and gets the catalog, dropdown, previews, REST, and shortcode for free.
- **CartBounty integration** (`Integrations/CartBountyIntegration.php`): CartBounty's free WordPress recovery emails have a fixed template (no merge tags), so banners are **assigned per email directly on the banner record** — each banner may claim one CartBounty automation email (0-based step key, listed by name from CartBounty's `cartbounty_automation_steps` option) and one of five positions (`CartBountyIntegration::PLACEMENTS`: before_title/after_title/after_intro/after_button/footer_start, each the suffix of a zero-arg `cartbounty_automation_{position}` template action), plus per-banner style: the banner record carries optional `margin_top`/`margin_bottom` (px, 0–200, email-only spacing) and `border_radius` (px, 0–40; 0 = sharp — rounded is derived, never stored separately). Corner radius is a banner style like width, so it applies in **every** render path via image_markup()'s banner fallback (args may override). Set in the editor's "Banner style" card right below the preview, which mirrors width + corner style live. A PUT omitting the keys keeps the saved values (same has_param pattern as `cartbounty`); the email style attribute is built from a declarative CSS-property map serialized by `CartBanners::style_attribute()` (keys are the CSS names as emitted; null drops the property — zero radius emits no `border-radius`, which Outlook ignores anyway), margins render as longhand `margin-top/right/bottom/left`, and the universal shortcode stays compact-margin (it renders outside emails too). `CartBanners::save()` enforces one banner per email (the claim clears the same email from every other banner). At send time the cart row **and step number** are captured on the `cartbounty_automation_unsubscribe_url` filter (fires exactly once per real email render, right before the template actions — the URL ends in `-{cart_id}`, identifying the row in CartBounty's own table; see `CartBounty/Sources.php`; recovery URL mirrors `create_cart_url()`'s hmac formula). `render_banner()` is registered on all five position actions and echoes only when the current step has an assignment whose placement matches the firing hook — then clears the capture; the footer action (last in the template) clears it when nothing matched, so a following test/preview render (which fires no filter) can never leak the previous recipient's data. Preview/test emails render the assigned banner **unpersonalized** (canvas defaults): those AJAX requests (`wp_ajax_email_preview` / `wp_ajax_send_test`) carry no cart, so `capture_preview_step()` reads the step from the request's `step` field (the same one CartBounty's own callbacks read) at priority 9, before their renderer — `Sources::set_preview_step()` never overrides a real capture, and when the field is missing the banner stays hidden (fail-safe). Pro's documented template hooks (`cartbounty_pro_automation_{template}_{position}_{step}` — templates light/rows/columns, the **same five position keys** as the free template, steps 1–4; per https://www.cartbounty.com/actions-and-filters/) run the same router, registered only while Pro is active — the free plugin never fires `cartbounty_pro_automation_*` hooks (its light template uses the free actions) — the step comes from the hook name (1-based → 0-based shift) and placements match the position exactly. Pro's extra `footer_end` position is deliberately not registered — the free plugin has no equivalent, so it would offer an assignment that never renders. The "Use in CartBounty" dialog (`UseBannerDialog.vue`) is the assignment UI: email dropdown + position dropdown, saved through the banner PUT (full payload with `cartbounty`; a saved email that no longer exists in CartBounty shows as "No email" and is cleared on save).
- **Abandoned Cart Lite integration** (`Integrations/WcapIntegration.php`, Tyche's "Abandoned Cart Lite for WooCommerce", available when `WCAL_PLUGIN_VERSION` is defined): their free emails merge a `{{products.cart}}` block through a filter that carries the abandoned-cart row, so **one banner claims the whole plugin** (`wcap` assignment on the banner record: `{position: 'above'|'below'}` relative to the cart contents block; `CartBanners::claim_wcap_channel()` keeps the claim exclusive — Tyche's merge-tag filters carry no email-template id, so per-email assignment is impossible and every reminder email that includes the cart block renders the banner). At send time the cron's own filter sequence does the work: the finished recovery track URL is captured on `wcal_abandoned_cart_email_content_cart.link` (the cron fires it for every email, a few lines before the block is built, passing the same cart row to both filters — the URL embeds Tyche's sent-history id and HMAC, so it cannot be rebuilt; see `Wcap/Sources.php`), then `render_banner()` on `wcal_abandoned_cart_email_content_products.cart` receives the cart table HTML + row, builds one `SendContext`, and prepends/appends the banner markup — clearing the capture on every pass, banner or not. The recovery link is used only when the capture was made for the very same cart row (the row id travels with the capture): the cron itself always pairs a capture with its own row, but a template that sends `{{cart.link}}` without `{{products.cart}}` leaves its capture behind until the next block render, and the block filter is public API — a mismatch renders the banner **unlinked** rather than restoring someone else's cart. **Amounts mirror Tyche's cart table** (`Sources::line_amount()` / `tax_mode()`): the price and total are what the table right below the banner prints — derived from the abandonment-time line fields WooCommerce stored with the cart (`line_total` / `line_subtotal` / `line_tax` / `line_subtotal_tax`), read per the store's tax settings exactly as the cron's item loop does, never the live product price (which may have changed, or leave out a discount that was applied). Only lines whose product still exists render as rows; Tyche's loop resets its running Cart Total at every missing line, so its total counts only the surviving lines after the last missing one (`Sources::total_items`) — the banner mirrors both, including a zero total, and steps aside when Tyche replaces the whole table with its "product no longer exists" notice (when the last line's product lookup fails, `Sources::renders_table()`). Guest names come from their `ac_guest_abandoned_cart_history_lite` table, registered names from billing user meta with account-name fallback, the first product via `wc_get_product` variation-first. Tyche's "preview" and "send test" emails pass a demo block through the same block filter but with **no cart row** (and their link filter is differently named, so nothing is captured) — nothing to personalize from, so the banner stays out of them and previews never show recipient data. FeatureFlags bit: `WCAP`.
- Admin SPA list/edit views preview the plain image URL via `src/admin/bannerPreview.ts` (type-aware path: `/c/`, `/g/`, `/r/`) — no query params; personalization applies at send time only.
- **Extension filters** (for other plugins; every filter falls back to its pre-filter value when a callback returns garbage — one broken extension can never disable banner rendering site-wide):
  - `ogdynamic_integrations` — register additional `Integration` implementations (class strings; entries not implementing the interface are ignored). Booted (subject to the FeatureFlags usage gate), status-carded, and context-dispatched like built-ins — this is how a third party can ship its own email-plugin adapter as a separate plugin
  - `ogdynamic_email_banner_sources` — offer additional mapping sources (`{key, label, group?, type: 'text'|'image'}` entries appended to the offered list; keys are sanitized `a-z0-9_` 2–64 chars, invalid entries dropped). REST map validation accepts whatever keys are offered
  - `ogdynamic_email_banner_resolved_sources` — fill/override resolved source values at render time (`$resolved, $keys`); non-string values are dropped
  - `ogdynamic_email_banner_params` — adjust canvas params before the render URL is built (`$params, $banner`; e.g. append UTM tags). Everything returned passes the same sanitization (key regex, length caps, non-scalars dropped)
  - `ogdynamic_email_banner_markup` — adjust the final `<img>`/link markup (`$markup, $banner, $params, $args`); non-string returns ignored

### Template Fields

Supported sources by post type (see `Template::get_sources()`):
- **All**: `site_name`, `site_tagline`
- **Posts/Pages**: `post_title`, `excerpt`, `trimmed_content`, `featured_image`, `author_name`, `published_date`, `modified_date`, `category`, `tags`
- **Products**: All post fields + `product_short_description`, `product_price`, `regular_price`, `sale_price`, `sku`, `product_category`, `product_tags`, `product_attributes`, `stock_status`, `rating`, `review_count`

**ACF**: When Advanced Custom Fields is active, fields from field groups whose location rules target the post type are appended as mappable sources — key `acf_{acf_field_key}`, label `{Field label}`, `group` set to the field group title, and an `ACF` badge; the source dropdown groups core sources under "WordPress" and ACF ones under each field group title (see `Template::get_acf_sources()`). At render time (`ImageGenerator::acf_field_value()`): image/file/gallery fields resolve to an attachment URL in any return format (galleries use the first image), link fields to their URL, multi-value fields join scalar members, post titles, and term names with `, `, and everything else is cast to a tag-free string. Repeater/flexible-content/group fields are excluded (no single scalar value). Sources vanish gracefully (value `''`) if ACF is deactivated after mappings are saved.

## Conventions

- **Namespace**: `OGDynamic\` (PSR-4 → `includes/`)
- **Option prefix**: `ogdy_` (see `Settings::PREFIX`)
- **Admin page**: `toplevel_page_ogdynamic`
- **Vue router**: Hash mode (`createWebHashHistory`)
- **REST version**: `ogdynamic/v1`
- **Client ID**: Hardcoded constant `OGDYNAMIC_CLIENT_ID`

### PHP Standards

- PHP_CodeSniffer with WordPress Coding Standards
- Minimum PHP: 7.4
- Autoload via Composer (required)

### Frontend Stack

- Vue 3 + TypeScript + Composition API
- Vite 8 + `@vitejs/plugin-vue`
- Tailwind CSS 4 + `@tailwindcss/vite`
- Reka UI 2.9 (design system)
- Vue Router 4.6 (hash history)

### Build Output

- Dev: Vite serves from `/src/admin/main.ts`
- Production: `dist/admin/.vite/manifest.json` with entry `src/admin/main.ts`

## Gotchas

1. **Composer required**: Plugin checks for `vendor/autoload.php` and shows admin notice if missing
2. **SEO plugin conflicts**: `MetaTags` hooks into Rank Math, Yoast, AIOSEO, SEOPress, The SEO Framework, Squirrly, and Slim SEO to avoid duplicate meta output
3. **OAuth callback**: Handled via `ogdynamic-oauth-callback` admin page (no menu)
4. **Template ID format**: 26-char ULID string (regex: `/^[0-9A-HJKMNP-TV-Z]{26}$/i`)
5. **Transient keys**: All prefixed with `ogdy_` (via `Settings::option_name()`)
6. **Dev mode bypasses build**: Loads `main.ts` directly via Vite client, no manifest needed. `vite.config.ts` sets `server.origin` (default `http://127.0.0.1:5173`, override with `VITE_DEV_ORIGIN`) so imported asset URLs are absolute in dev — the admin page is served from the WP host while modules load from the dev server, so root-relative `/src/...` icon URLs would resolve against the WP host and 404. Keep it in sync when `OGDYNAMIC_DEV_SERVER` is customized
7. **OAuth scope includes `canvases:read`**: tokens issued before this scope was added lack canvas access — sites must disconnect/reconnect; the template editor shows a reconnect notice when the canvas list fails
8. **Canvas query params are flat strings**: the render service ignores array-style params (`tags[]=`). Multi-value sources (`tags`, `product_tags`, `product_attributes`) are flagged `multi` in `Template::get_sources()` and excluded from mappings in the mapping UI (dropdown, auto-map, and saved-entry pruning in `syncFieldMap()`). The twitter image variant uses flat `intent=twitter`
9. **Render URL params decode HTML entities**: WordPress can store field values entity-encoded (`&#8211;` for an en dash — common with feed-imported posts), and `http_build_query()` URL-encodes them literally, so the canvas would render the entity text. `ImageGenerator::build_query()` decodes one entity pass (`html_entity_decode`, `ENT_QUOTES | ENT_HTML5`) on every resolved value before encoding; double-encoded entities survive as one layer
10. **OG field resolution never runs content filters**: the `excerpt` source reads the raw post excerpt (or `wp_trim_words()` of the raw content), never `get_the_excerpt()` — without a manual excerpt that executes the full `the_content` filter chain inside `wp_head`, a complete second page render on page-builder sites. Product fields (`product_value()`/`product_attributes()`) share one memoized `wc_get_product()` per post (`ImageGenerator::product()`), because WooCommerce's `read_meta()` is an uncached direct query per product object — one lookup per mapped field used to repeat identical queries on every product page view
11. **Send-context and upload-reuse query discipline**: one `SendContext` build per banner render (see the Source architecture bullet), and block upload reuse resolves through the indexed attachment slug — never add a `wp_postmeta.meta_value` query (unindexed; `meta_query` value scans go linear over every row with that meta key)

## Testing

No test suite configured. Manual testing required:

1. Activate plugin
2. Run `composer install` (autoloader required)
3. Run `pnpm build` (production) or `pnpm dev` (development)
4. Navigate to WordPress admin → ogdynamic
5. Connect via OAuth
6. Configure template mappings
7. View frontend to verify OG meta tags

## External Services

- **API**: `https://ogdynamic.com/api` (`v1/canvases`, `v1/me`)
- **CDN**: `https://cdn.ogdynamic.com/` (`c/{canvas_id}`)
- **SaaS editor**: `https://ogdynamic.com/canvases/create`, `/canvases/{id}/edit`
- **OAuth endpoint**: `/oauth/token`, `/oauth/authorize`
- **Redirect URI**: `admin.php?page=ogdynamic-oauth-callback`
