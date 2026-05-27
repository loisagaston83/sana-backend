<?php

namespace Tests\Unit\Config;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PermissionConfigTest extends TestCase
{
    #[Test]
    public function teams_mode_is_enabled(): void
    {
        $this->assertTrue(
            config('permission.teams'),
            'Spatie teams mode must be true — ADR-0012: team_id = operator_id'
        );
    }

    #[Test]
    public function team_foreign_key_is_team_id(): void
    {
        $this->assertSame(
            'team_id',
            config('permission.column_names.team_foreign_key'),
            'team_foreign_key must be team_id — ADR-0012'
        );
    }
}
