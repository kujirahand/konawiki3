// DOM-independent helpers of the page list on the EPUB export screen (#459).
// Loaded before epub_pages.js; also required from the Node tests.

// Non-empty lines without surrounding spaces
function epubSplitLines(text) {
  return text.split(/\r\n|\r|\n/).map((s) => s.trim()).filter((s) => s !== '')
}

// "^ch1" or "/^ch1/i" => RegExp. Throws SyntaxError when invalid, null when empty
function epubParseRegex(src) {
  src = src.trim()
  if (src === '') { return null }
  const m = src.match(/^\/(.+)\/(i?)$/)
  return m ? new RegExp(m[1], 'u' + m[2]) : new RegExp(src, 'u')
}

// Remove the matching lines (keep = false), or keep only them (keep = true)
function epubFilterLines(text, re, keep) {
  const lines = epubSplitLines(text)
  const rest = lines.filter((s) => re.test(s) === keep)
  return { text: rest.join('\n'), removed: lines.length - rest.length }
}

// Move the lines touched by the selection one line up (dir = -1) or down (dir = 1)
function epubMoveLines(text, start, end, dir) {
  const lines = text.split('\n')
  const lineAt = (pos) => text.slice(0, pos).split('\n').length - 1
  const first = lineAt(start)
  let last = lineAt(end)
  // a selection ending at the head of a line does not include that line
  if (last > first && text[end - 1] === '\n') { last-- }
  if (dir < 0 ? first === 0 : last === lines.length - 1) {
    return { text: text, start: start, end: end }
  }
  const block = lines.splice(first, last - first + 1)
  lines.splice(first + dir, 0, ...block)
  const head = lines.slice(0, first + dir).join('\n').length + (first + dir > 0 ? 1 : 0)
  return { text: lines.join('\n'), start: head, end: head + block.join('\n').length }
}

if (typeof module !== 'undefined' && module.exports) {
  module.exports = {
    epubSplitLines: epubSplitLines,
    epubParseRegex: epubParseRegex,
    epubFilterLines: epubFilterLines,
    epubMoveLines: epubMoveLines
  }
}
