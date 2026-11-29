<?php

namespace Tests\Feature;

use App\Models\ProjectInvestment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorkspaceAppTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['admin@example.test'],
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('project_investments', function (Blueprint $table) {
            $table->id();
            $table->string('project_code')->nullable();
            $table->string('project_name')->nullable();
            $table->string('status')->default('active');
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_investment_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 32)->default('todo');
            $table->string('priority', 20)->default('medium');
            $table->date('due_date')->nullable();
            $table->date('completed_date')->nullable();
            $table->integer('progress')->default(0);
            $table->foreignId('assigned_to')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->date('event_date');
            $table->string('event_time', 10)->default('09:00');
            $table->string('color', 20)->default('info');
            $table->text('notes')->nullable();
            $table->foreignId('project_investment_id')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        $this->actingAs(User::create([
            'name' => 'Admin MDI',
            'email' => 'admin@example.test',
            'role' => 'superadmin',
        ]), 'sanctum');
    }

    public function test_kanban_and_calendar_workspace_endpoints_work_end_to_end(): void
    {
        $project = ProjectInvestment::create([
            'project_code' => 'PRJ-2026-001',
            'project_name' => 'FTTH Backbone',
            'status' => 'active',
            'start_date' => '2026-11-05',
            'expected_end_date' => '2026-11-28',
        ]);

        // 1. Create general & project-linked Kanban tasks
        $generalTask = $this->postJson('/api/workspace/kanban/tasks', [
            'title' => 'Audit stok gudang pusat',
            'status' => 'todo',
            'priority' => 'medium',
            'due_date' => '2026-11-15',
        ])->assertCreated()->json();

        $projectTask = $this->postJson('/api/workspace/kanban/tasks', [
            'project_investment_id' => $project->id,
            'title' => 'Instalasi OLT V5808',
            'status' => 'in_progress',
            'priority' => 'high',
            'due_date' => '2026-11-20',
        ])->assertCreated()->json();

        // Move task to DropX 'in_review' stage and then 'completed'
        $this->postJson('/api/project-tasks/' . $projectTask['id'] . '/status', ['status' => 'in_review'])
            ->assertOk()
            ->assertJsonPath('status', 'in_review');

        $kanban = $this->getJson('/api/workspace/kanban')->assertOk()->json();
        $this->assertSame(2, $kanban['stats']['total']);
        $this->assertSame(1, $kanban['stats']['in_review']);

        // 2. Create, update, list, and delete Calendar Events + aggregate Project & Task dates
        $ev = $this->postJson('/api/workspace/calendar/events', [
            'title' => 'Kickoff Meeting Klien',
            'event_date' => '2026-11-10',
            'event_time' => '10:30',
            'color' => 'info',
            'project_investment_id' => $project->id,
        ])->assertCreated()->json();

        $cal = $this->getJson('/api/workspace/calendar?year=2026&month=11')
            ->assertOk()
            ->json();

        // 1 custom event + 2 project dates (start & end) + 2 task due dates = 5 events
        $this->assertSame(5, $cal['summary']['total']);
        $this->assertSame(1, $cal['summary']['custom']);
        $this->assertSame(4, $cal['summary']['projects']);

        $this->putJson('/api/workspace/calendar/events/' . $ev['id'], [
            'title' => 'Kickoff & Survey Lokasi',
            'event_date' => '2026-11-11',
            'event_time' => '13:00',
            'color' => 'success',
        ])->assertOk()->assertJsonPath('title', 'Kickoff & Survey Lokasi');

        $this->deleteJson('/api/workspace/calendar/events/' . $ev['id'])->assertOk();
        $this->assertDatabaseMissing('calendar_events', ['id' => $ev['id']]);
        $this->deleteJson('/api/project-tasks/' . $generalTask['id'])->assertOk();
    }
}
