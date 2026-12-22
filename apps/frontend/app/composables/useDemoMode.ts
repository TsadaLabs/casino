import { computed } from 'vue'
import { config } from '../config.ts'

export const useDemoMode = () => ({
  isDemoModeEnabled: computed(() => config.demoModeEnabled),
})
