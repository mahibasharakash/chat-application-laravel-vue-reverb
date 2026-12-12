<template>
  <ChatShell v-if="me" :me="me" @profile-updated="updateMe" />
  <AuthForm v-else />
</template>

<script>
import AuthForm from './components/AuthForm.vue';
import ChatShell from './components/ChatShell.vue';

export default {
  data() {
    return {
      me: window.__USER__, // set by resources/views/app.blade.php
    };
  },

  methods: {
    // The user saved their profile: keep the fresh name, email, about and photo.
    updateMe(user) {
      this.me = user;
    },
  },

  components: { AuthForm, ChatShell },
};
</script>
