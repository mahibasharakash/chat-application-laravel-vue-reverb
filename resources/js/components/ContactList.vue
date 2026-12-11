<template>
  <ul class="contacts">
    <li v-if="!contacts.length" class="empty">
      You have no friends to chat with yet. Send a friend request; once it is accepted, they appear here.
      <button class="link" @click="$emit('find')">Find people</button>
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

<script>
export default {
  props: { contacts: Array, activeId: Number, online: Set },
  emits: ['select', 'find'],

  methods: {
    time(iso) {
      return iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
    },
  },
};
</script>
