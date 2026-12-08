<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\GovApproval;
use App\Modules\Report\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password-e2e-123';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.default' => 'public',
            'services.ai_validation.driver' => 'rule_based',
        ]);

        Storage::fake('public');
    }

    private function resetAuthState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $cookies
     * @param  array<string, string>  $headers
     */
    private function apiJson(string $method, string $uri, array $data = [], array $cookies = [], array $headers = []): TestResponse
    {
        $this->resetAuthState();

        $allHeaders = $headers + [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if (isset($cookies['XSRF-TOKEN']) && ! isset($allHeaders['X-XSRF-TOKEN'])) {
            $allHeaders['X-XSRF-TOKEN'] = $cookies['XSRF-TOKEN'];
        }

        $server = $this->transformHeadersToServerVars($allHeaders);

        return $this->call(
            $method,
            '/api/v1'.$uri,
            [],
            $cookies,
            [],
            $server,
            $data === [] ? null : json_encode($data, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     * @param  array<string, string>  $cookies
     */
    private function apiMultipart(string $method, string $uri, array $data = [], array $files = [], array $cookies = []): TestResponse
    {
        $this->resetAuthState();

        $headers = ['Accept' => 'application/json'];

        if (isset($cookies['XSRF-TOKEN'])) {
            $headers['X-XSRF-TOKEN'] = $cookies['XSRF-TOKEN'];
        }

        $server = $this->transformHeadersToServerVars($headers);

        return $this->call($method, '/api/v1'.$uri, $data, $cookies, $files, $server);
    }

    /**
     * @return array{access_token: string, 'XSRF-TOKEN': string}
     */
    private function loginCookies(string $email, string $password = self::PASSWORD): array
    {
        $response = $this->apiJson('POST', '/auth/login', [
            'email' => $email,
            'password' => $password,
        ])->assertOk();

        return [
            'access_token' => (string) $response->getCookie('access_token', false)?->getValue(),
            'XSRF-TOKEN' => (string) $response->getCookie('XSRF-TOKEN', false)?->getValue(),
        ];
    }

    private function photo(string $name = 'bukti.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 120, 90);
    }

    public function test_full_cross_role_happy_path_from_registration_to_schedule_and_pdf(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Kota',
            'email' => 'admin.e2e@benahi.test',
            'password' => self::PASSWORD,
        ]);

        $government = User::factory()->government()->create([
            'name' => 'Dinas PU Kota',
            'email' => 'gov.e2e@benahi.test',
            'password' => self::PASSWORD,
        ]);

        $otherCitizen = User::factory()->create([
            'name' => 'Warga Lain',
            'email' => 'warga.lain@benahi.test',
            'password' => self::PASSWORD,
        ]);

        // 1. Warga mendaftar dan login menggunakan cookie sesi + XSRF
        $this->apiJson('POST', '/auth/register', [
            'name' => 'Budi Pelapor',
            'email' => 'budi.pelapor@benahi.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'user');

        $citizenCookies = $this->loginCookies('budi.pelapor@benahi.test');

        $this->apiJson('GET', '/auth/me', [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.email', 'budi.pelapor@benahi.test')
            ->assertJsonPath('data.role', 'user');

        // 2. Warga mengirim laporan -> AI Validation otomatis berjalan (sync) -> admin_review
        $submitResponse = $this->apiMultipart(
            'POST',
            '/reports',
            [
                'title' => 'Jembatan ambruk di Jalan Merdeka',
                'description' => 'Bahaya besar, bagian tepi jembatan ambruk sepanjang lima meter dan mengancam pengendara.',
                'tags' => ['#JembatanRusak', 'infrastruktur'],
            ],
            [
                'photos' => [$this->photo('jembatan-1.png'), $this->photo('jembatan-2.png')],
            ],
            $citizenCookies,
        )->assertCreated();

        $reportId = (int) $submitResponse->json('data.id');
        $reportCode = (string) $submitResponse->json('data.code');

        $this->apiJson('GET', "/reports/{$reportId}", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.criticality', 'high')
            ->assertJsonPath('data.revision', 1)
            ->assertJsonCount(2, 'data.photos');

        // 3. Admin login, melihat antrean, menyetujui laporan, dan meneruskan ke pemerintah
        $adminCookies = $this->loginCookies($admin->email);

        $this->apiJson('GET', '/admin/reports/queue', [], $adminCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $this->apiJson('GET', "/admin/reports/{$reportId}", [], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'admin_review');

        $this->apiJson('POST', "/admin/reports/{$reportId}/approve", [
            'note' => 'Bukti foto dan lokasi jelas, siap ditindaklanjuti.',
        ], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // 4. Setelah disetujui admin, laporan tampil di feed komunitas dan bisa disukai warga lain
        $otherCookies = $this->loginCookies($otherCitizen->email);

        $this->apiJson('GET', '/feed', [], $otherCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $this->apiJson('PUT', "/reports/{$reportId}/like", [], $otherCookies)
            ->assertOk()
            ->assertJsonPath('data.likes_count', 1);

        // 5. Admin meneruskan laporan ke pemerintah
        $this->apiJson('POST', "/admin/reports/{$reportId}/forward", [], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'forwarded');

        // 6. Pemerintah login, melihat antrean, menyetujui dengan tanda tangan PNG (PDF tertandatangani + hash SHA-256)
        $govCookies = $this->loginCookies($government->email);

        $this->apiJson('GET', '/gov/reports/queue', [], $govCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $this->apiMultipart(
            'POST',
            "/gov/reports/{$reportId}/approve",
            [
                'signer_name' => 'Ir. Siti Rahma',
                'signer_title' => 'Kepala Dinas Pekerjaan Umum',
            ],
            [
                'signature' => UploadedFile::fake()->image('ttd-kadis.png', 300, 120),
            ],
            $govCookies,
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'gov_approved')
            ->assertJsonPath('data.gov_approval.signer_name', 'Ir. Siti Rahma')
            ->assertJsonPath('data.gov_approval.signer_title', 'Kepala Dinas Pekerjaan Umum');

        $approval = GovApproval::query()->where('report_id', $reportId)->firstOrFail();
        Storage::disk('public')->assertExists($approval->signature_path);
        Storage::disk('public')->assertExists($approval->document_path);
        $this->assertSame(
            hash('sha256', (string) Storage::disk('public')->get($approval->document_path)),
            $approval->document_hash,
        );

        // 7. Pemerintah membuat dan menyesuaikan jadwal pengerjaan
        $startDate = now('Asia/Jakarta')->addDays(2)->toDateString();
        $initialEndDate = now('Asia/Jakarta')->addDays(10)->toDateString();
        $adjustedEndDate = now('Asia/Jakarta')->addDays(14)->toDateString();

        $this->apiJson('POST', "/gov/reports/{$reportId}/schedule", [
            'start_date' => $startDate,
            'target_end_date' => $initialEndDate,
            'executor_name' => 'PT Karya Infrastruktur Nusantara',
            'note' => 'Pekerjaan penguatan pondasi dan aspal ulang.',
        ], $govCookies)
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.schedule.executor_name', 'PT Karya Infrastruktur Nusantara')
            ->assertJsonPath('data.schedule.target_end_date', $initialEndDate);

        $this->apiJson('PATCH', "/gov/reports/{$reportId}/schedule", [
            'start_date' => $startDate,
            'target_end_date' => $adjustedEndDate,
            'reason' => 'Penambahan waktu pengeringan beton karena prakiraan hujan lebat.',
        ], $govCookies)
            ->assertOk()
            ->assertJsonPath('data.schedule.target_end_date', $adjustedEndDate);

        // 8. Verifikasi jadwal, PDF, riwayat status, notifikasi, dan statistik lintas peran
        $this->apiJson('GET', "/reports/{$reportId}/schedule", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.target_end_date', $adjustedEndDate)
            ->assertJsonPath('data.executor_name', 'PT Karya Infrastruktur Nusantara');

        foreach ([$citizenCookies, $adminCookies, $govCookies] as $cookies) {
            $pdfResponse = $this->apiJson('GET', "/reports/{$reportId}/pdf", [], $cookies)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'attachment; filename="'.$reportCode.'.pdf"');

            $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
        }

        $historyResponse = $this->apiJson('GET', "/reports/{$reportId}/history", [], $citizenCookies)
            ->assertOk();

        $transitions = array_map(
            fn (array $item): string => ($item['from_status'] ?? 'null').'->'.$item['to_status'],
            $historyResponse->json('data'),
        );

        $this->assertSame([
            'null->ai_validation',
            'ai_validation->admin_review',
            'admin_review->approved',
            'approved->forwarded',
            'forwarded->gov_approved',
            'gov_approved->scheduled',
        ], $transitions);

        $notifications = $this->apiJson('GET', '/notifications', [], $citizenCookies)
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($notifications);

        $this->apiJson('GET', '/me/report-stats', [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.approved', 1)
            ->assertJsonPath('data.by_status.scheduled', 1);

        $this->apiJson('GET', '/admin/stats', [], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.submitted', 1)
            ->assertJsonPath('data.approved', 1)
            ->assertJsonPath('data.rejected', 0);
    }

    public function test_ai_rejection_and_admin_rejection_with_user_resubmission_flow(): void
    {
        $citizen = User::factory()->create(['password' => self::PASSWORD]);
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        $citizenCookies = $this->loginCookies($citizen->email);
        $adminCookies = $this->loginCookies($admin->email);

        // 1. Warga mengirim laporan dengan deskripsi terlalu singkat -> AI menolak (rejected)
        $submitResponse = $this->apiMultipart(
            'POST',
            '/reports',
            [
                'title' => 'Lampu mati',
                'description' => 'Lampu rusak.',
                'tags' => ['penerangan'],
            ],
            [
                'photos' => [$this->photo('lampu-1.png')],
            ],
            $citizenCookies,
        )->assertCreated();

        $reportId = (int) $submitResponse->json('data.id');

        $this->apiJson('GET', "/reports/{$reportId}", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.revision', 1);

        // 2. Warga memperbaiki & kirim ulang tanpa mengganti foto -> revisi 2, AI meloloskan ke admin_review
        $this->apiJson('PUT', "/reports/{$reportId}", [
            'title' => 'Lampu jalan mati di Jalan Sudirman',
            'description' => 'Lima tiang lampu penerangan jalan mati total sepanjang 200 meter sejak seminggu terakhir.',
            'tags' => ['penerangan', 'jalan'],
        ], $citizenCookies)
            ->assertOk();

        $this->apiJson('GET', "/reports/{$reportId}", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.revision', 2);

        // 3. Admin menolak laporan karena bukti kurang jelas -> kembali ke rejected
        $this->apiJson('POST', "/admin/reports/{$reportId}/reject", [
            'reason_category' => 'unclear_evidence',
            'note' => 'Foto belum memperlihatkan kondisi tiang lampu di malam hari secara jelas.',
        ], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        // 4. Warga mengirim ulang revisi 3 dengan foto baru -> lolos AI -> disetujui admin
        $this->apiMultipart(
            'PUT',
            "/reports/{$reportId}",
            [
                'title' => 'Lampu jalan mati di Jalan Sudirman RT 04',
                'description' => 'Lima tiang lampu penerangan jalan mati total di depan puskesmas dan membahayakan pejalan kaki.',
                'tags' => ['penerangan', 'keamanan'],
            ],
            [
                'photos' => [$this->photo('lampu-malam.png')],
            ],
            $citizenCookies,
        )->assertOk();

        $this->apiJson('GET', "/reports/{$reportId}", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.revision', 3);

        $this->apiJson('POST', "/admin/reports/{$reportId}/approve", [
            'note' => 'Bukti revisi lengkap dan valid.',
        ], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_reporter_can_cancel_report_and_cancelled_report_blocks_further_transitions(): void
    {
        $citizen = User::factory()->create(['password' => self::PASSWORD]);
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        $citizenCookies = $this->loginCookies($citizen->email);
        $adminCookies = $this->loginCookies($admin->email);

        $submitResponse = $this->apiMultipart(
            'POST',
            '/reports',
            [
                'title' => 'Trotoar berlubang di depan pasar',
                'description' => 'Trotoar sepanjang sepuluh meter berlubang dan membahayakan pejalan kaki.',
                'tags' => ['trotoar'],
            ],
            [
                'photos' => [$this->photo('trotoar.png')],
            ],
            $citizenCookies,
        )->assertCreated();

        $reportId = (int) $submitResponse->json('data.id');

        $this->apiJson('POST', "/reports/{$reportId}/cancel", [
            'reason' => 'Sudah diperbaiki swadaya oleh warga setempat.',
        ], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        // Laporan yang sudah dibatalkan tidak dapat disetujui admin atau diedit ulang oleh pelapor
        $this->apiJson('POST', "/admin/reports/{$reportId}/approve", [], $adminCookies)
            ->assertStatus(409);

        $this->apiJson('PUT', "/reports/{$reportId}", [
            'title' => 'Coba edit setelah batal',
            'description' => 'Deskripsi cukup panjang untuk lolos validasi namun status sudah dibatalkan.',
            'tags' => ['trotoar'],
        ], $citizenCookies)
            ->assertStatus(409);
    }

    public function test_cross_role_authorization_boundaries_across_modules(): void
    {
        $reporter = User::factory()->create(['password' => self::PASSWORD]);
        $otherCitizen = User::factory()->create(['password' => self::PASSWORD]);
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);
        $government = User::factory()->government()->create(['password' => self::PASSWORD]);

        $reporterCookies = $this->loginCookies($reporter->email);
        $otherCitizenCookies = $this->loginCookies($otherCitizen->email);
        $adminCookies = $this->loginCookies($admin->email);
        $govCookies = $this->loginCookies($government->email);

        // 1. Akses tanpa autentikasi ditolak 401
        $this->apiJson('GET', '/reports/mine')->assertUnauthorized();
        $this->apiJson('GET', '/admin/reports/queue')->assertUnauthorized();
        $this->apiJson('GET', '/gov/reports/queue')->assertUnauthorized();

        // 2. Pelapor membuat laporan (berstatus admin_review)
        $reportId = (int) $this->apiMultipart(
            'POST',
            '/reports',
            [
                'title' => 'Drainase tersumbat di Jalan Melati',
                'description' => 'Saluran air tersumbat sampah dan menyebabkan banjir saat hujan deras.',
                'tags' => ['drainase'],
            ],
            [
                'photos' => [$this->photo('drainase.png')],
            ],
            $reporterCookies,
        )->assertCreated()->json('data.id');

        $this->assertSame('admin_review', Report::query()->findOrFail($reportId)->status->value);

        // 3. Batas peran antar modul (403 Forbidden)
        $this->apiJson('GET', '/admin/reports/queue', [], $reporterCookies)->assertForbidden();
        $this->apiJson('POST', "/admin/reports/{$reportId}/approve", [], $reporterCookies)->assertForbidden();
        $this->apiJson('GET', '/admin/stats', [], $reporterCookies)->assertForbidden();
        $this->apiJson('GET', '/gov/reports/queue', [], $reporterCookies)->assertForbidden();

        $this->apiJson('POST', '/reports', [
            'title' => 'Admin coba melapor',
            'description' => 'Admin tidak seharusnya boleh membuat laporan warga.',
            'tags' => ['uji'],
        ], $adminCookies)->assertForbidden();
        $this->apiJson('GET', '/gov/reports/queue', [], $adminCookies)->assertForbidden();

        $this->apiJson('POST', '/reports', [
            'title' => 'Pemerintah coba melapor',
            'description' => 'Pemerintah tidak seharusnya boleh membuat laporan warga.',
            'tags' => ['uji'],
        ], $govCookies)->assertForbidden();
        $this->apiJson('GET', '/admin/reports/queue', [], $govCookies)->assertForbidden();
        $this->apiJson('POST', "/admin/reports/{$reportId}/forward", [], $govCookies)->assertForbidden();

        // 4. Batas visibilitas saat laporan belum publik (rejected -> 404 agar keberadaan laporan tidak bocor)
        $privateReportId = (int) $this->apiMultipart(
            'POST',
            '/reports',
            [
                'title' => 'Laporan privat ditolak AI',
                'description' => 'Terlalu singkat.',
                'tags' => ['uji'],
            ],
            [
                'photos' => [$this->photo('privat.png')],
            ],
            $reporterCookies,
        )->assertCreated()->json('data.id');

        $this->assertSame('rejected', Report::query()->findOrFail($privateReportId)->status->value);

        $this->apiJson('GET', "/reports/{$privateReportId}", [], $otherCitizenCookies)->assertNotFound();
        $this->apiJson('GET', "/reports/{$privateReportId}/pdf", [], $otherCitizenCookies)->assertNotFound();
        $this->apiJson('POST', "/reports/{$privateReportId}/cancel", [], $otherCitizenCookies)->assertNotFound();
        $this->apiJson('GET', "/reports/{$privateReportId}", [], $govCookies)->assertNotFound();

        // 5. Saat laporan lolos AI (admin_review), warga lain bisa melihat detail di feed tapi tidak bisa cancel/download PDF;
        //    pemerintah tetap mendapat 404 sebelum laporan diteruskan (forwarded).
        $this->apiJson('GET', "/reports/{$reportId}", [], $otherCitizenCookies)->assertOk();
        $this->apiJson('GET', "/reports/{$reportId}/pdf", [], $otherCitizenCookies)->assertForbidden();
        $this->apiJson('POST', "/reports/{$reportId}/cancel", [], $otherCitizenCookies)->assertForbidden();
        $this->apiJson('GET', "/reports/{$reportId}", [], $govCookies)->assertNotFound();
        $this->apiJson('GET', "/gov/reports/{$reportId}", [], $govCookies)->assertNotFound();
    }
}
