// Live traffic: total throughput chart and per-user rates on the dashboard.
// Styles live in css/index.css because the Content-Security-Policy blocks
// style attributes in markup.
$(function () {
  'use strict';
  if ((window.CURRENT_PAGE || 'dashboard') !== 'dashboard') return;

  var POLL_MS   = 2000;
  var WINDOW_S  = 300;
  var M         = { top: 10, right: 12, bottom: 24, left: 74 };
  var HEIGHT    = 220;

  // The server receives what users upload and sends what they download
  var SERIES = [
    { key: 'down', name: 'Download', cls: 'series-1' },
    { key: 'up',   name: 'Upload',   cls: 'series-2' }
  ];

  var samples = [];   // { t, down, up } in seconds and bits per second
  var last    = null;
  var host    = document.getElementById('traffic-chart');
  var $tip    = $('#traffic-tooltip');

  var fmtRate = window.vpnChart.fmtRate, el = window.vpnChart.el, axisStep = window.vpnChart.axisStep;

  function fmtTime(t) { return window.vpnTime.time(t); }

  // ─── CHART ───
  // The plot slides continuously instead of redrawing on each poll. It is shown
  // a little behind real time, so the next sample is there before it is needed.
  var DELAY_S = POLL_MS / 1000 + 1;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var bottom = HEIGHT - M.bottom;
  var ui = null;            // SVG nodes that persist between frames
  var clock = null;         // server time minus browser time, in seconds
  var scaleTop = null;      // current axis maximum, eases towards the target
  var hoverX = null;        // pointer position in chart pixels
  var lastFrame = 0;
  var stale = true;         // samples or size changed since the paths were built

  function browserTime() { return performance.now() / 1000; }

  // Follow the server clock gently so network jitter does not shake the chart
  function syncClock(serverTime) {
    var offset = serverTime - browserTime();
    clock = clock === null || Math.abs(offset - clock) > 2 ? offset : clock + (offset - clock) * 0.05;
  }

  function build() {
    var width = host.clientWidth;
    while (host.firstChild) host.removeChild(host.firstChild);
    ui = null;
    if (!width) return;
    var svg = el('svg', { width: width, height: HEIGHT, 'aria-hidden': 'true' }, host);
    var right = width - M.right;
    var clip = el('clipPath', { id: 'traffic-clip' }, el('defs', {}, svg));
    el('rect', { x: M.left, y: 0, width: right - M.left, height: bottom + 2 }, clip);

    ui = { width: width, right: right, pxPerS: (right - M.left) / WINDOW_S, axisKey: '', origin: 0 };
    ui.grid = el('g', {}, svg);
    [[300, '5 min ago'], [240, '4'], [180, '3'], [120, '2'], [60, '1 min'], [0, 'now']].forEach(function (tick) {
      if (tick[0] === 240 && width < 600) return; // would touch the first label
      el('text', { x: right - tick[0] * ui.pxPerS, y: HEIGHT - 6, 'class': 'traffic-axis',
                   'text-anchor': tick[0] === 300 ? 'start' : tick[0] === 0 ? 'end' : 'middle' }, svg).textContent = tick[1];
    });
    ui.slide = el('g', {}, el('g', { 'clip-path': 'url(#traffic-clip)' }, svg));
    ui.cross = el('line', { y1: M.top, y2: bottom, 'class': 'traffic-crosshair', visibility: 'hidden' }, svg);
    SERIES.forEach(function (s) {
      ui[s.key] = {
        area: el('path', { 'class': 'traffic-area ' + s.cls }, ui.slide),
        line: el('path', { 'class': 'traffic-line ' + s.cls }, ui.slide),
        dot:  el('circle', { r: 4, 'class': 'traffic-dot ' + s.cls, visibility: 'hidden' }, svg)
      };
    });
    stale = true;
  }

  function y(v) { return bottom - v / scaleTop * (bottom - M.top); }

  function drawGrid(step) {
    var key = step + '|' + scaleTop;
    if (key === ui.axisKey) return;
    ui.axisKey = key;
    while (ui.grid.firstChild) ui.grid.removeChild(ui.grid.firstChild);
    for (var v = 0; v <= scaleTop * 1.001; v += step) {
      el('line', { x1: M.left, x2: ui.right, y1: y(v), y2: y(v), 'class': 'traffic-grid' }, ui.grid);
      el('text', { x: M.left - 8, y: y(v) + 4, 'text-anchor': 'end', 'class': 'traffic-axis' }, ui.grid)
        .textContent = v ? fmtRate(v).replace(/\.0+ /, ' ') : '0';
    }
  }

  function drawPaths() {
    ui.origin = samples[0].t;
    SERIES.forEach(function (s) {
      var x = function (t) { return ((t - ui.origin) * ui.pxPerS).toFixed(2); };
      var d = samples.map(function (p, i) { return (i ? 'L' : 'M') + x(p.t) + ' ' + y(p[s.key]).toFixed(2); }).join('');
      ui[s.key].line.setAttribute('d', d);
      ui[s.key].area.setAttribute('d', d + 'L' + x(samples[samples.length - 1].t) + ' ' + bottom + 'L0 ' + bottom + 'Z');
    });
  }

  // Point on the drawn line at time t, held at the ends of the data
  function valueAt(t) {
    var i = samples.length - 1;
    if (t >= samples[i].t) return samples[i];
    while (i > 0 && samples[i - 1].t > t) i--;
    if (i === 0) return samples[0];
    var a = samples[i - 1], b = samples[i], f = (t - a.t) / (b.t - a.t);
    return { t: t, down: a.down + (b.down - a.down) * f, up: a.up + (b.up - a.up) * f };
  }

  function frame() {
    var now = browserTime(), dt = Math.min(now - lastFrame, 0.1);
    lastFrame = now;
    if (!ui || !samples.length) return;
    var end = now + clock - DELAY_S;

    var max = 0;
    samples.forEach(function (s) { max = Math.max(max, s.down, s.up); });
    var step = axisStep(max), target = Math.ceil(Math.max(max, 1000) / step) * step;
    if (scaleTop === null || reduceMotion || Math.abs(target - scaleTop) < target * 0.002) {
      if (scaleTop !== target) { scaleTop = target; stale = true; }
    } else {
      // Easing the reciprocal moves the line itself at an even pace
      scaleTop = 1 / (1 / scaleTop + (1 / target - 1 / scaleTop) * (1 - Math.exp(-dt * 3)));
      stale = true;
    }
    drawGrid(step);
    if (stale) { drawPaths(); stale = false; }

    function x(t) { return ui.right - (end - t) * ui.pxPerS; }
    ui.slide.setAttribute('transform', 'translate(' + x(ui.origin).toFixed(2) + ' 0)');

    var point = valueAt(end), hovering = hoverX !== null;
    if (hovering) {
      var t = end - (ui.right - hoverX) / ui.pxPerS;
      var visible = samples.filter(function (p) { return p.t <= end && p.t >= end - WINDOW_S; });
      if (visible.length) {
        point = visible.reduce(function (a, b) { return Math.abs(b.t - t) < Math.abs(a.t - t) ? b : a; });
      } else hovering = false;
    }
    var px = x(point.t), shown = px >= M.left && px <= ui.right + 0.5;
    SERIES.forEach(function (s) {
      var dot = ui[s.key].dot;
      dot.setAttribute('visibility', shown ? 'visible' : 'hidden');
      dot.setAttribute('cx', px.toFixed(2));
      dot.setAttribute('cy', y(point[s.key]).toFixed(2));
    });
    ui.cross.setAttribute('visibility', hovering ? 'visible' : 'hidden');
    $tip.toggleClass('d-none', !hovering);
    if (!hovering) return;
    ui.cross.setAttribute('x1', px); ui.cross.setAttribute('x2', px);
    $('#traffic-tip-time').text(fmtTime(point.t));
    SERIES.forEach(function (s) { $('#traffic-tip-' + s.key).text(fmtRate(point[s.key])); });
    var left = px + 14, w = $tip.outerWidth();
    if (left + w > ui.width) left = px - w - 14;
    $tip.css({ left: left, top: M.top });
  }

  function animate() { frame(); requestAnimationFrame(animate); }

  function moveHover(px) {
    if (!ui) return;
    hoverX = Math.min(ui.right, Math.max(M.left, px));
    frame();
  }

  $(host).on('pointermove', function (e) {
    moveHover(e.originalEvent.clientX - host.getBoundingClientRect().left);
  }).on('pointerleave blur', function () { hoverX = null; frame(); })
    .on('keydown', function (e) {
      if (!ui || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
      e.preventDefault();
      moveHover((hoverX === null ? ui.right : hoverX) + (e.key === 'ArrowLeft' ? -1 : 1) * POLL_MS / 1000 * ui.pxPerS);
    });
  $(window).on('resize', function () { build(); frame(); });
  build();
  if (!reduceMotion) requestAnimationFrame(animate);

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
      syncClock(d.time);
      // Counters start again from zero when OpenVPN restarts
      if (last && d.time > last.time && d['in'] >= last['in'] && d.out >= last.out) {
        var dt = d.time - last.time;
        var s = { t: d.time, down: (d.out - last.out) * 8 / dt, up: (d['in'] - last['in']) * 8 / dt };
        samples.push(s);
        // Keep one point beyond the left edge so the line runs off the chart
        while (samples.length > 2 && samples[1].t < d.time - WINDOW_S - DELAY_S - 1) samples.shift();
        stale = true;
        SERIES.forEach(function (k) { $('#traffic-now-' + k.key).text(fmtRate(s[k.key])); });
        message('');
        if (reduceMotion) frame();
        fillTable();
      }
      last = d;
    }).fail(function () { message('Traffic data is not available right now. Retrying.'); })
      .always(function () { setTimeout(poll, POLL_MS); });
  }
  // Start with the last minutes from the recorder, then continue live
  var recentUsers = {};
  message('Measuring traffic…');
  $.getJSON('include/grids.php', { select: 'recent_traffic' }, function (d) {
    var rows = d.total || [];
    if (rows.length > 1 && d.now - rows[rows.length - 1].t < 30) {
      samples = rows;
      syncClock(d.now);
      stale = true;
      message('');
      fillTable();
      if (reduceMotion) frame();
    }
    recentUsers = d.users || {};
    Object.keys(users).forEach(function (id) {
      var u = users[id];
      if (!u.prefilled) u.history = (recentUsers[id.split('|')[0]] || []).concat(u.history).slice(-30);
      u.prefilled = true;
    });
  }).always(poll);

  // ─── PER-USER RATES ───
  // OpenVPN rewrites its status file every 10 seconds, so these move slower.
  var users = {};     // connection -> { t, rx, tx, down, up, history }

  window.trackUserTraffic = function (clients, updated) {
    var seen = {};
    clients.forEach(function (c) {
      var id = c.common_name + '|' + c.real_address + '|' + c.connected_since;
      var u  = users[id];
      if (!u) {
        u = { t: updated, rx: c.bytes_received, tx: c.bytes_sent, down: null, up: null,
              history: (recentUsers[c.common_name] || []).slice(), prefilled: !!recentUsers[c.common_name] };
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
