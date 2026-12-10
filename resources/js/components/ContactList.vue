<script setup>
defineProps({ contacts: Array, activeId: Number, online: Set });
defineEmits(['select']);

const time = (iso) =>
  iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
</script>

<template>
  <ul class="contacts">
    <li v-if="!contacts.length" class="empty">
      No one else is here yet. Register a second account in another browser to start chatting.
    </li>
    <li v-for="c in contacts" :key="c.id">
      <button :class="{ active: c.id === activeId }" @click="$emit('select', c)">
        <span class="avatar">
          {{ c.name.charAt(0).toUpperCase() }}
          <i v-if="online.has(c.id)" class="dot" title="Online"></i>
        </span>
        <span class="meta">
          <strong>{{ c.name }}</strong>
          <span class="preview">{{ c.last_message ?? 'No messages yet' }}</span>
        </span>
        <span class="side">
          <time>{{ time(c.last_at) }}</time>
          <b v-if="c.unread" class="badge">{{ c.unread }}</b>
        </span>
      </button>
    </li>
  </ul>
</template>
