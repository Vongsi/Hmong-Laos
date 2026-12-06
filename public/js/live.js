// Live features for signed-in members (Laravel Reverb through Echo): who's online, "Name is typing…" under the comment
// box and in a chat, the comment list and the Messages page kept up to date, and a sound for new messages.
(function () {
  var cfg = window.HL_LIVE;
  var EchoClass = window.Echo && (window.Echo.default || window.Echo);
  if (!cfg || !cfg.key || typeof EchoClass !== 'function' || !window.Pusher) {
    // Don't leave the library object on window.Echo: Livewire would treat it as a live connection.
    window.Echo = undefined;
    return;
  }

  // No host given (config/broadcasting.php): Reverb is behind the address this page came from.
  var here = !cfg.host;
  var tls = here ? location.protocol === 'https:' : cfg.scheme === 'https';
  var port = Number(here ? location.port : cfg.port) || (tls ? 443 : 80);
  var echo = new EchoClass({
    broadcaster: 'reverb',
    key: cfg.key,
    wsHost: here ? location.hostname : cfg.host,
    wsPort: port,
    wssPort: port,
    forceTLS: tls,
    enabledTransports: ['ws', 'wss'],
    auth: { headers: { 'X-CSRF-TOKEN': cfg.csrf } }
  });
  // Livewire and other Laravel code expect window.Echo to be the connected instance.
  window.Echo = echo;

  // Site-wide "online" presence: the live count in the header and on the Members page, and the
  // green dot on listed members who have the site open. The dots are CSS rules rather than classes
  // so they survive Livewire redrawing the list.
  var dots = document.createElement('style');
  document.head.appendChild(dots);
  var online = echo.join('online');
  function showOnline() {
    var members = online.subscription && online.subscription.members;
    if (!members) return;
    var selectors = [];
    members.each(function (m) { selectors.push('.member[data-member-key="' + m.id + '"]'); });
    dots.textContent = selectors.length
      ? selectors.map(function (s) { return s + ' .presence'; }).join(',') + '{display:block}' +
        selectors.map(function (s) { return s + ' .status-live'; }).join(',') + '{display:inline}' +
        selectors.map(function (s) { return s + ' .status-seen'; }).join(',') + '{display:none}'
      : '';
    document.querySelectorAll('[data-online-count]').forEach(function (el) { el.textContent = members.count; });
    document.querySelectorAll('[data-online-pill]').forEach(function (el) { el.hidden = false; });
  }
  online.here(showOnline).joining(showOnline).leaving(showOnline);

  // Private messages (App\Support\Messaging), on this member's own channel. A new message, or a change (read, edited,
  // deleted, group members), redraws the Messages page (which also updates the badges), or elsewhere just the unread
  // badges on My account.
  var chats = {};          // open conversation id -> { channel, line, hide, lastSent }
  function messagesPage() { return window.Livewire && document.querySelector('.chat'); }
  function refreshUnread() {
    fetch('/messages/unread', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (data) window.dispatchEvent(new CustomEvent('messages-unread', { detail: { count: data.count } }));
      })
      .catch(function () {});
  }
  // A sound for a new message (two short notes made in the browser, and a buzz on phones that can), on any page while
  // the site is open: quieter in the conversation they're reading. In the background with phone notifications on, the
  // notification sounds instead (public/sw.js). Browsers only let a page make sound once the member has tapped or
  // typed on it, so it's made ready then. "Sound for new messages" on the Messages page turns it off on this device.
  var SOUND_KEY = 'hl-message-sound';
  var audio = null;
  var lastDing = 0;
  var pushing = false;     // this device gets phone notifications (public/js/app.js)
  function soundOn() { try { return localStorage.getItem(SOUND_KEY) !== 'off'; } catch (err) { return true; } }
  function unlock() {
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return;
    if (!audio) {
      try { audio = new Ctx(); } catch (err) { return; }
      // iPhones start the sound only after something has played during a tap: a moment of silence.
      try { var s = audio.createBufferSource(); s.buffer = audio.createBuffer(1, 1, 22050); s.connect(audio.destination); s.start(0); } catch (err) {}
    }
    if (audio.state === 'suspended') audio.resume().catch(function () {});
  }
  ['pointerdown', 'keydown', 'touchend'].forEach(function (type) {
    document.addEventListener(type, unlock, { capture: true, passive: true });
  });
  function ding(quiet) {
    var now = Date.now();
    if (!soundOn() || now - lastDing < 1500) return;
    lastDing = now;
    if (!quiet && navigator.vibrate && document.visibilityState === 'visible') { try { navigator.vibrate(120); } catch (err) {} }
    // Not yet allowed (no tap since the page opened): nothing, rather than a sound later at a random moment.
    if (!audio || audio.state !== 'running') return;
    var t = audio.currentTime;
    [[880, 0], [1320, 0.12]].forEach(function (note) {
      var o = audio.createOscillator();
      var g = audio.createGain();
      var start = t + note[1];
      o.type = 'sine';
      o.frequency.value = note[0];
      g.gain.setValueAtTime(0.0001, start);
      g.gain.exponentialRampToValueAtTime(quiet ? 0.04 : 0.12, start + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, start + 0.35);
      o.connect(g); g.connect(audio.destination);
      o.start(start); o.stop(start + 0.36);
    });
  }
  function checkPush() {
    if (!('serviceWorker' in navigator) || !window.Notification || Notification.permission !== 'granted') { pushing = false; return; }
    navigator.serviceWorker.getRegistration()
      .then(function (r) { return r && r.pushManager ? r.pushManager.getSubscription() : null; })
      .then(function (sub) { pushing = !!sub; }, function () { pushing = false; });
  }
  checkPush();
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') checkPush(); });
  function newMessageSound(conversation) {
    var onScreen = document.visibilityState === 'visible';
    if (!onScreen && pushing) return;
    ding(onScreen && !!document.querySelector('[data-live-chat="' + conversation + '"]'));
  }
  // The switch on the Messages page (shown only here, where live updates are on). Turning it on plays a sample.
  function soundSwitches() {
    document.querySelectorAll('[data-message-sound]').forEach(function (b) {
      b.setAttribute('aria-pressed', soundOn() ? 'true' : 'false');
      b.hidden = false;
      if (b.dataset.soundReady) return;
      b.dataset.soundReady = '1';
      b.addEventListener('click', function () {
        var on = !soundOn();
        try { localStorage.setItem(SOUND_KEY, on ? 'on' : 'off'); } catch (err) {}
        document.querySelectorAll('[data-message-sound]').forEach(function (x) { x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        if (on) { unlock(); lastDing = 0; ding(false); }
      });
    });
  }

  echo.private('App.Models.User.' + cfg.userId)
    .listen('.message.sent', function (e) {
      var chat = chats[e.conversation];
      if (chat) { clearTimeout(chat.hide); chat.line.textContent = ''; }
      newMessageSound(e.conversation);
      if (messagesPage()) window.Livewire.dispatch('message-received', { conversation: e.conversation });
      else refreshUnread();
    })
    .listen('.conversation.updated', function (e) {
      if (messagesPage()) window.Livewire.dispatch('conversation-updated', { conversation: e.conversation });
      else refreshUnread();
    })
    // The bell (App\Support\Bell): its number, and the notifications page if it's open.
    .listen('.bell.rang', function (e) {
      window.dispatchEvent(new CustomEvent('bell-count', { detail: { count: e.count } }));
      if (window.Livewire && document.querySelector('[data-bell-list]')) window.Livewire.dispatch('bell-rang');
    });

  var TYPING_TTL = 4000;   // hide a name this long after their last keystroke
  var SEND_EVERY = 1500;   // send at most one "typing" signal per this many ms

  function setup(box) {
    var entryId = box.getAttribute('data-live-comments');
    var members = {};      // id -> name, from the presence channel (not from the whisper)
    var typing = {};       // id -> timeout handle
    var lastSent = 0;

    function render() {
      var line = box.querySelector('.typing');
      if (!line) return;
      var names = Object.keys(typing).map(function (id) { return members[id]; }).filter(Boolean);
      var text = '';
      if (names.length === 1) text = line.dataset.typingOne.replace(':name', names[0]);
      else if (names.length === 2) text = line.dataset.typingTwo.replace(':a', names[0]).replace(':b', names[1]);
      else if (names.length > 2) text = line.dataset.typingMany;
      line.textContent = text;
    }

    function stop(id) {
      clearTimeout(typing[id]);
      delete typing[id];
      render();
    }

    var channel = echo.join('comments.' + entryId)
      .here(function (list) { list.forEach(function (m) { members[m.id] = m.name; }); })
      .joining(function (m) { members[m.id] = m.name; })
      .leaving(function (m) { stop(m.id); delete members[m.id]; })
      .listenForWhisper('typing', function (e) {
        clearTimeout(typing[e.id]);
        typing[e.id] = setTimeout(function () { stop(e.id); }, TYPING_TTL);
        render();
      })
      .listenForWhisper('stopped', function (e) { stop(e.id); })
      .listenForWhisper('posted', function (e) {
        stop(e.id);
        var el = box.closest('[wire\\:id]');
        if (el && window.Livewire) window.Livewire.find(el.getAttribute('wire:id')).$refresh();
      });

    box.addEventListener('input', function (e) {
      if (!e.target.matches('textarea')) return;
      var now = Date.now();
      if (e.target.value.trim() === '') { channel.whisper('stopped', { id: cfg.userId }); lastSent = 0; return; }
      if (now - lastSent < SEND_EVERY) return;
      lastSent = now;
      channel.whisper('typing', { id: cfg.userId });
    });

    // Sent by the Comments component once a comment is saved.
    window.addEventListener('comment-posted', function (e) {
      if (!e.detail || e.detail.entryId !== entryId) return;
      lastSent = 0;
      channel.whisper('posted', { id: cfg.userId });
    });
  }

  // "… is typing" in the open conversation on the Messages page, over its private channel (routes/channels.php).
  // The page lists the members' names by id (data-names); in a group, the latest one typing is shown.
  function setupChat(line) {
    var id = line.getAttribute('data-live-chat');
    var chat = { line: line, hide: null, lastSent: 0 };
    function nameOf(e) {
      try { return JSON.parse(line.dataset.names || '{}')[e && e.id] || ''; } catch (err) { return ''; }
    }
    chat.channel = echo.private('conversation.' + id)
      .listenForWhisper('typing', function (e) {
        var name = nameOf(e);
        if (!name) return;
        line.textContent = line.dataset.typing.replace(':name', name);
        clearTimeout(chat.hide);
        chat.hide = setTimeout(function () { line.textContent = ''; }, TYPING_TTL);
      })
      .listenForWhisper('stopped', function () { clearTimeout(chat.hide); line.textContent = ''; });
    chats[id] = chat;
  }
  function openChat() {
    for (var id in chats) if (chats[id].line.isConnected) return chats[id];
    return null;
  }
  document.addEventListener('input', function (e) {
    if (!e.target.matches || !e.target.matches('[data-chat-input]')) return;
    var chat = openChat();
    if (!chat) return;
    var now = Date.now();
    if (e.target.value.trim() === '') { chat.channel.whisper('stopped', { id: cfg.userId }); chat.lastSent = 0; return; }
    if (now - chat.lastSent < SEND_EVERY) return;
    chat.lastSent = now;
    chat.channel.whisper('typing', { id: cfg.userId });
  });
  window.addEventListener('chat-sent', function () {
    var chat = openChat();
    if (chat) { chat.lastSent = 0; chat.channel.whisper('stopped', { id: cfg.userId }); }
  });

  // Polls (App\Livewire\Poll): a vote anywhere redraws that poll's results on every open page showing it, after a
  // moment (a few votes together are one redraw, and the pages don't all ask at the same instant).
  var polls = {};
  function watchPolls() {
    document.querySelectorAll('[data-poll]').forEach(function (box) {
      var id = box.getAttribute('data-poll');
      if (!id || polls[id]) return;
      var wait = null;
      polls[id] = echo.channel('polls.' + id).listen('.poll.updated', function () {
        clearTimeout(wait);
        wait = setTimeout(function () {
          if (window.Livewire) window.Livewire.dispatch('poll-updated', { entry: id });
        }, 300 + Math.random() * 900);
      });
    });
  }

  function init() {
    soundSwitches();
    watchPolls();
    document.querySelectorAll('[data-live-comments]').forEach(function (box) {
      if (box.dataset.liveReady) return;
      box.dataset.liveReady = '1';
      setup(box);
    });
    // Conversations open and close as the member moves around the Messages page.
    for (var id in chats) {
      if (!chats[id].line.isConnected) { echo.leave('conversation.' + id); delete chats[id]; }
    }
    document.querySelectorAll('[data-live-chat]').forEach(function (line) {
      if (line.dataset.liveReady) return;
      line.dataset.liveReady = '1';
      setupChat(line);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
  // Livewire redraws (the Messages page) add and remove conversations: look again shortly after.
  var again;
  new MutationObserver(function () { clearTimeout(again); again = setTimeout(init, 150); })
    .observe(document.body, { childList: true, subtree: true });
})();
