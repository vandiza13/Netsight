import { watch, onBeforeUnmount, type Ref, type ComputedRef } from 'vue'

interface OverlayEntry {
  id: number
  onClose: () => void
  lockScroll: boolean
}

let nextOverlayId = 1
const overlayStack: OverlayEntry[] = []
let scrollLockCount = 0
let ignoringPopCount = 0
let listenerBound = false

function lockBodyScroll() {
  if (typeof document === 'undefined') return
  scrollLockCount++
  if (scrollLockCount === 1) {
    document.documentElement.classList.add('ns-scroll-locked')
    document.body.classList.add('ns-scroll-locked')
  }
}

function unlockBodyScroll() {
  if (typeof document === 'undefined') return
  scrollLockCount = Math.max(0, scrollLockCount - 1)
  if (scrollLockCount === 0) {
    document.documentElement.classList.remove('ns-scroll-locked')
    document.body.classList.remove('ns-scroll-locked')
  }
}

function handlePopState() {
  if (ignoringPopCount > 0) {
    ignoringPopCount--
    return
  }

  if (overlayStack.length === 0) return

  const top = overlayStack[overlayStack.length - 1]
  const currentStateId = window.history.state?.__nsOverlayId

  // If the current history state no longer matches the topmost overlay,
  // the user pressed Android Back / browser Back — close the overlay smoothly.
  if (currentStateId !== top.id) {
    overlayStack.pop()
    if (top.lockScroll) unlockBodyScroll()
    top.onClose()
  }
}

function ensureListener() {
  if (typeof window === 'undefined' || listenerBound) return
  window.addEventListener('popstate', handlePopState)
  listenerBound = true
}

/**
 * Integrates modals, drawers, and bottom sheets with the Android hardware/gesture
 * Back button so pressing Back closes the overlay instead of navigating away.
 * Also supports reference-counted body scroll locking.
 */
export function useAndroidBack(
  isOpen: Ref<boolean> | ComputedRef<boolean> | (() => boolean),
  onClose: () => void,
  options: { lockScroll?: boolean } = {}
) {
  const lockScroll = options.lockScroll ?? true
  let activeEntry: OverlayEntry | null = null

  function pushOverlay() {
    if (typeof window === 'undefined' || activeEntry) return
    ensureListener()

    const id = nextOverlayId++
    const entry: OverlayEntry = { id, onClose, lockScroll }
    activeEntry = entry
    overlayStack.push(entry)
    if (lockScroll) lockBodyScroll()

    const existingState =
      window.history.state && typeof window.history.state === 'object'
        ? window.history.state
        : {}

    try {
      window.history.pushState(
        { ...existingState, __nsOverlayId: id },
        '',
        window.location.href
      )
    } catch {
      // Ignore History API restrictions in sandboxed iframes
    }
  }

  function releaseOverlay() {
    if (!activeEntry) return
    const entry = activeEntry
    activeEntry = null

    const idx = overlayStack.findIndex((item) => item.id === entry.id)
    if (idx === -1) {
      // Already closed via popstate (Android Back)
      return
    }

    overlayStack.splice(idx, 1)
    if (entry.lockScroll) unlockBodyScroll()

    // Only pop our synthetic history state if it is still the active entry
    // (if the user navigated via router.push, state.__nsOverlayId will differ).
    if (typeof window !== 'undefined' && window.history.state?.__nsOverlayId === entry.id) {
      ignoringPopCount++
      window.history.back()
    }
  }

  const getter = typeof isOpen === 'function' ? isOpen : () => isOpen.value

  const stopWatch = watch(
    getter,
    (open) => {
      if (open) {
        pushOverlay()
      } else {
        releaseOverlay()
      }
    },
    { immediate: true }
  )

  onBeforeUnmount(() => {
    stopWatch()
    releaseOverlay()
  })
}
