/* Our work: loads Roz's uploaded photos and shows them in a grid with a full-size viewer. */
(function () {
  'use strict';
  var grid = document.getElementById('work-grid');
  var status = document.getElementById('work-status');
  var viewer = document.getElementById('work-viewer');
  if (!grid || !viewer) return;
  var img = document.getElementById('wv-img');
  var cap = document.getElementById('wv-caption');
  var col = document.getElementById('wv-colour');
  var count = document.getElementById('wv-count');
  var photos = [];
  var current = 0;
  var opener = null;

  function src(p, thumb) { return 'gallery-photos/' + p.id + (thumb ? '-t' : '') + '.jpg'; }
  function alt(p) {
    var a = p.caption || 'Recent work at Amethyst';
    return p.colour ? a + ', in ' + p.colour : a;
  }

  function render() {
    grid.textContent = '';
    if (!photos.length) {
      status.textContent = 'New photos coming soon. In the meantime, have a look on Instagram.';
      status.hidden = false;
      return;
    }
    status.hidden = true;
    photos.forEach(function (p, i) {
      var li = document.createElement('li');
      li.className = 'work-item';
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'work-open';
      b.setAttribute('aria-label', 'View larger: ' + alt(p));
      var t = document.createElement('img');
      t.src = src(p, true);
      t.alt = '';
      t.width = 640;
      t.height = 640;
      t.loading = i < 6 ? 'eager' : 'lazy';
      t.decoding = 'async';
      b.appendChild(t);
      b.addEventListener('click', function () { open(i, b); });
      li.appendChild(b);
      if (p.caption || p.colour) {
        var c = document.createElement('p');
        c.className = 'work-caption';
        if (p.caption) c.appendChild(document.createTextNode(p.caption));
        if (p.colour) {
          var tag = document.createElement('span');
          tag.className = 'work-colour';
          tag.textContent = p.colour;
          c.appendChild(tag);
        }
        li.appendChild(c);
      }
      grid.appendChild(li);
    });
  }

  function show(i) {
    current = (i + photos.length) % photos.length;
    var p = photos[current];
    img.src = src(p, false);
    img.alt = alt(p);
    if (p.w && p.h) { img.width = p.w; img.height = p.h; }
    cap.textContent = p.caption || '';
    col.textContent = p.colour || '';
    col.hidden = !p.colour;
    count.textContent = (current + 1) + ' of ' + photos.length;
    var single = photos.length < 2;
    document.getElementById('wv-prev').hidden = single;
    document.getElementById('wv-next').hidden = single;
    [current + 1, current - 1].forEach(function (j) { // fetch the neighbours so swiping feels instant
      var n = photos[(j + photos.length) % photos.length];
      if (n) { var pre = new Image(); pre.src = src(n, false); }
    });
  }

  function open(i, from) {
    opener = from;
    show(i);
    if (typeof viewer.showModal === 'function') viewer.showModal();
    else viewer.setAttribute('open', '');
    document.getElementById('wv-close').focus();
  }
  function close() {
    if (typeof viewer.close === 'function') viewer.close();
    else viewer.removeAttribute('open');
  }
  viewer.addEventListener('close', function () { if (opener) opener.focus(); });

  document.getElementById('wv-prev').addEventListener('click', function () { show(current - 1); });
  document.getElementById('wv-next').addEventListener('click', function () { show(current + 1); });
  document.getElementById('wv-close').addEventListener('click', close);
  viewer.addEventListener('click', function (e) { if (e.target === viewer) close(); });
  viewer.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowLeft') { show(current - 1); e.preventDefault(); }
    if (e.key === 'ArrowRight') { show(current + 1); e.preventDefault(); }
  });

  // Swipe left or right on a phone.
  var startX = null, startY = 0;
  viewer.addEventListener('touchstart', function (e) {
    if (e.touches.length !== 1) { startX = null; return; }
    startX = e.touches[0].clientX; startY = e.touches[0].clientY;
  }, { passive: true });
  viewer.addEventListener('touchend', function (e) {
    if (startX === null || photos.length < 2) return;
    var dx = e.changedTouches[0].clientX - startX;
    var dy = e.changedTouches[0].clientY - startY;
    startX = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) show(current + (dx < 0 ? 1 : -1));
  }, { passive: true });

  fetch('api/gallery.php', { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      photos = (d && Array.isArray(d.photos)) ? d.photos.filter(function (p) { return /^[a-f0-9]{16}$/.test(p.id); }) : [];
      render();
    })
    .catch(function () {
      status.textContent = 'The photos would not load just now. Try again in a minute, or see us on Instagram.';
    });
})();
