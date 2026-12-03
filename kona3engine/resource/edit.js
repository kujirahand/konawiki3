// -----------------------------------------------
// konawiki3 - edit.js
// -----------------------------------------------

// const
const LS_KEY_AUTOSAVE = 'kona3:edit:autosave'
const TIMER_INTERVAL = 1000 * 60 // 1min
// session keepalive (issue #64): while the edit page is open, contact the
// server periodically so the login session and the edit token stay alive.
// When the session is lost, poll faster so a re-login in another tab is
// picked up quickly and the pending text can be saved again.
const KEEPALIVE_INTERVAL = 1000 * 60 * 5 // 5min
const KEEPALIVE_TICK = 1000 * 15 // 15sec
const KEEPALIVE_RETRY_INTERVAL = 1000 * 20 // 20sec while session is lost

// var
var isChanged = false
var timerIdAutosave = 0
var timerIdKeepalive = 0
var lastKeepaliveTime = 0
var isSessionLost = false // セッション切れを検知したかどうか (issue #64)
var sessionRetryCount = 0 // keepalive復旧時の自動再保存の試行回数
const SESSION_RETRY_MAX = 3 // 自動再保存は最大3回まで (繰り返し失敗時のループ防止)
var isProcessingAjax = false // Ajaxの待ち合わせ中
var isDebug = false // このファイルのJSをデバッグする時はtrueにする
var postId = 1
var replaceUndoBuffer = ''

// init
qq(edit_init)

// detect storage key
var href = location.href
href = href.replace(/\?.*$/, '')
href = href.replace('index.php', '')
href = href.replace(/(http|https)\:\/\//, '')
var STORAGE_KEY = 'kona3:' + href

function elog(message) {
  if (isDebug) {
    console.log(message)
  }
}

function edit_init() {
  // editor key event
  const edit_txt = qs('#edit_txt')
  edit_txt.addEventListener('keydown', editorKeydownHandler, false)
  edit_txt.addEventListener('input', () => {
    handleChange(true, 'input')
  })

  // set button event
  qq('#temporarily_save_btn').click(clickTempSaveButton)
  const git_save_btn = qs('#git_save_btn')
  if (git_save_btn) {
    qq(git_save_btn).click(git_save)
  }
  qq('#ls_load_btn').click(loadTextFromLS)
  qq('#autosave').click(autoSaveClickHandler)
  const k3hl_toggle = qs('#k3hl_toggle')
  if (k3hl_toggle) {
    const hl_api = window.kona3EditHighlight
    k3hl_toggle.checked = !!(hl_api && hl_api.isEnabled())
    k3hl_toggle.addEventListener('change', () => {
      const api = window.kona3EditHighlight
      if (!api) {
        return
      }
      if (k3hl_toggle.checked) {
        api.enable()
      } else {
        api.disable()
      }
    })
  }
  const file_upload_file = qs('#file_upload_file')
  if (file_upload_file) {
    file_upload_file.addEventListener('change', uploadFile)
    initFileDropUpload()
  }
  const k3ln_toggle = qs('#k3ln_toggle')
  if (k3ln_toggle) {
    const ln_api = window.kona3EditLineNumber
    k3ln_toggle.checked = !!(ln_api && ln_api.isEnabled())
    k3ln_toggle.addEventListener('change', () => {
      const api = window.kona3EditLineNumber
      if (!api) { return }
      if (k3ln_toggle.checked) { api.enable() } else { api.disable() }
    })
  }
  const page_mode_el = qs('#page_mode')
  if (page_mode_el) {
    page_mode_el.addEventListener('change', () => {
      handleChange(true, 'page_mode')
    })
  }
  const search_key_el = qs('#search_key')
  if (search_key_el) {
    search_key_el.addEventListener('input', updateSearchCount)
    // Do not search while an IME composition is in progress: the typed
    // reading (e.g. "かん") is not the keyword yet. The search runs when
    // the composition is committed.
    search_key_el.addEventListener('input', (e) => {
      if (e.isComposing || e.inputType === 'insertCompositionText') {
        searchComposing = true
        return
      }
      searchComposing = false
      searchLiveLater()
    })
    search_key_el.addEventListener('compositionstart', () => { searchComposing = true })
    search_key_el.addEventListener('compositionend', () => {
      searchComposing = false
      searchLiveLater()
    })
    // A composition that is cancelled by leaving the field never commits
    search_key_el.addEventListener('blur', () => { searchComposing = false })
    search_key_el.addEventListener('keydown', (e) => {
      // Enter that commits an IME composition must not trigger a search
      if (e.isComposing || e.keyCode === 229) { return }
      if (e.key === 'Enter') {
        e.preventDefault()
        if (e.shiftKey) { searchPrev(); return }
        // First Enter builds the result table, further Enters walk the matches
        if (searchListIsCurrent()) { searchNext() } else { searchRun() }
      }
    })
  }
  initReplacePane()
  const search_results_el = qs('#search_results')
  if (search_results_el) {
    search_results_el.addEventListener('click', searchResultsClick)
    search_results_el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        const tr = e.target.closest ? e.target.closest('tr[data-pos]') : null
        if (tr) { e.preventDefault(); searchJumpRow(tr) }
      }
    })
  }
  // Keep the match count in sync while the text is edited (issue #153)
  edit_txt.addEventListener('input', updateSearchCount)
  edit_txt.addEventListener('input', searchListRefreshLater)
  edit_txt.addEventListener('input', replaceListRefreshLater)
  // Keep an open conflict diff in sync while the text is edited (#153)
  edit_txt.addEventListener('input', refreshConflictDiffIfOpen)
  // Ctrl+F / Cmd+F is left to the browser's own search (issue #381).
  if (qs('#ai_actions')) {
    aiInitPanel()
  }
  loadAutoSave()
  startKeepalive()

  // Esc closes the tool drawer (issue #153). Ignore Esc while an IME
  // composition is in progress, and do nothing when it is already closed.
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || e.isComposing) { return }
    const drawer = qs('#edit_drawer')
    if (drawer && drawer.classList.contains('open')) { closeEditDrawer() }
  })
  // Heading sync between the editor and the preview (issue #153).
  initHeadingSync()
  // Keep the preview layout in sync with the window width (issue #153):
  // split on wide screens, full-width preview on narrow screens.
  window.addEventListener('resize', () => {
    if (previewMode === 'off') { return }
    const desired = window.innerWidth < 800 ? 'full' : 'split'
    if (desired !== previewMode) { setPreviewMode(desired) }
  })

  // フォーム送信時にも本文を localStorage へ退避する (issue #64)。
  // サーバー側の退避 (セッション) と合わせて、送信に失敗しても
  // 「一時保存を読込」から本文を取り戻せるようにする。
  const editForm = qs('#wikiedit form')
  if (editForm) {
    editForm.addEventListener('submit', () => { saveTextToLS() })
  }

  // shortcut
  qq(window).keydown(function (e) {
    if (matchesShortcut(e, getShortcutValue('editor_shortcut_temp_save'))) {
      if (isChanged) {
        ajaxSave('Shortcut:' + getShortcutValue('editor_shortcut_temp_save'))
      }
      e.preventDefault()
    }
    if (matchesShortcut(e, getShortcutValue('editor_shortcut_new'))) {
      const url = document.getElementById('new_btn_url').href
      console.log('open new page:', url)
      window.open(url)
      e.preventDefault()
    }
    if (matchesShortcut(e, getShortcutValue('ai_shortcut_complete'))) {
      aiRunAction('append', { direct: true })
      e.preventDefault()
    }
    if (matchesShortcut(e, getShortcutValue('ai_shortcut_spellcheck'))) {
      aiSpellCheckOnClick()
      e.preventDefault()
    }
    if (matchesShortcut(e, getShortcutValue('ai_shortcut_user_prompt1'))) {
      aiRunUserPrompt('USER_PROMPT1')
      e.preventDefault()
    }
    if (matchesShortcut(e, getShortcutValue('ai_shortcut_user_prompt2'))) {
      aiRunUserPrompt('USER_PROMPT2')
      e.preventDefault()
    }
  })
}

function getShortcutValue(id) {
  const el = document.getElementById(id)
  return el ? el.value : ''
}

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

// handle editor change event
function handleChange(changed, reason) {
  elog(`changed: ${changed} - ${reason}`)
  isChanged = changed
  // set the topbar save state (issue #153)
  const saveState = qs('#edit_save_state')
  if (isChanged) {
    if (saveState) {
      saveState.textContent = '未保存の変更があります'
      saveState.classList.add('dirty')
    }
    use_beforeunload(true)
    setButtonsDisabled(false)
  } else {
    if (saveState) {
      saveState.textContent = '保存済み'
      saveState.classList.remove('dirty')
    }
    use_beforeunload(false)
    setButtonsDisabled(true)
  }
  schedulePreview()
}

// edit_txt.onkeydown
function editorKeydownHandler(event) {
  const c = event.keyCode
  if (37 <= c && c <= 40) { // arrow key
    return
  }
  if (c == 13) { // ENTER
    saveTextToLS()
  }
}

// auto save setting
function loadAutoSave() {
  const autosaveUI = qq('#autosave')
  // default is true
  autosaveUI.prop('checked', true)
  // load from localStorage
  const ls = localStorage[LS_KEY_AUTOSAVE]
  if (ls) {
    // console.log('localStorage.'+LS_KEY_AUTOSAVE+'=', ls);
    switch (ls) {
      case 'yes': autosaveUI.prop('checked', true); break
      case 'no': autosaveUI.prop('checked', false); break
    }
  }
  const autosave = autosaveUI.prop('checked')
  console.log('autosave=', autosave)
  // timer
  if (autosave) {
    if (timerIdAutosave > 0) { clearInterval(timerIdAutosave) }
    timerIdAutosave = setInterval(timerAutoSaveOnTime, TIMER_INTERVAL)
  }
}
function saveAutoSave(enabled) {
  localStorage[LS_KEY_AUTOSAVE] = (enabled) ? 'yes' : 'no'
}
function autoSaveClickHandler() {
  const autosave = qq('#autosave').prop('checked')
  saveAutoSave(autosave)
  loadAutoSave()
}

var use_unload_flag = false
function use_beforeunload(b) {
  if (use_unload_flag == b) return
  if (b) {
    qq(window).on('beforeunload', function () {
      return "Finish editing?"
    })
    qq('form').on('submit', function () {
      syncTagsToHidden() // タグを同期
      qq(window).off('beforeunload')
    })
  } else {
    qq(window).off('beforeunload')
  }
  use_unload_flag = b
}

function saveTextToLS() {
  const edit_txt = qs('#edit_txt')
  localStorage[STORAGE_KEY] = edit_txt.value
}

function loadTextFromLS() {
  if (!localStorage[STORAGE_KEY]) return
  if (!confirm('OK?')) return
  const edit_txt = qs('#edit_txt')
  edit_txt.value = localStorage[STORAGE_KEY]
}

function clickTempSaveButton() {
  elog('@clickTempSaveButton')
  sessionRetryCount = 0 // 手動保存は自動再保存の試行回数をリセットする
  saveTextToLS()
  ajaxSave('clickTempSaveButton')
}

// save to server by ajax
function ajaxSave(source) {
  // While an edit conflict is unresolved, the timer autosave would
  // only fail again with the same stale hash; skip it until the user
  // resolves the conflict (PR #349 review follow-up).
  if (source === 'timerAutoSaveOnTime' && conflictState &&
      qq('#a_hash').val() !== conflictState.serverHash) {
    return
  }
  ajaxProc('trywrite', source)
}

function git_save() {
  qq('#git_save_btn').prop('disabled', true)
  ajaxProc('trygit')
}

// Timer
function timerAutoSaveOnTime() {
  if (isChanged && !isProcessingAjax) {
    ajaxSave('timerAutoSaveOnTime')
  }
}

// -----------------------------------------------
// session keepalive (issue #64, 案3)
// -----------------------------------------------
function startKeepalive() {
  if (!qs('#edit_token')) return
  lastKeepaliveTime = Date.now()
  if (timerIdKeepalive > 0) { clearInterval(timerIdKeepalive) }
  timerIdKeepalive = setInterval(keepaliveTick, KEEPALIVE_TICK)
}

function keepaliveTick() {
  const interval = isSessionLost ? KEEPALIVE_RETRY_INTERVAL : KEEPALIVE_INTERVAL
  if (Date.now() - lastKeepaliveTime < interval) return
  lastKeepaliveTime = Date.now()
  keepalive()
}

// Contact the server to keep the session alive and to exchange the
// edit token. When the server answers with a (possibly renewed) token,
// replace the form's token so the open form never expires.
// This request itself re-logs in automatically when a "remember me"
// cookie is still valid (server side), and it also succeeds again
// after the user logs in again in another tab.
function keepalive() {
  const actionUrl = qq('#wikiedit form').attr('action')
  const params = new FormData()
  params.append('i_mode', 'ajax')
  params.append('q', 'keepalive')
  params.append('edit_token', qq('#edit_token').val())
  qq().post(actionUrl, params)
    .done(msg => {
      if (!msg || msg['result'] != 'ok') {
        handleSessionLost(msg && msg['reason'] ? msg['reason'] : '')
        return
      }
      // exchange the edit token
      const token = msg['edit_token']
      if (token && qq('#edit_token').val() !== token) {
        qq('#edit_token').val(token)
        elog('keepalive: edit token exchanged')
      }
      if (isSessionLost) {
        isSessionLost = false
        qq('#edit_info').html('[session restored]')
        qq('#edit_info').css('color', 'green')
        // save the pending text now that the session is back
        // (自動再保存は最大 SESSION_RETRY_MAX 回まで。失敗が続く場合は
        //  ループにせず、手動保存を促す)
        if (isChanged && !isProcessingAjax) {
          if (sessionRetryCount < SESSION_RETRY_MAX) {
            sessionRetryCount++
            ajaxSave('keepalive-restored')
          } else {
            qq('#edit_info').html('[session restored] Automatic re-save was stopped after several failures. Please press "Save temp" to save manually.')
            qq('#edit_info').css('color', 'red')
            setButtonsDisabled(false)
          }
        }
      }
    })
    .fail(function (error) {
      elog('keepalive failed: ' + error)
    })
}

// The session expired (or the edit token no longer matches).
// Keep the text in localStorage and tell the user how to recover:
// log in again (a link that opens in a new tab, so this page and its
// text stay open), then keepalive picks the new session up and the
// pending text can be saved again.
// Escape a string before embedding it into HTML (for #edit_info messages)
function escapeHtmlText(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

function handleSessionLost(reason) {
  saveTextToLS()
  const wasLost = isSessionLost
  isSessionLost = true
  if (wasLost) return
  const loginUrl = getLoginUrl()
  let html = '[error] Session expired. Your text is kept in this page and in the temporary save.'
  if (reason) { html += ' (' + escapeHtmlText(reason) + ')' }
  if (loginUrl) {
    html += ' <a href="' + escapeHtmlText(loginUrl) + '" target="_blank" rel="noopener">Login again</a>, then press "Save temp" here.'
  }
  qq('#edit_info').html(html)
  qq('#edit_info').css('color', 'red')
  setButtonsDisabled(false)
}

function getLoginUrl() {
  const el = qs('#login_url')
  return el ? el.value : ''
}

// Ajax procedure for save
function ajaxProc(a_mode, source) {
  if (isProcessingAjax) {
    elog("- skip go_ajax:" + a_mode)
    return
  }
  // タグを同期
  syncTagsToHidden()
  
  qq('#temporarily_save_btn').prop('disabled', true)

  isProcessingAjax = true
  const text = qq('#edit_txt').val()
  const actionUrl = qq('#wikiedit form').attr('action')
  const pid = postId++
  const params = new FormData()
  params.append('i_mode', 'ajax')
  params.append('a_mode', a_mode)
  params.append('a_hash', qq('#a_hash').val())
  params.append('edit_txt', text)
  params.append('edit_ext', qq('#edit_ext').val())
  params.append('edit_token', qq('#edit_token').val())
  params.append('tags', qq('#tags').val())
  const page_mode_sel = qs('#page_mode')
  if (page_mode_sel) {
    params.append('page_mode', page_mode_sel.value)
  }
  params.append('postId', pid)
  // save a local backup too, so the text survives even if this save fails
  saveTextToLS()
  // post
  elog(`@@ajaxProc::${pid}::${a_mode}::${source}`)
  qq().post(actionUrl, params)
    .done(msg => {
      elog(`@@done: ${pid}`)
      // check result
      const result = msg["result"]
      if (result != 'ok') {
        console.error(`ajaxProc::error::${pid}`, msg)
        // 失敗したら Ajax 待ち合わせを解除する。これをしないと
        // 以後の自動保存が全て止まってしまう。
        isProcessingAjax = false
        const code = msg['code']
        const reason = msg['reason'] || ''
        if (code == 'nologin' || code == 'invalid_token' || reason.indexOf('Invalid edit token') >= 0) {
          // セッション切れ (issue #64)。本文を退避し、再ログイン後に
          // 保存し直せるようにする。復旧は keepalive が担う。
          handleSessionLost(reason)
          return
        }
        if (code == 'conflict') {
          // 編集の競合 (issue #153)。ドロワーの競合パネルで解決する。
          handleEditConflict(msg, source)
          return
        }
        qq('#edit_info').html("[error] " + reason)
        qq('#edit_info').css("color", "red")
        setButtonsDisabled(false)
        return
      }
      // ok
      isSessionLost = false
      sessionRetryCount = 0
      handleChange(false, `ajaxProc::done::${pid}`)
      isProcessingAjax = false
      // count
      countText()
      // set hash
      qq('#a_hash').val(msg["a_hash"])
      clearConflictUI()
      if (msg["edit_ext"]) {
        qq('#edit_ext').val(msg["edit_ext"])
      }
      qq('#edit_info').html('[saved]')
      use_beforeunload(false)
      // effect - flash info field
      const info = qq('#edit_info')
      // const oldColor = info.css('backgroundColor');
      info.css('backgroundColor', '#ffffc0')
      info.css('color', 'green')
      setTimeout(function () {
        // reset to the stylesheet values (an inline white would break
        // the dark theme, agy review on PR #341)
        info.css('backgroundColor', '')
        info.css('color', '')
      }, 700)
    })
    .fail(function (error) {
      console.error('[ajax::fail]', pid, error)
      isProcessingAjax = false
      qq('#edit_info').html("Sorry request failed." + error)
      setButtonsDisabled(false)
    })
}

function setButtonsDisabled(stat) {
  qq('#git_save_btn').prop('disabled', stat)
  qq('#temporarily_save_btn').prop('disabled', stat)
}

function countText() {
  // The admin can hide the counter (editor_show_counter). The span
  // starts out empty, so returning early keeps it hidden.
  const counterFlag = qs('#editor_show_counter')
  if (counterFlag && counterFlag.value === '0') {
    qq('#edit_counter').html('')
    return
  }
  let s = ''
  let txt = qq('#edit_txt').val()
  const counterTag = [['{{{#count', '}}}'], ['```#count', '```'], [':::count', ':::'], [':::#count', ':::'], [':::summary', ':::'], ['{{{#summary', '}}}']]
  // total
  s += 'total(' + txt.length.toLocaleString() + ') '
  // id
  while (txt) {
    let i = -1
    let closeTag = ''
    for (let tagNo = 0; tagNo < counterTag.length; tagNo++) {
      const ctag = counterTag[tagNo]
      const openTag = ctag[0]
      const closeTag2 = ctag[1]
      i = txt.indexOf(openTag)
      if (i >= 0) {
        closeTag = closeTag2
        break
      }
    }
    if (i === -1) { break }
    // trim left side
    txt = txt.substr(i)
    txt = txt.replace(/^[\{`:]+\#?(countbox|count|summary)/, '')
    // count
    var id = '*'
    var ts = ''
    var ti = txt.indexOf('(id=')
    var ei = 0
    if (ti == 0) { // with id
      txt = txt.substr(ti)
      var m = txt.match(/id=(.+)\)/)
      if (m) id = m[1]
      ei = txt.indexOf(closeTag)
      ts = txt.substr(0, ei)
      ts = ts.split("\n").slice(1).join("")
      txt = txt.substr(ei + closeTag.length)
    } else {
      ei = txt.indexOf(closeTag)
      ts = txt.substr(0, ei)
      ts = ts.split("\n").join("")
    }
    s += id + '(' + ts.length + ') '
  }
  qq('#edit_counter').html(s)
}

function edit_recover() {
  var r = confirm('Really recover text?')
  if (!r) return false
  var edit_txt = qs('#edit_txt')
  edit_txt.value = localStorage[STORAGE_KEY]
}

function text2html(s) {
  s = s.replace(/\&/g, '&amp;')
  s = s.replace(/\</g, '&lt;')
  s = s.replace(/\>/g, '&gt;')
  return s
}

function jump(url, windowName) {
  if (windowName !== undefined) {
    window.open(url, windowName)
    return
  }
  window.location.href = url
}

function toggleDisplay(query) {
  const e = qs(query)
  if (e.style.display == 'none') {
    e.style.display = 'block'
  } else {
    e.style.display = 'none'
  }
}

function showDisplay(query) {
  const e = qs(query)
  if (e.style.display == 'none') {
    e.style.display = 'block'
  }
}

// edit drawer (issue #153): all tool panels live in one drawer and
// only one panel is open at a time.
function toggleEditDrawer() {
  const drawer = qs('#edit_drawer')
  if (drawer && drawer.classList.contains('open')) {
    closeEditDrawer()
  } else {
    openEditDrawer()
  }
}

function openEditDrawer() {
  qq('#edit_drawer').addClass('open')
  qq('#edit_drawer_scrim').addClass('open')
}

function closeEditDrawer() {
  qq('#edit_drawer').removeClass('open')
  qq('#edit_drawer_scrim').removeClass('open')
}

// Live preview (issue #153): 'off' | 'split' (side by side) | 'full'
// (preview replaces the editor on narrow screens)
let previewMode = 'off'
let previewTimer = null
let previewSeq = 0

function togglePreview() {
  closeEditDrawer()
  if (previewMode !== 'off') {
    setPreviewMode('off')
    return
  }
  setPreviewMode(window.innerWidth < 800 ? 'full' : 'split')
}

function setPreviewMode(mode) {
  previewMode = mode
  const main = qs('#edit_main')
  const pane = qs('#edit_preview')
  if (!main || !pane) {
    return
  }
  main.classList.remove('preview-split')
  main.classList.remove('preview-full')
  if (mode === 'off') {
    pane.style.display = 'none'
    // drop any pending/in-flight preview update
    previewSeq++
    if (previewTimer) {
      clearTimeout(previewTimer)
      previewTimer = null
    }
    return
  }
  pane.style.display = ''
  main.classList.add(mode === 'full' ? 'preview-full' : 'preview-split')
  refreshPreview()
}

function refreshPreview() {
  if (previewMode === 'off') {
    return
  }
  const body = qs('#edit_preview .edit_preview_body')
  if (!body) {
    return
  }
  const seq = ++previewSeq
  const action = qq('#wikiedit form').attr('action')
  const sentText = edit_txt.value
  qq().post(action, {
    'i_mode': 'ajax',
    'q': 'preview',
    'edit_token': qq('#edit_token').val(),
    'edit_txt': sentText,
    'page_mode': qs('#page_mode') ? qs('#page_mode').value : '',
  }).done(function (obj) {
    // ignore stale responses and responses arriving after the preview
    // was turned off (review follow-up for PR #341)
    if (seq !== previewSeq || previewMode === 'off') {
      return
    }
    if (obj && obj['result'] === 'ok') {
      // Replacing the content can clamp the pane and fire scroll
      // events; guard so the editor is not pulled while typing.
      guardHeadingSync()
      body.innerHTML = obj['html']
      buildHeadingSync(body, sentText)
      return
    }
    headingPairs = []
    const msg = (obj && (obj['reason'] || obj['message'])) || 'プレビューを更新できませんでした'
    body.textContent = msg
  }).fail(function () {
    if (seq !== previewSeq || previewMode === 'off') {
      return
    }
    headingPairs = []
    body.textContent = 'プレビューを更新できませんでした'
  })
}

function schedulePreview() {
  if (previewMode === 'off') {
    return
  }
  if (previewTimer) {
    clearTimeout(previewTimer)
  }
  previewTimer = setTimeout(refreshPreview, 700)
}

// --- Heading sync between the editor and the preview (issue #153) ---
// Pairs are built by matching heading texts, and each heading's pixel
// offset in the textarea is measured with a mirror element, so wrapped
// lines are accounted for. Scrolling either side moves the other to the
// current heading (split mode only); clicking a preview heading jumps
// the editor to that line.
let headingPairs = [] // {line, level, srcIndex, el, top}
let headingSyncGuard = false
let headingGuardTimer = 0
let headingPendingDir = '' // a scroll dropped while the guard was on
let headingSyncRaf = 0
let lastCurrentPair = null
let headingMirror = null
let headingResizeTimer = 0

function findSourceHeadings(text, mode) {
  const out = []
  const lines = String(text).split('\n')
  let inFence = false
  for (let i = 0; i < lines.length; i++) {
    const raw = lines[i]
    if (mode === 'Markdown') {
      if (/^\s*(```|~~~)/.test(raw)) { inFence = !inFence; continue }
      if (inFence) { continue }
      const m = raw.match(/^(#{1,6})\s+(.+?)\s*$/)
      if (m) {
        out.push({ line: i, level: m[1].length, text: m[2].replace(/\s+#+\s*$/, '') })
      }
    } else {
      // KonaNotation (parser: line parser). A run of '*' at the line
      // start is a heading; the symbol headings are single glyphs.
      const stars = raw.match(/^(\*+)(?=\s|[^*]|$)/)
      if (stars && stars[1].length <= 6 && /^\*+\s*\S/.test(raw)) {
        const t = raw.replace(/^\*+\s*/, '')
        if (t) { out.push({ line: i, level: stars[1].length, text: t }) }
        continue
      }
      const sym = raw.match(/^([■□●○▲△▼▽])\s*(.+)$/)
      if (sym) {
        const level = ('■□'.indexOf(sym[1]) >= 0) ? 1 :
          (('●○'.indexOf(sym[1]) >= 0) ? 2 :
            (('▲△'.indexOf(sym[1]) >= 0) ? 3 : 4))
        out.push({ line: i, level: level, text: sym[2] })
      }
    }
  }
  return out
}

function headingTextKey(s) {
  s = String(s).trim()
  // Links keep only their label: [text](url), [[text>url]], [[text|url]]
  s = s.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
  s = s.replace(/\[\[([^\]>|]+)[^\]]*\]\]/g, '$1')
  s = s.replace(/\[\[|\]\]/g, '')
  // Inline emphasis markers
  s = s.replace(/\*\*([^*]+)\*\*/g, '$1')
  s = s.replace(/__([^_]+)__/g, '$1')
  s = s.replace(/\*([^*]+)\*/g, '$1')
  s = s.replace(/`([^`]+)`/g, '$1')
  s = s.replace(/''/g, '')
  s = s.replace(/\s+/g, ' ').trim()
  // The rendered heading ends with the anchor '*' (KonaNotation)
  s = s.replace(/\*$/, '').trim()
  return s
}

function headingTextsMatch(a, b) {
  const ka = headingTextKey(a)
  const kb = headingTextKey(b)
  if (!ka || !kb) { return false }
  return ka === kb || ka.indexOf(kb) === 0 || kb.indexOf(ka) === 0
}

function pairHeadings(sourceHeadings, previewHeadings) {
  // In-order matching. An exact key match later in the source wins over
  // a prefix match earlier, so a source-only heading (e.g. produced by a
  // plugin from a shorter title) cannot steal a pair.
  const pairs = []
  const used = {}
  let si = 0
  for (const ph of previewHeadings) {
    let found = -1
    for (let j = si; j < sourceHeadings.length; j++) {
      if (!used[j] &&
        headingTextKey(sourceHeadings[j].text) === headingTextKey(ph.text)) {
        found = j; break
      }
    }
    if (found < 0) {
      for (let j = si; j < sourceHeadings.length; j++) {
        if (!used[j] && headingTextsMatch(sourceHeadings[j].text, ph.text)) {
          found = j; break
        }
      }
    }
    if (found >= 0) {
      used[found] = true
      si = found + 1
      pairs.push({
        line: sourceHeadings[found].line,
        level: sourceHeadings[found].level,
        srcIndex: found,
        el: ph.el,
      })
    }
  }
  return pairs
}

function escapeHeadingHtml(s) {
  return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

// Measure the pixel offset of every source heading inside the textarea
// with a mirror element that copies its layout (font, padding, width
// and soft wrapping). Returns an array indexed like srcHeadings, or
// null when measurement is not possible.
function measureHeadingTops(ta, text, srcHeadings) {
  try {
    if (!headingMirror) {
      headingMirror = document.createElement('div')
      headingMirror.setAttribute('aria-hidden', 'true')
    }
    const m = headingMirror
    const cs = getComputedStyle(ta)
    const st = m.style
    st.position = 'absolute'
    st.visibility = 'hidden'
    st.top = '0'
    st.left = '-9999px'
    st.whiteSpace = 'pre-wrap'
    st.overflowWrap = 'break-word'
    st.fontFamily = cs.fontFamily
    st.fontSize = cs.fontSize
    st.fontWeight = cs.fontWeight
    st.fontStyle = cs.fontStyle
    st.lineHeight = cs.lineHeight
    st.letterSpacing = cs.letterSpacing
    if (cs.fontKerning) { st.fontKerning = cs.fontKerning }
    if (cs.fontVariantLigatures) { st.fontVariantLigatures = cs.fontVariantLigatures }
    st.padding = cs.padding
    st.borderWidth = cs.borderWidth
    st.borderStyle = 'solid'
    st.borderColor = 'transparent'
    st.boxSizing = 'border-box'
    st.width = ta.clientWidth + 'px'
    const byLine = {}
    srcHeadings.forEach(function (h, idx) { byLine[h.line] = idx })
    const lines = String(text).split('\n')
    let html = ''
    for (let i = 0; i < lines.length; i++) {
      if (byLine[i] !== undefined) {
        html += '<span data-h="' + byLine[i] + '"></span>'
      }
      html += escapeHeadingHtml(lines[i]) + '\n'
    }
    m.innerHTML = html
    if (!m.parentNode) { document.body.appendChild(m) }
    const tops = []
    const spans = m.querySelectorAll('span[data-h]')
    for (let i = 0; i < spans.length; i++) {
      tops[Number(spans[i].getAttribute('data-h'))] = spans[i].offsetTop
    }
    for (let i = 0; i < srcHeadings.length; i++) {
      if (typeof tops[i] !== 'number') { return null }
    }
    return tops
  } catch (e) {
    return null
  }
}

function buildHeadingSync(body, text) {
  headingPairs = []
  lastCurrentPair = null
  if (!body) { return }
  const ta = qs('#edit_txt')
  if (!ta) { return }
  const els = body.querySelectorAll('h1, h2, h3, h4, h5, h6')
  if (!els.length) { return }
  const modeEl = qs('#page_mode')
  const mode = modeEl ? modeEl.value : ''
  const srcText = (typeof text === 'string') ? text : ta.value
  const src = findSourceHeadings(srcText, mode)
  if (!src.length) { return }
  const phs = []
  els.forEach(function (el) { phs.push({ text: el.textContent, el: el }) })
  headingPairs = pairHeadings(src, phs)
  const tops = measureHeadingTops(ta, srcText, src)
  const cs = getComputedStyle(ta)
  const lh = parseFloat(cs.lineHeight)
  const lineHeight = isNaN(lh) ? 27.2 : lh
  const padTop = parseFloat(cs.paddingTop) || 0
  headingPairs.forEach(function (p) {
    p.top = (tops && typeof tops[p.srcIndex] === 'number')
      ? tops[p.srcIndex]
      : p.line * lineHeight + padTop
    p.el.classList.add('sync-linked')
  })
}

function guardHeadingSync() {
  // While the guard is on, incoming scroll events are remembered (not
  // lost): the latest direction is replayed once when it clears, so a
  // continuous scroll still settles both sides at the final position.
  headingSyncGuard = true
  if (headingGuardTimer) { clearTimeout(headingGuardTimer) }
  headingGuardTimer = setTimeout(function () {
    headingSyncGuard = false
    headingGuardTimer = 0
    if (headingPendingDir) {
      const dir = headingPendingDir
      headingPendingDir = ''
      if (dir === 'editor') { syncPreviewFromEditor() } else { syncEditorFromPreview() }
    }
  }, 120)
}

function onHeadingSyncScroll(which) {
  if (previewMode !== 'split') { return }
  if (headingSyncGuard) { headingPendingDir = which; return }
  if (headingSyncRaf) { return }
  headingSyncRaf = requestAnimationFrame(function () {
    headingSyncRaf = 0
    if (which === 'editor') { syncPreviewFromEditor() } else { syncEditorFromPreview() }
  })
}

function setCurrentHeading(pair) {
  if (lastCurrentPair === pair) { return }
  if (lastCurrentPair) { lastCurrentPair.el.classList.remove('sync-current') }
  lastCurrentPair = pair
  if (pair) { pair.el.classList.add('sync-current') }
}

function syncPreviewFromEditor() {
  if (previewMode !== 'split' || !headingPairs.length) { return }
  if (headingSyncGuard) { headingPendingDir = 'editor'; return }
  const ta = qs('#edit_txt')
  const pane = qs('#edit_preview')
  if (!ta || !pane) { return }
  let current = null
  if (ta.scrollTop + ta.clientHeight >= ta.scrollHeight - 2) {
    current = headingPairs[headingPairs.length - 1]
  } else {
    for (const p of headingPairs) {
      if (p.top <= ta.scrollTop + 12) { current = p } else { break }
    }
  }
  if (!current) {
    // Above the first heading: bring the preview back to the very top.
    if (pane.scrollTop !== 0) {
      guardHeadingSync()
      pane.scrollTop = 0
    }
    setCurrentHeading(null)
    return
  }
  const paneRect = pane.getBoundingClientRect()
  const elRect = current.el.getBoundingClientRect()
  const target = pane.scrollTop + (elRect.top - paneRect.top) - 8
  if (Math.abs(target - pane.scrollTop) > 2) {
    guardHeadingSync()
    pane.scrollTop = target
  }
  setCurrentHeading(current)
}

function syncEditorFromPreview() {
  if (previewMode !== 'split' || !headingPairs.length) { return }
  if (headingSyncGuard) { headingPendingDir = 'preview'; return }
  const ta = qs('#edit_txt')
  const pane = qs('#edit_preview')
  if (!ta || !pane) { return }
  let current = null
  if (pane.scrollTop + pane.clientHeight >= pane.scrollHeight - 2) {
    current = headingPairs[headingPairs.length - 1]
  } else {
    const paneRect = pane.getBoundingClientRect()
    for (const p of headingPairs) {
      const rel = p.el.getBoundingClientRect().top - paneRect.top
      if (rel <= 12) { current = p } else { break }
    }
  }
  if (!current) {
    if (ta.scrollTop !== 0) {
      guardHeadingSync()
      ta.scrollTop = 0
    }
    setCurrentHeading(null)
    return
  }
  const maxTop = Math.max(0, ta.scrollHeight - ta.clientHeight)
  const target = Math.min(Math.max(0, current.top - 8), maxTop)
  if (Math.abs(target - ta.scrollTop) > 2) {
    guardHeadingSync()
    ta.scrollTop = target
  }
  setCurrentHeading(current)
}

function jumpToHeading(pair) {
  if (previewMode === 'full') { setPreviewMode('split') }
  if (previewMode !== 'split') { return }
  const ta = qs('#edit_txt')
  if (!ta) { return }
  const lines = ta.value.split('\n')
  let pos = 0
  for (let i = 0; i < pair.line && i < lines.length; i++) {
    pos += lines[i].length + 1
  }
  try {
    ta.focus({ preventScroll: true })
  } catch (e) {
    ta.focus()
  }
  ta.setSelectionRange(pos, pos)
  guardHeadingSync()
  ta.scrollTop = Math.max(0, pair.top - 8)
  setCurrentHeading(pair)
  // Align the preview after the editor settles (the scroll handler's
  // pending replay does this once the guard clears).
  headingPendingDir = 'editor'
}

function initHeadingSync() {
  const ta = qs('#edit_txt')
  const pane = qs('#edit_preview')
  const body = qs('#edit_preview .edit_preview_body')
  if (!ta || !pane || !body) { return }
  ta.addEventListener('scroll', function () { onHeadingSyncScroll('editor') })
  pane.addEventListener('scroll', function () { onHeadingSyncScroll('preview') })
  body.addEventListener('click', function (e) {
    const sel = window.getSelection ? String(window.getSelection()) : ''
    if (sel) { return } // text selection in progress: do not jump
    const h = e.target.closest ? e.target.closest('h1, h2, h3, h4, h5, h6') : null
    if (!h) { return }
    const pair = headingPairs.find(function (p) { return p.el === h })
    if (!pair) { return }
    // A link inside the heading (the KonaNotation anchor '*', or an
    // inline link) must not navigate away from the editor.
    if (e.target.closest && e.target.closest('a')) { e.preventDefault() }
    jumpToHeading(pair)
  })
  window.addEventListener('resize', function () {
    // The wrap points change with the width: re-measure the offsets.
    if (headingResizeTimer) { clearTimeout(headingResizeTimer) }
    headingResizeTimer = setTimeout(function () {
      headingResizeTimer = 0
      const b = qs('#edit_preview .edit_preview_body')
      if (b && headingPairs.length) { buildHeadingSync(b) }
    }, 200)
  })
}

// Show only the given panel in the drawer. If it is already visible,
// hide it instead (toggle), unless forceShow is set. Returns the shown
// panel or null.
function showOnlyPanel(selector, forceShow) {
  const target = qs(selector)
  if (!target) {
    return null
  }
  const isVisible = target.style.display !== 'none'
  const panels = ['#help_div', '#tags_div', '#history_div', '#misc_div', '#conflict_div', '#settings_div']
  panels.forEach(function (panelSelector) {
    if (qs(panelSelector)) {
      qq(panelSelector).hide()
    }
  })
  if (isVisible && !forceShow) {
    return null
  }
  qq(selector).show()
  return target
}

// Open the drawer and show the given tool panel. When the drawer was
// closed, the panel is always shown: a panel left visible inside the
// closed drawer must not be toggled off (Copilot review on PR #341).
// In-editor text search (issue #153, #381)
// The search UI is a side pane that shares its slot with the AI pane.
// computeSearchMatches(), findSearchTarget() and buildSearchResults() live
// in edit_search_core.js.
let searchIndex = -1
let searchQuery = ''
let searchText = null
// query/text the result table was built for
let searchListQuery = null
let searchListText = null
let searchListTimer = 0
// live search (issue #381): debounce, minimum length, result cap
const SEARCH_LIVE_DELAY = 300
const SEARCH_LIVE_MIN_LEN = 2
const SEARCH_LIVE_LIMIT = 30
const SEARCH_MANUAL_LIMIT = 200
let searchLiveTimer = 0
let searchComposing = false
let searchListLive = false

// Reset the remembered position when the query or the text changed, so
// navigation always starts from the current caret/selection.
function searchSyncState(query) {
  if (query !== searchQuery || edit_txt.value !== searchText) {
    searchQuery = query
    searchText = edit_txt.value
    searchIndex = -1
  }
}

function updateSearchCount() {
  const input = qs('#search_key')
  const countEl = qs('#search_count')
  if (!input || !countEl) {
    return
  }
  const query = input.value
  searchSyncState(query)
  searchMarkStale()
  const matches = computeSearchMatches(edit_txt.value, query)
  if (!query) {
    countEl.textContent = ''
  } else if (matches.length === 0) {
    countEl.textContent = '見つかりません'
  } else if (searchIndex >= 0) {
    countEl.textContent = (searchIndex + 1) + ' / ' + matches.length
  } else {
    countEl.textContent = matches.length + ' 件'
  }
}

function searchMove(dir) {
  const input = qs('#search_key')
  const query = input ? input.value : ''
  const matches = computeSearchMatches(edit_txt.value, query)
  searchSyncState(query)
  if (searchIndex >= matches.length) {
    searchIndex = matches.length - 1
  }
  // Base position: continue from the last match only while the current
  // selection still is that match; otherwise start from the selection
  // the user actually has (review follow-up for PR #345).
  const selStart = edit_txt.selectionStart || 0
  const selEnd = edit_txt.selectionEnd || 0
  const onMatch = searchIndex >= 0 && searchIndex < matches.length &&
    matches[searchIndex] === selStart && selEnd === selStart + query.length
  const from = dir > 0
    ? (onMatch ? matches[searchIndex] + 1 : selEnd)
    : (onMatch ? matches[searchIndex] : selStart)
  const idx = findSearchTarget(matches, from, dir)
  if (idx < 0) {
    updateSearchCount()
    return
  }
  searchIndex = idx
  const start = matches[idx]
  edit_txt.setSelectionRange(start, start + query.length)
  scrollEditorToPos(start)
  updateSearchCount()
  // Keep the focus on the search input: moving it to the textarea would
  // make the next Enter insert a newline over the matched text, and
  // would break repeated Enter navigation (review follow-up, PR #345).
  if (input) {
    input.focus()
  }
}

function searchNext() {
  searchMove(1)
}

function searchPrev() {
  searchMove(-1)
}

// Scroll the textarea so that the given offset is roughly in view. The
// position is measured on a mirror element, so wrapped lines are handled.
function scrollEditorToPos(pos) {
  const metrics = window.kona3EditorMetrics
  let top
  if (metrics) {
    top = metrics.caretTop(edit_txt, pos)
  } else {
    const lines = edit_txt.value.substring(0, pos).split('\n').length - 1
    const lineHeight = parseInt(window.getComputedStyle(edit_txt).lineHeight, 10) || 20
    top = lines * lineHeight
  }
  edit_txt.scrollTop = Math.max(0, top - edit_txt.clientHeight / 3)
}

// --- search side pane (issue #381) ---
function searchPaneIsOpen() {
  const pane = qs('#search_div')
  return !!pane && pane.style.display !== 'none'
}

// The editor shrinks to make room whenever either side pane is open.
function sidePaneSync() {
  const main = qs('#edit_main')
  if (main) { main.classList.toggle('ai-open', aiPaneIsOpen() || searchPaneIsOpen() || replacePaneIsOpen()) }
}

function searchPaneSet(open) {
  const pane = qs('#search_div')
  if (!pane) { return }
  pane.style.display = open ? '' : 'none'
  if (open) {
    // shares the slot with the AI and replace panes (the remembered AI
    // state is kept)
    const ai = qs('#ai_div')
    if (ai) { ai.style.display = 'none' }
    const rp = qs('#replace_div')
    if (rp) { rp.style.display = 'none' }
  }
  sidePaneSync()
}

function searchPaneClose() {
  searchPaneSet(false)
  edit_txt.focus()
}

function searchOnClick() {
  closeEditDrawer()
  searchPaneSet(true)
  const input = qs('#search_key')
  if (!input) { return }
  // Start from the selected word, as browsers' find bars do.
  const sel = edit_txt.value.substring(edit_txt.selectionStart || 0, edit_txt.selectionEnd || 0)
  if (sel && sel.indexOf('\n') < 0 && sel.length <= 100) {
    input.value = sel
    updateSearchCount()
  }
  input.focus()
  input.select()
  if (searchListQuery !== null && !searchListIsCurrent()) { searchRun(searchListLive) }
}

// Dim the table while it no longer matches the text/keyword.
function searchMarkStale() {
  const box = qs('#search_results')
  if (box) { box.classList.toggle('search_stale', searchListQuery !== null && !searchListIsCurrent()) }
}

function searchListIsCurrent() {
  const input = qs('#search_key')
  return !!input && searchListQuery === input.value && searchListText === edit_txt.value
}

// Build the result table: line number + context around each match.
// Run the search while the keyword is being typed. Waits for the typing
// to settle (debounce) and for the IME to commit; short keywords clear
// the table instead of listing a flood of matches.
function searchLiveLater() {
  clearTimeout(searchLiveTimer)
  searchLiveTimer = setTimeout(searchLiveRun, SEARCH_LIVE_DELAY)
}

function searchLiveRun() {
  const input = qs('#search_key')
  if (!input || searchComposing) { return }  // still converting: wait for the commit
  // Already listed for this keyword and text (e.g. by Enter): keep it.
  if (searchListIsCurrent()) { return }
  if (input.value.length < SEARCH_LIVE_MIN_LEN) {
    searchListClear()
    return
  }
  searchRun(true)
}

function searchListClear() {
  const box = qs('#search_results')
  const note = qs('#search_results_note')
  if (box) {
    box.style.display = 'none'
    box.classList.remove('search_stale')
    const tbody = box.querySelector('tbody')
    if (tbody) { tbody.textContent = '' }
  }
  if (note) { note.textContent = '' }
  searchListQuery = null
  searchListText = null
}

function searchRun(live) {
  const input = qs('#search_key')
  const box = qs('#search_results')
  if (!input || !box) { return }
  const query = input.value
  const tbody = box.querySelector('tbody')
  const note = qs('#search_results_note')
  tbody.textContent = ''
  searchListQuery = query
  searchListText = edit_txt.value
  searchListLive = live === true
  updateSearchCount()
  searchMarkStale()
  if (!query) {
    box.style.display = 'none'
    if (note) { note.textContent = '' }
    return
  }
  const res = buildSearchResults(edit_txt.value, query, {
    context: 24,
    limit: searchListLive ? SEARCH_LIVE_LIMIT : SEARCH_MANUAL_LIMIT,
    stopAtLimit: searchListLive
  })
  if (res.total === 0) {
    box.style.display = 'none'
    if (note) { note.textContent = '見つかりません' }
    return
  }
  box.style.display = ''
  const frag = document.createDocumentFragment()
  res.items.forEach(function (it) {
    const tr = document.createElement('tr')
    tr.setAttribute('data-pos', String(it.pos))
    tr.setAttribute('data-len', String(it.len))
    tr.tabIndex = 0
    const th = document.createElement('td')
    th.className = 'search_line'
    th.textContent = String(it.line)
    const td = document.createElement('td')
    td.className = 'search_ctx'
    const mark = document.createElement('mark')
    mark.textContent = it.match
    td.appendChild(document.createTextNode(it.before))
    td.appendChild(mark)
    td.appendChild(document.createTextNode(it.after))
    tr.appendChild(th)
    tr.appendChild(td)
    frag.appendChild(tr)
  })
  tbody.appendChild(frag)
  if (note) {
    if (searchListLive) {
      note.textContent = res.truncated ? res.items.length + ' 件以上 (先頭の ' + res.items.length + ' 件を表示)' : res.total + ' 件'
    } else {
      note.textContent = res.truncated
        ? res.total + ' 件中、先頭の ' + res.items.length + ' 件を表示'
        : res.total + ' 件'
    }
  }
}

// Keep an already shown table in sync while the text is edited.
function searchListRefreshLater() {
  if (searchListQuery === null) { return }
  clearTimeout(searchListTimer)
  searchListTimer = setTimeout(() => searchRun(searchListLive), 300)
}

function searchResultsClick(e) {
  const tr = e.target.closest ? e.target.closest('tr[data-pos]') : null
  if (tr) { searchJumpRow(tr) }
}

// Select the match of a table row in the editor and show it.
function searchJumpRow(tr) {
  const pos = parseInt(tr.getAttribute('data-pos'), 10)
  const len = parseInt(tr.getAttribute('data-len'), 10)
  if (isNaN(pos) || isNaN(len) || pos > edit_txt.value.length) { return }
  // The table may be older than the text or the keyword (e.g. edited while
  // the pane was closed): never jump to a stale offset, search again.
  if (!searchListIsCurrent()) {
    searchRun(searchListLive)
    return
  }
  edit_txt.focus()
  edit_txt.setSelectionRange(pos, pos + len)
  scrollEditorToPos(pos)
}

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

// Line-based diff (LCS) between two texts. Returns rows of
// {type: 'same'|'mine'|'server', text}, or null when the texts are
// too large for the DP table.
function computeLineDiff(myText, serverText) {
  // The server text is the raw file content and may use CRLF, while
  // the textarea value is normalized to LF; compare on LF so a CRLF
  // page does not diff as "every line changed" (PR #349 review).
  const mine = myText.replace(/\r\n?/g, '\n').split('\n')
  const server = serverText.replace(/\r\n?/g, '\n').split('\n')
  if ((mine.length + 1) * (server.length + 1) > 1000000) {
    return null
  }
  const cols = server.length + 1
  const lcs = []
  for (let i = 0; i <= mine.length; i++) {
    lcs.push(new Uint32Array(cols))
  }
  for (let i = mine.length - 1; i >= 0; i--) {
    for (let j = server.length - 1; j >= 0; j--) {
      lcs[i][j] = mine[i] === server[j]
        ? lcs[i + 1][j + 1] + 1
        : Math.max(lcs[i + 1][j], lcs[i][j + 1])
    }
  }
  const rows = []
  let i = 0
  let j = 0
  while (i < mine.length && j < server.length) {
    if (mine[i] === server[j]) {
      rows.push({ type: 'same', text: mine[i] })
      i++
      j++
    } else if (lcs[i + 1][j] >= lcs[i][j + 1]) {
      rows.push({ type: 'mine', text: mine[i] })
      i++
    } else {
      rows.push({ type: 'server', text: server[j] })
      j++
    }
  }
  while (i < mine.length) {
    rows.push({ type: 'mine', text: mine[i] })
    i++
  }
  while (j < server.length) {
    rows.push({ type: 'server', text: server[j] })
    j++
  }
  return rows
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

function openToolPanel(selector) {
  const drawer = qs('#edit_drawer')
  const wasOpen = drawer && drawer.classList.contains('open')
  openEditDrawer()
  showOnlyPanel(selector, !wasOpen)
}

function historyOnClick() {
  openToolPanel('#history_div')
}

function helpOnClick() {
  openToolPanel('#help_div')
}

function tagsOnClick() {
  openToolPanel('#tags_div')
}

// The AI panel is a side pane of the editor (issue #378), not a drawer
// panel: it stays open while the user checks the body text.
const LS_KEY_AI_PANE = 'kona3_ai_pane_open'

function aiPaneIsOpen() {
  const pane = qs('#ai_div')
  return !!pane && pane.style.display !== 'none'
}

function aiPaneSet(open, remember) {
  const pane = qs('#ai_div')
  if (!pane) { return }
  pane.style.display = open ? '' : 'none'
  if (open) {
    // shares the slot with the search and replace panes
    const sp = qs('#search_div')
    if (sp) { sp.style.display = 'none' }
    const rp = qs('#replace_div')
    if (rp) { rp.style.display = 'none' }
  }
  sidePaneSync()
  if (remember) {
    try { localStorage.setItem(LS_KEY_AI_PANE, open ? '1' : '0') } catch (e) { /* ignore */ }
  }
}

function aiPaneClose() {
  aiPaneSet(false, true)
}

function fileUploadOnClick() {
  const input = qs('#file_upload_file')
  if (input) { input.click() }
}

function uploadFile() {
  const input = qs('#file_upload_file')
  if (!input || !input.files || input.files.length === 0) { return }
  const file = input.files[0]
  input.value = ''
  uploadOneFile(file)
}

// Upload a single file. Returns a promise that always resolves.
function uploadOneFile(file) {
  const form = qs('#wikiedit form')
  if (!form) { return Promise.resolve() }
  const data = new FormData()
  data.append('file', file)
  data.append('i_mode', 'ajax')
  data.append('q', 'upload')
  data.append('edit_token', qq('#edit_token').val())
  data.append('a_hash', qq('#a_hash').val())
  qq('#edit_info').text('Uploading: ' + file.name)
  return fetch(qq(form).attr('action'), { method: 'POST', body: data, credentials: 'same-origin' })
    .then(function (r) { return r.json() })
    .then(function (obj) {
      if (obj && obj.result === 'ok') {
        insertFileRef(obj.name)
        qq('#edit_info').text('Uploaded: ' + obj.name)
      } else {
        qq('#edit_info').text(obj && obj.message ? obj.message : 'Upload failed.')
      }
    })
    .catch(function () {
      qq('#edit_info').text('Upload failed.')
    })
}

// Drag & drop upload: drop files onto the edit form to upload them
// one by one (in drop order) and insert their markup.
function initFileDropUpload() {
  if (!qs('#file_upload_file')) { return }
  const target = qs('#wikiedit form') || qs('#edit_txt')
  const edit_txt = qs('#edit_txt')
  if (!target || !edit_txt) { return }
  const activeClass = 'kona3-drop-active'
  let counter = 0
  const hasFiles = function (e) {
    const dt = e.dataTransfer
    if (!dt) { return false }
    if (dt.types) {
      return Array.prototype.indexOf.call(dt.types, 'Files') >= 0
    }
    return !!(dt.files && dt.files.length > 0)
  }
  const reset = function () {
    counter = 0
    edit_txt.classList.remove(activeClass)
  }
  const onEnterOver = function (e) {
    if (!hasFiles(e)) { return }
    e.preventDefault()
    if (e.type === 'dragenter') { counter++ }
    edit_txt.classList.add(activeClass)
  }
  target.addEventListener('dragenter', onEnterOver)
  target.addEventListener('dragover', onEnterOver)
  target.addEventListener('dragleave', function (e) {
    if (!hasFiles(e)) { return }
    counter--
    if (counter <= 0) { reset() }
  })
  target.addEventListener('drop', function (e) {
    if (!hasFiles(e)) { return }
    e.preventDefault()
    reset()
    const files = Array.prototype.slice.call(e.dataTransfer.files || [])
    let chain = Promise.resolve()
    files.forEach(function (file) {
      chain = chain.then(function () { return uploadOneFile(file) })
    })
  })
}

// Insert the file markup on its own line at the cursor and notify
// the change handlers, like aiWriteEditor does (without touching the
// AI undo buffer).
function insertFileRef(name) {
  const edit_txt = qs('#edit_txt')
  if (!edit_txt) { return }
  const mode = qs('#page_mode')
  const markup = (mode && mode.value === 'Markdown') ? '![' + name + '](' + name + ')' : '#ref(' + name + ',*' + name + ')'
  const body = edit_txt.value
  const start = edit_txt.selectionStart || 0
  const end = edit_txt.selectionEnd || 0
  const before = body.substring(0, start)
  const after = body.substring(end)
  let insert = markup
  if (before !== '' && before.charAt(before.length - 1) !== '\n') { insert = '\n' + insert }
  if (after === '' || after.charAt(0) !== '\n') { insert += '\n' }
  const caret = before.length + insert.length
  edit_txt.value = before + insert + after
  edit_txt.focus()
  edit_txt.setSelectionRange(caret, caret)
  // Scroll the caret position into view, like the search jump does
  scrollEditorToPos(caret)
  const api = window.kona3EditHighlight
  if (api && api.renderNow) { api.renderNow() }
  updateSearchCount()
  handleChange(true, 'file_upload')
}

function aiOnClick() {
  closeEditDrawer()
  aiPaneSet(!aiPaneIsOpen(), true)
}

function aiSpellCheckOnClick() {
  if (!qs('#ai_actions')) { return }
  // aiPost() force-shows the AI panel; opening it here first with the
  // toggling openToolPanel() would hide it again on a second press.
  aiRunAction('proofread')
}

var loaderTimerId = 0
var loaderCount = 0
var aiBusy = false
function aiButtonEnabeld(enbaled) {
  aiBusy = !enbaled
  // buttons (prevent double execution)
  document.querySelectorAll('#ai_actions button, #ai_user_actions button').forEach(function (b) {
    b.disabled = !enbaled
  })
  // loader
  if (!enbaled) {
    qq('#ai_loader').show()
    if (loaderTimerId > 0) {
      clearInterval(loaderTimerId)
    }
  } else {
    qq('#ai_loader').hide()
    if (loaderTimerId > 0) {
      clearInterval(loaderTimerId)
    }
  }
}

// ---------------------------------------------------------------
// AI panel (issue #364)
// The prompts are built on the server; the client only sends the
// action id and the text. DOM-independent helpers (aiApplyReplacements,
// aiReplaceAt, ...) live in edit_ai_core.js.
// ---------------------------------------------------------------
const LS_KEY_AI_REPHRASE = 'kona3_ai_rephrase_instruction'
let aiUndoBuffer = null

function aiInfo(html) {
  qq('#edit_info').html(html)
}

function aiLangN(id, n) {
  return lang(id).replace('{n}', '' + n)
}

// Preset list dialog for the rephrase instruction (issue #378)
function aiPresetOpen() {
  const dlg = qs('#ai_preset_dialog')
  if (!dlg) { return }
  if (typeof dlg.showModal === 'function') { dlg.showModal() } else { dlg.setAttribute('open', '') }
}

function aiPresetClose() {
  const dlg = qs('#ai_preset_dialog')
  if (!dlg) { return }
  if (typeof dlg.close === 'function') { dlg.close() } else { dlg.removeAttribute('open') }
}

function aiInitPanel() {
  try {
    if (localStorage.getItem(LS_KEY_AI_PANE) === '1') { aiPaneSet(true, false) }
  } catch (e) { /* ignore */ }
  const clearBtn = qs('#ai_output_clear_btn')
  if (clearBtn) {
    qq(clearBtn).click(() => {
      qq('#ai_output').html('')
    })
  }
  const undoBtn = qs('#ai_undo_btn')
  if (undoBtn) {
    undoBtn.addEventListener('click', aiUndo)
  }
  const instruction = qs('#ai_rephrase_instruction')
  if (instruction) {
    try {
      instruction.value = localStorage.getItem(LS_KEY_AI_REPHRASE) || ''
    } catch (e) { /* storage unavailable */ }
    const presetList = qs('#ai_preset_list')
    if (presetList) {
      presetList.addEventListener('click', (e) => {
        const b = e.target.closest ? e.target.closest('button[data-preset]') : null
        if (!b) { return }
        instruction.value = b.getAttribute('data-preset')
        try {
          localStorage.setItem(LS_KEY_AI_REPHRASE, instruction.value)
        } catch (err) { /* storage unavailable */ }
        aiPresetClose()
      })
    }
    instruction.addEventListener('change', () => {
      try {
        localStorage.setItem(LS_KEY_AI_REPHRASE, instruction.value)
      } catch (e) { /* storage unavailable */ }
    })
  }
}

// Run a standard AI action. opts.direct (append only): insert the result
// at the cursor without showing it in the result area (Ctrl+Shift+H).
function aiRunAction(action, opts) {
  opts = opts || {}
  const edit_txt = qs('#edit_txt')
  if (!edit_txt || !qs('#ai_actions') || aiBusy) { return }
  const body = edit_txt.value
  const selStart = edit_txt.selectionStart
  const selEnd = edit_txt.selectionEnd
  const selText = body.substring(selStart, selEnd)
  const params = { 'ai_action': action }
  if (action === 'rephrase') {
    if (selText === '') {
      aiInfo(lang('locale__select_range'))
      return
    }
    params['ai_text'] = selText
    const instruction = qs('#ai_rephrase_instruction')
    params['ai_instruction'] = instruction ? instruction.value : ''
  } else if (action === 'append') {
    params['ai_before'] = body.substring(0, selEnd).slice(-4000)
  } else {
    params['ai_text'] = body
  }
  const btn = document.querySelector('#ai_actions button[data-ai-action="' + action + '"]')
  const ctx = {
    action: action,
    label: btn ? btn.textContent : action,
    selStart: selStart,
    selEnd: selEnd,
    selText: selText,
    direct: !!opts.direct
  }
  aiPost(params, ctx)
}

// Run a user defined template (data/ai_prompt.md) by name.
function aiRunUserPrompt(name) {
  const edit_txt = qs('#edit_txt')
  if (!edit_txt || !qs('#ai_actions') || aiBusy) { return }
  const body = edit_txt.value
  const selStart = edit_txt.selectionStart
  const selEnd = edit_txt.selectionEnd
  const selText = body.substring(selStart, selEnd)
  aiPost({
    'ai_action': 'user',
    'ai_user_prompt': name,
    'ai_text': body,
    'ai_selected': selText
  }, {
    action: 'user',
    label: name,
    selStart: selStart,
    selEnd: selEnd,
    selText: selText,
    direct: false
  })
}

function aiPost(params, ctx) {
  const ai_model_el = qs('#ai_model')
  const form = qs('#wikiedit form')
  if (!form) { return }
  const post = {
    'i_mode': 'ajax',
    'edit_token': qq('#edit_token').val(),
    'q': 'ai',
    'a_mode': 'run',
    'a_hash': qq('#a_hash').val(),
    'ai_model': ai_model_el ? ai_model_el.value : ''
  }
  Object.keys(params).forEach(function (k) { post[k] = params[k] })
  // Make the result area visible even when the panel is not open yet.
  // Force-show the panel: openToolPanel() would toggle it off when it
  // is already visible, hiding the result the user is waiting for.
  if (!ctx.direct) {
    closeEditDrawer()
    aiPaneSet(true, true)
  }
  aiButtonEnabeld(false)
  qq().post(qq(form).attr('action'), post)
    .done(function (obj) {
      aiButtonEnabeld(true)
      if (typeof obj !== 'object' || obj === null) {
        aiRenderResult({ result: 'ng', message: 'Error: Invalid response from server.' }, ctx)
        return
      }
      const token = (obj['token'] !== undefined) ? obj['token'] : 0
      qq('#ai_ask_cost').html(token + 'token')
      if (ctx.direct && obj['result'] === 'ok' && obj['type'] === 'text') {
        aiInsertDirect(obj['text'], ctx)
        return
      }
      aiRenderResult(obj, ctx)
    })
    .fail(function (error) {
      console.error(error)
      aiInfo("Sorry AI request failed." + error)
      aiButtonEnabeld(true)
    })
}

// Insert generated text right after the captured selection / cursor.
function aiInsertDirect(text, ctx) {
  const edit_txt = qs('#edit_txt')
  const body = edit_txt.value
  const insertText = ('' + text).replace(/^\s+|\s+$/g, '')
  let pos = aiLocateRange(body, ctx.selStart, ctx.selEnd, ctx.selText)
  if (pos < 0) {
    pos = edit_txt.selectionEnd
  } else {
    pos += ctx.selText.length
  }
  const newText = body.substring(0, pos) + insertText + body.substring(pos)
  const caret = pos + insertText.length
  aiSetEditorText(newText, 'ai_append', caret, caret)
  ctx.selStart = ctx.selEnd = caret
  ctx.selText = ''
}

// The only way the AI changes the editor body. Keeps one undo step
// (assigning textarea.value drops the browser's own undo history) and
// notifies the highlight layer / preview / unsaved state.
function aiSetEditorText(newText, reason, selStart, selEnd) {
  const edit_txt = qs('#edit_txt')
  if (!edit_txt) { return }
  aiUndoBuffer = edit_txt.value
  const undoBtn = qs('#ai_undo_btn')
  if (undoBtn) { undoBtn.disabled = false }
  aiWriteEditor(newText, reason, selStart, selEnd)
}

function aiWriteEditor(newText, reason, selStart, selEnd) {
  const edit_txt = qs('#edit_txt')
  edit_txt.value = newText
  edit_txt.focus()
  if (selStart !== undefined) {
    edit_txt.setSelectionRange(selStart, selEnd === undefined ? selStart : selEnd)
  }
  const api = window.kona3EditHighlight
  if (api && api.renderNow) { api.renderNow() }
  updateSearchCount()
  handleChange(true, reason)
}

function aiUndo() {
  if (aiUndoBuffer === null) { return }
  const edit_txt = qs('#edit_txt')
  const current = edit_txt.value
  const prev = aiUndoBuffer
  aiUndoBuffer = current // allows redo by pressing again
  aiWriteEditor(prev, 'ai_undo')
}

let aiGroupId = 0
let aiBlockId = 0
const aiBlockItems = []

// Render one AI response as a result group at the top of #ai_output.
function aiRenderResult(res, ctx) {
  const out = qs('#ai_output')
  if (!out) { return }
  const gid = aiGroupId++
  const group = document.createElement('div')
  group.className = 'ai_result'
  group.id = 'aiGroup' + gid
  group.dataset.group = '' + gid
  ctx.group = gid
  const now = new Date()
  const hh = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2)
  let head = '<span class="ai_result_title">' + text2html('' + ctx.label) + '</span>' +
    '<span>' + hh + '</span>'
  let body = ''
  let applyAll = false
  if (!res || res['result'] !== 'ok') {
    body = aiTextBlock('' + (res && res['message'] ? res['message'] : 'Error'))
  } else {
    if (res['token'] !== undefined) {
      head += '<span>' + text2html(res['token'] + 'token') + '</span>'
    }
    const type = res['type']
    if (type === 'replace_list' || type === 'suggestions') {
      const items = res['items'] || []
      let n = 0
      items.forEach(function (row) {
        const html = aiItemBlock(row, type, ctx)
        if (html) {
          body += html
          n++
        }
      })
      if (n === 0) { body = aiTextBlock(type === 'replace_list' ? '---' : '') }
      applyAll = (type === 'replace_list' && n >= 2)
    } else if (type === 'candidates') {
      const items = res['items'] || []
      items.forEach(function (row) {
        body += aiCandidateBlock(row, ctx)
      })
      if (!body) { body = aiTextBlock('---') }
    } else if (type === 'quality') {
      body = aiQualityBlock(res['quality'] || {})
    } else {
      body = aiInsertBlock('' + (res['text'] !== undefined ? res['text'] : res['message']), ctx)
    }
  }
  if (applyAll) {
    head += '<button type="button" class="ai_apply_all" onclick="aiApplyAll(' + gid + ')">' +
      text2html(lang('locale__apply_all')) + '</button>'
  }
  group.innerHTML = '<div class="ai_result_head">' + head + '</div>' + body
  out.insertBefore(group, out.firstChild)
}

function aiTextBlock(text) {
  return '<div class="ai_block"><span>' + text2html(text).replace(/\n/g, '<br>') + '</span></div>\n'
}

function aiButton(fn, id, label) {
  return '<button type="button" onclick="' + fn + '(' + id + ')">' + label + '</button> '
}

// replace_list / suggestions row
function aiItemBlock(row, type, ctx) {
  let ng = ''
  let ok = ''
  let html = ''
  let btn = ''
  const id = aiBlockId++
  if (type === 'suggestions') {
    ng = row && row['ng'] ? '' + row['ng'] : ''
    ok = row && row['ok'] ? '' + row['ok'] : ''
    html = '<div><b>' + text2html('' + (row && row['point'] ? row['point'] : '')) + '</b></div>' +
      '<div>' + text2html('' + (row && row['detail'] ? row['detail'] : '')).replace(/\n/g, '<br>') + '</div>'
    if (ng !== '' && ok !== '' && ng !== ok) {
      html += '<div class="ai_diff"><span class="ai-ng">' + text2html(ng) + '</span>' +
        '<span class="ai-ok">' + text2html(ok) + '</span></div>'
    }
  } else {
    const data = aiNormalizeJsonRow(row)
    if (!data) { return '' }
    ng = data['ng']
    ok = data['ok']
    html = '<div class="ai_diff"><span class="ai-ng">' + text2html(ng) + '</span>' +
      '<span class="ai-ok">' + text2html(ok) + '</span></div>' +
      '<div>' + text2html(data['desc']) + '</div>'
  }
  aiBlockItems[id] = { kind: 'replace', ng: ng, ok: ok, group: ctx.group, done: false }
  if (ng !== '' && ok !== '' && ng !== ok) {
    btn += aiButton('aiBlockReplace', id, lang('locale__replace'))
    btn += aiButton('aiBlockRemove', id, lang('locale__cancel'))
    btn += ' - '
    btn += aiButton('aiBlockFind', id, lang('locale__find'))
    btn += aiButton('aiBlockCopy', id, lang('locale__copy'))
  } else {
    aiBlockItems[id].done = true
  }
  return '<div id="aiBlockDiv' + id + '" class="ai_block" data-id="' + id + '">\n' +
    '<span id="aiBlock' + id + '">' + html + '</span>\n' +
    (btn ? '<div class="aiReplaceButtons">' + btn + '</div>' : '') + '</div>\n'
}

// rephrase candidate: replaces the captured selection
function aiCandidateBlock(row, ctx) {
  const data = aiNormalizeJsonRow({ ng: ctx.selText, ok: row && row['ok'], desc: row && row['desc'] })
  if (!data) { return '' }
  const id = aiBlockId++
  aiBlockItems[id] = { kind: 'candidate', ng: ctx.selText, ok: data['ok'], ctx: ctx, group: ctx.group, done: false }
  let btn = aiButton('aiBlockReplace', id, lang('locale__replace'))
  btn += aiButton('aiBlockCopy', id, lang('locale__copy'))
  return '<div id="aiBlockDiv' + id + '" class="ai_block" data-id="' + id + '">\n' +
    '<div id="aiBlock' + id + '"><span class="ai-ok">' + text2html(data['ok']).replace(/\n/g, '<br>') + '</span></div>' +
    '<div>' + text2html(data['desc']) + '</div>\n' +
    '<div class="aiReplaceButtons">' + btn + '</div></div>\n'
}

// append result: insert right after the captured selection
function aiInsertBlock(text, ctx) {
  const id = aiBlockId++
  const t = text.replace(/^\s+|\s+$/g, '')
  aiBlockItems[id] = { kind: 'insert', ok: t, ctx: ctx, group: ctx.group, done: false }
  let btn = ''
  if (ctx.action === 'append') {
    btn += aiButton('aiBlockInsert', id, lang('locale__insert'))
  } else {
    btn += aiButton('aiBlockAdd', id, lang('locale__insert'))
  }
  btn += aiButton('aiBlockCopy', id, lang('locale__copy'))
  return '<div id="aiBlockDiv' + id + '" class="ai_block" data-id="' + id + '">\n' +
    '<span id="aiBlock' + id + '">' + text2html(t).replace(/\n/g, '<br>') + '</span>\n' +
    '<div class="aiReplaceButtons">' + btn + '</div></div>\n'
}

function aiQualityBlock(q) {
  const score = parseInt(q['score'], 10)
  const list = function (arr) {
    if (!Array.isArray(arr) || arr.length === 0) { return '' }
    return '<ul class="ai_quality_list">' + arr.map(function (s) {
      return '<li>' + text2html('' + s) + '</li>'
    }).join('') + '</ul>'
  }
  let html = '<div class="ai_block">'
  html += '<div class="ai_quality_score">' + (isNaN(score) ? '-' : score) + ' / 100</div>'
  html += '<div>' + text2html('' + (q['summary'] || '')).replace(/\n/g, '<br>') + '</div>'
  const good = list(q['good'])
  const bad = list(q['bad'])
  if (good) { html += '<div><b>' + text2html(lang('locale__good_points')) + '</b>' + good + '</div>' }
  if (bad) { html += '<div><b>' + text2html(lang('locale__bad_points')) + '</b>' + bad + '</div>' }
  return html + '</div>\n'
}

// Apply every remaining candidate of a result group at once.
function aiApplyAll(gid) {
  const targets = []
  aiBlockItems.forEach(function (it, id) {
    if (it && it.kind === 'replace' && it.group === gid && !it.done) {
      targets.push(id)
    }
  })
  if (targets.length === 0) { return }
  const edit_txt = qs('#edit_txt')
  const body = edit_txt.value
  const items = targets.map(function (id) { return aiBlockItems[id] })
  const r = aiApplyReplacements(body, items)
  if (r.applied.length > 0) {
    aiSetEditorText(r.text, 'ai_apply_all')
  }
  r.applied.forEach(function (i) {
    const id = targets[i]
    aiBlockItems[id].done = true
    const block = qs('#aiBlockDiv' + id)
    if (block) { block.remove() }
  })
  r.notFound.forEach(function (i) {
    const block = qs('#aiBlockDiv' + targets[i])
    if (block) { block.classList.add('not_found') }
  })
  aiInfo(aiLangN('locale__applied_n', r.applied.length) + ' / ' +
    aiLangN('locale__not_found_n', r.notFound.length))
  if (r.notFound.length === 0) {
    const btn = document.querySelector('#aiGroup' + gid + ' .ai_apply_all')
    if (btn) { btn.remove() }
  }
}

function aiBlockAdd(id) {
  const it = aiBlockItems[id]
  if (!it) { return }
  const edit_txt = qs('#edit_txt')
  const body = edit_txt.value
  const start = edit_txt.selectionStart
  const end = edit_txt.selectionEnd
  const pos = start + it.ok.length
  aiSetEditorText(body.substring(0, start) + it.ok + body.substring(end), 'ai_block_add', pos, pos)
}

function aiBlockInsert(id) {
  const it = aiBlockItems[id]
  if (!it) { return }
  aiInsertDirect(it.ok, it.ctx)
}

function aiBlockCopy(id) {
  const it = aiBlockItems[id]
  copyToClipboard(it ? it.ok : qq('#aiBlock' + id).text())
}

function aiBlockFind(id) {
  const it = aiBlockItems[id]
  if (!it || !it.ng) { return }
  const edit_txt = qs('#edit_txt')
  // Repeated presses cycle through the occurrences (like the editor
  // search): when the current selection already is this target, look
  // for the next one, wrapping around to the first.
  const selected = edit_txt.value.slice(edit_txt.selectionStart, edit_txt.selectionEnd)
  let start = edit_txt.value.indexOf(it.ng, selected === it.ng ? edit_txt.selectionEnd : 0)
  if (start < 0 && selected === it.ng) {
    start = edit_txt.value.indexOf(it.ng)
  }
  if (start < 0) {
    aiMarkNotFound(id)
    return
  }
  edit_txt.focus()
  edit_txt.setSelectionRange(start, start + it.ng.length)
  scrollEditorToPos(start)
}

function aiMarkNotFound(id) {
  const block = qs('#aiBlockDiv' + id)
  if (block) { block.classList.add('not_found') }
  aiInfo(lang('locale__not_found') + ' ' + text2html(aiBlockItems[id].ng))
}

function aiBlockReplace(id) {
  const it = aiBlockItems[id]
  if (!it || it.ok === undefined) { return }
  const edit_txt = qs('#edit_txt')
  const body = edit_txt.value
  if (it.kind === 'candidate') {
    // the captured selection (kept up to date so candidates can be swapped)
    const c = it.ctx
    const newText = aiReplaceAt(body, c.selStart, c.selEnd, c.selText, it.ok)
    if (newText === null) { aiMarkNotFound(id); return }
    const pos = aiLocateRange(body, c.selStart, c.selEnd, c.selText)
    aiSetEditorText(newText, 'ai_block_replace', pos, pos + it.ok.length)
    c.selStart = pos
    c.selEnd = pos + it.ok.length
    c.selText = it.ok
    return
  }
  const start = body.indexOf(it.ng)
  if (start < 0) { aiMarkNotFound(id); return }
  const newText = body.substring(0, start) + it.ok + body.substring(start + it.ng.length)
  aiSetEditorText(newText, 'ai_block_replace', start, start + it.ok.length)
  it.done = true
  const block = qs('#aiBlockDiv' + id)
  if (block) { block.remove() }
}

function aiBlockRemove(id) {
  if (aiBlockItems[id]) { aiBlockItems[id].done = true }
  const block = qs('#aiBlockDiv' + id)
  if (block) {
    block.remove()
  }
}

function lang(id) {
  const e = document.getElementById(id)
  if (e) {
    return e.innerHTML
  }
  return id
}

function copyToClipboard(text) {
  if (navigator.clipboard) {
    return navigator.clipboard.writeText(text).then(function () {
      console.log('copied')
    })
  } else {
    alert('Sorry, not supported')
  }
}

function miscOnClick() {
  openToolPanel('#misc_div')
}

function settingsOnClick() {
  openToolPanel('#settings_div')
  // The layer may have auto-disabled itself after an error; keep the
  // toggle in sync with the real state whenever the panel opens.
  const toggle = qs('#k3hl_toggle')
  const api = window.kona3EditHighlight
  if (toggle && api) {
    toggle.checked = api.isEnabled()
  }
}

function convertToMarkdownClick() {
  if (typeof(convertToMarkdown) === undefined) {
    alert('please include resource/edit_wiki.js')
    return
  }
  const edit_txt = qq('#edit_txt')
  edit_txt.val(convertToMarkdown(edit_txt.val()))
}

// ---------------------------------------------------------------
// Replace side pane (issue #381). It shares the slot with the search and
// AI panes. The preview table lists the matches as "before -> after"
// while typing (debounced, 2+ characters, IME-safe, cut off at 30); the
// pure logic lives in edit_replace_core.js so the preview and the real
// replacement always agree.
// ---------------------------------------------------------------
const REPLACE_LIVE_DELAY = 300
const REPLACE_LIVE_MIN_LEN = 2
const REPLACE_LIVE_LIMIT = 30
const REPLACE_MANUAL_LIMIT = 200
// keyword / replacement / RegExp flag / text the table was built for
let replaceListState = null
let replaceListLive = false
let replaceLiveTimer = 0
let replaceListTimer = 0
let replaceComposing = false

function replaceInputs() {
  const regexp = qs('#replace_regexp')
  return {
    key: qs('#replace_key') ? qs('#replace_key').value : '',
    val: qs('#replace_val') ? qs('#replace_val').value : '',
    re: !!(regexp && regexp.checked)
  }
}

function replacePaneIsOpen() {
  const pane = qs('#replace_div')
  return !!pane && pane.style.display !== 'none'
}

function replacePaneSet(open) {
  const pane = qs('#replace_div')
  if (!pane) { return }
  pane.style.display = open ? '' : 'none'
  if (open) {
    const ai = qs('#ai_div')
    if (ai) { ai.style.display = 'none' }
    const sp = qs('#search_div')
    if (sp) { sp.style.display = 'none' }
  }
  sidePaneSync()
}

function replacePaneClose() {
  replacePaneSet(false)
  edit_txt.focus()
}

function replaceOnClick() {
  closeEditDrawer()
  replacePaneSet(true)
  const keyEl = qs('#replace_key')
  if (!keyEl) { return }
  // Start from the selected word, as the search pane does.
  const sel = edit_txt.value.substring(edit_txt.selectionStart || 0, edit_txt.selectionEnd || 0)
  if (sel && sel.indexOf('\n') < 0 && sel.length <= 100) {
    keyEl.value = sel
  }
  keyEl.focus()
  keyEl.select()
  if (!replaceListIsCurrent()) { replaceLiveRun() }
}

function replaceListIsCurrent() {
  const st = replaceListState
  if (!st) { return false }
  const cur = replaceInputs()
  return st.key === cur.key && st.val === cur.val && st.re === cur.re && st.text === edit_txt.value
}

// Dim the table while it no longer matches the inputs / the text.
function replaceMarkStale() {
  const box = qs('#replace_results')
  if (box) { box.classList.toggle('search_stale', !!replaceListState && !replaceListIsCurrent()) }
}

function replaceListClear() {
  const box = qs('#replace_results')
  if (box) {
    box.style.display = 'none'
    box.classList.remove('search_stale')
    const tbody = box.querySelector('tbody')
    if (tbody) { tbody.textContent = '' }
  }
  replaceSetNote('', '')
  replaceListState = null
}

function replaceSetNote(count, note) {
  const c = qs('#replace_count')
  const n = qs('#replace_results_note')
  if (c) { c.textContent = count }
  if (n) { n.textContent = note }
}

function replaceLiveLater() {
  clearTimeout(replaceLiveTimer)
  replaceLiveTimer = setTimeout(replaceLiveRun, REPLACE_LIVE_DELAY)
  replaceMarkStale()
}

function replaceLiveRun() {
  if (replaceComposing) { return }  // still converting: wait for the commit
  // Already listed for these inputs (e.g. by a button): keep it.
  if (replaceListIsCurrent()) { return }
  if (replaceInputs().key.length < REPLACE_LIVE_MIN_LEN) {
    replaceListClear()
    return
  }
  replaceRun(true)
}

// Build the preview table.
function replaceRun(live) {
  const box = qs('#replace_results')
  if (!box) { return }
  const cur = replaceInputs()
  const tbody = box.querySelector('tbody')
  tbody.textContent = ''
  replaceListLive = live === true
  replaceListState = { key: cur.key, val: cur.val, re: cur.re, text: edit_txt.value }
  replaceMarkStale()
  if (!cur.key) {
    replaceListClear()
    return
  }
  const res = buildReplaceResults(edit_txt.value, cur.key, cur.val, cur.re, {
    context: 24,
    limit: replaceListLive ? REPLACE_LIVE_LIMIT : REPLACE_MANUAL_LIMIT,
    stopAtLimit: replaceListLive
  })
  if (res.error) {
    box.style.display = 'none'
    replaceSetNote('', '正規表現が正しくありません')
    return
  }
  if (res.items.length === 0) {
    box.style.display = 'none'
    replaceSetNote('', '見つかりません')
    return
  }
  box.style.display = ''
  const frag = document.createDocumentFragment()
  res.items.forEach(function (it) {
    const tr = document.createElement('tr')
    tr.setAttribute('data-pos', String(it.pos))
    tr.setAttribute('data-len', String(it.len))
    tr.tabIndex = 0
    const tdLine = document.createElement('td')
    tdLine.className = 'search_line'
    tdLine.textContent = String(it.line)
    const td = document.createElement('td')
    td.className = 'search_ctx'
    const del = document.createElement('del')
    del.textContent = it.match
    // a zero-length match (^, $ ...) has nothing to strike through
    if (it.match === '') { del.className = 'replace_zero' }
    const ins = document.createElement('ins')
    ins.textContent = it.repl === '' ? '(削除)' : it.repl
    td.appendChild(document.createTextNode(it.before))
    td.appendChild(del)
    td.appendChild(ins)
    td.appendChild(document.createTextNode(it.after))
    const tdAct = document.createElement('td')
    tdAct.className = 'replace_act'
    const btn = document.createElement('button')
    btn.type = 'button'
    btn.className = 'replace_row_btn'
    btn.textContent = '置換'
    tdAct.appendChild(btn)
    tr.appendChild(tdLine)
    tr.appendChild(td)
    tr.appendChild(tdAct)
    frag.appendChild(tr)
  })
  tbody.appendChild(frag)
  if (replaceListLive) {
    replaceSetNote(res.truncated ? res.items.length + ' 件以上' : res.total + ' 件',
      res.truncated ? '先頭の ' + res.items.length + ' 件を表示' : '')
  } else {
    replaceSetNote(res.total + ' 件',
      res.truncated ? res.total + ' 件中、先頭の ' + res.items.length + ' 件を表示' : '')
  }
}

// Keep an already shown table in sync while the text is edited.
function replaceListRefreshLater() {
  if (!replaceListState) { return }
  replaceMarkStale()
  clearTimeout(replaceListTimer)
  replaceListTimer = setTimeout(() => {
    if (replaceListState && !replaceComposing) { replaceRun(replaceListLive) }
  }, 300)
}

// Write the new text. The text before the replacement is kept for
// replaceUndo(). The table is rebuilt when one is showing.
function replaceCommit(newText, selStart, selEnd) {
  replaceUndoBuffer = edit_txt.value
  aiWriteEditor(newText, 'replace', selStart, selEnd)
  scrollEditorToPos(selStart)
  if (replaceListState) { replaceRun(replaceListLive) }
}

function replaceFail(r) {
  if (r.error) { replaceSetNote('', '正規表現が正しくありません') } else { replaceSetNote('', '見つかりません') }
}

function replaceResultsClick(e) {
  const tr = e.target.closest ? e.target.closest('tr[data-pos]') : null
  if (!tr) { return }
  // The table may be older than the text or the inputs: never act on a
  // stale offset, build the table again instead.
  if (!replaceListIsCurrent()) {
    replaceRun(replaceListLive)
    return
  }
  const pos = parseInt(tr.getAttribute('data-pos'), 10)
  const len = parseInt(tr.getAttribute('data-len'), 10)
  if (isNaN(pos) || isNaN(len)) { return }
  if (e.target.closest('button.replace_row_btn')) {
    replaceRow(pos, len)
  } else {
    edit_txt.focus()
    edit_txt.setSelectionRange(pos, pos + len)
    scrollEditorToPos(pos)
  }
}

// Replace only the clicked row's match.
function replaceRow(pos, len) {
  const cur = replaceInputs()
  const r = replaceAtText(edit_txt.value, cur.key, cur.val, cur.re, pos, len)
  if (r.error || r.count === 0) {
    replaceRun(replaceListLive)
    return
  }
  replaceCommit(r.text, r.pos, r.end)
}

// Replace the next match from the caret (wraps around to the top).
function replace1() {
  const cur = replaceInputs()
  if (cur.key === '') { return }
  const r = replaceNextText(edit_txt.value, cur.key, cur.val, cur.re, edit_txt.selectionStart || 0)
  if (r.error || r.count === 0) {
    replaceFail(r)
    return
  }
  // caret after the replacement, so the next press continues from there
  replaceCommit(r.text, r.end, r.end)
}

function replaceAll() {
  const cur = replaceInputs()
  if (cur.key === '') { return }
  const caret = edit_txt.selectionStart || 0
  const r = replaceAllText(edit_txt.value, cur.key, cur.val, cur.re)
  if (r.error || r.count === 0) {
    replaceFail(r)
    return
  }
  replaceCommit(r.text, Math.min(caret, r.text.length), Math.min(caret, r.text.length))
  replaceSetNote(replaceListState ? qs('#replace_count').textContent : '', r.count + ' 件を置換しました')
}

function replaceUndo() {
  if (replaceUndoBuffer === '') { return }
  const text = edit_txt.value
  aiWriteEditor(replaceUndoBuffer, 'replace_undo')
  replaceUndoBuffer = text
  if (replaceListState) { replaceRun(replaceListLive) }
}

function initReplacePane() {
  const key = qs('#replace_key')
  const val = qs('#replace_val')
  const regexp = qs('#replace_regexp')
  if (!key || !val) { return }
  // Do not search while an IME composition is in progress: the typed
  // reading is not the keyword yet. The search runs on commit.
  ;[key, val].forEach((el) => {
    el.addEventListener('input', (e) => {
      if (e.isComposing || e.inputType === 'insertCompositionText') {
        replaceComposing = true
        return
      }
      replaceComposing = false
      replaceLiveLater()
    })
    el.addEventListener('compositionstart', () => { replaceComposing = true })
    el.addEventListener('compositionend', () => {
      replaceComposing = false
      replaceLiveLater()
    })
    el.addEventListener('blur', () => { replaceComposing = false })
  })
  if (regexp) { regexp.addEventListener('change', replaceLiveLater) }
  const table = qs('#replace_results')
  if (table) {
    table.addEventListener('click', replaceResultsClick)
    table.addEventListener('keydown', (e) => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.tagName === 'TR') {
        e.preventDefault()
        replaceResultsClick(e)
      }
    })
  }
}

// Sync tags from visible input to hidden input
function syncTagsToHidden() {
  const tagsVisible = document.getElementById('tags_visible')
  const tagsHidden = document.getElementById('tags')
  if (tagsVisible && tagsHidden) {
    tagsHidden.value = tagsVisible.value
  }
}
