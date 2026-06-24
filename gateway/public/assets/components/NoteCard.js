// Картка нотатки/задачі. Підтримує закріплення, виконання, перетворення, вкладення.
import { store } from '../store.js';

export const NoteCard = {
    props: ['note'],
    emits: ['edit'],
    computed: {
        s() { return store; },
        tagList() {
            return (this.note.tags || '').split(',').map(x => x.trim()).filter(Boolean);
        },
    },
    methods: {
        t(k) { return store.t(k); },
        pin() { store.togglePin(this.note.id); },
        done() { store.toggleDone(this.note.id); },
        convert() { store.convert(this.note.id); },
        edit() { this.$emit('edit', this.note); },
        remove() { if (confirm(store.t('note_confirm_del'))) store.deleteNote(this.note.id); },
        // Drag & drop: запам'ятати id картки, що перетягується.
        onDragStart(e) {
            e.dataTransfer.setData('text/plain', String(this.note.id));
            e.dataTransfer.effectAllowed = 'move';
        },
    },
    template: `
    <article class="note-card" :style="{ background: note.color }"
             :class="{ pinned: note.pinned, done: note.done }"
             draggable="true" @dragstart="onDragStart" :data-id="note.id">

        <div class="note-top">
            <span class="note-type">{{ note.type === 'task' ? '✅' : '📝' }}</span>
            <button class="icon-btn" :class="{on: note.pinned}" @click="pin"
                    :title="note.pinned ? t('note_unpin') : t('note_pin')">📌</button>
        </div>

        <h3 class="note-title" v-if="note.title">{{ note.title }}</h3>
        <p class="note-content">{{ note.content }}</p>

        <div class="note-attachments" v-if="note.attachments && note.attachments.length">
            <a v-for="a in note.attachments" :key="a.id" class="attach"
               :href="'/uploads/' + a.file" target="_blank">📎 {{ a.name }}</a>
        </div>

        <div class="note-tags" v-if="tagList.length">
            <span v-for="tag in tagList" :key="tag" class="tag">#{{ tag }}</span>
        </div>

        <div class="note-actions">
            <label v-if="note.type === 'task'" class="done-check">
                <input type="checkbox" :checked="note.done" @change="done"> {{ t('note_done') }}
            </label>
            <button class="link-btn" @click="convert">
                {{ note.type === 'task' ? t('note_to_note') : t('note_to_task') }}
            </button>
            <button class="link-btn" @click="edit">{{ t('note_edit') }}</button>
            <button class="link-btn danger" @click="remove">{{ t('note_delete') }}</button>
        </div>
    </article>`,
};
