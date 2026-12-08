/**
 * Sistem Manajemen Inventaris Barang — Form Transaksi Multi-Item Dinamis (M7 - M8)
 * Fitur: tambah/hapus baris item, anti-duplikasi barang_id, kalkulasi subtotal (Masuk),
 * validasi stok real-time & estimasi sisa stok (Keluar), pemulihan old input, dan a11y.
 * Vanilla JS murni (CSP 'self', tanpa inline style).
 */
(function () {
  'use strict';

  function formatRupiah(amount) {
    if (typeof amount !== 'number' || !Number.isFinite(amount)) {
      return '—';
    }

    var hasFraction = Math.abs(amount - Math.floor(amount)) >= 0.005;
    return 'Rp ' + amount.toLocaleString('id-ID', {
      minimumFractionDigits: hasFraction ? 2 : 0,
      maximumFractionDigits: hasFraction ? 2 : 0
    });
  }

  function parsePositiveInt(rawValue) {
    var trimmed = String(rawValue == null ? '' : rawValue).trim();
    if (!/^-?\d+$/.test(trimmed)) {
      return null;
    }

    var parsed = parseInt(trimmed, 10);
    return Number.isFinite(parsed) ? parsed : null;
  }

  function parseNonNegativeFloat(rawValue) {
    var trimmed = String(rawValue == null ? '' : rawValue).trim();
    if (trimmed === '') {
      return null;
    }

    if (!/^-?\d+(\.\d+)?$/.test(trimmed)) {
      return NaN;
    }

    var parsed = Number(trimmed);
    return Number.isFinite(parsed) ? parsed : NaN;
  }

  function initTransactionForm(form) {
    var mode = form.getAttribute('data-tx-mode') === 'keluar' ? 'keluar' : 'masuk';
    var tbody = form.querySelector('[data-tx-rows]');
    var rowTemplate = form.querySelector('[data-tx-row-template]');
    var addButton = form.querySelector('[data-tx-add-row]');
    var liveRegion = form.querySelector('[data-tx-live-region]');
    var liveMessageEl = form.querySelector('[data-tx-live-message]');
    var submitButton = form.querySelector('button[type="submit"]');

    var totalItemsEl = form.querySelector('[data-tx-total-items]');
    var totalUnitsEl = form.querySelector('[data-tx-total-units]');
    var totalValueEl = form.querySelector('[data-tx-total-value]');

    if (!tbody || !rowTemplate) {
      return;
    }

    var nextIndex = computeNextRowIndex(tbody);

    function getRows() {
      return Array.prototype.slice.call(tbody.querySelectorAll('[data-tx-row]'));
    }

    function computeNextRowIndex(container) {
      var rows = container.querySelectorAll('[data-tx-row]');
      var maxIdx = -1;

      rows.forEach(function (row) {
        var rawIdx = parseInt(row.getAttribute('data-row-index') || '', 10);
        if (Number.isFinite(rawIdx) && rawIdx > maxIdx) {
          maxIdx = rawIdx;
        }
      });

      return Math.max(rows.length, maxIdx + 1);
    }

    function getSelectedOption(select) {
      if (!select || select.selectedIndex < 0) {
        return null;
      }

      var opt = select.options[select.selectedIndex];
      return opt && opt.value !== '' ? opt : null;
    }

    function rememberBaseOptionLabels(select) {
      Array.prototype.forEach.call(select.options, function (option) {
        if (!option.dataset.baseLabel) {
          option.dataset.baseLabel = option.textContent || '';
        }
      });
    }

    function updateRowNumbersAndRemoveButtons() {
      var rows = getRows();
      var canRemove = rows.length > 1;

      rows.forEach(function (row, idx) {
        var numEl = row.querySelector('[data-tx-row-num]');
        if (numEl) {
          numEl.textContent = String(idx + 1);
        }

        var removeBtn = row.querySelector('[data-tx-remove-row]');
        if (removeBtn) {
          removeBtn.disabled = !canRemove;
          removeBtn.setAttribute('aria-disabled', canRemove ? 'false' : 'true');
          removeBtn.setAttribute(
            'aria-label',
            canRemove ? 'Hapus baris item ' + (idx + 1) : 'Minimal 1 baris item harus dipertahankan'
          );
        }
      });
    }

    function updateAntiDuplication() {
      var rows = getRows();
      var chosenByRow = new Map();

      rows.forEach(function (row) {
        var select = row.querySelector('[data-tx-barang-select]');
        if (select && select.value !== '') {
          chosenByRow.set(row, select.value);
        }
      });

      rows.forEach(function (row) {
        var select = row.querySelector('[data-tx-barang-select]');
        if (!select) {
          return;
        }

        rememberBaseOptionLabels(select);
        var currentVal = select.value;

        Array.prototype.forEach.call(select.options, function (option) {
          if (option.value === '') {
            return;
          }

          var baseLabel = option.dataset.baseLabel || option.textContent || '';
          var selectedElsewhere = false;

          chosenByRow.forEach(function (val, otherRow) {
            if (otherRow !== row && val === option.value) {
              selectedElsewhere = true;
            }
          });

          if (selectedElsewhere && option.value !== currentVal) {
            option.disabled = true;
            option.textContent = baseLabel + ' — (Sudah dipilih)';
          } else if (mode === 'keluar' && option.dataset.stockZero === '1' && option.value !== currentVal) {
            option.disabled = true;
            option.textContent = baseLabel;
          } else {
            option.disabled = false;
            option.textContent = baseLabel;
          }
        });
      });
    }

    function clearRowServerErrors(row, fieldType) {
      var selector = fieldType
        ? '[data-tx-server-error="' + fieldType + '"]'
        : '[data-tx-server-error]';
      var nodes = row.querySelectorAll(selector);
      nodes.forEach(function (node) {
        node.hidden = true;
        node.textContent = '';
      });
    }

    function setClientError(row, message) {
      var errorEl = row.querySelector('[data-tx-client-error]');
      if (!errorEl) {
        return;
      }

      if (message) {
        errorEl.textContent = message;
        errorEl.hidden = false;
      } else {
        errorEl.textContent = '';
        errorEl.hidden = true;
      }
    }

    function hasVisibleServerError(row, fieldType) {
      var selector = fieldType
        ? '[data-tx-server-error="' + fieldType + '"]'
        : '[data-tx-server-error]';
      var nodes = row.querySelectorAll(selector);
      for (var i = 0; i < nodes.length; i += 1) {
        if (!nodes[i].hidden && nodes[i].textContent.trim() !== '') {
          return true;
        }
      }
      return false;
    }

    function evaluateRow(row, options) {
      var preserveServerError = Boolean(options && options.preserveServerError);
      var select = row.querySelector('[data-tx-barang-select]');
      var qtyInput = row.querySelector('[data-tx-qty-input]');
      var priceInput = row.querySelector('[data-tx-price-input]');
      var unitTag = row.querySelector('[data-tx-unit-tag]');
      var stockDisplay = row.querySelector('[data-tx-stock-display]');
      var remainingBadge = row.querySelector('[data-tx-remaining-badge]');
      var subtotalEl = row.querySelector('[data-tx-subtotal]');
      var metaEl = row.querySelector('[data-tx-item-meta]');

      var selectedOpt = getSelectedOption(select);
      var satuan = selectedOpt ? (selectedOpt.dataset.satuan || '') : '';
      var stokTersedia = selectedOpt ? parseInt(selectedOpt.dataset.stok || '0', 10) : null;
      var stokMin = selectedOpt ? parseInt(selectedOpt.dataset.stokMin || '0', 10) : 0;
      var hargaRef = selectedOpt ? (selectedOpt.dataset.harga || '') : '';
      var namaBarang = selectedOpt ? (selectedOpt.dataset.nama || '') : '';

      if (unitTag) {
        unitTag.textContent = satuan !== '' ? satuan : 'unit';
      }

      if (stockDisplay) {
        if (selectedOpt && Number.isFinite(stokTersedia)) {
          stockDisplay.textContent = stokTersedia + ' ' + satuan;
        } else {
          stockDisplay.textContent = '—';
        }
      }

      if (metaEl) {
        if (selectedOpt && mode === 'masuk') {
          var metaText = 'Stok saat ini: ' + stokTersedia + ' ' + satuan;
          if (hargaRef !== '' && Number.isFinite(Number(hargaRef))) {
            metaText += ' · Harga ref: ' + formatRupiah(Number(hargaRef));
          }
          metaEl.textContent = metaText;
          metaEl.hidden = false;
        } else if (selectedOpt && mode === 'keluar') {
          metaEl.textContent = 'Batas minimum: ' + stokMin + ' ' + satuan;
          metaEl.hidden = false;
        } else {
          metaEl.textContent = '';
          metaEl.hidden = true;
        }
      }

      var qty = qtyInput ? parsePositiveInt(qtyInput.value) : null;
      var isQtyValid = qty !== null && qty >= 1;
      var isOverflow = false;
      var overflowMessage = '';

      if (mode === 'masuk') {
        if (subtotalEl) {
          var priceVal = priceInput ? parseNonNegativeFloat(priceInput.value) : null;
          if (isQtyValid && priceVal !== null && !Number.isNaN(priceVal) && priceVal >= 0) {
            subtotalEl.textContent = formatRupiah(qty * priceVal);
          } else {
            subtotalEl.textContent = '—';
          }
        }

        if (!preserveServerError && qtyInput) {
          var qtyRaw = qtyInput.value.trim();
          var badQty = qtyRaw !== '' && !isQtyValid;
          qtyInput.classList.toggle('is-invalid', badQty);
          if (badQty) {
            qtyInput.setAttribute('aria-invalid', 'true');
            setClientError(row, 'Jumlah masuk minimal bernilai 1.');
          } else {
            qtyInput.removeAttribute('aria-invalid');
            setClientError(row, '');
          }
        }
      } else {
        // Mode Keluar: hitung estimasi sisa stok & validasi stok real-time
        if (remainingBadge) {
          remainingBadge.className = 'badge';

          if (!selectedOpt || !Number.isFinite(stokTersedia)) {
            remainingBadge.classList.add('badge--neutral');
            remainingBadge.textContent = '—';
          } else if (qty !== null && qty > stokTersedia) {
            isOverflow = true;
            overflowMessage = 'Melebihi stok! Maks: ' + stokTersedia;
            remainingBadge.classList.add('badge--danger');
            remainingBadge.textContent = overflowMessage;
          } else if (qty !== null && qty >= 1) {
            var sisa = stokTersedia - qty;
            if (sisa <= stokMin) {
              remainingBadge.classList.add('badge--warning');
              remainingBadge.textContent = sisa === 0
                ? '0 ' + satuan + ' (Habis)'
                : sisa + ' ' + satuan + ' (Menipis)';
            } else {
              remainingBadge.classList.add('badge--positive');
              remainingBadge.textContent = sisa + ' ' + satuan;
            }
          } else {
            remainingBadge.classList.add('badge--neutral');
            remainingBadge.textContent = stokTersedia + ' ' + satuan;
          }
        }

        if (qtyInput) {
          if (isOverflow) {
            qtyInput.classList.add('is-invalid');
            qtyInput.setAttribute('aria-invalid', 'true');
            if (preserveServerError && hasVisibleServerError(row, 'jumlah')) {
              setClientError(row, '');
            } else {
              setClientError(
                row,
                'Melebihi stok tersedia! Maksimum untuk ' + namaBarang + ': ' + stokTersedia + ' ' + satuan + '.'
              );
            }
          } else if (!preserveServerError) {
            var keluarRaw = qtyInput.value.trim();
            var invalidKeluarQty = keluarRaw !== '' && !isQtyValid;
            qtyInput.classList.toggle('is-invalid', invalidKeluarQty);
            if (invalidKeluarQty) {
              qtyInput.setAttribute('aria-invalid', 'true');
              setClientError(row, 'Jumlah keluar minimal bernilai 1.');
            } else {
              qtyInput.removeAttribute('aria-invalid');
              setClientError(row, '');
            }
          }
        }
      }

      var hasRowInvalid = isOverflow ||
        (qtyInput && qtyInput.classList.contains('is-invalid')) ||
        (select && select.classList.contains('is-invalid')) ||
        (priceInput && priceInput.classList.contains('is-invalid')) ||
        hasVisibleServerError(row);

      row.classList.toggle('is-row-invalid', Boolean(hasRowInvalid));

      return {
        row: row,
        barangId: selectedOpt ? selectedOpt.value : '',
        namaBarang: namaBarang,
        satuan: satuan,
        stokTersedia: stokTersedia,
        qty: isQtyValid ? qty : 0,
        isOverflow: isOverflow,
        overflowMessage: overflowMessage
      };
    }

    function updateSummaryAndGuard(announceLive) {
      var rows = getRows();
      var selectedItemCount = 0;
      var totalUnits = 0;
      var totalValue = 0;
      var hasAnyPrice = false;
      var overflowIssues = [];
      var duplicateIssues = [];
      var seenIds = new Set();

      rows.forEach(function (row, idx) {
        var result = evaluateRow(row, { preserveServerError: !announceLive });
        if (result.barangId !== '') {
          selectedItemCount += 1;
          if (seenIds.has(result.barangId)) {
            duplicateIssues.push('Baris #' + (idx + 1) + ' (' + result.namaBarang + ') dipilih ganda.');
          }
          seenIds.add(result.barangId);
        }

        if (result.qty > 0) {
          totalUnits += result.qty;
        }

        if (mode === 'masuk' && result.qty > 0) {
          var priceInput = row.querySelector('[data-tx-price-input]');
          var priceVal = priceInput ? parseNonNegativeFloat(priceInput.value) : null;
          if (priceVal !== null && !Number.isNaN(priceVal) && priceVal >= 0) {
            totalValue += result.qty * priceVal;
            hasAnyPrice = true;
          }
        }

        if (result.isOverflow) {
          overflowIssues.push(
            'Baris #' + (idx + 1) + ' (' + result.namaBarang + '): jumlah ' +
            row.querySelector('[data-tx-qty-input]').value +
            ' melebihi stok tersedia (' + result.stokTersedia + ' ' + result.satuan + ').'
          );
        }
      });

      if (totalItemsEl) {
        totalItemsEl.textContent = selectedItemCount + ' item';
      }
      if (totalUnitsEl) {
        totalUnitsEl.textContent = totalUnits + ' unit';
      }
      if (totalValueEl) {
        totalValueEl.textContent = hasAnyPrice ? formatRupiah(totalValue) : '—';
      }

      var hasBlockingIssue = overflowIssues.length > 0 || duplicateIssues.length > 0;

      if (submitButton && form.dataset.submitting !== '1') {
        submitButton.disabled = hasBlockingIssue;
        submitButton.setAttribute('aria-disabled', hasBlockingIssue ? 'true' : 'false');
      }

      if (liveRegion && liveMessageEl) {
        if (hasBlockingIssue) {
          var messages = overflowIssues.concat(duplicateIssues);
          liveMessageEl.textContent = messages.join(' ');
          liveRegion.hidden = false;
        } else {
          liveMessageEl.textContent = '';
          liveRegion.hidden = true;
        }
      }

      return {
        selectedItemCount: selectedItemCount,
        overflowIssues: overflowIssues,
        duplicateIssues: duplicateIssues
      };
    }

    function bindRowEvents(row) {
      var select = row.querySelector('[data-tx-barang-select]');
      var qtyInput = row.querySelector('[data-tx-qty-input]');
      var priceInput = row.querySelector('[data-tx-price-input]');
      var removeBtn = row.querySelector('[data-tx-remove-row]');

      if (select) {
        select.addEventListener('change', function () {
          select.classList.remove('is-invalid');
          select.removeAttribute('aria-invalid');
          clearRowServerErrors(row, 'barang_id');
          clearRowServerErrors(row, 'jumlah');
          updateAntiDuplication();
          evaluateRow(row, { preserveServerError: false });
          updateSummaryAndGuard(true);
        });
      }

      if (qtyInput) {
        var onQtyChange = function () {
          clearRowServerErrors(row, 'jumlah');
          evaluateRow(row, { preserveServerError: false });
          updateSummaryAndGuard(true);
        };
        qtyInput.addEventListener('input', onQtyChange);
        qtyInput.addEventListener('change', onQtyChange);
      }

      if (priceInput) {
        var onPriceChange = function () {
          priceInput.classList.remove('is-invalid');
          priceInput.removeAttribute('aria-invalid');
          clearRowServerErrors(row, 'harga_satuan');
          evaluateRow(row, { preserveServerError: false });
          updateSummaryAndGuard(true);
        };
        priceInput.addEventListener('input', onPriceChange);
        priceInput.addEventListener('change', onPriceChange);
      }

      if (removeBtn) {
        removeBtn.addEventListener('click', function () {
          var rows = getRows();
          if (rows.length <= 1) {
            return;
          }

          row.remove();
          updateRowNumbersAndRemoveButtons();
          updateAntiDuplication();
          updateSummaryAndGuard(true);

          var remainingRows = getRows();
          if (remainingRows.length > 0) {
            var nextFocus = remainingRows[remainingRows.length - 1].querySelector('[data-tx-barang-select]');
            if (nextFocus) {
              nextFocus.focus();
            }
          }
        });
      }
    }

    function addRow() {
      var fragment = rowTemplate.content.cloneNode(true);
      var newRow = fragment.querySelector('[data-tx-row]');
      if (!newRow) {
        return;
      }

      var indexStr = String(nextIndex);
      nextIndex += 1;
      newRow.setAttribute('data-row-index', indexStr);

      var elements = newRow.querySelectorAll('[name], [id], [for]');
      elements.forEach(function (el) {
        if (el.hasAttribute('name')) {
          el.setAttribute('name', el.getAttribute('name').replace(/__INDEX__/g, indexStr));
        }
        if (el.hasAttribute('id')) {
          el.setAttribute('id', el.getAttribute('id').replace(/__INDEX__/g, indexStr));
        }
        if (el.hasAttribute('for')) {
          el.setAttribute('for', el.getAttribute('for').replace(/__INDEX__/g, indexStr));
        }
      });

      tbody.appendChild(newRow);
      bindRowEvents(newRow);
      updateRowNumbersAndRemoveButtons();
      updateAntiDuplication();
      evaluateRow(newRow, { preserveServerError: false });
      updateSummaryAndGuard(false);

      var select = newRow.querySelector('[data-tx-barang-select]');
      if (select) {
        select.focus();
      }
    }

    function applyQueryPreselectionFallback() {
      var rows = getRows();
      if (rows.length !== 1) {
        return;
      }

      var firstSelect = rows[0].querySelector('[data-tx-barang-select]');
      if (!firstSelect || firstSelect.value !== '') {
        return;
      }

      var params = new URLSearchParams(window.location.search);
      var queryBarangId = params.get('barang_id');
      if (!queryBarangId) {
        return;
      }

      Array.prototype.forEach.call(firstSelect.options, function (option) {
        if (option.value === queryBarangId && !option.disabled) {
          firstSelect.value = queryBarangId;
        }
      });
    }

    // Validasi capture-phase agar berjalan SEBELUM double-submit lock pada app.js
    form.addEventListener('submit', function (event) {
      var rows = getRows();
      var summary = updateSummaryAndGuard(true);
      var firstInvalidControl = null;
      var blockReasons = [];

      if (summary.overflowIssues.length > 0) {
        blockReasons = blockReasons.concat(summary.overflowIssues);
      }

      if (summary.duplicateIssues.length > 0) {
        blockReasons = blockReasons.concat(summary.duplicateIssues);
      }

      rows.forEach(function (row, idx) {
        var select = row.querySelector('[data-tx-barang-select]');
        var qtyInput = row.querySelector('[data-tx-qty-input]');
        var hasBarang = select && select.value !== '';
        var qty = qtyInput ? parsePositiveInt(qtyInput.value) : null;

        if (!hasBarang) {
          if (select) {
            select.classList.add('is-invalid');
            select.setAttribute('aria-invalid', 'true');
            if (!firstInvalidControl) {
              firstInvalidControl = select;
            }
          }
          blockReasons.push('Baris #' + (idx + 1) + ': pilih barang terlebih dahulu.');
        } else if (qty === null || qty < 1) {
          if (qtyInput) {
            qtyInput.classList.add('is-invalid');
            qtyInput.setAttribute('aria-invalid', 'true');
            if (!firstInvalidControl) {
              firstInvalidControl = qtyInput;
            }
          }
          setClientError(row, 'Jumlah minimal bernilai 1.');
          row.classList.add('is-row-invalid');
          blockReasons.push('Baris #' + (idx + 1) + ': jumlah minimal bernilai 1.');
        } else if (mode === 'keluar') {
          var selectedOpt = getSelectedOption(select);
          var stokTersedia = selectedOpt ? parseInt(selectedOpt.dataset.stok || '0', 10) : 0;
          if (qty > stokTersedia && !firstInvalidControl) {
            firstInvalidControl = qtyInput;
          }
        }
      });

      if (blockReasons.length > 0) {
        event.preventDefault();
        event.stopImmediatePropagation();

        if (liveRegion && liveMessageEl) {
          liveMessageEl.textContent = blockReasons[0];
          liveRegion.hidden = false;
        }

        if (firstInvalidControl) {
          firstInvalidControl.focus();
        }
      }
    }, true);

    if (addButton) {
      addButton.addEventListener('click', addRow);
    }

    getRows().forEach(bindRowEvents);
    applyQueryPreselectionFallback();
    updateRowNumbersAndRemoveButtons();
    updateAntiDuplication();
    getRows().forEach(function (row) {
      evaluateRow(row, { preserveServerError: true });
    });
    updateSummaryAndGuard(false);
  }

  document.addEventListener('DOMContentLoaded', function () {
    var forms = document.querySelectorAll('[data-tx-form]');
    forms.forEach(initTransactionForm);
  });
})();
