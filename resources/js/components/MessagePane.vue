<template>
  <section class="pane">
    <div v-if="!chat" class="placeholder">Pick a person or a group to start chatting.</div>

    <template v-else>
      <header>
        <button class="back" @click="$emit('back')" aria-label="Back to conversations">‹</button>
        <button v-if="chat.userId" type="button" class="who" title="View profile" @click="$emit('view-profile', chat.userId)">
          <Avatar :name="chat.title" :src="chat.avatar" />
          <span class="titles">
            <strong>{{ chat.title }}</strong>
            <small>{{ chat.subtitle }}</small>
          </span>
        </button>
        <template v-else>
          <Avatar :name="chat.title" :src="chat.avatar" :group="chat.isGroup" />
          <div class="titles">
            <strong>{{ chat.title }}</strong>
            <small>{{ chat.subtitle }}</small>
          </div>
        </template>
        <div class="head-actions">
          <button
            v-if="chat.canCall"
            type="button"
            class="call-btn"
            :class="{ live: callActive }"
            :disabled="callBusy"
            :title="callActive ? 'A call is running. Join it' : 'Start a video call'"
            @click="$emit('start-call')"
          >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polygon points="23 7 16 12 23 17 23 7" /><rect x="1" y="5" width="15" height="14" rx="2" ry="2" />
            </svg>
            <span class="call-text">{{ callActive ? 'Join call' : 'Video call' }}</span>
          </button>

          <div v-if="chat.isGroup" ref="menuWrap" class="head-menu">
            <button
              type="button"
              class="icon-btn"
              aria-haspopup="menu"
              :aria-expanded="menuOpen"
              aria-label="Group options"
              @click="menuOpen = !menuOpen"
            >⋮</button>
            <ul v-if="menuOpen" class="menu" role="menu">
              <li v-if="chat.canAddMembers" role="none">
                <button type="button" role="menuitem" @click="menuAction('add-members')">Add members</button>
              </li>
              <li role="none"><button type="button" role="menuitem" @click="menuAction('leave-group')">Leave group</button></li>
              <li v-if="chat.canDelete" role="none">
                <button type="button" role="menuitem" class="menu-danger" @click="menuAction('delete-chat')">Delete group</button>
              </li>
            </ul>
          </div>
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
          <span v-if="m.sender_id === me.id && editingId !== m.id" class="tools">
            <button type="button" title="Edit message" aria-label="Edit message" @click="startEdit(m)">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20h9" />
                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z" />
              </svg>
            </button>
            <button type="button" class="del" title="Delete message" aria-label="Delete message" @click="$emit('delete-message', m)">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="3 6 5 6 21 6" />
                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                <path d="M10 11v6M14 11v6" />
                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
              </svg>
            </button>
          </span>

          <button v-if="chat.isGroup && m.sender_id !== me.id" type="button" class="sender" title="View profile" @click="$emit('view-profile', m.sender_id)">{{ m.sender_name }}</button>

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

          <form v-if="editingId === m.id" class="edit-form" @submit.prevent="saveEdit(m)">
            <textarea
              ref="editBox"
              v-model="editDraft"
              rows="2"
              maxlength="2000"
              aria-label="Edit message"
              @keydown="onEditKey($event, m)"
            ></textarea>
            <p v-if="editError" class="edit-error" role="alert">{{ editError }}</p>
            <div class="edit-actions">
              <button type="button" class="cancel" @click="cancelEdit">Cancel</button>
              <button class="save" :disabled="editBusy">{{ editBusy ? 'Saving…' : 'Save' }}</button>
            </div>
          </form>
          <p v-else-if="m.body">{{ m.body }}</p>

          <time>{{ time(m.created_at) }}<span v-if="m.edited_at"> · edited</span></time>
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
import Avatar from './Avatar.vue';
import EmojiPicker from './EmojiPicker.vue';
import '../../css/calls.css';

const MAX_BYTES = 50 * 1024 * 1024;
const ACCEPT = 'image/*,video/*,.mp4,.mov,.webm,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip';
const EMOJI_ONLY = /^(?:\p{Extended_Pictographic}[\uFE0F\u200D\p{Extended_Pictographic}\u{1F3FB}-\u{1F3FF}]*|\s)+$/u;

export default {
  // chat: { key, title, subtitle, initial, isGroup, canDelete } or null when nothing is selected
  // sender: async ({ body, file, onProgress }) => void  (throws if the message could not be sent)
  // editor: async (message, newBody) => void  (throws if the change could not be saved)
  props: {
    me: Object,
    chat: Object,
    messages: Array,
    sender: Function,
    editor: Function,
    callActive: Boolean, // a call is running in this conversation (group): show "Join call"
    callBusy: Boolean, // I am already in a call
  },
  emits: ['back', 'delete-message', 'delete-chat', 'view-profile', 'start-call', 'leave-group', 'add-members'],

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
      menuOpen: false, // the group options menu
      editingId: null, // id of the message being edited
      editDraft: '',
      editBusy: false,
      editError: '',
    };
  },

  mounted() {
    document.addEventListener('click', this.closeEmojiOnOutsideClick);
    document.addEventListener('click', this.closeMenuOnOutsideClick);
  },

  beforeUnmount() {
    document.removeEventListener('click', this.closeEmojiOnOutsideClick);
    document.removeEventListener('click', this.closeMenuOnOutsideClick);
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

    /* ---------- Group options menu ---------- */
    closeMenuOnOutsideClick(e) {
      if (this.menuOpen && !this.$refs.menuWrap?.contains(e.target)) this.menuOpen = false;
    },

    menuAction(name) {
      this.menuOpen = false;
      this.$emit(name);
    },

    /* ---------- Editing your own messages ---------- */
    startEdit(m) {
      this.editingId = m.id;
      this.editDraft = m.body ?? '';
      this.editError = '';
      this.$nextTick(() => {
        const box = [].concat(this.$refs.editBox ?? [])[0]; // refs inside v-for are arrays
        if (box) {
          box.focus();
          box.setSelectionRange(box.value.length, box.value.length);
        }
      });
    },

    cancelEdit() {
      this.editingId = null;
      this.editDraft = '';
      this.editError = '';
    },

    async saveEdit(m) {
      if (this.editBusy) return;

      const body = this.editDraft.trim();
      if (body === (m.body ?? '')) return this.cancelEdit(); // nothing changed
      if (!body && !m.attachment) {
        this.editError = 'A message can’t be empty. Delete it instead.';
        return;
      }

      this.editBusy = true;
      this.editError = '';
      try {
        await this.editor(m, body);
        this.cancelEdit();
      } catch (e) {
        this.editError = e.response?.data?.errors?.body?.[0] ?? e.response?.data?.message ?? 'Could not save the change.';
      } finally {
        this.editBusy = false;
      }
    },

    onEditKey(e, m) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        this.saveEdit(m);
      } else if (e.key === 'Escape') {
        this.cancelEdit();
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

  components: { Avatar, EmojiPicker },

  watch: {
    'messages.length'() {
      this.scrollDown();
    },

    'chat.key'() {
      this.menuOpen = false;
      this.cancelEdit();
      this.clearFile(); // never carry an attachment over into a different conversation
      this.error = '';
      this.showEmoji = false;
      this.scrollDown();
    },
  },
};
</script>
