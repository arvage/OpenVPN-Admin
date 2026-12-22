// Live traffic: total throughput chart and per-user rates on the dashboard.
// Styles live in css/index.css because the Content-Security-Policy blocks
// style attributes in markup.
$(function () {
  'use strict';
  if ((window.CURRENT_PAGE || 'dashboard') !== 'dashboard') return;

  var POLL_MS   = 2000;
  var WINDOW_S  = 300;
  var SVG_NS    = 'http://www.w3.org/2000/svg';
  var M         = { top: 10, right: 12, bottom: 24, left: 74 };
  var HEIGHT    = 220;

  // The server receives what users upload and sends what they download
  var SERIES = [
    { key: 'down', name: 'Download', cls: 'series-1' },
    { key: 'up',   name: 'Upload',   cls: 'series-2' }
  ];

  var samples = [];   // { t, down, up } in seconds and bits per second
  var last    = null;
  var hoverT  = null;
  var host    = document.getElementById('traffic-chart');
  var $tip    = $('#traffic-tooltip');

  function fmtRate(bps) {
    if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
    if (bps >= 1e6) return (bps / 1e6).toFixed(1) + ' Mbps';
    if (bps >= 1e3) return Math.round(bps / 1e3) + ' Kbps';
    return Math.round(bps) + ' bps';
  }

  function fmtTime(t) { return new Date(t * 1000).toLocaleTimeString(); }

  function el(tag, attrs, parent) {
    var n = document.createElementNS(SVG_NS, tag);
    for (var k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }

  // Smallest 1/2/5 step that covers the data in at most four intervals
  function axisStep(max) {
    var raw = Math.max(max, 1000) / 4;
    var pow = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
    var n = raw / pow;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
  }

  function draw() {
    var width = host.clientWidth;
    while (host.firstChild) host.removeChild(host.firstChild);
    if (!samples.length || !width) return;

    var svg = el('svg', { width: width, height: HEIGHT, 'aria-hidden': 'true' }, host);
    var end = samples[samples.length - 1].t, start = end - WINDOW_S;
    var max = 0;
    samples.forEach(function (s) { max = Math.max(max, s.down, s.up); });
    var step = axisStep(max), top = Math.ceil(Math.max(max, 1000) / step) * step;
    var bottom = HEIGHT - M.bottom;
    function x(t) { return M.left + (t - start) / WINDOW_S * (width - M.left - M.right); }
    function y(v) { return bottom - v / top * (bottom - M.top); }

    for (var v = 0; v <= top + step / 2; v += step) {
      el('line', { x1: M.left, x2: width - M.right, y1: y(v), y2: y(v), 'class': 'traffic-grid' }, svg);
      el('text', { x: M.left - 8, y: y(v) + 4, 'text-anchor': 'end', 'class': 'traffic-axis' }, svg)
        .textContent = v ? fmtRate(v).replace(/\.0+ /, ' ') : '0';
    }
    [[300, '5 min ago'], [240, '4'], [180, '3'], [120, '2'], [60, '1 min'], [0, 'now']].forEach(function (tick) {
      if (tick[0] === 240 && width < 600) return; // would touch the first label
      el('text', { x: x(end - tick[0]), y: HEIGHT - 6, 'class': 'traffic-axis',
                   'text-anchor': tick[0] === 300 ? 'start' : tick[0] === 0 ? 'end' : 'middle' }, svg).textContent = tick[1];
    });

    SERIES.forEach(function (s) {
      var d = samples.map(function (p, i) { return (i ? 'L' : 'M') + x(p.t).toFixed(1) + ' ' + y(p[s.key]).toFixed(1); }).join('');
      el('path', { d: d + 'L' + x(end).toFixed(1) + ' ' + bottom + 'L' + x(samples[0].t).toFixed(1) + ' ' + bottom + 'Z',
                   'class': 'traffic-area ' + s.cls }, svg);
      el('path', { d: d, 'class': 'traffic-line ' + s.cls }, svg);
    });

    var point = samples[samples.length - 1];
    if (hoverT !== null) {
      point = samples.reduce(function (a, b) { return Math.abs(b.t - hoverT) < Math.abs(a.t - hoverT) ? b : a; });
      el('line', { x1: x(point.t), x2: x(point.t), y1: M.top, y2: bottom, 'class': 'traffic-crosshair' }, svg);
    }
    SERIES.forEach(function (s) {
      el('circle', { cx: x(point.t), cy: y(point[s.key]), r: 4, 'class': 'traffic-dot ' + s.cls }, svg);
    });

    if (hoverT === null) { $tip.addClass('d-none'); return; }
    $('#traffic-tip-time').text(fmtTime(point.t));
    SERIES.forEach(function (s) { $('#traffic-tip-' + s.key).text(fmtRate(point[s.key])); });
    $tip.removeClass('d-none');
    var left = x(point.t) + 14, w = $tip.outerWidth();
    if (left + w > width) left = x(point.t) - w - 14;
    $tip.css({ left: left, top: M.top });
  }

  function timeAt(clientX) {
    var box = host.getBoundingClientRect();
    var frac = (clientX - box.left - M.left) / (box.width - M.left - M.right);
    return samples[samples.length - 1].t - WINDOW_S * (1 - Math.min(1, Math.max(0, frac)));
  }

  $(host).on('pointermove', function (e) {
    if (samples.length) { hoverT = timeAt(e.originalEvent.clientX); draw(); }
  }).on('pointerleave blur', function () { hoverT = null; draw(); })
    .on('keydown', function (e) {
      if (!samples.length || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
      e.preventDefault();
      var end = samples[samples.length - 1].t;
      hoverT = Math.min(end, Math.max(samples[0].t, (hoverT === null ? end : hoverT) + (e.key === 'ArrowLeft' ? -2 : 2)));
      draw();
    });
  $(window).on('resize', draw);

  function fillTable() {
    var $body = $('#traffic-table-body').empty();
    samples.slice(-15).reverse().forEach(function (s) {
      $('<tr>').append($('<td>').text(fmtTime(s.t)), $('<td>').text(fmtRate(s.down)), $('<td>').text(fmtRate(s.up))).appendTo($body);
    });
  }

  function message(text) { $('#traffic-message').toggleClass('d-none', !text).text(text || ''); }

  function poll() {
    $.getJSON('include/grids.php', { select: 'traffic' }, function (d) {
      if (d.error) { message(d.error); last = null; return; }
      // Counters start again from zero when OpenVPN restarts
      if (last && d.time > last.time && d['in'] >= last['in'] && d.out >= last.out) {
        var dt = d.time - last.time;
        var s = { t: d.time, down: (d.out - last.out) * 8 / dt, up: (d['in'] - last['in']) * 8 / dt };
        samples.push(s);
        while (samples[0].t < d.time - WINDOW_S) samples.shift();
        SERIES.forEach(function (k) { $('#traffic-now-' + k.key).text(fmtRate(s[k.key])); });
        message('');
        draw();
        fillTable();
      }
      last = d;
    }).fail(function () { message('Traffic data is not available right now. Retrying.'); })
      .always(function () { setTimeout(poll, POLL_MS); });
  }
  message('Measuring traffic…');
  poll();

  // ─── PER-USER RATES ───
  // OpenVPN rewrites its status file every 10 seconds, so these move slower.
  var users = {};     // connection -> { t, rx, tx, down, up, history }

  window.trackUserTraffic = function (clients, updated) {
    var seen = {};
    clients.forEach(function (c) {
      var id = c.common_name + '|' + c.real_address + '|' + c.connected_since;
      var u  = users[id];
      if (!u) {
        u = { t: updated, rx: c.bytes_received, tx: c.bytes_sent, down: null, up: null, history: [] };
      } else if (updated > u.t) {
        var dt = updated - u.t;
        u.up   = Math.max(0, c.bytes_received - u.rx) * 8 / dt;
        u.down = Math.max(0, c.bytes_sent - u.tx) * 8 / dt;
        u.t = updated; u.rx = c.bytes_received; u.tx = c.bytes_sent;
        u.history.push(u.up + u.down);
        if (u.history.length > 30) u.history.shift();
      }
      seen[id] = u;
      c.down_rate = u.down === null ? '…' : fmtRate(u.down);
      c.up_rate   = u.up   === null ? '…' : fmtRate(u.up);
      c.history   = u.history;
    });
    users = seen;
  };

  // Combined up and down rate over the last five minutes, scaled to its own peak
  window.trafficSparkline = function (history) {
    var svg = el('svg', { width: 90, height: 22, 'class': 'traffic-spark', 'aria-hidden': 'true' });
    if (history.length < 2) return svg;
    var max = Math.max.apply(null, history.concat(1000));
    el('path', { 'class': 'traffic-line series-1', d: history.map(function (v, i) {
      return (i ? 'L' : 'M') + (88 - (history.length - 1 - i) * 3).toFixed(1) + ' ' + (20 - v / max * 18).toFixed(1);
    }).join('') }, svg);
    return svg;
  };
});
