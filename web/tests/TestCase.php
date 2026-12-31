<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as Base;

abstract class TestCase extends Base
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function signIn(): User
    {
        $user = User::query()->forceCreate(['id' => 1, 'name' => 'mara', 'password' => 'correct horse battery'])->refresh();
        $this->actingAs($user);

        return $user;
    }
}
