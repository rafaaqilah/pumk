/*
 * SI TJSL — bantuan isian form (tanpa perlu npm run build).
 *  1. Isian uang  : input[data-uang]  -> titik ribuan otomatis saat mengetik + tulisan terbilang.
 *  2. Pilihan cari: select[data-cari] -> kotak pilihan yang bisa diketik untuk mencari.
 *  3. Batas tanggal: input[type=date][data-min-dari="#id"] -> tanggal minimum mengikuti field lain
 *     (dari <option data-tanggal> pada select, atau dari nilai input tanggal).
 *  4. Isi otomatis : select[data-isi-otomatis] -> <option data-isi='{"nama_field":"nilai"}'>.
 *  5. Format tanggal : input[type=date] tampil dan diketik sebagai dd/mm/yyyy di semua browser.
 *  6. Isian terkunci  : [data-kunci-oleh="#id"] -> isian di dalamnya hanya bisa dibaca selama pilihan itu terisi.
 * Nilai yang dikirim ke server tidak berubah: angka bertitik sudah dibaca oleh Fungsi::sen().
 */
(function () {
    'use strict';

    /* ---------------------------------------------------------------- gaya */
    const gaya = document.createElement('style');
    gaya.textContent = `
        .uang-bungkus { position: relative; }
        .uang-rp { position: absolute; left: 0; top: 0; bottom: 0; display: flex; align-items: center; padding-left: 14px;
                   font-size: 14px; font-weight: 600; color: #64748B; pointer-events: none; }
        input[data-uang] { padding-left: 42px !important; text-align: right; font-variant-numeric: tabular-nums; }
        .pk-uang input[data-uang] { text-align: left; }
        .terbilang-uang { margin-top: 5px; font-size: 12px; font-style: italic; color: #64748B; line-height: 1.4; }
        .terbilang-uang:empty { display: none; }

        .pc-bungkus { position: relative; }
        .pc-bungkus > select { position: absolute !important; width: 1px !important; height: 1px !important; opacity: 0 !important;
                               pointer-events: none !important; left: 0; bottom: 0; }
        .pc-tombol { display: flex; width: 100%; min-height: 44px; align-items: center; gap: 8px; border-radius: 12px; border: 0;
                     background: var(--color-isian, #fff); padding: 0 12px 0 14px; text-align: left; font-size: 14px; color: #1E293B;
                     box-shadow: inset 0 0 0 1px #CBD5E1, 0 1px 2px rgba(15,23,42,.05); cursor: pointer; }
        .pc-tombol:focus-visible, .pc-buka .pc-tombol { outline: none; box-shadow: inset 0 0 0 2px #1B3488; }
        .pc-bungkus[aria-invalid='true'] .pc-tombol, select[aria-invalid='true'] + .pc-tombol { box-shadow: inset 0 0 0 1px #E11D48; }
        .pc-teks { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pc-teks.pc-kosong { color: #94A3B8; }
        .pc-panah { flex-shrink: 0; color: #64748B; transition: transform .15s; }
        .pc-buka .pc-panah { transform: rotate(180deg); }
        .pc-panel { position: absolute; z-index: 60; left: 0; right: 0; top: calc(100% + 6px); overflow: hidden; border-radius: 14px; background: #fff;
                    box-shadow: 0 0 0 1px #E2E8F0, 0 18px 40px -12px rgba(15,23,42,.28); }
        .pc-cari-bungkus { position: relative; border-bottom: 1px solid #EEF2F7; padding: 8px; }
        .pc-cari-bungkus svg { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); color: #94A3B8; }
        .pc-cari { display: block; width: 100%; min-height: 40px; border-radius: 10px; border: 0; background: #F1F5F9; padding: 0 12px 0 36px;
                   font-size: 14px; color: #1E293B; outline: none; }
        .pc-cari:focus { box-shadow: inset 0 0 0 2px #1B3488; background: #fff; }
        .pc-daftar { max-height: 264px; overflow-y: auto; padding: 6px; margin: 0; list-style: none; }
        .pc-opsi { display: flex; align-items: center; gap: 8px; border-radius: 10px; padding: 9px 10px; font-size: 13.5px; color: #1E293B; cursor: pointer; }
        .pc-opsi.pc-aktif { background: #EEF4FF; }
        .pc-opsi.pc-dipilih { font-weight: 700; color: #1B2A6B; }
        .pc-opsi.pc-dipilih::after { content: '✓'; margin-left: auto; color: #1B3488; font-weight: 800; }
        .pc-opsi mark { background: #FEF08A; color: inherit; border-radius: 3px; padding: 0 1px; }
        .pc-grup { padding: 8px 10px 4px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #94A3B8; }
        .pc-hampa { padding: 16px 12px; text-align: center; font-size: 13px; color: #64748B; }
        .pc-info { border-top: 1px solid #EEF2F7; padding: 7px 12px; font-size: 11.5px; color: #94A3B8; }
        input[type=date]::-webkit-calendar-picker-indicator { cursor: pointer; }

        .tgl-bungkus { position: relative; }
        .tgl-bungkus > .tgl-teks { padding-right: 42px !important; font-variant-numeric: tabular-nums; }
        .tgl-bungkus > .tgl-ikon { position: absolute; right: 13px; top: 50%; transform: translateY(-50%); color: #1B2A6B; pointer-events: none; }
        .tgl-bungkus > input.tgl-asli[type=date] { position: absolute !important; right: 0; top: 0; bottom: 0; left: auto; width: 42px !important; min-width: 0 !important;
            height: 100% !important; min-height: 0 !important; margin: 0; padding: 0 !important; opacity: 0 !important; cursor: pointer; }
        .tgl-bungkus > input.tgl-asli::-webkit-calendar-picker-indicator { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; padding: 0; }
    `;
    document.head.appendChild(gaya);

    const picu = (el, ...jenis) => jenis.forEach((j) => el.dispatchEvent(new Event(j, { bubbles: true })));

    /* ============================================================ 1. UANG */
    const SATUAN = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    function terbilang(n) {
        n = Math.floor(Math.abs(n));
        if (n < 12) return SATUAN[n];
        if (n < 20) return terbilang(n - 10) + ' belas';
        if (n < 100) return terbilang(Math.floor(n / 10)) + ' puluh' + (n % 10 ? ' ' + terbilang(n % 10) : '');
        if (n < 200) return 'seratus' + (n - 100 ? ' ' + terbilang(n - 100) : '');
        if (n < 1000) return terbilang(Math.floor(n / 100)) + ' ratus' + (n % 100 ? ' ' + terbilang(n % 100) : '');
        if (n < 2000) return 'seribu' + (n - 1000 ? ' ' + terbilang(n - 1000) : '');
        const tingkat = [[1e12, 'triliun'], [1e9, 'miliar'], [1e6, 'juta'], [1e3, 'ribu']];
        for (const [b, nama] of tingkat) {
            if (n >= b) return terbilang(Math.floor(n / b)) + ' ' + nama + (n % b ? ' ' + terbilang(n % b) : '');
        }
        return '';
    }
    window.terbilang = terbilang;

    // "1500000" / "1.500.000" / "1500000,5" -> {bulat:"1500000", desimal:",5"|""}
    function pecah(teks) {
        let s = String(teks ?? '').replace(/[^0-9,.]/g, '');
        // nilai dari database seperti "1500000.00"
        if (/^\d+\.\d{1,2}$/.test(s) && !s.includes(',')) s = s.replace('.', ',');
        const i = s.indexOf(',');
        let bulat = (i >= 0 ? s.slice(0, i) : s).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
        let desimal = i >= 0 ? ',' + s.slice(i + 1).replace(/\D/g, '').slice(0, 2) : '';
        if (desimal === ',00' || desimal === ',0') desimal = '';
        return { bulat, desimal };
    }
    const titik = (bulat) => bulat.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    function formatUang(el, jagaKursor) {
        const lama = el.value;
        const kursor = el.selectionStart ?? lama.length;
        const digitSebelum = lama.slice(0, kursor).replace(/[^0-9,]/g, '').length;
        const { bulat, desimal } = pecah(lama);
        const baru = bulat === '' && desimal === '' ? '' : titik(bulat || '0') + desimal;
        if (baru !== lama) {
            el.value = baru;
            if (jagaKursor && document.activeElement === el) {
                let hitung = 0, pos = 0;
                while (pos < baru.length && hitung < digitSebelum) { if (/[0-9,]/.test(baru[pos])) hitung++; pos++; }
                el.setSelectionRange(pos, pos);
            }
        }
        const tb = el._terbilang;
        if (tb) {
            const angka = Number(bulat || 0);
            tb.textContent = angka > 0 ? (terbilang(angka) + ' rupiah').replace(/^./, (h) => h.toUpperCase()) : '';
        }
    }

    function siapkanUang(el) {
        if (el._uangSiap) return;
        el._uangSiap = true;
        el.setAttribute('inputmode', 'numeric');
        el.setAttribute('autocomplete', 'off');
        let bungkus = el.parentElement;
        const sudahAdaRp = bungkus.querySelector(':scope > span') && bungkus.classList.contains('relative');
        if (!bungkus.classList.contains('uang-bungkus') && !sudahAdaRp) {
            bungkus = document.createElement('div');
            bungkus.className = 'uang-bungkus relative';
            el.parentNode.insertBefore(bungkus, el);
            bungkus.appendChild(el);
        }
        if (!sudahAdaRp && !bungkus.querySelector('.uang-rp')) {
            const rp = document.createElement('span');
            rp.className = 'uang-rp';
            rp.textContent = 'Rp';
            bungkus.insertBefore(rp, el);
        }
        if (el.dataset.terbilang !== 'tidak') {
            const tb = document.createElement('p');
            tb.className = 'terbilang-uang';
            tb.setAttribute('aria-live', 'polite');
            bungkus.insertAdjacentElement('afterend', tb);
            el._terbilang = tb;
        }
        formatUang(el, false);
    }

    // Fase capture: nilai sudah bertitik sebelum Alpine (x-model) membacanya.
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (el instanceof HTMLInputElement && el.matches('[data-uang]')) { siapkanUang(el); formatUang(el, true); }
    }, true);
    // Cegah huruf masuk ke isian uang.
    document.addEventListener('keydown', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement) || !el.matches('[data-uang]')) return;
        if (e.ctrlKey || e.metaKey || e.altKey || e.key.length > 1) return;
        if (!/[0-9,]/.test(e.key)) e.preventDefault();
    }, true);

    /* ====================================================== 2. PILIH CARI */
    const normal = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const IKON_PANAH = '<svg class="pc-panah" width="18" height="18" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>';
    const IKON_CARI = '<svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>';
    let pcTerbuka = null;

    function soroti(teks, kata) {
        let hasil = aman(teks);
        kata.forEach((k) => {
            if (!k) return;
            const re = new RegExp('(' + k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig');
            hasil = hasil.replace(re, '<mark>$1</mark>');
        });
        return hasil;
    }

    function siapkanCari(sel) {
        if (sel._pcSiap) return;
        sel._pcSiap = true;
        const bungkus = document.createElement('div');
        bungkus.className = 'pc-bungkus relative';
        sel.parentNode.insertBefore(bungkus, sel);
        bungkus.appendChild(sel);
        sel.tabIndex = -1;
        sel.setAttribute('aria-hidden', 'true');

        const tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'pc-tombol';
        tombol.setAttribute('aria-haspopup', 'listbox');
        tombol.setAttribute('aria-expanded', 'false');
        if (sel.id) {
            // label "for" diarahkan ke tombol supaya klik label membuka pilihan
            document.querySelectorAll(`label[for="${CSS.escape(sel.id)}"]`).forEach((l) => l.addEventListener('click', (e) => { e.preventDefault(); tombol.focus(); buka(); }));
        }
        tombol.innerHTML = '<span class="pc-teks"></span>' + IKON_PANAH;
        bungkus.appendChild(tombol);

        const panel = document.createElement('div');
        panel.className = 'pc-panel';
        panel.hidden = true;
        panel.innerHTML = `<div class="pc-cari-bungkus">${IKON_CARI}<input type="text" class="pc-cari" placeholder="${aman(sel.dataset.cari || 'Ketik untuk mencari…')}" autocomplete="off" aria-label="Cari"></div>
                           <ul class="pc-daftar" role="listbox"></ul><div class="pc-info"></div>`;
        bungkus.appendChild(panel);
        const kotak = panel.querySelector('.pc-cari');
        const daftar = panel.querySelector('.pc-daftar');
        const info = panel.querySelector('.pc-info');
        let tampil = [];
        let aktif = -1;

        // Opsi yang disembunyikan (atribut hidden) tidak ikut tampil
        const opsiSemua = () => Array.from(sel.options).filter((o) => !o.hidden).map((o) => ({
            o, nilai: o.value, teks: o.textContent.trim(), grup: o.parentElement?.tagName === 'OPTGROUP' ? o.parentElement.label : '',
            cari: normal(o.textContent + ' ' + (o.dataset.kata || '') + ' ' + (o.parentElement?.label || '')),
        }));

        function segarkanTeks() {
            const o = sel.options[sel.selectedIndex];
            const t = tombol.querySelector('.pc-teks');
            const kosong = !o || o.value === '';
            t.textContent = o ? o.textContent.trim() : (sel.dataset.kosong || '— Pilih —');
            t.classList.toggle('pc-kosong', kosong);
            tombol.disabled = sel.disabled;
            if (sel.getAttribute('aria-invalid') === 'true') bungkus.setAttribute('aria-invalid', 'true'); else bungkus.removeAttribute('aria-invalid');
        }

        function gambar() {
            const kata = normal(kotak.value).split(/\s+/).filter(Boolean);
            const semua = opsiSemua();
            tampil = semua.filter((x) => kata.every((k) => x.cari.includes(k)));
            const adaKosong = tampil.some((x) => x.nilai === '');
            if (kata.length) tampil = tampil.filter((x) => x.nilai !== '');
            let html = '', grupLalu = null;
            tampil.forEach((x, i) => {
                if (x.grup && x.grup !== grupLalu) { html += `<li class="pc-grup" role="presentation">${aman(x.grup)}</li>`; grupLalu = x.grup; }
                const dipilih = x.nilai === sel.value && x.nilai !== '';
                html += `<li class="pc-opsi${dipilih ? ' pc-dipilih' : ''}${i === aktif ? ' pc-aktif' : ''}" role="option" data-i="${i}" aria-selected="${dipilih}">${soroti(x.teks, kata)}</li>`;
            });
            const jumlahIsi = semua.filter((x) => x.nilai !== '').length;
            if (!tampil.length || (tampil.length === 1 && tampil[0].nilai === '' && !jumlahIsi)) {
                html = `<li class="pc-hampa">${jumlahIsi ? 'Tidak ada yang cocok dengan “' + aman(kotak.value) + '”.' : aman(sel.dataset.hampa || 'Belum ada data untuk dipilih.')}</li>`;
                tampil = [];
            }
            daftar.innerHTML = html;
            info.textContent = jumlahIsi ? `${tampil.filter((x) => x.nilai !== '').length} dari ${jumlahIsi} pilihan · ↑↓ lalu Enter` : '';
            void adaKosong;
        }

        function geserAktif(i) {
            if (!tampil.length) return;
            aktif = (i + tampil.length) % tampil.length;
            daftar.querySelectorAll('.pc-opsi').forEach((li) => li.classList.toggle('pc-aktif', Number(li.dataset.i) === aktif));
            daftar.querySelector('.pc-aktif')?.scrollIntoView({ block: 'nearest' });
        }

        function pilih(i) {
            const x = tampil[i];
            if (!x) return;
            if (sel.value !== x.nilai) {
                sel.value = x.nilai;
                picu(sel, 'input', 'change');
            }
            tutup();
            tombol.focus();
        }

        function buka() {
            if (sel.disabled) return;
            if (pcTerbuka && pcTerbuka !== tutup) pcTerbuka();
            pcTerbuka = tutup;
            bungkus.classList.add('pc-buka');
            tombol.setAttribute('aria-expanded', 'true');
            panel.hidden = false;
            kotak.value = '';
            aktif = -1;
            gambar();
            daftar.scrollTop = 0;
            const iDipilih = tampil.findIndex((x) => x.nilai === sel.value && x.nilai !== '');
            if (iDipilih >= 0) geserAktif(iDipilih);
            setTimeout(() => kotak.focus(), 0);
        }
        function tutup() {
            bungkus.classList.remove('pc-buka');
            tombol.setAttribute('aria-expanded', 'false');
            panel.hidden = true;
            if (pcTerbuka === tutup) pcTerbuka = null;
        }

        tombol.addEventListener('click', () => (panel.hidden ? buka() : tutup()));
        tombol.addEventListener('keydown', (e) => {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); buka(); }
            else if (e.key.length === 1 && /\S/.test(e.key)) { buka(); kotak.value = e.key; aktif = 0; gambar(); geserAktif(0); }
        });
        kotak.addEventListener('input', () => { aktif = 0; gambar(); geserAktif(0); });
        kotak.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') { e.preventDefault(); geserAktif(aktif + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); geserAktif(aktif - 1); }
            else if (e.key === 'Enter') { e.preventDefault(); pilih(aktif < 0 ? 0 : aktif); }
            else if (e.key === 'Escape') { e.preventDefault(); tutup(); tombol.focus(); }
            else if (e.key === 'Tab') tutup();
        });
        daftar.addEventListener('mousedown', (e) => e.preventDefault());
        daftar.addEventListener('click', (e) => { const li = e.target.closest('.pc-opsi'); if (li) pilih(Number(li.dataset.i)); });
        daftar.addEventListener('mousemove', (e) => { const li = e.target.closest('.pc-opsi'); if (li && Number(li.dataset.i) !== aktif) geserAktif(Number(li.dataset.i)); });
        document.addEventListener('mousedown', (e) => { if (!panel.hidden && !bungkus.contains(e.target)) tutup(); });

        // Nilai/opsi bisa berubah dari luar (Alpine, isi otomatis, validasi)
        sel.addEventListener('change', segarkanTeks);
        new MutationObserver(segarkanTeks).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'aria-invalid'] });
        sel.addEventListener('invalid', () => setTimeout(segarkanTeks, 0));
        setInterval(() => { if (panel.hidden) segarkanTeks(); }, 700); // jaga sinkron bila x-model mengubah nilai tanpa event
        segarkanTeks();
    }

    /* ==================================================== 3. BATAS TANGGAL */
    function tanggalDari(sumber) {
        if (!sumber) return '';
        if (sumber.tagName === 'SELECT') return sumber.options[sumber.selectedIndex]?.dataset.tanggal || '';
        return sumber.value || '';
    }
    function aturBatas(el) {
        const sumber = document.querySelector(el.dataset.minDari);
        const min = tanggalDari(sumber);
        const minTetap = el.dataset.minTetap || '';
        const batas = [min, minTetap].filter(Boolean).sort().pop() || '';
        if (batas) el.min = batas; else el.removeAttribute('min');
        if (batas && el.value && el.value < batas) el.value = batas;
    }
    function siapkanBatas(el) {
        if (el._batasSiap) return;
        el._batasSiap = true;
        const sumber = document.querySelector(el.dataset.minDari);
        if (sumber) sumber.addEventListener('change', () => aturBatas(el));
        aturBatas(el);
    }

    /* ===================================================== 4. ISI OTOMATIS */
    function siapkanIsiOtomatis(sel) {
        if (sel._isiSiap) return;
        sel._isiSiap = true;
        sel.addEventListener('change', () => {
            const o = sel.options[sel.selectedIndex];
            if (!o?.dataset.isi) return;
            let isi;
            try { isi = JSON.parse(o.dataset.isi); } catch { return; }
            const form = sel.form;
            const atur = (nama, nilai) => {
                const el = form?.elements[nama];
                if (!el || nilai === null || nilai === undefined) return;
                el.value = nilai;
                if (el.matches?.('[data-uang]')) formatUang(el, false);
                picu(el, 'input', 'change');
            };
            // Provinsi dulu, lalu kabupaten setelah daftar kabupaten tergambar
            const { provinsi, kabupaten, ...lain } = isi;
            Object.entries(lain).forEach(([k, v]) => atur(k, v));
            if (provinsi !== undefined) {
                atur('provinsi', provinsi);
                setTimeout(() => atur('kabupaten', kabupaten), 60);
            }
            const catatan = document.querySelector(sel.dataset.isiOtomatis);
            if (catatan) { catatan.hidden = false; }
        });
    }

    /* ================================================== 5. FORMAT TANGGAL */
    // Kotak tanggal bawaan browser mengikuti bahasa browser (mm/dd/yyyy). Yang terlihat diganti kotak teks dd/mm/yyyy;
    // isian aslinya tetap ada di bawah ikon kalender, jadi nama, nilai (yyyy-mm-dd), batas min/max, dan validasinya sama.
    const nilaiAsli = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    const keTampil = (iso) => /^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso.split('-').reverse().join('/') : '';
    const pesanTampil = (teks) => teks.replace(/(\d{4})-(\d{2})-(\d{2})/g, '$3/$2/$1');
    function keIso(teks) {
        const m = teks.trim().match(/^(\d{1,2})[\/.\- ](\d{1,2})[\/.\- ](\d{4})$/);
        if (!m) return '';
        const [h, b, t] = [+m[1], +m[2], +m[3]];
        const d = new Date(Date.UTC(t, b - 1, h));
        if (t < 1900 || d.getUTCMonth() !== b - 1 || d.getUTCDate() !== h) return '';
        return d.toISOString().slice(0, 10);
    }
    function siapkanTanggal(asli) {
        if (asli._tglSiap) return;
        asli._tglSiap = true;

        const bungkus = document.createElement('div');
        bungkus.className = 'tgl-bungkus relative';
        const teks = document.createElement('input');
        teks.type = 'text';
        teks.className = asli.className + ' tgl-teks';
        teks.placeholder = asli.dataset.kosong || 'dd/mm/yyyy';
        teks.maxLength = 10;
        teks.inputMode = 'numeric';
        teks.autocomplete = 'off';
        asli.before(bungkus);
        bungkus.append(teks, asli);
        bungkus.insertAdjacentHTML('beforeend', '<svg class="tgl-ikon" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>');
        asli.classList.add('tgl-asli');
        asli.tabIndex = -1;

        const baca = () => nilaiAsli.get.call(asli);
        const segarkan = () => { teks.value = keTampil(baca()); asli.setCustomValidity(''); };
        // Nilai yang diubah lewat script (Alpine, isi otomatis, batas tanggal) langsung ikut tampil
        Object.defineProperty(asli, 'value', { configurable: true, get: baca, set(v) { nilaiAsli.set.call(asli, v ?? ''); segarkan(); } });

        let mengetik = false;
        const kirim = (iso) => {
            const berubah = baca() !== iso;
            nilaiAsli.set.call(asli, iso);
            asli.setCustomValidity(teks.value.trim() && !iso ? 'Tanggal harus lengkap dengan format dd/mm/yyyy.' : '');
            if (berubah) { mengetik = true; picu(asli, 'input', 'change'); mengetik = false; }
        };
        teks.addEventListener('input', (e) => {
            e.stopPropagation();
            let v = teks.value;
            if (/^\d{4}-\d{2}-\d{2}$/.test(v)) v = keTampil(v); // tempel dari sistem lain
            else if (!(e.inputType || '').startsWith('delete') && teks.selectionStart === v.length) {
                v = v.replace(/[.\- ]/g, '/').replace(/^(\d)\//, (_, h) => `0${h}/`).replace(/^(\d{2})\/(\d)\//, (_, h, b) => `${h}/0${b}/`);
                const a = v.replace(/\D/g, '').slice(0, 8);
                v = a.slice(0, 2) + (a.length >= 2 ? '/' : '') + a.slice(2, 4) + (a.length >= 4 ? '/' : '') + a.slice(4);
            }
            if (v !== teks.value) teks.value = v;
            kirim(keIso(v));
        });
        teks.addEventListener('change', (e) => {
            e.stopPropagation();
            // Tahun dua angka dilengkapi: 27 menjadi 2027, 98 menjadi 1998
            const m = teks.value.trim().match(/^(\d{1,2})\/(\d{1,2})\/(\d{2})$/);
            if (m) {
                const abad = +m[3] > (new Date().getFullYear() % 100) + 10 ? 1900 : 2000;
                teks.value = `${m[1].padStart(2, '0')}/${m[2].padStart(2, '0')}/${abad + +m[3]}`;
            }
            kirim(keIso(teks.value));
            if (teks.value.trim() && !baca()) asli.checkValidity();
        });
        asli.addEventListener('input', () => { if (!mengetik) segarkan(); });
        asli.addEventListener('change', () => { if (!mengetik) segarkan(); });
        asli.form?.addEventListener('reset', () => setTimeout(segarkan, 0));

        // Klik label atau pesan galat mengarah ke kotak teks; klik ikon membuka kalender
        let lewatPenunjuk = false;
        asli.addEventListener('pointerdown', () => { lewatPenunjuk = true; setTimeout(() => { lewatPenunjuk = false; }, 400); });
        asli.addEventListener('focus', () => { if (!lewatPenunjuk) teks.focus({ preventScroll: true }); });
        asli.addEventListener('invalid', () => setTimeout(() => {
            bungkus.parentElement?.querySelectorAll(':scope > .pesan-galat').forEach((p) => { p.textContent = pesanTampil(p.textContent); });
        }, 0));

        const samakan = () => {
            teks.readOnly = asli.readOnly; teks.disabled = asli.disabled;
            if (asli.getAttribute('aria-invalid') === 'true') teks.setAttribute('aria-invalid', 'true'); else teks.removeAttribute('aria-invalid');
            teks.setAttribute('aria-label', (asli.labels?.[0]?.textContent ?? 'Tanggal').replace(/\*/g, '').trim());
        };
        new MutationObserver(samakan).observe(asli, { attributes: true, attributeFilter: ['aria-invalid', 'readonly', 'disabled'] });
        samakan();
        segarkan();
    }

    /* ================================================== 6. ISIAN TERKUNCI */
    // Data dari proses sebelumnya hanya tampil. Server juga mengambil nilainya dari sumbernya, bukan dari isian ini.
    function siapkanKunci(kotak) {
        if (kotak._kunciSiap) return;
        kotak._kunciSiap = true;
        const sumber = document.querySelector(kotak.dataset.kunciOleh);
        if (!sumber) return;
        const atur = () => {
            const kunci = sumber.value !== '';
            kotak.querySelectorAll('input:not([type=hidden]):not(.tgl-teks):not(.pc-cari), textarea').forEach((el) => { el.readOnly = kunci; });
            kotak.querySelectorAll('select').forEach((el) => { el.disabled = kunci; });
        };
        sumber.addEventListener('change', atur);
        atur();
    }

    /* ============================================================== mulai */
    function mulai(akar = document) {
        akar.querySelectorAll('input[type=date]').forEach(siapkanTanggal);
        akar.querySelectorAll('input[data-uang]').forEach(siapkanUang);
        akar.querySelectorAll('select[data-cari]').forEach(siapkanCari);
        akar.querySelectorAll('input[data-min-dari]').forEach(siapkanBatas);
        akar.querySelectorAll('select[data-isi-otomatis]').forEach(siapkanIsiOtomatis);
        akar.querySelectorAll('[data-kunci-oleh]').forEach(siapkanKunci);
    }
    window.isianTjsl = mulai;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => mulai());
    else mulai();
    // Alpine merender sebagian form setelah DOM siap
    setTimeout(() => mulai(), 300);
})();
