<script setup lang="ts">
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
  <NuxtLayout name="main">
    <NuxtPage />
  </NuxtLayout>
</template>
