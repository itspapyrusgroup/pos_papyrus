/* Form Purchase Request: baris item dinamis, pencarian barang, total & jalur approval real-time. */
(function ($) {
  var cfg = window.PR_FORM || {};
  var $list = $('#itemList');
  var tpl = document.getElementById('itemTpl').innerHTML;
  var timer = null;

  function rupiah(n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); }

  function initRow($row) {
    var $sel = $row.find('.js-produk');
    $sel.select2({
      placeholder: 'Cari kode / nama barang',
      allowClear: true,
      ajax: {
        url: cfg.produkUrl, dataType: 'json', delay: 250,
        data: function (p) { return { q: p.term || '', kelompok: $('input[name=jenis_barang]:checked').val() || '' }; },
        processResults: function (d) { return { results: d.results }; }
      }
    });
    $sel.on('select2:select', function (e) {
      var d = e.params.data;
      $row.find('.js-satuan-text').text(d.satuan || '-');
      $row.find('.js-satuan').val(d.satuan || '');
      var $h = $row.find('.js-harga');
      if (!parseFloat($h.val())) { $h.val(d.harga || 0); }
      recalc();
    });
    $sel.on('select2:clear', function () { $row.find('.js-satuan-text').text('-'); $row.find('.js-satuan').val(''); });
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

  function nomori() {
    $list.children('.pp-item').each(function (i) { $(this).find('.js-no').text(i + 1); });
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
  var jenisSekarang = $('input[name=jenis_barang]:checked').val();
  $('input[name=jenis_barang]').on('change', function () {
    var terisi = $list.find('.js-produk').filter(function () { return $(this).val(); });
    if (terisi.length && !window.confirm('Mengganti jenis akan mengosongkan ' + terisi.length + ' barang yang sudah dipilih. Lanjutkan?')) {
      $('input[name=jenis_barang][value=' + jenisSekarang + ']').prop('checked', true);
      return;
    }
    jenisSekarang = this.value;
    terisi.each(function () {
      var $r = $(this).closest('.pp-item');
      $(this).val(null).trigger('change');
      $r.find('.js-satuan-text').text('-'); $r.find('.js-satuan').val('');
    });
    recalc();
  });

  // Badan usaha mengikuti cabang yang dipilih (masih bisa diubah manual).
  $('#cabang_id').on('change', function () {
    var p = $(this).find(':selected').data('perusahaan');
    if (p) { $('#perusahaan_id').val(String(p)).trigger('change'); }
  });

  $list.children('.pp-item').each(function () { initRow($(this)); });
  if ($list.children('.pp-item').length === 0) { tambahBaris(); }
  nomori();
  recalc();
})(jQuery);
