<?php

require_once dirname(__DIR__) . '/bootstrap.php';

$runner = new ModularSuiteRunner('Unit/JsModulesContractTest');

$runner->test('Contratos runtime JS (darkMode, floatingScroll local/bool/lock, scrollLock, coerce, sortable)', function (ModularSuiteRunner $r): void {
  $nodeBin = trim((string)@shell_exec('where node 2>NUL'));
  if ($nodeBin === '') {
    $nodeBin = trim((string)@shell_exec('which node 2>/dev/null'));
  }
  $r->assert($nodeBin !== '', 'Node.js debe estar disponible para verificar contratos JS');

  $scriptPath = $r->sandboxPath() . '/js_contracts.mjs';
  $rootJs = str_replace('\\', '/', ROOT_PATH) . '/Resources/Js';

  $mjs = <<<JS
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

function createClassList() {
  const set = new Set();
  return {
    add: (...cls) => cls.forEach(c => c && set.add(c)),
    remove: (...cls) => cls.forEach(c => set.delete(c)),
    toggle: (c, force) => {
      if (force === undefined) {
        if (set.has(c)) { set.delete(c); return false; }
        set.add(c); return true;
      }
      if (force) { set.add(c); return true; }
      set.delete(c); return false;
    },
    contains: (c) => set.has(c),
    toString: () => Array.from(set).join(' '),
    [Symbol.iterator]: () => set.values()
  };
}

function createFakeElement(tagName = 'DIV') {
  const attrs = new Map();
  const listeners = new Map();
  const styleMap = new Map();
  const style = new Proxy({}, {
    get(_, prop) {
      if (prop === 'setProperty') return (k, v) => styleMap.set(k, String(v));
      if (prop === 'getPropertyValue') return (k) => styleMap.get(k) || '';
      if (prop === 'removeProperty') return (k) => styleMap.delete(k);
      return styleMap.get(String(prop)) || '';
    },
    set(_, prop, val) {
      styleMap.set(String(prop), String(val));
      return true;
    }
  });
  const el = {
    tagName: tagName.toUpperCase(),
    nodeType: 1,
    id: '',
    isConnected: true,
    children: [],
    childNodes: [],
    firstChild: null,
    parentNode: null,
    parentElement: null,
    classList: createClassList(),
    dataset: {},
    style,
    hidden: false,
    scrollTop: 0,
    scrollHeight: 1000,
    clientHeight: 300,
    offsetHeight: 300,
    get className() { return el.classList.toString(); },
    set className(v) {
      el.classList = createClassList();
      String(v || '').split(/\s+/).filter(Boolean).forEach(c => el.classList.add(c));
    },
    setAttribute(k, v) {
      attrs.set(k, String(v));
      if (k === 'id') el.id = String(v);
    },
    getAttribute(k) { return attrs.has(k) ? attrs.get(k) : null; },
    removeAttribute(k) { attrs.delete(k); },
    hasAttribute(k) { return attrs.has(k); },
    appendChild(child) {
      child.parentNode = el;
      child.parentElement = el;
      el.children.push(child);
      el.childNodes.push(child);
      el.firstChild = el.children[0] || null;
      return child;
    },
    removeChild(child) {
      el.children = el.children.filter(c => c !== child);
      el.childNodes = el.childNodes.filter(c => c !== child);
      el.firstChild = el.children[0] || null;
      child.parentNode = null;
      child.parentElement = null;
    },
    remove() { if (el.parentNode) el.parentNode.removeChild(el); },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, new Set());
      listeners.get(type).add(fn);
    },
    removeEventListener(type, fn) {
      listeners.get(type)?.delete(fn);
    },
    dispatchEvent(evt) {
      const fns = listeners.get(evt.type);
      if (fns) fns.forEach(fn => fn(evt));
      return true;
    },
    querySelectorAll() { return []; },
    querySelector() { return null; },
    closest() { return null; },
    matches() { return false; },
    getBoundingClientRect() { return { top: 0, left: 0, right: 300, bottom: 300, width: 300, height: 300 }; },
    scrollTo() {}
  };
  return el;
}

class FakeHTMLElement {}
globalThis.HTMLElement = FakeHTMLElement;
globalThis.Element = FakeHTMLElement;
globalThis.CustomEvent = class CustomEvent {
  constructor(type, init = {}) { this.type = type; this.detail = init.detail || null; }
};

const docListeners = new Map();
const docEl = createFakeElement('HTML');
const bodyEl = createFakeElement('BODY');
docEl.appendChild(bodyEl);

const winListeners = new Map();
const storage = new Map();

globalThis.localStorage = {
  getItem: (k) => storage.has(k) ? storage.get(k) : null,
  setItem: (k, v) => storage.set(k, String(v))
};

globalThis.document = {
  readyState: 'complete',
  documentElement: docEl,
  body: bodyEl,
  createElement: (tag) => createFakeElement(tag),
  getElementById: (id) => bodyEl.children.find(c => c.id === id) || null,
  querySelectorAll: () => [],
  querySelector: () => null,
  addEventListener: (t, fn) => { if (!docListeners.has(t)) docListeners.set(t, new Set()); docListeners.get(t).add(fn); },
  removeEventListener: (t, fn) => { docListeners.get(t)?.delete(fn); },
  dispatchEvent: (evt) => { docListeners.get(evt.type)?.forEach(fn => fn(evt)); return true; }
};

globalThis.window = {
  document: globalThis.document,
  innerWidth: 1280,
  innerHeight: 800,
  scrollY: 0,
  matchMedia: () => ({ matches: false, addEventListener: () => {}, removeEventListener: () => {} }),
  getComputedStyle: (el) => ({
    overflowY: el.style.overflow || 'visible',
    display: el.style.display || 'block',
    visibility: 'visible',
    position: 'static',
    color: '#000000',
    fontFamily: 'sans-serif',
    lineHeight: '20px',
    fontSize: '16px',
    paddingTop: '0px',
    paddingBottom: '0px',
    getPropertyValue: (k) => el.style.getPropertyValue(k) || ''
  }),
  addEventListener: (t, fn) => { if (!winListeners.has(t)) winListeners.set(t, new Set()); winListeners.get(t).add(fn); },
  removeEventListener: (t, fn) => { winListeners.get(t)?.delete(fn); },
  scrollTo: () => {},
  requestAnimationFrame: (cb) => { cb(); return 1; },
  cancelAnimationFrame: () => {}
};
globalThis.requestAnimationFrame = globalThis.window.requestAnimationFrame;
globalThis.cancelAnimationFrame = globalThis.window.cancelAnimationFrame;
globalThis.getComputedStyle = globalThis.window.getComputedStyle;

const base = '{$rootJs}';

// 1. uiFormUtils scrollLock ref-counted + eventos fme:scroll-lock/unlock
await import(pathToFileURL(base + '/uiFormUtils.js').href);
assert.equal(typeof window.FmeUi.acquireScrollLock, 'function');
assert.equal(typeof window.FmeUi.releaseScrollLock, 'function');
let lockEvents = 0;
let unlockEvents = 0;
document.addEventListener('fme:scroll-lock', () => { lockEvents++; });
document.addEventListener('fme:scroll-unlock', () => { unlockEvents++; });
assert.equal(window.FmeUi.acquireScrollLock('modal'), 1);
assert.equal(docEl.style.overflow, 'hidden');
assert.equal(bodyEl.style.overflow, 'hidden');
assert.equal(window.FmeUi.acquireScrollLock('confirm'), 2);
assert.equal(window.FmeUi.releaseScrollLock('confirm'), 1);
assert.equal(docEl.style.overflow, 'hidden', 'Debe seguir bloqueado hasta liberar el último dueño');
assert.equal(window.FmeUi.releaseScrollLock('modal'), 0);
assert.equal(docEl.style.overflow, '', 'Debe restaurar overflow al llegar a 0');
assert.equal(lockEvents, 1);
assert.equal(unlockEvents, 1);

// 2. darkMode.js expone window.toggleTheme y limpia en destroy()
const { initDarkMode } = await import(pathToFileURL(base + '/Components/darkMode.js').href);
const dm = initDarkMode({ storageKey: 'test-dm', autoDetect: false });
assert.equal(typeof window.toggleTheme, 'function');
window.toggleTheme();
assert.equal(docEl.getAttribute('data-theme'), 'dark');
window.toggleTheme();
assert.equal(docEl.getAttribute('data-theme'), null);
dm.destroy();
assert.equal(window.toggleTheme, undefined);

// 3. floatingScroll.js modo local vs global, coerción "false" y scroll-lock
const { floatingScroll, FloatingScroll } = await import(pathToFileURL(base + '/Components/floatingScroll.js').href);
const localRes = floatingScroll('local');
assert.ok(Array.isArray(localRes), 'floatingScroll("local") no debe crear instancia global');
assert.equal(docEl.classList.contains('has-floating-scroll'), false);
const localObjRes = floatingScroll({ mode: 'local' });
assert.ok(Array.isArray(localObjRes));
assert.equal(docEl.classList.contains('has-floating-scroll'), false);

const fsGlobal = floatingScroll(8, 'color2', '', { autoHide: 'false', hidden: 'false' });
assert.equal(fsGlobal.options.autoHide, false, 'autoHide: "false" debe evaluarse como false');
assert.equal(fsGlobal.hidden, false, 'hidden: "false" debe evaluarse como false');
fsGlobal.setHidden('false');
assert.equal(fsGlobal.hidden, false, 'setHidden("false") debe evaluarse como false');
window.FmeUi.acquireScrollLock('modal-test');
assert.equal(fsGlobal.track.style.visibility, 'hidden', 'fme:scroll-lock debe ocultar el track global');
window.FmeUi.releaseScrollLock('modal-test');
let takeRecordsCalled = 0;
fsGlobal._trackObserver = { takeRecords: () => { takeRecordsCalled++; return []; }, disconnect: () => {} };
fsGlobal.refresh();
assert.ok(takeRecordsCalled >= 1, '_withTrackUpdate debe drenar takeRecords() para evitar bucles en _trackObserver');
fsGlobal.destroy();

// 4. backgroundMotionText setRotate/setMoveBg("false")
const { BackgroundMotionText } = await import(pathToFileURL(base + '/Components/backgroundMotionText.js').href);
const fakeCanvas = createFakeElement('CANVAS');
fakeCanvas.getContext = () => null;
const origCreate = document.createElement;
document.createElement = (t) => t.toLowerCase() === 'canvas' ? fakeCanvas : origCreate(t);
const bmt = new BackgroundMotionText('X', { rotate: true, moveBg: true });
bmt.setRotate('false');
bmt.setMoveBg('false');
assert.equal(bmt.rotate, false, 'setRotate("false") debe ser false');
assert.equal(bmt.moveBg, false, 'setMoveBg("false") debe ser false');
bmt.destroy();
document.createElement = origCreate;

// 5. toast.js coerción de animated="false"
const { toast } = await import(pathToFileURL(base + '/Components/toast.js').href);
window.gsap = { fromTo() {}, to() {} };
const tCtrl = toast('Hola', 'info', 0, 'false');
assert.ok(tCtrl && typeof tCtrl.close === 'function');
tCtrl.close();

// 6. sortableContent.js no falla con nodo Text (sin closest)
const { sortableContent } = await import(pathToFileURL(base + '/Components/sortableContent.js').href);
const cont = createFakeElement('DIV');
cont.classList.add('sortable-container');
sortableContent('.sortable-container');
// Simular evento con target tipo Text (sin closest ni instanceof Element)
const textNodeTarget = { nodeType: 3 };
docListeners.get('click')?.forEach(fn => fn({ target: textNodeTarget, preventDefault() {}, stopPropagation() {} }));

// 7. cutPhrase.js clases JIT tipográficas y clamp unset cuando el contenedor está oculto
const origQSA = document.querySelectorAll;
const cutEl = createFakeElement('P');
cutEl.className = 'cut-phrase x18 line-h24 textc p20';
cutEl.clientHeight = 0;
document.querySelectorAll = (sel) => sel === '.cut-phrase' ? [cutEl] : [];
const { cutPhrase } = await import(pathToFileURL(base + '/Components/cutPhrase.js').href);
const cutCtrl = cutPhrase();
const cutWrapper = cutEl.children[0];
assert.ok(cutWrapper && cutWrapper.classList.contains('x18'), 'cutPhrase debe heredar clase JIT x18');
assert.ok(cutWrapper.classList.contains('line-h24'), 'cutPhrase debe heredar clase JIT line-h24');
assert.ok(cutWrapper.classList.contains('textc'), 'cutPhrase debe heredar clase JIT textc');
assert.equal(cutWrapper.classList.contains('p20'), false, 'cutPhrase no debe duplicar clase box-model p20');
assert.equal(cutWrapper.style.webkitLineClamp, 'unset', 'Contenedor oculto debe limpiar -webkit-line-clamp');
cutCtrl.destroy();
document.querySelectorAll = origQSA;

// 8. toUp.js agenda scheduleInactivityHide tras onScroll
const { toUp } = await import(pathToFileURL(base + '/Components/toUp.js').href);
window.scrollY = 1200;
const origSetTimeout = globalThis.setTimeout;
let scheduledTimeoutMs = [];
globalThis.setTimeout = (fn, ms) => { scheduledTimeoutMs.push(ms); return 1; };
const toUpCtrl = toUp('back5');
winListeners.get('scroll')?.forEach(fn => fn());
assert.ok(scheduledTimeoutMs.includes(1000), 'toUp onScroll debe agendar timeout de inactividad (1000ms)');
globalThis.setTimeout = origSetTimeout;
toUpCtrl.destroy();

console.log('ALL_JS_CONTRACTS_OK');
JS;

  file_put_contents($scriptPath, $mjs);
  $cmd = 'node ' . escapeshellarg($scriptPath) . ' 2>&1';
  $out = (string)@shell_exec($cmd);
  $r->assert(str_contains($out, 'ALL_JS_CONTRACTS_OK'), "Contratos JS fallaron:\n" . $out);
});

exit($runner->finish() ? 0 : 1);
