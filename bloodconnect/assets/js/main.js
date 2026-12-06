/**
 * BloodConnect Bouira | Core UI Navigation, Dropdowns, Language Switcher & Modals
 */
(function (global) {
  'use strict';

  function getBaseUrl() {
    const meta = document.querySelector('meta[name="bc-base-url"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="bc-csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function initLucide() {
    if (global.lucide && typeof global.lucide.createIcons === 'function') {
      global.lucide.createIcons();
    }
  }

  function initNavigation() {
    const toggle = document.getElementById('navToggle');
    const menu = document.getElementById('primaryNav');
    if (toggle && menu) {
      toggle.addEventListener('click', () => {
        const isOpen = menu.classList.toggle('open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      });
    }

    // Dropdown toggles (Services / Infos)
    const dropdowns = document.querySelectorAll('.nav-dropdown');
    dropdowns.forEach((dd) => {
      const btn = dd.querySelector('.nav-dropdown-toggle');
      if (!btn) return;
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const wasOpen = dd.classList.contains('open');
        dropdowns.forEach((other) => {
          other.classList.remove('open');
          const b = other.querySelector('.nav-dropdown-toggle');
          if (b) b.setAttribute('aria-expanded', 'false');
        });
        if (!wasOpen) {
          dd.classList.add('open');
          btn.setAttribute('aria-expanded', 'true');
        }
      });
    });

    document.addEventListener('click', (e) => {
      dropdowns.forEach((dd) => {
        if (!dd.contains(e.target)) {
          dd.classList.remove('open');
          const b = dd.querySelector('.nav-dropdown-toggle');
          if (b) b.setAttribute('aria-expanded', 'false');
        }
      });
    });

    // Close mobile nav on anchor click
    if (menu) {
      menu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
          menu.classList.remove('open');
          if (toggle) toggle.setAttribute('aria-expanded', 'false');
        });
      });
    }

    const adminToggle = document.getElementById('adminSidebarToggle');
    const adminSidebar = document.getElementById('adminSidebar');
    if (adminToggle && adminSidebar) {
      adminToggle.addEventListener('click', () => {
        adminSidebar.classList.toggle('open');
      });
    }
  }

  function initLanguageSwitcher() {
    const buttons = document.querySelectorAll('[data-switch-lang]');
    buttons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetLang = btn.getAttribute('data-switch-lang');
        if (targetLang !== 'fr' && targetLang !== 'ar') return;
        const url = new URL(window.location.href);
        url.searchParams.set('lang', targetLang);
        window.location.href = url.toString();
      });
    });
  }

  function initModals() {
    document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
      trigger.addEventListener('click', () => {
        const id = trigger.getAttribute('data-modal-open');
        const modal = document.getElementById(id);
        if (modal) modal.classList.add('open');
      });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const backdrop = btn.closest('.bc-modal-backdrop');
        if (backdrop) backdrop.classList.remove('open');
      });
    });

    document.querySelectorAll('.bc-modal-backdrop').forEach((backdrop) => {
      backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) backdrop.classList.remove('open');
      });
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.bc-modal-backdrop.open').forEach((m) => m.classList.remove('open'));
        document.querySelectorAll('.nav-dropdown.open').forEach((dd) => dd.classList.remove('open'));
      }
    });
  }

  function initFlashClose() {
    document.querySelectorAll('[data-dismiss-alert]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const alert = btn.closest('.alert');
        if (alert) alert.remove();
      });
    });
  }

  async function apiPost(endpoint, payload) {
    const res = await fetch(getBaseUrl() + '/' + endpoint.replace(/^\/+/, ''), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': getCsrfToken()
      },
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (!res.ok) {
      throw new Error(data.message || global.BC_I18N.t('errorGeneric'));
    }
    return data;
  }

  document.addEventListener('DOMContentLoaded', () => {
    initLucide();
    initNavigation();
    initLanguageSwitcher();
    initModals();
    initFlashClose();
  });

  global.BC_CORE = { getBaseUrl, getCsrfToken, apiPost, initLucide };
})(window);
