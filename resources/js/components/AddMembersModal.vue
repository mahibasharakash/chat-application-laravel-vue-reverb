<template>
  <Teleport to="body">
    <div class="overlay" @click.self="close" @keydown.esc="close">
      <form class="modal add-members" role="dialog" aria-modal="true" aria-labelledby="am-title" @submit.prevent="submit">
        <h2 id="am-title">Add people to “{{ group.name }}”</h2>
        <p class="am-hint">You can add your friends. They will see messages sent after they join, not the earlier ones.</p>

        <p v-if="!candidates.length" class="am-empty">
          Everyone on your friends list is already in this group. Add more friends from the People tab first.
        </p>

        <template v-else>
          <label class="pick select-all">
            <input type="checkbox" :checked="allSelected" @change="toggleAll" />
            <strong>Select all ({{ candidates.length }})</strong>
          </label>

          <fieldset>
            <legend>Your friends</legend>
            <label v-for="c in candidates" :key="c.id" class="pick">
              <input v-model="selected" type="checkbox" :value="c.id" />
              <Avatar :name="c.name" :src="c.avatar_url" :size="28" />
              {{ c.name }}
            </label>
          </fieldset>
        </template>

        <p v-if="error" class="send-error" role="alert">{{ error }}</p>

        <div class="actions">
          <button type="button" class="link" :disabled="busy" @click="close">Cancel</button>
          <button class="primary" :disabled="!selected.length || busy">
            {{ busy ? 'Adding…' : selected.length ? `Add ${selected.length}` : 'Add' }}
          </button>
        </div>
      </form>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';
import '../../css/members.css';

export default {
  // adder: async (ids) => void, throws if the server refuses
  props: { group: Object, friends: Array, adder: Function },
  emits: ['close'],

  data() {
    return {
      selected: [],
      busy: false,
      error: '',
    };
  },

  methods: {
    close() {
      if (!this.busy) this.$emit('close');
    },

    toggleAll() {
      this.selected = this.allSelected ? [] : this.candidates.map((c) => c.id);
    },

    async submit() {
      if (!this.selected.length || this.busy) return;
      this.busy = true;
      this.error = '';
      try {
        await this.adder(this.selected);
        this.$emit('close');
      } catch (e) {
        const data = e.response?.data;
        this.error = data?.errors?.members?.[0] ?? data?.message ?? 'Could not add them. Try again.';
        this.busy = false;
      }
    },
  },

  components: { Avatar },

  computed: {
    // My friends who are not in the group yet.
    candidates() {
      const inside = new Set(this.group.members.map((m) => m.id));
      return this.friends.filter((f) => !inside.has(f.id));
    },
    allSelected() {
      return this.candidates.length > 0 && this.selected.length === this.candidates.length;
    },
  },
};
</script>
