<?php
/*
 * Look and feel. DirectAdmin's Evolution skin shows a plugin page in an iframe on the panel's own origin (no sandbox),
 * so the page can borrow the panel's stylesheets instead of loading a framework from a CDN: the script below copies
 * the panel's <link rel=stylesheet> and <style> elements into this page and mirrors the attributes on <html> that the
 * skin's CSS keys on (the theme colours as CSS variables in its style attribute, data-mode for light/dark, data-root).
 * The markup then uses the skin's own classes (see MQM_UI in functions.php), so tables, buttons and notices look and
 * behave like the panel's own pages, follow the reseller's colours and switch with dark mode. Opened outside the
 * panel, the page falls back to a plain readable style.
 */
?>
<style>
/* plugin.html centres an inline-block container; take the full width instead, like a panel page. */
#plugin-host { display: block !important; }
#iframe-container { display: block !important; width: 100%; }
/* The skin clips overflow on <body> (its own app scrolls an inner container); in this frame the page itself must scroll. */
html { overflow-y: auto !important; }
body#plugin-host, body { overflow: visible !important; }
/* Hidden until the panel's stylesheets are in, so the page does not flash unstyled. */
html.mqm-loading body { visibility: hidden; }

/* What the skin has no class for. Colours come from the skin's variables, so they follow the theme and dark mode. */
.mqm-page { padding: 1.6rem 1.6rem 3.2rem; }
@media (min-width: 640px) { .mqm-page { padding: 1.6rem 3.2rem 3.2rem; } }
.mqm-page code {
    font-size: 1.1rem; padding: .1rem .4rem; border-radius: 2px; word-break: break-all;
    background: var(--surface-high); border: 1px solid var(--border);
}
.mqm-page a:not(.tw-button) { color: rgb(var(--ui-primary-700)); text-decoration: none; }
.mqm-page a:not(.tw-button):hover { text-decoration: underline; }
:root[data-mode=dark] .mqm-page a:not(.tw-button) { color: rgb(var(--ui-primary-400)); }
.mqm-page input[type=checkbox] { width: 1.6rem; height: 1.6rem; margin: .2rem 0 0; flex-shrink: 0; accent-color: rgb(var(--ui-primary-600)); }
.mqm-break { word-break: break-word; overflow-wrap: anywhere; }
.mqm-nowrap { white-space: nowrap; }
.mqm-notice-warning { background-color: rgb(var(--ui-warning-100) / .5); color: rgb(var(--ui-warning-700));
    --tw-ring-color: rgb(var(--ui-warning-500)); }
:root[data-mode=dark] .mqm-notice-warning { background-color: rgb(var(--ui-warning-900) / .25); color: rgb(var(--ui-warning-200)); }
.mqm-badge-warning { background-color: rgb(var(--ui-warning-100)); color: rgb(var(--ui-warning-800)); }
:root[data-mode=dark] .mqm-badge-warning { background-color: rgb(var(--ui-warning-900) / .25); color: rgb(var(--ui-warning-200)); }

/* Outside the panel: no skin stylesheets, keep it readable. */
html.mqm-standalone body { font: 14px/1.5 system-ui, sans-serif; color: #222; margin: 0; }
html.mqm-standalone table { border-collapse: collapse; }
html.mqm-standalone th, html.mqm-standalone td { padding: 4px 10px; border-bottom: 1px solid #ddd; text-align: left; }
html.mqm-standalone nav a, html.mqm-standalone .tw-button { margin-right: 12px; }
</style>
<script>
(function () {
    var doc = document, root = doc.documentElement, parentDoc = null;
    try {
        if (window.parent !== window && window.parent.document.documentElement.classList.contains('vue-app')) {
            parentDoc = window.parent.document;
        }
    } catch (e) { /* not the panel, or another origin */ }

    if (!parentDoc) {
        root.classList.add('mqm-standalone');
        return;
    }
    root.classList.add('mqm-loading');

    var proot = parentDoc.documentElement, pbody = parentDoc.body;
    function mirror(from, to, names) {
        names.forEach(function (n) {
            var v = from.getAttribute(n);
            if (v === null) { to.removeAttribute(n); } else { to.setAttribute(n, v); }
        });
    }
    function sync() {
        var loading = root.classList.contains('mqm-loading');
        mirror(proot, root, ['style', 'data-mode', 'data-root', 'data-layout', 'dir']);
        root.className = proot.className;
        if (loading) { root.classList.add('mqm-loading'); }
        if (doc.body) {
            mirror(pbody, doc.body, ['data-mode', 'data-root']);
            doc.body.classList.add('bg-white', 'dark:bg-zinc-800');
        }
    }
    sync();
    var mo = new MutationObserver(sync);
    mo.observe(proot, { attributes: true });
    mo.observe(pbody, { attributes: true });

    var pending = 0, shown = false;
    function show() { if (!shown) { shown = true; root.classList.remove('mqm-loading'); } }
    parentDoc.querySelectorAll('link[rel~="stylesheet"], style').forEach(function (n) {
        var c = n.cloneNode(true);
        if (c.tagName === 'LINK') {
            c.href = n.href;   // absolute, in case the panel used a relative path
            pending++;
            c.addEventListener('load', function () { if (--pending === 0) { show(); } });
            c.addEventListener('error', function () { if (--pending === 0) { show(); } });
        }
        doc.head.appendChild(c);
    });
    if (pending === 0) { show(); }
    setTimeout(show, 2000);
})();

/* Sortable tables: <table data-mqm-sort>, <th data-nosort>, <th data-sort-default>, per-cell value in data-sort.
   Uses the skin's own sort markers (th[data-sortable], data-sorted, data-sort-order). */
document.addEventListener('DOMContentLoaded', function () {
    function value(row, i) {
        var c = row.cells[i];
        return c ? (c.hasAttribute('data-sort') ? c.getAttribute('data-sort') : c.textContent.trim()) : '';
    }
    function sort(table, th, order) {
        var i = th.cellIndex, body = table.tBodies[0];
        if (!order) { order = th.getAttribute('data-sort-order') === 'DESC' ? 'ASC' : 'DESC'; }
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (h) {
            h.removeAttribute('data-sorted'); h.removeAttribute('data-sort-order'); h.removeAttribute('aria-sort');
        });
        th.setAttribute('data-sorted', '');
        th.setAttribute('data-sort-order', order);
        th.setAttribute('aria-sort', order === 'ASC' ? 'ascending' : 'descending');
        var rows = Array.prototype.slice.call(body.rows), dir = order === 'ASC' ? 1 : -1;
        rows.sort(function (a, b) {
            var x = value(a, i), y = value(b, i), nx = Number(x), ny = Number(y);
            var r = (x !== '' && y !== '' && !isNaN(nx) && !isNaN(ny)) ? nx - ny : x.localeCompare(y, undefined, { numeric: true });
            return r * dir;
        });
        rows.forEach(function (r) { body.appendChild(r); });
    }
    document.querySelectorAll('table[data-mqm-sort]').forEach(function (table) {
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (th) {
            if (th.hasAttribute('data-nosort')) { return; }
            th.setAttribute('data-sortable', '');
            th.tabIndex = 0;
            th.addEventListener('click', function () { sort(table, th); });
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(table, th); }
            });
        });
        var d = table.querySelector('th[data-sort-default]');
        if (d) { sort(table, d, 'DESC'); }
    });
});
</script>
