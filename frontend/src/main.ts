import './styles/main.scss'

import { createApp } from 'vue'
import App from './App.vue'
import { useAuth } from './composables/useAuth'
import router from './router'
import { handleSessionExpired } from './router/guards'
import { onUnauthenticated } from './services/http'

// Un 401 a mitad del uso (sesión vencida) lleva al login con un aviso.
const { expireSession } = useAuth()
onUnauthenticated(() => handleSessionExpired(router, expireSession))

const app = createApp(App)

app.use(router)

app.mount('#app')
