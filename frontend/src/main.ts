import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import './assets/main.css'
import router from './router'

localStorage.removeItem('rebbastudio.proposals')

const app = createApp(App)
app.use(createPinia())
app.use(router)
app.mount('#app')
