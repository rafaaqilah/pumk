{{--
    Login Portal Mitra Binaan (/mitra/login) dan info Lupa Kata Sandi (/mitra/lupa-sandi).
    Kartu dua panel: kiri biru navy, kanan form putih.
    Gaya halaman ditulis di <style> di bawah, jadi tidak perlu build ulang Tailwind.
--}}
@php
    $kontak = config('tjsl.kontak');
    $lupa = ($halaman ?? 'masuk') === 'lupa';
    $galatKontrak = $errors->first('no_kontrak');
    $galatSandi = $errors->first('password');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $lupa ? 'Lupa Kata Sandi' : 'Masuk' }} · Portal Mitra Binaan TJSL PT INTI</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
<<<<<<< HEAD
        .pm-halaman, .pm-halaman input, .pm-halaman button { font-family: 'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }
=======
        .pm-halaman, .pm-halaman input, .pm-halaman button { font-family: 'Plus Jakarta Sans Variable', ui-sans-serif, system-ui, sans-serif; }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-halaman {
            position: relative;
            min-height: 100vh;
            overflow-x: hidden;
            background:
                radial-gradient(circle 420px at 6% 6%, rgba(16, 98, 150, .42) 0%, rgba(16, 98, 150, 0) 100%),
                radial-gradient(circle 620px at 97% 98%, rgba(22, 105, 178, .7) 0%, rgba(22, 105, 178, 0) 100%),
                linear-gradient(135deg, #18245F 0%, #19256A 50%, #1B3278 100%);
            background-attachment: fixed;
<<<<<<< HEAD
            color: #14205A;
=======
            font-family: 'Plus Jakarta Sans Variable', 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
            color: #14215A;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        }
        .pm-tengah {
            position: relative;
            display: flex;
            min-height: 100vh;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 64px 20px;
        }

        /* Kartu login */
        .pm-kartu {
            display: flex;
            width: 100%;
            max-width: 1140px;
            min-height: 660px;
            border-top-left-radius: 28px;
            overflow: hidden;
            border-radius: 30px;
            background: #fff;
            box-shadow: 0 40px 80px -20px rgba(6, 10, 40, .65), 0 14px 34px -12px rgba(6, 10, 40, .45);
        }

        /* Panel kiri */
        .pm-kiri {
            position: relative;
            display: none;
            width: 540px;
            flex-shrink: 0;
            overflow: hidden;
<<<<<<< HEAD
            background:
                radial-gradient(circle 225px at 91% 94%, rgba(19, 135, 200, .85) 0%, rgba(20, 140, 205, 0) 100%),
                linear-gradient(165deg, #1E2A6C 0%, #1D3783 48%, #1A56A3 100%);
            color: #fff;
        }
=======
            background: linear-gradient(160deg, #1B2A6B 0%, #1C3580 45%, #1A4FA3 100%);
            color: #fff;
        }
        .pm-kiri-kisi, .pm-kiri-cahaya { position: absolute; inset: 0; pointer-events: none; }
        .pm-kiri-kisi {
            background-image:
                linear-gradient(rgba(255, 255, 255, .045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, .045) 1px, transparent 1px);
            background-size: 44px 44px;
        }
        .pm-kiri-cahaya { background: radial-gradient(ellipse 60% 45% at 92% 100%, rgba(19, 150, 224, .75) 0%, rgba(19, 150, 224, 0) 70%); }
        .pm-kiri-garis-bawah { display: block; margin-top: auto; height: 1px; width: 100%; background: rgba(255, 255, 255, .22); }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-kiri-isi {
            position: relative;
            display: flex;
            height: 100%;
            flex-direction: column;
<<<<<<< HEAD
            padding: 44px 48px 60px;
=======
            padding: 44px 48px 44px 48px;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        }
        .pm-logo {
            display: inline-flex;
            width: fit-content;
            align-items: center;
            border-radius: 12px;
            background: #fff;
            padding: 11px 16px;
            box-shadow: 0 8px 20px -8px rgba(10, 20, 60, .45);
        }
<<<<<<< HEAD
        .pm-logo img { height: 22px; width: auto; }
        .pm-label { margin-top: auto; padding-top: 28px; font-size: 12px; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: #8FDCF8; }
        .pm-judul-besar { margin-top: 12px; font-size: 36px; font-weight: 800; line-height: 1.185; letter-spacing: -.02em; }
        .pm-program { margin-top: 15px; font-size: 16px; font-weight: 600; }
        .pm-unit { margin-top: 6px; font-size: 14px; font-weight: 500; color: #A9DDF5; }
        .pm-fitur { margin-top: 35px; display: grid; gap: 11px; max-width: 290px; margin-bottom: auto; }
=======
        .pm-logo img { height: 30px; width: auto; }
        .pm-label {
            margin-top: 76px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .22em;
            text-transform: uppercase;
            color: #9FE0FB;
        }
        .pm-judul-besar {
            margin-top: 14px;
            font-size: 38px;
            font-weight: 800;
            line-height: 1.18;
            letter-spacing: -.025em;
        }
        .pm-program { margin-top: 22px; font-size: 17px; font-weight: 600; }
        .pm-unit { margin-top: 10px; font-size: 15px; color: #9FE0FB; }
        .pm-fitur { margin: 34px 0 48px; display: grid; gap: 12px; max-width: 290px; }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-fitur-item {
            display: flex;
            min-height: 55px;
            align-items: center;
<<<<<<< HEAD
            gap: 12px;
            border-radius: 15px;
            border: 1px solid rgba(255, 255, 255, .22);
            background: rgba(255, 255, 255, .13);
            padding: 10px 14px;
            font-size: 13.5px;
            font-weight: 600;
        }
        .pm-fitur-ikon {
            display: flex;
            height: 32px;
            width: 32px;
=======
            gap: 14px;
            border-radius: 14px;
            border: 1px solid rgba(255, 255, 255, .2);
            background: rgba(255, 255, 255, .12);
            padding: 10px 16px 10px 12px;
            font-size: 15px;
            font-weight: 500;
        }
        .pm-fitur-ikon {
            display: flex;
            height: 34px;
            width: 34px;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: #fff;
            color: #1B2A6B;
        }

        /* Panel kanan (form) */
<<<<<<< HEAD
        .pm-kanan { display: flex; flex: 1; min-width: 0; align-items: center; justify-content: center; padding: 48px 28px; }
        .pm-form { width: 100%; max-width: 460px; }
        .pm-logo-hp { display: flex; justify-content: center; margin-bottom: 28px; }
        .pm-logo-hp img { height: 40px; width: auto; }
        .pm-label-hp { margin-bottom: 8px; text-align: center; font-size: 11px; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: #0B7FB5; }
        .pm-judul { font-size: 30px; font-weight: 800; line-height: 1.25; letter-spacing: -.02em; color: #14205A; }
        .pm-sub { margin-top: 6px; font-size: 14px; line-height: 1.6; color: #64748B; }

        .pm-grup { margin-top: 17px; }
        .pm-sub ~ form .pm-grup:first-of-type { margin-top: 30px; }
        .pm-grup label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 700; line-height: 20px; color: #1E293B; }
        .pm-ikon-kiri { position: absolute; left: 18px; top: 50%; height: 18px; width: 18px; transform: translateY(-50%); color: #64748B; pointer-events: none; }
        .relative:focus-within > .pm-ikon-kiri { color: #14205A; }
=======
        .pm-kanan {
            display: flex;
            flex: 1;
            align-items: center;
            justify-content: center;
            padding: 48px 28px;
        }
        .pm-form { width: 100%; max-width: 480px; }
        .pm-logo-hp { display: flex; justify-content: center; margin-bottom: 28px; }
        .pm-logo-hp img { height: 40px; width: auto; }
        .pm-label-hp { margin-bottom: 8px; text-align: center; font-size: 11px; font-weight: 700; letter-spacing: .22em; text-transform: uppercase; color: #0E8CC0; }
        .pm-judul { font-size: 34px; font-weight: 800; line-height: 1.2; letter-spacing: -.025em; color: #14215A; }
        .pm-sub { margin-top: 10px; font-size: 15px; line-height: 1.6; color: #6B7A90; }

        .pm-grup { margin-top: 30px; }
        .pm-grup + .pm-grup { margin-top: 18px; }
        .pm-grup label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; color: #14215A; }
        .pm-ikon-kiri {
            position: absolute;
            left: 16px;
            top: 50%;
            height: 22px;
            width: 22px;
            transform: translateY(-50%);
            color: #64748B;
            pointer-events: none;
        }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-input {
            display: block;
            height: 54px;
            width: 100%;
<<<<<<< HEAD
            border-radius: 15px;
            border: 1px solid #DCE2EA;
=======
            border-radius: 14px;
            border: 1px solid #D5DCE6;
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
            background: #fff !important;
            padding: 0 16px 2px 48px;
            font-size: 15px;
            font-weight: 500;
            color: #14205A;
            outline: none;
            transition: border-color .15s, box-shadow .15s;
        }
<<<<<<< HEAD
        .pm-input::placeholder { color: #8592A6; font-weight: 500; }
        .pm-input:hover { border-color: #A9B5C6; }
        .pm-input:focus { border-color: #1B2A6B; box-shadow: 0 0 0 4px rgba(27, 42, 107, .08); }
=======
        .pm-input::placeholder { color: #94A3B8; font-weight: 500; }
        .pm-input:hover { border-color: #B6C2D3; }
        .pm-input:focus { border: 1.5px solid #1B2A6B; box-shadow: 0 0 0 4px rgba(27, 42, 107, .08); }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-input.pm-sandi { padding-right: 54px; }
        .pm-input.pm-sandi[type='password'] { letter-spacing: .2em; color: #1E293B; }
        .pm-input.pm-sandi::placeholder { letter-spacing: .2em; color: #1E293B; }
        .pm-input[aria-invalid='true'] { border-color: #DC2626; }
        .pm-lihat { position: absolute; right: 7px; top: 50%; display: flex; height: 40px; width: 40px; transform: translateY(-50%); align-items: center; justify-content: center; border-radius: 10px; color: #64748B; }
        .pm-lihat:hover { background: #F1F5F9; color: #1B2A6B; }

<<<<<<< HEAD
        .pm-lupa { margin-top: 11px; line-height: 20px; text-align: right; }
        .pm-tautan { font-size: 13px; font-weight: 700; color: #0B7FB5; }
=======
        .pm-lupa { margin-top: 14px; text-align: right; }
        .pm-tautan { font-size: 14px; font-weight: 700; color: #0E8CC0; }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        .pm-tautan:hover { text-decoration: underline; }

        .pm-tombol {
            margin-top: 24px;
            display: flex;
            height: 54px;
            width: 100%;
            align-items: center;
            justify-content: center;
            gap: 10px;
<<<<<<< HEAD
            border-radius: 15px;
            background: linear-gradient(100deg, #1B2A6B 0%, #1F47A0 58%, #1787CB 100%);
            font-size: 15.5px;
            font-weight: 700;
            color: #fff;
            box-shadow: 0 14px 26px -10px rgba(27, 42, 107, .5);
=======
            border-radius: 14px;
            background: linear-gradient(90deg, #1B2A6B 0%, #1E4596 55%, #158AD0 100%);
            font-size: 16px;
            font-weight: 700;
            letter-spacing: .01em;
            color: #fff;
            box-shadow: 0 18px 30px -16px rgba(27, 42, 107, .75);
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
            transition: filter .15s, transform .15s;
        }
        .pm-tombol:hover { filter: brightness(1.08); }
        .pm-tombol:active { transform: translateY(1px); }
        .pm-tombol:disabled { opacity: .7; cursor: wait; }
        .pm-tombol:focus-visible, .pm-tautan:focus-visible, .pm-bantuan:focus-visible, .pm-lihat:focus-visible { outline: 2px solid #1787CB; outline-offset: 3px; }

<<<<<<< HEAD
        .pm-pemisah { margin: 30px 0 22px; height: 1px; background: #E8EDF3; }
        .pm-bantuan { display: flex; align-items: center; gap: 10px; font-size: 13px; line-height: 1.5; color: #64748B; }
        .pm-bantuan strong { color: #14205A; font-weight: 700; white-space: nowrap; }
        .pm-bantuan:hover strong { text-decoration: underline; }
        .pm-telepon { display: flex; height: 30px; width: 30px; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 9999px; background: #E0F4FD; color: #0B7FB5; }
        .pm-telepon svg { height: 16px; width: 16px; }
=======
        .pm-pemisah { margin: 24px 0 26px; height: 1px; background: #EEF1F6; }
        .pm-bantuan { display: flex; align-items: center; gap: 12px; font-size: 13.5px; line-height: 1.55; color: #6B7A90; }
        .pm-bantuan strong { color: #14215A; font-weight: 700; white-space: nowrap; }
        .pm-bantuan a:hover strong { text-decoration: underline; }
        .pm-telepon {
            display: flex;
            height: 40px;
            width: 40px;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            border-radius: 9999px;
            background: #EAF6FD;
            color: #0E8CC0;
        }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f

        .pm-galat-umum {
            margin-top: 18px;
            border-radius: 12px;
            border: 1px solid #FECACA;
            background: #FEF2F2;
            padding: 12px 14px;
            font-size: 13px;
            color: #B91C1C;
        }

        /* Halaman lupa kata sandi */
        .pm-info { margin-top: 24px; display: grid; gap: 12px; }
        .pm-info-baris { display: flex; gap: 14px; border-radius: 14px; border: 1px solid #E8EDF4; padding: 14px 16px; }
        .pm-info-baris dt { font-size: 12px; font-weight: 600; color: #64748B; }
        .pm-info-baris dd { margin-top: 2px; font-size: 15px; font-weight: 600; color: #14215A; }
        .pm-langkah { margin-top: 20px; display: grid; gap: 8px; padding-left: 20px; list-style: decimal; font-size: 14px; color: #475569; }

        .pm-footer {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 18px;
            z-index: 1;
            text-align: center;
            font-size: 11.85px;
            font-weight: 500;
            color: rgba(255, 255, 255, .6);
        }

        /* Layar lebar: panel kiri tampil */
        @media (min-width: 1024px) {
            .pm-kiri { display: block; width: 47.5%; }
            .pm-logo-hp, .pm-label-hp { display: none; }
<<<<<<< HEAD
            .pm-kanan { justify-content: flex-start; padding: 48px 64px; }
        }
        /* Layar laptop pendek: jarak luar dikurangi supaya tidak perlu digulir */
        @media (min-width: 1024px) and (max-height: 787px) {
            .pm-tengah { padding: 20px 20px 52px; }
            .pm-footer { bottom: 16px; }
=======
            .pm-kanan { padding: 56px 64px; }
>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
        }
        /* Layar HP: kartu menjadi form penuh */
        @media (max-width: 639px) {
            .pm-tengah { padding: 28px 14px 64px; }
            .pm-kartu { min-height: auto; border-radius: 22px; }
            .pm-kanan { padding: 36px 22px; }
            .pm-judul { font-size: 26px; }
        }
    </style>
</head>
<body class="pm-halaman antialiased">
    <main class="pm-tengah">
        <div class="pm-kartu">
            {{-- PANEL KIRI --}}
            <aside class="pm-kiri" aria-hidden="true">
<<<<<<< HEAD
=======
                {{-- Pola kisi halus dan cahaya biru muda di sudut bawah --}}
                <span class="pm-kiri-kisi"></span>
                <span class="pm-kiri-cahaya"></span>

>>>>>>> 01b364c141f8b4e8317ab512e86759dd67db9a8f
                <div class="pm-kiri-isi">
                    <span class="pm-logo"><img src="{{ asset('img/logo-inti.png') }}" alt="PT INTI (Persero)"></span>

                    <p class="pm-label">Portal Mitra Binaan</p>
                    <h2 class="pm-judul-besar">Kelola pinjaman usaha Anda dengan mudah</h2>
                    <p class="pm-program">Program Pendanaan Usaha Mikro dan Kecil</p>
                    <p class="pm-unit">Unit TJSL PT INTI (Persero)</p>

                    <ul class="pm-fitur">
                        <li class="pm-fitur-item">
                            <span class="pm-fitur-ikon">
                                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M8 3v4M16 3v4M3 10h18" /></svg>
                            </span>
                            Jadwal &amp; sisa angsuran
                        </li>
                        <li class="pm-fitur-item">
                            <span class="pm-fitur-ikon">
                                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3M17 8l-5-5-5 5M12 3v12" /></svg>
                            </span>
                            Konfirmasi pembayaran
                        </li>
                        <li class="pm-fitur-item">
                            <span class="pm-fitur-ikon">
                                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18M7 15h4" /></svg>
                            </span>
                            Kartu piutang
                        </li>
                    </ul>

                    <span class="pm-kiri-garis-bawah"></span>
                </div>
            </aside>

            {{-- PANEL KANAN --}}
            <section class="pm-kanan">
                <div class="pm-form">
                    {{-- Di layar HP panel kiri disembunyikan, jadi logo dan label tampil di atas form --}}
                    <div class="pm-logo-hp"><img src="{{ asset('img/logo-inti.png') }}" alt="PT INTI (Persero)"></div>
                    <p class="pm-label-hp">Portal Mitra Binaan</p>

                    @if (! $lupa)
                        <h1 class="pm-judul">Masuk ke Akun Mitra</h1>
                        <p class="pm-sub">Gunakan nomor kontrak dan kata sandi Anda.</p>

                        @if (session('sukses'))
                            <p class="pm-galat-umum" style="border-color:#A7F3D0;background:#ECFDF5;color:#047857" role="status">{{ session('sukses') }}</p>
                        @endif
                        @php $galatLain = collect($errors->getMessages())->except(['no_kontrak', 'password'])->flatten(); @endphp
                        @if ($galatLain->isNotEmpty())
                            <p class="pm-galat-umum" role="alert">{{ $galatLain->first() }}</p>
                        @endif

                        <form method="POST" action="{{ route('portal.login.kirim') }}" data-tanpa-konfirmasi x-data="{ lihat: false, kirim: false }" x-on:submit="kirim = true">
                            @csrf

                            <div class="pm-grup">
                                <label for="pm-kontrak">Nomor Kontrak</label>
                                <div class="relative">
                                    <svg class="pm-ikon-kiri" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H5a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9zM14 2v7h7" /></svg>
                                    <input id="pm-kontrak" name="no_kontrak" type="text" value="{{ old('no_kontrak') }}" required autofocus autocomplete="username" autocapitalize="characters" spellcheck="false"
                                           placeholder="Contoh: PK5089" class="pm-input" @if ($galatKontrak) aria-invalid="true" @endif>
                                </div>
                                @if ($galatKontrak)<p class="pesan-galat" data-galat-server>{{ $galatKontrak }}</p>@endif
                            </div>

                            <div class="pm-grup">
                                <label for="pm-sandi">Kata Sandi</label>
                                <div class="relative">
                                    <svg class="pm-ikon-kiri" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" /></svg>
                                    <input id="pm-sandi" name="password" :type="lihat ? 'text' : 'password'" type="password" required autocomplete="current-password"
                                           placeholder="••••••••" class="pm-input pm-sandi" @if ($galatSandi) aria-invalid="true" @endif>
                                    <button type="button" class="pm-lihat" x-on:click="lihat = !lihat" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" aria-label="Tampilkan kata sandi">
                                        <svg x-show="!lihat" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z" /><circle cx="12" cy="12" r="3" /></svg>
                                        <svg x-show="lihat" x-cloak width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 5.2A10 10 0 0 1 12 5c7 0 11 7 11 7a18 18 0 0 1-2.6 3.4M6.6 6.6A17.6 17.6 0 0 0 1 12s4 7 11 7a10.6 10.6 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2M2 2l20 20" /></svg>
                                    </button>
                                </div>
                                @if ($galatSandi)<p class="pesan-galat" data-galat-server>{{ $galatSandi }}</p>@endif
                            </div>

                            <div class="pm-lupa"><a href="{{ route('portal.lupa') }}" class="pm-tautan">Lupa kata sandi?</a></div>

                            <button type="submit" class="pm-tombol" x-bind:disabled="kirim">
                                Masuk
                                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7" /></svg>
                            </button>
                        </form>
                    @else
                        <h1 class="pm-judul">Lupa kata sandi?</h1>
                        <p class="pm-sub">Demi keamanan, kata sandi tidak dapat diatur ulang secara otomatis. Hubungi Unit TJSL PT INTI untuk mendapatkan kata sandi sementara.</p>

                        <dl class="pm-info">
                            <div class="pm-info-baris">
                                <span class="pm-telepon"><svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" /></svg></span>
                                <div><dt>Telepon / WhatsApp</dt><dd>{{ $kontak['telepon'] }}</dd></div>
                            </div>
                            <div class="pm-info-baris">
                                <span class="pm-telepon"><svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" /></svg></span>
                                <div><dt>Email</dt><dd>{{ $kontak['email'] }}</dd></div>
                            </div>
                            <div class="pm-info-baris">
                                <span class="pm-telepon"><svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" /></svg></span>
                                <div><dt>Kantor · {{ $kontak['jam'] }}</dt><dd>{{ $kontak['alamat'] }}</dd></div>
                            </div>
                        </dl>

                        <ol class="pm-langkah">
                            <li>Sebutkan nama dan <strong>nomor kontrak</strong> Anda.</li>
                            <li>Petugas akan membuatkan kata sandi sementara.</li>
                            <li>Masuk dengan kata sandi sementara, lalu buat kata sandi baru Anda sendiri.</li>
                        </ol>

                        <a href="{{ route('portal.login') }}" class="pm-tombol" style="text-decoration:none">
                            <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" /></svg>
                            Kembali ke halaman masuk
                        </a>
                    @endif

                    <div class="pm-pemisah"></div>
                    <a href="{{ route('portal.lupa') }}" class="pm-bantuan">
                        <span class="pm-telepon">
                            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.900.7 2.800a2 2 0 0 1-.5 2.100L8.100 9.900a16 16 0 0 0 6 6l1.300-1.300a2 2 0 0 1 2.100-.5c.9.3 1.800.6 2.800.7a2 2 0 0 1 1.700 2.100z" /></svg>
                        </span>
                        <span>Belum punya akun atau ada kendala? Hubungi <strong>Unit TJSL PT INTI</strong></span>
                    </a>
                </div>
            </section>
        </div>
    </main>

    <p class="pm-footer">© {{ now()->year }} Unit TJSL PT INTI (Persero) · Bandung</p>

    @if ($errors->any())
        <script>window.galatServer = {{ \Illuminate\Support\Js::from($errors->getMessages()) }};</script>
    @endif
</body>
</html>
