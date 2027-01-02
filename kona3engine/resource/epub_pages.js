// Page list on the EPUB export screen: reorder, filter by regex, expand wildcards (#459)
window.addEventListener('DOMContentLoaded', () => {
  const byId = (id) => document.getElementById(id)
  const area = byId('epub_pages')
  if (!area) { return }
  const form = area.form
  const filter = byId('epub_filter')
  const undoBtn = byId('epub_undo')
  const history = []
  let seq = 0

  const updateCount = () => { byId('epub_page_count').textContent = epubSplitLines(area.value).length }
  const showErrors = (list) => {
    const box = byId('epub_page_errors')
    box.textContent = ''
    list.forEach((text) => {
      const div = document.createElement('div')
      div.textContent = text
      box.appendChild(div)
    })
  }
  const showInfo = (text) => { byId('epub_page_info').textContent = text }
  // Setting textarea.value clears the browser's own undo, so keep the old values here
  const setText = (text) => {
    if (text !== area.value) {
      history.push(area.value)
      area.value = text
    }
    undoBtn.disabled = history.length === 0
    updateCount()
  }

  const applyFilter = (keep) => {
    showErrors([])
    showInfo('')
    let re = null
    try {
      re = epubParseRegex(filter.value)
    } catch (e) {
      showErrors([filter.dataset.invalid + ': ' + filter.value])
      return
    }
    if (!re) { filter.focus(); return }
    const r = epubFilterLines(area.value, re, keep)
    setText(r.text)
    showInfo(filter.dataset.removed + ': ' + r.removed)
  }

  const move = (dir) => {
    const r = epubMoveLines(area.value, area.selectionStart, area.selectionEnd, dir)
    setText(r.text)
    area.focus()
    area.setSelectionRange(r.start, r.end)
  }

  // Replace the list with the result of expanding `patterns` on the server
  const expand = (patterns) => {
    const no = ++seq
    const before = area.value
    const data = new FormData()
    data.append('mode', 'pages')
    data.append('edit_token', form.elements['edit_token'].value)
    data.append('pages', patterns)
    showErrors([])
    showInfo('')
    fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' })
      .then((res) => res.json())
      .then((r) => {
        // drop old replies, and never overwrite what was typed while waiting
        if (no !== seq || area.value !== before) { return }
        showErrors(r.errors)
        if (r.errors.length === 0) { setText(r.pages.join('\n')) }
      })
      .catch((e) => { if (no === seq) { showErrors([String(e)]) } })
  }

  byId('epub_filter_remove').addEventListener('click', () => applyFilter(false))
  byId('epub_filter_keep').addEventListener('click', () => applyFilter(true))
  byId('epub_up').addEventListener('click', () => move(-1))
  byId('epub_down').addEventListener('click', () => move(1))
  byId('epub_expand').addEventListener('click', () => expand(area.value))
  byId('epub_reset').addEventListener('click', () => expand('*'))
  undoBtn.addEventListener('click', () => {
    if (history.length > 0) { area.value = history.pop() }
    undoBtn.disabled = history.length === 0
    showErrors([])
    showInfo('')
    updateCount()
  })
  // Enter in the filter field must not submit the form
  filter.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.isComposing) { e.preventDefault() }
  })
  area.addEventListener('input', updateCount)
  updateCount()
})
