// Demo mode on an operator site must not advertise TsadaLabs or canonicalize to TsadaBet.
const demoHost = 'tsadabet.com'
export const demoUrl = `https://${demoHost}/`

export function isTsadaDemo(hostname: string) {
  return hostname === demoHost
}
