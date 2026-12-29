@php use App\Models\User; @endphp
<x-layouts.app judul="Kelola Pengguna" subjudul="Akun Tim TJSL · akun Mitra Binaan dibuat dari menu Kontrak">
    @if (($halaman ?? 'daftar') === 'form')
    <x-slot:aksi><x-tombol :href="route('pengguna')" varian="sekunder" ikon="kembali">Kembali ke daftar pengguna</x-tombol></x-slot:aksi>
    <x-kartu judul="Tambah pengguna Tim TJSL" class="mb-6">
        <form method="POST" action="{{ route('pengguna.simpan') }}" class="grid gap-4 md:grid-cols-2">
            @csrf
            <x-field name="nama" label="Nama" wajib />
            <x-field name="username" label="Username" wajib />
            <x-field name="peran" label="Peran" jenis="select" wajib :opsi="array_combine($p = [User::UNIT, User::MANAGER, User::VP, User::ADMIN], $p)" />
            <div class="flex items-end justify-end"><x-tombol type="submit" ikon="tambah">Buat akun</x-tombol></div>
        </form>
    </x-kartu>
    @else
    <x-slot:aksi><x-tombol :href="route('pengguna.tambah')" ikon="tambah">Tambah pengguna</x-tombol></x-slot:aksi>
    <x-kartu rapat>
        <form method="GET" class="tj-filter">
            <x-field name="cari" label="Cari" :value="$filter['cari'] ?? null" class="w-56" />
            <x-field name="peran" label="Peran" jenis="select" kosong="Semua" :value="$filter['peran'] ?? null" :opsi="array_combine(User::SEMUA_PERAN, User::SEMUA_PERAN)" class="w-48" />
            <x-tombol-filter />
        </form>
        <div class="overflow-x-auto"><table class="tabel">
            <thead><tr><th>Username</th><th>Nama</th><th>Peran</th><th>Status</th><th>Ganti sandi</th><th class="aksi">Aksi</th></tr></thead>
            <tbody>
                @foreach ($daftarPengguna as $u)
                    <tr>
                        <td class="font-mono text-xs font-semibold">{{ $u->username }}</td>
                        <td>{{ $u->nama }}</td>
                        <td>{{ $u->peran }}</td>
                        <td><x-status :nilai="$u->aktif ? 'Aktif' : 'Nonaktif'" /></td>
                        <td class="text-xs">{{ $u->harus_ganti_password ? 'Belum' : 'Sudah' }}</td>
                        <td class="aksi">
                            <div class="rp-aksi">
                            <form method="POST" action="{{ route('pengguna.status', $u) }}" class="inline">@csrf @method('PUT')<button class="tautan text-xs">{{ $u->aktif ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                            <span class="rp-pemisah">|</span>
                            <form method="POST" action="{{ route('pengguna.reset', $u) }}" class="inline">@csrf @method('PUT')<button class="tautan text-xs">Reset sandi</button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <div class="px-6 py-4">{{ $daftarPengguna->links() }}</div>
    </x-kartu>
    @endif
</x-layouts.app>
