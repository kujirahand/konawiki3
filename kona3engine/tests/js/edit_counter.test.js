// Behaviour test for countText() in edit.js (issue #410): the admin
// setting editor_show_counter hides the character counter.
// Run: node kona3engine/tests/js/edit_counter.test.js
// (no 'use strict': eval() below must leak the function into scope,
// like the other tests in this folder)
const assert = require('assert')
const fs = require('fs')
const path = require('path')

const src = fs.readFileSync(path.join(__dirname, '..', '..', 'resource', 'edit.js'), 'utf8')

function extractFn(name) {
  // countText() contains braces inside string literals and a regex
  // (/^[\{`:]+.../), so naive brace counting fails; cut at the next
  // top-level function instead.
  const start = src.indexOf('function ' + name + '(')
  assert(start >= 0, name + ' not found')
  const next = src.indexOf('\nfunction ', start + 10)
  assert(next > start, 'end of ' + name + ' not found')
  return src.slice(start, next)
}

// --- fake DOM pieces countText() touches ---
const counterEl = {
  htmlValue: 'unset',
  html(v) { if (v === undefined) return this.htmlValue; this.htmlValue = v; return this },
}
const editTxtEl = { value: 'hello' }
let flagEl = { value: '1' }

global.qq = (sel) => {
  if (sel === '#edit_txt') return { val: () => editTxtEl.value }
  if (sel === '#edit_counter') return counterEl
  throw new Error('unexpected qq selector: ' + sel)
}
global.qs = (sel) => {
  if (sel === '#editor_show_counter') return flagEl
  throw new Error('unexpected qs selector: ' + sel)
}

eval(extractFn('countText'))

// flag '1': the counter is filled with the total
counterEl.htmlValue = 'unset'
countText()
assert(counterEl.htmlValue.includes('total(5)'), "flag '1' shows the count: " + counterEl.htmlValue)

// flag '0': the counter is cleared and stays empty
flagEl = { value: '0' }
counterEl.htmlValue = 'total(5) '
countText()
assert.strictEqual(counterEl.htmlValue, '', "flag '0' hides the count")

// flag element missing (older cached template): counts as before
flagEl = null
counterEl.htmlValue = 'unset'
countText()
assert(counterEl.htmlValue.includes('total(5)'), 'missing flag still shows the count')

console.log('edit_counter.test.js: ALL OK')
