/* help.js — Help centre: client-side search filter and opening linked questions. No dependencies. */
(function () {
    'use strict';

    var form = document.getElementById('help-search-form');
    var input = document.getElementById('help-search');
    var status = document.getElementById('help-search-status');
    var empty = document.getElementById('help-no-results');
    var groups = Array.prototype.slice.call(document.querySelectorAll('[data-help-group]'));
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-help-group] details'));

    function norm(s) {
        return (s || '').toLowerCase().replace(/\s+/g, ' ').trim();
    }

    // Cache searchable text (question + answer + section title).
    items.forEach(function (d) {
        var group = d.closest('[data-help-group]');
        var title = group ? group.querySelector('h2') : null;
        d._helpText = norm((title ? title.textContent : '') + ' ' + d.textContent);
    });

    function filter() {
        var q = norm(input.value);
        var words = q ? q.split(' ') : [];
        var shown = 0;

        items.forEach(function (d) {
            var match = words.every(function (w) { return d._helpText.indexOf(w) !== -1; });
            d.hidden = !match;
            if (match) shown++;
            if (q && match && !d.open) {
                d.open = true;
                d.setAttribute('data-opened-by-search', '');
            } else if (!q && d.hasAttribute('data-opened-by-search')) {
                d.open = false;
                d.removeAttribute('data-opened-by-search');
            }
        });

        groups.forEach(function (g) {
            var any = g.querySelector('details:not([hidden])') !== null;
            g.hidden = !any;
            var h = g.querySelector('h2');
            var tocItem = h ? document.querySelector('[data-help-toc="' + h.id + '"]') : null;
            if (tocItem) tocItem.hidden = !any;
        });

        if (empty) empty.hidden = !(q && shown === 0);
        if (status) {
            status.textContent = !q ? '' :
                (shown === 0 ? 'No matching questions.' : shown + (shown === 1 ? ' matching question.' : ' matching questions.'));
        }
    }

    if (form && input) {
        form.hidden = false;
        form.addEventListener('submit', function (ev) { ev.preventDefault(); filter(); });
        input.addEventListener('input', filter);
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && input.value) { input.value = ''; filter(); }
        });
    }

    // Open a question when the address points at it (e.g. help.php#delete-account).
    function openFromHash() {
        var id = decodeURIComponent((location.hash || '').slice(1));
        if (!id) return;
        var el = document.getElementById(id);
        if (el && el.tagName === 'DETAILS') {
            if (input && input.value) { input.value = ''; filter(); }
            el.open = true;
            // Leave room for the sticky header.
            window.scrollTo(0, el.getBoundingClientRect().top + window.pageYOffset - 96);
        }
    }
    window.addEventListener('hashchange', openFromHash);
    openFromHash();
    // The browser's own jump to the #target happens after this script; correct the offset afterwards.
    window.addEventListener('load', function () { setTimeout(openFromHash, 0); });
})();
