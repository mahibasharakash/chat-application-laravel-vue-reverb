<template>
  <Teleport to="body">
    <div class="call-screen" role="dialog" aria-modal="true" :aria-label="`Video call: ${call.title}`">
      <div class="call-top">
        <strong>{{ call.type === 'group' ? call.title : `Call with ${call.title}` }}</strong>
        <small>{{ statusText }}</small>
      </div>

      <p v-if="notice" class="call-notice" role="status">{{ notice }}</p>
      <p v-if="error" class="call-error" role="alert">{{ error }}</p>

      <div class="call-grid" :style="{ '--cols': cols }">
        <div v-for="p in peerList" :key="p.id" class="tile">
          <video :ref="(el) => bindVideo(el, p)" autoplay playsinline></video>
          <div v-if="!p.stream || p.state !== 'connected'" class="tile-wait">
            <Avatar :name="p.name" :src="p.avatar_url" :size="72" />
            <span>{{ p.state === 'failed' ? 'Connection lost' : p.state === 'reconnecting' ? 'Reconnecting…' : 'Connecting…' }}</span>
          </div>
          <span class="tile-label">{{ p.name }}</span>
        </div>

        <div v-if="!peerList.length" class="tile">
          <div class="tile-wait">
            <Avatar :name="call.title" :src="null" :size="88" />
            <span>{{ call.type === 'group' ? 'Waiting for others to join…' : `Calling ${call.title}…` }}</span>
          </div>
        </div>
      </div>

      <div class="local-pip">
        <video ref="localVideo" muted autoplay playsinline></video>
        <span v-if="!camOn" class="pip-off">{{ hasVideo ? 'Camera off' : 'No camera' }}</span>
      </div>

      <div class="call-controls">
        <button type="button" class="ctl" :class="{ off: !micOn }" :disabled="!localStream" :aria-pressed="!micOn" :title="micOn ? 'Mute microphone' : 'Unmute microphone'" @click="toggleMic">
          {{ micOn ? '🎤' : '🔇' }}
        </button>
        <button type="button" class="ctl" :class="{ off: !camOn }" :disabled="!hasVideo" :aria-pressed="!camOn" :title="camOn ? 'Turn camera off' : 'Turn camera on'" @click="toggleCam">
          {{ camOn ? '📹' : '🚫' }}
        </button>
        <button type="button" class="ctl hang" title="Leave call" aria-label="Leave call" @click="hangup">
          <span class="phone">📞</span>
        </button>
      </div>
    </div>
  </Teleport>
</template>

<script>
import Avatar from './Avatar.vue';
import '../../css/calls.css';

const NO_ANSWER_MS = 45000;

// Laravel trims strings in requests, which can remove the final line break an SDP needs.
const fixSdp = (desc) => ({ type: desc.type, sdp: desc.sdp.endsWith('\n') ? desc.sdp : `${desc.sdp}\r\n` });

export default {
  // call: { id, type: 'user'|'group', contextId, title, role: 'caller'|'joiner', participants: [{id,name,avatar_url}], iceServers }
  props: { me: Object, call: Object },
  emits: ['ended'],

  data() {
    return {
      localStream: null,
      peers: {}, // userId -> { id, name, avatar_url, stream, state }
      micOn: true,
      camOn: true,
      hasVideo: true,
      error: '',
      notice: '',
      connectedAt: 0,
      now: Date.now(),
      finished: false,
    };
  },

  created() {
    this.pcs = {}; // userId -> RTCPeerConnection (kept out of Vue's reactivity)
    this.pendingIce = {}; // userId -> ICE candidates that arrived before we could use them
    this.clock = null;
    this.early = []; // signals that arrive while the camera permission prompt is still open
    this.mediaReady = false;
    this.ringTimer = null;
  },

  async mounted() {
    window.addEventListener('pagehide', this.onPageHide);
    this.clock = setInterval(() => (this.now = Date.now()), 1000);

    if (!(await this.startMedia())) return; // the error is on screen; the person hangs up

    this.mediaReady = true;

    if (this.call.role === 'joiner') {
      // We just arrived: we send an offer to everyone already in the call.
      for (const person of this.call.participants) {
        this.addPeer(person);
        await this.callPeer(person.id);
      }
    } else {
      // We started it: give up if nobody answers.
      this.ringTimer = setTimeout(() => {
        if (!this.peerList.length) {
          this.finish(this.call.type === 'group' ? 'No one joined the call.' : `${this.call.title} didn’t answer.`);
        }
      }, NO_ANSWER_MS);
    }

    // Now that the camera is ready, handle anything that arrived while we were waiting for permission.
    this.early.splice(0).forEach((e) => this.handle(e));
  },

  beforeUnmount() {
    window.removeEventListener('pagehide', this.onPageHide);
    if (!this.finished) {
      this.cleanup();
      this.sendLeave();
    }
  },

  methods: {
    /* ---------- camera and microphone ---------- */
    async startMedia() {
      if (!navigator.mediaDevices?.getUserMedia) {
        this.error = 'Video calls need a secure page (HTTPS or localhost) and a supported browser.';
        return false;
      }

      const attempts = [
        { audio: true, video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' } },
        { audio: true, video: false },
        { audio: false, video: true },
      ];

      let stream = null;
      for (const constraints of attempts) {
        try {
          stream = await navigator.mediaDevices.getUserMedia(constraints);
          break;
        } catch {
          /* try the next, simpler option */
        }
      }

      if (!stream) {
        this.error = 'Could not use the camera or microphone. Allow access in your browser and make sure no other app is using them.';
        return false;
      }

      this.localStream = stream;
      this.hasVideo = stream.getVideoTracks().length > 0;
      this.camOn = this.hasVideo;
      if (!this.hasVideo) this.notice = 'No camera found, so you joined with audio only.';
      if (!stream.getAudioTracks().length) {
        this.micOn = false;
        this.notice = 'No microphone found, so others cannot hear you.';
      }

      await this.$nextTick();
      if (this.$refs.localVideo) this.$refs.localVideo.srcObject = stream;
      return true;
    },

    toggleMic() {
      this.micOn = !this.micOn;
      this.localStream?.getAudioTracks().forEach((t) => (t.enabled = this.micOn));
    },

    toggleCam() {
      this.camOn = !this.camOn;
      this.localStream?.getVideoTracks().forEach((t) => (t.enabled = this.camOn));
    },

    /* ---------- connections to other people ---------- */
    addPeer(person) {
      if (!this.peers[person.id]) {
        this.peers[person.id] = { id: person.id, name: person.name ?? 'Participant', avatar_url: person.avatar_url ?? null, stream: null, state: 'connecting' };
      } else if (person.name) {
        this.peers[person.id].name = person.name;
        this.peers[person.id].avatar_url = person.avatar_url ?? this.peers[person.id].avatar_url;
      }
      clearTimeout(this.ringTimer);
    },

    removePeer(id) {
      this.pcs[id]?.close();
      delete this.pcs[id];
      delete this.pendingIce[id];
      delete this.peers[id];
    },

    createPeer(id) {
      this.pcs[id]?.close();

      const pc = new RTCPeerConnection({ iceServers: this.call.iceServers });
      this.localStream.getTracks().forEach((track) => pc.addTrack(track, this.localStream));
      if (!this.hasVideo) pc.addTransceiver('video', { direction: 'recvonly' }); // still receive their video

      pc.onicecandidate = (e) => {
        if (e.candidate) this.send(id, 'ice', e.candidate.toJSON());
      };

      pc.ontrack = (e) => {
        if (this.peers[id]) this.peers[id].stream = e.streams[0];
      };

      pc.onconnectionstatechange = () => {
        const peer = this.peers[id];
        if (!peer) return;

        if (pc.connectionState === 'connected') {
          peer.state = 'connected';
          if (!this.connectedAt) this.connectedAt = Date.now();
        } else if (pc.connectionState === 'disconnected') {
          peer.state = 'reconnecting';
        } else if (pc.connectionState === 'failed') {
          peer.state = 'failed';
          if (this.call.type === 'user') this.finish('The connection was lost.');
        }
      };

      this.pcs[id] = pc;
      return pc;
    },

    // We are the newcomer: create the offer.
    async callPeer(id) {
      const pc = this.createPeer(id);
      const offer = await pc.createOffer();
      await pc.setLocalDescription(offer);
      this.send(id, 'offer', { type: offer.type, sdp: offer.sdp });
    },

    async onSignal(fromId, type, data) {
      if (!this.localStream || this.finished) return;

      if (type === 'offer') {
        this.addPeer({ id: fromId });
        const pc = this.createPeer(fromId);
        await pc.setRemoteDescription(fixSdp(data));
        await this.flushIce(fromId);
        const answer = await pc.createAnswer();
        await pc.setLocalDescription(answer);
        this.send(fromId, 'answer', { type: answer.type, sdp: answer.sdp });
      } else if (type === 'answer') {
        const pc = this.pcs[fromId];
        if (!pc) return;
        await pc.setRemoteDescription(fixSdp(data));
        await this.flushIce(fromId);
      } else if (type === 'ice') {
        const pc = this.pcs[fromId];
        if (pc?.remoteDescription) {
          await pc.addIceCandidate(data).catch(() => {});
        } else {
          (this.pendingIce[fromId] ??= []).push(data); // arrived early: keep until the offer/answer is applied
        }
      }
    },

    async flushIce(id) {
      const pc = this.pcs[id];
      const queued = this.pendingIce[id] ?? [];
      this.pendingIce[id] = [];
      for (const candidate of queued) await pc.addIceCandidate(candidate).catch(() => {});
    },

    send(to, signalType, data) {
      window.axios.post(`/api/calls/${this.call.id}/signal`, { to, signal_type: signalType, data }).catch(() => {});
    },

    /* ---------- events from the server (ChatShell passes them in) ---------- */
    handle(e) {
      if (e.call_id !== this.call.id || this.finished) return;

      if (e.kind === 'joined') {
        this.addPeer(e.from); // they will send us an offer
      } else if (e.kind === 'signal') {
        if (!this.mediaReady) {
          this.early.push(e);
          return;
        }
        this.onSignal(e.from.id, e.signal_type, e.data).catch(() => {
          if (this.peers[e.from.id]) this.peers[e.from.id].state = 'failed';
        });
      } else if (e.kind === 'left') {
        const name = this.peers[e.from.id]?.name ?? e.from.name;
        this.removePeer(e.from.id);
        if (this.call.type === 'user' && !this.peerList.length) {
          this.finish(`${name} left the call.`);
        } else if (!this.peerList.length) {
          this.notice = 'Everyone else has left.';
        }
      } else if (e.kind === 'declined') {
        this.finish(e.reason === 'busy' ? `${e.from.name} is in another call.` : `${e.from.name} declined the call.`);
      } else if (e.kind === 'ended') {
        this.finish('The call has ended.');
      }
    },

    /* ---------- finishing ---------- */
    async hangup() {
      this.finish('');
    },

    finish(message) {
      if (this.finished) return;
      this.finished = true;
      this.cleanup();
      this.sendLeave();
      this.$emit('ended', message);
    },

    cleanup() {
      clearInterval(this.clock);
      clearTimeout(this.ringTimer);
      Object.values(this.pcs).forEach((pc) => pc.close());
      this.pcs = {};
      this.localStream?.getTracks().forEach((t) => t.stop());
    },

    sendLeave() {
      window.axios.post(`/api/calls/${this.call.id}/leave`).catch(() => {});
    },

    // Closing the tab must still tell the others we left, or the call would look "running" for hours.
    onPageHide() {
      if (this.finished) return;
      const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
      fetch(`/api/calls/${this.call.id}/leave`, {
        method: 'POST',
        keepalive: true,
        credentials: 'same-origin',
        headers: { 'X-XSRF-TOKEN': token, Accept: 'application/json' },
      });
    },

    bindVideo(el, peer) {
      if (el && peer.stream && el.srcObject !== peer.stream) el.srcObject = peer.stream;
    },
  },

  components: { Avatar },

  computed: {
    peerList() {
      return Object.values(this.peers);
    },
    cols() {
      const n = this.peerList.length;
      return n <= 1 ? 1 : n <= 4 ? 2 : 3;
    },
    statusText() {
      if (this.error) return '';
      if (this.connectedAt) {
        const s = Math.max(0, Math.floor((this.now - this.connectedAt) / 1000));
        return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
      }
      if (!this.peerList.length) return this.call.type === 'group' ? 'Waiting for others…' : 'Calling…';
      return 'Connecting…';
    },
  },
};
</script>
