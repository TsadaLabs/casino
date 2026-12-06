<template>
  <footer class="border-t border-zinc-800 bg-zinc-900">
    <div class="flex h-14 items-center justify-between px-4 sm:px-6 lg:px-8">
      <div class="flex items-center gap-4">
        <p class="text-sm text-zinc-500">© {{ new Date().getFullYear() }} TSADA Admin</p>
        <span class="hidden text-sm text-zinc-600 md:inline">Internal Dashboard</span>
      </div>

      <div class="flex items-center gap-2 text-sm text-zinc-500">
        <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500" />
        <span>System Status: Online</span>
      </div>
    </div>
  </footer>
</template>
