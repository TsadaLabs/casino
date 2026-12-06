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

export const resolveGameImageVariant = (image: GameImage | null | undefined): GameImageVariant | null => {
  return [...(image?.variants ?? [])]
    .sort((left, right) => ((right.width ?? 0) * (right.height ?? 0)) - ((left.width ?? 0) * (left.height ?? 0)))[0] ?? null
}

export const resolveGameImageUrl = (game: { images?: GameImage[] | null, image_url?: string | null } | null | undefined): string | null => {
  const images = game?.images ?? []
  const image = images.find(item => item.is_primary)

  return resolveGameImageVariant(image)?.url ?? game?.image_url ?? null
}
