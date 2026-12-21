/* Tiny dependency-free SVG charts: line, bar, donut. Reads data-* attributes. Shared with the demo. */
(function () {
  var NS = 'http://www.w3.org/2000/svg', PAL = ['#2358d6', '#1fb6a6', '#e8960c', '#d64545', '#7b61d1', '#5aa0e6', '#7b8aa5', '#3aa66d'];
  function el(n, a, p) { var e = document.createElementNS(NS, n); for (var k in a) e.setAttribute(k, a[k]); if (p) p.appendChild(e); return e; }
  function txt(p, x, y, s, o) { var t = el('text', Object.assign({ x: x, y: y, fill: 'currentColor', 'font-size': 11, opacity: .65 }, o || {}), p); t.textContent = s; return t; }
  function line(box, d) {
    var W = 560, H = 210, P = { l: 34, r: 10, t: 12, b: 26 }, v = d.values, n = v.length;
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Line chart' });
    if (!n) { txt(svg, W / 2, H / 2, 'No data yet', { 'text-anchor': 'middle' }); box.appendChild(svg); return; }
    var max = d.max != null ? d.max : Math.max.apply(null, v.concat([1])), min = d.min != null ? d.min : 0;
    var X = function (i) { return P.l + (n === 1 ? (W - P.l - P.r) / 2 : i * (W - P.l - P.r) / (n - 1)); }, Y = function (x) { return P.t + (1 - (x - min) / ((max - min) || 1)) * (H - P.t - P.b); };
    for (var g = 0; g <= 4; g++) { var gv = min + (max - min) * g / 4, y = Y(gv); el('line', { x1: P.l, x2: W - P.r, y1: y, y2: y, stroke: 'currentColor', opacity: .1 }, svg); txt(svg, P.l - 6, y + 4, Math.round(gv * 10) / 10 + (d.suffix || ''), { 'text-anchor': 'end' }); }
    var pts = v.map(function (x, i) { return X(i) + ',' + Y(x); }).join(' ');
    el('polygon', { points: X(0) + ',' + Y(min) + ' ' + pts + ' ' + X(n - 1) + ',' + Y(min), fill: PAL[0], opacity: .1 }, svg);
    el('polyline', { points: pts, fill: 'none', stroke: PAL[0], 'stroke-width': 2.5, 'stroke-linejoin': 'round' }, svg);
    v.forEach(function (x, i) { var c = el('circle', { cx: X(i), cy: Y(x), r: 3.5, fill: PAL[0] }, svg); var t = el('title', {}, c); t.textContent = (d.labels[i] || '') + ': ' + x + (d.suffix || ''); });
    var step = Math.ceil(n / 7); d.labels.forEach(function (l, i) { if (i % step === 0) txt(svg, X(i), H - 8, l, { 'text-anchor': 'middle' }); });
    box.appendChild(svg);
  }
  function bar(box, d) {
    var W = 560, H = 210, P = { l: 30, r: 8, t: 12, b: 44 }, v = d.values, n = v.length, svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Bar chart' });
    if (!n) { txt(svg, W / 2, H / 2, 'No data yet', { 'text-anchor': 'middle' }); box.appendChild(svg); return; }
    var max = Math.max.apply(null, v.concat([1])), bw = (W - P.l - P.r) / n;
    for (var g = 0; g <= 3; g++) { var gv = Math.round(max * g / 3), y = P.t + (1 - g / 3) * (H - P.t - P.b); el('line', { x1: P.l, x2: W - P.r, y1: y, y2: y, stroke: 'currentColor', opacity: .1 }, svg); txt(svg, P.l - 5, y + 4, gv, { 'text-anchor': 'end' }); }
    v.forEach(function (x, i) { var h = x / max * (H - P.t - P.b), r = el('rect', { x: P.l + i * bw + bw * .18, y: H - P.b - h, width: bw * .64, height: h, rx: 4, fill: PAL[i % PAL.length === 0 ? 0 : 0] }, svg); var t = el('title', {}, r); t.textContent = d.labels[i] + ': ' + x; var lb = String(d.labels[i]); txt(svg, P.l + i * bw + bw / 2, H - P.b + 14, lb.length > 9 ? lb.slice(0, 8) + '…' : lb, { 'text-anchor': 'middle' }); });
    box.appendChild(svg);
  }
  function donut(box, d) {
    var v = d.values, tot = v.reduce(function (a, b) { return a + b; }, 0), svg = el('svg', { viewBox: '0 0 220 190', role: 'img', 'aria-label': 'Donut chart', style: 'max-width:240px;margin:auto' });
    if (!tot) { txt(svg, 110, 95, 'No data yet', { 'text-anchor': 'middle' }); box.appendChild(svg); return; }
    var a0 = -Math.PI / 2, cx = 110, cy = 92, R = 76, r = 48, cols = d.colors || PAL;
    v.forEach(function (x, i) {
      if (!x) return; var a1 = a0 + x / tot * Math.PI * 2 - (v.length > 1 ? .02 : 0), big = a1 - a0 > Math.PI ? 1 : 0;
      if (v.filter(Boolean).length === 1) { el('circle', { cx: cx, cy: cy, r: (R + r) / 2, fill: 'none', stroke: cols[i % cols.length], 'stroke-width': R - r }, svg); }
      else { var p = el('path', { d: 'M' + (cx + R * Math.cos(a0)) + ' ' + (cy + R * Math.sin(a0)) + 'A' + R + ' ' + R + ' 0 ' + big + ' 1 ' + (cx + R * Math.cos(a1)) + ' ' + (cy + R * Math.sin(a1)) + 'L' + (cx + r * Math.cos(a1)) + ' ' + (cy + r * Math.sin(a1)) + 'A' + r + ' ' + r + ' 0 ' + big + ' 0 ' + (cx + r * Math.cos(a0)) + ' ' + (cy + r * Math.sin(a0)) + 'Z', fill: cols[i % cols.length] }, svg); var t = el('title', {}, p); t.textContent = d.labels[i] + ': ' + x; }
      a0 += x / tot * Math.PI * 2;
    });
    txt(svg, cx, cy + 6, tot, { 'text-anchor': 'middle', 'font-size': 22, opacity: 1, 'font-weight': 700 }); box.appendChild(svg);
    var lg = document.createElement('div'); lg.className = 'legend'; d.labels.forEach(function (l, i) { lg.innerHTML += '<span><i style="background:' + cols[i % cols.length] + '"></i>' + String(l).replace(/[<&]/g, '') + ' (' + v[i] + ')</span>'; }); box.appendChild(lg);
  }
  window.ITOMSCharts = { render: function (root) {
    (root || document).querySelectorAll('[data-chart]').forEach(function (b) {
      b.innerHTML = ''; var d = { labels: JSON.parse(b.dataset.labels || '[]'), values: JSON.parse(b.dataset.values || '[]'), colors: b.dataset.colors ? JSON.parse(b.dataset.colors) : null, min: b.dataset.min != null ? +b.dataset.min : null, max: b.dataset.max != null ? +b.dataset.max : null, suffix: b.dataset.suffix };
      ({ line: line, bar: bar, donut: donut })[b.dataset.chart](b, d);
    }); } };
  document.addEventListener('DOMContentLoaded', function () { window.ITOMSCharts.render(); });
})();
