/* Public gift voucher request builder. Posts to api/request-voucher.php. */
(function () {
  'use strict';
  var form = document.getElementById('vb-form');
  if (!form) return;

  var V = window.AmethystVoucher;
  var canvas = document.getElementById('vb-canvas');
  var totalBox = document.getElementById('vb-total');
  var errorBox = document.getElementById('vb-errors');
  var pickerHost = document.getElementById('vb-picker');
  var customWrap = document.getElementById('vb-custom-wrap');
  var customInput = form.elements.customAmount;
  var submitBtn = document.getElementById('vb-submit');
  var panel = document.getElementById('vb-panel');
  var done = document.getElementById('vb-done');
  var amountPanel = document.getElementById('vb-amount-panel');
  var treatPanel = document.getElementById('vb-treat-panel');

  var treatments = []; // { id, cat, group, name, price|null }
  var forDate = document.getElementById('vb-fordate');
  var dateWrap = document.getElementById('vb-date-wrap');
  var dateInput = document.getElementById('vb-date');
  var validNote = document.getElementById('vb-valid-note');
  function ymdOf(d) { var p = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
  var todayYmd = ymdOf(new Date());
  var maxYmd = (function () { var d = new Date(); d.setFullYear(d.getFullYear() + 1); return ymdOf(d); })();
  dateInput.min = todayYmd; dateInput.max = maxYmd;
  forDate.addEventListener('change', function () {
    if (forDate.checked && !dateInput.value) {
      var n = new Date();
      if (n.getMonth() === 11 && n.getDate() <= 24) dateInput.value = n.getFullYear() + '-12-25';
    }
    if (forDate.checked) setTimeout(function () { dateInput.focus(); }, 0);
  });

  /* ---------- Read the treatments straight from the price list so the two never drift apart ---------- */
  function parsePrices() {
    var n = 0, out = [];
    document.querySelectorAll('#prices .price-category').forEach(function (cat) {
      var catName = cat.querySelector('summary').childNodes[0].textContent.trim();
      cat.querySelectorAll('.price-group').forEach(function (g) {
        var groupName = g.querySelector('h4').textContent.split(':')[0].trim();
        g.querySelectorAll('li').forEach(function (li) {
          var nameEl = li.querySelector('div').cloneNode(true); var dur = nameEl.querySelector('small'); if (dur) dur.remove(); var base = nameEl.textContent.replace(/\s+/g, ' ').trim();
          var priceText = li.querySelector('strong').textContent.trim();
          var parts = priceText.split('/').map(function (s) { return s.trim(); });
          parts.forEach(function (p, i) {
            var num = parseFloat(p.replace(/[^0-9.]/g, ''));
            var suffix = parts.length === 2 ? (i === 0 ? ' (express)' : ' (full treatment)') : '';
            out.push({ id: 't' + (n++), cat: catName, group: groupName, name: base + suffix, price: isNaN(num) ? null : num });
          });
        });
      });
    });
    return out;
  }

  function buildPicker() {
    treatments = parsePrices();
    var html = '';
    var cats = [];
    treatments.forEach(function (t) { if (cats.indexOf(t.cat) < 0) cats.push(t.cat); });
    cats.forEach(function (cat) {
      html += '<details class="vb-cat"><summary>' + esc(cat) + '<span class="plus" aria-hidden="true">+</span></summary><div class="vb-cat-body">';
      var lastGroup = '';
      treatments.filter(function (t) { return t.cat === cat; }).forEach(function (t) {
        if (t.group !== lastGroup) { html += '<h5>' + esc(t.group) + '</h5>'; lastGroup = t.group; }
        html += '<label class="vb-check"><input type="checkbox" name="tr" value="' + t.id + '"><span class="vb-check-box" aria-hidden="true"></span><span class="vb-check-name">' + esc(t.name) + '</span><span class="vb-check-price">' + (t.price === null ? 'Price on request' : V.money(t.price)) + '</span></label>';
      });
      html += '</div></details>';
    });
    pickerHost.innerHTML = html;
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  /* ---------- Current form state ---------- */
  function radio(name) {
    var el = form.querySelector('input[name="' + name + '"]:checked');
    return el ? el.value : '';
  }

  function state() {
    var type = radio('type') || 'amount';
    var amt = radio('amount');
    var amount = null, custom = false;
    if (type === 'amount') {
      if (amt === 'custom') { custom = true; amount = parseFloat(customInput.value); } else { amount = parseFloat(amt); }
      if (!(amount > 0)) amount = null;
    }
    var chosen = [];
    form.querySelectorAll('input[name="tr"]:checked').forEach(function (cb) {
      chosen.push(treatments.filter(function (t) { return t.id === cb.value; })[0]);
    });
    var extra = form.elements.extra.value.trim();
    var total = 0, poa = false;
    if (type === 'amount') { total = amount || 0; poa = custom; }
    else {
      chosen.forEach(function (t) { if (t.price === null) poa = true; else total += t.price; });
      if (extra) poa = true;
    }
    return {
      type: type, amount: amount, custom: custom, chosen: chosen, extra: extra, total: total, poa: poa,
      delivery: radio('delivery') || 'digital', style: radio('style') || 'cream',
      to: form.elements.to.value.trim(), from: form.elements.from.value.trim(), message: form.elements.message.value.trim(),
      giftDate: forDate.checked ? dateInput.value : ''
    };
  }

  /* ---------- Preview and estimate ---------- */
  var drawTimer = null;
  function scheduleDraw() {
    clearTimeout(drawTimer);
    drawTimer = setTimeout(drawNow, 90);
  }
  function drawNow() {
    var s = state();
    V.draw(canvas, {
      type: s.type, amount: s.amount || 0, lines: s.chosen.map(function (t) { return t.name; }), extra: s.extra,
      to: s.to, from: s.from, message: s.message, style: s.style,
      validFrom: s.giftDate, expiry: s.giftDate ? V.sixMonths(s.giftDate) : ''
    }, { preview: true });
  }

  function renderTotal() {
    var s = state(), h = '';
    if (s.type === 'amount') {
      h += '<div class="vb-total-row"><span>Voucher value</span><strong>' + (s.amount ? V.money(s.amount) : 'Choose an amount') + '</strong></div>';
    } else {
      s.chosen.forEach(function (t) {
        h += '<div class="vb-total-line"><span>' + esc(t.name) + '</span><span>' + (t.price === null ? 'Price on request' : V.money(t.price)) + '</span></div>';
      });
      if (s.extra) h += '<div class="vb-total-line"><span>' + esc(s.extra) + '</span><span>Price on request</span></div>';
      if (!s.chosen.length && !s.extra) h += '<p class="vb-total-empty">Choose treatments to see an estimate.</p>';
      else h += '<div class="vb-total-row"><span>Estimated total</span><strong>' + V.money(s.total) + (s.poa ? '+' : '') + '</strong></div>';
    }
    h += '<div class="vb-total-line"><span>Valid</span><span>' + esc(validText(s)) + '</span></div>';
    if (s.poa) h += '<p class="vb-total-note">Final price confirmed by the salon.</p>';
    totalBox.innerHTML = h;
  }

  function validText(s) {
    if (!s.giftDate) return '6 months from the day we issue it';
    return V.longDate(s.giftDate) + ' to ' + V.longDate(V.sixMonths(s.giftDate));
  }
  function sync() {
    var s = state();
    dateWrap.hidden = !forDate.checked;
    validNote.textContent = !forDate.checked ? 'Valid for 6 months from the day we issue it.'
      : (s.giftDate ? 'Valid from ' + V.longDate(s.giftDate) + ' until ' + V.longDate(V.sixMonths(s.giftDate)) + '. It can’t be used before the special day.' : 'Choose the day. The voucher will be valid for 6 months from then, and can’t be used before it.');
    amountPanel.hidden = s.type !== 'amount';
    treatPanel.hidden = s.type !== 'treatments';
    customWrap.hidden = radio('amount') !== 'custom';
    renderTotal();
    scheduleDraw();
  }

  /* ---------- Validation and submit ---------- */
  function showErrors(list, firstField) {
    errorBox.hidden = !list.length;
    errorBox.innerHTML = list.length ? '<strong>Please check:</strong><ul>' + list.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>' : '';
    form.querySelectorAll('[aria-invalid]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
    if (firstField) {
      firstField.forEach(function (name) { var el = form.elements[name]; if (el && el.setAttribute) el.setAttribute('aria-invalid', 'true'); });
    }
    if (list.length) { errorBox.focus(); errorBox.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }
  }

  function validate(s) {
    var errs = [], bad = [];
    if (s.type === 'amount') {
      if (!s.amount) { errs.push('Choose an amount.'); }
      else if (s.custom && (s.amount < 10 || s.amount > 500)) { errs.push('A custom amount needs to be between £10 and £500.'); bad.push('customAmount'); }
    } else if (!s.chosen.length && !s.extra) {
      errs.push('Choose at least one treatment, or tell us what you have in mind.');
    }
    if (forDate.checked && (!s.giftDate || s.giftDate < todayYmd || s.giftDate > maxYmd)) { errs.push('Choose the special day, between today and a year from now.'); bad.push('giftDate'); }
    if (!s.to) { errs.push('Who is the voucher for?'); bad.push('to'); }
    if (!s.from) { errs.push('Who is it from?'); bad.push('from'); }
    if (!form.elements.name.value.trim()) { errs.push('Please add your name.'); bad.push('name'); }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.elements.email.value.trim())) { errs.push('Please add a valid email address.'); bad.push('email'); }
    var ph = form.elements.phone.value.trim();
    if (ph && !/^[0-9+()\s-]{7,25}$/.test(ph)) { errs.push('That phone number does not look right. Add the country code if it is not a UK number, or leave it blank.'); bad.push('phone'); }
    return { errs: errs, bad: bad };
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var s = state(), v = validate(s);
    showErrors(v.errs, v.bad);
    if (v.errs.length) return;

    var fd = new FormData();
    fd.append('type', s.type);
    fd.append('amount', s.amount || '');
    fd.append('treatments', JSON.stringify(s.chosen.map(function (t) { return { name: t.name, price: t.price }; })));
    fd.append('extra', s.extra);
    fd.append('delivery', s.delivery);
    fd.append('style', s.style);
    fd.append('to', s.to);
    fd.append('from', s.from);
    fd.append('message', s.message);
    fd.append('giftDate', s.giftDate);
    fd.append('note', form.elements.note.value.trim());
    fd.append('name', form.elements.name.value.trim());
    fd.append('email', form.elements.email.value.trim());
    fd.append('phone', form.elements.phone.value.trim());
    fd.append('payment', radio('payment') || 'bank');
    fd.append('company_url', form.elements.company_url.value);

    submitBtn.disabled = true;
    submitBtn.setAttribute('aria-busy', 'true');
    var label = submitBtn.querySelector('span');
    var original = label.textContent;
    label.textContent = 'Sending…';

    fetch(new URL('api/request-voucher.php', window.location.href), { method: 'POST', body: fd })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (j) {
        if (j && j.ok) { success(j.ref, form.elements.name.value.trim()); return; }
        showErrors([(j && j.error) || 'Sorry, that did not go through. Please call 01427 617211 and we will arrange your voucher.'], j && j.field ? [j.field] : []);
      })
      .catch(function () {
        showErrors(['Sorry, we could not send that just now. Please call 01427 617211 and we will arrange your voucher.'], []);
      })
      .then(function () {
        submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); label.textContent = original;
      });
  });

  function success(ref, name) {
    var first = name.split(/\s+/)[0];
    done.innerHTML = '<h4>Thank you, ' + esc(first) + '.</h4>' +
      '<p>Your request is with us (reference <strong>' + esc(ref) + '</strong>). We’ll confirm the price, send you bank transfer or PayPal details, and issue your activated voucher once payment has arrived.</p>' +
      '<p>If anything changes, or you’d like to talk it through, call us on <a href="tel:01427617211">01427 617211</a>.</p>';
    done.hidden = false;
    panel.hidden = true;
    done.setAttribute('tabindex', '-1');
    done.focus();
    done.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }

  /* ---------- Wire up ---------- */
  buildPicker();
  form.addEventListener('input', function (e) { if (e.target.removeAttribute) e.target.removeAttribute('aria-invalid'); });
  form.addEventListener('input', sync);
  form.addEventListener('change', sync);
  sync();
  V.ready().then(drawNow);
})();
