<script setup lang="ts">
import { computed, ref, onMounted } from "vue";
import { useOgdCloudApi } from "../composables/useOgdCloudApi";
import AppButton from "../components/AppButton.vue";
import type { User } from "../types";

const cloudApi = useOgdCloudApi();
const account = ref<User | undefined>();

const isLoading = ref(true);

async function loadAccount() {
  try {
    // The cloud API returns the user object directly — no `data` wrapper.
    account.value = await cloudApi.request<User>("/v1/me");
  } catch {
    account.value = undefined;
  } finally {
    isLoading.value = false;
  }
}

const isConnected = computed(() => Boolean(account.value) && !cloudApi.error.value);

onMounted(loadAccount);
</script>

<template>
  <section>
    <h1
      class="ogd:m-0 ogd:font-display ogd:text-3xl ogd:font-bold ogd:tracking-[-0.03em] ogd:text-gray-900"
    >
      Dashboard
    </h1>
    <p
      class="ogd:mt-2 ogd:mb-6 ogd:max-w-140 ogd:text-[15px] ogd:leading-relaxed ogd:text-gray-500"
    >
      Manage the API connection, Open Graph image templates, and cart
      recovery banners for this site.
    </p>

    <div class="ogd:grid ogd:grid-cols-1 ogd:gap-4.5">
       <article
         v-if="!isLoading"
         class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
       >
        <div
          class="ogd:flex ogd:items-start ogd:justify-between ogd:gap-4 max-[720px]:ogd:flex-col"
        >
          <div>
            <span
              class="ogd:inline-flex ogd:items-center ogd:rounded-full ogd:border ogd:px-2.5 ogd:py-1 ogd:font-display ogd:text-[11px] ogd:font-bold ogd:uppercase ogd:tracking-wide"
              :class="
                isConnected
                  ? 'ogd:border-success/20 ogd:bg-success-soft ogd:text-success'
                  : 'ogd:border-warning/20 ogd:bg-warning-soft ogd:text-warning'
              "
            >
              {{ isConnected ? "Connected" : "Not connected" }}
            </span>

            <h2
              class="ogd:mt-4 ogd:mb-1.5 ogd:font-display ogd:text-lg ogd:font-bold ogd:text-gray-900"
            >
              ogdynamic connection
            </h2>
            <p class="ogd:m-0 ogd:max-w-150 ogd:text-sm ogd:leading-relaxed ogd:text-gray-500">
              {{
                isConnected
                  ? "Your ogdynamic account is connected. Open Graph image templates can be configured now."
                  : "Connect your ogdynamic account before configuring Open Graph image templates."
              }}
            </p>
          </div>

          <div
            v-if="isConnected"
            class="ogd:flex ogd:shrink-0 ogd:flex-wrap ogd:justify-end ogd:gap-2.5 max-[720px]:ogd:w-full max-[720px]:ogd:justify-start"
          >
            <AppButton size="lg" to="/templates">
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
                <rect width="18" height="14" x="3" y="5" rx="2" />
                <path d="m3 15 4.5-4.5a2 2 0 0 1 2.8 0L15 15" />
                <path d="m14 14 1.5-1.5a2 2 0 0 1 2.8 0L21 15" />
                <circle cx="16" cy="9" r="1" />
              </svg>
              Manage Open Graph Templates
            </AppButton>
            <AppButton variant="secondary" size="lg" to="/connection">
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
                <path d="M12 20h9" />
                <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
              </svg>
              Update connection
            </AppButton>
            <AppButton variant="secondary" size="lg" to="/billing">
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
                <rect width="20" height="14" x="2" y="5" rx="2" />
                <line x1="2" x2="22" y1="10" y2="10" />
              </svg>
              Billing
            </AppButton>
          </div>
        </div>

        <div
          v-if="isConnected"
          class="ogd:mt-5 ogd:rounded-2xl ogd:bg-gray-50 ogd:px-4 ogd:py-3"
        >
          <div class="ogd:text-xs ogd:font-medium ogd:text-gray-400">
            Token owner
          </div>
          <div class="ogd:mt-1 ogd:text-sm ogd:font-semibold ogd:text-gray-900">
            {{ account?.name }}
          </div>
          <div class="ogd:mt-0.5 ogd:text-sm ogd:text-gray-500">
            {{ account?.email }}
          </div>
        </div>

        <!-- Polite live region: the v-if box below is shown, not changed. -->
        <span class="ogd:sr-only" role="status">{{ cloudApi.error.value }}</span>

        <div
          v-if="cloudApi.error.value"
          class="ogd:mt-4 ogd:rounded-[14px] ogd:border ogd:border-destructive/25 ogd:bg-destructive/5 ogd:px-3.5 ogd:py-3 ogd:text-destructive"
        >
          {{ cloudApi.error.value }}
        </div>
      </article>
      <article
         v-else
         class="ogd:rounded-[20px] ogd:border ogd:border-gray-100 ogd:bg-white ogd:p-6"
       >
         <div class="ogd:motion-safe:animate-pulse" aria-hidden="true">
           <div
             class="ogd:flex ogd:items-start ogd:justify-between ogd:gap-4 max-[720px]:ogd:flex-col"
           >
             <div class="ogd:w-full">
               <div
                 class="ogd:h-6 ogd:w-24 ogd:rounded-full ogd:bg-gray-100"
               ></div>
               <div
                 class="ogd:mt-4 ogd:h-6 ogd:w-36 ogd:rounded-md ogd:bg-gray-100"
               ></div>
               <div class="ogd:mt-3 ogd:grid ogd:gap-2">
                 <div
                   class="ogd:h-4 ogd:w-full ogd:max-w-150 ogd:rounded-md ogd:bg-gray-100"
                 ></div>
                 <div
                   class="ogd:h-4 ogd:w-full ogd:max-w-96 ogd:rounded-md ogd:bg-gray-100"
                 ></div>
               </div>
             </div>

             <div
               class="ogd:flex ogd:shrink-0 ogd:flex-wrap ogd:justify-end ogd:gap-2.5 max-[720px]:ogd:w-full max-[720px]:ogd:justify-start"
             >
               <div
                 class="ogd:h-10 ogd:w-40 ogd:rounded-full ogd:bg-gray-100"
               ></div>
               <div
                 class="ogd:h-10 ogd:w-36 ogd:rounded-full ogd:bg-gray-100"
               ></div>
             </div>
           </div>
           <div
             class="ogd:mt-5 ogd:rounded-2xl ogd:bg-gray-50 ogd:px-4 ogd:py-3"
           >
             <div
               class="ogd:h-3 ogd:w-20 ogd:rounded-md ogd:bg-gray-100"
             ></div>
             <div
               class="ogd:mt-2 ogd:h-4 ogd:w-38 ogd:rounded-md ogd:bg-gray-100"
             ></div>
             <div
               class="ogd:mt-2 ogd:h-4 ogd:w-56 ogd:rounded-md ogd:bg-gray-100"
             ></div>
           </div>
         </div>
       </article>
     </div>
   </section>
 </template>
