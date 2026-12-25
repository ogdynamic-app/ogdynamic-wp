export type BlockParams = Record<string, string>;

export const IMAGE_TYPE_CANVAS = 1;
export const IMAGE_TYPE_SLIDESHOW = 2;
export const IMAGE_TYPE_RULE_SET = 3;

export type BlockAttributes = {
  canvasId: string;
  canvasName: string;
  imageType: number;
  variantId: string;
  variantSlug: string;
  params: BlockParams;
  width: number;
  height: number;
  format: string;
  alt: string;
  attachmentId: number;
  imageUrl: string;
  savedQuery: string;
  savedAt: string;
};

export type OgdCanvasVariant = {
  id: string;
  parent_id: string;
  name: string;
  variant_slug: string;
  width?: number;
  height?: number;
  status?: string | null;
};

export type OgdImageRow = {
  id: string;
  type: number;
  name: string;
  imageable?: {
    id?: string;
    width?: number;
    height?: number;
    status?: string | null;
    canvas_id?: string;
    loop_count?: number;
    name?: string;
    updated_at?: string;
    variants?: OgdCanvasVariant[] | null;
  } | null;
};

export type OgdImageField = {
  field: string;
  name: string;
  type: string;
  default: string | null;
  frames?: number[];
};

export type OgdRuleSetFields = {
  rules: Array<{
    id: string;
    params: string[];
    target: { type: string; id: string };
    fields: OgdImageField[];
  }>;
  default: { target: { type: string; id: string }; fields: OgdImageField[] } | null;
};

export type GeneratedImage = {
  attachment_id: number;
  url: string;
  width: number;
  height: number;
  reused: boolean;
};

export type BlockRuntimeConfig = {
  cdnUrl: string;
  connected: boolean;
  settingsUrl: string;
};

declare global {
  interface Window {
    ogdynamicBlock?: BlockRuntimeConfig;
  }
}
