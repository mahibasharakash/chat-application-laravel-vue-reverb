<script setup>
import { ref, computed } from 'vue';

defineProps({ contacts: Array });
const emit = defineEmits(['create', 'close']);

const name = ref('');
const selected = ref([]);
const busy = ref(false);

const valid = computed(() => name.value.trim() && selected.value.length);

function submit() {
  if (!valid.value || busy.value) return;
  busy.value = true;
  emit('create', { name: name.value.trim(), members: selected.value });
}
</script>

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
        <p v-if="!contacts.length" class="hint">No other users yet. Register another account first.</p>
        <label v-for="c in contacts" :key="c.id" class="pick">
          <input v-model="selected" type="checkbox" :value="c.id" />
          <span class="avatar small">{{ c.name.charAt(0).toUpperCase() }}</span>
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
