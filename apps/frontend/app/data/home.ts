export type GameCard = {
  id: number
  name: string
  provider: string
  badge?: string
}

export const categoryMenu = [
  'Casino',
  'Live Casino',
  'Slots',
  'Table Games',
  'Game Shows',
  'Jackpots'
]

export const publishers = [
  'Pragmatic Play',
  'Evolution',
  'Hacksaw',
  'NetEnt',
  'Play\'n GO',
  'Nolimit City'
]

export const popularGames: GameCard[] = [
  { id: 1, name: 'Sugar Rush', provider: 'Pragmatic Play', badge: 'Hot' },
  { id: 2, name: 'Sweet Bonanza', provider: 'Pragmatic Play' },
  { id: 3, name: 'Gates of Olympus', provider: 'Pragmatic Play', badge: 'Top' },
  { id: 4, name: 'Wanted Dead or a Wild', provider: 'Hacksaw' },
  { id: 5, name: 'Big Bass Bonanza', provider: 'Pragmatic Play' }
]

export const newReleases: GameCard[] = [
  { id: 6, name: 'Chaos Crew 2', provider: 'Hacksaw', badge: 'New' },
  { id: 7, name: 'Zeus vs Hades', provider: 'Pragmatic Play' },
  { id: 8, name: 'Book of Shadows', provider: 'NetEnt', badge: 'New' },
  { id: 9, name: 'Cash Crew', provider: 'Nolimit City' },
  { id: 10, name: 'Lightning Dice', provider: 'Evolution' }
]

export const stakeStylePicks: GameCard[] = [
  { id: 11, name: 'Crazy Time', provider: 'Evolution', badge: 'Live' },
  { id: 12, name: 'Blackjack A', provider: 'Evolution' },
  { id: 13, name: 'Mega Roulette', provider: 'Evolution' },
  { id: 14, name: 'Dream Catcher', provider: 'Evolution' },
  { id: 15, name: 'Monopoly Live', provider: 'Evolution' }
]
