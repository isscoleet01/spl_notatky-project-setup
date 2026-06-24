// Модальний редактор нотатки/задачі: створення, редагування, додавання файлів.
import { store } from '../store.js';

const CATEGORIES = ['general', 'victories', 'gratitude', 'tasks', 'ideas', 'shopping'];
const COLORS = ['#fff7d6', '#ffe0e6', '#e6f7d9', '#e0f0ff', '#f0e6ff', '#ffe9d6'];

export const NoteEditor = {
    props: ['model'],
    emits: ['close'],
    data() {
        return {
            form: {
                id: this.model?.id || null,
                type: this.model?.type || 'note',
                title: this.model?.title || '',
                content: this.model?.content || '',
                category: this.model?.category || 'general',
                tags: this.model?.tags || '',
                color: this.model?.color || '#fff7d6',
            },
            categories: CATEGORIES,
            colors: COLORS,
            saving: false,
        };
    },
    computed: {
        s() { return store; },
        attachments() {
            const fresh = store.notes.find(n => n.id === this.form.id);
            return fresh?.attachments || [];
        },
    },
    methods: {
        t(k) { return store.t(k); },
        catLabel(c) { return store.t('cat_' + c); },
        async save() {
            this.saving = true;
            const ok = await store.saveNote({ ...this.form });
            this.saving = false;
            if (ok) this.$emit('close');
        },
        async onFile(e) {
            const file = e.target.files[0];
            if (!file || !this.form.id) return;
            await store.uploadAttachment(this.form.id, file);
            e.target.value = '';
        },
    },
    template: `
    <div class="modal-overlay" @click.self="$emit('close')">
        <div class="modal">
            <h2>{{ form.id ? t('note_edit') : t('note_new') }}</h2>

            <div class="field-row">
                <label class="seg">
                    <input type="radio" value="note" v-model="form.type"> {{ t('dash_notes') }}
                </label>
                <label class="seg">
                    <input type="radio" value="task" v-model="form.type"> {{ t('dash_tasks') }}
                </label>
            </div>

            <input class="input" v-model="form.title" :placeholder="t('note_title')" maxlength="200">
            <textarea class="input area" v-model="form.content" :placeholder="t('note_content')" rows="5"></textarea>

            <div class="field-row">
                <select class="input" v-model="form.category">
                    <option v-for="c in categories" :key="c" :value="c">{{ catLabel(c) }}</option>
                </select>
                <input class="input" v-model="form.tags" :placeholder="t('note_tags')">
            </div>

            <div class="color-row">
                <span class="muted">{{ t('note_color') }}:</span>
                <button v-for="col in colors" :key="col" class="swatch"
                        :style="{ background: col }" :class="{ sel: form.color === col }"
                        @click="form.color = col"></button>
            </div>

            <div class="attach-row" v-if="form.id">
                <label class="file-btn">📎 {{ t('note_attach') }}
                    <input type="file" hidden @change="onFile"
                           accept="image/*,application/pdf,text/plain">
                </label>
                <a v-for="a in attachments" :key="a.id" class="attach"
                   :href="'/uploads/' + a.file" target="_blank">{{ a.name }}</a>
            </div>

            <div class="modal-actions">
                <button class="btn ghost" @click="$emit('close')">{{ t('note_cancel') }}</button>
                <button class="btn primary" :disabled="saving" @click="save">{{ t('note_save') }}</button>
            </div>
        </div>
    </div>`,
};
