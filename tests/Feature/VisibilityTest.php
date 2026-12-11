<?php

namespace Tests\Feature;

use App\Models\ProjectShare;
use App\Models\RolePermission;
use App\Support\Access;
use Tests\TestCase;

class VisibilityTest extends TestCase
{
    public function test_engineer_sees_only_own_projects(): void
    {
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertOk();
        $this->as($this->engA)->get(route('projects.show', $this->projB))->assertForbidden();
        $this->as($this->engA)->get(route('projects.show', $this->projN))->assertForbidden();
        $this->as($this->engA)->get(route('projects.index', ['view' => 'all']))
            ->assertSee('Project A')->assertDontSee('Project B')->assertDontSee('Project N');
    }

    public function test_engineer_cannot_edit_or_act_on_another_engineers_project(): void
    {
        $this->as($this->engA)->put(route('projects.update', $this->projB), ['name' => 'x', 'pipeline' => 'tender', 'client_id' => $this->client->id])->assertForbidden();
        $this->as($this->engA)->post(route('projects.stage', $this->projB), ['stage' => 'qualified'])->assertForbidden();
        $this->as($this->engA)->post(route('projects.activities', $this->projB), ['type' => 'note', 'body' => 'x'])->assertForbidden();
        $this->as($this->engA)->post(route('quotes.store', $this->projB))->assertForbidden();
        $this->as($this->engA)->post(route('guarantees.store', $this->projB), ['kind' => 'EMD', 'amount' => '100'])->assertForbidden();
        $this->as($this->engA)->post(route('tasks.store'), ['title' => 'x', 'project_id' => $this->projB->id])->assertSessionHasErrors('project_id');
        $this->assertDatabaseMissing('tasks', ['title' => 'x']);
        $this->assertSame('Project B', $this->projB->fresh()->name);
    }

    public function test_manager_sees_own_branch_only(): void
    {
        $this->as($this->mgrDelhi)->get(route('projects.show', $this->projA))->assertOk();
        $this->as($this->mgrDelhi)->get(route('projects.show', $this->projB))->assertOk();
        $this->as($this->mgrDelhi)->get(route('projects.show', $this->projN))->assertForbidden();
        $this->as($this->mgrNoida)->put(route('projects.update', $this->projA), ['name' => 'x', 'pipeline' => 'tender', 'client_id' => $this->client->id])->assertForbidden();
    }

    public function test_admin_and_director_see_and_edit_everything(): void
    {
        foreach ([$this->admin, $this->director] as $u) {
            $this->as($u)->get(route('projects.show', $this->projN))->assertOk();
            $this->as($u)->post(route('projects.activities', $this->projN), ['type' => 'note', 'body' => 'ok'])->assertRedirect();
        }
    }

    public function test_view_only_share_gives_view_but_not_edit(): void
    {
        $s = new ProjectShare(['user_id' => $this->engA->id, 'can_edit' => false]);
        $s->project_id = $this->projB->id;
        $s->save();
        $this->as($this->engA)->get(route('projects.show', $this->projB))->assertOk();
        $this->as($this->engA)->post(route('projects.activities', $this->projB), ['type' => 'note', 'body' => 'x'])->assertForbidden();

        $s->can_edit = true;
        $s->save();
        $this->as($this->engA)->post(route('projects.activities', $this->projB), ['type' => 'note', 'body' => 'x'])->assertRedirect();
    }

    public function test_manager_shares_only_own_branch_projects_with_own_branch_engineers(): void
    {
        $this->as($this->mgrDelhi)->post(route('projects.share', $this->projB), ['user_id' => $this->engA->id])->assertRedirect();
        $this->assertDatabaseHas('project_shares', ['project_id' => $this->projB->id, 'user_id' => $this->engA->id]);

        // Noida engineer is not in the manager's list.
        $this->as($this->mgrDelhi)->post(route('projects.share', $this->projB), ['user_id' => $this->engN->id])->assertSessionHasErrors('user_id');
        // Other branch's project.
        $this->as($this->mgrDelhi)->post(route('projects.share', $this->projN), ['user_id' => $this->engA->id])->assertForbidden();
        // Engineers cannot share by default.
        $this->as($this->engA)->post(route('projects.share', $this->projA), ['user_id' => $this->engB->id])->assertForbidden();
    }

    public function test_admin_can_share_any_project_with_anyone(): void
    {
        $this->as($this->admin)->post(route('projects.share', $this->projN), ['user_id' => $this->engA->id, 'can_edit' => 1])->assertRedirect();
        $this->as($this->engA)->get(route('projects.show', $this->projN))->assertOk();
    }

    public function test_admin_can_widen_a_roles_scope(): void
    {
        $this->as($this->engA)->get(route('projects.show', $this->projB))->assertForbidden();
        RolePermission::create(['role' => 'sales_engineer', 'permission' => 'scope:branch', 'allowed' => true]);
        Access::forget();
        $this->as($this->engA)->get(route('projects.show', $this->projB))->assertOk();
        $this->as($this->engA)->get(route('projects.show', $this->projN))->assertForbidden();
    }

    public function test_roles_screen_saves_matrix_and_is_audited(): void
    {
        $this->as($this->admin)->put(route('admin.roles.update'), [
            'scope' => ['sales_manager' => 'branch', 'sales_engineer' => 'own'],
            'perm' => ['sales_engineer' => ['reports.view' => 1]],
        ])->assertRedirect();
        $this->assertTrue($this->engA->fresh()->hasPerm('reports.view'));
        $this->assertFalse($this->mgrDelhi->fresh()->hasPerm('reports.view'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'roles.updated']);
        $this->as($this->mgrDelhi)->put(route('admin.roles.update'), [])->assertForbidden();
    }

    public function test_engineer_cannot_attach_a_client_or_contact_they_cannot_see(): void
    {
        $hidden = $this->makeContact('Hidden', $this->engN, $this->clientNoida);
        $this->as($this->engA)->post(route('projects.store'), ['name' => 'Sneaky', 'pipeline' => 'tender', 'client_id' => $this->clientNoida->id])->assertSessionHasErrors('client_id');
        $this->as($this->engA)->post(route('projects.store'), ['name' => 'Sneaky', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'contact_id' => $hidden->id])->assertSessionHasErrors('contact_id');
        $this->assertDatabaseMissing('projects', ['name' => 'Sneaky']);
    }

    public function test_engineer_cannot_assign_project_to_someone_else(): void
    {
        $this->as($this->engA)->post(route('projects.store'), ['name' => 'Mine', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'owner_id' => $this->engB->id])->assertSessionHasErrors('owner_id');
        $this->as($this->engA)->post(route('projects.store'), ['name' => 'Mine', 'pipeline' => 'tender', 'client_id' => $this->client->id])->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'Mine', 'owner_id' => $this->engA->id, 'branch_id' => $this->delhi->id]);
    }

    public function test_manager_cannot_assign_to_other_branch_user(): void
    {
        $this->as($this->mgrDelhi)->post(route('projects.store'), ['name' => 'X', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'owner_id' => $this->engN->id])->assertSessionHasErrors('owner_id');
        $this->as($this->mgrDelhi)->post(route('projects.store'), ['name' => 'Y', 'pipeline' => 'tender', 'client_id' => $this->client->id, 'owner_id' => $this->engB->id])->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'Y', 'owner_id' => $this->engB->id]);
    }

    public function test_contacts_are_hidden_across_owners(): void
    {
        $c = $this->makeContact('Private Person', $this->engB, $this->client);
        $this->as($this->engA)->get(route('contacts.show', $c))->assertForbidden();
        $this->as($this->engA)->get(route('contacts.index'))->assertDontSee('Private Person');
        $this->as($this->engA)->post(route('search'), ['q' => 'Private'])->assertDontSee('Private Person');
        $this->as($this->mgrDelhi)->get(route('contacts.show', $c))->assertOk();
    }

    public function test_tasks_of_others_cannot_be_toggled(): void
    {
        $t = new \App\Models\Task(['title' => 'Secret task']);
        $t->assignee_id = $this->engB->id;
        $t->created_by = $this->engB->id;
        $t->branch_id = $this->delhi->id;
        $t->save();
        $this->as($this->engA)->post(route('tasks.toggle', $t))->assertForbidden();
        $this->as($this->mgrDelhi)->post(route('tasks.toggle', $t))->assertRedirect();
    }

    public function test_reports_and_admin_are_closed_to_engineers(): void
    {
        $this->as($this->engA)->get(route('reports.index'))->assertForbidden();
        $this->as($this->engA)->post(route('reports.export'))->assertForbidden();
        $this->as($this->engA)->get(route('admin.users.index'))->assertForbidden();
        $this->as($this->mgrDelhi)->get(route('admin.audit.index'))->assertForbidden();
        $this->as($this->mgrDelhi)->get(route('reports.index'))->assertOk();
    }

    public function test_engineer_without_delete_permission_cannot_delete(): void
    {
        $this->as($this->engA)->delete(route('projects.destroy', $this->projA))->assertForbidden();
        $this->as($this->admin)->delete(route('projects.destroy', $this->projA))->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'project.deleted']);
    }
}
