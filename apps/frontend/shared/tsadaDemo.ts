// Demo mode on an operator site must not advertise TsadaLabs or canonicalize to TsadaBet.
const demoHost = 'tsadabet.com'
export const demoUrl = `https://${demoHost}/`

export function isTsadaDemo(hostname: string) {
  return hostname === demoHost
}

export const demoTitle = 'Online Casino Software Demo | TsadaBet by TsadaLabs'
export const demoDescription = 'Explore the TsadaBet player lobby, see how TsadaLabs Casino works and review the source code and setup guide for this self-hosted iGaming platform.'
export const demoHead = `<link data-page rel="canonical" href="${demoUrl}">
<meta data-page name="description" content="${demoDescription}">
<meta data-page property="og:title" content="${demoTitle}">
<meta data-page property="og:description" content="${demoDescription}">
<meta data-page property="og:url" content="${demoUrl}">
<meta data-page property="og:type" content="website">
<meta data-page property="og:site_name" content="TsadaBet">`
