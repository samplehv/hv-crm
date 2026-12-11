<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Project;
use App\Models\SavedView;
use App\Models\Task;
use Tests\TestCase;

/** B11: next-step dot, follow-up prompt, board drag, quick view, saved views, recents, bulk actions, Commit tile. */
class UiPicksTest extends TestCase
{
    private function task(Project $p, ?string $due, bool $done = false): Task
    {
        $t = new Task(['title' => 'Call', 'due_on' => $due]);
        $t->project_id = $p->id; $t->branch_id = $p->branch_id; $t->assignee_id = $p->owner_id; $t->created_by = $p->owner_id;
        $t->done_at = $done ? now() : null;
        $t->save();

        return $t;
    }

    public function test_next_step_states_and_no_next_step_view(): void
    {
        $this->task($this->projA, today()->subDay()->toDateString());
        $this->task($this->projB, today()->toDateString());
        $this->assertSame('overdue', $this->projA->nextStep()['state']);
        $this->assertSame('today', $this->projB->nextStep()['state']);
        $this->assertSame('none', $this->projN->nextStep()['state']);

        $this->as($this->mgrDelhi)->get(route('projects.index', ['view' => 'open']))->assertOk()->assertSee('dot overdue', false)->assertSee('dot today', false);
        $this->as($this->director)->get(route('projects.index', ['view' => 'nostep']))->assertOk()
            ->assertSee('Project N')->assertDontSee('Project A');
    }

    public function test_closing_the_last_task_asks_for_the_next_step(): void
    {
        $t = $this->task($this->projA, today()->toDateString());
        $this->as($this->engA)->post(route('tasks.toggle', $t))->assertSessionHas('next_step', ['id' => $this->projA->id, 'name' => 'Project A']);
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertOk(); // page renders
        $t2 = $this->task($this->projA, today()->toDateString());
        $this->task($this->projA, null);
        $this->as($this->engA)->post(route('tasks.toggle', $t2))->assertSessionMissing('next_step');
    }

    public function test_board_drop_moves_or_opens_the_checklist(): void
    {
        // Enquiry -> Qualified needs fields: the drop lands on the project's checklist.
        $res = $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => 'qualified', 'from_board' => 1]);
        $res->assertRedirect(route('projects.show', [$this->projA, 'to' => 'qualified']))->assertSessionHasErrors('stage');
        $this->assertSame('enquiry', $this->projA->fresh()->stage);
        // Someone else's project cannot be moved.
        $this->as($this->engA)->post(route('projects.stage', $this->projB), ['stage' => 'qualified', 'from_board' => 1])->assertForbidden();
        // Board renders draggable cards only for projects the user can change.
        $html = $this->as($this->engA)->get(route('projects.index', ['layout' => 'board', 'view' => 'open']))->assertOk()->getContent();
        $this->assertStringContainsString('data-move="'.route('projects.stage', $this->projA).'"', $html);
    }

    public function test_quick_view_is_scoped(): void
    {
        $this->as($this->engA)->get(route('projects.peek', $this->projA))->assertOk()->assertSee('Open project')->assertDontSee('<html', false);
        $this->as($this->engA)->get(route('projects.peek', $this->projN))->assertForbidden();
    }

    public function test_saved_views_are_private_and_capped(): void
    {
        $this->as($this->engA)->post(route('views.store'), ['name' => 'Hospitals', 'view' => 'open', 'q' => 'OPD', 'evil' => 'x'])->assertSessionHasNoErrors();
        $v = SavedView::first();
        $this->assertSame(['view' => 'open', 'q' => 'OPD'], $v->params);
        $this->as($this->engA)->get(route('projects.index'))->assertSee('Hospitals');
        $this->as($this->engB)->get(route('projects.index'))->assertDontSee('Hospitals');
        $this->as($this->engB)->delete(route('views.destroy', $v))->assertForbidden();
        for ($i = 0; $i < SavedView::MAX_PER_USER - 1; $i++) {
            $this->as($this->engA)->post(route('views.store'), ['name' => "V$i"]);
        }
        $this->as($this->engA)->post(route('views.store'), ['name' => 'One more'])->assertSessionHasErrors('name');
        $this->as($this->engA)->delete(route('views.destroy', $v))->assertRedirect();
        $this->assertModelMissing($v);
    }

    public function test_recently_viewed_only_lists_visible_records(): void
    {
        $this->as($this->director)->get(route('projects.show', $this->projN));
        $this->as($this->engA)->withSession(['recent' => ['project:'.$this->projN->id, 'project:'.$this->projA->id, 'bogus:1']])
            ->get(route('dashboard'))->assertOk()->assertSee('Recently viewed')->assertSee('Project A')->assertDontSee('Project N');
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertSessionHas('recent', fn ($r) => $r[0] === 'project:'.$this->projA->id);
    }

    public function test_bulk_reassign_and_tasks_respect_scope(): void
    {
        $this->as($this->engA)->post(route('projects.bulk'), ['ids' => [$this->projA->id], 'action' => 'task', 'title' => 'X'])->assertForbidden();
        $this->as($this->mgrDelhi)->get(route('projects.index', ['layout' => 'list', 'select' => 1]))->assertOk()->assertSee('With the selected');

        $this->as($this->mgrDelhi)->post(route('projects.bulk'), ['ids' => [$this->projA->id, $this->projN->id], 'action' => 'reassign', 'owner_id' => $this->engB->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Reassigned 1 project. 1 skipped.');
        $this->assertSame($this->engB->id, $this->projA->fresh()->owner_id);
        $this->assertSame($this->engN->id, $this->projN->fresh()->owner_id);
        $this->assertTrue(Alert::where('user_id', $this->engB->id)->where('kind', 'assigned')->exists());

        $this->as($this->mgrDelhi)->post(route('projects.bulk'), ['ids' => [$this->projA->id], 'action' => 'reassign', 'owner_id' => $this->engN->id])->assertSessionHasErrors('owner_id');

        $this->as($this->mgrDelhi)->post(route('projects.bulk'), ['ids' => [$this->projA->id, $this->projB->id], 'action' => 'task', 'title' => 'Revised BOQ', 'due_on' => today()->addDay()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Task::where('title', 'Revised BOQ')->count());
        $this->assertSame($this->engB->id, Task::where('title', 'Revised BOQ')->where('project_id', $this->projA->id)->value('assignee_id'));
    }

    public function test_commit_tile_uses_the_forecast_rule(): void
    {
        $this->projA->forceFill(['value' => 7_00_000, 'forecast_override' => 'Commit'])->save();
        $this->as($this->mgrDelhi)->get(route('dashboard'))->assertOk()->assertViewHas('commit', 7_00_000)->assertSee('Forecast: Commit');
    }
}
