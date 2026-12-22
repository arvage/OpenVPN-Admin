// Small helpers shared by the live and history traffic charts
window.vpnChart = {
  fmtRate: function (bps) {
    if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
    if (bps >= 1e6) return (bps / 1e6).toFixed(1) + ' Mbps';
    if (bps >= 1e3) return Math.round(bps / 1e3) + ' Kbps';
    return Math.round(bps) + ' bps';
  },

  el: function (tag, attrs, parent) {
    var n = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (var k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  },

  // Smallest 1/2/5 step that covers the data in at most four intervals
  axisStep: function (max) {
    var raw = Math.max(max, 1000) / 4;
    var pow = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
    var n = raw / pow;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
  }
};
