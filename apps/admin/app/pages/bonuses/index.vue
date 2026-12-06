<script setup lang="ts">

definePageMeta({
  layout: 'dashboard',
})

type AdminBonus = {
  id: number
  code: string
  name: string
  description: string | null
  type: string
  status: string
  currency_id: number | null
  currency: {
    id: number
    code: string
    name: string
    symbol: string | null
  } | null
  amount_minor: number | null
  percentage: number | null
  max_bonus_amount_minor: number | null
  min_deposit_amount_minor: number | null
  wagering_multiplier: number | null
  validity_hours: number | null
  wallet_mode: string | null
  bonus_mode: string | null
  win_mode: string | null
  completion_mode: string | null
  is_claimable: boolean
  bonus_config_json: Record<string, unknown> | null
  deleted_at: string | null
  updated_at: string | null
}

type BonusCollectionResponse = {
  data: AdminBonus[]
  meta?: {
    next_cursor?: string | null
    prev_cursor?: string | null
  }
  links?: {
    next?: string | null
    prev?: string | null
  }
}

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()

const bonuses = ref<AdminBonus[]>([])
const isLoading = ref(false)
const errorMessage = ref('')
const search = ref('')
const status = ref('')
const type = ref('')
const perPage = ref(20)
const nextCursor = ref<string | null>(null)
const prevCursor = ref<string | null>(null)
const deletingBonusId = ref<number | null>(null)
const deactivatingBonusId = ref<number | null>(null)

const statusOptions = ['draft', 'active', 'inactive', 'archived']
const typeOptions = ['deposit', 'no_deposit', 'cashback', 'free_spins']
const perPageOptions = [10, 20, 50, 100]

const headers = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const extractCursorFromLink = (link: string | null | undefined): string | null => {
  if (!link) {
    return null
  }

  try {
    const url = new URL(link)
    return url.searchParams.get('cursor')
  } catch {
    return null
  }
}

const loadBonuses = async (cursor: string | null = null) => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    const response = await $fetch<BonusCollectionResponse>('/api/admin/bonuses', {
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
      query: {
        per_page: perPage.value,
        cursor: cursor ?? undefined,
        search: search.value.trim() || undefined,
        status: status.value || undefined,
        type: type.value || undefined,
      },
    })

    bonuses.value = response.data ?? []
    nextCursor.value = response.meta?.next_cursor ?? extractCursorFromLink(response.links?.next)
    prevCursor.value = response.meta?.prev_cursor ?? extractCursorFromLink(response.links?.prev)
  } catch (error) {
    errorMessage.value = 'Failed to load bonuses. Please make sure you are logged in as admin.'
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const applyFilters = async () => {
  await loadBonuses(null)
}

const resetFilters = async () => {
  search.value = ''
  status.value = ''
  type.value = ''
  await loadBonuses(null)
}

const goToNextPage = async () => {
  if (!nextCursor.value) {
    return
  }

  await loadBonuses(nextCursor.value)
}

const goToPrevPage = async () => {
  if (!prevCursor.value) {
    return
  }

  await loadBonuses(prevCursor.value)
}

const deactivateBonus = async (bonus: AdminBonus) => {
  const isConfirmed = window.confirm(`Deactivate bonus ${bonus.name} (${bonus.code})?`)
  if (!isConfirmed) {
    return
  }

  deactivatingBonusId.value = bonus.id
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/bonuses/${bonus.id}/deactivate`, {
      method: 'POST',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadBonuses(null)
  } catch (error) {
    errorMessage.value = 'Failed to deactivate bonus.'
    console.error(error)
  } finally {
    deactivatingBonusId.value = null
  }
}

const deleteBonus = async (bonus: AdminBonus) => {
  const isConfirmed = window.confirm(`Delete bonus ${bonus.name} (${bonus.code})?`)
  if (!isConfirmed) {
    return
  }

  deletingBonusId.value = bonus.id
  errorMessage.value = ''

  try {
    await $fetch(`/api/admin/bonuses/${bonus.id}`, {
      method: 'DELETE',
      baseURL: import.meta.server ? config.apiInternalBaseUrl : config.public.apiBaseUrl,
      headers: headers.value,
    })

    await loadBonuses(null)
  } catch (error) {
    errorMessage.value = 'Failed to delete bonus.'
    console.error(error)
  } finally {
    deletingBonusId.value = null
  }
}

watch(perPage, async () => {
  await loadBonuses(null)
})

onMounted(async () => {
  await loadBonuses()
})
</script>

<template>
  <section class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold tracking-tight text-white">Bonuses</h1>
      <p class="mt-1 text-sm text-zinc-400">Manage bonus campaigns.</p>
    </div>

    <section class="rounded-xl border border-zinc-800 bg-zinc-900">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-zinc-800 p-6">
        <h2 class="text-lg font-semibold text-white">Bonuses</h2>

        <div class="flex flex-wrap items-center gap-2">
          <NuxtLink
            to="/bonuses/new"
            class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-300 hover:bg-emerald-500/20"
          >
            Create Bonus
          </NuxtLink>

          <input
            v-model="search"
            type="search"
            placeholder="Search by code/name"
            class="w-64 rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 placeholder:text-zinc-500 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
            @keyup.enter="applyFilters"
          >

          <select
            v-model="status"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">status: all</option>
            <option v-for="option in statusOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>

          <select
            v-model="type"
            class="rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
            :disabled="isLoading"
          >
            <option value="">type: all</option>
            <option v-for="option in typeOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="applyFilters"
          >
            Apply
          </button>

          <button
            type="button"
            class="rounded-md border border-zinc-700 px-4 py-2 text-sm font-medium text-zinc-300 hover:bg-zinc-800"
            :disabled="isLoading"
            @click="resetFilters"
          >
            Reset
          </button>
        </div>
      </header>

      <div v-if="isLoading" class="p-6 text-sm text-zinc-400">
        Loading bonuses...
      </div>

      <div v-else-if="errorMessage" class="p-6">
        <p class="rounded-md border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-300">
          {{ errorMessage }}
        </p>
      </div>

      <div v-else-if="bonuses.length === 0" class="p-6 text-sm text-zinc-400">
        No bonuses found.
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-800 text-left text-sm">
          <thead class="bg-zinc-950/40 text-zinc-300">
            <tr>
              <th class="px-4 py-3 font-medium">Code</th>
              <th class="px-4 py-3 font-medium">Name</th>
              <th class="px-4 py-3 font-medium">Type</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3 font-medium">Currency</th>
              <th class="px-4 py-3 font-medium">Amount Minor</th>
              <th class="px-4 py-3 font-medium">Percentage</th>
              <th class="px-4 py-3 font-medium">Validity (h)</th>
              <th class="px-4 py-3 font-medium">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-zinc-800 text-zinc-100">
            <tr v-for="bonus in bonuses" :key="bonus.id" class="hover:bg-zinc-800/40">
              <td class="px-4 py-3 font-mono text-xs text-zinc-300">{{ bonus.code }}</td>
              <td class="px-4 py-3">{{ bonus.name }}</td>
              <td class="px-4 py-3">{{ bonus.type }}</td>
              <td class="px-4 py-3">{{ bonus.status }}</td>
              <td class="px-4 py-3">{{ bonus.currency?.code ?? '-' }}</td>
              <td class="px-4 py-3">{{ bonus.amount_minor ?? '-' }}</td>
              <td class="px-4 py-3">{{ bonus.percentage ?? '-' }}</td>
              <td class="px-4 py-3">{{ bonus.validity_hours ?? '-' }}</td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <NuxtLink
                    :to="`/bonuses/${bonus.id}`"
                    class="inline-flex rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-medium text-zinc-200 hover:bg-zinc-800"
                  >
                    Edit
                  </NuxtLink>

                  <button
                    v-if="bonus.status === 'active'"
                    type="button"
                    class="inline-flex rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 text-xs font-medium text-amber-300 hover:bg-amber-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isLoading || deactivatingBonusId === bonus.id"
                    @click="deactivateBonus(bonus)"
                  >
                    {{ deactivatingBonusId === bonus.id ? 'Deactivating...' : 'Deactivate' }}
                  </button>

                  <button
                    type="button"
                    class="inline-flex rounded-md border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-300 hover:bg-rose-500/20 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isLoading || deletingBonusId === bonus.id"
                    @click="deleteBonus(bonus)"
                  >
                    {{ deletingBonusId === bonus.id ? 'Deleting...' : 'Delete' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800 p-4">
          <label class="flex items-center gap-2 text-sm text-zinc-300">
            Per page
            <select
              v-model.number="perPage"
              class="rounded-md border border-zinc-700 bg-zinc-950 px-2 py-2 text-sm text-zinc-100 focus:border-amber-500 focus:outline-none"
              :disabled="isLoading"
            >
              <option v-for="option in perPageOptions" :key="option" :value="option">
                {{ option }}
              </option>
            </select>
          </label>

          <div class="flex items-center gap-2">
            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || !prevCursor"
              @click="goToPrevPage"
            >
              Previous
            </button>

            <button
              type="button"
              class="rounded-md border border-zinc-700 px-3 py-2 text-sm text-zinc-300 hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isLoading || !nextCursor"
              @click="goToNextPage"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </section>
  </section>
</template>
