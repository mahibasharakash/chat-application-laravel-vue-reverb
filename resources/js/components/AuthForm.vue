<template>
  <main class="auth-page">
    <!-- Left: brand panel (hidden on phones) -->
    <section class="auth-hero" :style="{ background: `linear-gradient(135deg, rgba(5, 28, 34, 0.55) 0%, rgba(5, 28, 34, 0.08) 65%), url('/images/auth-bg.svg') center / cover no-repeat, #0b3b44` }">
      <div class="auth-brand">
        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.6-.8L3 21l1.9-5A8.4 8.4 0 1 1 21 11.5z" />
        </svg>
        <span>{{ appName }}</span>
      </div>

      <div class="auth-copy">
        <h2>Conversations that feel close.</h2>
        <p>Chat one-to-one or in groups, share photos, videos and files, and see who is online. All in one private place.</p>
        <ul class="auth-points">
          <li>Friends-only chats and group rooms</li>
          <li>Photos, videos and documents up to 50 MB</li>
          <li>Instant delivery with live online status</li>
        </ul>
      </div>

      <small class="auth-foot">© {{ year }} {{ appName }}</small>
    </section>

    <!-- Right: the forms -->
    <section class="auth-panel">
      <div class="auth-box">
        <div class="brand-mini">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.6-.8L3 21l1.9-5A8.4 8.4 0 1 1 21 11.5z" />
          </svg>
          {{ appName }}
        </div>

        <h1>{{ title }}</h1>
        <p class="auth-sub">{{ subtitle }}</p>

        <p v-if="notice" class="notice ok" role="status">{{ notice }}</p>
        <p v-if="topError" class="notice err" role="alert">{{ topError }}</p>

        <!-- Reset link: checking -->
        <p v-if="mode === 'reset' && tokenState === 'checking'" class="auth-sub">Checking your reset link…</p>

        <!-- Reset link: expired or already used -->
        <template v-else-if="mode === 'reset' && tokenState === 'invalid'">
          <p class="notice err" role="alert">This reset link is invalid or has expired.</p>
          <button type="button" class="primary" @click="go('forgot')">Request a new link</button>
          <p class="switch"><button type="button" class="link" @click="go('login')">Back to log in</button></p>
        </template>

        <!-- Forgot password: link sent -->
        <template v-else-if="mode === 'forgot' && sent">
          <p class="auth-sub">Check your inbox, and your spam folder too. The link expires after a while.</p>
          <button type="button" class="primary" @click="go('login')">Back to log in</button>
          <p class="switch"><button type="button" class="link" @click="sent = false; notice = ''">Use a different email</button></p>
        </template>

        <!-- The form -->
        <form v-else @submit.prevent="submit">
          <label v-if="mode === 'register'" class="field">
            Name
            <input v-model="form.name" autocomplete="name" required />
            <small v-if="errors.name">{{ errors.name[0] }}</small>
          </label>

          <label v-if="mode !== 'reset'" class="field">
            Email
            <input v-model="form.email" type="email" autocomplete="email" required />
            <small v-if="errors.email">{{ errors.email[0] }}</small>
          </label>
          <p v-else class="auth-sub">
            Resetting the password for <strong>{{ form.email }}</strong>
          </p>

          <template v-if="mode !== 'forgot'">
            <label class="field">
              {{ mode === 'reset' ? 'New password' : 'Password' }}
              <span class="pw">
                <input
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  minlength="8"
                  :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
                  required
                />
                <button type="button" :aria-pressed="showPassword" @click="showPassword = !showPassword">
                  {{ showPassword ? 'Hide' : 'Show' }}
                </button>
              </span>
              <small v-if="errors.password">{{ errors.password[0] }}</small>
            </label>

            <label v-if="mode === 'reset'" class="field">
              Confirm new password
              <input
                v-model="form.password_confirmation"
                :type="showPassword ? 'text' : 'password'"
                minlength="8"
                autocomplete="new-password"
                required
              />
              <small v-if="errors.password_confirmation">{{ errors.password_confirmation[0] }}</small>
            </label>
          </template>

          <div v-if="mode === 'login'" class="row">
            <button type="button" class="link" @click="go('forgot')">Forgot password?</button>
          </div>

          <button class="primary" :disabled="busy">{{ buttonText }}</button>

          <p v-if="mode === 'login'" class="switch">
            New here? <button type="button" class="link" @click="go('register')">Create an account</button>
          </p>
          <p v-else-if="mode === 'register'" class="switch">
            Already registered? <button type="button" class="link" @click="go('login')">Log in</button>
          </p>
          <p v-else class="switch">
            <button type="button" class="link" @click="go('login')">Back to log in</button>
          </p>
        </form>
      </div>
    </section>
  </main>
</template>

<script>

// A reset email opens /reset-password/{token}?email=... so the page starts in "reset" mode.
const resetToken = window.location.pathname.match(/^\/reset-password\/([^/]+)/)?.[1] ?? null;
const emailFromLink = new URLSearchParams(window.location.search).get('email') ?? '';

export default {
  data() {
    return {
      mode: resetToken ? 'reset' : 'login', // login | register | forgot | reset
      token: resetToken ? decodeURIComponent(resetToken) : null,
      tokenState: resetToken ? 'checking' : null, // checking | valid | invalid
      form: { name: '', email: emailFromLink, password: '', password_confirmation: '' },
      errors: {},
      notice: '',
      sent: false, // forgot-password link has been requested
      showPassword: false,
      busy: false,
      appName: document.title || 'Chat',
      year: new Date().getFullYear(),
    };
  },

  async mounted() {
    if (this.mode === 'reset') await this.checkToken();
  },

  methods: {
    // Switch between the screens.
    go(mode) {
      if (window.location.pathname !== '/') window.history.replaceState(null, '', '/'); // drop the reset link from the address bar
      this.mode = mode;
      this.token = null;
      this.tokenState = null;
      this.errors = {};
      this.notice = '';
      this.sent = false;
      this.showPassword = false;
      this.form.password = '';
      this.form.password_confirmation = '';
    },

    async checkToken() {
      try {
        const { data } = await window.axios.post('/auth/reset-password/check', {
          email: this.form.email,
          token: this.token,
        });
        this.tokenState = data.valid ? 'valid' : 'invalid';
      } catch {
        this.tokenState = 'invalid';
      }
    },

    async submit() {
      if (this.busy) return;
      this.errors = {};
      this.notice = '';

      if (this.mode === 'reset' && this.form.password !== this.form.password_confirmation) {
        this.errors = { password_confirmation: ['The two passwords do not match.'] };
        return;
      }

      this.busy = true;
      let reloading = false;
      try {
        if (this.mode === 'login' || this.mode === 'register') {
          await window.axios.post(`/auth/${this.mode}`, this.form);
          reloading = true;
          window.location.reload(); // reload so the session, CSRF token and websocket start fresh
        } else if (this.mode === 'forgot') {
          const { data } = await window.axios.post('/auth/forgot-password', { email: this.form.email });
          this.notice = data.message;
          this.sent = true;
        } else if (this.mode === 'reset') {
          const { data } = await window.axios.post('/auth/reset-password', {
            token: this.token,
            email: this.form.email,
            password: this.form.password,
            password_confirmation: this.form.password_confirmation,
          });
          this.go('login');
          this.notice = data.message; // "Your password has been updated…"
        }
      } catch (e) {
        this.errors = e.response?.data?.errors ?? {
          general: [e.response?.data?.message ?? 'Something went wrong. Please try again.'],
        };
      } finally {
        if (!reloading) this.busy = false;
      }
    },
  },

  computed: {
    title() {
      return {
        login: 'Welcome back',
        register: 'Create your account',
        forgot: 'Forgot your password?',
        reset: 'Choose a new password',
      }[this.mode];
    },
    subtitle() {
      return {
        login: 'Log in to continue your conversations.',
        register: 'It only takes a minute.',
        forgot: 'Enter your email and we will send you a link to reset it.',
        reset: 'Use at least 8 characters.',
      }[this.mode];
    },
    buttonText() {
      if (this.busy) return 'Please wait…';
      return { login: 'Log in', register: 'Create account', forgot: 'Send reset link', reset: 'Update password' }[this.mode];
    },
    // Errors that do not belong under a field.
    topError() {
      return this.errors.general?.[0] ?? (this.mode === 'reset' ? this.errors.email?.[0] : null) ?? null;
    },
  },
};
</script>
