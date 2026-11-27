/*
 * feed.js — posts on the thread: composer, like, comment, delete comment, edit, delete,
 * share, publish draft, "Show older posts" and Follow in the suggestions panel.
 * Loaded by feed_client_script() (includes/feed_lib.php) with:
 *   data-endpoint  URL every action POSTs to (user/post.php)
 *   data-feed-url  the feed, where the post page returns after a delete
 * All server text is put into the page with textContent. The only HTML inserted is
 * markup rendered (and escaped) by feed_render_post() on this site.
 */
(function () {
    'use strict';
    var script = document.currentScript;
    var ENDPOINT = script ? script.getAttribute('data-endpoint') : '';
    var FEED_URL = script ? script.getAttribute('data-feed-url') : '';
    var POST_MAX = parseInt(script && script.getAttribute('data-post-max'), 10) || 5000;

    function toast(msg, type) { if (window.SF) SF.toast(msg, type || 'ok'); }
    function confirmBox(msg, label) {
        return window.SF ? SF.confirm(msg, label, { danger: true }) : Promise.resolve(window.confirm(msg));
    }

    function send(fd) {
        if (window.CSRF_TOKEN && !fd.has('csrf_token')) fd.append('csrf_token', window.CSRF_TOKEN);
        return fetch(ENDPOINT, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            return r.json().catch(function () {
                return { success: false, message: r.status === 413
                    ? 'That file is too large to upload. Choose a smaller one.'
                    : 'The server sent an unexpected reply. Reload the page and try again.' };
            });
        }).catch(function () {
            return { success: false, message: 'You seem to be offline. Check your connection and try again.' };
        });
    }
    function form(obj) {
        var fd = new FormData();
        Object.keys(obj).forEach(function (k) { fd.append(k, obj[k]); });
        return fd;
    }
    function errorOf(data, fallback) { return (data && (data.message || data.error)) || fallback; }
    function postOf(el) { return el.closest('[data-post-id]'); }
    function postsById(id) { return document.querySelectorAll('.sf-post[data-post-id="' + id + '"]'); }

    /* ------------------------------------------------------------------ like */
    function like(btn) {
        if (btn.dataset.busy) return;
        var li = postOf(btn), id = li.getAttribute('data-post-id');
        btn.dataset.busy = '1';
        send(form({ action: 'toggle_like', post_id: id })).then(function (data) {
            delete btn.dataset.busy;
            if (!data || !data.success) return toast(errorOf(data, 'The like did not save. Try again.'), 'error');
            postsById(id).forEach(function (p) {
                var b = p.querySelector('[data-feed="like"]');
                if (!b) return;
                b.classList.toggle('is-liked', !!data.liked);
                b.classList.toggle('is-popping', !!data.liked);
                b.setAttribute('aria-pressed', data.liked ? 'true' : 'false');
                var i = b.querySelector('i');
                if (i) i.className = 'bi ' + (data.liked ? 'bi-heart-fill' : 'bi-heart');
                var c = b.querySelector('[data-like-count]');
                if (c) c.textContent = String(data.like_count);
                var sr = b.querySelector('.sf-visually-hidden');
                if (sr) sr.textContent = ' ' + (data.like_count === 1 ? 'like' : 'likes') + ', like this post';
            });
        });
    }
    document.addEventListener('animationend', function (ev) {
        var b = ev.target.closest && ev.target.closest('.is-popping');
        if (b) b.classList.remove('is-popping');
    });

    /* ------------------------------------------------------------------ comments */
    function setCommentCount(li, n) {
        var c = li.querySelector('[data-comment-count]');
        if (c) c.textContent = String(n);
        var a = li.querySelector('[data-feed="comment"]');
        if (a) a.setAttribute('aria-label', 'Comment, ' + n + (n === 1 ? ' comment' : ' comments'));
    }

    function buildComment(c) {
        var li = document.createElement('li');
        li.className = 'sf-comment';
        li.setAttribute('data-comment-id', String(c.id));

        var av = document.createElement('a');
        av.href = c.profile_url; av.tabIndex = -1; av.setAttribute('aria-hidden', 'true');
        var img = document.createElement('img');
        img.className = 'sf-avatar'; img.src = c.avatar; img.alt = ''; img.width = 32; img.height = 32;
        av.appendChild(img);

        var bubble = document.createElement('div'); bubble.className = 'sf-comment__bubble';
        var head = document.createElement('div'); head.className = 'sf-comment__head';
        var name = document.createElement('a'); name.className = 'sf-name'; name.href = c.profile_url; name.textContent = c.name;
        var time = document.createElement('time'); time.textContent = c.time || 'Just now';
        head.appendChild(name); head.appendChild(time);
        var body = document.createElement('div'); body.className = 'sf-comment__body'; body.textContent = c.text;
        bubble.appendChild(head); bubble.appendChild(body);

        li.appendChild(av); li.appendChild(bubble);
        if (c.can_delete) {
            var tools = document.createElement('div'); tools.className = 'sf-comment__tools';
            var del = document.createElement('button');
            del.type = 'button'; del.className = 'sf-action';
            del.setAttribute('data-feed', 'delete-comment'); del.setAttribute('data-comment-id', String(c.id));
            del.textContent = 'Delete';
            var sr = document.createElement('span'); sr.className = 'sf-visually-hidden'; sr.textContent = ' your comment';
            del.appendChild(sr);
            tools.appendChild(del); li.appendChild(tools);
        }
        return li;
    }

    function openComments(link) {
        var li = postOf(link);
        var f = li && li.querySelector('[data-feed="comment-form"]');
        if (!f) return false;
        f.hidden = false;
        var input = f.querySelector('input[name="comment"]');
        if (input) input.focus();
        return true;
    }

    function submitComment(f) {
        var li = postOf(f), input = f.querySelector('input[name="comment"]'), btn = f.querySelector('button[type="submit"]');
        var text = input.value.trim();
        if (!text) { input.focus(); return; }
        btn.disabled = true;
        var fd = new FormData(f);
        fd.set('comment', text);
        send(fd).then(function (data) {
            btn.disabled = false;
            if (!data || !data.success) return toast(errorOf(data, 'Your comment did not send. Try again.'), 'error');
            var list = li.querySelector('.sf-comments');
            if (list) { list.hidden = false; list.appendChild(buildComment(data.comment)); }
            setCommentCount(li, data.comment_count);
            input.value = '';
            input.focus();
        });
    }

    function deleteComment(btn) {
        var item = btn.closest('.sf-comment'), li = postOf(btn);
        confirmBox('Delete this comment? This cannot be undone.', 'Delete comment').then(function (yes) {
            if (!yes) return;
            send(form({ action: 'delete_comment', comment_id: btn.getAttribute('data-comment-id') })).then(function (data) {
                if (!data || !data.success) return toast(errorOf(data, 'The comment was not deleted. Try again.'), 'error');
                var list = item.parentNode;
                item.remove();
                if (list && !list.children.length) list.hidden = true;
                if (li) setCommentCount(li, data.comment_count);
                toast('Comment deleted');
            });
        });
    }

    /* ------------------------------------------------------------------ share */
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        return new Promise(function (resolve, reject) {
            var t = document.createElement('textarea');
            t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            t.remove();
            ok ? resolve() : reject();
        });
    }
    function share(btn) {
        var url = btn.getAttribute('data-share-url');
        copyText(url).then(function () { toast('Link copied'); }, function () {
            toast('Your browser blocked copying. Open the post and copy the address bar instead.', 'error');
        });
    }

    /* ------------------------------------------------------------------ edit */
    function startEdit(li) {
        if (li.querySelector('.sf-post__editor')) return;
        var body = li.querySelector('[data-post-text]');
        var ed = document.createElement('form');
        ed.className = 'sf-post__editor';
        var label = document.createElement('label');
        label.className = 'sf-visually-hidden';
        label.textContent = 'Edit post text';
        var ta = document.createElement('textarea');
        ta.className = 'sf-textarea'; ta.name = 'post_content'; ta.maxLength = POST_MAX; ta.rows = 2;
        ta.setAttribute('data-autogrow', '');
        ta.id = 'edit-' + li.getAttribute('data-post-id');
        label.htmlFor = ta.id;
        ta.value = body.textContent;
        var err = document.createElement('p'); err.className = 'sf-error'; err.hidden = true; err.setAttribute('role', 'alert');
        var row = document.createElement('div'); row.className = 'sf-btnrow';
        var cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'sf-btn sf-btn--quiet sf-btn--sm'; cancel.textContent = 'Cancel';
        var save = document.createElement('button'); save.type = 'submit'; save.className = 'sf-btn sf-btn--primary sf-btn--sm'; save.textContent = 'Save changes';
        row.appendChild(cancel); row.appendChild(save);
        ed.appendChild(label); ed.appendChild(ta); ed.appendChild(err); ed.appendChild(row);
        body.hidden = true;
        body.parentNode.insertBefore(ed, body.nextSibling);
        if (window.SF && SF.autogrow) SF.autogrow(ed);
        ta.focus();
        ta.setSelectionRange(ta.value.length, ta.value.length);

        function close() { ed.remove(); body.hidden = false; }
        cancel.addEventListener('click', close);
        ed.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.preventDefault(); close(); } });
        ed.addEventListener('submit', function (ev) {
            ev.preventDefault();
            save.disabled = true;
            send(form({ action: 'edit_post', post_id: li.getAttribute('data-post-id'), post_content: ta.value })).then(function (data) {
                save.disabled = false;
                if (!data || !data.success) {
                    err.textContent = errorOf(data, 'Your changes did not save. Try again.');
                    err.hidden = false; ta.setAttribute('aria-invalid', 'true'); ta.focus();
                    return;
                }
                postsById(li.getAttribute('data-post-id')).forEach(function (p) {
                    var b = p.querySelector('[data-post-text]'); if (b) b.textContent = data.text;
                    var m = p.querySelector('.sf-post__edited'); if (m && data.edited) m.hidden = false;
                });
                close();
                toast('Changes saved');
            });
        });
    }

    /* ------------------------------------------------------------------ delete post / publish draft */
    function deletePost(li) {
        var draft = li.classList.contains('sf-post--draft');
        var single = li.hasAttribute('data-single');
        var msg = draft ? 'Delete this draft? This cannot be undone.'
                        : 'Delete this post? Its likes and comments are deleted with it. This cannot be undone.';
        confirmBox(msg, draft ? 'Delete draft' : 'Delete post').then(function (yes) {
            if (!yes) return;
            var fd = form({ action: 'delete_post', post_id: li.getAttribute('data-post-id') });
            if (single) fd.append('flash_next', '1');
            send(fd).then(function (data) {
                if (!data || !data.success) return toast(errorOf(data, 'The post was not deleted. Try again.'), 'error');
                if (single) { window.location.href = FEED_URL; return; }
                postsById(li.getAttribute('data-post-id')).forEach(function (p) { p.remove(); });
                toast(draft ? 'Draft deleted' : 'Post deleted');
                document.dispatchEvent(new CustomEvent('feed:changed'));
            });
        });
    }

    function publishDraft(btn) {
        var li = postOf(btn);
        btn.disabled = true;
        send(form({ action: 'publish_draft', post_id: li.getAttribute('data-post-id') })).then(function (data) {
            btn.disabled = false;
            if (!data || !data.success) return toast(errorOf(data, 'The draft was not published. Try again.'), 'error');
            li.remove();
            toast('Draft published');
            document.dispatchEvent(new CustomEvent('feed:changed'));
        });
    }

    /* ------------------------------------------------------------------ composer */
    function composerError(f, msg) {
        var e = f.querySelector('[data-feed="composer-error"]');
        if (!e) return toast(msg, 'error');
        e.textContent = msg; e.hidden = !msg;
        var ta = f.querySelector('textarea');
        if (ta) { if (msg) ta.setAttribute('aria-invalid', 'true'); else ta.removeAttribute('aria-invalid'); }
    }
    function fileChanged(input) {
        var f = input.closest('form'), chip = f.querySelector('[data-feed="file-chip"]');
        var file = input.files && input.files[0];
        composerError(f, '');
        if (!file) { chip.hidden = true; return; }
        var max = parseInt(f.getAttribute('data-max-bytes'), 10) || 0;
        if (max && file.size > max) {
            input.value = ''; chip.hidden = true;
            composerError(f, 'That file is larger than ' + f.getAttribute('data-max-mb') + ' MB. Choose a smaller photo or video.');
            return;
        }
        chip.querySelector('[data-file-name]').textContent = file.name;
        chip.hidden = false;
    }
    function clearFile(f) {
        var input = f.querySelector('input[type="file"]');
        input.value = '';
        f.querySelector('[data-feed="file-chip"]').hidden = true;
    }

    function submitComposer(f, submitter) {
        var status = submitter && submitter.value === 'draft' ? 'draft' : 'published';
        var ta = f.querySelector('textarea'), input = f.querySelector('input[type="file"]');
        var file = input && input.files && input.files[0];
        if (!ta.value.trim() && !file) {
            composerError(f, 'Your post is empty. Write something or attach a photo or video.');
            ta.focus();
            return;
        }
        composerError(f, '');
        var fd = new FormData(f);
        fd.set('post_status', status);
        if (status === 'published' && f.hasAttribute('data-after-publish')) fd.append('flash_next', '1');
        var buttons = f.querySelectorAll('button[type="submit"]');
        buttons.forEach(function (b) { b.disabled = true; });
        f.setAttribute('aria-busy', 'true');
        send(fd).then(function (data) {
            buttons.forEach(function (b) { b.disabled = false; });
            f.removeAttribute('aria-busy');
            if (!data || !data.success) { composerError(f, errorOf(data, 'Your post did not publish. Try again.')); return; }
            ta.value = ''; ta.style.height = '';
            clearFile(f);

            var target = status === 'draft'
                ? document.querySelector('[data-feed-drafts]')
                : document.querySelector('[data-feed-thread]');
            if (target && data.html) {
                var tmp = document.createElement('template');
                tmp.innerHTML = String(data.html).trim();
                var node = tmp.content.firstElementChild;
                if (node) {
                    var composerLi = target.querySelector('.sf-composer');
                    if (composerLi) composerLi.after(node); else target.prepend(node);
                    target.hidden = false;
                    if (window.SF && SF.initMenus) SF.initMenus(node);
                }
            } else if (status === 'published' && f.hasAttribute('data-after-publish')) {
                window.location.href = f.getAttribute('data-after-publish');
                return;
            }
            if (status === 'published') {
                var empty = document.querySelector('[data-feed-empty]');
                if (empty) empty.remove();
            } else {
                document.querySelectorAll('[data-drafts-link]').forEach(function (l) {
                    var c = l.querySelector('[data-drafts-count]');
                    if (c) c.textContent = String((parseInt(c.textContent, 10) || 0) + 1);
                    l.hidden = false;
                });
                var none = document.querySelector('[data-drafts-empty]');
                if (none) none.remove();
            }
            toast(status === 'draft' ? 'Draft saved' : 'Post published');
            document.dispatchEvent(new CustomEvent('feed:changed', { detail: { status: status } }));
        });
    }

    /* ------------------------------------------------------------------ older posts */
    function loadMore(a) {
        if (a.getAttribute('aria-busy')) return;
        a.setAttribute('aria-busy', 'true');
        var label = a.textContent;
        a.textContent = 'Loading older posts';
        fetch(a.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var list = document.querySelector('[data-feed-thread]');
            var items = doc.querySelectorAll('[data-feed-thread] > li.sf-post:not(.sf-composer)');
            var first = null;
            items.forEach(function (li) {
                if (document.querySelector('.sf-post[data-post-id="' + li.getAttribute('data-post-id') + '"]')) return;
                var n = document.importNode(li, true);
                list.appendChild(n);
                if (!first) first = n;
            });
            if (window.SF && SF.initMenus) SF.initMenus(list);
            var nav = a.closest('[data-feed-more]');
            var next = doc.querySelector('[data-feed-more] [data-feed="more"]');
            if (next) { a.href = next.href; a.textContent = label; a.removeAttribute('aria-busy'); }
            else if (nav) { nav.remove(); }
            if (first) { var link = first.querySelector('.sf-name'); if (link) link.focus({ preventScroll: true }); }
        }).catch(function () {
            a.textContent = label; a.removeAttribute('aria-busy');
            toast('Older posts did not load. Check your connection and try again.', 'error');
        });
    }

    /* ------------------------------------------------------------------ follow (suggestions) */
    function follow(f) {
        var btn = f.querySelector('button[type="submit"]');
        btn.disabled = true;
        send(new FormData(f)).then(function (data) {
            if (!data || !data.success) { btn.disabled = false; return toast(errorOf(data, 'The follow did not save. Try again.'), 'error'); }
            btn.textContent = 'Following';
            btn.classList.remove('sf-btn--primary'); btn.classList.add('sf-btn--secondary');
            toast('Followed ' + (btn.getAttribute('data-name') || 'them'));
        });
    }

    /* ------------------------------------------------------------------ wiring */
    var lastSubmitter = null;
    document.addEventListener('click', function (ev) {
        var s = ev.target.closest && ev.target.closest('button[type="submit"]');
        if (s) lastSubmitter = s;

        var el = ev.target.closest && ev.target.closest('[data-feed]');
        if (!el) return;
        switch (el.getAttribute('data-feed')) {
            case 'like': ev.preventDefault(); like(el); break;
            case 'comment': if (openComments(el)) ev.preventDefault(); break;
            case 'delete-comment': ev.preventDefault(); deleteComment(el); break;
            case 'share': ev.preventDefault(); share(el); break;
            case 'edit': ev.preventDefault(); startEdit(postOf(el)); break;
            case 'delete': ev.preventDefault(); deletePost(postOf(el)); break;
            case 'publish-draft': ev.preventDefault(); publishDraft(el); break;
            case 'file-clear': ev.preventDefault(); clearFile(el.closest('form')); break;
            case 'more': ev.preventDefault(); loadMore(el); break;
        }
    });
    document.addEventListener('submit', function (ev) {
        var f = ev.target, kind = f.getAttribute && f.getAttribute('data-feed');
        if (!kind) return;
        if (kind === 'composer') { ev.preventDefault(); submitComposer(f, ev.submitter || lastSubmitter); }
        else if (kind === 'comment-form') { ev.preventDefault(); submitComment(f); }
        else if (kind === 'follow-form') { ev.preventDefault(); follow(f); }
    });
    document.addEventListener('change', function (ev) {
        if (ev.target.matches && ev.target.matches('[data-feed="composer"] input[type="file"]')) fileChanged(ev.target);
    });
    // Typing clears the composer's error.
    document.addEventListener('input', function (ev) {
        if (ev.target.id === 'composer' && ev.target.hasAttribute('aria-invalid')) composerError(ev.target.closest('form'), '');
    });
    // Ctrl/Cmd + Enter publishes from the composer.
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter' || !(ev.ctrlKey || ev.metaKey) || ev.target.id !== 'composer') return;
        var f = ev.target.closest('form');
        ev.preventDefault();
        submitComposer(f, f.querySelector('button[value="published"]'));
    });
    // Arriving at a post page from a "Comment" link: focus the comment box.
    if (location.hash === '#comments') {
        var single = document.querySelector('.sf-post[data-single] [data-feed="comment-form"] input[name="comment"]');
        if (single) single.focus({ preventScroll: true });
    }
})();
