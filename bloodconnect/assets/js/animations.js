/**
 * BloodConnect - Bouira | Accessible Animations, Traveling ECG Pulse, Floating 3D Droplets & Reveals
 */
(function () {
  'use strict';

  const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function initScrollReveals() {
    const elements = document.querySelectorAll('.reveal');
    if (!elements.length) return;

    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
      elements.forEach((el) => el.classList.add('is-visible'));
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.1 });

    elements.forEach((el) => observer.observe(el));
  }

  function animateCounter(el) {
    const target = parseInt(el.dataset.target || el.textContent || '0', 10);
    if (Number.isNaN(target)) return;
    if (prefersReducedMotion || target === 0) {
      el.textContent = String(target);
      return;
    }

    const duration = 1000;
    const start = performance.now();

    function step(now) {
      const progress = Math.min((now - start) / duration, 1);
      const eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = String(Math.round(target * eased));
      if (progress < 1) {
        requestAnimationFrame(step);
      } else {
        el.textContent = String(target);
      }
    }
    requestAnimationFrame(step);
  }

  function initCounters() {
    const counters = document.querySelectorAll('[data-counter]');
    if (!counters.length) return;

    if (!('IntersectionObserver' in window)) {
      counters.forEach(animateCounter);
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          animateCounter(entry.target);
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.25 });

    counters.forEach((el) => observer.observe(el));
  }

  function initProgressBars() {
    const bars = document.querySelectorAll('.progress-fill[data-progress]');
    if (!bars.length) return;

    const applyWidth = (bar) => {
      const pct = Math.max(0, Math.min(100, parseFloat(bar.dataset.progress || '0')));
      bar.style.width = pct + '%';
    };

    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
      bars.forEach(applyWidth);
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          applyWidth(entry.target);
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.15 });

    bars.forEach((bar) => observer.observe(bar));
  }

  /**
   * Synchronize a subtle traveling glowing spark along the hero ECG SVG path
   * with the CSS heart-beat pulse.
   */
  function initEcgPulse() {
    if (prefersReducedMotion) return;
    const ecgPaths = document.querySelectorAll('.ecg-pulse-path');
    if (!ecgPaths.length) return;

    ecgPaths.forEach((path) => {
      const len = typeof path.getTotalLength === 'function' ? path.getTotalLength() : 460;
      const svg = path.closest('svg');
      const spark = svg ? svg.querySelector('.ecg-spark') : null;
      const heart = svg ? svg.closest('.hero-ecg-wrap')?.querySelector('.ecg-heart-badge') : null;

      let startTime = null;
      const cycleMs = 2800;

      function tick(ts) {
        if (!startTime) startTime = ts;
        const elapsed = (ts - startTime) % cycleMs;
        const t = elapsed / cycleMs;

        if (spark && typeof path.getPointAtLength === 'function') {
          const pt = path.getPointAtLength(t * len);
          spark.setAttribute('cx', pt.x.toFixed(1));
          spark.setAttribute('cy', pt.y.toFixed(1));
          spark.style.opacity = (t > 0.04 && t < 0.96) ? '1' : '0';
        }

        if (heart) {
          // Beat right as pulse passes central heart (~46%-58% of cycle)
          const beating = (t >= 0.44 && t <= 0.62);
          heart.classList.toggle('is-beating', beating);
        }

        requestAnimationFrame(tick);
      }

      requestAnimationFrame(tick);
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initScrollReveals();
    initCounters();
    initProgressBars();
    initEcgPulse();
  });
})();
