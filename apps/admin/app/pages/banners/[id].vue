<script setup lang="ts">
definePageMeta({
  layout: 'dashboard',
})

type AdminBanner = {
  id?: number
  title: Record<string, string>
  subtitle: Record<string, string> | null
  cta_label: Record<string, string> | null
  image_url: string
  mobile_image_url: string | null
  link_type: string
  link_target: string | null
  bonus_id: number | null
  bonus?: {
    id: number
    code: string
    name: string
    status: string
  } | null
  status: string
  starts_at: string | null
  ends_at: string | null
  audience: string
  metadata: Record<string, unknown> | null
  placements?: PlacementItem[]
}

type BannerActionResponse = {
  message?: string
  data: AdminBanner
}

type BannerResponse = {
  data: AdminBanner
}

type BannerPlacement = {
  id: number
  key: string
  label: string
  is_active: boolean
  include_in_bootstrap: boolean
  max_items: number | null
}

type PlacementCollectionResponse = {
  data: BannerPlacement[]
}

type PlacementItem = {
  id: number
  placement_id: number
  placement_key: string | null
  placement_label: string | null
  sort_order: number
  is_active: boolean
  starts_at: string | null
  ends_at: string | null
}

type BonusOption = {
  id: number
  code: string
  name: string
  status: string
}

type BonusCollectionResponse = {
  data: BonusOption[]
}

const route = useRoute()
const router = useRouter()
const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const bannerIdParam = computed(() => String(route.params.id ?? ''))
const isCreateMode = computed(() => bannerIdParam.value === 'new')

const statusOptions = ['draft', 'active', 'inactive']
const audienceOptions = ['all', 'guests', 'authenticated']
const linkTypeOptions = ['none', 'internal', 'external', 'bonus', 'game', 'category']

const form = reactive({
  title_en: '',
  title_ru: '',
  subtitle_en: '',
  subtitle_ru: '',
  cta_label_en: '',
  cta_label_ru: '',
  image_url: '',
  mobile_image_url: '',
  link_type: 'none',
  link_target: '',
  bonus_id: null as number | null,
  status: 'draft',
  starts_at: '',
  ends_at: '',
  audience: 'all',
})

const metadataText = ref('')
const placements = ref<BannerPlacement[]>([])
const placementItems = ref<PlacementItem[]>([])
const bonuses = ref<BonusOption[]>([])
const attachForm = reactive({
  placement_id: null as number | null,
  sort_order: 100,
  is_active: true,
  starts_at: '',
  ends_at: '',
})

const isLoading = ref(false)
const isSubmitting = ref(false)
const isDesktopImageUploading = ref(false)
const isMobileImageUploading = ref(false)
const isImageUploading = computed(() => isDesktopImageUploading.value || isMobileImageUploading.value)
const isDeleting = ref(false)
const isSavingPlacementId = ref<number | null>(null)
const isDetachingPlacementId = ref<number | null>(null)
const isAttachingPlacement = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const placementErrorMessage = ref('')

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const pageTitle = computed(() => isCreateMode.value ? 'Create Banner' : `Edit Banner #${bannerIdParam.value}`)

const normalizeDateForInput = (value: string | null | undefined): string => {
  if (!value) {
    return ''
  }

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) {
    return ''
  }

  return date.toISOString().slice(0, 16)
}

const dateInputToPayload = (value: string): string | null => {
  if (value.trim() === '') {
    return null
  }

  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? null : date.toISOString()
}

const localizedMap = (en: string, ru: string): Record<string, string> | null => {
  const payload: Record<string, string> = {}

  if (en.trim() !== '') {
    payload.en = en.trim()
  }

  if (ru.trim() !== '') {
    payload.ru = ru.trim()
  }

  return Object.keys(payload).length > 0 ? payload : null
}

const applyBannerToForm = (banner: AdminBanner) => {
  form.title_en = banner.title?.en ?? ''
  form.title_ru = banner.title?.ru ?? ''
  form.subtitle_en = banner.subtitle?.en ?? ''
  form.subtitle_ru = banner.subtitle?.ru ?? ''
  form.cta_label_en = banner.cta_label?.en ?? ''
  form.cta_label_ru = banner.cta_label?.ru ?? ''
  form.image_url = banner.image_url ?? ''
  form.mobile_image_url = banner.mobile_image_url ?? ''
  form.link_type = banner.link_type ?? 'none'
  form.link_target = banner.link_target ?? ''
  form.bonus_id = banner.bonus_id
  form.status = banner.status ?? 'draft'
  form.starts_at = normalizeDateForInput(banner.starts_at)
  form.ends_at = normalizeDateForInput(banner.ends_at)
  form.audience = banner.audience ?? 'all'
  metadataText.value = banner.metadata ? JSON.stringify(banner.metadata, null, 2) : ''
  placementItems.value = banner.placements ?? []
}

const loadBanner = async () => {
  if (isCreateMode.value) {
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<BannerResponse>(`/api/admin/banners/${bannerIdParam.value}`, {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    applyBannerToForm(response.data)
  } catch (error) {
    errorMessage.value = 'Failed to load selected banner.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const loadPlacements = async () => {
  try {
    const response = await $fetch<PlacementCollectionResponse>('/api/admin/banner-placements', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
      },
    })

    placements.value = response.data ?? []
  } catch (error) {
    console.error(error)
  }
}

const loadBonuses = async () => {
  try {
    const response = await $fetch<BonusCollectionResponse>('/api/admin/bonuses', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: 100,
      },
    })

    bonuses.value = response.data ?? []
  } catch (error) {
    console.error(error)
  }
}

const buildPayload = () => {
  const title = localizedMap(form.title_en, form.title_ru)
  if (!title) {
    throw new Error('At least English or Russian title is required.')
  }

  let parsedMetadata: Record<string, unknown> | null = null
  if (metadataText.value.trim() !== '') {
    const parsed = JSON.parse(metadataText.value)
    if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
      throw new Error('Metadata must be a JSON object.')
    }
    parsedMetadata = parsed as Record<string, unknown>
  }

  return {
    title,
    subtitle: localizedMap(form.subtitle_en, form.subtitle_ru),
    cta_label: localizedMap(form.cta_label_en, form.cta_label_ru),
    image_url: form.image_url.trim(),
    mobile_image_url: form.mobile_image_url.trim() || null,
    link_type: form.link_type,
    link_target: form.link_type === 'none' || form.link_type === 'bonus'
      ? null
      : form.link_target.trim(),
    bonus_id: form.link_type === 'bonus' ? form.bonus_id : null,
    status: form.status,
    starts_at: dateInputToPayload(form.starts_at),
    ends_at: dateInputToPayload(form.ends_at),
    audience: form.audience,
    metadata: parsedMetadata,
  }
}

const submitBanner = async () => {
  isSubmitting.value = true
  errorMessage.value = ''
  successMessage.value = ''

  try {
    const payload = buildPayload()
    let response: BannerActionResponse

    if (isCreateMode.value) {
      response = await $fetch<BannerActionResponse>('/api/admin/banners', {
        method: 'POST',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Banner created.'
      const createdId = response.data?.id
      if (createdId) {
        await router.replace(`/banners/${createdId}`)
        return
      }
    } else {
      response = await $fetch<BannerActionResponse>(`/api/admin/banners/${bannerIdParam.value}`, {
        method: 'PUT',
        baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
        headers: headers.value,
        body: payload,
      })

      successMessage.value = response.message ?? 'Banner updated.'
      applyBannerToForm(response.data)
    }
  } catch (error: any) {
    errorMessage.value = error?.data?.message || error?.message || 'Failed to save banner.'
    console.error(error)
  } finally {
    isSubmitting.value = false
  }
}

const deleteBanner = async () => {
  if (isCreateMode.value) {
    return
  }

  const confirmed = window.confirm(`Delete banner #${bannerIdParam.value}?`)
  if (!confirmed) {
    return
  }

  isDeleting.value = true
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/banners/${bannerIdParam.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await router.push('/banners')
  } catch (error: any) {
    errorMessage.value = error?.data?.message || 'Failed to delete banner.'
    console.error(error)
  } finally {
    isDeleting.value = false
  }
}

const attachedPlacementIds = computed(() => new Set(placementItems.value.map(item => item.placement_id)))
const availablePlacements = computed(() => placements.value.filter(placement => !attachedPlacementIds.value.has(placement.id)))

const refreshBannerPlacements = async () => {
  if (!isCreateMode.value) {
    await loadBanner()
  }
}

const attachPlacement = async () => {
  if (isCreateMode.value || attachForm.placement_id === null) {
    return
  }

  isAttachingPlacement.value = true
  placementErrorMessage.value = ''

  try {
    await $fetch(`/api/admin/banner-placements/${attachForm.placement_id}/banners`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        banner_id: Number(bannerIdParam.value),
        sort_order: attachForm.sort_order,
        is_active: attachForm.is_active,
        starts_at: dateInputToPayload(attachForm.starts_at),
        ends_at: dateInputToPayload(attachForm.ends_at),
      },
    })

    attachForm.placement_id = null
    attachForm.sort_order = 100
    attachForm.is_active = true
    attachForm.starts_at = ''
    attachForm.ends_at = ''
    await refreshBannerPlacements()
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to attach placement.'
    console.error(error)
  } finally {
    isAttachingPlacement.value = false
  }
}

const updatePlacementItem = async (item: PlacementItem) => {
  if (!item.placement_id || isCreateMode.value) {
    return
  }

  isSavingPlacementId.value = item.id
  placementErrorMessage.value = ''

  try {
    await $fetch(`/api/admin/banner-placements/${item.placement_id}/banners/${bannerIdParam.value}`, {
      method: 'PUT',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      body: {
        sort_order: item.sort_order,
        is_active: item.is_active,
        starts_at: dateInputToPayload(normalizeDateForInput(item.starts_at)),
        ends_at: dateInputToPayload(normalizeDateForInput(item.ends_at)),
      },
    })

    await refreshBannerPlacements()
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to update placement item.'
    console.error(error)
  } finally {
    isSavingPlacementId.value = null
  }
}

const detachPlacementItem = async (item: PlacementItem) => {
  if (!item.placement_id || isCreateMode.value) {
    return
  }

  const confirmed = window.confirm(`Remove banner from ${item.placement_key}?`)
  if (!confirmed) {
    return
  }

  isDetachingPlacementId.value = item.id
  placementErrorMessage.value = ''

  try {
    await $fetch(`/api/admin/banner-placements/${item.placement_id}/banners/${bannerIdParam.value}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await refreshBannerPlacements()
  } catch (error: any) {
    placementErrorMessage.value = error?.data?.message || 'Failed to detach placement item.'
    console.error(error)
  } finally {
    isDetachingPlacementId.value = null
  }
}

watch(() => form.link_type, (nextType) => {
  if (nextType !== 'bonus') {
    form.bonus_id = null
  }

  if (nextType === 'none' || nextType === 'bonus') {
    form.link_target = ''
  }
})

onMounted(async () => {
  await Promise.all([
    loadPlacements(),
    loadBonuses(),
    loadBanner(),
  ])
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Banners</h1>
      <p class="mt-1 text-sm text-zinc-400">Create banner content and attach it to display placements.</p>
    </div>

    <section class="space-y-6 rounded-xl border border-zinc-800 bg-zinc-900 p-6">
      <header class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold text-white">{{ pageTitle }}</h2>

        <NuxtLink to="/banners" class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800">
          Back to banners
        </NuxtLink>
      </header>

      <div v-if="isLoading" class="text-sm text-zinc-400">Loading selected banner...</div>
      <div v-if="errorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ errorMessage }}</div>
      <div v-if="successMessage" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">{{ successMessage }}</div>

      <form class="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_360px]" @submit.prevent="submitBanner">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <label class="space-y-1 text-sm text-zinc-300">
            <span>Title EN</span>
            <input v-model="form.title_en" type="text" maxlength="255" required class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Title RU</span>
            <input v-model="form.title_ru" type="text" maxlength="255" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Subtitle EN</span>
            <textarea v-model="form.subtitle_en" rows="2" maxlength="500" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting" />
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Subtitle RU</span>
            <textarea v-model="form.subtitle_ru" rows="2" maxlength="500" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting" />
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>CTA Label EN</span>
            <input v-model="form.cta_label_en" type="text" maxlength="255" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>CTA Label RU</span>
            <input v-model="form.cta_label_ru" type="text" maxlength="255" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <AdminImageUpload
            v-model="form.image_url"
            scope="banners"
            required
            class="md:col-span-2"
            heading="Desktop image"
            hint="5:2 · 2000×800"
            :disabled="isSubmitting"
            @uploading="isDesktopImageUploading = $event"
          />

          <AdminImageUpload
            v-model="form.mobile_image_url"
            scope="banners"
            class="md:col-span-2"
            heading="Mobile image"
            hint="4:3 · 1200×900"
            :disabled="isSubmitting"
            @uploading="isMobileImageUploading = $event"
          />

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Link Type</span>
            <select v-model="form.link_type" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
              <option v-for="option in linkTypeOptions" :key="option" :value="option">{{ option }}</option>
            </select>
          </label>

          <label v-if="form.link_type === 'bonus'" class="space-y-1 text-sm text-zinc-300">
            <span>Bonus</span>
            <select v-model="form.bonus_id" required class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
              <option :value="null">Select bonus</option>
              <option v-for="bonus in bonuses" :key="bonus.id" :value="bonus.id">
                {{ bonus.code }} - {{ bonus.name }}
              </option>
            </select>
          </label>

          <label v-else class="space-y-1 text-sm text-zinc-300">
            <span>Link Target</span>
            <input v-model="form.link_target" type="text" maxlength="2048" :required="!['none', 'bonus'].includes(form.link_type)" placeholder="/promotions" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring disabled:opacity-60" :disabled="isSubmitting || form.link_type === 'none'">
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Status</span>
            <select v-model="form.status" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
              <option v-for="option in statusOptions" :key="option" :value="option">{{ option }}</option>
            </select>
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Audience</span>
            <select v-model="form.audience" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
              <option v-for="option in audienceOptions" :key="option" :value="option">{{ option }}</option>
            </select>
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Starts At</span>
            <input v-model="form.starts_at" type="datetime-local" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Ends At</span>
            <input v-model="form.ends_at" type="datetime-local" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring" :disabled="isSubmitting">
          </label>

          <label class="space-y-1 text-sm text-zinc-300 md:col-span-2">
            <span>Metadata JSON</span>
            <textarea v-model="metadataText" rows="5" class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 font-mono text-xs text-zinc-100 outline-none ring-amber-500/50 focus:ring" placeholder='{"tracking_label":"summer"}' :disabled="isSubmitting" />
          </label>
        </div>

        <aside class="space-y-4">
          <div class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-950">
            <div class="border-b border-zinc-800 px-3 py-2 text-xs font-medium text-zinc-400">Desktop preview</div>
            <div class="aspect-[5/2] bg-zinc-950">
              <img v-if="form.image_url" :src="form.image_url" :alt="form.title_en || 'Banner preview'" class="h-full w-full object-cover">
              <div v-else class="flex h-full items-center justify-center text-sm text-zinc-500">No image</div>
            </div>
            <div class="space-y-1 p-4">
              <h3 class="text-sm font-semibold text-white">{{ form.title_en || 'Untitled banner' }}</h3>
              <p class="text-xs text-zinc-400">{{ form.subtitle_en || 'No subtitle' }}</p>
              <p class="pt-1 text-xs text-emerald-300">{{ form.cta_label_en || 'No CTA' }}</p>
            </div>
          </div>

          <div class="overflow-hidden rounded-lg border border-zinc-800 bg-zinc-950">
            <div class="border-b border-zinc-800 px-3 py-2 text-xs font-medium text-zinc-400">Mobile preview</div>
            <div class="aspect-[4/3] bg-zinc-950">
              <img v-if="form.mobile_image_url || form.image_url" :src="form.mobile_image_url || form.image_url" :alt="form.title_en || 'Mobile banner preview'" class="h-full w-full object-cover">
              <div v-else class="flex h-full items-center justify-center text-sm text-zinc-500">No image</div>
            </div>
          </div>

          <button type="submit" class="w-full rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:cursor-not-allowed disabled:opacity-50" :disabled="isSubmitting || isImageUploading">
            {{ isImageUploading ? 'Uploading Image...' : (isSubmitting ? 'Saving Banner...' : (isCreateMode ? 'Create Banner' : 'Update Banner')) }}
          </button>
        </aside>
      </form>

      <section v-if="!isCreateMode" class="rounded-md border border-rose-500/30 bg-rose-500/10 p-4">
        <h3 class="text-sm font-semibold text-rose-200">Danger Zone</h3>
        <div class="mt-3">
          <button type="button" class="rounded-md border border-rose-500/40 bg-rose-500/20 px-4 py-2 text-sm font-medium text-rose-200 hover:bg-rose-500/30 disabled:opacity-50" :disabled="isDeleting || isSubmitting" @click="deleteBanner">
            {{ isDeleting ? 'Deleting Banner...' : 'Delete Banner' }}
          </button>
        </div>
      </section>
    </section>

    <section v-if="!isCreateMode" class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Placement Assignment</h2>
      </header>

      <div class="space-y-5 p-6">
        <div v-if="placementErrorMessage" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">{{ placementErrorMessage }}</div>

        <form class="grid grid-cols-1 gap-3 rounded-lg border border-zinc-800 bg-zinc-950/50 p-4 md:grid-cols-6" @submit.prevent="attachPlacement">
          <select v-model="attachForm.placement_id" required class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
            <option :value="null">Select placement</option>
            <option v-for="placement in availablePlacements" :key="placement.id" :value="placement.id">
              {{ placement.key }} - {{ placement.label }}
            </option>
          </select>
          <input v-model.number="attachForm.sort_order" type="number" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            <input v-model="attachForm.is_active" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500">
            Active
          </label>
          <input v-model="attachForm.starts_at" type="datetime-local" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <input v-model="attachForm.ends_at" type="datetime-local" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
          <button type="submit" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:opacity-50" :disabled="isAttachingPlacement || availablePlacements.length === 0">
            {{ isAttachingPlacement ? 'Attaching...' : 'Attach' }}
          </button>
        </form>

        <div v-if="placementItems.length === 0" class="text-sm text-zinc-400">This banner is not attached to any placement.</div>
        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">Placement</th>
                <th class="px-4 py-3 font-medium">Order</th>
                <th class="px-4 py-3 font-medium">Active</th>
                <th class="px-4 py-3 font-medium">Starts</th>
                <th class="px-4 py-3 font-medium">Ends</th>
                <th class="px-4 py-3 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800">
              <tr v-for="item in placementItems" :key="item.id">
                <td class="px-4 py-3">
                  <div class="font-mono text-xs text-zinc-200">{{ item.placement_key }}</div>
                  <div class="text-xs text-zinc-500">{{ item.placement_label }}</div>
                </td>
                <td class="px-4 py-3">
                  <input v-model.number="item.sort_order" type="number" class="w-24 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring">
                </td>
                <td class="px-4 py-3">
                  <input v-model="item.is_active" type="checkbox" class="h-4 w-4 rounded border-zinc-700 bg-zinc-950 text-amber-500">
                </td>
                <td class="px-4 py-3">
                  <input :value="normalizeDateForInput(item.starts_at)" type="datetime-local" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring" @input="item.starts_at = ($event.target as HTMLInputElement).value">
                </td>
                <td class="px-4 py-3">
                  <input :value="normalizeDateForInput(item.ends_at)" type="datetime-local" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 outline-none ring-amber-500/50 focus:ring" @input="item.ends_at = ($event.target as HTMLInputElement).value">
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2">
                    <button type="button" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-300 hover:bg-emerald-500/20 disabled:opacity-50" :disabled="isSavingPlacementId === item.id" @click="updatePlacementItem(item)">
                      {{ isSavingPlacementId === item.id ? 'Saving...' : 'Save' }}
                    </button>
                    <button type="button" class="rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:opacity-50" :disabled="isDetachingPlacementId === item.id" @click="detachPlacementItem(item)">
                      {{ isDetachingPlacementId === item.id ? 'Removing...' : 'Remove' }}
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </section>
</template>
