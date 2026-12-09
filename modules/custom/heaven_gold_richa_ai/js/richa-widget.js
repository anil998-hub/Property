/**
 * @file
 * Richa chat window (text chat). No libraries.
 *
 * Security: every text from the server is escaped before it is shown; only
 * **bold**, line breaks, "- " lists and links to this site, WhatsApp or a
 * phone number become markup. The conversation ID and token live in
 * sessionStorage (this tab only) and are sent with each message.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  const KEY = 'richa.chat.v1';

  const store = {
    get() {
      try { return JSON.parse(sessionStorage.getItem(KEY)) || null; } catch (e) { return null; }
    },
    set(v) {
      try { sessionStorage.setItem(KEY, JSON.stringify(v)); } catch (e) { /* private mode: chat still works on this page */ }
    },
    clear() {
      try { sessionStorage.removeItem(KEY); } catch (e) { /* ignore */ }
    },
  };

  function el(tag, attrs, children) {
    const n = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
      if (v === null || v === undefined || v === false) { return; }
      if (k === 'text') { n.textContent = v; }
      else if (k.startsWith('on')) { n.addEventListener(k.slice(2), v); }
      else { n.setAttribute(k, v === true ? '' : v); }
    });
    (children || []).forEach((c) => c && n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c));
    return n;
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  // Links allowed in answers: this site, WhatsApp, phone.
  function safeUrl(url) {
    try {
      if (/^tel:\+?[\d\s-]+$/.test(url)) { return url.replace(/\s/g, ''); }
      const u = new URL(url, window.location.origin);
      if (u.protocol === 'https:' && (u.hostname === 'wa.me' || u.hostname === 'api.whatsapp.com')) { return u.href; }
      if (u.origin === window.location.origin) { return u.href; }
    } catch (e) { /* not a URL */ }
    return null;
  }

  function link(url, label) {
    const safe = safeUrl(url);
    if (!safe) { return escapeHtml(label); }
    const external = /^https:\/\/(wa\.me|api\.whatsapp\.com)/.test(safe);
    return '<a href="' + escapeHtml(safe) + '"' + (external ? ' target="_blank" rel="noopener"' : '') + '>' + escapeHtml(label) + '</a>';
  }

  // Escape, then allow a little markdown.
  function format(text) {
    const tokens = [];
    const keep = (html) => { tokens.push(html); return '\u0000' + (tokens.length - 1) + '\u0000'; };
    let s = String(text || '');
    s = s.replace(/\[([^\]]{1,120})\]\(([^)\s]{1,400})\)/g, (m, label, url) => keep(link(url, label)));
    s = s.replace(/(https?:\/\/[^\s<)]+[^\s<).,!?])/g, (m, url) => keep(link(url, url.replace(/^https?:\/\/(www\.)?/, '').slice(0, 60))));
    s = escapeHtml(s);
    s = s.replace(/\*\*([^*]{1,200})\*\*/g, '<strong>$1</strong>');
    const lines = s.split(/\n/);
    let html = '';
    let inList = false;
    lines.forEach((line) => {
      const item = line.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
      if (item) {
        if (!inList) { html += '<ul>'; inList = true; }
        html += '<li>' + item[1] + '</li>';
      }
      else {
        if (inList) { html += '</ul>'; inList = false; }
        if (line.trim() !== '') { html += '<p>' + line + '</p>'; }
      }
    });
    if (inList) { html += '</ul>'; }
    return html.replace(/\u0000(\d+)\u0000/g, (m, i) => tokens[+i]);
  }

  Drupal.behaviors.richaWidget = {
    attach(context) {
      const s = drupalSettings.richa;
      if (!s || !once('richa-widget', 'body', context).length) { return; }
      new Richa(s);
    },
  };

  class Richa {
    constructor(settings) {
      this.s = settings;
      this.state = store.get() || { conversation: null, token: null, messages: [], language: 'auto', open: false };
      this.busy = false;
      this.build();
      if (this.state.open) { this.open(false); }
      else { this.teaser(); }
    }

    avatar(cls) {
      return this.s.photo
        ? el('img', { class: cls, src: this.s.photo, alt: 'Richa', width: 44, height: 44 })
        : el('span', { class: cls + ' richa-monogram', 'aria-hidden': 'true', text: 'R' });
    }

    build() {
      this.launcher = el('button', { type: 'button', class: 'richa-launcher', 'aria-label': 'Chat with Richa, AI property assistant', 'aria-expanded': 'false', onclick: () => this.open(true) }, [
        this.avatar('richa-launcher__img'),
        el('span', { class: 'richa-launcher__dot', 'aria-hidden': 'true' }),
      ]);
      this.bubble = el('div', { class: 'richa-teaser', hidden: true }, [
        el('button', { type: 'button', class: 'richa-teaser__text', onclick: () => this.open(true), text: 'Hi! I\'m Richa. Looking for your dream property?' }),
        el('button', { type: 'button', class: 'richa-teaser__close', 'aria-label': 'Hide', onclick: () => this.hideTeaser(true), text: '×' }),
      ]);

      this.log = el('div', { class: 'richa-log', role: 'log', 'aria-live': 'polite', 'aria-label': 'Chat with Richa' });
      this.suggestions = el('div', { class: 'richa-suggestions' });
      this.input = el('textarea', { class: 'richa-input', rows: 1, maxlength: 1000, 'aria-label': 'Your message', placeholder: 'Type your question…' });
      this.input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.send(); }
      });
      this.input.addEventListener('input', () => {
        this.input.style.height = 'auto';
        this.input.style.height = Math.min(this.input.scrollHeight, 120) + 'px';
      });
      this.sendBtn = el('button', { type: 'submit', class: 'richa-send', 'aria-label': 'Send' }, [el('span', { 'aria-hidden': 'true', text: '➤' })]);
      this.form = el('form', { class: 'richa-form', onsubmit: (e) => { e.preventDefault(); this.send(); } }, [this.input, this.sendBtn]);

      this.lang = el('select', { class: 'richa-lang', 'aria-label': 'Language', onchange: () => { this.state.language = this.lang.value; this.save(); } }, [
        el('option', { value: 'auto', text: 'Auto' }),
        el('option', { value: 'en', text: 'English' }),
        el('option', { value: 'hi', text: 'हिंदी' }),
        el('option', { value: 'hinglish', text: 'Hinglish' }),
      ]);
      this.lang.value = this.state.language || 'auto';

      const contact = el('div', { class: 'richa-contact' }, [
        this.s.phone ? el('a', { href: 'tel:' + this.s.phone.replace(/[^\d+]/g, ''), class: 'richa-contact__btn', text: 'Call sales' }) : null,
        this.s.whatsapp ? el('a', { href: this.s.whatsapp, target: '_blank', rel: 'noopener', class: 'richa-contact__btn richa-contact__btn--wa', text: 'WhatsApp' }) : null,
        el('button', { type: 'button', class: 'richa-contact__new', onclick: () => this.reset(), text: 'New chat' }),
      ]);

      this.consent = el('div', { class: 'richa-consent' }, [
        el('p', {}, [el('strong', { text: 'Richa is an AI assistant, not a person.' })]),
        el('p', { text: 'She answers from the listings and pages on this website. Prices are as listed and must be confirmed with our team.' }),
        el('p', {}, [
          'Your messages are processed by our AI provider (OpenAI) and stored for ' + this.s.retention + ' days to improve our service. Please don\'t share personal details. ',
          el('a', { href: this.s.privacy, target: '_blank', text: 'Privacy policy' }),
        ]),
        el('button', { type: 'button', class: 'richa-consent__ok', onclick: () => this.start(), text: 'Start chat' }),
      ]);

      this.panel = el('div', { class: 'richa-panel', role: 'dialog', 'aria-modal': 'false', 'aria-label': 'Richa, AI property assistant', hidden: true }, [
        el('div', { class: 'richa-head' }, [
          this.avatar('richa-head__img'),
          el('div', { class: 'richa-head__title' }, [
            el('strong', { text: 'Richa' }),
            el('span', { text: this.s.testing ? 'AI assistant · test mode' : 'AI property assistant' }),
          ]),
          this.lang,
          el('button', { type: 'button', class: 'richa-close', 'aria-label': 'Close chat', onclick: () => this.close(), text: '×' }),
        ]),
        this.consent,
        this.log,
        this.suggestions,
        this.form,
        contact,
      ]);
      // Esc closes the chat wherever the focus is.
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !this.panel.hidden) { this.close(); } });

      // A link in the chat that opens a page of this site minimises the
      // chat, so the visitor sees that page (the chat is kept and can be
      // continued from the button). Call and WhatsApp links leave it open.
      this.log.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a) { return; }
        let url;
        try { url = new URL(a.href, window.location.href); } catch (err) { return; }
        if (url.origin !== window.location.origin) { return; }
        this.state.open = false;
        this.state.resume = true;
        this.save();
        // Same page (e.g. "#enquire"): just reveal it.
        if (url.pathname === window.location.pathname) { this.close(false); }
      });

      this.root = el('div', { class: 'richa' }, [this.bubble, this.launcher, this.panel]);
      document.body.appendChild(this.root);
      this.render();
    }

    teaser() {
      // After following a link from the chat: invite to continue.
      if (this.state.resume && this.state.conversation) {
        this.bubble.querySelector('.richa-teaser__text').textContent = 'Continue your chat with Richa';
        this.bubble.hidden = false;
        return;
      }
      try { if (sessionStorage.getItem('richa.teaser.hidden')) { return; } } catch (e) { /* ignore */ }
      this.teaserTimer = setTimeout(() => { if (this.panel.hidden) { this.bubble.hidden = false; } }, 4000);
    }

    // Phones: the chat is full screen, so the page behind must not scroll
    // (on iPhone it otherwise takes the touch scroll instead of the chat).
    isPhone() { return window.matchMedia('(max-width: 767px)').matches; }

    lockPage(lock) {
      const html = document.documentElement;
      if (lock && this.isPhone() && !html.classList.contains('richa-locked')) {
        this.lockedY = window.scrollY;
        html.classList.add('richa-locked');
        document.body.style.top = -this.lockedY + 'px';
      }
      else if (!lock && html.classList.contains('richa-locked')) {
        html.classList.remove('richa-locked');
        document.body.style.top = '';
        window.scrollTo(0, this.lockedY || 0);
      }
    }

    hideTeaser(remember) {
      clearTimeout(this.teaserTimer);
      this.bubble.hidden = true;
      if (remember) { try { sessionStorage.setItem('richa.teaser.hidden', '1'); } catch (e) { /* ignore */ } }
    }

    open(focus) {
      this.hideTeaser(true);
      this.panel.hidden = false;
      this.root.classList.add('is-open');
      this.launcher.setAttribute('aria-expanded', 'true');
      this.state.open = true;
      this.state.resume = false;
      this.save();
      this.lockPage(true);
      this.render();
      // On phones, focusing the input opens the keyboard over the answers:
      // only focus it on larger screens.
      if (focus && !this.isPhone()) { (this.state.conversation ? this.input : this.panel.querySelector('.richa-consent__ok')).focus(); }
    }

    close(focusLauncher = true) {
      this.panel.hidden = true;
      this.root.classList.remove('is-open');
      this.launcher.setAttribute('aria-expanded', 'false');
      this.state.open = false;
      this.save();
      this.lockPage(false);
      if (focusLauncher) { this.launcher.focus(); }
    }

    reset() {
      store.clear();
      this.state = { conversation: null, token: null, messages: [], language: this.state.language, open: true };
      this.save();
      this.render();
    }

    save() { store.set(this.state); }

    render() {
      const started = !!this.state.conversation;
      this.consent.hidden = started;
      this.log.hidden = !started;
      this.form.hidden = !started;
      this.log.textContent = '';
      this.state.messages.forEach((m) => this.log.appendChild(this.bubbleFor(m)));
      this.suggestions.textContent = '';
      const asked = this.state.messages.some((m) => m.role === 'user');
      this.suggestions.hidden = !started || asked;
      if (started && !asked) {
        (this.s.suggestions || []).forEach((q) => this.suggestions.appendChild(el('button', { type: 'button', class: 'richa-chip', onclick: () => this.send(q), text: q })));
      }
      this.scroll();
    }

    bubbleFor(m) {
      const wrap = el('div', { class: 'richa-msg richa-msg--' + m.role + (m.error ? ' richa-msg--error' : '') });
      const body = el('div', { class: 'richa-msg__body' });
      if (m.role === 'user') { body.textContent = m.text; }
      else { body.innerHTML = format(m.text); }
      wrap.appendChild(body);
      if (m.cards && m.cards.length) {
        const cards = el('div', { class: 'richa-cards' });
        m.cards.forEach((c) => {
          const url = safeUrl(c.url);
          if (!url) { return; }
          cards.appendChild(el('a', { class: 'richa-card', href: url }, [
            c.image && safeUrl(c.image) ? el('img', { src: safeUrl(c.image), alt: '', loading: 'lazy', width: 96, height: 72, onerror: (e) => e.target.remove() }) : null,
            el('span', { class: 'richa-card__text' }, [
              el('strong', { text: c.title }),
              el('span', { text: [c.city, c.price].filter(Boolean).join(' · ') }),
              c.size ? el('span', { text: c.size }) : null,
            ]),
          ]));
        });
        wrap.appendChild(cards);
      }
      return wrap;
    }

    // Show the start of Richa's latest answer (long answers with cards are
    // read from the top); otherwise the end of the conversation. Repeated
    // after images load, which changes the height.
    scroll() {
      const place = () => {
        const msgs = this.log.querySelectorAll('.richa-msg');
        const last = msgs[msgs.length - 1];
        if (last && last.classList.contains('richa-msg--assistant') && last.offsetHeight > this.log.clientHeight * 0.6) {
          this.log.scrollTop = last.offsetTop - this.log.offsetTop - 8;
        }
        else {
          this.log.scrollTop = this.log.scrollHeight;
        }
      };
      requestAnimationFrame(place);
      this.log.querySelectorAll('img').forEach((img) => { if (!img.complete) { img.addEventListener('load', place, { once: true }); } });
    }

    async post(url, body) {
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-Richa-Client': '1' },
        body: JSON.stringify(body),
      });
      let data = {};
      try { data = await res.json(); } catch (e) { /* not JSON */ }
      return { ok: res.ok, status: res.status, data };
    }

    async start() {
      const btn = this.panel.querySelector('.richa-consent__ok');
      btn.disabled = true;
      try {
        const r = await this.post(this.s.start, { consent: true, page: window.location.pathname });
        if (!r.ok) { throw new Error(r.data.message || 'error'); }
        this.state.conversation = r.data.conversation;
        this.state.token = r.data.token;
        this.state.messages = [{ role: 'assistant', text: r.data.reply }];
        this.save();
        this.render();
        if (!this.isPhone()) { this.input.focus(); }
      }
      catch (e) {
        this.consent.appendChild(el('p', { class: 'richa-error', role: 'alert', text: (e.message && e.message !== 'error' ? e.message : 'Richa is not available right now.') + ' Please call or WhatsApp our team.' }));
      }
      btn.disabled = false;
    }

    async send(text) {
      const message = (text || this.input.value).trim();
      if (!message || this.busy || !this.state.conversation) { return; }
      this.busy = true;
      this.input.value = '';
      // Phones: close the keyboard so the answer has the whole screen.
      if (this.isPhone()) { this.input.blur(); }
      this.input.style.height = 'auto';
      this.state.messages.push({ role: 'user', text: message });
      this.save();
      this.render();
      const typing = el('div', { class: 'richa-msg richa-msg--assistant richa-typing', 'aria-label': 'Richa is typing' }, [el('span'), el('span'), el('span')]);
      this.log.appendChild(typing);
      this.scroll();
      this.sendBtn.disabled = true;
      try {
        const r = await this.post(this.s.chat, {
          conversation: this.state.conversation,
          token: this.state.token,
          message: message,
          language: this.state.language,
          page: window.location.pathname,
        });
        if (r.status === 404) {
          this.state.conversation = null;
          this.state.messages = [];
          throw new Error(r.data.message || 'This chat has ended.');
        }
        if (!r.ok) { throw new Error(r.data.message || 'Something went wrong.'); }
        this.state.messages.push({ role: 'assistant', text: r.data.reply, cards: r.data.cards || [], error: !r.data.ok });
      }
      catch (e) {
        this.state.messages.push({ role: 'assistant', error: true, text: (e.message || 'Something went wrong.') + (this.s.phone ? ' You can also call or WhatsApp ' + this.s.phone + '.' : '') });
      }
      this.state.messages = this.state.messages.slice(-60);
      this.busy = false;
      this.sendBtn.disabled = false;
      this.save();
      this.render();
      // Phones: keep the keyboard closed so the answer is visible.
      if (!this.isPhone()) { this.input.focus(); }
    }
  }
})(Drupal, drupalSettings, once);
