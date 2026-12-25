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
  format = "",
  imageType = IMAGE_TYPE_CANVAS,
  variantSlug = "",
): string {
  const search = new URLSearchParams();
  const clean = cleanParams(withVariant(params, imageType, variantSlug));

  Object.keys(clean).forEach((key) => search.append(key, clean[key]));

  // PNG is the render service default, so `_format` is only sent when the
  // format differs — keeps saved queries stable for default blocks.
  // Slideshows always serve their animated GIF, so the format is ignored.
  // The reserved `_format` survives URL normalization (WordPress HTTP
  // percent-encodes the brackets in the legacy `config[format]` key).
  if (imageType !== IMAGE_TYPE_SLIDESHOW && format !== "" && format !== "png") {
    search.append("_format", format);
  }

  return search.toString();
}

/**
 * Maps the `config[format]` (URL-encoded by URLSearchParams) saved by older
 * block versions to `_format`, so a reopen doesn't report "Unsaved changes".
 */
export function normalizeSavedQuery(query: string): string {
  return query.replace(
    /(^|&)(?:config(?:%5B|\[)format(?:%5D|\]))=/g,
    "$1_format=",
  );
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
  format = "",
  imageType = IMAGE_TYPE_CANVAS,
  variantSlug = "",
): string {
  const query = buildQuery(params, format, imageType, variantSlug);
  const base = `${cdnUrl.replace(/\/?$/, "/")}${imagePath(imageType)}/${encodeURIComponent(imageId)}`;

  return query === "" ? base : `${base}?${query}`;
}
