<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiAuthorizationTest extends TestCase
{
    public function test_protected_api_resources_reject_guests(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/permissions')->assertUnauthorized();
        $this->postJson('/api/v1/schedules', [])->assertUnauthorized();
        $this->postJson('/api/v1/admin/users', [])->assertUnauthorized();
    }
}
