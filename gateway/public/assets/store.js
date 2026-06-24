// Модуль збереження стану та реактивного оновлення (state store на Vue reactive).
// Єдине джерело правди для всіх компонентів клієнтської частини.
const { reactive } = Vue;

const boot = JSON.parse(document.getElementById('bootstrap-data').textContent);

export const store = reactive({
    locale: boot.locale,
    csrf: boot.csrf,
    messages: boot.translations || {},
    locales: boot.locales || ['uk', 'en'],
    user: boot.user || null,
    visits: boot.visits || { total: 0, user: 0 },

    notes: [],
    categories: [],
    filter: { category: null, tag: null, q: '', type: null },

    view: (boot.user ? 'dashboard' : 'auth'),
    loading: false,
    error: '',
    flash: '',

    // Переклад ключа поточною мовою.
    t(key, params = {}) {
        let text = this.messages[key] ?? key;
        for (const [k, v] of Object.entries(params)) {
            text = text.replaceAll(':' + k, v);
        }
        return text;
    },

    // Універсальний запит до шлюзу. Сесійна cookie додається автоматично,
    // токен CSRF - у заголовку (захист від міжсайтових запитів).
    // Якщо токен застарів (419) - оновлюємо його й повторюємо запит один раз.
    async api(method, path, body = null, retried = false) {
        const opts = {
            method,
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': this.csrf },
        };
        if (body !== null) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const res = await fetch('/api' + path, opts);
        if (res.status === 419 && !retried) {
            await this.refreshCsrf();
            return this.api(method, path, body, true);
        }
        let data = {};
        try { data = await res.json(); } catch (e) { /* порожня відповідь */ }
        return { ok: res.ok, status: res.status, data };
    },

    // Отримати свіжий CSRF-токен із сервера (самовідновлення сесії).
    async refreshCsrf() {
        try {
            const res = await fetch('/api/bootstrap', { credentials: 'same-origin' });
            if (res.ok) { this.csrf = (await res.json()).csrf; }
        } catch (e) { /* мережа недоступна */ }
    },

    async setLocale(lang) {
        const { ok, data } = await this.api('POST', '/lang', { lang });
        if (ok) {
            this.locale = data.locale;
            this.messages = data.translations;
            document.documentElement.lang = lang;
        }
    },

    async register(payload) {
        this.error = '';
        const { ok, data } = await this.api('POST', '/auth/register', payload);
        if (ok) { this.user = data.user; this.view = 'dashboard'; await this.loadNotes(); }
        else { this.error = this.t('err_' + (data.error || 'generic')); }
        return ok;
    },

    async login(payload) {
        this.error = '';
        const { ok, data } = await this.api('POST', '/auth/login', payload);
        if (ok) { this.user = data.user; this.view = 'dashboard'; await this.loadNotes(); }
        else { this.error = this.t('err_' + (data.error || 'generic')); }
        return ok;
    },

    async logout() {
        await this.api('POST', '/auth/logout');
        this.user = null;
        this.notes = [];
        this.view = 'auth';
    },

    async loadNotes() {
        this.loading = true;
        const { ok, data } = await this.api('GET', '/notes');
        if (ok) { this.notes = data.notes; this.categories = data.categories; }
        this.loading = false;
    },

    async saveNote(payload) {
        if (payload.id) {
            const { ok, data } = await this.api('PUT', '/notes/' + payload.id, payload);
            if (ok) { this.replaceNote(data); }
            return ok;
        }
        const { ok, data } = await this.api('POST', '/notes', payload);
        if (ok) { this.notes.unshift(data); this.refreshCategories(); }
        return ok;
    },

    async deleteNote(id) {
        const { ok } = await this.api('DELETE', '/notes/' + id);
        if (ok) { this.notes = this.notes.filter(n => n.id !== id); this.refreshCategories(); }
    },

    async togglePin(id) {
        const { ok, data } = await this.api('POST', '/notes/' + id + '/pin');
        if (ok) { this.replaceNote(data); }
    },

    async toggleDone(id) {
        const { ok, data } = await this.api('POST', '/notes/' + id + '/done');
        if (ok) { this.replaceNote(data); }
    },

    async convert(id) {
        const { ok, data } = await this.api('POST', '/notes/' + id + '/convert');
        if (ok) { this.replaceNote(data); }
    },

    async reorder(orderedIds) {
        await this.api('POST', '/notes/reorder', { order: orderedIds });
    },

    async uploadAttachment(noteId, file) {
        const form = new FormData();
        form.append('file', file);
        const res = await fetch('/api/notes/' + noteId + '/attachments', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': this.csrf },
            body: form,
        });
        if (res.ok) { this.replaceNote(await res.json()); return true; }
        return false;
    },

    async updateProfile(payload) {
        this.error = ''; this.flash = '';
        const { ok, data } = await this.api('PUT', '/auth/profile', payload);
        if (ok) {
            this.user = data;
            this.flash = this.t('profile_saved');
            if (data.locale && data.locale !== this.locale) { await this.setLocale(data.locale); }
        } else {
            this.error = this.t('err_' + (data.error || 'generic'));
        }
        return ok;
    },

    async loadUsers() {
        const { ok, data } = await this.api('GET', '/auth/users');
        return ok ? data.users : [];
    },

    async setRole(id, role) {
        await this.api('PUT', '/auth/users/' + id + '/role', { role });
    },

    async loadLogs() {
        const { ok, data } = await this.api('GET', '/admin/logs');
        return ok ? data.logs : [];
    },

    // --- допоміжні (локальне оновлення стану для реактивності) ---
    replaceNote(note) {
        const i = this.notes.findIndex(n => n.id === note.id);
        if (i !== -1) { this.notes[i] = note; }
        this.refreshCategories();
    },

    refreshCategories() {
        const counts = {};
        for (const n of this.notes) { counts[n.category] = (counts[n.category] || 0) + 1; }
        this.categories = Object.entries(counts).map(([category, count]) => ({ category, count }));
    },
});
