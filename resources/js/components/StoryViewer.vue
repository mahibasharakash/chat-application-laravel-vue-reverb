<template>
  <Teleport to="body">
    <div class="story-viewer" role="dialog" aria-modal="true" aria-label="Story" @click.self="$emit('close')">
      <div v-if="story" class="story-stage">
        <!-- progress bars, one per story of this person -->
        <div class="story-bars" aria-hidden="true">
          <span v-for="(s, i) in group.stories" :key="s.id" class="bar">
            <span class="fill" :class="{ done: i < si, run: i === si && ready }" :style="barStyle(i)"></span>
          </span>
        </div>

        <div class="story-top">
          <Avatar :name="group.user.name" :src="group.user.avatar_url" :size="36" />
          <span class="who">
            <strong>{{ group.is_me ? 'Your story' : group.user.name }}</strong>
            <small>{{ ago(story.created_at) }}</small>
          </span>
          <span class="spacer"></span>
          <button v-if="group.is_me" type="button" class="sv-btn" title="Delete story" aria-label="Delete story" @click="$emit('delete', story)">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="3 6 5 6 21 6" /><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
              <path d="M10 11v6M14 11v6" /><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2" />
            </svg>
          </button>
          <button v-if="story.type === 'video'" type="button" class="sv-btn" :aria-label="muted ? 'Unmute' : 'Mute'" @click="toggleMute">
            {{ muted ? '🔇' : '🔊' }}
          </button>
          <button type="button" class="sv-btn" aria-label="Close" @click="$emit('close')">×</button>
        </div>

        <div class="story-media" @pointerdown="holdStart" @pointerup="holdEnd" @pointerleave="holdEnd" @pointercancel="holdEnd">
          <img v-if="story.type === 'image'" :key="story.id" :src="story.url" alt="" @load="onImageReady" @error="failed = true" />
          <video
            v-else
            :key="story.id"
            ref="video"
            :src="story.url"
            playsinline
            :muted="muted"
            @loadedmetadata="onVideoReady"
            @ended="next"
            @error="failed = true"
          ></video>
          <button type="button" class="zone prev" aria-label="Previous story" @click="zoneClick(prev)"></button>
          <button type="button" class="zone next" aria-label="Next story" @click="zoneClick(next)"></button>
        </div>

        <p v-if="failed" class="story-failed" role="alert">This story could not be loaded.</p>
        <p v-if="story.caption" class="story-caption">{{ story.caption }}</p>

        <div v-if="group.is_me" class="story-foot">
          <button type="button" class="views-btn" @click="toggleViewers">
            👁 {{ story.views_count }} {{ story.views_count === 1 ? 'view' : 'views' }}
          </button>
        </div>

        <div v-if="viewersOpen" class="viewers-panel">
          <div class="vp-head">
            <strong>Seen by<span v-if="!viewersBusy"> ({{ viewers.length }})</span></strong>
            <button type="button" class="sv-btn dark" aria-label="Close list" @click="viewersOpen = false">×</button>
          </div>
          <p v-if="viewersBusy" class="vp-note">Loading…</p>
          <p v-else-if="!viewers.length" class="vp-note">No one has seen this yet.</p>
          <ul v-else>
            <li v-for="v in viewers" :key="v.id">
              <Avatar :name="v.name" :src="v.avatar_url" :size="34" />
              <span>{{ v.name }}</span>
              <small>{{ ago(v.viewed_at) }}</small>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';

const IMAGE_MS = 5000;

export default {
  // groups: [{ user, is_me, stories: [{ id, type, url, caption, created_at, seen, views_count }] }]
  // paused: true while something else (like a confirmation popup) is on top of the viewer
  props: { groups: Array, startUserId: Number, paused: Boolean },
  emits: ['close', 'seen', 'delete'],

  data() {
    const gi = Math.max(0, this.groups.findIndex((g) => g.user.id === this.startUserId));
    const stories = this.groups[gi]?.stories ?? [];
    const firstNew = stories.findIndex((s) => !s.seen);

    return {
      gi, // which person
      si: firstNew === -1 ? 0 : firstNew, // which of their stories
      activeUserId: this.startUserId,
      ready: false, // the photo/video has loaded and the timer can run
      failed: false,
      duration: IMAGE_MS,
      remaining: IMAGE_MS,
      startedAt: 0,
      manualPause: false,
      holding: false,
      holdSince: 0,
      muted: false,
      viewersOpen: false,
      viewers: [],
      viewersBusy: false,
    };
  },

  created() {
    this.timer = null;
    this.reported = new Set(); // story ids already reported as seen
  },

  mounted() {
    window.addEventListener('keydown', this.onKey);
    this.resetStory();
  },

  beforeUnmount() {
    window.removeEventListener('keydown', this.onKey);
    clearTimeout(this.timer);
  },

  methods: {
    /* ----- moving between stories ----- */
    startIndex(group) {
      const i = group.stories.findIndex((s) => !s.seen);
      return i === -1 ? 0 : i;
    },

    next() {
      if (this.si < this.group.stories.length - 1) {
        this.si += 1;
      } else if (this.gi < this.groups.length - 1) {
        this.gi += 1;
        this.si = this.startIndex(this.groups[this.gi]);
        this.activeUserId = this.groups[this.gi].user.id;
      } else {
        this.$emit('close');
      }
    },

    prev() {
      if (this.si > 0) {
        this.si -= 1;
      } else if (this.gi > 0) {
        this.gi -= 1;
        this.si = 0;
        this.activeUserId = this.groups[this.gi].user.id;
      } else {
        this.resetStory(); // already the first one: start it again
      }
    },

    // Called whenever a different story becomes the current one.
    resetStory() {
      clearTimeout(this.timer);
      this.timer = null;
      this.ready = false;
      this.failed = false;
      this.viewersOpen = false;
      this.duration = IMAGE_MS;
      this.remaining = IMAGE_MS;

      const story = this.story;
      if (story && !this.group.is_me && !this.reported.has(story.id)) {
        this.reported.add(story.id);
        window.axios
          .post(`/api/stories/${story.id}/view`)
          .then(() => this.$emit('seen', story.id))
          .catch(() => {});
      }
    },

    /* ----- timing ----- */
    onImageReady() {
      this.ready = true;
      this.startTimer();
    },

    onVideoReady() {
      const video = this.$refs.video;
      this.duration = Number.isFinite(video.duration) ? video.duration * 1000 : 8000;
      this.ready = true;
      if (this.isPaused) return;

      // Browsers may refuse to start a video with sound; fall back to muted playback.
      video.play()?.catch(() => {
        this.muted = true;
        video.muted = true;
        video.play().catch(() => {});
      });
    },

    startTimer() {
      clearTimeout(this.timer);
      this.timer = null;
      if (this.isPaused || !this.ready || this.story?.type !== 'image') return;
      this.startedAt = Date.now();
      this.timer = setTimeout(this.next, this.remaining);
    },

    stopTimer() {
      if (this.timer) {
        clearTimeout(this.timer);
        this.timer = null;
        this.remaining -= Date.now() - this.startedAt;
      }
    },

    barStyle(i) {
      return i === this.si
        ? { animationDuration: `${this.duration}ms`, animationPlayState: this.isPaused ? 'paused' : 'running' }
        : {};
    },

    /* ----- pressing and holding pauses the story ----- */
    holdStart() {
      this.holding = true;
      this.holdSince = Date.now();
    },

    holdEnd() {
      this.holding = false;
    },

    // A long press is a "pause", not a tap, so it must not skip to another story.
    zoneClick(action) {
      if (Date.now() - this.holdSince > 250) return;
      action();
    },

    toggleMute() {
      this.muted = !this.muted;
      if (this.$refs.video) this.$refs.video.muted = this.muted;
    },

    onKey(e) {
      if (this.paused) return; // a popup is open on top
      if (e.key === 'Escape') {
        this.viewersOpen ? (this.viewersOpen = false) : this.$emit('close');
      } else if (e.key === 'ArrowRight') {
        this.next();
      } else if (e.key === 'ArrowLeft') {
        this.prev();
      } else if (e.key === ' ' && !this.viewersOpen) {
        e.preventDefault();
        this.manualPause = !this.manualPause;
      }
    },

    /* ----- who watched ----- */
    async toggleViewers() {
      if (this.viewersOpen) {
        this.viewersOpen = false;
        return;
      }
      this.viewers = [];
      this.viewersOpen = true;
      this.viewersBusy = true;
      await this.loadViewers();
      this.viewersBusy = false;
    },

    // Also used for quiet refreshes while the list is open and a new person watches.
    async loadViewers() {
      try {
        this.viewers = (await window.axios.get(`/api/stories/${this.story.id}/viewers`)).data;
      } catch {
        /* keep the list we already have */
      }
    },

    ago(iso) {
      const minutes = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
      if (minutes < 1) return 'Just now';
      if (minutes < 60) return `${minutes} min ago`;
      const hours = Math.floor(minutes / 60);
      return hours < 24 ? `${hours} h ago` : `${Math.floor(hours / 24)} d ago`;
    },
  },

  components: { Avatar },

  watch: {
    // A new current story: restart everything.
    storyKey() {
      this.resetStory();
    },

    // Pause or resume the image timer / the video.
    isPaused(paused) {
      if (paused) {
        this.stopTimer();
        this.$refs.video?.pause();
      } else if (this.story?.type === 'video') {
        this.$refs.video?.play()?.catch(() => {});
      } else {
        this.startTimer();
      }
    },

    // Someone new watched my story while the "Seen by" list is open: add them to it live.
    'story.views_count'(now, before) {
      if (this.viewersOpen && now !== before) this.loadViewers();
    },

    // The list was refreshed (new story, deleted story, someone unfriended): keep our place or leave.
    groups() {
      const index = this.groups.findIndex((g) => g.user.id === this.activeUserId);
      if (index === -1) {
        this.$emit('close');
        return;
      }
      this.gi = index;
      this.si = Math.min(this.si, this.groups[index].stories.length - 1);
    },
  },

  computed: {
    group() {
      return this.groups[this.gi];
    },
    story() {
      return this.group?.stories[this.si] ?? null;
    },
    storyKey() {
      return `${this.group?.user.id}-${this.story?.id}`;
    },
    isPaused() {
      return this.paused || this.viewersOpen || this.holding || this.manualPause;
    },
  },
};
</script>
