<?php

namespace Tests\Feature;

use App\Models\Klaim;
use App\Models\SerahTerima;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Log serah-terima + foto hasil serah-terima yang diunggah petugas. */
class SerahTerimaTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
    }

    private function as(string $role)
    {
        return $this->actingAs(User::where('role', $role)->first());
    }

    /** Klaim contoh dari seeder, disetujui petugas -> laporan berstatus `diklaim`. */
    private function klaimDisetujui(): Klaim
    {
        $klaim = Klaim::firstOrFail();
        $this->as('petugas')->patchJson("/api/klaim/{$klaim->id}/status", ['status' => 'disetujui'])->assertOk();

        return $klaim->fresh();
    }

    private function foto(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('serah.png', base64_decode(self::PNG));
    }

    public function test_serah_terima_tercatat_di_log_dengan_foto()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('petugas')->post("/api/klaim/{$klaim->id}/serah-terima", [
            'identitas_dicek' => '1',
            'catatan'         => 'Diambil sendiri oleh pemilik',
            'foto'            => $this->foto(),
        ], ['Accept' => 'application/json'])->assertOk()->assertJson(['success' => true, 'laporan_status' => 'dikembalikan']);

        $log = SerahTerima::firstOrFail();
        $petugas = User::where('role', 'petugas')->first();
        $this->assertSame($klaim->id, $log->klaim_id);
        $this->assertSame($petugas->id, $log->petugas_id);
        $this->assertSame($klaim->user->nama, $log->nama_penerima);
        $this->assertTrue($log->identitas_dicek);
        $this->assertNotNull($log->foto);
        Storage::disk('public')->assertExists($log->foto);
        $this->assertSame('dikembalikan', $klaim->laporan->fresh()->status);

        // Tampil di riwayat dan di detail laporan (petugas & admin).
        $nama = $klaim->laporan->nama_barang;
        $this->as('petugas')->get('/petugas/serah-terima?tab=riwayat')->assertOk()
            ->assertSee($nama)->assertSee($klaim->user->nama)->assertSee('Diambil sendiri oleh pemilik');
        $this->as('petugas')->get("/laporan/{$klaim->laporan_id}")->assertOk()->assertSee('Log serah-terima');
        $this->as('admin')->get("/laporan/{$klaim->laporan_id}")->assertOk()->assertSee('Log serah-terima');

        // Sudah tidak antre di tab menunggu.
        $this->as('petugas')->get('/petugas/serah-terima')->assertOk()->assertDontSee($nama);
    }

    public function test_foto_bersifat_opsional()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertOk();

        $this->assertNull(SerahTerima::firstOrFail()->foto);
    }

    public function test_identitas_penerima_wajib_dicek()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['foto' => $this->foto()])
            ->assertStatus(422)->assertJsonValidationErrors('identitas_dicek');

        $this->assertSame(0, SerahTerima::count());
        $this->assertSame('diklaim', $klaim->laporan->fresh()->status);
    }

    public function test_foto_harus_berupa_gambar()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", [
            'identitas_dicek' => '1',
            'foto'            => UploadedFile::fake()->createWithContent('catatan.txt', 'bukan gambar'),
        ])->assertStatus(422)->assertJsonValidationErrors('foto');

        $this->assertSame(0, SerahTerima::count());
    }

    public function test_tidak_bisa_dicatat_dua_kali_atau_sebelum_klaim_disetujui()
    {
        $klaim = Klaim::firstOrFail(); // masih menunggu
        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertStatus(422);

        $this->as('petugas')->patchJson("/api/klaim/{$klaim->id}/status", ['status' => 'disetujui'])->assertOk();
        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertOk();
        $this->as('petugas')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertStatus(422);

        $this->assertSame(1, SerahTerima::count());
    }

    public function test_hanya_petugas_yang_boleh_mencatat()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('mahasiswa')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertForbidden();
        $this->as('admin')->postJson("/api/klaim/{$klaim->id}/serah-terima", ['identitas_dicek' => '1'])->assertForbidden();
        $this->as('mahasiswa')->get('/petugas/serah-terima?tab=riwayat')->assertForbidden();
        $this->assertSame(0, SerahTerima::count());
    }

    public function test_status_dikembalikan_tidak_bisa_lewat_jalur_lama()
    {
        $klaim = $this->klaimDisetujui();

        $this->as('petugas')->patchJson("/api/laporan/{$klaim->laporan_id}/status", ['status' => 'dikembalikan'])
            ->assertStatus(422);

        $this->assertSame('diklaim', $klaim->laporan->fresh()->status);
    }
}
