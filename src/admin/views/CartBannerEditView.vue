<script setup lang="ts">
import { computed, reactive, ref, shallowRef, watch, onMounted } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import type {
  ApiResponse,
  CartBanner,
  CartBannerForm,
  CartBannerSavePayload,
  CartBannerSource,
  CartBannersPayload,
  CursorPage,
  DeleteResponse,
  FieldOption,
  OgdCanvasVariantMatch,
  OgdImageField,
  OgdImageRow,
  OgdRuleSetFields,
  OptionalApiResponse,
  SearchableSelectOption,
  SelectInputOption,
} from "../types";
import {
  IMAGE_TYPE_CANVAS,
  IMAGE_TYPE_RULE_SET,
  IMAGE_TYPE_SLIDESHOW,
  imageTypeLabel,
} from "../types";
import { useOgdApi } from "../composables/useOgdApi";
import { useOgdCloudApi } from "../composables/useOgdCloudApi";
import { useLoadingAnnouncement } from "../composables/useLoadingAnnouncement";
import { bannerPreviewUrl } from "../bannerPreview";
import FormField from "../components/forms/FormField.vue";
import TextInput from "../components/forms/TextInput.vue";
import SelectInput from "../components/forms/SelectInput.vue";
import SearchableSelectInput from "../components/forms/SearchableSelectInput.vue";
import AppButton from "../components/AppButton.vue";

const route = useRoute();
const router = useRouter();

const wordpressApi = useOgdApi();
const saveApi = useOgdApi();
const deleteApi = useOgdApi();
const cloudApi = useOgdCloudApi();

const isNew = computed(() => route.params.id === "new");
const bannerId = computed(() => String(route.params.id || ""));

const isLoading = ref(true);
const loadingAnnouncement = useLoadingAnnouncement(() =>
  isLoading.value ? "Loading banner…" : "",
);
const bannerExists = ref(false);
const success = ref("");

const sources = shallowRef<CartBannerSource[]>([]);

// One picker for every SaaS image type: canvases, slideshows (GIFs), and
// rule sets — `v1/images` lists them all, keyed by the id each renders on.
const images = shallowRef<OgdImageRow[]>([]);
const imageFields = shallowRef<OgdImageField[]>([]);
const imageListFailed = ref(false);

// Cursor pagination: the selector lists page one, then loads more as the
// dropdown list is scrolled to its end.
const nextCursor = ref<string | null>(null);
const loadingMoreImages = ref(false);
const hasMoreImages = computed(() => nextCursor.value !== null);
const imagesLoading = ref(false);
const fieldsLoading = ref(false);
const fieldsError = ref("");

const linkModes: SelectInputOption[] = [
  { value: "recovery", label: "Cart recovery link" },
  { value: "none", label: "No link" },
  { value: "custom", label: "Custom URL…" },
];

const formPayload = reactive<CartBannerForm>({
  name: "",
  image_id: "",
  image_type: IMAGE_TYPE_CANVAS,
  image_name: "",
  variant_id: "",
  variant_slug: "",
  width: 0,
  height: 0,
  link_mode: "recovery",
  link_url: "",
  display_width: 600,
  margin_top: "0",
  margin_bottom: "0",
  border_radius: "0",
  map: [],
});

function clampMargin(value: string): number {
  return Math.max(0, Math.min(200, Number.parseInt(value, 10) || 0));
}

function clampRadius(value: string): number {
  return Math.max(0, Math.min(40, Number.parseInt(value, 10) || 0));
}

/** Preview mirrors the banner's email look: capped width + corner style. */
const previewStyle = computed<Record<string, string>>(() => ({
  display: "block",
  width: "100%",
  maxWidth: `${Math.max(100, Math.min(1200, Number(formPayload.display_width) || 600))}px`,
  height: "auto",
  borderRadius: `${clampRadius(formPayload.border_radius)}px`,
  margin: "0 auto",
}));

let imageRequestSeq = 0;

const appUrl = computed(() =>
  window.ogdynamicAdmin.apiUrl.replace(/\/?api\/?$/, ""),
);
const createCanvasUrl = computed(() => `${appUrl.value}/canvases/create`);
const editCanvasUrl = computed(() => {
  // A variant is its own canvas row in the studio — edit the design the
  // banner actually renders.
  const canvasId = formPayload.variant_id || formPayload.image_id;

  return canvasId ? `${appUrl.value}/canvases/${canvasId}/edit` : "";
});

/** The selected image's list row — carries its type, name, and canvas status. */
const selectedImage = computed(() =>
  images.value.find((image) => image.id === formPayload.image_id),
);

// Only public canvases render. Slideshows and rule sets do not expose a
// publish status, so the warning applies to canvases alone.
const privateCanvasWarning = computed(() => {
  const image = selectedImage.value;

  return (
    image?.type === IMAGE_TYPE_CANVAS &&
    !!image.imageable?.status &&
    image.imageable.status !== "public"
  );
});

const fields = computed<FieldOption[]>(() =>
  imageFields.value.map((field) => ({
    key: field.field,
    label: field.name,
    type: field.type,
    frames: field.frames,
  })),
);

function imageDescription(image: OgdImageRow): string {
  if (image.type === IMAGE_TYPE_SLIDESHOW) {
    return "Animated GIF";
  }
  if (image.type === IMAGE_TYPE_RULE_SET) {
    return "Rule-based image";
  }

  const { width, height } = image.imageable ?? {};

  return width && height ? `${width}×${height}` : "Canvas";
}

const selectorOptions = computed<SearchableSelectOption[]>(() => {
  const options: SearchableSelectOption[] = [];

  for (const image of images.value) {
    options.push({
      label: image.name,
      value: image.id,
      description: imageDescription(image),
      badge:
        image.type === IMAGE_TYPE_CANVAS &&
        image.imageable?.status &&
        image.imageable.status !== "public"
          ? "Private"
          : undefined,
    });

    // A canvas's variant designs nest under it in the same dropdown — one
    // option per variant, its value the variant's own id (the base canvas
    // is the option without them).
    if (image.type !== IMAGE_TYPE_CANVAS) {
      continue;
    }

    for (const variant of image.imageable?.variants ?? []) {
      options.push({
        label: variant.name,
        value: variant.id,
        description: image.name,
        badge: "Variant",
        indent: true,
      });
    }
  }

  // The picker's current value: the selected variant's id, or the image's
  // own id when the base design is used.
  const selectedValue = formPayload.variant_id || formPayload.image_id;

  // A saved banner can point at an image the list has not paged to yet —
  // fall back to the banner's stored name and type so the selector still
  // displays it. Once paging reaches the image, the list entry wins.
  if (selectedValue && !options.some((option) => option.value === selectedValue)) {
    options.unshift({
      label: formPayload.image_name || "Image",
      value: selectedValue,
      description: imageTypeLabel(formPayload.image_type).toLowerCase(),
    });
  }

  return [{ label: "Select your image", value: "" }, ...options];
});

/** A variant row and the canvas row it belongs to. */
function findVariant(variantId: string): OgdCanvasVariantMatch | undefined {
  if (!variantId) {
    return undefined;
  }

  for (const image of images.value) {
    const variant = image.imageable?.variants?.find(
      (item) => item.id === variantId,
    );

    if (variant) {
      return { base: image, variant };
    }
  }

  return undefined;
}

// Picker value: the selected variant's own id, else the image's id. A
// variant selection stores the base canvas as `image_id` plus the variant's
// id and slug — the render URL is `/c/{image_id}?_variant={slug}`.
const imageSelection = computed({
  get: () => formPayload.variant_id || formPayload.image_id,
  set: (value: string) => {
    if (!value) {
      formPayload.image_id = "";
      formPayload.variant_id = "";
      formPayload.variant_slug = "";
      return;
    }

    const match = findVariant(value);

    if (match) {
      const { base, variant } = match;

      formPayload.image_id = base.id;
      formPayload.image_type = base.type;
      formPayload.image_name = base.name;
      formPayload.variant_id = variant.id;
      formPayload.variant_slug = variant.variant_slug;
      formPayload.width = base.imageable?.width ?? 0;
      formPayload.height = base.imageable?.height ?? 0;
      return;
    }

    if (images.value.some((image) => image.id === value)) {
      formPayload.image_id = value;
      formPayload.variant_id = "";
      formPayload.variant_slug = "";
      applyImageMeta(value);
    }
    // Any other id (the fallback option of a banner paged past the list)
    // keeps the record's stored values.
  },
});

const sourceOptions = computed<SearchableSelectOption[]>(() => [
  { value: "", label: "Do not override" },
  ...sources.value.map((source) => ({
    value: source.key,
    label: source.label,
    group: source.group,
    badge: source.type === "image" ? "Image" : undefined,
  })),
  { value: "custom", label: "Custom text…", group: "Custom" },
]);

const previewUrl = computed(() =>
  formPayload.image_id
    ? bannerPreviewUrl({
        image_id: formPayload.image_id,
        image_type: formPayload.image_type,
        variant_slug: formPayload.variant_slug,
      })
    : "",
);

// An image-type canvas field only renders when its value is a URL, so
// mapping it to a text source (or vice versa) is almost always a mistake.
const imageFieldMismatches = computed(() =>
  formPayload.map
    .map((entry) => {
      const field = fields.value.find((item) => item.key === entry.attr_key);
      if (!field) {
        return null;
      }

      const source = sources.value.find((item) => item.key === entry.key);
      if (!source) {
        return null;
      }

      const isImageField = field.type === "image";
      const isImageSource = source.type === "image";

      return isImageField !== isImageSource ? field.label : null;
    })
    .filter((label): label is string => label !== null),
);

const fieldMap = computed(() => {
  return (key: string) =>
    formPayload.map.find((map) => map.attr_key === key)?.key || "";
});

const fieldValue = computed(() => {
  return (key: string) =>
    formPayload.map.find((map) => map.attr_key === key)?.value || "";
});

watch(
  [() => formPayload.image_id, () => formPayload.variant_id],
  async () => {
    success.value = "";
    await loadSelectedImage();
  },
);

/** Blanks the form back to the fresh-create state (router reuse on id change). */
function resetForm() {
  bannerExists.value = false;
  success.value = "";
  formPayload.name = "";
  formPayload.image_id = "";
  formPayload.image_type = IMAGE_TYPE_CANVAS;
  formPayload.image_name = "";
  formPayload.variant_id = "";
  formPayload.variant_slug = "";
  formPayload.width = 0;
  formPayload.height = 0;
  formPayload.link_mode = "recovery";
  formPayload.link_url = "";
  formPayload.display_width = 600;
  formPayload.margin_top = "0";
  formPayload.margin_bottom = "0";
  formPayload.border_radius = "0";
  formPayload.map = [];
}

async function loadBanner() {
  const payload = await wordpressApi.request<CartBannersPayload>(
    "cart-banners",
  );

  sources.value = payload.sources ?? [];

  if (isNew.value) {
    return;
  }

  const banner = (payload.data ?? []).find(
    (item) => item.id === bannerId.value,
  );

  if (!banner) {
    // Blank the form — a stale previous banner must never stay editable
    // under an id with no record (saving it would overwrite whatever
    // banner that id does hold).
    resetForm();
    bannerExists.value = false;
    return;
  }

  bannerExists.value = true;
  formPayload.name = banner.name;
  formPayload.image_id = banner.image_id;
  formPayload.image_type = banner.image_type ?? IMAGE_TYPE_CANVAS;
  formPayload.image_name = banner.image_name;
  formPayload.variant_id = banner.variant_id ?? "";
  formPayload.variant_slug = banner.variant_slug ?? "";
  formPayload.width = banner.width;
  formPayload.height = banner.height;
  formPayload.display_width = banner.display_width || 600;
  formPayload.margin_top = String(banner.margin_top ?? 0);
  formPayload.margin_bottom = String(banner.margin_bottom ?? 0);
  formPayload.border_radius = String(banner.border_radius ?? 0);
  formPayload.map = (banner.map ?? []).map((entry) => ({ ...entry }));

  if (banner.link === "recovery" || banner.link === "none") {
    formPayload.link_mode = banner.link;
    formPayload.link_url = "";
  } else {
    formPayload.link_mode = "custom";
    formPayload.link_url = banner.link;
  }
}

// The router reuses this component when only the id segment changes — the
// post-create replace and any id-to-id navigation. Reload the banner (or
// blank the form for a fresh create) so the view never shows the previous
// banner's data.
watch(bannerId, async (id) => {
  if (id === "new") {
    resetForm();
    return;
  }

  try {
    await loadBanner();
  } catch {
    // Error handled by the API error state.
  }
});

async function loadImages() {
  imageListFailed.value = false;
  // Drop the stale cursor while refetching so a concurrent load-more
  // cannot append old pages to the fresh list.
  nextCursor.value = null;

  imagesLoading.value = true;

  try {
    // `imageable` is opt-in on the listing — without the include the rows
    // carry only id/type/name, and the picker loses canvas dimensions and
    // the private badge. `imageable.variants` additionally nests each
    // canvas's variant designs in its card (and loads the card too).
    const payload = await cloudApi.request<CursorPage<OgdImageRow>>(
      "v1/images?include=imageable.variants",
    );
    images.value = Array.isArray(payload.data) ? payload.data : [];
    nextCursor.value = readCursor(payload);
    // The banner may have loaded before the list — refresh its meta now.
    applyImageMeta(formPayload.image_id);
    applyVariantMeta();
  } catch {
    imageListFailed.value = true;
  } finally {
    imagesLoading.value = false;
  }
}

/** Appends the next cursor page to the image list (infinite scroll). */
async function loadMoreImages() {
  if (loadingMoreImages.value || nextCursor.value === null) {
    return;
  }

  loadingMoreImages.value = true;

  try {
    const payload = await cloudApi.request<CursorPage<OgdImageRow>>(
      `v1/images?include=imageable.variants&cursor=${encodeURIComponent(nextCursor.value)}`,
    );
    const items = Array.isArray(payload.data) ? payload.data : [];
    const known = new Set(images.value.map((item) => item.id));

    images.value = [
      ...images.value,
      ...items.filter((item) => !known.has(item.id)),
    ];

    // An empty page means the cursor is unreliable — stop paging.
    nextCursor.value = items.length > 0 ? readCursor(payload) : null;
    applyVariantMeta();
  } catch {
    // Keep the loaded list and cursor; scrolling retries the page.
  } finally {
    loadingMoreImages.value = false;
  }
}

function readCursor<T>(payload: CursorPage<T>): string | null {
  // Laravel puts the cursor at the top level, but API resources nest the
  // paginator inside `meta` — accept both shapes.
  const cursor = payload.next_cursor ?? payload.meta?.next_cursor ?? null;

  return typeof cursor === "string" && cursor !== "" ? cursor : null;
}

/**
 * Copies the selected image's list row into the form: name, type, and —
 * for canvases — dimensions. Rows without a loaded entry (a saved banner
 * pointing past the paged list) keep the banner's stored values.
 */
function applyImageMeta(imageId: string) {
  const image = images.value.find((item) => item.id === imageId);

  if (!image) {
    return;
  }

  formPayload.image_type = image.type;
  formPayload.image_name = image.name;
  formPayload.width =
    image.type === IMAGE_TYPE_CANVAS ? image.imageable?.width ?? 0 : 0;
  formPayload.height =
    image.type === IMAGE_TYPE_CANVAS ? image.imageable?.height ?? 0 : 0;
}

/**
 * Re-syncs a saved banner's variant from the loaded rows: resolves a
 * slug-only record's variant id, and refreshes the slug when the design's
 * slug was renamed in the studio since the banner was saved — the record's
 * slug is what the render URL selects, so a rename would otherwise render
 * the base design.
 */
function applyVariantMeta() {
  if (!formPayload.variant_id && !formPayload.variant_slug) {
    return;
  }

  const base = images.value.find((image) => image.id === formPayload.image_id);
  const variants = base?.imageable?.variants ?? [];
  const variant =
    variants.find((item) => item.id === formPayload.variant_id) ??
    variants.find((item) => item.variant_slug === formPayload.variant_slug);

  if (!variant) {
    return;
  }

  formPayload.variant_id = variant.id;
  formPayload.variant_slug = variant.variant_slug;
}

/**
 * Flattens the rule set's per-outcome contract into one mappable field
 * list: every rule's condition params (as `param` fields) followed by its
 * target's dynamic fields — rules in priority order — then the default
 * target's fields. Deduped by query key: the render URL carries one value
 * per key no matter which outcome serves the request, so a key set once
 * reaches the params and fields of whichever outcome matches.
 */
function flattenRuleSetFields(data?: OgdRuleSetFields): OgdImageField[] {
  if (!data) {
    return [];
  }

  const fields: OgdImageField[] = [];
  const seen = new Set<string>();

  const add = (field: OgdImageField) => {
    if (seen.has(field.field)) {
      return;
    }

    seen.add(field.field);
    fields.push(field);
  };

  for (const rule of data.rules ?? []) {
    for (const param of rule.params ?? []) {
      add({ field: param, name: param, type: "param", default: null });
    }

    for (const field of rule.fields ?? []) {
      add(field);
    }
  }

  for (const field of data.default?.fields ?? []) {
    add(field);
  }

  return fields;
}

async function loadSelectedImage() {
  const seq = ++imageRequestSeq;
  fieldsError.value = "";

  const imageId = formPayload.image_id;

  if (!imageId) {
    imageFields.value = [];
    formPayload.image_type = IMAGE_TYPE_CANVAS;
    formPayload.image_name = "";
    formPayload.width = 0;
    formPayload.height = 0;
    // Any in-flight request is now stale (seq was bumped above) and must
    // not own the loading state of the empty selection.
    fieldsLoading.value = false;
    return;
  }

  fieldsLoading.value = true;

  try {
    // Fields live on per-type endpoints. The selected row carries the type;
    // a saved banner pointing past the paged list falls back to its stored
    // type. A canvas variant answers its own design's layers through the
    // base canvas's endpoint, selected by the variant's id.
    const imageType = selectedImage.value?.type ?? formPayload.image_type;
    const variantId = formPayload.variant_id;
    let nextFields: OgdImageField[];

    if (imageType === IMAGE_TYPE_RULE_SET) {
      const payload = await cloudApi.request<
        OptionalApiResponse<OgdRuleSetFields>
      >(`v1/rule-sets/${imageId}/fields`);

      nextFields = flattenRuleSetFields(payload.data);
    } else if (imageType === IMAGE_TYPE_CANVAS && variantId) {
      const payload = await cloudApi.request<
        OptionalApiResponse<OgdImageField[]>
      >(
        `v1/canvases/${imageId}/fields?variant=${encodeURIComponent(variantId)}`,
      );

      nextFields = Array.isArray(payload.data) ? payload.data : [];
    } else {
      // Canvas layers and the slideshow frames' union both answer a flat
      // field list nested under `data`.
      const path =
        imageType === IMAGE_TYPE_SLIDESHOW
          ? `v1/slideshows/${imageId}/fields`
          : `v1/canvases/${imageId}/fields`;
      const payload = await cloudApi.request<
        OptionalApiResponse<OgdImageField[]>
      >(path);

      nextFields = Array.isArray(payload.data) ? payload.data : [];
    }

    if (seq !== imageRequestSeq) {
      return;
    }

    imageFields.value = nextFields;
    applyImageMeta(imageId);
    syncFieldMap();
  } catch {
    if (seq === imageRequestSeq) {
      // Keep the previously loaded fields; surface the failure in the banner.
      fieldsError.value = cloudApi.error.value || "Request failed.";
    }
  } finally {
    if (seq === imageRequestSeq) {
      fieldsLoading.value = false;
    }
  }
}

function setFieldMapValue(attrKey: string, key: string) {
  const map = formPayload.map.find((entry) => entry.attr_key === attrKey);

  if (map) {
    map.key = key;
    if (key !== "custom") {
      delete map.value;
    }
  } else {
    formPayload.map.push({ attr_key: attrKey, key });
  }
}

function setFieldValue(attrKey: string, value: string) {
  const map = formPayload.map.find((entry) => entry.attr_key === attrKey);

  if (map) {
    map.value = value;
  }
}

function syncFieldMap() {
  // Drop entries for fields the selected image no longer has; keep
  // custom values only for entries still set to custom.
  const fieldKeys = new Set(fields.value.map((field) => field.key));
  formPayload.map = formPayload.map.filter(
    (entry) => fieldKeys.has(entry.attr_key),
  );

  for (const field of fields.value) {
    if (formPayload.map.some((entry) => entry.attr_key === field.key)) continue;

    const source = findMatchingSource(field);
    if (source) {
      formPayload.map.push({ attr_key: field.key, key: source.key });
    }
  }
}

function findMatchingSource(
  field: FieldOption,
): CartBannerSource | undefined {
  const normalizedField = normalizeMappingKey(field.key);
  const normalizedLabel = normalizeMappingKey(field.label);
  const fieldKeys = [normalizedField, normalizedLabel].filter(Boolean);

  return sources.value.find((source) => {
    const sourceKeys = [
      normalizeMappingKey(source.key),
      normalizeMappingKey(source.label),
    ];
    return fieldKeys.some(
      (fieldKey) =>
        sourceKeys.some(
          (sourceKey) =>
            sourceKey === fieldKey ||
            sourceKey.endsWith(fieldKey) ||
            fieldKey.endsWith(sourceKey),
        ),
    );
  });
}

function normalizeMappingKey(key: string): string {
  return key.replace(/url$/i, "").replace(/[^a-z0-9]/gi, "").toLowerCase();
}

function fieldInputId(key: string): string {
  return `ogd-banner-map-${key}`;
}

/** Field label with a hint about what the field expects. */
function fieldLabel(field: FieldOption): string {
  let label = field.label;

  if (field.type === "image") {
    label += " (image URL)";
  } else if (field.type === "param") {
    label += " (rule param)";
  }

  if (field.frames?.length) {
    label += ` (frames ${field.frames.join(", ")})`;
  }

  return label;
}

async function save() {
  success.value = "";

  const link =
    formPayload.link_mode === "custom"
      ? formPayload.link_url.trim()
      : formPayload.link_mode;

  const payload: CartBannerSavePayload = {
    name: formPayload.name.trim(),
    image_id: formPayload.image_id,
    image_type: formPayload.image_type,
    image_name: formPayload.image_name,
    variant_id: formPayload.variant_id,
    variant_slug: formPayload.variant_slug,
    width: formPayload.width,
    height: formPayload.height,
    link,
    display_width: Number(formPayload.display_width) || 600,
    margin_top: clampMargin(formPayload.margin_top),
    margin_bottom: clampMargin(formPayload.margin_bottom),
    border_radius: clampRadius(formPayload.border_radius),
    map: formPayload.map.filter((entry) => entry.key !== ""),
  };

  try {
    const response = await saveApi.request<ApiResponse<CartBanner>>(
      isNew.value ? "cart-banners" : `cart-banners/${bannerId.value}`,
      {
        method: isNew.value ? "POST" : "PUT",
        body: payload,
      },
    );

    bannerExists.value = true;
    success.value = isNew.value ? "Banner created." : "Banner updated.";

    if (isNew.value && response.data?.id) {
      await router.replace(`/cart-banners/${response.data.id}`);
    }
  } catch {
    // Error handled by API error state.
  }
}

const confirmingDelete = ref("");

async function remove() {
  if (confirmingDelete.value) {
    confirmingDelete.value = "";

    try {
      await deleteApi.request<DeleteResponse>(`cart-banners/${bannerId.value}`, {
        method: "DELETE",
      });
      await router.push("/cart-banners");
    } catch {
      // Error handled by API error state.
    }

    return;
  }

  confirmingDelete.value = "yes";
}

const canSave = computed(
  () =>
    formPayload.name.trim() !== "" &&
    formPayload.image_id !== "" &&
    !saveApi.loading.value,
);

onMounted(async () => {
  try {
    await Promise.all([loadImages(), loadBanner()]);
  } catch {
    // Errors handled individually.
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <section>
    <!-- Page heading and return navigation. -->
    <RouterLink
      class="ogd:mb-5 ogd:inline-flex ogd:text-sm! ogd:font-semibold! ogd:text-primary! ogd:hover:text-primary-hover!"
      to="/cart-banners"
    >
      Back to cart banners
    </RouterLink>

    <div
      class="ogd:flex ogd:flex-wrap ogd:items-end ogd:justify-between ogd:gap-4"
    >
      <h1
        class="ogd:m-0 ogd:font-display ogd:text-3xl ogd:font-bold ogd:tracking-[-0.03em] ogd:text-gray-900"
      >
        {{ isNew ? "Create Cart Banner" : "Edit Cart Banner" }}
      </h1>
    </div>
    <p
      class="ogd:mt-2 ogd:mb-6 ogd:max-w-140 ogd:text-[15px] ogd:leading-relaxed ogd:text-gray-500"
    >
      Map an ogdynamic image — canvas, slideshow, or rule set — to cart and
      customer data. The banner personalizes itself for every recipient when
      the recovery email is sent.
    </p>

    <!-- Polite live region: stays on the page; its text changes while the
         skeleton below loads (skeletons are hidden from assistive tech). -->
    <span class="ogd:sr-only" role="status">{{ loadingAnnouncement }}</span>

    <!-- Editor skeleton while the banner and image list load. -->
    <div
      v-if="isLoading"
      aria-busy="true"
      class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
    >
      <div class="ogd:motion-safe:animate-pulse" aria-hidden="true">
        <div class="ogd:h-4 ogd:w-28 ogd:rounded-md ogd:bg-gray-100"></div>
        <div class="ogd:mt-2 ogd:h-11 ogd:w-full ogd:rounded-xl ogd:bg-gray-100"></div>
        <div class="ogd:mt-5 ogd:h-4 ogd:w-20 ogd:rounded-md ogd:bg-gray-100"></div>
        <div class="ogd:mt-2 ogd:h-11 ogd:w-full ogd:rounded-xl ogd:bg-gray-100"></div>
      </div>
    </div>

    <div
      v-else
      class="ogd:grid ogd:grid-cols-[minmax(0,1.1fr)_minmax(420px,1.6fr)] ogd:gap-6 max-[1024px]:ogd:grid-cols-1"
    >
      <!-- Banner form. -->
      <div class="ogd:grid ogd:gap-4 ogd:self-start">
        <div
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <FormField label="Banner name" for-id="ogd-banner-name">
            <TextInput
              id="ogd-banner-name"
              v-model="formPayload.name"
              placeholder="Cart recovery hero"
            />
          </FormField>

          <FormField label="Image" for-id="ogd-banner-image">
            <SearchableSelectInput
              id="ogd-banner-image"
              v-model="imageSelection"
              :options="selectorOptions"
              :disabled="imagesLoading || fieldsLoading"
              :has-more="hasMoreImages"
              :loading-more="loadingMoreImages"
              placeholder="Search images"
              @load-more="loadMoreImages"
            />
          </FormField>

          <!-- Polite live region: the v-if box below is shown, not changed. -->
          <span class="ogd:sr-only" role="status">{{
            fieldsError && !imageListFailed ? fieldsError : ""
          }}</span>
          <div
            v-if="fieldsError && !imageListFailed"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
          >
            {{ fieldsError }}
          </div>
          <div
            v-if="imageListFailed"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-warning/25 ogd:bg-warning-soft ogd:px-3.5 ogd:py-3 ogd:text-[13px] ogd:text-warning-text"
          >
            Your images could not be loaded.
            <RouterLink
              class="ogd:font-semibold ogd:text-warning-text ogd:underline"
              to="/connection"
            >
              Reconnect your account
            </RouterLink>
            to refresh access.
          </div>
          <div
            v-if="privateCanvasWarning && selectedImage"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-warning/25 ogd:bg-warning-soft ogd:px-3.5 ogd:py-3 ogd:text-[13px] ogd:text-warning-text"
          >
            “{{ selectedImage.name }}” is
            {{ selectedImage.imageable?.status || "not public" }}. ogdynamic
            renders banner images only for public canvases — set it to public
            in the
            <a
              class="ogd:font-semibold ogd:text-warning-text ogd:underline"
              :href="editCanvasUrl || createCanvasUrl"
              target="_blank"
              rel="noreferrer"
            >
              canvas editor
            </a>
            or pick a different canvas.
          </div>
        </div>

        <!-- Field mapping form for the selected image. -->
        <div
          v-if="formPayload.image_id && fieldsLoading"
          aria-busy="true"
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <div class="ogd:motion-safe:animate-pulse" aria-hidden="true">
            <div class="ogd:h-5 ogd:w-36 ogd:rounded-md ogd:bg-gray-100"></div>
            <div class="ogd:mt-3 ogd:h-4 ogd:w-full ogd:rounded-md ogd:bg-gray-100"></div>
            <div class="ogd:mt-2 ogd:h-4 ogd:w-4/5 ogd:rounded-md ogd:bg-gray-100"></div>
            <div class="ogd:mt-5 ogd:grid ogd:gap-4">
              <div v-for="item in 3" :key="item">
                <div class="ogd:h-4 ogd:w-28 ogd:rounded-md ogd:bg-gray-100"></div>
                <div class="ogd:mt-2 ogd:h-10 ogd:w-full ogd:rounded-xl ogd:bg-gray-100"></div>
              </div>
            </div>
          </div>
        </div>

        <div
          v-else-if="formPayload.image_id"
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <h2
            class="ogd:m-0! ogd:font-display ogd:text-base ogd:font-bold ogd:text-gray-900"
          >
            Banner mapping
          </h2>
          <p
            v-if="fields.length"
            class="ogd:mt-2! ogd:mb-5 ogd:text-sm ogd:leading-relaxed ogd:text-gray-500"
          >
            Link each overridable field to recipient data. Unmapped fields
            keep the image default.
          </p>

          <div
            v-if="!fields.length"
            class="ogd:mt-4 ogd:mb-1 ogd:rounded-[14px] ogd:border ogd:border-gray-100 ogd:bg-gray-50 ogd:px-3.5 ogd:py-3 ogd:text-sm ogd:text-gray-500"
          >
            No mappable fields found for this image.
          </div>

          <div v-else class="ogd:grid ogd:gap-4">
            <div v-for="field in fields" :key="field.key">
              <FormField :label="fieldLabel(field)" :for-id="fieldInputId(field.key)">
                <SearchableSelectInput
                  :id="fieldInputId(field.key)"
                  :modelValue="fieldMap(field.key)"
                  :options="sourceOptions"
                  @update:model-value="
                    setFieldMapValue(field.key, $event as string)
                  "
                />
                <div v-if="fieldMap(field.key) === 'custom'" class="ogd:mt-2">
                  <TextInput
                    :modelValue="fieldValue(field.key)"
                    placeholder="Custom value for every recipient"
                    @update:model-value="
                      setFieldValue(field.key, String($event ?? ''))
                    "
                  />
                </div>
              </FormField>
            </div>
          </div>

          <div
            v-if="imageFieldMismatches.length"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-warning/25 ogd:bg-warning-soft ogd:px-3.5 ogd:py-3 ogd:text-[13px] ogd:text-warning-text"
          >
            {{ imageFieldMismatches.join(", ") }}
            {{ imageFieldMismatches.length === 1 ? "needs an image" : "need images" }}
            — image fields expect a URL (e.g. First product image) while text
            fields expect plain text.
          </div>
        </div>

        <!-- Link and sizing settings. -->
        <div
          v-if="formPayload.image_id"
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <h2
            class="ogd:m-0! ogd:font-display ogd:text-base ogd:font-bold ogd:text-gray-900"
          >
            Email settings
          </h2>
          <p class="ogd:mt-2! ogd:mb-5 ogd:text-sm ogd:text-gray-500">
            Where the banner click takes the recipient.
          </p>

          <FormField label="Banner link" for-id="ogd-banner-link">
            <SelectInput
              id="ogd-banner-link"
              v-model="formPayload.link_mode"
              :options="linkModes"
            />
          </FormField>

          <FormField
            v-if="formPayload.link_mode === 'custom'"
            label="Custom URL"
            for-id="ogd-banner-link-url"
            hint="The full URL the banner click opens."
          >
            <TextInput
              id="ogd-banner-link-url"
              v-model="formPayload.link_url"
              type="url"
              placeholder="https://example.com/offer"
            />
          </FormField>
        </div>
      </div>

      <!-- Live preview and actions. -->
      <div class="ogd:grid ogd:gap-4 ogd:self-start">
        <div
          v-if="formPayload.image_id"
          class="ogd:overflow-hidden ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white"
        >
          <div class="ogd:border-b ogd:border-gray-100 ogd:p-4">
            <h2
              class="ogd:m-0! ogd:font-display ogd:text-base ogd:font-bold ogd:text-gray-900"
            >
              Preview
            </h2>
            <p class="ogd:mt-1! ogd:mb-0! ogd:text-sm ogd:text-gray-500">
              {{ formPayload.image_name }} —
              {{ imageTypeLabel(formPayload.image_type).toLowerCase() }}
              defaults shown; recipient data applies when the email is sent
            </p>
          </div>
          <div class="ogd:bg-gray-50 ogd:p-3">
            <img
              v-if="previewUrl"
              :src="previewUrl"
              :alt="`${formPayload.name || 'Banner'} preview`"
              class="ogd:border! ogd:border-gray-100!"
              :style="previewStyle"
            />
          </div>
        </div>

        <!-- Banner style — mirrors on the preview above. -->
        <div
          v-if="formPayload.image_id"
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <h2
            class="ogd:m-0! ogd:font-display ogd:text-base ogd:font-bold ogd:text-gray-900"
          >
            Banner style
          </h2>
          <p class="ogd:mt-2! ogd:mb-5 ogd:text-sm ogd:text-gray-500">
            How the banner looks inside your emails — changes show in the
            preview above.
          </p>

          <FormField
            label="Corner radius (px)"
            for-id="ogd-banner-corner-radius"
            hint="Rounds the image corners; 0 keeps them sharp. Outlook always renders banners sharp."
          >
            <TextInput
              id="ogd-banner-corner-radius"
              v-model="formPayload.border_radius"
              type="number"
            />
          </FormField>

          <FormField
            label="Rendered width (px)"
            for-id="ogd-banner-width"
            hint="Display width inside the email — 600px fits every client."
          >
            <TextInput
              id="ogd-banner-width"
              v-model="formPayload.display_width"
              type="number"
            />
          </FormField>

          <FormField
            label="Spacing above (px)"
            for-id="ogd-banner-margin-top"
            hint="Empty space between the banner image and the content above it."
          >
            <TextInput
              id="ogd-banner-margin-top"
              v-model="formPayload.margin_top"
              type="number"
            />
          </FormField>

          <FormField
            label="Spacing below (px)"
            for-id="ogd-banner-margin-bottom"
            hint="Empty space between the banner image and the content below it."
          >
            <TextInput
              id="ogd-banner-margin-bottom"
              v-model="formPayload.margin_bottom"
              type="number"
            />
          </FormField>
        </div>

        <div
          class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
        >
          <div class="ogd:flex ogd:flex-wrap ogd:gap-2.5">
            <AppButton size="lg" :disabled="!canSave" @click="save">
              <svg
                class="ogd:size-4"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
              >
                <path
                  d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"
                />
                <polyline points="17 21 17 13 7 13 7 21" />
                <polyline points="7 3 7 8 15 8" />
              </svg>
              {{ saveApi.loading.value ? "Saving…" : isNew ? "Create Banner" : "Update Banner" }}
            </AppButton>
            <AppButton
              v-if="bannerExists"
              size="lg"
              :variant="confirmingDelete ? 'danger-solid' : 'danger'"
              :disabled="deleteApi.loading.value"
              @click="remove"
            >
              {{
                deleteApi.loading.value
                  ? "Deleting…"
                  : confirmingDelete
                    ? "Confirm delete"
                    : "Delete Banner"
              }}
            </AppButton>
          </div>

          <!-- Polite live region: the v-if boxes below are shown, not
               changed. -->
          <span class="ogd:sr-only" role="status">{{ saveApi.error.value }}</span>
          <span class="ogd:sr-only" role="status">{{ deleteApi.error.value }}</span>
          <span class="ogd:sr-only" role="status">{{ success }}</span>

          <div
            v-if="saveApi.error.value"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
          >
            {{ saveApi.error.value }}
          </div>
          <div
            v-if="deleteApi.error.value"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
          >
            {{ deleteApi.error.value }}
          </div>
          <div
            v-if="success"
            class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-success/25 ogd:bg-success-soft ogd:px-3.5 ogd:py-3 ogd:text-success-text"
          >
            {{ success }}
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
