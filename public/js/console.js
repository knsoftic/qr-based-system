/* Admin + merchant console behaviour (no build step). Every text that comes
   from the page is set with textContent, never parsed as HTML. */
(function () {
    'use strict';

    var root = document.documentElement;

    function store(key, value) {
        try { localStorage.setItem(key, value); } catch (e) {}
    }
    function load(key) {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    // <form data-confirm="..."> asks before submitting.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var msg = form.getAttribute && form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        var clear = form.getAttribute && form.getAttribute('data-clear-tags');
        if (clear) {
            try { localStorage.removeItem(clear); } catch (err) {}
        }
    }, true);

    // Collapse / expand the menu.
    var toggle = document.querySelector('.sidebar-toggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            var mini = root.classList.toggle('sidebar-collapsed');
            store('rqSidebar', mini ? 'mini' : 'full');
        });
    }

    // Menu groups: open / close, remembered per panel.
    var nav = document.querySelector('.nav[data-panel]');
    if (nav) {
        var navKey = 'gwNav-' + nav.getAttribute('data-panel');
        var open = [];
        try { open = JSON.parse(load(navKey) || '[]'); } catch (e) {}
        if (!Array.isArray(open)) { open = []; }

        nav.querySelectorAll('.nav-group').forEach(function (group) {
            var id = group.getAttribute('data-group');
            if (open.indexOf(id) !== -1) { group.classList.add('open'); }
            var head = group.querySelector('.nav-group-head');
            if (head) {
                head.setAttribute('aria-expanded', group.classList.contains('open') ? 'true' : 'false');
                head.addEventListener('click', function () {
                    var isOpen = group.classList.toggle('open');
                    head.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                    open = open.filter(function (g) { return g !== id; });
                    if (isOpen) { open.push(id); }
                    store(navKey, JSON.stringify(open));
                });
            }
        });
    }

    // Header buttons.
    document.querySelectorAll('[data-refresh]').forEach(function (btn) {
        btn.addEventListener('click', function () { location.reload(); });
    });
    document.querySelectorAll('[data-fullscreen]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else if (root.requestFullscreen) {
                root.requestFullscreen();
            }
        });
    });

    // Close the user menu when clicking elsewhere.
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.user-menu[open]').forEach(function (d) {
            if (!d.contains(e.target)) { d.removeAttribute('open'); }
        });
    });

    // Open-page tabs.
    var bar = document.getElementById('tagsbar');
    if (!bar) { return; }

    var key = bar.getAttribute('data-key');
    var home = bar.getAttribute('data-home');
    var homeLabel = bar.getAttribute('data-home-label');
    var closeLabel = bar.getAttribute('data-close-label') || 'Close';
    var title = bar.getAttribute('data-title') || document.title;
    var homePath = new URL(home, location.href).pathname;
    var here = location.pathname + location.search;

    function safePath(u) {
        return typeof u === 'string' && u.charAt(0) === '/' && u.charAt(1) !== '/' && u.charAt(1) !== '\\';
    }
    function pathOf(u) { return u.split('?')[0]; }

    var tags = [];
    try { tags = JSON.parse(load(key) || '[]'); } catch (e) {}
    if (!Array.isArray(tags)) { tags = []; }
    tags = tags.filter(function (t) { return t && safePath(t.u) && typeof t.t === 'string'; });

    if (location.pathname !== homePath) {
        var found = false;
        tags.forEach(function (t) {
            if (pathOf(t.u) === location.pathname) { t.u = here; t.t = title; found = true; }
        });
        if (!found) { tags.push({ u: here, t: title }); }
        if (tags.length > 10) { tags = tags.slice(-10); }
    }
    store(key, JSON.stringify(tags));

    function save() { store(key, JSON.stringify(tags)); }

    function add(url, text, active, closable) {
        var a = document.createElement('a');
        a.className = 'tag-item' + (active ? ' active' : '');
        a.href = url;
        var label = document.createElement('span');
        label.textContent = text;
        a.appendChild(label);
        if (closable) {
            var x = document.createElement('span');
            x.className = 'tag-close';
            x.textContent = '×';
            x.title = closeLabel;
            x.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                tags = tags.filter(function (t) { return t.u !== url; });
                save();
                if (active) {
                    location.href = tags.length ? tags[tags.length - 1].u : home;
                } else {
                    a.remove();
                }
            });
            a.appendChild(x);
        }
        bar.appendChild(a);
        if (active && a.scrollIntoView) { a.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
    }

    add(home, homeLabel, location.pathname === homePath, false);
    tags.forEach(function (t) { add(t.u, t.t, pathOf(t.u) === location.pathname, true); });
})();
