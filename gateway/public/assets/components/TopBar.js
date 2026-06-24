// Верхня панель: навігація, пошук, перемикач мови, меню користувача.
import { store } from '../store.js';

export const TopBar = {
    computed: {
        s() { return store; },
    },
    methods: {
        t(k) { return store.t(k); },
        go(view) { store.view = view; },
        switchLang(lang) { if (lang !== store.locale) store.setLocale(lang); },
        logout() { store.logout(); },
    },
    template: `
    <header class="topbar">
        <div class="brand" @click="go('dashboard')">
            <span class="brand-emoji">📔</span>
            <span class="brand-text">{{ t('app_title') }}</span>
        </div>

        <div class="topbar-search" v-if="s.user && s.view === 'dashboard'">
            <input type="search" v-model="s.filter.q" :placeholder="t('dash_search')" aria-label="search">
        </div>

        <nav class="topbar-nav">
            <div class="lang-switch">
                <button v-for="l in s.locales" :key="l"
                        :class="{ active: l === s.locale }" @click="switchLang(l)">{{ l.toUpperCase() }}</button>
            </div>
            <template v-if="s.user">
                <button class="nav-link" :class="{active: s.view==='dashboard'}" @click="go('dashboard')">{{ t('nav_dashboard') }}</button>
                <button class="nav-link" :class="{active: s.view==='profile'}" @click="go('profile')">{{ t('nav_profile') }}</button>
                <button v-if="s.user.role === 'admin'" class="nav-link" :class="{active: s.view==='admin'}" @click="go('admin')">{{ t('nav_admin') }}</button>
                <span class="user-chip">{{ s.user.name }}</span>
                <button class="nav-link danger" @click="logout">{{ t('nav_logout') }}</button>
            </template>
        </nav>
    </header>`,
};
