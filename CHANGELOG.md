# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.7.0] - 2026-12-26

### Changed
- Requires WordPress 7.0 or higher
- **Directory SEO**: plugin renamed to "ogdynamic – Open Graph Image Generator, Social Media Images & Email Banners" (readme + main file header), readme rewritten to lead with image generation — new "What can you generate?" section (OG images, Twitter/X cards, social media images, banners, animated GIFs, conditional images, email images), tags now `open graph, og image, image generator, social media, abandoned cart` (5-tag directory cap), short description leads with "Open Graph image generator", and four new FAQ entries (what an OG image is, AI vs template rendering, GIF generation, email images). Name-match is the dominant wp.org search signal: "Open Graph Image Generator" as a contiguous phrase targets the queries we currently rank #17/#41/#62 on with <10 installs

### Added
- **Billing page**: the dashboard gets a **Billing** button opening a `/billing` page that shows the account's current ogdynamic plan — status, price and billing interval, and the current billing period — from the cloud API's `GET v1/billing` (prices render in the plan's currency). Its **Manage billing** button — and the no-plan state's **View plans** prompt — link to the account's billing page at `https://ogdynamic.com/billing`
- **Cart banners support every ogdynamic image type**: a banner can now point at a canvas, a slideshow (animated GIF), or a rule set (condition-based image), not just canvases. The editor's picker lists all image types — with each canvas's variant designs nested under it in the same dropdown, so a banner can render one variant instead of the base design (`?_variant={slug}` on the canvas URL, and the variant's own fields load into the mapping) — the field mapping loads from each image's overridable fields (slideshow frames, rule-set params, variant layers included), and the banner renders through the type-correct CDN path (`/c/`, `/g/`, `/r/`). Banner records rename `canvas_id`/`canvas_name` to `image_id`/`image_name` and carry an `image_type` (plus `variant_id`/`variant_slug` for a variant); banners saved before this change keep working — they're read as canvas banners, and the legacy keys disappear on their next save
- **Canvas Image block supports every ogdynamic image type**: the block picker now lists all account images — canvases, slideshows (animated GIF), and rule sets — with private canvases badged and each canvas's variant designs nested under their base in the same dropdown (indented "Variant" row; selecting one stores the base canvas plus `variantId`/`variantSlug` and uses `/c/{id}?_variant={slug}`), while the image list and fields load through the new `/block/images` and per-type `/block/*/fields` proxies (slideshow frame hints, rule-set condition params and outcome fields flattened and deduped). The preview and **Generate** render through `/c/`, `/g/`, `/r/`; slideshows always serve their GIF and uploads accept `image/gif`. Saved canvas blocks keep working — new attributes default to a base canvas, persisted `canvas_id` shapes are accepted (a persisted `format` is ignored), and the legacy base-canvas PNG upload hash is unchanged
- **Abandoned Cart Lite for WooCommerce (Tyche) integration**: every banner gets a merge tag, `{{ogd_cart_banner_{id}}}` — paste it into the Tyche email templates that should show it (Abandoned Carts → Email Templates), wherever it should appear. Tyche only replaces its own merge codes (its editor lists "Custom Merge Tag" as a Pro feature), so the tag survives in the template until the plugin swaps it for the banner at send time — personalized per recipient with their name, cart total, and first product, and wrapped in the cart recovery link. The banner's price and cart total are the ones Tyche's own cart table prints in the same email (the abandonment-time amounts under the store's tax settings, never live prices). Recipient data is only substituted into the mail addressed to the captured recipient, so a banner can never show one shopper's cart to another; a mail with a tag but no captured send — Tyche's "send test" — shows the banner's designed defaults, unlinked. The admin email-preview screens render the tag as well: Tyche prints those previews straight to the browser with no `wp_mail`, so the plugin buffers that output and swaps the tag in — designed defaults, unlinked, same as the test mail. With the usual "Use in …" copy-and-paste dialog and FeatureFlags-gated boot (it shares the banners bit, like FunnelKit)

### Removed
- The Image format selector (PNG/WebP/JPEG) is gone from the Canvas Image block — **Generate** now always saves the render service's default format (PNG for canvases and rule sets, the animated GIF for slideshows). Blocks saved with a non-PNG format keep rendering their saved image; regenerating produces the default format

### Fixed
- The Canvas Image block editor loading a selected canvas: the cloud API returns single canvases unwrapped, but the block REST proxy still read the removed `data` wrapper, so every canvas detail request failed with `ogd_canvas_invalid` and its dynamic fields never appeared
- Clearing a banner's CartBounty assignment through the REST API: a `null` `cartbounty` body param was rejected with HTTP 400 — core's injected `rest_parse_request_arg` runs schema validation inside the sanitize step and refuses `null` against `type: object` before any custom validator runs. The assignment arg no longer declares a type; its custom validate callback owns the whole shape check
- The cart banner editor keeping the previous banner's form when the route's id changes: Vue Router reuses the view across `/cart-banners/{id}` navigations, so moving from one banner to another (or to an id with no banner) left the old form editable — and saving it would have written that banner's data under the new id. The editor now reloads the banner whenever the id changes and blanks the form for a fresh create or an unknown id

## [0.6.0] - 2026-11-21

### Changed
- The plugin name and store listing now lead with Cart Recovery Banners alongside Open Graph images: "ogdynamic – Open Graph Images & Abandoned Cart Recovery Email Banners"
- Performance hardening of the hot paths. The `excerpt` OG source reads the post's raw excerpt (or trims the raw content) instead of `get_the_excerpt()`, which without a manual excerpt executes the full `the_content` filter chain — a complete second page render inside `<head>` on page-builder sites. Mapped product fields (price, SKU, stock, attributes, …) share one memoized product object per request instead of re-running `wc_get_product()` — an uncached per-field query — on every product page view. The block's Generate reuses uploads through a deterministic attachment slug (an indexed `wp_posts.post_name` lookup verified against the stored hash meta) instead of scanning the unindexed `wp_postmeta.meta_value`. Banner renders build the send context once and thread the cart-recovery URL through to the markup instead of rebuilding it for the link; per-recipient isolation is unchanged. Feature usage is mirrored into one autoloaded bitmask (`FeatureFlags`), so sites that never configured OG mappings or cart banners — or don't use an email integration — skip those hook registrations and option queries entirely on frontend requests (a missing or stale mask fails open to the old behavior). CartBounty Pro's template hooks are registered only while Pro is active — the free plugin never fires them

### Added
- Brand icons on the per-banner "Use in FunnelKit" / "Use in CartBounty" buttons and their dialog titles, so each integration is recognizable at a glance: FunnelKit's lettermark and a vector CartBounty cart tile (traced from its wp.org icon), bundled into the admin build as inlined assets (no extra requests on customer sites)
- FunnelKit Automations integration: personalized banner images for abandoned cart emails. Each cart banner pairs a canvas with a field mapping (customer name, cart total, first product title/price/image, and more) and gets its own merge tag (`{{ogd_cart_banner_…}}`) to paste anywhere in a FunnelKit email body; at send time the tag renders the recipient's own cart data into the banner via the CDN and optionally wraps it in the cart recovery link
- New "Cart Recovery Banners" admin page (banner list with per-banner "Use in FunnelKit"/"Use in CartBounty" dialogs — each button only appears while its plugin is active, shows a check when the banner is assigned, and badges mark a banner's CartBounty assignment (email · position) — plus an editor with canvas picker, auto-mapped fields, custom-text values, link mode, and a "Banner style" card below the live preview — rendered width, spacing above/below, and sharp or rounded corners — mirrored live on the preview so the email look is visible while editing; the preview shows the canvas defaults, recipient data applies when the email is sent)
- REST endpoints `GET/POST /ogdynamic/v1/cart-banners` and `PUT/DELETE /ogdynamic/v1/cart-banners/{id}` (banners carry an optional `cartbounty` assignment)
- CartBounty integration: every banner can be assigned to one CartBounty recovery email (First/Second/Third…) and one position inside it (above/below the heading, after the content text, below the button, or in the footer) via the "Use in CartBounty" dialog — one banner per email, personalized per recipient (name, cart total, first product title/price/SKU) and wrapped in the cart recovery link; emails without an assignment render no banner, and CartBounty's "Preview email" and test sends show the assigned banner with the canvas defaults (no recipient data involved)
- Universal `[ogdynamic_cart_banner]` shortcode for rendering a banner anywhere shortcodes are processed
- Integration-agnostic source architecture: banner mappings store abstract source keys from a shared catalog, each email-plugin integration declares which keys it can resolve and extracts its send-time data into a normalized `SendContext` (resolution and formatting are centralized, so integrations cannot drift apart), and the mapping dropdown shows only what the active integrations can actually fill — so the same banner works unchanged across integrations. Each banner is stored in its own `ogdy_cart_banner_{id}` option (no read-modify-write of a single blob), listed with one prefix query
- Extension filters for other plugins: `ogdynamic_integrations` (register integration adapters), `ogdynamic_email_banner_sources` / `_resolved_sources` (offer and fill custom data sources), `ogdynamic_email_banner_params` (adjust render-URL params, e.g. UTMs) and `ogdynamic_email_banner_markup` (adjust final markup); every filter falls back to its pre-filter value when a callback returns garbage

## [0.5.0] - 2026-11-14

### Fixed
- OG images no longer render HTML entities as literal text: field values stored HTML-encoded (e.g. `&#8211;` instead of an en dash, `&#8222;` instead of `„`) are decoded once before the render URL query is built, so canvases render the actual characters. Mainly affected feed-imported posts; applies to every mapped field on `og:image` and the Twitter variant, across all SEO plugin integrations

## [0.4.0] - 2026-11-11

### Added
- "Convert to Image block" transform on the Canvas Image block: once an image is saved to the media library, the block can be handed off to `core/image` with one click for the full WordPress image toolset (sizing, aspect-ratio crop, focal point, caption, link, lightbox)
- Refreshed plugin screenshots (wp.org `assets/`) covering the redesigned admin UI, the Canvas Image block, and a saved banner rendered on the frontend

### Changed
- Plugin tagline and description now cover the full feature set — Open Graph and social media image generation plus any-size canvas images (ad banners, product photo cards, social graphics)

### Fixed
- The OAuth callback no longer fails with "Cannot modify header information - headers already sent": the token exchange and redirect now run on the admin `load-*` action before any output instead of inside the page render callback
- Canvas images rendered on the frontend by the Canvas Image block can no longer overflow their container: the `<img>` element gets inline `max-width:100%` and `height:auto`

## [0.3.0] - 2026-11-11

### Added
- Gutenberg block `ogdynamic/canvas-image`: pick any public canvas, fill its dynamic fields in the inspector (the live preview only re-renders when a field loses focus) and use **Generate** to download the rendered image into the media library; the canvas id, field values and attachment id are stored in the block's attributes JSON and the frontend renders the saved media image
- REST endpoints for the block (`GET /block/canvases`, `GET /block/canvases/{id}`, `POST /block/generate`), available to users who can edit posts; the generate endpoint reuses an existing upload for the same canvas and fields instead of downloading again
- The block editor script is written in TypeScript and built with `pnpm build` into `dist/block` (`vite.block.config.ts`)
- Image format selection in the block inspector: PNG (default), WebP or JPEG; non-PNG formats request the render with `config[format]=FORMAT`
- Canvas selectors list all public canvases regardless of size, showing each canvas' dimensions with a Recommended badge on 1200x630
- Canvas mappings store the canvas' `width`/`height`; Twitter card meta is only emitted for Twitter-compatible sizes — 1200x630 renders the `intent=twitter` variant, 1200x600 reuses the `og:image` URL as `twitter:image`, other sizes output `og:image` only
- ACF sources are grouped under their field group titles with an `ACF` badge in the field mapping dropdown
- Cursor pagination for canvas lists: the admin mapping selector and the block editor picker lazy-load pages (`next_cursor`) while scrolling, so accounts with many canvases stay responsive

### Changed
- Admin UI re-skinned to the ogdynamic app design system v2.1: purple `#635BFF` primary, slate neutrals, semantic success/warning/destructive tokens, new logo and WordPress menu icon
- Templates admin page renamed to "Open Graph Templates", with per-post-type SVG icons in the overview

### Fixed
- A stale OAuth token no longer disconnects the site: the connection recovers on a 401 and `GET /connection` returns the refreshed access token without a page reload
- An admin notice is shown when the production build is missing
- The admin menu icon renders as a CSS mask so it follows the admin menu colors
- `ogdy_*` transients are deleted during uninstall
- The Twitter image is also emitted through AIOSEO's dedicated Twitter tags filter
- The block's "Unsaved changes" detection compares the format-augmented query, so switching formats (PNG/WebP/JPEG) is detected correctly

### Removed
- Deprecated design templates: the selector no longer lists designs, the plugin no longer calls `v1/designs` or requests the `designs:read` OAuth scope, and `PUT /templates/{post_type}` accepts `type: canvas` only
- Saved `type: design` mappings: they stop rendering and are removed on first load — pick a canvas for the affected post type to generate OG images again

## [0.2.0] - 2026-10-11

### Added
- Canvas template support: map post types to ogdynamic canvases (mapping `type: canvas|design`, absent = design) rendered via the `/c/` CDN segment
- Canvas-aware mapping UI: grouped canvas/design selector fetching only public 1200x630 canvases (`v1/canvases?status=public&width=1200&height=630`)
- Warnings for saved mappings pointing to private or non-1200x630 canvases, plus a reconnect notice for tokens lacking the `canvases:read` scope
- Advanced Custom Fields (ACF) integration: location-matched fields become mappable sources (`acf_{field_key}`), resolved at render time in any ACF return format
- Twitter/X image variant for canvases via flat `intent=twitter` param

### Changed
- Designs are deprecated in favor of canvases; existing design mappings keep working
- Multi-value sources (tags, product tags, product attributes) are excluded from canvas mappings (flat string params only)
- OAuth scope now includes `canvases:read`

### Fixed
- Out-of-order template detail responses can no longer desync the mapping form (sequence-token guard)
- Orphaned field mapping entries are pruned when switching templates
- ACF image/file fields using the array return format resolve to the attachment URL instead of a comma-joined string
- ACF taxonomy fields render term names
- Combobox search input now filters options
- Duplicate error notices on canvas-list failure

## [0.1.0] - 2025-05-08

### Added
- MVP admin interface with Vue 3 + TypeScript
- Template configuration UI for post types
- Field mapping between WordPress data and OG image templates
- SearchableSelectInput component for template selection
- Auto-mapping of empty fields when loading design
- REST API endpoints for template management (`/wp-json/ogdynamic/v1/templates`)
- SEO plugin integration (Rank Math, Yoast SEO, AIOSEO, SEOPress, The SEO Framework, Squirrly SEO)
- WooCommerce product support (prices, SKU, attributes, stock status, ratings)
- Support for archive pages (homepage, blog, category, tag, author, date, search)
- Dynamic OG image URL generation via ogdynamic CDN
- Twitter card image URL generation
- Loading skeleton states in admin UI
- Dashboard with connection status and token owner info
- Onboarding flow with API key connection
- Multisite support with network-wide uninstall cleanup

### Changed
- Improved dashboard UI layout and styling
- Simplified asset loading in Admin.php
- Updated Vite config with base path and rolldownOptions
- Fixed deactivate action to use proper DELETE API with loading state
- Style form inputs with consistent design

### Fixed
- PHPCS compliance for WordPress coding standards
- TypeScript type checking across admin components
- isConnected check in dashboard for proper loading state

### Security
- Proper permission checks on all REST endpoints (`manage_options` capability required)
- Input sanitization and validation on all user-supplied data