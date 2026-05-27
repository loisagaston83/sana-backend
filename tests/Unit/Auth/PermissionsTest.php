<?php

namespace Tests\Unit\Auth;

use App\Auth\Permissions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    #[Test]
    public function all_constants_follow_entity_dot_action_format(): void
    {
        $reflection = new \ReflectionClass(Permissions::class);
        $constants  = $reflection->getConstants();

        $this->assertNotEmpty($constants, 'Permissions class must define at least one constant');

        foreach ($constants as $name => $value) {
            $this->assertMatchesRegularExpression(
                '/^[a-z_]+\.[a-z_]+$/',
                $value,
                "Constant {$name} = '{$value}' must follow 'entity.action' format"
            );
        }
    }

    #[Test]
    public function covers_all_required_permission_groups(): void
    {
        $reflection = new \ReflectionClass(Permissions::class);
        $values     = array_values($reflection->getConstants());

        $requiredPrefixes = [
            'user.',
            'generator.',
            'vehicle.',
            'driver.',
            'plant.',
            'route.',
            'pickup.',
            'reception.',
            'dashboard.',
            'report.',
            'troquel.',
        ];

        foreach ($requiredPrefixes as $prefix) {
            $found = array_filter($values, fn($v) => str_starts_with($v, $prefix));
            $this->assertNotEmpty(
                $found,
                "No permission found with prefix '{$prefix}'"
            );
        }
    }

    #[Test]
    public function contains_expected_specific_permissions(): void
    {
        $this->assertSame('user.create',        Permissions::USER_CREATE);
        $this->assertSame('user.view',          Permissions::USER_VIEW);
        $this->assertSame('user.update',        Permissions::USER_UPDATE);
        $this->assertSame('user.suspend',       Permissions::USER_SUSPEND);
        $this->assertSame('generator.activate', Permissions::GENERATOR_ACTIVATE);
        $this->assertSame('vehicle.create',     Permissions::VEHICLE_CREATE);
        $this->assertSame('driver.create',      Permissions::DRIVER_CREATE);
        $this->assertSame('plant.create',       Permissions::PLANT_CREATE);
        $this->assertSame('pickup.create',      Permissions::PICKUP_CREATE);
        $this->assertSame('reception.create',   Permissions::RECEPTION_CREATE);
        $this->assertSame('dashboard.view',     Permissions::DASHBOARD_VIEW);
        $this->assertSame('troquel.view',       Permissions::TROQUEL_VIEW);
    }
}
