/**
 * Hémolia Admin Console | SVG Monthly & Stock Distribution Charts
 */
(function () {
  'use strict';

  function renderMonthlySvgChart(container, data) {
    if (!container) return;
    if (!Array.isArray(data) || data.length === 0) {
      container.innerHTML = '<p style="color:var(--hm-text-muted);text-align:center;padding:2rem 0;">' + window.BC_I18N.t('noChartData') + '</p>';
      return;
    }

    const width = 680;
    const height = 240;
    const padL = 40;
    const padR = 20;
    const padT = 20;
    const padB = 36;
    const plotW = width - padL - padR;
    const plotH = height - padT - padB;

    const maxVal = Math.max(4, ...data.map((d) => Math.max(Number(d.donations || 0), Number(d.requests || 0))));
    const groupW = plotW / data.length;
    const barW = Math.min(22, groupW * 0.28);

    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('width', '100%');
    svg.setAttribute('height', '240');
    svg.setAttribute('role', 'img');

    for (let i = 0; i <= 4; i++) {
      const y = padT + (plotH * i) / 4;
      const line = document.createElementNS(ns, 'line');
      line.setAttribute('x1', String(padL));
      line.setAttribute('x2', String(width - padR));
      line.setAttribute('y1', String(y));
      line.setAttribute('y2', String(y));
      line.setAttribute('stroke', '#E2E8F0');
      line.setAttribute('stroke-dasharray', '3 3');
      svg.appendChild(line);

      const valLabel = document.createElementNS(ns, 'text');
      valLabel.setAttribute('x', String(padL - 8));
      valLabel.setAttribute('y', String(y + 4));
      valLabel.setAttribute('text-anchor', 'end');
      valLabel.setAttribute('font-size', '11');
      valLabel.setAttribute('fill', '#64748B');
      valLabel.textContent = String(Math.round(maxVal - (maxVal * i) / 4));
      svg.appendChild(valLabel);
    }

    data.forEach((item, idx) => {
      const cx = padL + groupW * idx + groupW / 2;
      const donH = (Number(item.donations || 0) / maxVal) * plotH;
      const reqH = (Number(item.requests || 0) / maxVal) * plotH;

      const rectDon = document.createElementNS(ns, 'rect');
      rectDon.setAttribute('x', String(cx - barW - 3));
      rectDon.setAttribute('y', String(padT + plotH - donH));
      rectDon.setAttribute('width', String(barW));
      rectDon.setAttribute('height', String(Math.max(3, donH)));
      rectDon.setAttribute('rx', '5');
      rectDon.setAttribute('fill', '#C81E32');
      svg.appendChild(rectDon);

      const rectReq = document.createElementNS(ns, 'rect');
      rectReq.setAttribute('x', String(cx + 3));
      rectReq.setAttribute('y', String(padT + plotH - reqH));
      rectReq.setAttribute('width', String(barW));
      rectReq.setAttribute('height', String(Math.max(3, reqH)));
      rectReq.setAttribute('rx', '5');
      rectReq.setAttribute('fill', '#520413');
      rectReq.setAttribute('opacity', '0.78');
      svg.appendChild(rectReq);

      const lbl = document.createElementNS(ns, 'text');
      lbl.setAttribute('x', String(cx));
      lbl.setAttribute('y', String(height - 10));
      lbl.setAttribute('text-anchor', 'middle');
      lbl.setAttribute('font-size', '11');
      lbl.setAttribute('fill', '#475569');
      lbl.textContent = item.month_label;
      svg.appendChild(lbl);
    });

    container.innerHTML = '';
    container.appendChild(svg);
  }

  function renderStockDistributionChart(container, data) {
    if (!container || !Array.isArray(data) || data.length === 0) return;

    const width = 680;
    const height = 220;
    const padL = 36;
    const padR = 16;
    const padT = 18;
    const padB = 32;
    const plotW = width - padL - padR;
    const plotH = height - padT - padB;
    const maxVal = Math.max(20, ...data.map((d) => Number(d.units_available || 0)));
    const barSlot = plotW / data.length;
    const barW = Math.min(34, barSlot * 0.56);

    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('width', '100%');
    svg.setAttribute('height', '220');

    data.forEach((d, idx) => {
      const units = Number(d.units_available || 0);
      const h = (units / maxVal) * plotH;
      const x = padL + barSlot * idx + (barSlot - barW) / 2;
      const y = padT + plotH - h;

      const color = d.computed_status === 'critical'
        ? '#DC2626'
        : (d.computed_status === 'low' ? '#D97706' : (d.computed_status === 'optimal' ? '#0F766E' : '#6D071A'));

      const rect = document.createElementNS(ns, 'rect');
      rect.setAttribute('x', String(x));
      rect.setAttribute('y', String(y));
      rect.setAttribute('width', String(barW));
      rect.setAttribute('height', String(Math.max(4, h)));
      rect.setAttribute('rx', '6');
      rect.setAttribute('fill', color);
      svg.appendChild(rect);

      const val = document.createElementNS(ns, 'text');
      val.setAttribute('x', String(x + barW / 2));
      val.setAttribute('y', String(Math.max(12, y - 5)));
      val.setAttribute('text-anchor', 'middle');
      val.setAttribute('font-size', '11');
      val.setAttribute('font-weight', '700');
      val.setAttribute('fill', '#0F172A');
      val.textContent = String(units);
      svg.appendChild(val);

      const lbl = document.createElementNS(ns, 'text');
      lbl.setAttribute('x', String(x + barW / 2));
      lbl.setAttribute('y', String(height - 10));
      lbl.setAttribute('text-anchor', 'middle');
      lbl.setAttribute('font-size', '12');
      lbl.setAttribute('font-weight', '700');
      lbl.setAttribute('fill', '#334155');
      lbl.textContent = d.code;
      svg.appendChild(lbl);
    });

    container.innerHTML = '';
    container.appendChild(svg);
  }

  document.addEventListener('DOMContentLoaded', () => {
    const chartEl = document.getElementById('monthlyStatsChart');
    if (chartEl && chartEl.dataset.chartJson) {
      try {
        renderMonthlySvgChart(chartEl, JSON.parse(chartEl.dataset.chartJson));
      } catch (e) {}
    }
    const stockChartEl = document.getElementById('stockDistChart');
    if (stockChartEl && stockChartEl.dataset.chartJson) {
      try {
        renderStockDistributionChart(stockChartEl, JSON.parse(stockChartEl.dataset.chartJson));
      } catch (e) {}
    }
  });
})();
