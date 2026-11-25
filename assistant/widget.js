/*! site-ai-assistant widget — MIT — https://github.com/Gunner91/site-ai-assistant */
(function () {
  'use strict';
  var script = document.currentScript;
  var opt = {
    api: script.getAttribute('data-api') || script.src.replace(/widget\.js(\?.*)?$/, 'api.php'),
    title: script.getAttribute('data-title') || 'Assistant',
    greeting: script.getAttribute('data-greeting') || 'Hi! How can I help you?',
    placeholder: script.getAttribute('data-placeholder') || 'Type your question…',
    button: script.getAttribute('data-button') || 'Ask AI',
    color: script.getAttribute('data-color') || '#6d4cff',
    suggestions: (script.getAttribute('data-suggestions') || '').split('|').filter(Boolean)
  };
  var KEY = 'sa_history_v1';
  var history = [];
  try { history = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { history = []; }

  var css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = script.src.replace(/widget\.js(\?.*)?$/, 'widget.css');
  document.head.appendChild(css);

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  var root = el('div', 'sa-root');
  root.style.setProperty('--sa-color', opt.color);
  var fab = el('button', 'sa-fab', opt.button);
  fab.type = 'button';
  fab.setAttribute('aria-expanded', 'false');
  var panel = el('div', 'sa-panel');
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-label', opt.title);
  var head = el('div', 'sa-head');
  head.appendChild(el('b', null, opt.title));
  var close = el('button', 'sa-close', '×');
  close.type = 'button';
  close.setAttribute('aria-label', 'Close');
  head.appendChild(close);
  var log = el('div', 'sa-log');
  log.setAttribute('aria-live', 'polite');
  var chips = el('div', 'sa-chips');
  var form = el('form', 'sa-form');
  var input = el('textarea');
  input.rows = 1;
  input.maxLength = 700;
  input.placeholder = opt.placeholder;
  var send = el('button', 'sa-send', '➤');
  send.type = 'submit';
  send.setAttribute('aria-label', 'Send');
  form.appendChild(input);
  form.appendChild(send);
  panel.appendChild(head);
  panel.appendChild(log);
  panel.appendChild(chips);
  panel.appendChild(form);
  root.appendChild(panel);
  root.appendChild(fab);
  document.body.appendChild(root);

  // Plain text with clickable http(s) links — never innerHTML.
  function bubble(role, text, sources) {
    var b = el('div', 'sa-msg sa-' + role);
    var parts = String(text).split(/(https?:\/\/[^\s)]+)/g);
    parts.forEach(function (p) {
      if (/^https?:\/\//.test(p)) {
        var a = el('a', null, p);
        a.href = p; a.target = '_blank'; a.rel = 'noopener nofollow';
        b.appendChild(a);
      } else if (p) {
        b.appendChild(document.createTextNode(p));
      }
    });
    if (sources && sources.length) {
      var s = el('div', 'sa-src');
      sources.slice(0, 3).forEach(function (src) {
        if (!/^https?:\/\//.test(String(src.url))) return;
        var a = el('a', null, src.title);
        a.href = src.url; a.target = '_blank'; a.rel = 'noopener';
        s.appendChild(a);
      });
      b.appendChild(s);
    }
    log.appendChild(b);
    log.scrollTop = log.scrollHeight;
    return b;
  }

  function renderChips() {
    chips.textContent = '';
    if (history.length) return;
    opt.suggestions.forEach(function (q) {
      var c = el('button', 'sa-chip', q);
      c.type = 'button';
      c.onclick = function () { ask(q); };
      chips.appendChild(c);
    });
  }

  function restore() {
    log.textContent = '';
    bubble('bot', opt.greeting);
    history.forEach(function (m) { bubble(m.role === 'user' ? 'user' : 'bot', m.content); });
    renderChips();
  }

  var busy = false;
  function ask(text) {
    text = String(text || '').trim();
    if (!text || busy) return;
    busy = true;
    send.disabled = true;
    history.push({role: 'user', content: text});
    bubble('user', text);
    renderChips();
    input.value = '';
    var typing = bubble('bot', '…');
    typing.classList.add('sa-typing');
    fetch(opt.api, {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({messages: history.slice(-10), page: location.pathname})
    }).then(function (r) { return r.json(); }).then(function (d) {
      typing.remove();
      var answer = d.text || 'Sorry, something went wrong. Please try again later.';
      history.push({role: 'assistant', content: answer});
      bubble('bot', answer, d.sources);
      try { sessionStorage.setItem(KEY, JSON.stringify(history.slice(-20))); } catch (e) {}
      if (d.lead && window.dataLayer) window.dataLayer.push({event: 'ai_assistant_lead'});
    }).catch(function () {
      typing.remove();
      bubble('bot', 'Connection problem. Please try again.');
      history.pop();
    }).then(function () { busy = false; send.disabled = false; input.focus(); });
  }

  function toggle(open) {
    var isOpen = open != null ? open : !root.classList.contains('sa-open');
    root.classList.toggle('sa-open', isOpen);
    fab.setAttribute('aria-expanded', String(isOpen));
    if (isOpen) { if (!log.childNodes.length) restore(); setTimeout(function () { input.focus(); }, 50); }
  }

  fab.onclick = function () { toggle(); };
  close.onclick = function () { toggle(false); };
  form.onsubmit = function (e) { e.preventDefault(); ask(input.value); };
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ask(input.value); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggle(false); });
})();
