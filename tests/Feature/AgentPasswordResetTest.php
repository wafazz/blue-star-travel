<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AgentPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role, array $permissions = []): User
    {
        return User::factory()->create([
            'role' => $role, 'status' => 'active',
            'permissions' => $role === 'admin' ? $permissions : null,
        ]);
    }

    private function agent(): User
    {
        return User::factory()->create([
            'role' => 'agent', 'status' => 'active', 'agent_code' => 'AG'.random_int(1000, 9999),
            'password' => Hash::make('OldPass123!'), 'remember_token' => 'old-token',
        ]);
    }

    private function reset(User $actor, User $target, string $pw = 'NewPass456#', ?string $confirm = null)
    {
        return $this->actingAs($actor)->put(route('manage.agents.password', $target), [
            'password' => $pw, 'password_confirmation' => $confirm ?? $pw,
        ]);
    }

    public function test_hq_and_super_admin_can_reset_an_agent_password(): void
    {
        foreach (['hq', 'super_admin'] as $role) {
            $agent = $this->agent();

            $this->reset($this->staff($role), $agent)->assertSessionHas('ok');

            $agent->refresh();
            $this->assertTrue(Hash::check('NewPass456#', $agent->password));
            $this->assertNotSame('old-token', $agent->remember_token);
        }
    }

    public function test_reset_signs_the_agent_out_of_every_session(): void
    {
        $agent = $this->agent();
        $other = $this->agent();
        foreach ([[$agent, 'a1'], [$agent, 'a2'], [$other, 'o1']] as [$u, $id]) {
            DB::table('sessions')->insert([
                'id' => $id, 'user_id' => $u->id, 'payload' => '', 'last_activity' => time(),
            ]);
        }

        $this->reset($this->staff('hq'), $agent)->assertSessionHas('ok');

        $this->assertSame(0, DB::table('sessions')->where('user_id', $agent->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
    }

    public function test_agent_can_sign_in_with_the_new_password_only(): void
    {
        $agent = $this->agent();
        $this->reset($this->staff('hq'), $agent);
        auth()->logout();

        $this->assertFalse(auth()->validate(['email' => $agent->email, 'password' => 'OldPass123!']));
        $this->assertTrue(auth()->validate(['email' => $agent->email, 'password' => 'NewPass456#']));
    }

    public function test_admin_staff_cannot_reset_even_with_the_agents_permission(): void
    {
        $agent = $this->agent();

        $this->reset($this->staff('admin', ['agents']), $agent)->assertForbidden();

        $this->assertTrue(Hash::check('OldPass123!', $agent->fresh()->password));
    }

    public function test_agents_and_customers_cannot_reset(): void
    {
        $target = $this->agent();

        $this->reset($this->agent(), $target)->assertForbidden();
        $this->reset(User::factory()->create(['role' => 'customer', 'status' => 'active']), $target)->assertForbidden();
        $this->assertTrue(Hash::check('OldPass123!', $target->fresh()->password));
    }

    public function test_guests_are_redirected(): void
    {
        $this->put(route('manage.agents.password', $this->agent()), [
            'password' => 'NewPass456#', 'password_confirmation' => 'NewPass456#',
        ])->assertRedirect();
    }

    public function test_only_agent_accounts_can_be_reset_here(): void
    {
        $hq = $this->staff('hq');
        $victim = $this->staff('super_admin');

        $this->reset($hq, $victim)->assertNotFound();
    }

    public function test_password_must_be_confirmed_and_at_least_eight_characters(): void
    {
        $hq = $this->staff('hq');
        $agent = $this->agent();

        $this->reset($hq, $agent, 'short1')->assertSessionHasErrors('password');
        $this->reset($hq, $agent, 'NewPass456#', 'Mismatch999!')->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('OldPass123!', $agent->fresh()->password));
    }

    public function test_reset_form_shows_for_hq_but_not_for_admin_staff(): void
    {
        $agent = $this->agent();

        $this->actingAs($this->staff('hq'))->get(route('manage.agents.show', $agent))
            ->assertOk()->assertSee('Reset Password');
        $this->actingAs($this->staff('admin', ['agents']))->get(route('manage.agents.show', $agent))
            ->assertOk()->assertDontSee('Reset Password');
    }
}
