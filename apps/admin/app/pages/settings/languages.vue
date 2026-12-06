<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Language = {
  id: number
  code: string
  name: string
  native_name: string | null
  locale: string
  is_default: boolean
  is_enabled: boolean
  sort_order: number
}

type LanguageCollectionResponse = {
  data: Language[]
}

type LanguageResponse = {
  data: Language
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const languages = ref<Language[]>([])
const isLoading = ref(false)
const isSaving = ref(false)
const deletingLanguageId = ref<number | null>(null)
const errorMessage = ref('')
const successMessage = ref('')
const editingLanguageId = ref<number | null>(null)

const languageForm = reactive({
  code: '',
  name: '',
  native_name: '',
  locale: 'en-US',
  is_default: false,
  is_enabled: true,
  sort_order: 0,
})

const resetLanguageForm = () => {
  editingLanguageId.value = null
  languageForm.code = ''
  languageForm.name = ''
  languageForm.native_name = ''
  languageForm.locale = 'en-US'
  languageForm.is_default = false
  languageForm.is_enabled = true
  languageForm.sort_order = 0
}

const apiFetch = <T>(path: string, options: any = {}) => {
  return $fetch<T>(path, {
    baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
    headers: {
      Accept: 'application/json',
      ...authHeader.value,
    },
    ...options,
  })
}

const loadLanguages = async () => {
  if (!authHeader.value.Authorization) {
    errorMessage.value = 'Admin session is missing. Please log in again.'
    languages.value = []
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<LanguageCollectionResponse>('/api/admin/languages', {
      query: {
        per_page: 300,
      },
    })

    languages.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load languages. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveLanguage = async () => {
  if (!languageForm.code.trim() || !languageForm.name.trim() || !languageForm.locale.trim()) {
    errorMessage.value = 'Code, name and locale are required.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  const payload = {
    code: languageForm.code.trim().toLowerCase(),
    name: languageForm.name.trim(),
    native_name: languageForm.native_name.trim() || null,
    locale: languageForm.locale.trim(),
    is_default: languageForm.is_default,
    is_enabled: languageForm.is_enabled,
    sort_order: Number(languageForm.sort_order),
  }

  try {
    if (editingLanguageId.value) {
      await apiFetch<LanguageResponse>(`/api/admin/languages/${editingLanguageId.value}`, {
        method: 'PUT',
        body: payload,
      })
      successMessage.value = 'Language updated successfully.'
    } else {
      await apiFetch<LanguageResponse>('/api/admin/languages', {
        method: 'POST',
        body: payload,
      })
      successMessage.value = 'Language created successfully.'
    }

    await loadLanguages()
    resetLanguageForm()
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to save language.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteLanguage = async (language: Language) => {
  if (deletingLanguageId.value) {
    return
  }

  deletingLanguageId.value = language.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await apiFetch<void>(`/api/admin/languages/${language.id}`, {
      method: 'DELETE',
    })

    successMessage.value = `Language ${language.code} deleted.`

    if (editingLanguageId.value === language.id) {
      resetLanguageForm()
    }

    await loadLanguages()
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to delete language.'
    console.error(error)
  } finally {
    deletingLanguageId.value = null
  }
}

const editLanguage = (language: Language) => {
  editingLanguageId.value = language.id
  languageForm.code = language.code
  languageForm.name = language.name
  languageForm.native_name = language.native_name ?? ''
  languageForm.locale = language.locale
  languageForm.is_default = language.is_default
  languageForm.is_enabled = language.is_enabled
  languageForm.sort_order = language.sort_order
}

onMounted(async () => {
  await loadLanguages()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <div class="space-y-1">
          <h2 class="text-lg font-semibold text-white">Languages</h2>
          <p class="text-sm text-zinc-400">Manage UI languages and default locale</p>
        </div>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving"
          @click="loadLanguages"
        >
          Refresh
        </button>
      </header>

      <div class="space-y-4 border-b border-zinc-800 p-6">
        <h3 class="text-base font-semibold text-white">
          {{ editingLanguageId ? `Edit Language #${editingLanguageId}` : 'Create Language' }}
        </h3>

        <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="saveLanguage">
          <label class="space-y-1 text-sm text-zinc-300">
            <span>Code (ISO)</span>
            <input
              v-model="languageForm.code"
              type="text"
              maxlength="10"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 lowercase outline-none ring-amber-500/50 focus:ring"
              placeholder="en"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Name</span>
            <input
              v-model="languageForm.name"
              type="text"
              maxlength="255"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="English"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Native Name</span>
            <input
              v-model="languageForm.native_name"
              type="text"
              maxlength="255"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="English"
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Locale</span>
            <input
              v-model="languageForm.locale"
              type="text"
              maxlength="16"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="en-US"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Sort Order</span>
            <input
              v-model.number="languageForm.sort_order"
              type="number"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            >
          </label>

          <div class="flex items-center gap-6 self-end pb-2">
            <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
              <input v-model="languageForm.is_enabled" type="checkbox" class="h-4 w-4 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
              <span>Enabled</span>
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-zinc-300">
              <input v-model="languageForm.is_default" type="checkbox" class="h-4 w-4 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
              <span>Default</span>
            </label>
          </div>

          <div class="md:col-span-2 flex items-center gap-2">
            <button
              type="submit"
              class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isSaving"
            >
              {{ isSaving ? 'Saving...' : (editingLanguageId ? 'Update Language' : 'Create Language') }}
            </button>

            <button
              v-if="editingLanguageId"
              type="button"
              class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
              :disabled="isSaving"
              @click="resetLanguageForm"
            >
              Cancel
            </button>
          </div>
        </form>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading languages...
      </div>

      <div v-else class="space-y-4 p-6">
        <p
          v-if="errorMessage"
          class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300"
        >
          {{ errorMessage }}
        </p>

        <p
          v-if="successMessage"
          class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300"
        >
          {{ successMessage }}
        </p>

        <div v-if="languages.length === 0" class="text-sm text-zinc-400">
          No languages found.
        </div>

        <div v-if="languages.length > 0" class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">ID</th>
                <th class="px-4 py-3 font-medium">Code</th>
                <th class="px-4 py-3 font-medium">Name</th>
                <th class="px-4 py-3 font-medium">Native</th>
                <th class="px-4 py-3 font-medium">Locale</th>
                <th class="px-4 py-3 font-medium">Default</th>
                <th class="px-4 py-3 font-medium">Enabled</th>
                <th class="px-4 py-3 font-medium">Sort</th>
                <th class="px-4 py-3 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr
                v-for="language in languages"
                :key="language.id"
                class="cursor-pointer hover:bg-zinc-800/40"
                :class="editingLanguageId === language.id ? 'bg-zinc-800/50' : ''"
                @click="editLanguage(language)"
              >
                <td class="px-4 py-3">{{ language.id }}</td>
                <td class="px-4 py-3 font-medium">{{ language.code }}</td>
                <td class="px-4 py-3">{{ language.name }}</td>
                <td class="px-4 py-3">{{ language.native_name || '-' }}</td>
                <td class="px-4 py-3">{{ language.locale }}</td>
                <td class="px-4 py-3">{{ language.is_default ? 'Yes' : 'No' }}</td>
                <td class="px-4 py-3">{{ language.is_enabled ? 'Yes' : 'No' }}</td>
                <td class="px-4 py-3">{{ language.sort_order }}</td>
                <td class="px-4 py-3">
                  <button
                    type="button"
                    class="rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300 hover:bg-rose-500/10 disabled:opacity-50"
                    :disabled="deletingLanguageId === language.id || language.is_default"
                    @click.stop="deleteLanguage(language)"
                  >
                    {{ deletingLanguageId === language.id ? 'Deleting...' : 'Delete' }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </SettingsSectionLayout>
</template>
