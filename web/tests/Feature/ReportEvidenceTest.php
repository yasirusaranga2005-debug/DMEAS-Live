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
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportEvidenceTest extends TestCase
{
    use RefreshDatabase;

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
        Notification::fake();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ReportingLookupSeeder::class]);
    }

    private function account(string $code): User
    {
        return Role::where('code', $code)->sole()->users()->create([
            'name' => 'Test reporter',
            'email' => uniqid($code).'@example.test',
            'password' => bin2hex(random_bytes(20)),
        ])->fresh();
    }

    private function draft(User $user): array
    {
        $page = $this->actingAs($user)->get('/reports/create')->assertOk()
            ->assertSee('evidence-picker')->assertSee('Submit report')->assertSee('Use my location')->assertSee('Preview report');
        return [
            'submission_token' => $page->viewData('submissionToken'),
            'district_id' => District::where('name', 'Colombo')->sole()->id,
            'category_id' => DisasterCategory::where('name', 'Flood')->sole()->id,
            'title' => 'Test flood in a sample area',
            'description' => 'Synthetic test only',
            'landmark' => 'Test road',
            'severity' => 'High',
            'latitude' => '6.900001',
            'longitude' => '79.850002',
            'occurred_at' => '2020-05-06T02:20',
        ];
    }

    // Embedded, generated samples keep the tests independent of GD, ffmpeg and network access.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAMAAAADCAIAAADZSiLoAAAAF0lEQVQI12NU9q9gYGBgYGBgYoABBAsAGbsA8C7/yQoAAAAA'
        .'SUVORK5CYII=';
    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAQDAwMDAgQDAwMEBAQFBgoGBgUFBgwICQcKDgwPDg4MDQ0PERYTDxAVEQ0NExoT'
        .'FRcYGRkZDxIbHRsYHRYYGRj/2wBDAQQEBAYFBgsGBgsYEA0QGBgYGBgYGBgYGBgYGBgYGBgYGBgYGBgYGBgYGBgYGBgYGBgY'
        .'GBgYGBgYGBgYGBgYGBj/wAARCAADAAMDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAA'
        .'AAAAAAAA/8QAFAEBAAAAAAAAAAAAAAAAAAAABv/EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAMAwEAAhEDEQA/AIaAcBr/2Q==';
    private const WEBP = 'UklGRjoAAABXRUJQVlA4IC4AAADQAQCdASoDAAMAAMASJZgCdLoB+AADsAD++xnL/0mzxNnibPkkf/PzL5RV7bAA';
    private const MP4 = 'AAAAHGZ0eXBpc29tAAACAGlzb21pc28ybXA0MQAAAwttb292AAAAbG12aGQAAAAAAAAAAAAAAAAAAAPoAAAA+gABAAABAAAA'
        .'AAAAAAAAAAAAAQAAAAAAAAAAAAAAAAAAAAEAAAAAAAAAAAAAAAAAAEAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAC'
        .'AAACWnRyYWsAAABcdGtoZAAAAAMAAAAAAAAAAAAAAAEAAAAAAAAA+gAAAAAAAAAAAAAAAAAAAAAAAQAAAAAAAAAAAAAAAAAA'
        .'AAEAAAAAAAAAAAAAAAAAAEAAAAAAIAAAACAAAAAAACRlZHRzAAAAHGVsc3QAAAAAAAAAAQAAAPoAAAAAAAEAAAAAAdJtZGlh'
        .'AAAAIG1kaGQAAAAAAAAAAAAAAAAAAEAAAAAQAFXEAAAAAAAtaGRscgAAAAAAAAAAdmlkZQAAAAAAAAAAAAAAAFZpZGVvSGFu'
        .'ZGxlcgAAAAF9bWluZgAAABR2bWhkAAAAAQAAAAAAAAAAAAAAJGRpbmYAAAAcZHJlZgAAAAAAAAABAAAADHVybCAAAAABAAAB'
        .'PXN0YmwAAADZc3RzZAAAAAAAAAABAAAAyW1wNHYAAAAAAAAAAQAAAAAAAAAAAAAAAAAAAAAAIAAgAEgAAABIAAAAAAAAAAEK'
        .'TGF2YyBtcGVnNAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAY//8AAABPZXNkcwAAAAADgICAPgABAASAgIAwIBEAAAAAAw1AAAAE'
        .'QAWAgIAeAAABsAEAAAG1iRMAAAEAAAABIADEjYgAJQEEBBRDBoCAgAECAAAAEHBhc3AAAAABAAAAAQAAABRidHJ0AAAAAAAD'
        .'DUAAAARAAAAAGHN0dHMAAAAAAAAAAQAAAAEAABAAAAAAHHN0c2MAAAAAAAAAAQAAAAEAAAABAAAAAQAAABRzdHN6AAAAAAAA'
        .'ACIAAAABAAAAFHN0Y28AAAAAAAAAAQAAAzcAAAA9dWR0YQAAADVtZXRhAAAAAAAAACFoZGxyAAAAAAAAAABtZGlyYXBwbAAA'
        .'AAAAAAAAAAAAAAhpbHN0AAAACGZyZWUAAAAqbWRhdAAAAbMAEAcAAAG2EwKMJLbDQKo22/cAAMJGElthoFUbbfs=';

    private function photo(string $name = 'sample.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG, true));
    }

    private function submit(array $fields, array $files, ?int $count = null)
    {
        return $this->post('/reports', $fields + [
            'evidence_count' => $count ?? count($files),
            'evidence' => $files,
        ], ['Accept' => 'application/json']);
    }

    private function assertNothingSaved(): void
    {
        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('status_events', 0);
        $this->assertDatabaseCount('incident_media', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('incident-evidence'));
    }

    public function test_photo_and_video_keep_original_bytes_and_private_storage_keys(): void
    {
        $fields = $this->draft($this->account('civilian'));
        $clip = UploadedFile::fake()->createWithContent('scene.mp4', base64_decode(self::MP4, true));
        $response = $this->submit($fields, [$this->photo(), $clip])->assertCreated()
            ->assertJsonPath('evidence_count', 2)->assertJsonPath('duplicate', false);
        $incident = Incident::sole();
        $folder = 'incident-evidence/'.$incident->reference;
        $this->assertSame($incident->reference, $response->json('reference'));
        $this->assertSame('Reported', $incident->latestStatus->status);
        $this->assertDatabaseCount('incident_media', 2);
        $this->assertCount(2, Storage::disk('local')->allFiles('incident-evidence'));

        foreach (['image/png' => self::PNG, 'video/mp4' => self::MP4] as $mime => $contents) {
            $media = $incident->media()->where('mime_type', $mime)->sole();
            $filename = $mime === 'image/png' ? '01-photo.png' : '02-video.mp4';
            $this->assertSame($folder.'/'.$filename, $media->storage_key);
            $this->assertSame($incident->id, $media->incident_id);
            $this->assertNotNull($media->id);
            $this->assertNotNull($media->created_at);
            $bytes = base64_decode($contents, true);
            $this->assertSame($bytes, Storage::disk('local')->get($media->storage_key));
            $this->assertSame(hash('sha256', $bytes), $media->sha256);
            $response->assertDontSee($media->storage_key)->assertDontSee($media->sha256);
        }
        Notification::assertNothingSent();
    }

    public function test_three_supported_photo_formats_are_stored_on_one_report(): void
    {
        $fields = $this->draft($this->account('civilian'));
        $this->submit($fields, [
            $this->photo(),
            UploadedFile::fake()->createWithContent('scene.JPEG', base64_decode(self::JPEG, true)),
            UploadedFile::fake()->createWithContent('close-up.webp', base64_decode(self::WEBP, true)),
        ])->assertCreated()->assertJsonPath('evidence_count', 3);

        $this->assertSame(['image/jpeg', 'image/png', 'image/webp'],
            Incident::sole()->media()->orderBy('mime_type')->pluck('mime_type')->all());
        $folder = 'incident-evidence/'.Incident::sole()->reference;
        $this->assertSame([
            $folder.'/01-photo.png', $folder.'/02-photo.jpg', $folder.'/03-photo.webp',
        ], Storage::disk('local')->allFiles($folder));
        $this->assertDatabaseCount('status_events', 1);
    }

    public function test_separate_reports_keep_separate_folders_and_number_in_upload_order(): void
    {
        $user = $this->account('civilian');
        $folders = [];
        for ($i = 0; $i < 2; $i++) {
            $clip = UploadedFile::fake()->createWithContent('scene.mp4', base64_decode(self::MP4, true));
            $response = $this->submit($this->draft($user), [
                $clip, $this->photo('original-name.png'),
                UploadedFile::fake()->createWithContent('other.jpeg', base64_decode(self::JPEG, true)),
            ])->assertCreated();
            $folder = 'incident-evidence/'.$response->json('reference');
            $folders[] = $folder;
            $this->assertSame([
                $folder.'/01-video.mp4', $folder.'/02-photo.png', $folder.'/03-photo.jpg',
            ], Storage::disk('local')->allFiles($folder));
        }

        $this->assertNotSame($folders[0], $folders[1]);
        $this->assertDatabaseCount('incident_media', 6);
        $this->assertCount(6, Storage::disk('local')->allFiles('incident-evidence'));
    }

    public function test_no_empty_report_folder_and_old_flat_file_and_row_stay_unchanged(): void
    {
        $user = $this->account('civilian');
        $this->postJson('/reports', $this->draft($user))->assertCreated();
        $this->assertSame([], Storage::disk('local')->allDirectories('incident-evidence'));

        $key = 'incident-evidence/b25b2192-2f7a-4c4c-96b6-749c6d237711.png';
        $bytes = base64_decode(self::PNG, true);
        Storage::disk('local')->put($key, $bytes, 'private');
        DB::table('incident_media')->insert([
            'incident_id' => Incident::sole()->id, 'storage_key' => $key,
            'mime_type' => 'image/png', 'sha256' => hash('sha256', $bytes), 'created_at' => now('UTC'),
        ]);
        $before = IncidentMedia::sole()->getRawOriginal();
        $this->submit($this->draft($user), [$this->photo()])->assertCreated();

        $this->assertSame($before, IncidentMedia::findOrFail($before['id'])->getRawOriginal());
        $this->assertSame($bytes, Storage::disk('local')->get($key));
        $this->assertCount(1, Storage::disk('local')->allDirectories('incident-evidence'));
    }

    public function test_pre_existing_folder_is_never_overwritten_or_removed(): void
    {
        $fields = $this->draft($this->account('officer'));
        [, $reference] = explode('|', Crypt::decryptString($fields['submission_token']), 2);
        $key = 'incident-evidence/'.$reference.'/01-photo.png';
        Storage::disk('local')->put($key, 'previous upload', 'private');
        $this->submit($fields, [$this->photo()])->assertServerError();
        $this->assertSame('previous upload', Storage::disk('local')->get($key));
        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('incident_media', 0);
    }

    public function test_retry_keeps_original_receipt_and_one_copy_of_the_evidence(): void
    {
        $fields = $this->draft($this->account('officer'));
        $first = $this->submit($fields, [$this->photo()])->assertCreated();
        $key = IncidentMedia::sole()->storage_key;
        $this->submit($fields, [$this->photo()])->assertOk()
            ->assertJsonPath('reference', $first->json('reference'))
            ->assertJsonPath('evidence_count', 1)->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseCount('status_events', 1);
        $this->assertDatabaseCount('incident_media', 1);
        $this->assertSame([$key], Storage::disk('local')->allFiles('incident-evidence'));
    }

    public function test_invalid_files_and_incomplete_video_fail_the_whole_submission(): void
    {
        $fields = $this->draft($this->account('civilian'));
        $text = UploadedFile::fake()->createWithContent('fake.jpg', 'Sample text, not a photo');
        $clip = UploadedFile::fake()->createWithContent('cut.mp4', substr(base64_decode(self::MP4), 0, 128));
        foreach ([$text, $this->photo('wrong.jpg'), $clip] as $invalid) {
            $this->submit($fields, [$this->photo(), $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors('evidence');
            $this->assertNothingSaved();
        }
    }

    public function test_duplicate_content_and_missing_or_excess_files_are_rejected(): void
    {
        $fields = $this->draft($this->account('civilian'));
        $this->submit($fields, [$this->photo(), $this->photo('copy.png')])->assertJsonValidationErrors('evidence');
        $this->submit($fields, [$this->photo()], 2)->assertJsonValidationErrors('evidence');
        $this->submit($fields, array_fill(0, 4, $this->photo()))->assertJsonValidationErrors('evidence');
        $this->assertNothingSaved();
    }

    public function test_guest_cannot_save_evidence(): void
    {
        $this->submit([], [$this->photo()])->assertUnauthorized();
        $this->assertNothingSaved();
    }

    public function test_failed_event_insert_removes_uploaded_files_and_all_new_rows(): void
    {
        $fields = $this->draft($this->account('officer'));
        DB::statement("CREATE TRIGGER evidence_event_failure BEFORE INSERT ON status_events
            BEGIN SELECT RAISE(ABORT, 'simulated event failure'); END");
        $this->submit($fields, [$this->photo()])->assertServerError();
        $this->assertNothingSaved();
        $this->assertSame([], Storage::disk('local')->allDirectories('incident-evidence'));
        DB::statement('DROP TRIGGER evidence_event_failure');
        $this->submit($fields, [$this->photo()])->assertCreated()->assertJsonPath('evidence_count', 1);
        $this->assertDatabaseCount('incident_media', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('incident-evidence'));
    }
}
