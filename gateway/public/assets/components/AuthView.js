// Сторінка входу та реєстрації.
import { store } from '../store.js';

export const AuthView = {
    data() {
        return { mode: 'login', email: '', password: '', name: '' };
    },
    computed: {
        s() { return store; },
    },
    methods: {
        t(k) { return store.t(k); },
        async submit() {
            if (this.mode === 'login') {
                await store.login({ email: this.email, password: this.password });
            } else {
                await store.register({ email: this.email, password: this.password, name: this.name });
            }
        },
        toggle() { this.mode = (this.mode === 'login' ? 'register' : 'login'); store.error = ''; },
    },
    template: `
    <div class="auth-wrap">
        <div class="auth-card">
            <div class="auth-emoji">📔</div>
            <h1>{{ t('auth_welcome') }}</h1>
            <p class="muted">{{ t('auth_subtitle') }}</p>

            <form @submit.prevent="submit">
                <input v-if="mode==='register'" class="input" v-model="name" :placeholder="t('auth_name')" required>
                <input class="input" type="email" v-model="email" :placeholder="t('auth_email')" required>
                <input class="input" type="password" v-model="password" :placeholder="t('auth_password')" required>

                <p v-if="s.error" class="form-error">{{ s.error }}</p>

                <button class="btn primary block" type="submit">
                    {{ mode==='login' ? t('auth_sign_in') : t('auth_sign_up') }}
                </button>
            </form>

            <p class="auth-toggle">
                {{ mode==='login' ? t('auth_no_account') : t('auth_have_account') }}
                <button class="link-btn" @click="toggle">
                    {{ mode==='login' ? t('auth_sign_up') : t('auth_sign_in') }}
                </button>
            </p>

            <p class="auth-hint muted">demo: admin@diary.local / admin1234</p>
        </div>
    </div>`,
};
