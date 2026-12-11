<template>
  <main class="auth">
    <form class="auth-card" @submit.prevent="submit">
      <h1>{{ mode === 'login' ? 'Log in' : 'Create your account' }}</h1>

      <label v-if="mode === 'register'">
        Name
        <input v-model="form.name" autocomplete="name" required />
        <small v-if="errors.name">{{ errors.name[0] }}</small>
      </label>

      <label>
        Email
        <input v-model="form.email" type="email" autocomplete="email" required />
        <small v-if="errors.email">{{ errors.email[0] }}</small>
      </label>

      <label>
        Password
        <input v-model="form.password" type="password" minlength="8" autocomplete="current-password" required />
        <small v-if="errors.password">{{ errors.password[0] }}</small>
      </label>

      <button class="primary" :disabled="busy">
        {{ mode === 'login' ? 'Log in' : 'Create account' }}
      </button>

      <p class="switch">
        {{ mode === 'login' ? 'New here?' : 'Already registered?' }}
        <button type="button" class="link" @click="toggleMode">
          {{ mode === 'login' ? 'Create an account' : 'Log in' }}
        </button>
      </p>
    </form>
  </main>
</template>

<script>
export default {
  data() {
    return {
      mode: 'login',
      form: { name: '', email: '', password: '' },
      errors: {},
      busy: false,
    };
  },

  methods: {
    toggleMode() {
      this.mode = this.mode === 'login' ? 'register' : 'login';
      this.errors = {};
    },

    async submit() {
      this.busy = true;
      this.errors = {};
      try {
        await window.axios.post(`/auth/${this.mode}`, this.form);
        window.location.reload(); // reload so the session, CSRF token and websocket start fresh
      } catch (e) {
        this.errors = e.response?.data?.errors ?? { email: ['Something went wrong. Try again.'] };
        this.busy = false;
      }
    },
  },
};
</script>
