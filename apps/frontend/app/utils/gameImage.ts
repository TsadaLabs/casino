export type GameImageVariant = {
  id: number
  width: number | null
  height: number | null
  url: string
}

export type GameImage = {
  id: number
  is_primary: boolean
  variants: GameImageVariant[]
}

type ImageBearingGame = {
  images?: GameImage[] | null
  image_url?: string | null
}

export const primaryGameImage = (game: ImageBearingGame | null | undefined): GameImage | null => {
  const images = game?.images ?? []

  return images.find(image => image.is_primary) ?? null
}

export const resolveGameImageUrl = (game: ImageBearingGame | null | undefined): string | null => {
  const image = primaryGameImage(game)
  const variants = [...(image?.variants ?? [])]
    .sort((left, right) => ((right.width ?? 0) * (right.height ?? 0)) - ((left.width ?? 0) * (left.height ?? 0)))

  return variants[0]?.url ?? game?.image_url ?? null
}

export const gameImageSrcset = (game: ImageBearingGame | null | undefined): string | undefined => {
  const image = primaryGameImage(game)
  const entries = (image?.variants ?? [])
    .filter(variant => variant.width && variant.url)
    .sort((left, right) => (left.width ?? 0) - (right.width ?? 0))
    .map(variant => `${variant.url} ${variant.width}w`)

  return entries.length > 0 ? entries.join(', ') : undefined
}
