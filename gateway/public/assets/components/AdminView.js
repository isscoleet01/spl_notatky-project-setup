// Адмін-панель: керування ролями користувачів і перегляд журналу дій.
import { store } from '../store.js';

export const AdminView = {
    data() {
        return { users: [], logs: [], tab: 'users' };
    },
    computed: {
        s() { return store; },
    },
    async mounted() {
        await this.refresh();
    },
    methods: {
        t(k) { return store.t(k); },
        async refresh() {
            this.users = await store.loadUsers();
            this.logs = await store.loadLogs();
        },
        async changeRole(u) {
            const role = u.role === 'admin' ? 'user' : 'admin';
            await store.setRole(u.id, role);
            await this.refresh();
        },
    },
    template: `
    <div class="page">
        <div class="card-panel wide">
            <h1>{{ t('admin_title') }}</h1>

            <div class="tabs">
                <button :class="{active: tab==='users'}" @click="tab='users'">{{ t('admin_users') }}</button>
                <button :class="{active: tab==='logs'}" @click="tab='logs'">{{ t('admin_logs') }}</button>
            </div>

            <table v-if="tab==='users'" class="data-table">
                <thead><tr><th>ID</th><th>{{ t('auth_name') }}</th><th>{{ t('auth_email') }}</th><th>{{ t('profile_role') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="u in users" :key="u.id">
                        <td>{{ u.id }}</td><td>{{ u.name }}</td><td>{{ u.email }}</td>
                        <td><span class="role-badge" :class="u.role">{{ u.role }}</span></td>
                        <td><button class="link-btn" @click="changeRole(u)">
                            {{ u.role==='admin' ? t('admin_make_user') : t('admin_make_admin') }}
                        </button></td>
                    </tr>
                </tbody>
            </table>

            <div v-else class="logs">
                <div v-for="(l, i) in logs" :key="i" class="log-line" :class="l.level">
                    <span class="log-time">{{ l.time }}</span>
                    <span class="log-event">{{ l.event }}</span>
                    <span class="log-ctx">{{ JSON.stringify(l) }}</span>
                </div>
            </div>
        </div>
    </div>`,
};
