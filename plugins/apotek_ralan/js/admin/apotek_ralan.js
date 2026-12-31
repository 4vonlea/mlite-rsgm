// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$('#daftar_racikan').hide();

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'semua';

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
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$('#manage').on('click', '#belum_serah_kfa_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum_serah_kfa';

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
  });

});

$("#display").on("click", ".soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");

  $('input:text[name=no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $('input:text[name=tgl_registrasi]').val(tgl_registrasi);
  $("#display").hide();

  var url = baseURL + '/apotek_ralan/soap?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  }, function(data) {
    // tampilkan data
    $("#form_rincian").hide();
    $("#form").hide();
    $("#notif").hide();
    $("#form_soap").show();
    $("#soap").html(data).show();
  });
});

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  if (typeof window.cekOrderBaruApotek === "function") {
    window.cekOrderBaruApotek();
  }
});

// ketika baris data diklik
$("#display").on("click", ".layanan_obat", function(event){
  // Jangan buka rincian jika yang diklik adalah tombol panggil atau aksi lainnya
  if ($(event.target).closest('.apotek-panggil, button, a').length > 0) {
    return;
  }
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'apotek_ralan') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");

  $('input:text[name=no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $("#display").hide();

  var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  }, function(data) {
    // hapus modal sebelumnya jika ada
    $('#modal_gudangbarang').remove();
    $('.modal-backdrop').remove();
    $('body').removeClass('modal-open');
    
    // tampilkan data
    $("#form_rincian").show();
    $("#form").hide();
    $("#notif").hide();
    $("#rincian").html(data).show();
  });
  {/if}
});

// ketika inputbox pencarian diisi
$('input:text[name=obat]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/apotek_ralan/obat?t=' + mlite.token;
  var obat = $('input:text[name=obat]').val();

  if(obat!="") {
      $.post(url, {obat: obat} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#obat").html(data).show();
        $("#layanan").hide();
      });
  }

});
// end pencarian

// ketika baris data diklik
$("#obat").on("click", ".pilih_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kode_brng = $(this).attr("data-kode_brng");
  var nama_brng = $(this).attr("data-nama_brng");
  var biaya = $(this).attr("data-dasar");
  var stok = $(this).attr("data-stok");
  var stokminimal = $(this).attr("data-stokminimal");
  var kat = $(this).attr("data-kat");

  if(stok < stokminimal) {
    alert('Stok obat ' + nama_brng + ' tidak mencukupi.');
    $('input:hidden[name=kd_jenis_prw]').val();
    $('input:text[name=nm_perawatan]').val();
    $('input:text[name=biaya]').val();
    $('input:hidden[name=kat]').val();
  } else {
    $('input:hidden[name=kd_jenis_prw]').val(kode_brng);
    $('input:text[name=nm_perawatan]').val(nama_brng);
    $('input:text[name=biaya]').val(biaya);
    $('input:hidden[name=kat]').val(kat);
  }

  $('#obat').hide();
  $('#aturan_pakai').show();
  $('#rawat_jl_dr').show();
});

// ketika inputbox pencarian diisi
$('input:text[name=racikan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/apotek_ralan/racikan?t=' + mlite.token;
  var racikan = $('input:text[name=racikan]').val();

  if(racikan!="") {
      $.post(url, {racikan: racikan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
      console.log(data);
        $("#racikan").html(data).show();
        $("#layanan").hide();
        $("#obat").hide();
        $("#radiologi").hide();
        $("#laboratorium").hide();
      });
  }

});
// end pencarian

// ketika baris data diklik
$("#racikan").on("click", ".pilih_racikan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_racik = $(this).attr("data-kd_racik");
  var nm_racik = $(this).attr("data-nm_racik");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_racik);
  $('input:text[name=nm_perawatan]').val(nm_racik);
  $('input:text[name=biaya]').val('');
  $('input:hidden[name=kat]').val(kat);

  $('#racikan').hide();
  $('#aturan_pakai').show();
  $('#daftar_racikan').show();

});

$('select').selectator('destroy');
$('.databarang_ajax').selectator({
  labels: {
    search: 'Cari obat...'
  },
  load: function (search, callback) {
    if (search.length < this.minSearchLength) return callback();
    $.ajax({
      url: '{?=url()?}/{?=ADMIN?}/apotek_ralan/ajax?show=databarang&nama_brng=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
      type: 'GET',
      dataType: 'json',
      success: function(data) {
        callback(data.slice(0, 100));
        console.log(data);
      },
      error: function() {
        callback();
      }
    });
  },
  delay: 300,
  minSearchLength: 1,
  valueField: 'kode_brng',
  textField: 'nama_brng'
});

// ketika tombol simpan diklik
$("#form_rincian").on("click", "#simpan_rincian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat        = $('input:text[name=no_rawat]').val();
  var kd_jenis_prw 	  = $('input:hidden[name=kd_jenis_prw]').val();
  var provider        = $('select[name=provider]').val();
  var kode_provider   = $('input:text[name=kode_provider]').val();
  var tgl_perawatan   = $('input:text[name=tgl_perawatan]').val();
  var jam_rawat       = $('input:text[name=jam_rawat]').val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var nama_racik      = $('input:text[name=nama_racik]').val();
  var keterangan      = $('textarea[name=keterangan]').val();
  var kode_brng       = JSON.stringify($('select[name=kode_brng]').serializeArray());
  var kandungan       = JSON.stringify($('input:text[name=kandungan]').serializeArray());
  var embalase        = $('input:text[name=embalase]').val();
  var tuslah          = $('input:text[name=tuslah]').val();

  if (embalase === '' || tuslah === '') {
    bootbox.alert("Embalase dan Tuslah wajib diisi!");
    return false;
  }

  console.log(kode_brng);

  var url = baseURL + '/apotek_ralan/savedetail?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  kd_jenis_prw   : kd_jenis_prw,
  provider       : provider,
  kode_provider  : kode_provider,
  tgl_perawatan  : tgl_perawatan,
  jam_rawat      : jam_rawat,
  biaya          : biaya,
  aturan_pakai   : aturan_pakai,
  kat            : kat,
  jml            : jml,
  nama_racik     : nama_racik,
  keterangan     : keterangan,
  kode_brng      : kode_brng,
  kandungan      : kandungan, 
  embalase       : embalase,
  tuslah         : tuslah
  }, function(data) {
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusresep?t=' + mlite.token;
  var no_resep = $(this).attr("data-no_resep");
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_peresepan = $(this).attr("data-tgl_peresepan");
  var jam_peresepan = $(this).attr("data-jam_peresepan");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_resep: no_resep,
        no_rawat: no_rawat,
        tgl_peresepan: tgl_peresepan,
        jam_peresepan: jam_peresepan
      } ,function(data) {
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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

// // ======================================================
// Fungsi helper: Kumpulkan data obat dari baris aktif
// ======================================================
function kumpulkanDataObat($tbody) {
  var embalaseData = {}, tuslahData = {}, jumlahData = {}, kandunganData = {}, aturanPakaiData = {};
  var $racikanHeaderRow = $tbody.find('tr').has('.aturan_pakai');
  $racikanHeaderRow.each(function() {
    var $aturanInput = $(this).find('.aturan_pakai');
    if ($aturanInput.length > 0) {
      var kd_racik = $aturanInput.attr('data-kode_brng');
      var aturan = $aturanInput.val();
      if (kd_racik && aturan !== undefined) aturanPakaiData[kd_racik] = aturan;
    }
    var $jmlRacikInput = $(this).find('.jumlah_obat');
    if ($jmlRacikInput.length > 0) {
      var kd_racik_jml = $jmlRacikInput.attr('data-kode_brng');
      var jmlRacikHeader = parseFloat($jmlRacikInput.val());
      if (kd_racik_jml && !isNaN(jmlRacikHeader)) jumlahData[kd_racik_jml] = jmlRacikHeader;
    }
  });
  var isRacikanTbody = false;
  $tbody.find('tr.item-row').each(function() {
    var $rowTbody = $(this).closest('tbody');
    isRacikanTbody = $rowTbody.find('.kandungan_obat').length > 0;
    var jmlRacikTbody = isRacikanTbody ? parseFloat($rowTbody.find('.jumlah_obat').first().val()) : NaN;
    var stok = parseFloat($(this).attr('data-stok'));
    var kode_brng = $(this).find('.embalase').attr('data-kode_brng') || $(this).find('.kandungan_obat').attr('data-kode_brng');
    var embalaseVal = $(this).find('.embalase').val();
    var tuslahVal = $(this).find('.tuslah').val();
    var jumlahVal = $(this).find('.jumlah_obat').val();
    var kandunganVal = $(this).find('.kandungan_obat').val();
    var aturanPakaiVal = $(this).find('.aturan_pakai').val();
    var jml = parseFloat(jumlahVal);
    var kandungan = parseFloat(kandunganVal);
    if (isNaN(jml)) {
      if(!isNaN(jmlRacikTbody) && jmlRacikTbody > 0 && !isNaN(kandungan) && kandungan > 0) {
        var kapasitas = parseFloat($(this).attr('data-kapasitas')) || 0;
        if (kapasitas > 0) {
          jml = Math.round(((jmlRacikTbody * kandungan) / kapasitas) * 10) / 10;
        } else {
          jml = parseFloat($(this).attr('data-jml'));
        }
      } else { jml = parseFloat($(this).attr('data-jml')); }
    }
    if (isNaN(jml)) jml = 0;
    if(kode_brng) {
      if(embalaseVal !== undefined) embalaseData[kode_brng] = embalaseVal;
      if(tuslahVal !== undefined) tuslahData[kode_brng] = tuslahVal;
      if(jumlahVal !== undefined || kandunganVal !== undefined) jumlahData[kode_brng] = jml;
      if(kandunganVal !== undefined) kandunganData[kode_brng] = kandungan;
      if(aturanPakaiVal !== undefined) aturanPakaiData[kode_brng] = aturanPakaiVal;
    }
  });
  return { embalase: embalaseData, tuslah: tuslahData, jumlah: jumlahData, kandungan: kandunganData, aturan_pakai: aturanPakaiData };
}

// ======================================================
// Fungsi helper: Validasi stok mencukupi
// ======================================================
function validasiStok($tbody) {
  var valid = true, msg = "";
  $tbody.find('tr.item-row').each(function() {
    var stok = parseFloat($(this).attr('data-stok'));
    var nama = $(this).attr('data-nama_brng');
    var jumlahVal = $(this).find('.jumlah_obat').val();
    var jml = parseFloat(jumlahVal);
    if (isNaN(jml)) jml = parseFloat($(this).attr('data-jml'));
    if (isNaN(jml)) jml = 0;
    if (isNaN(stok)) stok = 0;
    if (stok < jml) { valid = false; msg += "Stok " + nama + " tidak mencukupi (Stok: " + stok + ", Jml: " + jml + ")\n"; }
  });
  return { valid: valid, msg: msg };
}

// ======================================================
// Fungsi helper: Build tabel obat untuk modal
// ======================================================
function buildTabelObatModal($tbody) {
  var rows = '';
  $tbody.find('tr.item-row').each(function() {
    var nama = $(this).attr('data-nama_brng') || '-';
    var jml = $(this).attr('data-jml') || $(this).find('.jumlah_obat').val() || '-';
    var aturan = $(this).find('.aturan_pakai').val() || '-';
    rows += '<tr><td>' + nama + '</td><td>' + jml + '</td><td>' + aturan + '</td></tr>';
  });
  return rows || '<tr><td colspan="3" class="text-center text-muted">Tidak ada detail obat</td></tr>';
}

// =====================================================
// Variabel global untuk menyimpan data modal aktif
// =====================================================
var _modalValidasiData = {};
var _modalPenyerahanData = {};

// ======================================================
// Handler: Batal Validasi Resep (agar bisa diedit & validasi ulang)
// ======================================================
$(document).on("click", "#rincian .batal_validasi_resep", function(event) {
  event.preventDefault();
  var $btn = $(this);
  var no_resep = $btn.attr("data-no_resep");
  var no_rawat = $btn.attr("data-no_rawat");
  var baseURL = mlite.url + '/' + mlite.admin;

  bootbox.confirm({
    title: '<i class="fa fa-undo text-danger"></i> Konfirmasi Batal Validasi Resep',
    message: 'Apakah Anda yakin ingin membatalkan validasi resep <strong>' + no_resep + '</strong>?<br><small class="text-muted">Stok obat &amp; rincian pemberian obat dari resep ini akan dikembalikan, lalu resep dapat diedit dan divalidasi ulang.</small>',
    buttons: {
      cancel: { label: 'Tidak', className: 'btn-default' },
      confirm: { label: '<i class="fa fa-undo"></i> Ya, Batalkan Validasi', className: 'btn-danger' }
    },
    callback: function(confirmed) {
      if (!confirmed) return;
      $btn.prop('disabled', true);
      $.ajax({
        url: baseURL + '/apotek_ralan/batalvalidasiresep?t=' + mlite.token,
        method: 'POST',
        dataType: 'json',
        data: { no_resep: no_resep, no_rawat: no_rawat }
      }).done(function(res) {
        if (res && res.status === 'success') {
          $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, { no_rawat: no_rawat }, function(html) {
            $("#rincian").html(html).show();
          });
          if (typeof window.cekOrderBaruApotek === "function") { window.cekOrderBaruApotek(); } // batal_val
          $('#notif').html('<div class="alert alert-success alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">' +
            '<i class="fa fa-check-circle"></i> ' + (res.message || 'Validasi resep berhasil dibatalkan.') +
            '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>' +
            '</div>').show();
        } else {
          $btn.prop('disabled', false);
          bootbox.alert((res && res.message) ? res.message : 'Gagal membatalkan validasi resep.');
        }
      }).fail(function(xhr) {
        $btn.prop('disabled', false);
        var msg = 'Gagal menghubungi server saat membatalkan validasi.';
        if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
          msg = xhr.responseJSON.message;
        }
        bootbox.alert(msg);
      });
    }
  });
});

// ======================================================
// Handler: Buka Modal Skrining & Validasi Resep
// ======================================================
$(document).on("click", "#rincian .buka_modal_validasi", function(event) {
  event.preventDefault();
  var $btn = $(this);
  var no_resep = $btn.attr("data-no_resep");
  var no_rawat = $btn.attr("data-no_rawat");
  var tgl_peresepan = $btn.attr("data-tgl_peresepan");
  var jam_peresepan = $btn.attr("data-jam_peresepan");
  var $tbody = $btn.closest('tbody.resep-group');
  var $targetGroup = $('#rincian tbody').filter(function() {
    return $(this).find('button[data-no_resep="' + no_resep + '"]').length > 0;
  });
  if ($targetGroup.length === 0) {
    $targetGroup = $tbody;
  }

  // Validasi stok
  var stokCheck = validasiStok($targetGroup);
  if (!stokCheck.valid) { alert(stokCheck.msg); return false; }

  // Kumpulkan data obat untuk POST (termasuk jika 1 no_resep punya >1 grup racikan/non-racikan)
  var obatData = kumpulkanDataObat($targetGroup);
  _modalValidasiData = { no_resep: no_resep, no_rawat: no_rawat, tgl_peresepan: tgl_peresepan, jam_peresepan: jam_peresepan, obatData: obatData };

  // Ambil info pasien dari #rincian-data (hidden element)
  var $rd = $('#rincian-data');
  var nmPasien = $rd.data('nm-pasien') || '-';
  var noRm = $rd.data('no-rm') || '-';
  var jkUmur = $rd.data('jk-umur') || '-';
  var tglLahir = $rd.data('tgl-lahir') || '-';
  var alergi = $rd.data('alergi') || '-';
  var namaApoteker = $rd.data('petugas') || 'Petugas Farmasi';

  // Inject data pasien ke modal
  $('#val-nm-pasien').text(nmPasien);
  $('#val-no-rm').text(noRm);
  $('#val-jk-umur').text(jkUmur);
  $('#val-tgl-lahir').text(tglLahir);
  var alergiHtml = alergi && alergi.toLowerCase() !== 'tidak ada alergi'
    ? '<span class="label label-danger">' + alergi + '</span>'
    : '<span class="label label-success">Tidak Ada Alergi</span>';
  $('#val-alergi').html(alergiHtml);

  // Inject daftar obat ke modal
  var tabelObatHtml = buildTabelObatModal($targetGroup);
  $('#val-tabel-obat').html(tabelObatHtml);

  // Set nama apoteker
  $('#val-nama-apoteker').text(namaApoteker);

  // Reset checklist dan catatan
  $('.skrining-check').prop('checked', false);
  $('#catatan-validasi-input').val('');
  $('#val-alert-skrining').hide();

  $('#modal-validasi-resep').modal('show');
});

// ======================================================
// Handler: Tombol Submit Validasi Resep di dalam Modal
// ======================================================
$(document).on("click", "#btn-validasi-submit", function() {
  // Cek semua checklist tercentang
  var totalCheck = $('.skrining-check').length;
  var checkedCount = $('.skrining-check:checked').length;
  if (checkedCount < totalCheck) {
    $('#val-alert-skrining').show();
    return false;
  }
  $('#val-alert-skrining').hide();

  var d = _modalValidasiData;
  var catatan = $('#catatan-validasi-input').val();
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/apotek_ralan/validasiresep?t=' + mlite.token;

  $('#btn-validasi-submit').prop('disabled', true).html('<i class="fa fa-spin fa-spinner"></i> Memvalidasi...');
  $.ajax({
    url: url,
    method: 'POST',
    timeout: 65000,
    data: {
      no_resep: d.no_resep,
      no_rawat: d.no_rawat,
      tgl_peresepan: d.tgl_peresepan,
      jam_peresepan: d.jam_peresepan,
      penyerahan: '',
      catatan_skrining: catatan,
      embalase: JSON.stringify(d.obatData.embalase),
      tuslah: JSON.stringify(d.obatData.tuslah),
      jumlah: JSON.stringify(d.obatData.jumlah),
      kandungan: JSON.stringify(d.obatData.kandungan),
      aturan_pakai: JSON.stringify(d.obatData.aturan_pakai)
    }
  }).done(function(data) {
    $('#modal-validasi-resep').modal('hide');
    $('#btn-validasi-submit').prop('disabled', false).html('<i class="fa fa-check-circle"></i> <strong>Validasi Resep</strong>');
    // Cek jika server mengembalikan error (validasi gagal tersimpan)
    var isError = false;
    if (typeof data === 'string' && data.indexOf('{"error":') === 0) {
      try { isError = !!JSON.parse(data).error; } catch (e) { isError = false; }
    } else if (typeof data === 'object' && data && data.error) {
      isError = true;
    }
    if (isError) {
      $('#notif').html('<div class="alert alert-danger alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
        '<i class="fa fa-times-circle"></i> Validasi GAGAL: ' + (typeof data === 'object' && data ? (data.error || 'Terjadi kesalahan') : '') +
        '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
        '</div>').show();
    } else {
      // Refresh panel rincian
      $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, { no_rawat: d.no_rawat }, function(html) {
        $("#rincian").html(html).show();
      });
      $('#notif').html('<div class="alert alert-success alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
        '<i class="fa fa-check-circle"></i> Resep telah berhasil divalidasi!'+
        '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
        '</div>').show();
      if (typeof window.cekOrderBaruApotek === "function") { window.cekOrderBaruApotek(); } // val_submit
    }
  }).fail(function(xhr, status, error) {
    $('#modal-validasi-resep').modal('hide');
    $('#btn-validasi-submit').prop('disabled', false).html('<i class="fa fa-check-circle"></i> <strong>Validasi Resep</strong>');
    var pesan = (status === 'timeout')
      ? 'Server terlalu lama merespons (mungkin ada proses/lock database lain). Silakan coba lagi sebentar.'
      : (error ? error : status);
    $('#notif').html('<div class="alert alert-danger alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
      '<i class="fa fa-times-circle"></i> Validasi gagal: ' + pesan +
      '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
      '</div>').show();
    // Segarkan rincian agar mencerminkan status terbaru di database
    $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, { no_rawat: d.no_rawat }, function(html) {
      $("#rincian").html(html).show();
    });
  });
});

// ======================================================
// Handler: Buka Modal Double-Check & Penyerahan Obat
// ======================================================
$(document).on("click", "#rincian .buka_modal_penyerahan", function(event) {
  event.preventDefault();
  var $btn = $(this);
  var no_resep = $btn.attr("data-no_resep");
  var no_rawat = $btn.attr("data-no_rawat");
  var tgl_peresepan = $btn.attr("data-tgl_peresepan");
  var jam_peresepan = $btn.attr("data-jam_peresepan");
  var $tbody = $btn.closest('tbody.resep-group');

  _modalPenyerahanData = { no_resep: no_resep, no_rawat: no_rawat, tgl_peresepan: tgl_peresepan, jam_peresepan: jam_peresepan };

  // Ambil info pasien
  var $rd2 = $('#rincian-data');
  var nmPasien = $rd2.data('nm-pasien') || '-';
  var noRm = $rd2.data('no-rm') || '-';
  var jkUmur = $rd2.data('jk-umur') || '-';
  var tglLahir = $rd2.data('tgl-lahir') || '-';
  var alergi = $rd2.data('alergi') || '-';
  var namaPetugas = $rd2.data('petugas') || 'Petugas Farmasi';

  $('#peny-nm-pasien').text(nmPasien);
  $('#peny-no-rm').text(noRm);
  $('#peny-jk-umur').text(jkUmur);
  $('#peny-tgl-lahir').text(tglLahir);
  var alergiHtml2 = alergi && alergi.toLowerCase() !== 'tidak ada alergi'
    ? '<span class="label label-danger">' + alergi + '</span>'
    : '<span class="label label-success">Tidak Ada Alergi</span>';
  $('#peny-alergi').html(alergiHtml2);

  // Inject daftar obat dari baris yang sudah divalidasi (pemberian obat/detail)
  var tabelObatHtml2 = buildTabelObatModal($tbody);
  $('#peny-tabel-obat').html(tabelObatHtml2);

  // Set nama petugas
  $('#peny-nama-petugas').text(namaPetugas);

  // Reset checklist
  $('.penyerahan-check').prop('checked', false);
  $('#peny-alert-skrining').hide();
  $('#peny-catatan-petugas').val('');

  $('#modal-penyerahan-obat').modal('show');
});

// ======================================================
// Handler: Tombol Submit Penyerahan Obat di dalam Modal
// ======================================================
$(document).on("click", "#btn-penyerahan-submit", function() {
  var totalCheck = $('.penyerahan-check').length;
  var checkedCount = $('.penyerahan-check:checked').length;

  if (checkedCount < totalCheck) {
    $('#peny-alert-skrining').show();
    return false;
  }
  $('#peny-alert-skrining').hide();

  var d = _modalPenyerahanData;
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/apotek_ralan/validasiresep?t=' + mlite.token;

  $('#btn-penyerahan-submit').prop('disabled', true).html('<i class="fa fa-spin fa-spinner"></i> Menyerahkan...');
  $.ajax({
    url: url,
    method: 'POST',
    timeout: 65000,
    data: {
      no_resep: d.no_resep,
      no_rawat: d.no_rawat,
      tgl_peresepan: d.tgl_peresepan,
      jam_peresepan: d.jam_peresepan,
      penyerahan: 'penyerahan',
      catatan_penyerahan: $('#peny-catatan-petugas').val()
    }
  }).done(function(data) {
    $('#modal-penyerahan-obat').modal('hide');
    $('#btn-penyerahan-submit').prop('disabled', false).html('<i class="fa fa-hand-paper-o"></i> <strong>Serahkan Obat</strong>');
    // Cek jika server mengembalikan error (penyerahan gagal tersimpan)
    var isError = false;
    if (typeof data === 'string' && data.indexOf('{"error":') === 0) {
      try { isError = !!JSON.parse(data).error; } catch (e) { isError = false; }
    } else if (typeof data === 'object' && data && data.error) {
      isError = true;
    }
    if (isError) {
      $('#notif').html('<div class="alert alert-danger alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
        '<i class="fa fa-times-circle"></i> Serah Obat GAGAL: ' + (typeof data === 'object' && data ? (data.error || 'Terjadi kesalahan') : '') +
        '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
        '</div>').show();
    } else {
      $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, { no_rawat: d.no_rawat }, function(html) {
        $("#rincian").html(html).show();
      });
      $('#notif').html('<div class="alert alert-info alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
        '<i class="fa fa-check-circle"></i> Obat telah berhasil diserahkan!'+
        '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
        '</div>').show();
    }
  }).fail(function(xhr, status, error) {
    $('#modal-penyerahan-obat').modal('hide');
    $('#btn-penyerahan-submit').prop('disabled', false).html('<i class="fa fa-hand-paper-o"></i> <strong>Serahkan Obat</strong>');
    var pesan = (status === 'timeout')
      ? 'Server terlalu lama merespons (mungkin ada proses/lock database lain). Silakan coba lagi sebentar.'
      : (error ? error : status);
    $('#notif').html('<div class="alert alert-danger alert-dismissible fade in" role="alert" style="border-radius:0px;margin-top:-15px;">'+
      '<i class="fa fa-times-circle"></i> Serah Obat gagal: ' + pesan +
      '<button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>'+
      '</div>').show();
    // Segarkan rincian agar mencerminkan status terbaru di database
    $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, { no_rawat: d.no_rawat }, function(html) {
      $("#rincian").html(html).show();
    });
  });
});


// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_dokter", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusresep?t=' + mlite.token;
  var no_resep = $(this).attr("data-no_resep");
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_resep: no_resep,
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw
      } ,function(data) {
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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
$("#rincian").on("click",".hapus_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusobat?t=' + mlite.token;
  var kode_brng = $(this).attr("data-kode_brng");
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_peresepan");
  var jam = $(this).attr("data-jam_peresepan");
  var jml = $(this).attr("data-jml");

  console.log(kode_brng + ' ' + no_rawat + ' ' + tgl_perawatan + ' ' + jam);

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        kode_brng: kode_brng,
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam: jam, 
        jml: jml
      } ,function(data) {
        console.log(data);
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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
$("#rincian").on("click",".hapus_obat_racikan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusobatracikan?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_peresepan");
  var jam = $(this).attr("data-jam_peresepan");
  var no_racik = $(this).attr("data-no_racik"); // Add this to HTML
  var jml = $(this).attr("data-jml");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam: jam,
        no_racik: no_racik,
        jml: jml
      } ,function(data) {
        console.log(data);
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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

function bersih(){
  $('input:text[name=no_rawat]').val("");
  $('input:text[name=no_rkm_medis]').val("");
  $('input:text[name=nm_pasien]').val("");
  $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_lahir]').val("");
  $('input:text[name=jenis_kelamin]').val("");
  $('input:text[name=alamat]').val("");
  $('input:text[name=telepon]').val("");
  $('input:text[name=pekerjaan]').val("");
  $('input:text[name=layanan]').val("");
  $('input:text[name=obat]').val("");
  $('input:text[name=nama_jenis]').val("");
  $('input:text[name=jumlah_jual]').attr("disabled", true);
  $('input:text[name=potongan]').attr("disabled", true);
  $('input:text[name=harga_jual]').val("");
  $('input:text[name=total]').val("");
  $('input:text[name=no_reg]').val("");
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

// ---- Notifikasi suara order apotek baru (nada lembut, per petugas, berulang sampai divalidasi) ----
(function(){
  if (!$('#apotek_ralan #display').length) { return; }

  var notifBaseURL = mlite.url + '/' + mlite.admin;
  var suaraAktif = localStorage.getItem('apotek_ralan_suara') !== 'mati';
  var snoozeAktif = false;
  var isAlarmRunning = false;
  var alarmTimer = null;
  var activeAudioEl = null;
  var sharedAudioCtx = null;
  var suaraSiap = false;
  var currentJmlBelum = 0;
  var currentJmlPasien = 0;
  var terakhirOrder = null;

  var notifConfig = {
    allowed: true,
    mode: 'all',
    sound: 'soft_chime',
    volume: 50,
    interval: 5
  };

  var modalUsersCache = [];
  var modalSelectedSet = {};
  var modalShowAllUsers = false;

  function escHtmlNotif(str){
    return $('<div>').text(str == null ? '' : String(str)).html();
  }

  function getAudioContext(){
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) { return null; }
    if (!sharedAudioCtx) {
      try {
        sharedAudioCtx = new Ctx();
      } catch (e) {
        return null;
      }
    }
    if (sharedAudioCtx && sharedAudioCtx.state === 'suspended' && sharedAudioCtx.resume) {
      try { sharedAudioCtx.resume(); } catch (e) {}
    }
    return sharedAudioCtx;
  }

  function updateTombolSuara(){
    var tombol = $('#btn_suara_order_apotek');
    if (!tombol.length) { return; }
    if (!notifConfig.allowed) {
      tombol.prop('disabled', true)
        .html('<i class="fa fa-volume-off"></i> Suara: Nonaktif (Akun Ini)')
        .removeClass('btn-default').addClass('btn-link')
        .attr('title', 'Admin tidak mengaktifkan suara notifikasi untuk akun Anda');
      return;
    }
    tombol.prop('disabled', false)
      .html('<i class="fa fa-' + (suaraAktif ? 'volume-up' : 'volume-off') + '"></i> Suara: ' + (suaraAktif ? 'Aktif' : 'Mati'))
      .toggleClass('btn-default', suaraAktif).toggleClass('btn-link', !suaraAktif)
      .attr('title', 'Aktifkan / matikan notifikasi suara saat ada order apotek baru');
  }

  function siapkanSuara(){
    if (suaraSiap) {
      getAudioContext();
      return;
    }
    try {
      getAudioContext();
      suaraSiap = true;
    } catch (e) {}
  }

  function hentikanAudioAktif(){
    if (activeAudioEl) {
      try {
        activeAudioEl.pause();
        activeAudioEl.currentTime = 0;
        activeAudioEl.onended = null;
      } catch (e) {}
      activeAudioEl = null;
    }
  }

  function mainkanNadaWebAudio(freqs, offsets, durations, peakGain, volumePct, onDone){
    var ctx = getAudioContext();
    var volRatio = Math.max(0.1, Math.min(1.0, (parseInt(volumePct, 10) || 50) / 100));
    if (!ctx) {
      if (typeof onDone === 'function') { setTimeout(onDone, 900); }
      return false;
    }
    try {
      var now = ctx.currentTime + 0.02;
      var maxEnd = 0;
      for (var i = 0; i < freqs.length; i++) {
        var osc = ctx.createOscillator();
        var gain = ctx.createGain();
        var start = now + offsets[i];
        var dur = durations[i];
        var end = start + dur;
        if (offsets[i] + dur > maxEnd) { maxEnd = offsets[i] + dur; }

        osc.type = 'sine';
        osc.frequency.setValueAtTime(freqs[i], start);

        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.linearRampToValueAtTime(peakGain * volRatio, start + 0.035);
        gain.gain.exponentialRampToValueAtTime(0.0001, end);

        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(start);
        osc.stop(end + 0.02);
      }
      if (typeof onDone === 'function') {
        setTimeout(onDone, Math.round((maxEnd + 0.1) * 1000));
      }
      return true;
    } catch (e) {
      return false;
    }
  }

  function mainkanFileAudio(srcUrl, volumePct, onDone){
    hentikanAudioAktif();
    var volRatio = Math.max(0.1, Math.min(1.0, (parseInt(volumePct, 10) || 50) / 100));
    try {
      var aud = new Audio(srcUrl);
      aud.volume = volRatio;
      activeAudioEl = aud;
      var doneCalled = false;
      var finish = function(){
        if (doneCalled) { return; }
        doneCalled = true;
        if (activeAudioEl === aud) { activeAudioEl = null; }
        if (typeof onDone === 'function') { onDone(); }
      };
      aud.onended = finish;
      aud.onerror = function(){ setTimeout(finish, 800); };
      var p = aud.play();
      if (p && p.catch) {
        p.catch(function(){
          setTimeout(finish, 800);
        });
      }
    } catch (e) {
      if (typeof onDone === 'function') { setTimeout(onDone, 800); }
    }
  }

  function putarSatuKaliNotif(soundType, volumePct, onDone){
    if (soundType === 'ding_dong') {
      var okDd = mainkanNadaWebAudio([659.25, 523.25], [0, 0.24], [0.55, 0.72], 0.28, volumePct, onDone);
      if (okDd) { return; }
    } else if (soundType === 'notification') {
      mainkanFileAudio('{?=url()?}/assets/sound/notification.wav', volumePct, onDone);
      return;
    } else if (soundType === 'success') {
      mainkanFileAudio('{?=url()?}/assets/sound/success.mp3', volumePct, onDone);
      return;
    } else if (soundType === 'alarm') {
      mainkanFileAudio('{?=url()?}/assets/sound/alarm.mp3', volumePct, onDone);
      return;
    }

    // Default: soft_chime (denting lembut 3 nada harmonik C5 -> E5 -> G5)
    var okChime = mainkanNadaWebAudio([523.25, 659.25, 783.99], [0, 0.16, 0.32], [0.52, 0.56, 0.70], 0.26, volumePct, onDone);
    if (!okChime) {
      mainkanFileAudio('{?=url()?}/assets/sound/notification.wav', volumePct, onDone);
    }
  }

  function eksekusiPutarAlarm(){
    if (!isAlarmRunning) { return; }
    if (!notifConfig.allowed || !suaraAktif || snoozeAktif || currentJmlBelum <= 0) {
      hentikanAlarmLoop();
      return;
    }

    siapkanSuara();
    var jedaMs = (parseInt(notifConfig.interval, 10) || 5) * 1000;
    if (jedaMs < 2000) { jedaMs = 2000; }

    putarSatuKaliNotif(notifConfig.sound, notifConfig.volume, function(){
      if (alarmTimer) { clearTimeout(alarmTimer); }
      alarmTimer = setTimeout(function(){
        if (isAlarmRunning && notifConfig.allowed && suaraAktif && !snoozeAktif && currentJmlBelum > 0) {
          eksekusiPutarAlarm();
        } else {
          hentikanAlarmLoop();
        }
      }, jedaMs);
    });
  }

  function putarAlarmLoop(){
    if (!notifConfig.allowed) { return; }
    if (isAlarmRunning) { return; }
    isAlarmRunning = true;
    eksekusiPutarAlarm();
  }

  function hentikanAlarmLoop(){
    isAlarmRunning = false;
    if (alarmTimer) {
      clearTimeout(alarmTimer);
      alarmTimer = null;
    }
    hentikanAudioAktif();
  }

  function renderBannerOrder(){
    var container = $('#banner_order_apotek_container');
    if (!container.length) { return; }

    if (currentJmlBelum <= 0) {
      container.empty();
      return;
    }

    var infoSuaraText = notifConfig.allowed
      ? '<span style="font-size:12px;color:#666;"><i class="fa fa-volume-up text-primary"></i> Notifikasi suara berbunyi berulang tiap ' + (parseInt(notifConfig.interval, 10) || 5) + ' detik sampai seluruh resep tervalidasi skrining.</span>'
      : '<span style="font-size:12px;color:#64748b;"><i class="fa fa-volume-off"></i> Suara notifikasi tidak diaktifkan untuk akun Anda (tampilan banner tetap aktif).</span>';

    var snoozeBtnHtml = notifConfig.allowed
      ? '<button type="button" id="btn_snooze_order_apotek" class="btn btn-sm ' + (snoozeAktif ? 'btn-warning' : 'btn-default') + '" style="font-weight:600;" title="Diamkan suara notifikasi sementara">'
          + '<i class="fa fa-' + (snoozeAktif ? 'volume-up' : 'bell-slash') + '"></i> ' + (snoozeAktif ? 'Nyalakan Bunyi' : 'Diamkan Sementara')
        + '</button>'
      : '';

    var html = '' +
      '<div id="banner_order_apotek" class="alert alert-warning rsgm-alarm-active" style="margin-bottom:12px;border:2px solid #e08e0b;background:#fff8e7;color:#8a6d3b;box-shadow:0 3px 10px rgba(224,142,11,0.25);border-radius:6px;padding:12px 16px;">' +
        '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">' +
          '<div style="font-size:14px;line-height:1.5;">' +
            '<i class="fa fa-bell fa-lg text-danger" style="margin-right:8px;font-size:18px;vertical-align:middle;"></i>' +
            '<strong style="color:#b94a48;">PERHATIAN ORDERAN MASUK:</strong> Ada ' +
            '<span class="badge" style="background:#d9534f;font-size:14px;padding:4px 8px;">' + currentJmlBelum + ' Resep Belum Divalidasi</span> ' +
            '(<span class="badge" style="background:#f0ad4e;font-size:13px;padding:3px 7px;">' + currentJmlPasien + ' Pasien</span>). ' +
            infoSuaraText +
          '</div>' +
          '<div style="display:flex;align-items:center;gap:6px;">' +
            '<button type="button" id="btn_refresh_tabel_order" class="btn btn-sm btn-primary" style="font-weight:600;"><i class="fa fa-refresh"></i> Segarkan Tabel</button>' +
            snoozeBtnHtml +
          '</div>' +
        '</div>' +
      '</div>';
    container.html(html);
  }

  function applyNotifConfig(cfg){
    if (!cfg || typeof cfg !== 'object') { return; }
    var prevAllowed = notifConfig.allowed;
    notifConfig.allowed  = (cfg.allowed !== false);
    notifConfig.mode     = cfg.mode || 'all';
    notifConfig.sound    = cfg.sound || 'soft_chime';
    notifConfig.volume   = parseInt(cfg.volume, 10) || 50;
    notifConfig.interval = parseInt(cfg.interval, 10) || 5;

    if (!notifConfig.allowed) {
      hentikanAlarmLoop();
    } else if (!prevAllowed && currentJmlBelum > 0 && suaraAktif && !snoozeAktif) {
      putarAlarmLoop();
    }
    updateTombolSuara();
  }

  function cekOrderBaru(callback){
    var tglAwal = $('#periode_rawat_jalan').val() || '';
    var tglAkhir = $('#periode_rawat_jalan_akhir').val() || '';
    var url = notifBaseURL + '/apotek_ralan/ajax?show=cek_order_apotek&t=' + mlite.token + '&_=' + Date.now();
    if (tglAwal && tglAkhir) {
      url += '&tgl_awal=' + encodeURIComponent(tglAwal) + '&tgl_akhir=' + encodeURIComponent(tglAkhir);
    }

    $.ajax({ url: url, cache: false, success: function(data){
      var res = (typeof data === 'string') ? JSON.parse(data) : data;
      if (!res || res.status !== 'success') { return; }

      if (res.notif_config) {
        applyNotifConfig(res.notif_config);
      }

      var prevJmlBelum = currentJmlBelum;
      currentJmlBelum = parseInt(res.jml_belum, 10) || 0;
      currentJmlPasien = parseInt(res.jml_pasien, 10) || 0;
      var kode = res.terakhir || '';

      // Jika ada penambahan orderan baru masuk saat sedang snooze, otomatis batalkan snooze agar alarm berdering kembali
      if (currentJmlBelum > prevJmlBelum && prevJmlBelum >= 0) {
        snoozeAktif = false;
      }

      if (currentJmlBelum > 0) {
        renderBannerOrder();
        if (notifConfig.allowed && suaraAktif && !snoozeAktif) {
          putarAlarmLoop();
        } else if (!notifConfig.allowed) {
          hentikanAlarmLoop();
        }
      } else {
        // Semua orderan telah divalidasi (0 belum validasi)
        hentikanAlarmLoop();
        renderBannerOrder();
        snoozeAktif = false;
      }

      // Deteksi adanya resep baru masuk secara realtime
      if (terakhirOrder === null) {
        terakhirOrder = kode;
      } else if (kode && kode > terakhirOrder) {
        terakhirOrder = kode;
        if ($('#apotek_ralan #display').is(':visible')) {
          $('#apotek_ralan #display').load(notifBaseURL + '/apotek_ralan/display?t=' + mlite.token);
        }
      } else if (kode) {
        terakhirOrder = kode;
      }

      if (typeof callback === 'function') {
        callback(res);
      }
    } });
  }

  function updateSelectedCountBadge(){
    var cnt = 0;
    for (var k in modalSelectedSet) {
      if (Object.prototype.hasOwnProperty.call(modalSelectedSet, k) && modalSelectedSet[k]) {
        cnt++;
      }
    }
    $('#notif_selected_count').text(cnt + ' dipilih');
  }

  function renderModalUsersList(){
    var listEl = $('#notif_users_list');
    if (!listEl.length) { return; }
    var q = ($('#notif_user_search').val() || '').toLowerCase().trim();
    var filtered = [];
    for (var i = 0; i < modalUsersCache.length; i++) {
      var u = modalUsersCache[i];
      if (!modalShowAllUsers && !u.is_farmasi && !modalSelectedSet[u.username]) {
        continue;
      }
      if (q !== '') {
        var hay = (u.fullname + ' ' + u.username + ' ' + u.role).toLowerCase();
        if (hay.indexOf(q) === -1) {
          continue;
        }
      }
      filtered.push(u);
    }

    if (filtered.length === 0) {
      listEl.html('<div class="text-muted" style="grid-column:1/-1; padding:12px; text-align:center;">Tidak ada petugas pada filter ini. Klik <strong>Semua Akun</strong> untuk melihat semua user.</div>');
      updateSelectedCountBadge();
      return;
    }

    var html = '';
    for (var j = 0; j < filtered.length; j++) {
      var usr = filtered[j];
      var checked = modalSelectedSet[usr.username] ? ' checked' : '';
      var roleBadge = usr.is_farmasi
        ? '<span class="label label-success" style="font-size:10px;">Farmasi / Apotek</span>'
        : '<span class="label label-default" style="font-size:10px;">' + escHtmlNotif(usr.role || 'user') + '</span>';

      html += '<label style="display:flex; align-items:flex-start; gap:8px; margin:0; padding:8px 10px; background:#ffffff; border:1px solid ' + (checked ? '#38bdf8' : '#dbe3ec') + '; border-radius:7px; cursor:pointer;">'
        + '<input type="checkbox" class="notif-user-cb" value="' + escHtmlNotif(usr.username) + '"' + checked + ' style="margin:3px 0 0 0; width:15px; height:15px; flex-shrink:0;">'
        + '<div style="min-width:0;">'
        + '  <div style="font-size:12.5px; font-weight:700; color:#0f172a; line-height:1.3;">' + escHtmlNotif(usr.fullname) + '</div>'
        + '  <div style="font-size:11px; color:#64748b; margin-top:2px;"><code>' + escHtmlNotif(usr.username) + '</code> ' + roleBadge + '</div>'
        + '</div>'
        + '</label>';
    }
    listEl.html(html);
    updateSelectedCountBadge();
  }

  function togglePickerVisibility(){
    var mode = $('input[name="notif_users_mode"]:checked').val() || 'all';
    if (mode === 'selected') {
      $('#notif_users_picker_wrap').stop(true, true).show();
    } else {
      $('#notif_users_picker_wrap').stop(true, true).hide();
    }
  }

  window.cekOrderBaruApotek = cekOrderBaru;
  window.mainkanSuaraOrderApotek = function(){
    if (currentJmlBelum > 0 && notifConfig.allowed && suaraAktif && !snoozeAktif) {
      putarAlarmLoop();
    }
  };

  updateTombolSuara();

  $(document).on('click', '#btn_suara_order_apotek', function(){
    if (!notifConfig.allowed) { return; }
    suaraAktif = !suaraAktif;
    localStorage.setItem('apotek_ralan_suara', suaraAktif ? 'aktif' : 'mati');
    updateTombolSuara();
    if (suaraAktif) {
      siapkanSuara();
      if (currentJmlBelum > 0 && !snoozeAktif) {
        putarAlarmLoop();
      }
    } else {
      hentikanAlarmLoop();
    }
  });

  $(document).on('click', '#btn_snooze_order_apotek', function(){
    snoozeAktif = !snoozeAktif;
    if (snoozeAktif) {
      hentikanAlarmLoop();
    } else {
      if (currentJmlBelum > 0 && notifConfig.allowed && suaraAktif) {
        putarAlarmLoop();
      }
    }
    renderBannerOrder();
  });

  $(document).on('click', '#btn_refresh_tabel_order', function(){
    if ($('#apotek_ralan #display').length) {
      $('#apotek_ralan #display').show().load(notifBaseURL + '/apotek_ralan/display?t=' + mlite.token);
    }
    cekOrderBaru();
  });

  $(document).on('click', '#btn_setting_notif_apotek', function(){
    $('#notif_settings_feedback').hide().empty();
    $('#modalNotifApotekSettings').modal('show');
    $('#notif_users_list').html('<div class="text-muted" style="grid-column:1/-1; padding:12px;"><i class="fa fa-spinner fa-spin"></i> Memuat daftar petugas...</div>');

    $.ajax({
      url: notifBaseURL + '/apotek_ralan/notifsettings?t=' + mlite.token + '&_=' + Date.now(),
      dataType: 'json',
      cache: false,
      success: function(res){
        if (!res || res.status !== 'success') {
          $('#notif_settings_feedback').html('<div class="alert alert-danger" style="margin:0;">Gagal memuat pengaturan notifikasi.</div>').show();
          return;
        }
        var cfg = res.config || {};
        $('#notif_sound_select').val(cfg.sound || 'soft_chime');
        var vol = parseInt(cfg.volume, 10) || 50;
        $('#notif_volume_range').val(vol);
        $('#notif_volume_val').text(vol + '%');
        $('#notif_interval_select').val(String(parseInt(cfg.interval, 10) || 5));

        if (cfg.mode === 'selected') {
          $('#notif_mode_selected').prop('checked', true);
        } else {
          $('#notif_mode_all').prop('checked', true);
        }
        togglePickerVisibility();

        modalSelectedSet = {};
        if (Array.isArray(cfg.users)) {
          for (var i = 0; i < cfg.users.length; i++) {
            modalSelectedSet[cfg.users[i]] = true;
          }
        }
        modalUsersCache = Array.isArray(res.users) ? res.users : [];
        modalShowAllUsers = false;
        $('#btn_notif_filter_farmasi').removeClass('btn-default').addClass('btn-primary');
        $('#btn_notif_filter_all').removeClass('btn-primary').addClass('btn-default');
        renderModalUsersList();
      },
      error: function(){
        $('#notif_settings_feedback').html('<div class="alert alert-danger" style="margin:0;">Koneksi gagal saat memuat pengaturan.</div>').show();
      }
    });
  });

  $(document).on('input change', '#notif_volume_range', function(){
    $('#notif_volume_val').text($(this).val() + '%');
  });

  $(document).on('click', '#btn_test_notif_sound', function(){
    siapkanSuara();
    var snd = $('#notif_sound_select').val() || 'soft_chime';
    var vol = parseInt($('#notif_volume_range').val(), 10) || 50;
    putarSatuKaliNotif(snd, vol);
  });

  $(document).on('change', 'input[name="notif_users_mode"]', function(){
    togglePickerVisibility();
  });

  $(document).on('input', '#notif_user_search', function(){
    renderModalUsersList();
  });

  $(document).on('click', '#btn_notif_filter_farmasi', function(){
    modalShowAllUsers = false;
    $(this).removeClass('btn-default').addClass('btn-primary');
    $('#btn_notif_filter_all').removeClass('btn-primary').addClass('btn-default');
    renderModalUsersList();
  });

  $(document).on('click', '#btn_notif_filter_all', function(){
    modalShowAllUsers = true;
    $(this).removeClass('btn-default').addClass('btn-primary');
    $('#btn_notif_filter_farmasi').removeClass('btn-primary').addClass('btn-default');
    renderModalUsersList();
  });

  $(document).on('change', '.notif-user-cb', function(){
    var uname = $(this).val();
    modalSelectedSet[uname] = $(this).is(':checked');
    $(this).closest('label').css('border-color', modalSelectedSet[uname] ? '#38bdf8' : '#dbe3ec');
    updateSelectedCountBadge();
  });

  $(document).on('click', '#btn_notif_check_visible', function(){
    $('#notif_users_list .notif-user-cb').each(function(){
      $(this).prop('checked', true);
      modalSelectedSet[$(this).val()] = true;
      $(this).closest('label').css('border-color', '#38bdf8');
    });
    updateSelectedCountBadge();
  });

  $(document).on('click', '#btn_notif_uncheck_all', function(){
    modalSelectedSet = {};
    $('#notif_users_list .notif-user-cb').prop('checked', false).closest('label').css('border-color', '#dbe3ec');
    updateSelectedCountBadge();
  });

  $(document).on('click', '#btn_save_notif_settings', function(){
    var $btn = $(this);
    var origHtml = $btn.html();
    var mode = $('input[name="notif_users_mode"]:checked').val() || 'all';
    var selectedUsers = [];
    for (var k in modalSelectedSet) {
      if (Object.prototype.hasOwnProperty.call(modalSelectedSet, k) && modalSelectedSet[k]) {
        selectedUsers.push(k);
      }
    }

    if (mode === 'selected' && selectedUsers.length === 0) {
      if (!confirm('Belum ada petugas yang dicentang — artinya suara notifikasi tidak berbunyi di akun mana pun. Lanjutkan simpan?')) {
        return;
      }
    }

    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');
    $.post(notifBaseURL + '/apotek_ralan/savenotifsettings?t=' + mlite.token, {
      mode: mode,
      users: JSON.stringify(selectedUsers),
      sound: $('#notif_sound_select').val() || 'soft_chime',
      volume: $('#notif_volume_range').val() || '50',
      interval: $('#notif_interval_select').val() || '5'
    }, function(res){
      $btn.prop('disabled', false).html(origHtml);
      if (res && res.status === 'success') {
        if (res.config) {
          hentikanAlarmLoop();
          applyNotifConfig(res.config);
        }
        $('#notif_settings_feedback').html('<div class="alert alert-success" style="margin:0;"><i class="fa fa-check-circle"></i> ' + escHtmlNotif(res.message) + '</div>').show();
        cekOrderBaru();
        setTimeout(function(){
          $('#modalNotifApotekSettings').modal('hide');
        }, 700);
      } else {
        $('#notif_settings_feedback').html('<div class="alert alert-danger" style="margin:0;">' + escHtmlNotif((res && res.message) ? res.message : 'Gagal menyimpan pengaturan.') + '</div>').show();
      }
    }, 'json').fail(function(){
      $btn.prop('disabled', false).html(origHtml);
      $('#notif_settings_feedback').html('<div class="alert alert-danger" style="margin:0;">Koneksi gagal saat menyimpan pengaturan.</div>').show();
    });
  });

  $(document).one('click keydown', function(){
    siapkanSuara();
    if (notifConfig.allowed && suaraAktif && !snoozeAktif && currentJmlBelum > 0 && !isAlarmRunning) {
      putarAlarmLoop();
    }
  });

  setInterval(cekOrderBaru, 5000);
  cekOrderBaru();
})();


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
        if(output['modul'] == 'rawat_jalan' || output['modul'] == 'igd'){
          $("#apotek_ralan #display").show().load(baseURL + '/apotek_ralan/display?t=' + mlite.token);
        }
      }
       if(output['action'] == 'permintaan_resep'){
         if(output['modul'] == 'dokter_ralan'){
           if(typeof window.cekOrderBaruApotek === 'function') {
             window.cekOrderBaruApotek();
           } else if(typeof mainkanSuaraOrderApotek === 'function') {
             mainkanSuaraOrderApotek();
           }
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

// Variabel global untuk menampung data sementara dari tombol tambah item
var currentNoResep = "";
var currentNoRawat = "";
var currentTglPeresepan = "";
var currentJamPeresepan = "";
var currentTipe = "";
var currentNoRacik = "";
var currentJmlDr = "";

// Ketika tombol tambah item barang diklik
$("#rincian").on("click", ".tambah_item_barang", function(event){
    event.preventDefault();
    currentNoResep = $(this).attr("data-no_resep");
    currentNoRawat = $(this).attr("data-no_rawat");
    currentTglPeresepan = $(this).attr("data-tgl_peresepan");
    currentJamPeresepan = $(this).attr("data-jam_peresepan");
    currentTipe = $(this).attr("data-tipe");
    currentNoRacik = $(this).attr("data-no_racik");
    currentJmlDr = $(this).attr("data-jml_dr");
    
    console.log(currentNoRawat + ' ' + currentTipe);
    // Reset input pencarian dan tabel
    $("#cari_barang").val("");
    $("#tabel_cari_barang tbody").html("");
    
    // Tampilkan modal
    $("#modal_gudangbarang").modal("show");
    
    // Fokus ke input pencarian setelah modal tampil
    setTimeout(function(){
        $("#cari_barang").focus();
    }, 500);
});

// Ketika input pencarian barang di ketik
$(document).on("keyup", "#cari_barang", function(){
    var search = $(this).val();
    var baseURL = mlite.url + '/' + mlite.admin;
    
    if(search.length > 2){
        $.ajax({
            url: baseURL + '/apotek_ralan/ajax?show=databarang&nama_brng=' + encodeURIComponent(search) + '&t=' + mlite.token,
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                var html = "";
                if(data.length > 0){
                    $.each(data, function(i, item){
                        html += "<tr>";
                        html += "<td>" + item.kode_brng + "</td>";
                        html += "<td>" + item.nama_brng + "</td>";
                        html += "<td>" + item.stok + "</td>";
                        html += "<td>" + item.ralan + "</td>";
                        html += "<td><button class=\"btn btn-primary btn-xs pilih_barang_modal\" data-kode_brng='" + item.kode_brng + "' data-nama_brng='" + item.nama_brng + "'>Pilih</button></td>";
                        html += "</tr>";
                    });
                } else {
                    html = "<tr><td colspan='5' class='text-center'>Tidak ada data ditemukan</td></tr>";
                }
                $("#tabel_cari_barang tbody").html(html);
            }
        });
    }
});

// Ketika tombol pilih barang di modal diklik
$(document).on("click", ".pilih_barang_modal", function(){
    var kode_brng = $(this).attr("data-kode_brng");
    var nama_brng = $(this).attr("data-nama_brng");
    var embalase_item = $("#embalase_item").val();
    var tuslah_item = $("#tuslah_item").val();

    console.log(kode_brng + ' - ' + currentNoRawat);
    
    $("#modal_gudangbarang").modal("hide");
    
    if(currentTipe == 'racikan') {
        bootbox.prompt({
            title: "Masukkan Kandungan (mg/ml/tab)",
            inputType: 'number',
            callback: function (kandungan) {
                if(kandungan != null && kandungan != ""){
                    var baseURL = mlite.url + '/' + mlite.admin;
                    var url = baseURL + '/apotek_ralan/tambahitemresep?t=' + mlite.token;
                    
                    $.post(url, {
                        no_resep: currentNoResep,
                        no_rawat: currentNoRawat,
                        tgl_peresepan: currentTglPeresepan,
                        jam_peresepan: currentJamPeresepan,
                        kode_brng: kode_brng,
                        kandungan: kandungan,
                        tipe: 'racikan',
                        no_racik: currentNoRacik,
                        jml_dr: currentJmlDr,
                        embalase: embalase_item,
                        tuslah: tuslah_item
                    }, function(data) {
                        console.log(data);
                        $('#modal_gudangbarang').remove();
                        $('.modal-backdrop').remove();
                        $('body').removeClass('modal-open');
                        
                        var result = (typeof data === 'string') ? JSON.parse(data) : data;
                        
                        var $btn = $('button[data-no_resep="' + currentNoResep + '"][data-no_racik="' + currentNoRacik + '"][data-tipe="racikan"]');
                        var $tbody = $btn.closest('tbody.resep-group');
                        
                        var ralan = parseFloat(result.ralan);
                        var formattedRalan = isNaN(ralan) ? '0' : ralan.toLocaleString('id-ID');
                        
                        var racikAturan = $tbody.find('.aturan_pakai').first().val() || '';
                        var newRow = '<tr class="item-row" data-nama_brng="' + result.nama_brng + '" data-stok="999" data-jml="' + result.jml + '" data-kandungan="' + result.kandungan + '" data-kapasitas="' + result.kapasitas + '" data-ralan="' + result.ralan + '">' +
                            '<td>' + result.nama_brng + '</td>' +
                            '<td><input type="number" class="form-control input-sm kandungan_obat" data-kode_brng="' + result.kode_brng + '" value="' + result.kandungan + '" style="width: 100px;"></td>' +
                            '<td><span class="jml_obat_display">' + result.jml + '</span></td>' +
                            '<td><input type="text" class="form-control input-sm aturan_pakai" data-kode_brng="' + result.kode_brng + '" value="' + racikAturan + '" style="width: 180px;"></td>' +
                            '<td><input type="text" class="form-control input-sm embalase" data-kode_brng="' + result.kode_brng + '" value="' + (parseFloat(result.embalase) ? result.embalase : '') + '" placeholder="' + (parseFloat(result.embalase) ? '' : '0') + '" style="width: 80px;"></td>' +
                            '<td><input type="text" class="form-control input-sm tuslah" data-kode_brng="' + result.kode_brng + '" value="' + (parseFloat(result.tuslah) ? result.tuslah : '') + '" placeholder="' + (parseFloat(result.tuslah) ? '' : '0') + '" style="width: 80px;"></td>' +
                            '<td>Rp. <span class="pull-right total_harga_display">' + formattedRalan + '</span></td>' +
                            '</tr>';
                            
                        $tbody.append(newRow);
                        
                        // Trigger input event to update totals if necessary
                        $tbody.find('.kandungan_obat').trigger('input');
                        
                        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                        "Item obat racikan berhasil ditambahkan!"+
                        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                        "</div>").show();
                    });
                }
            }
        });
    } else {
        bootbox.prompt({
            title: "Masukkan Jumlah " + nama_brng,
            inputType: 'number',
            callback: function (jml) {
                if(jml != null && jml != ""){
                    bootbox.prompt({
                        title: "Masukkan Aturan Pakai",
                        callback: function (aturan_pakai) {
                            if(aturan_pakai != null){
                                var baseURL = mlite.url + '/' + mlite.admin;
                                var url = baseURL + '/apotek_ralan/tambahitemresep?t=' + mlite.token;
                                
                                $.post(url, {
                                    no_resep: currentNoResep,
                                    no_rawat: currentNoRawat,
                                    tgl_peresepan: currentTglPeresepan,
                                    jam_peresepan: currentJamPeresepan,
                                    kode_brng: kode_brng,
                                    jml: jml,
                                    aturan_pakai: aturan_pakai,
                                    tipe: 'nonracikan',
                                    embalase: embalase_item,
                                    tuslah: tuslah_item
                                }, function(data) {
                                    console.log(data);
                                    // hapus modal sebelumnya jika ada
                                    $('#modal_gudangbarang').remove();
                                    $('.modal-backdrop').remove();
                                    $('body').removeClass('modal-open');
                                    
                                    var result = (typeof data === 'string') ? JSON.parse(data) : data;
                                    
                                    // Cari tbody target berdasarkan tombol tambah yang diklik
                                    var $btn = $('button[data-no_resep="' + currentNoResep + '"][data-tipe="nonracikan"]');
                                    var $tbody = $btn.closest('tbody.resep-group');
    
                                    // Buat baris baru
                                    var ralan = parseFloat(result.ralan);
                                    var formattedRalan = isNaN(ralan) ? '0' : ralan.toLocaleString('id-ID');
    
                                    var newRow = '<tr class="item-row" data-nama_brng="' + result.nama_brng + '" data-stok="999" data-jml="' + result.jml + '">' +
                                        '<td>' + result.nama_brng + '</td>' +
                                        '<td><input type="number" class="form-control input-sm jumlah_obat" data-kode_brng="' + result.kode_brng + '" value="' + result.jml + '" style="width: 50px;"></td>' +
                                        '<td>' + result.aturan_pakai + ' <button type="button" class="btn btn-danger btn-xs cetak_etiket" data-kode_brng="' + result.kode_brng + '" data-no_rawat="' + currentNoRawat + '" data-tgl_peresepan="' + currentTglPeresepan + '" data-jam_peresepan="' + currentJamPeresepan + '" data-tipe="nonracikan"><i class="fa fa-print"></i></button> <button type="button" class="btn btn-danger btn-xs hapus_obat" data-kode_brng="' + result.kode_brng + '" data-no_rawat="' + currentNoRawat + '" data-tgl_peresepan="' + currentTglPeresepan + '" data-jam_peresepan="' + currentJamPeresepan + '" data-jml="' + result.jml + '"><i class="fa fa-trash"></i></button></td>' +
                                        '<td><input type="text" class="form-control input-sm embalase" data-kode_brng="' + result.kode_brng + '" value="' + (parseFloat(result.embalase) ? result.embalase : '') + '" placeholder="' + (parseFloat(result.embalase) ? '' : '0') + '" style="width: 80px;"></td>' +
                                        '<td><input type="text" class="form-control input-sm tuslah" data-kode_brng="' + result.kode_brng + '" value="' + (parseFloat(result.tuslah) ? result.tuslah : '') + '" placeholder="' + (parseFloat(result.tuslah) ? '' : '0') + '" style="width: 80px;"></td>' +
                                        '<td>Rp. <span class="pull-right">' + formattedRalan + '</span></td>' +
                                        '</tr>';
                                        
                                    $tbody.append(newRow);
                                    
                                    // Tampilkan notifikasi
                                    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                                    "Item obat berhasil ditambahkan!"+
                                    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                                    "</div>").show();
                                });
                            }
                        }
                    });
                }
            }
        });
    }
});

// Update jumlah obat racikan saat jumlah racik atau kandungan berubah
$(document).on('input', '.jumlah_obat, .kandungan_obat, .embalase, .tuslah', function() {
    var $tbody = $(this).closest('tbody.resep-group');
    
    // Cek apakah ini baris racikan dengan mengecek keberadaan input kandungan
    if($tbody.find('.kandungan_obat').length > 0) {
        // Ambil jumlah racikan. Kita gunakan .first() karena .jumlah_obat ada di header racikan
        var jmlRacik = parseFloat($tbody.find('.jumlah_obat').val()) || 0;
        
        $tbody.find('tr.item-row').each(function() {
            var $row = $(this);
            var kandungan = parseFloat($row.find('.kandungan_obat').val()) || 0;
            var kapasitas = parseFloat($row.attr('data-kapasitas')) || 0;
            var ralan = parseFloat($row.attr('data-ralan')) || 0;
            
            var jmlBaru = 0;
            // Pastikan kapasitas valid untuk menghindari pembagian dengan nol
            // Dan pastikan input valid (jmlRacik > 0 dan kandungan > 0)
            if (kapasitas > 0 && jmlRacik > 0 && kandungan > 0) {
                // Rumus: (jml_dr * kandungan) / kapasitas
                jmlBaru = (jmlRacik * kandungan) / kapasitas;
                // Pembulatan 1 desimal
                jmlBaru = Math.round(jmlBaru * 10) / 10;
            }
            
            // Tampilkan jumlah baru
            $row.find('.jml_obat_display').text(jmlBaru);
            
            // Update atribut data-jml untuk keperluan validasi/pengiriman data
            $row.attr('data-jml', jmlBaru);
            
            // Update total harga per obat
            var embRaw = $row.find('.embalase').val();
            var tusRaw = $row.find('.tuslah').val();
            var embalase = (embRaw !== '' ? parseFloat(embRaw) : parseFloat($row.find('.embalase').attr('placeholder'))) || 0;
            var tuslah = (tusRaw !== '' ? parseFloat(tusRaw) : parseFloat($row.find('.tuslah').attr('placeholder'))) || 0;
            var totalHarga = (jmlBaru * ralan) + embalase + tuslah;
            var formattedHarga = totalHarga.toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            $row.find('.total_harga_display').text(formattedHarga);
        });

        // Hitung total biaya obat racikan
        var totalBiayaRacikan = 0;
        $tbody.closest('table').find('tr.item-row').each(function() {
            var ralan = parseFloat($(this).attr('data-ralan')) || 0;
            var jml = parseFloat($(this).attr('data-jml')) || 0;
            var embRaw = $(this).find('.embalase').val();
            var tusRaw = $(this).find('.tuslah').val();
            var embalase = (embRaw !== '' ? parseFloat(embRaw) : parseFloat($(this).find('.embalase').attr('placeholder'))) || 0;
            var tuslah = (tusRaw !== '' ? parseFloat(tusRaw) : parseFloat($(this).find('.tuslah').attr('placeholder'))) || 0;
            totalBiayaRacikan += (ralan * jml) + embalase + tuslah;
        });
        
        var formattedTotalBiaya = totalBiayaRacikan.toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        $tbody.closest('table').find('.total_biaya_racikan_display').text(formattedTotalBiaya);
    }
});
