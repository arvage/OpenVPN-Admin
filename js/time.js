// Shows moments sent by the server (Unix seconds) in the admin's timezone.
// Without a saved choice, the browser's own timezone is used.
window.vpnTime = (function () {
  'use strict';

  function supported(zone) {
    try { new Intl.DateTimeFormat('en', { timeZone: zone }); return true; } catch (e) { return false; }
  }

  var zone = window.ADMIN_TIMEZONE;
  if (!zone || !supported(zone)) zone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

  // The Swedish locale writes dates as 2026-12-22 21:42:52
  var full = new Intl.DateTimeFormat('sv-SE', {
    timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
  });
  var clock = new Intl.DateTimeFormat(undefined, { timeZone: zone, hour: 'numeric', minute: '2-digit', second: '2-digit' });

  function apply(formatter, seconds) {
    seconds = Number(seconds);
    return seconds ? formatter.format(new Date(seconds * 1000)) : '–';
  }

  return {
    zone: zone,
    dateTime: function (seconds) { return apply(full, seconds); },
    time: function (seconds) { return apply(clock, seconds); }
  };
})();
