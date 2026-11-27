/*
 * social.js — people features for user/search.php, user/profile.php and the "People you may know" aside.
 *
 *   button[data-follow=ID][data-follow-url][data-follow-name]   Follow / Following toggle (POST, CSRF)
 *   form#sf-search[data-search-url]                             live search, results rendered with textContent
 *   button[data-people-url][data-people-title]                  opens #sf-people-modal with a followers/following list
 *
 * Every button for the same person updates together, and a "sf:follow" event
 * ({id, following, followers}) is fired on document so pages can update counts.
 * Loaded with defer, after sf.js and the Bootstrap bundle.
 */
(function () {
    'use strict';

    var SF = window.SF || { toast: function (m) { window.alert(m); } };

    function readJson(res) {
        var ct = res.headers.get('content-type') || '';
        // InfinityFree's anti-bot page can answer with HTML instead of JSON.
        if (ct.indexOf('application/json') === -1) throw new Error('not json');
        return res.json().then(function (data) { return { ok: res.ok, data: data }; });
    }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    function icon(name) {
        var i = el('i', 'bi ' + name);
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    /* ------------------------------------------------------------ follow / unfollow */
    function paintFollow(btn, following) {
        btn.textContent = following ? 'Following' : 'Follow';
        btn.setAttribute('aria-pressed', following ? 'true' : 'false');
        btn.classList.toggle('sf-btn--primary', !following);
        btn.classList.toggle('sf-btn--secondary', following);
    }

    function followButton(id, following, name, url) {
        var b = el('button', 'sf-btn sf-btn--sm');
        b.type = 'button';
        b.setAttribute('data-follow', String(id));
        b.setAttribute('data-follow-url', url);
        b.setAttribute('data-follow-name', name);
        paintFollow(b, following);
        return b;
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest && ev.target.closest('button[data-follow]');
        if (!btn || btn.disabled) return;
        ev.preventDefault();
        var id = btn.getAttribute('data-follow');
        var name = btn.getAttribute('data-follow-name') || 'this member';
        var same = document.querySelectorAll('button[data-follow="' + CSS.escape(id) + '"]');
        same.forEach(function (b) { b.disabled = true; });

        var body = new URLSearchParams();
        body.set('follow_action', '1');
        body.set('user_id', id);
        body.set('csrf_token', window.CSRF_TOKEN || (document.querySelector('meta[name=csrf-token]') || {}).content || '');

        fetch(btn.getAttribute('data-follow-url'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        })
            .then(readJson)
            .then(function (r) {
                if (!r.data || !r.data.success) {
                    SF.toast((r.data && r.data.error) || ('Could not change whether you follow ' + name + '. Refresh the page and try again.'), 'error');
                    return;
                }
                var following = r.data.status === 'followed';
                same.forEach(function (b) { paintFollow(b, following); });
                SF.toast((following ? 'Followed ' : 'Unfollowed ') + name);
                document.dispatchEvent(new CustomEvent('sf:follow', {
                    detail: { id: parseInt(id, 10), following: following, followers: r.data.followers }
                }));
            })
            .catch(function () {
                SF.toast('Could not reach the server, so nothing changed. Check your connection and try again.', 'error');
            })
            .then(function () { same.forEach(function (b) { b.disabled = false; }); });
    });

    /* ------------------------------------------------------------ person rows (search + lists) */
    function personRow(u, opts) {
        var name = ((u.first_name || '') + ' ' + (u.last_name || '')).trim() || 'Unnamed member';
        var li = el('li', 'sf-person');

        var pic = el('a');
        pic.href = u.profile_url;
        pic.tabIndex = -1;
        pic.setAttribute('aria-hidden', 'true');
        var img = el('img', 'sf-avatar sf-avatar--md');
        img.src = u.profile_pic;
        img.alt = '';
        img.width = 44; img.height = 44;
        img.loading = 'lazy';
        pic.appendChild(img);

        var main = el('div', 'sf-list__main');
        var link = el('a', 'sf-list__title sf-name', name);
        link.href = u.profile_url;
        main.appendChild(link);
        if (opts.withBio) main.appendChild(el('span', 'sf-list__sub', u.bio ? u.bio : 'No bio yet'));

        var actions = el('div', 'sf-person__actions');
        if (u.message_url) {
            var msg = el('a', 'sf-btn sf-btn--quiet sf-btn--sm');
            msg.href = u.message_url;
            msg.setAttribute('aria-label', 'Message ' + name);
            msg.appendChild(icon('bi-chat'));
            msg.appendChild(el('span', 'sf-person__label', 'Message'));
            actions.appendChild(msg);
        }
        if (opts.followUrl && typeof u.is_following === 'boolean') {
            actions.appendChild(followButton(u.id, u.is_following, name, opts.followUrl));
        }
        li.appendChild(pic); li.appendChild(main); li.appendChild(actions);
        return li;
    }

    function emptyState(iconName, title, text, btnLabel, btnHref, onClick) {
        var box = el('div', 'sf-empty');
        var ic = el('div', 'sf-empty__icon');
        ic.appendChild(icon(iconName));
        box.appendChild(ic);
        box.appendChild(el('div', 'sf-empty__title', title));
        box.appendChild(el('p', null, text));
        if (btnLabel) {
            var a = el('a', 'sf-btn sf-btn--secondary', btnLabel);
            a.href = btnHref;
            if (onClick) a.addEventListener('click', onClick);
            box.appendChild(a);
        }
        return box;
    }

    function errorAlert(text) {
        var box = el('div', 'sf-alert sf-alert--error');
        box.setAttribute('role', 'alert');
        box.appendChild(icon('bi-exclamation-circle'));
        box.appendChild(el('div', null, text));
        return box;
    }

    /* ------------------------------------------------------------ live search */
    function initSearch() {
        var form = document.getElementById('sf-search');
        if (!form) return;
        var input = form.querySelector('input[name=q]');
        var out = document.getElementById('sf-results');
        var title = document.getElementById('sf-results-title');
        var section = out.closest('section');
        var searchUrl = form.getAttribute('data-search-url');
        var followUrl = form.getAttribute('data-follow-url');
        var controller = null, timer = null, last = input.value.trim();

        function clear(ev) {
            if (ev) ev.preventDefault();
            input.value = '';
            run('');
            input.focus();
        }

        function render(list, q) {
            out.textContent = '';
            title.textContent = q ? 'People matching ‘' + q + '’' : 'People you may know';
            if (!Array.isArray(list)) {
                out.appendChild(errorAlert((list && list.error) || 'Search did not load. Refresh the page and try again.'));
                return;
            }
            if (!list.length) {
                out.appendChild(q
                    ? emptyState('bi-search', 'No one matches ‘' + q + '’', 'Check the spelling, or try just a first or last name.', 'Clear search', form.action, clear)
                    : emptyState('bi-people', 'No suggestions right now', 'You already follow everyone we could suggest. Type a name above to find someone specific.', null));
                return;
            }
            var ul = el('ul', 'sf-list sf-people');
            list.forEach(function (u) { ul.appendChild(personRow(u, { withBio: true, followUrl: followUrl })); });
            out.appendChild(ul);
        }

        function run(q) {
            last = q;
            if (controller) controller.abort();
            controller = window.AbortController ? new AbortController() : null;
            section.setAttribute('aria-busy', 'true');
            try {
                var u = new URL(window.location.href);
                if (q) u.searchParams.set('q', q); else u.searchParams.delete('q');
                window.history.replaceState(null, '', u.toString());
                document.title = (q ? 'Search: ' + q : 'Search') + document.title.replace(/^.*?( \| [^|]+)$/, '$1');
            } catch (err) { /* old browser: URL stays as it is */ }
            fetch(searchUrl + '&q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller ? controller.signal : undefined
            })
                .then(readJson)
                .then(function (r) { render(r.data, q); })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    out.textContent = '';
                    out.appendChild(errorAlert('Search did not load. Check your connection, then type again.'));
                })
                .then(function () { section.setAttribute('aria-busy', 'false'); });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (q === last) return;
            timer = setTimeout(function () { run(q); }, 250);
        });
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            clearTimeout(timer);
            run(input.value.trim());
        });
        out.addEventListener('click', function (ev) {
            var a = ev.target.closest('[data-search-clear]');
            if (a) clear(ev);
        });
    }

    /* ------------------------------------------------------------ followers / following modal */
    function initPeopleModal() {
        var modalEl = document.getElementById('sf-people-modal');
        if (!modalEl || !window.bootstrap) return;
        var titleEl = modalEl.querySelector('.modal-title');
        var body = modalEl.querySelector('.modal-body');

        document.addEventListener('click', function (ev) {
            var btn = ev.target.closest('[data-people-url]');
            if (!btn) return;
            ev.preventDefault();
            titleEl.textContent = btn.getAttribute('data-people-title') || 'People';
            body.textContent = '';
            var sk = el('ul', 'sf-list sf-people');
            for (var i = 0; i < 3; i++) {
                var li = el('li');
                li.appendChild(el('span', 'sf-skel sf-skel--circle sf-avatar sf-avatar--md'));
                var line = el('span', 'sf-skel sf-grow');
                line.style.height = '14px';
                li.appendChild(line);
                sk.appendChild(li);
            }
            body.appendChild(sk);
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();

            fetch(btn.getAttribute('data-people-url'), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(readJson)
                .then(function (r) {
                    body.textContent = '';
                    var d = r.data || {};
                    if (!d.success) {
                        body.appendChild(errorAlert(d.error || 'This list did not load. Close it and try again.'));
                        return;
                    }
                    if (!d.users.length) {
                        var p = el('p', 'sf-muted', btn.getAttribute('data-people-empty') || 'No one here yet.');
                        p.style.margin = '8px 0 12px';
                        body.appendChild(p);
                        return;
                    }
                    var ul = el('ul', 'sf-list sf-people');
                    d.users.forEach(function (u) { ul.appendChild(personRow(u, { withBio: false })); });
                    body.appendChild(ul);
                })
                .catch(function () {
                    body.textContent = '';
                    body.appendChild(errorAlert('This list did not load. Check your connection, then open it again.'));
                });
        });
    }

    /* ------------------------------------------------------------ profile page */
    function initProfile() {
        var head = document.querySelector('.sf-profile[data-profile-id]');
        if (head) {
            var pid = parseInt(head.getAttribute('data-profile-id'), 10);
            document.addEventListener('sf:follow', function (ev) {
                var d = ev.detail || {};
                if (d.id !== pid) return;
                // A private profile unlocks (or locks) its posts: reload to show the right content.
                if (document.querySelector('[data-reload-on-follow]')) { setTimeout(function () { window.location.reload(); }, 700); return; }
                if (typeof d.followers === 'number') {
                    document.querySelectorAll('[data-followers-count]').forEach(function (n) { n.textContent = String(d.followers); });
                    document.querySelectorAll('[data-followers-word]').forEach(function (n) { n.textContent = d.followers === 1 ? 'follower' : 'followers'; });
                }
            });
        }

        // Edit modal: reopen after a failed save, preview a chosen photo.
        var edit = document.querySelector('.modal[data-sf-open]');
        if (edit && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(edit).show();
        var input = document.querySelector('[data-photo-input]');
        var preview = document.querySelector('[data-photo-preview]');
        if (input && preview && window.URL && URL.createObjectURL) {
            var original = preview.src, obj = null;
            input.addEventListener('change', function () {
                if (obj) { URL.revokeObjectURL(obj); obj = null; }
                var f = input.files && input.files[0];
                if (f && /^image\/(jpeg|png|gif|webp)$/.test(f.type)) {
                    obj = URL.createObjectURL(f);
                    preview.src = obj;
                } else {
                    preview.src = original;
                }
            });
        }
    }

    initSearch();
    initPeopleModal();
    initProfile();
})();
