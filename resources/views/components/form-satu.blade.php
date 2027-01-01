@props(['action', 'judul' => null, 'batal' => null, 'simpan' => 'Simpan', 'metode' => null, 'ikon' => 'centang', 'kunci' => false])
{{-- Form satu halaman: isian dikelompokkan dengan <x-form-bagian judul="…">, satu tombol Simpan di bawah. kunci = tombol simpan dimatikan. --}}
<section class="tj-kartu mb-6 rounded-3xl bg-kertas shadow-sm ring-1 ring-slate-200/70">
    @if ($judul)
        <div class="tj-kartu-kepala border-b border-slate-100 px-6 py-4"><h2 class="text-base font-semibold text-navy-800">{{ $judul }}</h2></div>
    @endif
    <form method="POST" action="{{ $action }}" {{ $attributes->merge(['x-data' => '{ kirim: false }', 'x-on:submit' => 'kirim = true']) }}>
        @csrf
        @if ($metode) @method($metode) @endif
        <div class="tj-kartu-isi p-6">{{ $slot }}</div>
        <div class="rp-kaki-step">
            @if ($batal)<x-tombol :href="$batal" varian="sekunder">Batal</x-tombol>@else<span></span>@endif
            <x-tombol type="submit" :ikon="$ikon" x-bind:disabled="{{ $kunci ? 'true' : 'kirim' }}">{{ $simpan }}</x-tombol>
        </div>
    </form>
</section>
