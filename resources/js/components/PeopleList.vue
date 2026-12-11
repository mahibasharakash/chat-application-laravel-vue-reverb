<template>
  <div class="people">
    <input v-model="query" class="search" type="search" placeholder="Search people" aria-label="Search people" />

    <div class="people-scroll">
      <section v-if="received.length">
        <h3>Friend requests</h3>
        <div v-for="p in received" :key="p.id" class="person">
          <span class="avatar">{{ p.name.charAt(0).toUpperCase() }}</span>
          <strong>{{ p.name }}</strong>
          <span class="buttons">
            <button class="mini" :disabled="busyId === p.id" @click="act('accept', p)">Accept</button>
            <button class="mini ghost" :disabled="busyId === p.id" @click="act('remove', p)">Decline</button>
          </span>
        </div>
      </section>

      <section>
        <h3>Find people</h3>
        <p v-if="!discover.length" class="note">
          {{ query ? 'No one matches that search.' : 'No one new to add right now.' }}
        </p>
        <div v-for="p in discover" :key="p.id" class="person">
          <span class="avatar">{{ p.name.charAt(0).toUpperCase() }}</span>
          <strong>{{ p.name }}</strong>
          <span class="buttons">
            <button v-if="p.status === 'none'" class="mini" :disabled="busyId === p.id" @click="act('add', p)">
              Add friend
            </button>
            <template v-else>
              <small>Requested</small>
              <button class="mini ghost" :disabled="busyId === p.id" @click="act('remove', p)">Cancel</button>
            </template>
          </span>
        </div>
      </section>

      <section v-if="friends.length">
        <h3>Friends</h3>
        <div v-for="p in friends" :key="p.id" class="person">
          <span class="avatar">{{ p.name.charAt(0).toUpperCase() }}</span>
          <strong>{{ p.name }}</strong>
          <span class="buttons">
            <button class="mini" @click="$emit('message', p)">Message</button>
            <button class="mini ghost" @click="unfriend(p)">Unfriend</button>
          </span>
        </div>
      </section>
    </div>
  </div>
</template>

<script>
export default {
  props: { people: Array },
  emits: ['add', 'accept', 'remove', 'message'],

  data() {
    return {
      query: '',
      busyId: null,
    };
  },

  methods: {
    act(event, person) {
      this.busyId = person.id;
      this.$emit(event, person);
      setTimeout(() => (this.busyId = null), 400);
    },

    unfriend(person) {
      if (window.confirm(`Remove ${person.name} from your friends? You won't be able to message each other.`)) {
        this.act('remove', person);
      }
    },
  },

  computed: {
    matches() {
      const q = this.query.trim().toLowerCase();
      return this.people.filter((p) => !q || p.name.toLowerCase().includes(q));
    },
    received() {
      return this.matches.filter((p) => p.status === 'received');
    },
    discover() {
      return this.matches.filter((p) => p.status === 'none' || p.status === 'sent');
    },
    friends() {
      return this.matches.filter((p) => p.status === 'friends');
    },
  },
};
</script>
