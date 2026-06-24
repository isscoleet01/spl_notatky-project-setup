// Точка входу клієнтської частини. Збирає компоненти у застосунок Vue 3
// з реактивним станом і перемиканням сторінок без перезавантаження.
import { store } from './store.js';
import { TopBar } from './components/TopBar.js';
import { AuthView } from './components/AuthView.js';
import { Dashboard } from './components/Dashboard.js';
import { ProfileView } from './components/ProfileView.js';
import { AdminView } from './components/AdminView.js';

const { createApp } = Vue;

const App = {
    components: { TopBar, AuthView, Dashboard, ProfileView, AdminView },
    computed: {
        s() { return store; },
        currentView() {
            if (!store.user) return 'AuthView';
            return { dashboard: 'Dashboard', profile: 'ProfileView', admin: 'AdminView' }[store.view] || 'Dashboard';
        },
    },
    async mounted() {
        document.documentElement.lang = store.locale;
        if (store.user) await store.loadNotes();
    },
    template: `
    <TopBar />
    <main class="app-main">
        <component :is="currentView" />
    </main>
    <footer class="app-footer">{{ store.t('footer') }}</footer>`,
    data() { return { store }; },
};

createApp(App).mount('#app');
