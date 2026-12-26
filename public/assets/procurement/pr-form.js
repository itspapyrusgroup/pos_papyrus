/* Form Purchase Request: baris item dinamis, pencarian barang, total & jalur approval real-time. */
(function ($) {
  var cfg = window.PR_FORM || {};
  var $list = $('#itemList');
  var tpl = document.getElementById('itemTpl').innerHTML;
  var timer = null;
  var select2Id = {
    noResults: function () { return 'Barang tidak ditemukan'; },
    searching: function () { return 'Mencari…'; },
    inputTooShort: function () { return 'Ketik untuk mencari…'; },
    loadingMore: function () { return 'Memuat lagi…'; }
  };

  function rupiah(n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); }

  function initRow($row) {
    var $sel = $row.find('.js-produk');
    $sel.select2({
      placeholder: 'Cari kode / nama barang',
      allowClear: true,
      language: select2Id,
      ajax: {
        url: cfg.produkUrl, dataType: 'json', delay: 250,
        data: function (p) { return { q: p.term || '', kelompok: $('select[name=jenis_barang]').val() || '' }; },
        processResults: function (d) { return { results: d.results }; }
      }
    });
    $sel.on('select2:select', function (e) {
      var d = e.params.data;
      $row.find('.js-satuan-text').text(d.satuan || '-');
      $row.find('.js-satuan').val(d.satuan || '');
      var $h = $row.find('.js-harga');
      if (!parseFloat($h.val())) { $h.val(d.harga || 0); }
      // Tampilkan hint harga terakhir
      if (d.harga && parseFloat(d.harga) > 0) {
        $row.find('.js-harga-hint-val').text('Rp ' + Math.round(d.harga).toLocaleString('id-ID'));
        $row.find('.js-harga-hint').show();
      } else {
        $row.find('.js-harga-hint').hide();
      }
      recalc();
    });
    $sel.on('select2:clear', function () {
      $row.find('.js-satuan-text').text('-');
      $row.find('.js-satuan').val('');
      $row.find('.js-harga-hint').hide();
    });
    $row.find('.js-baru').on('change', function () { modeBaru($row); });
    modeBaru($row);
  }

  function modeBaru($row) {
    var baru = $row.find('.js-baru').is(':checked');
    $row.find('.js-blok-master').toggle(!baru);
    $row.find('.js-blok-baru').toggle(baru);
    if (baru) {
      $row.find('.js-produk').val(null).trigger('change');
      $row.find('.js-satuan-text').text('-');
    } else {
      $row.find('.js-nama-bebas').val('');
    }
  }

  function tambahBaris() {
    var $row = $(tpl);
    var uid = 'baru_' + Date.now() + '_' + Math.floor(Math.random() * 1e6);
    $row.find('.js-baru').attr('id', uid);
    $row.find('label.form-check-label').attr('for', uid);
    $list.append($row);
    initRow($row);
    nomori();
    return $row;
  }

  function barisKosong($row) {
    var baru = $row.find('.js-baru').is(':checked');
    var produk = String($row.find('.js-produk').val() || '').trim();
    var namaBebas = String($row.find('.js-nama-bebas').val() || '').trim();
    var satuan = String($row.find('.js-satuan').val() || '').trim();
    var pemasok = String($row.find('select[name="pemasok_usulan_id[]"]').val() || '').trim();
    var catatan = String($row.find('input[name="catatan_item[]"]').val() || '').trim();
    var harga = parseFloat($row.find('.js-harga').val()) || 0;
    var qty = parseFloat($row.find('.js-qty').val()) || 0;

    if (harga > 0 || pemasok !== '' || catatan !== '' || Math.abs(qty - 1) > 0.00001) {
      return false;
    }
    if (baru) {
      return namaBebas === '' && satuan === '';
    }

    return produk === '' && namaBebas === '';
  }

  function buangBarisKosong() {
    var $rows = $list.children('.pp-item');
    var $kosong = $rows.filter(function () { return barisKosong($(this)); });
    if ($kosong.length === 0) { return; }
    if ($kosong.length < $rows.length) {
      $kosong.remove();
      nomori();
      recalc();
    }
  }

  function nomori() {
    var $rows = $list.children('.pp-item');
    var tinggalSatu = $rows.length <= 1;
    $rows.each(function (i) {
      $(this).find('.js-no').text(i + 1);
      var $hapus = $(this).find('.js-hapus');
      $hapus.prop('disabled', tinggalSatu)
        .attr('aria-label', tinggalSatu ? 'Minimal harus ada satu barang' : 'Hapus baris')
        .attr('title', tinggalSatu ? 'Minimal harus ada satu barang' : 'Hapus baris');
    });
  }

  function recalc() {
    var total = 0;
    $list.children('.pp-item').each(function () {
      var qty = parseFloat($(this).find('.js-qty').val()) || 0;
      var harga = parseFloat($(this).find('.js-harga').val()) || 0;
      var sub = qty * harga;
      total += sub;
      $(this).find('.js-sub').text(rupiah(sub));
    });
    $('#totalEstimasi').text(rupiah(total));
    clearTimeout(timer);
    timer = setTimeout(function () { muatJalur(total); }, 300);
  }

  function tampilBudget(b) {
    var $b = $('#budgetCek');
    if (!b) { $b.hide().empty(); return; }
    var teks = 'Budget ' + b.periode + ': pagu ' + rupiah(b.pagu) + ', terpakai ' + rupiah(b.terpakai) + ', sisa setelah PR ini ' + rupiah(b.sisa) + '.';
    if (b.lewat) {
      teks = 'Melewati pagu budget. ' + teks + (b.mode === 'block' ? ' PR tidak dapat diajukan tanpa izin override.' : ' PR tetap bisa diajukan dan dicatat di audit.');
    }
    $b.text(teks).css({ color: b.lewat ? '#b42318' : '', fontWeight: b.lewat ? '600' : '' }).show();
  }

  function muatJalur(total) {
    $.getJSON(cfg.jalurUrl, {
      total: total,
      perusahaan_id: $('#perusahaan_id').val() || '',
      kategori_budget_id: $('#kategori_budget_id').val() || '',
      cabang_id: $('#cabang_id').val() || '',
      pr_id: cfg.prId || ''
    }).done(function (d) {
      tampilBudget(d.budget);
      $('#jalurApproval').html('<b>Alur Persetujuan Otomatis:</b> ' + $('<div>').text(d.ringkas).html());
    }).fail(function () {
      $('#budgetCek').hide().empty();
      $('#jalurApproval').html('<span class="text-danger">Gagal memuat alur persetujuan. Muat ulang halaman untuk mencoba lagi.</span>');
    });
  }

  $list.on('input change', '.js-qty, .js-harga', recalc);
  $list.on('click', '.js-hapus', function () {
    if ($list.children('.pp-item').length <= 1) { return; }
    $(this).closest('.pp-item').remove();
    nomori();
    recalc();
  });
  $('#tambahBaris').on('click', function () { tambahBaris().find('.js-produk').select2('open'); });
  $('#perusahaan_id, #kategori_budget_id').on('change', recalc);

  // Mengganti jenis (Supplies / Stok Bahan) mengosongkan barang master yang sudah dipilih, karena daftar barangnya berbeda.
  var jenisSekarang = $('select[name=jenis_barang]').val();
  $('select[name=jenis_barang]').on('change', function () {
    var jenisBaru = this.value;
    var $terisi = $list.find('.js-produk').filter(function () { return $(this).val(); });
    function terapkan() {
      jenisSekarang = jenisBaru;
      $terisi.each(function () {
        var $r = $(this).closest('.pp-item');
        $(this).val(null).trigger('change');
        $r.find('.js-satuan-text').text('-'); $r.find('.js-satuan').val('');
      });
      $('#supplierPilih').val('').trigger('change');
      recalc();
    }
    if ($terisi.length === 0) { terapkan(); return; }
    Swal.fire({
      title: 'Ganti jenis barang?',
      text: 'Barang yang sudah dipilih (' + $terisi.length + ') akan dikosongkan.',
      icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, ganti', cancelButtonText: 'Batal', confirmButtonColor: '#059669'
    }).then(function (r) {
      if (r.isConfirmed) { terapkan(); }
      else { $('select[name=jenis_barang]').val(jenisSekarang); }
    });
  });

  // Badan usaha mengikuti cabang yang dipilih (masih bisa diubah manual).
  $('#cabang_id').on('change', function () {
    var p = $(this).find(':selected').data('perusahaan');
    if (p) { $('#perusahaan_id').val(String(p)).trigger('change'); }
  });

  // ── Tambah dari Supplier ──────────────────────────────────────────────────
  var supplierXhr = null;

  function filterSupplierBarang() {
    var q = ($('#cariSupplierBarang').val() || '').trim().toLowerCase();
    var tampil = 0;
    $('#supplierBarangList .js-supplier-row').each(function () {
      var cocok = q === '' || $(this).text().toLowerCase().indexOf(q) !== -1;
      $(this).toggle(cocok);
      if (cocok) { tampil++; }
    });
    $('#supplierBarangNoMatch').toggle(q !== '' && tampil === 0);
  }

  function renderBarangSupplier(results) {
    var $wrap = $('#supplierBarangWrap');
    var $list = $('#supplierBarangList');
    var $kosong = $('#supplierBarangKosong');
    $('#supplierBarangLoading').hide();

    if (!results || results.length === 0) {
      $wrap.hide(); $kosong.show(); return;
    }
    $kosong.hide();
    $list.empty();
    $.each(results, function (i, r) {
      var tgl = r.tanggal ? ' <span class="pp-muted" style="font-size:.8em">(' + r.tanggal + ')</span>' : '';
      var harga = r.harga ? ' &mdash; Rp ' + Math.round(r.harga).toLocaleString('id-ID') : '';
      $list.append(
        '<div class="form-check py-1 border-bottom js-supplier-row">' +
          '<input class="form-check-input js-supplier-item" type="checkbox" id="si' + r.id + '" ' +
            'data-id="' + r.id + '" data-nama="' + $('<div>').text(r.kode + ' - ' + r.nama).html() + '" ' +
            'data-satuan="' + (r.satuan || '') + '" data-harga="' + (r.harga || 0) + '">' +
          '<label class="form-check-label" for="si' + r.id + '">' +
            '<b>' + $('<div>').text(r.kode).html() + '</b> ' + $('<div>').text(r.nama).html() +
            ' <span class="pp-muted small">' + (r.satuan || '') + '</span>' +
            harga + tgl +
          '</label>' +
        '</div>'
      );
    });
    $wrap.show();
    filterSupplierBarang();
  }

  $('#cariSupplierBarang').on('input', filterSupplierBarang);

  $('#supplierPilih').on('change', function () {
    var id = $(this).val();
    var $wrap = $('#supplierBarangWrap');
    var $kosong = $('#supplierBarangKosong');
    var $loading = $('#supplierBarangLoading');
    if (!id) { $wrap.hide(); $kosong.hide(); $loading.hide(); return; }

    $('#cariSupplierBarang').val('');
    $('#supplierBarangNoMatch').hide();
    $wrap.hide(); $kosong.hide(); $loading.show();
    if (supplierXhr) { supplierXhr.abort(); }
    supplierXhr = $.getJSON(cfg.produkDariSupplierUrl, {
      pemasok_id: id,
      kelompok: $('select[name=jenis_barang]').val() || 'INVENTORY'
    }).done(function (d) {
      renderBarangSupplier(d.results);
    }).fail(function (x) {
      if (x.statusText !== 'abort') { $loading.hide(); $kosong.show(); }
    });
  });

  $('#tambahDariSupplier').on('click', function () {
    var supplierId = $('#supplierPilih').val();
    var $checked = $('#supplierBarangList .js-supplier-item:checked');
    if ($checked.length === 0) {
      Swal.fire('Pilih barang', 'Centang minimal satu barang dari supplier terlebih dahulu.', 'warning');
      return;
    }

    // Kumpulkan produk_id yang sudah ada di list agar tidak duplikat.
    var sudahAda = {};
    $list.find('.js-produk').each(function () { if ($(this).val()) { sudahAda[$(this).val()] = true; } });

    var dipilih = [];
    $checked.each(function () {
      var d = $(this).data();
      if (sudahAda[String(d.id)]) { return; }
      sudahAda[String(d.id)] = true;
      dipilih.push(d);
    });

    if (dipilih.length === 0) {
      Swal.fire('Sudah ada', 'Semua barang yang dipilih sudah ada di daftar.', 'info');
      return;
    }

    // Baris kosong bawaan form / sisa "Tambah Barang" tidak perlu dipertahankan.
    $list.children('.pp-item').filter(function () { return barisKosong($(this)); }).remove();

    dipilih.forEach(function (d) {
      var $row = tambahBaris();
      var $sel = $row.find('.js-produk');
      // Inject option ke select2 lalu trigger select.
      var opt = new Option(d.nama, d.id, true, true);
      $sel.append(opt).trigger('change');
      $row.find('.js-satuan-text').text(d.satuan || '-');
      $row.find('.js-satuan').val(d.satuan || '');
      if (d.harga) { $row.find('.js-harga').val(d.harga); }
      // Set supplier usulan ke supplier yang dipilih.
      $row.find('select[name="pemasok_usulan_id[]"]').val(supplierId);
    });

    // Reset panel.
    $checked.prop('checked', false);
    buangBarisKosong();
    nomori();
    recalc();
  });

  // Reset panel supplier saat jenis barang berubah sudah ditangani di handler jenis_barang.
  // ─────────────────────────────────────────────────────────────────────────

  // Konfirmasi sebelum mengajukan PR (tombol "Simpan & Ajukan").
  var formPr = document.getElementById('formPr');
  if (formPr) {
    formPr.addEventListener('submit', function (e) {
      var $rows = $list.children('.pp-item');
      var $kosong = $rows.filter(function () { return barisKosong($(this)); });
      if ($kosong.length > 0) {
        if ($kosong.length < $rows.length) {
          $kosong.remove();
          nomori();
          recalc();
        } else {
          e.preventDefault();
          Swal.fire('Validasi', 'Tambahkan minimal satu barang terlebih dahulu.', 'warning');
          return;
        }
      }

      var btn = e.submitter;
      if (!btn || btn.value !== 'ajukan' || formPr.dataset.konfirmasiAjukan === '1') { return; }
      e.preventDefault();
      Swal.fire({
        title: 'Ajukan PR ini?',
        text: 'Setelah diajukan, PR masuk antrean persetujuan.',
        icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, ajukan', cancelButtonText: 'Batal', confirmButtonColor: '#059669'
      }).then(function (r) {
        if (r.isConfirmed) {
          formPr.dataset.konfirmasiAjukan = '1';
          if (formPr.requestSubmit) { formPr.requestSubmit(btn); } else { btn.click(); }
        }
      });
    });
  }

  // Rotate chevron saat panel supplier expand/collapse
  document.getElementById('panelSupplier') && document.getElementById('panelSupplier').addEventListener('show.bs.collapse', function () {
    var btn = document.querySelector('[data-bs-target="#panelSupplier"] .bi-chevron-down');
    if (btn) btn.style.transform = 'rotate(180deg)';
  });
  document.getElementById('panelSupplier') && document.getElementById('panelSupplier').addEventListener('hide.bs.collapse', function () {
    var btn = document.querySelector('[data-bs-target="#panelSupplier"] .bi-chevron-down');
    if (btn) btn.style.transform = '';
  });

  $list.children('.pp-item').each(function () { initRow($(this)); });
  if ($list.children('.pp-item').length === 0) { tambahBaris(); }
  nomori();
  recalc();
})(jQuery);
