'use strict';

const assert = require('assert');
const { epubSplitLines, epubParseRegex, epubFilterLines, epubMoveLines } = require('../../resource/epub_pages_core.js');

const text = 'ch1/1-hoge\nch1/2-fuga\nch2/1-hoge\nmemo/A';

assert.deepStrictEqual(epubSplitLines(' a \r\n\r\nb\n'), ['a', 'b']);

// regex
assert.strictEqual(epubParseRegex('  '), null);
assert.strictEqual(epubParseRegex('/CH1/i').test('ch1/x'), true);
assert.strictEqual(epubParseRegex('^ch1/').test('ch1/x'), true);
assert.strictEqual(epubParseRegex('^日.$').test('日本'), true);
assert.throws(() => epubParseRegex('('), SyntaxError);

// filter
assert.deepStrictEqual(epubFilterLines(text, epubParseRegex('^memo/'), false),
  { text: 'ch1/1-hoge\nch1/2-fuga\nch2/1-hoge', removed: 1 });
assert.deepStrictEqual(epubFilterLines(text, epubParseRegex('hoge$'), true),
  { text: 'ch1/1-hoge\nch2/1-hoge', removed: 2 });
assert.deepStrictEqual(epubFilterLines(text, epubParseRegex('none'), false), { text: text, removed: 0 });

// move: the cursor line
let r = epubMoveLines('a\nbb\nc', 3, 3, -1);
assert.deepStrictEqual(r, { text: 'bb\na\nc', start: 0, end: 2 });
r = epubMoveLines(r.text, r.start, r.end, 1);
assert.deepStrictEqual(r, { text: 'a\nbb\nc', start: 2, end: 4 });
// several lines, moved repeatedly
r = epubMoveLines('a\nb\nc\nd', 2, 5, 1);
assert.deepStrictEqual(r, { text: 'a\nd\nb\nc', start: 4, end: 7 });
// selection ending at the head of the next line
assert.strictEqual(epubMoveLines('a\nb\nc', 2, 4, -1).text, 'b\na\nc');
// both ends stay
assert.strictEqual(epubMoveLines('a\nb', 0, 0, -1).text, 'a\nb');
assert.strictEqual(epubMoveLines('a\nb', 2, 3, 1).text, 'a\nb');

console.log('epub_pages_core: ok');
