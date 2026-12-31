// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#form_berkasdigital").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$("#form_kontrol").hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/rawat_jalan/form?t=' + mlite.token);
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
  var url = baseURL + '/rawat_jalan/maxid?t=' + mlite.token;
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
  var url = baseURL + '/rawat_jalan/maxantrian?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  var kd_poli = $('select[name=kd_poli]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();
  var kd_pj = $('select[name=kd_pj]').val();
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();

  if (!kd_poli || kd_poli === '-') {
    alert('Silahkan pilih Poliklinik terlebih dahulu.');
    return;
  }
  if (!kd_dokter || kd_dokter === '-') {
    alert('Silahkan pilih Dokter terlebih dahulu.');
    return;
  }

  $.post(url, {
    kd_poli: kd_poli,
    kd_dokter: kd_dokter,
    kd_pj: kd_pj,
    tgl_registrasi: tgl_registrasi,
    no_rkm_medis: no_rkm_medis
  } ,function(data) {
    $('input:text[name=no_reg]').attr("disabled", false);
    $("#no_reg").val(data);
  });
});

$("#form").on("change", "select[name=kd_pj], select[name=kd_poli], select[name=kd_dokter]", function(){
  $('input:text[name=no_reg]').attr("disabled", false);
});

$("#form").on("click", "#simpan", function(event){
  event.preventDefault();
  var btnSimpan = $(this);
  if (btnSimpan.prop('disabled')) return false;

  var baseURL = mlite.url + '/' + mlite.admin;
  var $regForm = btnSimpan.closest('.rsgm-reg-form');
  if (!$regForm.length) $regForm = $('#form');

  var $noRawatEl = $regForm.find('#no_rawat');
  var no_rawat = ($noRawatEl.val() || '').trim();
  var no_reg = ($regForm.find('#no_reg').val() || '').trim();
  var tgl_registrasi = ($regForm.find('#tgl_registrasi').val() || '').trim();
  var jam_reg = ($regForm.find('#jam_reg').val() || '').trim();
  var no_rkm_medis = ($regForm.find('input:text[name=no_rkm_medis]').val() || '').trim();
  var kd_poli = ($regForm.find('select[name=kd_poli]').val() || '').trim();
  var kd_dokter = ($regForm.find('select[name=kd_dokter]').val() || '').trim();
  var kd_pj = ($regForm.find('select[name=kd_pj]').val() || '').trim();
  var stts_daftar = ($regForm.find('input:hidden[name=stts_daftar]').val() || '').trim();
  var is_edit = $noRawatEl.prop('disabled') ? '1' : '0';

  var url = baseURL + '/rawat_jalan/save?t=' + mlite.token;

  function kirimPendaftaran(overrideKuota, overrideAlasan) {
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
        is_edit: is_edit,
        override_kuota: overrideKuota || '',
        override_alasan: overrideAlasan || ''
      }
    }).done(function(raw) {
      var data = raw;
      if (typeof raw === 'string') {
        try { data = JSON.parse(raw); } catch (e) { data = { status: 'error', msg: 'Respon server tidak valid.' }; }
      }
      if (!data || typeof data !== 'object') {
        data = { status: 'error', msg: 'Respon server kosong.' };
      }
      try {
        if (data.status === 'success' || data.status === 'error') {
          var audio = new Audio('{?=url()?}/assets/sound/' + data.status + '.mp3');
          var p = audio.play();
          if (p && typeof p.catch === 'function') p.catch(function(){});
        }
      } catch (eAud) {}
      if(data.status == 'success') {
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'rawat_jalan'
          }
          ws.send(JSON.stringify(payload));
          console.log(payload);
        } else {
          $("#display").show().load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
        }
        bersih();
        $("#status_pendaftaran").hide();
        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pendaftaran rawat jalan telah disimpan!"+
        (data.no_rawat ? " (No. Rawat: <strong>" + $('<div>').text(data.no_rawat).html() + "</strong>)" : "") +
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      } else {
        if (data.code == 'QUOTA_FULL' && data.can_override) {
          bootbox.dialog({
            title: '<i class="fa fa-ban text-danger"></i> Kuota Dokter Penuh',
            message: '<div class="alert alert-danger" style="margin-bottom:12px;">' + data.msg + '</div>'
              + '<div class="form-group" style="margin-bottom:0;">'
              + '<label>Alasan Override Darurat / Cito (Hanya Role Admin / Medis):</label>'
              + '<input type="text" id="rj_override_alasan" class="form-control" placeholder="Contoh: Pasien Cito / Nyeri Akut atas izin DPJP">'
              + '</div>',
            buttons: {
              cancel: { label: 'Batal / Pilih Tanggal Lain', className: 'btn-default' },
              override: {
                label: 'Simpan Override Cito',
                className: 'btn-danger',
                callback: function() {
                  var alasan = ($('#rj_override_alasan').val() || '').trim();
                  if (!alasan) {
                    alert('Alasan override darurat/cito wajib diisi!');
                    return false;
                  }
                  kirimPendaftaran('1', alasan);
                }
              }
            }
          });
        } else if (data.code == 'QUOTA_FULL' || data.code == 'OVERRIDE_FORBIDDEN' || data.code == 'DOKTER_CUTI') {
          bootbox.alert('<div class="alert alert-danger" style="margin-bottom:0;">' + (data.msg || 'Pendaftaran tidak dapat dilanjutkan.') + '</div>');
        }
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Gagal menyimpan data pendaftaran rawat jalan!<br>"+
        (data.msg || data.message || 'Terjadi kesalahan saat menyimpan data.')+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }
    }).fail(function(xhr) {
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
      "Gagal menyimpan data pendaftaran rawat jalan!<br>"+
      $('<div>').text(errMsg).html()+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    }).always(function() {
      btnSimpan.prop('disabled', false).html(origHtml);
    });
  }

  if(no_rkm_medis == '') {
    alert('Data pasien rawat masih kosong! Silahkan pilih pasien.');
  } else if(!kd_poli || kd_poli === '-') {
    alert('Silahkan pilih Poliklinik terlebih dahulu.');
  } else if(!kd_dokter || kd_dokter === '-') {
    alert('Silahkan pilih Dokter terlebih dahulu.');
  } else if(stts_daftar !== '' && stts_daftar !== 'Baru' && stts_daftar !== 'Lama' && stts_daftar !== '-') {
    bootbox.alert(stts_daftar.indexOf('Transaksi tanggal') === 0 ? (stts_daftar + '. Silahkan hubungi kasir atau admin!') : 'Ada tagihan belum diselesaikan. Silahkan hubungi kasir atau admin!');
  } else {
    kirimPendaftaran('', '');
  }
});



$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/rawat_jalan/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'rawat_jalan') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/rawat_jalan/statusdaftar?t=' + mlite.token;

    $.post(url, {no_rawat: no_rawat} ,function(data) {
      $("#stts_daftar").html(data).show();
      var get_stts_daftar = $('input:text[name=get_stts_daftar]').val();
      $('input:hidden[name=stts_daftar]').val(get_stts_daftar);
    });
  });
  {/if}
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapus?t=' + mlite.token;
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
            $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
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
  }
  if (kd_dokter && kd_dokter.trim() !== '') {
    $('#sep_dpjp_yang_melayani_kode').val(kd_dokter);
    $('#sep_dpjp_pelayanan_kode').val(kd_dokter);
  }

  // 5. Tampilkan form SEP
  $("#display").hide();
  $("#form_rincian").hide();
  $("#form").hide();
  $("#notif").hide();
  $("#form_soap").hide();
  $("#form_kontrol").hide();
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
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir} ,function(data) {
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'selesai';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'lunas';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#belum_rme_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum_rme';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();
});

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

    var no_rawat        = $('input:text[name=no_rawat]').val();
    var tgl_perawatan   = $('#soap_tgl_perawatan').val();
    var jam_rawat       = $('#soap_jam_rawat').val();
    var suhu_tubuh      = $('input:text[name=suhu_tubuh]').val();
    var tensi           = $('input:text[name=tensi]').val();
    var nadi            = $('input:text[name=nadi]').val();
    var respirasi       = $('input:text[name=respirasi]').val();
    var tinggi          = $('input:text[name=tinggi]').val();
    var berat           = $('input:text[name=berat]').val();
    var gcs             = $('input:text[name=gcs]').val();
    var kesadaran       = $('input:text[name=kesadaran]').val();
    var alergi          = $('input:text[name=alergi]').val();
    var alergi          = $('input:text[name=alergi]').val();
    var lingkar_perut   = $('input:text[name=lingkar_perut]').val();
    var keluhan         = $('textarea[name=keluhan]').val();
    var pemeriksaan     = $('textarea[name=pemeriksaan]').val();
    var penilaian       = $('textarea[name=penilaian]').val();
    var rtl             = $('textarea[name=rtl]').val();
    var instruksi       = $('textarea[name=instruksi]').val();
    var evaluasi        = $('textarea[name=evaluasi]').val();
    var spo2            = $('input:text[name=spo2]').val();
    var kasus_poli      = $('input[name=kasus_poli]:checked').val() || $('input[name=status_poli]:checked').val();
    var status_poli     = kasus_poli;
    var stts_daftar     = $('input[name=stts_daftar]:checked').val();

    var url = baseURL + '/rawat_jalan/savesoap?t=' + mlite.token;
    var payload = {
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
      kasus_poli : kasus_poli,
      status_poli : status_poli,
      stts_daftar : stts_daftar
    };

    var reloadSoap = function() {
      $("#display").hide();
      $.post(baseURL + '/rawat_jalan/soap?t=' + mlite.token, { no_rawat : no_rawat }, function(data) {
        $("#soap").html(data).show();
      });
      var dt = new Date();
      var tgl = dt.getFullYear() + '-' + ('0' + (dt.getMonth() + 1)).slice(-2) + '-' + ('0' + dt.getDate()).slice(-2);
      $('input:text[name=tgl_registrasi]').val(tgl);
    };

    if (window.RSGMSoapRevision) {
      RSGMSoapRevision.saveSoap('rawat_jalan', url, payload, reloadSoap);
    } else {
      $.post(url, payload, function() {
        reloadSoap();
      });
    }
  {/if}
});

// ketika tombol hapus ditekan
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
  var stts_daftar = $(this).attr("data-stts_daftar");
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli");
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }

  window.scrollTo({ top: 0, behavior: 'smooth' });
});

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

  $('input:text[name=tgl_perawatan]').val(tgl_perawatan);
  $('input:text[name=jam_rawat]').val(jam_rawat);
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
  var stts_daftar = $(this).attr("data-stts_daftar");
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli");
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }
  if (window.RSGMSoapRevision) {
    RSGMSoapRevision.enterEdit($(this), 'rawat_jalan');
  }

});

// ketika tombol hapus ditekan (Soft-Delete VOID)
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var $btn = $(this);
  var url = baseURL + '/rawat_jalan/hapussoap?t=' + mlite.token;
  var no_rawat = $btn.attr("data-no_rawat");

  if (window.RSGMSoapRevision) {
    RSGMSoapRevision.voidSoap($btn, 'rawat_jalan', url, function() {
      $.post(baseURL + '/rawat_jalan/soap?t=' + mlite.token, { no_rawat: no_rawat }, function(data) {
        $("#soap").html(data).show();
      });
      RSGMSoapRevision.resetEdit(true);
    });
    return;
  }

  var tgl_perawatan = $btn.attr("data-tgl_perawatan");
  var jam_rawat = $btn.attr("data-jam_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin membatalkan catatan SOAP ini?", function(result){
    if (result){
      $.post(url, {
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat
      } ,function() {
        $.post(baseURL + '/rawat_jalan/soap?t=' + mlite.token, { no_rawat : no_rawat }, function(data) {
          $("#soap").html(data).show();
        });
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

// tombol batal diklik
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

// ketika tombol hapus ditekan
$("#surat_kontrol").on("click",".hapus_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapuskontrol?t=' + mlite.token;
  var no_reg = $(this).attr("data-no_reg");
  var tanggal_periksa = $(this).attr("data-tanggal_periksa");
  var kd_dokter = $(this).attr("data-kd_dokter");
  var kd_poli = $(this).attr("data-kd_poli");
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_reg: no_reg,
        tanggal_periksa: tanggal_periksa,
        kd_dokter: kd_dokter,
        kd_poli: kd_poli,
        no_rkm_medis: no_rkm_medis
      } ,function(data) {
        //console.log(data);
        var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
        $.post(url, {no_rkm_medis : no_rkm_medis,
        }, function(data) {
          // tampilkan data
          $("#surat_kontrol").html(data).show();
        });
        /*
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
        var dt = new Date();
        var tgl = dt.getFullYear() + '-' + ('0' + (dt.getMonth() + 1)).slice(-2) + '-' + ('0' + dt.getDate()).slice(-2);
        var jam = ('0' + dt.getHours()).slice(-2) + ':' + ('0' + dt.getMinutes()).slice(-2) + ':' + ('0' + dt.getSeconds()).slice(-2);
        $('input:text[name=tgl_perawatan]').val(tgl);
        $('input:text[name=tgl_registrasi]').val(tgl);
        $('input:text[name=jam_rawat]').val(jam);
        */
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian riwayat telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/rawat_jalan/layanan?t=' + mlite.token;
  var layanan = $('input:text[name=layanan]').val();

  if(layanan!="") {
      $.post(url, {layanan: layanan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#layanan").html(data).show();
        $("#obat").hide();
      });
  }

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
  $("#form_kontrol").hide();

  // Trigger change event on provider to fetch the correct cost if a provider is already selected
  if ($('#pilih_provider').val() != '') {
      $('#pilih_provider').trigger('change');
  }
});

// ketika tombol panggil ditekan
$("#display").on("click",".panggil", function(event){
  event.preventDefault();
  var btn = $(this);
  var baseURL = mlite.url + '/' + mlite.admin;
  var nm_pasien = btn.attr("data-nm_pasien") || '';
  var nm_poli = btn.attr("data-nm_poli") || '';
  var no_reg = btn.attr("data-no_reg") || '';
  var no_rawat = btn.attr("data-no_rawat") || '';
  var no_rkm_medis = btn.attr("data-no_rkm_medis") || '';
  var kd_poli = btn.attr("data-kd_poli") || '';
  var kd_dokter = btn.attr("data-kd_dokter") || '';

  btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i><span class="hidden-xs hidden-sm"> Memanggil...</span>');

  // Kirim event panggilan ke server (update state TV Display & Task ID BPJS)
  $.ajax({
    url: baseURL + '/rawat_jalan/panggilpasien?t=' + mlite.token,
    type: 'POST',
    data: {
      no_rawat: no_rawat,
      no_rkm_medis: no_rkm_medis,
      kd_poli: kd_poli,
      kd_dokter: kd_dokter,
      no_reg: no_reg,
      nm_pasien: nm_pasien,
      nm_poli: nm_poli
    },
    dataType: 'json',
    complete: function() {
      setTimeout(function() {
        btn.prop('disabled', false).html('<i class="fa fa-bullhorn"></i><span class="hidden-xs hidden-sm"> Dipanggil</span>');
      }, 1500);
    }
  });

  // Sintesis Suara Pemanggilan Pasien
  function speakPatient() {
    var textToSpeak = nm_pasien + ", nomor antrean " + no_reg + ", silakan menuju " + nm_poli;
    if (typeof responsiveVoice !== 'undefined' && responsiveVoice.voiceSupport()) {
      try {
        responsiveVoice.speak(nm_pasien + ", nomor antrian " + no_reg + ", ke " + nm_poli, "Indonesian Male", {pitch: 1, rate: 0.85, volume: 2});
        return;
      } catch (e) {}
    }
    if ('speechSynthesis' in window) {
      window.speechSynthesis.cancel();
      var utterance = new SpeechSynthesisUtterance(textToSpeak);
      utterance.lang = 'id-ID';
      utterance.rate = 0.85;
      utterance.pitch = 1.0;
      window.speechSynthesis.speak(utterance);
    }
  }

  speakPatient();
});
// akhir kode panggil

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
  var jam_rawat       = $('input:text[name=jam_rawat]').val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var jml_tindakan    = $('input:text[name=jml_tindakan]').val();

  var url = baseURL + '/rawat_jalan/savedetail?t=' + mlite.token;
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
  jml_tindakan   : jml_tindakan
  }, function(data) {

    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token, {
    } ,function(data) {
      $("#form_rincian #rincian_jam_reg").val(data);
      $('input:text[name=jam_rawat]').last().val(data).focus();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("").prop("readonly", true);
    $('select[name=provider]').val("");
    if ($('select[name=provider]').hasClass('selectpicker')) {
        $('select[name=provider]').selectpicker('refresh');
    }
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('#rawat_jl_dr').hide();
    $('#rawat_jl_pr').hide();
    $('input:text[name=jam_rawat]').last().val("");
    $('input:text[name=jml_tindakan]').val("1");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_detail", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapusdetail?t=' + mlite.token;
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
        var url = baseURL + '/rawat_jalan/rincian?t=' + mlite.token;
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

// ketika tombol hapus semua ditekan
$("#rincian").on("click",".hapus_semua_detail", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapussemuadetail?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus semua rincian tindakan ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat
      } ,function(data) {
        var url = baseURL + '/rawat_jalan/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Semua data rincian rawat jalan telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol simpan diklik
function cekKuotaFormKontrolRj() {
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
  $.post(baseURL + '/rawat_jalan/cekkuota?t=' + mlite.token, {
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

function autofillFormKontrolRj(forceOverwrite) {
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
  $.post(baseURL + '/rawat_jalan/autofillkontrol?t=' + mlite.token, { no_rawat: no_rawat }, function(res) {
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
      if (pjBox.length) {
        pjBox.html('<div class="alert alert-success" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-shield"></i> <strong>Pasien Penjamin BPJS:</strong> Klik tombol <strong>Terbitkan Surat Kontrol BPJS</strong> agar Surat Kontrol langsung terkirim ke <b>Server VClaim BPJS</b> sekaligus tersimpan di <b>Rincian Kontrol</b> internal.</div>').show();
      }
    } else if (data.kd_pj) {
      $('#form_kontrol #simpan_kontrol').show();
      $('#form_kontrol #simpan_kontrol_bpjs').hide();
      if (pjBox.length) {
        pjBox.html('<div class="alert alert-info" style="margin-bottom:0; padding:8px 12px; font-size:12px;"><i class="fa fa-info-circle"></i> <strong>Pasien Non-BPJS (' + $('<div>').text(data.png_jawab || data.kd_pj).html() + '):</strong> Gunakan tombol <strong>Simpan Kontrol Internal (Non-BPJS)</strong>.</div>').show();
      }
    } else {
      $('#form_kontrol #simpan_kontrol').show();
      $('#form_kontrol #simpan_kontrol_bpjs').show();
      if (pjBox.length) pjBox.hide();
    }
  });
}

$('#form_kontrol').on('click', '.btn-alasan-chip', function() {
  var txt = $(this).attr('data-text') || '';
  $('#form_kontrol textarea[name=alasan1]').val(txt).focus();
});
$('#form_kontrol').on('click', '#btn_reload_autofill_kontrol', function() {
  autofillFormKontrolRj(true);
  setTimeout(cekKuotaFormKontrolRj, 50);
});

$('#form_kontrol').on('change dp.change blur', 'input[name=tanggal_datang]', cekKuotaFormKontrolRj);
$(document).on('click', 'a[href="#surat_kontrol"]', function() {
  setTimeout(function() {
    autofillFormKontrolRj(true);
    cekKuotaFormKontrolRj();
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

  var url = baseURL + '/rawat_jalan/savekontrol?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  no_rkm_medis   : no_rkm_medis,
  tanggal_rujukan       : tanggal_rujukan,
  tanggal_datang  : tanggal_datang,
  diagnosa : diagnosa,
  terapi  : terapi,
  alasan1      : alasan1,
  rtl1          : rtl1,
  dokter : dokter,
  poli : poli
  }, function(data) {
    //console.log(data);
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
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis : no_rkm_medis,
    }, function(data) {
      // tampilkan data
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=racikan]').val("");
    $('input:text[name=nama_racik]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    ((res && res.message) ? res.message : "Data surat kontrol telah disimpan!")+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
    if (res && res.message) {
      bootbox.alert(res.message);
    }
  });
});

// ketika tombol simpan diklik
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
  var mode_antrean    = 'mandiri';

  var url = baseURL + '/rawat_jalan/savekontrolbpjs?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  no_rkm_medis   : no_rkm_medis,
  tanggal_rujukan       : tanggal_rujukan,
  tanggal_datang  : tanggal_datang,
  diagnosa : diagnosa,
  terapi  : terapi,
  alasan1      : alasan1,
  rtl1          : rtl1,
  dokter : dokter,
  poli : poli,
  mode_antrean : mode_antrean
  }, function(data) {
    //console.log(data);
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
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis : no_rkm_medis,
    }, function(data) {
      // tampilkan data
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=racikan]').val("");
    $('input:text[name=nama_racik]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    ((res && res.message) ? res.message : "Data surat kontrol telah disimpan!")+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
    if (res && res.message) {
      bootbox.alert(res.message);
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
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

$("#form_berkasdigital").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_berkasdigital #jam_reg").val(data);
    });
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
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
      modalContent.load(baseURL + '/rawat_jalan/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_jalan/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Handler untuk assessment di display juga
$("#display").on("click",".assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");

  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_jalan/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_jalan/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Event delegation untuk rujuk internal - bekerja untuk elemen dinamis
$(document).on('click', 'a[href="#rujuk_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var url = baseURL + '/rawat_jalan/rujukaninternal?t=' + mlite.token;
  var url_get = baseURL + '/rawat_jalan/getrujukaninternal?t=' + mlite.token;

  $.post(url_get, {no_rawat: no_rawat}, function(data) {
    var rujukan = JSON.parse(data);
    var kd_poli_val = '';
    var kd_dokter_val = '';
    var isi_rujukan_val = '';
    var jawab_rujukan_val = '';
    var disabled_attr = '';

    if(rujukan) {
        kd_poli_val = rujukan.kd_poli;
        kd_dokter_val = rujukan.kd_dokter;
        isi_rujukan_val = rujukan.isi_rujukan;
        jawab_rujukan_val = rujukan.jawab_rujukan;
        disabled_attr = ' disabled';
    }

    var rujuk_internal = ''
        + '<div class="alert alert-info" style="font-size:12px; line-height:1.45; margin-bottom:14px; padding:10px 12px; background-color:#eff6ff; border:1px solid #bfdbfe; border-left:4px solid #3b82f6; color:#1e40af; border-radius:4px;">'
        + '<i class="fa fa-info-circle"></i> <strong>Catatan Konsul Internal:</strong><br>'
        + 'Fitur ini untuk <strong>konsultasi medis antar dokter di hari yang sama</strong> (1 episode rawat jalan, tidak perlu SEP baru).<br>'
        + '<em>*Jika pasien dialihkan untuk tindakan di <strong>hari yang berbeda</strong>, gunakan menu <strong>Surat Kontrol</strong> ke poli tujuan.</em>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Pilih Poli</label>'
        + '<select name="kd_poli" id="kd_poli" class="form-control" data-use-dimmer="false">'
        + '{loop: $mlite.poliklinik}'
        + '<option value="{$value.kd_poli}">{$value.nm_poli}</option>'
        + '{/loop}'
        + '</select>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Pilih Dokter</label>'
        + '<select name="kd_dokter" id="kd_dokter" class="form-control" data-use-dimmer="false">'
        + '{loop: $mlite.dokter}'
        + '<option value="{$value.kd_dokter}">{$value.nm_dokter}</option>'
        + '{/loop}'
        + '</select>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Isi Rujukan</label>'
        + '<textarea name="isi_rujukan" id="isi_rujukan" class="form-control" rows="6">' + isi_rujukan_val + '</textarea>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Jawab Rujukan</label>'
        + '<textarea name="jawab_rujukan" id="jawab_rujukan" class="form-control" rows="6" ' + disabled_attr + '>' + jawab_rujukan_val + '</textarea>'
        + '</div>'
        + '';

    // tampilkan dialog konfirmasi
    bootbox.dialog({
      message: rujuk_internal,
      title: 'Rujuk Internal',
      buttons: {
        main: {
          label: 'Simpan',
          className: 'btn-primary',
          callback() {
            var kd_poli = $('#kd_poli').val();
            var kd_dokter = $('#kd_dokter').val();
            var isi_rujukan = $('#isi_rujukan').val();
            var jawab_rujukan = $('#jawab_rujukan').val();  
            $.post(url, {
              no_rawat: no_rawat,
              kd_poli: kd_poli,
              kd_dokter: kd_dokter,
              isi_rujukan: isi_rujukan,
              jawab_rujukan: jawab_rujukan,
            } ,function(data) {
              var data = JSON.parse(data);
              alert(data.message);
              // Reload display setelah simpan
              $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
            });
          }
        }
      }
    });

    // Set values for selects if they exist
    if(kd_poli_val) {
        $('#kd_poli').val(kd_poli_val);
    }
    if(kd_dokter_val) {
        $('#kd_dokter').val(kd_dokter_val);
    }

    $('select').not(':disabled').selectator();
  });

  event.stopPropagation();
  return false;
});

// Event delegation untuk edit rujukan internal
$(document).on('click', 'a[href="#jawab_rujukan_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var dokter_tujuan = $(this).attr("data-dokter_tujuan");
  var poli_tujuan = $(this).attr("data-poli_tujuan");
  var keterangan = $(this).attr("data-keterangan");
  var keterangan_jawab = $(this).attr("data-keterangan_jawab");
  var url = baseURL + '/rawat_jalan/editrujukaninternal?t=' + mlite.token;
  var edit_rujukan_internal = ''
      + '<div class="form-group">'
      + '<label for="status_keluar">Poli Tujuan</label>'
      + '<input type="text" value="' + poli_tujuan + '" class="form-control" readonly>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Dokter Tujuan</label>'
      + '<input type="text" value="' + dokter_tujuan + '" class="form-control" readonly>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Isi Rujukan</label>'
      + '<textarea name="isi_rujukan" id="isi_rujukan" class="form-control" rows="6" readonly> ' + keterangan + ' </textarea>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Jawab Rujukan</label>'
      + '<textarea name="jawab_rujukan" id="jawab_rujukan" class="form-control" rows="6" required> ' + keterangan_jawab + ' </textarea>'
      + '</div>'
      + '';

  // tampilkan dialog konfirmasi
  bootbox.dialog({
    message: edit_rujukan_internal,
    title: 'Jawab Rujukan Internal',
    buttons: {
      main: {
        label: 'Update',
        className: 'btn-primary',
        callback() {
          var jawab_rujukan = $('#jawab_rujukan').val();
          $.post(url, {
            no_rawat: no_rawat,
            jawab_rujukan: jawab_rujukan,
          } ,function(data) {
            var data = JSON.parse(data);
            alert(data.message);
            // Reload display setelah update
            $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
          });
        }
      }
    }
  });
  $('select').selectator();
  event.stopPropagation();
  return false;
});

// Event delegation untuk hapus rujukan internal
$(document).on('click', 'a[href="#hapus_rujukan_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var url = baseURL + '/rawat_jalan/hapusrujukaninternal?t=' + mlite.token;

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus rujukan internal ini?", function(result){
    if (result){
      $.post(url, {
        no_rawat: no_rawat
      } ,function(data) {
        // console.log(data);
        var data = JSON.parse(data);
        alert(data.message);
        // Reload display setelah hapus
        $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
      });
    }
  });
  event.stopPropagation();
  return false;
});

$(document).on('click', 'a[href="#ubah_dokter"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_dokter = $(this).attr("data-kd_dokter");
  var url = baseURL + '/rawat_jalan/ubahdokter?t=' + mlite.token;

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
          function kirimUbahDokter(overrideKuota, overrideAlasan) {
            $.post(url, {
              no_rawat: no_rawat,
              kd_dokter: new_kd_dokter,
              override_kuota: overrideKuota || '',
              override_alasan: overrideAlasan || ''
            }, function(data) {
              var res = JSON.parse(data);
              if(res.status == 'success') {
                $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                res.message+
                "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                "</div>").show();
                $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
              } else if (res.code == 'QUOTA_FULL' && res.can_override) {
                bootbox.dialog({
                  title: '<i class="fa fa-ban text-danger"></i> Kuota Dokter Tujuan Penuh',
                  message: '<div class="alert alert-danger" style="margin-bottom:12px;">' + res.message + '</div>'
                    + '<div class="form-group" style="margin-bottom:0;">'
                    + '<label>Alasan Override Darurat / Cito (Opsional):</label>'
                    + '<input type="text" id="rj_ubah_override_alasan" class="form-control" placeholder="Contoh: Penggantian DPJP Cito atas izin dokter">'
                    + '</div>',
                  buttons: {
                    cancel: { label: 'Batal', className: 'btn-default' },
                    override: {
                      label: 'Ubah Dokter (Override Cito)',
                      className: 'btn-danger',
                      callback: function() {
                        var alasan = ($('#rj_ubah_override_alasan').val() || '').trim();
                        if (!alasan) {
                          alert('Alasan override wajib diisi!');
                          return false;
                        }
                        kirimUbahDokter('1', alasan);
                      }
                    }
                  }
                });
              } else {
                bootbox.alert(res.message);
              }
            });
          }
          kirimUbahDokter('', '');
        }
      }
    }
  });
  
  $('.bootbox #pilih_ubah_dokter').val(kd_dokter);
  $('.bootbox select').selectator();
  event.stopPropagation();
  return false;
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
        if(output['modul'] == 'rawat_jalan'){
          $("#rawat_jalan #display").show().load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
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


$(document).on('click', '.btn-tte', function(e) {
    e.preventDefault();
    var ref_type = $(this).attr('data-ref_type');
    var ref_id = $(this).attr('data-ref_id');
    var signer_name = $(this).attr('data-signer_name');
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/esignature/saveSignature?t=' + mlite.token;
    
    // Inject CSS for vertical centering and elegant modal width if not exists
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
                        // wiggle effect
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
                                message: '❌ Gagal: Sesi mungkin telah berakhir atau server mengalami kendala.<br><br><small style="color:red; max-height:200px; overflow-y:auto; display:block;">' + (typeof response === 'string' ? response : 'Unknown Error') + '</small>',
                                className: 'modal-tte-center'
                            });
                            return;
                        }
                        if (res.status == 'success') {
                            bootbox.alert({
                                message: '✅ Sukses: Tanda tangan elektronik berhasil disimpan.',
                                className: 'modal-tte-center'
                            });
                            var container = $('#sign_container_' + ref_id);
                            if (container.length) {
                                container.closest('.rsgm-cppt-card, .rsgm-soap-entry, tr').find('.rsgm-soap-tte-warn-badge').remove();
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
                                    text: res.qr_payload || res.hash
                                });
                            } else {
                                $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
                            }
                        } else {
                            bootbox.alert({
                                message: '❌ Gagal: ' + (res.message || 'Kata sandi tidak valid.'),
                                className: 'modal-tte-center'
                            });
                        }
                    }).fail(function(xhr) {
                        processingDialog.modal('hide');
                        var res = {};
                        try { res = JSON.parse(xhr.responseText || '{}'); } catch(e) {}
                        bootbox.alert({
                            message: '❌ Gagal: ' + (res.message || 'Terjadi kesalahan pada server.'),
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
            if (e.which === 13) { // Enter key
                e.preventDefault();
                $('.btn-tte-confirm').click();
            }
        });
    });
});