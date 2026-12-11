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

    <MessagePane
      :me="me"
      :chat="chat"
      :messages="messages"
      :sender="send"
      @back="back"
      @delete-message="deleteMessage"
      @delete-chat="deleteGroup"
    />

    <NewGroupModal v-if="showNew" :contacts="contacts" @create="createGroup" @close="showNew = false" />
  </div>
</template>

<script>
import ContactList from './ContactList.vue';
import GroupList from './GroupList.vue';
import PeopleList from './PeopleList.vue';
import MessagePane from './MessagePane.vue';
import NewGroupModal from './NewGroupModal.vue';

const byRecent = (a, b) => (b.last_at ?? '').localeCompare(a.last_at ?? '');

// Text shown in lists for a message (attachment-only messages get a label).
const preview = (m) =>
  m.body ||
  (m.attachment ? (m.attachment.is_image ? '📷 Photo' : m.attachment.is_video ? '🎬 Video' : `📎 ${m.attachment.name}`) : '');

export default {
  props: { me: Object },

  data() {
    return {
      tab: 'chats', // people | chats | groups
      people: [],
      contacts: [], // accepted friends only
      groups: [],
      activeUser: null,
      activeGroup: null,
      messages: [],
      online: new Set(),
      showNew: false,
    };
  },

  created() {
    this.subscribed = new Set(); // group channels we are listening to (not reactive on purpose)
  },

  async mounted() {
    // Listen first so nothing is missed while the lists load.
    window.Echo.private(`chat.${this.me.id}`)
      .listen('.message.sent', this.onIncoming)
      .listen('.message.deleted', this.onMessageDeleted)
      .listen('.group.added', this.loadGroups)
      .listen('.group.deleted', this.onGroupDeleted)
      .listen('.friend.updated', this.refreshFriends);

    window.Echo.join('online')
      .here((users) => (this.online = new Set(users.map((u) => u.id))))
      .joining((u) => {
        this.online = new Set(this.online).add(u.id);
        if (!this.people.some((p) => p.id === u.id)) this.loadPeople(); // someone new registered
      })
      .leaving((u) => {
        const next = new Set(this.online);
        next.delete(u.id);
        this.online = next;
      });

    await Promise.all([this.loadPeople(), this.loadContacts(), this.loadGroups()]);
    if (!this.contacts.length) this.tab = 'people'; // new account: start where friends are found
  },

  beforeUnmount() {
    window.Echo.leave(`chat.${this.me.id}`);
    window.Echo.leave('online');
    this.subscribed.forEach((id) => window.Echo.leave(`group.${id}`));
  },

  methods: {
    /* ---------- Friends ---------- */
    async loadPeople() {
      this.people = (await window.axios.get('/api/people')).data;
    },

    async loadContacts() {
      this.contacts = (await window.axios.get('/api/contacts')).data;

      // Keep the open chat pointing at the fresh object, or close it if we're no longer friends.
      if (this.activeUser) {
        const fresh = this.contacts.find((c) => c.id === this.activeUser.id);
        if (fresh) {
          this.activeUser = fresh;
        } else {
          this.activeUser = null;
          this.messages = [];
        }
      }
    },

    refreshFriends() {
      return Promise.all([this.loadPeople(), this.loadContacts()]);
    },

    async friendAction(method, url) {
      try {
        await window.axios({ method, url });
      } finally {
        await this.refreshFriends();
      }
    },

    addFriend(p) {
      return this.friendAction('post', `/api/friends/${p.id}/request`);
    },
    acceptFriend(p) {
      return this.friendAction('post', `/api/friends/${p.id}/accept`);
    },
    removeFriend(p) {
      return this.friendAction('delete', `/api/friends/${p.id}`);
    },

    messageFriend(p) {
      const contact = this.contacts.find((c) => c.id === p.id);
      if (!contact) return;
      this.tab = 'chats';
      this.selectUser(contact);
    },

    /* ---------- Chats ---------- */
    async selectUser(contact) {
      this.activeGroup = null;
      this.activeUser = contact;
      this.messages = [];
      contact.unread = 0;
      const { data } = await window.axios.get(`/api/messages/${contact.id}`);
      if (this.activeUser?.id === contact.id) this.messages = data;
    },

    async onIncoming({ message }) {
      let contact = this.contacts.find((c) => c.id === message.sender_id);
      if (!contact) {
        await this.loadContacts();
        contact = this.contacts.find((c) => c.id === message.sender_id);
        if (!contact) return;
      }

      contact.last_message = preview(message);
      contact.last_at = message.created_at;

      if (this.activeUser?.id === contact.id) {
        this.messages.push(message);
        window.axios.post(`/api/messages/${contact.id}/read`);
      } else {
        contact.unread += 1;
      }
      this.contacts.sort(byRecent);
    },

    // The other person deleted one of their messages.
    onMessageDeleted({ message_id, sender_id }) {
      if (this.activeUser?.id === sender_id) {
        this.messages = this.messages.filter((m) => m.id !== message_id);
      }
      this.loadContacts(); // refresh previews and unread counts
    },

    /* ---------- Groups ---------- */
    subscribeGroup(id) {
      if (this.subscribed.has(id)) return;
      this.subscribed.add(id);
      window.Echo.private(`group.${id}`)
        .listen('.group.message.sent', this.onGroupIncoming)
        .listen('.group.message.deleted', this.onGroupMessageDeleted);
    },

    async loadGroups() {
      this.groups = (await window.axios.get('/api/groups')).data;
      this.groups.forEach((g) => this.subscribeGroup(g.id));

      if (this.activeGroup) {
        this.activeGroup = this.groups.find((g) => g.id === this.activeGroup.id) ?? null;
      }
    },

    async selectGroup(group) {
      this.activeUser = null;
      this.activeGroup = group;
      this.messages = [];
      group.unread = 0;
      const { data } = await window.axios.get(`/api/groups/${group.id}/messages`);
      if (this.activeGroup?.id === group.id) this.messages = data;
    },

    async createGroup(payload) {
      const { data } = await window.axios.post('/api/groups', payload);
      this.groups.unshift(data);
      this.subscribeGroup(data.id);
      this.showNew = false;
      this.tab = 'groups';
      this.selectGroup(data);
    },

    async onGroupIncoming({ message }) {
      let group = this.groups.find((g) => g.id === message.group_id);
      if (!group) {
        await this.loadGroups();
        group = this.groups.find((g) => g.id === message.group_id);
        if (!group) return;
      }

      group.last_message = `${message.sender_name}: ${preview(message)}`;
      group.last_at = message.created_at;

      if (this.activeGroup?.id === group.id) {
        this.messages.push(message);
        window.axios.post(`/api/groups/${group.id}/read`);
      } else {
        group.unread += 1;
      }
      this.groups.sort(byRecent);
    },

    // Another member deleted one of their group messages.
    onGroupMessageDeleted({ message_id, group_id }) {
      if (this.activeGroup?.id === group_id) {
        this.messages = this.messages.filter((m) => m.id !== message_id);
      }
      this.loadGroups();
    },

    // The creator deleted the group: drop it from this member's screen.
    onGroupDeleted({ group_id }) {
      this.removeGroupLocally(group_id);
    },

    removeGroupLocally(id) {
      window.Echo.leave(`group.${id}`);
      this.subscribed.delete(id);
      this.groups = this.groups.filter((g) => g.id !== id);
      if (this.activeGroup?.id === id) {
        this.activeGroup = null;
        this.messages = [];
      }
    },

    async deleteGroup() {
      const group = this.activeGroup;
      if (!group || group.created_by !== this.me.id) return;

      const ok = window.confirm(
        `Delete “${group.name}” for everyone?\n\nAll messages and every shared image, video and file will be permanently deleted from the server. This cannot be undone.`
      );
      if (!ok) return;

      try {
        await window.axios.delete(`/api/groups/${group.id}`);
      } catch (e) {
        window.alert(e.response?.data?.message ?? 'Could not delete the group. Try again.');
        return;
      }
      this.removeGroupLocally(group.id);
    },

    /* ---------- Deleting a message (chats and groups) ---------- */
    async deleteMessage(m) {
      const inGroup = !!this.activeGroup;
      const question = m.attachment
        ? 'Delete this message? The attached file will be permanently deleted from the server.'
        : 'Delete this message?';
      if (!window.confirm(question)) return;

      try {
        await window.axios.delete(inGroup ? `/api/group-messages/${m.id}` : `/api/messages/${m.id}`);
      } catch (e) {
        window.alert(e.response?.data?.message ?? 'Could not delete the message. Try again.');
        return;
      }

      this.messages = this.messages.filter((x) => x.id !== m.id);
      if (inGroup) this.loadGroups();
      else this.loadContacts(); // refresh the list preview
    },

    /* ---------- Sending (chats and groups) ---------- */
    toForm({ body, file }) {
      const form = new FormData();
      if (body) form.append('body', body);
      if (file) form.append('file', file);
      return form;
    },

    // Throws on failure so the composer can show the error and keep the draft.
    async send(payload) {
      const form = this.toForm(payload);
      const config = {
        onUploadProgress: (e) => payload.onProgress?.(e.total ? Math.round((e.loaded / e.total) * 100) : null),
      };

      if (this.activeUser) {
        const contact = this.activeUser;
        const { data } = await window.axios.post(`/api/messages/${contact.id}`, form, config);
        if (this.activeUser?.id === contact.id) this.messages.push(data);
        contact.last_message = preview(data);
        contact.last_at = data.created_at;
        this.contacts.sort(byRecent);
      } else if (this.activeGroup) {
        const group = this.activeGroup;
        const { data } = await window.axios.post(`/api/groups/${group.id}/messages`, form, config);
        if (this.activeGroup?.id === group.id) this.messages.push(data);
        group.last_message = `${data.sender_name}: ${preview(data)}`;
        group.last_at = data.created_at;
        this.groups.sort(byRecent);
      }
    },

    back() {
      this.activeUser = null;
      this.activeGroup = null;
    },

    async logout() {
      await window.axios.post('/auth/logout');
      window.location.reload();
    },
  },

  components: { ContactList, GroupList, PeopleList, MessagePane, NewGroupModal },

  computed: {
    hasSelection() {
      return !!(this.activeUser || this.activeGroup);
    },
    requestCount() {
      return this.people.filter((p) => p.status === 'received').length;
    },
    chatUnread() {
      return this.contacts.reduce((n, c) => n + c.unread, 0);
    },
    groupUnread() {
      return this.groups.reduce((n, g) => n + g.unread, 0);
    },

    // What the message pane needs to know about the open conversation.
    chat() {
      if (this.activeUser) {
        const u = this.activeUser;
        return {
          key: `u${u.id}`,
          title: u.name,
          subtitle: this.online.has(u.id) ? 'Online' : 'Offline',
          initial: u.name.charAt(0).toUpperCase(),
          isGroup: false,
          canDelete: false,
        };
      }
      if (this.activeGroup) {
        const g = this.activeGroup;
        return {
          key: `g${g.id}`,
          title: g.name,
          subtitle: g.members.map((m) => (m.id === this.me.id ? 'You' : m.name)).join(', '),
          initial: g.name.charAt(0).toUpperCase(),
          isGroup: true,
          canDelete: g.created_by === this.me.id, // only the creator sees "Delete group"
        };
      }
      return null;
    },
  },
};
</script>
