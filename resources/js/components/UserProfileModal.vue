<template>
  <Teleport to="body">
    <div class="overlay" @click.self="$emit('close')">
      <div
        ref="dialog"
        class="modal profile-view"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pv-title"
        tabindex="-1"
        @keydown.esc="$emit('close')"
      >
        <p v-if="loading" class="pv-note">Loading profile…</p>
        <p v-else-if="error" class="pv-error" role="alert">{{ error }}</p>

        <template v-else-if="user">
          <div class="pv-head">
            <Avatar :name="user.name" :src="user.avatar_url" :size="96" />
            <h2 id="pv-title">{{ user.name }}</h2>
            <p v-if="user.about" class="pv-about">{{ user.about }}</p>
          </div>

          <div v-if="user.details_visible" class="pv-list">
            <div>
              <div>Phone</div>
              <div>
                <a v-if="user.phone" :href="'tel:' + phoneDigits">{{ user.phone }}</a>
                <span v-else class="pv-empty">Not added</span>
              </div>
            </div>
            <div>
              <div>Email</div>
              <div>
                <a v-if="user.email" :href="'mailto:' + user.email">{{ user.email }}</a>
                <span v-else class="pv-empty">Not added</span>
              </div>
            </div>
            <div>
              <div>Country</div>
              <div>{{ user.country || '' }}<span v-if="!user.country" class="pv-empty">Not added</span></div>
            </div>
            <div>
              <div>City</div>
              <div>{{ user.city || '' }}<span v-if="!user.city" class="pv-empty">Not added</span></div>
            </div>
            <div>
              <div>Apartment</div>
              <div>{{ user.apartment || '' }}<span v-if="!user.apartment" class="pv-empty">Not added</span></div>
            </div>
          </div>
          <p v-else class="pv-note">
            Phone, email and location are shared only with friends and members of the same group.
          </p>
        </template>

        <div class="actions">
          <button type="button" class="primary" @click="$emit('close')">Close</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';

// Read-only profile card for the person you are chatting with.
export default {
  props: { userId: { type: Number, required: true } },
  emits: ['close'],

  data() {
    return {
      user: null,
      loading: true,
      error: '',
    };
  },

  async mounted() {
    this.previouslyFocused = document.activeElement;
    this.$nextTick(() => this.$refs.dialog?.focus());

    try {
      this.user = (await window.axios.get(`/api/users/${this.userId}/profile`)).data;
    } catch (e) {
      this.error = e.response?.data?.message ?? 'Could not load this profile.';
    } finally {
      this.loading = false;
    }
  },

  beforeUnmount() {
    this.previouslyFocused?.focus?.();
  },

  components: { Avatar },

  computed: {
    phoneDigits() {
      return (this.user?.phone ?? '').replace(/[^\d+]/g, '');
    },
  },
};
</script>
