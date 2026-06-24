// Дашборд: сітка нотаток із пошуком, фільтрами та перетягуванням (drag & drop).
import { store } from '../store.js';
import { Sidebar } from './Sidebar.js';
import { NoteCard } from './NoteCard.js';
import { NoteEditor } from './NoteEditor.js';

export const Dashboard = {
    components: { Sidebar, NoteCard, NoteEditor },
    data() {
        return { editing: null, showEditor: false };
    },
    computed: {
        s() { return store; },
        // Реактивна вибірка: застосовує всі фільтри миттєво, без перезавантаження.
        visibleNotes() {
            let list = store.notes;
            const f = store.filter;
            if (f.category) list = list.filter(n => n.category === f.category);
            if (f.type) list = list.filter(n => n.type === f.type);
            if (f.tag) list = list.filter(n => (n.tags || '').split(',').map(x => x.trim()).includes(f.tag));
            if (f.q) {
                const q = f.q.toLowerCase();
                list = list.filter(n => (n.title + ' ' + n.content + ' ' + n.tags).toLowerCase().includes(q));
            }
            return list;
        },
    },
    methods: {
        t(k) { return store.t(k); },
        openNew(type) { this.editing = { type }; this.showEditor = true; },
        openEdit(note) { this.editing = note; this.showEditor = true; },
        closeEditor() { this.showEditor = false; this.editing = null; },
        // Перетягування картки на інше місце -> зберігаємо новий порядок.
        onDrop(e) {
            const draggedId = Number(e.dataTransfer.getData('text/plain'));
            const card = e.target.closest('.note-card');
            const targetId = card ? Number(card.dataset.id) : null;
            if (!draggedId || draggedId === targetId) return;
            const arr = store.notes;
            const from = arr.findIndex(n => n.id === draggedId);
            if (from === -1) return;
            const [moved] = arr.splice(from, 1);
            const to = targetId ? arr.findIndex(n => n.id === targetId) : arr.length;
            arr.splice(to === -1 ? arr.length : to, 0, moved);
            store.reorder(arr.map(n => n.id));
        },
    },
    template: `
    <div class="dashboard">
        <Sidebar />

        <section class="board">
            <div class="board-head">
                <h1>{{ t('nav_dashboard') }}</h1>
                <div class="board-actions">
                    <button class="btn primary" @click="openNew('note')">＋ {{ t('dash_add') }}</button>
                    <button class="btn" @click="openNew('task')">＋ {{ t('dash_add_task') }}</button>
                </div>
            </div>

            <p class="tagline">{{ t('tagline') }}</p>

            <div v-if="s.loading" class="empty">…</div>
            <div v-else-if="!visibleNotes.length" class="empty">{{ t('dash_empty') }}</div>

            <div class="notes-grid" @dragover.prevent @drop.prevent="onDrop">
                <NoteCard v-for="n in visibleNotes" :key="n.id" :note="n" @edit="openEdit" />
            </div>
        </section>

        <NoteEditor v-if="showEditor" :model="editing" @close="closeEditor" />
    </div>`,
};
