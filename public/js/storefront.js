(() => {
    'use strict';
    const byId = id => document.getElementById('store-' + id);
    const root = byId('alerts');
    if (!root) return;

    const toggle = byId('toggle');
    const panel = byId('inbox');
    const list = byId('items');
    const key = 'rhd.read.v1.' + root.dataset.user;
    const money = cents => (Number(cents || 0) / 100).toLocaleString('en-US', {
        style: 'currency', currency: 'USD'
    });
    let read = new Set();
    let items = [];
    let busy = false;
    let previous = '';
    let selected = null;
    let firstOpen = false;
    const detail = document.createElement('section');
    detail.hidden = true;
    detail.setAttribute('aria-label', 'Activity record');
    detail.style.cssText = 'max-height:55vh;overflow:auto;padding:16px;overflow-wrap:anywhere';
    panel.append(detail);
    try { read = new Set(JSON.parse(localStorage.getItem(key) || '[]')); } catch {}
    const token = item => item.activity_id + '/' + item.revision;

    function badge() {
        const n = items.filter(item => !read.has(token(item))).length;
        byId('count').textContent = n || '';
        byId('count').hidden = !n;
        byId('read').hidden = !n;
        byId('read').disabled = !n;
        toggle.setAttribute('aria-label', 'RedHotDealz updates, ' + n + ' unread');
        for (const row of list.children) {
            if (row.dataset.token) row.style.background = read.has(row.dataset.token) ? 'white' : '#eff6ff';
        }
    }

    function mark(tokens) {
        // Keep currently visible records even after hundreds of revisions.
        try {
            for (const id of JSON.parse(localStorage.getItem(key) || '[]')) read.add(id);
        } catch {}
        for (const id of tokens) {
            read.delete(id);
            read.add(id);
        }
        read = new Set([...read].slice(-250));
        try { localStorage.setItem(key, JSON.stringify([...read])); } catch {}
        badge();
    }

    function show(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        firstOpen = open && !previous;
        if (!open) {
            selected = null;
            detail.hidden = true;
            list.hidden = false;
            return;
        }
        list.scrollTop = 0;
        // Only acknowledge the snapshot being opened. Later arrivals stay unread.
        mark(items.map(token));
        refresh();
    }
    window.addEventListener('storage', event => {
        if (event.key !== key) return;
        try {
            read = new Set(JSON.parse(event.newValue || '[]'));
            badge();
        } catch {}
    });
    toggle.onclick = () => show(panel.hidden);
    byId('read').onclick = () => mark(items.map(token));
    document.addEventListener('click', e => { if (!e.composedPath().includes(root)) show(false); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !panel.hidden) {
            if (selected) backToList();
            else { show(false); toggle.focus(); }
        }
    });

    function element(tag, text, css) {
        const el = document.createElement(tag);
        el.textContent = text;
        el.className = css;
        return el;
    }

    function titleFor(item) {
        if (item.kind === 'review') return 'Review · ' + item.rating + '/5';
        const type = {redhotdealz_test: 'Test', redhotdealz_live: 'Live'}[item.source] || 'Unverified';
        const amount = item.currency === 'USD' ? money(item.amount_minor) : item.currency;
        return [type + ' ' + item.kind, amount, item.status].join(' · ');
    }

    function backToList() {
        const row = [...list.children].find(el => el.dataset.token === selected);
        selected = null;
        detail.hidden = true;
        list.hidden = false;
        (row || toggle).focus({preventScroll: true});
    }

    function openRecord(item) {
        selected = token(item);
        mark([selected]);
        list.hidden = true;
        detail.hidden = false;
        const back = element('button', '← All updates', 'text-sm font-semibold');
        back.type = 'button';
        back.style.cssText = 'color:#b92622;cursor:pointer;margin-bottom:12px';
        back.onclick = backToList;
        const heading = element('h3', titleFor(item), 'font-semibold');
        heading.style.fontSize = '16px';
        const fields = document.createElement('dl');
        const field = (label, value) => {
            const pair = document.createElement('div');
            pair.style.cssText = 'display:grid;grid-template-columns:36% 1fr;gap:8px;padding:9px 0;border-bottom:1px solid #e9e3de';
            const name = element('dt', label, '');
            name.style.color = '#655c58';
            pair.append(name, element('dd', value, 'font-semibold'));
            fields.append(pair);
        };
        const review = item.kind === 'review';
        field(review ? 'Review ID' : 'Order ID', item.reference);
        field('Status', item.status);
        field('Product', item.product_code || 'Not recorded');
        if (review) field('Rating', item.rating + ' / 5');
        else {
            field(item.kind === 'checkout' ? 'Cart amount' : 'Amount',
                item.currency === 'USD' ? money(item.amount_minor) + ' USD' : item.amount_minor + ' minor units · ' + item.currency);
            field('Reconciliation', item.matched == null ? 'No match recorded' :
                item.matched ? 'Matched' : 'Mismatch');
        }
        field('Event time', new Date(Number(item.event_ms)).toLocaleString());
        field('Source', item.source);
        field('Record ID', item.activity_id);
        const note = element('p', 'BigQuery · Storefront activity', 'text-xs mt-2');
        if (item.status === 'expired' && item.kind === 'checkout') {
            note.textContent += ' · This checkout expired without a completed payment.';
        }
        detail.replaceChildren(back, heading, fields, note);
        detail.scrollTop = 0;
        back.focus({preventScroll: true});
    }

    function entry(item) {
        const row = document.createElement('button');
        row.type = 'button';
        row.dataset.token = token(item);
        row.style.cssText = 'display:block;width:100%;padding:14px 16px;text-align:left;cursor:pointer;border-bottom:1px solid #e9e3de';
        const arrow = element('span', '›', '');
        arrow.style.cssText = 'float:right;color:#b92622;font-size:20px';
        arrow.setAttribute('aria-hidden', 'true');
        row.append(arrow, element('strong', titleFor(item), 'font-semibold'),
            element('span', item.reference + ' · ' + new Date(Number(item.event_ms)).toLocaleString(),
                'block text-xs font-normal text-slate-500 mt-1'));
        row.onclick = () => openRecord(item);
        return row;
    }

    function renderMetrics(m) {
        const bar = byId('metrics');
        if (!bar) return;
        const fields = {
            checkouts: 'Checkouts', paid: 'Successful payments', live_usd: 'Live matched USD',
            test_usd: 'Test matched USD', failed: 'Failed payments', matched_orders: 'Matched payments',
            mismatches: 'Mismatches', reviews: 'Reviews', mean_rating: 'Average rating'
        };
        const sections = {
            revenue: ['live_usd', 'test_usd', 'paid', 'failed'],
            reconciliation: ['matched_orders', 'mismatches', 'failed', 'paid'],
            operations: ['checkouts', 'paid', 'failed', 'reviews'],
            geography: ['reviews', 'mean_rating', 'checkouts'],
            fraud: ['mismatches', 'failed', 'checkouts']
        };
        const names = sections[bar.dataset.section] || ['checkouts', 'paid', 'live_usd', 'test_usd', 'reviews', 'mismatches'];
        bar.replaceChildren(...names.map(name => {
            const cell = element('div', fields[name], 'text-xs text-slate-500 mt-2');
            const value = name.endsWith('_usd') ? money(m[name]) :
                name === 'mean_rating' ? (m[name] == null ? '—' : m[name] + '/5') : m[name] ?? 0;
            cell.append(element('strong', value, 'block text-lg text-slate-900'));
            return cell;
        }));
    }

    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        let status;
        try {
            const res = await fetch(root.dataset.feed, {
                headers: {Accept: 'application/json'}, cache: 'no-store', signal: AbortSignal.timeout(15000)
            });
            if (!res.ok) throw new Error();
            const data = await res.json();
            if (!Array.isArray(data.items) || !data.metrics) throw new Error();
            const signature = JSON.stringify(data);
            if (signature !== previous) {
                items = data.items;
                const existing = new Map([...list.children].map(row => [row.dataset.token, row]));
                list.replaceChildren(...items.map(item => existing.get(token(item)) || entry(item)));
                if (!items.length) list.append(element('p', 'No activity yet', 'p-4'));
                renderMetrics(data.metrics);
                if (firstOpen && !panel.hidden) {
                    firstOpen = false;
                    mark(items.map(token));
                } else badge();
                previous = signature;
            }
            status = 'BigQuery checked ' + new Date().toLocaleTimeString() + ' · Counts include tests';
        } catch {
            status = 'BigQuery unavailable · ' + (previous ? 'Showing last results' : 'Retrying automatically');
        } finally {
            busy = false;
            const stateEl = byId('state');
            const healthEl = byId('health');
            if (stateEl) stateEl.textContent = status;
            if (healthEl) healthEl.textContent = status;
        }
    }
    document.addEventListener('visibilitychange', refresh);
    setInterval(refresh, 12000);
    refresh();
})();
