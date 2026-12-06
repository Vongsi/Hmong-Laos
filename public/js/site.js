// Theme switch: remembers the visitor's choice, otherwise follows the phone or computer setting.
(function () {
  var root = document.documentElement;
  function stored() { try { return localStorage.getItem('hl-theme'); } catch (e) { return null; } }
  function setTheme(t) {
    root.setAttribute('data-theme', t);
    try { localStorage.setItem('hl-theme', t); } catch (e) {}
    var btn = document.getElementById('theme-btn');
    if (btn) btn.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
  }
  var initial = stored() || (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  setTheme(initial);

  document.addEventListener('click', function (e) {
    if (e.target.closest('#theme-btn')) {
      setTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
    }
  });

  // Share: "Copy link" buttons.
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var url = btn.getAttribute('data-copy');
    var label = btn.textContent;
    function done() { btn.textContent = btn.getAttribute('data-done'); setTimeout(function () { btn.textContent = label; }, 2000); }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(url).then(done, function () { window.prompt('', url); });
    else window.prompt('', url);
  });

  // Invite friends (My account): "Share" opens the phone's own share menu (WhatsApp, Messenger, LINE, SMS…), where
  // the browser has one; elsewhere the button stays hidden and the other buttons do.
  if (navigator.share) {
    document.querySelectorAll('[data-native-share]').forEach(function (btn) { btn.hidden = false; });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-native-share]');
    if (!btn || !navigator.share) return;
    navigator.share({ text: btn.getAttribute('data-text'), url: btn.getAttribute('data-url') }).catch(function () {});
  });

  // Site map: "Open all" / "Close all" for the tree's sections.
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-tree-all]');
    if (!btn) return;
    var open = btn.getAttribute('data-tree-all') === 'open';
    document.querySelectorAll('.site-tree details').forEach(function (d) { d.open = open; });
  });

  // Language dropdown: each option's value is the same page in that language.
  document.addEventListener('change', function (e) {
    if (e.target.id === 'lang-select' && e.target.value) window.location.href = e.target.value;
    if (e.target.matches('[data-filter-select]')) e.target.form.submit();
  });
})();

// Home page pop-up (Globals → Home page pop-up): opens once; closing it, by the ×, the Close button,
// Escape or a click outside, hides this announcement for good on this device. A new one shows again.
(function () {
  var dialog = document.querySelector('dialog[data-popup]');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  var key = 'hl-popup';
  var version = dialog.getAttribute('data-popup');
  function remember() { try { localStorage.setItem(key, version); } catch (e) {} }
  try { if (localStorage.getItem(key) === version) return; } catch (e) {}

  dialog.addEventListener('close', remember);
  // The backdrop belongs to the dialog element itself; its content sits in child elements.
  dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
  dialog.querySelectorAll('[data-popup-seen]').forEach(function (a) { a.addEventListener('click', remember); });
  setTimeout(function () { dialog.showModal(); }, 600);
})();

// Home page weather (partials/weather, in "Today in Laos"): the visitor's province, chosen in the picker and remembered
// on this device (else a signed-in member's own), shows after the main towns, highlighted; one of the main towns'
// provinces is just highlighted. Without this script, the picker stays hidden and only the main towns show.
(function () {
  var box = document.querySelector('[data-weather]');
  if (!box) return;
  var pick = box.querySelector('[data-weather-pick]');
  var key = 'hl-weather-province';
  function show(slug) {
    box.querySelectorAll('[data-place]').forEach(function (row) {
      var on = !!slug && row.getAttribute('data-place') === slug;
      row.classList.toggle('chosen', on);
      if (!row.hasAttribute('data-main')) row.hidden = !on;
    });
    pick.value = slug;
    if (pick.value !== slug) pick.value = '';
  }
  var stored = null;
  try { stored = localStorage.getItem(key); } catch (e) {}
  show(stored !== null ? stored : (box.getAttribute('data-default') || ''));
  box.querySelector('[data-weather-choose]').hidden = false;
  pick.addEventListener('change', function () {
    show(pick.value);
    try { localStorage.setItem(key, pick.value); } catch (e) {}
  });
})();

// "Track on Anousith" also copies the tracking number, ready to paste into the courier's tracking box.
document.addEventListener('click', function (e) {
  var link = e.target.closest('[data-copy-also]');
  if (link && navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(link.getAttribute('data-copy-also')).catch(function () {});
  }
});

// Full-screen photo viewer, a native <dialog> (focus, Escape and screen readers work as usual): the whole
// photo, zoom (tap the photo or +), swipe or arrow keys for the next one. `t` holds the labels (data-t-open,
// -prev, -next, -zoom, -close, -of on the page); onClose gets the photo that was showing.
function photoViewer(t, onClose) {
  var photos = [];
  var current = 0;
  var dialog = document.createElement('dialog');
  dialog.className = 'viewer';
  dialog.setAttribute('aria-label', t.tOpen);
  dialog.innerHTML =
    '<div class="viewer-stage"><img alt=""></div>' +
    '<p class="viewer-count" aria-live="polite"></p>' +
    '<button type="button" class="viewer-btn viewer-close">×</button>' +
    '<button type="button" class="viewer-btn viewer-zoom">+</button>' +
    '<button type="button" class="viewer-btn viewer-prev">‹</button>' +
    '<button type="button" class="viewer-btn viewer-next">›</button>';
  document.body.appendChild(dialog);
  var stage = dialog.querySelector('.viewer-stage');
  var img = stage.querySelector('img');
  var zoomBtn = dialog.querySelector('.viewer-zoom');
  dialog.querySelector('.viewer-close').setAttribute('aria-label', t.tClose);
  zoomBtn.setAttribute('aria-label', t.tZoom);
  dialog.querySelector('.viewer-prev').setAttribute('aria-label', t.tPrev);
  dialog.querySelector('.viewer-next').setAttribute('aria-label', t.tNext);

  function zoom(on, e) {
    dialog.classList.toggle('zoomed', on);
    zoomBtn.textContent = on ? '−' : '+';
    zoomBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    if (on && e) {
      // Zoom in on the spot that was tapped.
      var r = stage.getBoundingClientRect();
      stage.scrollLeft = ((e.clientX - r.left) / r.width) * stage.scrollWidth - r.width / 2;
      stage.scrollTop = ((e.clientY - r.top) / r.height) * stage.scrollHeight - r.height / 2;
    }
  }
  function show(i) {
    current = (i + photos.length) % photos.length;
    zoom(false);
    img.src = photos[current].src;
    img.alt = photos[current].alt || '';
    dialog.querySelector('.viewer-count').textContent = t.tOf.replace(':n', current + 1).replace(':total', photos.length);
  }
  dialog.querySelector('.viewer-close').addEventListener('click', function () { dialog.close(); });
  dialog.querySelector('.viewer-prev').addEventListener('click', function () { show(current - 1); });
  dialog.querySelector('.viewer-next').addEventListener('click', function () { show(current + 1); });
  zoomBtn.addEventListener('click', function () { zoom(!dialog.classList.contains('zoomed')); });
  img.addEventListener('click', function (e) { zoom(!dialog.classList.contains('zoomed'), e); });
  dialog.addEventListener('click', function (e) { if (e.target === dialog || e.target === stage) dialog.close(); });
  dialog.addEventListener('close', function () { zoom(false); if (onClose) onClose(current); });
  dialog.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowLeft') show(current - 1);
    if (e.key === 'ArrowRight') show(current + 1);
  });
  // Zoomed with a mouse: the picture follows the pointer. Touch screens pan by dragging.
  stage.addEventListener('mousemove', function (e) {
    if (!dialog.classList.contains('zoomed')) return;
    var r = stage.getBoundingClientRect();
    stage.scrollLeft = ((e.clientX - r.left) / r.width) * (stage.scrollWidth - r.width);
    stage.scrollTop = ((e.clientY - r.top) / r.height) * (stage.scrollHeight - r.height);
  });
  // Swipe to change photo (not while zoomed: then a swipe moves around the photo).
  var startX = null;
  stage.addEventListener('touchstart', function (e) { startX = dialog.classList.contains('zoomed') ? null : e.touches[0].clientX; }, { passive: true });
  stage.addEventListener('touchend', function (e) {
    if (startX === null) return;
    var dx = e.changedTouches[0].clientX - startX;
    if (Math.abs(dx) > 50) show(current + (dx < 0 ? 1 : -1));
  });

  return {
    /** @param list [{ src, alt }] */
    open: function (list, i) {
      photos = list;
      dialog.classList.toggle('single', photos.length < 2);
      show(i);
      dialog.showModal();
    },
  };
}

// Product photos: thumbnails under the gallery, the full-screen viewer, and jumping to a colour's photo when
// the buyer picks that colour.
(function () {
  var wrap = document.querySelector('[data-gallery]');
  var track = wrap && wrap.querySelector('.gallery');
  var slides = track ? [].slice.call(track.querySelectorAll('.gallery-slide')) : [];
  if (!slides.length) return;
  var t = wrap.dataset;
  var current = 0;
  function counter(i) { return t.tOf.replace(':n', i + 1).replace(':total', slides.length); }

  function goTo(i) {
    current = (i + slides.length) % slides.length;
    track.scrollTo({ left: slides[current].offsetLeft - track.offsetLeft, behavior: 'smooth' });
    markThumb();
  }

  // Thumbnails.
  var thumbs = [];
  if (slides.length > 1) {
    var row = document.createElement('div');
    row.className = 'gallery-thumbs';
    slides.forEach(function (slide, i) {
      var b = document.createElement('button');
      var pic = document.createElement('img');
      b.type = 'button';
      b.setAttribute('aria-label', counter(i));
      pic.alt = '';
      pic.loading = 'lazy';
      pic.src = slide.dataset.thumb;
      b.appendChild(pic);
      b.addEventListener('click', function () { goTo(i); });
      row.appendChild(b);
      thumbs.push(b);
    });
    wrap.appendChild(row);
  }
  function markThumb() {
    thumbs.forEach(function (b, i) { b.setAttribute('aria-current', i === current ? 'true' : 'false'); });
  }
  // Keep the thumbnails in step when the buyer swipes the gallery itself.
  var settle;
  track.addEventListener('scroll', function () {
    clearTimeout(settle);
    settle = setTimeout(function () {
      var i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
      if (i !== current && slides[i]) { current = i; markThumb(); }
    }, 80);
  });
  markThumb();

  // After the viewer closes, the gallery shows the photo that was last enlarged.
  var viewer = photoViewer(t, goTo);
  var list = slides.map(function (slide) { return { src: slide.dataset.full, alt: slide.querySelector('img').alt }; });
  slides.forEach(function (slide, i) {
    slide.setAttribute('aria-label', t.tOpen);
    slide.addEventListener('click', function () { viewer.open(list, i); });
  });

  // Picking a colour shows its photo.
  document.addEventListener('change', function (e) {
    if (!e.target.matches('[data-colour-choice]')) return;
    for (var i = 0; i < slides.length; i++) {
      if (slides[i].dataset.colour === e.target.value) { goTo(i); break; }
    }
  });
})();

// My account menu (header and phone tab bar): one open at a time; a tap elsewhere or Escape closes it.
(function () {
  function open() { return [].slice.call(document.querySelectorAll('details.account-menu[open]')); }
  document.addEventListener('click', function (e) {
    open().forEach(function (menu) { if (!menu.contains(e.target)) menu.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    open().forEach(function (menu) { menu.open = false; menu.querySelector('summary').focus(); });
  });
})();

// Orders on this phone: each order page the customer opens is remembered in this browser only (their own secret
// links), so "Find your order" can list them without an account. Newest first, at most 10.
(function () {
  var KEY = 'dah-orders';
  function read() {
    try { var list = JSON.parse(localStorage.getItem(KEY)); return Array.isArray(list) ? list : []; } catch (e) { return []; }
  }
  var here = document.querySelector('[data-order-remember]');
  if (here) {
    var d = here.dataset;
    var list = read().filter(function (o) { return o && o.number !== d.number; });
    list.unshift({ number: d.number, url: location.pathname + location.search, iso: d.iso, date: d.date, total: d.total });
    try { localStorage.setItem(KEY, JSON.stringify(list.slice(0, 10))); } catch (e) {}
  }
  var box = document.querySelector('[data-device-orders]');
  if (!box) return;
  var orders = read().filter(function (o) { return o && typeof o.url === 'string' && /^\/[^\/]/.test(o.url); });
  if (!orders.length) return;
  // The date in this page's language (it was saved on the order page, maybe in another language).
  var lang = document.documentElement.lang || 'en';
  function day(o) {
    if (!o.iso) return o.date || '';
    var date = new Date(o.iso + 'T12:00:00');
    try {
      return lang === 'hmn' ? date.toLocaleDateString('en-GB') : date.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' });
    } catch (e) { return o.date || o.iso; }
  }
  var ul = box.querySelector('ul');
  orders.forEach(function (o) {
    var li = document.createElement('li');
    var a = document.createElement('a');
    a.className = 'order-line';
    a.href = o.url;
    var b = document.createElement('b');
    b.textContent = o.number;
    var small = document.createElement('small');
    small.className = 'muted';
    small.textContent = [day(o), o.total].filter(Boolean).join(' · ');
    a.appendChild(b);
    a.appendChild(small);
    li.appendChild(a);
    ul.appendChild(li);
  });
  box.hidden = false;
})();

// The customer's receipts in the payment history on their order page (inside [data-receipts]): tap one to see it
// large. Listens on the page, because Livewire redraws the history when they add a receipt.
(function () {
  var viewer;
  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-receipts] .receipt-thumb');
    if (!button) return;
    var wrap = button.closest('[data-receipts]');
    var buttons = [].slice.call(wrap.querySelectorAll('.receipt-thumb'));
    viewer = viewer || photoViewer(wrap.dataset);
    viewer.open(buttons.map(function (one) {
      var img = one.querySelector('img');
      return { src: img.currentSrc || img.src, alt: img.alt };
    }), buttons.indexOf(button));
  });
})();

// Photos in news posts, events and stories (inside [data-photos]): tap or click one to see it large, then move
// through all the page's photos. data-full is an uncropped large version; photos in the text are shown as they are.
(function () {
  var wrap = document.querySelector('[data-photos]');
  if (!wrap) return;
  var imgs = [].slice.call(wrap.querySelectorAll('img[data-full], .prose img, .qa img')).filter(function (img) {
    return !img.closest('a, button') && img.getAttribute('src');
  });
  if (!imgs.length) return;
  var t = wrap.dataset;
  var viewer = photoViewer(t);
  imgs.forEach(function (img, i) {
    img.classList.add('zoomable');
    img.tabIndex = 0;
    img.setAttribute('role', 'button');
    img.setAttribute('aria-label', img.alt ? img.alt + ' · ' + t.tOpen : t.tOpen);
    function open() {
      viewer.open(imgs.map(function (one) { return { src: one.dataset.full || one.currentSrc || one.src, alt: one.alt }; }), i);
    }
    img.addEventListener('click', open);
    img.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
    });
  });
})();

// Private messages (App\Livewire\Messages): the unread badges on My account follow the Messages page and live.js
// (messages-unread); on the page, Enter sends on a computer (Shift+Enter for a new line; phones keep Enter for new
// lines), the box grows with the text, and photos open full screen.
(function () {
  function badges(selector) {
    return function (e) {
      var n = e.detail ? Number(e.detail.count) || 0 : 0;
      document.querySelectorAll(selector).forEach(function (el) {
        el.textContent = n > 99 ? '99+' : String(n);
        el.hidden = !n;
      });
    };
  }
  window.addEventListener('messages-unread', badges('[data-unread-messages]'));
  // The bell's number (App\Support\Bell), from the notifications page, the Messages page and live.js (bell-count).
  window.addEventListener('bell-count', badges('[data-bell-count]'));

  function isBox(el) { return el && el.matches && el.matches('[data-chat-input]'); }
  document.addEventListener('keydown', function (e) {
    if (!isBox(e.target) || e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
    if (!window.matchMedia('(pointer: fine)').matches) return;
    e.preventDefault();
    if (e.target.form) e.target.form.requestSubmit();
  });
  document.addEventListener('input', function (e) {
    if (!isBox(e.target)) return;
    e.target.style.height = 'auto';
    e.target.style.height = Math.min(e.target.scrollHeight, 160) + 'px';
  });
  window.addEventListener('chat-sent', function () {
    document.querySelectorAll('[data-chat-input]').forEach(function (box) { box.style.height = ''; });
  });
  // Editing one's message: its text is in the box (after Livewire's redraw), ready to change.
  window.addEventListener('chat-edit', function () {
    requestAnimationFrame(function () {
      var box = document.querySelector('[data-chat-input]');
      if (!box) return;
      box.focus();
      box.setSelectionRange(box.value.length, box.value.length);
      box.style.height = 'auto';
      box.style.height = Math.min(box.scrollHeight, 160) + 'px';
    });
  });
  // A message's menu (⋯) closes after choosing, or on a tap elsewhere.
  document.addEventListener('click', function (e) {
    document.querySelectorAll('.bubble-menu[open], .chat-menu[open]').forEach(function (menu) {
      if (!menu.contains(e.target) || e.target.closest('.menu button')) menu.removeAttribute('open');
    });
  });

  var viewer;
  document.addEventListener('click', function (e) {
    var button = e.target.closest && e.target.closest('.chat-photo');
    if (!button) return;
    var imgs = [].slice.call(document.querySelectorAll('.chat-messages .chat-photo img'));
    var wrap = button.closest('[data-chat-photos]');
    viewer = viewer || photoViewer(wrap ? wrap.dataset : {});
    viewer.open(imgs.map(function (img) { return { src: img.currentSrc || img.src, alt: '' }; }), imgs.indexOf(button.querySelector('img')));
  });
})();

// Emojis for the message box (the 😊 button, [data-emoji-for]): a small panel of common ones, chosen to show on older
// phones too (nothing newer than 2018), with the ones this device used last first. It sits on the page itself, so
// Livewire's redraws of the chat leave it alone. Phones also have emojis on their own keyboard.
(function () {
  var SETS = {
    smileys: '😀 😃 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 😉 😍 🥰 😘 😋 😛 😜 🤪 🤗 🤭 🤔 🤫 😐 😶 🙄 😏 😴 😌 😢 😭 😤 😠 😡 🥺 😱 😳 🥳 😎 🤩 😮 🤒 🤧 🥶 🥵 😷',
    people: '👍 👎 👏 🙌 🙏 🤝 👋 ✌️ 🤞 👌 🤙 💪 👀 👶 👧 👦 👩 👨 👵 👴 👪 💃 🕺 🙋 🤷 🙆 🙅 🤦',
    hearts: '❤️ 🧡 💛 💚 💙 💜 🖤 💕 💖 💞 💯 ✨ 🔥 ⭐ 🌟 🎉 🎊 🎁 🎂 🎈 🎶 ✅ ❌ ❗ ❓ 💤',
    nature: '🍚 🍜 🍲 🍛 🥗 🍗 🍖 🌶️ 🥭 🍌 🍉 🍊 🍍 🥥 ☕ 🍵 🍺 🌸 🌺 🌻 🌾 🌿 🍀 🌳 🌄 ☀️ 🌧️ 🌙 🐓 🐃 🐖 🐕 🐈 🐟',
    life: '🏠 🏡 🚗 🛵 🚌 ✈️ 📱 📞 📷 💰 🎓 📚 ✏️ ⚽ 🏐 🏆 🥇 🧵 👘 🎵 🎤 🌏 🇱🇦 🎋 🕯️ ⛰️ 🏞️'
  };
  var TABS = [['recent', '🕘'], ['smileys', '😊'], ['people', '👋'], ['hearts', '❤️'], ['nature', '🍜'], ['life', '🏠']];
  var STORE = 'hl-emoji';
  var panel, grid, button;

  function recent() {
    try { return JSON.parse(localStorage.getItem(STORE) || '[]'); } catch (e) { return []; }
  }
  function remember(emoji) {
    var list = recent().filter(function (one) { return one !== emoji; });
    list.unshift(emoji);
    try { localStorage.setItem(STORE, JSON.stringify(list.slice(0, 24))); } catch (e) { /* private window */ }
  }
  function build() {
    panel = document.createElement('div');
    panel.className = 'emoji-panel';
    panel.hidden = true;
    panel.innerHTML = '<div class="emoji-tabs" role="tablist"></div><div class="emoji-grid" role="tabpanel"></div>';
    grid = panel.querySelector('.emoji-grid');
    TABS.forEach(function (tab) {
      var b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('role', 'tab');
      b.dataset.tab = tab[0];
      b.textContent = tab[1];
      panel.querySelector('.emoji-tabs').appendChild(b);
    });
    panel.addEventListener('click', function (e) {
      var tab = e.target.closest('[data-tab]');
      if (tab) { show(tab.dataset.tab); return; }
      var pick = e.target.closest('[data-emoji]');
      if (pick) insert(pick.dataset.emoji);
    });
    document.body.appendChild(panel);
  }
  function show(name) {
    var list = name === 'recent' ? recent() : SETS[name].split(' ');
    panel.querySelectorAll('[data-tab]').forEach(function (tab) {
      // The tab's name in the page's language, from the button (data-t-recent, data-t-smileys…).
      var label = button.dataset['t' + tab.dataset.tab.charAt(0).toUpperCase() + tab.dataset.tab.slice(1)] || '';
      tab.setAttribute('aria-selected', tab.dataset.tab === name ? 'true' : 'false');
      tab.setAttribute('aria-label', label);
      tab.title = label;
    });
    grid.innerHTML = '';
    list.forEach(function (emoji) {
      var b = document.createElement('button');
      b.type = 'button';
      b.dataset.emoji = emoji;
      b.textContent = emoji;
      grid.appendChild(b);
    });
  }
  function place() {
    var r = button.getBoundingClientRect();
    var width = Math.min(336, window.innerWidth - 16);
    panel.style.width = width + 'px';
    panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8)) + 'px';
    var height = panel.offsetHeight;
    panel.style.top = (r.top - height - 8 > 8 ? r.top - height - 8 : r.bottom + 8) + 'px';
  }
  function open(b) {
    if (!panel) build();
    button = b;
    show(recent().length ? 'recent' : 'smileys');
    panel.hidden = false;
    place();
    b.setAttribute('aria-expanded', 'true');
  }
  function close() {
    if (!panel || panel.hidden) return;
    panel.hidden = true;
    if (button) button.setAttribute('aria-expanded', 'false');
  }
  // Into the box where the cursor was, telling Livewire (and the "is typing" line) as typing would.
  function insert(emoji) {
    var box = button && document.querySelector(button.dataset.emojiFor);
    if (!box) return;
    var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end = typeof box.selectionEnd === 'number' ? box.selectionEnd : start;
    box.setRangeText(emoji, start, end, 'end');
    box.dispatchEvent(new Event('input', { bubbles: true }));
    remember(emoji);
    // On a computer the cursor goes back to the box; on phones that would open the keyboard over the emojis.
    if (window.matchMedia('(pointer: fine)').matches) box.focus();
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-emoji-for]');
    if (b) {
      e.preventDefault();
      if (panel && !panel.hidden && button === b) close(); else open(b);
      return;
    }
    if (panel && !panel.hidden && !panel.contains(e.target)) close();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  window.addEventListener('resize', close);
  // Sending closes it.
  window.addEventListener('chat-sent', close);
})();

// Times. The site shows Laos time; members around the world also see event times in their own time, from their
// browser's time zone (or its offset from UTC, when the browser doesn't name the zone). The zone goes to the server in
// the "tz" cookie too, for chats on the Messages page (App\Support\ViewerTime). The words come from <html data-time-*>.
(function () {
  var root = document.documentElement;
  var labels = { laos: root.dataset.timeLaos, yours: root.dataset.timeYours, schedule: root.dataset.timeSchedule, entered: root.dataset.timeEntered };
  var zone = '';
  try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
  if (zone) {
    var sent = (document.cookie.match(/(?:^|; )tz=([^;]*)/) || [])[1];
    if (!sent || decodeURIComponent(sent) !== zone) {
      document.cookie = 'tz=' + encodeURIComponent(zone) + '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
    }
  }
  if (!labels.yours || !window.Intl || !Intl.DateTimeFormat) return;

  var LAOS = 420; // minutes ahead of UTC; Laos has no summer time
  var fmt = function (options) { return new Intl.DateTimeFormat('en-GB', Object.assign({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }, options)); };
  var short = fmt({ weekday: 'short' }), long = fmt({ weekday: 'short', day: 'numeric', month: 'short' }), clock = fmt({});
  // True when the visitor's clock shows something other than Laos time at that moment.
  function elsewhere(d) { return -d.getTimezoneOffset() !== LAOS; }
  function sameDay(a, b) { return a.toDateString() === b.toDateString(); }
  // "Paris, UTC+1"; just "UTC+1" when the browser doesn't name its zone.
  function zoneName(d) {
    var off = -d.getTimezoneOffset(), a = Math.abs(off);
    var utc = 'UTC' + (off ? (off < 0 ? '−' : '+') + Math.floor(a / 60) + (a % 60 ? ':' + String(a % 60).padStart(2, '0') : '') : '');
    var city = zone.indexOf('/') > 0 ? zone.split('/').pop().replace(/_/g, ' ') : '';
    return city ? city + ', ' + utc : utc;
  }
  function words(template, time, d) {
    return template.replace(':time', function () { return time; }).replace(':zone', function () { return zoneName(d); });
  }

  // <time datetime="…" data-time="short|long" [data-end="…"]>: "(Laos time)" after it and a line in their own time.
  function localize() {
    document.querySelectorAll('time[data-time]:not([data-local])').forEach(function (t) {
      t.setAttribute('data-local', '');
      var d = new Date(t.getAttribute('datetime')), end = t.dataset.end ? new Date(t.dataset.end) : null;
      if (isNaN(d) || !elsewhere(d)) return;
      var text = t.dataset.time === 'short' ? short.format(d) : long.format(d);
      if (end && !isNaN(end)) text += ' – ' + (sameDay(d, end) ? clock.format(end) : long.format(end));
      var tag = document.createElement('span');
      tag.className = 'laos-label';
      tag.textContent = ' (' + labels.laos + ')';
      t.after(tag);
      var line = document.createElement('span');
      line.className = 'your-time';
      line.textContent = words(labels.yours, text, d);
      t.parentNode.appendChild(line);
    });
    // An event's schedule is typed in by the team as Laos times.
    document.querySelectorAll('[data-laos-times]:not([data-local])').forEach(function (s) {
      s.setAttribute('data-local', '');
      if (!elsewhere(new Date())) return;
      var note = document.createElement('p');
      note.className = 'muted small laos-note';
      note.textContent = labels.schedule;
      s.before(note);
    });
  }

  // Share an event: the start and end are typed in Laos time; under each, what that is in their own time.
  function hint(input) {
    var out = input.parentNode.querySelector('.time-hint');
    var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(input.value || '');
    if (!out) return;
    var d = m ? new Date(Date.UTC(+m[1], m[2] - 1, +m[3], m[4] - 7, +m[5])) : null;
    var text = d && elsewhere(d) ? words(labels.entered, long.format(d), d) : '';
    // Only when it changes: writing it is a change the watcher below would see.
    if (out.textContent !== text) out.textContent = text;
  }
  ['input', 'change'].forEach(function (type) {
    document.addEventListener(type, function (e) { if (e.target.matches && e.target.matches('[data-laos-input]')) hint(e.target); });
  });

  function all() { localize(); document.querySelectorAll('[data-laos-input]').forEach(hint); }
  all();
  // Livewire draws new times later (more events, the Share form).
  var again;
  new MutationObserver(function () { clearTimeout(again); again = setTimeout(all, 120); }).observe(document.body, { childList: true, subtree: true });
})();

// Videos on posts, events and interviews (partials/video): YouTube's player is heavy, so the page shows the video's
// picture, and a tap puts the player in its place, playing (privacy mode: youtube-nocookie.com). Without this script
// the picture is a link to the video on YouTube.
document.addEventListener('click', function (e) {
  var poster = e.target.closest && e.target.closest('[data-video]');
  if (!poster) return;
  e.preventDefault();
  var frame = document.createElement('iframe');
  frame.className = 'video-frame';
  frame.src = poster.getAttribute('data-video');
  frame.title = poster.getAttribute('data-video-title') || '';
  frame.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
  frame.allowFullscreen = true;
  // YouTube's player needs to know which site it's on.
  frame.referrerPolicy = 'strict-origin-when-cross-origin';
  poster.replaceWith(frame);
  frame.focus();
});

// The loading bar (.page-progress, site.css): the page turns it on while it loads (layout.antlers.html, is-loading)
// and it finishes here once everything has loaded. Tapping a link or sending a form that opens another page in this
// tab starts it again (is-leaving) and tells the next page to carry on from there (hl-nav). Not for links opening
// elsewhere, other apps (mailto:, tel:…), places on the same page, files (a calendar file stays on this page), or
// anything a script took over (Livewire's buttons, the share menu…). A download leaves the page where it is, so the
// bar gives up after 15 seconds.
(function () {
  var html = document.documentElement, bar = document.querySelector('.page-progress'), giveUp = null;
  if (!bar) return;
  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  function clear() { bar.style.transition = bar.style.transform = bar.style.opacity = ''; }

  // From where it is to the end, then fades; if it never showed (a quick page), nothing to see.
  function finish() {
    var now = getComputedStyle(bar);
    var shown = parseFloat(now.opacity) > 0;
    bar.style.transform = now.transform === 'none' ? 'scaleX(0)' : now.transform;
    bar.style.opacity = now.opacity;
    html.classList.remove('is-loading', 'from-nav', 'is-leaving');
    if (!shown || still) { clear(); return; }
    void bar.offsetWidth;
    bar.style.transition = 'transform .2s ease-out, opacity .3s ease .2s';
    bar.style.transform = 'scaleX(1)';
    bar.style.opacity = '0';
    setTimeout(clear, 600);
  }

  function leave() {
    clear();
    html.classList.remove('is-loading', 'from-nav');
    html.classList.add('is-leaving');
    try { sessionStorage.setItem('hl-nav', String(Date.now())); } catch (e) {}
    clearTimeout(giveUp);
    giveUp = setTimeout(stay, 15000);
  }

  function stay() {
    clearTimeout(giveUp);
    try { sessionStorage.removeItem('hl-nav'); } catch (e) {}
    if (html.classList.contains('is-leaving')) finish();
  }

  if (document.readyState === 'complete') finish();
  else window.addEventListener('load', finish);
  // A photo that's slow to come doesn't keep it going: the page is there.
  setTimeout(function () { if (html.classList.contains('is-loading')) finish(); }, 10000);

  // Back or forward to a page the browser kept: it's there already.
  window.addEventListener('pageshow', function (e) { if (e.persisted) { html.classList.remove('is-loading', 'from-nav'); stay(); clear(); } });

  function opensPage(a) {
    if (a.hasAttribute('download') || a.hasAttribute('data-no-progress')) return false;
    var target = a.getAttribute('target');
    if (target && target !== '_self') return false;
    var url;
    try { url = new URL(a.href, location.href); } catch (e) { return false; }
    if (!/^https?:$/.test(url.protocol)) return false;
    if (url.hash && url.pathname === location.pathname && url.search === location.search) return false;
    return !/\.(ics|pdf|zip|csv|txt|jpe?g|png|gif|webp|svg|mp3|m4a|mp4|webm)$/i.test(url.pathname);
  }

  // Checked once every script has had its say about the click or the form (a script that handles it cancels it).
  document.addEventListener('click', function (e) {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || !opensPage(a)) return;
    setTimeout(function () { if (!e.defaultPrevented) leave(); }, 0);
  });
  document.addEventListener('submit', function (e) {
    var form = e.target, target = form.getAttribute('target');
    if (target && target !== '_self') return;
    setTimeout(function () { if (!e.defaultPrevented) leave(); }, 0);
  });
})();
