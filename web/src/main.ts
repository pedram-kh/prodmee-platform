import './shared/design-system/base.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import { createAppRouter } from './router'
import { createAppI18n } from './i18n'

const app = createApp(App)

app.use(createPinia())
app.use(createAppI18n())
app.use(createAppRouter())

app.mount('#app')
