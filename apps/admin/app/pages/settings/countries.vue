<script setup lang="ts">
import SettingsSectionLayout from '~/components/admin/SettingsSectionLayout.vue'

definePageMeta({
  layout: 'dashboard',
})

type Country = {
  id: number
  code: string
  name: string
  phone_code: string | null
  is_restricted: boolean
  is_enabled: boolean
  sort_order: number
}

type CountryCollectionResponse = {
  data: Country[]
}

type CountryResponse = {
  data: Country
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const countries = ref<Country[]>([])
const countryNameFilter = ref('')
const isLoading = ref(false)
const isSaving = ref(false)
const deletingCountryId = ref<number | null>(null)
const errorMessage = ref('')
const successMessage = ref('')
const editingCountryId = ref<number | null>(null)

const normalizedCountryNameFilter = computed(() => countryNameFilter.value.trim().toLocaleLowerCase())
const filteredCountries = computed(() => {
  if (!normalizedCountryNameFilter.value) {
    return countries.value
  }

  return countries.value.filter(country => country.name.toLocaleLowerCase().includes(normalizedCountryNameFilter.value))
})

const countryForm = reactive({
  code: '',
  name: '',
  phone_code: '',
  is_restricted: false,
  is_enabled: true,
  sort_order: 0,
})

const countryStatusSummary = computed(() => {
  if (countryForm.is_restricted) {
    return countryForm.is_enabled
      ? 'Access blocked. The country stays in general public lists but is excluded from the supported-countries popup.'
      : 'Access blocked. The country is also hidden from public lists and the supported-countries popup.'
  }

  return countryForm.is_enabled
    ? 'Access allowed. The country appears in public lists and the supported-countries popup.'
    : 'Access allowed. The country is hidden from public lists and the supported-countries popup.'
})

const resetCountryForm = () => {
  editingCountryId.value = null
  countryForm.code = ''
  countryForm.name = ''
  countryForm.phone_code = ''
  countryForm.is_restricted = false
  countryForm.is_enabled = true
  countryForm.sort_order = 0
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

const loadCountries = async () => {
  if (!authHeader.value.Authorization) {
    errorMessage.value = 'Admin session is missing. Please log in again.'
    countries.value = []
    return
  }

  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await apiFetch<CountryCollectionResponse>('/api/admin/countries', {
      query: {
        per_page: 300,
      },
    })

    countries.value = response.data ?? []
  } catch (error) {
    errorMessage.value = 'Failed to load countries. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const saveCountry = async () => {
  if (!countryForm.code.trim() || !countryForm.name.trim()) {
    errorMessage.value = 'Code and name are required.'
    return
  }

  isSaving.value = true
  errorMessage.value = ''
  successMessage.value = ''

  const normalizedPhoneCode = countryForm.phone_code.trim()

  const payload = {
    code: countryForm.code.trim().toUpperCase(),
    name: countryForm.name.trim(),
    phone_code: normalizedPhoneCode.length > 0 ? normalizedPhoneCode : null,
    is_restricted: countryForm.is_restricted,
    is_enabled: countryForm.is_enabled,
    sort_order: Number(countryForm.sort_order),
  }

  try {
    if (editingCountryId.value) {
      await apiFetch<CountryResponse>(`/api/admin/countries/${editingCountryId.value}`, {
        method: 'PUT',
        body: payload,
      })
      successMessage.value = 'Country updated successfully.'
    } else {
      await apiFetch<CountryResponse>('/api/admin/countries', {
        method: 'POST',
        body: payload,
      })
      successMessage.value = 'Country created successfully.'
    }

    await loadCountries()
    resetCountryForm()
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to save country.'
    console.error(error)
  } finally {
    isSaving.value = false
  }
}

const deleteCountry = async (country: Country) => {
  if (deletingCountryId.value) {
    return
  }

  deletingCountryId.value = country.id
  errorMessage.value = ''
  successMessage.value = ''

  try {
    await apiFetch<void>(`/api/admin/countries/${country.id}`, {
      method: 'DELETE',
    })

    successMessage.value = `Country ${country.code} deleted.`

    if (editingCountryId.value === country.id) {
      resetCountryForm()
    }

    await loadCountries()
  } catch (error: any) {
    const apiMessage = error?.data?.message
    errorMessage.value = typeof apiMessage === 'string' && apiMessage.length > 0
      ? apiMessage
      : 'Failed to delete country.'
    console.error(error)
  } finally {
    deletingCountryId.value = null
  }
}

const editCountry = (country: Country) => {
  editingCountryId.value = country.id
  countryForm.code = country.code
  countryForm.name = country.name
  countryForm.phone_code = country.phone_code ?? ''
  countryForm.is_restricted = country.is_restricted
  countryForm.is_enabled = country.is_enabled
  countryForm.sort_order = country.sort_order
}

onMounted(async () => {
  await loadCountries()
})
</script>

<template>
  <SettingsSectionLayout>
    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <div class="space-y-1">
          <h2 class="text-lg font-semibold text-white">Countries</h2>
          <p class="text-sm text-zinc-400">Manage countries and compliance restrictions</p>
        </div>

        <button
          type="button"
          class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
          :disabled="isLoading || isSaving"
          @click="loadCountries"
        >
          Refresh
        </button>
      </header>

      <div class="space-y-4 border-b border-zinc-800 p-6">
        <h3 class="text-base font-semibold text-white">
          {{ editingCountryId ? `Edit Country #${editingCountryId}` : 'Create Country' }}
        </h3>

        <form class="grid grid-cols-1 gap-4 md:grid-cols-2" @submit.prevent="saveCountry">
          <label class="space-y-1 text-sm text-zinc-300">
            <span>Code (ISO2)</span>
            <input
              v-model="countryForm.code"
              type="text"
              maxlength="2"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 uppercase outline-none ring-amber-500/50 focus:ring"
              placeholder="US"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Name</span>
            <input
              v-model="countryForm.name"
              type="text"
              maxlength="255"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="United States"
              required
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Phone Code</span>
            <input
              v-model="countryForm.phone_code"
              type="text"
              maxlength="8"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="+1"
            >
          </label>

          <label class="space-y-1 text-sm text-zinc-300">
            <span>Sort Order</span>
            <input
              v-model.number="countryForm.sort_order"
              type="number"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
            >
          </label>

          <div class="space-y-3 md:col-span-2">
            <div class="grid gap-3 md:grid-cols-2">
              <label
                class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 transition"
                :class="countryForm.is_enabled ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-zinc-700 bg-zinc-950/40'"
              >
                <input v-model="countryForm.is_enabled" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
                <span>
                  <span class="block text-sm font-semibold text-white">Enabled — visible in public lists</span>
                  <span class="mt-1 block text-xs leading-5 text-zinc-400">
                    Shows the country in public country lists. When it is not restricted, it also appears in the supported-countries popup. Turning this off does not block access.
                  </span>
                </span>
              </label>

              <label
                class="flex cursor-pointer items-start gap-3 rounded-lg border p-4 transition"
                :class="countryForm.is_restricted ? 'border-rose-500/40 bg-rose-500/5' : 'border-zinc-700 bg-zinc-950/40'"
              >
                <input v-model="countryForm.is_restricted" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 rounded border-zinc-600 bg-zinc-950 text-amber-500 focus:ring-amber-500">
                <span>
                  <span class="block text-sm font-semibold text-white">Restricted — access blocked</span>
                  <span class="mt-1 block text-xs leading-5 text-zinc-400">
                    Blocks the frontend and protected API access for visitors detected in this country. This applies regardless of the Enabled setting.
                  </span>
                </span>
              </label>
            </div>

            <p
              class="rounded-lg border px-4 py-3 text-sm leading-5"
              :class="countryForm.is_restricted ? 'border-rose-500/30 bg-rose-500/10 text-rose-200' : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200'"
            >
              <span class="font-semibold">Current result:</span>
              {{ countryStatusSummary }}
            </p>
          </div>

          <div class="md:col-span-2 flex items-center gap-2">
            <button
              type="submit"
              class="rounded-md border border-amber-500/60 px-4 py-2 text-sm font-medium text-amber-300 hover:bg-amber-500/10 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isSaving"
            >
              {{ isSaving ? 'Saving...' : (editingCountryId ? 'Update Country' : 'Create Country') }}
            </button>

            <button
              v-if="editingCountryId"
              type="button"
              class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
              :disabled="isSaving"
              @click="resetCountryForm"
            >
              Cancel
            </button>
          </div>
        </form>
      </div>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading countries...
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

        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
          <label class="space-y-1 text-sm text-zinc-300 md:min-w-80">
            <span>Filter by country name</span>
            <input
              v-model="countryNameFilter"
              type="text"
              maxlength="255"
              class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
              placeholder="Type a country name"
            >
          </label>

          <p class="text-sm text-zinc-400">
            Showing {{ filteredCountries.length }} of {{ countries.length }}
          </p>
        </div>

        <div v-if="countries.length === 0" class="text-sm text-zinc-400">
          No countries found.
        </div>

        <div v-else-if="filteredCountries.length === 0" class="text-sm text-zinc-400">
          No countries match the current filter.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
            <thead class="bg-zinc-950/40 text-zinc-300">
              <tr>
                <th class="px-4 py-3 font-medium">ID</th>
                <th class="px-4 py-3 font-medium">Code</th>
                <th class="px-4 py-3 font-medium">Name</th>
                <th class="px-4 py-3 font-medium">Phone</th>
                <th class="px-4 py-3 font-medium">Restricted</th>
                <th class="px-4 py-3 font-medium">Enabled</th>
                <th class="px-4 py-3 font-medium">Sort</th>
                <th class="px-4 py-3 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-zinc-800 text-zinc-100">
              <tr
                v-for="country in filteredCountries"
                :key="country.id"
                class="cursor-pointer hover:bg-zinc-800/40"
                :class="editingCountryId === country.id ? 'bg-zinc-800/50' : ''"
                @click="editCountry(country)"
              >
                <td class="px-4 py-3">{{ country.id }}</td>
                <td class="px-4 py-3 font-medium">{{ country.code }}</td>
                <td class="px-4 py-3">{{ country.name }}</td>
                <td class="px-4 py-3">{{ country.phone_code || '-' }}</td>
                <td class="px-4 py-3">{{ country.is_restricted ? 'Yes' : 'No' }}</td>
                <td class="px-4 py-3">{{ country.is_enabled ? 'Yes' : 'No' }}</td>
                <td class="px-4 py-3">{{ country.sort_order }}</td>
                <td class="px-4 py-3">
                  <button
                    type="button"
                    class="rounded border border-rose-500/40 px-2 py-1 text-xs text-rose-300 hover:bg-rose-500/10 disabled:opacity-50"
                    :disabled="deletingCountryId === country.id"
                    @click.stop="deleteCountry(country)"
                  >
                    {{ deletingCountryId === country.id ? 'Deleting...' : 'Delete' }}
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
