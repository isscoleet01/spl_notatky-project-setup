// Сторінка профілю користувача з можливістю редагування.
import { store } from '../store.js';

export const ProfileView = {
    data() {
        return {
            name: store.user?.name || '',
            bio: store.user?.bio || '',
            locale: store.user?.locale || store.locale,
            password: '',
        };
    },
    computed: {
        s() { return store; },
    },
    methods: {
        t(k) { return store.t(k); },
        async save() {
            const ok = await store.updateProfile({
                name: this.name, bio: this.bio, locale: this.locale, password: this.password,
            });
            if (ok) this.password = '';
        },
    },
    template: `
    <div class="page">
        <div class="card-panel">
            <h1>{{ t('profile_title') }}</h1>

            <div class="profile-head">
                <div class="avatar">{{ (s.user.name || '?').charAt(0).toUpperCase() }}</div>
                <div>
                    <div class="profile-email">{{ s.user.email }}</div>
                    <span class="role-badge" :class="s.user.role">{{ t('profile_role') }}: {{ s.user.role }}</span>
                </div>
            </div>

            <label class="lbl">{{ t('auth_name') }}</label>
            <input class="input" v-model="name">

            <label class="lbl">{{ t('profile_bio') }}</label>
            <textarea class="input area" v-model="bio" rows="3"></textarea>

            <label class="lbl">{{ t('profile_lang') }}</label>
            <select class="input" v-model="locale">
                <option v-for="l in s.locales" :key="l" :value="l">{{ l.toUpperCase() }}</option>
            </select>

            <label class="lbl">{{ t('profile_newpass') }}</label>
            <input class="input" type="password" v-model="password" autocomplete="new-password">

            <p v-if="s.error" class="form-error">{{ s.error }}</p>
            <p v-if="s.flash" class="form-ok">{{ s.flash }}</p>

            <button class="btn primary" @click="save">{{ t('profile_save') }}</button>
        </div>
    </div>`,
};
