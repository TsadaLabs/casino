<script setup lang="ts">
import GamesSectionLayout from '~/components/admin/GamesSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type SocialLinks = Record<string, unknown>

type Publisher = {
  id: number
  name: string
  slug: string
  image_url: string | null
  about: string | null
  website_url: string | null
  logo_background_color: string | null
  social_links: SocialLinks | null
  games_count?: number
}

type PublisherResponse = {
  data: Publisher
}

const route = useRoute()
const publisherId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const publisher = ref<Publisher | null>(null)
const form = reactive({
  name: '',
  slug: '',
  image_url: '',
  about: '',
  website_url: '',
  logo_background_color: '',
  social_links: '',
})

const isLoading = ref(false)
const isSaving = ref(false)
const isDeleting = ref(false)
const isImageUploading = ref(false)
const successMessage = ref('')
const errorMessage = ref('')
const imagePreviewFailed = ref(false)

const apiErrorMessage = (error: any, fallback: string): string => {
  const validationErrors = error?.data?.errors
  if (validationErrors && typeof validationErrors === 'object') {
    const firstError = Object.values(validationErrors).flat().find(value => typeof value === 'string')
    if (typeof firstError === 'string') {
      return firstError
    }
  }

  return error?.data?.message || fallback
}

const serializedSocialLinks = (value: SocialLinks | null): string => {
  return value && Object.keys(value).length > 0 ? JSON.stringify(value, null, 2) : ''
}

const applyFormFromPublisher = () => {
  if (!publisher.value) {
    return
  }

  form.name = publisher.value.name
  form.slug = publisher.value.slug
  form.image_url = publisher.value.image_url ?? ''
  form.about = publisher.value.about ?? ''
  form.website_url = publisher.value.website_url ?? ''
  form.logo_background_color = publisher.value.logo_background_color ?? ''
  form.social_links = serializedSocialLinks(publisher.value.social_links)
  imagePreviewFailed.value = false
}

const isDirty = computed(() => {
  if (!publisher.value) {
    return false
  }

  return form.name !== publisher.value.name
    || form.slug !== publisher.value.slug
    || form.image_url !== (publisher.value.image_url ?? '')
    || form.about !== (publisher.value.about ?? '')
    || form.website_url !== (publisher.value.website_url ?? '')
    || form.logo_background_color !== (publisher.value.logo_background_color ?? '')
    || form.social_links !== serializedSocialLinks(publisher.value.social_links)
})

const parseSocialLinks = (): SocialLinks | null => {
  const value = form.social_links.trim()
  if (value === '') {
    return null
  }

  const parsed = JSON.parse(value)
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
    throw new Error('Social links must be a JSON object, for example {"instagram": "https://..."}.')
  }

  return parsed as SocialLinks
}

const loadPublisher = async () => {
  if (!Number.isFinite(publisherId.value) || publisherId.value <= 0) {
    errorMessage.value = 'Invalid publisher id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<PublisherResponse>(`/api/admin/publishers/${publisherId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    publisher.value = (response as PublisherResponse).data ?? (response as unknown as Publisher)
    applyFormFromPublisher()
  } catch (error: any) {
    errorMessage.value = apiErrorMessage(error, 'Failed to load publisher.')
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const savePublisher = async () => {
  if (!publisher.value || isSaving.value || isDeleting.value || isImageUploading.value || !isDirty.value) {
    return
  }

  if (form.name.trim() === '' || form.slug.trim() === '') {
    errorMessage.value = 'Name and slug are required.'
    return
  }

  let socialLinks: SocialLinks | null
  try {
    socialLinks = parseSocialLinks()
  } catch (error) {
    errorMessage.value = error instanceof Error ? error.message : 'Social links contain invalid JSON.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const response = await $fetch<PublisherResponse>(`/api/admin/publishers/${publisherId.value}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
      body: {
        name: form.name.trim(),
        slug: form.slug.trim(),
        image_url: form.image_url.trim() || null,
        about: form.about.trim() || null,
        website_url: form.website_url.trim() || null,
        logo_background_color: form.logo_background_color.trim() || null,
        social_links: socialLinks,
      },
    })

    publisher.value = (response as PublisherResponse).data ?? (response as unknown as Publisher)
    applyFormFromPublisher()
    successMessage.value = 'Publisher updated successfully.'
  } catch (error: any) {
    errorMessage.value = apiErrorMessage(error, 'Failed to update publisher.')
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deletePublisher = async () => {
  if (!publisher.value || isSaving.value || isDeleting.value) {
    return
  }

  const linkedGames = publisher.value.games_count ?? 0
  const gamesWarning = linkedGames > 0
    ? ` This will also permanently delete ${linkedGames} linked ${linkedGames === 1 ? 'game' : 'games'}.`
    : ''
  const confirmed = window.confirm(`Delete publisher "${publisher.value.name}"?${gamesWarning} This action cannot be undone.`)

  if (!confirmed) {
    return
  }

  isDeleting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await $fetch(`/api/admin/publishers/${publisherId.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    await navigateTo('/games/publishers')
  } catch (error: any) {
    errorMessage.value = apiErrorMessage(error, 'Failed to delete publisher.')
    console.error(error)
  } finally {
    isDeleting.value = false
  }
}

watch(
  () => [publisherId.value, authHeader.value.Authorization],
  async () => {
    if (!authHeader.value.Authorization) {
      return
    }

    await loadPublisher()
  },
  { immediate: true },
)

watch(() => form.image_url, () => {
  imagePreviewFailed.value = false
})
</script>

<template>
  <GamesSectionLayout>
    <section class="space-y-6">
      <header class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
        <div>
          <h2 class="text-lg font-semibold text-white">{{ publisher?.name ?? `Publisher #${publisherId}` }}</h2>
          <p class="mt-1 text-xs text-zinc-400">
            {{ publisher?.slug ?? 'Loading publisher...' }}
            <span v-if="publisher"> · {{ publisher.games_count ?? 0 }} linked games</span>
          </p>
        </div>

        <NuxtLink
          to="/games/publishers"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
        >
          Back to publishers
        </NuxtLink>
      </header>

      <section class="rounded-xl border border-zinc-800 bg-zinc-900">
        <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
          <div>
            <h3 class="text-base font-semibold text-white">Publisher details</h3>
            <p class="mt-1 text-xs text-zinc-500">Edit the public profile and catalog metadata.</p>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || isSaving || isDeleting || isImageUploading"
              @click="loadPublisher"
            >
              Refresh
            </button>

            <button
              type="button"
              class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || isSaving || isDeleting || isImageUploading || !isDirty"
              @click="savePublisher"
            >
              {{ isSaving ? 'Saving...' : 'Save changes' }}
            </button>
          </div>
        </header>

        <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
          Loading publisher...
        </div>

        <div v-else class="space-y-5 p-6">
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

          <div v-if="!publisher" class="text-sm text-zinc-400">
            Publisher not found.
          </div>

          <form v-else class="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_360px]" @submit.prevent="savePublisher">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <label class="space-y-1 text-sm text-zinc-300">
                <span>Name</span>
                <input
                  v-model="form.name"
                  type="text"
                  maxlength="255"
                  required
                  class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                  :disabled="isSaving || isDeleting"
                >
              </label>

              <label class="space-y-1 text-sm text-zinc-300">
                <span>Slug</span>
                <input
                  v-model="form.slug"
                  type="text"
                  maxlength="255"
                  required
                  class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                  :disabled="isSaving || isDeleting"
                >
              </label>

              <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
                <span>Website URL</span>
                <input
                  v-model="form.website_url"
                  type="url"
                  maxlength="2048"
                  placeholder="https://publisher.example"
                  class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                  :disabled="isSaving || isDeleting"
                >
              </label>

              <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
                <span>About</span>
                <textarea
                  v-model="form.about"
                  rows="7"
                  placeholder="Publisher description"
                  class="w-full resize-y rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                  :disabled="isSaving || isDeleting"
                />
              </label>

              <label class="space-y-1 text-sm text-zinc-300">
                <span>Logo background color</span>
                <div class="flex gap-2">
                  <input
                    v-model="form.logo_background_color"
                    type="text"
                    maxlength="32"
                    placeholder="#18181b"
                    class="min-w-0 flex-1 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                    :disabled="isSaving || isDeleting"
                  >
                  <span
                    class="h-10 w-10 shrink-0 rounded-md border border-zinc-700 bg-zinc-950"
                    :style="form.logo_background_color ? { backgroundColor: form.logo_background_color } : undefined"
                    aria-hidden="true"
                  />
                </div>
              </label>

              <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
                <span>Social links (JSON)</span>
                <textarea
                  v-model="form.social_links"
                  rows="6"
                  spellcheck="false"
                  placeholder="{&#10;  &quot;instagram&quot;: &quot;https://instagram.com/publisher&quot;&#10;}"
                  class="w-full resize-y rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring"
                  :disabled="isSaving || isDeleting"
                />
                <span class="block text-xs text-zinc-500">Use a JSON object with the network name as the key and its URL as the value.</span>
              </label>
            </div>

            <aside class="space-y-4">
              <AdminImageUpload
                v-model="form.image_url"
                scope="publishers"
                heading="Publisher logo"
                hint="PNG or WebP recommended"
                :disabled="isSaving || isDeleting"
                @uploading="isImageUploading = $event"
              />

              <div
                class="flex min-h-48 items-center justify-center overflow-hidden rounded-lg border border-zinc-800 p-6"
                :style="form.logo_background_color ? { backgroundColor: form.logo_background_color } : undefined"
              >
                <img
                  v-if="form.image_url && !imagePreviewFailed"
                  :src="form.image_url"
                  :alt="`${form.name || 'Publisher'} logo preview`"
                  class="max-h-36 max-w-full object-contain"
                  @error="imagePreviewFailed = true"
                >
                <p v-else class="text-center text-sm text-zinc-500">
                  {{ form.image_url ? 'Logo preview unavailable' : 'No logo selected' }}
                </p>
              </div>
            </aside>
          </form>
        </div>
      </section>

      <section v-if="publisher" class="rounded-xl border border-rose-500/30 bg-zinc-900 p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h3 class="text-base font-semibold text-white">Delete publisher</h3>
            <p class="mt-1 max-w-2xl text-sm text-zinc-400">
              This permanently deletes the publisher and all {{ publisher.games_count ?? 0 }} linked games. This action cannot be undone.
            </p>
          </div>

          <button
            type="button"
            class="rounded-md border border-rose-500/60 px-4 py-2 text-sm font-medium text-rose-300 hover:bg-rose-500/10 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="isLoading || isSaving || isDeleting || isImageUploading"
            @click="deletePublisher"
          >
            {{ isDeleting ? 'Deleting...' : 'Delete publisher' }}
          </button>
        </div>
      </section>
    </section>
  </GamesSectionLayout>
</template>
