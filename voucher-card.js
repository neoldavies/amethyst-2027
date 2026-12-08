/* Amethyst gift voucher artwork. One renderer, used for the public preview and the staff PNG (1080 x 1560). */
(function (root) {
  'use strict';
  var W = 1080, H = 1560;
  var SERIF = '"Playfair Display", Georgia, serif';
  var SANS = '"DM Sans", system-ui, sans-serif';

  var PALETTES = {
    cream: { label: 'Classic Cream', bg: '#faf7f2', ink: '#50375e', soft: '#b09eb8', box: '#ffffff' },
    plum: { label: 'Midnight Plum', bg: '#261c30', ink: '#f4ecf7', soft: '#d2aee5', box: '#33263f' },
    lilac: { label: 'Soft Lilac', bg: '#e3d8e9', ink: '#3f2a4d', soft: '#a58fb3', box: '#f3edf6' }
  };

  var TERMS_SHORT = 'Valid for 6 months from issue, or from the special day shown and not before it. Single use only, so please treat your voucher and code like cash, as lost, deleted, or shared vouchers cannot be replaced or reissued. Non-refundable and cannot be exchanged for cash. Call 01427 617211 to book. Eye treatments require a patch test. Please give at least 24 hours’ notice to reschedule. Full terms at amethystnails.co.uk.';

  function font(ctx, weight, size, family, style) {
    ctx.font = (style ? style + ' ' : '') + weight + ' ' + size + 'px ' + family;
  }

  // Letter-spaced text drawn character by character (canvas letterSpacing is not in every browser).
  function spaced(ctx, text, x, y, spacing, align) {
    var chars = Array.from(text);
    var widths = chars.map(function (c) { return ctx.measureText(c).width; });
    var total = widths.reduce(function (a, b) { return a + b; }, 0) + spacing * Math.max(0, chars.length - 1);
    var cx = align === 'center' ? x - total / 2 : align === 'right' ? x - total : x;
    ctx.textAlign = 'left';
    chars.forEach(function (c, i) { ctx.fillText(c, cx, y); cx += widths[i] + spacing; });
    return total;
  }

  function wrap(ctx, text, max) {
    var out = [];
    String(text).split('\n').forEach(function (para) {
      var words = para.split(/\s+/).filter(Boolean), line = '';
      words.forEach(function (w) {
        var t = line ? line + ' ' + w : w;
        if (!line || ctx.measureText(t).width <= max) { line = t; } else { out.push(line); line = w; }
      });
      if (line || !words.length) out.push(line);
    });
    return out;
  }

  function fit(ctx, text, max) {
    if (ctx.measureText(text).width <= max) return text;
    var t = text;
    while (t.length > 1 && ctx.measureText(t + '…').width > max) t = t.slice(0, -1);
    return t.trim() + '…';
  }

  function rrect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function longDate(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
    if (!m) return '';
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })
      .format(new Date(+m[1], +m[2] - 1, +m[3]));
  }

  function money(n) {
    n = Number(n) || 0;
    return '£' + (Math.round(n) === n ? String(n) : n.toFixed(2));
  }

  /** Wait for the site fonts so the canvas never falls back to a default face. */
  function ready() {
    if (!document.fonts || !document.fonts.load) return Promise.resolve();
    var sample = '£amethyst AMY-0123456789 ’ łąęșțėū';
    var loads = Promise.all([
      document.fonts.load('400 40px "DM Sans"', sample),
      document.fonts.load('500 40px "DM Sans"', sample),
      document.fonts.load('600 40px "DM Sans"', sample),
      document.fonts.load('700 40px "DM Sans"', sample),
      document.fonts.load('400 40px "Playfair Display"', sample),
      document.fonts.load('italic 400 40px "Playfair Display"', sample)
    ]).catch(function () {});
    // Never hold the page up for more than a couple of seconds on a slow connection.
    return Promise.race([loads, new Promise(function (r) { setTimeout(r, 2500); })]);
  }

  /**
   * d: { type:'amount'|'treatments', amount, lines:[names], extra, to, from, message, style, code, expiry:'YYYY-MM-DD' }
   * o: { preview:true } draws the public PREVIEW stamp and no code.
   */
  function draw(cv, d, o) {
    o = o || {};
    cv.width = W; cv.height = H;
    var ctx = cv.getContext('2d');
    var p = PALETTES[d.style] || PALETTES.cream;
    ctx.textBaseline = 'alphabetic';

    ctx.fillStyle = p.bg; ctx.fillRect(0, 0, W, H);
    ctx.strokeStyle = p.soft; ctx.lineWidth = 3; ctx.strokeRect(34, 34, W - 68, H - 68);
    ctx.strokeStyle = p.ink; ctx.lineWidth = 2; ctx.strokeRect(52, 52, W - 104, H - 104);
    ctx.fillStyle = p.ink;

    // Gem, the same faceted path as the site footer (24 x 24 grid).
    ctx.save();
    ctx.translate(W / 2 - 36, 92);
    ctx.scale(3, 3);
    ctx.strokeStyle = p.ink; ctx.lineWidth = 1.3; ctx.lineJoin = 'round'; ctx.lineCap = 'round';
    ctx.stroke(new Path2D('m3 8 4-5h10l4 5-9 13L3 8Z'));
    ctx.stroke(new Path2D('M3 8h18M7 3l5 18 5-18M7 8l5-5 5 5'));
    ctx.restore();

    // Wordmark
    ctx.fillStyle = p.ink; ctx.textAlign = 'center';
    font(ctx, 400, 104, SERIF); ctx.fillText('amethyst', W / 2, 262);
    font(ctx, 500, 23, SANS); spaced(ctx, 'NAILS & BEAUTY · EST. 1995', W / 2, 308, 7, 'center');

    // Heading
    font(ctx, 400, 58, SERIF, 'italic'); ctx.textAlign = 'center'; ctx.fillText('A gift for you.', W / 2, 388);
    font(ctx, 500, 22, SANS); ctx.fillStyle = p.soft; spaced(ctx, 'GIFT VOUCHER', W / 2, 426, 9, 'center');

    // ----- Bottom block, laid out from the foot upwards so the middle can flex -----
    var termsFont = 21, termsLines;
    font(ctx, 400, termsFont, SANS);
    termsLines = wrap(ctx, TERMS_SHORT, 880);
    if (termsLines.length > 6) { termsFont = 20; font(ctx, 400, termsFont, SANS); termsLines = wrap(ctx, TERMS_SHORT, 884); }
    var tLh = 28, termsBottom = 1492, termsTop = termsBottom - termsLines.length * tLh + 20;
    var addrBase = termsTop - 40;
    var phoneBase = addrBase - 38;
    var expBase = phoneBase - 52;
    var codeBottom = expBase - 50, codeTop = codeBottom - 112;

    var msg = (d.message || '').trim(), msgLines = [], msgLh = 42;
    if (msg) {
      font(ctx, 400, 31, SERIF, 'italic');
      msgLines = wrap(ctx, msg, 820).slice(0, 3);
    }
    var msgH = msgLines.length * msgLh;
    var msgTop = codeTop - 36 - msgH;
    var signBottom = msgLines.length ? msgTop - 26 : codeTop - 40;
    var signTop = signBottom - 118;
    var valueTop = 462, valueBottom = signTop - 24;

    // ----- Value -----
    ctx.fillStyle = p.ink; ctx.textAlign = 'center';
    var availH = valueBottom - valueTop;
    if (d.type === 'amount') {
      var big = Math.min(200, availH - 90);
      font(ctx, 400, big, SERIF);
      var cy = valueTop + (availH - (big + 70)) / 2;
      ctx.fillText(money(d.amount), W / 2, cy + big * 0.86);
      font(ctx, 400, 40, SERIF, 'italic');
      ctx.fillText('Towards your choice of treatment.', W / 2, cy + big * 0.86 + 66);
    } else {
      var items = (d.lines || []).filter(Boolean).slice(0, 12);
      if (d.extra) items.push(d.extra);
      var size = 46, lh, blocks, total;
      for (; size >= 22; size -= 2) {
        font(ctx, 400, size, SERIF);
        lh = Math.round(size * 1.32);
        blocks = items.map(function (t) { return wrap(ctx, t, 800); });
        total = blocks.reduce(function (a, b) { return a + b.length * lh + 10; }, 0) - 10;
        if (total <= availH - 40) break;
      }
      font(ctx, 500, 21, SANS); ctx.fillStyle = p.soft;
      spaced(ctx, 'A GIFT OF', W / 2, valueTop + 14, 8, 'center');
      ctx.fillStyle = p.ink; font(ctx, 400, size, SERIF);
      var y = valueTop + 40 + (availH - 40 - total) / 2 + size * 0.9;
      blocks.forEach(function (lines) {
        lines.forEach(function (l) { ctx.textAlign = 'center'; ctx.fillText(l, W / 2, y); y += lh; });
        y += 10;
      });
    }

    // ----- To / From -----
    [['TO', d.to], ['FROM', d.from]].forEach(function (row, i) {
      var by = signTop + 46 + i * 62;
      ctx.fillStyle = p.soft; font(ctx, 500, 21, SANS); spaced(ctx, row[0], 150, by, 6, 'left');
      ctx.strokeStyle = p.soft; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.moveTo(290, by + 12); ctx.lineTo(930, by + 12); ctx.stroke();
      ctx.fillStyle = p.ink; font(ctx, 400, 38, SERIF, 'italic'); ctx.textAlign = 'left';
      ctx.fillText(fit(ctx, row[1] || '', 630), 296, by + 2);
    });

    // ----- Message -----
    if (msgLines.length) {
      ctx.fillStyle = p.ink; font(ctx, 400, 31, SERIF, 'italic'); ctx.textAlign = 'center';
      msgLines.forEach(function (l, i) { ctx.fillText(l, W / 2, msgTop + 30 + i * msgLh); });
    }

    // ----- Code box -----
    rrect(ctx, (W - 720) / 2, codeTop, 720, 112, 14);
    ctx.fillStyle = p.box; ctx.fill();
    ctx.strokeStyle = p.ink; ctx.lineWidth = 3; ctx.stroke();
    ctx.fillStyle = p.soft; font(ctx, 500, 19, SANS);
    spaced(ctx, 'SINGLE-USE CODE', W / 2, codeTop + 33, 7, 'center');
    ctx.fillStyle = p.ink;
    if (o.preview || !d.code) {
      font(ctx, 400, 40, SERIF, 'italic'); ctx.textAlign = 'center';
      ctx.fillText('Issued once paid', W / 2, codeTop + 88);
    } else {
      font(ctx, 700, 66, SANS);
      spaced(ctx, d.code, W / 2, codeTop + 92, 9, 'center');
    }

    // ----- Expiry and contact -----
    ctx.fillStyle = p.ink; ctx.textAlign = 'center';
    font(ctx, 500, 30, SANS);
    var expText = 'Valid for 6 months from issue';
    if (d.validFrom && d.expiry) expText = 'Valid ' + longDate(d.validFrom) + ' to ' + longDate(d.expiry);
    else if (d.expiry && !o.preview) expText = 'Valid until ' + longDate(d.expiry);
    ctx.fillText(expText, W / 2, expBase);
    font(ctx, 500, 30, SANS); ctx.fillText('Book your visit: 01427 617211', W / 2, phoneBase);
    font(ctx, 400, 25, SANS); ctx.fillText('98 Trinity Street, Gainsborough, DN21 1HS  ·  amethystnails.co.uk', W / 2, addrBase);

    // ----- Terms -----
    font(ctx, 400, termsFont, SANS); ctx.fillStyle = p.ink; ctx.globalAlpha = 0.9; ctx.textAlign = 'center';
    termsLines.forEach(function (l, i) { ctx.fillText(l, W / 2, termsTop + i * tLh); });
    ctx.globalAlpha = 1;

    // ----- Public preview stamp -----
    if (o.preview) {
      ctx.save();
      ctx.translate(W / 2, 1392); ctx.rotate(-0.12);
      var label = 'PREVIEW \u00B7 ACTIVATED ON PAYMENT';
      font(ctx, 700, 33, SANS);
      var tw = 0; Array.from(label).forEach(function (c) { tw += ctx.measureText(c).width + 5; });
      var bw = tw + 70, bh = 86;
      ctx.globalAlpha = 0.82; ctx.fillStyle = p.bg; rrect(ctx, -bw / 2, -bh / 2, bw, bh, 14); ctx.fill();
      ctx.globalAlpha = 0.95; ctx.strokeStyle = p.ink; ctx.lineWidth = 4; rrect(ctx, -bw / 2, -bh / 2, bw, bh, 14); ctx.stroke();
      ctx.lineWidth = 1.5; rrect(ctx, -bw / 2 + 9, -bh / 2 + 9, bw - 18, bh - 18, 8); ctx.stroke();
      ctx.fillStyle = p.ink; spaced(ctx, label, 0, 12, 5, 'center');
      ctx.restore();
    }
  }

  /* 6 months on from a YYYY-MM-DD date, clamped to the month end (31 Aug becomes 28 Feb). */
  function sixMonths(ymd) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd || '');
    if (!m) return '';
    var y = +m[1], mo = +m[2] - 1 + 6, d = +m[3];
    var e = new Date(y, mo, d);
    if (e.getMonth() !== ((mo % 12) + 12) % 12) e = new Date(y, mo + 1, 0);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return e.getFullYear() + '-' + p(e.getMonth() + 1) + '-' + p(e.getDate());
  }

  root.AmethystVoucher = { sixMonths: sixMonths, draw: draw, ready: ready, palettes: PALETTES, termsShort: TERMS_SHORT, longDate: longDate, money: money, width: W, height: H };
})(window);
