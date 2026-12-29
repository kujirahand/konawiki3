// Tests for show_section.js (issue #239 follow-up): the script is loaded in
// <head>, so it must wait for DOMContentLoaded before touching the DOM.
// Uses a minimal fake DOM. Run with plain Node.js, no dependencies.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
Object.assign(global, require('../../resource/edit_search_core.js'));
global.window = { kona3EditorMetrics: { caretTop: () => 240 } };

class FakeElement {
    constructor(tag) {
        this.tagName = String(tag).toUpperCase();
        this.style = {};
        this.className = '';
        this.textContent = '';
        this.value = '';
        this.selectionStart = this.selectionEnd = 0;
        this.clientHeight = 90;
        this.parentNode = null;
        this.children = [];
        this._listeners = {};
        this._attrs = {};
    }
    addEventListener(type, fn) {
        (this._listeners[type] = this._listeners[type] || []).push(fn);
    }
    setAttribute(k, v) { this._attrs[k] = String(v); }
    getAttribute(k) { return this._attrs[k]; }
    querySelector() { return null; }
    querySelectorAll() { return []; }
    closest() { return null; }
    contains(el) { return el === this; }
    get firstChild() { return this.children[0] || null; }
    get nextSibling() {
        const p = this.parentNode;
        if (!p) { return null; }
        return p.children[p.children.indexOf(this) + 1] || null;
    }
    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        return child;
    }
    // inserts before `ref`; a null ref appends (like the DOM)
    insertBefore(child, ref) {
        if (!ref) { return this.appendChild(child); }
        child.parentNode = this;
        this.children.splice(this.children.indexOf(ref), 0, child);
        return child;
    }
    remove() {
        const p = this.parentNode;
        if (!p) { return; }
        p.children = p.children.filter((c) => c !== this);
        this.parentNode = null;
    }
    focus() { document.activeElement = this; }
    select() { this.setSelectionRange(0, this.value.length); }
    setSelectionRange(start, end) {
        this.selectionStart = start;
        this.selectionEnd = end;
    }
    removeEventListener(type, fn) {
        this._listeners[type] = (this._listeners[type] || []).filter((f) => f !== fn);
    }
}

function fire(el, type, details) {
    const ev = {
        target: el,
        preventDefault() { this.defaultPrevented = true; },
        stopPropagation() {},
        ...details,
    };
    (el._listeners[type] || []).forEach((fn) => fn(ev));
    return ev;
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// a heading whose parser anchor (<a class="anchor_super" id="h...">) is `anchorId`
function makeHeading(anchorId) {
    const h = new FakeElement('h2');
    const a = new FakeElement('a');
    a.setAttribute('id', anchorId);
    h.querySelector = (sel) => (sel === 'a.anchor_super' ? a : null);
    return h;
}

function hasEditButton(el) {
    return el.children.some((c) => String(c.className).includes('kona3-secedit-btn'));
}

// ---- fake environment ----
// `sections`: what the section_list request returns, `headings`: DOM headings of main
// `storage`: pass the same object again to simulate a reload in the same tab
function makeStorage() {
    const data = {};
    return {
        data,
        getItem(k) { return Object.prototype.hasOwnProperty.call(data, k) ? data[k] : null; },
        setItem(k, v) { data[k] = String(v); },
        removeItem(k) { delete data[k]; },
    };
}

function makeEnv(sections, headings, storage) {
    const env = {
        storage: storage || makeStorage(),
        domReady: false,
        fetchCalls: [],
        fetchBodies: [],
        // optional: (url, opts) => response JSON; default is the section_list response
        fetchHandler: null,
        reloadCount: 0,
    };
    const table = {};
    env.main = new FakeElement('div');
    env.toggle = new FakeElement('button');
    env.toggle.textContent = 'Section Edit';
    env.editForm = new FakeElement('form');
    env.editForm.action = 'index.php?FrontPage';
    if (headings) {
        env.main.querySelectorAll = () => headings;
    }
    table['.kona3-section-toggle'] = env.toggle;
    table['.login_bar1 form'] = env.editForm;

    const doc = new FakeElement('document');
    doc.readyState = 'loading';
    doc.getElementById = (id) => (env.domReady && id === 'kona3_main' ? env.main : null);
    doc.querySelector = (sel) => (env.domReady && table[sel] ? table[sel] : null);
    doc.querySelectorAll = () => [];
    doc.createElement = (tag) => new FakeElement(tag);
    doc.createTextNode = (text) => { const n = new FakeElement('#text'); n.textContent = text; return n; };
    env.body = new FakeElement('body');
    doc.body = env.body;
    env.doc = doc;

    global.document = doc;
    global.sessionStorage = env.storage;
    global.location = { reload() { env.reloadCount++; } };
    global.fetch = (url, opts) => {
        env.fetchCalls.push(String(url));
        env.fetchBodies.push(opts && opts.body ? String(opts.body) : '');
        const res = env.fetchHandler
            ? env.fetchHandler(url, opts)
            : { result: 'ok', page_hash: 'h', sections: sections };
        return Promise.resolve({ json: async () => res });
    };
    return env;
}

async function main_() {
    const src = fs.readFileSync(
        path.join(__dirname, '..', '..', 'resource', 'show_section.js'), 'utf8');

    // ---- scenarios 1-4: initialization and direct mode toggle ----
    {
        const env = makeEnv([], null);
        const { doc, toggle } = env;

        // 1. loading state, DOM elements absent: no exception, listener registered
        assert.doesNotThrow(() => (0, eval)(src), 'load while readyState=loading must not throw');
        assert.equal((doc._listeners.DOMContentLoaded || []).length, 1, 'DOMContentLoaded listener is registered');
        assert.equal((toggle._listeners.click || []).length, 0, 'no click listener before DOMContentLoaded');

        // 2. DOM is built, DOMContentLoaded fires: initialized
        env.domReady = true;
        doc.readyState = 'interactive';
        fire(doc, 'DOMContentLoaded');
        assert.equal((toggle._listeners.click || []).length, 1, 'toggle gets a click listener after DOMContentLoaded');
        // 3. one click starts the section mode via fetch
        fire(toggle, 'click');
        await sleep(20);
        assert.equal(env.fetchCalls.length, 1, 'fetch is called once');
        assert.ok(env.fetchCalls[0].includes('q=section_list'), 'fetch URL contains q=section_list: ' + env.fetchCalls[0]);

        // 4. once active, the same button ends the mode
        assert.equal(toggle.getAttribute('aria-pressed'), 'true', 'toggle announces active mode');
        fire(toggle, 'click');
        assert.equal(env.reloadCount, 1, 'toggle reloads when the mode is already active');
    }

    // ---- scenario 5: headings are matched by anchor, extra headings are skipped ----
    {
        const sections = [
            { id: 0, level: 0, title: '', anchor: '', hash: 'p', text: 'pre\n' },
            { id: 1, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\n' },
            { id: 2, level: 1, title: 'S2', anchor: 'bbbb', hash: 'x2', text: '* S2\n' },
        ];
        const h1 = makeHeading('haaaa');
        const hExtra = makeHeading('hzzzz'); // e.g. heading of an included page
        const h2 = makeHeading('hbbbb');
        const env = makeEnv(sections, [h1, hExtra, h2]);
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        fire(env.toggle, 'click');
        await sleep(20);
        assert.equal(hasEditButton(h1), true, 'match: S1 heading gets a button');
        assert.equal(hasEditButton(h2), true, 'match: S2 heading gets a button');
        assert.equal(hasEditButton(hExtra), false, 'match: extra heading gets no button');
        assert.equal(env.main.children.some((c) => c.className === 'kona3-secedit-notice'), false, 'match: no notice');
        // active now: the next click reloads
        fire(env.toggle, 'click');
        assert.equal(env.reloadCount, 1, 'match: mode is active');
    }

    // ---- scenario 6: no heading matches: refuse with a notice ----
    {
        const sections = [
            { id: 0, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\n' },
        ];
        const hOther = makeHeading('hzzzz');
        const env = makeEnv(sections, [hOther]);
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        fire(env.toggle, 'click');
        await sleep(20);
        const notice = env.main.children.find((c) => c.className === 'kona3-secedit-notice');
        assert.ok(notice, 'mismatch: notice element is added to main');
        assert.ok(notice.textContent.includes('not available'), 'mismatch: notice says not available: ' + notice.textContent);
        assert.equal(hasEditButton(hOther), false, 'mismatch: no button is added');
        // mode did not start: the next click starts again instead of reloading
        fire(env.toggle, 'click');
        assert.equal(env.reloadCount, 0, 'mismatch: mode is not active');
    }

    // ---- scenario 7: overlay editor (open, cancel by backdrop click, save) ----
    {
        const sections = [
            { id: 1, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\nbody\n' },
        ];
        const h1 = makeHeading('haaaa');
        const env = makeEnv(sections, [h1]);
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        fire(env.toggle, 'click');
        await sleep(20);
        const btn = h1.children.find((c) => String(c.className).includes('kona3-secedit-btn'));
        assert.ok(btn, 'overlay: S1 heading has a button');

        const findBackdrop = () => env.body.children.find((c) => c.className === 'kona3-secedit-backdrop');
        const findAll = (el, pred, out) => {
            out = out || [];
            el.children.forEach((c) => { if (pred(c)) { out.push(c); } findAll(c, pred, out); });
            return out;
        };

        // open
        fire(btn, 'click');
        let backdrop = findBackdrop();
        assert.ok(backdrop, 'overlay: backdrop is appended to body');
        assert.equal(env.body.style.overflow, 'hidden', 'overlay: body scroll is locked');
        const ta = findAll(backdrop, (c) => c.tagName === 'TEXTAREA')[0];
        assert.ok(ta, 'overlay: textarea exists');
        assert.equal(ta.value, sections[0].text, 'overlay: textarea holds the section text');
        const buttons = findAll(backdrop, (c) => c.tagName === 'BUTTON');
        assert.equal(buttons.length, 4, 'overlay: cancel, save and two search buttons');
        const cancelBtns = buttons.filter((b) => b.className.includes('kona3-secedit-cancel'));
        assert.equal(cancelBtns.length, 1, 'overlay: one cancel button');
        assert.equal(cancelBtns[0].textContent, 'Cancel', 'overlay: cancel button has the cancel label');
        assert.equal(buttons.filter((b) => b.className.includes('pure-button-primary')).length, 1, 'overlay: one save button');
        assert.deepEqual(buttons[0].parentNode.children.slice(1), buttons.slice(0, 2), 'overlay: cancel is next to save');
        const search = findAll(backdrop, (c) => c.type === 'search')[0];
        const counter = findAll(backdrop, (c) => c.className === 'kona3-secedit-counter')[0];
        const status = findAll(backdrop, (c) => c.getAttribute('role') === 'status')[0];
        assert.equal(search.parentNode, counter.parentNode, 'overlay: search and count share the footer');
        assert.equal(counter.textContent, 'Character count 10', 'counter: initialized from section text');
        ta.value = '😀 Body\nbody';
        fire(ta, 'input');
        assert.equal(counter.textContent, 'Character count 11', 'counter: updates and counts an emoji as one');
        assert.ok(fire(env.doc, 'keydown', { key: 'f', ctrlKey: true }).defaultPrevented, 'search: Ctrl+F is handled');
        assert.equal(env.doc.activeElement, search, 'search: Ctrl+F focuses the search field');
        search.value = 'missing';
        fire(search, 'input');
        assert.equal(status.textContent, 'No matches', 'search: no matches message');
        search.value = 'BODY';
        fire(search, 'input');
        fire(search, 'keydown', { key: 'Enter', isComposing: true });
        assert.equal(ta.selectionEnd, 0, 'search: IME confirmation does not move the selection');
        fire(search, 'keydown', { key: 'Enter' });
        assert.deepEqual([ta.selectionStart, ta.selectionEnd], [3, 7], 'search: first case-insensitive match');
        assert.equal(status.textContent, '1 / 2', 'search: first of two matches');
        assert.equal(ta.scrollTop, 210, 'search: scrolls the match into view');
        fire(search, 'keydown', { key: 'Enter', shiftKey: true });
        assert.deepEqual([ta.selectionStart, ta.selectionEnd], [8, 12], 'search: previous wraps');
        fire(buttons[3], 'click');
        assert.deepEqual([ta.selectionStart, ta.selectionEnd], [3, 7], 'search: next wraps');
        assert.equal(ta.value, '😀 Body\nbody', 'search: leaves the section text intact');

        // a second click does not open a second editor
        fire(btn, 'click');
        assert.equal(env.body.children.filter((c) => c.className === 'kona3-secedit-backdrop').length, 1, 'overlay: no double open');

        // click inside the panel does not cancel
        fire(backdrop.children[0], 'click');
        assert.equal(findBackdrop(), backdrop, 'overlay: click inside the panel keeps it open');

        // click on the backdrop cancels, and the editor can be opened again
        fire(backdrop, 'click');
        assert.equal(findBackdrop(), undefined, 'overlay: backdrop click closes the editor');
        assert.equal(env.body.style.overflow, undefined, 'overlay: scroll lock is restored');
        assert.ok(!fire(env.doc, 'keydown', { key: 'f', ctrlKey: true }).defaultPrevented, 'search: browser shortcut restored');
        env.toggle.setAttribute('data-show-counter', '0');
        fire(btn, 'click');
        backdrop = findBackdrop();
        assert.ok(backdrop, 'overlay: opens again after cancel');
        assert.equal(findAll(backdrop, (c) => c.className === 'kona3-secedit-counter').length, 0, 'counter: respects the editor setting');

        // the cancel button cancels too
        const cancelBtn = findAll(backdrop, (c) => c.className.includes('kona3-secedit-cancel'))[0];
        assert.ok(cancelBtn, 'overlay: cancel button exists');
        fire(cancelBtn, 'click');
        assert.equal(findBackdrop(), undefined, 'overlay: cancel button closes the editor');
        fire(btn, 'click');
        backdrop = findBackdrop();
        assert.ok(backdrop, 'overlay: opens again after the cancel button');

        // save posts section_save, and reloads on success
        env.fetchHandler = () => ({ result: 'ok' });
        const before = env.fetchCalls.length;
        const save = findAll(backdrop, (c) => c.className.includes('pure-button-primary'))[0];
        fire(save, 'click');
        await sleep(20);
        assert.equal(env.fetchCalls.length, before + 1, 'save: fetch is called');
        const posted = env.fetchCalls[before] + ' ' + env.fetchBodies[before];
        assert.ok(posted.includes('q=section_save'), 'save: request contains q=section_save: ' + posted);
        assert.equal(env.reloadCount, 1, 'save: page is reloaded on success');
        assert.equal(Object.keys(env.storage.data).length, 1, 'save: the mode flag is stored');
        assert.equal(Object.values(env.storage.data)[0], '1', 'save: the mode flag is on');
    }

    // ---- scenario 8: the mode survives a reload, and the off button ends it ----
    {
        const sections = [
            { id: 1, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\nbody\n' },
        ];
        const storage = makeStorage();
        const boot = () => {
            const h = makeHeading('haaaa');
            const e = makeEnv(sections, [h], storage);
            (0, eval)(src);
            e.domReady = true;
            e.doc.readyState = 'interactive';
            fire(e.doc, 'DOMContentLoaded');
            return { e, h };
        };
        const findAll = (el, pred, out) => {
            out = out || [];
            el.children.forEach((c) => { if (pred(c)) { out.push(c); } findAll(c, pred, out); });
            return out;
        };

        // first page view: start the mode and save a section
        let { e: env, h: h1 } = boot();
        fire(env.toggle, 'click');
        await sleep(20);
        assert.equal(hasEditButton(h1), true, 'persist: mode started by the button');
        fire(h1.children.find((c) => String(c.className).includes('kona3-secedit-btn')), 'click');
        env.fetchHandler = () => ({ result: 'ok' });
        const save = findAll(env.body, (c) => String(c.className).includes('pure-button-primary'))[0];
        fire(save, 'click');
        await sleep(20);
        assert.equal(env.reloadCount, 1, 'persist: reloaded after save');

        // simulated reload: no button click, but the mode starts by itself
        ({ e: env, h: h1 } = boot());
        await sleep(20);
        assert.equal(hasEditButton(h1), true, 'persist: mode restored after reload');
        const modebar = env.main.children.find((c) => c.className === 'kona3-secedit-modebar');
        assert.ok(modebar, 'persist: mode bar is shown');
        const off = findAll(modebar, (c) => String(c.className).includes('kona3-secedit-off'))[0];
        assert.ok(off, 'persist: off button is in the mode bar');
        assert.equal(off.type, 'button', 'persist: off button is type=button');
        assert.equal(env.main.children.filter((c) => c.className === 'kona3-secedit-modebar').length, 1, 'persist: one mode bar');

        // off button clears the flag and reloads
        fire(off, 'click');
        assert.equal(Object.keys(storage.data).length, 0, 'persist: off clears the flag');
        assert.equal(env.reloadCount, 1, 'persist: off reloads');

        // simulated reload again: the mode stays off
        ({ e: env, h: h1 } = boot());
        await sleep(20);
        assert.equal(hasEditButton(h1), false, 'persist: no auto start after off');
        assert.equal(env.fetchCalls.length, 0, 'persist: no section_list fetch after off');
    }

    // ---- scenario 9: a failed auto start clears the flag (no reload loop) ----
    {
        const storage = makeStorage();
        const env = makeEnv([], null, storage);
        storage.setItem('kona3-secedit:index.php?FrontPage', '1');
        env.fetchHandler = () => ({ result: 'error', message: 'nope' });
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        await sleep(20);
        assert.equal(Object.keys(storage.data).length, 0, 'persist: failed start clears the flag');
    }

    // shared helpers for scenarios 10-13
    const boot2 = (sections, headings, storage, action) => {
        const e = makeEnv(sections, headings, storage);
        if (action) { e.editForm.action = action; }
        (0, eval)(src);
        e.domReady = true;
        e.doc.readyState = 'interactive';
        fire(e.doc, 'DOMContentLoaded');
        return e;
    };
    const countBars = (e) => e.main.children.filter((c) => c.className === 'kona3-secedit-modebar').length;
    const oneSection = [{ id: 1, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\nbody\n' }];

    // ---- scenario 10: no double start while section_list is pending ----
    {
        const storage = makeStorage();
        storage.setItem('kona3-secedit:index.php?FrontPage', '1');
        const pending = [];
        const h = makeHeading('haaaa');
        const env = makeEnv(oneSection, [h], storage);
        global.fetch = (url) => {
            env.fetchCalls.push(String(url));
            return new Promise((resolve) => pending.push(
                (res) => resolve({ json: async () => res })));
        };
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded'); // auto start: request pending
        await sleep(5);
        assert.equal(env.fetchCalls.length, 1, 'double: auto start sends one request');
        fire(env.toggle, 'click');       // user clicks while pending
        fire(env.toggle, 'click');
        await sleep(5);
        assert.equal(env.fetchCalls.length, 1, 'double: clicks while pending send no more requests');
        pending[0]({ result: 'ok', page_hash: 'h', sections: oneSection });
        await sleep(20);
        assert.equal(countBars(env), 1, 'double: one mode bar');
        assert.equal(h.children.filter((c) => String(c.className).includes('kona3-secedit-btn')).length, 1, 'double: one button per heading');
        fire(env.toggle, 'click');
        assert.equal(env.reloadCount, 1, 'double: after start the button ends the mode');
    }

    // ---- scenario 10b: a failure while pending releases the guard ----
    {
        const env = makeEnv(oneSection, [makeHeading('haaaa')]);
        let n = 0;
        global.fetch = (url) => {
            env.fetchCalls.push(String(url));
            n++;
            if (n === 1) { return Promise.reject(new Error('net')); }
            return Promise.resolve({ json: async () => ({ result: 'ok', page_hash: 'h', sections: oneSection }) });
        };
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        fire(env.toggle, 'click');
        await sleep(20);
        fire(env.toggle, 'click');
        await sleep(20);
        assert.equal(env.fetchCalls.length, 2, 'double: can start again after a failed request');
        assert.equal(countBars(env), 1, 'double: started after retry');
    }

    // ---- scenario 11: the flag is per page ----
    {
        const storage = makeStorage();
        storage.setItem('kona3-secedit:index.php?FrontPage', '1');
        const env = boot2(oneSection, [makeHeading('haaaa')], storage, 'index.php?OtherPage');
        await sleep(20);
        assert.equal(env.fetchCalls.length, 0, 'page: another page does not auto start');
        assert.equal(storage.getItem('kona3-secedit:index.php?FrontPage'), '1', 'page: the other page flag is kept');
    }

    // ---- scenario 12: the mode button ends the mode (flag cleared, reload, no auto start) ----
    {
        const storage = makeStorage();
        const env = boot2(oneSection, [makeHeading('haaaa')], storage);
        fire(env.toggle, 'click');
        await sleep(20);
        assert.equal(storage.getItem('kona3-secedit:index.php?FrontPage'), '1', 'toggle off: flag set by start');
        fire(env.toggle, 'click');
        assert.equal(Object.keys(storage.data).length, 0, 'toggle off: flag cleared');
        assert.equal(env.reloadCount, 1, 'toggle off: reloaded');
        const env2 = boot2(oneSection, [makeHeading('haaaa')], storage);
        await sleep(20);
        assert.equal(env2.fetchCalls.length, 0, 'toggle off: no auto start after reload');
    }

    // ---- scenario 13: order is [login bar, mode bar, preamble toolbar] ----
    {
        const sections = [
            { id: 0, level: 0, title: '', anchor: '', hash: 'p', text: 'pre\n' },
            { id: 1, level: 1, title: 'S1', anchor: 'aaaa', hash: 'x1', text: '* S1\nbody\n' },
        ];
        const env = makeEnv(sections, [makeHeading('haaaa')]);
        const login = new FakeElement('div');
        login.className = 'kona3_login_bar';
        const content = new FakeElement('p');
        env.main.appendChild(login);
        env.main.appendChild(content);
        env.main.querySelector = (sel) => {
            if (sel === '.kona3_login_bar') { return login; }
            if (sel === '.kona3-secedit-modebar') { return env.main.children.find((c) => c.className === 'kona3-secedit-modebar') || null; }
            return null;
        };
        (0, eval)(src);
        env.domReady = true;
        env.doc.readyState = 'interactive';
        fire(env.doc, 'DOMContentLoaded');
        fire(env.toggle, 'click');
        await sleep(20);
        assert.deepEqual(
            env.main.children.map((c) => c.className),
            ['kona3_login_bar', 'kona3-secedit-modebar', 'kona3-secedit-toolbar', ''],
            'order: login bar, mode bar, preamble toolbar, content');
        assert.equal(env.main.children[3], content, 'order: content stays last');
    }

    console.log('show_section.test.js: all tests passed');
}

main_().catch((e) => {
    console.error(e && e.stack ? e.stack : e);
    process.exit(1);
});
