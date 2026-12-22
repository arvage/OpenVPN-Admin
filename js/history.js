// Traffic history page: chart of a past period with its sessions and failed sign-ins
$(function () {
  'use strict';
  if (window.CURRENT_PAGE !== 'history') return;

  var C = window.vpnChart, T = window.vpnTime;
  var M = { top: 10, right: 12, bottom: 24, left: 74 }, HEIGHT = 260;
  var RANGES = [3600, 21600, 86400, 604800, 2592000];
  var SERIES = [{ key: 'down', cls: 'series-1' }, { key: 'up', cls: 'series-2' }];
  var host = document.getElementById('history-chart');
  var range = 3600, end = null;   // end = null follows the present
  var data = null, hoverI = null, request = 0;

  function duration(s) {
    function pair(big, bigUnit, small, smallUnit) { return big + ' ' + bigUnit + (small ? ' ' + small + ' ' + smallUnit : ''); }
    if (s < 60) return s + ' s';
    if (s < 3600) return Math.floor(s / 60) + ' min';
    if (s < 86400) return pair(Math.floor(s / 3600), 'h', Math.floor(s % 3600 / 60), 'min');
    return pair(Math.floor(s / 86400), 'd', Math.floor(s % 86400 / 3600), 'h');
  }

  function x(t) { return M.left + (t - data.from) / (data.to - data.from) * (host.clientWidth - M.left - M.right); }

  function draw() {
    while (host.firstChild) host.removeChild(host.firstChild);
    var width = host.clientWidth, $tip = $('#history-tooltip').addClass('d-none');
    if (!data || !width) return;
    var svg = C.el('svg', { width: width, height: HEIGHT, 'aria-hidden': 'true' }, host);
    var bottom = HEIGHT - M.bottom, pts = data.points, max = 0;
    pts.forEach(function (p) { max = Math.max(max, p.down, p.up); });
    var step = C.axisStep(max), top = Math.ceil(Math.max(max, 1000) / step) * step;
    function y(v) { return bottom - v / top * (bottom - M.top); }
    function mid(p) { return x(Math.min(p.t + data.bucket / 2, data.to)); }

    for (var v = 0; v <= top * 1.001; v += step) {
      C.el('line', { x1: M.left, x2: width - M.right, y1: y(v), y2: y(v), 'class': 'traffic-grid' }, svg);
      C.el('text', { x: M.left - 8, y: y(v) + 4, 'text-anchor': 'end', 'class': 'traffic-axis' }, svg)
        .textContent = v ? C.fmtRate(v).replace(/\.0+ /, ' ') : '0';
    }
    var ticks = width < 600 ? 2 : 4;
    for (var i = 0; i <= ticks; i++) {
      var t = data.from + (data.to - data.from) * i / ticks;
      C.el('text', { x: x(t), y: HEIGHT - 6, 'class': 'traffic-axis', 'text-anchor': i === 0 ? 'start' : i === ticks ? 'end' : 'middle' }, svg)
        .textContent = T.axis(t, data.to - data.from);
    }

    // Break the line where nothing was recorded instead of drawing across it
    var runs = [];
    pts.forEach(function (p, i) {
      if (!i || p.t - pts[i - 1].t > data.bucket * 1.5) runs.push([]);
      runs[runs.length - 1].push(p);
    });
    SERIES.forEach(function (s) {
      runs.forEach(function (run) {
        if (run.length === 1) {
          C.el('circle', { cx: mid(run[0]), cy: y(run[0][s.key]), r: 2, 'class': 'traffic-point ' + s.cls }, svg);
          return;
        }
        var d = run.map(function (p, i) { return (i ? 'L' : 'M') + mid(p).toFixed(1) + ' ' + y(p[s.key]).toFixed(1); }).join('');
        C.el('path', { 'class': 'traffic-area ' + s.cls, d: d + 'L' + mid(run[run.length - 1]).toFixed(1) + ' ' + bottom + 'L' + mid(run[0]).toFixed(1) + ' ' + bottom + 'Z' }, svg);
        C.el('path', { 'class': 'traffic-line ' + s.cls, d: d }, svg);
      });
    });

    if (hoverI === null || !pts[hoverI]) return;
    var p = pts[hoverI], px = mid(p);
    C.el('line', { x1: px, x2: px, y1: M.top, y2: bottom, 'class': 'traffic-crosshair' }, svg);
    SERIES.forEach(function (s) { C.el('circle', { cx: px, cy: y(p[s.key]), r: 4, 'class': 'traffic-dot ' + s.cls }, svg); });
    $('#history-tip-time').text(T.dateTime(p.t));
    $('#history-tip-down').text(C.fmtRate(p.down));
    $('#history-tip-up').text(C.fmtRate(p.up));
    $tip.removeClass('d-none');
    var left = px + 14, w = $tip.outerWidth();
    if (left + w > width) left = px - w - 14;
    $tip.css({ left: left, top: M.top });
  }

  function cells(values) {
    var $tr = $('<tr>');
    values.forEach(function (v) { $('<td>').append(v instanceof $ ? v : document.createTextNode(v)).appendTo($tr); });
    return $tr;
  }

  function fill($body, rows, columns, empty) {
    $body.empty();
    if (!rows.length) $body.append($('<tr>').append($('<td class="text-center text-muted py-3">').attr('colspan', columns).text(empty)));
    rows.forEach(function (r) { $body.append(r); });
  }

  function render() {
    var user = $('#history-user').val();
    $('#history-period').text(T.dateTime(data.from) + ' to ' + T.dateTime(data.to));
    $('#history-bucket').text('Each point is an average over ' + duration(data.bucket) + '.');
    $('#history-next, #history-now').prop('disabled', end === null);
    $('.history-range').each(function () { $(this).toggleClass('active', +$(this).data('range') === range); });
    $('#history-message').toggleClass('d-none', data.points.length > 0)
      .text(user ? user + ' has no recorded traffic in this period.' : 'Nothing was recorded in this period.');
    $('#history-stalled').toggleClass('d-none', data.last_sample !== null && data.now - data.last_sample < 90);
    $('#history-csv').attr('href', 'include/grids.php?' + $.param({ select: 'history_csv', range: range, end: data.to, user: user }));

    var $user = $('#history-user');
    $user.find('option:not(:first)').remove();
    if (user && data.users.indexOf(user) < 0) data.users.unshift(user);
    data.users.forEach(function (u) { $user.append($('<option>').val(u).text(u)); });
    $user.val(user);

    fill($('#history-sessions'), data.sessions.map(function (s) {
      return cells([s.user_id, s.log_trusted_ip || '–', s.log_remote_ip || '–', T.dateTime(s.start),
        s.end ? T.dateTime(s.end) : s.online ? 'Connected' : 'Not recorded',
        s.end ? duration(s.end - s.start) : s.online ? duration(data.now - s.start) : '–',
        s.end ? s.down : '–', s.end ? s.up : '–']);
    }), 8, 'No VPN sessions in this period.');
    fill($('#history-failures'), data.failures.map(function (f) {
      return cells([T.dateTime(f.ts), f.username, f.client_ip || '–', f.reason]);
    }), 4, 'No failed sign-ins in this period.');
    draw();
  }

  function load() {
    var id = ++request;
    var q = { select: 'history', range: range, user: $('#history-user').val() || '' };
    if (end !== null) q.end = end;
    $(host).addClass('traffic-loading');
    $.getJSON('include/grids.php', q, function (d) {
      if (id !== request) return; // a newer choice was made meanwhile
      if (data && data.from !== d.from) hoverI = null;
      data = d;
      render();
    }).fail(function () {
      if (id === request) $('#history-message').removeClass('d-none').text('The history could not be loaded. Try again.');
    }).always(function () { if (id === request) $(host).removeClass('traffic-loading'); });
  }

  function show(newRange, newEnd) {
    var now = Math.floor(Date.now() / 1000);
    range = newRange;
    end = newEnd !== null && newEnd < now ? Math.round(newEnd) : null;
    hoverI = null;
    load();
  }

  function nearest(clientX) {
    if (!data || !data.points.length) return null;
    var px = clientX - host.getBoundingClientRect().left, best = 0;
    data.points.forEach(function (p, i) {
      if (Math.abs(x(p.t + data.bucket / 2) - px) < Math.abs(x(data.points[best].t + data.bucket / 2) - px)) best = i;
    });
    return best;
  }

  function zoom() {
    var i = RANGES.indexOf(range);
    if (hoverI === null || i < 1) return;
    show(RANGES[i - 1], data.points[hoverI].t + data.bucket / 2 + RANGES[i - 1] / 2);
  }

  $(host).on('pointermove', function (e) { hoverI = nearest(e.originalEvent.clientX); draw(); })
    .on('pointerleave blur', function () { hoverI = null; draw(); })
    .on('click', function (e) { hoverI = nearest(e.clientX); zoom(); })
    .on('keydown', function (e) {
      if (!data || !data.points.length) return;
      if (e.key === 'Enter') { zoom(); return; }
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      var last = data.points.length - 1;
      hoverI = hoverI === null ? last : Math.min(last, Math.max(0, hoverI + (e.key === 'ArrowLeft' ? -1 : 1)));
      draw();
    });
  $(window).on('resize', draw);
  $('.history-range').on('click', function () { show(+$(this).data('range'), end); });
  $('#history-prev').on('click', function () { if (data) show(range, data.to - range); });
  $('#history-next').on('click', function () { if (data) show(range, data.to + range); });
  $('#history-now').on('click', function () { show(range, null); });
  $('#history-user').on('change', load);
  setInterval(function () { if (end === null && !document.hidden && hoverI === null) load(); }, 30000);
  load();
});
