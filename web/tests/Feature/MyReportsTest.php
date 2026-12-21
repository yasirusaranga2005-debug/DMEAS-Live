<?php

namespace Tests\Feature;

use App\Models\DisasterCategory;
use App\Models\District;
use App\Models\Incident;
use App\Models\IncidentMedia;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReportingLookupSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MyReportsTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Only use the in-memory SQLite test database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ReportingLookupSeeder::class]);
    }

    private function member(string $role = 'civilian'): User
    {
        return Role::whereCode($role)->sole()->users()->create([
            'name' => 'Test reporter', 'email' => uniqid('reporter').'@example.test',
            'password' => bin2hex(random_bytes(20)),
        ])->fresh();
    }

    private function report(User $user, string $title = 'Water across the main road'): Incident
    {
        $id = DB::table('incidents')->insertGetId([
            'reference' => 'DMEAS-'.strtoupper((string) Str::ulid()),
            'reporter_id' => $user->id,
            'district_id' => District::whereName('Galle')->sole()->id,
            'category_id' => DisasterCategory::whereName('Flood')->sole()->id,
            'title' => $title, 'severity' => 'Medium',
            'description' => 'Water is covering both lanes near the bus station.',
            'latitude' => '6.031000', 'longitude' => '80.210000', 'landmark' => 'Bus station',
            'reported_at' => '2026-12-20 19:00:00', 'occurred_at' => '2026-12-20 18:10:00',
        ]);
        $report = Incident::findOrFail($id);
        $this->event($report, 1, 'Reported', '2026-12-20 19:00:00');
        return $report;
    }

    private function event(Incident $report, int $sequence, string $status, string $utc): void
    {
        DB::table('status_events')->insert([
            'incident_id' => $report->id, 'actor_id' => $report->reporter_id,
            'sequence_no' => $sequence, 'status' => $status,
            'note' => 'Internal note for authorised staff only', 'recorded_at' => $utc,
        ]);
    }

    private function attach(Incident $report, bool $old = false, bool $video = false): IncidentMedia
    {
        $path = $old ? Str::uuid().'.png' : $report->reference.($video ? '/01-video.mp4' : '/01-photo.png');
        $bytes = $video ? 'range-test-bytes' : base64_decode(self::PNG);
        $key = 'incident-evidence/'.$path;
        Storage::disk('local')->put($key, $bytes, 'private');
        $id = DB::table('incident_media')->insertGetId([
            'incident_id' => $report->id, 'storage_key' => $key,
            'mime_type' => $video ? 'video/mp4' : 'image/png',
            'sha256' => hash('sha256', $bytes), 'created_at' => now('UTC'),
        ]);
        return IncidentMedia::findOrFail($id);
    }

    private function poll(Incident $report): string
    {
        return '/my-reports/status?refs[]='.$report->reference;
    }

    private function url(Incident $report, IncidentMedia $file): string
    {
        return '/my-reports/'.$report->reference.'/evidence/'.$file->id;
    }

    public function test_guest_is_denied_and_empty_account_has_no_reports(): void
    {
        $report = $this->report($this->member());
        $file = $this->attach($report);
        $this->get('/my-reports')->assertRedirect('/login');
        $this->getJson($this->poll($report))->assertUnauthorized();
        $this->getJson($this->url($report, $file))->assertUnauthorized();
        $this->actingAs($this->member())->get('/my-reports')
            ->assertOk()->assertSee('No reports yet')->assertDontSee($report->reference);
    }

    public function test_both_reporting_roles_only_see_their_own_incidents_and_local_time(): void
    {
        $another = $this->report($this->member(), 'Another account report');
        foreach (['civilian', 'officer'] as $role) {
            $this->flushSession();
            $owner = $this->member($role);
            $own = $this->report($owner);
            $response = $this->actingAs($owner)->get('/my-reports')->assertOk()
                ->assertSee($own->reference)->assertSee('21 Dec 2026, 00:30')
                ->assertSee('20 Dec 2026, 23:40')->assertSee('No files attached')
                ->assertDontSee($another->reference)->assertDontSee('Another account report')
                ->assertDontSee('Internal note');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
    }

    public function test_status_refresh_uses_sequence_and_exposes_no_private_notes(): void
    {
        $owner = $this->member();
        $own = $this->report($owner);
        $this->actingAs($owner)->getJson($this->poll($own))->assertOk()
            ->assertJsonCount(1, 'reports.'.$own->reference);
        $this->event($own, 3, 'Emergency Response Dispatched', '2026-12-20 19:10:00');
        $this->event($own, 2, 'Under Investigation', '2026-12-20 19:12:00');
        $result = $this->getJson($this->poll($own))->assertOk()->assertExactJson([
            'reports' => [$own->reference => [
                ['status' => 'Reported', 'at' => '21 Dec 2026, 00:30'],
                ['status' => 'Under Investigation', 'at' => '21 Dec 2026, 00:42'],
                ['status' => 'Emergency Response Dispatched', 'at' => '21 Dec 2026, 00:40'],
            ]],
        ]);
        $this->assertTrue($result->headers->hasCacheControlDirective('no-store'));
        $this->get('/my-reports')->assertSee('data-state="Emergency Response Dispatched"', false);
        $this->assertDatabaseCount('status_events', 3);
    }

    public function test_other_reporters_and_mixed_references_cannot_access_status_or_files(): void
    {
        $owner = $this->member();
        $private = $this->report($owner);
        $file = $this->attach($private);
        $other = $this->member('officer');
        $second = $this->report($other);
        $this->actingAs($other)->getJson($this->poll($private))->assertNotFound();
        $this->getJson($this->poll($second).'&refs[]='.$private->reference)->assertNotFound();
        $this->get($this->url($private, $file))->assertNotFound();
        $this->get($this->url($second, $file))->assertNotFound();
        $this->flushSession();
        $third = $this->report($owner);
        $this->actingAs($owner)->get($this->url($third, $file))->assertNotFound();
    }

    public function test_inactive_accounts_admin_and_responder_are_blocked_on_all_three_routes(): void
    {
        $owner = $this->member();
        $own = $this->report($owner);
        $file = $this->attach($own);
        $owner->active = false;
        $owner->save();
        foreach ([$owner, $this->member('admin'), $this->member('responder')] as $member) {
            $this->flushSession();
            $this->actingAs($member)->get('/my-reports')->assertForbidden();
            $this->getJson($this->poll($own))->assertForbidden();
            $this->get($this->url($own, $file))->assertForbidden();
        }
    }

    public function test_previous_uuid_and_current_folder_files_are_private_and_readable(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);
        foreach ([true, false] as $old) {
            $report = $this->report($owner);
            $file = $this->attach($report, $old);
            $url = $this->url($report, $file);
            $this->get('/my-reports')->assertSee($url, false)->assertDontSee('incident-evidence/')
                ->assertDontSee($file->sha256)->assertDontSee($file->storage_key);
            $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertTrue($r->headers->hasCacheControlDirective('private'));
            $this->assertTrue($r->headers->hasCacheControlDirective('no-store'));
            /** @var BinaryFileResponse $binaryResponse */
            $binaryResponse = $r->baseResponse;

            $this->assertInstanceOf(BinaryFileResponse::class, $binaryResponse);

            $this->assertSame(
                $file->sha256,
            hash_file('sha256', $binaryResponse->getFile()->getPathname())
        );
        }
    }

    public function test_new_upload_is_listed_and_the_reporter_can_view_the_original_file(): void
    {
        $owner = $this->member();
        $token = $this->actingAs($owner)->get('/reports/create')->assertOk()->viewData('submissionToken');
        $bytes = base64_decode(self::PNG, true);
        $receipt = $this->post('/reports', [
            'submission_token' => $token,
            'category_id' => DisasterCategory::whereName('Flood')->sole()->id,
            'district_id' => District::whereName('Galle')->sole()->id,
            'title' => 'Test flood near the railway',
            'severity' => 'Medium', 'description' => 'Synthetic upload for the test database.',
            'latitude' => '6.031000', 'longitude' => '80.210000',
            'evidence_count' => 1,
            'evidence' => [UploadedFile::fake()->createWithContent('sample.png', $bytes)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $report = Incident::sole();
        $this->assertSame($receipt->json('reference'), $report->reference);
        $url = $this->url($report, $report->media()->sole());
        $this->get('/my-reports')->assertOk()->assertSee($report->reference)->assertSee($url, false);
        $response = $this->get($url)->assertOk();
        /** @var BinaryFileResponse $binaryResponse */
        $binaryResponse = $response->baseResponse;

        $this->assertInstanceOf(BinaryFileResponse::class, $binaryResponse);

        $this->assertSame(
            $bytes,
            file_get_contents($binaryResponse->getFile()->getPathname())
        );
    }

    public function test_video_viewer_supports_seeking(): void
    {
        $owner = $this->member();
        $report = $this->report($owner);
        $file = $this->attach($report, false, true);
        $this->actingAs($owner)->get($this->url($report, $file), ['Range' => 'bytes=0-3'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/16')
            ->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_missing_changed_or_wrong_folder_evidence_is_not_served(): void
    {
        $owner = $this->member();
        $report = $this->report($owner);
        $file = $this->attach($report);
        $url = $this->url($report, $file);
        Storage::disk('local')->put($file->storage_key, 'changed');
        $this->actingAs($owner)->get($url)->assertStatus(409);
        Storage::disk('local')->delete($file->storage_key);
        $this->get($url)->assertNotFound();
        $other = $this->attach($this->report($this->member()));
        $file->storage_key = dirname($other->storage_key).'/02-photo.png';
        Storage::disk('local')->put($file->storage_key, base64_decode(self::PNG), 'private');
        $file->save();
        $this->get($url)->assertNotFound();
        $file->storage_key = $other->storage_key.'/../01-photo.png';
        $file->save();
        $this->get($url)->assertNotFound();
    }

    public function test_page_size_and_poll_input_are_bounded(): void
    {
        $user = $this->member();
        $reports = [];
        foreach (range(1, 7) as $i) {
            $reports[] = $this->report($user, 'Sample report '.$i);
        }
        $this->actingAs($user)->get('/my-reports')->assertSee('Sample report 7')
            ->assertDontSee('Sample report 1')->assertSee('Older reports');
        $this->get('/my-reports?page=2')->assertSee('Sample report 1')->assertDontSee('Sample report 7');
        $this->getJson('/my-reports/status?refs[]=bad')->assertUnprocessable();
        $this->getJson('/my-reports/status?'.http_build_query(['refs' => array_column($reports, 'reference')]))
            ->assertUnprocessable();
    }
}
