<template>
  <div class="shell" :class="{ 'has-selection': hasSelection }">
    <aside class="sidebar">
      <header>
        <button class="me" type="button" title="Edit your profile" @click="showProfile = true">
          <Avatar :name="me.name" :src="me.avatar_url" />
          <span class="me-text">
            <strong>{{ me.name }}</strong>
            <small>Edit profile</small>
          </span>
        </button>
        <button class="link" @click="logout">Log out</button>
      </header>

      <StoriesBar :me="me" :groups="storyGroups" @add="showComposer = true" @open="openStory" />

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
        @unfriend="confirmUnfriend"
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
      :editor="editMessage"
      :call-active="callActive"
      :call-busy="!!activeCall"
      @back="back"
      @delete-message="deleteMessage"
      @delete-chat="deleteGroup"
      @view-profile="profileUserId = $event"
      @start-call="startCall"
      @leave-group="confirmLeaveGroup"
      @add-members="showAddMembers = true"
    />

    <NewGroupModal v-if="showNew" :contacts="contacts" @create="createGroup" @close="showNew = false" />

    <ProfileModal v-if="showProfile" :me="me" @saved="onProfileSaved" @close="showProfile = false" />

    <AddMembersModal v-if="showAddMembers && activeGroup" :group="activeGroup" :friends="contacts" :adder="addMembers" @close="showAddMembers = false" />

    <IncomingCall v-if="incomingCall" :call="incomingCall" @accept="acceptCall" @decline="declineCall" @missed="incomingCall = null" />

    <CallScreen v-if="activeCall" ref="call" :me="me" :call="activeCall" @ended="onCallEnded" />

    <div v-if="toast" class="toast" role="status">{{ toast }}</div>

    <StoryComposer v-if="showComposer" @close="showComposer = false" @posted="onStoryPosted" />

    <StoryViewer
      v-if="viewerUserId"
      :groups="storyGroups"
      :start-user-id="viewerUserId"
      :paused="!!confirm"
      @close="viewerUserId = null"
      @seen="markStorySeen"
      @delete="confirmDeleteStory"
    />

    <UserProfileModal v-if="profileUserId" :key="profileUserId" :user-id="profileUserId" @close="profileUserId = null" />

    <ConfirmModal
      v-if="confirm"
      :title="confirm.title"
      :message="confirm.message"
      :detail="confirm.detail"
      :confirm-text="confirm.confirmText"
      :busy-text="confirm.busyText"
      :danger="confirm.danger"
      :require-text="confirm.requireText"
      :busy="confirm.busy"
      :error="confirm.error"
      @confirm="runConfirm"
      @cancel="closeConfirm"
    />
  </div>
</template>

<script>
import Avatar from './Avatar.vue';
import ContactList from './ContactList.vue';
import GroupList from './GroupList.vue';
import PeopleList from './PeopleList.vue';
import MessagePane from './MessagePane.vue';
import NewGroupModal from './NewGroupModal.vue';
import ConfirmModal from './ConfirmModal.vue';
import ProfileModal from './ProfileModal.vue';
import UserProfileModal from './UserProfileModal.vue';
import StoriesBar from './StoriesBar.vue';
import StoryComposer from './StoryComposer.vue';
import StoryViewer from './StoryViewer.vue';
import CallScreen from './CallScreen.vue';
import AddMembersModal from './AddMembersModal.vue';
import IncomingCall from './IncomingCall.vue';
import '../../css/stories.css';

const byRecent = (a, b) => (b.last_at ?? '').localeCompare(a.last_at ?? '');

// Text shown in lists for a message (attachment-only messages get a label).
const preview = (m) =>
  m.body ||
  (m.attachment ? (m.attachment.is_image ? '📷 Photo' : m.attachment.is_video ? '🎬 Video' : `📎 ${m.attachment.name}`) : '');

// Short single-line version of a message for the confirmation popup.
const snippet = (m) => {
  const text = preview(m);
  return text.length > 140 ? `${text.slice(0, 140)}…` : text;
};

export default {
  props: { me: Object },
  emits: ['profile-updated'],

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
      showProfile: false,
      profileUserId: null, // whose profile card is open
      storyGroups: [], // active stories of me and my friends, one entry per person
      showComposer: false,
      viewerUserId: null, // whose story the viewer is showing
      showAddMembers: false,
      activeCall: null, // the call I am in
      incomingCall: null, // someone is calling me
      groupCalls: {}, // group id -> id of the call running in that group
      toast: '',
      confirm: null, // the open confirmation popup, or null
    };
  },

  created() {
    this.subscribed = new Set(); // group channels we are listening to (not reactive on purpose)
  },

  async mounted() {
    // Listen first so nothing is missed while the lists load.
    window.Echo.private(`chat.${this.me.id}`)
      .listen('.message.sent', this.onIncoming)
      .listen('.message.updated', this.onMessageUpdated)
      .listen('.message.deleted', this.onMessageDeleted)
      .listen('.group.added', this.loadGroups)
      .listen('.group.deleted', this.onGroupDeleted)
      .listen('.friend.updated', this.refreshFriends)
      .listen('.profile.updated', this.onProfileUpdated)
      .listen('.stories.updated', this.loadStories)
      .listen('.story.viewed', this.onStoryViewed)
      .listen('.call.event', this.onCallEvent)
      .listen('.group.members.changed', this.loadGroups); // someone left a group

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

    await Promise.allSettled([this.loadPeople(), this.loadContacts(), this.loadGroups(), this.loadStories(), this.loadActiveCalls()]);
    this.storyTimer = setInterval(this.loadStories, 5 * 60 * 1000); // also drops stories that just expired
    if (!this.contacts.length) this.tab = 'people'; // new account: start where friends are found
  },

  beforeUnmount() {
    clearInterval(this.storyTimer);
    clearTimeout(this.toastTimer);
    window.Echo.leave(`chat.${this.me.id}`);
    window.Echo.leave('online');
    this.subscribed.forEach((id) => window.Echo.leave(`group.${id}`));
  },

  methods: {
    /* ---------- Video calls ---------- */
    showToast(message) {
      this.toast = message;
      clearTimeout(this.toastTimer);
      this.toastTimer = setTimeout(() => (this.toast = ''), 4500);
    },

    async loadActiveCalls() {
      this.groupCalls = (await window.axios.get('/api/calls/active')).data;
    },

    // Start a call with the open chat. In a group that already has a call running, this joins it.
    async startCall() {
      if (this.activeCall) return;
      const isGroup = !!this.activeGroup;
      const target = isGroup ? this.activeGroup : this.activeUser;
      if (!target) return;

      try {
        const { data } = await window.axios.post('/api/calls', { type: isGroup ? 'group' : 'user', id: target.id });
        this.activeCall = {
          id: data.call_id,
          type: isGroup ? 'group' : 'user',
          contextId: target.id,
          title: target.name,
          role: data.role,
          participants: data.participants,
          iceServers: data.ice_servers,
        };
        if (isGroup) this.groupCalls = { ...this.groupCalls, [target.id]: data.call_id };
      } catch (e) {
        this.showToast(e.response?.data?.message ?? 'Could not start the call.');
      }
    },

    async acceptCall() {
      const incoming = this.incomingCall;
      this.incomingCall = null;

      try {
        const { data } = await window.axios.post(`/api/calls/${incoming.call_id}/join`);
        this.activeCall = {
          id: incoming.call_id,
          type: incoming.context.type,
          contextId: incoming.context.id,
          title: incoming.context.name,
          role: 'joiner',
          participants: data.participants,
          iceServers: data.ice_servers,
        };
      } catch (e) {
        this.showToast(e.response?.data?.message ?? 'That call has already ended.');
      }
    },

    declineCall() {
      const incoming = this.incomingCall;
      this.incomingCall = null;
      window.axios.post(`/api/calls/${incoming.call_id}/decline`).catch(() => {});
    },

    // Everything about calls arrives here, on my own private channel.
    onCallEvent(e) {
      if (e.kind === 'incoming') {
        if (e.context.type === 'group') this.groupCalls = { ...this.groupCalls, [e.context.id]: e.call_id };

        if (this.activeCall || this.incomingCall) {
          // Already busy: a one-to-one caller is told so right away.
          if (e.context.type === 'user') {
            window.axios.post(`/api/calls/${e.call_id}/decline`, { reason: 'busy' }).catch(() => {});
          }
          return;
        }
        this.incomingCall = e;
        return;
      }

      if (e.kind === 'ended') {
        if (this.incomingCall?.call_id === e.call_id) this.incomingCall = null; // caller hung up before I answered
        if (e.group_id) {
          const { [e.group_id]: ended, ...stillRunning } = this.groupCalls;
          this.groupCalls = stillRunning;
        }
      }

      if (this.activeCall) this.$refs.call?.handle(e);
    },

    onCallEnded(message) {
      this.activeCall = null;
      if (message) this.showToast(message);
      this.loadActiveCalls().catch(() => {});
    },

    /* ---------- Adding people to a group ---------- */
    // Throws on failure so the popup can show the reason and stay open.
    async addMembers(ids) {
      const group = this.activeGroup;
      await window.axios.post(`/api/groups/${group.id}/members`, { members: ids });
      await this.loadGroups();
      this.showToast(ids.length === 1 ? '1 person added to the group.' : `${ids.length} people added to the group.`);
    },

    /* ---------- Leaving a group ---------- */
    confirmLeaveGroup() {
      const group = this.activeGroup;
      if (!group) return;

      const leaveCall = async () => {
        // Leaving a group while in its video call also hangs up.
        if (this.activeCall?.type === 'group' && this.activeCall.contextId === group.id) {
          await this.$refs.call?.hangup();
        }
      };

      // The creator leaving ends the group for everyone.
      if (group.created_by === this.me.id) {
        this.askConfirm({
          title: 'Leave and delete this group?',
          message:
            'You created this group, so if you leave it is permanently deleted for everyone. All messages and every shared photo, video and file will be removed from the server. This can’t be undone.',
          detail: group.name,
          requireText: group.name,
          confirmText: 'Delete group and leave',
          busyText: 'Deleting…',
          run: async () => {
            await leaveCall();
            await window.axios.post(`/api/groups/${group.id}/leave`);
            this.removeGroupLocally(group.id);
          },
        });
        return;
      }

      this.askConfirm({
        title: `Leave “${group.name}”?`,
        message:
          'You will stop receiving messages from this group. Your earlier messages stay in the chat for the others. The person who created the group can add you again.',
        confirmText: 'Leave group',
        busyText: 'Leaving…',
        run: async () => {
          await leaveCall();
          await window.axios.post(`/api/groups/${group.id}/leave`);
          this.removeGroupLocally(group.id);
        },
      });
    },

    /* ---------- Stories ---------- */
    async loadStories() {
      this.storyGroups = (await window.axios.get('/api/stories')).data;
    },

    // Opening my own story: fetch fresh numbers first, so the view count is never stale.
    openStory(userId) {
      this.viewerUserId = userId;
      if (userId === this.me.id) this.loadStories();
    },

    // A friend just watched one of my stories: update the count on screen without any refresh.
    onStoryViewed({ story_id, views_count }) {
      for (const group of this.storyGroups) {
        const story = group.stories.find((s) => s.id === story_id);
        if (story) story.views_count = Math.max(story.views_count ?? 0, views_count);
      }
    },

    onStoryPosted() {
      this.showComposer = false;
      this.loadStories();
    },

    // The viewer opened a friend's story: turn that part of the ring grey.
    markStorySeen(storyId) {
      for (const group of this.storyGroups) {
        const story = group.stories.find((s) => s.id === storyId);
        if (story) {
          story.seen = true;
          group.has_unseen = group.stories.some((s) => !s.seen);
        }
      }
    },

    confirmDeleteStory(story) {
      this.askConfirm({
        title: 'Delete this story?',
        message: 'It will be removed for everyone, and the photo or video will be permanently deleted from the server.',
        detail: story.caption || '',
        confirmText: 'Delete story',
        run: async () => {
          await window.axios.delete(`/api/stories/${story.id}`);
          await this.loadStories(); // the viewer moves on or closes by itself
        },
      });
    },

    /* ---------- Profile ---------- */
    // I saved my own profile: tell the app so the new name/photo shows everywhere.
    onProfileSaved(user) {
      this.showProfile = false;
      this.$emit('profile-updated', user);
    },

    // A friend or group-mate changed their name or photo.
    onProfileUpdated() {
      this.refreshFriends();
      this.loadGroups();
    },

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
      // allSettled: one list failing to refresh must not make a successful action look like it failed
      return Promise.allSettled([this.loadPeople(), this.loadContacts(), this.loadStories()]);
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

    // The other person edited one of their messages.
    onMessageUpdated({ message }) {
      if (this.activeUser?.id === message.sender_id) this.replaceMessage(message);
      this.loadContacts(); // the list preview may show this message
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
        .listen('.group.message.updated', this.onGroupMessageUpdated)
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

    // Another member edited one of their group messages.
    onGroupMessageUpdated({ message }) {
      if (this.activeGroup?.id === message.group_id) this.replaceMessage(message);
      this.loadGroups();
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
      const { [id]: ended, ...stillRunning } = this.groupCalls;
      this.groupCalls = stillRunning;
      if (this.activeGroup?.id === id) {
        this.activeGroup = null;
        this.messages = [];
      }
    },

    /* ---------- Confirmation popup ---------- */
    // options: { title, message, detail?, confirmText?, busyText?, danger?, requireText?, run }
    // `run` is async; if it throws, the error is shown inside the popup and it stays open.
    askConfirm(options) {
      this.confirm = {
        danger: true,
        confirmText: 'Delete',
        busyText: 'Deleting…',
        detail: '',
        requireText: '',
        ...options,
        busy: false,
        error: '',
      };
    },

    closeConfirm() {
      if (this.confirm?.busy) return;
      this.confirm = null;
    },

    async runConfirm() {
      const c = this.confirm;
      if (!c || c.busy) return;

      c.busy = true;
      c.error = '';
      try {
        await c.run();
        this.confirm = null;
      } catch (e) {
        c.busy = false;
        c.error = e.response?.data?.message ?? 'Something went wrong. Please try again.';
      }
    },

    /* ---------- Unfriend, delete group, delete message ---------- */
    confirmUnfriend(p) {
      this.askConfirm({
        title: `Unfriend ${p.name}?`,
        message:
          'You won’t be able to message each other any more. Your chat history is kept and comes back if you become friends again.',
        confirmText: 'Unfriend',
        busyText: 'Removing…',
        run: () => this.removeFriend(p),
      });
    },

    deleteGroup() {
      const group = this.activeGroup;
      if (!group || group.created_by !== this.me.id) return;

      this.askConfirm({
        title: 'Delete this group?',
        message:
          'This deletes the group for everyone. All messages and every shared photo, video and file will be permanently removed from the server. This can’t be undone.',
        detail: group.name,
        requireText: group.name,
        confirmText: 'Delete group',
        run: async () => {
          await window.axios.delete(`/api/groups/${group.id}`);
          this.removeGroupLocally(group.id);
        },
      });
    },

    deleteMessage(m) {
      const inGroup = !!this.activeGroup;
      const openId = (inGroup ? this.activeGroup : this.activeUser)?.id;

      this.askConfirm({
        title: 'Delete this message?',
        message: m.attachment
          ? 'The message and its attached file will be permanently deleted for everyone in this chat.'
          : 'This message will be deleted for everyone in this chat.',
        detail: snippet(m),
        run: async () => {
          await window.axios.delete(inGroup ? `/api/group-messages/${m.id}` : `/api/messages/${m.id}`);

          const sameChat = (inGroup ? this.activeGroup : this.activeUser)?.id === openId;
          if (sameChat) this.messages = this.messages.filter((x) => x.id !== m.id);

          if (inGroup) this.loadGroups();
          else this.loadContacts(); // refresh the list preview
        },
      });
    },

    /* ---------- Editing a message (chats and groups) ---------- */
    replaceMessage(updated) {
      this.messages = this.messages.map((m) => (m.id === updated.id ? updated : m));
    },

    // Throws on failure so the message pane can show the error and keep the editor open.
    async editMessage(m, body) {
      const inGroup = !!this.activeGroup;
      const openChat = inGroup ? this.activeGroup : this.activeUser;
      const url = inGroup ? `/api/group-messages/${m.id}` : `/api/messages/${m.id}`;

      const { data } = await window.axios.patch(url, { body });

      const stillOpen = (inGroup ? this.activeGroup : this.activeUser)?.id === openChat?.id;
      if (stillOpen) this.replaceMessage(data);
      if (inGroup) this.loadGroups();
      else this.loadContacts();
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

  components: { Avatar, ProfileModal, UserProfileModal, StoriesBar, StoryComposer, StoryViewer, CallScreen, IncomingCall, AddMembersModal, ContactList, GroupList, PeopleList, MessagePane, NewGroupModal, ConfirmModal },

  computed: {
    // A call is running in the group that is open now.
    callActive() {
      return !!(this.activeGroup && this.groupCalls[this.activeGroup.id]);
    },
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
          avatar: u.avatar_url,
          userId: u.id, // lets the header open this person's profile
          isGroup: false,
          canDelete: false,
          canCall: true,
          canAddMembers: false,
        };
      }
      if (this.activeGroup) {
        const g = this.activeGroup;
        return {
          key: `g${g.id}`,
          title: g.name,
          subtitle: g.members.map((m) => (m.id === this.me.id ? 'You' : m.name)).join(', '),
          initial: g.name.charAt(0).toUpperCase(),
          avatar: null, // groups show their initial
          isGroup: true,
          canDelete: g.created_by === this.me.id, // only the creator sees "Delete group"
          canCall: true,
          canAddMembers: g.created_by === this.me.id, // only the creator adds people
        };
      }
      return null;
    },
  },
};
</script>
