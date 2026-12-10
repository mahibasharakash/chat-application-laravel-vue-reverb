<script setup>
import AuthForm from './components/AuthForm.vue';
import ChatShell from './components/ChatShell.vue';

const me = window.__USER__;
</script>

<template>
  <ChatShell v-if="me" :me="me" />
  <AuthForm v-else />
</template>
