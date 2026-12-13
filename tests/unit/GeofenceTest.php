<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Geo\Geofence;
use App\Libraries\Geo\GeofenceResult;
use App\Libraries\Geo\Haversine;
use CodeIgniter\Test\CIUnitTestCase;

final class GeofenceTest extends CIUnitTestCase
{
    public function testExact100MetersPasses(): void
    {
        $lat0 = 0.0;
        $lng0 = 0.0;
        // 100.0 m ke utara pada meridian: dLat = 100 / R * (180 / pi)
        $dLatExact100 = (100.0 / Haversine::EARTH_RADIUS_M) * (180.0 / M_PI);

        $loc = ['id' => 'loc-1', 'name' => 'Kantor Pusat', 'latitude' => $lat0, 'longitude' => $lng0, 'radius_m' => 100];
        $res = Geofence::evaluate($dLatExact100, $lng0, 15.0, [$loc], 50.0);

        $this->assertTrue($res->passed());
        $this->assertSame(GeofenceResult::OK, $res->code);
        $this->assertEqualsWithDelta(100.0, $res->distanceMeters, 0.01);
    }

    public function test100Point1MetersFails(): void
    {
        $lat0         = 0.0;
        $lng0         = 0.0;
        $dLat100Point1 = (100.1 / Haversine::EARTH_RADIUS_M) * (180.0 / M_PI);

        $loc = ['id' => 'loc-1', 'name' => 'Kantor Pusat', 'latitude' => $lat0, 'longitude' => $lng0, 'radius_m' => 100];
        $res = Geofence::evaluate($dLat100Point1, $lng0, 10.0, [$loc], 50.0);

        $this->assertFalse($res->passed());
        $this->assertSame(GeofenceResult::OUTSIDE_RADIUS, $res->code);
        $this->assertStringContainsString('Kantor Pusat', $res->message());
    }

    public function testPoorGpsAccuracyFailsEvenAtZeroDistance(): void
    {
        $loc = ['id' => 'loc-1', 'name' => 'Kantor Pusat', 'latitude' => -6.175392, 'longitude' => 106.827153, 'radius_m' => 100];
        $res = Geofence::evaluate(-6.175392, 106.827153, 50.1, [$loc], 50.0);

        $this->assertFalse($res->passed());
        $this->assertSame(GeofenceResult::LOW_ACCURACY, $res->code);
    }

    public function testMultiLocationPicksNearest(): void
    {
        $far  = ['id' => 'loc-far', 'name' => 'Cabang Bandung', 'latitude' => -6.917464, 'longitude' => 107.619123, 'radius_m' => 100];
        $near = ['id' => 'loc-near', 'name' => 'Kantor Pusat', 'latitude' => -6.175392, 'longitude' => 106.827153, 'radius_m' => 100];

        $res = Geofence::evaluate(-6.175400, 106.827160, 12.0, [$far, $near], 50.0);

        $this->assertTrue($res->passed());
        $this->assertSame('loc-near', $res->location['id']);
    }

    public function testNoAssignedLocationsFails(): void
    {
        $res = Geofence::evaluate(-6.175392, 106.827153, 10.0, [], 50.0);

        $this->assertFalse($res->passed());
        $this->assertSame(GeofenceResult::NO_LOCATION, $res->code);
    }

    public function testAntipodeAndExtremeCoordinatesAreFinite(): void
    {
        $antipode = Haversine::distanceMeters(0.0, 0.0, 0.0, 180.0);
        $this->assertEqualsWithDelta(M_PI * Haversine::EARTH_RADIUS_M, $antipode, 1.0);

        $poles = Haversine::distanceMeters(90.0, 0.0, -90.0, 0.0);
        $this->assertEqualsWithDelta(M_PI * Haversine::EARTH_RADIUS_M, $poles, 1.0);
    }
}
