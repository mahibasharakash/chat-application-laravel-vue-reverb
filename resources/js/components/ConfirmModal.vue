<template>
  <Teleport to="body">
    <div class="overlay confirm-overlay" @click.self="onBackdrop">
      <div
        ref="dialog"
        class="modal confirm"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="confirm-title"
        aria-describedby="confirm-message"
        @keydown="onKey"
      >
        <span class="confirm-icon" :class="{ danger }" aria-hidden="true">!</span>

        <h2 id="confirm-title">{{ title }}</h2>
        <p id="confirm-message">{{ message }}</p>

        <blockquote v-if="detail" class="confirm-detail">{{ detail }}</blockquote>

        <label v-if="requireText" class="confirm-type">
          <span>Type <strong>{{ requireText }}</strong> to confirm</span>
          <input ref="typed" v-model="typed" autocomplete="off" spellcheck="false" />
        </label>

        <p v-if="error" class="send-error" role="alert">{{ error }}</p>

        <div class="actions">
          <button ref="cancelBtn" type="button" class="ghost-btn" :disabled="busy" @click="$emit('cancel')">
            Cancel
          </button>
          <button
            type="button"
            :class="danger ? 'danger-btn' : 'primary'"
            :disabled="!canConfirm"
            @click="$emit('confirm')"
          >
            {{ busy ? busyText : confirmText }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script>

export default {
  props: {
    title: { type: String, required: true },
    message: { type: String, default: '' },
    detail: { type: String, default: '' }, // quoted preview of what is being deleted
    confirmText: { type: String, default: 'Confirm' },
    busyText: { type: String, default: 'Working…' },
    danger: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
    error: { type: String, default: '' },
    requireText: { type: String, default: '' }, // user must type this to enable the button
  },
  emits: ['confirm', 'cancel'],

  data() {
    return {
      typed: '',
    };
  },

  mounted() {
    this.previouslyFocused = document.activeElement;
    // Focus the safe choice (Cancel), or the text box when typing is required.
    this.$nextTick(() => (this.$refs.typed ?? this.$refs.cancelBtn)?.focus());
  },

  beforeUnmount() {
    this.previouslyFocused?.focus?.();
  },

  methods: {
    onBackdrop() {
      if (!this.busy) this.$emit('cancel');
    },

    onKey(e) {
      if (e.key === 'Escape') {
        e.stopPropagation();
        if (!this.busy) this.$emit('cancel');
        return;
      }

      if (e.key === 'Enter' && e.target.tagName === 'INPUT') {
        e.preventDefault();
        if (this.canConfirm) this.$emit('confirm');
        return;
      }

      if (e.key === 'Tab') {
        // Keep keyboard focus inside the dialog.
        const nodes = [...this.$refs.dialog.querySelectorAll('button:not(:disabled), input:not(:disabled)')];
        if (!nodes.length) return;
        const first = nodes[0];
        const last = nodes[nodes.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    },
  },

  computed: {
    canConfirm() {
      return !this.busy && (!this.requireText || this.typed.trim() === this.requireText);
    },
  },
};
</script>
