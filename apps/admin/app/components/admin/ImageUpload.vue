<script setup lang="ts">
type PresignResponse = {
  data: {
    path: string
    upload_url: string
    headers: Record<string, string>
    public_url: string
    upload_token: string
    expires_at: string
  }
}

type CompleteResponse = {
  message?: string
  data: {
    path: string
    url: string
    mime_type: string
    size: number
  }
}

const props = withDefaults(defineProps<{
  modelValue?: string
  scope: 'banners' | 'branding' | 'categories' | 'games' | 'publishers'
  disabled?: boolean
  required?: boolean
  heading?: string
  hint?: string
}>(), {
  modelValue: '',
  disabled: false,
  required: false,
  heading: '',
  hint: '',
})

const emit = defineEmits<{
  'update:modelValue': [value: string]
  uploading: [value: boolean]
}>()

const config = useRuntimeConfig()
const { authHeader } = useAdminAuth()
const fileInput = ref<HTMLInputElement | null>(null)
const isDragging = ref(false)
const isUploading = ref(false)
const uploadProgress = ref(0)
const errorMessage = ref('')

const allowedTypes = ['image/jpeg', 'image/png', 'image/webp']
const maxSize = 10 * 1024 * 1024
const maxDimension = 8000

const requestHeaders = computed(() => authHeader.value.Authorization
  ? { Authorization: authHeader.value.Authorization }
  : undefined)

const apiBaseUrl = computed(() => import.meta.server
  ? config.apiInternalBaseUrl
  : config.public.apiBaseUrl)

const apiErrorMessage = (error: any, fallback: string): string => {
  const validationErrors = error?.data?.errors
  if (validationErrors && typeof validationErrors === 'object') {
    const firstError = Object.values(validationErrors).flat().find(value => typeof value === 'string')
    if (typeof firstError === 'string') {
      return firstError
    }
  }

  return error?.data?.message || error?.message || fallback
}

const imageDimensions = (file: File): Promise<{ width: number, height: number }> => {
  return new Promise((resolve, reject) => {
    const objectUrl = URL.createObjectURL(file)
    const image = new Image()

    image.onload = () => {
      URL.revokeObjectURL(objectUrl)
      resolve({ width: image.naturalWidth, height: image.naturalHeight })
    }
    image.onerror = () => {
      URL.revokeObjectURL(objectUrl)
      reject(new Error('The selected file is not a valid image.'))
    }
    image.src = objectUrl
  })
}

const uploadToR2 = (url: string, headers: Record<string, string>, file: File): Promise<void> => {
  return new Promise((resolve, reject) => {
    const request = new XMLHttpRequest()
    request.open('PUT', url)

    const normalizedHeaderNames = Object.keys(headers).map(name => name.toLowerCase())
    if (!normalizedHeaderNames.includes('content-type')) {
      request.setRequestHeader('Content-Type', file.type)
    }

    for (const [name, value] of Object.entries(headers)) {
      request.setRequestHeader(name, value)
    }

    request.upload.onprogress = (event) => {
      if (event.lengthComputable) {
        uploadProgress.value = Math.round((event.loaded / event.total) * 100)
      }
    }
    request.onload = () => {
      if (request.status >= 200 && request.status < 300) {
        uploadProgress.value = 100
        resolve()
        return
      }

      reject(new Error(`R2 rejected the upload with status ${request.status}.`))
    }
    request.onerror = () => reject(new Error('Could not upload to R2. Check the bucket CORS configuration.'))
    request.onabort = () => reject(new Error('The image upload was cancelled.'))
    request.send(file)
  })
}

const uploadFile = async (file: File) => {
  if (props.disabled || isUploading.value) {
    return
  }

  errorMessage.value = ''

  if (!allowedTypes.includes(file.type)) {
    errorMessage.value = 'Choose a JPEG, PNG, or WebP image.'
    return
  }

  if (file.size < 1 || file.size > maxSize) {
    errorMessage.value = 'The image must be no larger than 10 MB.'
    return
  }

  isUploading.value = true
  uploadProgress.value = 0
  emit('uploading', true)

  try {
    const dimensions = await imageDimensions(file)
    if (dimensions.width > maxDimension || dimensions.height > maxDimension) {
      errorMessage.value = `The image dimensions must not exceed ${maxDimension} × ${maxDimension}px.`
      return
    }

    const presign = await $fetch<PresignResponse>('/api/admin/media/images/presign', {
      method: 'POST',
      baseURL: apiBaseUrl.value,
      headers: requestHeaders.value,
      body: {
        scope: props.scope,
        mime_type: file.type,
        size: file.size,
      },
    })

    await uploadToR2(presign.data.upload_url, presign.data.headers, file)

    const completed = await $fetch<CompleteResponse>('/api/admin/media/images/complete', {
      method: 'POST',
      baseURL: apiBaseUrl.value,
      headers: requestHeaders.value,
      body: {
        upload_token: presign.data.upload_token,
      },
    })

    emit('update:modelValue', completed.data.url)
  } catch (error: any) {
    errorMessage.value = apiErrorMessage(error, 'Failed to upload the image.')
    console.error(error)
  } finally {
    isUploading.value = false
    emit('uploading', false)
    if (fileInput.value) {
      fileInput.value.value = ''
    }
  }
}

const onFileInput = (event: Event) => {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (file) {
    void uploadFile(file)
  }
}

const onDrop = (event: DragEvent) => {
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) {
    void uploadFile(file)
  }
}
</script>

<template>
  <div class="space-y-3">
    <div v-if="heading || hint" class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
      <span v-if="heading" class="font-medium text-zinc-200">{{ heading }}</span>
      <span v-if="hint" class="text-xs text-zinc-500">{{ hint }}</span>
    </div>

    <div
      :class="[
        'rounded-lg border border-dashed px-4 py-5 text-center transition',
        isDragging ? 'border-amber-400 bg-amber-500/10' : 'border-zinc-700 bg-zinc-950/50',
        disabled || isUploading ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-zinc-500',
      ]"
      role="button"
      tabindex="0"
      @click="!disabled && !isUploading && fileInput?.click()"
      @keydown.enter.prevent="!disabled && !isUploading && fileInput?.click()"
      @keydown.space.prevent="!disabled && !isUploading && fileInput?.click()"
      @dragenter.prevent="isDragging = true"
      @dragover.prevent="isDragging = true"
      @dragleave.prevent="isDragging = false"
      @drop.prevent="onDrop"
    >
      <input
        ref="fileInput"
        class="hidden"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        :disabled="disabled || isUploading"
        @change="onFileInput"
      >

      <template v-if="isUploading">
        <p class="text-sm font-medium text-amber-300">Uploading directly to R2… {{ uploadProgress }}%</p>
        <div class="mx-auto mt-3 h-1.5 max-w-sm overflow-hidden rounded-full bg-zinc-800">
          <div class="h-full rounded-full bg-amber-400 transition-[width]" :style="{ width: `${uploadProgress}%` }" />
        </div>
      </template>
      <template v-else>
        <p class="text-sm font-medium text-zinc-200">Drop an image here or click to browse</p>
        <p class="mt-1 text-xs text-zinc-500">JPEG, PNG, or WebP · up to 10 MB · maximum 8000 × 8000px</p>
      </template>
    </div>

    <p v-if="errorMessage" class="text-sm text-rose-300">{{ errorMessage }}</p>

    <label class="block space-y-1 text-sm text-zinc-300">
      <span>{{ heading ? `${heading} URL` : 'Image URL' }}</span>
      <input
        :value="modelValue"
        type="text"
        maxlength="2048"
        :required="required"
        placeholder="Upload an image or paste a URL"
        class="w-full rounded-md border border-zinc-700 bg-zinc-950 px-3 py-2 text-zinc-100 outline-none ring-amber-500/50 focus:ring"
        :disabled="disabled || isUploading"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
      >
    </label>
  </div>
</template>
