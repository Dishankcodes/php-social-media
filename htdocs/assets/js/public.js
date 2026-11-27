/* public.js — small enhancements for SocialFlow's public pages. No dependencies besides Bootstrap. */
(function () {
    'use strict';

    var KEY = 'sf-theme';
    var root = document.documentElement;

    function stored() {
        try { return localStorage.getItem(KEY); } catch (err) { return null; }
    }
    function store(v) {
        try { localStorage.setItem(KEY, v); } catch (err) { /* storage unavailable: ignore */ }
    }
    function systemTheme() {
        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
    }
    function apply(theme) {
        root.setAttribute('data-theme', theme);
        root.setAttribute('data-bs-theme', theme);
        var next = theme === 'dark' ? 'light' : 'dark';
        document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-label', 'Switch to ' + next + ' theme');
            btn.setAttribute('title', 'Switch to ' + next + ' theme');
            var icon = btn.querySelector('[data-theme-icon]');
            if (icon) icon.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
        });
    }

    var initial = stored();
    apply(initial === 'light' || initial === 'dark' ? initial : systemTheme());

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-theme-toggle]');
        if (!btn) return;
        var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        apply(next);
        store(next);
    });

    // Follow the OS setting while the visitor has not chosen a theme themselves.
    if (window.matchMedia) {
        var mq = window.matchMedia('(prefers-color-scheme: dark)');
        var onChange = function () { if (!stored()) apply(systemTheme()); };
        if (mq.addEventListener) mq.addEventListener('change', onChange);
        else if (mq.addListener) mq.addListener(onChange);
    }

    // Close the mobile menu after following an in-page link.
    document.querySelectorAll('#pubNav a[href*="#"]').forEach(function (a) {
        a.addEventListener('click', function () {
            var nav = document.getElementById('pubNav');
            if (nav && nav.classList.contains('show') && window.bootstrap) {
                window.bootstrap.Collapse.getOrCreateInstance(nav).hide();
            }
        });
    });

    // Table of contents: highlight the section currently in view.
    var toc = document.querySelector('.pub-toc');
    if (toc && 'IntersectionObserver' in window) {
        var links = {};
        toc.querySelectorAll('a[href^="#"]').forEach(function (a) {
            var id = decodeURIComponent(a.getAttribute('href').slice(1));
            if (id) links[id] = a;
        });
        var targets = Object.keys(links).map(function (id) { return document.getElementById(id); }).filter(Boolean);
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
        targets.forEach(function (t) { io.observe(t); });
    }
})();
