var daysConfig = [
    { chk: "senin", dayNum: 1, sesi: "pagi", val: "1|pagi", dari: "dari1|pagi", sampai: "sampai1|pagi", kuota: "kuotasenin", label: "Senin Pagi" },
    { chk: "selasa", dayNum: 2, sesi: "pagi", val: "2|pagi", dari: "dari2|pagi", sampai: "sampai2|pagi", kuota: "kuotaselasa", label: "Selasa Pagi" },
    { chk: "rabu", dayNum: 3, sesi: "pagi", val: "3|pagi", dari: "dari3|pagi", sampai: "sampai3|pagi", kuota: "kuotarabu", label: "Rabu Pagi" },
    { chk: "kamis", dayNum: 4, sesi: "pagi", val: "4|pagi", dari: "dari4|pagi", sampai: "sampai4|pagi", kuota: "kuotakamis", label: "Kamis Pagi" },
    { chk: "jumat", dayNum: 5, sesi: "pagi", val: "5|pagi", dari: "dari5|pagi", sampai: "sampai5|pagi", kuota: "kuotajumat", label: "Jumat Pagi" },
    { chk: "sabtu", dayNum: 6, sesi: "pagi", val: "6|pagi", dari: "dari6|pagi", sampai: "sampai6|pagi", kuota: "kuotasabtu", label: "Sabtu Pagi" },
    { chk: "seninsore", dayNum: 1, sesi: "sore", val: "1|sore", dari: "darisore1|sore", sampai: "sampaisore1|sore", kuota: "kuotaseninsore", label: "Senin Sore" },
    { chk: "selasasore", dayNum: 2, sesi: "sore", val: "2|sore", dari: "darisore2|sore", sampai: "sampaisore2|sore", kuota: "kuotaselasasore", label: "Selasa Sore" },
    { chk: "rabusore", dayNum: 3, sesi: "sore", val: "3|sore", dari: "darisore3|sore", sampai: "sampaisore3|sore", kuota: "kuotarabusore", label: "Rabu Sore" },
    { chk: "kamissore", dayNum: 4, sesi: "sore", val: "4|sore", dari: "darisore4|sore", sampai: "sampaisore4|sore", kuota: "kuotakamissore", label: "Kamis Sore" },
    { chk: "jumatsore", dayNum: 5, sesi: "sore", val: "5|sore", dari: "darisore5|sore", sampai: "sampaisore5|sore", kuota: "kuotajumatsore", label: "Jumat Sore" },
    { chk: "sabtusore", dayNum: 6, sesi: "sore", val: "6|sore", dari: "darisore6|sore", sampai: "sampaisore6|sore", kuota: "kuotasabtusore", label: "Sabtu Sore" },
    { chk: "minggu", dayNum: 7, sesi: "pagi", val: "7|pagi", dari: "dari7|pagi", sampai: "sampai7|pagi", kuota: "kuotaminggu", label: "Minggu Pagi" },
    { chk: "minggusore", dayNum: 7, sesi: "sore", val: "7|sore", dari: "darisore7|sore", sampai: "sampaisore7|sore", kuota: "kuotaminggusore", label: "Minggu Sore" }
];

function filterDropdownDokter(keyword) {
    var sel = document.getElementById("kd_dokter");
    if (!sel) return;
    keyword = (keyword || '').toLowerCase().trim();
    var opts = sel.options;
    for (var i = 1; i < opts.length; i++) {
        var txt = opts[i].text.toLowerCase();
        var val = opts[i].value.toLowerCase();
        if (!keyword || txt.indexOf(keyword) !== -1 || val.indexOf(keyword) !== -1) {
            opts[i].style.display = "";
        } else {
            opts[i].style.display = "none";
        }
    }
}

function filterDropdownPoli(keyword) {
    var sel = document.getElementById("kd_poli");
    if (!sel) return;
    keyword = (keyword || '').toLowerCase().trim();
    var opts = sel.options;
    for (var i = 1; i < opts.length; i++) {
        var txt = opts[i].text.toLowerCase();
        var val = opts[i].value.toLowerCase();
        if (!keyword || txt.indexOf(keyword) !== -1 || val.indexOf(keyword) !== -1) {
            opts[i].style.display = "";
        } else {
            opts[i].style.display = "none";
        }
    }
}

function terapkanTemplate(target) {
    var jamBuka = document.getElementById("tpl_jam_buka") ? document.getElementById("tpl_jam_buka").value : "08:30";
    var jamTutup = document.getElementById("tpl_jam_tutup") ? document.getElementById("tpl_jam_tutup").value : "12:00";
    var kuota = document.getElementById("tpl_kuota") ? document.getElementById("tpl_kuota").value : "14";

    if (!jamBuka || !jamTutup) {
        alert("Silakan isi Jam Buka dan Jam Tutup pada kotak template terlebih dahulu!");
        return;
    }
    if (jamTutup <= jamBuka) {
        alert("Kesalahan Template:\nJam Tutup (" + jamTutup + ") harus lebih besar dari Jam Buka (" + jamBuka + ")!");
        return;
    }
    var kuotaNum = parseInt(kuota, 10);
    if (isNaN(kuotaNum) || kuotaNum <= 0) {
        alert("Kesalahan Template:\nKuota pasien harus diisi minimal 1!");
        return;
    }

    var targetDays = [];
    if (target === 'senin-jumat') {
        targetDays = ['senin', 'selasa', 'rabu', 'kamis', 'jumat'];
    } else if (target === 'senin-sabtu') {
        targetDays = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'];
    } else if (target === 'tercentang') {
        for (var i = 0; i < daysConfig.length; i++) {
            var elChk = document.getElementById(daysConfig[i].chk);
            if (elChk && elChk.checked) {
                targetDays.push(daysConfig[i].chk);
            }
        }
        if (targetDays.length === 0) {
            alert("Tidak ada hari yang sedang dicentang. Silakan centang hari terlebih dahulu atau klik 'Terapkan Senin - Jumat'!");
            return;
        }
    }

    for (var k = 0; k < daysConfig.length; k++) {
        var cfg = daysConfig[k];
        if (targetDays.indexOf(cfg.chk) !== -1) {
            setCheckboxState(cfg.chk, true);
            var elDari = document.getElementById(cfg.dari);
            var elSampai = document.getElementById(cfg.sampai);
            var elKuota = document.getElementById(cfg.kuota);

            if (elDari) elDari.value = jamBuka;
            if (elSampai) elSampai.value = jamTutup;
            if (elKuota) elKuota.value = kuotaNum;
            updateCardVisual(cfg.chk, true);
        }
    }
}

function aturSemuaHari(bukaSemua) {
    for (var i = 0; i < daysConfig.length; i++) {
        setCheckboxState(daysConfig[i].chk, !!bukaSemua);
    }
}

function updateCardVisual(chkId, isChecked) {
    var card = document.getElementById("card_" + chkId);
    var badge = document.getElementById("badge_" + chkId);

    if (card) {
        var isRow = card.tagName === 'TR';
        if (isRow) {
            // Baris tabel: beri penanda kiri + warna latar agar status BUKA/TUTUP jelas.
            var bg = isChecked ? '#f0fdf4' : '#ffffff';
            card.style.transition = 'background 0.2s';
            for (var c = 0; c < card.cells.length; c++) {
                card.cells[c].style.background = bg;
                card.cells[c].style.borderLeft = '0';
                card.cells[c].style.borderRight = '0';
            }
            if (card.cells[0]) {
                card.cells[0].style.boxShadow = isChecked ? 'inset 3px 0 0 #22c55e' : 'none';
            }
        } else if (isChecked) {
            card.style.background = '#f0fdf4';
            card.style.borderColor = '#22c55e';
            card.style.boxShadow = '0 2px 6px rgba(34, 197, 94, 0.15)';
        } else {
            card.style.background = '#f8fafc';
            card.style.borderColor = '#cbd5e1';
            card.style.boxShadow = 'none';
        }
    }

    if (badge) {
        if (isChecked) {
            badge.className = 'label label-success';
            badge.innerHTML = '<i class="fa fa-check"></i> BUKA';
        } else {
            badge.className = 'label label-default';
            badge.innerHTML = 'TUTUP';
        }
    }
}

function syncKalyptoToggle(el, isChecked) {
    if (window.$ && el) {
        var $toggle = $(el).next('.toggle');
        if ($toggle.length) {
            if (isChecked) {
                $toggle.addClass('checked');
            } else {
                $toggle.removeClass('checked');
            }
        }
    }
}

function setCheckboxState(chkId, isChecked) {
    var el = document.getElementById(chkId);
    if (el) {
        el.checked = !!isChecked;
        if (window.$ && typeof $.fn.prop === 'function') {
            $(el).prop('checked', !!isChecked);
        }
        if (isChecked) {
            el.setAttribute('checked', 'checked');
        } else {
            el.removeAttribute('checked');
        }
        syncKalyptoToggle(el, !!isChecked);
        setTimeout(function () {
            syncKalyptoToggle(el, !!isChecked);
        }, 30);
    }
    updateCardVisual(chkId, !!isChecked);
}

function onCheckboxDayChange(chkId) {
    var el = document.getElementById(chkId);
    if (!el) return;

    // Tunggu event Kalypto selesai mengubah DOM
    setTimeout(function () {
        var isChecked = el.checked;
        if (window.$) {
            var $toggle = $(el).next('.toggle');
            if ($toggle.length) {
                // Jika toggle memiliki class checked tapi el.checked belum sinkron atau sebaliknya
                if ($toggle.hasClass('checked')) {
                    isChecked = true;
                    el.checked = true;
                    $(el).prop('checked', true);
                } else if (!el.checked) {
                    isChecked = false;
                }
                syncKalyptoToggle(el, isChecked);
            }
        }
        updateCardVisual(chkId, isChecked);
    }, 15);
}

function onInputDayChange(chkId) {
    var elDari = null;
    var elSampai = null;
    var elKuota = null;
    for (var i = 0; i < daysConfig.length; i++) {
        if (daysConfig[i].chk === chkId) {
            elDari = document.getElementById(daysConfig[i].dari);
            elSampai = document.getElementById(daysConfig[i].sampai);
            elKuota = document.getElementById(daysConfig[i].kuota);
            break;
        }
    }
    // Jika jam atau kuota diisi oleh petugas, otomatis centang harinya (menjadi BUKA) jika belum dicentang
    if ((elDari && elDari.value) || (elSampai && elSampai.value) || (elKuota && elKuota.value)) {
        var elChk = document.getElementById(chkId);
        if (elChk && !elChk.checked) {
            setCheckboxState(chkId, true);
        }
    }
}

function autoSyncSimrsAktif() {
    var el = document.getElementById('chkAutoSyncSimrs');
    if (el) return !!el.checked;
    try { return localStorage.getItem('hfs_auto_sync_simrs') !== '0'; } catch (e) { return true; }
}

function initPilihanAutoSync() {
    var el = document.getElementById('chkAutoSyncSimrs');
    if (!el) return;
    try { el.checked = localStorage.getItem('hfs_auto_sync_simrs') !== '0'; } catch (e) { el.checked = true; }
}

function simpanPilihanAutoSync() {
    var el = document.getElementById('chkAutoSyncSimrs');
    if (!el) return;
    try { localStorage.setItem('hfs_auto_sync_simrs', el.checked ? '1' : '0'); } catch (e) { }
    var kdDokter = document.getElementById('kd_dokter') ? document.getElementById('kd_dokter').value : '';
    var kdPoli = document.getElementById('kd_poli') ? document.getElementById('kd_poli').value : '';
    if (!kdDokter || !kdPoli) return;
    var status = document.getElementById('statusMuatJadwal');
    if (status && !el.checked) {
        status.innerHTML = '<i class="fa fa-eye text-info"></i> Mode baca saja: database SIMRS tidak diubah.';
    }
    muatJadwalGabungan(true, el.checked);
}

function onDokterPoliChange() {
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    if (kd_dokter && kd_poli) {
        muatJadwalGabungan(false, autoSyncSimrsAktif());
    } else {
        kosongkanForm();
    }
}

function kosongkanForm() {
    for (var i = 0; i < daysConfig.length; i++) {
        var cfg = daysConfig[i];
        setCheckboxState(cfg.chk, false);
        var elDari = document.getElementById(cfg.dari);
        var elSampai = document.getElementById(cfg.sampai);
        var elKuota = document.getElementById(cfg.kuota);

        if (elDari) elDari.value = '';
        if (elSampai) elSampai.value = '';
        if (elKuota) elKuota.value = '';
    }
    var status = document.getElementById("statusMuatJadwal");
    if (status) status.innerHTML = '';
    var panelKesiapan = document.getElementById("panelKesiapanJadwal");
    if (panelKesiapan) {
        panelKesiapan.style.display = 'none';
        panelKesiapan.innerHTML = '';
    }
    var preview = document.getElementById("previewJadwalAktif");
    if (preview) {
        preview.style.display = 'none';
        preview.innerHTML = '';
    }
}

function muatJadwalAktif(isManual) {
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/getjadwalhfis?t=' + (mlite.token || '');
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var status = document.getElementById("statusMuatJadwal");
    var preview = document.getElementById("previewJadwalAktif");

    if (!kd_dokter || !kd_poli) {
        if (isManual) {
            alert("Silakan pilih Dokter DPJP dan Poliklinik BPJS terlebih dahulu!");
        }
        return;
    }

    if (status) {
        status.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memuat jadwal tersimpan di database SIMRS...';
    }

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

    http.onload = function () {
        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success') {
                kosongkanForm();

                var list = res.jadwal || [];
                var previewBadges = [];

                for (var j = 0; j < list.length; j++) {
                    var item = list[j];
                    for (var k = 0; k < daysConfig.length; k++) {
                        var cfg = daysConfig[k];
                        var dayNumItem = (item.hari !== undefined) ? item.hari : item.day_num;
                        var jamMulaiItem = (item.buka !== undefined) ? item.buka : item.jam_mulai;
                        var jamSelesaiItem = (item.tutup !== undefined) ? item.tutup : item.jam_selesai;
                        if (cfg.dayNum === dayNumItem && cfg.sesi === item.sesi) {
                            var elDari = document.getElementById(cfg.dari);
                            var elSampai = document.getElementById(cfg.sampai);
                            var elKuota = document.getElementById(cfg.kuota);

                            setCheckboxState(cfg.chk, true);
                            if (elDari) elDari.value = jamMulaiItem;
                            if (elSampai) elSampai.value = jamSelesaiItem;
                            if (elKuota) elKuota.value = item.kuota;

                            previewBadges.push('<strong>' + cfg.label + '</strong>: ' + jamMulaiItem + ' - ' + jamSelesaiItem + ' (Kuota: ' + item.kuota + ')');
                            break;
                        }
                    }
                }

                if (list.length > 0) {
                    if (status) {
                        status.innerHTML = '<i class="fa fa-check-circle text-success"></i> Berhasil memuat ' + list.length + ' jadwal aktif dari SIMRS.';
                    }
                    if (preview) {
                        preview.style.display = 'block';
                        preview.innerHTML = '<i class="fa fa-info-circle"></i> <b>Jadwal Aktif Tersimpan di SIMRS:</b> ' + previewBadges.join(' | ') + '<br><small style="color:#64748b;">(Ini hanya tampilan database SIMRS. Untuk menyamakan dengan BPJS, pilih ulang dokter/poli agar jadwal BPJS dimuat otomatis)</small>';
                    }
                } else {
                    if (status) {
                        status.innerHTML = '<i class="fa fa-spinner fa-spin text-info"></i> Jadwal di SIMRS kosong. Mencoba menarik langsung dari server BPJS HFIS...';
                    }
                    // Auto-pull dari server BPJS HFIS jika di SIMRS belum ada datanya
                    setTimeout(function () {
                        tarikJadwalLangsungBpjs(false);
                    }, 350);
                }
            } else {
                if (status) {
                    status.innerHTML = '<i class="fa fa-exclamation-triangle text-danger"></i> ' + (res.message || 'Gagal memuat jadwal.');
                }
            }
        } catch (e) {
            if (status) {
                status.innerHTML = '<i class="fa fa-exclamation-triangle text-warning"></i> Gagal parsing data jadwal.';
            }
        }
    };

    http.onerror = function () {
        if (status) {
            status.innerHTML = '<i class="fa fa-plug text-danger"></i> Gagal menghubungi server SIMRS.';
        }
    };

    http.send('kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli));
}

// -------------------------------------------------------------
// MUAT GABUNGAN: BPJS HFIS (resmi) + pembanding jadwal SIMRS
// -------------------------------------------------------------
var jadwalLoadSeq = 0;
var bpjsJadwalCache = {};
var bpjsTerakhirTerverifikasi = false;
var bpjsMultiSesi = false;

function namaHariHfis(n) {
    var map = { 1: 'Senin', 2: 'Selasa', 3: 'Rabu', 4: 'Kamis', 5: 'Jumat', 6: 'Sabtu', 7: 'Minggu', 8: 'Libur Nasional' };
    return map[parseInt(n, 10)] || ('Hari ' + n);
}

function ajaxPostForm(url, body, onDone) {
    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');
    http.onload = function () {
        var res = null;
        try {
            res = JSON.parse(this.responseText);
        } catch (e) {
            res = null;
        }
        onDone(res, this.responseText);
    };
    http.onerror = function () {
        onDone(null, '');
    };
    http.send(body);
}

function escHfis(val) {
    return String(val === null || val === undefined ? '' : val).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function labelSlotHfis(dayNum, sesi) {
    for (var i = 0; i < daysConfig.length; i++) {
        if (daysConfig[i].dayNum === dayNum && daysConfig[i].sesi === sesi) {
            return daysConfig[i].label;
        }
    }
    return 'Hari ' + dayNum + ' ' + (sesi || '');
}

function muatJadwalGabungan(isManual, syncLocal) {
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var status = document.getElementById("statusMuatJadwal");

    if (!kd_dokter || !kd_poli) {
        if (isManual) {
            alert("Silakan pilih Dokter DPJP dan Poliklinik BPJS terlebih dahulu!");
        }
        return;
    }

    var seq = ++jadwalLoadSeq;
    var baseURL = mlite.url + '/' + mlite.admin;
    var token = (mlite.token || '');
    var cacheKey = kd_dokter + '|' + kd_poli;
    var cached = (!isManual && !syncLocal && bpjsJadwalCache[cacheKey] && (Date.now() - bpjsJadwalCache[cacheKey].ts < 120000))
        ? bpjsJadwalCache[cacheKey].data
        : null;

    if (status) {
        status.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memuat & membandingkan jadwal SIMRS dengan BPJS HFIS...';
    }

    var pending = 2;
    var simrs = null;
    var bpjs = cached;
    if (bpjs) {
        // Salinan dari cache tidak boleh menampilkan status sinkron lama seolah baru.
        bpjs = JSON.parse(JSON.stringify(bpjs));
        bpjs.tersimpan_ke_simrs = false;
        bpjs.sync_message = '';
    }

    var finish = function () {
        pending--;
        if (pending > 0) return;
        if (seq !== jadwalLoadSeq) return;
        renderJadwalGabungan(bpjs, simrs);
    };

    // Baca SIMRS setelah BPJS selesai, supaya bila server menyamakan database
    // SIMRS dengan BPJS, perbandingan yang tampil sudah memakai data terbaru.
    var muatSimrs = function () {
        ajaxPostForm(baseURL + '/bridging_hfis/getjadwalhfis?t=' + token,
            'kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli),
            function (res) {
                simrs = res;
                finish();
            });
    };

    if (cached) {
        finish();
        muatSimrs();
        return;
    }

    ajaxPostForm(baseURL + '/bridging_hfis/getjadwalbpjs?t=' + token,
        'kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli) + '&refresh=' + (isManual ? '1' : '0') + '&sync_local=' + (syncLocal ? '1' : '0'),
        function (res) {
            bpjs = res;
            if (res && res.status === 'success') {
                bpjsJadwalCache[cacheKey] = { ts: Date.now(), data: res };
            }
            finish();
            muatSimrs();
        });
}

function renderJadwalGabungan(bpjs, simrs) {
    var status = document.getElementById("statusMuatJadwal");
    var preview = document.getElementById("previewJadwalAktif");
    bpjsTerakhirTerverifikasi = !!(bpjs && bpjs.status === 'success');
    var multiSesiList = (bpjs && bpjs.jadwal ? bpjs.jadwal : []).filter(function (it) {
        return it.digabung || (it.jumlah_sesi_bpjs || 1) > 1;
    });
    bpjsMultiSesi = multiSesiList.length > 0;
    kosongkanForm();

    var bpjsOk = bpjs && bpjs.status === 'success';
    var bpjsPartial = bpjs && bpjs.status === 'partial';
    var simrsOk = simrs && simrs.status === 'success';
    var bpjsAdaData = bpjs && (bpjsOk || bpjsPartial) && (bpjs.jadwal || []).length > 0;
    // Prioritaskan data BPJS (walau sebagian) agar hari yang masih buka di BPJS tidak ikut tertutup.
    var source = bpjsAdaData ? (bpjs.jadwal || []) : (simrsOk ? (simrs.jadwal || []) : []);

    for (var j = 0; j < source.length; j++) {
        var item = source[j];
        var dayNum = (item.hari !== undefined) ? item.hari : item.day_num;
        var sesi = item.sesi;
        var jamMulai = item.buka !== undefined ? item.buka : item.jam_mulai;
        var jamSelesai = item.tutup !== undefined ? item.tutup : item.jam_selesai;
        for (var k = 0; k < daysConfig.length; k++) {
            var cfg = daysConfig[k];
            if (cfg.dayNum === dayNum && cfg.sesi === sesi) {
                var elDari = document.getElementById(cfg.dari);
                var elSampai = document.getElementById(cfg.sampai);
                var elKuota = document.getElementById(cfg.kuota);
                setCheckboxState(cfg.chk, true);
                if (elDari) elDari.value = jamMulai || '';
                if (elSampai) elSampai.value = jamSelesai || '';
                if (elKuota) elKuota.value = item.kuota || 0;
                break;
            }
        }
    }

    var sMap = {};
    var bMap = {};
    if (simrsOk) {
        (simrs.jadwal || []).forEach(function (it) { sMap[it.day_num + '|' + it.sesi] = it; });
    }
    if (bpjs) {
        (bpjs.jadwal || []).forEach(function (it) { bMap[it.hari + '|' + it.sesi] = it; });
    }
    var keys = {};
    Object.keys(sMap).forEach(function (k) { keys[k] = true; });
    Object.keys(bMap).forEach(function (k) { keys[k] = true; });

    var diffHtml = [];
    Object.keys(keys).sort().forEach(function (kk) {
        var parts = kk.split('|');
        var label = labelSlotHfis(parseInt(parts[0], 10), parts[1]);
        var s = sMap[kk];
        var b = bMap[kk];
        if (b && !s) {
            diffHtml.push('<div class="text-success"><i class="fa fa-plus-circle"></i> <b>' + escHfis(label) + '</b>: dibuka di BPJS (' + escHfis(b.buka) + '-' + escHfis(b.tutup) + ') tetapi belum ada di SIMRS.</div>');
        } else if (s && !b) {
            diffHtml.push('<div class="text-danger"><i class="fa fa-minus-circle"></i> <b>' + escHfis(label) + '</b>: ada di SIMRS (' + escHfis(s.jam_mulai) + '-' + escHfis(s.jam_selesai) + ') tetapi TIDAK ada di BPJS. Jika dikirim, hari ini akan <b>DIBUKA</b> di BPJS (jadwal BPJS lain tetap dipertahankan).</div>');
        } else if (s && b) {
            var bedaJam = (s.jam_mulai !== b.buka) || (s.jam_selesai !== b.tutup);
            var bedaKuota = parseInt(s.kuota || 0, 10) !== parseInt(b.kuota || 0, 10);
            if (bedaJam || bedaKuota) {
                diffHtml.push('<div class="text-warning"><i class="fa fa-exchange"></i> <b>' + escHfis(label) + '</b>: SIMRS ' + escHfis(s.jam_mulai) + '-' + escHfis(s.jam_selesai) + ' (kuota ' + escHfis(s.kuota || 0) + ') vs BPJS ' + escHfis(b.buka) + '-' + escHfis(b.tutup) + ' (kapasitas ' + escHfis(b.kuota || 0) + ').</div>');
            }
        }
    });

    var bpjsDibaca = bpjs && (bpjsOk || bpjsPartial);
    var html = '';
    if (bpjsAdaData) {
        html += '<div class="text-success" style="margin-bottom:4px;"><i class="fa fa-check-circle"></i> Form otomatis diisi dari <b>jadwal resmi BPJS HFIS</b> (bukan dari database SIMRS).</div>';
    } else if (bpjsDibaca) {
        html += '<div class="text-info" style="margin-bottom:4px;"><i class="fa fa-info-circle"></i> <b>BPJS tidak mengembalikan jadwal</b> untuk dokter/poli ini (semua hari kosong). Form menampilkan jadwal SIMRS; periksa dengan teliti sebelum mengirim karena pengiriman akan <b>membuka</b> hari-hari tersebut di BPJS.</div>';
    } else {
        html += '<div class="text-danger" style="margin-bottom:4px;"><i class="fa fa-exclamation-triangle"></i> Gagal membaca jadwal BPJS HFIS' + (bpjs && bpjs.message ? ' (' + escHfis(bpjs.message) + ')' : '') + '. Form diisi dari database SIMRS dan belum terverifikasi.</div>';
    }
    if (bpjsPartial) {
        var gagalTgl = (bpjs.hari_gagal || []).map(function (g) { return escHfis(g.tanggal); }).join(', ');
        html += '<div class="text-danger" style="margin-bottom:4px;"><i class="fa fa-exclamation-triangle"></i> Sebagian tanggal gagal dibaca dari BPJS (' + gagalTgl + '). Hari pada tanggal tersebut belum terverifikasi; pengiriman ke BPJS akan diblokir sampai jadwal BPJS bisa dibaca lengkap.</div>';
    }
    if (bpjs && bpjs.tersimpan_ke_simrs) {
        html += '<div class="text-success" style="margin-bottom:4px;"><i class="fa fa-database"></i> Database SIMRS otomatis disamakan dengan jadwal resmi BPJS.</div>';
    } else if (bpjs && bpjs.sync_message) {
        html += '<div class="text-info" style="margin-bottom:4px;"><i class="fa fa-info-circle"></i> ' + escHfis(bpjs.sync_message) + '</div>';
    }
    if (bpjs && bpjs.hari_tidak_terbaca && bpjs.hari_tidak_terbaca.length > 0) {
        var ht = bpjs.hari_tidak_terbaca.map(function (h) {
            return escHfis(h.nama) + ' (' + escHfis(h.tanggal) + ': ' + escHfis(h.alasan) + ')';
        }).join(', ');
        html += '<div class="text-danger" style="margin-bottom:4px;"><i class="fa fa-exclamation-triangle"></i> Hari berikut libur/tidak terbaca dari BPJS: ' + ht + '. Pengiriman ke BPJS <b>diblokir</b> sampai jadwal tersebut terbaca lengkap, jadi jadwal BPJS tidak akan tertutup dan SIMRS tidak diubah. Atur libur/cuti lewat portal HFIS atau menu Kelola Cuti Dokter.</div>';
    }
    if (diffHtml.length > 0) {
        html += '<div style="margin-top:6px;"><b>Perbedaan SIMRS vs BPJS:</b>' + diffHtml.join('') + '</div>';
    } else if (bpjsOk && simrsOk) {
        html += '<div class="text-success" style="margin-top:4px;"><i class="fa fa-check"></i> Jadwal SIMRS sudah SAMA dengan jadwal BPJS.</div>';
    }
    if (simrsOk && simrs.conflicts && simrs.conflicts.length > 0) {
        var konflik = simrs.conflicts.map(function (c) { return escHfis(labelSlotHfis(c.day_num, c.sesi)) + ' (' + escHfis(c.jumlah_baris) + ' baris)'; }).join(', ');
        html += '<div class="text-warning" style="margin-top:4px;"><i class="fa fa-warning"></i> SIMRS punya banyak baris jadwal pada: ' + konflik + '. Nilai digabung otomatis.</div>';
    }
    if (bpjsMultiSesi) {
        var multiLabel = multiSesiList.map(function (it) {
            return escHfis(labelSlotHfis(it.hari, it.sesi)) + ' (' + escHfis(it.jumlah_sesi_bpjs || 2) + ' sesi)';
        }).join(', ');
        html += '<div class="text-danger" style="margin-top:4px;"><i class="fa fa-exclamation-triangle"></i> BPJS mengembalikan lebih dari satu rentang jadwal pada hari & sesi yang sama: ' + multiLabel + '. Form hanya mendukung satu rentang per sesi, sehingga pengiriman diblokir agar jadwal BPJS tidak rusak. Rapikan dulu di portal HFIS.</div>';
    }
    if (bpjs && bpjs.nama_dokter_bpjs && bpjs.nama_dokter_bpjs.length > 0) {
        html += '<div style="margin-top:4px; color:#475569;"><small>Nama dokter pada respons BPJS: <b>' + bpjs.nama_dokter_bpjs.map(escHfis).join(', ') + '</b>' +
            (bpjs.nama_poli_bpjs && bpjs.nama_poli_bpjs.length ? ' · Poli: ' + bpjs.nama_poli_bpjs.map(escHfis).join(', ') : '') +
            '</small></div>';
    }
    html += '<div style="margin-top:4px; color:#64748b;"><small><i class="fa fa-filter"></i> Data di atas hanya untuk poliklinik BPJS yang dipilih. Jika dokter juga praktek di poli lain, pilih poli tersebut untuk melihat jadwalnya.</small></div>';
    if (bpjs && bpjs.per_tanggal && bpjs.per_tanggal.length > 0) {
        var detailRows = bpjs.per_tanggal.map(function (d) {
            var isi = '';
            if (d.code === 201) {
                isi = '<span class="label label-default">201 - tidak ada jadwal</span>';
            } else if (d.code !== 200) {
                isi = '<span class="label label-danger">Code ' + escHfis(d.code) + '</span> ' + escHfis(d.message);
            } else if (!d.items || d.items.length === 0) {
                isi = '<span class="label label-default">200 - kosong</span>';
            } else {
                isi = d.items.map(function (it) {
                    var badge = [];
                    if (it.libur) badge.push('<span class="label label-danger">LIBUR</span>');
                    if (it.hari === 8) badge.push('<span class="label label-warning">HARI LIBUR NASIONAL</span>');
                    var jam = it.jadwal ? escHfis(it.jadwal) : '<i>(tanpa jam)</i>';
                    return '<div>' + badge.join(' ') + ' ' + jam + ' · kapasitas ' + escHfis(it.kapasitas) + ' · ' + escHfis(it.namadokter) +
                        (it.keterangan ? ' <span class="text-muted">(' + escHfis(it.keterangan) + ')</span>' : '') + '</div>';
                }).join('');
            }
            return '<tr><td>' + escHfis(d.tanggal) + '</td><td>' + escHfis(namaHariHfis(d.hari)) + '</td><td>' + isi + '</td></tr>';
        }).join('');
        html += '<details style="margin-top:8px;"><summary style="cursor:pointer; color:#0369a1;"><b>Detail respons BPJS per tanggal</b> (bandingkan dengan website HFIS)</summary>' +
            '<table class="table table-condensed table-bordered" style="margin-top:6px; font-size:11px; background:#fff;"><thead><tr><th>Tanggal</th><th>Hari</th><th>Jadwal BPJS</th></tr></thead><tbody>' + detailRows + '</tbody></table></details>';
    }
    html += '<div style="margin-top:6px; color:#64748b;"><small>Hari yang dicentang akan <b>ditambahkan/diperbarui</b> di BPJS. Hari yang tidak dicentang <b>dibiarkan apa adanya</b> dan tidak ditutup oleh halaman ini.</small></div>';

    renderPanelKesiapan(bpjs, simrs);

    if (preview) {
        preview.style.display = 'block';
        preview.innerHTML = html;
    }
    if (status) {
        status.innerHTML = '<i class="fa fa-check-circle text-success"></i> ' + source.length + ' jadwal dimuat' + (bpjsAdaData ? ' dari BPJS HFIS.' : ' dari SIMRS.');
    }
}

// -------------------------------------------------------------
// PANEL KESIAPAN: ringkasan singkat sebelum petugas mengirim
// -------------------------------------------------------------
function renderPanelKesiapan(bpjs, simrs) {
    var panel = document.getElementById("panelKesiapanJadwal");
    if (!panel) return;

    var bpjsOk = bpjs && bpjs.status === 'success';
    var bpjsPartial = bpjs && bpjs.status === 'partial';
    var simrsOk = simrs && simrs.status === 'success';

    var bList = (bpjs && bpjs.jadwal) ? bpjs.jadwal : [];
    var sList = (simrsOk && simrs.jadwal) ? simrs.jadwal : [];
    var bMap = {}, sMap = {};
    var kuotaBpjs = 0, kuotaSimrs = 0, lokalLebih = [];

    bList.forEach(function (it) {
        bMap[it.hari + '|' + it.sesi] = it;
        kuotaBpjs += parseInt(it.kuota || 0, 10);
    });
    sList.forEach(function (it) {
        sMap[it.day_num + '|' + it.sesi] = it;
        kuotaSimrs += parseInt(it.kuota || 0, 10);
    });
    Object.keys(sMap).forEach(function (k) {
        if (bMap[k] && parseInt(sMap[k].kuota || 0, 10) > parseInt(bMap[k].kuota || 0, 10)) {
            lokalLebih.push(labelSlotHfis(parseInt(sMap[k].day_num, 10), sMap[k].sesi));
        }
    });

    var multi = bList.filter(function (it) {
        return it.digabung || (it.jumlah_sesi_bpjs || 1) > 1;
    }).length;
    var libur = (bpjs && bpjs.hari_tidak_terbaca) ? bpjs.hari_tidak_terbaca.length : 0;

    var blok = [];
    if (!bpjs) {
        blok.push('jadwal BPJS belum dimuat');
    } else if (!bpjsOk) {
        blok.push(bpjsPartial ? 'jadwal BPJS sebagian gagal dibaca' : 'jadwal BPJS gagal dibaca');
    }
    if (multi > 0) {
        blok.push('BPJS punya lebih dari satu rentang pada hari & sesi yang sama');
    }
    if (libur > 0) {
        blok.push(libur + ' hari libur/tidak terbaca di BPJS');
    }

    var statusBpjs = !bpjs
        ? '<span class="label label-default">Belum dimuat</span>'
        : (bpjsOk
            ? '<span class="label label-success">Terbaca lengkap</span>'
            : (bpjsPartial
                ? '<span class="label label-warning">Sebagian gagal</span>'
                : '<span class="label label-danger">Gagal dibaca</span>'));

    var baris = [];
    baris.push('<tr><th style="width:36%; background:#f8fafc;">Status jadwal BPJS</th><td>' + statusBpjs + '</td></tr>');
    baris.push('<tr><th style="background:#f8fafc;">Jumlah sesi</th><td>BPJS <b>' + bList.length + '</b> sesi &middot; SIMRS <b>' + sList.length + '</b> sesi</td></tr>');
    baris.push('<tr><th style="background:#f8fafc;">Total kuota</th><td>BPJS <b>' + kuotaBpjs + '</b> &middot; SIMRS <b>' + kuotaSimrs + '</b>' +
        (lokalLebih.length ? ' <span class="label label-danger">SIMRS lebih besar di ' + lokalLebih.length + ' sesi</span>' : '') + '</td></tr>');
    if (lokalLebih.length > 0) {
        baris.push('<tr><th style="background:#f8fafc;">Kuota lokal berlebih</th><td class="text-danger">' +
            lokalLebih.map(escHfis).join(', ') +
            ' &mdash; SIMRS bisa menerima pasien melebihi kapasitas BPJS. Samakan dengan BPJS sebelum mendaftarkan pasien.</td></tr>');
    }
    baris.push('<tr><th style="background:#f8fafc;">Hari libur/tidak terbaca</th><td>' +
        (libur > 0 ? '<span class="text-danger"><b>' + libur + '</b> hari</span>' : 'Tidak ada') + '</td></tr>');

    var dbMsg = (bpjs && bpjs.tersimpan_ke_simrs)
        ? '<span class="text-success"><i class="fa fa-database"></i> Sudah disamakan dengan BPJS</span>'
        : (bpjs && bpjs.sync_message
            ? '<span class="text-info">' + escHfis(bpjs.sync_message) + '</span>'
            : '<span class="text-muted">Belum ada perubahan</span>');
    baris.push('<tr><th style="background:#f8fafc;">Database SIMRS</th><td>' + dbMsg + '</td></tr>');
    baris.push('<tr><th style="background:#f8fafc;">Kirim ke BPJS</th><td>' + (blok.length === 0
        ? '<span class="text-success"><b><i class="fa fa-check-circle"></i> Diizinkan</b> &mdash; hanya menambah/memperbarui, tidak menutup hari.</span>'
        : '<span class="text-danger"><b><i class="fa fa-ban"></i> Diblokir:</b> ' + escHfis(blok.join('; ')) + '. Jadwal BPJS &amp; SIMRS tidak akan diubah.</span>') + '</td></tr>');
    if (bpjs && bpjs.fetched_at) {
        baris.push('<tr><th style="background:#f8fafc;">Data BPJS dibaca</th><td>' + escHfis(bpjs.fetched_at) + '</td></tr>');
    }

    panel.style.display = 'block';
    panel.innerHTML = '<div style="border:1px solid #bae6fd; border-radius:6px; overflow:hidden;">' +
        '<div style="background:#e0f2fe; color:#0369a1; font-weight:bold; padding:8px 12px; font-size:12.5px;">' +
        '<i class="fa fa-clipboard-check"></i> Kesiapan Jadwal (periksa sebelum kirim)</div>' +
        '<table class="table table-condensed" style="margin-bottom:0; font-size:12px; background:#fff;">' +
        baris.join('') + '</table></div>';
}

// -------------------------------------------------------------
// STATUS SEMUA DOKTER PADA SATU POLI (tanpa memilih satu per satu)
// -------------------------------------------------------------
var statusSemuaState = { offset: 0, total: 0, items: [], running: false, poli: '' };

function cekStatusSemuaDokter(reset) {
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var box = document.getElementById("boxStatusSemuaDokter");
    if (!box) return;
    if (!kd_poli) {
        alert('Pilih Poliklinik BPJS terlebih dahulu.');
        return;
    }
    if (statusSemuaState.running && reset !== true) return;

    if (reset === true || reset === undefined) {
        statusSemuaState = { offset: 0, total: 0, items: [], running: true, poli: kd_poli };
        box.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memeriksa jadwal dokter satu per satu...';
    } else {
        statusSemuaState.running = true;
    }

    var baseURL = mlite.url + '/' + mlite.admin;
    ajaxPostForm(baseURL + '/bridging_hfis/statusjadwalsemua?t=' + (mlite.token || ''),
        'kd_poli=' + encodeURIComponent(kd_poli) + '&offset=' + statusSemuaState.offset + '&limit=6',
        function (res) {
            // Abaikan hasil lama bila petugas sudah mengganti poliklinik.
            if (statusSemuaState.poli !== kd_poli) {
                return;
            }
            if (!res || res.status !== 'success') {
                statusSemuaState.running = false;
                box.innerHTML = '<div class="text-danger"><i class="fa fa-exclamation-triangle"></i> ' +
                    escHfis((res && res.message) || 'Gagal memeriksa status dokter.') + '</div>';
                return;
            }
            statusSemuaState.total = res.total;
            statusSemuaState.items = statusSemuaState.items.concat(res.items || []);
            var received = (res.items || []).length;
            statusSemuaState.offset = res.offset + received;
            renderTabelStatusSemua(res.has_more && received > 0);
            statusSemuaState.running = false;
            if (res.has_more && received > 0) {
                setTimeout(function () { cekStatusSemuaDokter(false); }, 200);
            }
        });
}

function renderTabelStatusSemua(hasMore) {
    var box = document.getElementById("boxStatusSemuaDokter");
    if (!box) return;
    var items = statusSemuaState.items;
    if (!items.length) {
        box.innerHTML = '<div class="text-muted">Belum ada dokter dengan jadwal SIMRS pada poli ini.</div>';
        return;
    }

    var rows = items.map(function (it) {
        var badge;
        if (it.cuti_hari_ini) {
            badge = '<span class="label label-danger">Cuti hari ini</span>';
        } else if (it.status === 'success') {
            badge = it.hari_libur > 0
                ? '<span class="label label-warning">Libur</span>'
                : '<span class="label label-success">Terbaca</span>';
        } else if (it.status === 'partial') {
            badge = '<span class="label label-warning">Sebagian</span>';
        } else if (it.status === 'unmapped') {
            badge = '<span class="label label-default">Belum mapping</span>';
        } else {
            badge = '<span class="label label-danger">Gagal</span>';
        }

        var aksi;
        if (it.boleh_sync && it.slot_beda > 0) {
            aksi = '<button type="button" class="btn btn-xs btn-primary" onclick="samakanSatuDokter(\'' +
                escHfis(it.kd_dokter_bpjs) + '\',\'' + escHfis(it.kd_poli_bpjs) + '\')">' +
                '<i class="fa fa-refresh"></i> Samakan</button>';
        } else if (it.boleh_sync) {
            aksi = '<span class="text-success" style="font-size:11px;"><i class="fa fa-check"></i> Sama</span>';
        } else {
            aksi = '<span class="text-muted" style="font-size:11px;">Ditahan</span>';
        }
        if (it.kd_dokter_bpjs) {
            aksi += ' <button type="button" class="btn btn-link btn-xs" style="padding:0 2px;" ' +
                'onclick="pilihDokterDariStatus(\'' + escHfis(it.kd_dokter_bpjs) + '\',\'' + escHfis(it.kd_poli_bpjs) + '\')">Buka</button>';
        }

        var kuota = it.slot_kuota_lebih > 0
            ? '<div class="text-danger" style="font-size:11px;"><i class="fa fa-exclamation-triangle"></i> Kuota SIMRS &gt; BPJS di ' + it.slot_kuota_lebih + ' sesi</div>'
            : '';

        return '<tr>' +
            '<td><b>' + escHfis(it.nm_dokter) + '</b><div class="text-muted" style="font-size:11px;">' + escHfis(it.kd_dokter_bpjs || '-') + '</div></td>' +
            '<td>' + badge + '</td>' +
            '<td style="white-space:nowrap;">' + it.jumlah_bpjs + ' / ' + it.jumlah_simrs + '</td>' +
            '<td style="font-size:11px;">' + escHfis(it.alasan) + kuota + '</td>' +
            '<td style="white-space:nowrap;">' + aksi + '</td>' +
            '</tr>';
    }).join('');

    box.innerHTML = '<table class="table table-condensed table-bordered" style="font-size:12px; background:#fff; margin-bottom:6px;">' +
        '<thead><tr><th>Dokter</th><th>BPJS</th><th>Sesi BPJS / SIMRS</th><th>Status</th><th>Aksi</th></tr></thead>' +
        '<tbody>' + rows + '</tbody></table>' +
        '<div class="text-muted" style="font-size:11px;">Diperiksa ' + items.length + ' dari ' + statusSemuaState.total + ' dokter.' +
        (hasMore ? ' <i class="fa fa-spinner fa-spin"></i> memeriksa sisanya...' : '') + '</div>';
}

function pilihDokterDariStatus(kd_dokter_bpjs, kd_poli_bpjs) {
    var selDokter = document.getElementById("kd_dokter");
    var selPoli = document.getElementById("kd_poli");
    if (selDokter) selDokter.value = kd_dokter_bpjs;
    if (selPoli) selPoli.value = kd_poli_bpjs;
    muatJadwalGabungan(false, autoSyncSimrsAktif());
    var panel = document.getElementById("panelKesiapanJadwal");
    if (panel && panel.scrollIntoView) {
        panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function samakanSatuDokter(kd_dokter_bpjs, kd_poli_bpjs, cb) {
    var baseURL = mlite.url + '/' + mlite.admin;
    ajaxPostForm(baseURL + '/bridging_hfis/getjadwalbpjs?t=' + (mlite.token || ''),
        'kd_dokter=' + encodeURIComponent(kd_dokter_bpjs) + '&kd_poli=' + encodeURIComponent(kd_poli_bpjs) + '&sync_local=1',
        function (res) {
            var ok = !!(res && res.tersimpan_ke_simrs);
            if (typeof cb === 'function') {
                cb(ok);
                return;
            }
            if (ok) {
                alert('Berhasil disamakan dengan BPJS.\n' + ((res && res.sync_message) || ''));
            } else {
                alert('Tidak disamakan.\n' + ((res && (res.sync_message || res.message)) || 'Gagal membaca jadwal BPJS.'));
            }
            cekStatusSemuaDokter(true);
        });
}

function samakanSemuaYangAman() {
    if (statusSemuaState.running) return;
    var antre = statusSemuaState.items.filter(function (it) {
        return it.boleh_sync && it.slot_beda > 0;
    });
    if (!antre.length) {
        alert('Tidak ada dokter yang perlu disamakan (sudah sama atau sinkronisasi ditahan).');
        return;
    }
    if (!confirm('Samakan ' + antre.length + ' dokter yang aman dengan BPJS?\nHanya menambah/memperbarui jadwal, tidak menutup hari.')) return;
    jalankanSamakanBerantai(antre, 0, 0);
}

function jalankanSamakanBerantai(antre, index, berhasil) {
    if (index >= antre.length) {
        alert('Selesai. ' + berhasil + ' dari ' + antre.length + ' dokter berhasil disamakan dengan BPJS.');
        cekStatusSemuaDokter(true);
        return;
    }
    var it = antre[index];
    samakanSatuDokter(it.kd_dokter_bpjs, it.kd_poli_bpjs, function (ok) {
        jalankanSamakanBerantai(antre, index + 1, berhasil + (ok ? 1 : 0));
    });
}

function validasiMappingDokter() {
    var btn = document.getElementById("btnValidasiMapping");
    var box = document.getElementById("hasilValidasiMapping");
    var baseURL = mlite.url + '/' + mlite.admin;

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memeriksa...';
    }
    if (box) {
        box.innerHTML = '<div class="text-muted" style="font-size:12px;"><i class="fa fa-spinner fa-spin"></i> Membandingkan mapping dokter SIMRS dengan referensi dokter BPJS HFIS...</div>';
    }

    ajaxPostForm(baseURL + '/bridging_hfis/validasimappingdokter?t=' + (mlite.token || ''), '', function (res, raw) {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-user-md"></i> Validasi Mapping Dokter';
        }
        if (!box) return;
        if (!res || res.status !== 'success') {
            box.innerHTML = '<div class="alert alert-danger" style="font-size:12px; margin-bottom:0;">' +
                escHfis((res && res.message) || raw || 'Gagal memvalidasi mapping dokter.') + '</div>';
            return;
        }
        var tidakAda = res.tidak_ada || [];
        var html = '<div class="alert alert-' + (tidakAda.length ? 'warning' : 'success') + '" style="font-size:12px; margin-bottom:0;">' +
            '<b>' + escHfis(res.cocok) + ' dari ' + escHfis(res.total) + ' mapping dokter cocok</b> dengan referensi BPJS HFIS (' + escHfis(res.jumlah_ref) + ' dokter).';
        if (tidakAda.length) {
            html += '<br>Kode BPJS berikut <b>TIDAK ditemukan</b> di HFIS (mapping kemungkinan usang):' +
                '<ul style="margin:6px 0 0 16px; padding:0;">' +
                tidakAda.map(function (d) {
                    return '<li>' + escHfis(d.nm_dokter_bpjs) + ' - kode <b>' + escHfis(d.kd_dokter_bpjs) + '</b> (SIMRS: ' + escHfis(d.kd_dokter) + ')</li>';
                }).join('') +
                '</ul><small>Perbaiki mapping dokter tersebut agar jadwal dokter tidak salah/tidak muncul.</small>';
        }
        html += '</div>';
        box.innerHTML = html;
    });
}

function cekBookingHariTutup(kd_dokter, kd_poli, dayNums) {
    var el = document.getElementById("modalCekBookingHariTutup");
    if (!el) return;
    if (!dayNums || dayNums.length === 0) {
        el.innerHTML = '';
        return;
    }
    el.innerHTML = '<div class="text-muted" style="font-size:12px;"><i class="fa fa-spinner fa-spin"></i> Memeriksa booking/registrasi pasien pada hari yang akan ditutup...</div>';
    var baseURL = mlite.url + '/' + mlite.admin;
    ajaxPostForm(baseURL + '/bridging_hfis/cekbookingharitutup?t=' + (mlite.token || ''),
        'kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli) + '&hari=' + encodeURIComponent(dayNums.join(',')),
        function (res) {
            if (!res || res.status !== 'success') {
                el.innerHTML = '';
                return;
            }
            if (res.total > 0) {
                var rinci = (res.per_hari || []).map(function (h) { return h.nama + ': ' + h.jumlah; }).join(', ');
                var sampel = (res.samples || []).slice(0, 5).map(function (s) {
                    return '<li>' + escHfis(s.tanggal) + ' - ' + escHfis(s.nama || s.no_rkm_medis) + ' (' + escHfis(s.sumber) + ')</li>';
                }).join('');
                el.innerHTML = '<div class="alert alert-warning" style="font-size:12px; padding:10px 14px; border-radius:6px; margin-bottom:0;">' +
                    '<b><i class="fa fa-exclamation-triangle"></i> Perhatian: ' + res.total + ' pasien sudah tercatat pada hari yang akan ditutup.</b><br>' +
                    rinci +
                    '<br><small>Pasien TIDAK dibatalkan otomatis. Jadwalkan ulang / hubungi pasien terlebih dahulu.</small>' +
                    (sampel ? '<ul style="margin:6px 0 0 16px; padding:0;">' + sampel + '</ul>' : '') +
                    '</div>';
            } else {
                el.innerHTML = '<div class="alert alert-success" style="font-size:12px; padding:8px 12px; border-radius:6px; margin-bottom:0;"><i class="fa fa-check-circle"></i> Tidak ada booking/registrasi pasien pada hari yang akan ditutup (30 hari ke depan).</div>';
            }
        });
}

function tarikJadwalLangsungBpjs(isManual) {
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/tarikjadwalbpjs?t=' + (mlite.token || '');
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var status = document.getElementById("statusMuatJadwal");
    var preview = document.getElementById("previewJadwalAktif");
    var btn = document.getElementById("btnTarikBpjs");

    if (!kd_dokter || !kd_poli) {
        if (isManual) {
            alert("Silakan pilih Dokter DPJP dan Poliklinik BPJS terlebih dahulu!");
        }
        return;
    }

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Menghubungi BPJS...';
    }

    if (status) {
        status.innerHTML = '<i class="fa fa-spinner fa-spin text-primary"></i> Sedang menarik jadwal resmi dokter dari server BPJS HFIS...';
    }

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

    http.onload = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-cloud-download"></i> <b>Tarik BPJS → Samakan SIMRS</b>';
        }

        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success') {
                kosongkanForm();

                var list = res.jadwal || [];
                var previewBadges = [];

                for (var j = 0; j < list.length; j++) {
                    var item = list[j];
                    for (var k = 0; k < daysConfig.length; k++) {
                        var cfg = daysConfig[k];
                        var dayNumItem = (item.hari !== undefined) ? item.hari : item.day_num;
                        var jamMulaiItem = (item.buka !== undefined) ? item.buka : item.jam_mulai;
                        var jamSelesaiItem = (item.tutup !== undefined) ? item.tutup : item.jam_selesai;
                        if (cfg.dayNum === dayNumItem && cfg.sesi === item.sesi) {
                            var elDari = document.getElementById(cfg.dari);
                            var elSampai = document.getElementById(cfg.sampai);
                            var elKuota = document.getElementById(cfg.kuota);

                            setCheckboxState(cfg.chk, true);
                            if (elDari) elDari.value = jamMulaiItem;
                            if (elSampai) elSampai.value = jamSelesaiItem;
                            if (elKuota) elKuota.value = item.kuota;

                            previewBadges.push('<strong>' + cfg.label + '</strong>: ' + jamMulaiItem + ' - ' + jamSelesaiItem + ' (Kuota: ' + item.kuota + ')');
                            break;
                        }
                    }
                }

                if (list.length > 0) {
                    bpjsJadwalCache[kd_dokter + '|' + kd_poli] = { ts: Date.now(), data: { status: 'success', jadwal: list } };
                    if (status) {
                        status.innerHTML = '<i class="fa fa-check-circle text-success"></i> Berhasil menarik ' + list.length + ' jadwal resmi dari BPJS HFIS & disinkronkan ke SIMRS.';
                    }
                    if (preview) {
                        preview.style.display = 'block';
                        preview.innerHTML = '<i class="fa fa-check-circle text-success"></i> <b>Jadwal Resmi dari BPJS HFIS Ditemukan:</b> ' + previewBadges.join(' | ') + '<br><small style="color:#0369a1;">Data di atas telah otomatis disalin ke form di bawah dan database SIMRS lokal. Hari yang praktek otomatis tercentang hijau <b>[ BUKA ]</b>. Untuk menutup/meliburkan hari tertentu, cukup hilangkan centang.</small>';
                    }
                } else {
                    if (status) {
                        status.innerHTML = '<i class="fa fa-info-circle text-warning"></i> Tidak ada jadwal aktif di server BPJS HFIS untuk dokter & poli ini.';
                    }
                    if (preview) {
                        preview.style.display = 'block';
                        preview.innerHTML = '<i class="fa fa-info-circle text-warning"></i> Dokter ini belum memiliki jadwal terdaftar di server BPJS HFIS untuk poli ini. Silakan centang hari praktek dan tentukan jam buka/tutup serta kuota di bawah, lalu klik <b>"Kirim & Simpan Jadwal ke BPJS HFIS"</b> untuk mendaftarkannya.';
                    }
                }
            } else {
                if (status) {
                    status.innerHTML = '<i class="fa fa-exclamation-triangle text-danger"></i> ' + (res.message || 'Gagal menarik data dari BPJS.');
                }
            }
        } catch (e) {
            if (status) {
                status.innerHTML = '<i class="fa fa-exclamation-triangle text-warning"></i> Gagal parsing data respon BPJS.';
            }
        }
    };

    http.onerror = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-cloud-download"></i> <b>Tarik BPJS → Samakan SIMRS</b>';
        }
        if (status) {
            status.innerHTML = '<i class="fa fa-plug text-danger"></i> Gagal menghubungi server SIMRS.';
        }
    };

    http.send('kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli) + '&simpan_ke_simrs=1');
}

var currentUbahPayload = null;

function toggleBtnEksekusiUbahHfis() {
    var chk = document.getElementById("chkSetujuUbahHfis");
    var btn = document.getElementById("btnEksekusiUbahHfis");
    if (btn) {
        btn.disabled = chk ? !chk.checked : false;
    }
}

function ubahhfis() {
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';

    if (!kd_dokter) {
        alert("Silakan pilih Dokter DPJP BPJS terlebih dahulu!");
        document.getElementById("kd_dokter").focus();
        return;
    }

    if (!kd_poli) {
        alert("Silakan pilih Poliklinik BPJS terlebih dahulu!");
        document.getElementById("kd_poli").focus();
        return;
    }

    var jadwal = [];
    var activeDaysDesc = [];
    var closedDaysLabels = [];
    var closedDayNums = [];

    for (var i = 0; i < daysConfig.length; i++) {
        var cfg = daysConfig[i];
        var elChk = document.getElementById(cfg.chk);
        var isChecked = false;
        if (elChk) {
            isChecked = elChk.checked || (window.$ && $(elChk).is(':checked')) || (window.$ && $(elChk).next('.toggle').hasClass('checked'));
        }

        var elDari = document.getElementById(cfg.dari);
        var elSampai = document.getElementById(cfg.sampai);
        var elKuota = document.getElementById(cfg.kuota);

        var dariVal = elDari ? elDari.value : '';
        var sampaiVal = elSampai ? elSampai.value : '';
        var kuotaVal = elKuota ? elKuota.value : '0';

        // Hanya sertakan jika dicentang, atau jika jam buka & tutup diisi lengkap
        if (isChecked || (dariVal !== '' && sampaiVal !== '')) {
            if (!dariVal || !sampaiVal) {
                alert("Peringatan Jadwal " + cfg.label + ":\nJam Buka dan Jam Tutup wajib diisi lengkap!");
                if (elDari && !elDari.value) elDari.focus();
                else if (elSampai) elSampai.focus();
                return;
            }
            if (sampaiVal <= dariVal) {
                alert("Peringatan Jadwal " + cfg.label + ":\nJam Tutup (" + sampaiVal + ") harus lebih besar dari Jam Buka (" + dariVal + ")!");
                if (elSampai) elSampai.focus();
                return;
            }
            var kNum = parseInt(kuotaVal, 10);
            if (isNaN(kNum) || kNum <= 0) {
                alert("Peringatan Kuota " + cfg.label + ":\nKuota pasien wajib diisi minimal 1!");
                if (elKuota) elKuota.focus();
                return;
            }

            jadwal.push({
                "hari": cfg.val,
                "buka": dariVal,
                "tutup": sampaiVal,
                "kuota": kNum
            });
            activeDaysDesc.push({
                label: cfg.label,
                buka: dariVal,
                tutup: sampaiVal,
                kuota: kNum
            });
        } else {
            closedDaysLabels.push(cfg.label);
            closedDayNums.push(cfg.dayNum);
        }
    }

    if (jadwal.length === 0) {
        alert("Pilih minimal satu hari praktek (centang kotak hari) dan atur jam buka/tutup serta kuota sebelum mengirim!");
        return;
    }

    if (bpjsMultiSesi) {
        alert("BPJS memiliki lebih dari satu rentang jadwal pada hari & sesi yang sama.\nForm ini hanya mendukung satu rentang per sesi, sehingga pengiriman diblokir agar jadwal BPJS tidak rusak.\nSilakan rapikan jadwal tersebut di portal HFIS terlebih dahulu.");
        return;
    }

    if (!bpjsTerakhirTerverifikasi) {
        if (!confirm("PERINGATAN: Jadwal BPJS HFIS belum berhasil dibaca lengkap.\n\nHari yang tidak tampil di form bisa ikut DITUTUP di BPJS saat Anda mengirim.\n\nTetap lanjutkan?")) {
            return;
        }
    }

    var selDoc = document.getElementById("kd_dokter");
    var docName = selDoc && selDoc.options[selDoc.selectedIndex] ? selDoc.options[selDoc.selectedIndex].text : kd_dokter;
    var selPoli = document.getElementById("kd_poli");
    var poliName = selPoli && selPoli.options[selPoli.selectedIndex] ? selPoli.options[selPoli.selectedIndex].text : kd_poli;

    currentUbahPayload = {
        "kd_dokter": kd_dokter,
        "kd_poli": kd_poli,
        "jadwal": jadwal
    };

    var modalUbah = document.getElementById("modalKonfirmasiUbahHfis");
    if (modalUbah && window.$) {
        var elDocName = document.getElementById("modalUbahDocName");
        var elPoliName = document.getElementById("modalUbahPoliName");
        var elJmlBuka = document.getElementById("modalJumlahHariBuka");
        var elListBuka = document.getElementById("modalListHariBuka");
        var elListTutup = document.getElementById("modalListHariTutup");

        if (elDocName) elDocName.innerText = docName;
        if (elPoliName) elPoliName.innerText = poliName;
        if (elJmlBuka) elJmlBuka.innerText = jadwal.length;

        if (elListBuka) {
            elListBuka.innerHTML = activeDaysDesc.map(function (d) {
                return '<div style="margin-bottom:3px;"><i class="fa fa-check text-success"></i> <b>' + d.label + '</b>: ' + d.buka + ' - ' + d.tutup + ' (Kuota: ' + d.kuota + ')</div>';
            }).join('');
        }

        if (elListTutup) {
            if (closedDaysLabels.length > 0) {
                elListTutup.innerHTML = closedDaysLabels.map(function (lbl) {
                    return '<span class="label label-default" style="margin-right:4px; margin-bottom:4px; display:inline-block; font-size:10px;">' + lbl + '</span>';
                }).join(' ');
            } else {
                elListTutup.innerHTML = '<span class="text-muted"><i class="fa fa-check"></i> Tidak ada (semua hari dikirim)</span>';
            }
        }

        var chkSetuju = document.getElementById("chkSetujuUbahHfis");
        if (chkSetuju) chkSetuju.checked = false;
        toggleBtnEksekusiUbahHfis();

        $('#modalKonfirmasiUbahHfis').modal('show');
        return;
    }

    // Fallback jika modal tidak tersedia
    var confirmMsg = "KONFIRMASI PENGIRIMAN KE BPJS HFIS:\n\n" +
        "Anda akan memperbarui jadwal dokter:\n" +
        "• " + docName + "\n" +
        "• Poliklinik: " + poliName + "\n" +
        "• Jumlah hari yang dikirim: " + jadwal.length + " hari\n\n" +
        "Catatan: hari yang TIDAK dicentang hanya tidak ikut dikirim dan TIDAK akan menutup jadwal yang sudah ada di BPJS.\n\n" +
        "Apakah Anda yakin ingin menyimpan perubahan ini ke server BPJS HFIS?";

    if (!confirm(confirmMsg)) {
        return;
    }
    eksekusiUbahHfis();
}

function eksekusiUbahHfis() {
    if (window.$) {
        $('#modalKonfirmasiUbahHfis').modal('hide');
    }

    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/updatebridgehfis?t=' + (mlite.token || '');
    var notif = document.getElementById("notif");
    var btn = document.getElementById("btnUbahHfis");

    if (!currentUbahPayload) return;

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Sedang Mengirim ke BPJS HFIS...';
    }

    if (notif) {
        notif.innerHTML = '<div class="alert alert-info"><i class="fa fa-spinner fa-spin"></i> Sedang menyinkronkan jadwal dengan server BPJS HFIS...</div>';
    }

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/json');

    http.onload = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-upload"></i> Kirim & Simpan Jadwal ke BPJS HFIS';
        }

        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success' || res.code == 200) {
                if (notif) {
                    var linkJadwalHfis = (window.mlite && window.mlite.url ? window.mlite.url + '/' + window.mlite.admin + '/jkn_mobile/jadwaldokter?t=' + (window.mlite.token || '') : '#');
                    notif.innerHTML = '<div class="alert alert-success alert-dismissible" style="border-radius:6px; box-shadow:0 2px 6px rgba(34,197,94,0.2);">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-check-circle"></i> Berhasil Disimpan ke BPJS HFIS & SIMRS!</h4>' +
                        '<p>' + (res.message || 'Jadwal dokter berhasil disinkronkan ke server BPJS HFIS dan database SIMRS.') + '</p>' +
                        '<div style="margin-top:10px;">' +
                        '<a href="' + linkJadwalHfis + '" target="_blank" class="btn btn-sm btn-success" style="font-weight:bold; box-shadow:0 1px 3px rgba(0,0,0,0.15);"><i class="fa fa-calendar-check-o"></i> Buka Jadwal Dokter HFIS untuk Verifikasi Kuota & Pasien <i class="fa fa-external-link"></i></a>' +
                        '</div>' +
                        '</div>';
                }
                if (currentUbahPayload) {
                    delete bpjsJadwalCache[currentUbahPayload.kd_dokter + '|' + currentUbahPayload.kd_poli];
                }
                setTimeout(function () {
                    muatJadwalGabungan(false);
                }, 800);
            } else {
                var errDetail = res.message || 'Gagal memperbarui jadwal di server BPJS.';
                if (notif) {
                    notif.innerHTML = '<div class="alert alert-danger alert-dismissible" style="border-radius:4px;">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-exclamation-triangle"></i> Gagal dari BPJS (Kode ' + (res.code || 'Error') + ')</h4>' +
                        '<p>' + errDetail + '</p>' +
                        '</div>';
                }
            }
        } catch (e) {
            if (notif) {
                notif.innerHTML = '<div class="alert alert-warning alert-dismissible">' +
                    '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                    '<h4><i class="fa fa-info-circle"></i> Respon Server:</h4>' +
                    '<p>' + this.responseText + '</p>' +
                    '</div>';
            }
        }

        if (notif && notif.scrollIntoView) {
            notif.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };

    http.onerror = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-upload"></i> Kirim & Simpan Jadwal ke BPJS HFIS';
        }
        if (notif) {
            notif.innerHTML = '<div class="alert alert-danger"><i class="fa fa-plug"></i> Gagal menghubungi server SIMRS. Silakan periksa koneksi jaringan Anda.</div>';
        }
    };

    http.send(JSON.stringify(currentUbahPayload));
}

// -------------------------------------------------------------
// FITUR OPERASIONAL DARURAT: TUTUP PELAYANAN HARI INI
// -------------------------------------------------------------
function toggleBtnEksekusiTutupHariIni() {
    var chk = document.getElementById("chkSetujuTutupHariIni");
    var btn = document.getElementById("btnEksekusiTutupHariIni");
    if (btn) {
        btn.disabled = chk ? !chk.checked : false;
    }
}

function konfirmasiTutupHariIni() {
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';

    if (!kd_dokter) {
        alert("Silakan pilih Dokter DPJP BPJS terlebih dahulu!");
        document.getElementById("kd_dokter").focus();
        return;
    }

    if (!kd_poli) {
        alert("Silakan pilih Poliklinik BPJS terlebih dahulu!");
        document.getElementById("kd_poli").focus();
        return;
    }

    var selDoc = document.getElementById("kd_dokter");
    var docName = selDoc && selDoc.options[selDoc.selectedIndex] ? selDoc.options[selDoc.selectedIndex].text : kd_dokter;
    var selPoli = document.getElementById("kd_poli");
    var poliName = selPoli && selPoli.options[selPoli.selectedIndex] ? selPoli.options[selPoli.selectedIndex].text : kd_poli;

    var daysIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    var now = new Date();
    var hariNama = daysIndo[now.getDay()];
    var tglFormatted = ('0' + now.getDate()).slice(-2) + '-' + ('0' + (now.getMonth() + 1)).slice(-2) + '-' + now.getFullYear();

    var elDoc = document.getElementById("modalTutupDocName");
    var elPoli = document.getElementById("modalTutupPoliName");
    var elTgl = document.getElementById("modalTutupTanggal");

    if (elDoc) elDoc.innerText = docName;
    if (elPoli) elPoli.innerText = poliName;
    if (elTgl) elTgl.innerText = hariNama + ', ' + tglFormatted + ' (Hari Ini)';

    var chk = document.getElementById("chkSetujuTutupHariIni");
    if (chk) chk.checked = false;
    toggleBtnEksekusiTutupHariIni();

    var containerPasien = document.getElementById("modalTutupPasienContainer");
    if (containerPasien) {
        containerPasien.innerHTML = '<div class="text-center text-muted" style="padding:15px; background:#f8fafc; border-radius:6px; border:1px dashed #cbd5e1;">' +
            '<i class="fa fa-spinner fa-spin text-primary"></i> Sedang memeriksa pendaftaran pasien hari ini di server BPJS...</div>';
    }

    if (window.$) {
        $('#modalTutupHariIni').modal('show');
    }

    // Ajax check pasien hari ini di server BPJS
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/cekpasienhariini?t=' + (mlite.token || '');

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

    http.onload = function () {
        if (!containerPasien) return;

        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success') {
                var list = res.data || [];
                if (list.length > 0) {
                    var html = '<div class="alert alert-warning" style="margin-bottom:10px; font-size:12px; padding:10px 14px; border-radius:6px;">' +
                        '<i class="fa fa-warning"></i> <b>DITEMUKAN ' + list.length + ' PASIEN TERDAFTAR HARI INI VIA MOBILE JKN:</b><br>' +
                        '<small>Sesuai regulasi resmi BPJS Kesehatan, antrean pasien ini HARUS dibatalkan resmi melalui sistem BPJS Antrean (<code>antrean/batal</code>) agar nomor rujukan/kontrol pasien <b>TIDAK HANGUS</b>.</small>' +
                        '</div>';

                    html += '<div style="max-height:140px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:6px; margin-bottom:10px;">' +
                        '<table class="table table-bordered table-condensed table-striped" style="margin-bottom:0; font-size:11px;">' +
                        '<thead><tr style="background:#f8fafc;"><th>No. Antrean</th><th>Nama Pasien</th><th>No. RM / Kartu</th><th>Jam Pelayanan</th></tr></thead><tbody>';

                    for (var p = 0; p < list.length; p++) {
                        var it = list[p];
                        html += '<tr>' +
                            '<td><b>' + it.noantrean + '</b><br><small class="text-muted">' + it.kodebooking + '</small></td>' +
                            '<td><b>' + it.namapasien + '</b></td>' +
                            '<td>' + (it.norm || '-') + ' / ' + (it.noka || '-') + '</td>' +
                            '<td>' + (it.jampraktek || '-') + '</td>' +
                            '</tr>';
                    }
                    html += '</tbody></table></div>';

                    html += '<div style="background:#eff6ff; border:1px solid #bfdbfe; padding:8px 12px; border-radius:6px; font-size:12px; color:#1e40af;">' +
                        '<label style="cursor:pointer; margin-bottom:0; display:flex; align-items:center;">' +
                        '<input type="checkbox" id="chkBatalAntreanBpjs" checked style="width:16px; height:16px; margin-right:8px;">' +
                        '<span><b>Batalkan otomatis ' + list.length + ' antrean pasien di atas ke server BPJS Antrean</b> (Direkomendasikan)</span>' +
                        '</label></div>';

                    containerPasien.innerHTML = html;
                } else {
                    containerPasien.innerHTML = '<div class="alert alert-success" style="margin-bottom:0; font-size:12px; padding:10px 14px; border-radius:6px;">' +
                        '<i class="fa fa-check-circle"></i> <b>Tidak ada antrean pasien terdaftar untuk dokter ini hari ini via Mobile JKN.</b> Penutupan jadwal aman dilakukan tanpa pembatalan pasien.' +
                        '</div>';
                }
            } else {
                containerPasien.innerHTML = '<div class="alert alert-warning" style="margin-bottom:0; font-size:12px;">' +
                    '<i class="fa fa-info-circle"></i> Catatan BPJS: ' + (res.message || 'Tidak ada data antrean.') +
                    '</div>';
            }
        } catch (e) {
            containerPasien.innerHTML = '<div class="alert alert-warning" style="margin-bottom:0; font-size:12px;">' +
                '<i class="fa fa-info-circle"></i> Tidak dapat memeriksa antrean otomatis. Anda tetap dapat melanjutkan penutupan jadwal.' +
                '</div>';
        }
    };

    http.onerror = function () {
        if (containerPasien) {
            containerPasien.innerHTML = '<div class="alert alert-warning" style="margin-bottom:0; font-size:12px;">' +
                '<i class="fa fa-info-circle"></i> Gagal memeriksa pendaftaran pasien ke BPJS. Anda tetap dapat melanjutkan penutupan jadwal.' +
                '</div>';
        }
    };

    http.send('kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli));
}

function eksekusiTutupHariIni() {
    if (window.$) {
        $('#modalTutupHariIni').modal('hide');
    }

    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var chkBatal = document.getElementById("chkBatalAntreanBpjs");
    var batal_antrean = (chkBatal && !chkBatal.checked) ? 0 : 1;
    var elAlasan = document.getElementById("alasanTutupHariIni");
    var alasan_batal = elAlasan ? elAlasan.value : 'Dokter berhalangan hadir mendadak / sakit';

    var btn = document.getElementById("btnTutupHariIni");
    var notif = document.getElementById("notif");

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Menutup Pelayanan...';
    }

    if (notif) {
        notif.innerHTML = '<div class="alert alert-info"><i class="fa fa-spinner fa-spin"></i> Sedang menutup jadwal pelayanan hari ini di BPJS HFIS dan memproses antrean...</div>';
    }

    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/tutuphariini?t=' + (mlite.token || '');

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

    http.onload = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-ban"></i> ⛔ Tutup Pelayanan Hari Ini (Dokter Berhalangan / Sakit)';
        }

        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success') {
                if (notif) {
                    notif.innerHTML = '<div class="alert alert-success alert-dismissible" style="border-radius:4px;">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-check-circle"></i> Pelayanan Berhasil Ditutup!</h4>' +
                        '<p>' + res.message + '</p>' +
                        '</div>';
                }
                delete bpjsJadwalCache[kd_dokter + '|' + kd_poli];
                setTimeout(function () {
                    muatJadwalGabungan(false);
                }, 1000);
            } else {
                if (notif) {
                    notif.innerHTML = '<div class="alert alert-danger alert-dismissible" style="border-radius:4px;">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-exclamation-triangle"></i> Gagal Menutup Pelayanan</h4>' +
                        '<p>' + (res.message || 'Terjadi kesalahan saat memproses penutupan di server BPJS.') + '</p>' +
                        '</div>';
                }
            }
        } catch (e) {
            alert("Respon Server: " + this.responseText);
        }

        if (notif && notif.scrollIntoView) {
            notif.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };

    http.onerror = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-ban"></i> ⛔ Tutup Pelayanan Hari Ini (Dokter Berhalangan / Sakit)';
        }
        alert("Gagal menghubungi server SIMRS. Silakan periksa koneksi.");
    };

    var params = 'kd_dokter=' + encodeURIComponent(kd_dokter) +
        '&kd_poli=' + encodeURIComponent(kd_poli) +
        '&batal_antrean=' + encodeURIComponent(batal_antrean) +
        '&alasan_batal=' + encodeURIComponent(alasan_batal);

    http.send(params);
}

// -------------------------------------------------------------
// FITUR OPERASIONAL: PULIHKAN JADWAL NORMAL SIMRS KE BPJS HFIS
// -------------------------------------------------------------
function toggleBtnEksekusiPulihkan() {
    var chk = document.getElementById("chkSetujuPulihkan");
    var btn = document.getElementById("btnEksekusiPulihkan");
    if (btn) {
        btn.disabled = chk ? !chk.checked : false;
    }
}

function konfirmasiPulihkanJadwal() {
    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';

    if (!kd_dokter) {
        alert("Silakan pilih Dokter DPJP BPJS terlebih dahulu!");
        document.getElementById("kd_dokter").focus();
        return;
    }

    if (!kd_poli) {
        alert("Silakan pilih Poliklinik BPJS terlebih dahulu!");
        document.getElementById("kd_poli").focus();
        return;
    }

    var selDoc = document.getElementById("kd_dokter");
    var docName = selDoc && selDoc.options[selDoc.selectedIndex] ? selDoc.options[selDoc.selectedIndex].text : kd_dokter;
    var selPoli = document.getElementById("kd_poli");
    var poliName = selPoli && selPoli.options[selPoli.selectedIndex] ? selPoli.options[selPoli.selectedIndex].text : kd_poli;

    var elDoc = document.getElementById("modalPulihkanDocName");
    var elPoli = document.getElementById("modalPulihkanPoliName");
    var elDetail = document.getElementById("modalPulihkanDetailJadwal");

    if (elDoc) elDoc.innerText = docName;
    if (elPoli) elPoli.innerText = poliName;

    if (elDetail) {
        elDetail.innerHTML = '<i class="fa fa-check-circle"></i> Sistem akan membaca seluruh jadwal praktek dokter ini yang tersimpan di database SIMRS lokal dan menyinkronkannya kembali ke server BPJS HFIS.';
    }

    var chk = document.getElementById("chkSetujuPulihkan");
    if (chk) chk.checked = false;
    toggleBtnEksekusiPulihkan();

    if (window.$) {
        $('#modalPulihkanJadwal').modal('show');
    }
}

function eksekusiPulihkanJadwal() {
    if (window.$) {
        $('#modalPulihkanJadwal').modal('hide');
    }

    var kd_dokter = document.getElementById("kd_dokter") ? document.getElementById("kd_dokter").value : '';
    var kd_poli = document.getElementById("kd_poli") ? document.getElementById("kd_poli").value : '';
    var btn = document.getElementById("btnPulihkanJadwal");
    var notif = document.getElementById("notif");

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memulihkan...';
    }

    if (notif) {
        notif.innerHTML = '<div class="alert alert-info"><i class="fa fa-spinner fa-spin"></i> Sedang memulihkan master jadwal dokter ke server BPJS HFIS...</div>';
    }

    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/bridging_hfis/pulihkanjadwal?t=' + (mlite.token || '');

    var http = new XMLHttpRequest();
    http.open('POST', url, true);
    http.setRequestHeader('Content-type', 'application/x-www-form-urlencoded');

    http.onload = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-refresh"></i> 🔄 Pulihkan Jadwal Normal SIMRS';
        }

        try {
            var res = JSON.parse(this.responseText);
            if (res.status === 'success') {
                if (notif) {
                    notif.innerHTML = '<div class="alert alert-success alert-dismissible" style="border-radius:4px;">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-check-circle"></i> Jadwal Berhasil Dipulihkan!</h4>' +
                        '<p>' + res.message + '</p>' +
                        '</div>';
                }
                delete bpjsJadwalCache[kd_dokter + '|' + kd_poli];
                setTimeout(function () {
                    muatJadwalGabungan(false);
                }, 800);
            } else {
                if (notif) {
                    notif.innerHTML = '<div class="alert alert-danger alert-dismissible" style="border-radius:4px;">' +
                        '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
                        '<h4><i class="fa fa-exclamation-triangle"></i> Gagal Memulihkan Jadwal</h4>' +
                        '<p>' + (res.message || 'Terjadi kesalahan saat memulihkan jadwal.') + '</p>' +
                        '</div>';
                }
            }
        } catch (e) {
            alert("Respon Server: " + this.responseText);
        }

        if (notif && notif.scrollIntoView) {
            notif.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };

    http.onerror = function () {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa fa-refresh"></i> 🔄 Pulihkan Jadwal Normal SIMRS';
        }
        alert("Gagal menghubungi server SIMRS. Silakan periksa koneksi.");
    };

    http.send('kd_dokter=' + encodeURIComponent(kd_dokter) + '&kd_poli=' + encodeURIComponent(kd_poli));
}

// Inisialisasi tampilan kartu & sinkronisasi Kalypto saat dokumen siap
function initCardVisuals() {
    for (var i = 0; i < daysConfig.length; i++) {
        var cfg = daysConfig[i];
        var el = document.getElementById(cfg.chk);
        var isChecked = el ? el.checked : false;
        syncKalyptoToggle(el, isChecked);
        updateCardVisual(cfg.chk, isChecked);
    }
}

if (typeof $ !== 'undefined') {
    $(document).ready(function () {
        initPilihanAutoSync();
        initCardVisuals();
        setTimeout(initCardVisuals, 150);
    });
} else {
    document.addEventListener("DOMContentLoaded", function () {
        initPilihanAutoSync();
        initCardVisuals();
        setTimeout(initCardVisuals, 150);
    });
}
