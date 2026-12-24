<script setup lang="ts">
type SelectOption = {
  label: string;
  value: string | boolean | number;
};

const model = defineModel<string | boolean | number>({ required: true });

withDefaults(
  defineProps<{
    id?: string;
    options: SelectOption[];
    disabled?: boolean;
  }>(),
  {
    id: undefined,
    disabled: false,
  },
);
</script>

<template>
  <select
    :id="id"
    v-model="model"
    :disabled="disabled"
    class="ogd-select-chevron ogd:w-full ogd:appearance-none ogd:!rounded-lg ogd:border ogd:border-gray-200! ogd:bg-gray-50 ogd:px-4! ogd:text-[13.5px]! ogd:text-gray-900! ogd:outline-none! ogd:transition ogd:focus:border-primary! ogd:focus:bg-white! ogd:focus:shadow-[0_0_0_3px_rgba(99,91,255,0.12)] ogd:disabled:cursor-not-allowed ogd:disabled:opacity-50 ogd:z-auto"
  >
    <option
      v-for="option in options"
      :key="String(option.value)"
      :value="option.value"
    >
      {{ option.label }}
    </option>
  </select>
</template>
