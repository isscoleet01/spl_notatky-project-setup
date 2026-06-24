// Бічна панель (сайдбар): фільтр за категоріями, типом, тегами, лічильник відвідувань.
import { store } from '../store.js';

const ICONS = {
    victories: '🏆', gratitude: '🙏', tasks: '✅',
    ideas: '💡', shopping: '🛒', general: '📝',
};

export const Sidebar = {
    computed: {
        s() { return store; },
        tags() {
            const set = new Set();
            for (const n of store.notes) {
                (n.tags || '').split(',').map(x => x.trim()).filter(Boolean).forEach(t => set.add(t));
            }
            return [...set];
        },
    },
    methods: {
        t(k) { return store.t(k); },
        icon(c) { return ICONS[c] || '📂'; },
        catLabel(c) { return store.t('cat_' + c) === 'cat_' + c ? c : store.t('cat_' + c); },
        pickCategory(c) { store.filter.category = (store.filter.category === c ? null : c); },
        pickType(tp) { store.filter.type = (store.filter.type === tp ? null : tp); },
        pickTag(tag) { store.filter.tag = (store.filter.tag === tag ? null : tag); },
        clearAll() { store.filter = { category: null, tag: null, q: '', type: null }; },
    },
    template: `
    <aside class="sidebar">
        <button class="side-item" :class="{active: !s.filter.category && !s.filter.type}" @click="clearAll">
            <span class="ico">📚</span> {{ t('dash_all') }}
        </button>

        <div class="side-group">
            <button class="side-item" :class="{active: s.filter.type==='note'}" @click="pickType('note')">
                <span class="ico">📝</span> {{ t('dash_notes') }}
            </button>
            <button class="side-item" :class="{active: s.filter.type==='task'}" @click="pickType('task')">
                <span class="ico">✅</span> {{ t('dash_tasks') }}
            </button>
        </div>

        <div class="side-title">{{ t('note_category') }}</div>
        <div class="side-group">
            <button v-for="c in s.categories" :key="c.category" class="side-item"
                    :class="{active: s.filter.category === c.category}" @click="pickCategory(c.category)">
                <span class="ico">{{ icon(c.category) }}</span>
                <span class="side-label">{{ catLabel(c.category) }}</span>
                <span class="badge">{{ c.count }}</span>
            </button>
        </div>

        <div v-if="tags.length" class="side-title">{{ t('dash_filter_tag') }}</div>
        <div class="tag-cloud">
            <button v-for="tag in tags" :key="tag" class="tag-chip"
                    :class="{active: s.filter.tag === tag}" @click="pickTag(tag)">#{{ tag }}</button>
        </div>

        <div class="visits">
            <div>{{ t('visits_total') }}: <b>{{ s.visits.total }}</b></div>
            <div>{{ t('visits_you') }}: <b>{{ s.visits.user }}</b></div>
        </div>
    </aside>`,
};
