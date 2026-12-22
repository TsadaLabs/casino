<script setup lang="ts">
const props = withDefaults(defineProps<{
  avatarPath?: string | null
  rankName?: string | null
}>(), {
  avatarPath: null,
  rankName: null,
})
</script>

<template>
  <RouterLink
    to="/account"
    class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full border border-slate-700 bg-slate-950/70 text-slate-200 transition hover:border-emerald-400/70 hover:bg-slate-900"
    :aria-label="props.rankName ? `Account, ${props.rankName} rank` : 'Account'"
    :title="props.rankName ? `${props.rankName} rank` : 'Account'"
  >
    <img
      v-if="props.avatarPath"
      :src="props.avatarPath"
      :alt="props.rankName ? `${props.rankName} rank avatar` : 'Account avatar'"
      class="h-full w-full object-cover"
      width="40"
      height="40"
    >
    <svg v-else viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8">
      <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6.75a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 19.5a7.5 7.5 0 0 1 15 0" />
    </svg>
  </RouterLink>
</template>
