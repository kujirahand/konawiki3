// Tests for show_section.js (issue #239 follow-up): the script is loaded in
// <head>, so it must wait for DOMContentLoaded before touching the DOM.
// Uses a minimal fake DOM. Run with plain Node.js, no dependencies.
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

class FakeElement {
    constructor(tag) {
        this.tagName = String(tag).toUpperCase();
        this.style = {};
        this.className = '';
        this.textContent = '';
        this.parentNode = null;
        this.firstChild = null;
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
    appendChild(child) {
        child.parentNode = this;
        this.children.push(child);
        if (!this.firstChild) { this.firstChild = child; }
        return child;
    }
    insertBefore(child) { return this.appendChild(child); }
    remove() {
        const p = this.parentNode;
        if (!p) { return; }
        p.children = p.children.filter((c) => c !== this);
        p.firstChild = p.children[0] || null;
        this.parentNode = null;
    }
    focus() {}
    removeEventListener(type, fn) {
        this._listeners[type] = (this._listeners[type] || []).filter((f) => f !== fn);
    }
}

function fire(el, type) {
    const ev = {
        target: el,
        preventDefault() {},
        stopPropagation() {},
    };
    (el._listeners[type] || []).forEach((fn) => fn(ev));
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
function makeEnv(sections, headings) {
    const env = {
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
    env.menuList = new FakeElement('ul');
    env.menuItem = new FakeElement('a');
    env.editForm = new FakeElement('form');
    env.menuList.style.display = 'none';
    env.editForm.action = 'index.php?FrontPage';
    if (headings) {
        env.main.querySelectorAll = () => headings;
    }
    table['.kona3-section-menu-toggle'] = env.toggle;
    table['.kona3-section-menu-list'] = env.menuList;
    table['.kona3-section-menu-item'] = env.menuItem;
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

    // ---- scenario 1-4: initialization, menu toggle, start mode ----
    {
        const env = makeEnv([], null);
        const { doc, toggle, menuList, menuItem } = env;

        // 1. loading state, DOM elements absent: no exception, listener registered
        assert.doesNotThrow(() => (0, eval)(src), 'load while readyState=loading must not throw');
        assert.equal((doc._listeners.DOMContentLoaded || []).length, 1, 'DOMContentLoaded listener is registered');
        assert.equal((toggle._listeners.click || []).length, 0, 'no click listener before DOMContentLoaded');

        // 2. DOM is built, DOMContentLoaded fires: initialized
        env.domReady = true;
        doc.readyState = 'interactive';
        fire(doc, 'DOMContentLoaded');
        assert.equal((toggle._listeners.click || []).length, 1, 'toggle gets a click listener after DOMContentLoaded');
        assert.equal((menuItem._listeners.click || []).length, 1, 'menu item gets a click listener');

        // 3. toggle opens and closes the menu
        fire(toggle, 'click');
        assert.equal(menuList.style.display, 'block', 'first click opens the menu');
        assert.equal(toggle.getAttribute('aria-expanded'), 'true', 'aria-expanded is true when open');
        fire(toggle, 'click');
        assert.equal(menuList.style.display, 'none', 'second click closes the menu');
        assert.equal(toggle.getAttribute('aria-expanded'), 'false', 'aria-expanded is false when closed');

        // 4. menu item starts the section mode via fetch
        fire(menuItem, 'click');
        await sleep(20);
        assert.equal(env.fetchCalls.length, 1, 'fetch is called once');
        assert.ok(env.fetchCalls[0].includes('q=section_list'), 'fetch URL contains q=section_list: ' + env.fetchCalls[0]);

        // once active (no sections is not a rejection), the menu item reloads the page
        fire(menuItem, 'click');
        assert.equal(env.reloadCount, 1, 'menu item reloads when the mode is already active');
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
        fire(env.menuItem, 'click');
        await sleep(20);
        assert.equal(hasEditButton(h1), true, 'match: S1 heading gets a button');
        assert.equal(hasEditButton(h2), true, 'match: S2 heading gets a button');
        assert.equal(hasEditButton(hExtra), false, 'match: extra heading gets no button');
        assert.equal(env.main.children.some((c) => c.className === 'kona3-secedit-notice'), false, 'match: no notice');
        // active now: the next click reloads
        fire(env.menuItem, 'click');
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
        fire(env.menuItem, 'click');
        await sleep(20);
        const notice = env.main.children.find((c) => c.className === 'kona3-secedit-notice');
        assert.ok(notice, 'mismatch: notice element is added to main');
        assert.ok(notice.textContent.includes('not available'), 'mismatch: notice says not available: ' + notice.textContent);
        assert.equal(hasEditButton(hOther), false, 'mismatch: no button is added');
        // mode did not start: the next click starts again instead of reloading
        fire(env.menuItem, 'click');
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
        fire(env.menuItem, 'click');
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
        assert.equal(buttons.length, 2, 'overlay: the cancel and save buttons are in the panel');
        const cancelBtns = buttons.filter((b) => b.className.includes('kona3-secedit-cancel'));
        assert.equal(cancelBtns.length, 1, 'overlay: one cancel button');
        assert.equal(cancelBtns[0].textContent, 'Cancel', 'overlay: cancel button has the cancel label');
        assert.equal(buttons.filter((b) => b.className.includes('pure-button-primary')).length, 1, 'overlay: one save button');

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
        fire(btn, 'click');
        backdrop = findBackdrop();
        assert.ok(backdrop, 'overlay: opens again after cancel');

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
    }

    console.log('show_section.test.js: all tests passed');
}

main_().catch((e) => {
    console.error(e && e.stack ? e.stack : e);
    process.exit(1);
});
