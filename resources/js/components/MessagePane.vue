<script setup>
import { ref, watch, nextTick } from 'vue';

// chat: { key, title, subtitle, initial, isGroup } or null when nothing is selected
const props = defineProps({ me: Object, chat: Object, messages: Array });
const emit = defineEmits(['send', 'back']);

const draft = ref('');
const scroller = ref(null);

function submit() {
  const body = draft.value.trim();
  if (!body) return;
  emit('send', body);
  draft.value = '';
}

function onKey(e) {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault();
    submit();
  }
}

const time = (iso) => new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

watch(
  () => [props.messages.length, props.chat?.key],
  async () => {
    await nextTick();
    if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
  },
  { flush: 'post' }
);
</script>

<template>
  <section class="pane">
    <div v-if="!chat" class="placeholder">Pick a person or a group to start chatting.</div>

    <template v-else>
      <header>
        <button class="back" @click="$emit('back')" aria-label="Back to conversations">‹</button>
        <span class="avatar" :class="{ group: chat.isGroup }">{{ chat.initial }}</span>
        <div class="titles">
          <strong>{{ chat.title }}</strong>
          <small>{{ chat.subtitle }}</small>
        </div>
      </header>

      <div ref="scroller" class="thread">
        <p v-if="!messages.length" class="empty">No messages yet. Say hello.</p>
        <div
          v-for="m in messages"
          :key="m.id"
          class="bubble"
          :class="m.sender_id === me.id ? 'mine' : 'theirs'"
        >
          <span v-if="chat.isGroup && m.sender_id !== me.id" class="sender">{{ m.sender_name }}</span>
          <p>{{ m.body }}</p>
          <time>{{ time(m.created_at) }}</time>
        </div>
      </div>

      <form class="composer" @submit.prevent="submit">
        <textarea
          v-model="draft"
          rows="1"
          maxlength="2000"
          placeholder="Write a message"
          @keydown="onKey"
        ></textarea>
        <button class="primary" :disabled="!draft.trim()">Send</button>
      </form>
    </template>
  </section>
</template>
