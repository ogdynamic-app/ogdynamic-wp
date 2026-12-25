import { IMAGE_TYPE_CANVAS, IMAGE_TYPE_RULE_SET, IMAGE_TYPE_SLIDESHOW } from "./types";

/**
 * Preview URL for a banner: the plain image render with its designed
 * default field values. No recipient data is substituted — placeholder
 * person/product values in previews mislead users into thinking they are
 * real content. Personalization applies when the email is sent.
 *
 * The CDN path depends on the image type: `/c/` canvas, `/g/` slideshow
 * GIF, `/r/` rule set — same flat query params for all three. A canvas
 * banner pointing at a variant design rides on the base canvas's URL as
 * `?_variant={slug}`.
 */
export function bannerPreviewUrl(banner: {
  image_id: string;
  image_type?: number;
  variant_slug?: string;
}): string {
  const type = banner.image_type ?? IMAGE_TYPE_CANVAS;
  const path =
    type === IMAGE_TYPE_SLIDESHOW
      ? "g"
      : type === IMAGE_TYPE_RULE_SET
        ? "r"
        : "c";

  const url = `${window.ogdynamicAdmin.cdnUrl}${path}/${banner.image_id}`;

  if (type === IMAGE_TYPE_CANVAS && banner.variant_slug) {
    return `${url}?_variant=${encodeURIComponent(banner.variant_slug)}`;
  }

  return url;
}
