<?php

namespace Tests;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Project;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected Branch $delhi;
    protected Branch $noida;
    protected User $admin;
    protected User $director;
    protected User $mgrDelhi;
    protected User $mgrNoida;
    protected User $engA;   // Delhi
    protected User $engB;   // Delhi
    protected User $engN;   // Noida
    protected Client $client;
    protected Client $clientNoida;
    protected Project $projA;  // owned by engA, Delhi
    protected Project $projB;  // owned by engB, Delhi
    protected Project $projN;  // owned by engN, Noida

    protected function setUp(): void
    {
        parent::setUp();
        Access::forget();
        $this->delhi = Branch::create(['name' => 'Delhi']);
        $this->noida = Branch::create(['name' => 'Noida']);
        $this->admin = User::factory()->role('admin')->create();
        $this->director = User::factory()->role('director')->create();
        $this->mgrDelhi = User::factory()->role('sales_manager', $this->delhi->id)->create();
        $this->mgrNoida = User::factory()->role('sales_manager', $this->noida->id)->create();
        $this->engA = User::factory()->role('sales_engineer', $this->delhi->id)->create();
        $this->engB = User::factory()->role('sales_engineer', $this->delhi->id)->create();
        $this->engN = User::factory()->role('sales_engineer', $this->noida->id)->create();
        $this->client = $this->makeClient('Delhi client', $this->delhi, $this->engA);
        $this->clientNoida = $this->makeClient('Noida client', $this->noida, $this->engN);
        $this->projA = $this->makeProject('Project A', $this->engA, $this->client);
        $this->projB = $this->makeProject('Project B', $this->engB, $this->client);
        $this->projN = $this->makeProject('Project N', $this->engN, $this->clientNoida);
    }

    protected function makeClient(string $name, ?Branch $b, ?User $owner, string $type = 'client'): Client
    {
        $c = new Client(['name' => $name, 'type' => $type]);
        $c->branch_id = $b?->id;
        $c->owner_id = $owner?->id;
        $c->save();

        return $c;
    }

    protected function makeContact(string $name, User $owner, ?Client $client = null): Contact
    {
        $c = new Contact(['name' => $name, 'phone' => '+919811234567', 'source' => 'Visiting card', 'client_id' => $client?->id]);
        $c->owner_id = $owner->id;
        $c->branch_id = $owner->branch_id;
        $c->save();

        return $c;
    }

    protected function makeProject(string $name, User $owner, Client $client, array $attrs = []): Project
    {
        $p = new Project(['name' => $name, 'pipeline' => 'tender', 'client_id' => $client->id, 'source' => 'CPPP', 'requirement_type' => 'VRF / VRV'] + $attrs);
        $p->stage = 'enquiry';
        $p->owner_id = $owner->id;
        $p->branch_id = $owner->branch_id;
        $p->save();

        return $p;
    }

    /** Signed in and past the second step (admin/director email code). */
    protected function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['second_step_passed' => true, 'last_seen_at' => time()]);
    }
}
