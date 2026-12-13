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

    const HEADING_RE = /^H[1-6]$/
    let active = false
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
        location.reload()
        return
      }
      startMode()
    })

    // ---- helpers ----
    function menuSpanLabel(kind) {
      const menu = document.querySelector('.kona3-section-menu')
      const v = menu ? menu.getAttribute(kind === 'save' ? 'data-save-label' : 'data-cancel-label') : ''
      return v || (kind === 'save' ? 'Save' : 'Cancel')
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

    // nodes before the first heading (the preamble), which may share a wrapper with it
    function preambleNodes() {
      const first = mainHeadings()[0]
      const nodes = []
      if (first) {
        const parent = first.parentNode
        for (let n = parent.firstChild; n && n !== first; n = n.nextSibling) {
          nodes.push(n)
        }
        return nodes
      }
      const contents = main.querySelector('.contents')
      if (!contents) { return nodes }
      contents.childNodes.forEach(function (n) { nodes.push(n) })
      return nodes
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
      const url = editForm.action + (editForm.action.indexOf('?') >= 0 ? '&' : '?') +
        'i_mode=ajax&q=section_list&edit_token=' + encodeURIComponent(getToken())
      fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json() })
        .then(function (msg) {
          if (!msg || msg.result !== 'ok') {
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
            showNotice('Section edit is not available for this page (the headings could not be matched).')
            return
          }
          const pre = msg.sections.filter(function (s) { return s.level === 0 && s.text !== '' })[0]
          allSections = msg.sections
          pageHash = msg.page_hash || ''
          active = true
          if (pre) { addPreambleButton(pre) }
          pairs.forEach(function (p) { addButton(p[0], p[1], false) })
        })
        .catch(function () { showNotice('Could not start the section edit.') })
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
      head.appendChild(makeButton(function () { openEditor(head, sec, false) }))
    }

    function addPreambleButton(sec) {
      const bar = document.createElement('div')
      bar.className = 'kona3-secedit-toolbar'
      bar.appendChild(makeButton(function () { openEditor(bar, sec, true) }))
      const login = main.querySelector('.kona3_login_bar')
      if (login && login.parentNode === main) {
        main.insertBefore(bar, login.nextSibling)
      } else {
        main.insertBefore(bar, main.firstChild)
      }
    }

    // ---- editor ----
    function openEditor(anchor, sec, isPre) {
      // elements belonging to the section
      let hidden = []
      if (isPre) {
        hidden = preambleNodes()
      } else {
        let n = anchor.nextSibling
        while (n && !(n.nodeType === 1 && HEADING_RE.test(n.tagName))) {
          hidden.push(n)
          n = n.nextSibling
        }
      }
      const box = document.createElement('div')
      box.className = 'kona3-secedit-box'
      const ta = document.createElement('textarea')
      ta.className = 'kona3-secedit-textarea'
      ta.value = sec.text
      const msgEl = document.createElement('div')
      msgEl.className = 'kona3-secedit-msg'
      const save = document.createElement('button')
      save.type = 'button'
      save.className = 'pure-button pure-button-primary'
      save.textContent = menuSpanLabel('save')
      const cancel = document.createElement('button')
      cancel.type = 'button'
      cancel.className = 'pure-button'
      cancel.textContent = menuSpanLabel('cancel')
      box.appendChild(ta)
      box.appendChild(save)
      box.appendChild(document.createTextNode(' '))
      box.appendChild(cancel)
      box.appendChild(msgEl)

      const saved = hidden.map(function (n) {
        let old = null
        if (n.nodeType === 1) {
          old = n.style.display
          n.style.display = 'none'
        } else if (n.nodeType === 3) {
          old = n.textContent
          n.textContent = ''
        }
        return [n, old]
      })
      anchor.parentNode.insertBefore(box, anchor.nextSibling)
      // keep the section's "..." button from opening a second editor
      const btn = anchor.querySelector ? anchor.querySelector('.kona3-secedit-btn') : null
      if (btn) { btn.disabled = true }
      ta.focus()

      cancel.addEventListener('click', function () {
        box.remove()
        saved.forEach(function (p) {
          if (p[0].nodeType === 1) {
            p[0].style.display = p[1]
          } else if (p[0].nodeType === 3) {
            p[0].textContent = p[1]
          }
        })
        if (btn) { btn.disabled = false }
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
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init)
  } else {
    init()
  }
})()
