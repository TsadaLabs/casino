export const useDemoMode = () => {
  const config = useRuntimeConfig()

  const isDemoModeEnabled = computed(() => {
    return String(config.public.demoModeEnabled) === 'true'
  })

  return {
    isDemoModeEnabled,
  }
}
