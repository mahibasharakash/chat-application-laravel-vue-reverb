<script setup>
import { ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import EmojiPicker from './EmojiPicker.vue';

const MAX_BYTES = 50 * 1024 * 1024;
const ACCEPT = 'image/*,video/*,.mp4,.mov,.webm,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip';

// chat: { key, title, subtitle, initial, isGroup } or null when nothing is selected
// sender: async ({ body, file }) => void   (throws if the message could not be sent)
const props = defineProps({ me: Object, chat: Object, messages: Array, sender: Function });
defineEmits(['back']);

const draft = ref('');
const file = ref(null);
const previewUrl = ref(null);
const error = ref('');
const sending = ref(false);
const progress = ref(null); // upload percentage while sending
const showEmoji = ref(false);

const scroller = ref(null);
const textarea = ref(null);
const fileInput = ref(null);
const emojiWrap = ref(null);

/* ---------- Attachments ---------- */

function clearFile() {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
  file.value = null;
  previewUrl.value = null;
}

function setFile(f) {
  error.value = '';
  if (f.size > MAX_BYTES) {
    error.value = 'Files can be up to 50 MB.';
    return;
  }
  clearFile();
  file.value = f;
  if (f.type.startsWith('image/') || f.type.startsWith('video/')) previewUrl.value = URL.createObjectURL(f);
}

function onFile(e) {
  const f = e.target.files?.[0];
  if (f) setFile(f);
  e.target.value = ''; // lets the same file be picked again
}

function onPaste(e) {
  const f = e.clipboardData?.files?.[0];
  if (f) {
    e.preventDefault();
    setFile(f);
  }
}

/* ---------- Emoji ---------- */

function insertEmoji(emoji) {
  const el = textarea.value;
  const start = el.selectionStart ?? draft.value.length;
  const end = el.selectionEnd ?? start;
  draft.value = draft.value.slice(0, start) + emoji + draft.value.slice(end);
  nextTick(() => {
    el.focus();
    el.selectionStart = el.selectionEnd = start + emoji.length;
  });
}

function closeEmojiOnOutsideClick(e) {
  if (showEmoji.value && !emojiWrap.value?.contains(e.target)) showEmoji.value = false;
}

onMounted(() => document.addEventListener('click', closeEmojiOnOutsideClick));
onBeforeUnmount(() => {
  document.removeEventListener('click', closeEmojiOnOutsideClick);
  clearFile();
});

/* ---------- Sending ---------- */

async function submit() {
  const body = draft.value.trim();
  if ((!body && !file.value) || sending.value) return;

  sending.value = true;
  error.value = '';
  try {
    await props.sender({ body, file: file.value, onProgress: (p) => (progress.value = p) });
    draft.value = '';
    clearFile();
    showEmoji.value = false;
  } catch (e) {
    const data = e.response?.data;
    error.value =
      e.response?.status === 413
        ? 'That file is too large for the server.'
        : data?.errors?.file?.[0] ?? data?.errors?.body?.[0] ?? data?.message ?? 'Could not send. Try again.';
  } finally {
    sending.value = false;
    progress.value = null;
  }
}

function onKey(e) {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault();
    submit();
  }
}

/* ---------- Display helpers ---------- */

const time = (iso) => new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

const fmtSize = (n) =>
  n < 1024 ? `${n} B` : n < 1048576 ? `${Math.round(n / 1024)} KB` : `${(n / 1048576).toFixed(1)} MB`;

const extOf = (name = '') => (name.includes('.') ? name.split('.').pop().slice(0, 4).toUpperCase() : 'FILE');

const EMOJI_ONLY = /^(?:\p{Extended_Pictographic}[\uFE0F\u200D\p{Extended_Pictographic}\u{1F3FB}-\u{1F3FF}]*|\s)+$/u;
const isEmojiOnly = (m) => !m.attachment && !!m.body && Array.from(m.body).length <= 12 && EMOJI_ONLY.test(m.body);

async function scrollDown() {
  await nextTick();
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
}

watch(() => [props.messages.length, props.chat?.key], scrollDown, { flush: 'post' });

watch(
  () => props.chat?.key,
  () => {
    clearFile(); // never carry an attachment over into a different conversation
    error.value = '';
    showEmoji.value = false;
  }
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
          :class="[
            m.sender_id === me.id ? 'mine' : 'theirs',
            { 'has-media': m.attachment?.is_image || m.attachment?.is_video, 'emoji-only': isEmojiOnly(m) },
          ]"
        >
          <span v-if="chat.isGroup && m.sender_id !== me.id" class="sender">{{ m.sender_name }}</span>

          <a v-if="m.attachment?.is_image" :href="m.attachment.url" target="_blank" rel="noopener" class="att-image">
            <img :src="m.attachment.url" :alt="m.attachment.name" loading="lazy" @load="scrollDown" />
          </a>

          <div v-else-if="m.attachment?.is_video" class="att-video">
            <video :src="m.attachment.url" controls preload="metadata" playsinline @loadedmetadata="scrollDown"></video>
            <a :href="m.attachment.url" :download="m.attachment.name" class="dl">
              Download · {{ fmtSize(m.attachment.size) }}
            </a>
          </div>

          <a v-else-if="m.attachment" :href="m.attachment.url" :download="m.attachment.name" class="att-file">
            <span class="ext">{{ extOf(m.attachment.name) }}</span>
            <span class="att-meta">
              <strong>{{ m.attachment.name }}</strong>
              <small>{{ fmtSize(m.attachment.size) }}</small>
            </span>
          </a>

          <p v-if="m.body">{{ m.body }}</p>
          <time>{{ time(m.created_at) }}</time>
        </div>
      </div>

      <div class="composer-wrap">
        <div v-if="file" class="attach-chip">
          <video v-if="previewUrl && file.type.startsWith('video/')" :src="previewUrl" muted playsinline preload="metadata"></video>
          <img v-else-if="previewUrl" :src="previewUrl" alt="" />
          <span v-else class="ext">{{ extOf(file.name) }}</span>
          <span class="att-meta">
            <strong>{{ file.name }}</strong>
            <small>{{ fmtSize(file.size) }}</small>
          </span>
          <button type="button" class="icon-btn" aria-label="Remove attachment" @click="clearFile">×</button>
        </div>

        <p v-if="error" class="send-error" role="alert">{{ error }}</p>

        <form class="composer" @submit.prevent="submit">
          <div ref="emojiWrap" class="emoji-wrap">
            <button
              type="button"
              class="icon-btn"
              aria-label="Insert emoji"
              :aria-expanded="showEmoji"
              @click="showEmoji = !showEmoji"
            >
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10" /><path d="M8 14s1.5 2 4 2 4-2 4-2" />
                <line x1="9" y1="9" x2="9.01" y2="9" /><line x1="15" y1="9" x2="15.01" y2="9" />
              </svg>
            </button>
            <EmojiPicker v-if="showEmoji" @pick="insertEmoji" @keydown.esc="showEmoji = false" />
          </div>

          <button type="button" class="icon-btn" aria-label="Attach a file or image" @click="fileInput.click()">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
            </svg>
          </button>
          <input ref="fileInput" type="file" hidden :accept="ACCEPT" @change="onFile" />

          <textarea
            ref="textarea"
            v-model="draft"
            rows="1"
            maxlength="2000"
            placeholder="Write a message"
            @keydown="onKey"
            @paste="onPaste"
          ></textarea>

          <button class="primary" :disabled="sending || (!draft.trim() && !file)">
            {{ sending ? (progress !== null ? 'Sending ' + progress + '%' : 'Sending…') : 'Send' }}
          </button>
        </form>
      </div>
    </template>
  </section>
</template>
