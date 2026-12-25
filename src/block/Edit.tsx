import { createElement, Fragment, useEffect, useMemo, useRef, useState, useSyncExternalStore } from "@wordpress/element";
import { __ } from "@wordpress/i18n";
import { select } from "@wordpress/data";
import type { BlockEditProps } from "@wordpress/blocks";
import {
  InspectorControls,
  MediaUpload,
  useBlockProps,
} from "@wordpress/block-editor";
import {
  Button,
  ComboboxControl,
  Notice,
  PanelBody,
  Placeholder,
  SelectControl,
  Spinner,
  TextControl,
} from "@wordpress/components";
import {
  errorMessage,
  fetchImages,
  generateImage,
  getImageListSnapshot,
  loadImageFields,
  loadMoreImages,
  subscribeToImageList,
} from "./api";
import { buildQuery, cleanParams, normalizeSavedQuery, renderUrl } from "./query";
import {
  IMAGE_TYPE_CANVAS,
  IMAGE_TYPE_RULE_SET,
  IMAGE_TYPE_SLIDESHOW,
  type BlockAttributes,
  type BlockParams,
  type OgdCanvasVariant,
  type OgdImageField,
  type OgdImageRow,
} from "./types";

const config = window.ogdynamicBlock ?? {
  cdnUrl: "",
  connected: false,
  settingsUrl: "",
};

const formatOptions: { label: string; value: string }[] = [
  { label: "PNG", value: "png" },
  { label: "WebP", value: "webp" },
  { label: "JPEG", value: "jpeg" },
];

function currentPostId(): number {
  const editor = select("core/editor") as
    | { getCurrentPostId?: () => number | string | null }
    | undefined;
  const id = Number(editor?.getCurrentPostId?.() ?? 0);

  return Number.isFinite(id) ? id : 0;
}

function useImageList() {
  return useSyncExternalStore(subscribeToImageList, getImageListSnapshot);
}

function imageDescription(image: OgdImageRow): string {
  if (image.type === IMAGE_TYPE_SLIDESHOW) {
    return __("Animated GIF", "ogdynamic");
  }

  if (image.type === IMAGE_TYPE_RULE_SET) {
    return __("Rule-based image", "ogdynamic");
  }

  const { width, height } = image.imageable ?? {};

  return width && height ? `${width}×${height}` : __("Canvas", "ogdynamic");
}

function imageTypeDescription(type: number): string {
  if (type === IMAGE_TYPE_SLIDESHOW) {
    return __("Animated GIF", "ogdynamic");
  }

  if (type === IMAGE_TYPE_RULE_SET) {
    return __("Rule-based image", "ogdynamic");
  }

  return __("Canvas", "ogdynamic");
}

function fieldLabel(field: OgdImageField): string {
  let label = field.name;

  if (field.type === "image") {
    label += ` (${__("image URL", "ogdynamic")})`;
  } else if (field.type === "param") {
    label += ` (${__("rule param", "ogdynamic")})`;
  }

  if (field.frames?.length) {
    label += ` (${__("frames", "ogdynamic")} ${field.frames.join(", ")})`;
  }

  return label;
}

// How close to the bottom of the suggestion list the next image page
// loads, in pixels.
const LOAD_MORE_THRESHOLD = 40;

// Delay before checking a freshly opened or appended suggestion list, so
// short pages can chain before the user reaches for the scrollbar.
const OPEN_CHECK_DELAY_MS = 300;

type ImageOption = {
  label: string;
  value: string;
  description?: string;
  badge?: string;
  indent?: boolean;
};

type ImageComboboxProps = {
  label: string;
  value: string;
  options: ImageOption[];
  onChange: (id: string) => void;
};

/**
 * ComboboxControl wired for the paged image list: the next cursor page
 * loads when the suggestion list is scrolled near its end, or when the
 * open list is too short to scroll at all. Canvas variants are nested
 * under their base canvas as indented rows with a Variant badge.
 */
function ImageCombobox({
  label,
  value,
  options,
  onChange,
}: ImageComboboxProps) {
  const wrapperRef = useRef<HTMLDivElement>(null);
  // Preserves the user's scroll position across page appends: captured
  // when a page load triggers, reapplied once the append settles —
  // ComboboxControl auto-selects the first suggestion after the list
  // changes, which scrolls the viewport back to the top.
  const scrollAnchor = useRef<{ top: number; height: number } | null>(null);

  function restoreScrollAnchor(): void {
    const anchor = scrollAnchor.current;
    if (!anchor) {
      return;
    }

    scrollAnchor.current = null;

    const el = wrapperRef.current?.querySelector<HTMLElement>(
      ".components-form-token-field__suggestions-list",
    );

    if (el) {
      el.scrollTop = anchor.top + (el.scrollHeight - anchor.height);
    }
  }

  function checkLoadMore(): void {
    const el = wrapperRef.current?.querySelector<HTMLElement>(
      ".components-form-token-field__suggestions-list",
    );

    // No suggestion list means the dropdown is closed.
    if (!el) {
      return;
    }

    // Fires when scrolled near the bottom, or when the list is too short
    // to scroll (otherwise a small first page could never load more).
    if (
      el.scrollTop + el.clientHeight >=
        el.scrollHeight - LOAD_MORE_THRESHOLD ||
      el.scrollHeight <= el.clientHeight
    ) {
      if (loadMoreImages()) {
        scrollAnchor.current = { top: el.scrollTop, height: el.scrollHeight };
      }
    }
  }

  // Scroll events do not bubble, but a capture listener still sees the
  // inline suggestion list scrolling.
  useEffect(() => {
    const wrapper = wrapperRef.current;
    if (!wrapper) {
      return undefined;
    }

    const onScroll = (event: Event) => {
      if (
        event.target instanceof HTMLElement &&
        event.target.classList.contains(
          "components-form-token-field__suggestions-list",
        )
      ) {
        checkLoadMore();
      }
    };

    wrapper.addEventListener("scroll", onScroll, true);
    return () => wrapper.removeEventListener("scroll", onScroll, true);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // After a page appends, re-anchor the viewport and keep chaining while
  // the open list is still too short to scroll; runs harmlessly while
  // the dropdown is closed.
  useEffect(() => {
    const timer = window.setTimeout(() => {
      restoreScrollAnchor();
      checkLoadMore();
    }, OPEN_CHECK_DELAY_MS);
    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [options.length]);

  return (
    <div
      ref={wrapperRef}
      onFocusCapture={() => {
        window.setTimeout(() => {
          restoreScrollAnchor();
          checkLoadMore();
        }, OPEN_CHECK_DELAY_MS);
      }}
    >
      <ComboboxControl
        __next40pxDefaultSize
        label={label}
        value={value}
        options={options}
        __experimentalRenderItem={({ item }) => {
          const option = item as ImageOption;

          return (
            <span
              className={
                option.indent
                  ? "ogd-block__option ogd-block__option--indent"
                  : "ogd-block__option"
              }
            >
              <span className="ogd-block__option-label">{option.label}</span>
              {option.badge && (
                <span className="ogd-block__option-badge">{option.badge}</span>
              )}
              {option.description && (
                <span className="ogd-block__option-description">
                  {option.description}
                </span>
              )}
            </span>
          );
        }}
        onChange={(id) => {
          if (id !== null) {
            onChange(id);
          }
        }}
      />
    </div>
  );
}

export default function Edit({
  attributes,
  setAttributes,
}: BlockEditProps<BlockAttributes>) {
  const {
    canvasId,
    canvasName,
    params,
    alt,
    attachmentId,
    imageUrl,
    savedQuery,
    width,
    height,
    format,
  } = attributes;

  const imageType = Number(attributes.imageType) || IMAGE_TYPE_CANVAS;
  const variantId = attributes.variantId ?? "";
  const variantSlug = attributes.variantSlug ?? "";

  const blockProps = useBlockProps({ className: "ogd-block" });

  // The paged image list lives in a shared store so every block
  // instance in the editor reads (and pages) the same data.
  const imageList = useImageList();
  const images = imageList.images;
  const listLoading = imageList.loading;
  const listError = imageList.error ?? "";

  const [fields, setFields] = useState<OgdImageField[]>([]);
  const [fieldsLoading, setFieldsLoading] = useState(false);
  const [fieldsError, setFieldsError] = useState("");
  const [fieldsRevision, setFieldsRevision] = useState(0);
  const forceFields = useRef(false);

  // Field values being typed. They only reach the block attributes (and so
  // the preview URL) on blur, which avoids a re-render of the image per key.
  const [drafts, setDrafts] = useState<BlockParams>(params);

  const [loadedUrl, setLoadedUrl] = useState("");
  const [failedUrl, setFailedUrl] = useState("");

  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState("");

  useEffect(() => {
    if (config.connected) {
      fetchImages();
    }
  }, []);

  const selectedImage = useMemo(
    () => images.find((image) => image.id === canvasId),
    [images, canvasId],
  );

  const selectedVariant = useMemo(() => {
    if (
      imageType !== IMAGE_TYPE_CANVAS ||
      (variantId === "" && variantSlug === "")
    ) {
      return null;
    }

    const variants = selectedImage?.imageable?.variants ?? [];

    return (
      variants.find((variant) => variant.id === variantId) ??
      variants.find((variant) => variant.variant_slug === variantSlug) ??
      null
    );
  }, [imageType, selectedImage, variantId, variantSlug]);

  const resolvedVariantId =
    imageType === IMAGE_TYPE_CANVAS ? variantId || selectedVariant?.id || "" : "";

  // Keep saved/reopened images in sync with the loaded list metadata: a
  // renamed variant slug is re-resolved from the family's variants, and a
  // saved image row refreshes its type/name once paging reaches it.
  useEffect(() => {
    if (!canvasId || !selectedImage) {
      return;
    }

    if (
      selectedImage.type === IMAGE_TYPE_CANVAS &&
      (variantId !== "" || variantSlug !== "")
    ) {
      const variants = selectedImage.imageable?.variants ?? [];
      const variant =
        variants.find((item) => item.id === variantId) ??
        variants.find((item) => item.variant_slug === variantSlug);

      if (!variant) {
        return;
      }

      const updates: Partial<BlockAttributes> = {};

      if (variant.id !== variantId) {
        updates.variantId = variant.id;
      }

      if (variant.variant_slug !== variantSlug) {
        updates.variantSlug = variant.variant_slug;
      }

      if (selectedImage.type !== imageType) {
        updates.imageType = selectedImage.type;
      }

      if (selectedImage.name !== canvasName) {
        updates.canvasName = selectedImage.name;
      }

      if (Object.keys(updates).length > 0) {
        setAttributes(updates);
      }

      return;
    }

    const updates: Partial<BlockAttributes> = {};

    if (selectedImage.type !== imageType) {
      updates.imageType = selectedImage.type;
    }

    if (selectedImage.name !== canvasName) {
      updates.canvasName = selectedImage.name;
    }

    if (Object.keys(updates).length > 0) {
      setAttributes(updates);
    }
  }, [
    canvasId,
    canvasName,
    imageType,
    selectedImage,
    setAttributes,
    variantId,
    variantSlug,
  ]);

  useEffect(() => {
    setFields([]);
    setFieldsError("");

    if (canvasId === "") {
      setFieldsLoading(false);
      return undefined;
    }

    const force = forceFields.current;
    forceFields.current = false;
    let active = true;

    setFieldsLoading(true);

    loadImageFields(
      {
        id: canvasId,
        type: imageType,
        variantId: resolvedVariantId,
      },
      force,
    )
      .then((loaded) => {
        if (active) {
          setFields(loaded);
        }
      })
      .catch((error: unknown) => {
        if (active) {
          setFieldsError(
            errorMessage(
              error,
              __("The image fields could not be loaded.", "ogdynamic"),
            ),
          );
        }
      })
      .finally(() => {
        if (active) {
          setFieldsLoading(false);
        }
      });

    return () => {
      active = false;
    };
  }, [canvasId, fieldsRevision, imageType, resolvedVariantId]);

  // Keep the inputs in sync when the attributes change from outside
  // (undo/redo, image switch).
  useEffect(() => {
    setDrafts(params);
  }, [params]);

  const previewUrl = useMemo(
    () =>
      canvasId === ""
        ? ""
        : renderUrl(
            config.cdnUrl,
            canvasId,
            params,
            format,
            imageType,
            variantSlug,
          ),
    [canvasId, format, imageType, params, variantSlug],
  );

  const currentQuery = useMemo(
    () => buildQuery(params, format, imageType, variantSlug),
    [format, imageType, params, variantSlug],
  );
  const isSaved =
    attachmentId > 0 && normalizeSavedQuery(savedQuery) === currentQuery;
  const previewLoading =
    previewUrl !== "" && loadedUrl !== previewUrl && failedUrl !== previewUrl;
  const previewFailed = previewUrl !== "" && failedUrl === previewUrl;

  const privateCanvasWarning =
    imageType === IMAGE_TYPE_CANVAS &&
    selectedImage?.type === IMAGE_TYPE_CANVAS &&
    !!selectedImage.imageable?.status &&
    selectedImage.imageable.status !== "public";

  const selectedValue = variantId || selectedVariant?.id || canvasId;

  const imageOptions = useMemo(() => {
    const options: ImageOption[] = [
      { label: __("Select an image", "ogdynamic"), value: "" },
    ];

    for (const image of images) {
      options.push({
        label: image.name,
        value: image.id,
        description: imageDescription(image),
        badge:
          image.type === IMAGE_TYPE_CANVAS &&
          !!image.imageable?.status &&
          image.imageable.status !== "public"
            ? __("Private", "ogdynamic")
            : undefined,
      });

      // Canvas variants nest under their base in the same dropdown.
      if (image.type !== IMAGE_TYPE_CANVAS) {
        continue;
      }

      for (const variant of image.imageable?.variants ?? []) {
        options.push({
          label: variant.name,
          value: variant.id,
          description: image.name,
          badge: __("Variant", "ogdynamic"),
          indent: true,
        });
      }
    }

    // Keep a saved image/design selectable even if it left the loaded page.
    if (
      selectedValue !== "" &&
      !options.some((option) => option.value === selectedValue)
    ) {
      options.splice(1, 0, {
        label: canvasName || selectedValue,
        value: selectedValue,
        description:
          variantId !== "" || selectedVariant !== null
            ? __("Variant", "ogdynamic")
            : imageTypeDescription(imageType),
      });
    }

    return options;
  }, [
    canvasName,
    imageType,
    images,
    selectedValue,
    selectedVariant,
    variantId,
  ]);

  function findVariant(
    id: string,
  ): { base: OgdImageRow; variant: OgdCanvasVariant } | undefined {
    if (id === "") {
      return undefined;
    }

    for (const image of images) {
      const variant = image.imageable?.variants?.find(
        (item) => item.id === id,
      );

      if (variant) {
        return { base: image, variant };
      }
    }

    return undefined;
  }

  function selectImage(id: string) {
    if (id === "") {
      setDrafts({});
      setAttributes({
        canvasId: "",
        canvasName: "",
        imageType: IMAGE_TYPE_CANVAS,
        variantId: "",
        variantSlug: "",
        width: 0,
        height: 0,
        params: {},
        attachmentId: 0,
        imageUrl: "",
        savedQuery: "",
        savedAt: "",
      });
      setSaveError("");
      return;
    }

    const match = findVariant(id);

    if (match) {
      const { base, variant } = match;

      setDrafts({});
      setAttributes({
        canvasId: base.id,
        canvasName: base.name,
        imageType: base.type,
        variantId: variant.id,
        variantSlug: variant.variant_slug,
        width: variant.width ?? base.imageable?.width ?? 0,
        height: variant.height ?? base.imageable?.height ?? 0,
        params: {},
        attachmentId: 0,
        imageUrl: "",
        savedQuery: "",
        savedAt: "",
      });
      setSaveError("");
      return;
    }

    const picked = images.find((image) => image.id === id);

    if (!picked) {
      return;
    }

    setDrafts({});
    setAttributes({
      canvasId: picked.id,
      canvasName: picked.name,
      imageType: picked.type,
      variantId: "",
      variantSlug: "",
      width:
        picked.type === IMAGE_TYPE_CANVAS
          ? picked.imageable?.width ?? 0
          : 0,
      height:
        picked.type === IMAGE_TYPE_CANVAS
          ? picked.imageable?.height ?? 0
          : 0,
      params: {},
      attachmentId: 0,
      imageUrl: "",
      savedQuery: "",
      savedAt: "",
    });
    setSaveError("");
  }

  function commit(next: BlockParams) {
    const cleaned = cleanParams(next);

    // Compare like-for-like: currentQuery includes the format/design, so
    // the candidate query must too — otherwise a no-op blur with a non-PNG
    // format or variant always looks changed and writes spurious attrs.
    if (buildQuery(cleaned, format, imageType, variantSlug) !== currentQuery) {
      setAttributes({ params: cleaned });
    }
  }

  function setDraft(field: string, value: string) {
    setDrafts((current) => ({ ...current, [field]: value }));
  }

  function commitField(field: string, value: string) {
    const next = { ...drafts, [field]: value };

    setDrafts(next);
    commit(next);
  }

  async function save() {
    // Include anything still focused/typed so the saved image matches the inputs.
    const next = cleanParams(drafts);
    const nextQuery = buildQuery(next, format, imageType, variantSlug);
    const activeVariantId =
      imageType === IMAGE_TYPE_CANVAS
        ? variantId || selectedVariant?.id || ""
        : "";
    const activeVariantSlug =
      imageType === IMAGE_TYPE_CANVAS
        ? variantSlug || selectedVariant?.variant_slug || ""
        : "";

    setSaving(true);
    setSaveError("");

    try {
      const image = await generateImage({
        imageId: canvasId,
        imageType,
        imageName: canvasName || selectedImage?.name || "",
        variantId: activeVariantId,
        variantSlug: activeVariantSlug,
        params: next,
        postId: currentPostId(),
        alt,
        format,
      });

      setAttributes({
        params: next,
        attachmentId: image.attachment_id,
        imageUrl: image.url,
        width: image.width || attributes.width,
        height: image.height || attributes.height,
        savedQuery: nextQuery,
        savedAt: new Date().toISOString(),
      });
    } catch (error) {
      setSaveError(
        errorMessage(error, __("The image could not be saved.", "ogdynamic")),
      );
    } finally {
      setSaving(false);
    }
  }

  function renderField(field: OgdImageField) {
    const value = drafts[field.field] ?? "";
    const label = fieldLabel(field);

    if (field.type === "image") {
      return (
        <div className="ogd-block__field" key={field.field}>
          <TextControl
            __nextHasNoMarginBottom
            label={label}
            type="url"
            value={value}
            placeholder={field.default ?? "https://"}
            onChange={(next: string) => setDraft(field.field, next)}
            onBlur={() => commitField(field.field, value)}
          />
          <MediaUpload
            allowedTypes={["image"]}
            onSelect={(media: { url?: string }) =>
              commitField(field.field, media.url ?? "")
            }
            render={({ open }: { open: () => void }) => (
              <Button variant="secondary" size="small" onClick={open}>
                {__("Choose from media library", "ogdynamic")}
              </Button>
            )}
          />
        </div>
      );
    }

    return (
      <div className="ogd-block__field" key={field.field}>
        <TextControl
          __nextHasNoMarginBottom
          label={label}
          value={value}
          placeholder={field.default ?? ""}
          onChange={(next: string) => setDraft(field.field, next)}
          onBlur={() => commitField(field.field, value)}
        />
      </div>
    );
  }

  const notConnected = !config.connected;

  return (
    <Fragment>
      <InspectorControls>
        <PanelBody title={__("Image", "ogdynamic")} initialOpen>
          {notConnected ? (
            <Notice status="warning" isDismissible={false}>
              {__("ogdynamic is not connected.", "ogdynamic")}{" "}
              {config.settingsUrl !== "" && (
                <a href={config.settingsUrl}>{__("Connect now", "ogdynamic")}</a>
              )}
            </Notice>
          ) : (
            <Fragment>
              <ImageCombobox
                label={__("Image", "ogdynamic")}
                value={selectedValue}
                options={imageOptions}
                onChange={selectImage}
              />
              <Button
                variant="tertiary"
                size="small"
                disabled={listLoading}
                onClick={() => {
                  fetchImages(true);

                  // Re-fetch the selected image's fields too so changes made
                  // in the ogdynamic studio show up without switching images.
                  if (canvasId !== "") {
                    forceFields.current = true;
                    setFieldsRevision((current) => current + 1);
                  }
                }}
              >
                {listLoading
                  ? __("Loading…", "ogdynamic")
                  : __("Refresh images", "ogdynamic")}
              </Button>
              {listError !== "" && (
                <Notice status="error" isDismissible={false}>
                  {listError}
                </Notice>
              )}
            </Fragment>
          )}
          {privateCanvasWarning && (
            <Notice status="warning" isDismissible={false}>
              {__(
                "This canvas is not public, so it cannot render images.",
                "ogdynamic",
              )}
            </Notice>
          )}
        </PanelBody>

        {canvasId !== "" && (
          <PanelBody title={__("Dynamic fields", "ogdynamic")} initialOpen>
            {fieldsLoading && <Spinner />}
            {!fieldsLoading && fields.length === 0 && fieldsError === "" && (
              <p>{__("This image has no dynamic fields.", "ogdynamic")}</p>
            )}
            {!fieldsLoading && fields.map(renderField)}
            {fieldsError !== "" && (
              <Notice status="error" isDismissible={false}>
                {fieldsError}
              </Notice>
            )}
            {!fieldsLoading && fields.length > 0 && (
              <p className="ogd-block__hint">
                {__("The preview updates when you leave a field.", "ogdynamic")}
              </p>
            )}
          </PanelBody>
        )}

        {canvasId !== "" && (
          <PanelBody title={__("Output", "ogdynamic")} initialOpen>
            {imageType === IMAGE_TYPE_SLIDESHOW ? (
              <p className="ogd-block__hint">
                {__(
                  "Slideshows always render as an animated GIF.",
                  "ogdynamic",
                )}
              </p>
            ) : (
              <SelectControl
                __nextHasNoMarginBottom
                label={__("Image format", "ogdynamic")}
                value={format}
                onChange={(next: string) => setAttributes({ format: next })}
                options={formatOptions}
              />
            )}
            <TextControl
              __nextHasNoMarginBottom
              label={__("Alt text", "ogdynamic")}
              value={alt}
              onChange={(next: string) => setAttributes({ alt: next })}
            />
            <div className="ogd-block__actions">
              <Button
                variant="primary"
                isBusy={saving}
                disabled={saving || isSaved || privateCanvasWarning}
                onClick={save}
              >
                {saving
                  ? __("Saving…", "ogdynamic")
                  : isSaved
                    ? __("Saved to media library", "ogdynamic")
                    : __("Generate", "ogdynamic")}
              </Button>
            </div>
            {saveError !== "" && (
              <Notice status="error" isDismissible={false}>
                {saveError}
              </Notice>
            )}
            {attachmentId > 0 && imageUrl !== "" && (
              <p className="ogd-block__hint">
                <a href={imageUrl} target="_blank" rel="noreferrer">
                  {__("View saved image", "ogdynamic")}
                </a>
              </p>
            )}
          </PanelBody>
        )}
      </InspectorControls>

      <figure {...blockProps}>
        {canvasId === "" ? (
          <Placeholder
            icon="format-image"
            label={__("ogdynamic Image", "ogdynamic")}
            instructions={
              notConnected
                ? __(
                    "Connect ogdynamic to choose one of your images.",
                    "ogdynamic",
                  )
                : __(
                    "Select an image in the block settings, then fill in its fields.",
                    "ogdynamic",
                  )
            }
          >
            {!notConnected && (
              <ImageCombobox
                label={__("Image", "ogdynamic")}
                value={selectedValue}
                options={imageOptions}
                onChange={selectImage}
              />
            )}
            {listError !== "" && (
              <Notice status="error" isDismissible={false}>
                {listError}
              </Notice>
            )}
          </Placeholder>
        ) : (
          <div className="ogd-block__preview">
            <img
              key={previewUrl}
              src={previewUrl}
              alt={alt}
              width={width > 0 ? width : undefined}
              height={height > 0 ? height : undefined}
              onLoad={() => setLoadedUrl(previewUrl)}
              onError={() => setFailedUrl(previewUrl)}
            />
            {previewLoading && (
              <div className="ogd-block__overlay">
                <Spinner />
              </div>
            )}
            {previewFailed && (
              <div className="ogd-block__overlay ogd-block__overlay--error">
                {__(
                  "The preview could not be rendered. Make sure the image is available and its canvas is public.",
                  "ogdynamic",
                )}
              </div>
            )}
            <span
              className={`ogd-block__badge${isSaved ? " ogd-block__badge--saved" : ""}`}
            >
              {isSaved
                ? __("Saved", "ogdynamic")
                : attachmentId > 0
                  ? __("Unsaved changes", "ogdynamic")
                  : __("Not saved yet", "ogdynamic")}
            </span>
          </div>
        )}
      </figure>
    </Fragment>
  );
}
