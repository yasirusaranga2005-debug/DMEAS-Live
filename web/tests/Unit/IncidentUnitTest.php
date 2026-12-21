<?php

namespace Tests\Unit;

use App\Models\Incident;
use PHPUnit\Framework\TestCase;

class IncidentUnitTest extends TestCase
{
    public function test_report_fields_are_accepted(): void
    {
        $incident = new Incident([
            'title' => 'Test flood',
            'severity' => 'High',
        ]);

        $this->assertSame('Test flood', $incident->title);
        $this->assertSame('High', $incident->severity);
    }

    public function test_mass_assignment_cannot_change_the_reporter_or_reference(): void
    {
        $incident = new Incident();
        $incident->reporter_id = 7;
        $incident->reference = 'DMEAS-TEST';

        $incident->fill([
            'reporter_id' => 99,
            'reference' => 'FAKE',
            'title' => 'Test report',
        ]);

        $this->assertSame(7, $incident->reporter_id);
        $this->assertSame('DMEAS-TEST', $incident->reference);
        $this->assertSame('Test report', $incident->title);
    }

    public function test_coordinates_are_read_with_six_decimal_places(): void
    {
        $incident = new Incident([
            'latitude' => '6.9',
            'longitude' => '79.850002',
        ]);

        $this->assertSame('6.900000', $incident->latitude);
        $this->assertSame('79.850002', $incident->longitude);
    }
}
