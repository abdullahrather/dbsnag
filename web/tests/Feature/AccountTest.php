<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

final class AccountTest extends TestCase
{
    private const array NEW = ['name' => 'mara', 'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery'];

    public function test_the_first_visitor_makes_the_only_account(): void
    {
        $this->get('/')->assertRedirect('/setup');
        $this->get('/login')->assertRedirect('/setup');
        $this->get('/setup')->assertOk();
        $this->post('/setup', [...self::NEW, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/setup', self::NEW)->assertRedirect('/');
        $this->assertAuthenticated();
        $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY');

        $this->post('/logout')->assertRedirect('/login');
        $this->get('/setup')->assertRedirect('/login');
        $this->post('/setup', [...self::NEW, 'name' => 'somebody else'])->assertForbidden();
        $this->get('/')->assertRedirect('/login');
        self::assertSame(1, User::query()->count());
    }

    public function test_only_the_right_password_gets_in(): void
    {
        $this->post('/setup', self::NEW);
        $this->post('/logout');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['name' => 'mara', 'password' => 'wrong'])->assertSessionHasErrors('name');
        }
        $this->post('/login', self::NEW)->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->post('/login', self::NEW)->assertRedirect('/');
        $this->assertAuthenticated();
    }
}
