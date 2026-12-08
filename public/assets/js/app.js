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

  function initDashboardTrendChart() {
    var widget = document.querySelector('[data-trend-widget]');
    if (!widget) {
      return;
    }

    var svgNS = 'http://www.w3.org/2000/svg';
    var svg = widget.querySelector('[data-trend-svg]');
    var readout = widget.querySelector('[data-trend-readout]');
    var subtitleEl = widget.querySelector('[data-trend-subtitle]');
    var tableBody = widget.querySelector('[data-trend-table-body]');
    var periodLinks = widget.querySelectorAll('[data-trend-period]');
    var kategoriSelect = widget.querySelector('[data-trend-kategori]');
    var hiddenPeriodInput = widget.querySelector('[data-trend-hidden-period]');

    var endpoint = widget.getAttribute('data-trend-endpoint') || '/dashboard';
    var recentType = widget.getAttribute('data-trend-recent-type') || 'all';
    var currentTrend = null;

    try {
      currentTrend = JSON.parse(widget.getAttribute('data-trend-payload') || '{}');
    } catch (e) {
      currentTrend = null;
    }

    if (!currentTrend || !Array.isArray(currentTrend.series)) {
      return;
    }

    var SVG_W = 720;
    var SVG_H = 260;
    var PAD_L = 48;
    var PAD_R = 22;
    var PAD_T = 18;
    var PAD_B = 36;
    var PLOT_W = SVG_W - PAD_L - PAD_R;
    var PLOT_H = SVG_H - PAD_T - PAD_B;
    var DEFAULT_READOUT = 'Arahkan kursor atau fokus pada titik grafik untuk melihat rincian periode.';

    function formatInt(val) {
      var num = parseInt(val, 10);
      if (isNaN(num)) {
        num = 0;
      }
      return num.toLocaleString('id-ID');
    }

    function formatShortDate(isoDate) {
      if (!isoDate || typeof isoDate !== 'string') {
        return '—';
      }
      var parts = isoDate.split('-');
      if (parts.length !== 3) {
        return isoDate;
      }
      var months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
      var monthIdx = parseInt(parts[1], 10) - 1;
      var day = parts[2];
      var monthLabel = months[monthIdx] || parts[1];
      return day + ' ' + monthLabel + ' ' + parts[0];
    }

    function computeNiceMax(series) {
      var maxVal = 10;
      series.forEach(function (pt) {
        maxVal = Math.max(maxVal, parseInt(pt.masuk_unit, 10) || 0, parseInt(pt.keluar_unit, 10) || 0);
      });
      var stepBase = Math.max(1, Math.ceil(maxVal / 4));
      var magnitude = Math.pow(10, Math.max(0, Math.floor(Math.log10(stepBase))));
      var niceStep = Math.ceil(stepBase / magnitude) * magnitude;
      return Math.max(4, niceStep * 4);
    }

    function computeGeometry(series) {
      var niceMax = computeNiceMax(series);
      var count = series.length;
      var coords = series.map(function (pt, idx) {
        var x = count <= 1 ? PAD_L + PLOT_W / 2 : PAD_L + (idx / (count - 1)) * PLOT_W;
        var mVal = Math.max(0, parseInt(pt.masuk_unit, 10) || 0);
        var kVal = Math.max(0, parseInt(pt.keluar_unit, 10) || 0);
        var ym = PAD_T + (1 - Math.min(1, mVal / niceMax)) * PLOT_H;
        var yk = PAD_T + (1 - Math.min(1, kVal / niceMax)) * PLOT_H;
        return { x: x, ym: ym, yk: yk, pt: pt };
      });
      return { niceMax: niceMax, coords: coords };
    }

    function showTooltip(index) {
      if (!svg || !currentTrend || !Array.isArray(currentTrend.series)) {
        return;
      }
      var pt = currentTrend.series[index];
      if (!pt) {
        return;
      }

      var geom = computeGeometry(currentTrend.series);
      var coord = geom.coords[index];
      if (!coord) {
        return;
      }

      var tooltip = svg.querySelector('[data-trend-tooltip]');
      var tLabel = svg.querySelector('[data-tooltip-label]');
      var tMasuk = svg.querySelector('[data-tooltip-masuk]');
      var tKeluar = svg.querySelector('[data-tooltip-keluar]');

      var mUnit = parseInt(pt.masuk_unit, 10) || 0;
      var kUnit = parseInt(pt.keluar_unit, 10) || 0;
      var mTrx = parseInt(pt.masuk_transaksi, 10) || 0;
      var kTrx = parseInt(pt.keluar_transaksi, 10) || 0;

      if (tLabel) {
        tLabel.textContent = String(pt.label || '');
      }
      if (tMasuk) {
        tMasuk.textContent = 'Masuk: +' + formatInt(mUnit) + ' unit (' + formatInt(mTrx) + ' dok)';
      }
      if (tKeluar) {
        tKeluar.textContent = 'Keluar: -' + formatInt(kUnit) + ' unit (' + formatInt(kTrx) + ' dok)';
      }

      if (tooltip) {
        var boxW = 176;
        var boxH = 66;
        var tx = coord.x + 12;
        if (tx + boxW > SVG_W - 8) {
          tx = coord.x - boxW - 12;
        }
        tx = Math.max(8, tx);

        var minY = Math.min(coord.ym, coord.yk);
        var ty = Math.max(PAD_T, Math.min(PAD_T + PLOT_H - boxH, minY - 24));

        tooltip.setAttribute('transform', 'translate(' + tx.toFixed(1) + ', ' + ty.toFixed(1) + ')');
        tooltip.removeAttribute('hidden');
      }

      if (readout) {
        readout.textContent =
          String(pt.label || '') +
          ' — Masuk: +' + formatInt(mUnit) + ' unit (' + formatInt(mTrx) + ' dok) · ' +
          'Keluar: -' + formatInt(kUnit) + ' unit (' + formatInt(kTrx) + ' dok)';
      }

      var groups = svg.querySelectorAll('.trend-point-group');
      groups.forEach(function (g) {
        g.classList.toggle('is-active', g.getAttribute('data-trend-idx') === String(index));
      });
    }

    function hideTooltip() {
      if (!svg) {
        return;
      }
      var tooltip = svg.querySelector('[data-trend-tooltip]');
      if (tooltip) {
        tooltip.setAttribute('hidden', '');
      }
      var groups = svg.querySelectorAll('.trend-point-group');
      groups.forEach(function (g) {
        g.classList.remove('is-active');
      });
      if (readout) {
        readout.textContent = DEFAULT_READOUT;
      }
    }

    function bindPointListeners() {
      if (!svg) {
        return;
      }
      var groups = svg.querySelectorAll('[data-trend-idx]');
      groups.forEach(function (group) {
        var idx = parseInt(group.getAttribute('data-trend-idx'), 10);
        group.addEventListener('mouseenter', function () {
          showTooltip(idx);
        });
        group.addEventListener('focus', function () {
          showTooltip(idx);
        });
        group.addEventListener('click', function () {
          showTooltip(idx);
        });
        group.addEventListener('mouseleave', hideTooltip);
        group.addEventListener('blur', hideTooltip);
      });
    }

    function svgEl(tag, attrs, text) {
      var el = document.createElementNS(svgNS, tag);
      if (attrs) {
        Object.keys(attrs).forEach(function (k) {
          el.setAttribute(k, String(attrs[k]));
        });
      }
      if (typeof text === 'string') {
        el.textContent = text;
      }
      return el;
    }

    function renderTrendData(trend) {
      currentTrend = trend;
      var series = Array.isArray(trend.series) ? trend.series : [];

      if (subtitleEl) {
        subtitleEl.textContent = '';
        subtitleEl.appendChild(document.createTextNode(
          'Periode ' + formatShortDate(trend.start_date) + ' – ' + formatShortDate(trend.end_date) + ' · Masuk: '
        ));
        var strongIn = document.createElement('strong');
        strongIn.textContent = '+' + formatInt(trend.totals ? trend.totals.masuk_unit : 0);
        subtitleEl.appendChild(strongIn);
        subtitleEl.appendChild(document.createTextNode(' unit · Keluar: '));
        var strongOut = document.createElement('strong');
        strongOut.textContent = '-' + formatInt(trend.totals ? trend.totals.keluar_unit : 0);
        subtitleEl.appendChild(strongOut);
        subtitleEl.appendChild(document.createTextNode(' unit'));
      }

      if (tableBody) {
        tableBody.textContent = '';
        series.forEach(function (row) {
          var tr = document.createElement('tr');
          var mUnit = parseInt(row.masuk_unit, 10) || 0;
          var kUnit = parseInt(row.keluar_unit, 10) || 0;
          var net = mUnit - kUnit;

          var cells = [
            { text: String(row.label || ''), cls: 'text-strong' },
            { text: '+' + formatInt(mUnit), cls: 'text-right tabular-nums text-positive' },
            { text: formatInt(row.masuk_transaksi || 0), cls: 'text-right tabular-nums' },
            { text: '-' + formatInt(kUnit), cls: 'text-right tabular-nums text-danger' },
            { text: formatInt(row.keluar_transaksi || 0), cls: 'text-right tabular-nums' },
            { text: (net > 0 ? '+' : '') + formatInt(net), cls: 'text-right tabular-nums text-strong' }
          ];

          cells.forEach(function (c) {
            var td = document.createElement('td');
            td.className = c.cls;
            td.textContent = c.text;
            tr.appendChild(td);
          });
          tableBody.appendChild(tr);
        });
      }

      if (!svg || series.length === 0) {
        return;
      }

      var geom = computeGeometry(series);
      var niceMax = geom.niceMax;
      var coords = geom.coords;

      var gridGroup = svg.querySelector('[data-trend-grid]');
      var pathsGroup = svg.querySelector('[data-trend-paths]');
      var pointsGroup = svg.querySelector('[data-trend-points]');

      if (gridGroup) {
        gridGroup.textContent = '';
        for (var g = 0; g <= 4; g += 1) {
          var tickVal = Math.round((niceMax / 4) * g);
          var gy = PAD_T + (1 - Math.min(1, tickVal / niceMax)) * PLOT_H;
          gridGroup.appendChild(svgEl('line', {
            'class': 'trend-grid-line',
            x1: PAD_L,
            y1: gy.toFixed(2),
            x2: SVG_W - PAD_R,
            y2: gy.toFixed(2)
          }));
          gridGroup.appendChild(svgEl('text', {
            'class': 'trend-axis-label tabular-nums',
            x: PAD_L - 8,
            y: (gy + 4).toFixed(2),
            'text-anchor': 'end'
          }, formatInt(tickVal)));
        }
      }

      var buildLine = function (key) {
        return coords.map(function (c, i) {
          return (i === 0 ? 'M ' : 'L ') + c.x.toFixed(2) + ' ' + c[key].toFixed(2);
        }).join(' ');
      };

      var masukLine = buildLine('ym');
      var keluarLine = buildLine('yk');
      var baseY = (PAD_T + PLOT_H).toFixed(2);
      var masukArea = coords.length > 0
        ? masukLine + ' L ' + coords[coords.length - 1].x.toFixed(2) + ' ' + baseY +
          ' L ' + coords[0].x.toFixed(2) + ' ' + baseY + ' Z'
        : '';

      if (pathsGroup) {
        pathsGroup.textContent = '';
        if (masukArea !== '') {
          pathsGroup.appendChild(svgEl('path', {
            'class': 'trend-area-masuk',
            d: masukArea,
            fill: 'url(#trend-masuk-grad)'
          }));
        }
        pathsGroup.appendChild(svgEl('path', {
          'class': 'trend-line-masuk',
          d: masukLine,
          fill: 'none'
        }));
        pathsGroup.appendChild(svgEl('path', {
          'class': 'trend-line-keluar',
          d: keluarLine,
          fill: 'none'
        }));
      }

      if (pointsGroup) {
        pointsGroup.textContent = '';
        coords.forEach(function (c, idx) {
          var pt = c.pt;
          var cx = c.x.toFixed(2);
          var ym = c.ym.toFixed(2);
          var yk = c.yk.toFixed(2);
          var lbl = String(pt.label || '');
          var mUnit = parseInt(pt.masuk_unit, 10) || 0;
          var kUnit = parseInt(pt.keluar_unit, 10) || 0;
          var mTrx = parseInt(pt.masuk_transaksi, 10) || 0;
          var kTrx = parseInt(pt.keluar_transaksi, 10) || 0;

          pointsGroup.appendChild(svgEl('text', {
            'class': 'trend-axis-label',
            x: cx,
            y: SVG_H - 10,
            'text-anchor': 'middle'
          }, lbl));

          var pGroup = svgEl('g', {
            'class': 'trend-point-group',
            tabindex: '0',
            role: 'button',
            'aria-label': lbl + ': Barang Masuk ' + formatInt(mUnit) + ' unit (' + formatInt(mTrx) + ' dokumen), Barang Keluar ' + formatInt(kUnit) + ' unit (' + formatInt(kTrx) + ' dokumen)',
            'data-trend-idx': String(idx)
          });

          pGroup.appendChild(svgEl('line', {
            'class': 'trend-guide-line',
            x1: cx,
            y1: PAD_T,
            x2: cx,
            y2: PAD_T + PLOT_H
          }));
          pGroup.appendChild(svgEl('circle', {
            'class': 'trend-dot-keluar',
            cx: cx,
            cy: yk,
            r: '4'
          }));
          pGroup.appendChild(svgEl('circle', {
            'class': 'trend-dot-masuk',
            cx: cx,
            cy: ym,
            r: '4.5'
          }));
          pGroup.appendChild(svgEl('rect', {
            'class': 'trend-hit-area',
            x: (c.x - 18).toFixed(2),
            y: PAD_T,
            width: '36',
            height: PLOT_H
          }));

          pointsGroup.appendChild(pGroup);
        });
      }

      hideTooltip();
      bindPointListeners();
    }

    function updatePeriodButtons(activePeriod) {
      periodLinks.forEach(function (link) {
        var isMatch = link.getAttribute('data-trend-period') === activePeriod;
        link.classList.toggle('is-active', isMatch);
        if (isMatch) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });
      if (hiddenPeriodInput) {
        hiddenPeriodInput.value = activePeriod;
      }
    }

    function buildFilterUrl(periodVal, katVal) {
      var params = new URLSearchParams();
      if (periodVal) {
        params.set('period', periodVal);
      }
      if (katVal) {
        params.set('kategori_id', katVal);
      }
      if (recentType && recentType !== 'all') {
        params.set('recent_type', recentType);
      }
      var qs = params.toString();
      return qs ? endpoint + '?' + qs : endpoint;
    }

    function fetchTrend(periodVal, katVal, fallbackUrl) {
      if (typeof window.fetch !== 'function') {
        window.location.href = fallbackUrl;
        return;
      }

      var targetUrl = buildFilterUrl(periodVal, katVal);
      widget.classList.add('is-loading');

      window.fetch(targetUrl, {
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      })
        .then(function (resp) {
          if (!resp.ok) {
            throw new Error('HTTP ' + resp.status);
          }
          return resp.json();
        })
        .then(function (data) {
          if (data && data.trend) {
            updatePeriodButtons(data.trend.period || periodVal);
            renderTrendData(data.trend);
            if (window.history && typeof window.history.replaceState === 'function') {
              window.history.replaceState(null, '', targetUrl);
            }
          }
        })
        .catch(function () {
          window.location.href = fallbackUrl;
        })
        .finally(function () {
          widget.classList.remove('is-loading');
        });
    }

    bindPointListeners();

    periodLinks.forEach(function (link) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
        var nextPeriod = link.getAttribute('data-trend-period') || 'bulanan';
        var katVal = kategoriSelect ? kategoriSelect.value : '';
        fetchTrend(nextPeriod, katVal, link.getAttribute('href') || buildFilterUrl(nextPeriod, katVal));
      });
    });

    if (kategoriSelect) {
      kategoriSelect.addEventListener('change', function () {
        var activePeriod = hiddenPeriodInput ? hiddenPeriodInput.value : (currentTrend.period || 'bulanan');
        var katVal = kategoriSelect.value;
        fetchTrend(activePeriod, katVal, buildFilterUrl(activePeriod, katVal));
      });
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    initSidebar();
    initFlashMessages();
    initPasswordToggles();
    initDialogs();
    initDoubleSubmitProtection();
    initUtilityActions();
    initDashboardTrendChart();
  });
})();
