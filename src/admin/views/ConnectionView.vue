<script setup lang="ts">
import { computed, shallowRef } from "vue";
import { isConnected } from "../state/connection";
import { useOgdConnection } from "../composables/useOgdConnection";
import AppButton from "../components/AppButton.vue";
import FeatureCard from "../components/FeatureCard.vue";

const connection = useOgdConnection();
const success = shallowRef("");
const connectionStatus = computed(() =>
  isConnected.value ? "connected" : "disconnected",
);

async function connect() {
  success.value = "";
  await connection.startOAuth();
}

async function disconnect() {
  success.value = "";
  await connection.disconnect();
  success.value = "Disconnected from ogdynamic.";
}
</script>

<template>
  <section>
    <h1
      class="ogd:m-0 ogd:font-display ogd:text-3xl ogd:font-bold ogd:tracking-[-0.03em] ogd:text-gray-900"
    >
      Connection
    </h1>
    <p
      class="ogd:mt-2 ogd:mb-7 ogd:max-w-155 ogd:text-[15px] ogd:leading-relaxed ogd:text-gray-500"
    >
      Connect this WordPress site to ogdynamic to fetch your canvases and
      generate dynamic Open Graph image URLs.
    </p>

    <article
      class="ogd:rounded-[22px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
    >
      <div class="ogd:flex ogd:flex-wrap ogd:items-start ogd:justify-between ogd:gap-5">
        <div>
          <span
            class="ogd:inline-flex ogd:items-center ogd:rounded-full ogd:border ogd:px-2.5 ogd:py-1 ogd:font-display ogd:text-[11px] ogd:font-bold ogd:uppercase ogd:tracking-wide"
            :class="
              isConnected
                ? 'ogd:border-success/20 ogd:bg-success-soft ogd:text-success'
                : 'ogd:border-warning/20 ogd:bg-warning-soft ogd:text-warning'
            "
          >
            {{ connectionStatus }}
          </span>

          <h2
            class="ogd:mt-5 ogd:mb-2 ogd:font-display ogd:text-2xl ogd:font-bold ogd:tracking-[-0.03em] ogd:text-gray-900"
          >
            {{ isConnected ? "ogdynamic is connected" : "Connect with OAuth" }}
          </h2>
          <p class="ogd:m-0 ogd:max-w-130 ogd:text-sm ogd:leading-relaxed ogd:text-gray-500">
            {{
              isConnected
                ? "This site can access your ogdynamic canvases with the approved account."
                : "You will be redirected to ogdynamic to approve access for this WordPress site."
            }}
          </p>
        </div>

        <AppButton
          v-if="isConnected"
          variant="danger"
          size="lg"
          :disabled="connection.loading.value"
          @click="disconnect"
        >
          Disconnect
        </AppButton>
      </div>

      <AppButton
        v-if="!isConnected"
        size="hero"
        class="ogd:mt-7"
        :disabled="connection.loading.value"
        @click="connect"
      >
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
          <path d="M10 13a5 5 0 0 0 7.07 0l2.83-2.83a5 5 0 0 0-7.07-7.07L11 4.93" />
          <path d="M14 11a5 5 0 0 0-7.07 0L4.1 13.83a5 5 0 0 0 7.07 7.07L13 19.07" />
        </svg>
        {{ connection.loading.value ? "Starting connection..." : "Connect ogdynamic" }}
      </AppButton>

      <!-- Polite live region: the v-if box below is shown, not changed. -->
      <span class="ogd:sr-only" role="status">{{ connection.error.value }}</span>

      <div
        v-if="connection.error.value"
        class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
      >
        {{ connection.error.value }}
      </div>
      <div
        v-if="success"
        class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-success/25 ogd:bg-success-soft ogd:px-3.5 ogd:py-3 ogd:text-success-text"
      >
        {{ success }}
      </div>
    </article>

    <div
      v-if="isConnected"
      class="ogd:mt-8"
    >
      <h2
        class="ogd:font-display ogd:text-xl ogd:font-bold ogd:text-gray-900"
      >
        What you can do with ogdynamic
      </h2>
      <p
        class="ogd:mt-2 ogd:text-[15px] ogd:leading-relaxed ogd:text-gray-500"
      >
        Once connected, you can create dynamic Open Graph images for your store and content, embed them in posts with the image block, and personalize cart recovery banners in your emails.
      </p>

      <div
        class="ogd:mt-6 ogd:grid ogd:grid-cols-1 ogd:gap-4 ogd:sm:grid-cols-2"
      >
        <FeatureCard
          title="Product Templates"
          description="Create branded social previews for products with price, image, discount, and key specs."
          accent="ogd:bg-sky-500/10 ogd:text-sky-600"
        >
          <template #icon>
            <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
            <circle cx="8.5" cy="8.5" r="1.5" />
            <line x1="21" y1="15" x2="8" y2="8" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Blog & Articles"
          description="Generate dynamic Open Graph images for blog posts with title, author, and metadata."
          accent="ogd:bg-violet-500/10 ogd:text-violet-600"
        >
          <template #icon>
            <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
            <line x1="4" y1="22" x2="4" y2="15" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Reusable Templates"
          description="Design once and reuse across your entire catalog for consistent branding."
          accent="ogd:bg-amber-500/10 ogd:text-amber-600"
        >
          <template #icon>
            <circle cx="12" cy="12" r="10" />
            <path d="M8 14s1.5 2 4 2 4-2 4-2" />
            <line x1="9" y1="9" x2="9.01" y2="9" />
            <line x1="15" y1="9" x2="15.01" y2="9" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Cross-Platform"
          description="Automatically optimize previews for X, LinkedIn, Facebook, Slack, and iMessage."
          accent="ogd:bg-emerald-500/10 ogd:text-emerald-600"
        >
          <template #icon>
            <circle cx="12" cy="12" r="10" />
            <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z" />
            <path d="M2 12h20" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Content Image Block"
          description="Embed dynamic images anywhere in your posts with the ogdynamic block — mapped fields, live preview, and one-click save to the media library."
          accent="ogd:bg-teal-500/10 ogd:text-teal-600"
        >
          <template #icon>
            <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
            <line x1="3" y1="9" x2="21" y2="9" />
            <line x1="9" y1="21" x2="9" y2="9" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Cart Recovery Banners"
          description="Personalized abandoned-cart email banners with each recipient's name, products, and total — for FunnelKit Automations, CartBounty, and Abandoned Cart Lite."
          accent="ogd:bg-rose-500/10 ogd:text-rose-600"
        >
          <template #icon>
            <circle cx="9" cy="21" r="1" />
            <circle cx="20" cy="21" r="1" />
            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Slideshows & Rule Sets"
          description="Go beyond static canvases — animated GIF slideshows and condition-based rule sets serve a different image per visitor or outcome."
          accent="ogd:bg-cyan-500/10 ogd:text-cyan-600"
        >
          <template #icon>
            <path d="M12 2 2 7l10 5 10-5-10-5z" />
            <path d="m2 17 10 5 10-5" />
            <path d="m2 12 10 5 10-5" />
          </template>
        </FeatureCard>

        <FeatureCard
          title="Custom Fields & ACF"
          description="Feed images from more than titles — map Advanced Custom Fields groups, WooCommerce product data, and post or term fields."
          accent="ogd:bg-indigo-500/10 ogd:text-indigo-600"
        >
          <template #icon>
            <line x1="4" y1="21" x2="4" y2="14" />
            <line x1="4" y1="10" x2="4" y2="3" />
            <line x1="12" y1="21" x2="12" y2="12" />
            <line x1="12" y1="8" x2="12" y2="3" />
            <line x1="20" y1="21" x2="20" y2="16" />
            <line x1="20" y1="12" x2="20" y2="3" />
            <line x1="1" y1="14" x2="7" y2="14" />
            <line x1="9" y1="8" x2="15" y2="8" />
            <line x1="17" y1="16" x2="23" y2="16" />
          </template>
        </FeatureCard>
      </div>
    </div>
  </section>
</template>
