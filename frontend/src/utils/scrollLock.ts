const locks = new Set<string>()

export function lockScroll(source: string) {
  locks.add(source)
  document.body.style.overflow = 'hidden'
}

export function unlockScroll(source: string) {
  locks.delete(source)
  if (locks.size === 0) document.body.style.overflow = ''
}
