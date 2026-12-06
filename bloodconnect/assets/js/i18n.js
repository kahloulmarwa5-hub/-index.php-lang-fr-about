/**
 * BloodConnect - Bouira | Client-Side Bilingual Dictionary (FR / AR)
 */
(function (global) {
  'use strict';

  const dict = {
    fr: {
      required: 'Ce champ est obligatoire.',
      invalidEmail: 'Veuillez saisir une adresse e-mail valide.',
      invalidPhone: 'Numéro algérien invalide (ex: 0551234567 ou 026940100).',
      ageRange: 'L\'âge doit être compris entre 18 et 65 ans (aptitude vérifiée par le CTS).',
      passwordLen: 'Le mot de passe doit contenir au moins 8 caractères.',
      passwordMismatch: 'Les mots de passe ne correspondent pas.',
      consentRequired: 'Vous devez accepter le traitement confidentiel de vos données.',
      selectSlot: 'Veuillez sélectionner un créneau horaire disponible.',
      loadingSlots: 'Vérification des créneaux disponibles...',
      slotAvailable: 'Disponible ({left} places)',
      slotFull: 'Complet',
      saving: 'Enregistrement en cours...',
      errorGeneric: 'Une erreur est survenue. Veuillez réessayer.',
      donationsLabel: 'Dons',
      requestsLabel: 'Demandes',
      noChartData: 'Aucune donnée mensuelle disponible pour le moment.'
    },
    ar: {
      required: 'هذا الحقل إلزامي.',
      invalidEmail: 'يرجى إدخال بريد إلكتروني صالح.',
      invalidPhone: 'رقم هاتف جزائري غير صالح (مثال: 0551234567 أو 026940100).',
      ageRange: 'يجب أن يتراوح العمر بين 18 و65 سنة (تُفحص الأهلية في المركز).',
      passwordLen: 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.',
      passwordMismatch: 'كلمتا المرور غير متطابقتين.',
      consentRequired: 'يجب الموافقة على سرية معالجة البيانات للمتابعة.',
      selectSlot: 'يرجى اختيار فترة زمنية متاحة.',
      loadingSlots: 'جاري التحقق من المواعيد المتاحة...',
      slotAvailable: 'متاح ({left} أماكن)',
      slotFull: 'مكتمل',
      saving: 'جاري الحفظ...',
      errorGeneric: 'حدث خطأ غير متوقع. يرجى المحاولة مجدداً.',
      donationsLabel: 'التبرعات',
      requestsLabel: 'الطلبات',
      noChartData: 'لا توجد بيانات شهرية متاحة حالياً.'
    }
  };

  function getLang() {
    return (document.documentElement.getAttribute('lang') === 'ar') ? 'ar' : 'fr';
  }

  function t(key, vars = {}) {
    const lang = getLang();
    let str = (dict[lang] && dict[lang][key]) || key;
    Object.keys(vars).forEach((k) => {
      str = str.replace('{' + k + '}', String(vars[k]));
    });
    return str;
  }

  global.BC_I18N = { getLang, t };
})(window);
