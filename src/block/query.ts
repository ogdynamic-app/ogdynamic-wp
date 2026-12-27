import {
  IMAGE_TYPE_CANVAS,
  IMAGE_TYPE_RULE_SET,
  IMAGE_TYPE_SLIDESHOW,
  type BlockParams,
} from "./types";

/** Drops empty values so image defaults apply, and sorts keys for stable URLs. */
export function cleanParams(params: BlockParams): BlockParams {
  const clean: BlockParams = {};

  Object.keys(params)
    .sort()
    .forEach((key) => {
      const value = (params[key] ?? "").trim();

      if (value !== "") {
        clean[key] = value;
      }
    });

  return clean;
}

function withVariant(
  params: BlockParams,
  imageType: number,
  variantSlug: string,
): BlockParams {
  if (imageType === IMAGE_TYPE_CANVAS && variantSlug !== "") {
    return { ...params, _variant: variantSlug };
  }

  return params;
}

export function buildQuery(
  params: BlockParams,
  imageType = IMAGE_TYPE_CANVAS,
  variantSlug = "",
): string {
  const search = new URLSearchParams();
  const clean = cleanParams(withVariant(params, imageType, variantSlug));

  Object.keys(clean).forEach((key) => search.append(key, clean[key]));

  return search.toString();
}

function imagePath(imageType: number): string {
  if (imageType === IMAGE_TYPE_SLIDESHOW) {
    return "g";
  }

  if (imageType === IMAGE_TYPE_RULE_SET) {
    return "r";
  }

  return "c";
}

export function renderUrl(
  cdnUrl: string,
  imageId: string,
  params: BlockParams,
  imageType = IMAGE_TYPE_CANVAS,
  variantSlug = "",
): string {
  const query = buildQuery(params, imageType, variantSlug);
  const base = `${cdnUrl.replace(/\/?$/, "/")}${imagePath(imageType)}/${encodeURIComponent(imageId)}`;

  return query === "" ? base : `${base}?${query}`;
}
