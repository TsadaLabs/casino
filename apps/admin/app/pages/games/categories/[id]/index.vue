<script setup lang="ts">
type Category = {
  id: number
  name: string
  slug: string
  image_url: string | null
  sort_order: number
  games_count?: number
}

type CategoryResponse = {
  data: Category
}

const route = useRoute()
const categoryId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const category = ref<Category | null>(null)
const form = reactive({
  name: '',
  slug: '',
  image_url: '',
  sort_order: 0,
})

const isLoading = ref(false)
const isSaving = ref(false)
const isDeleting = ref(false)
const successMessage = ref('')
const errorMessage = ref('')

const applyFormFromCategory = () => {
  if (!category.value) {
    return
  }

  form.name = category.value.name
  form.slug = category.value.slug
  form.image_url = category.value.image_url ?? ''
  form.sort_order = category.value.sort_order ?? 0
}

const isDirty = computed(() => {
  if (!category.value) {
    return false
  }

  return form.name !== category.value.name
    || form.slug !== category.value.slug
    || form.image_url !== (category.value.image_url ?? '')
    || form.sort_order !== (category.value.sort_order ?? 0)
})

const loadCategory = async () => {
  if (!Number.isFinite(categoryId.value) || categoryId.value <= 0) {
    errorMessage.value = 'Invalid category id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<CategoryResponse>(`/api/admin/categories/${categoryId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    category.value = (response as CategoryResponse).data ?? (response as unknown as Category)
    applyFormFromCategory()
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to load category.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveCategory = async () => {
  if (!category.value || isSaving.value || !isDirty.value) {
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<CategoryResponse>(`/api/admin/categories/${categoryId.value}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        name: form.name,
        slug: form.slug,
        image_url: form.image_url.trim() === '' ? null : form.image_url.trim(),
        sort_order: form.sort_order,
      },
    })

    category.value = (response as CategoryResponse).data ?? (response as unknown as Category)
    applyFormFromCategory()
    successMessage.value = 'Category updated successfully.'
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to update category.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteCategory = async () => {
  if (!category.value || isDeleting.value) {
    return
  }

  const confirmed = window.confirm(`Delete category "${category.value.name}"? This will unlink its games.`)
  if (!confirmed) {
    return
  }

  isDeleting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/categories/${categoryId.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    await navigateTo('/games/categories')
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to delete category.'
    console.error(error)
  } finally {
    isDeleting.value = false
  }
}

watch(
  () => [categoryId.value, authHeader.value.Authorization],
  async () => {
    if (!authHeader.value.Authorization) {
      return
    }

    await loadCategory()
  },
  { immediate: true },
)
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">
    <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
      <h3 class="text-base font-semibold text-white">General</h3>

      <div class="flex items-center gap-2">
        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving || isDeleting"
          @click="loadCategory"
        >
          Refresh
        </button>

        <button
          type="button"
          class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isLoading || isSaving || isDeleting || !isDirty"
          @click="saveCategory"
        >
          {{ isSaving ? 'Saving...' : 'Save' }}
        </button>

        <button
          type="button"
          class="rounded-md border border-rose-500/60 px-4 py-2 text-sm font-medium text-rose-300 hover:bg-rose-500/10 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="isLoading || isSaving || isDeleting"
          @click="deleteCategory"
        >
          {{ isDeleting ? 'Deleting...' : 'Delete' }}
        </button>
      </div>
    </header>

    <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
      Loading category...
    </div>

    <div v-else class="space-y-4 p-6">
      <p
        v-if="successMessage"
        class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
      >
        {{ successMessage }}
      </p>

      <p
        v-if="errorMessage"
        class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
      >
        {{ errorMessage }}
      </p>

      <div v-if="!category" class="text-sm text-zinc-400">
        Category not found.
      </div>

      <form v-else class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="saveCategory">
        <label class="space-y-1">
          <span class="text-sm text-zinc-300">Name</span>
          <input
            v-model="form.name"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isSaving || isDeleting"
          >
        </label>

        <label class="space-y-1">
          <span class="text-sm text-zinc-300">Slug</span>
          <input
            v-model="form.slug"
            type="text"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isSaving || isDeleting"
          >
        </label>

        <label class="space-y-1">
          <span class="text-sm text-zinc-300">Sort order</span>
          <input
            v-model.number="form.sort_order"
            type="number"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isSaving || isDeleting"
          >
        </label>

        <label class="space-y-1 md:col-span-2">
          <span class="text-sm text-zinc-300">Image URL</span>
          <input
            v-model="form.image_url"
            type="url"
            class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isSaving || isDeleting"
          >
        </label>

        <div class="md:col-span-2 text-xs text-zinc-500">
          Linked games: {{ category.games_count ?? 0 }}
        </div>
      </form>
    </div>
  </section>
</template>
