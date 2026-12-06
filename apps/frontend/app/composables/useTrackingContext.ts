import type { TrackingSSRState } from '~/utils/trackingBootstrap'

export const useTrackingContext = () => {
  return useState<TrackingSSRState | null>('tracking-context', () => null)
}
