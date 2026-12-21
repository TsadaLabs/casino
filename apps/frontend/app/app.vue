<script setup lang="ts">
const logoutWarning = useState('logout-warning', () => false)
const { googleTagId } = await useBootstrap()

useHead(() => {
  const tagId = googleTagId.value

  if (!tagId) {
    return {}
  }

  const serializedTagId = JSON.stringify(tagId)

  return {
    script: [
      {
        key: 'google-tag-loader',
        src: `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(tagId)}`,
        async: true,
      },
      {
        key: 'google-tag-config',
        innerHTML: [
          'window.dataLayer = window.dataLayer || [];',
          'function gtag(){dataLayer.push(arguments);}',
          "gtag('js', new Date());",
          `gtag('config', ${serializedTagId});`,
        ].join('\n'),
      },
    ],
  }
})
</script>

<template>
  <div v-if="logoutWarning" role="alert" class="fixed inset-x-4 top-4 z-[100] mx-auto flex max-w-xl items-center gap-4 rounded-lg border border-amber-500 bg-zinc-900 p-4 text-sm text-white shadow-lg">
    <span>Signed out locally. The server could not confirm logout. Sign in again and end other sessions.</span>
    <button class="font-medium text-amber-400" type="button" @click="logoutWarning = false">Dismiss</button>
  </div>
  <NuxtLayout name="main">
    <NuxtPage />
  </NuxtLayout>
</template>
