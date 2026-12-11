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
        <button v-if="chat.canDelete" type="button" class="danger" @click="$emit('delete-chat')">
          Delete group
        </button>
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
          <button
            v-if="m.sender_id === me.id"
            type="button"
            class="del"
            title="Delete message"
            aria-label="Delete message"
            @click="$emit('delete-message', m)"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="3 6 5 6 21 6" />
              <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
              <path d="M10 11v6M14 11v6" />
              <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
            </svg>
          </button>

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

          <button type="button" class="icon-btn" aria-label="Attach a file, image or video" @click="$refs.fileInput.click()">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
            </svg>
          </button>
          <input ref="fileInput" type="file" hidden :accept="accept" @change="onFile" />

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

<script>
import EmojiPicker from './EmojiPicker.vue';

const MAX_BYTES = 50 * 1024 * 1024;
const ACCEPT = 'image/*,video/*,.mp4,.mov,.webm,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip';
const EMOJI_ONLY = /^(?:\p{Extended_Pictographic}[\uFE0F\u200D\p{Extended_Pictographic}\u{1F3FB}-\u{1F3FF}]*|\s)+$/u;

export default {
  // chat: { key, title, subtitle, initial, isGroup, canDelete } or null when nothing is selected
  // sender: async ({ body, file, onProgress }) => void  (throws if the message could not be sent)
  props: { me: Object, chat: Object, messages: Array, sender: Function },
  emits: ['back', 'delete-message', 'delete-chat'],

  data() {
    return {
      draft: '',
      file: null,
      previewUrl: null,
      error: '',
      sending: false,
      progress: null, // upload percentage while sending
      showEmoji: false,
      accept: ACCEPT,
    };
  },

  mounted() {
    document.addEventListener('click', this.closeEmojiOnOutsideClick);
  },

  beforeUnmount() {
    document.removeEventListener('click', this.closeEmojiOnOutsideClick);
    this.clearFile();
  },

  methods: {
    /* ---------- Attachments ---------- */
    clearFile() {
      if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
      this.file = null;
      this.previewUrl = null;
    },

    setFile(f) {
      this.error = '';
      if (f.size > MAX_BYTES) {
        this.error = 'Files can be up to 50 MB.';
        return;
      }
      this.clearFile();
      this.file = f;
      if (f.type.startsWith('image/') || f.type.startsWith('video/')) {
        this.previewUrl = URL.createObjectURL(f);
      }
    },

    onFile(e) {
      const f = e.target.files?.[0];
      if (f) this.setFile(f);
      e.target.value = ''; // lets the same file be picked again
    },

    onPaste(e) {
      const f = e.clipboardData?.files?.[0];
      if (f) {
        e.preventDefault();
        this.setFile(f);
      }
    },

    /* ---------- Emoji ---------- */
    insertEmoji(emoji) {
      const el = this.$refs.textarea;
      const start = el.selectionStart ?? this.draft.length;
      const end = el.selectionEnd ?? start;
      this.draft = this.draft.slice(0, start) + emoji + this.draft.slice(end);
      this.$nextTick(() => {
        el.focus();
        el.selectionStart = el.selectionEnd = start + emoji.length;
      });
    },

    closeEmojiOnOutsideClick(e) {
      if (this.showEmoji && !this.$refs.emojiWrap?.contains(e.target)) this.showEmoji = false;
    },

    /* ---------- Sending ---------- */
    async submit() {
      const body = this.draft.trim();
      if ((!body && !this.file) || this.sending) return;

      this.sending = true;
      this.error = '';
      try {
        await this.sender({ body, file: this.file, onProgress: (p) => (this.progress = p) });
        this.draft = '';
        this.clearFile();
        this.showEmoji = false;
      } catch (e) {
        const data = e.response?.data;
        this.error =
          e.response?.status === 413
            ? 'That file is too large for the server.'
            : data?.errors?.file?.[0] ?? data?.errors?.body?.[0] ?? data?.message ?? 'Could not send. Try again.';
      } finally {
        this.sending = false;
        this.progress = null;
      }
    },

    onKey(e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        this.submit();
      }
    },

    /* ---------- Display helpers ---------- */
    time(iso) {
      return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    },

    fmtSize(n) {
      return n < 1024 ? `${n} B` : n < 1048576 ? `${Math.round(n / 1024)} KB` : `${(n / 1048576).toFixed(1)} MB`;
    },

    extOf(name = '') {
      return name.includes('.') ? name.split('.').pop().slice(0, 4).toUpperCase() : 'FILE';
    },

    isEmojiOnly(m) {
      return !m.attachment && !!m.body && Array.from(m.body).length <= 12 && EMOJI_ONLY.test(m.body);
    },

    async scrollDown() {
      await this.$nextTick();
      const el = this.$refs.scroller;
      if (el) el.scrollTop = el.scrollHeight;
    },
  },

  components: { EmojiPicker },

  watch: {
    'messages.length'() {
      this.scrollDown();
    },

    'chat.key'() {
      this.clearFile(); // never carry an attachment over into a different conversation
      this.error = '';
      this.showEmoji = false;
      this.scrollDown();
    },
  },
};
</script>
