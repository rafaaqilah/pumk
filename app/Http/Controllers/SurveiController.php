<?php

namespace App\Http\Controllers;

use App\Models\Mitra;
use App\Models\Proposal;
use App\Models\Survei;
use App\Support\Fungsi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Survei: entry hasil survei lapangan atas proposal.
 */
class SurveiController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'tab' => ['nullable', Rule::in(['survei', 'keputusan', 'riwayat'])],
            'tahun' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'cari' => ['nullable', 'string', 'max:100'],
            'buka' => ['nullable', 'integer'],
        ]);
        $tahun = $filter['tahun'] ?? null;
        $cari = $filter['cari'] ?? null;
        $menunggu = ProposalController::KELOMPOK['menunggu']['status'];

        $proposalDasar = fn () => Proposal::query()->whereIn('status', $menunggu)
            ->when($cari, fn ($q, $v) => $q->where(fn ($w) => $w->where('nama', 'like', "%{$v}%")->orWhere('nomor', 'like', "%{$v}%")));

        // Tab 1: proposal yang belum disurvei
        $perluSurvei = $proposalDasar()->doesntHave('survei')->orderBy('tanggal')->orderBy('id')->get();
        // Tab 2: sudah disurvei, menunggu keputusan Manager
        $menungguKeputusan = $proposalDasar()->has('survei')
            ->with(['survei' => fn ($q) => $q->orderByDesc('tanggal')->orderByDesc('id')])
            ->orderBy('tanggal')->orderBy('id')->get();
        // Tanpa pilihan tab: bila tidak ada yang perlu dikerjakan, langsung ke riwayat
        $tab = $filter['tab'] ?? ($perluSurvei->isEmpty() && $menungguKeputusan->isEmpty() ? 'riwayat' : 'survei');
        // Tab 3: riwayat survei aplikasi + tanggal survei mitra lama PKBL (hanya dibaca dari tabel mitra, tidak disalin)
        $gabungan = Survei::query()->selectRaw("'baru' as sumber, id, tanggal as urut")
            ->when($tahun, fn ($q) => $q->whereYear('tanggal', $tahun))
            ->when($cari, fn ($q, $v) => $q->whereHas('proposal', fn ($p) => $p->where('nama', 'like', "%{$v}%")->orWhere('nomor', 'like', "%{$v}%")))
            ->toBase()
            ->unionAll(Mitra::query()->surveiLama()->cari($cari)
                ->when($tahun, fn ($q) => $q->whereYear('mitra.tglSurvey', $tahun))
                ->selectRaw("'lama' as sumber, mitra.id, mitra.tglSurvey as urut")->toBase());
        $daftarSurvei = DB::query()->fromSub($gabungan, 'g')->orderByDesc('urut')->orderByDesc('id')->paginate(25)->withQueryString();
        $id = $daftarSurvei->getCollection()->groupBy('sumber')->map->pluck('id');
        $isi = [
            'baru' => Survei::query()->with('proposal')->findMany($id['baru'] ?? [])->keyBy('id'),
            'lama' => Mitra::query()->findMany($id['lama'] ?? [])->keyBy('id'),
        ];
        $daftarSurvei->setCollection($daftarSurvei->getCollection()->map(fn ($b) => $isi[$b->sumber][$b->id]));

        return view('survei', [
            'tab' => $tab,
            'perluSurvei' => $perluSurvei,
            'menungguKeputusan' => $menungguKeputusan,
            'daftarSurvei' => $daftarSurvei,
            // Pilihan proposal di form survei: yang belum diputuskan
            'proposalMenunggu' => Proposal::query()->whereIn('status', ['Diajukan', 'Disurvei'])->orderBy('tanggal')->get(),
            'pilihProposal' => $request->integer('proposal') ?: null,
            'tahun' => $tahun,
            'cari' => $cari,
        ]);
    }

    /** Halaman form input (masih di menu yang sama). */
    public function tambah(Request $request): View
    {
        return $this->index($request)->with('halaman', 'form');
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_proposal' => ['required', Rule::exists('proposal_mitra', 'id')->whereIn('status', ['Diajukan', 'Disurvei'])],
            'tanggal' => ['required', 'date', 'before_or_equal:today', Mitra::setelahPkbl()],
            'petugas' => ['required', 'string', 'max:100'],
            'petugas_2' => ['nullable', 'string', 'max:100', 'different:petugas'],
            'mulai_usaha' => ['nullable', 'date', 'before_or_equal:today'],
            'nilai_rekomendasi' => ['nullable', 'string', 'max:30'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'id_proposal.exists' => 'Proposal tidak ditemukan atau sudah diputuskan.',
            'petugas_2.different' => 'Nama petugas 2 tidak boleh sama dengan petugas 1.',
            'mulai_usaha.before_or_equal' => 'Tanggal mulai usaha tidak boleh melewati hari ini.',
        ]);

        // Urutan alur: survei tidak boleh dicatat sebelum tanggal proposal diterima
        $tanggalProposal = Proposal::query()->whereKey($data['id_proposal'])->value('tanggal');
        if ($tanggalProposal && \Illuminate\Support\Carbon::parse($data['tanggal'])->lt(\Illuminate\Support\Carbon::parse($tanggalProposal)->startOfDay())) {
            return back()->withInput()->withErrors(['tanggal' => 'Tanggal survei tidak boleh sebelum tanggal proposal ('.Fungsi::tanggal($tanggalProposal).').']);
        }

        $proposal = DB::transaction(function () use ($data) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($data['id_proposal']);
            $mulaiUsaha = $data['mulai_usaha'] ?? $proposal->mulai_usaha?->toDateString();
            Survei::create(array_merge($data, [
                'mulai_usaha' => $mulaiUsaha,
                'nilai_rekomendasi' => ! empty($data['nilai_rekomendasi']) ? Fungsi::desimal(Fungsi::sen($data['nilai_rekomendasi'])) : null,
            ]));
            // Setelah survei, proposal masuk tab "Menunggu keputusan" di menu Survei. Mulai usaha mengikuti hasil survei.
            $proposal->update(['status' => 'Disurvei', 'mulai_usaha' => $mulaiUsaha]);

            return $proposal;
        });

        return redirect()->route('survei', ['tab' => 'keputusan'])->with('sukses', "Hasil survei proposal {$proposal->nomor} a.n. {$proposal->nama} berhasil disimpan.")
            ->with('langkah', [['Tinjau & putuskan', route('survei', ['tab' => 'keputusan', 'buka' => $proposal->id])]]);
    }
}
