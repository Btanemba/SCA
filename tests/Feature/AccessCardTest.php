<?php

namespace Tests\Feature;

use App\Models\ChildPickupContact;
use App\Models\Person;
use App\Models\PickupContact;
use App\Models\RfidCard;
use App\Models\SacRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessCardTest extends TestCase
{
    use RefreshDatabase;

    private function personForRole(string $roleCode, string $firstName, string $lastName = 'Test'): Person
    {
        $role = SacRole::firstOrCreate(['code' => $roleCode], ['name' => $roleCode, 'order' => 1]);

        return Person::create([
            'sac_role_id' => $role->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    }

    public function test_admin_can_view_card_assignments_and_filter_by_status_and_search(): void
    {
        $adminRole = SacRole::firstOrCreate(['code' => Person::ROLE_ADMIN], ['name' => 'Admin', 'order' => 1]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        Person::create([
            'user_id' => $admin->id,
            'sac_role_id' => $adminRole->id,
            'first_name' => 'School',
            'last_name' => 'Admin',
        ]);
        $parent = $this->personForRole(Person::ROLE_PARENT, 'Jordan', 'Parent');
        $student = $this->personForRole(Person::ROLE_STUDENT, 'Taylor', 'Student');
        $contact = PickupContact::create([
            'person_id' => $parent->id,
            'first_name' => 'Jordan',
            'last_name' => 'Parent',
            'email' => 'jordan@example.test',
        ]);
        ChildPickupContact::create([
            'child_id' => $student->id,
            'pickup_contact_id' => $contact->id,
            'slot' => 1,
        ]);
        $activeCard = RfidCard::create(['pickup_contact_id' => $contact->id, 'uid' => 'ACTIVE-123']);
        $revokedCard = RfidCard::create([
            'pickup_contact_id' => $contact->id,
            'uid' => 'OLD-456',
            'revoked_at' => now(),
        ]);

        $this->actingAs($admin, config('backpack.base.guard'))
            ->get(route('access-cards.index'))
            ->assertOk()
            ->assertSee($activeCard->uid)
            ->assertSee($revokedCard->uid)
            ->assertSee('Jordan Parent')
            ->assertSee('Taylor Student')
            ->assertSee('href="'.backpack_url('person/'.$student->id.'/edit').'" target="_blank" rel="noopener noreferrer"', false);

        $this->get(route('access-cards.index', ['status' => 'active', 'search' => 'Jordan']))
            ->assertOk()
            ->assertSee($activeCard->uid)
            ->assertDontSee($revokedCard->uid);
    }

    public function test_staff_cannot_view_access_cards(): void
    {
        $staffRole = SacRole::firstOrCreate(['code' => Person::ROLE_STAFF], ['name' => 'Staff', 'order' => 1]);
        $staff = User::factory()->create(['email_verified_at' => now()]);
        Person::create([
            'user_id' => $staff->id,
            'sac_role_id' => $staffRole->id,
            'first_name' => 'School',
            'last_name' => 'Staff',
        ]);

        $this->actingAs($staff, config('backpack.base.guard'))
            ->get(route('access-cards.index'))
            ->assertForbidden();
    }
}
