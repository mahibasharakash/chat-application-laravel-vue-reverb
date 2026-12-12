<template>
  <div class="group-list">
    <button class="primary new-group" @click="$emit('new')">New group</button>

    <ul class="contacts">
      <li v-if="!groups.length" class="empty">
        You aren’t in any groups yet. Create one and pick who to add.
      </li>
      <li v-for="g in groups" :key="g.id">
        <button :class="{ active: g.id === activeId }" @click="$emit('select', g)">
          <Avatar :name="g.name" group />
          <span class="meta">
            <strong>{{ g.name }}</strong>
            <span class="preview">{{ g.last_message ?? `${g.members.length} members` }}</span>
          </span>
          <span class="side">
            <time>{{ time(g.last_message ? g.last_at : null) }}</time>
            <b v-if="g.unread" class="badge">{{ g.unread }}</b>
          </span>
        </button>
      </li>
    </ul>
  </div>
</template>

<script>
import Avatar from './Avatar.vue';
export default {
  props: { groups: Array, activeId: Number },
  emits: ['select', 'new'],

  methods: {
    time(iso) {
      return iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
    },
  },

  components: { Avatar },
};
</script>
