<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type FooterLink = {
  id: number
  footer_section_id: number
  label: Record<string, string>
  link_type: 'internal' | 'external' | 'email'
  target: Record<string, string>
  sort_order: number
  is_active: boolean
}

type FooterSection = {
  id: number
  title: Record<string, string>
  sort_order: number
  is_active: boolean
  links: FooterLink[]
}

type FooterSettingsResponse = {
  data: FooterSection[]
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const sections = ref<FooterSection[]>([])
const selectedSectionId = ref<number | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')
const successMessage = ref('')

const newSection = reactive({
  titleEn: '',
  titleRu: '',
})

const newLink = reactive({
  labelEn: '',
  labelRu: '',
  linkType: 'internal' as FooterLink['link_type'],
  targetEn: '',
  targetRu: '',
})

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      ...authHeader.value,
    },
    ...options,
  })
}

const selectedSection = computed(() => {
  if (!selectedSectionId.value) {
    return null
  }

  return sections.value.find(section => section.id === selectedSectionId.value) ?? null
})

const ensureSelectedSection = () => {
  if (selectedSectionId.value && sections.value.some(section => section.id === selectedSectionId.value)) {
    return
  }

  selectedSectionId.value = sections.value[0]?.id ?? null
}

const loadFooterSettings = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<FooterSettingsResponse>('/api/admin/settings/footer')
    sections.value = response.data ?? []
    ensureSelectedSection()
  } catch (error) {
    errorMessage.value = 'Failed to load footer settings.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const clearMessages = () => {
  errorMessage.value = ''
  successMessage.value = ''
}

const createSection = async () => {
  clearMessages()

  const titleEn = newSection.titleEn.trim()
  const titleRu = newSection.titleRu.trim()

  if (!titleEn && !titleRu) {
    errorMessage.value = 'Section title is required in at least one locale.'
    return
  }

  isSaving.value = true

  try {
    await apiFetch('/api/admin/settings/footer/sections', {
      method: 'POST',
      body: {
        title: {
          ...(titleEn ? { en: titleEn } : {}),
          ...(titleRu ? { ru: titleRu } : {}),
        },
      },
    })

    newSection.titleEn = ''
    newSection.titleRu = ''
    await loadFooterSettings()
    successMessage.value = 'Section created.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to create section.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const saveSection = async (section: FooterSection) => {
  clearMessages()
  isSaving.value = true

  try {
    await apiFetch(`/api/admin/settings/footer/sections/${section.id}`, {
      method: 'PUT',
      body: {
        title: section.title,
        is_active: section.is_active,
      },
    })

    successMessage.value = 'Section updated.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to update section.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteSection = async (section: FooterSection) => {
  clearMessages()

  if (!window.confirm(`Delete section "${section.title.en ?? section.title.ru ?? 'Untitled'}"?`)) {
    return
  }

  isSaving.value = true

  try {
    await apiFetch(`/api/admin/settings/footer/sections/${section.id}`, {
      method: 'DELETE',
    })

    await loadFooterSettings()
    successMessage.value = 'Section deleted.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to delete section.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const reorderSections = async (nextOrderIds: number[]) => {
  await apiFetch('/api/admin/settings/footer/sections/reorder', {
    method: 'POST',
    body: {
      section_ids: nextOrderIds,
    },
  })
}

const moveSection = async (index: number, direction: -1 | 1) => {
  const targetIndex = index + direction
  if (targetIndex < 0 || targetIndex >= sections.value.length) {
    return
  }

  clearMessages()
  isSaving.value = true

  try {
    const next = [...sections.value]
    const [item] = next.splice(index, 1)

    if (!item) {
      return
    }

    next.splice(targetIndex, 0, item)

    await reorderSections(next.map(section => section.id))
    await loadFooterSettings()
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to reorder sections.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const createLink = async () => {
  if (!selectedSection.value) {
    return
  }

  clearMessages()

  const labelEn = newLink.labelEn.trim()
  const labelRu = newLink.labelRu.trim()
  const targetEn = newLink.targetEn.trim()
  const targetRu = newLink.targetRu.trim()

  if (!labelEn && !labelRu) {
    errorMessage.value = 'Link label is required in at least one locale.'
    return
  }

  if (!targetEn && !targetRu) {
    errorMessage.value = 'Link target is required in at least one locale.'
    return
  }

  isSaving.value = true

  try {
    await apiFetch(`/api/admin/settings/footer/sections/${selectedSection.value.id}/links`, {
      method: 'POST',
      body: {
        label: {
          ...(labelEn ? { en: labelEn } : {}),
          ...(labelRu ? { ru: labelRu } : {}),
        },
        link_type: newLink.linkType,
        target: {
          ...(targetEn ? { en: targetEn } : {}),
          ...(targetRu ? { ru: targetRu } : {}),
        },
      },
    })

    newLink.labelEn = ''
    newLink.labelRu = ''
    newLink.targetEn = ''
    newLink.targetRu = ''
    newLink.linkType = 'internal'

    await loadFooterSettings()
    successMessage.value = 'Link created.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to create link.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const saveLink = async (link: FooterLink) => {
  clearMessages()
  isSaving.value = true

  try {
    await apiFetch(`/api/admin/settings/footer/links/${link.id}`, {
      method: 'PUT',
      body: {
        label: link.label,
        link_type: link.link_type,
        target: link.target,
        is_active: link.is_active,
      },
    })

    successMessage.value = 'Link updated.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to update link.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteLink = async (link: FooterLink) => {
  clearMessages()

  if (!window.confirm(`Delete link "${link.label.en ?? link.label.ru ?? 'Untitled'}"?`)) {
    return
  }

  isSaving.value = true

  try {
    await apiFetch(`/api/admin/settings/footer/links/${link.id}`, {
      method: 'DELETE',
    })

    await loadFooterSettings()
    successMessage.value = 'Link deleted.'
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to delete link.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const moveLink = async (index: number, direction: -1 | 1) => {
  if (!selectedSection.value) {
    return
  }

  const links = selectedSection.value.links
  const targetIndex = index + direction

  if (targetIndex < 0 || targetIndex >= links.length) {
    return
  }

  clearMessages()
  isSaving.value = true

  try {
    const next = [...links]
    const [item] = next.splice(index, 1)

    if (!item) {
      return
    }

    next.splice(targetIndex, 0, item)

    await apiFetch(`/api/admin/settings/footer/sections/${selectedSection.value.id}/links/reorder`, {
      method: 'POST',
      body: {
        link_ids: next.map(link => link.id),
      },
    })

    await loadFooterSettings()
  } catch (error: any) {
    errorMessage.value = error?.data?.message ?? 'Failed to reorder links.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  await loadFooterSettings()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="space-y-1 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Footer Builder</h2>
        <p class="text-sm text-zinc-400">Manage footer sections and links for frontend.</p>
      </header>

      <div class="p-6">
        <p v-if="errorMessage" class="mb-4 rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>

        <p v-if="successMessage" class="mb-4 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
          {{ successMessage }}
        </p>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-[360px,1fr]" :class="isLoading ? 'opacity-60' : ''">
          <aside class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
            <h3 class="text-sm font-semibold text-white">Sections</h3>

            <div class="space-y-2">
              <input
                v-model="newSection.titleEn"
                type="text"
                class="w-full rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100"
                placeholder="Section title (en)"
              >
              <input
                v-model="newSection.titleRu"
                type="text"
                class="w-full rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100"
                placeholder="Section title (ru)"
              >
              <button
                type="button"
                class="w-full rounded-md bg-amber-500 px-3 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-60"
                :disabled="isSaving"
                @click="createSection"
              >
                Add Section
              </button>
            </div>

            <div v-if="sections.length === 0" class="text-sm text-zinc-400">
              No sections yet.
            </div>

            <div class="space-y-2">
              <button
                v-for="(section, index) in sections"
                :key="section.id"
                type="button"
                class="w-full rounded-md border px-3 py-2 text-left transition"
                :class="selectedSectionId === section.id
                  ? 'border-amber-500/60 bg-amber-500/10 text-amber-300'
                  : 'border-zinc-700 bg-zinc-900 text-zinc-200 hover:bg-zinc-800'"
                @click="selectedSectionId = section.id"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="truncate">{{ section.title.en || section.title.ru || 'Untitled section' }}</span>
                  <span class="text-xs text-zinc-500">#{{ section.sort_order }}</span>
                </div>
                <div class="mt-2 flex items-center gap-2">
                  <button
                    type="button"
                    class="rounded border border-zinc-700 px-2 py-1 text-xs"
                    :disabled="index === 0 || isSaving"
                    @click.stop="moveSection(index, -1)"
                  >
                    Up
                  </button>
                  <button
                    type="button"
                    class="rounded border border-zinc-700 px-2 py-1 text-xs"
                    :disabled="index === sections.length - 1 || isSaving"
                    @click.stop="moveSection(index, 1)"
                  >
                    Down
                  </button>
                  <button
                    type="button"
                    class="ml-auto rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300"
                    :disabled="isSaving"
                    @click.stop="deleteSection(section)"
                  >
                    Delete
                  </button>
                </div>
              </button>
            </div>
          </aside>

          <div class="space-y-4 rounded-lg border border-zinc-800 bg-zinc-950/40 p-4">
            <div v-if="!selectedSection" class="text-sm text-zinc-400">
              Select a section to manage links.
            </div>

            <template v-else>
              <h3 class="text-sm font-semibold text-white">Edit Section</h3>

              <div class="grid grid-cols-1 gap-2 md:grid-cols-2">
                <input
                  v-model="selectedSection.title.en"
                  type="text"
                  class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100"
                  placeholder="Section title (en)"
                >
                <input
                  v-model="selectedSection.title.ru"
                  type="text"
                  class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100"
                  placeholder="Section title (ru)"
                >
              </div>

              <div class="flex items-center gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
                  <input v-model="selectedSection.is_active" type="checkbox" class="h-4 w-4">
                  Active
                </label>
                <button
                  type="button"
                  class="rounded-md bg-amber-500 px-3 py-2 text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-60"
                  :disabled="isSaving"
                  @click="saveSection(selectedSection)"
                >
                  Save Section
                </button>
              </div>

              <div class="h-px bg-zinc-800" />

              <h3 class="text-sm font-semibold text-white">Add Link</h3>
              <div class="grid grid-cols-1 gap-2 md:grid-cols-2">
                <input v-model="newLink.labelEn" type="text" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100" placeholder="Label (en)">
                <input v-model="newLink.labelRu" type="text" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100" placeholder="Label (ru)">
                <select v-model="newLink.linkType" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100">
                  <option value="internal">internal</option>
                  <option value="external">external</option>
                  <option value="email">email</option>
                </select>
                <div />
                <input v-model="newLink.targetEn" type="text" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100" placeholder="Target (en)">
                <input v-model="newLink.targetRu" type="text" class="rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100" placeholder="Target (ru)">
              </div>

              <button
                type="button"
                class="rounded-md bg-emerald-500 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-600 disabled:opacity-60"
                :disabled="isSaving"
                @click="createLink"
              >
                Add Link
              </button>

              <div class="h-px bg-zinc-800" />

              <h3 class="text-sm font-semibold text-white">Links</h3>

              <div v-if="selectedSection.links.length === 0" class="text-sm text-zinc-400">
                No links in this section.
              </div>

              <div class="space-y-3">
                <div
                  v-for="(link, index) in selectedSection.links"
                  :key="link.id"
                  class="rounded-md border border-zinc-800 bg-zinc-900/70 p-3"
                >
                  <div class="grid grid-cols-1 gap-2 md:grid-cols-2">
                    <input v-model="link.label.en" type="text" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" placeholder="Label (en)">
                    <input v-model="link.label.ru" type="text" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" placeholder="Label (ru)">
                    <select v-model="link.link_type" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100">
                      <option value="internal">internal</option>
                      <option value="external">external</option>
                      <option value="email">email</option>
                    </select>
                    <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
                      <input v-model="link.is_active" type="checkbox" class="h-4 w-4">
                      Active
                    </label>
                    <input v-model="link.target.en" type="text" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" placeholder="Target (en)">
                    <input v-model="link.target.ru" type="text" class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" placeholder="Target (ru)">
                  </div>

                  <div class="mt-2 flex items-center gap-2">
                    <button
                      type="button"
                      class="rounded border border-zinc-700 px-2 py-1 text-xs"
                      :disabled="index === 0 || isSaving"
                      @click="moveLink(index, -1)"
                    >
                      Up
                    </button>
                    <button
                      type="button"
                      class="rounded border border-zinc-700 px-2 py-1 text-xs"
                      :disabled="index === selectedSection.links.length - 1 || isSaving"
                      @click="moveLink(index, 1)"
                    >
                      Down
                    </button>
                    <button
                      type="button"
                      class="rounded border border-amber-500/40 px-2 py-1 text-xs text-amber-300"
                      :disabled="isSaving"
                      @click="saveLink(link)"
                    >
                      Save
                    </button>
                    <button
                      type="button"
                      class="ml-auto rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300"
                      :disabled="isSaving"
                      @click="deleteLink(link)"
                    >
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </template>
          </div>
        </div>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
