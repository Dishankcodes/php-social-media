/*
 * sf.js — SocialFlow UI helpers. No dependencies; uses the Bootstrap bundle for modals when present.
 *
 *   SF.toast('Post published')            // type: 'ok' (default) | 'error' | 'info'
 *   SF.confirm('Delete this post?', 'Delete post').then(function (yes) { ... });
 *
 * Declarative hooks (no JS needed in pages):
 *   [data-theme-toggle]                    button that flips light/dark (stored in localStorage 'sf-theme')
 *   [data-sf-menu][aria-controls=ID]       button that opens the .sf-menu with that id (keyboard accessible)
 *   textarea[data-autogrow]                grows with its content
 *   form[data-sf-confirm="Question?"]      asks before submitting (data-sf-confirm-label="Delete post")
 *   button/a[data-sf-confirm]              same, for a single button or link
 *   [data-sf-compose]                      "New post" link: focuses #composer on pages that have one
 *   [data-unread-badge]                    filled from <body data-count-url> every 30s
 *   [data-unread-msg-badge]                filled from <body data-msg-count-url> (optional)
 */
(function () {
    'use strict';

    var SF = window.SF = window.SF || {};
    var root = document.documentElement;
    var THEME_KEY = 'sf-theme';

    /* ------------------------------------------------------------ theme */
    function storedTheme() {
        try { return localStorage.getItem(THEME_KEY); } catch (err) { return null; }
    }
    function storeTheme(v) {
        try { localStorage.setItem(THEME_KEY, v); } catch (err) { /* storage blocked: theme lasts for this page only */ }
    }
    function systemTheme() {
        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }
    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        root.setAttribute('data-bs-theme', theme);
        var next = theme === 'dark' ? 'light' : 'dark';
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-label', 'Switch to ' + next + ' theme');
            if (!btn.hasAttribute('data-theme-keep-title')) btn.setAttribute('title', 'Switch to ' + next + ' theme');
            var icon = btn.querySelector('[data-theme-icon]');
            if (icon) icon.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
            var label = btn.querySelector('[data-theme-label]');
            if (label) label.textContent = next === 'dark' ? 'Dark theme' : 'Light theme';
        });
    }
    SF.setTheme = function (theme) { applyTheme(theme); storeTheme(theme); };

    var initial = storedTheme();
    applyTheme(initial === 'light' || initial === 'dark' ? initial : systemTheme());

    if (window.matchMedia) {
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        var onScheme = function () { if (!storedTheme()) applyTheme(systemTheme()); };
        if (mq.addEventListener) mq.addEventListener('change', onScheme);
        else if (mq.addListener) mq.addListener(onScheme);
    }

    /* ------------------------------------------------------------ toasts */
    function toastHost() {
        var host = document.querySelector('.sf-toasts');
        if (!host) {
            host = document.createElement('div');
            host.className = 'sf-toasts';
            document.body.appendChild(host);
        }
        if (!host.hasAttribute('aria-live')) {
            host.setAttribute('role', 'status');
            host.setAttribute('aria-live', 'polite');
        }
        return host;
    }

    SF.toast = function (message, type) {
        type = type === 'error' || type === 'info' ? type : 'ok';
        var icons = { ok: 'bi-check-circle-fill', error: 'bi-exclamation-circle-fill', info: 'bi-info-circle-fill' };
        var el = document.createElement('div');
        el.className = 'sf-toast sf-toast--' + type;
        var icon = document.createElement('i');
        icon.className = 'bi ' + icons[type] + ' sf-toast__icon';
        icon.setAttribute('aria-hidden', 'true');
        var msg = document.createElement('div');
        msg.className = 'sf-toast__msg';
        msg.textContent = String(message == null ? '' : message);
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'sf-toast__close';
        close.setAttribute('aria-label', 'Dismiss');
        close.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        el.appendChild(icon); el.appendChild(msg); el.appendChild(close);

        var timer = null;
        function dismiss() {
            if (timer) clearTimeout(timer);
            el.classList.add('is-leaving');
            setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 220);
        }
        close.addEventListener('click', dismiss);
        el.addEventListener('mouseenter', function () { if (timer) clearTimeout(timer); });
        el.addEventListener('mouseleave', function () { timer = setTimeout(dismiss, 3000); });

        var host = toastHost();
        host.appendChild(el);
        while (host.children.length > 3) host.removeChild(host.firstChild);
        timer = setTimeout(dismiss, type === 'error' ? 8000 : 5000);
        return { dismiss: dismiss };
    };

    /* ------------------------------------------------------------ confirm dialog */
    SF.confirm = function (message, confirmLabel, opts) {
        opts = opts || {};
        confirmLabel = confirmLabel || 'Confirm';
        if (!window.bootstrap || !window.bootstrap.Modal) {
            return Promise.resolve(window.confirm(message));
        }
        return new Promise(function (resolve) {
            var id = 'sf-confirm-' + Date.now();
            var wrap = document.createElement('div');
            wrap.className = 'modal fade';
            wrap.id = id;
            wrap.tabIndex = -1;
            wrap.setAttribute('aria-labelledby', id + '-title');
            wrap.setAttribute('aria-modal', 'true');
            wrap.setAttribute('role', 'dialog');
            wrap.innerHTML =
                '<div class="modal-dialog modal-dialog-centered" style="max-width:420px">' +
                  '<div class="modal-content">' +
                    '<div class="modal-header"><h2 class="modal-title" id="' + id + '-title"></h2></div>' +
                    '<div class="modal-body"><p class="sf-muted" style="margin:0"></p></div>' +
                    '<div class="modal-footer">' +
                      '<button type="button" class="sf-btn sf-btn--quiet" data-sf-cancel>Cancel</button>' +
                      '<button type="button" class="sf-btn ' + (opts.danger === false ? 'sf-btn--primary' : 'sf-btn--danger sf-btn--solid') + '" data-sf-ok></button>' +
                    '</div>' +
                  '</div>' +
                '</div>';
            wrap.querySelector('.modal-title').textContent = opts.title || message;
            var body = wrap.querySelector('.modal-body p');
            if (opts.title) body.textContent = message; else wrap.querySelector('.modal-body').remove();
            wrap.querySelector('[data-sf-ok]').textContent = confirmLabel;
            document.body.appendChild(wrap);

            var answer = false;
            var modal = new window.bootstrap.Modal(wrap);
            wrap.querySelector('[data-sf-ok]').addEventListener('click', function () { answer = true; modal.hide(); });
            wrap.querySelector('[data-sf-cancel]').addEventListener('click', function () { modal.hide(); });
            wrap.addEventListener('shown.bs.modal', function () { wrap.querySelector('[data-sf-cancel]').focus(); });
            wrap.addEventListener('hidden.bs.modal', function () {
                modal.dispose();
                wrap.remove();
                resolve(answer);
            });
            modal.show();
        });
    };

    // Declarative confirm on forms and buttons/links.
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.hasAttribute || !form.hasAttribute('data-sf-confirm') || form.__sfConfirmed) return;
        ev.preventDefault();
        var submitter = ev.submitter || null;
        SF.confirm(form.getAttribute('data-sf-confirm'), form.getAttribute('data-sf-confirm-label') || 'Confirm').then(function (yes) {
            if (!yes) return;
            form.__sfConfirmed = true;
            if (form.requestSubmit) form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            else form.submit();
            form.__sfConfirmed = false;
        });
    }, true);
    document.addEventListener('click', function (ev) {
        var el = ev.target.closest && ev.target.closest('a[data-sf-confirm], button[data-sf-confirm]:not([type="submit"])');
        if (!el || el.__sfConfirmed) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        SF.confirm(el.getAttribute('data-sf-confirm'), el.getAttribute('data-sf-confirm-label') || 'Confirm').then(function (yes) {
            if (!yes) return;
            if (el.tagName === 'A' && el.href) { window.location.href = el.href; return; }
            el.__sfConfirmed = true;
            el.click();
            el.__sfConfirmed = false;
        });
    }, true);
    // Submit buttons with data-sf-confirm inside a form without one.
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest && ev.target.closest('button[type="submit"][data-sf-confirm]');
        if (!btn || btn.__sfConfirmed || !btn.form) return;
        ev.preventDefault();
        SF.confirm(btn.getAttribute('data-sf-confirm'), btn.getAttribute('data-sf-confirm-label') || 'Confirm').then(function (yes) {
            if (!yes) return;
            btn.__sfConfirmed = true;
            btn.click();
            btn.__sfConfirmed = false;
        });
    }, true);

    /* ------------------------------------------------------------ menus */
    function menuOf(btn) { return document.getElementById(btn.getAttribute('aria-controls') || ''); }
    function items(menu) {
        return Array.prototype.slice.call(menu.querySelectorAll('[role="menuitem"], .sf-menu__item'))
            .filter(function (it) { return !it.disabled && it.offsetParent !== null; });
    }
    var openBtn = null;
    function closeMenu(focusButton) {
        if (!openBtn) return;
        var m = menuOf(openBtn);
        if (m) m.hidden = true;
        openBtn.setAttribute('aria-expanded', 'false');
        if (focusButton) openBtn.focus();
        openBtn = null;
    }
    function openMenu(btn, focusWhich) {
        if (openBtn && openBtn !== btn) closeMenu(false);
        var m = menuOf(btn);
        if (!m) return;
        m.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        openBtn = btn;
        var list = items(m);
        if (focusWhich === 'last' && list.length) list[list.length - 1].focus();
        else if (focusWhich && list.length) list[0].focus();
    }
    function initMenus(scope) {
        (scope || document).querySelectorAll('[data-sf-menu]').forEach(function (btn) {
            btn.setAttribute('aria-haspopup', 'menu');
            if (!btn.hasAttribute('aria-expanded')) btn.setAttribute('aria-expanded', 'false');
            var m = menuOf(btn);
            if (m) {
                m.setAttribute('role', 'menu');
                m.hidden = true;
                m.querySelectorAll('.sf-menu__item').forEach(function (it) {
                    if (!it.hasAttribute('role')) it.setAttribute('role', 'menuitem');
                });
            }
        });
    }
    SF.initMenus = initMenus;

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-sf-menu]');
        if (btn) {
            ev.preventDefault();
            if (openBtn === btn) closeMenu(false); else openMenu(btn, ev.detail === 0 ? 'first' : null);
            return;
        }
        if (openBtn) {
            var m = menuOf(openBtn);
            var item = ev.target.closest('.sf-menu__item, [role="menuitem"]');
            if (m && item && m.contains(item)) { closeMenu(false); return; }
            if (!m || !m.contains(ev.target)) closeMenu(false);
        }
    });
    document.addEventListener('keydown', function (ev) {
        var btn = ev.target.closest && ev.target.closest('[data-sf-menu]');
        if (btn && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp')) {
            ev.preventDefault();
            openMenu(btn, ev.key === 'ArrowUp' ? 'last' : 'first');
            return;
        }
        if (!openBtn) return;
        var m = menuOf(openBtn);
        if (ev.key === 'Escape') { ev.preventDefault(); closeMenu(true); return; }
        if (!m || !m.contains(ev.target)) return;
        var list = items(m);
        var i = list.indexOf(document.activeElement);
        if (ev.key === 'ArrowDown') { ev.preventDefault(); list[(i + 1) % list.length].focus(); }
        else if (ev.key === 'ArrowUp') { ev.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
        else if (ev.key === 'Home') { ev.preventDefault(); list[0].focus(); }
        else if (ev.key === 'End') { ev.preventDefault(); list[list.length - 1].focus(); }
        else if (ev.key === 'Tab') { closeMenu(false); }
    });

    /* ------------------------------------------------------------ textareas */
    function grow(t) {
        t.style.height = 'auto';
        t.style.height = (t.scrollHeight + 2) + 'px';
    }
    document.addEventListener('input', function (ev) {
        if (ev.target.matches && ev.target.matches('textarea[data-autogrow]')) grow(ev.target);
    });
    SF.autogrow = function (scope) {
        (scope || document).querySelectorAll('textarea[data-autogrow]').forEach(grow);
    };

    /* ------------------------------------------------------------ "New post" focuses the composer when there is one */
    document.addEventListener('click', function (ev) {
        var a = ev.target.closest('[data-sf-compose]');
        if (!a) return;
        var c = document.getElementById('composer');
        if (!c) return;
        ev.preventDefault();
        c.scrollIntoView({ block: 'center' });
        c.focus({ preventScroll: true });
    });

    /* ------------------------------------------------------------ unread badges */
    function setBadges(selector, n) {
        n = Math.max(0, parseInt(n, 10) || 0);
        document.querySelectorAll(selector).forEach(function (b) {
            if (n === 0) { b.hidden = true; b.textContent = ''; return; }
            b.hidden = false;
            b.textContent = n > 99 ? '99+' : String(n);
            var sr = document.createElement('span');
            sr.className = 'sf-visually-hidden';
            sr.textContent = ' unread';
            b.appendChild(sr);
        });
    }
    SF.setUnread = function (n) { setBadges('[data-unread-badge]', n); };

    function poller(url, selector) {
        var stopped = false, busy = false;
        function tick() {
            if (stopped || busy || document.hidden) return;
            busy = true;
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) {
                    if (r.status === 401 || r.status === 403 || r.status === 404) { stopped = true; return null; }
                    return r.ok ? r.json() : null;
                })
                .then(function (d) { if (d && d.success) setBadges(selector, d.unread); })
                .catch(function () { /* offline: try again next tick */ })
                .then(function () { busy = false; });
        }
        setInterval(tick, 30000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
        tick();
    }

    function ready(fn) {
        if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn);
    }

    ready(function () {
        applyTheme(root.getAttribute('data-theme') || systemTheme());
        initMenus();
        SF.autogrow();
        var b = document.body;
        if (b.getAttribute('data-count-url')) poller(b.getAttribute('data-count-url'), '[data-unread-badge]');
        if (b.getAttribute('data-msg-count-url')) poller(b.getAttribute('data-msg-count-url'), '[data-unread-msg-badge]');

        // Theme toggle (bound after menus so it also works inside a menu).
        document.addEventListener('click', function (ev) {
            var t = ev.target.closest('[data-theme-toggle]');
            if (!t) return;
            SF.setTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
        });

        /* Public pages: close the mobile menu after an in-page link; highlight the TOC section in view. */
        document.querySelectorAll('#pubNav a[href*="#"]').forEach(function (a) {
            a.addEventListener('click', function () {
                var nav = document.getElementById('pubNav');
                if (nav && nav.classList.contains('show') && window.bootstrap) {
                    window.bootstrap.Collapse.getOrCreateInstance(nav).hide();
                }
            });
        });
        var toc = document.querySelector('.pub-toc');
        if (toc && 'IntersectionObserver' in window) {
            var links = {};
            toc.querySelectorAll('a[href^="#"]').forEach(function (a) {
                var id = decodeURIComponent(a.getAttribute('href').slice(1));
                if (id) links[id] = a;
            });
            var setCurrent = function (id) {
                Object.keys(links).forEach(function (k) {
                    links[k].classList.toggle('is-current', k === id);
                    if (k === id) links[k].setAttribute('aria-current', 'true');
                    else links[k].removeAttribute('aria-current');
                });
            };
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) setCurrent(en.target.id); });
            }, { rootMargin: '-90px 0px -65% 0px', threshold: 0 });
            Object.keys(links).forEach(function (id) { var t = document.getElementById(id); if (t) io.observe(t); });
        }
    });
})();

/* --------------------------------------------------------------------------
   Sign-in forms (auth shell): show/hide password, Caps Lock hint, busy state.
   Applies to every password field and POST form inside .sf-auth.
   -------------------------------------------------------------------------- */
(function () {
    'use strict';
    function enhancePassword(input) {
        if (input.dataset.sfPw) return;
        input.dataset.sfPw = '1';
        var wrap = document.createElement('div');
        wrap.className = 'sf-pw';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sf-pw__toggle';
        btn.setAttribute('aria-controls', input.id || '');
        btn.setAttribute('aria-pressed', 'false');
        btn.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Show password</span>';
        wrap.appendChild(btn);
        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            btn.querySelector('span').textContent = show ? 'Hide password' : 'Show password';
            input.focus();
        });

        var hint = document.createElement('p');
        hint.className = 'sf-help sf-pw__caps';
        hint.hidden = true;
        hint.setAttribute('role', 'status');
        hint.innerHTML = '<i class="bi bi-capslock-fill" aria-hidden="true"></i> Caps Lock is on';
        wrap.insertAdjacentElement('afterend', hint);
        var check = function (e) {
            if (e.getModifierState) hint.hidden = !e.getModifierState('CapsLock');
        };
        input.addEventListener('keydown', check);
        input.addEventListener('keyup', check);
        input.addEventListener('blur', function () { hint.hidden = true; });
    }

    function enhanceForm(form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.sfBusy === '1') { e.preventDefault(); return; }
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
            form.dataset.sfBusy = '1';
            var btn = e.submitter || form.querySelector('[type=submit]');
            if (btn) {
                // aria-disabled, not disabled: a disabled submit button would drop its name/value
                // (e.g. user_login=1) from the request and the server would ignore the form.
                btn.setAttribute('aria-disabled', 'true');
                btn.classList.add('is-busy');
                var label = btn.getAttribute('data-busy-label') || 'Please wait…';
                btn.dataset.sfLabel = btn.innerHTML;
                btn.textContent = label;
            }
            // If the browser comes back to this page (back button), make the form usable again.
            window.addEventListener('pageshow', function () {
                form.dataset.sfBusy = '';
                if (btn && btn.dataset.sfLabel) {
                    btn.innerHTML = btn.dataset.sfLabel;
                    btn.removeAttribute('aria-disabled');
                    btn.classList.remove('is-busy');
                }
            }, { once: true });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var shell = document.querySelector('.sf-auth');
        if (!shell) return;
        shell.querySelectorAll('input[type=password]').forEach(enhancePassword);
        shell.querySelectorAll('form[method=post], form[method=POST]').forEach(enhanceForm);
    });
})();
