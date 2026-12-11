<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Client;
use App\Models\Project;
use Tests\TestCase;

/** B10: duplicate check, forecast buckets, round-robin lead assignment. */
class SalesToolsTest extends TestCase
{
    private function newClient(array $extra = []): array
    {
        return $extra + ['name' => 'Delhi Client Pvt. Ltd.', 'type' => 'client'];
    }

    public function test_lookalike_client_name_warns_then_saves_when_confirmed(): void
    {
        $this->as($this->engA)->post(route('clients.store'), $this->newClient())
            ->assertSessionHasErrors('name')->assertSessionHas('duplicates');
        $this->assertSame(1, Client::where('name', 'like', 'Delhi client%')->count());
        $this->as($this->engA)->post(route('clients.store'), $this->newClient(['confirm_duplicate' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(2, Client::where('name', 'like', 'Delhi client%')->count());
    }

    public function test_hidden_lookalike_is_not_revealed_but_gstin_is_unique(): void
    {
        // engA cannot see the Noida client, so no warning names it.
        $this->as($this->engA)->post(route('clients.store'), ['name' => 'Noida Client Ltd', 'type' => 'client'])->assertSessionHasNoErrors()->assertSessionMissing('duplicates');

        $this->clientNoida->forceFill(['gstin' => '09AAACH1234A1Z5'])->save();
        $this->as($this->engA)->post(route('clients.store'), ['name' => 'Other Co', 'type' => 'client', 'gstin' => '09aaach1234a1z5', 'confirm_duplicate' => '1'])
            ->assertSessionHasErrors('gstin')->assertSessionMissing('duplicates');
    }

    public function test_contact_with_same_mobile_warns(): void
    {
        $this->makeContact('Ravi', $this->engA, $this->client);
        $row = ['name' => 'Ravi K', 'phone' => '9811234567', 'source' => 'Visiting card', 'client_id' => $this->client->id];
        $this->as($this->engA)->post(route('contacts.store'), $row)->assertSessionHasErrors('phone');
        $this->as($this->engA)->post(route('contacts.store'), $row + ['confirm_duplicate' => '1'])->assertSessionHasNoErrors();
    }

    public function test_duplicates_admin_page_is_super_only(): void
    {
        $this->makeClient('Delhi Client (old)', $this->noida, $this->engN);
        $this->as($this->mgrDelhi)->get(route('admin.duplicates.index'))->assertForbidden();
        $this->as($this->admin)->get(route('admin.duplicates.index'))->assertOk()->assertSee('Delhi Client (old)');
    }

    public function test_forecast_buckets_use_stage_and_override_and_scope(): void
    {
        $this->projA->forceFill(['value' => 10_00_000, 'expected_close' => today()->addDays(5), 'forecast_override' => 'Commit'])->save();
        $this->projB->forceFill(['value' => 20_00_000, 'expected_close' => today()->addDays(5), 'forecast_override' => 'Omitted'])->save();
        $this->projN->forceFill(['value' => 40_00_000, 'expected_close' => today()->addDays(5)])->save();

        $res = $this->as($this->mgrDelhi)->get(route('reports.forecast'))->assertOk();
        $t = $res->viewData('totals');
        $this->assertSame(10_00_000, $t['Commit']);
        $this->assertSame(0, $t['Pipeline']); // Noida project is out of scope, B is omitted

        $this->as($this->director)->get(route('reports.forecast'))->assertOk();
        $this->as($this->engA)->put(route('projects.update', $this->projA), ['name' => 'Project A', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'forecast_override' => 'Nonsense'])
            ->assertSessionHasErrors('forecast_override');
    }

    public function test_auto_assign_rotates_through_branch_engineers(): void
    {
        $this->as($this->mgrDelhi)->get(route('projects.create'))->assertOk()->assertSee('Next in turn at Delhi')->assertDontSee('Next in turn at Noida');
        $this->as($this->engA)->get(route('projects.create'))->assertOk()->assertDontSee('Next in turn');
        $owners = [];
        foreach (['L1', 'L2', 'L3'] as $n) {
            $this->as($this->mgrDelhi)->post(route('projects.store'), ['name' => $n, 'pipeline' => 'tender', 'client_id' => $this->client->id, 'auto_branch' => $this->delhi->id])
                ->assertSessionHasNoErrors();
            $owners[] = Project::where('name', $n)->value('owner_id');
        }
        $this->assertEqualsCanonicalizing([$this->engA->id, $this->engB->id], array_unique(array_slice($owners, 0, 2)));
        $this->assertSame($owners[0], $owners[2]);
        $this->assertTrue(Alert::where('user_id', $owners[0])->where('kind', 'assigned')->exists());
        $this->assertSame($this->delhi->id, Project::where('name', 'L1')->value('branch_id'));
    }

    public function test_auto_assign_respects_branch_and_permission(): void
    {
        $this->as($this->mgrDelhi)->post(route('projects.store'), ['name' => 'X', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'auto_branch' => $this->noida->id])
            ->assertSessionHasErrors('owner_id');
        $this->as($this->engA)->post(route('projects.store'), ['name' => 'Y', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'auto_branch' => $this->delhi->id])
            ->assertSessionHasErrors('owner_id');
        $this->as($this->director)->post(route('projects.store'), ['name' => 'Z', 'pipeline' => 'tender', 'client_id' => $this->clientNoida->id, 'auto_branch' => $this->noida->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->engN->id, Project::where('name', 'Z')->value('owner_id'));
        $this->assertSame(0, Project::whereIn('name', ['X', 'Y'])->count());
    }
}
