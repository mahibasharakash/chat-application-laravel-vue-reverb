import './bootstap.js'; // sets up axios (window.axios) with CSRF handling
import './echo.js';
import { createApp } from 'vue';
import App from './App.vue';

createApp(App).mount('#app');
