export type OGDCanvasOverrideField = {
  field: string;
  name: string;
  type: string;
  default: string | null;
};

export type OGDCanvasSummary = {
  id: string;
  user_id: number;
  name: string;
  width: number;
  height: number;
  status: string | null;
  image_url: string;
  created_at: string;
  updated_at: string;
};

export type OGDCanvas = OGDCanvasSummary & {
  background: unknown;
  items: unknown;
  override_fields: OGDCanvasOverrideField[];
};

/** SaaS image types (`images.type`) — 1 = canvas, 2 = slideshow, 3 = rule set. */
export const IMAGE_TYPE_CANVAS = 1;
export const IMAGE_TYPE_SLIDESHOW = 2;
export const IMAGE_TYPE_RULE_SET = 3;

export function imageTypeLabel(type: number): string {
  if (type === IMAGE_TYPE_SLIDESHOW) {
    return "Slideshow";
  }
  if (type === IMAGE_TYPE_RULE_SET) {
    return "Rule set";
  }
  return "Canvas";
}

/**
 * One design inside a canvas family: a variant is a canvas row of its own
 * (filed under the base via `parent_id`), never a separate `images` row.
 * It renders through the base canvas's URL with `?_variant={variant_slug}`.
 */
export type OgdCanvasVariant = {
  id: string;
  parent_id: string;
  name: string;
  variant_slug: string;
  width?: number;
  height?: number;
  status?: string | null;
};

/**
 * One row of `GET v1/images` — a canvas, slideshow, or rule set. The row's
 * `id` is the pointed-at object's own id, so it renders as-is on the CDN
 * (`/c/`, `/g/`, `/r/` per type). `imageable` — the pointed-at item's light
 * card — is opt-in: rows carry it only when the listing is requested with
 * `include=imageable` (otherwise rows hold just `id`, `type`, `name`). The
 * card is type-specific: canvases add `width`/`height`/`status`, slideshows
 * add `canvas_id`/`loop_count`, rule sets add their own `name`. A canvas's
 * card also carries `variants` when asked for with `include=imageable.variants`
 * (which loads the card too).
 */
export type OgdImageRow = {
  id: string;
  type: number;
  name: string;
  imageable?: {
    id?: string;
    width?: number;
    height?: number;
    /** Canvas only — only `public` canvases render. */
    status?: string | null;
    canvas_id?: string;
    loop_count?: number;
    name?: string;
    updated_at?: string;
    /** Canvas variants, opt-in via `include=imageable.variants`. */
    variants?: OgdCanvasVariant[] | null;
  } | null;
};

/**
 * One mappable field — `text`, `image`, or `param` (a rule-set condition
 * key, which only the rule-set contract carries). Slideshow fields add
 * `frames`: the 1-based frame positions carrying the field.
 */
export type OgdImageField = {
  field: string;
  name: string;
  type: string;
  default: string | null;
  frames?: number[];
};

/**
 * The field contract of `GET v1/rule-sets/{id}/fields`, told per outcome.
 * A rule set serves a different image per request, so its fields are not
 * one flat union: rules come first in priority order, each carrying the URL
 * params its conditions match on and its target's own dynamic fields, then
 * the default target — `null` while the default is still a draft.
 */
export type OgdRuleSetFields = {
  rules: Array<{
    id: string;
    /** URL query params the rule's conditions read (context ones read none). */
    params: string[];
    target: { type: string; id: string };
    fields: OgdImageField[];
  }>;
  default: { target: { type: string; id: string }; fields: OgdImageField[] } | null;
};

export type PostTypeOption = {
  name: string;
  label: string;
  description?: string;
  /** Pill shown on the template list card (e.g. "WooCommerce"). */
  badge?: string;
};

export type RuntimeConfig = {
  restUrl: string;
  apiUrl: string;
  cdnUrl: string;
  nonce: string;
  apiKey: string;
};

/** Laravel cursor pagination response from the cloud API. */
export type CursorPage<T> = {
  data: T[];
  next_cursor?: string | null;
  /** API resources wrap the paginator, nesting the cursor inside `meta`. */
  meta?: { next_cursor?: string | null };
};

export type CartBannerMapEntry = {
  attr_key: string;
  /** Source key, `custom`, or `''` (image default). */
  key: string;
  /** Static value used when `key` is `custom`. */
  value?: string;
};

/** CartBounty assignment stored on the banner: one email + one position. */
export type CartBountyAssignment = {
  /** CartBounty automation step key (0 = First email). */
  email: number;
  /** Template position key (see CartBountyIntegration::PLACEMENTS). */
  placement: string;
};

/** Abandoned Cart Lite assignment (position only). */
export type WcapAssignment = {
  position: string;
};

export type CartBanner = {
  id: string;
  name: string;
  /** SaaS image id — the canvas's, slideshow's, or rule set's own id. */
  image_id: string;
  /** `IMAGE_TYPE_CANVAS` (1), `IMAGE_TYPE_SLIDESHOW` (2), or `IMAGE_TYPE_RULE_SET` (3). */
  image_type: number;
  image_name: string;
  /** Canvas variants only: the variant canvas id (for the fields endpoint). */
  variant_id?: string;
  /** Canvas variants only: the slug rendered as `?_variant={slug}` on `/c/{image_id}`. */
  variant_slug?: string;
  /** Canvas dimensions only; 0 for slideshows and rule sets. */
  width: number;
  height: number;
  /** `recovery`, `none`, or a URL. */
  link: string;
  display_width: number;
  /** Spacing above the image in emails (px, 0–200). */
  margin_top?: number;
  /** Spacing below the image in emails (px, 0–200). */
  margin_bottom?: number;
  /** Corner rounding in px (0–40; 0 = sharp corners). */
  border_radius?: number;
  map: CartBannerMapEntry[];
  /** CartBounty email assignment, or null when the banner is unused there. */
  cartbounty?: CartBountyAssignment | null;
  /** Abandoned Cart Lite assignment. */
  wcap?: WcapAssignment | null;
  created_at: string;
  updated_at: string;
};

export type CartBannerSource = {
  key: string;
  label: string;
  group: string;
  /** `text` or `image`. */
  type: string;
};

/** CartBounty automation email listed for the assignment dialog. */
export type CartBountyEmail = {
  id: number;
  name: string;
  enabled: boolean;
};

/** CartBounty banner position listed for the assignment dialog. */
export type CartBountyPlacement = {
  value: string;
  label: string;
};

/** Integration slugs — single source for the plain-text ids, mirroring the PHP integrations' ::slug() values. */
export const INTEGRATION_SLUG_FUNNELKIT = "funnelkit";
export const INTEGRATION_SLUG_CARTBOUNTY = "cartbounty";
export const INTEGRATION_SLUG_WCAP = "wcap";

/** The integrations a "Use in …" dialog can target. */
export type IntegrationMode =
  | typeof INTEGRATION_SLUG_FUNNELKIT
  | typeof INTEGRATION_SLUG_CARTBOUNTY
  | typeof INTEGRATION_SLUG_WCAP;

export type IntegrationStatus = {
  slug: string;
  label: string;
  available: boolean;
  active: boolean;
  note: string;
  /** CartBounty: automation emails and banner positions for its dialog. */
  emails?: CartBountyEmail[];
  placements?: CartBountyPlacement[];
};

export type CartBannersPayload = {
  data: CartBanner[];
  sources: CartBannerSource[];
  integrations: IntegrationStatus[];
};

export interface User {
  id: number;
  name: string;
  email: string;
}

declare global {
  interface Window {
    ogdynamicAdmin: RuntimeConfig;
  }
}
