<template>
  <Teleport to="body">
    <div class="overlay" @click.self="close">
      <form
        class="modal story-composer"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sc-title"
        @submit.prevent="post"
        @keydown.esc="close"
      >
        <h2 id="sc-title">Add to your story</h2>
        <p class="sc-hint">Your friends can see it for 24 hours. Photos or videos up to 60 seconds.</p>

        <div v-if="previewUrl" class="sc-preview">
          <video v-if="isVideo" :src="previewUrl" controls muted playsinline></video>
          <img v-else :src="previewUrl" alt="Story preview" />
        </div>
        <button v-else type="button" class="sc-pick" :disabled="working" @click="$refs.input.click()">
          <span class="sc-plus" aria-hidden="true">+</span>
          {{ working ? 'Preparing…' : 'Choose a photo or video' }}
        </button>
        <input ref="input" type="file" hidden accept="image/*,video/mp4,video/quicktime,video/webm" @change="onPick" />

        <button v-if="previewUrl" type="button" class="link" :disabled="busy" @click="$refs.input.click()">
          Choose a different file
        </button>

        <label class="sc-caption">
          Caption <span class="sc-optional">(optional)</span>
          <input v-model="caption" maxlength="200" placeholder="What’s happening?" />
        </label>

        <p v-if="error" class="sc-error" role="alert">{{ error }}</p>
        <div v-if="busy" class="sc-progress" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100">
          <span :style="{ width: progress + '%' }"></span>
        </div>

        <div class="actions">
          <button type="button" class="link" :disabled="busy" @click="close">Cancel</button>
          <button class="primary" :disabled="!file || busy || working">
            {{ busy ? `Sharing ${progress}%` : 'Share story' }}
          </button>
        </div>
      </form>
    </div>
  </Teleport>
</template>

<script>
const MAX_VIDEO_SECONDS = 60;
const MAX_VIDEO_BYTES = 50 * 1024 * 1024;
const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
const MAX_SIDE = 1440; // photos are scaled down to this many pixels on the long side before upload

// Scales a photo down and re-encodes it as JPEG, which keeps uploads small and fast.
async function shrinkImage(file) {
  const bitmap = await createImageBitmap(file);
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
  const width = Math.round(bitmap.width * scale);
  const height = Math.round(bitmap.height * scale);

  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#fff'; // transparent PNGs get a white background
  ctx.fillRect(0, 0, width, height);
  ctx.drawImage(bitmap, 0, 0, width, height);
  bitmap.close?.();

  const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.86));
  if (!blob) throw new Error('encode failed');
  return new File([blob], 'story.jpg', { type: 'image/jpeg' });
}

function videoSeconds(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const video = document.createElement('video');
    video.preload = 'metadata';
    video.onloadedmetadata = () => {
      URL.revokeObjectURL(url);
      resolve(video.duration);
    };
    video.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('unreadable'));
    };
    video.src = url;
  });
}

export default {
  emits: ['close', 'posted'],

  data() {
    return {
      file: null,
      previewUrl: null,
      isVideo: false,
      caption: '',
      error: '',
      working: false, // preparing the chosen file
      busy: false, // uploading
      progress: 0,
    };
  },

  beforeUnmount() {
    if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
  },

  methods: {
    close() {
      if (!this.busy) this.$emit('close');
    },

    async onPick(e) {
      const picked = e.target.files?.[0];
      e.target.value = ''; // lets the same file be chosen again
      if (!picked) return;

      this.error = '';
      this.working = true;
      try {
        let file = picked;

        if (picked.type.startsWith('video/')) {
          if (picked.size > MAX_VIDEO_BYTES) throw new Error('Videos can be up to 50 MB.');
          const seconds = await videoSeconds(picked).catch(() => {
            throw new Error('This video can’t be read here. Try an MP4 file.');
          });
          if (seconds > MAX_VIDEO_SECONDS) throw new Error('Videos can be up to 60 seconds long.');
        } else if (picked.type.startsWith('image/')) {
          if (picked.type !== 'image/gif') {
            file = await shrinkImage(picked).catch(() => {
              throw new Error('This photo can’t be read. Try a JPG or PNG.');
            });
          }
          if (file.size > MAX_IMAGE_BYTES) throw new Error('Photos can be up to 10 MB.');
        } else {
          throw new Error('Please choose a photo or a video.');
        }

        if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
        this.file = file;
        this.isVideo = file.type.startsWith('video/');
        this.previewUrl = URL.createObjectURL(file);
      } catch (err) {
        this.error = err.message;
      } finally {
        this.working = false;
      }
    },

    async post() {
      if (!this.file || this.busy) return;

      this.busy = true;
      this.progress = 0;
      this.error = '';

      const body = new FormData();
      body.append('file', this.file);
      if (this.caption.trim()) body.append('caption', this.caption.trim());

      try {
        await window.axios.post('/api/stories', body, {
          onUploadProgress: (e) => (this.progress = e.total ? Math.round((e.loaded / e.total) * 100) : 0),
        });
        this.$emit('posted');
      } catch (e) {
        const data = e.response?.data;
        this.error =
          e.response?.status === 413
            ? 'That file is too large for the server.'
            : data?.errors?.file?.[0] ?? data?.message ?? 'Could not share your story. Try again.';
        this.busy = false;
      }
    },
  },
};
</script>
