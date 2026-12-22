// Shows moments sent by the server (Unix seconds) in the admin's timezone and clock format.
// Without a saved choice, the browser's own timezone is used.
window.vpnTime = (function () {
  'use strict';

  function supported(zone) {
    try { new Intl.DateTimeFormat('en', { timeZone: zone }); return true; } catch (e) { return false; }
  }

  var zone = window.ADMIN_TIMEZONE;
  if (!zone || !supported(zone)) zone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

  // The Swedish locale writes dates as 2026-12-22 and times as 21:42:52
  var date = new Intl.DateTimeFormat('sv-SE', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' });
  var clock = window.ADMIN_CLOCK === '12'
    ? new Intl.DateTimeFormat('en-US', { timeZone: zone, hour: 'numeric', minute: '2-digit', second: '2-digit', hourCycle: 'h12' })
    : new Intl.DateTimeFormat('sv-SE', { timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });

  var short = window.ADMIN_CLOCK === '12'
    ? new Intl.DateTimeFormat('en-US', { timeZone: zone, hour: 'numeric', minute: '2-digit', hourCycle: 'h12' })
    : new Intl.DateTimeFormat('sv-SE', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });

  function format(seconds, withDate) {
    seconds = Number(seconds);
    if (!seconds) return '–';
    var d = new Date(seconds * 1000);
    return (withDate ? date.format(d) + ' ' : '') + clock.format(d);
  }

  return {
    zone: zone,
    dateTime: function (seconds) { return format(seconds, true); },
    time: function (seconds) { return format(seconds, false); },
    // Chart axis label: the time within a day, with the date for longer spans
    axis: function (seconds, span) {
      var d = new Date(seconds * 1000);
      return (span >= 86400 ? date.format(d).slice(5) + ' ' : '') + short.format(d);
    }
  };
})();
