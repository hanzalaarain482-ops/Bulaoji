/* BulaoJi interface translation.
   The app is written in English. window.BJ_I18N (loaded from i18n.php) holds { lang, d: {English: translated}, p: [[regex, replacement]] }.
   Text nodes, placeholders, titles, buttons and anything added later (live updates, toasts) are translated.
   Numbers inside a text are matched too: "Order #25" uses the key "Order #{n}".
   Elements (and their children) with class "bj-notr" are left as they are (names, codes, phone numbers). */
(function () {
  'use strict';
  var C = window.BJ_I18N;
  if (!C || !C.d) return;
  var D = C.d, P = [];
  (C.p || []).forEach(function (x) { try { P.push([new RegExp(x[0]), x[1]]); } catch (e) {} });
  var NUM = /(Rs\s?)?[0-9][0-9,]*(\.[0-9]+)?/g;

  function look(t) {
    var hit = D[t];
    if (hit !== undefined && hit !== '') return hit;
    var bar = t.match(/^(.+) \| (.+)$/);                       // "Page | BulaoJi" titles
    if (bar && D[bar[1]]) return D[bar[1]] + ' | ' + bar[2];
    if (/[0-9]/.test(t)) {                                       // numbers inside
      var nums = [], key = t.replace(NUM, function (m) { nums.push(m); return '{n}'; });
      var h2 = D[key];
      if (h2) { var i = 0; return h2.replace(/\{n\}/g, function () { return nums[i++] || ''; }); }
    }
    for (var j = 0; j < P.length; j++) if (P[j][0].test(t)) return t.replace(P[j][0], P[j][1]);
    var end = t.match(/^(.*?)([.:!?…]+)$/);                      // same text with / without the full stop
    if (end && D[end[1]]) return D[end[1]] + end[2];
    return null;
  }
  function tr(s) {
    if (!s) return null;
    var t = s.replace(/\s+/g, ' ').trim();
    if (!t || !/[A-Za-z]/.test(t)) return null;
    var hit = look(t);
    if (hit === null) return null;
    var lead = s.match(/^\s*/)[0], trail = s.match(/\s*$/)[0];
    return lead + hit + trail;
  }
  function skip(el) {
    for (var n = el; n && n.nodeType === 1; n = n.parentNode) {
      if (n.classList && n.classList.contains('bj-notr')) return true;
      var tag = n.tagName;
      if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEXTAREA' || tag === 'CODE' || tag === 'PRE' || tag === 'NOSCRIPT') return true;
      if (n.isContentEditable) return true;
    }
    return false;
  }
  var ATTR = ['placeholder', 'title', 'aria-label', 'alt'];
  function attrs(x) {
    ATTR.forEach(function (a) {
      if (x.hasAttribute(a)) { var o = x.getAttribute(a), r = tr(o); if (r !== null && r !== o) x.setAttribute(a, r); }
    });
    if (x.tagName === 'INPUT' && (x.type === 'submit' || x.type === 'button') && x.value) {
      var v = tr(x.value); if (v !== null) x.value = v;
    }
  }
  function text(node) {
    if (node.parentNode && !skip(node.parentNode)) {
      var r = tr(node.nodeValue);
      if (r !== null && r !== node.nodeValue) node.nodeValue = r;
    }
  }
  function walk(root) {
    if (root.nodeType === 3) { text(root); return; }
    if (root.nodeType !== 1 || skip(root)) return;
    attrs(root);
    var w = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, null), n, list = [];
    while ((n = w.nextNode())) list.push(n);
    list.forEach(function (x) { if (x.nodeType === 3) text(x); else if (!skip(x)) attrs(x); });
  }

  // used by app.js for toasts, confirm() and prompt() texts
  window.BJ_T = function (s) { var r = tr(String(s)); return r === null ? s : r; };
  window.BJ_UR = { t: window.BJ_T }; // older name
  var nativeConfirm = window.confirm, nativePrompt = window.prompt, nativeAlert = window.alert;
  window.confirm = function (m) { return nativeConfirm.call(window, window.BJ_T(m)); };
  window.prompt = function (m, d) { return nativePrompt.call(window, window.BJ_T(m), d); };
  window.alert = function (m) { return nativeAlert.call(window, window.BJ_T(m)); };

  function start() {
    var tt = tr(document.title); if (tt !== null) document.title = tt;
    walk(document.body);
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        if (m.type === 'characterData') { text(m.target); return; }
        if (m.type === 'attributes') { if (!skip(m.target)) attrs(m.target); return; }
        m.addedNodes.forEach(walk);
      });
    }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['placeholder', 'title', 'aria-label'] });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
