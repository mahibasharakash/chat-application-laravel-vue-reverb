<template>
  <span class="avatar" :class="{ group }" :style="boxStyle">
    <img v-if="showImage" :src="src" :alt="name" @error="failed = true" />
    <template v-else>{{ initial }}</template>
    <i v-if="online" class="dot" title="Online"></i>
  </span>
</template>

<script>

// Shows the user's photo when they have one, otherwise the first letter of their name.
export default {
  props: {
    name: { type: String, default: '' },
    src: { type: String, default: null },
    size: { type: Number, default: 40 },
    online: { type: Boolean, default: false },
    group: { type: Boolean, default: false },
  },

  data() {
    return {
      failed: false, // the photo could not be loaded, so fall back to the letter
    };
  },

  computed: {
    initial() {
      return (this.name || '?').trim().charAt(0).toUpperCase() || '?';
    },
    showImage() {
      return !!this.src && !this.failed;
    },
    boxStyle() {
      return {
        width: `${this.size}px`,
        height: `${this.size}px`,
        fontSize: `${Math.round(this.size * 0.42)}px`,
      };
    },
  },

  watch: {
    src() {
      this.failed = false; // a new photo gets a fresh chance to load
    },
  },
};
</script>
