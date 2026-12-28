type Currency = { id: number, code: string }

export function preferredGameCurrency(currencies: Currency[], walletId: number | undefined, preferNGN: boolean) {
  const local = preferNGN && currencies.find(currency => currency.code === 'NGN')
  return local ? local.id : currencies.find(currency => currency.id === walletId)?.id ?? currencies[0]?.id ?? null
}

export function sessionRate(game?: string, wallet?: string, rate?: string) {
  if (!game || !wallet || !rate) return ''
  return '1 ' + wallet + ' ≈ ' + (rate.includes('.') ? rate.replace(/\.?0+$/, '') : rate) + ' ' + game
}
