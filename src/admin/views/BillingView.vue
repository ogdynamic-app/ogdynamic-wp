<script setup lang="ts">
import { onMounted, ref } from "vue";
import { useOgdCloudApi } from "../composables/useOgdCloudApi";
import { useLoadingAnnouncement } from "../composables/useLoadingAnnouncement";
import AppButton from "../components/AppButton.vue";
import type { BillingPlan, BillingResponse } from "../types";

const cloudApi = useOgdCloudApi();
/** `undefined` until the first response lands; `null` = account has no plan. */
const plan = ref<BillingPlan | null | undefined>();

const isLoading = ref(true);
const loadingAnnouncement = useLoadingAnnouncement(() =>
  isLoading.value ? "Loading billing…" : "",
);

async function loadBilling() {
  isLoading.value = true;
  try {
    // The cloud API returns the billing object directly — no `data` wrapper.
    const response = await cloudApi.request<BillingResponse>("/v1/billing");
    plan.value = response.plan ?? null;
  } catch {
    plan.value = undefined;
  } finally {
    isLoading.value = false;
  }
}

/** Human labels for the API's snake_case subscription statuses. */
const STATUS_LABELS: Record<string, string> = {
  active: "Active",
  trialing: "Trialing",
  past_due: "Past due",
  scheduled_cancel: "Scheduled to cancel",
  canceled: "Canceled",
  unpaid: "Unpaid",
  incomplete: "Incomplete",
  paused: "Paused",
};

function statusLabel(status: string): string {
  return (
    STATUS_LABELS[status] ??
    status.replace(/_/g, " ").replace(/^./, (char) => char.toUpperCase())
  );
}

/** Prices arrive in minor units (4900 = $49.00). */
function formatPrice(price: number, currency: string): string {
  return new Intl.NumberFormat(undefined, {
    style: "currency",
    currency,
  }).format(price / 100);
}

function formatDate(value: string): string {
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat(undefined, { dateStyle: "medium" }).format(date);
}

onMounted(loadBilling);
</script>

<template>
  <section>
    <h1
      class="ogd:m-0 ogd:font-display ogd:text-3xl ogd:font-bold ogd:tracking-[-0.03em] ogd:text-gray-900"
    >
      Billing
    </h1>
    <p
      class="ogd:mt-2 ogd:mb-6 ogd:max-w-140 ogd:text-[15px] ogd:leading-relaxed ogd:text-gray-500"
    >
      The ogdynamic plan for this account and its current billing period.
    </p>

    <!-- Polite live region: stays on the page; its text changes while the
         skeleton below loads (skeletons are hidden from assistive tech). -->
    <span class="ogd:sr-only" role="status">{{ loadingAnnouncement }}</span>

    <div class="ogd:grid ogd:grid-cols-1 ogd:gap-4.5">
      <article
        v-if="isLoading"
        aria-busy="true"
        class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
      >
        <div class="ogd:motion-safe:animate-pulse" aria-hidden="true">
          <div class="ogd:h-6 ogd:w-24 ogd:rounded-full ogd:bg-gray-100"></div>
          <div
            class="ogd:mt-4 ogd:h-6 ogd:w-36 ogd:rounded-md ogd:bg-gray-100"
          ></div>
          <div
            class="ogd:mt-3 ogd:h-8 ogd:w-44 ogd:rounded-md ogd:bg-gray-100"
          ></div>
          <div
            class="ogd:mt-5 ogd:rounded-2xl ogd:bg-gray-50 ogd:px-4 ogd:py-3"
          >
            <div
              class="ogd:h-3 ogd:w-24 ogd:rounded-md ogd:bg-gray-100"
            ></div>
            <div
              class="ogd:mt-2 ogd:h-4 ogd:w-48 ogd:rounded-md ogd:bg-gray-100"
            ></div>
          </div>
        </div>
      </article>

      <article
        v-else-if="cloudApi.error.value"
        class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
      >
        <!-- Polite live region: the v-if box below is shown, not changed. -->
        <span class="ogd:sr-only" role="status">{{ cloudApi.error.value }}</span>

        <h2
          class="ogd:m-0 ogd:font-display ogd:text-lg ogd:font-bold ogd:text-gray-900"
        >
          Billing unavailable
        </h2>
        <p class="ogd:mt-2 ogd:text-sm ogd:leading-relaxed ogd:text-gray-500">
          The billing information could not be loaded.
        </p>

        <div
          class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
        >
          {{ cloudApi.error.value }}
        </div>

        <AppButton class="ogd:mt-4" size="lg" @click="loadBilling">
          Try again
        </AppButton>
      </article>

      <article
        v-else-if="plan"
        class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
      >
        <span
          class="ogd:inline-flex ogd:items-center ogd:rounded-full ogd:border ogd:px-2.5 ogd:py-1 ogd:font-display ogd:text-[11px] ogd:font-bold ogd:uppercase ogd:tracking-wide"
          :class="
            plan.status === 'active'
              ? 'ogd:border-success/20 ogd:bg-success-soft ogd:text-success'
              : 'ogd:border-warning/20 ogd:bg-warning-soft ogd:text-warning'
          "
        >
          {{ statusLabel(plan.status) }}
        </span>

        <h2
          class="ogd:mt-4 ogd:mb-1.5 ogd:font-display ogd:text-lg ogd:font-bold ogd:text-gray-900"
        >
          {{ plan.name }} plan
        </h2>

        <div class="ogd:flex ogd:items-baseline ogd:gap-1.5">
          <span
            class="ogd:font-display ogd:text-3xl ogd:font-bold ogd:tracking-[-0.02em] ogd:text-gray-900"
          >
            {{ formatPrice(plan.price, plan.currency) }}
          </span>
          <span class="ogd:text-sm ogd:text-gray-500">
            / {{ plan.interval }}
          </span>
        </div>

        <div class="ogd:mt-5 ogd:rounded-2xl ogd:bg-gray-50 ogd:px-4 ogd:py-3">
          <div class="ogd:text-xs ogd:font-medium ogd:text-gray-400">
            Current period
          </div>
          <div
            class="ogd:mt-1 ogd:text-sm ogd:font-semibold ogd:text-gray-900"
          >
            {{ formatDate(plan.current_period_start_at) }} &ndash;
            {{ formatDate(plan.current_period_end_at) }}
          </div>
        </div>

        <p
          v-if="!plan.grants_access"
          class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-warning/25 ogd:bg-warning-soft ogd:px-3.5 ogd:py-3 ogd:text-sm ogd:leading-relaxed ogd:text-warning"
        >
          This plan does not currently grant access.
        </p>

        <AppButton
          class="ogd:mt-5"
          variant="secondary"
          size="lg"
          href="https://ogdynamic.com/billing"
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
            <path d="M15 3h6v6" />
            <path d="M10 14 21 3" />
            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
          </svg>
          Manage billing
        </AppButton>
      </article>

      <article
        v-else
        class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
      >
        <span
          class="ogd:inline-flex ogd:items-center ogd:rounded-full ogd:border ogd:border-warning/20 ogd:bg-warning-soft ogd:px-2.5 ogd:py-1 ogd:font-display ogd:text-[11px] ogd:font-bold ogd:uppercase ogd:tracking-wide ogd:text-warning"
        >
          No plan
        </span>

        <h2
          class="ogd:mt-4 ogd:mb-1.5 ogd:font-display ogd:text-lg ogd:font-bold ogd:text-gray-900"
        >
          You are not on a plan
        </h2>
        <p
          class="ogd:m-0 ogd:max-w-150 ogd:text-sm ogd:leading-relaxed ogd:text-gray-500"
        >
          This account has no ogdynamic plan yet. Choose one on ogdynamic.com
          to unlock its features.
        </p>

        <AppButton
          class="ogd:mt-5"
          variant="secondary"
          size="lg"
          href="https://ogdynamic.com/billing"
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
            <path d="M15 3h6v6" />
            <path d="M10 14 21 3" />
            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
          </svg>
          View plans
        </AppButton>
      </article>
    </div>
  </section>
</template>