import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import * as Sentry from '@sentry/vue'

import 'bootstrap/dist/css/bootstrap.min.css'
import './assets/main.css'

const app = createApp(App)

if (import.meta.env.PROD) {
  Sentry.init({
    app,
    environment: import.meta.env.MODE,
    dsn: 'https://720d793acf694bf79f43181d0663f880@o4504837917048832.ingest.sentry.io/4504837920587776',
    integrations: [Sentry.browserTracingIntegration({ router })],
    tracePropagationTargets: ['thacer.archaiodata.com', /^\//],
    // To use sentry in dev : disable the "if" above, and replace tracePropagationTargets by this :
    // tracePropagationTargets: ['localhost', '127.0.0.1', 'thacer.archaiodata.com', /^\//],

    // Performance is measured for 10% of the visits. All the errors are reported.
    tracesSampleRate: 0.1,
    // By default, Sentry would also collect personal data, such as the IP address
    dataCollection: { userInfo: false, cookies: false, httpBodies: [] }
  })
}

app.use(router)

app.mount('#app')
