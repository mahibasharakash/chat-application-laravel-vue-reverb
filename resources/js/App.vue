<template>
  <ChatShell v-if="me" :me="me" />
  <AuthForm v-else />
</template>

<script>

import AuthForm from './components/AuthForm.vue';
import ChatShell from './components/ChatShell.vue';

export default {
  data() {
    return {
      me: window.__USER__,
    };
  },

  components: { AuthForm, ChatShell },
};
</script>
