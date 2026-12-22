// Only public values are included in the HTML, at container startup.
const settings = typeof document === 'undefined'
  ? undefined
  : document.querySelector<HTMLMetaElement>('meta[name="player"]')?.dataset

export const config = {
  apiBaseUrl: settings?.api ?? '',
  reverbHost: settings?.host ?? '',
  reverbPort: Number(settings?.port),
  reverbScheme: settings?.scheme,
  reverbAppKey: settings?.key ?? '',
  trackingEnabled: settings?.tracking === 'true',
  demoModeEnabled: settings?.demo === 'true',
}
