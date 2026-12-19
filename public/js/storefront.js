(() => {
    'use strict';
    const byId = id => document.getElementById('store-' + id);
    const root = byId('alerts');
    if (!root || !byId('metrics')) return;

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
    try { read = new Set(JSON.parse(localStorage.getItem(key) || '[]')); } catch {}
    const token = item => item.activity_id + '/' + item.revision;

    function badge() {
        const n = items.filter(item => !read.has(token(item))).length;
        byId('count').textContent = n || '';
        byId('count').hidden = !n;
        byId('read').disabled = !n;
        toggle.setAttribute('aria-label', 'RedHotDealz updates, ' + n + ' unread');
        for (const row of list.children) {
            if (row.dataset.token) row.style.background = read.has(row.dataset.token) ? 'white' : '#eff6ff';
        }
    }

    function mark(tokens) {
        read = new Set([...read, ...tokens].slice(-250));
        try { localStorage.setItem(key, JSON.stringify([...read])); } catch {}
        badge();
    }

    function show(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) refresh();
    }
    toggle.onclick = () => show(panel.hidden);
    byId('read').onclick = () => mark(items.map(token));
    document.addEventListener('click', e => { if (!root.contains(e.target)) show(false); });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !panel.hidden) { show(false); toggle.focus(); }
    });

    function element(tag, text, css) {
        const el = document.createElement(tag);
        el.textContent = text;
        el.className = css;
        return el;
    }

    function entry(item) {
        const row = document.createElement('details');
        row.dataset.token = token(item);
        row.className = 'p-3 border-b border-slate-100';
        const review = item.kind === 'review';
        const type = {redhotdealz_test: 'Test', redhotdealz_live: 'Live'}[item.source] || 'Unverified';
        const amount = item.currency === 'USD' ? money(item.amount_minor) : item.currency;
        const title = review ? 'Review · ' + item.rating + '/5' :
            [type + ' ' + item.kind, amount, item.status].join(' · ');
        const summary = element('summary', title, 'cursor-pointer font-semibold');
        summary.append(element('span', item.reference + ' · ' + new Date(Number(item.event_ms)).toLocaleString(),
            'block text-xs font-normal text-slate-500 mt-1'));
        const match = item.matched == null ? '' : item.matched ? ' · Payment matched' : ' · Check payment mismatch';
        row.append(summary, element('p', (item.product_code || 'No product code') + match, 'text-xs mt-2'));
        row.ontoggle = () => { if (row.open) mark([row.dataset.token]); };
        return row;
    }

    function renderMetrics(m) {
        const bar = byId('metrics');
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
                badge();
                previous = signature;
            }
            status = 'BigQuery checked ' + new Date().toLocaleTimeString() + ' · Counts include tests';
        } catch {
            status = 'BigQuery unavailable · ' + (previous ? 'Showing last results' : 'Retrying automatically');
        } finally {
            busy = false;
            byId('state').textContent = byId('health').textContent = status;
        }
    }
    document.addEventListener('visibilitychange', refresh);
    setInterval(refresh, 12000);
    refresh();
})();
