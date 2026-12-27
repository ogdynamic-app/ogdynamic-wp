<script setup lang="ts">
/**
 * Static feature overview card (the connection page's "What you can do"
 * grid). One place for the card chrome so views stop repeating the chip,
 * title, and description markup: the shared SVG wrapper lives here, so each
 * card only supplies the icon's inner shapes through the `icon` slot.
 * `accent` is a full Tailwind class string (chip background + text color) —
 * keep the classes literal so the scanner picks them up.
 */
defineProps<{
  title: string;
  description: string;
  /** Full Tailwind class string for the icon chip (background + text color). */
  accent: string;
}>();
</script>

<template>
  <div class="ogd:rounded-[14px] ogd:border ogd:border-gray-200 ogd:bg-white ogd:p-5">
    <div
      class="ogd:mb-3 ogd:flex ogd:h-10 ogd:w-10 ogd:items-center ogd:justify-center ogd:rounded-lg"
      :class="accent"
    >
      <svg
        class="ogd:size-5"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
      >
        <slot name="icon" />
      </svg>
    </div>
    <h3 class="ogd:font-display ogd:text-base ogd:font-semibold ogd:text-gray-900">
      {{ title }}
    </h3>
    <p class="ogd:mt-2 ogd:text-[13px] ogd:leading-relaxed ogd:text-gray-500">
      {{ description }}
    </p>
  </div>
</template>
