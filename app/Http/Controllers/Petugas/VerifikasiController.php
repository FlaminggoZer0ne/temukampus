<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\Klaim;
use App\Models\Laporan;
use App\Models\SerahTerima;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerifikasiController extends Controller
{
    /** Halaman verifikasi laporan (status menunggu). */
    public function laporan()
    {
        $laporan = Laporan::with(['kategori', 'lokasi', 'user'])
            ->where('status', 'menunggu')->latest()->get();

        return view('petugas.laporan', compact('laporan'));
    }

    /** Halaman verifikasi klaim: tab menunggu / disetujui / ditolak. */
    public function klaim(Request $request)
    {
        $tab = in_array($request->tab, ['menunggu', 'disetujui', 'ditolak']) ? $request->tab : 'menunggu';

        $klaim = Klaim::with(['laporan.lokasi', 'user', 'petugas'])
            ->where('status', $tab)->latest()->get();

        $hitung = Klaim::selectRaw('status, count(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status');

        return view('petugas.klaim', compact('klaim', 'tab', 'hitung'));
    }

    /**
     * Halaman serah-terima. Tab "menunggu": klaim disetujui yang barangnya belum diserahkan.
     * Tab "riwayat": log semua serah-terima yang sudah dicatat.
     */
    public function serahTerima(Request $request)
    {
        $tab = $request->tab === 'riwayat' ? 'riwayat' : 'menunggu';

        $klaim = collect();
        $riwayat = collect();

        if ($tab === 'menunggu') {
            $klaim = Klaim::with(['laporan.lokasi', 'user'])
                ->where('status', 'disetujui')
                ->whereHas('laporan', fn ($q) => $q->where('status', 'diklaim'))
                ->whereDoesntHave('serahTerima')
                ->latest()->get();
        } else {
            $riwayat = SerahTerima::with(['laporan.lokasi', 'klaim.user', 'petugas'])
                ->latest('diserahkan_pada')->latest('id')->get();
        }

        $jumlahMenunggu = $tab === 'menunggu'
            ? $klaim->count()
            : Klaim::where('status', 'disetujui')->whereDoesntHave('serahTerima')
                ->whereHas('laporan', fn ($q) => $q->where('status', 'diklaim'))->count();
        $jumlahRiwayat = $tab === 'riwayat' ? $riwayat->count() : SerahTerima::count();

        return view('petugas.serahterima', compact('tab', 'klaim', 'riwayat', 'jumlahMenunggu', 'jumlahRiwayat'));
    }

    /**
     * POST /api/klaim/{klaim}/serah-terima (multipart)
     * Mencatat serah-terima ke dalam log, menyimpan foto bukti (opsional),
     * lalu mengubah status laporan menjadi `dikembalikan`.
     */
    public function simpanSerahTerima(Request $request, Klaim $klaim)
    {
        $data = $request->validate([
            'identitas_dicek' => ['accepted'],
            'foto'            => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'catatan'         => ['nullable', 'string', 'max:500'],
        ], [
            'identitas_dicek.accepted' => 'Cocokkan identitas penerima (KTM) lebih dulu, lalu centang kotak ini.',
        ]);

        $laporan = $klaim->laporan;

        if ($klaim->status !== 'disetujui' || $laporan->status !== 'diklaim') {
            return response()->json(['success' => false, 'message' => 'Barang belum punya klaim yang disetujui.'], 422);
        }
        if ($klaim->serahTerima()->exists()) {
            return response()->json(['success' => false, 'message' => 'Serah-terima barang ini sudah dicatat.'], 422);
        }

        $foto = $request->hasFile('foto') ? $request->file('foto')->store('serah-terima', 'public') : null;

        $log = DB::transaction(function () use ($klaim, $laporan, $request, $data, $foto) {
            $log = SerahTerima::create([
                'klaim_id'        => $klaim->id,
                'laporan_id'      => $laporan->id,
                'petugas_id'      => $request->user()->id,
                'nama_penerima'   => $klaim->user->nama,
                'identitas_dicek' => true,
                'foto'            => $foto,
                'catatan'         => $data['catatan'] ?? null,
                'diserahkan_pada' => now(),
            ]);
            $laporan->update(['status' => 'dikembalikan']);

            return $log;
        });

        return response()->json([
            'success'        => true,
            'id'             => $log->id,
            'laporan_status' => 'dikembalikan',
            'foto_url'       => $log->foto_url,
        ]);
    }

    /** PATCH /api/laporan/{laporan}/status */
    public function updateStatusLaporan(Request $request, Laporan $laporan)
    {
        $data = $request->validate(['status' => ['required', 'in:aktif,ditolak,dikembalikan']]);

        // Serah-terima harus lewat form serah-terima agar tercatat di log.
        if ($data['status'] === 'dikembalikan') {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan form serah-terima agar penyerahan barang tercatat di log.',
            ], 422);
        }
        // Verifikasi hanya untuk laporan yang masih menunggu.
        if (in_array($data['status'], ['aktif', 'ditolak']) && $laporan->status !== 'menunggu') {
            return response()->json(['success' => false, 'message' => 'Laporan ini sudah diproses.'], 422);
        }

        $laporan->update(['status' => $data['status']]);

        return response()->json(['success' => true, 'id' => $laporan->id, 'status' => $laporan->status]);
    }

    /** PATCH /api/klaim/{klaim}/status */
    public function updateStatusKlaim(Request $request, Klaim $klaim)
    {
        $data = $request->validate([
            'status'          => ['required', 'in:disetujui,ditolak'],
            'catatan_petugas' => ['nullable', 'string', 'max:500'],
        ]);

        if ($klaim->status !== 'menunggu') {
            return response()->json(['success' => false, 'message' => 'Klaim ini sudah diproses.'], 422);
        }

        $klaim->update($data + ['diverifikasi_oleh' => $request->user()->id]);

        $laporan = $klaim->laporan;
        if ($data['status'] === 'ditolak') {
            // Laporan kembali aktif bila tidak ada klaim lain yang masih berjalan.
            $masihAda = $laporan->klaim()->whereIn('status', ['menunggu', 'disetujui'])->exists();
            if (!$masihAda && $laporan->status === 'diklaim') {
                $laporan->update(['status' => 'aktif']);
            }
        }

        return response()->json([
            'success'        => true,
            'id'             => $klaim->id,
            'status'         => $klaim->status,
            'laporan_status' => $laporan->fresh()->status,
        ]);
    }
}
