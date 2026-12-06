<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Category = {
  id: number
  name: string
  slug: string
  image_url: string | null
  sort_order: number
}

type CategoryResponse = {
  data: Category
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const form = reactive({
  name: '',
  slug: '',
  image_url: '',
  sort_order: 100,
})

const isSaving = ref(false)
const errorMessage = ref('')

const saveCategory = async () => {
  if (isSaving.value) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<CategoryResponse>('/api/admin/categories', {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        name: form.name,
        slug: form.slug,
        image_url: form.image_url.trim() === '' ? null : form.image_url.trim(),
        sort_order: form.sort_order,
      },
    })

    const createdCategory = (response as CategoryResponse).data ?? (response as unknown as Category)
    await navigateTo(`/games/categories/${createdCategory.id}`)
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to create category.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <GamesSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <div>
          <h2 class="text-lg font-semibold text-white">Create Category</h2>
          <p class="mt-1 text-sm text-zinc-400">Add a new category to catalog.</p>
        </div>

        <div class="flex items-center gap-2">
          <NuxtLink
            to="/games/categories"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          >
            Back
          </NuxtLink>

          <button
            type="button"
            class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isSaving"
            @click="saveCategory"
          >
            {{ isSaving ? 'Creating...' : 'Create' }}
          </button>
        </div>
      </header>

      <div class="space-y-4 p-6">
        <p
          v-if="errorMessage"
          class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
        >
          {{ errorMessage }}
        </p>

        <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="saveCategory">
          <label class="space-y-1">
            <span class="text-sm text-zinc-300">Name</span>
            <input
              v-model="form.name"
              type="text"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSaving"
              required
            >
          </label>

          <label class="space-y-1">
            <span class="text-sm text-zinc-300">Slug</span>
            <input
              v-model="form.slug"
              type="text"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSaving"
              required
            >
          </label>

          <label class="space-y-1">
            <span class="text-sm text-zinc-300">Sort order</span>
            <input
              v-model.number="form.sort_order"
              type="number"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSaving"
            >
          </label>

          <label class="space-y-1 md:col-span-2">
            <span class="text-sm text-zinc-300">Image URL</span>
            <input
              v-model="form.image_url"
              type="url"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isSaving"
            >
          </label>
        </form>
      </div>
    </section>
  </GamesSectionLayout>
</template>
