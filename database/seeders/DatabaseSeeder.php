<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Guarantee;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * FAKE demo data only. Every name, number and email below is invented.
 * Refuses to run in production so demo accounts never reach a live system.
 */
class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Demo-password-2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo data must never be seeded in production.');
        }

        $delhi = Branch::create(['name' => 'Delhi', 'city' => 'New Delhi']);
        $noida = Branch::create(['name' => 'Noida', 'city' => 'Noida']);

        $pw = Hash::make(self::DEMO_PASSWORD);
        $mk = function (string $name, string $email, string $role, ?Branch $b) use ($pw) {
            $u = new User(['name' => $name, 'email' => $email, 'phone' => '+9198100'.random_int(10000, 99999)]);
            $u->password = $pw;
            $u->role = $role;
            $u->branch_id = $b?->id;
            $u->is_active = true;

            $u->save();

            return $u;
        };
        $admin = $mk('Asha Admin', 'admin@demo.test', 'admin', null);
        $director = $mk('Dev Director', 'director@demo.test', 'director', null);
        $mgrD = $mk('Meera Kapoor', 'manager.delhi@demo.test', 'sales_manager', $delhi);
        $mgrN = $mk('Naveen Rao', 'manager.noida@demo.test', 'sales_manager', $noida);
        $eng1 = $mk('Rohit Sharma', 'rohit@demo.test', 'sales_engineer', $delhi);
        $eng2 = $mk('Priya Verma', 'priya@demo.test', 'sales_engineer', $delhi);
        $eng3 = $mk('Imran Khan', 'imran@demo.test', 'sales_engineer', $noida);

        $client = function (string $name, string $type, ?string $sector, string $city, ?Branch $b, ?User $owner) {
            $c = new Client(['name' => $name, 'type' => $type, 'sector' => $sector, 'city' => $city]);
            $c->branch_id = $b?->id;
            $c->owner_id = $owner?->id;
            $c->save();

            return $c;
        };
        $clients = [
            $client('Northern Institute of Medical Sciences (demo)', 'client', 'Healthcare', 'New Delhi', $delhi, $eng1),
            $client('Central Works Division XII (demo)', 'client', 'Government', 'New Delhi', $delhi, $eng2),
            $client('Indus Power Corporation (demo)', 'client', 'PSU', 'Noida', $noida, $eng3),
            $client('Station HQ Cantonment (demo)', 'client', 'Defence', 'Delhi Cantt', $delhi, $mgrD),
            $client('Skyline Business Park (demo)', 'client', 'Commercial', 'Gurugram', $delhi, $eng1),
            $client('Greenfield University (demo)', 'client', 'Education', 'Greater Noida', $noida, $eng3),
            $client('Hotel Aravali Grand (demo)', 'client', 'Hospitality', 'New Delhi', $delhi, $eng2),
        ];
        $consultants = [
            $client('Mehta Building Services Consultants (demo)', 'consultant', null, 'New Delhi', null, null),
            $client('Arcon Architects (demo)', 'consultant', null, 'Noida', null, null),
        ];
        $competitors = [
            $client('CoolTech Engineers (demo)', 'competitor', null, 'Delhi', null, null),
            $client('Polar HVAC Projects (demo)', 'competitor', null, 'Faridabad', null, null),
        ];

        $people = ['Ramesh Gupta' => 'Executive Engineer (E&M)', 'Sunita Jain' => 'Purchase Manager', 'Col. A. Singh' => 'Garrison Engineer', 'Vikas Malhotra' => 'Facility Head', 'Dr. K. Nair' => 'Medical Superintendent', 'Anil Bose' => 'AGM Projects', 'Pooja Arora' => 'Admin Manager'];
        $contacts = [];
        $i = 0;
        foreach ($people as $name => $desig) {
            $cl = $clients[$i % count($clients)];
            $c = new Contact(['client_id' => $cl->id, 'name' => $name, 'designation' => $desig, 'phone' => '+9198'.str_pad((string) (11000000 + $i * 7919), 8, '0', STR_PAD_LEFT), 'email' => 'contact'.$i.'@client.demo.test', 'source' => ['Visiting card', 'Tender document', 'Phone call'][$i % 3], 'collected_on' => now()->subDays(40 + $i)]);
            $c->branch_id = $cl->branch_id;
            $c->owner_id = $cl->owner_id ?? $mgrD->id;
            $c->save();
            $contacts[] = $c;
            $i++;
        }

        $specs = [
            // name, client idx, pipeline, stage, value, owner, bid due offset, consultant idx
            ['OPD block VRF and ventilation', 0, 'tender', 'bid_submitted', 12500000, $eng1, 3, 0],
            ['Office complex chiller replacement', 1, 'tender', 'technical', 34000000, $eng2, -5, 0],
            ['Corporate office ducted split units', 2, 'tender', 'survey_boq', 4850000, $eng3, 9, 1],
            ['Officers mess AHU retrofit', 3, 'tender', 'qualified', 7600000, $mgrD, 14, null],
            ['Tower B VRF – floors 4 to 12', 4, 'direct', 'quote_sent', 9200000, $eng1, null, 0],
            ['New academic block HVAC', 5, 'tender', 'l1', 21000000, $eng3, -20, 1],
            ['Banquet hall cooling upgrade', 6, 'direct', 'negotiation', 3800000, $eng2, null, null],
            ['ICU clean room air handling', 0, 'tender', 'enquiry', 15000000, $eng1, 21, 0],
            ['Data centre precision cooling', 2, 'tender', 'loa', 18500000, $eng3, -40, null],
            ['Guest house split ACs', 3, 'direct', 'won', 1450000, $mgrD, null, null],
            ['Library ventilation fans', 5, 'tender', 'lost', 2600000, $eng3, -60, 1],
            ['Basement car park ventilation', 4, 'direct', 'enquiry', 2200000, $eng1, null, null],
            ['Ward block AMC renewal', 0, 'direct', 'site_survey', 950000, $eng2, null, null],
        ];

        foreach ($specs as $n => [$name, $ci, $pipe, $stage, $value, $owner, $due, $cons]) {
            $cl = $clients[$ci];
            $p = new Project([
                'name' => $name, 'pipeline' => $pipe, 'client_id' => $cl->id, 'contact_id' => $contacts[$ci % count($contacts)]->id,
                'consultant_id' => $cons !== null ? $consultants[$cons]->id : null,
                'source' => $pipe === 'tender' ? 'CPPP' : 'Repeat client', 'requirement_type' => ['VRF / VRV', 'Chiller plant', 'Ducted split', 'AHU / FCU'][$n % 4],
                'value' => $value, 'expected_close' => now()->addDays(30 + $n * 7),
            ]);
            $p->stage = $stage;
            $p->owner_id = $owner->id;
            $p->branch_id = $owner->branch_id;
            $order = array_keys(config("crm.pipelines.$pipe.stages"));
            $reached = $stage === 'lost' ? 3 : array_search($stage, $order, true);
            if ($pipe === 'tender') {
                $p->tender_portal = ['CPPP', 'GeM', 'DefProc'][$n % 3];
                $p->tender_ref = '2026_DEMO_'.(18000 + $n * 37);
                $p->bid_due = $due !== null ? today()->addDays($due) : null;
                $p->prebid_date = $due !== null ? today()->addDays($due - 10) : null;
                if ($reached >= 1) { $p->go_decision = true; }
                if ($reached >= 2) { $p->survey_date = today()->subDays(20); $p->survey_engineer_id = $owner->id; }
                if ($reached >= 3) { $p->bid_submitted_on = today()->subDays(2); }
                if ($reached >= 4) { $p->technical_result = 'cleared'; }
                if ($reached >= 5) { $p->l1_position = 'L1'; }
                if ($reached >= 6) { $p->final_value = (int) round($value * 0.96); $p->loa_number = 'LOA/DEMO/'.$n; $p->loa_date = today()->subDays(5); }
            } else {
                if ($reached >= 1) { $p->survey_date = today()->subDays(15); $p->survey_engineer_id = $owner->id; }
                if ($reached >= 3) { $p->final_value = (int) round($value * 0.95); }
                if ($stage === 'won') { $p->po_number = 'PO-DEMO-'.$n; $p->closed_at = now()->subDays(3); }
            }
            if ($stage === 'lost') { $p->lost_reason = 'Price'; $p->winning_competitor_id = $competitors[0]->id; $p->closed_at = now()->subDays(10); }
            $p->last_activity_at = $n === 3 ? now()->subDays(20) : now()->subDays($n % 5);
            $p->created_at = now()->subDays(50 - $n * 2);
            $p->save();

            $p->changes()->create(['field' => 'created', 'new_value' => 'enquiry', 'user_id' => $owner->id]);

            $needsQuote = ($pipe === 'tender' && $reached >= 2) || ($pipe === 'direct' && $reached >= 2) || $stage === 'lost';
            if ($needsQuote) {
                $q = new Quote(['discount_pct' => 5, 'valid_days' => 30, 'notes' => "Prices are ex-works plus GST.\nDelivery 6 to 8 weeks from PO."]);
                $q->project_id = $p->id;
                $q->revision = 0;
                $q->created_by = $owner->id;
                $q->status = $reached >= 3 || $stage === 'won' ? 'approved' : 'draft';
                $q->save();
                $scale = $value / 1000000;
                $q->items()->createMany([
                    ['section' => 'Outdoor units', 'description' => 'VRF outdoor unit 22 HP, inverter', 'make' => 'Make A', 'hsn' => '8415', 'unit' => 'Nos', 'qty' => max(1, round($scale / 2)), 'rate' => 780000, 'cost' => 640000, 'gst_pct' => 18, 'position' => 0],
                    ['section' => 'Indoor units', 'description' => 'Ceiling cassette indoor unit 2 TR', 'make' => 'Make A', 'hsn' => '8415', 'unit' => 'Nos', 'qty' => max(2, round($scale * 2)), 'rate' => 68000, 'cost' => 55000, 'gst_pct' => 18, 'position' => 1],
                    ['section' => 'Piping', 'description' => 'Copper refrigerant piping with insulation', 'make' => null, 'hsn' => '7411', 'unit' => 'Rmt', 'qty' => round($scale * 40), 'rate' => 1450, 'cost' => 1150, 'gst_pct' => 18, 'position' => 2],
                    ['section' => 'Installation', 'description' => 'Installation, testing and commissioning', 'make' => null, 'hsn' => '9954', 'unit' => 'Job', 'qty' => 1, 'rate' => (int) round($value * 0.08), 'cost' => (int) round($value * 0.06), 'gst_pct' => 18, 'position' => 3],
                ]);
                if ($n === 0) {
                    // A second revision waiting for the director: discount over 10%.
                    $q2 = $q->replicate(['status']);
                    $q2->revision = 1;
            $q2->discount_pct = 12;
                    $q2->status = 'pending';
                    $q2->submitted_at = now()->subHours(5);
                    $q2->save();
                    foreach ($q->items as $it) { $q2->items()->create($it->only(['section', 'description', 'make', 'hsn', 'unit', 'qty', 'rate', 'cost', 'gst_pct', 'position'])); }
                }
            }
            if ($pipe === 'tender' && $reached >= 3) {
                $p->guarantees()->create(['kind' => 'EMD', 'amount' => (int) round($value * 0.02), 'mode' => ['DD', 'BG', 'Online'][$n % 3], 'bank' => 'Demo Bank', 'number' => 'EMD'.(5500 + $n), 'issued_on' => today()->subDays(10), 'due_on' => today()->addDays([6, 14, 28, 45][$n % 4]), 'status' => 'active']);
            }
            if ($stage === 'loa') {
                $p->guarantees()->create(['kind' => 'PBG', 'amount' => (int) round($value * 0.05), 'mode' => 'BG', 'bank' => 'Demo Bank', 'number' => 'PBG'.(7700 + $n), 'issued_on' => today()->subDays(3), 'due_on' => today()->addDays(25), 'status' => 'active']);
            }

            foreach ([['call', 'Connected', 'Discussed site timings and tender scope.'], ['site_visit', null, 'Measured plant room and shaft sizes. Photos with the survey sheet.'], ['whatsapp', 'Sent details', 'Shared company profile and completion certificates.']] as $k => [$type, $outcome, $body]) {
                if ($k > $n % 3) { break; }
                $a = new Activity(['type' => $type, 'outcome' => $outcome, 'body' => $body]);
                $a->project_id = $p->id;
                $a->user_id = $owner->id;
                $a->created_at = now()->subDays(($n % 5) + $k * 3);
                $a->save();
            }

            if ($p->isOpen()) {
                $t = new Task(['title' => ['Call client about pre-bid queries', 'Get EMD DD from accounts', 'Send revised BOQ', 'Confirm survey date with site'][$n % 4], 'due_on' => today()->addDays(($n % 4) - 1)]);
                $t->project_id = $p->id;
                $t->assignee_id = $owner->id;
                $t->created_by = $owner->id;
                $t->branch_id = $p->branch_id;
                $t->save();
            }
        }

        // One project shared by the Delhi manager with an engineer who doesn't own it.
        $shared = Project::where('name', 'Officers mess AHU retrofit')->first();
        $shared->shares()->create(['user_id' => $eng2->id, 'can_edit' => true])->forceFill(['granted_by' => $mgrD->id])->save();

        // Demo: a few contacts have agreed to WhatsApp messages, so templates show.
        \App\Models\Contact::query()->orderBy('id')->limit(4)->update(['whatsapp_consent_at' => now()]);

        // Forecast demo: the owners are confident of two near-term projects.
        Project::whereNotIn('stage', ['won', 'lost'])->whereNotNull('expected_close')->orderBy('expected_close')->limit(2)->get()
            ->each(fn ($p) => $p->forceFill(['forecast_override' => 'Commit'])->save());

        // Demo monthly targets for this financial year: engineers ₹50 L, managers ₹1 Cr.
        [$fy] = \App\Support\Performance::fy();
        foreach (User::whereIn('role', ['sales_engineer', 'sales_manager'])->get() as $u) {
            for ($i = 0; $i < 12; $i++) {
                $t = new \App\Models\Target(['value' => $u->role === 'sales_manager' ? 1_00_00_000 : 50_00_000]);
                $t->user_id = $u->id;
                $t->period = $fy->copy()->addMonths($i)->format('Y-m');
                $t->set_by = $admin->id;
                $t->save();
            }
        }

        $this->history($clients, $consultants, $competitors, $contacts, $admin, $director, $mgrD, $mgrN, [$eng1, $eng2, $eng3, $mgrD, $mgrN]);

        $this->afterSales($clients, $admin, $mgrD, $eng1, $eng2, $eng3);

        // Demo alerts for the bell icon (emails go to the log locally).
        \App\Support\Alerts::generate();
    }

    /** Demo history: closed deals across this financial year, this week's movement, and follow-ups due. */
    private function history(array $clients, array $consultants, array $competitors, array $contacts, User $admin, User $director, User $mgrD, User $mgrN, array $owners): void
    {
        [$fy] = \App\Support\Performance::fy();
        $monthsSoFar = max(1, (int) $fy->diffInMonths(now()) + 1);
        $names = ['Chiller overhaul', 'VRF for admin wing', 'Cold room refrigeration', 'Kitchen exhaust and fresh air', 'Server room precision AC', 'Cassette units for clinic',
            'Hostel ventilation', 'AHU replacement – block C', 'Ductable units for showroom', 'Cooling tower retrofit', 'OT HVAC with HEPA', 'Split ACs for barracks',
            'Auditorium package units', 'Lab fume hood exhaust', 'Mall food court VRF', 'Hospital AMC – annual', 'Air curtains for entrance', 'Pharma clean room',
            'Staircase pressurisation', 'Heat pump for pool', 'Office fit-out VRF', 'Warehouse evaporative coolers', 'Control room AC with standby', 'Basement jet fans'];
        $reasons = ['Price', 'Price', 'Technical', 'Tender cancelled', 'No bid', 'Price', 'Other'];
        $sources = ['CPPP', 'GeM', 'Repeat client', 'Consultant', 'Referral', 'Website'];
        $types = ['VRF / VRV', 'Chiller plant', 'Ducted split', 'AHU / FCU'];
        $mix = [0, 1, 0, 1, 1, 0, 1, 0, 0, 1, 1, 0, 1, 0, 0, 1, 0, 1, 0, 0, 1, 0, 0, 1]; // 1 = lost, about 60% won

        foreach ($names as $n => $name) {
            $owner = $owners[$n % count($owners)];
            $ci = $n % count($clients);
            $won = $mix[$n] === 0;
            $pipe = $n % 3 === 0 ? 'direct' : 'tender';
            $value = [1850000, 4200000, 7600000, 2950000, 12800000, 980000, 5400000, 16500000][$n % 8] + $n * 115000;
            $closed = $fy->copy()->addMonths($n % $monthsSoFar)->addDays(($n * 5) % 25)->setTime(15, 0);
            if ($closed->isFuture()) { $closed = now()->subDays(1 + $n % 6); }

            $p = new Project(['name' => $name, 'pipeline' => $pipe, 'client_id' => $clients[$ci]->id, 'contact_id' => $contacts[$ci % count($contacts)]->id,
                'consultant_id' => $n % 2 ? $consultants[$n % count($consultants)]->id : null,
                'source' => $sources[$n % count($sources)], 'requirement_type' => $types[$n % 4], 'value' => $value, 'expected_close' => $closed->toDateString()]);
            $p->stage = $won ? 'won' : 'lost';
            $p->owner_id = $owner->id;
            $p->branch_id = $owner->branch_id;
            $p->closed_at = $closed;
            if ($pipe === 'tender') {
                $p->tender_portal = ['CPPP', 'GeM', 'DefProc'][$n % 3];
                $p->tender_ref = '2026_HIST_'.(21000 + $n * 41);
                $p->go_decision = true;
                $p->bid_submitted_on = $closed->copy()->subDays(30)->toDateString();
            }
            if ($won) {
                $p->final_value = (int) round($value * (0.92 + ($n % 5) / 100));
                if ($pipe === 'tender') { $p->technical_result = 'cleared'; $p->l1_position = 'L1'; $p->loa_number = 'LOA/HIST/'.$n; $p->loa_date = $closed->toDateString(); }
                $p->po_number = 'PO-HIST-'.(300 + $n);
            } else {
                $p->lost_reason = $reasons[$n % count($reasons)];
                if (in_array($p->lost_reason, ['Price', 'Technical'], true)) {
                    $p->winning_competitor_id = $competitors[$n % count($competitors)]->id;
                    $p->l1_rate = (int) round($value * 0.9);
                    if ($pipe === 'tender') { $p->l1_position = 'L'.(2 + $n % 2); }
                }
            }
            $p->last_activity_at = $closed;
            $p->created_at = $closed->copy()->subDays(45 + $n % 20);
            $p->save();

            foreach ([['created', null, 'enquiry', $p->created_at], ['stage', 'negotiation', $p->stage, $closed]] as [$f, $old, $new, $at]) {
                $p->changes()->create(['field' => $f, 'old_value' => $old, 'new_value' => $new, 'user_id' => $owner->id])->forceFill(['created_at' => $at])->save();
            }
            $a = new Activity(['type' => $won ? 'meeting' : 'call', 'outcome' => null, 'body' => $won ? 'Order confirmed. PO copy received from purchase.' : 'Client informed us the order went elsewhere.']);
            $a->project_id = $p->id;
            $a->user_id = $owner->id;
            $a->created_at = $closed;
            $a->save();
        }

        // More open work: tenders due this week, and quotes waiting for the director.
        $openSpecs = [['Metro depot ventilation', 'technical', 2], ['District hospital VRF', 'bid_submitted', 4], ['Court complex chillers', 'survey_boq', 5],
            ['IT park ducted units', 'qualified', 6], ['Army school classrooms AC', 'survey_boq', 1], ['Bank branch VRF rollout', 'enquiry', 12],
            ['Airport lounge cooling', 'qualified', 18], ['Stadium dressing rooms AC', 'enquiry', 25]];
        $template = Quote::with('items')->where('status', 'approved')->orderBy('id')->first();
        foreach ($openSpecs as $k => [$name, $stage, $due]) {
            $owner = $owners[$k % count($owners)];
            $ci = ($k + 2) % count($clients);
            $value = [8800000, 14200000, 26500000, 6300000, 3900000, 11800000, 9600000, 5200000][$k];
            $p = new Project(['name' => $name, 'pipeline' => 'tender', 'client_id' => $clients[$ci]->id, 'contact_id' => $contacts[$ci % count($contacts)]->id,
                'consultant_id' => $consultants[$k % count($consultants)]->id, 'source' => $sources[$k % 2], 'requirement_type' => $types[$k % 4],
                'value' => $value, 'expected_close' => today()->addDays(30 + $k * 9)]);
            $p->stage = $stage;
            $p->owner_id = $owner->id;
            $p->branch_id = $owner->branch_id;
            $p->tender_portal = ['CPPP', 'GeM', 'DefProc'][$k % 3];
            $p->tender_ref = '2026_OPEN_'.(30500 + $k * 23);
            $p->bid_due = today()->addDays($due);
            $p->prebid_date = today()->addDays($due - 8);
            $p->go_decision = $stage !== 'enquiry';
            if (in_array($stage, ['bid_submitted', 'technical'], true)) { $p->bid_submitted_on = today()->subDays(3); }
            $p->last_activity_at = now()->subDays($k % 4);
            $p->created_at = now()->subDays(10 + $k * 3);
            $p->save();
            $p->changes()->create(['field' => 'created', 'new_value' => 'enquiry', 'user_id' => $owner->id])->forceFill(['created_at' => now()->startOfWeek()->addHours(10 + $k)])->save();
            if ($template && $k < 3) {
                $q = $template->replicate(['status']);
                $q->project_id = $p->id;
                $q->revision = 0;
                $q->created_by = $owner->id;
                $q->discount_pct = 11 + $k;
                $q->status = 'pending';
                $q->submitted_at = now()->subHours(2 + $k * 6);
                $q->save();
                foreach ($template->items as $it) { $q->items()->create($it->only(['section', 'description', 'make', 'hsn', 'unit', 'qty', 'rate', 'cost', 'gst_pct', 'position'])); }
            }
        }

        // This week: new enquiries and stage moves, so the weekly report has rows.
        foreach (Project::whereNotIn('stage', ['won', 'lost'])->orderBy('id')->limit(6)->get() as $k => $p) {
            $at = now()->startOfWeek()->addDays(min($k, max(0, (int) now()->startOfWeek()->diffInDays(now()))))->setTime(11, 0);
            if ($at->isFuture()) { $at = now()->subHour(); }
            $p->changes()->create(['field' => 'stage', 'old_value' => 'enquiry', 'new_value' => $p->stage, 'user_id' => $p->owner_id])->forceFill(['created_at' => $at])->save();
        }

        // Follow-ups for the managers, director and admin, some due today and some overdue.
        $open = Project::whereNotIn('stage', ['won', 'lost'])->orderBy('id')->get();
        $todo = [[$mgrD, 'Review BOQ before bid submission', 0], [$mgrD, 'Call consultant on pending approvals', -2], [$mgrN, 'Visit Greenfield site with Imran', 1],
            [$mgrN, 'Chase EMD refund from last tender', -4], [$director, 'Approve discount on OPD quote', 0], [$director, 'Meet MD of Skyline Business Park', 3],
            [$admin, 'Check tender portal registrations are renewed', -1], [$admin, 'Send monthly pipeline to director', 0], [$admin, 'Add new engineer to Noida branch', 0], [$director, 'Sign PBG letter for data centre job', -1]];
        foreach ($todo as $k => [$u, $title, $due]) {
            $p = $open[$k % $open->count()];
            $t = new Task(['title' => $title, 'due_on' => today()->addDays($due)]);
            $t->project_id = $p->id;
            $t->assignee_id = $u->id;
            $t->created_by = $u->id;
            $t->branch_id = $p->branch_id;
            $t->save();
        }
    }

    /** B8 demo: price list, AMC contracts and service tickets. */
    private function afterSales(array $clients, User $admin, User $mgrD, User $eng1, User $eng2, User $eng3): void
    {
        $items = [
            // name, make, section, unit, hsn, rate, cost
            ['VRF outdoor unit 22 HP, inverter', 'Make A', 'Outdoor units', 'Nos', '8415', 780000, 640000],
            ['VRF outdoor unit 16 HP, inverter', 'Make A', 'Outdoor units', 'Nos', '8415', 590000, 482000],
            ['Ceiling cassette indoor unit 2 TR', 'Make A', 'Indoor units', 'Nos', '8415', 68000, 55000],
            ['Ducted indoor unit 3 TR', 'Make A', 'Indoor units', 'Nos', '8415', 92000, 74500],
            ['Hi-wall indoor unit 1.5 TR', 'Make B', 'Indoor units', 'Nos', '8415', 41000, 33000],
            ['Air cooled screw chiller 200 TR', 'Make C', 'Outdoor units', 'Nos', '8415', 9800000, 8150000],
            ['Air handling unit 10,000 CFM, double skin', 'Make D', 'Indoor units', 'Nos', '8415', 640000, 515000],
            ['GI ducting, 24 gauge, fabricated and installed', null, 'Ducting', 'Sqm', '7308', 1350, 1020],
            ['Copper refrigerant piping with insulation', null, 'Piping', 'Rmt', '7411', 1450, 1150],
            ['Nitrile rubber insulation 19 mm', null, 'Insulation', 'Sqm', '4016', 980, 760],
            ['Supply air diffuser 600 × 600, powder coated', null, 'Grilles & diffusers', 'Nos', '7610', 3200, 2400],
            ['Central controller, touch screen', 'Make A', 'Controls', 'Nos', '9032', 145000, 118000],
            ['Power cabling and isolators', null, 'Electrical', 'Lot', '8544', 85000, 66000],
            ['Installation, testing and commissioning', null, 'Installation', 'Job', '9954', 250000, 185000],
        ];
        foreach ($items as $n => [$name, $make, $section, $unit, $hsn, $rate, $cost]) {
            $p = new \App\Models\Product(['code' => 'HV-'.str_pad((string) ($n + 1), 3, '0', STR_PAD_LEFT), 'name' => $name, 'make' => $make, 'section' => $section, 'unit' => $unit, 'hsn' => $hsn, 'gst_pct' => 18, 'rate' => $rate, 'active' => true]);
            $p->cost = $cost;
            $p->save();
        }

        $amc = function (Client $c, string $site, string $equip, int $value, int $startDaysAgo, User $owner, ?string $no = null) {
            $a = new \App\Models\AmcContract(['client_id' => $c->id, 'contract_no' => $no, 'site' => $site, 'equipment' => $equip, 'kind' => 'comprehensive',
                'start_on' => today()->subDays($startDaysAgo), 'end_on' => today()->subDays($startDaysAgo)->addYear()->subDay(), 'value' => $value, 'visits_per_year' => 4]);
            $a->status = 'active';
            $a->owner_id = $owner->id;
            $a->branch_id = $owner->branch_id;
            $a->save();

            return $a;
        };
        $a1 = $amc($clients[0], 'OPD and ward blocks', '2 × 200 TR screw chillers, 18 AHUs', 1840000, 334, $eng1, 'NIMS/AMC/2025-26');
        $a2 = $amc($clients[6], 'Banquet and guest rooms', '64 VRF indoor units, 6 outdoor units', 620000, 120, $eng2, 'HAG/PO/7781');
        $a3 = $amc($clients[2], 'Corporate office', '22 ducted splits', 380000, 200, $eng3);
        $a4 = $amc($clients[4], 'Tower A common areas', '4 AHUs, 1 × 120 TR chiller', 940000, 30, $eng1);

        $ticket = function (Client $c, ?\App\Models\AmcContract $a, string $kind, string $title, string $priority, string $status, int $hoursAgo, ?User $to, User $owner, ?string $done = null) {
            $t = new \App\Models\ServiceTicket(['client_id' => $c->id, 'amc_contract_id' => $a?->id, 'kind' => $kind, 'title' => $title, 'priority' => $priority]);
            $t->status = $status;
            $t->owner_id = $owner->id;
            $t->branch_id = $owner->branch_id;
            $t->assigned_to = $to?->id;
            $t->created_at = now()->subHours($hoursAgo);
            $t->due_at = \App\Models\ServiceTicket::dueFrom($priority, $t->created_at);
            if ($done) {
                $t->resolution = $done;
                $t->resolved_at = now()->subHours(max(0, $hoursAgo - 6));
            }
            $t->save();
        };
        $ticket($clients[0], $a1, 'complaint', 'Chiller 2 tripping on high pressure', 'critical', 'in_progress', 6, $eng1, $mgrD);
        $ticket($clients[0], $a1, 'pm_visit', 'Quarterly PM visit · OPD and ward blocks', 'normal', 'resolved', 240, $eng1, $eng1, 'Cleaned condenser coils, checked refrigerant charge, replaced 6 AHU filters.');
        $ticket($clients[0], $a1, 'pm_visit', 'Quarterly PM visit · OPD and ward blocks', 'normal', 'closed', 1900, $eng1, $eng1, 'Routine PM done.');
        $ticket($clients[6], $a2, 'complaint', 'Banquet hall 2 not cooling', 'high', 'open', 30, $eng2, $eng2);
        $ticket($clients[2], $a3, 'complaint', 'Water leak from ducted unit, 3rd floor', 'normal', 'open', 10, $eng3, $eng3);
        $ticket($clients[4], null, 'complaint', 'Noise from AHU-3 (no AMC, chargeable)', 'low', 'open', 20, null, $eng1);
    }
}
