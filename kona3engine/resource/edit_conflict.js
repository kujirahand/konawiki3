// Edit conflict handling (issue #153, phase 4). The server answers a
// conflicting save with code 'conflict' plus the server-side text and
// its hash; the user resolves it in the drawer panel. The editor text
// is never rewritten behind the user's back.
let conflictState = null

function handleEditConflict(msg, source) {
  // On a repeated conflict, keep the backup of the user's own text
  // taken during the previous round, and re-sync the panel UI with
  // the fresh state (PR #349 review follow-up).
  const prevBackup = conflictState ? conflictState.myBackup : null
  conflictState = {
    serverText: (msg && msg['server_text']) || '',
    serverHash: (msg && msg['server_hash']) || '',
    myBackup: prevBackup
  }
  const nav = qs('#conflict_nav')
  if (nav) { nav.style.display = '' }
  const restoreBtn = qs('#conflict_restore_btn')
  if (restoreBtn) { restoreBtn.style.display = prevBackup !== null ? '' : 'none' }
  setConflictNote('')
  refreshConflictDiffIfOpen()
  qq('#edit_info').html('⚠ 競合が発生しました')
  qq('#edit_info').css('color', 'red')
  setButtonsDisabled(false)
  // Background saves (autosave timer, keepalive restore) must not yank
  // the drawer open while the user is typing; the warning button in
  // the drawer nav opens the panel instead.
  if (source !== 'timerAutoSaveOnTime' && source !== 'keepalive-restored') {
    openEditDrawer()
    showOnlyPanel('#conflict_div', true)
  }
}

function clearConflictUI() {
  if (!conflictState) { return }
  conflictState = null
  const nav = qs('#conflict_nav')
  if (nav) { nav.style.display = 'none' }
  const restoreBtn = qs('#conflict_restore_btn')
  if (restoreBtn) { restoreBtn.style.display = 'none' }
  const box = qs('#conflict_diff_box')
  if (box) { box.style.display = 'none' }
  // Do not leave a stale, inert conflict panel open in the drawer
  // after the conflict was resolved by a successful save.
  const panel = qs('#conflict_div')
  if (panel) { panel.style.display = 'none' }
  setConflictNote('')
}

function conflictOnClick() {
  openToolPanel('#conflict_div')
}

function setConflictNote(text) {
  const note = qs('#conflict_note')
  if (note) { note.textContent = text }
}

function toggleConflictDiff() {
  const box = qs('#conflict_diff_box')
  if (!box) { return }
  if (box.style.display !== 'none') {
    box.style.display = 'none'
    return
  }
  if (!conflictState) { return }
  renderConflictDiff()
  box.style.display = ''
}

// Re-render the diff while it is open, so it never shows a stale
// comparison after the text or the server version changed.
function refreshConflictDiffIfOpen() {
  const box = qs('#conflict_diff_box')
  if (!box || box.style.display === 'none' || !conflictState) { return }
  renderConflictDiff()
}

function renderConflictDiff() {
  const wrap = qs('#conflict_diff')
  if (!wrap || !conflictState) { return }
  wrap.textContent = ''
  const rows = computeLineDiff(edit_txt.value, conflictState.serverText)
  if (rows === null) {
    // Too large to diff line by line: show both versions in full.
    const mineHead = document.createElement('b')
    mineHead.textContent = 'あなたの内容'
    wrap.appendChild(mineHead)
    const minePre = document.createElement('pre')
    minePre.className = 'conflict_full_text'
    minePre.textContent = edit_txt.value
    wrap.appendChild(minePre)
    const serverHead = document.createElement('b')
    serverHead.textContent = 'サーバー側の内容'
    wrap.appendChild(serverHead)
    const serverPre = document.createElement('pre')
    serverPre.className = 'conflict_full_text'
    serverPre.textContent = conflictState.serverText
    wrap.appendChild(serverPre)
  } else {
    let shown = 0
    for (const row of rows) {
      if (row.type === 'same') { continue }
      const el = document.createElement('div')
      el.className = 'conflict_line conflict_line_' + row.type
      el.textContent = row.text === '' ? ' ' : row.text
      wrap.appendChild(el)
      shown++
    }
    if (shown === 0) {
      const el = document.createElement('div')
      el.className = 'info'
      el.textContent = '行単位の差分はありません（末尾の改行などの差異のみです）'
      wrap.appendChild(el)
    }
  }
}

function conflictLoadServer() {
  if (!conflictState) { return }
  // Back up the user's text only once: a second click would otherwise
  // back up the server text itself and lose the original for good
  // (PR #349 review follow-up, found by both reviewers).
  if (conflictState.myBackup === null) {
    conflictState.myBackup = edit_txt.value
  }
  edit_txt.value = conflictState.serverText
  qq('#a_hash').val(conflictState.serverHash)
  handleChange(false, 'conflictLoadServer')
  countText()
  const restoreBtn = qs('#conflict_restore_btn')
  if (restoreBtn) { restoreBtn.style.display = '' }
  setConflictNote('サーバーの内容を読み込みました。あなたの内容は「自分の内容に戻す」で復元できます。')
  refreshConflictDiffIfOpen()
}

function conflictRestoreMine() {
  if (!conflictState || conflictState.myBackup === null) { return }
  edit_txt.value = conflictState.myBackup
  conflictState.myBackup = null
  handleChange(true, 'conflictRestoreMine')
  countText()
  const restoreBtn = qs('#conflict_restore_btn')
  if (restoreBtn) { restoreBtn.style.display = 'none' }
  setConflictNote('あなたの内容に戻しました。保存するとサーバー側の内容を上書きします。')
  refreshConflictDiffIfOpen()
}

function conflictOverwrite() {
  if (!conflictState) { return }
  if (edit_txt.value === conflictState.serverText) {
    // The editor already holds the server text (e.g. after loading
    // it): there is nothing to overwrite, the conflict is resolved.
    clearConflictUI()
    closeEditDrawer()
    return
  }
  qq('#a_hash').val(conflictState.serverHash)
  closeEditDrawer()
  ajaxSave('conflict-overwrite')
}
