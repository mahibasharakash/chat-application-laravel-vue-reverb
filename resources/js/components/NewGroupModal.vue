<template>
  <div class="overlay" @click.self="$emit('close')" @keydown.esc="$emit('close')">
    <form class="modal" role="dialog" aria-label="New group" @submit.prevent="submit">
      <h2>New group</h2>

      <label>
        Group name
        <input v-model="name" maxlength="60" placeholder="Weekend plans" required autofocus />
      </label>

      <fieldset>
        <legend>Add people</legend>
        <p v-if="!contacts.length" class="hint">You need friends first. Add some in the People tab.</p>
        <label v-for="c in contacts" :key="c.id" class="pick">
          <input v-model="selected" type="checkbox" :value="c.id" />
          <Avatar :name="c.name" :src="c.avatar_url" :size="28" />
          {{ c.name }}
        </label>
      </fieldset>

      <div class="actions">
        <button type="button" class="link" @click="$emit('close')">Cancel</button>
        <button class="primary" :disabled="!valid || busy">Create group</button>
      </div>
    </form>
  </div>
</template>

<script>
import Avatar from './Avatar.vue';
export default {
  props: { contacts: Array },
  emits: ['create', 'close'],

  data() {
    return {
      name: '',
      selected: [],
      busy: false,
    };
  },

  methods: {
    submit() {
      if (!this.valid || this.busy) return;
      this.busy = true;
      this.$emit('create', { name: this.name.trim(), members: this.selected });
    },
  },

  computed: {
    valid() {
      return !!this.name.trim() && this.selected.length > 0;
    },
  },

  components: { Avatar },
};
</script>
