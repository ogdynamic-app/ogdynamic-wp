import { IMAGE_TYPE_CANVAS, IMAGE_TYPE_RULE_SET, IMAGE_TYPE_SLIDESHOW } from "./types";

/**
 * Preview URL for a banner: the plain image render with its designed
 * default field values. No recipient data is substituted — placeholder
 * person/product values in previews mislead users into thinking they are
 * real content. Personalization applies when the email is sent.
 *
 * The CDN path depends on the image type: `/c/` canvas, `/g/` slideshow
 * GIF, `/r/` rule set — same flat query params for all three.
 */
export function bannerPreviewUrl(
  banner: { image_id: string; image_type?: number },
): string {
  const type = banner.image_type ?? IMAGE_TYPE_CANVAS;
  const path =
    type === IMAGE_TYPE_SLIDESHOW
      ? "g"
      : type === IMAGE_TYPE_RULE_SET
        ? "r"
        : "c";

  return `${window.ogdynamicAdmin.cdnUrl}${path}/${banner.image_id}`;
}
