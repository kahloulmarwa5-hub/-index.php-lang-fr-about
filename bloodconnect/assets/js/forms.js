/**
 * BloodConnect - Bouira | Client-Side Validation & Real-Time Appointment Slot Checker
 */
(function () {
  'use strict';

  function setFieldError(input, message) {
    const group = input.closest('.form-group');
    if (!group) return;
    input.classList.toggle('is-invalid', Boolean(message));
    const errEl = group.querySelector('.field-error');
    if (errEl) errEl.textContent = message || '';
  }

  function isAlgerianPhoneValid(phone) {
    const clean = phone.replace(/[^\d+]/g, '');
    let norm = clean;
    if (norm.startsWith('+213')) norm = '0' + norm.slice(4);
    else if (norm.startsWith('00213')) norm = '0' + norm.slice(5);
    return /^(0[567]\d{8}|0[234]\d{7})$/.test(norm);
  }

  function attachSubmitLoading(form) {
    const btn = form.querySelector('button[type="submit"]');
    if (!btn) return;
    btn.disabled = true;
    btn.dataset.originalHtml = btn.innerHTML;
    btn.innerHTML = '<span class="spinner" aria-hidden="true"></span> ' + window.BC_I18N.t('saving');
  }

  function initDonorRegistrationForm() {
    const form = document.getElementById('donorRegisterForm');
    if (!form) return;

    // Wilaya -> toggle Bouira municipality datalist vs free text hint
    const wilayaSelect = form.querySelector('#wilaya_code');
    const muniInput = form.querySelector('#municipality');
    if (wilayaSelect && muniInput) {
      wilayaSelect.addEventListener('change', () => {
        if (wilayaSelect.value === '10') {
          muniInput.setAttribute('list', 'bouiraMunicipalitiesList');
        } else {
          muniInput.removeAttribute('list');
        }
      });
    }

    form.addEventListener('submit', (e) => {
      let valid = true;
      const t = window.BC_I18N.t;

      form.querySelectorAll('[data-required]').forEach((field) => {
        if (!field.value.trim()) {
          setFieldError(field, t('required'));
          valid = false;
        } else {
          setFieldError(field, '');
        }
      });

      const email = form.querySelector('#email');
      if (email && email.value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        setFieldError(email, t('invalidEmail'));
        valid = false;
      }

      const phone = form.querySelector('#phone');
      if (phone && phone.value.trim() && !isAlgerianPhoneValid(phone.value)) {
        setFieldError(phone, t('invalidPhone'));
        valid = false;
      }

      const dob = form.querySelector('#date_of_birth');
      if (dob && dob.value) {
        const birth = new Date(dob.value + 'T00:00:00');
        const today = new Date();
        let age = today.getFullYear() - birth.getFullYear();
        const m = today.getMonth() - birth.getMonth();
        if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
        if (Number.isNaN(age) || age < 18 || age > 65) {
          setFieldError(dob, t('ageRange'));
          valid = false;
        }
      }

      const pwd = form.querySelector('#password');
      const pwdConfirm = form.querySelector('#password_confirm');
      if (pwd && pwd.value.length < 8) {
        setFieldError(pwd, t('passwordLen'));
        valid = false;
      }
      if (pwd && pwdConfirm && pwd.value !== pwdConfirm.value) {
        setFieldError(pwdConfirm, t('passwordMismatch'));
        valid = false;
      }

      const consent = form.querySelector('#privacy_consent');
      if (consent && !consent.checked) {
        const group = consent.closest('.form-group');
        const err = group ? group.querySelector('.field-error') : null;
        if (err) err.textContent = t('consentRequired');
        valid = false;
      } else if (consent) {
        const group = consent.closest('.form-group');
        const err = group ? group.querySelector('.field-error') : null;
        if (err) err.textContent = '';
      }

      if (!valid) {
        e.preventDefault();
        return;
      }
      attachSubmitLoading(form);
    });
  }

  function initBloodRequestForm() {
    const form = document.getElementById('bloodRequestForm');
    if (!form) return;

    form.addEventListener('submit', (e) => {
      let valid = true;
      const t = window.BC_I18N.t;

      form.querySelectorAll('[data-required]').forEach((field) => {
        if (!field.value.trim()) {
          setFieldError(field, t('required'));
          valid = false;
        } else {
          setFieldError(field, '');
        }
      });

      const phone = form.querySelector('#contact_phone');
      if (phone && phone.value.trim() && !isAlgerianPhoneValid(phone.value)) {
        setFieldError(phone, t('invalidPhone'));
        valid = false;
      }

      if (!valid) {
        e.preventDefault();
        return;
      }
      attachSubmitLoading(form);
    });
  }

  function initAppointmentForm() {
    const form = document.getElementById('appointmentForm');
    if (!form) return;

    const dateInput = form.querySelector('#appointment_date');
    const slotsContainer = document.getElementById('slotsContainer');
    const selectedSlotInput = form.querySelector('#time_slot');

    async function loadSlots(dateVal) {
      if (!dateVal || !slotsContainer) return;
      slotsContainer.innerHTML = '<div class="badge badge-neutral">' + window.BC_I18N.t('loadingSlots') + '</div>';

      try {
        const url = window.BC_CORE.getBaseUrl() + '/api/appointments.php?action=slots&date=' + encodeURIComponent(dateVal);
        const res = await fetch(url);
        const data = await res.json();
        if (!data.success || !Array.isArray(data.slots)) {
          slotsContainer.innerHTML = '';
          return;
        }

        slotsContainer.innerHTML = '';
        data.slots.forEach((slot) => {
          const label = document.createElement('label');
          label.className = 'slot-option' + (slot.available ? '' : ' disabled');
          if (selectedSlotInput && selectedSlotInput.value === slot.time && slot.available) {
            label.classList.add('selected');
          }

          const radio = document.createElement('input');
          radio.type = 'radio';
          radio.name = '_slot_picker';
          radio.value = slot.time;
          radio.disabled = !slot.available;
          radio.checked = (selectedSlotInput && selectedSlotInput.value === slot.time && slot.available);

          const strong = document.createElement('strong');
          strong.textContent = slot.time;

          const small = document.createElement('small');
          small.textContent = slot.available
            ? window.BC_I18N.t('slotAvailable', { left: slot.remaining })
            : window.BC_I18N.t('slotFull');

          label.appendChild(radio);
          label.appendChild(strong);
          label.appendChild(small);

          if (slot.available) {
            label.addEventListener('click', () => {
              slotsContainer.querySelectorAll('.slot-option').forEach((el) => el.classList.remove('selected'));
              label.classList.add('selected');
              if (selectedSlotInput) selectedSlotInput.value = slot.time;
              const slotErr = document.getElementById('slotError');
              if (slotErr) slotErr.textContent = '';
            });
          }
          slotsContainer.appendChild(label);
        });
      } catch (err) {
        slotsContainer.innerHTML = '';
      }
    }

    if (dateInput) {
      dateInput.addEventListener('change', () => {
        if (selectedSlotInput) selectedSlotInput.value = '';
        loadSlots(dateInput.value);
      });
      if (dateInput.value) {
        loadSlots(dateInput.value);
      }
    }

    form.addEventListener('submit', (e) => {
      let valid = true;
      const t = window.BC_I18N.t;

      form.querySelectorAll('[data-required]').forEach((field) => {
        if (!field.value.trim()) {
          setFieldError(field, t('required'));
          valid = false;
        } else {
          setFieldError(field, '');
        }
      });

      const phone = form.querySelector('#visitor_phone');
      if (phone && phone.value.trim() && !isAlgerianPhoneValid(phone.value)) {
        setFieldError(phone, t('invalidPhone'));
        valid = false;
      }

      if (selectedSlotInput && !selectedSlotInput.value) {
        const slotErr = document.getElementById('slotError');
        if (slotErr) slotErr.textContent = t('selectSlot');
        valid = false;
      }

      if (!valid) {
        e.preventDefault();
        return;
      }
      attachSubmitLoading(form);
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initDonorRegistrationForm();
    initBloodRequestForm();
    initAppointmentForm();
  });
})();
