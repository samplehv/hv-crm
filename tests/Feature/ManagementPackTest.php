<?php

namespace Tests\Feature;

use App\Mail\MonthlyReportMail;
use App\Models\Target;
use App\Support\Performance;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** B6 management pack: targets, win/loss, monthly report. */
class ManagementPackTest extends TestCase
{
    private function win($p, int $value, $when = null): void
    {
        $p->forceFill(['stage' => 'won', 'final_value' => $value, 'closed_at' => $when ?? now()])->save();
    }

    public function test_fy_runs_april_to_march(): void
    {
        [$s, $e] = Performance::fy(\Illuminate\Support\Carbon::parse('2027-02-10'));
        $this->assertSame('2026-04-01', $s->toDateString());
        $this->assertSame('2027-03-31', $e->toDateString());
        $this->assertSame('FY 2026-27', Performance::fyLabel($s));
    }

    public function test_admin_and_manager_set_targets_within_their_scope(): void
    {
        $m = now()->format('Y-m');
        $this->as($this->admin)->post(route('targets.update'), ['t' => [$this->engA->id => [$m => '25 L'], $this->mgrNoida->id => [$m => '1.2 Cr']]])->assertRedirect();
        $this->assertSame(2500000, Target::where('user_id', $this->engA->id)->value('value'));
        $this->assertSame(12000000, Target::where('user_id', $this->mgrNoida->id)->value('value'));

        // Delhi manager: own engineers only.
        $this->as($this->mgrDelhi)->post(route('targets.update'), ['t' => [$this->engB->id => [$m => '10 L']]])->assertRedirect();
        $this->assertSame(1000000, Target::where('user_id', $this->engB->id)->value('value'));
        $this->as($this->mgrDelhi)->post(route('targets.update'), ['t' => [$this->engN->id => [$m => '99 L']]])->assertSessionHasErrors('t');
        $this->as($this->mgrDelhi)->post(route('targets.update'), ['t' => [$this->mgrDelhi->id => [$m => '99 L']]])->assertSessionHasErrors('t');
        $this->assertNull(Target::where('user_id', $this->engN->id)->first());

        // Engineers can't set targets; bad amounts and months are refused.
        $this->as($this->engA)->post(route('targets.update'), ['t' => [$this->engA->id => [$m => '1 Cr']]])->assertForbidden();
        $this->as($this->admin)->post(route('targets.update'), ['t' => [$this->engA->id => [$m => 'lots']]])->assertSessionHasErrors('t');
        $this->as($this->admin)->post(route('targets.update'), ['t' => [$this->engA->id => ['2001-01' => '1 L']]])->assertSessionHasErrors('t');
        $this->assertDatabaseHas('audit_logs', ['action' => 'targets.updated']);
    }

    public function test_achieved_counts_won_orders_and_respects_scope(): void
    {
        $t = new Target(['value' => 2000000]);
        $t->user_id = $this->engA->id;
        $t->period = now()->format('Y-m');
        $t->save();
        $this->win($this->projA, 1500000);
        $this->win($this->projN, 9900000);

        $rows = Performance::targetsVsAchieved($this->admin, now()->startOfMonth(), now()->endOfMonth())->keyBy(fn ($r) => $r->user->id);
        $this->assertSame(1500000, $rows[$this->engA->id]->achieved);
        $this->assertSame(75, $rows[$this->engA->id]->pct);

        $this->as($this->engA)->get(route('targets.index'))->assertOk()->assertSee($this->engA->name)->assertDontSee($this->engN->name)->assertDontSee('Set monthly targets');
        $this->as($this->mgrDelhi)->get(route('targets.index'))->assertOk()->assertSee($this->engB->name)->assertDontSee($this->engN->name)->assertSee('Set monthly targets');
    }

    public function test_win_loss_groups_and_scope(): void
    {
        $comp = $this->makeClient('Rival Cooling', null, null, 'competitor');
        $this->win($this->projA, 1000000);
        $this->projB->forceFill(['stage' => 'lost', 'lost_reason' => 'Price', 'winning_competitor_id' => $comp->id, 'closed_at' => now(), 'value' => 500000])->save();
        $this->projN->forceFill(['stage' => 'lost', 'lost_reason' => 'Technical', 'closed_at' => now()])->save();

        $r = Performance::winLoss($this->mgrDelhi, 'reason', now()->startOfYear(), now()->endOfYear());
        $this->assertSame(['Price'], $r->pluck('label')->all()); // Noida's loss not visible to Delhi manager
        $c = Performance::winLoss($this->admin, 'competitor', now()->startOfYear(), now()->endOfYear());
        $this->assertContains('Rival Cooling', $c->pluck('label')->all());
        $o = Performance::winLoss($this->admin, 'owner', now()->startOfYear(), now()->endOfYear())->keyBy('label');
        $this->assertSame(100, $o[$this->engA->name]->rate);

        foreach (array_keys(Performance::GROUPS) as $g) {
            $this->as($this->mgrDelhi)->get(route('reports.winloss', ['group' => $g, 'period' => 'fy']))->assertOk();
        }
        $this->as($this->engA)->get(route('reports.winloss'))->assertForbidden();
        $this->as($this->admin)->get(route('reports.winloss', ['group' => 'projects.id; drop table x']))->assertSessionHasErrors('group');
    }

    public function test_monthly_report_page_and_email(): void
    {
        Mail::fake();
        $this->win($this->projA, 1200000, now()->subMonthNoOverflow());
        $this->as($this->director)->get(route('reports.monthly'))->assertOk()->assertSee('Monthly sales report')->assertSee('Project A');
        $this->as($this->mgrNoida)->get(route('reports.monthly'))->assertOk()->assertDontSee('Project A');
        $this->as($this->engA)->get(route('reports.monthly'))->assertForbidden();
        $this->as($this->admin)->get(route('reports.monthly', ['month' => 'bad']))->assertSessionHasErrors('month');

        $this->artisan('crm:monthly-report')->assertSuccessful();
        Mail::assertSent(MonthlyReportMail::class, 2); // admin + director only
        Mail::assertSent(MonthlyReportMail::class, fn ($m) => $m->hasTo($this->director->email) && $m->summary['won'] === 1);
    }
}
