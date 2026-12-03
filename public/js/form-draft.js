/*
 * Draft auto-save / restore for long entry forms (marks, remarks, learning
 * standards, event details).
 *
 * Opt in with <form data-draft="some-unique-key">. While the teacher types,
 * every field that differs from what the page loaded with is copied to this
 * browser's localStorage. If the save never reaches the server (connection
 * dropped, session expired, tab closed, wrong link clicked), reopening the same
 * page shows a "Restore / Discard" banner.
 *
 * - Only CHANGED fields are kept, and restoring only touches those fields, so
 *   anything saved on the server in the meantime is not overwritten.
 * - A change that is already on the page (because the save did go through)
 *   is dropped silently — no false "restore?" prompt after a successful save.
 * - Drafts are per user (shared school computers) and expire after 30 days.
 * - Leaving the page with unsaved changes asks for confirmation.
 * - While there are unsaved changes the login session is kept alive, so a long
 *   marks entry doesn't end in "Page Expired".
 *
 * JS API (used by the Events modal, which saves over AJAX):
 *   var d = FormDraft.attach(form, { key: '...', manual: true });
 *   d.rebase();        // current field values become the "unchanged" state
 *   d.offerRestore();  // show the banner if a draft exists
 *   d.clear();         // the save succeeded
 */
(function () {
    'use strict';

    var cfg = window.DGA_DRAFT || {};
    var PREFIX = 'dga_fd_' + (cfg.userId || 0) + '_';
    var MAX_AGE = 30 * 24 * 60 * 60 * 1000;
    var PENDING = 'dga_fd_pending';
    var KEEPALIVE_MS = 10 * 60 * 1000;

    function store() { try { return window.localStorage; } catch (e) { return null; } }

    // ── Field <-> map ─────────────────────────────────────────────────────
    function fieldKey(el) {
        if (el.type === 'checkbox') return (el.name || '#' + el.id) + '::' + el.value;
        return el.name || (el.id ? '#' + el.id : null);
    }

    function trackable(el) {
        if (!el.name && !el.id) return false;
        if (el.name === '_token' || el.name === '_method') return false;
        var t = (el.type || '').toLowerCase();
        if (t === 'hidden' || t === 'submit' || t === 'button' || t === 'file' || t === 'password') return false;
        if (el.dataset && el.dataset.draftIgnore !== undefined) return false;
        // The Quill source textarea is display:none but is the real field.
        return el.tagName === 'TEXTAREA' || el.tagName === 'SELECT' || el.tagName === 'INPUT';
    }

    function fields(form) {
        return Array.prototype.filter.call(form.querySelectorAll('input, select, textarea'), trackable);
    }

    function readMap(form) {
        var map = {};
        fields(form).forEach(function (el) {
            var k = fieldKey(el);
            if (!k) return;
            if (el.type === 'checkbox') map[k] = el.checked ? '1' : '';
            else if (el.type === 'radio') { if (el.checked) map[k] = el.value; else if (!(k in map)) map[k] = ''; }
            // "4", "4.0" and "4.00" are the same mark (the server sends decimals back).
            else if (el.type === 'number' && el.value !== '' && !isNaN(parseFloat(el.value))) map[k] = String(parseFloat(el.value));
            else map[k] = el.value;
        });
        return map;
    }

    function setField(form, k, v) {
        fields(form).forEach(function (el) {
            if (fieldKey(el) !== k) return;
            if (el.type === 'checkbox') {
                var on = v === '1';
                if (el.checked !== on) { el.checked = on; fire(el); }
            } else if (el.type === 'radio') {
                var sel = el.value === v;
                if (el.checked !== sel) { el.checked = sel; if (sel) fire(el); }
            } else if (el.value !== v) {
                var wasDisabled = el.disabled;
                el.value = v;
                if (el.classList.contains('rich-textarea-source')) {
                    el.dispatchEvent(new Event('rich-textarea:restore'));
                } else if (!wasDisabled) {
                    fire(el);
                }
            }
        });
    }

    function fire(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function isTick(k) { return k.indexOf('::') !== -1; }

    function when(t) {
        var d = new Date(t), now = new Date();
        var time = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        if (d.toDateString() === now.toDateString()) return 'today at ' + time;
        return d.toLocaleDateString([], { day: 'numeric', month: 'short' }) + ' at ' + time;
    }

    // ── Pending submits (cleared by the layout when a success message shows)
    function pending() {
        try { return JSON.parse(sessionStorage.getItem(PENDING) || '[]'); } catch (e) { return []; }
    }
    function setPending(list) {
        try { sessionStorage.setItem(PENDING, JSON.stringify(list)); } catch (e) {}
    }

    // ── Keep the session alive while anything is unsaved ─────────────────
    var dirtyForms = 0, keepAliveTimer = null;
    function updateKeepAlive() {
        if (dirtyForms > 0 && !keepAliveTimer && cfg.keepAliveUrl) {
            keepAliveTimer = setInterval(function () {
                fetch(cfg.keepAliveUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .catch(function () {});
            }, KEEPALIVE_MS);
        } else if (dirtyForms === 0 && keepAliveTimer) {
            clearInterval(keepAliveTimer);
            keepAliveTimer = null;
        }
    }

    // ── One form ─────────────────────────────────────────────────────────
    function Draft(form, opts) {
        this.form = form;
        this.key = PREFIX + opts.key;
        this.base = null;
        this.dirty = false;
        this.submitting = false;
        this.banner = null;
        var self = this, timer;

        form.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { self.save(); }, 600); });
        form.addEventListener('change', function () { clearTimeout(timer); timer = setTimeout(function () { self.save(); }, 300); });

        form.addEventListener('submit', function () {
            clearTimeout(timer);
            self.save();           // keep the draft until the server confirms
            self.submitting = true;
            if (self.dirty) {
                var p = pending().filter(function (x) { return x.k !== self.key; });
                p.push({ k: self.key, t: Date.now() });
                setPending(p);
            }
        });

        window.addEventListener('beforeunload', function (e) {
            if (self.dirty && !self.submitting) {
                e.preventDefault();
                e.returnValue = '';
                return '';
            }
        });
        // Back-button cache: the page is live again, so are its changes.
        window.addEventListener('pageshow', function (e) { if (e.persisted) self.submitting = false; });

        if (!opts.manual) {
            // Wait until other DOMContentLoaded scripts (Quill etc.) have settled
            // the fields, so their normalised values count as "unchanged".
            var start = function () { setTimeout(function () { self.rebase(); self.offerRestore(); }, 0); };
            if (document.readyState === 'complete') start();
            else window.addEventListener('load', start);
        }
    }

    Draft.prototype.setDirty = function (on) {
        if (on === this.dirty) return;
        this.dirty = on;
        dirtyForms += on ? 1 : -1;
        updateKeepAlive();
    };

    Draft.prototype.rebase = function () {
        this.base = readMap(this.form);
        this.setDirty(false);
    };

    Draft.prototype.load = function () {
        var s = store();
        if (!s) return null;
        try {
            var d = JSON.parse(s.getItem(this.key) || 'null');
            if (!d || !d.changes || Date.now() - d.t > MAX_AGE) { s.removeItem(this.key); return null; }
            return d;
        } catch (e) { return null; }
    };

    Draft.prototype.save = function () {
        if (!this.base) return;
        var cur = readMap(this.form), base = this.base, changes = {}, local = 0;
        Object.keys(cur).forEach(function (k) {
            if (cur[k] !== (k in base ? base[k] : '')) { changes[k] = cur[k]; local++; }
        });
        this.setDirty(local > 0);

        // While the restore banner is still up, keep the earlier visit's
        // entries too (the teacher hasn't chosen Restore or Discard yet).
        var prev = this.banner ? this.load() : null;
        if (prev) Object.keys(prev.changes).forEach(function (k) { if (!(k in changes)) changes[k] = prev.changes[k]; });

        var s = store();
        if (!s) return;
        try {
            if (!Object.keys(changes).length) s.removeItem(this.key);
            else s.setItem(this.key, JSON.stringify({ t: prev && local === 0 ? prev.t : Date.now(), changes: changes }));
        } catch (e) {}
    };

    Draft.prototype.clear = function () {
        var s = store();
        if (s) try { s.removeItem(this.key); } catch (e) {}
        this.removeBanner();
        this.base = readMap(this.form);
        this.setDirty(false);
    };

    Draft.prototype.removeBanner = function () {
        if (this.banner) { this.banner.remove(); this.banner = null; }
    };

    Draft.prototype.offerRestore = function () {
        this.removeBanner();
        var d = this.load();
        if (!d) return;
        var cur = readMap(this.form), left = {};
        Object.keys(d.changes).forEach(function (k) {
            if (k in cur && cur[k] !== d.changes[k]) left[k] = d.changes[k];
        });
        var keys = Object.keys(left);
        if (!keys.length) { this.clear(); return; } // already saved, or fields gone

        var self = this;
        var b = document.createElement('div');
        b.className = 'alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2 draft-restore-banner';
        b.setAttribute('role', 'alert');
        var count = keys.filter(function (k) { return !isTick(k) || left[k] === '1'; }).length || keys.length;
        b.innerHTML =
            '<span><i class="bi bi-clock-history me-1"></i> <strong>Unsaved entries found</strong> from ' + when(d.t) +
            ' (' + count + ' field' + (count === 1 ? '' : 's') + '). They were not saved — maybe the connection dropped or the page was closed. Restore them?</span>' +
            '<span class="text-nowrap">' +
            '<button type="button" class="btn btn-sm btn-warning me-2" data-draft-restore>Restore</button>' +
            '<button type="button" class="btn btn-sm btn-outline-secondary" data-draft-discard>Discard</button>' +
            '</span>';
        this.form.parentNode.insertBefore(b, this.form);
        this.banner = b;

        b.querySelector('[data-draft-restore]').addEventListener('click', function () {
            // Ticks first (e.g. "Absent" disables its mark box), then values.
            keys.filter(isTick).forEach(function (k) { setField(self.form, k, left[k]); });
            keys.filter(function (k) { return !isTick(k); }).forEach(function (k) { setField(self.form, k, left[k]); });
            self.removeBanner();
            self.save();
            var msg = document.createElement('div');
            msg.className = 'alert alert-success py-2 small';
            msg.innerHTML = '<i class="bi bi-check-circle me-1"></i> Restored. Check the entries, then click <strong>Save</strong> to keep them.';
            self.form.parentNode.insertBefore(msg, self.form);
            setTimeout(function () { msg.remove(); }, 8000);
        });
        b.querySelector('[data-draft-discard]').addEventListener('click', function () {
            if (!confirm('Discard the unsaved entries? This cannot be undone.')) return;
            self.clear();
        });
    };

    function attach(form, opts) {
        if (!form) return null;
        if (form._draft) return form._draft;
        form._draft = new Draft(form, opts || { key: form.getAttribute('data-draft') });
        return form._draft;
    }

    // Called by the layout on every page load. The page right after a submit
    // is that submit's response: if it shows a success message the save
    // reached the server, so that form's draft is finished. Otherwise (error,
    // validation message, or a page reached some other way) the draft stays.
    function afterSubmit(saved) {
        var p = pending();
        if (!p.length) return;
        setPending([]);
        if (!saved) return;
        var s = store();
        p.forEach(function (x) {
            if (s && Date.now() - x.t < 5 * 60 * 1000) try { s.removeItem(x.k); } catch (e) {}
        });
    }

    window.FormDraft = { attach: attach, afterSubmit: afterSubmit };

    function autoAttach() {
        document.querySelectorAll('form[data-draft]').forEach(function (f) {
            attach(f, { key: f.getAttribute('data-draft') });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', autoAttach);
    else autoAttach();
})();
