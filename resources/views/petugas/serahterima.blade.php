@extends('layouts.app')
@section('judul', 'Serah-terima')
@section('heading', 'Serah-terima')
@section('subheading', 'Catat penyerahan barang ke pemilik, lengkap dengan foto bukti')

@section('content')
<div class="tk-segmented mb-4">
    <a href="{{ route('petugas.serahterima') }}" @class(['active' => $tab === 'menunggu'])>
        Menunggu (<span id="tab-menunggu-count">{{ $jumlahMenunggu }}</span>)
    </a>
    <a href="{{ route('petugas.serahterima', ['tab' => 'riwayat']) }}" @class(['active' => $tab === 'riwayat'])>
        Riwayat (<span id="tab-riwayat-count">{{ $jumlahRiwayat }}</span>)
    </a>
</div>

@if ($tab === 'menunggu')
<div class="tk-card">
    <div class="tk-table-wrap">
        <table class="tk-table" id="tabel-serah">
            <thead>
                <tr><th>Barang</th><th>Lokasi temuan</th><th>Pemilik</th><th>No. HP</th><th>Catatan</th><th>Aksi</th></tr>
            </thead>
            <tbody>
                @forelse ($klaim as $k)
                    <tr>
                        <td class="strong">{{ $k->laporan->nama_barang }}</td>
                        <td>{{ $k->laporan->lokasi->nama_lokasi }}</td>
                        <td>{{ $k->user->nama }}<div class="tk-caption tk-muted">{{ $k->user->nim_nip }}</div></td>
                        <td>{{ $k->user->no_hp ?: '—' }}</td>
                        <td class="tk-muted">{{ $k->catatan_petugas ?: '—' }}</td>
                        <td>
                            <button type="button" class="tk-btn tk-btn-primary tk-btn-sm btn-serahkan"
                                    data-bs-toggle="modal" data-bs-target="#modalSerah"
                                    data-url="{{ route('api.klaim.serahterima', $k) }}"
                                    data-barang="{{ $k->laporan->nama_barang }}"
                                    data-penerima="{{ $k->user->nama }}"
                                    data-nim="{{ $k->user->nim_nip }}">Serahkan</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Tidak ada barang yang menunggu serah-terima.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalSerah" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 520px">
        <form class="modal-content" id="formSerah" enctype="multipart/form-data" novalidate>
            <div class="modal-header">
                <h5 class="modal-title">Catat serah-terima</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="tk-data">
                    <div><span>Barang</span><b id="st-barang"></b></div>
                    <div><span>Penerima</span><b id="st-penerima"></b></div>
                    <div><span>NIM</span><b id="st-nim"></b></div>
                </div>

                <label class="d-flex gap-2 align-items-start mb-0" for="st-identitas">
                    <input class="form-check-input mt-1" type="checkbox" id="st-identitas" name="identitas_dicek" value="1">
                    <span>Saya sudah mencocokkan identitas penerima (KTM) dengan data pengklaim.</span>
                </label>

                <div class="tk-field">
                    <label for="st-foto">Foto serah-terima <span class="tk-muted fw-normal">(opsional, maks. 2 MB)</span></label>
                    <input type="file" id="st-foto" name="foto" accept="image/*" class="form-control" data-preview="#st-preview">
                    <img id="st-preview" alt="Pratinjau foto" class="mt-2" style="display:none; max-height: 160px; border-radius: 12px; max-width: 100%; object-fit: cover">
                </div>

                <div class="tk-field">
                    <label for="st-catatan">Catatan</label>
                    <input type="text" id="st-catatan" name="catatan" class="form-control" maxlength="500" placeholder="Opsional, mis. diambil oleh teman sekelas">
                </div>

                <div class="invalid-feedback d-none" id="st-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="tk-btn tk-btn-outline" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="tk-btn tk-btn-primary" id="st-simpan">Simpan serah-terima</button>
            </div>
        </form>
    </div>
</div>
@else
<div class="tk-card">
    <div class="tk-table-wrap">
        <table class="tk-table">
            <thead>
                <tr><th>Waktu</th><th>Barang</th><th>Penerima</th><th>Petugas</th><th>Identitas</th><th>Foto</th><th>Catatan</th></tr>
            </thead>
            <tbody>
                @forelse ($riwayat as $s)
                    <tr>
                        <td>{{ $s->diserahkan_pada->translatedFormat('j M Y') }}<div class="tk-caption tk-muted">{{ $s->diserahkan_pada->format('H.i') }} WIB</div></td>
                        <td class="strong">
                            <a href="{{ route('laporan.show', $s->laporan) }}" class="text-reset">{{ $s->laporan->nama_barang }}</a>
                            <div class="tk-caption tk-muted fw-normal">{{ $s->laporan->lokasi->nama_lokasi }}</div>
                        </td>
                        <td>{{ $s->nama_penerima }}<div class="tk-caption tk-muted">{{ $s->klaim->user->nim_nip ?? '' }}</div></td>
                        <td>{{ $s->petugas->nama ?? '—' }}</td>
                        <td>@if ($s->identitas_dicek)<span class="tk-badge green">Dicek</span>@else<span class="tk-badge gray">Belum</span>@endif</td>
                        <td>
                            @if ($s->foto_url)
                                <a href="{{ $s->foto_url }}" target="_blank" rel="noopener" class="tk-thumb" title="Lihat foto serah-terima">
                                    <img src="{{ $s->foto_url }}" alt="Foto serah-terima {{ $s->laporan->nama_barang }}">
                                </a>
                            @else
                                <span class="tk-muted">—</span>
                            @endif
                        </td>
                        <td class="tk-muted">{{ $s->catatan ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Belum ada serah-terima yang tercatat.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
