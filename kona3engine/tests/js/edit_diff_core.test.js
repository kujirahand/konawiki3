'use strict';

// These vectors are shared with tests/edit_diff_core.test.php (kona3_make_diff)
// so that the PHP and JS diff implementations follow one spec (#428 R8).

const assert = require('assert');
const { computeLineDiff } = require('../../resource/edit_diff_core.js');

const row = (type, text) => ({ type, text });

// identical
assert.deepStrictEqual(computeLineDiff('a\nb', 'a\nb'), [row('same', 'a'), row('same', 'b')]);

// replaced in the middle: on a tie, mine comes first
assert.deepStrictEqual(computeLineDiff('a\nx\nc', 'a\ny\nc'), [
  row('same', 'a'), row('mine', 'x'), row('server', 'y'), row('same', 'c')
]);

// insertion (server has an extra line)
assert.deepStrictEqual(computeLineDiff('a\nc', 'a\nb\nc'), [
  row('same', 'a'), row('server', 'b'), row('same', 'c')
]);

// deletion (mine has an extra line)
assert.deepStrictEqual(computeLineDiff('a\nb\nc', 'a\nc'), [
  row('same', 'a'), row('mine', 'b'), row('same', 'c')
]);

// CRLF is normalized to LF before comparing
assert.deepStrictEqual(computeLineDiff('a\r\nb', 'a\nb'), [row('same', 'a'), row('same', 'b')]);
assert.deepStrictEqual(computeLineDiff('a\nb', 'a\r\nb'), [row('same', 'a'), row('same', 'b')]);

// too large for the DP table: (1001 + 1) * (1001 + 1) > 1000000
{
  const big = new Array(1001).fill('x').join('\n');
  assert.strictEqual(computeLineDiff(big, big), null);
}

console.log('edit_diff_core.test.js: ok');
