import { inject, provide, ref, type InjectionKey, type Ref } from 'vue'

type GameView = {
  currency: string
  expanded: boolean
  close: () => void
  lobby: () => void
  expand: () => void
}

const key: InjectionKey<Ref<GameView | null>> = Symbol('game-view')

export function provideGameView() {
  const view = ref<GameView | null>(null)
  provide(key, view)
  return view
}

export function useGameView() {
  const view = inject(key)
  if (!view) throw new Error('Missing game layout')
  return view
}
