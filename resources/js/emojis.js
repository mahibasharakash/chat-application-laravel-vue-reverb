const list = (s) => s.trim().split(/\s+/);

export const categories = [
  {
    name: 'Smileys',
    icon: '😀',
    items: list(`😀 😃 😄 😁 😆 😅 😂 🤣 🙂 😉 😊 😇 🥰 😍 🤩 😘 😋 😛 😜 🤪 😎 🤓 🥳 😏 😒 😔 😟 😕 🙁 😣 😢 😭 😤 😠 😡 🤯 😳 🥵 🥶 😱 😰 🤔 🤭 🤫 😶 😐 🙄 😴 🤤 😷 🤒 🤧 🥺 😈`),
  },
  {
    name: 'Gestures',
    icon: '👍',
    items: list(`👍 👎 👌 ✌️ 🤞 🤟 🤘 🤙 👈 👉 👆 👇 👋 🤚 🖐️ ✋ 🖖 👏 🙌 🤝 🙏 💪 ✍️ 🤳 👀 👂 👃 🧠 🫶 🫡`),
  },
  {
    name: 'Hearts & celebration',
    icon: '❤️',
    items: list(`❤️ 🧡 💛 💚 💙 💜 🖤 🤍 🤎 💔 ❣️ 💕 💞 💓 💗 💖 💘 💝 💯 💢 💥 💫 💦 💤 ✨ 🔥 🌟 ⭐ 🎉 🎊 🎈 🎁 🏆 🥇`),
  },
  {
    name: 'Animals & food',
    icon: '🐶',
    items: list(`🐶 🐱 🐭 🐹 🐰 🦊 🐻 🐼 🐨 🐯 🦁 🐮 🐷 🐸 🐵 🐔 🐧 🐦 🦄 🐝 🦋 🐢 🐍 🐙 🐬 🐳 🌸 🌹 🌻 🌲 🍎 🍌 🍉 🍇 🍓 🍕 🍔 🍟 🌮 🍣 🍩 🍪 🎂 ☕ 🍺`),
  },
  {
    name: 'Objects & symbols',
    icon: '💡',
    items: list(`📱 💻 ⌚ 📷 🎧 🎮 📚 ✏️ 📌 📎 🔑 🔒 💡 💰 📅 ⏰ 🚗 ✈️ 🚀 ⚽ 🏀 🎵 🎬 🏠 🌍 ☀️ 🌙 ⛅ 🌧️ ✅ ❌ ❓ ❗`),
  },
];
