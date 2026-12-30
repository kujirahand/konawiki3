// DOM-independent helpers of the editor keyboard shortcuts (#428 R8).
// Loaded before edit.js; also required from the Node tests.

function matchesShortcut(e, shortcut) {
  if (!shortcut) { return false }
  const parts = shortcut.toLowerCase().split('+').map((s) => s.trim()).filter((s) => s !== '')
  const keyParts = parts.filter((s) => !['ctrl', 'control', 'cmd', 'meta', 'alt', 'option', 'shift'].includes(s))
  if (keyParts.length !== 1) { return false }
  const wantsCtrl = parts.includes('ctrl') || parts.includes('control')
  const wantsMeta = parts.includes('cmd') || parts.includes('meta')
  const wantsAlt = parts.includes('alt') || parts.includes('option')
  const wantsShift = parts.includes('shift')
  if (wantsCtrl && wantsMeta) { return false }
  if (wantsCtrl) {
    if (!e.ctrlKey && !e.metaKey) { return false }
    if (e.ctrlKey && e.metaKey) { return false }
  } else if (wantsMeta) {
    if (!e.metaKey || e.ctrlKey) { return false }
  } else if (e.ctrlKey || e.metaKey) {
    return false
  }
  if (Boolean(e.altKey) !== wantsAlt) { return false }
  if (Boolean(e.shiftKey) !== wantsShift) { return false }
  const key = normalizeShortcutKey(keyParts[0])
  const eventKey = normalizeShortcutKey(e.key || '')
  return key === eventKey
}

function normalizeShortcutKey(key) {
  key = (key || '').toLowerCase()
  if (key === ' ') { return 'space' }
  if (key === 'esc') { return 'escape' }
  return key
}

if (typeof module !== 'undefined' && module.exports) {
  module.exports = {
    matchesShortcut: matchesShortcut,
    normalizeShortcutKey: normalizeShortcutKey
  }
}
