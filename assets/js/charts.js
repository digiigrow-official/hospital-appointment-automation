'use strict';
/**
 * Small SVG charts, redrawn to fit their box. type is 'line' or 'column'.
 * series: [{ name, color, values }], labels: axis text, titles: tooltip headings.
 */
function chart(box, { type, series, labels, titles = labels, format = String, empty = 'Nothing to show for this period yet.' }) {
  const all = series.flatMap(s => s.values);
  if (!all.some(v => v > 0)) { box.replaceChildren(el('div', { class: 'empty' }, empty)); return; }

  const H = 250, top = 12, bottom = 28, n = labels.length;
  const svgEl = (tag, attrs = {}, ...kids) => {
    const e = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
    e.append(...kids);
    return e;
  };

  // Whole-number steps of 1, 2 or 5 times a power of ten, about four of them.
  const peak = Math.max(...all), rough = Math.max(1, peak / 4), pow = 10 ** Math.floor(Math.log10(rough));
  const step = Math.max(1, [1, 2, 5, 10].find(m => m * pow >= rough) * pow);
  const max = Math.ceil(peak / step) * step;

  const plot = el('div', { class: 'chart-plot', tabindex: '0', role: 'group', 'aria-label': `${series.map(s => s.name).join(' and ')}. Use the arrow keys to read each value.` });
  const tip = el('div', { class: 'chart-tip', role: 'status', hidden: true });
  const table = el('details', { class: 'chart-table' }, el('summary', {}, 'Show as table'),
    el('div', { class: 'table-responsive' }, el('table', { class: 'table table-sm mb-0' },
      el('thead', {}, el('tr', {}, el('th', {}, ''), ...series.map(s => el('th', { class: 'text-end' }, s.name)))),
      el('tbody', {}, ...titles.map((t, i) => el('tr', {}, el('td', {}, t), ...series.map(s => el('td', { class: 'text-end num' }, format(s.values[i])))))))));
  box.replaceChildren(plot, table);

  let at = -1, mark = () => {}, xs = [], width = 0;

  /** Curve through every point that never rises above or dips below the data. */
  function curve(p) {
    if (p.length < 2) return p.length ? `M${p[0]}` : '';
    const d = p.slice(1).map((q, i) => (q[1] - p[i][1]) / (q[0] - p[i][0]));
    const m = p.map((_, i) => i === 0 ? d[0] : i === p.length - 1 ? d[i - 1] : d[i - 1] * d[i] <= 0 ? 0 : 2 * d[i - 1] * d[i] / (d[i - 1] + d[i]));
    return `M${p[0]}` + p.slice(1).map((q, i) => { const h = (q[0] - p[i][0]) / 3; return `C${p[i][0] + h},${p[i][1] + m[i] * h} ${q[0] - h},${q[1] - m[i + 1] * h} ${q}`; }).join('');
  }

  function draw() {
    width = Math.round(plot.clientWidth);
    if (!width) return;
    const left = 14 + 7 * format(max).length, right = 14, w = width - left - right, h = H - top - bottom;
    const y = v => top + h - h * v / max;
    const band = w / n;
    xs = labels.map((_, i) => type === 'line' ? left + (n === 1 ? w / 2 : w * i / (n - 1)) : left + band * (i + .5));
    const svg = svgEl('svg', { width, height: H, 'aria-hidden': 'true' });

    for (let v = 0; v <= max; v += step) {
      svg.append(svgEl('line', { x1: left, x2: width - right, y1: y(v), y2: y(v), class: v ? 'grid' : 'axis' }), svgEl('text', { x: left - 8, y: y(v) + 4, 'text-anchor': 'end' }, format(v)));
    }
    const every = Math.ceil(n * 54 / w);
    labels.forEach((l, i) => { if (i % every === 0) svg.append(svgEl('text', { x: xs[i], y: H - 8, 'text-anchor': 'middle' }, l)); });

    const hover = svgEl('g');
    if (type === 'line') {
      series.forEach((s, k) => {
        const pts = s.values.map((v, i) => [xs[i], y(v)]), path = curve(pts), id = `${box.id}-wash${k}`;
        svg.append(svgEl('defs', {}, svgEl('linearGradient', { id, x1: 0, x2: 0, y1: 0, y2: 1 },
          svgEl('stop', { offset: 0, 'stop-color': s.color, 'stop-opacity': .2 }), svgEl('stop', { offset: 1, 'stop-color': s.color, 'stop-opacity': 0 }))),
        svgEl('path', { d: `${path}L${xs[n - 1]},${y(0)}L${xs[0]},${y(0)}Z`, fill: `url(#${id})` }));
      });
      series.forEach(s => svg.append(svgEl('path', { d: curve(s.values.map((v, i) => [xs[i], y(v)])), class: 'line', stroke: s.color })));
      if (series.length === 1 && n <= 12) series[0].values.forEach((v, i) => svg.append(svgEl('circle', { cx: xs[i], cy: y(v), r: 4, class: 'dot', fill: series[0].color })));
      mark = i => hover.replaceChildren(...(i < 0 ? [] : [svgEl('line', { x1: xs[i], x2: xs[i], y1: top, y2: y(0), class: 'cross' }),
        ...series.map(s => svgEl('circle', { cx: xs[i], cy: y(s.values[i]), r: 5, class: 'dot', fill: s.color }))]));
      svg.append(hover);
    } else {
      const bar = Math.min(24, (band * .7 - 2 * (series.length - 1)) / series.length), group = bar * series.length + 2 * (series.length - 1);
      mark = i => hover.replaceChildren(...(i < 0 ? [] : [svgEl('rect', { x: xs[i] - band / 2 + 2, y: top, width: band - 4, height: h, rx: 6, class: 'band' })]));
      svg.append(hover);
      series.forEach((s, k) => s.values.forEach((v, i) => {
        if (!v) return;
        const x = xs[i] - group / 2 + k * (bar + 2), t = y(v), r = Math.min(4, bar / 2, y(0) - t);
        svg.append(svgEl('path', { fill: s.color, d: `M${x},${y(0)}V${t + r}Q${x},${t} ${x + r},${t}H${x + bar - r}Q${x + bar},${t} ${x + bar},${t + r}V${y(0)}Z` }));
      }));
    }
    plot.replaceChildren(svg, tip);
    show(at);
  }

  function show(i) {
    at = i;
    mark(i);
    tip.hidden = i < 0;
    if (i < 0) return;
    tip.replaceChildren(el('div', { class: 'chart-tip-title' }, titles[i]),
      ...series.map(s => { const key = el('i'); key.style.background = s.color; return el('div', {}, key, el('b', {}, format(s.values[i])), ' ' + s.name); }));
    const tw = tip.offsetWidth, right = xs[i] + 14;
    tip.style.left = Math.max(0, right + tw > width ? xs[i] - tw - 14 : right) + 'px';
  }

  plot.addEventListener('pointermove', e => {
    const x = e.clientX - plot.getBoundingClientRect().left;
    const i = xs.reduce((best, v, k) => Math.abs(v - x) < Math.abs(xs[best] - x) ? k : best, 0);
    if (i !== at) show(i);
  });
  plot.addEventListener('pointerleave', () => show(-1));
  plot.addEventListener('blur', () => show(-1));
  plot.addEventListener('keydown', e => {
    const to = { ArrowRight: Math.min(n - 1, at + 1), ArrowLeft: Math.max(0, at - 1), Home: 0, End: n - 1, Escape: -1 }[e.key];
    if (to === undefined) return;
    e.preventDefault();
    show(to);
  });
  new ResizeObserver(() => { if (Math.round(plot.clientWidth) !== width) draw(); }).observe(plot);
  draw();
}
