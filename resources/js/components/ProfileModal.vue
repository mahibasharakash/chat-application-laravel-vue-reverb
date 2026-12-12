<template>
  <Teleport to="body">
    <div class="overlay" @click.self="$emit('close')">
      <form
        class="modal profile"
        role="dialog"
        aria-modal="true"
        aria-labelledby="profile-title"
        @submit.prevent="save"
        @keydown.esc="$emit('close')"
      >
        <h2 id="profile-title">Your profile</h2>

        <div class="photo-row">
          <Avatar :name="form.name || me.name" :src="shownPhoto" :size="88" />
          <div class="photo-actions">
            <button type="button" class="ghost-btn" @click="$refs.photo.click()">
              {{ shownPhoto ? 'Change photo' : 'Upload photo' }}
            </button>
            <button v-if="shownPhoto" type="button" class="link danger-link" @click="removePhoto">
              Remove photo
            </button>
            <small>JPG, PNG or WebP. It is cropped to a square.</small>
          </div>
          <input ref="photo" type="file" hidden accept="image/png,image/jpeg,image/webp" @change="onPhoto" />
        </div>
        <p v-if="errors.avatar" class="field-error" role="alert">{{ errors.avatar[0] }}</p>

        <label>
          Name
          <input v-model="form.name" maxlength="60" autocomplete="name" required />
          <small v-if="errors.name" class="field-error">{{ errors.name[0] }}</small>
        </label>

        <label>
          Email
          <input v-model="form.email" type="email" autocomplete="email" required />
          <small v-if="errors.email" class="field-error">{{ errors.email[0] }}</small>
        </label>

        <div class="field-group">
          <h3>Contact</h3>
          <label>
            Phone number
            <input v-model="form.phone" type="tel" maxlength="30" autocomplete="tel" placeholder="+880 1XXX-XXXXXX" />
            <small v-if="errors.phone" class="field-error">{{ errors.phone[0] }}</small>
          </label>
        </div>

        <div class="field-group">
          <h3>Location</h3>
          <div class="two-col">
            <label>
              Country
              <input v-model="form.country" maxlength="100" autocomplete="country-name" />
              <small v-if="errors.country" class="field-error">{{ errors.country[0] }}</small>
            </label>
            <label>
              City
              <input v-model="form.city" maxlength="100" autocomplete="address-level2" />
              <small v-if="errors.city" class="field-error">{{ errors.city[0] }}</small>
            </label>
          </div>
          <label>
            Apartment
            <input v-model="form.apartment" maxlength="150" autocomplete="address-line2" placeholder="Flat 4B, Green Tower" />
            <small v-if="errors.apartment" class="field-error">{{ errors.apartment[0] }}</small>
          </label>
        </div>

        <p class="share-note">Your phone, email and location are shown only to your friends and people in your groups.</p>

        <label>
          About
          <textarea v-model="form.about" rows="3" maxlength="160" placeholder="Say something about yourself"></textarea>
          <small class="count">{{ form.about.length }}/160</small>
          <small v-if="errors.about" class="field-error">{{ errors.about[0] }}</small>
        </label>

        <p v-if="errors.general" class="field-error" role="alert">{{ errors.general[0] }}</p>

        <div class="actions">
          <button type="button" class="link" @click="$emit('close')">Cancel</button>
          <button class="primary" :disabled="busy">{{ busy ? 'Saving…' : 'Save changes' }}</button>
        </div>
      </form>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';

const PHOTO_SIZE = 256; // photos are cropped to a square this many pixels wide before upload

// Crops the middle square of an image and returns it as a small JPEG Blob.
async function squareJpeg(file) {
  const bitmap = await createImageBitmap(file);
  const side = Math.min(bitmap.width, bitmap.height);

  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = PHOTO_SIZE;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#fff'; // transparent PNGs get a white background
  ctx.fillRect(0, 0, PHOTO_SIZE, PHOTO_SIZE);
  ctx.drawImage(bitmap, (bitmap.width - side) / 2, (bitmap.height - side) / 2, side, side, 0, 0, PHOTO_SIZE, PHOTO_SIZE);
  bitmap.close?.();

  return new Promise((resolve, reject) =>
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Could not encode image'))), 'image/jpeg', 0.9)
  );
}

export default {
  props: { me: Object },
  emits: ['saved', 'close'],

  data() {
    return {
      form: {
        name: this.me.name ?? '',
        email: this.me.email ?? '',
        about: this.me.about ?? '',
        phone: this.me.phone ?? '',
        country: this.me.country ?? '',
        city: this.me.city ?? '',
        apartment: this.me.apartment ?? '',
      },
      blob: null, // newly chosen photo, already cropped and resized
      previewUrl: null,
      removeAvatar: false,
      errors: {},
      busy: false,
    };
  },

  beforeUnmount() {
    if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
  },

  methods: {
    async onPhoto(e) {
      const file = e.target.files?.[0];
      e.target.value = ''; // lets the same file be picked again
      if (!file) return;

      this.errors = {};
      if (!file.type.startsWith('image/')) {
        this.errors = { avatar: ['Please choose an image file.'] };
        return;
      }

      try {
        this.setPhoto(await squareJpeg(file));
      } catch {
        this.errors = { avatar: ['That image could not be read. Try another one.'] };
      }
    },

    setPhoto(blob) {
      if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
      this.blob = blob;
      this.previewUrl = URL.createObjectURL(blob);
      this.removeAvatar = false;
    },

    removePhoto() {
      if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
      this.blob = null;
      this.previewUrl = null;
      this.removeAvatar = true;
    },

    async save() {
      if (this.busy) return;
      this.busy = true;
      this.errors = {};

      const body = new FormData();
      body.append('name', this.form.name.trim());
      body.append('email', this.form.email.trim());
      ['about', 'phone', 'country', 'city', 'apartment'].forEach((key) => body.append(key, (this.form[key] ?? '').trim()));
      if (this.blob) body.append('avatar', this.blob, 'avatar.jpg');
      if (this.removeAvatar) body.append('remove_avatar', '1');

      try {
        const { data } = await window.axios.post('/api/profile', body);
        this.$emit('saved', data);
      } catch (e) {
        this.errors = e.response?.data?.errors ?? {
          general: [e.response?.data?.message ?? 'Could not save your profile. Try again.'],
        };
      } finally {
        this.busy = false;
      }
    },
  },

  components: { Avatar },

  computed: {
    // What the big preview should show: the removal, a new pick, or the current photo.
    shownPhoto() {
      if (this.removeAvatar) return null;
      return this.previewUrl ?? this.me.avatar_url ?? null;
    },
  },
};
</script>
