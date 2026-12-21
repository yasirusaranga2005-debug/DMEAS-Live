<?php

namespace Tests\Feature;

use App\Models\DisasterCategory;
use App\Models\District;
use App\Models\Incident;
use App\Models\Role;
use App\Models\StatusEvent;
use App\Models\User;
use Database\Seeders\ReportingLookupSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportSubmissionTest extends TestCase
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
            ->assertSee('Submit report')->assertSee('Use my location')->assertSee('Preview report');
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

    public static function reportingRoles(): array
    {
        return [['civilian'], ['officer']];
    }

    #[DataProvider('reportingRoles')]
    public function test_submits_one_incident_with_server_controlled_fields(string $role): void
    {
        $user = $this->account($role);
        $payload = $this->draft($user) + [
            'reference' => 'FAKE', 'reporter_id' => 999, 'actor_id' => 999,
            'reported_at' => '2015-01-01', 'status' => 'Verified', 'sequence_no' => 87,
        ];
        $result = $this->post('/reports', $payload, ['Accept' => 'application/json']);
        $result->assertCreated()->assertJsonPath('duplicate', false);
        $this->assertMatchesRegularExpression('/^DMEAS-[A-Z0-9]{26}$/', $result->json('reference'));
        $this->assertTrue($result->headers->hasCacheControlDirective('no-store'));
        $incident = Incident::sole();
        $this->assertSame($user->id, $incident->reporter_id);
        $this->assertSame($result->json('reference'), $incident->reference);
        $this->assertSame($payload['title'], $incident->title);
        $this->assertSame($payload['latitude'], $incident->latitude);
        $this->assertSame($payload['longitude'], $incident->longitude);
        $this->assertSame('2020-05-05 20:50:00', $incident->occurred_at->format('Y-m-d H:i:s'));
        $this->assertTrue($incident->reported_at->isToday());
        $event = StatusEvent::sole();
        $this->assertSame(1, $event->sequence_no);
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame($incident->id, $event->incident_id);
        $this->assertSame('Reported', $incident->latestStatus->status);
        $this->assertSame($event->getRawOriginal('recorded_at'), $incident->getRawOriginal('reported_at'));
        $this->assertDatabaseCount('incident_media', 0);
        Notification::assertNothingSent();
    }

    public function test_retry_returns_the_original_receipt_once_and_new_form_gets_new_reference(): void
    {
        $user = $this->account('civilian');
        $data = $this->draft($user);
        $data['landmark'] = '';
        $data['occurred_at'] = '';
        $first = $this->postJson('/reports', $data)->assertCreated();
        $this->postJson('/reports', $data)->assertOk()->assertJsonPath('duplicate', true)
            ->assertJsonPath('reference', $first->json('reference'));
        $altered = $data;
        $altered['title'] = 'Rain';
        $this->postJson('/reports', $altered)->assertOk()->assertJsonPath('duplicate',true);
        $this->assertDatabaseCount('status_events', 1);
        $one = Incident::sole();
        $this->assertNull($one->landmark);
        $this->assertNull($one->occurred_at);
        $this->assertSame($data['title'], $one->title);
        $other = $this->postJson('/reports', $this->draft($user))->assertCreated();
        $this->assertNotSame($first->json('reference'), $other->json('reference'));
        $this->assertDatabaseCount('incidents', 2);
        $this->assertDatabaseCount('status_events', 2);
    }

    public function test_invalid_data_is_rejected_then_correctable(): void
    {
        $data = $this->draft($this->account('civilian'));
        $bad = [
            'severity' => 'Extreme', 'title' => '   ', 'description' => '  ',
            'latitude' => '90.000001', 'longitude' => '-180.000001',
            'occurred_at' => '2024-02-30T07:00', 'landmark' => str_repeat('a', 256),
        ];
        $this->postJson('/reports', $bad + $data)->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($bad));
        $this->postJson('/reports', ['latitude' => '7.0123456', 'longitude'=>'1e2']+$data)
            ->assertJsonValidationErrors(['latitude','longitude']);
        $this->postJson('/reports', ['occurred_at' => '2999-10-05T05:45']+$data)
            ->assertJsonValidationErrors('occurred_at');
        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('status_events', 0);
        $this->postJson('/reports', ['latitude' => '0', 'longitude' => '-180']+$data)->assertCreated();
    }

    public function test_stale_or_missing_district_and_category_are_not_accepted(): void
    {
        $data = $this->draft($this->account('civilian'));
        District::whereKey($data['district_id'])->update(['active' => 0]);
        DisasterCategory::whereKey($data['category_id'])->update(['active' => 0]);
        $this->postJson('/reports', $data)->assertJsonValidationErrors(['district_id','category_id']);
        $this->postJson('/reports', ['district_id'=>99999, 'category_id'=>9999]+$data)
            ->assertJsonValidationErrors(['district_id','category_id']);
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_login_role_and_active_account_are_required(): void
    {
        $this->postJson('/reports')->assertUnauthorized();
        $member = $this->account('civilian');
        $data = $this->draft($member);
        $member->active = false;
        $member->save();
        $this->actingAs($member)->postJson('/reports', $data)->assertForbidden();
        foreach (['admin', 'responder'] as $code) {
            $this->flushSession();
            $this->actingAs($this->account($code))->postJson('/reports', $data)->assertForbidden();
        }
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_invalid_tokens_and_another_reporters_token_are_rejected(): void
    {
        $data = $this->draft($this->account('civilian'));
        $this->postJson('/reports', ['submission_token'=>'invalid']+$data)->assertJsonValidationErrors('submission_token');
        $this->flushSession();
        $this->actingAs($this->account('officer'))->postJson('/reports', $data)
            ->assertJsonValidationErrors('submission_token');
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_event_insert_failure_rolls_back_incident(): void
    {
        $data = $this->draft($this->account('officer'));
        DB::statement("CREATE TRIGGER test_event_failure BEFORE INSERT ON status_events
            BEGIN SELECT RAISE(ABORT, 'simulated event insert failure'); END");
        $this->postJson('/reports', $data)->assertServerError();
        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('status_events', 0);
        DB::statement('DROP TRIGGER test_event_failure');
        $this->postJson('/reports', $data)->assertCreated();
        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseCount('status_events', 1);
    }
}
