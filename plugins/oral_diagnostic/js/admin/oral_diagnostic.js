// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#form_kontrol").hide();
$("#surat_kontrol").hide();
$("#form_berkasdigital").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

function getActiveUnitOd() {
  var unitVal = $('#active_unit_od').val();
  return unitVal ? unitVal : 'OD';
}

function getActivePoliIntegrasi() {
  if (getActiveUnitOd() === 'OD') {
    return '';
  }
  var val = $('#filter_poli_integrasi').val();
  return val ? String(val).trim() : '';
}

function syncIntegrasiFilterVisibility(unitVal) {
  var wrap = $('#od_integrasi_filter_wrap');
  if (!wrap.length) return;
  var sel = $('#filter_poli_integrasi');
  if (unitVal === 'ODI' || unitVal === 'ALL') {
    wrap.css('display', 'inline-flex');
    if (sel.length && sel.data('selectator') !== undefined) {
      sel.selectator('refresh');
    }
  } else {
    wrap.hide();
    if (sel.length && sel.val() !== '') {
      sel.val('');
      if (sel.data('selectator') !== undefined) {
        sel.selectator('refresh');
      }
    }
  }
}

function reloadOdDisplayByActiveUnit(statusPeriksa) {
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var unit_od = getActiveUnitOd();
  var poli_integrasi = getActivePoliIntegrasi();
  var stVal = (statusPeriksa !== undefined && statusPeriksa !== null) ? String(statusPeriksa) : '';
  $('#active_status_periksa').val(stVal);
  var payload = { unit_od: unit_od, poli_integrasi: poli_integrasi };
  if (periode_rawat_jalan) payload.periode_rawat_jalan = periode_rawat_jalan;
  if (periode_rawat_jalan_akhir) payload.periode_rawat_jalan_akhir = periode_rawat_jalan_akhir;
  if (stVal) payload.status_periksa = stVal;

  $.post(url, payload, function(data) {
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
  });
}

// Switch tab Unit OD (OD Utama vs OD Integrasi / Coass vs Semua)
$("#manage").on("click", ".btn-od-unit-tab", function(event) {
  event.preventDefault();
  var btnEl = $(this);
  var unitVal = btnEl.attr("data-unit") || "OD";
  $('#active_unit_od').val(unitVal);
  $('.btn-od-unit-tab').removeClass('btn-primary active').addClass('btn-default');
  btnEl.removeClass('btn-default').addClass('btn-primary active');
  syncIntegrasiFilterVisibility(unitVal);

  // Sinkronkan pilihan Unit OD di form pendaftaran (jika bukan mode edit)
  var formPoliSel = $('#od_kd_poli');
  if (formPoliSel.length && (unitVal === 'OD' || unitVal === 'ODI') && !$('#no_rawat').prop('disabled')) {
    formPoliSel.val(unitVal);
    if (formPoliSel.data('selectator') !== undefined) {
      formPoliSel.selectator('refresh');
    }
    $('#od_form_unit_badge').html(unitVal === 'ODI' ? 'ODI &middot; Coass' : 'OD');
    $('#no_reg').val('');
  }

  reloadOdDisplayByActiveUnit('');
});

// Perubahan dropdown Filter Poli Integrasi tujuan
$("#manage").on("change", "#filter_poli_integrasi", function() {
  reloadOdDisplayByActiveUnit($('#active_status_periksa').val() || '');
});

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/oral_diagnostic/form?unit_od=' + encodeURIComponent(getActiveUnitOd()) + '&t=' + mlite.token);
  $("#bukaform").val("Tutup Form");
  $("#bukaform").attr("id", "tutupform");
});

// tombol tutup form diklik
$("#index").on('click', '#tutupform', function(){
  $("#form").hide();
  $("#tutupform").val("Buka Form");
  $("#tutupform").attr("id", "bukaform");
});

// tombol batal diklik
$("#form").on("click", "#batal", function(event){
  $("#pasien").hide();
  $('input:text[name=pasien]').val("");
  $('input:text[name=jk]').val("");
  $('input:text[name=stts_daftar]').val("");
  $('input:text[name=no_tlp]').val("");
  $('input:text[name=no_rawat]').removeAttr("disabled", true);
  $('input:text[name=no_reg]').removeAttr("disabled", true);
  bersih();
});

$("#form").on("click","#no_rawat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/maxid?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  $.post(url, {
    tgl_registrasi: tgl_registrasi
  } ,function(data) {
    $("#no_rawat").val(data);
  });
});

$("#form").on("click","#no_reg", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/maxantrian?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  var kd_poli = $('#od_kd_poli').val() || $('select[name=kd_poli]').val() || getActiveUnitOd();

  $.post(url, {
    kd_poli: kd_poli,
    tgl_registrasi: tgl_registrasi  
  } ,function(data) {
    $("#no_reg").val(data);
  });
});

$("#form").on("click", "#simpan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var btnSimpan = $(this);
  if (btnSimpan.prop('disabled')) return false;

  var $regForm = btnSimpan.closest('.rsgm-reg-form');
  if (!$regForm.length) $regForm = $('#form');

  var $noRawatEl = $regForm.find('#no_rawat');
  var no_rawat = ($noRawatEl.val() || '').trim();
  var no_reg = ($regForm.find('#no_reg').val() || '').trim();
  var tgl_registrasi = ($regForm.find('#tgl_registrasi').val() || '').trim();
  var jam_reg = ($regForm.find('#jam_reg').val() || '').trim();
  var no_rkm_medis = ($regForm.find('input:text[name=no_rkm_medis]').val() || '').trim();
  var kd_poli = $regForm.find('#od_kd_poli').val() || $regForm.find('select[name=kd_poli]').val() || getActiveUnitOd();
  if (kd_poli === 'ALL') kd_poli = 'OD';
  var kd_dokter = $regForm.find('select[name=kd_dokter]').val() || '';
  var kd_pj = $regForm.find('select[name=kd_pj]').val() || '';
  var stts_daftar = $regForm.find('input:hidden[name=stts_daftar]').val() || '';
  var is_edit = $noRawatEl.prop('disabled') ? '1' : '0';

  var url = baseURL + '/oral_diagnostic/save?t=' + mlite.token;

  if(no_rkm_medis == '') {
    alert('Data pasien rawat masih kosong! Silahkan pilih pasien.');
    return false;
  }

  var origHtml = btnSimpan.html();
  btnSimpan.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');
  $.ajax({
    url: url,
    method: 'POST',
    dataType: 'json',
    data: {
      no_rawat: no_rawat,
      no_reg: no_reg,
      tgl_registrasi: tgl_registrasi,
      jam_reg: jam_reg,
      no_rkm_medis: no_rkm_medis,
      kd_poli: kd_poli,
      kd_dokter: kd_dokter,
      kd_pj: kd_pj,
      stts_daftar: stts_daftar,
      is_edit: is_edit
    }
  }).done(function(data){
    if(data && data.status == 'success') {
      if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
        let payload = {
            'action' : 'simpan',
            'modul' : 'oral_diagnostic'
        }
        ws.send(JSON.stringify(payload));
        console.log(payload);
      } else {
        reloadOdDisplayByActiveUnit('');
      }
      bersih();
      $("#status_pendaftaran").hide();
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data pendaftaran oral diagnostic telah disimpan!"+
      (data.no_rawat ? " (No. Rawat: <strong>" + $('<div>').text(data.no_rawat).html() + "</strong>)" : "") +
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    } else {
      var errMsg = (data && (data.msg || data.message)) ? (data.msg || data.message) : 'Terjadi kesalahan saat menyimpan pendaftaran Oral Diagnostic.';
      $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Gagal menyimpan data pendaftaran oral diagnostic!<br>"+
      errMsg+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    }
  }).fail(function(xhr){
    var errMsg = 'Terjadi gangguan saat menyimpan data pendaftaran (HTTP ' + (xhr.status || '0') + ').';
    try {
      var parsed = JSON.parse(xhr.responseText || '{}');
      if (parsed && (parsed.msg || parsed.message)) {
        errMsg = parsed.msg || parsed.message;
      }
    } catch (e) {
      if (xhr.responseText) {
        var plain = $('<div>').html(xhr.responseText).text().replace(/\s+/g, ' ').trim();
        if (plain) errMsg += ' ' + plain.substring(0, 220);
      }
    }
    $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Gagal menyimpan data pendaftaran oral diagnostic!<br>"+
    $('<div>').text(errMsg).html()+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  }).always(function(){
    btnSimpan.prop('disabled', false).html(origHtml);
  });
});

$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/oral_diagnostic/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  if ($(event.target).closest('a[href="#ubah_dokter"]').length) {
    return;
  }
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/oral_diagnostic/statusdaftar?t=' + mlite.token;

    $.post(url, {no_rawat: no_rawat} ,function(data) {
      $("#stts_daftar").html(data).show();
    });
  });
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/hapus?t=' + mlite.token;
  var no_rawat = $('input:text[name=no_rawat]').val();

  var customStyle = '<style>.bootbox-center { display: flex !important; align-items: center; justify-content: center; } .bootbox-center .modal-dialog { margin: auto; max-width: 450px; width: 100%; } .bootbox-center .modal-content { border-radius: 12px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.15); } .bootbox-center .modal-footer { text-align: center; border-top: none; padding-top: 0; padding-bottom: 25px; } .bootbox-center .btn { padding: 8px 25px; font-weight: 600; border-radius: 6px; margin: 0 5px; }</style>';

  bootbox.confirm({
    message: customStyle +
             '<div style="text-align:center; padding: 20px 10px 0 10px;">' +
             '<i class="fa fa-question-circle text-info" style="font-size: 70px; margin-bottom:20px; text-shadow: 0 4px 10px rgba(23,162,184,0.2);"></i>' +
             '<h3 style="margin-top: 0; font-weight: 600; color: #333;">Konfirmasi Hapus</h3>' +
             '<p style="font-size: 15px; color: #666; margin-bottom: 0;">Apakah Anda yakin ingin menghapus data kunjungan ini? Tindakan ini tidak dapat dibatalkan.</p>' +
             '</div>',
    className: 'bootbox-center',
    buttons: {
      confirm: {
        label: '<i class="fa fa-trash"></i> Ya, Hapus',
        className: 'btn-danger'
      },
      cancel: {
        label: 'Batal',
        className: 'btn-default'
      }
    },
    callback: function(result){
      if (result){
        $.post(url, {
          no_rawat: no_rawat
        }, function(data) {
          var res = {};
          try { res = (typeof data === 'string') ? JSON.parse(data) : data; } catch(e) {}

          if (res.status === 'success') {
            reloadOdDisplayByActiveUnit('');
            bersih();
            bootbox.alert({
              message: customStyle +
                       '<div style="text-align:center; padding: 30px 20px 10px 20px;">' +
                       '<i class="fa fa-check-circle text-success" style="font-size: 70px; margin-bottom:20px; text-shadow: 0 4px 10px rgba(40,167,69,0.2);"></i>' +
                       '<h3 style="margin-top: 0; font-weight: 600; color: #333;">Berhasil!</h3>' +
                       '<p style="font-size: 15px; color: #666; margin-bottom: 0;">Data kunjungan pasien telah berhasil dihapus.</p>' +
                       '</div>',
              className: 'bootbox-center',
              backdrop: true,
              buttons: {
                ok: {
                  label: 'Tutup',
                  className: 'btn-success'
                }
              }
            });

          } else if (res.status === 'blocked') {
            var listHtml = '';
            if (res.data && res.data.length > 0) {
              listHtml = '<ul style="margin:20px 0 10px 0; padding-left: 0; list-style: none; text-align: left;">';
              $.each(res.data, function(i, item) {
                listHtml += '<li style="background: #fff3cd; color: #856404; padding: 10px 15px; margin-bottom: 8px; border-radius: 6px; border-left: 4px solid #ffc107; font-size: 14px;"><i class="fa fa-exclamation-circle"></i>&nbsp; ' + item + '</li>';
              });
              listHtml += '</ul>';
            }
            bootbox.alert({
              message: customStyle +
                       '<div style="text-align:center; padding: 30px 20px 10px 20px;">' +
                       '<i class="fa fa-exclamation-triangle text-warning" style="font-size: 70px; margin-bottom:20px; text-shadow: 0 4px 10px rgba(255,193,7,0.2);"></i>' +
                       '<h3 style="margin-top: 0; font-weight: 600; color: #333;">Tidak Dapat Dihapus</h3>' +
                       '<p style="font-size: 15px; color: #666; margin-bottom: 0;">Data kunjungan ini masih memiliki data terkait yang harus dihapus terlebih dahulu.</p>' +
                       listHtml +
                       '</div>',
              className: 'bootbox-center',
              backdrop: true,
              buttons: {
                ok: {
                  label: 'Mengerti',
                  className: 'btn-warning'
                }
              }
            });

          } else {
            var errMsg = (res && res.message) ? res.message : 'Terjadi kesalahan saat menghapus data';
            bootbox.alert({
              message: customStyle +
                       '<div style="text-align:center; padding: 30px 20px 10px 20px;">' +
                       '<i class="fa fa-times-circle text-danger" style="font-size: 70px; margin-bottom:20px; text-shadow: 0 4px 10px rgba(220,53,69,0.2);"></i>' +
                       '<h3 style="margin-top: 0; font-weight: 600; color: #333;">Gagal Menghapus</h3>' +
                       '<p style="font-size: 15px; color: #666; margin-bottom: 0;">' + errMsg + '</p>' +
                       '</div>',
              className: 'bootbox-center',
              backdrop: true,
              buttons: {
                ok: {
                  label: 'Tutup',
                  className: 'btn-danger'
                }
              }
            });
          }
        });
      }
    }
  });
});

$(document).on("click", ".sep", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_peserta = ($(this).attr("data-no_peserta") || '').trim();

  // 1. Validasi nomor kartu peserta SEBELUM menutup tabel display
  if (!no_peserta || no_peserta === '-' || no_peserta === '') {
    alert('Nomor kartu BPJS pasien kosong atau belum terisi di data rekam medis!');
    return false;
  }

  // 2. Batalkan request VClaim sebelumnya jika masih berjalan (cegah race condition)
  if (window.currentVclaimXHR && typeof window.currentVclaimXHR.abort === 'function') {
    try { window.currentVclaimXHR.abort(); } catch(e) {}
  }

  // 3. Reset form SEP terlebih dahulu agar data pasien sebelumnya bersih total
  window.isSavingVclaimSep = false;
  $('#form_sep #simpan').prop('disabled', false).val('Simpan');
  if (typeof window.resetFormSep === 'function') {
    window.resetFormSep();
  }

  var d = new Date();
  var pad = function(n) { return (n < 10 ? '0' : '') + n; };
  var curr_date = d.getFullYear() + "-" + pad(d.getMonth()+1) + "-" + pad(d.getDate());

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");
  var kd_dokter = $(this).attr("data-kd_dokter") || '';
  var nm_dokter = $(this).attr("data-nm_dokter") || '';
  var kd_poli = $(this).attr("data-kd_poli") || '';
  var nm_poli = $(this).attr("data-nm_poli") || '';

  // Filter out dokter skrining OD (199403032202201). DPJP harus dokter spesialis perujuk/tujuan di poli
  if (kd_dokter === '199403032202201') {
    kd_dokter = '';
    nm_dokter = '';
  }

  // 4. Set data identitas registrasi
  $('input:text[name=sep_no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $('input:text[name=tgl_registrasi]').val(tgl_registrasi);
  $('input:text[name=nomor_asuransi]').val(no_peserta);
  $('input:text[name=no_kartu_pcare]').val(no_peserta);
  $('input:text[name=no_kartu_rs]').val(no_peserta);
  $('input:text[name=sep_no_kartu]').val(no_peserta);
  $('input:text[name=sep_norm]').val(no_rkm_medis);
  if (nm_dokter && nm_dokter.trim() !== '') {
    $('#sep_dpjp_yang_melayani_nama').val(nm_dokter);
    $('#sep_dpjp_pelayanan_nama').val(nm_dokter);
  } else {
    $('#sep_dpjp_yang_melayani_nama').val('');
    $('#sep_dpjp_pelayanan_nama').val('');
  }
  if (kd_dokter && kd_dokter.trim() !== '') {
    $('#sep_dpjp_yang_melayani_kode').val(kd_dokter);
    $('#sep_dpjp_pelayanan_kode').val(kd_dokter);
  } else {
    $('#sep_dpjp_yang_melayani_kode').val('');
    $('#sep_dpjp_pelayanan_kode').val('');
  }
  if (kd_poli && kd_poli.trim() !== '' && kd_poli !== 'OD') {
    $('#sep_spesialis_kode').val(kd_poli);
    $('#sep_spesialis_nama').val(nm_poli);
  } else {
    $('#sep_spesialis_kode').val('');
    $('#sep_spesialis_nama').val('');
  }

  // 5. Tampilkan form SEP
  $("#display").hide();
  $("#form_rincian").hide();
  $("#form").hide();
  $("#notif").hide();
  $("#form_soap").hide();
  $("#form_berkasdigital").hide();
  $("#form_sep").show();
  $("#bukaform").hide();

  // 6. Tampilkan animasi loading overlay
  if (typeof window.showVclaimLoading === 'function') {
    window.showVclaimLoading('Memeriksa Kartu Peserta...', 'Menghubungkan ke BPJS VClaim...');
  }

  var url = baseURL + '/vclaim/bynokartu/' + encodeURIComponent(no_peserta) + '/' + curr_date + '?t=' + mlite.token;

  window.currentVclaimXHR = $.get(url, function(data) {
    try {
      var json_obj = [typeof data === 'string' ? JSON.parse(data) : data];
      if(!json_obj[0]) {
        alert('Koneksi ke server BPJS terputus. Silahkan ulangi lagi!');
        if (typeof window.hideVclaimLoading === 'function') {
          window.hideVclaimLoading();
        }
      } else if(json_obj[0].metaData && json_obj[0].metaData.code == 200) {
        $('.nama_peserta').text(json_obj[0].response.peserta.nama);
        $('#no_kartu_peserta').text(json_obj[0].response.peserta.noKartu);
        $('#no_mr_peserta').text(no_rkm_medis);
        $('#nik_peserta').text(json_obj[0].response.peserta.nik);
        $('#prov_umum_peserta').text(json_obj[0].response.peserta.provUmum ? json_obj[0].response.peserta.provUmum.nmProvider : '');
        $('#tgl_lahir_peserta').text(json_obj[0].response.peserta.tglLahir);
        $('#status_peserta').text(json_obj[0].response.peserta.statusPeserta ? json_obj[0].response.peserta.statusPeserta.keterangan : '');
        $('#jenis_peserta').text(json_obj[0].response.peserta.jenisPeserta ? json_obj[0].response.peserta.jenisPeserta.keterangan : '');
        $('.prolainis_peserta').text((json_obj[0].response.peserta.informasi && json_obj[0].response.peserta.informasi.prolanisPRB) ? json_obj[0].response.peserta.informasi.prolanisPRB : '');

        var jenis_kelamin = 'Laki-Laki';
        if(json_obj[0].response.peserta.sex == 'P') {
          jenis_kelamin = 'Perempuan';
        }

        $('input:text[name=sep_jenis_kelamin_nama]').val(jenis_kelamin);
        $('input:text[name=sep_jenis_kelamin_kode]').val(json_obj[0].response.peserta.sex);
        $('input:text[name=sep_tanggal_lahir]').val(json_obj[0].response.peserta.tglLahir);
        $('input:text[name=sep_jenis_peserta]').val(json_obj[0].response.peserta.jenisPeserta ? json_obj[0].response.peserta.jenisPeserta.keterangan : '');
        $('input:text[name=sep_no_kartu]').val(json_obj[0].response.peserta.noKartu);
        $('input:text[name=sep_norm]').val((json_obj[0].response.peserta.mr && json_obj[0].response.peserta.mr.noMR) ? json_obj[0].response.peserta.mr.noMR : no_rkm_medis);
        $('input:text[name=sep_eksekutif_kode]').val("0");
        $('input:text[name=sep_eksekutif_nama]').val("Tidak");
        $('input:text[name=sep_kunjungan_kode]').val("0");
        $('input:text[name=sep_kunjungan_nama]').val("Normal");
        $('input:text[name=sep_prosedur_kode]').val("");
        $('input:text[name=sep_prosedur_nama]').val("");
        $('input:text[name=sep_penunjang_kode]').val("");
        $('input:text[name=sep_penunjang_nama]').val("");
        $('input:text[name=sep_assesment_kode]').val("");
        $('input:text[name=sep_assesment_nama]').val("");
        $('input:text[name=sep_cob_kode]').val("0");
        $('input:text[name=sep_cob_nama]').val("Tidak");
        $('input:text[name=sep_katarak_kode]').val("0");
        $('input:text[name=sep_katarak_nama]').val("Tidak");
        $('input:text[name=sep_status_kecelakaan_kode]').val("0");
        $('input:text[name=sep_status_kecelakaan_nama]').val("Tidak");
        $('input:text[name=sep_penjamin_kecelakaan_kode]').val("0");
        $('input:text[name=sep_penjamin_kecelakaan_nama]').val("Tidak");
        $('input:text[name=sep_suplesi_kode]').val("0");
        $('input:text[name=sep_suplesi_nama]').val("Tidak");
        if (json_obj[0].response.peserta.hakKelas) {
          $('input:text[name=sep_kelas_kode]').val(json_obj[0].response.peserta.hakKelas.kode);
          $('input:text[name=sep_kelas_nama]').val(json_obj[0].response.peserta.hakKelas.keterangan);
        }
        if (json_obj[0].response.peserta.mr && json_obj[0].response.peserta.mr.noTelepon) {
          $('input:text[name=sep_nomor_telepon]').val(json_obj[0].response.peserta.mr.noTelepon);
        }

        // Lanjutkan auto-fetch rujukan & DPJP dengan loading state
        if (typeof window.vclaimAutoFetchRujukan === 'function') {
          window.vclaimAutoFetchRujukan(no_peserta, no_rawat, nm_dokter, function() {
            if (typeof window.hideVclaimLoading === 'function') {
              window.hideVclaimLoading();
            }
          }, kd_dokter);
        } else {
          if (typeof window.hideVclaimLoading === 'function') {
            window.hideVclaimLoading();
          }
        }
      } else {
        alert(json_obj[0].metaData ? json_obj[0].metaData.message : 'Respon BPJS tidak valid');
        if (typeof window.hideVclaimLoading === 'function') {
          window.hideVclaimLoading();
        }
      }
    } catch(err) {
      alert('Terjadi kesalahan memproses data peserta dari BPJS.');
      if (typeof window.hideVclaimLoading === 'function') {
        window.hideVclaimLoading();
      }
    }
  }).fail(function(xhr, status, error) {
    if (status !== 'abort') {
      alert('Gagal menghubungi server BPJS VClaim.');
      if (typeof window.hideVclaimLoading === 'function') {
        window.hideVclaimLoading();
      }
    }
  });
});


$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $('#active_status_periksa').val('');
  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, unit_od: getActiveUnitOd(), poli_integrasi: getActivePoliIntegrasi()} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $('#active_status_periksa').val(status_periksa);
  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, unit_od: getActiveUnitOd(), poli_integrasi: getActivePoliIntegrasi()} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'selesai';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $('#active_status_periksa').val(status_periksa);
  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, unit_od: getActiveUnitOd(), poli_integrasi: getActivePoliIntegrasi()} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'lunas';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $('#active_status_periksa').val(status_periksa);
  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, unit_od: getActiveUnitOd(), poli_integrasi: getActivePoliIntegrasi()} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#belum_rme_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/oral_diagnostic/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum_rme';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $('#active_status_periksa').val(status_periksa);
  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, unit_od: getActiveUnitOd(), poli_integrasi: getActivePoliIntegrasi()} ,function(data) {
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

//$("#display").on("click", ".soap", function(event){

// ketika tombol simpan diklik
$("#form_soap").on("click", "#simpan_soap", function(event){
  {if: !$cek_role}
    bootbox.alert({
        title: "Pemberitahuan penggunaan!",
        message: "Silahkan login dengan akun non administrator (akun yang berelasi dengan modul kepegawaian)!"
    });
  {else}
    var baseURL = mlite.url + '/' + mlite.admin;
    event.preventDefault();
    var $btnSoap = $(this);
    if ($btnSoap.prop('disabled')) return false;
    var origSoapHtml = $btnSoap.html();
    $btnSoap.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');

    var no_rawat        = $('input:text[name=no_rawat]').val();
    var tgl_perawatan   = $('#form_soap input[name=tgl_perawatan]').val();
    var jam_rawat       = $('#form_soap input[name=jam_rawat]').val();
    var suhu_tubuh      = $('input:text[name=suhu_tubuh]').val();
    var tensi           = $('input:text[name=tensi]').val() || '-';
    var nadi            = $('input:text[name=nadi]').val();
    var respirasi       = $('input:text[name=respirasi]').val();
    var tinggi          = $('input:text[name=tinggi]').val();
    var berat           = $('input:text[name=berat]').val();
    var gcs             = $('input:text[name=gcs]').val() || '-';
    var kesadaran       = $('input:text[name=kesadaran]').val() || 'Compos Mentis';
    var alergi          = $('input:text[name=alergi]').val() || '-';
    var lingkar_perut   = $('input:text[name=lingkar_perut]').val() || '-';
    var keluhan         = $('textarea[name=keluhan]').val();
    var pemeriksaan     = $('textarea[name=pemeriksaan]').val();
    var penilaian       = $('textarea[name=penilaian]').val() || '-';
    var rtl             = $('textarea[name=rtl]').val() || '-';
    var instruksi       = $('textarea[name=instruksi]').val() || '-';
    var evaluasi        = $('textarea[name=evaluasi]').val() || '-';
    var spo2            = $('input:text[name=spo2]').val() || '-';
    var stts_daftar     = $('#form_soap input[name=stts_daftar]:checked').val() || 'Lama';
    var kasus_poli      = $('#form_soap input[name=kasus_poli]:checked').val() || 'Lama';

    var url = baseURL + '/oral_diagnostic/savesoap?t=' + mlite.token;
    $.post(url, {
      no_rawat : no_rawat,
      tgl_perawatan: tgl_perawatan,
      jam_rawat: jam_rawat,
      suhu_tubuh : suhu_tubuh,
      tensi : tensi,
      nadi : nadi,
      respirasi : respirasi,
      tinggi : tinggi,
      berat : berat,
      gcs : gcs,
      kesadaran : kesadaran,
      alergi : alergi,
      lingkar_perut: lingkar_perut,
      keluhan : keluhan,
      pemeriksaan : pemeriksaan,
      penilaian : penilaian,
      rtl : rtl,
      instruksi : instruksi,
      evaluasi : evaluasi,
      spo2 : spo2,
      stts_daftar: stts_daftar,
      kasus_poli: kasus_poli
    }, function(data) {
      // update attribute pada tombol dropdown display
      $('a[href="#soap"][data-no_rawat="' + no_rawat + '"]').attr('data-stts_daftar', stts_daftar);
      $('a[href="#soap"][data-no_rawat="' + no_rawat + '"]').attr('data-status_poli', kasus_poli);

      // tampilkan data
      $("#display").hide();
      var url = baseURL + '/oral_diagnostic/soap?t=' + mlite.token;
      $.post(url, {no_rawat : no_rawat}, function(data) {
        // tampilkan data
        $("#soap").html(data).show();
      });
      $('input:text[name=suhu_tubuh]').val("");
      $('input:text[name=tensi]').val("-");
      $('input:text[name=nadi]').val("");
      $('input:text[name=respirasi]').val("");
      $('input:text[name=tinggi]').val("");
      $('input:text[name=berat]').val("");
      $('input:text[name=gcs]').val("");
      $('input:text[name=kesadaran]').val("Compos Mentis");
      $('input:text[name=alergi]').val("");
      $('input:text[name=lingkar_perut]').val("-");
      $('textarea[name=keluhan]').val("");
      $('textarea[name=pemeriksaan]').val("");
      $('textarea[name=penilaian]').val("");
      $('textarea[name=rtl]').val("");
      $('textarea[name=instruksi]').val("-");
      $('textarea[name=evaluasi]').val("-");
      $('input:text[name=spo2]').val("");

      var now = new Date();
      var jam_now = ("0" + now.getHours()).slice(-2) + ":" + ("0" + now.getMinutes()).slice(-2) + ":" + ("0" + now.getSeconds()).slice(-2);
      $('#form_soap input[name=jam_rawat]').val(jam_now);

      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data soap telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    }).always(function() {
      $btnSoap.prop('disabled', false).html(origSoapHtml);
    });
  {/if}
});

// ketika tombol edit ditekan
$("#soap").on("click",".edit_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat        = $(this).attr("data-no_rawat");
  var tgl_perawatan   = $(this).attr("data-tgl_perawatan");
  var jam_rawat       = $(this).attr("data-jam_rawat");
  var suhu_tubuh      = $(this).attr("data-suhu_tubuh");
  var tensi           = $(this).attr("data-tensi");
  var nadi            = $(this).attr("data-nadi");
  var respirasi       = $(this).attr("data-respirasi");
  var tinggi          = $(this).attr("data-tinggi");
  var berat           = $(this).attr("data-berat");
  var gcs             = $(this).attr("data-gcs");
  var kesadaran       = $(this).attr("data-kesadaran");
  var alergi          = $(this).attr("data-alergi");
  var lingkar_perut   = $(this).attr("data-lingkar_perut");
  var keluhan         = $(this).attr("data-keluhan");
  var pemeriksaan     = $(this).attr("data-pemeriksaan");
  var penilaian       = $(this).attr("data-penilaian");
  var rtl             = $(this).attr("data-rtl");
  var instruksi       = $(this).attr("data-instruksi");
  var evaluasi        = $(this).attr("data-evaluasi");
  var spo2            = $(this).attr("data-spo2");

  $('#form_soap input[name=tgl_perawatan]').val(tgl_perawatan);
  $('#form_soap input[name=jam_rawat]').val(jam_rawat);
  $('input:text[name=suhu_tubuh]').val(suhu_tubuh);
  $('input:text[name=tensi]').val(tensi);
  $('input:text[name=nadi]').val(nadi);
  $('input:text[name=respirasi]').val(respirasi);
  $('input:text[name=tinggi]').val(tinggi);
  $('input:text[name=berat]').val(berat);
  $('input:text[name=gcs]').val(gcs);
  $('input:text[name=kesadaran]').val(kesadaran);
  $('input:text[name=alergi]').val(alergi);
  $('input:text[name=lingkar_perut]').val(lingkar_perut);
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);
  var kasus_poli      = $(this).attr("data-kasus_poli");
  if (kasus_poli) {
    $('#form_soap input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true).trigger('change');
  }
  var stts_daftar     = $(this).attr("data-stts_daftar");
  if (stts_daftar) {
    $('#form_soap input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true).trigger('change');
  }

});

$("#soap").on("click",".copy_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var suhu_tubuh      = $(this).attr("data-suhu_tubuh");
  var tensi           = $(this).attr("data-tensi");
  var nadi            = $(this).attr("data-nadi");
  var respirasi       = $(this).attr("data-respirasi");
  var tinggi          = $(this).attr("data-tinggi");
  var berat           = $(this).attr("data-berat");
  var gcs             = $(this).attr("data-gcs");
  var kesadaran       = $(this).attr("data-kesadaran");
  var alergi          = $(this).attr("data-alergi");
  var lingkar_perut   = $(this).attr("data-lingkar_perut");
  var keluhan         = $(this).attr("data-keluhan");
  var pemeriksaan     = $(this).attr("data-pemeriksaan");
  var penilaian       = $(this).attr("data-penilaian");
  var rtl             = $(this).attr("data-rtl");
  var instruksi       = $(this).attr("data-instruksi");
  var evaluasi        = $(this).attr("data-evaluasi");
  var spo2            = $(this).attr("data-spo2");

  $('input:text[name=suhu_tubuh]').val(suhu_tubuh);
  $('input:text[name=tensi]').val(tensi);
  $('input:text[name=nadi]').val(nadi);
  $('input:text[name=respirasi]').val(respirasi);
  $('input:text[name=tinggi]').val(tinggi);
  $('input:text[name=berat]').val(berat);
  $('input:text[name=gcs]').val(gcs);
  $('input:text[name=kesadaran]').val(kesadaran);
  $('input:text[name=alergi]').val(alergi);
  $('input:text[name=lingkar_perut]').val(lingkar_perut);
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);
  var kasus_poli      = $(this).attr("data-kasus_poli");
  if (kasus_poli) {
    $('#form_soap input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true).trigger('change');
  }
  var stts_daftar     = $(this).attr("data-stts_daftar");
  if (stts_daftar) {
    $('#form_soap input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true).trigger('change');
  }

  window.scrollTo({ top: 0, behavior: 'smooth' });
});

// ketika tombol hapus ditekan
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/hapussoap?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat
      } ,function(data) {
        var url = baseURL + '/oral_diagnostic/soap?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#soap").html(data).show();
        });
        $('input:text[name=suhu_tubuh]').val("");
        $('input:text[name=tensi]').val("");
        $('input:text[name=nadi]').val("");
        $('input:text[name=respirasi]').val("");
        $('input:text[name=tinggi]').val("");
        $('input:text[name=berat]').val("");
        $('input:text[name=gcs]').val("");
        $('input:text[name=kesadaran]').val("");
        $('input:text[name=alergi]').val("");
        $('input:text[name=lingkar_perut]').val("");
        $('textarea[name=keluhan]').val("");
        $('textarea[name=pemeriksaan]').val("");
        $('textarea[name=penilaian]').val("");
        $('textarea[name=rtl]').val("");
        $('textarea[name=instruksi]').val("");
        $('textarea[name=evaluasi]').val("");
        $('input:text[name=spo2]').val("");
        $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
        $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
        $('input:text[name=jam_rawat]').val("{?=date('H:i:s')?}");
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian riwayat telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
  $("#form_kontrol").hide();
  $("#surat_kontrol").hide();
});

// tombol batal kontrol diklik
$("#form_kontrol").on("click", "#selesai_kontrol", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
  $("#form_kontrol").hide();
  $("#surat_kontrol").hide();
});

// ketika tombol hapus kontrol ditekan
$("#surat_kontrol").on("click",".hapus_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/hapuskontrol?t=' + mlite.token;
  var no_reg = $(this).attr("data-no_reg");
  var tanggal_periksa = $(this).attr("data-tanggal_periksa");
  var kd_dokter = $(this).attr("data-kd_dokter");
  var kd_poli = $(this).attr("data-kd_poli");
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    if (result){
      $.post(url, {
        no_reg: no_reg,
        tanggal_periksa: tanggal_periksa,
        kd_dokter: kd_dokter,
        kd_poli: kd_poli,
        no_rkm_medis: no_rkm_medis
      }, function(data) {
        var url = baseURL + '/oral_diagnostic/kontrol?t=' + mlite.token;
        $.post(url, {no_rkm_medis : no_rkm_medis}, function(data) {
          $("#surat_kontrol").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data surat kontrol telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol simpan kontrol diklik
function cekKuotaFormKontrolOd() {
  var box = $('#info_kuota_form_kontrol');
  if (!box.length) return;
  var no_rawat = $('#form_kontrol input[name=no_rawat]').val() || '';
  var no_rkm_medis = $('#form_kontrol input[name=no_rkm_medis]').val() || '';
  var tanggal = $.trim($('#form_kontrol input[name=tanggal_datang]').val() || '');
  if (!no_rawat) {
    box.hide().html('');
    return;
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(tanggal)) {
    box.html('<div class="alert alert-info" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-info-circle"></i> Pilih <strong>Tanggal Datang</strong> untuk menampilkan sisa kuota dokter pada hari kontrol.</div>').show();
    return;
  }
  var baseURL = mlite.url + '/' + mlite.admin;
  $.post(baseURL + '/oral_diagnostic/cekkuota?t=' + mlite.token, {
    no_rawat: no_rawat,
    no_rkm_medis: no_rkm_medis,
    tanggal: tanggal
  }, function(res) {
    var data = {};
    try { data = typeof res === 'object' ? res : JSON.parse(res); } catch(e) { return; }
    var esc = function(s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
    var infoDokter = data.nm_dokter ? (' (' + esc(data.nm_dokter) + (data.nm_poli ? ' &bull; ' + esc(data.nm_poli) : '') + ')') : '';
    if (!data || !data.dibatasi) {
      box.html('<div class="alert alert-info" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-info-circle"></i> Jadwal kuota dokter' + infoDokter + ' pada tanggal <strong>' + esc(tanggal) + ' (' + esc(data.hari || '') + ')</strong> belum dibatasi di tabel jadwal SIMRS.</div>').show();
      return;
    }
    if (data.boleh) {
      var extra = data.pasien_punya_slot ? ' &mdash; <em>Pasien ini sudah tercatat dalam kuota</em>' : '';
      var cls = (data.sisa <= 2) ? 'alert-warning' : 'alert-success';
      box.html('<div class="alert ' + cls + '" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-check-circle"></i> <strong>Kuota Tersedia' + infoDokter + ':</strong> Sisa <strong>' + esc(data.sisa) + '</strong> dari <strong>' + esc(data.kuota) + '</strong> pasien (Terpakai: ' + esc(data.terpakai) + ') pada ' + esc(data.tanggal) + ' (' + esc(data.hari) + ')' + extra + '.</div>').show();
    } else {
      box.html('<div class="alert alert-danger" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-ban"></i> <strong>KUOTA PENUH' + infoDokter + ':</strong> ' + esc(data.pesan) + '</div>').show();
    }
  });
}

function autofillFormKontrolOd(forceOverwrite) {
  var no_rawat = $('#form_kontrol input[name=no_rawat]').val() || '';
  if (!no_rawat) return;
  if (forceOverwrite) {
    $('#form_kontrol input[name=diagnosa]').val('');
    $('#form_kontrol input[name=terapi]').val('');
    $('#form_kontrol textarea[name=alasan1]').val('');
    $('#form_kontrol textarea[name=rtl1]').val('');
    $('#form_kontrol input[name=tanggal_datang]').val('');
  }
  var baseURL = mlite.url + '/' + mlite.admin;
  $.post(baseURL + '/oral_diagnostic/autofillkontrol?t=' + mlite.token, { no_rawat: no_rawat }, function(res) {
    var data = {};
    try { data = typeof res === 'object' ? res : JSON.parse(res); } catch(e) { return; }
    if (data.diagnosa && (forceOverwrite || !$('#form_kontrol input[name=diagnosa]').val())) {
      $('#form_kontrol input[name=diagnosa]').val(data.diagnosa);
    }
    if (data.terapi && (forceOverwrite || !$('#form_kontrol input[name=terapi]').val())) {
      $('#form_kontrol input[name=terapi]').val(data.terapi);
    }
    if (data.rtl1 && (forceOverwrite || !$('#form_kontrol textarea[name=rtl1]').val())) {
      $('#form_kontrol textarea[name=rtl1]').val(data.rtl1);
    }
    var st = $('#autofill_kontrol_status');
    if (st.length) {
      if (data.sources && data.sources.length) {
        st.html('<i class="fa fa-check-circle text-success"></i> Terisi otomatis dari: <strong>' + $('<div>').text(data.sources.join(', ')).html() + '</strong> (tetap bisa diedit).');
      } else {
        st.html('<i class="fa fa-info-circle text-muted"></i> Belum ada data Diagnosa/Tindakan/SOAP pada kunjungan ini — silakan isi manual bila perlu.');
      }
    }
    var pjBox = $('#info_penjamin_kontrol');
    if (data.is_bpjs) {
      $('#form_kontrol #simpan_kontrol').hide();
      $('#form_kontrol #simpan_kontrol_bpjs').show();
      $('#form_kontrol #box_opsi_antrean_bpjs').show();
      if (pjBox.length) {
        pjBox.html('<div class="alert alert-success" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-shield"></i> <strong>Pasien Penjamin BPJS:</strong> Klik <strong>Terbitkan Surat Kontrol BPJS</strong> agar langsung terbit di <b>Server VClaim BPJS</b> sekaligus tersimpan di <b>Rincian Kontrol</b> internal.</div>').show();
      }
    } else if (data.kd_pj) {
      $('#form_kontrol #simpan_kontrol').show();
      $('#form_kontrol #simpan_kontrol_bpjs').hide();
      $('#form_kontrol #box_opsi_antrean_bpjs').hide();
      if (pjBox.length) {
        pjBox.html('<div class="alert alert-info" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-info-circle"></i> <strong>Pasien Non-BPJS (' + $('<div>').text(data.png_jawab || data.kd_pj).html() + '):</strong> Gunakan tombol <strong>Simpan Kontrol Internal (Non-BPJS)</strong>.</div>').show();
      }
    } else {
      $('#form_kontrol #simpan_kontrol').show();
      $('#form_kontrol #simpan_kontrol_bpjs').show();
      $('#form_kontrol #box_opsi_antrean_bpjs').show();
      if (pjBox.length) pjBox.hide();
    }
  });
}

$('#form_kontrol').on('click', '.btn-alasan-chip', function() {
  var txt = $(this).attr('data-text') || '';
  $('#form_kontrol textarea[name=alasan1]').val(txt).focus();
});
$('#form_kontrol').on('click', '#btn_reload_autofill_kontrol', function() {
  autofillFormKontrolOd(true);
  setTimeout(cekKuotaFormKontrolOd, 50);
});

$('#form_kontrol').on('change dp.change blur', 'input[name=tanggal_datang]', cekKuotaFormKontrolOd);
$(document).on('click', 'a[href="#surat_kontrol"]', function() {
  $('#form_kontrol input[name=mode_antrean_kontrol][value="otomatis"]').prop('checked', true);
  setTimeout(function() {
    autofillFormKontrolOd(true);
    cekKuotaFormKontrolOd();
  }, 120);
});

$("#form_kontrol").on("click", "#simpan_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rkm_medis    = $('input:text[name=no_rkm_medis]').val();
  var no_rawat        = $('input:text[name=no_rawat]').val();
  var tanggal_rujukan = $('input:text[name=tanggal_rujukan]').val();
  var tanggal_datang  = $('input:text[name=tanggal_datang]').val();
  var diagnosa        = $('input:text[name=diagnosa]').val();
  var terapi          = $('input:text[name=terapi]').val();
  var alasan1         = $('textarea[name=alasan1]').val();
  var rtl1            = $('textarea[name=rtl1]').val();
  var poli            = $('select[name=poli]').val();
  var dokter          = $('select[name=dokter]').val();

  var url = baseURL + '/oral_diagnostic/savekontrol?t=' + mlite.token;
  $.post(url, {
    no_rawat: no_rawat,
    no_rkm_medis: no_rkm_medis,
    tanggal_rujukan: tanggal_rujukan,
    tanggal_datang: tanggal_datang,
    diagnosa: diagnosa,
    terapi: terapi,
    alasan1: alasan1,
    rtl1: rtl1,
    dokter: dokter,
    poli: poli
  }, function(data) {
    var res = {};
    try { res = typeof data === 'object' ? data : JSON.parse(data); } catch(e) { res = {}; }
    if (res && res.status === 'error') {
      bootbox.alert(res.message || 'Gagal menyimpan surat kontrol!');
      $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      (res.message || 'Gagal menyimpan surat kontrol!')+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
      return;
    }
    $("#display").hide();
    var url = baseURL + '/oral_diagnostic/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis: no_rkm_medis}, function(data) {
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data surat kontrol telah disimpan! Pasien dapat mendaftar mandiri via Mobile JKN."+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol simpan kontrol bpjs diklik
$("#form_kontrol").on("click", "#simpan_kontrol_bpjs", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rkm_medis    = $('input:text[name=no_rkm_medis]').val();
  var no_rawat        = $('input:text[name=no_rawat]').val();
  var tanggal_rujukan = $('input:text[name=tanggal_rujukan]').val();
  var tanggal_datang  = $('input:text[name=tanggal_datang]').val();
  var diagnosa        = $('input:text[name=diagnosa]').val();
  var terapi          = $('input:text[name=terapi]').val();
  var alasan1         = $('textarea[name=alasan1]').val();
  var rtl1            = $('textarea[name=rtl1]').val();
  var poli            = $('select[name=poli]').val();
  var dokter          = $('select[name=dokter]').val();
  var mode_antrean    = $('#form_kontrol input[name=mode_antrean_kontrol]:checked').val() || 'otomatis';

  var url = baseURL + '/oral_diagnostic/savekontrolbpjs?t=' + mlite.token;
  $.post(url, {
    no_rawat: no_rawat,
    no_rkm_medis: no_rkm_medis,
    tanggal_rujukan: tanggal_rujukan,
    tanggal_datang: tanggal_datang,
    diagnosa: diagnosa,
    terapi: terapi,
    alasan1: alasan1,
    rtl1: rtl1,
    dokter: dokter,
    poli: poli,
    mode_antrean: mode_antrean
  }, function(data) {
    var res = {};
    try { res = typeof data === 'object' ? data : JSON.parse(data); } catch(e) { res = {}; }
    if (res && res.status === 'error') {
      bootbox.alert(res.message || 'Gagal menyimpan surat kontrol!');
      $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      (res.message || 'Gagal menyimpan surat kontrol!')+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
      return;
    }
    $("#display").hide();
    var url = baseURL + '/oral_diagnostic/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis: no_rkm_medis}, function(data) {
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    ((res && res.message) ? res.message : "Data surat kontrol BPJS telah disimpan!")+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
    if (res && res.message) {
      bootbox.alert(res.message);
    }
  });
});

// tombol batal diklik
$("#form_soap").on("click", "#selesai_soap", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
  $("#form_kontrol").hide();
  $("#surat_kontrol").hide();
});

// ketika baris data diklik
//$("#display").on("click", ".layanan_obat", function(event){

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/oral_diagnostic/layanan?t=' + mlite.token;
  var layanan = $('input:text[name=layanan]').val();

  if(layanan!="") {
      $.post(url, {layanan: layanan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#layanan").html(data).show();
        $("#radiologi").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi atau diklik
$('input:text[name=radiologi]').on('input focus click', function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/oral_diagnostic/radiologi?t=' + mlite.token;
  var radiologi = $('input:text[name=radiologi]').val();

  $.post(url, {radiologi: radiologi} ,function(data) {
    $("#radiologi").html(data).show();
    $("#layanan").hide();
  });
});

// tombol toggle daftar radiologi
$("#form_rincian").on("click", "#btn_toggle_radiologi", function(e){
  e.preventDefault();
  if ($("#radiologi").is(":visible") && $.trim($("#radiologi").html()) !== "") {
    $("#radiologi").hide();
  } else {
    var baseURL = mlite.url + '/' + mlite.admin;
    var url    = baseURL + '/oral_diagnostic/radiologi?t=' + mlite.token;
    var radiologi = $('input:text[name=radiologi]').val();

    $.post(url, {radiologi: radiologi} ,function(data) {
      $("#radiologi").html(data).show();
      $("#layanan").hide();
    }).fail(function(xhr) {
      bootbox.alert('Gagal memuat daftar pemeriksaan radiologi (' + xhr.status + ').');
    });
  }
});

// tombol tutup pilihan radiologi
$("#radiologi").on("click", "#tutup_pilihan_radiologi", function(e){
  e.preventDefault();
  $("#radiologi").hide();
});
// end pencarian

// ketika baris data diklik
$("#layanan").on("click", ".pilih_layanan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var nm_perawatan = $(this).attr("data-nm_perawatan");
  var biaya = $(this).attr("data-biaya");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_jenis_prw);
  $('input:text[name=nm_perawatan]').val(nm_perawatan);
  $('input:text[name=biaya]').val(biaya);
  $('input:hidden[name=kat]').val(kat);

  $("#layanan").hide();
  $('#provider').show();
  $('#aturan_pakai').hide();
  $('#info_tambahan').hide();
  if ($('#pilih_provider').val() != '') {
    $('#pilih_provider').trigger('change');
  }
});

// ketika baris data diklik
$("#radiologi").on("click", ".pilih_radiologi", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var nm_perawatan = $(this).attr("data-nm_perawatan");
  var biaya = $(this).attr("data-biaya");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_jenis_prw);
  $('input:text[name=nm_perawatan]').val(nm_perawatan);
  $('input:text[name=biaya]').val(biaya);
  $('input:hidden[name=kat]').val(kat);

  $('#radiologi').hide();
  $('#provider').hide();
  $('#aturan_pakai').hide();
  $('#info_tambahan').show();
});

// ketika tombol simpan diklik
$("#form_rincian").on("click", "#simpan_rincian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat        = $('input:text[name=no_rawat]').val();
  var kd_jenis_prw 	  = $('input:hidden[name=kd_jenis_prw]').val();
  var provider        = $('select[name=provider]').val();
  var kode_provider   = $('input:text[name=kode_provider]').val();
  var kode_provider2   = $('input:text[name=kode_provider2]').val();
  var tgl_perawatan   = $('input:text[name=tgl_perawatan]').val();
  var jam_rawat       = $('#form_rincian #jam_reg').val() || $('input:text[name=jam_reg]').last().val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var informasi_tambahan = $('textarea[name=informasi_tambahan]').val();
  var diagnosa_klinis = $('input:text[name=diagnosa_klinis]').val();

  if (kat === 'tindakan') {
    if (!provider) {
      bootbox.alert('Silakan pilih Jenis Provider terlebih dahulu.');
      return;
    }
    if ((provider === 'rawat_jl_dr' || provider === 'rawat_jl_drpr') && !kode_provider) {
      bootbox.alert('Silakan pilih Nama Dokter dari daftar.');
      return;
    }
    if ((provider === 'rawat_jl_pr' || provider === 'rawat_jl_drpr') && !kode_provider2) {
      bootbox.alert('Silakan pilih Nama Perawat dari daftar.');
      return;
    }
  }

  var $btnRincian = $(this);
  if ($btnRincian.prop('disabled')) return false;
  var origRincianHtml = $btnRincian.html();
  $btnRincian.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');

  var url = baseURL + '/oral_diagnostic/savedetail?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  kd_jenis_prw   : kd_jenis_prw,
  provider       : provider,
  kode_provider  : kode_provider,
  kode_provider2 : kode_provider2,
  tgl_perawatan  : tgl_perawatan,
  jam_rawat      : jam_rawat,
  biaya          : biaya,
  aturan_pakai   : aturan_pakai,
  kat            : kat,
  jml            : jml,
  informasi_tambahan : informasi_tambahan,
  diagnosa_klinis : diagnosa_klinis
  }, function(data) {
    var res = null;
    try { res = (typeof data === 'object') ? data : JSON.parse(data); } catch(e) { res = null; }
    if (res && res.status === 'error') {
      bootbox.alert(res.message || 'Gagal menyimpan tindakan.');
      return;
    }

    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/oral_diagnostic/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data).focus();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=radiologi]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('textarea[name=informasi_tambahan]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('#info_tambahan').hide();
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  }).fail(function(xhr) {
    bootbox.alert('Gagal menyimpan rincian tindakan (' + xhr.status + ').');
  }).always(function() {
    $btnRincian.prop('disabled', false).html(origRincianHtml);
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_detail", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/hapusdetail?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");
  var provider = $(this).attr("data-provider");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat,
        provider: provider
      } ,function(data) {
        var url = baseURL + '/oral_diagnostic/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian rawat jalan telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_permintaan_rad", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/oral_diagnostic/hapuspermintaanrad?t=' + mlite.token;
  var noorder = $(this).attr("data-noorder");
  var no_rawat = $(this).attr("data-no_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        noorder: noorder,
        no_rawat: no_rawat
      } ,function(data) {
        var url = baseURL + '/oral_diagnostic/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data permintaan radiologi telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

function bersih(){
  $('input:text[name=no_rawat]').val("").prop("disabled", false);
  $('input:text[name=no_rkm_medis]').val("");
  $('input:text[name=nm_pasien]').val("");
  $('input:text[name=pasien]').val("");
  $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_lahir]').val("");
  $('input:text[name=jk]').val("");
  $('input:text[name=jenis_kelamin]').val("");
  $('input:text[name=alamat]').val("");
  $('input:text[name=no_tlp]').val("");
  $('input:text[name=telepon]').val("");
  $('input:text[name=pekerjaan]').val("");
  $('#stts_daftar').html("").hide();
  $('input:text[name=layanan]').val("");
  $('input:text[name=radiologi]').val("");
  $('textarea[name=informasi_tambahan]').val("");
  $('input:text[name=diagnosa_klinis]').val("");
  $('#info_tambahan').hide();
  $('#radiologi').hide();
  $('input:text[name=obat]').val("");
  $('input:text[name=nama_jenis]').val("");
  $('input:text[name=jumlah_jual]').attr("disabled", true);
  $('input:text[name=potongan]').attr("disabled", true);
  $('input:text[name=harga_jual]').val("");
  $('input:text[name=total]').val("");
  $('input:text[name=no_reg]').val("").prop("disabled", false);
}

$(document).click(function (event) {
    $('.dropdown-menu[data-parent]').hide();
});
$(document).on('click', '.table-responsive [data-toggle="dropdown"]', function () {
    if ($('body').hasClass('modal-open')) {
        throw new Error("This solution is not working inside a responsive table inside a modal, you need to find out a way to calculate the modal Z-index and add it to the element")
        return true;
    }

    $buttonGroup = $(this).parent();
    if (!$buttonGroup.attr('data-attachedUl')) {
        var ts = +new Date;
        $ul = $(this).siblings('ul');
        $ul.attr('data-parent', ts);
        $buttonGroup.attr('data-attachedUl', ts);
        $(window).resize(function () {
            $ul.css('display', 'none').data('top');
        });
    } else {
        $ul = $('[data-parent=' + $buttonGroup.attr('data-attachedUl') + ']');
    }
    if (!$buttonGroup.hasClass('open')) {
        $ul.css('display', 'none');
        return;
    }
    dropDownFixPosition($(this).parent(), $ul);
    function dropDownFixPosition(button, dropdown) {
        var dropDownTop = button.offset().top + button.outerHeight();
        dropdown.css('top', dropDownTop-60 + "px");
        dropdown.css('left', button.offset().left+7 + "px");
        dropdown.css('position', "absolute");

        dropdown.css('width', dropdown.width());
        dropdown.css('heigt', dropdown.height());
        dropdown.css('display', 'block');
        dropdown.appendTo('body');
    }
});

$('body').on('hidden.bs.modal', '.modal', function () {
    $(this).removeData('bs.modal');
});

$("#form").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

$("#form_berkasdigital").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_berkasdigital #jam_reg").val(data);
    });
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/oral_diagnostic/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#jam_rawat").val(data);
    });
});
   
$("#form_soap").on("click","#odontogram", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var id_pasien = $('input:text[name=no_rkm_medis]').val();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var loadURL =  baseURL + '/rawat_jalan/odontogram/' + id_pasien + '?no_rawat=' + encodeURIComponent(no_rawat) + '&t=' + mlite.token;

  var modal = $('#odontogramModal');
  var modalContent = $('#odontogramModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      modalContent.load(loadURL);
  }).modal();
  return false;
});

$("#form_soap").on("click",".assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();

  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/oral_diagnostic/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/oral_diagnostic/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

$(document).off('click', 'a[href="#ubah_dokter"]').on('click', 'a[href="#ubah_dokter"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_dokter = $(this).attr("data-kd_dokter");
  var url = baseURL + '/oral_diagnostic/ubahdokter?t=' + mlite.token;

  var selectHtml = $('#hidden_dokter_select').html();

  bootbox.dialog({
    title: "Ubah Dokter Kunjungan",
    message: "<p>Silahkan pilih dokter pengganti:</p>" + selectHtml,
    buttons: {
      cancel: {
        label: "Batal",
        className: 'btn-default'
      },
      ok: {
        label: "Simpan",
        className: 'btn-primary',
        callback: function() {
          var new_kd_dokter = $('.bootbox #pilih_ubah_dokter').val();
          function kirimUbahDokterOd(overrideKuota, overrideAlasan) {
            $.post(url, {
              no_rawat: no_rawat,
              kd_dokter: new_kd_dokter,
              override_kuota: overrideKuota || '',
              override_alasan: overrideAlasan || ''
            }, function(data) {
              var res = {};
              try { res = typeof data === 'object' ? data : JSON.parse(data); } catch(e) { res = {}; }
              if (res.status == 'success') {
                $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                res.message+
                "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                "</div>").show();
                if ($('#submit_periode_rawat_jalan').length) {
                  $('#submit_periode_rawat_jalan').trigger('click');
                } else {
                  $("#display").load(baseURL + '/oral_diagnostic/display?t=' + mlite.token);
                }
              } else if (res.code == 'QUOTA_FULL' && res.can_override) {
                bootbox.dialog({
                  title: '<i class="fa fa-ban text-danger"></i> Kuota Dokter Tujuan Penuh',
                  message: '<div class="alert alert-danger" style="margin-bottom:12px;">' + res.message + '</div>'
                    + '<div class="form-group" style="margin-bottom:0;">'
                    + '<label>Alasan Override Darurat / Cito (Opsional):</label>'
                    + '<input type="text" id="od_ubah_override_alasan" class="form-control" placeholder="Contoh: Pasien Cito atas izin DPJP">'
                    + '</div>',
                  buttons: {
                    cancel: { label: 'Batal', className: 'btn-default' },
                    override: {
                      label: 'Ubah Dokter (Override Cito)',
                      className: 'btn-danger',
                      callback: function() {
                        var alasan = ($('#od_ubah_override_alasan').val() || '').trim();
                        if (!alasan) {
                          alert('Alasan override wajib diisi!');
                          return false;
                        }
                        kirimUbahDokterOd('1', alasan);
                      }
                    }
                  }
                });
              } else {
                bootbox.alert(res.message || 'Gagal mengubah dokter.');
              }
            });
          }
          kirimUbahDokterOd('', '');
        }
      }
    }
  });

  $('.bootbox #pilih_ubah_dokter').val(kd_dokter);
  $('.bootbox select').selectator({
    useDimmer: false,
    useSearch: true,
    labels: {
      search: 'Cari...'
    }
  });
  event.stopPropagation();
  return false;
});

$(document).off('click', '.btn-tte').on('click', '.btn-tte', function(e) {
    e.preventDefault();
    var ref_type = $(this).attr('data-ref_type');
    var ref_id = $(this).attr('data-ref_id');
    var signer_name = $(this).attr('data-signer_name');
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/esignature/saveSignature?t=' + mlite.token;

    if ($('#tte-modal-style').length === 0) {
        $('head').append('<style id="tte-modal-style">'+
            '.modal-tte-center { display: flex !important; align-items: center; justify-content: center; background: rgba(0,0,0,0.5); }' +
            '.modal-tte-center .modal-dialog { margin: auto; width: 400px; max-width: 90vw; }' +
            '.modal-tte-center .modal-content { border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); border: none; }' +
            '.modal-tte-center .modal-header { border-bottom: none; padding-top: 20px; }' +
            '.modal-tte-center .modal-footer { border-top: none; background: #f8f9fa; border-radius: 0 0 12px 12px; padding: 15px 20px; }' +
            '.modal-tte-center .btn-tte-confirm { background: #3498db; color: white; border: none; padding: 8px 20px; border-radius: 20px; font-weight: bold; width: 100%; transition: all 0.3s; }' +
            '.modal-tte-center .btn-tte-confirm:hover { background: #2980b9; }' +
            '.modal-tte-center .btn-tte-cancel { color: #888; background: transparent; border: none; font-weight: bold; padding: 8px; width: 100%; margin-top: 5px; }' +
            '.modal-tte-center .btn-tte-cancel:hover { color: #555; }' +
        '</style>');
    }

    var formHtml = '<div class="text-center" style="padding: 10px;">' +
        '<i class="fa fa-lock fa-4x text-primary" style="margin-bottom: 20px; color: #3498db;"></i>' +
        '<h4 style="margin-bottom: 15px; color: #333; font-weight: bold;">Tanda Tangan Elektronik</h4>' +
        '<p class="text-muted" style="margin-bottom: 25px; font-size: 14px;">Masukkan kata sandi (login) akun MLITE Anda untuk memverifikasi dokumen ini.<br><strong style="color: #e74c3c;">Pastikan isian data telah benar dan sesuai.</strong></p>' +
        '<div class="form-group">' +
            '<input type="password" id="tte-passphrase-input" class="form-control text-center" placeholder="Kata Sandi" style="font-size: 18px; letter-spacing: 2px; padding: 20px 15px; border-radius: 8px; border: 2px solid #ddd; outline: none; box-shadow: none;">' +
        '</div>' +
    '</div>';

    var dialog = bootbox.dialog({
        message: formHtml,
        className: 'modal-tte-center',
        closeButton: false,
        buttons: {
            confirm: {
                label: 'VERIFIKASI SEKARANG',
                className: 'btn-tte-confirm',
                callback: function () {
                    var passphrase = $('#tte-passphrase-input').val();
                    if (passphrase === "") {
                        $('#tte-passphrase-input').css('border-color', '#e74c3c');
                        $('#tte-passphrase-input').animate({marginLeft: "-10px"}, 100).animate({marginLeft: "10px"}, 100).animate({marginLeft: "0"}, 100);
                        return false;
                    }

                    var processingDialog = bootbox.dialog({
                        message: '<p class="text-center mb-0" style="padding: 20px;"><i class="fa fa-spin fa-spinner fa-2x text-primary" style="margin-bottom:10px;"></i><br>Sedang memverifikasi...</p>',
                        closeButton: false,
                        className: 'modal-tte-center'
                    });

                    $.post(url, {
                        ref_type: ref_type,
                        ref_id: ref_id,
                        signer_name: signer_name,
                        passphrase: passphrase
                    }, function(response) {
                        processingDialog.modal('hide');
                        var res = {};
                        try {
                            res = typeof response === 'object' ? response : JSON.parse(response);
                        } catch(e) {
                            bootbox.alert({
                                message: 'Gagal: Sesi mungkin telah berakhir atau server mengalami kendala.',
                                className: 'modal-tte-center'
                            });
                            return;
                        }
                        if (res.status == 'success') {
                            bootbox.alert({
                                message: 'Sukses: Tanda tangan elektronik berhasil disimpan.',
                                className: 'modal-tte-center'
                            });
                            var container = $('#sign_container_' + ref_id);
                            if (container.length) {
                                var verifyUrl = mlite.url + '/esignature/verify/' + res.hash;
                                var qrClass = 'qr_' + res.hash.substring(0, 8);
                                container.html(
                                    '<a href="' + verifyUrl + '" target="_blank" class="rsgm-cppt-qr-card">' +
                                    '<div class="' + qrClass + ' rsgm-cppt-qr"></div>' +
                                    '<div class="rsgm-cppt-qr-meta">' +
                                      '<span class="rsgm-cppt-qr-ok"><i class="fa fa-check-circle"></i> Terverifikasi TTE</span>' +
                                      '<span class="rsgm-cppt-qr-sub">Klik QR untuk cek validitas</span>' +
                                    '</div>' +
                                    '</a>'
                                );
                                $('.' + qrClass).qrcode({
                                    width: 76,
                                    height: 76,
                                    text: res.hash
                                });
                            } else {
                                $("#display").load(baseURL + '/oral_diagnostic/display?t=' + mlite.token);
                            }
                        } else {
                            bootbox.alert({
                                message: 'Gagal: ' + (res.message || 'Kata sandi tidak valid.'),
                                className: 'modal-tte-center'
                            });
                        }
                    }).fail(function(xhr) {
                        processingDialog.modal('hide');
                        var res = {};
                        try { res = JSON.parse(xhr.responseText || '{}'); } catch(e) {}
                        bootbox.alert({
                            message: 'Gagal: ' + (res.message || 'Terjadi kesalahan pada server.'),
                            className: 'modal-tte-center'
                        });
                    });
                }
            },
            cancel: {
                label: 'Batal',
                className: 'btn-tte-cancel',
                callback: function() {}
            }
        }
    });

    dialog.on('shown.bs.modal', function() {
        $('#tte-passphrase-input').focus();
        $('#tte-passphrase-input').on('keypress', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                $('.btn-tte-confirm').click();
            }
        });
    });
});

{if: $mlite.websocket == 'ya'}

  {if: $mlite.websocket_proxy != ''}
    var URL_WEBSOCKET = "{$mlite.websocket_proxy}";
  {else}
    var URL_WEBSOCKET = "wss://<?php echo $_SERVER['HTTP_HOST'] ?>:3892";
  {/if}

  var ws = new WebSocket(URL_WEBSOCKET);
  var baseURL = mlite.url + '/' + mlite.admin;
  
  ws.onmessage = function(response){
    try{
      output = JSON.parse(response.data);
      if(output['action'] == 'simpan'){
        if(output['modul'] == 'oral_diagnostic'){
          reloadOdDisplayByActiveUnit('');
        }
      }
    }catch(e){
      console.log(e);
    }
  }
  
  
  ws.onclose = function(){
    // Jika terputus dari websocket server, maka mencoba terhubung kembali.
    var interval_reconnect_ws = setInterval(function(){
      if(ws.readyState != 0){
        if(ws.readyState == 1){ // readyState = 1 (Open) , berarti sudah terhubung dengan websocket. Maka gak perlu interval lagi.
          clearInterval(interval_reconnect_ws);
        }else{
          ws = new WebSocket(URL_WEBSOCKET);	
        }
      }
      
    },5000);
  }   

{/if}
