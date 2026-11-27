/* static_site.js — theme toggle (remembered per browser) + accessible sidebar for public pages. */
(function () {
    var KEY = 'sf-theme';
    var body = document.body;
    var btn = document.getElementById('themeToggle');

    function apply(theme) {
        var dark = theme !== 'light';
        body.classList.toggle('dark-mode', dark);
        body.classList.toggle('light-mode', !dark);
        if (btn) {
            // \u escapes keep the icons correct even if the server sends this file without a UTF-8 charset.
            btn.textContent = dark ? '☀ Light Mode' : '🌙 Dark Mode';
        }
    }

    var saved = null;
    try { saved = localStorage.getItem(KEY); } catch (e) { /* storage may be blocked */ }
    apply(saved || 'dark');

    if (btn) {
        btn.addEventListener('click', function () {
            var next = body.classList.contains('dark-mode') ? 'light' : 'dark';
            apply(next);
            try { localStorage.setItem(KEY, next); } catch (e) { /* ignore */ }
        });
    }

    var sidebar = document.getElementById('sidebar');
    var toggle = document.getElementById('sidebarToggle');
    if (!sidebar || !toggle) return;

    function setOpen(open) {
        sidebar.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            var first = sidebar.querySelector('a, button');
            if (first) first.focus();
        }
    }

    toggle.addEventListener('click', function (ev) {
        ev.stopPropagation();
        setOpen(!sidebar.classList.contains('open'));
    });
    var closeBtn = sidebar.querySelector('.sf-close');
    if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); toggle.focus(); });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && sidebar.classList.contains('open')) { setOpen(false); toggle.focus(); }
    });
    document.addEventListener('click', function (ev) {
        if (sidebar.classList.contains('open') && !sidebar.contains(ev.target) && ev.target !== toggle) setOpen(false);
    });
})();
