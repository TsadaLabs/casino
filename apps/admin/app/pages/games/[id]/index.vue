<script setup lang="ts">
import { resolveGameImageVariant, type GameImage, type GameImageVariant } from '~/utils/gameImage'

type Publisher = {
  id: number
  name: string
  slug: string
}

type Category = {
  id: number
  name: string
  slug: string
}

type Currency = {
  id: number
  code: string
  name: string
}

type Game = {
  id: number
  publisher_id: number
  name: string
  slug: string
  image_url: string | null
  game_type: string | null
  description: string | null
  images?: GameImage[]
  publisher?: Publisher
  categories?: Category[]
  currencies?: Currency[]
}

type GameResponse = {
  data: Game
}

const route = useRoute()
const gameId = computed(() => Number(route.params.id))

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const requestHeaders = computed(() => (authHeader.value.Authorization ? { Authorization: authHeader.value.Authorization } : undefined))

const game = ref<Game | null>(null)
const isLoading = ref(false)
const errorMessage = ref('')
const imageActionError = ref('')
const failedImageUrls = ref<Set<string>>(new Set())
const selectedPrimaryImageId = ref<number | null>(null)
const settingPrimaryImageId = ref<number | null>(null)

const markImageFailed = (url: string) => {
  failedImageUrls.value = new Set([...failedImageUrls.value, url])
}

type DisplayImage = GameImage & { previewVariant: GameImageVariant | null }

const gameImages = computed<DisplayImage[]>(() => (game.value?.images ?? []).map(image => ({
  ...image,
  previewVariant: resolveGameImageVariant(image),
})))

const variantLabel = (variant: GameImageVariant) => {
  return variant.width && variant.height ? `${variant.width}×${variant.height}` : 'Original'
}

const loadGame = async () => {
  if (!Number.isFinite(gameId.value) || gameId.value <= 0) {
    errorMessage.value = 'Invalid game id.'
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<GameResponse>(`/api/admin/games/${gameId.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    game.value = (response as GameResponse).data ?? (response as unknown as Game)
    failedImageUrls.value = new Set()
    selectedPrimaryImageId.value = game.value?.images?.find(image => image.is_primary)?.id ?? null
    imageActionError.value = ''

    if (!game.value) {
      errorMessage.value = 'Game not found.'
    }
  } catch (error) {
    errorMessage.value = 'Failed to load game.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const setPrimaryImage = async (image: GameImage) => {
  if (!game.value || image.is_primary || settingPrimaryImageId.value !== null) {
    return
  }

  const previousPrimaryImageId = game.value.images?.find(item => item.is_primary)?.id ?? null

  selectedPrimaryImageId.value = image.id
  settingPrimaryImageId.value = image.id
  imageActionError.value = ''

  try {
    const response = await $fetch<GameResponse>(`/api/admin/games/${gameId.value}/images/${image.id}/primary`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: requestHeaders.value,
    })

    game.value = (response as GameResponse).data ?? (response as unknown as Game)
    selectedPrimaryImageId.value = game.value.images?.find(item => item.is_primary)?.id ?? null
  } catch (error) {
    selectedPrimaryImageId.value = previousPrimaryImageId
    imageActionError.value = 'Failed to update the primary image. Please try again.'
    console.error(error)
  } finally {
    settingPrimaryImageId.value = null
  }
}

watch(
  () => [gameId.value, authHeader.value.Authorization],
  async () => {
    if (!authHeader.value.Authorization) {
      return
    }

    await loadGame()
  },
  { immediate: true },
)
</script>

<template>
  <section class="rounded-xl border border-zinc-800 bg-zinc-900">

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading game...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="game" class="space-y-6 p-6">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
          <div>
            <dt class="text-zinc-400">ID</dt>
            <dd class="mt-1 text-zinc-100">{{ game.id }}</dd>
          </div>
          <div>
            <dt class="text-zinc-400">Name</dt>
            <dd class="mt-1 text-zinc-100">{{ game.name }}</dd>
          </div>
          <div>
            <dt class="text-zinc-400">Slug</dt>
            <dd class="mt-1 text-zinc-100">{{ game.slug }}</dd>
          </div>
          <div>
            <dt class="text-zinc-400">Studio</dt>
            <dd class="mt-1 text-zinc-100">{{ game.publisher?.name ?? '-' }}</dd>
          </div>
          <div>
            <dt class="text-zinc-400">Game type</dt>
            <dd class="mt-1 text-zinc-100">{{ game.game_type || '-' }}</dd>
          </div>
          <div>
            <dt class="text-zinc-400">Categories</dt>
            <dd class="mt-1 text-zinc-100">{{ (game.categories ?? []).map(category => category.name).join(', ') || '-' }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-zinc-400">Description</dt>
            <dd class="mt-1 whitespace-pre-line break-words text-zinc-100">{{ game.description || '-' }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-zinc-400">Currencies</dt>
            <dd class="mt-1 text-zinc-100">{{ (game.currencies ?? []).map(currency => currency.code).join(', ') || '-' }}</dd>
          </div>
          <div class="sm:col-span-2">
            <dt class="text-zinc-400">Image URL</dt>
            <dd class="mt-1 break-all text-zinc-100">{{ game.image_url || '-' }}</dd>
          </div>
        </dl>

        <div class="space-y-3 border-t border-zinc-800 pt-6">
          <div class="flex items-center justify-between gap-4">
            <div>
              <h2 class="text-base font-semibold text-zinc-100">Images</h2>
              <p class="mt-1 text-xs text-zinc-500">Canonical game images and their resolution variants.</p>
            </div>
            <span class="rounded-full border border-zinc-700 bg-zinc-950 px-2.5 py-1 text-xs text-zinc-300">
              {{ gameImages.length }} {{ gameImages.length === 1 ? 'image' : 'images' }}
            </span>
          </div>

          <p v-if="imageActionError" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
            {{ imageActionError }}
          </p>

          <div v-if="gameImages.length" class="grid gap-4 lg:grid-cols-2">
            <article
              v-for="image in gameImages"
              :key="image.id"
              class="overflow-hidden rounded-lg border bg-zinc-950/40 transition-colors"
              :class="image.is_primary ? 'border-amber-500/50' : 'border-zinc-800'"
            >
              <div class="flex aspect-[4/3] items-center justify-center bg-zinc-950 p-3">
                <img
                  v-if="image.previewVariant && !failedImageUrls.has(image.previewVariant.url)"
                  :src="image.previewVariant.url"
                  :alt="`${game.name} image`"
                  class="max-h-full max-w-full rounded object-contain"
                  loading="lazy"
                  @error="markImageFailed(image.previewVariant.url)"
                >
                <div v-else class="text-center text-xs text-zinc-500">
                  Preview unavailable
                </div>
              </div>

              <div class="space-y-3 border-t border-zinc-800 p-3">
                <div class="flex items-start justify-between gap-4">
                  <div>
                    <p class="text-sm font-medium text-zinc-200">Image #{{ image.id }}</p>
                    <p class="mt-1 text-xs text-zinc-500">
                      {{ image.variants.length }} {{ image.variants.length === 1 ? 'resolution' : 'resolutions' }}
                    </p>
                  </div>

                  <label
                    class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-xs font-medium transition-colors"
                    :class="image.is_primary ? 'border-amber-500/50 bg-amber-500/10 text-amber-300' : 'border-zinc-700 bg-zinc-900 text-zinc-300 hover:border-zinc-600'"
                  >
                    <input
                      v-model="selectedPrimaryImageId"
                      type="radio"
                      name="primary-game-image"
                      :value="image.id"
                      :disabled="settingPrimaryImageId !== null"
                      class="h-4 w-4 border-zinc-600 bg-zinc-800 text-amber-500 focus:ring-amber-500 disabled:cursor-wait"
                      @change="setPrimaryImage(image)"
                    >
                    <span v-if="settingPrimaryImageId === image.id">Saving...</span>
                    <span v-else>{{ image.is_primary ? 'Primary' : 'Set as primary' }}</span>
                  </label>
                </div>

                <div>
                  <p class="mb-2 text-[11px] font-medium uppercase tracking-wide text-zinc-500">Available resolutions</p>
                  <div class="flex flex-wrap gap-2">
                    <a
                      v-for="variant in image.variants"
                      :key="variant.id"
                      :href="variant.url"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="rounded-md border border-zinc-700 bg-zinc-900 px-2.5 py-1.5 text-xs text-zinc-300 hover:border-amber-500/50 hover:text-amber-300"
                    >
                      {{ variantLabel(variant) }} ↗
                    </a>
                  </div>
                </div>
              </div>
            </article>
          </div>

          <div v-else class="rounded-lg border border-dashed border-zinc-800 px-4 py-8 text-center text-sm text-zinc-500">
            No images.
          </div>
        </div>
      </div>

      <div v-else class="p-6 text-sm text-zinc-400">
        Game not found.
      </div>
  </section>
</template>
