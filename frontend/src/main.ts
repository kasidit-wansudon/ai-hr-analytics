import { createPinia } from 'pinia'
import { createApp } from 'vue'
import { session } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import App from './App.vue'
import router from './router'
import './style.css'

const app = createApp(App).use(createPinia()).use(router)
session.onExpired = () => {
  useAuthStore().forget()
  void router.push('/login')
}
app.mount('#app')
