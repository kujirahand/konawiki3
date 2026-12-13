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
}

function fire(el, type) {
    const ev = {
        target: el,
        preventDefault() {},
        stopPropagation() {},
    };
    (el._listeners[type] || []).forEach((fn) => fn(ev));
}

// ---- fake environment ----
let domReady = false;
const table = {};
const main = new FakeElement('div');
const toggle = new FakeElement('button');
const menuList = new FakeElement('ul');
const menuItem = new FakeElement('a');
const editForm = new FakeElement('form');
menuList.style.display = 'none';
editForm.action = 'index.php?FrontPage';
table['.kona3-section-menu-toggle'] = toggle;
table['.kona3-section-menu-list'] = menuList;
table['.kona3-section-menu-item'] = menuItem;
table['.login_bar1 form'] = editForm;

const doc = new FakeElement('document');
doc.readyState = 'loading';
doc.getElementById = (id) => (domReady && id === 'kona3_main' ? main : null);
doc.querySelector = (sel) => (domReady && table[sel] ? table[sel] : null);
doc.querySelectorAll = () => [];
doc.createElement = (tag) => new FakeElement(tag);
doc.createTextNode = (text) => { const n = new FakeElement('#text'); n.textContent = text; return n; };

const fetchCalls = [];
let reloadCount = 0;
global.document = doc;
global.location = { reload() { reloadCount++; } };
global.fetch = (url) => {
    fetchCalls.push(String(url));
    return Promise.resolve({
        json: async () => ({ result: 'ok', page_hash: 'h', sections: [] }),
    });
};

async function main_() {
    const src = fs.readFileSync(
        path.join(__dirname, '..', '..', 'resource', 'show_section.js'), 'utf8');

    // 1. loading state, DOM elements absent: no exception, listener registered
    assert.doesNotThrow(() => (0, eval)(src), 'load while readyState=loading must not throw');
    assert.equal((doc._listeners.DOMContentLoaded || []).length, 1, 'DOMContentLoaded listener is registered');
    assert.equal((toggle._listeners.click || []).length, 0, 'no click listener before DOMContentLoaded');

    // 2. DOM is built, DOMContentLoaded fires: initialized
    domReady = true;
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
    await new Promise((resolve) => setTimeout(resolve, 20));
    assert.equal(fetchCalls.length, 1, 'fetch is called once');
    assert.ok(fetchCalls[0].includes('q=section_list'), 'fetch URL contains q=section_list: ' + fetchCalls[0]);

    // once active, the menu item reloads the page
    fire(menuItem, 'click');
    assert.equal(reloadCount, 1, 'menu item reloads when the mode is already active');

    console.log('show_section.test.js: all tests passed');
}

main_().catch((e) => {
    console.error(e && e.stack ? e.stack : e);
    process.exit(1);
});
