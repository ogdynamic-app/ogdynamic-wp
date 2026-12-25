/**
 * Shared TypeScript types for the ogdynamic admin app.
 */

/* -------------------------------------------------------------------------- */
/* Runtime & transport                                                        */
/* -------------------------------------------------------------------------- */

export type RuntimeConfig = {
  restUrl: string;
  apiUrl: string;
  cdnUrl: string;
  nonce: string;
  apiKey: string;
};

/** Options for a WordPress REST request via `useOgdApi`. */
export type RequestOptions = {
  method?: string;
  body?: unknown;
};

/** Error body returned by the plugin's WordPress REST endpoints. */
export type RestErrorResponse = {
  message?: string;
  data?: {
    params?: Record<string, string>;
    details?: Record<string, { message?: string }>;
  };
};

/** Error body returned by the ogdynamic cloud API. */
export type ApiErrorResponse = {
  message?: string;
};

/** Response envelope carrying a `data` payload. */
export type ApiResponse<T> = {
  data: T;
};

/** Response envelope whose `data` payload may be absent (fields endpoints). */
export type OptionalApiResponse<T> = {
  data?: T;
};

/** Delete endpoints answer an empty `data` list. */
export type DeleteResponse = {
  data: [];
};

/** Laravel cursor pagination response from the cloud API. */
export type CursorPage<T> = {
  data: T[];
  next_cursor?: string | null;
  /** API resources wrap the paginator, nesting the cursor inside `meta`. */
  meta?: { next_cursor?: string | null };
};

export type ConnectionResponse = {
  data: {
    connected: boolean;
    api_key: string;
  };
};

export type OAuthStartResponse = {
  data: {
    authorize_url: string;
  };
};

export interface User {
  id: number;
  name: string;
  email: string;
}

/* -------------------------------------------------------------------------- */
/* Billing                                                                      */
/* -------------------------------------------------------------------------- */

/** The account's current subscription plan (the `plan` of `GET v1/billing`). */
export type BillingPlan = {
  /** Internal plan code, e.g. `pro`. */
  code: string;
  /** Display name, e.g. `Pro`. */
  name: string;
  /** Billing interval, e.g. `monthly` or `yearly`. */
  interval: string;
  /** Price in minor units — 4900 with currency `USD` is $49.00. */
  price: number;
  /** ISO 4217 currency code, e.g. `USD`. */
  currency: string;
  /** Subscription status, e.g. `active`. */
  status: string;
  /** Whether the plan currently grants access to paid features. */
  grants_access: boolean;
  /** ISO 8601 start of the current billing period. */
  current_period_start_at: string;
  /** ISO 8601 end of the current billing period. */
  current_period_end_at: string;
};

/**
 * `GET v1/billing` — the bare object (no `data` wrapper); `plan` is null
 * while the account is on no plan.
 */
export type BillingResponse = {
  plan: BillingPlan | null;
};

/* -------------------------------------------------------------------------- */
/* Templates                                                                  */
/* -------------------------------------------------------------------------- */

export type PostTypeOption = {
  name: string;
  label: string;
  description?: string;
  /** Pill shown on the template list card (e.g. "WooCommerce"). */
  badge?: string;
};

export type TemplatesResponse = {
  data: PostTypeOption[];
  templates: string[];
};

/** A mappable image/template field shown in the mapping form. */
export type FieldOption = {
  key: string;
  label: string;
  type?: string;
  /** Slideshow fields: 1-based frame positions carrying the field. */
  frames?: number[];
};

export type MappingSourceOption = {
  key: string;
  label: string;
  /** Dropdown section the source is listed under (e.g. its ACF field group). */
  group?: string;
  /** Pill shown next to the label (e.g. "ACF"). */
  badge?: string;
  multi?: boolean;
};

export type TemplateMappingEntry = {
  attr_key: string;
  key: string;
};

export type TemplateMapping = {
  template_id: string;
  width: number;
  height: number;
  map: TemplateMappingEntry[];
};

export type TemplateDetailResponse = {
  data: Partial<TemplateMapping>;
  sources: MappingSourceOption[];
};

/* -------------------------------------------------------------------------- */
/* Canvases & images                                                          */
/* -------------------------------------------------------------------------- */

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

/** A canvas variant row paired with the base canvas it belongs to. */
export type OgdCanvasVariantMatch = {
  base: OgdImageRow;
  variant: OgdCanvasVariant;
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

/* -------------------------------------------------------------------------- */
/* Cart banners                                                               */
/* -------------------------------------------------------------------------- */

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

/** Editable banner form state (string inputs for numeric settings). */
export type CartBannerForm = {
  name: string;
  image_id: string;
  image_type: number;
  image_name: string;
  /** Canvas variant: its canvas id (for the fields endpoint). */
  variant_id: string;
  /** Canvas variant: its slug (`?_variant={slug}` on the render URL). */
  variant_slug: string;
  width: number;
  height: number;
  link_mode: string;
  link_url: string;
  display_width: number;
  margin_top: string;
  margin_bottom: string;
  border_radius: string;
  map: CartBannerMapEntry[];
};

/**
 * Body for creating/updating a cart banner. Omitted optional keys preserve
 * the saved values on PUT (the assignment/style keys are optional because
 * the usage dialogs omit them deliberately).
 */
export type CartBannerSavePayload = {
  name: string;
  image_id: string;
  image_type: number;
  image_name: string;
  variant_id?: string;
  variant_slug?: string;
  width: number;
  height: number;
  link: string;
  display_width: number;
  /** Spacing above the image in emails (px, 0–200). */
  margin_top?: number;
  /** Spacing below the image in emails (px, 0–200). */
  margin_bottom?: number;
  /** Corner rounding in px (0–40; 0 = sharp corners). */
  border_radius?: number;
  map: CartBannerMapEntry[];
  /** CartBounty email assignment, or null when unused there. */
  cartbounty?: CartBountyAssignment | null;
  /** Abandoned Cart Lite assignment. */
  wcap?: WcapAssignment | null;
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

/** The fields needed to build a banner preview URL. */
export type BannerPreviewSource = {
  image_id: string;
  image_type?: number;
  variant_slug?: string;
};

/** Integrations a banner is concretely wired into, shown as card badges. */
export type BannerIntegration = {
  label: string;
  detail: string;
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

/* -------------------------------------------------------------------------- */
/* Form controls                                                              */
/* -------------------------------------------------------------------------- */

/** Option rendered by the native select input. */
export type SelectInputOption = {
  label: string;
  value: string | boolean | number;
};

/** Option rendered by the searchable select (combobox) input. */
export type SearchableSelectOption = {
  label: string;
  value: string;
  group?: string;
  /** Secondary line rendered beneath the label (e.g. canvas dimensions). */
  description?: string;
  /** Pill rendered next to the label (e.g. "Recommended"). */
  badge?: string;
  /** Renders the row indented beneath the option it belongs to (variants). */
  indent?: boolean;
};

/** A contiguous run of searchable select options sharing a group name. */
export type SearchableSelectOptionGroup = {
  name: string | null;
  options: SearchableSelectOption[];
};

declare global {
  interface Window {
    ogdynamicAdmin: RuntimeConfig;
  }
}
