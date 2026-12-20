import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import * as echarts from 'echarts';

window.Alpine = Alpine;
window.Chart = Chart;
window.echarts = echarts;

window.formatAuditAiMarkdown = function formatAuditAiMarkdown(raw) {
    if (!raw) return '';

    const escaped = String(raw)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const applyInline = (line) => line
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/`([^`]+)`/g, '<code class="px-1.5 py-0.5 rounded bg-slate-100 text-[13px] font-mono text-[#0B1F3A]">$1</code>');

    const lines = escaped.split(/\r?\n/);
    const htmlParts = [];
    let inList = false;

    for (const rawLine of lines) {
        const line = rawLine.trim();
        if (!line) {
            if (inList) {
                htmlParts.push('</ul>');
                inList = false;
            }
            continue;
        }

        if (/^[-*]\s+/.test(line)) {
            if (!inList) {
                htmlParts.push('<ul>');
                inList = true;
            }
            htmlParts.push(`<li>${applyInline(line.replace(/^[-*]\s+/, ''))}</li>`);
            continue;
        }

        if (inList) {
            htmlParts.push('</ul>');
            inList = false;
        }

        if (/^#{1,3}\s+/.test(line)) {
            htmlParts.push(`<h3>${applyInline(line.replace(/^#{1,3}\s+/, ''))}</h3>`);
        } else {
            htmlParts.push(`<p>${applyInline(line)}</p>`);
        }
    }

    if (inList) {
        htmlParts.push('</ul>');
    }

    return htmlParts.join('');
};

window.formatAuditCell = function formatAuditCell(value, colName = '') {
    if (value === null || value === undefined || value === '') return '';
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';

    const col = String(colName).toLowerCase();
    const numeric = typeof value === 'number' ? value : (typeof value === 'string' && /^-?\d+(\.\d+)?$/.test(value.trim()) ? Number(value) : NaN);

    if (!Number.isNaN(numeric)) {
        if (col.endsWith('_usd')) {
            return '$' + numeric.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        if (col.endsWith('_pct') || col.includes('rate') || col.includes('ratio')) {
            return numeric.toLocaleString(undefined, { maximumFractionDigits: 2 }) + '%';
        }
        if (Number.isInteger(numeric)) {
            return numeric.toLocaleString();
        }
        return numeric.toLocaleString(undefined, { maximumFractionDigits: 2 });
    }

    return String(value);
};

Alpine.store('auditShell', {
    aiDrawerOpen: false,
    mobileMenuOpen: false,
    aiPrompt: '',
    aiLoading: false,
    aiError: '',
    aiHistory: [],

    openAiDrawer(initialPrompt = '') {
        this.aiDrawerOpen = true;
        if (initialPrompt) {
            this.aiPrompt = initialPrompt;
        }
    },

    closeAiDrawer() {
        this.aiDrawerOpen = false;
    },

    toggleAiDrawer() {
        this.aiDrawerOpen = !this.aiDrawerOpen;
    },

    clearAiHistory() {
        this.aiHistory = [];
        this.aiError = '';
        this.aiPrompt = '';
    },

    latestAssistantId() {
        for (let i = this.aiHistory.length - 1; i >= 0; i--) {
            if (this.aiHistory[i].role === 'assistant' && !this.aiHistory[i].isError) {
                return this.aiHistory[i].id;
            }
        }
        return null;
    },

    inspectDrawerRow(msg, rowIndex) {
        const target = msg.rowInspectors ? msg.rowInspectors[rowIndex] : null;
        if (!target || !target.type || !target.id) return;
        if (window.Alpine && window.Alpine.store('recordInspector')) {
            window.Alpine.store('recordInspector').open(target.type, target.id, {}, false);
        }
    },

    async copyDrawerText(text, msg, flagKey) {
        if (!text) return;
        try {
            await navigator.clipboard.writeText(text);
            msg[flagKey] = true;
            setTimeout(() => {
                msg[flagKey] = false;
            }, 1600);
        } catch (_) {}
    },

    scrollDrawerToBottom() {
        requestAnimationFrame(() => {
            const container = document.getElementById('audit-ai-drawer-scroll');
            if (container) {
                container.scrollTop = container.scrollHeight;
            }
        });
    },

    async submitShellPrompt(overridePrompt = null) {
        const text = (overridePrompt !== null ? String(overridePrompt) : this.aiPrompt).trim();
        if (!text || this.aiLoading) return;

        const historyPayload = this.aiHistory
            .filter((m) => !m.isError)
            .slice(-6)
            .map((m) => ({
                role: m.role,
                content: m.content,
            }));

        this.aiError = '';
        this.aiLoading = true;

        this.aiHistory.push({
            id: Date.now(),
            role: 'user',
            content: text,
        });

        this.aiPrompt = '';
        this.scrollDrawerToBottom();

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const response = await fetch('/audit/ai-assistant/query', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    prompt: text,
                    history: historyPayload,
                }),
            });

            const payload = await response.json();

            if (!response.ok || !payload.ok) {
                throw new Error(payload.message || 'Audit AI inquiry could not be completed.');
            }

            const result = payload.result;
            const inspectors = (result.row_inspectors || []).slice(0, 8);
            const metaParts = [];
            if (result.total_rows > 0) {
                metaParts.push(`${result.total_rows} ${result.total_rows === 1 ? 'record' : 'records'}`);
            }
            if (result.data_source === 'bigquery') {
                metaParts.push('Live Warehouse');
            }

            this.aiHistory.push({
                id: Date.now() + 1,
                role: 'assistant',
                content: result.summary,
                sql: result.sql || '',
                showSql: false,
                columns: result.columns || [],
                columnLabels: result.column_labels || {},
                rows: (result.rows || []).slice(0, 8),
                rowInspectors: inspectors,
                hasInspectableRows: inspectors.some((item) => item !== null),
                totalRows: result.total_rows || 0,
                exportUrl: result.export_url || null,
                followUps: result.follow_ups || [],
                metaLabel: metaParts.join(' | '),
                copiedSummary: false,
                copiedSql: false,
                isError: false,
            });
        } catch (err) {
            this.aiError = err instanceof Error ? err.message : 'Unable to reach Audit AI.';
            this.aiHistory.push({
                id: Date.now() + 1,
                role: 'assistant',
                content: this.aiError,
                isError: true,
            });
        } finally {
            this.aiLoading = false;
            this.scrollDrawerToBottom();
        }
    },
});

Alpine.store('recordInspector', {
    isOpen: false,
    loading: false,
    error: '',
    data: null,
    history: [],

    async open(type, id = '', context = {}, pushHistory = false) {
        if (!type) return;

        if (pushHistory && this.data) {
            this.history.push(this.data);
        } else if (!pushHistory) {
            this.history = [];
        }

        this.isOpen = true;
        this.loading = true;
        this.error = '';

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const response = await fetch('/audit/inspect-record', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    type,
                    id: String(id ?? ''),
                    context: context || {},
                }),
            });

            const payload = await response.json();

            if (!response.ok || !payload.ok) {
                throw new Error(payload.message || 'Unable to retrieve record details from the audit warehouse.');
            }

            this.data = payload;
        } catch (err) {
            this.error = err instanceof Error ? err.message : 'Unable to load record details.';
            this.data = null;
        } finally {
            this.loading = false;
        }
    },

    goBack() {
        if (this.history.length > 0) {
            this.error = '';
            this.data = this.history.pop();
        }
    },

    async goToPage(page) {
        const pg = this.data?.pagination;
        if (!pg || page < 1 || page > pg.total_pages || this.loading) return;

        const savedHistory = [...this.history];
        await this.open(pg.type, pg.id, { ...(pg.context || {}), page }, false);
        this.history = savedHistory;
    },

    close() {
        this.isOpen = false;
        this.error = '';
        this.history = [];
    },
});

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;

    // Ignore clicks on interactive controls inside table rows
    if (target.closest('a, button, select, option, input, textarea, label, form')) {
        return;
    }

    const row = target.closest('[data-inspect-type]');
    if (!row) return;

    const type = row.getAttribute('data-inspect-type');
    const id = row.getAttribute('data-inspect-id') || '';
    const rawContext = row.getAttribute('data-inspect-context');
    let context = {};
    if (rawContext) {
        try {
            context = JSON.parse(rawContext);
        } catch {
            context = {};
        }
    }

    if (window.Alpine && window.Alpine.store('recordInspector')) {
        window.Alpine.store('recordInspector').open(type, id, context, false);
    }
});

Alpine.data('globalAuditSearch', () => ({
    query: '',
    suggestUrl: '/audit/search/suggest',
    searchUrl: '/audit/search',
    open: false,
    loading: false,
    error: '',
    groups: [],
    total: 0,
    timer: null,
    controller: null,

    init() {
        this.query = this.$el.dataset.initialQuery || '';
        this.suggestUrl = this.$el.dataset.suggestUrl || '/audit/search/suggest';
        this.searchUrl = this.$el.dataset.searchUrl || '/audit/search';
    },

    onInput() {
        clearTimeout(this.timer);
        const q = this.query.trim();
        if (q.length < 2) {
            if (this.controller) this.controller.abort();
            this.groups = [];
            this.total = 0;
            this.loading = false;
            this.error = '';
            this.open = false;
            return;
        }
        this.loading = true;
        this.open = true;
        this.timer = setTimeout(() => this.fetchSuggestions(), 320);
    },

    async fetchSuggestions() {
        const q = this.query.trim();
        if (q.length < 2) return;

        if (this.controller) {
            this.controller.abort();
        }
        this.controller = new AbortController();
        this.loading = true;
        this.error = '';

        try {
            const res = await fetch(`${this.suggestUrl}?q=${encodeURIComponent(q)}`, {
                headers: { 'Accept': 'application/json' },
                signal: this.controller.signal,
            });
            if (!res.ok) {
                throw new Error('Search service temporarily unavailable.');
            }
            const data = await res.json();
            this.groups = data.groups || [];
            this.total = data.total || 0;
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            this.error = 'Unable to load instant matches. Press Enter for full search.';
            this.groups = [];
            this.total = 0;
        } finally {
            this.loading = false;
        }
    },

    openRecord(item) {
        this.open = false;
        if (item.inspect && item.inspect.type && item.inspect.id && window.Alpine?.store('recordInspector')) {
            window.Alpine.store('recordInspector').open(item.inspect.type, item.inspect.id, {}, false);
        } else {
            window.location.href = `${this.searchUrl}?q=${encodeURIComponent(this.query.trim())}`;
        }
    },

    fullSearchHref() {
        const q = this.query.trim();
        return q ? `${this.searchUrl}?q=${encodeURIComponent(q)}` : this.searchUrl;
    },
}));

Alpine.start();
