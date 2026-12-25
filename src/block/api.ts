import apiFetch from "@wordpress/api-fetch";
import { __ } from "@wordpress/i18n";
import {
  IMAGE_TYPE_RULE_SET,
  IMAGE_TYPE_SLIDESHOW,
  type BlockParams,
  type GeneratedImage,
  type OgdImageField,
  type OgdImageRow,
  type OgdRuleSetFields,
} from "./types";

type ApiData<T> = { data: T };

// The proxy passes through the cloud API's Laravel cursor pagination.
type ImagePage = {
  data: OgdImageRow[];
  next_cursor: string | null;
};

// The image list is shared by every block instance in the editor and
// paged lazily: page one loads up front, further pages load when the
// picker's suggestion list is scrolled near its end.
type ImageListState = {
  images: OgdImageRow[];
  nextCursor: string | null;
  loading: boolean;
  loadingMore: boolean;
  error: string | null;
};

let imageListState: ImageListState = {
  images: [],
  nextCursor: null,
  loading: false,
  loadingMore: false,
  error: null,
};

const imageListListeners = new Set<() => void>();

// Bumped on every forced refresh so in-flight page requests can tell
// they have been superseded.
let imageListEpoch = 0;

function setImageListState(patch: Partial<ImageListState>): void {
  imageListState = { ...imageListState, ...patch };
  imageListListeners.forEach((listener) => listener());
}

export function subscribeToImageList(listener: () => void): () => void {
  imageListListeners.add(listener);
  return () => imageListListeners.delete(listener);
}

export function getImageListSnapshot(): ImageListState {
  return imageListState;
}

function fetchImagePage(cursor: string | null, epoch: number): Promise<void> {
  return apiFetch<ImagePage>({
    path:
      "ogdynamic/v1/block/images" +
      (cursor ? `?cursor=${encodeURIComponent(cursor)}` : ""),
  }).then((payload) => {
    if (epoch !== imageListEpoch) {
      return;
    }

    const items = Array.isArray(payload.data) ? payload.data : [];
    const seen = new Set(imageListState.images.map((image) => image.id));

    setImageListState({
      images: [
        ...imageListState.images,
        ...items.filter((image) => !seen.has(image.id)),
      ],
      // An empty page means the cursor is unreliable — stop paging.
      nextCursor: items.length > 0 ? payload.next_cursor : null,
    });
  });
}

/** Fetches page one of the image list (no-op when already loaded). */
export function fetchImages(force = false): void {
  if (imageListState.loading) {
    return;
  }

  if (
    !force &&
    (imageListState.images.length > 0 || imageListState.error !== null)
  ) {
    return;
  }

  imageListEpoch += 1;
  const epoch = imageListEpoch;

  setImageListState({
    images: [],
    nextCursor: null,
    loading: true,
    error: null,
  });

  fetchImagePage(null, epoch)
    .catch((error: unknown) => {
      if (epoch === imageListEpoch) {
        setImageListState({
          error: errorMessage(
            error,
            __("Your images could not be loaded.", "ogdynamic"),
          ),
        });
      }
    })
    .finally(() => {
      if (epoch === imageListEpoch) {
        setImageListState({ loading: false });
      }
    });
}

/** Appends the next cursor page; returns false while loading or exhausted. */
export function loadMoreImages(): boolean {
  if (
    imageListState.loading ||
    imageListState.loadingMore ||
    imageListState.nextCursor === null
  ) {
    return false;
  }

  const epoch = imageListEpoch;
  const cursor = imageListState.nextCursor;

  setImageListState({ loadingMore: true });

  fetchImagePage(cursor, epoch)
    .catch(() => {
      // Keep the loaded list and cursor; scrolling retries the page.
    })
    .finally(() => {
      if (epoch === imageListEpoch) {
        setImageListState({ loadingMore: false });
      }
    });

  return true;
}

function imageFieldsPath(id: string, type: number, variantId: string): string {
  const encoded = encodeURIComponent(id);

  if (type === IMAGE_TYPE_RULE_SET) {
    return `ogdynamic/v1/block/rule-sets/${encoded}/fields`;
  }

  if (type === IMAGE_TYPE_SLIDESHOW) {
    return `ogdynamic/v1/block/slideshows/${encoded}/fields`;
  }

  const query = variantId
    ? `?variant=${encodeURIComponent(variantId)}`
    : "";

  return `ogdynamic/v1/block/canvases/${encoded}/fields${query}`;
}

/**
 * Flattens the rule set's per-outcome contract into one mappable field
 * list: every rule's condition params (as `param` fields) followed by its
 * target's dynamic fields — rules in priority order — then the default
 * target's fields. Deduped by query key: the render URL carries one value
 * per key no matter which outcome serves the request.
 */
export function flattenRuleSetFields(data?: OgdRuleSetFields): OgdImageField[] {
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

// Image fields rarely change while an editor session is open, so each
// design's list is fetched once and shared by every block instance.
const fieldRequests = new Map<string, Promise<OgdImageField[]>>();

export function loadImageFields(
  input: { id: string; type: number; variantId?: string },
  force = false,
): Promise<OgdImageField[]> {
  const variantId = input.variantId ?? "";
  const key = `${input.type}:${input.id}:${variantId}`;
  let request = fieldRequests.get(key);

  if (force || !request) {
    request = apiFetch<ApiData<OgdImageField[] | OgdRuleSetFields>>({
      path: imageFieldsPath(input.id, input.type, variantId),
    })
      .then((payload) => {
        if (input.type === IMAGE_TYPE_RULE_SET) {
          return flattenRuleSetFields(payload.data as OgdRuleSetFields | undefined);
        }

        return Array.isArray(payload.data) ? payload.data : [];
      })
      .catch((error: unknown) => {
        fieldRequests.delete(key);
        throw error;
      });

    fieldRequests.set(key, request);
  }

  return request;
}

export function generateImage(input: {
  imageId: string;
  imageType: number;
  imageName: string;
  variantId: string;
  variantSlug: string;
  params: BlockParams;
  postId: number;
  alt: string;
  format: string;
}): Promise<GeneratedImage> {
  return apiFetch<ApiData<GeneratedImage>>({
    path: "ogdynamic/v1/block/generate",
    method: "POST",
    data: {
      image_id: input.imageId,
      image_type: input.imageType,
      image_name: input.imageName,
      variant_id: input.variantId,
      variant_slug: input.variantSlug,
      params: input.params,
      post_id: input.postId,
      alt: input.alt,
      format: input.format,
    },
  }).then((payload) => payload.data);
}

export function errorMessage(error: unknown, fallback: string): string {
  if (error && typeof error === "object" && "message" in error) {
    const message = (error as { message?: unknown }).message;

    if (typeof message === "string" && message !== "") {
      return message;
    }
  }

  return fallback;
}
