<script setup>
import { ref, computed } from 'vue';

const props = defineProps({ people: Array });
const emit = defineEmits(['add', 'accept', 'remove', 'message']);

const query = ref('');
const busyId = ref(null);

const matches = computed(() => {
  const q = query.value.trim().toLowerCase();
  return props.people.filter((p) => !q || p.name.toLowerCase().includes(q));
});

const received = computed(() => matches.value.filter((p) => p.status === 'received'));
const discover = computed(() => matches.value.filter((p) => p.status === 'none' || p.status === 'sent'));
const friends = computed(() => matches.value.filter((p) => p.status === 'friends'));

async function act(event, person, ...extra) {
  busyId.value = person.id;
  try {
    emit(event, person, ...extra);
  } finally {
    setTimeout(() => (busyId.value = null), 400);
  }
}

function unfriend(p) {
  if (confirm(`Remove ${p.name} from your friends? You won't be able to message each other.`)) {
    act('remove', p);
  }
}
</script>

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
