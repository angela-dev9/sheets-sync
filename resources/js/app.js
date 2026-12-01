import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

/**
 * Column-mapping editor: rows of (sheet header -> db column, type, key).
 * "Load columns from sheet" reads the header row via /tabs/{id}/preview.
 */
Alpine.data('mappingEditor', (initial) => ({
    rows: initial.columns.length ? initial.columns : [],
    previewUrl: initial.previewUrl,
    headerRow: initial.headerRow,
    headers: [],
    totalRows: null,
    loading: false,
    error: null,
    mode: initial.mode,

    init() {
        if (!this.rows.length) this.addRow();
        this.loadHeaders(false);
    },
    addRow(source = '', target = '', type = 'string') {
        this.rows.push({ source_column: source, target_column: target, data_type: type, date_format: '', is_key: false });
    },
    removeRow(i) {
        this.rows.splice(i, 1);
        if (!this.rows.length) this.addRow();
    },
    move(i, delta) {
        const j = i + delta;
        if (j < 0 || j >= this.rows.length) return;
        [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]];
    },
    async loadHeaders(fill = true) {
        this.loading = true;
        this.error = null;
        try {
            const { data } = await window.axios.get(this.previewUrl, { params: { header_row: this.headerRow } });
            this.headers = data.headers;
            this.totalRows = data.total_rows;
            if (fill) this.addAllHeaders();
        } catch (e) {
            this.error = e.response?.data?.message ?? e.message;
        } finally {
            this.loading = false;
        }
    },
    guessType(samples) {
        const values = samples.filter((v) => v !== null && v !== '');
        if (!values.length) return 'string';
        if (values.every((v) => typeof v === 'boolean')) return 'boolean';
        if (values.every((v) => typeof v === 'number' && Number.isInteger(v))) return 'integer';
        if (values.every((v) => typeof v === 'number')) return 'decimal';
        if (values.every((v) => /^\d{1,4}[./-]\d{1,2}[./-]\d{1,4}$/.test(String(v)))) return 'date';
        if (values.every((v) => /^[^\d-]*-?[\d\s.,]+[^\d]*$/.test(String(v)))) return 'decimal';
        return values.some((v) => String(v).length > 200) ? 'text' : 'string';
    },
    addAllHeaders() {
        const used = new Set(this.rows.map((r) => r.source_column.toLowerCase().trim()));
        this.rows = this.rows.filter((r) => r.source_column.trim() !== '');
        for (const h of this.headers) {
            if (!used.has(h.name.toLowerCase().trim())) this.addRow(h.name, h.suggested, this.guessType(h.samples));
        }
        if (!this.rows.length) this.addRow();
    },
    samplesFor(source) {
        const h = this.headers.find((x) => x.name.toLowerCase().trim() === String(source).toLowerCase().trim());
        return h ? h.samples.filter((v) => v !== null && v !== '').slice(0, 3).join(' · ') : null;
    },
    isMissing(source) {
        return this.headers.length > 0 && source.trim() !== '' && this.samplesFor(source) === null
            && !this.headers.some((x) => x.name.toLowerCase().trim() === source.toLowerCase().trim());
    },
    suggest(row) {
        if (row.target_column) return;
        const h = this.headers.find((x) => x.name === row.source_column);
        row.target_column = h?.suggested ?? row.source_column.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    },
    get keyCount() {
        return this.rows.filter((r) => r.is_key).length;
    },
}));

Alpine.start();
