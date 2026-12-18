<template>
  <Teleport to="body">
    <div class="incoming-call" role="alertdialog" aria-live="assertive" aria-labelledby="ic-title">
      <div class="ic-who">
        <Avatar :name="call.from.name" :src="call.from.avatar_url" :size="52" />
        <div>
          <strong id="ic-title">{{ call.from.name }}</strong>
          <small v-if="call.context.type === 'group'">started a group video call in “{{ call.context.name }}”</small>
          <small v-else>is video calling you…</small>
        </div>
      </div>
      <div class="ic-actions">
        <button type="button" class="ic-btn decline" @click="$emit('decline')">Decline</button>
        <button ref="accept" type="button" class="ic-btn accept" @click="$emit('accept')">Accept</button>
      </div>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';
import '../../css/calls.css';

export default {
  props: { call: Object },
  emits: ['accept', 'decline', 'missed'],

  mounted() {
    this.$nextTick(() => this.$refs.accept?.focus());
    this.startRinging();
    this.giveUp = setTimeout(() => this.$emit('missed'), 45000); // not answered: it becomes a missed call
  },

  beforeUnmount() {
    clearTimeout(this.giveUp);
    this.stopRinging();
  },

  methods: {
    // A soft repeating beep. Browsers may block sound until the page has been used; then it stays silent.
    startRinging() {
      try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        this.audio = ctx;
        const beep = () => {
          const osc = ctx.createOscillator();
          const gain = ctx.createGain();
          osc.frequency.value = 480;
          gain.gain.value = 0.06;
          osc.connect(gain);
          gain.connect(ctx.destination);
          osc.start();
          osc.stop(ctx.currentTime + 0.35);
        };
        ctx.resume?.().catch(() => {});
        beep();
        this.ringTimer = setInterval(beep, 1600);
      } catch {
        /* no sound available */
      }
    },

    stopRinging() {
      clearInterval(this.ringTimer);
      this.audio?.close?.().catch(() => {});
    },
  },

  components: { Avatar },
};
</script>
