'use strict';

const assert = require('assert');
const { matchesShortcut, normalizeShortcutKey } = require('../../resource/edit_shortcut_core.js');

function ev(key, mods) {
  return Object.assign({ key: key, ctrlKey: false, metaKey: false, altKey: false, shiftKey: false }, mods || {});
}

// normalizeShortcutKey
assert.strictEqual(normalizeShortcutKey('A'), 'a');
assert.strictEqual(normalizeShortcutKey(' '), 'space');
assert.strictEqual(normalizeShortcutKey('Esc'), 'escape');
assert.strictEqual(normalizeShortcutKey(''), '');
assert.strictEqual(normalizeShortcutKey('F5'), 'f5');

// empty shortcut
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), ''), false);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), null), false);

// ctrl+s: meta is accepted too, but not both
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 'ctrl+s'), true);
assert.strictEqual(matchesShortcut(ev('s'), 'ctrl+s'), false);
assert.strictEqual(matchesShortcut(ev('s', { metaKey: true }), 'ctrl+s'), true);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true, metaKey: true }), 'ctrl+s'), false);

// cmd+s: meta only
assert.strictEqual(matchesShortcut(ev('s', { metaKey: true }), 'cmd+s'), true);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 'cmd+s'), false);

// no modifier wanted: any ctrl/meta rejects
assert.strictEqual(matchesShortcut(ev('s'), 's'), true);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 's'), false);

// shift
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 'ctrl+shift+s'), false);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true, shiftKey: true }), 'ctrl+shift+s'), true);

// alt
assert.strictEqual(matchesShortcut(ev('x'), 'alt+x'), false);
assert.strictEqual(matchesShortcut(ev('x', { altKey: true }), 'alt+x'), true);

// combined
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true, altKey: true }), 'ctrl+alt+s'), true);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 'ctrl+alt+s'), false);

// key name normalization
assert.strictEqual(matchesShortcut(ev(' ', { ctrlKey: true }), 'Ctrl+Space'), true);
assert.strictEqual(matchesShortcut(ev('Escape'), 'esc'), true);

// invalid specifications
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true, altKey: true }), 'ctrl+alt'), false);
assert.strictEqual(matchesShortcut(ev('a'), 'a+b'), false);
assert.strictEqual(matchesShortcut(ev('s', { ctrlKey: true }), 'ctrl+cmd+s'), false);
assert.strictEqual(matchesShortcut(ev('s', { metaKey: true }), 'ctrl+cmd+s'), false);

// case: both sides are lower-cased; shiftKey is compared strictly, independent of key case
assert.strictEqual(matchesShortcut(ev('S', { ctrlKey: true }), 'CTRL+S'), true);
assert.strictEqual(matchesShortcut(ev('S', { ctrlKey: true, shiftKey: true }), 'CTRL+S'), false);
assert.strictEqual(matchesShortcut(ev('S', { ctrlKey: true, shiftKey: true }), 'CTRL+SHIFT+S'), true);

console.log('edit_shortcut_core: ok');
