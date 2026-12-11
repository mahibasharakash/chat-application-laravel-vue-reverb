<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import ContactList from './ContactList.vue';
import GroupList from './GroupList.vue';
import PeopleList from './PeopleList.vue';
import MessagePane from './MessagePane.vue';
import NewGroupModal from './NewGroupModal.vue';

const props = defineProps({ me: Object });

const tab = ref('chats'); // people | chats | groups
const people = ref([]);
const contacts = ref([]); // accepted friends only
const groups = ref([]);
const activeUser = ref(null);
const activeGroup = ref(null);
const messages = ref([]);
const online = ref(new Set());
const showNew = ref(false);
const subscribed = new Set();

const hasSelection = computed(() => !!(activeUser.value || activeGroup.value));
const requestCount = computed(() => people.value.filter((p) => p.status === 'received').length);
const chatUnread = computed(() => contacts.value.reduce((n, c) => n + c.unread, 0));
const groupUnread = computed(() => groups.value.reduce((n, g) => n + g.unread, 0));

const chat = computed(() => {
  if (activeUser.value) {
    const u = activeUser.value;
    return {
      key: `u${u.id}`,
      title: u.name,
      subtitle: online.value.has(u.id) ? 'Online' : 'Offline',
      initial: u.name.charAt(0).toUpperCase(),
      isGroup: false,
    };
  }
  if (activeGroup.value) {
    const g = activeGroup.value;
    return {
      key: `g${g.id}`,
      title: g.name,
      subtitle: g.members.map((m) => (m.id === props.me.id ? 'You' : m.name)).join(', '),
      initial: g.name.charAt(0).toUpperCase(),
      isGroup: true,
    };
  }
  return null;
});

const byRecent = (a, b) => (b.last_at ?? '').localeCompare(a.last_at ?? '');

// Text shown in lists for a message (attachment-only messages get a label).
const preview = (m) => m.body || (m.attachment ? (m.attachment.is_image ? '📷 Photo' : m.attachment.is_video ? '🎬 Video' : `📎 ${m.attachment.name}`) : '');

/* ---------- Friends ---------- */

async function loadPeople() {
  people.value = (await window.axios.get('/api/people')).data;
}

async function loadContacts() {
  contacts.value = (await window.axios.get('/api/contacts')).data;

  // Keep the open chat pointing at the fresh object, or close it if we're no longer friends.
  if (activeUser.value) {
    const fresh = contacts.value.find((c) => c.id === activeUser.value.id);
    if (fresh) {
      activeUser.value = fresh;
    } else {
      activeUser.value = null;
      messages.value = [];
    }
  }
}

const refreshFriends = () => Promise.all([loadPeople(), loadContacts()]);

async function friendAction(method, url) {
  try {
    await window.axios({ method, url });
  } finally {
    await refreshFriends();
  }
}

const addFriend = (p) => friendAction('post', `/api/friends/${p.id}/request`);
const acceptFriend = (p) => friendAction('post', `/api/friends/${p.id}/accept`);
const removeFriend = (p) => friendAction('delete', `/api/friends/${p.id}`);

function messageFriend(p) {
  const contact = contacts.value.find((c) => c.id === p.id);
  if (!contact) return;
  tab.value = 'chats';
  selectUser(contact);
}

/* ---------- Chats ---------- */

async function selectUser(contact) {
  activeGroup.value = null;
  activeUser.value = contact;
  messages.value = [];
  contact.unread = 0;
  const { data } = await window.axios.get(`/api/messages/${contact.id}`);
  if (activeUser.value?.id === contact.id) messages.value = data;
}

async function onIncoming({ message }) {
  let contact = contacts.value.find((c) => c.id === message.sender_id);
  if (!contact) {
    await loadContacts();
    contact = contacts.value.find((c) => c.id === message.sender_id);
    if (!contact) return;
  }

  contact.last_message = preview(message);
  contact.last_at = message.created_at;

  if (activeUser.value?.id === contact.id) {
    messages.value.push(message);
    window.axios.post(`/api/messages/${contact.id}/read`);
  } else {
    contact.unread += 1;
  }
  contacts.value.sort(byRecent);
}

/* ---------- Groups ---------- */

function subscribeGroup(id) {
  if (subscribed.has(id)) return;
  subscribed.add(id);
  window.Echo.private(`group.${id}`).listen('.group.message.sent', onGroupIncoming);
}

async function loadGroups() {
  groups.value = (await window.axios.get('/api/groups')).data;
  groups.value.forEach((g) => subscribeGroup(g.id));

  if (activeGroup.value) {
    activeGroup.value = groups.value.find((g) => g.id === activeGroup.value.id) ?? null;
  }
}

async function selectGroup(group) {
  activeUser.value = null;
  activeGroup.value = group;
  messages.value = [];
  group.unread = 0;
  const { data } = await window.axios.get(`/api/groups/${group.id}/messages`);
  if (activeGroup.value?.id === group.id) messages.value = data;
}

async function createGroup(payload) {
  const { data } = await window.axios.post('/api/groups', payload);
  groups.value.unshift(data);
  subscribeGroup(data.id);
  showNew.value = false;
  tab.value = 'groups';
  selectGroup(data);
}

async function onGroupIncoming({ message }) {
  let group = groups.value.find((g) => g.id === message.group_id);
  if (!group) {
    await loadGroups();
    group = groups.value.find((g) => g.id === message.group_id);
    if (!group) return;
  }

  group.last_message = `${message.sender_name}: ${preview(message)}`;
  group.last_at = message.created_at;

  if (activeGroup.value?.id === group.id) {
    messages.value.push(message);
    window.axios.post(`/api/groups/${group.id}/read`);
  } else {
    group.unread += 1;
  }
  groups.value.sort(byRecent);
}

/* ---------- Sending (chats and groups) ---------- */

function toForm({ body, file }) {
  const form = new FormData();
  if (body) form.append('body', body);
  if (file) form.append('file', file);
  return form;
}

// Throws on failure so the composer can show the error and keep the draft.
async function send(payload) {
  const form = toForm(payload);
  const config = {
    onUploadProgress: (e) => payload.onProgress?.(e.total ? Math.round((e.loaded / e.total) * 100) : null),
  };

  if (activeUser.value) {
    const contact = activeUser.value;
    const { data } = await window.axios.post(`/api/messages/${contact.id}`, form, config);
    if (activeUser.value?.id === contact.id) messages.value.push(data);
    contact.last_message = preview(data);
    contact.last_at = data.created_at;
    contacts.value.sort(byRecent);
  } else if (activeGroup.value) {
    const group = activeGroup.value;
    const { data } = await window.axios.post(`/api/groups/${group.id}/messages`, form, config);
    if (activeGroup.value?.id === group.id) messages.value.push(data);
    group.last_message = `${data.sender_name}: ${preview(data)}`;
    group.last_at = data.created_at;
    groups.value.sort(byRecent);
  }
}

function back() {
  activeUser.value = null;
  activeGroup.value = null;
}

async function logout() {
  await window.axios.post('/auth/logout');
  window.location.reload();
}

onMounted(async () => {
  await Promise.all([loadPeople(), loadContacts(), loadGroups()]);
  if (!contacts.value.length) tab.value = 'people'; // new account: start where friends are found

  window.Echo.private(`chat.${props.me.id}`)
    .listen('.message.sent', onIncoming)
    .listen('.group.added', loadGroups)
    .listen('.friend.updated', refreshFriends); // request received, accepted, declined or removed

  window.Echo.join('online')
    .here((users) => (online.value = new Set(users.map((u) => u.id))))
    .joining((u) => {
      online.value = new Set(online.value).add(u.id);
      if (!people.value.some((p) => p.id === u.id)) loadPeople(); // someone new registered
    })
    .leaving((u) => {
      const next = new Set(online.value);
      next.delete(u.id);
      online.value = next;
    });
});

onBeforeUnmount(() => {
  window.Echo.leave(`chat.${props.me.id}`);
  window.Echo.leave('online');
  subscribed.forEach((id) => window.Echo.leave(`group.${id}`));
});
</script>

<template>
  <div class="shell" :class="{ 'has-selection': hasSelection }">
    <aside class="sidebar">
      <header>
        <div>
          <strong>{{ me.name }}</strong>
          <small>Signed in</small>
        </div>
        <button class="link" @click="logout">Log out</button>
      </header>

      <div class="tabs" role="tablist">
        <button role="tab" :aria-selected="tab === 'people'" :class="{ on: tab === 'people' }" @click="tab = 'people'">
          People <b v-if="requestCount" class="badge">{{ requestCount }}</b>
        </button>
        <button role="tab" :aria-selected="tab === 'chats'" :class="{ on: tab === 'chats' }" @click="tab = 'chats'">
          Chats <b v-if="chatUnread" class="badge">{{ chatUnread }}</b>
        </button>
        <button role="tab" :aria-selected="tab === 'groups'" :class="{ on: tab === 'groups' }" @click="tab = 'groups'">
          Groups <b v-if="groupUnread" class="badge">{{ groupUnread }}</b>
        </button>
      </div>

      <PeopleList
        v-if="tab === 'people'"
        :people="people"
        @add="addFriend"
        @accept="acceptFriend"
        @remove="removeFriend"
        @message="messageFriend"
      />
      <ContactList
        v-else-if="tab === 'chats'"
        :contacts="contacts"
        :active-id="activeUser?.id"
        :online="online"
        @select="selectUser"
        @find="tab = 'people'"
      />
      <GroupList
        v-else
        :groups="groups"
        :active-id="activeGroup?.id"
        @select="selectGroup"
        @new="showNew = true"
      />
    </aside>

    <MessagePane :me="me" :chat="chat" :messages="messages" :sender="send" @back="back" />

    <NewGroupModal v-if="showNew" :contacts="contacts" @create="createGroup" @close="showNew = false" />
  </div>
</template>
