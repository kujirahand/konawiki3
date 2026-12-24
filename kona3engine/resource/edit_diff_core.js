// DOM-independent line diff of the editor conflict view (issue #428 R8).
// Pure function that never touches the DOM. Loaded before edit.js;
// also required from the Node tests.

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

if (typeof module !== 'undefined' && module.exports) {
  module.exports = { computeLineDiff: computeLineDiff }
}
