<script setup>
import { ref } from 'vue';
import { categories } from '../emojis';

const emit = defineEmits(['pick']);
const active = ref(0);
</script>

<template>
  <div class="emoji-panel" role="dialog" aria-label="Emoji picker">
    <div class="emoji-tabs">
      <button
        v-for="(c, i) in categories"
        :key="c.name"
        type="button"
        :class="{ on: i === active }"
        :title="c.name"
        :aria-label="c.name"
        @click="active = i"
      >{{ c.icon }}</button>
    </div>
    <div class="emoji-grid">
      <button v-for="e in categories[active].items" :key="e" type="button" @click="emit('pick', e)">{{ e }}</button>
    </div>
  </div>
</template>
