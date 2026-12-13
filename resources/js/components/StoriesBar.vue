<template>
  <div class="stories-bar" role="list" aria-label="Stories">
    <button class="story-item" type="button" role="listitem" title="Add to your story" @click="$emit('add')">
      <span class="story-ring">
        <Avatar :name="me.name" :src="me.avatar_url" :size="46" />
        <i class="plus" aria-hidden="true">+</i>
      </span>
      <small>Add story</small>
    </button>

    <button
      v-for="g in groups"
      :key="g.user.id"
      class="story-item"
      type="button"
      role="listitem"
      :title="g.is_me ? 'View your story' : `View ${g.user.name}’s story`"
      @click="$emit('open', g.user.id)"
    >
      <span class="story-ring" :class="{ unseen: g.has_unseen && !g.is_me }">
        <Avatar :name="g.user.name" :src="g.user.avatar_url" :size="46" />
      </span>
      <small>{{ g.is_me ? 'Your story' : firstName(g.user.name) }}</small>
    </button>
  </div>
</template>

<script>
import Avatar from './Avatar.vue';

export default {
  props: { me: Object, groups: Array },
  emits: ['add', 'open'],

  methods: {
    firstName(name) {
      return (name || '').trim().split(/\s+/)[0];
    },
  },

  components: { Avatar },
};
</script>
