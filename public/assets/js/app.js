/**
 * Sistem Manajemen Inventaris Barang — Interaksi UI Global (Vanilla JS, CSP 'self')
 * Acuan: DESIGN.md v2.0 & AGENTS.md §4
 */
(function () {
  'use strict';

  var SIDEBAR_STORAGE_KEY = 'aldo_inv_sidebar_collapsed';
  var DESKTOP_BREAKPOINT = 1024;

  function safeStorageGet(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (e) {
      return null;
    }
  }

  function safeStorageSet(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch (e) {
      // Abaikan jika penyimpanan lokal dibatasi browser
    }
  }

  function initSidebar() {
    var shell = document.querySelector('[data-app-shell]');
    var sidebar = document.getElementById('app-sidebar');
    var collapseBtn = document.querySelector('[data-sidebar-collapse]');
    var openBtn = document.querySelector('[data-sidebar-open]');
    var closeBtn = document.querySelector('[data-sidebar-close]');
    var backdrop = document.querySelector('[data-sidebar-backdrop]');

    if (!shell || !sidebar) {
      return;
    }

    function applyCollapsedState(collapsed) {
      shell.classList.toggle('is-sidebar-collapsed', collapsed);
      if (collapseBtn) {
        collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        collapseBtn.setAttribute(
          'aria-label',
          collapsed ? 'Bentangkan menu samping' : 'Ciutkan menu samping'
        );
      }
    }

    if (safeStorageGet(SIDEBAR_STORAGE_KEY) === '1') {
      applyCollapsedState(true);
    }

    if (collapseBtn) {
      collapseBtn.addEventListener('click', function () {
        var nextCollapsed = !shell.classList.contains('is-sidebar-collapsed');
        applyCollapsedState(nextCollapsed);
        safeStorageSet(SIDEBAR_STORAGE_KEY, nextCollapsed ? '1' : '0');
      });
    }

    function openDrawer() {
      sidebar.classList.add('is-open');
      if (backdrop) {
        backdrop.hidden = false;
        backdrop.classList.add('is-open');
      }
      if (openBtn) {
        openBtn.setAttribute('aria-expanded', 'true');
      }
      document.body.style.overflow = 'hidden';

      var focusTarget = closeBtn || sidebar.querySelector('a, button');
      if (focusTarget) {
        focusTarget.focus();
      }
    }

    function closeDrawer(restoreFocus) {
      if (!sidebar.classList.contains('is-open')) {
        return;
      }

      sidebar.classList.remove('is-open');
      if (backdrop) {
        backdrop.classList.remove('is-open');
        backdrop.hidden = true;
      }
      if (openBtn) {
        openBtn.setAttribute('aria-expanded', 'false');
      }
      document.body.style.overflow = '';

      if (restoreFocus && openBtn) {
        openBtn.focus();
      }
    }

    if (openBtn) {
      openBtn.addEventListener('click', openDrawer);
    }

    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        closeDrawer(true);
      });
    }

    if (backdrop) {
      backdrop.addEventListener('click', function () {
        closeDrawer(true);
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
        closeDrawer(true);
      }
    });

    window.addEventListener('resize', function () {
      if (window.innerWidth >= DESKTOP_BREAKPOINT) {
        closeDrawer(false);
      }
    });
  }

  function initFlashMessages() {
    var items = document.querySelectorAll('[data-flash-item]');

    items.forEach(function (item) {
      var closeBtn = item.querySelector('[data-flash-close]');
      var type = item.getAttribute('data-flash-type');
      var delayAttr = item.getAttribute('data-flash-autodismiss');
      var delay = delayAttr ? parseInt(delayAttr, 10) : 0;
      var timerId = null;

      function dismiss() {
        if (timerId !== null) {
          window.clearTimeout(timerId);
          timerId = null;
        }
        if (item.parentNode) {
          item.parentNode.removeChild(item);
        }
      }

      if (closeBtn) {
        closeBtn.addEventListener('click', dismiss);
      }

      // Hanya pesan sukses yang dapat menutup otomatis; error/warning tetap bertahan
      if (type === 'success' && delay > 0) {
        var startTimer = function () {
          if (timerId !== null) {
            window.clearTimeout(timerId);
          }
          timerId = window.setTimeout(dismiss, delay);
        };

        var pauseTimer = function () {
          if (timerId !== null) {
            window.clearTimeout(timerId);
            timerId = null;
          }
        };

        startTimer();
        item.addEventListener('mouseenter', pauseTimer);
        item.addEventListener('mouseleave', startTimer);
        item.addEventListener('focusin', pauseTimer);
        item.addEventListener('focusout', function (event) {
          if (!item.contains(event.relatedTarget)) {
            startTimer();
          }
        });
      }
    });
  }

  function initPasswordToggles() {
    var toggles = document.querySelectorAll('[data-password-toggle]');

    toggles.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var targetId = btn.getAttribute('data-password-target');
        var input = targetId ? document.getElementById(targetId) : null;

        if (!input) {
          var group = btn.closest('.input-group');
          input = group ? group.querySelector('input') : null;
        }

        if (!input) {
          return;
        }

        var showPassword = input.type === 'password';
        input.type = showPassword ? 'text' : 'password';
        btn.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        btn.setAttribute(
          'aria-label',
          showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'
        );

        var eyeIcon = btn.querySelector('[data-icon-eye]');
        var eyeOffIcon = btn.querySelector('[data-icon-eye-off]');
        if (eyeIcon && eyeOffIcon) {
          eyeIcon.hidden = showPassword;
          eyeOffIcon.hidden = !showPassword;
        }
      });
    });
  }

  function initDialogs() {
    var openers = document.querySelectorAll('[data-dialog-open]');

    openers.forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        var dialogId = trigger.getAttribute('data-dialog-open');
        var dialog = dialogId ? document.getElementById(dialogId) : null;

        if (!dialog || typeof dialog.showModal !== 'function') {
          return;
        }

        var titleText = trigger.getAttribute('data-dialog-title');
        var messageText = trigger.getAttribute('data-dialog-message');
        var actionUrl = trigger.getAttribute('data-dialog-action');
        var methodValue = trigger.getAttribute('data-dialog-method');
        var confirmLabel = trigger.getAttribute('data-dialog-confirm-label');
        var confirmVariant = trigger.getAttribute('data-dialog-confirm-variant');

        var titleTarget = dialog.querySelector('[data-dialog-title-target]');
        if (titleText && titleTarget) {
          titleTarget.textContent = titleText;
        }

        var messageTarget = dialog.querySelector('[data-dialog-message-target]');
        if (messageText && messageTarget) {
          messageTarget.textContent = messageText;
        }

        var form = dialog.querySelector('form');
        if (form && actionUrl) {
          form.setAttribute('action', actionUrl);
        }

        if (form && methodValue) {
          var methodInput = form.querySelector('input[name="_method"]');
          if (methodInput) {
            methodInput.value = methodValue;
          }
        }

        var confirmBtn = dialog.querySelector('[data-dialog-confirm-btn]');
        if (confirmBtn) {
          if (confirmLabel) {
            confirmBtn.textContent = confirmLabel;
          }
          if (confirmVariant === 'danger') {
            confirmBtn.classList.remove('btn--dark');
            confirmBtn.classList.add('btn--danger');
          } else if (confirmVariant === 'dark') {
            confirmBtn.classList.remove('btn--danger');
            confirmBtn.classList.add('btn--dark');
          }
        }

        dialog.showModal();
      });
    });

    var dialogs = document.querySelectorAll('dialog.modal-dialog');
    dialogs.forEach(function (dialog) {
      var closeButtons = dialog.querySelectorAll('[data-dialog-close]');
      closeButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
          dialog.close();
        });
      });

      dialog.addEventListener('click', function (event) {
        if (event.target === dialog) {
          dialog.close();
        }
      });
    });
  }

  function initDoubleSubmitProtection() {
    var forms = document.querySelectorAll('form');

    forms.forEach(function (form) {
      var method = (form.getAttribute('method') || 'GET').toUpperCase();
      if (method !== 'POST' && form.getAttribute('data-prevent-double-submit') !== 'true') {
        return;
      }

      if (form.getAttribute('data-allow-resubmit') === 'true') {
        return;
      }

      form.addEventListener('submit', function (event) {
        if (event.defaultPrevented) {
          return;
        }

        if (form.dataset.submitting === '1') {
          event.preventDefault();
          return;
        }

        form.dataset.submitting = '1';
        var submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        submitButtons.forEach(function (btn) {
          if (btn.disabled) {
            return;
          }
          btn.disabled = true;
          btn.setAttribute('aria-disabled', 'true');

          if (btn.tagName === 'BUTTON' && !btn.classList.contains('btn-icon')) {
            btn.dataset.originalHtml = btn.innerHTML;
            var loadingText = btn.getAttribute('data-loading-text') || 'Memproses...';
            btn.textContent = loadingText;
          }
        });
      });
    });

    window.addEventListener('pageshow', function () {
      forms.forEach(function (form) {
        delete form.dataset.submitting;
        var submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        submitButtons.forEach(function (btn) {
          btn.disabled = false;
          btn.removeAttribute('aria-disabled');
          if (btn.dataset.originalHtml) {
            btn.innerHTML = btn.dataset.originalHtml;
            delete btn.dataset.originalHtml;
          }
        });
      });
    });
  }

  function initUtilityActions() {
    var autoSubmitSelects = document.querySelectorAll('[data-auto-submit]');
    autoSubmitSelects.forEach(function (select) {
      select.addEventListener('change', function () {
        if (select.form) {
          select.form.submit();
        }
      });
    });

    var printButtons = document.querySelectorAll('[data-print-trigger]');
    printButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        window.print();
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initSidebar();
    initFlashMessages();
    initPasswordToggles();
    initDialogs();
    initDoubleSubmitProtection();
    initUtilityActions();
  });
})();
