/**
 * Formester submission handler replacing WordPress Contact Form 7 AJAX on static/PHP builds.
 * Validates fields inline using existing CF7 styles, submits to Formester via fetch,
 * and redirects to the local Thank You page.
 */
(function () {
  var FORM_SELECTOR = 'form[action*="app.formester.com/forms/"]';
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  function initForms(root) {
    (root || document).querySelectorAll(FORM_SELECTOR).forEach(function (form) {
      form.noValidate = true;
    });
  }

  function clearFieldErrors(form) {
    form.querySelectorAll('.wpcf7-not-valid-tip').forEach(function (tip) {
      tip.remove();
    });
    form.querySelectorAll('[aria-invalid="true"]').forEach(function (el) {
      el.setAttribute('aria-invalid', 'false');
      el.classList.remove('wpcf7-not-valid');
    });
  }

  function showFieldError(field, message) {
    field.setAttribute('aria-invalid', 'true');
    field.classList.add('wpcf7-not-valid');
    var wrap = field.closest('.wpcf7-form-control-wrap') || field.parentElement;
    if (!wrap) return;
    var tip = document.createElement('span');
    tip.className = 'wpcf7-not-valid-tip';
    tip.setAttribute('aria-hidden', 'true');
    tip.textContent = message;
    wrap.appendChild(tip);
  }

  function setFormStatus(form, status, message) {
    form.classList.remove('init', 'invalid', 'submitting', 'sent', 'failed');
    form.classList.add(status);
    form.setAttribute('data-status', status);
    var out = form.querySelector('.wpcf7-response-output');
    if (out) {
      out.textContent = message || '';
      out.setAttribute('aria-hidden', message ? 'false' : 'true');
    }
  }

  function validateForm(form) {
    clearFieldErrors(form);
    var firstBad = null;
    var fields = form.querySelectorAll('input:not([type="hidden"]):not([type="submit"]), select, textarea');

    fields.forEach(function (field) {
      if (field.disabled) return;
      var val = (field.value || '').trim();
      var isReq = field.hasAttribute('required') ||
        field.getAttribute('aria-required') === 'true' ||
        field.classList.contains('wpcf7-validates-as-required');
      var err = '';

      if (isReq && !val) {
        err = 'Please fill out this field.';
      } else if (val && (field.type === 'email' || field.classList.contains('wpcf7-validates-as-email')) && !EMAIL_RE.test(val)) {
        err = 'Please enter a valid email address.';
      } else if (val && (field.type === 'tel' || field.classList.contains('wpcf7-validates-as-tel'))) {
        var digits = val.replace(/\D/g, '');
        var minLen = parseInt(field.getAttribute('minlength') || '0', 10);
        if ((minLen && val.length < minLen) || digits.length < 7) {
          err = 'Please enter a valid mobile number.';
        }
      }

      if (err) {
        showFieldError(field, err);
        if (!firstBad) firstBad = field;
      }
    });

    if (firstBad) {
      setFormStatus(form, 'invalid', 'One or more fields have an error. Please check and try again.');
      firstBad.focus();
      return false;
    }
    return true;
  }

  document.addEventListener('input', function (e) {
    var field = e.target;
    if (!field || !field.closest) return;
    var form = field.closest(FORM_SELECTOR);
    if (!form) return;
    if (field.getAttribute('aria-invalid') === 'true') {
      field.setAttribute('aria-invalid', 'false');
      field.classList.remove('wpcf7-not-valid');
      var wrap = field.closest('.wpcf7-form-control-wrap') || field.parentElement;
      var tip = wrap && wrap.querySelector('.wpcf7-not-valid-tip');
      if (tip) tip.remove();
    }
  });

  document.addEventListener('submit', async function (e) {
    var form = e.target && e.target.closest ? e.target.closest(FORM_SELECTOR) : null;
    if (!form) return;

    e.preventDefault();
    e.stopImmediatePropagation();

    if (form.dataset.submitting === '1') return;
    if (!validateForm(form)) return;

    var urlInput = form.querySelector('input[name="page-url"]');
    if (urlInput) urlInput.value = window.location.href;
    var titleInput = form.querySelector('input[name="page-title"]');
    if (titleInput) titleInput.value = document.title;

    var submitBtn = form.querySelector('input[type="submit"], button[type="submit"]');
    var origBtnVal = submitBtn ? (submitBtn.tagName === 'INPUT' ? submitBtn.value : submitBtn.textContent) : '';
    if (submitBtn) {
      submitBtn.disabled = true;
      if (submitBtn.tagName === 'INPUT') {
        submitBtn.value = 'Sending...';
      } else {
        submitBtn.textContent = 'Sending...';
      }
    }

    form.dataset.submitting = '1';
    setFormStatus(form, 'submitting', '');

    try {
      var res = await fetch(form.getAttribute('action'), {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json' },
        redirect: 'manual'
      });

      if (res.ok || res.type === 'opaqueredirect') {
        setFormStatus(form, 'sent', 'Thank you for your message. Redirecting...');
        try {
          form.dispatchEvent(new CustomEvent('wpcf7mailsent', { bubbles: true }));
        } catch (_) {}
        var redirectTarget = form.getAttribute('data-redirect') || '/thank-you/';
        window.location.assign(redirectTarget);
        return;
      }

      throw new Error('HTTP ' + res.status);
    } catch (err) {
      delete form.dataset.submitting;
      if (submitBtn) {
        submitBtn.disabled = false;
        if (submitBtn.tagName === 'INPUT') {
          submitBtn.value = origBtnVal;
        } else {
          submitBtn.textContent = origBtnVal;
        }
      }
      setFormStatus(form, 'failed', 'There was an error trying to send your message. Please try again later.');
    }
  }, true);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initForms(document); });
  } else {
    initForms(document);
  }

  if (window.jQuery) {
    window.jQuery(document).on('elementor/popup/show', function () {
      initForms(document);
    });
  }
})();
