<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Models\ActionItem;
use App\Modules\CallTranscript\Models\Call;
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
                'latitude' => -7.257472,
                'longitude' => 112.752088,
                'location' => 'Jalan Merdeka, Surabaya',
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

        // 8. Verifikasi jadwal, audit log perubahan jadwal, PDF, riwayat status, notifikasi, dan statistik lintas peran
        $this->apiJson('GET', "/reports/{$reportId}/schedule", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.target_end_date', $adjustedEndDate)
            ->assertJsonPath('data.executor_name', 'PT Karya Infrastruktur Nusantara')
            ->assertJsonCount(1, 'data.changes')
            ->assertJsonPath('data.changes.0.old_target_end_date', $initialEndDate)
            ->assertJsonPath('data.changes.0.new_target_end_date', $adjustedEndDate)
            ->assertJsonPath('data.changes.0.reason', 'Penambahan waktu pengeringan beton karena prakiraan hujan lebat.')
            ->assertJsonPath('data.changes.0.changed_by.name', 'Dinas PU Kota');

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
                'latitude' => -7.265412,
                'longitude' => 112.742511,
                'location' => 'Jalan Sudirman, Surabaya',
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
                'latitude' => -7.245891,
                'longitude' => 112.737822,
                'location' => 'Depan Pasar Turi, Surabaya',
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
                'latitude' => -7.275619,
                'longitude' => 112.741928,
                'location' => 'Jalan Melati, Surabaya',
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
                'latitude' => -7.281945,
                'longitude' => 112.795321,
                'location' => 'Jalan Mulyorejo, Surabaya',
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

    public function test_full_hotline_to_scheduled_workflow_without_leaking_caller_phone(): void
    {
        $admin = User::factory()->admin()->create([
            'name' => 'Admin Hotline',
            'email' => 'admin.hotline.e2e@benahi.test',
            'password' => self::PASSWORD,
        ]);

        $government = User::factory()->government()->create([
            'name' => 'Dinas Perhubungan',
            'email' => 'gov.hotline.e2e@benahi.test',
            'password' => self::PASSWORD,
        ]);

        $citizen = User::factory()->create([
            'name' => 'Warga Pemantau',
            'email' => 'warga.hotline.e2e@benahi.test',
            'password' => self::PASSWORD,
        ]);

        $rawPhone = '+6281298765432';

        $call = Call::factory()->done()->create([
            'phone_number' => $rawPhone,
            'category' => CallCategory::FacilityReport,
            'suggested_title' => 'Lampu lalu lintas padam di Simpang Lima',
            'summary' => "- Penelepon melaporkan lampu lalu lintas mati sejak pagi.\n- Berpotensi menimbulkan kemacetan dan kecelakaan.",
            'suggested_tags' => ['lampu-jalan', 'lalu-lintas'],
        ]);

        $adminCookies = $this->loginCookies($admin->email);
        $govCookies = $this->loginCookies($government->email);
        $citizenCookies = $this->loginCookies($citizen->email);

        // 1. Admin melihat daftar panggilan hotline dengan nomor penelepon tersamarkan
        $listResponse = $this->apiJson('GET', '/admin/calls', [], $adminCookies)->assertOk();
        $this->assertStringNotContainsString($rawPhone, (string) $listResponse->getContent());
        $listResponse->assertJsonFragment(['id' => $call->id, 'phone_number' => '+62812****5432']);

        // 2. Admin mengonversi panggilan hotline menjadi laporan (langsung admin_review tanpa foto)
        $convertResponse = $this->apiJson('POST', "/admin/calls/{$call->id}/report", [
            'title' => 'Lampu lalu lintas padam di Simpang Lima',
            'description' => 'Lampu lalu lintas mati total sejak pukul 07.00 WIB berdasarkan laporan hotline warga.',
            'tags' => ['lampu-jalan', 'lalu-lintas'],
            'location' => 'Simpang Lima, Surabaya',
        ], $adminCookies)
            ->assertCreated()
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.reporter.id', $admin->id)
            ->assertJsonCount(0, 'data.photos');

        $reportId = (int) $convertResponse->json('data.id');
        $reportCode = (string) $convertResponse->json('data.code');

        // Konversi kedua untuk panggilan yang sama ditolak 409
        $this->apiJson('POST', "/admin/calls/{$call->id}/report", [], $adminCookies)
            ->assertStatus(409);

        // 3. Admin melihat laporan di antrean, menyetujui, lalu meneruskan ke pemerintah
        $this->apiJson('GET', '/admin/reports/queue', [], $adminCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $this->apiJson('POST', "/admin/reports/{$reportId}/approve", [
            'note' => 'Laporan hotline valid, disetujui untuk diteruskan.',
        ], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->apiJson('POST', "/admin/reports/{$reportId}/forward", [], $adminCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'forwarded');

        // 4. Pemerintah menyetujui dengan tanda tangan digital (PDF valid meski tanpa foto) dan menjadwalkan
        $govQueueResponse = $this->apiJson('GET', '/gov/reports/queue', [], $govCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $this->apiMultipart(
            'POST',
            "/gov/reports/{$reportId}/approve",
            [
                'signer_name' => 'Drs. Hendra Wijaya',
                'signer_title' => 'Kepala Dinas Perhubungan',
            ],
            [
                'signature' => UploadedFile::fake()->image('ttd-dishub.png', 280, 110),
            ],
            $govCookies,
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'gov_approved');

        $approval = GovApproval::query()->where('report_id', $reportId)->firstOrFail();
        Storage::disk('public')->assertExists($approval->document_path);
        $this->assertSame(
            hash('sha256', (string) Storage::disk('public')->get($approval->document_path)),
            $approval->document_hash,
        );

        $startDate = now('Asia/Jakarta')->addDays(1)->toDateString();
        $initialEndDate = now('Asia/Jakarta')->addDays(4)->toDateString();
        $adjustedEndDate = now('Asia/Jakarta')->addDays(6)->toDateString();

        $this->apiJson('POST', "/gov/reports/{$reportId}/schedule", [
            'start_date' => $startDate,
            'target_end_date' => $initialEndDate,
            'executor_name' => 'UPT Penerangan & Lalu Lintas',
            'note' => 'Penggantian panel kontrol lampu lalu lintas.',
        ], $govCookies)
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled');

        $this->apiJson('PATCH', "/gov/reports/{$reportId}/schedule", [
            'start_date' => $startDate,
            'target_end_date' => $adjustedEndDate,
            'reason' => 'Menunggu pengiriman komponen kontroler cadangan.',
        ], $govCookies)
            ->assertOk()
            ->assertJsonPath('data.schedule.target_end_date', $adjustedEndDate);

        // 5. Verifikasi status akhir, riwayat status tanpa ai_validation (sumber hotline), dan privasi nomor penelepon
        $publicReportResponse = $this->apiJson('GET', "/reports/{$reportId}", [], $citizenCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonCount(0, 'data.photos');

        $feedResponse = $this->apiJson('GET', '/feed', [], $citizenCookies)
            ->assertOk()
            ->assertJsonFragment(['id' => $reportId, 'code' => $reportCode]);

        $govDetailResponse = $this->apiJson('GET', "/gov/reports/{$reportId}", [], $govCookies)
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled');

        $historyResponse = $this->apiJson('GET', "/reports/{$reportId}/history", [], $citizenCookies)
            ->assertOk();

        $transitions = array_map(
            fn (array $item): string => ($item['from_status'] ?? 'null').'->'.$item['to_status'],
            $historyResponse->json('data'),
        );

        $this->assertSame([
            'null->admin_review',
            'admin_review->approved',
            'approved->forwarded',
            'forwarded->gov_approved',
            'gov_approved->scheduled',
        ], $transitions);

        $this->assertStringContainsStringIgnoringCase('hotline', (string) ($historyResponse->json('data.0.note') ?? ''));

        $pdfResponse = $this->apiJson('GET', "/reports/{$reportId}/pdf", [], $govCookies)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        foreach ([$publicReportResponse, $feedResponse, $govQueueResponse, $govDetailResponse, $historyResponse, $pdfResponse] as $response) {
            $body = (string) $response->getContent();
            $this->assertStringNotContainsString($rawPhone, $body);
            $this->assertStringNotContainsString('98765432', $body);
        }
    }

    public function test_rbac_isolation_blocks_citizen_and_government_from_all_admin_calls_and_reports_endpoints(): void
    {
        $citizen = User::factory()->create(['password' => self::PASSWORD]);
        $government = User::factory()->government()->create(['password' => self::PASSWORD]);

        $call = Call::factory()->done()->create();
        $actionItem = ActionItem::query()->create([
            'call_id' => $call->id,
            'position' => 1,
            'description' => 'Verifikasi lokasi pengaduan',
        ]);
        $report = Report::factory()->create();

        // Tanpa autentikasi ditolak 401
        $this->apiJson('GET', '/admin/calls')->assertUnauthorized();
        $this->apiJson('GET', '/admin/calls/action-items')->assertUnauthorized();
        $this->apiJson('GET', '/admin/reports/queue')->assertUnauthorized();

        $citizenCookies = $this->loginCookies($citizen->email);
        $govCookies = $this->loginCookies($government->email);

        $endpoints = [
            ['GET', '/admin/calls', []],
            ['GET', "/admin/calls/{$call->id}", []],
            ['GET', "/admin/calls/{$call->id}/audio", []],
            ['POST', "/admin/calls/{$call->id}/report", ['title' => 'Coba konversi']],
            ['POST', "/admin/calls/{$call->id}/retry", []],
            ['PATCH', "/admin/calls/{$call->id}/speakers", []],
            ['DELETE', "/admin/calls/{$call->id}", []],
            ['GET', '/admin/calls/action-items', []],
            ['PATCH', "/admin/calls/action-items/{$actionItem->id}", ['done' => true]],
            ['GET', '/admin/reports/queue', []],
            ['GET', '/admin/reports/history', []],
            ['GET', "/admin/reports/{$report->id}", []],
            ['POST', "/admin/reports/{$report->id}/approve", []],
            ['POST', "/admin/reports/{$report->id}/reject", ['reason_category' => 'spam']],
            ['POST', "/admin/reports/{$report->id}/forward", []],
            ['GET', '/admin/stats', []],
        ];

        foreach ([$citizenCookies, $govCookies] as $cookies) {
            foreach ($endpoints as [$method, $uri, $payload]) {
                $this->apiJson($method, $uri, $payload, $cookies)->assertForbidden();
            }
        }
    }

    public function test_cross_domain_cookie_attributes_xsrf_header_exposure_and_healthcheck(): void
    {
        $this->get('/up')->assertOk();

        config([
            'session.same_site' => 'none',
            'session.secure' => false,
            'session.partitioned' => true,
        ]);

        $user = User::factory()->create(['password' => self::PASSWORD]);

        $loginResponse = $this->apiJson('POST', '/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertOk();

        $accessCookie = $loginResponse->getCookie('access_token', false);
        $xsrfCookie = $loginResponse->getCookie('XSRF-TOKEN', false);

        $this->assertNotNull($accessCookie);
        $this->assertNotNull($xsrfCookie);
        $this->assertSame('none', $accessCookie->getSameSite());
        $this->assertTrue($accessCookie->isSecure());
        $this->assertTrue($accessCookie->isHttpOnly());
        $this->assertTrue($accessCookie->isPartitioned());
        $this->assertSame('none', $xsrfCookie->getSameSite());
        $this->assertTrue($xsrfCookie->isSecure());
        $this->assertFalse($xsrfCookie->isHttpOnly());
        $this->assertSame((string) $xsrfCookie->getValue(), (string) $loginResponse->headers->get('X-XSRF-TOKEN'));

        $meResponse = $this->apiJson('GET', '/auth/me', [], [
            'access_token' => (string) $accessCookie->getValue(),
            'XSRF-TOKEN' => (string) $xsrfCookie->getValue(),
        ])->assertOk();

        $this->assertSame((string) $xsrfCookie->getValue(), (string) $meResponse->headers->get('X-XSRF-TOKEN'));
    }
}
