// show_section.js: section-by-section editing on the page view (issue #239)
// This script is loaded in <head>, so initialization waits for DOMContentLoaded.
(function () {
  'use strict'

  function init() {
    const main = document.getElementById('kona3_main')
    const toggle = document.querySelector('.kona3-section-menu-toggle')
    const menuList = document.querySelector('.kona3-section-menu-list')
    const menuItem = document.querySelector('.kona3-section-menu-item')
    const editForm = document.querySelector('.login_bar1 form')
    if (!main || !toggle || !menuList || !menuItem || !editForm) { return }

    let active = false
    let starting = false
    let editorOpen = false
    let notice = null
    let allSections = []
    let pageHash = ''

    // ---- dropdown ----
    function closeMenu() {
      menuList.style.display = 'none'
      toggle.setAttribute('aria-expanded', 'false')
    }
    toggle.addEventListener('click', function (e) {
      e.preventDefault()
      e.stopPropagation()
      const open = menuList.style.display !== 'none'
      menuList.style.display = open ? 'none' : 'block'
      toggle.setAttribute('aria-expanded', open ? 'false' : 'true')
    })
    document.addEventListener('click', function (e) {
      if (!menuList.contains(e.target) && e.target !== toggle) { closeMenu() }
    })

    menuItem.addEventListener('click', function (e) {
      e.preventDefault()
      closeMenu()
      if (active) {
        persistSet(false)
        location.reload()
        return
      }
      persistSet(true)
      startMode()
    })

    // ---- helpers ----
    const attrNames = {
      save: 'data-save-label', cancel: 'data-cancel-label',
      section: 'data-section-label', off: 'data-off-label'
    }
    const defaultLabels = { save: 'Save', cancel: 'Cancel', section: 'Section Edit', off: 'Section Edit Off' }
    function menuSpanLabel(kind) {
      const menu = document.querySelector('.kona3-section-menu')
      const v = menu ? menu.getAttribute(attrNames[kind]) : ''
      return v || defaultLabels[kind]
    }

    // keep the mode on across reloads (per page, per tab)
    const storageKey = 'kona3-secedit:' + (editForm.action || '')
    function persistGet() {
      try {
        return sessionStorage.getItem(storageKey) === '1'
      } catch (e) {
        return false
      }
    }
    function persistSet(on) {
      try {
        if (on) {
          sessionStorage.setItem(storageKey, '1')
        } else {
          sessionStorage.removeItem(storageKey)
        }
      } catch (e) { /* storage unavailable: the mode just ends on reload */ }
    }

    function getToken() {
      const el = editForm.querySelector('input[name="edit_token"]')
      return el ? el.value : ''
    }

    function showNotice(msg) {
      if (!notice) {
        notice = document.createElement('div')
        notice.className = 'kona3-secedit-notice'
        const bar = main.querySelector('.kona3_login_bar')
        if (bar && bar.parentNode) {
          bar.parentNode.insertBefore(notice, bar.nextSibling)
        } else {
          main.insertBefore(notice, main.firstChild)
        }
      }
      notice.textContent = msg
    }

    function mainHeadings() {
      const list = []
      main.querySelectorAll('h1, h2, h3, h4, h5, h6').forEach(function (h) {
        if (!h.closest('.kona3-secedit-box') && !h.closest('.allpage_header, .allpage_footer')) { list.push(h) }
      })
      return list
    }

    function postForm(params) {
      return fetch(editForm.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: params.toString()
      }).then(function (r) { return r.json() })
    }

    // ---- start mode ----
    function startMode() {
      if (active || starting) { return }
      starting = true
      const url = editForm.action + (editForm.action.indexOf('?') >= 0 ? '&' : '?') +
        'i_mode=ajax&q=section_list&edit_token=' + encodeURIComponent(getToken())
      fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json() })
        .then(function (msg) {
          starting = false
          if (!msg || msg.result !== 'ok') {
            persistSet(false)
            showNotice((msg && msg.message) || 'Could not start the section edit.')
            return
          }
          const secs = msg.sections.filter(function (s) { return s.level > 0 })
          const heads = mainHeadings()
          // Pair each heading with a section by its parser anchor id, in document
          // order. Headings that did not come from this page's source (plugins,
          // #page includes, the skin) are skipped, and so are sections whose
          // heading was not rendered.
          const pairs = []
          let si = 0
          heads.forEach(function (h) {
            const a = h.querySelector('a.anchor_super')
            if (!a) { return }
            const id = a.getAttribute('id') || a.getAttribute('name') || ''
            for (let j = si; j < secs.length; j++) {
              if ('h' + secs[j].anchor === id) {
                pairs.push([h, secs[j]])
                si = j + 1
                break
              }
            }
          })
          if (secs.length > 0 && pairs.length === 0) {
            persistSet(false)
            showNotice('Section edit is not available for this page (the headings could not be matched).')
            return
          }
          const pre = msg.sections.filter(function (s) { return s.level === 0 && s.text !== '' })[0]
          allSections = msg.sections
          pageHash = msg.page_hash || ''
          active = true
          addModebar()
          if (pre) { addPreambleButton(pre) }
          pairs.forEach(function (p) { addButton(p[0], p[1], false) })
        })
        .catch(function () {
          starting = false
          persistSet(false)
          showNotice('Could not start the section edit.')
        })
    }

    function addModebar() {
      const bar = document.createElement('div')
      bar.className = 'kona3-secedit-modebar'
      const label = document.createElement('span')
      label.className = 'kona3-secedit-modelabel'
      label.textContent = menuSpanLabel('section')
      const off = document.createElement('button')
      off.type = 'button'
      off.className = 'pure-button kona3-secedit-off'
      off.textContent = menuSpanLabel('off')
      off.addEventListener('click', function () {
        persistSet(false)
        location.reload()
      })
      bar.appendChild(label)
      bar.appendChild(off)
      const login = main.querySelector('.kona3_login_bar')
      if (login && login.parentNode === main) {
        main.insertBefore(bar, login.nextSibling)
      } else {
        main.insertBefore(bar, main.firstChild)
      }
    }

    function makeButton(onclick) {
      const b = document.createElement('button')
      b.type = 'button'
      b.className = 'pure-button kona3-secedit-btn'
      b.textContent = '...'
      b.addEventListener('click', onclick)
      return b
    }

    function addButton(head, sec) {
      head.appendChild(makeButton(function () { openEditor(sec, false) }))
    }

    function addPreambleButton(sec) {
      const bar = document.createElement('div')
      bar.className = 'kona3-secedit-toolbar'
      bar.appendChild(makeButton(function () { openEditor(sec, true) }))
      const modebar = main.querySelector('.kona3-secedit-modebar')
      const login = main.querySelector('.kona3_login_bar')
      if (modebar && modebar.parentNode === main) {
        main.insertBefore(bar, modebar.nextSibling)
      } else if (login && login.parentNode === main) {
        main.insertBefore(bar, login.nextSibling)
      } else {
        main.insertBefore(bar, main.firstChild)
      }
    }

    // ---- editor ----
    function openEditor(sec, isPre) {
      if (editorOpen) { return }
      editorOpen = true

      const backdrop = document.createElement('div')
      backdrop.className = 'kona3-secedit-backdrop'
      const box = document.createElement('div')
      box.className = 'kona3-secedit-box'

      const head = document.createElement('div')
      head.className = 'kona3-secedit-head'
      const title = document.createElement('span')
      title.className = 'kona3-secedit-title'
      title.textContent = (!isPre && sec.title) ? sec.title : 'Section edit'
      const cancelBtn = document.createElement('button')
      cancelBtn.type = 'button'
      cancelBtn.className = 'pure-button kona3-secedit-cancel'
      cancelBtn.textContent = menuSpanLabel('cancel')
      cancelBtn.addEventListener('click', closeEditor)
      const save = document.createElement('button')
      save.type = 'button'
      save.className = 'pure-button pure-button-primary'
      save.textContent = menuSpanLabel('save')
      head.appendChild(title)
      head.appendChild(cancelBtn)
      head.appendChild(save)

      const ta = document.createElement('textarea')
      ta.className = 'kona3-secedit-textarea'
      ta.value = sec.text
      const msgEl = document.createElement('div')
      msgEl.className = 'kona3-secedit-msg'
      box.appendChild(head)
      box.appendChild(ta)
      box.appendChild(msgEl)
      backdrop.appendChild(box)

      const prevOverflow = document.body.style.overflow
      document.body.style.overflow = 'hidden'
      document.body.appendChild(backdrop)
      ta.focus()

      function onKey(e) {
        if (e.key === 'Escape') { closeEditor() }
      }
      function closeEditor() {
        document.removeEventListener('keydown', onKey)
        backdrop.remove()
        document.body.style.overflow = prevOverflow
        editorOpen = false
      }
      document.addEventListener('keydown', onKey)
      backdrop.addEventListener('click', function (e) {
        if (e.target === backdrop) { closeEditor() }
      })

      save.addEventListener('click', function () {
        save.disabled = true
        msgEl.textContent = ''
        const params = new URLSearchParams()
        params.append('i_mode', 'ajax')
        params.append('q', 'section_save')
        params.append('edit_token', getToken())
        params.append('page_hash', pageHash)
        params.append('section_id', String(sec.id))
        params.append('section_hash', sec.hash)
        const pos = allSections.findIndex(function (s) { return s.id === sec.id })
        params.append('section_prev_hash', pos > 0 ? allSections[pos - 1].hash : '')
        params.append('section_next_hash', pos >= 0 && pos < allSections.length - 1 ? allSections[pos + 1].hash : '')
        params.append('edit_txt', ta.value)
        postForm(params)
          .then(function (res) {
            if (res && res.result === 'ok') {
              persistSet(true)
              location.reload()
              return
            }
            msgEl.textContent = (res && res.message) || 'Failed to save.'
            save.disabled = false
          })
          .catch(function () {
            msgEl.textContent = 'Failed to save.'
            save.disabled = false
          })
      })
    }

    // restore the mode after a reload (e.g. after saving a section)
    if (persistGet()) { startMode() }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
})()
