<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\Delivery;
use App\Models\ProjectInvestment;
use App\Models\ProjectTask;
use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class WorkspaceAppController extends Controller
{
    public function kanban(Request $request)
    {
        $query = ProjectTask::with([
            'project:id,project_code,project_name,status',
            'assignee:id,name,email',
        ]);

        if ($request->filled('project_id')) {
            if ($request->project_id === 'general') {
                $query->whereNull('project_investment_id');
            } else {
                $query->where('project_investment_id', $request->project_id);
            }
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        $tasks = $query->orderBy('sort_order')->orderBy('id', 'desc')->get();

        $projects = Schema::hasTable('project_investments')
            ? ProjectInvestment::select('id', 'project_code', 'project_name', 'status')
                ->orderBy('id', 'desc')
                ->limit(200)
                ->get()
            : collect();

        $users = Schema::hasTable('users')
            ? User::select('id', 'name', 'role')->orderBy('name')->get()
            : collect();

        return response()->json([
            'tasks' => $tasks,
            'projects' => $projects,
            'users' => $users,
            'stats' => [
                'total' => $tasks->count(),
                'todo' => $tasks->where('status', ProjectTask::STATUS_TODO)->count(),
                'in_progress' => $tasks->where('status', ProjectTask::STATUS_IN_PROGRESS)->count(),
                'in_review' => $tasks->where('status', ProjectTask::STATUS_IN_REVIEW)->count(),
                'completed' => $tasks->where('status', ProjectTask::STATUS_COMPLETED)->count(),
            ],
        ]);
    }

    public function storeKanbanTask(Request $request)
    {
        $validated = $request->validate([
            'project_investment_id' => 'nullable|exists:project_investments,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|in:todo,in_progress,in_review,completed,cancelled',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'due_date' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
            'sort_order' => 'nullable|integer',
        ]);

        $status = $validated['status'] ?? ProjectTask::STATUS_TODO;

        $task = ProjectTask::create([
            'project_investment_id' => $validated['project_investment_id'] ?? null,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'status' => $status,
            'priority' => $validated['priority'] ?? ProjectTask::PRIORITY_MEDIUM,
            'due_date' => $validated['due_date'] ?? null,
            'assigned_to' => $validated['assigned_to'] ?? null,
            'created_by' => auth()->id(),
            'progress' => $status === ProjectTask::STATUS_COMPLETED ? 100 : ($status === ProjectTask::STATUS_IN_REVIEW ? 75 : ($status === ProjectTask::STATUS_IN_PROGRESS ? 25 : 0)),
            'completed_date' => $status === ProjectTask::STATUS_COMPLETED ? now() : null,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $task->load([
            'project:id,project_code,project_name,status',
            'assignee:id,name,email',
        ]);

        return response()->json($task, 201);
    }

    public function calendar(Request $request)
    {
        $year = (int) ($request->query('year') ?: now()->year);
        $month = (int) ($request->query('month') ?: now()->month);
        $month = max(1, min(12, $month));

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth()->toDateString();
        $end = Carbon::createFromDate($year, $month, 1)->endOfMonth()->toDateString();

        $events = [];

        // 1. Custom Calendar Events
        if (Schema::hasTable('calendar_events')) {
            $customEvents = CalendarEvent::with('project:id,project_code,project_name')
                ->whereBetween('event_date', [$start, $end])
                ->orderBy('event_date')
                ->orderBy('event_time')
                ->get();

            foreach ($customEvents as $ev) {
                $dateStr = $ev->event_date instanceof Carbon ? $ev->event_date->format('Y-m-d') : substr((string) $ev->event_date, 0, 10);
                $events[] = [
                    'uid' => 'custom-' . $ev->id,
                    'id' => $ev->id,
                    'source' => 'custom',
                    'editable' => true,
                    'title' => $ev->title,
                    'date' => $dateStr,
                    'day' => (int) substr($dateStr, 8, 2),
                    'time' => $ev->event_time ?: '09:00',
                    'color' => in_array($ev->color, ['info', 'success', 'warning', 'destructive'], true) ? $ev->color : 'info',
                    'notes' => $ev->notes,
                    'project_investment_id' => $ev->project_investment_id,
                    'badge' => $ev->project ? $ev->project->project_code : 'Agenda',
                    'href' => $ev->project_investment_id ? '/dashboard/projects/' . $ev->project_investment_id : null,
                ];
            }
        }

        // 2. Project Milestones (Start Date & Target End Date)
        if (Schema::hasTable('project_investments')) {
            $projects = ProjectInvestment::where(function ($q) use ($start, $end) {
                $q->whereBetween('start_date', [$start, $end])
                  ->orWhereBetween('expected_end_date', [$start, $end]);
            })->get(['id', 'project_code', 'project_name', 'start_date', 'expected_end_date', 'status']);

            foreach ($projects as $prj) {
                if ($prj->start_date) {
                    $d = $prj->start_date->format('Y-m-d');
                    if ($d >= $start && $d <= $end) {
                        $events[] = [
                            'uid' => 'prj-start-' . $prj->id,
                            'id' => $prj->id,
                            'source' => 'project',
                            'editable' => false,
                            'title' => 'Mulai: ' . ($prj->project_name ?: $prj->project_code),
                            'date' => $d,
                            'day' => (int) substr($d, 8, 2),
                            'time' => '08:30',
                            'color' => 'info',
                            'notes' => $prj->project_code,
                            'badge' => 'Proyek',
                            'href' => '/dashboard/projects/' . $prj->id,
                        ];
                    }
                }
                if ($prj->expected_end_date) {
                    $d = $prj->expected_end_date->format('Y-m-d');
                    if ($d >= $start && $d <= $end) {
                        $events[] = [
                            'uid' => 'prj-end-' . $prj->id,
                            'id' => $prj->id,
                            'source' => 'project',
                            'editable' => false,
                            'title' => 'Target Selesai: ' . ($prj->project_name ?: $prj->project_code),
                            'date' => $d,
                            'day' => (int) substr($d, 8, 2),
                            'time' => '17:00',
                            'color' => $prj->status === 'completed' ? 'success' : 'warning',
                            'notes' => $prj->project_code,
                            'badge' => 'Target Proyek',
                            'href' => '/dashboard/projects/' . $prj->id,
                        ];
                    }
                }
            }
        }

        // 3. Project Tasks Due Dates
        if (Schema::hasTable('project_tasks')) {
            $tasks = ProjectTask::with('project:id,project_code,project_name')
                ->whereNotNull('due_date')
                ->whereBetween('due_date', [$start, $end])
                ->where('status', '!=', ProjectTask::STATUS_CANCELLED)
                ->get();

            foreach ($tasks as $t) {
                $d = $t->due_date->format('Y-m-d');
                $color = $t->status === ProjectTask::STATUS_COMPLETED
                    ? 'success'
                    : (in_array($t->priority, ['high', 'urgent'], true) ? 'destructive' : 'warning');

                $events[] = [
                    'uid' => 'task-' . $t->id,
                    'id' => $t->id,
                    'source' => 'task',
                    'editable' => false,
                    'title' => $t->title,
                    'date' => $d,
                    'day' => (int) substr($d, 8, 2),
                    'time' => '16:00',
                    'color' => $color,
                    'notes' => $t->project ? $t->project->project_name : 'Kanban Tugas',
                    'badge' => 'Tugas',
                    'href' => '/dashboard/kanban',
                ];
            }
        }

        // 4. Deliveries
        if (Schema::hasTable('deliveries')) {
            $deliveries = Delivery::whereBetween('shipped_date', [$start, $end])
                ->limit(100)
                ->get(['id', 'tracking_number', 'destination', 'shipped_date', 'status']);

            foreach ($deliveries as $del) {
                if (!$del->shipped_date) {
                    continue;
                }
                $d = $del->shipped_date->format('Y-m-d');
                $events[] = [
                    'uid' => 'del-' . $del->id,
                    'id' => $del->id,
                    'source' => 'delivery',
                    'editable' => false,
                    'title' => 'Kirim: ' . ($del->tracking_number ?: '#' . $del->id),
                    'date' => $d,
                    'day' => (int) substr($d, 8, 2),
                    'time' => '10:00',
                    'color' => 'success',
                    'notes' => $del->destination,
                    'badge' => 'Pengiriman',
                    'href' => '/dashboard/deliveries',
                ];
            }
        }

        // 5. Sales Due Dates (if column exists)
        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'due_date')) {
            $sales = Sale::whereNotNull('due_date')
                ->whereBetween('due_date', [$start, $end])
                ->where('status', '!=', 'cancelled')
                ->limit(100)
                ->get(['id', 'invoice_number', 'due_date', 'status']);

            foreach ($sales as $sale) {
                $d = substr((string) $sale->due_date, 0, 10);
                $events[] = [
                    'uid' => 'sale-due-' . $sale->id,
                    'id' => $sale->id,
                    'source' => 'sale',
                    'editable' => false,
                    'title' => 'Jatuh Tempo: ' . ($sale->invoice_number ?: '#' . $sale->id),
                    'date' => $d,
                    'day' => (int) substr($d, 8, 2),
                    'time' => '15:00',
                    'color' => $sale->status === 'completed' ? 'success' : 'destructive',
                    'notes' => 'Invoice Penjualan',
                    'badge' => 'Invoice',
                    'href' => '/dashboard/sales/' . $sale->id . '/view',
                ];
            }
        }

        usort($events, function ($a, $b) {
            return [$a['date'], $a['time']] <=> [$b['date'], $b['time']];
        });

        $projectsList = Schema::hasTable('project_investments')
            ? ProjectInvestment::select('id', 'project_code', 'project_name')->orderBy('id', 'desc')->limit(100)->get()
            : collect();

        return response()->json([
            'year' => $year,
            'month' => $month,
            'events' => $events,
            'projects' => $projectsList,
            'summary' => [
                'total' => count($events),
                'custom' => count(array_filter($events, fn ($e) => $e['source'] === 'custom')),
                'projects' => count(array_filter($events, fn ($e) => in_array($e['source'], ['project', 'task'], true))),
                'operations' => count(array_filter($events, fn ($e) => in_array($e['source'], ['delivery', 'sale'], true))),
            ],
        ]);
    }

    public function storeCalendarEvent(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'event_date' => 'required|date',
            'event_time' => 'nullable|string|max:10',
            'color' => 'nullable|in:info,success,warning,destructive',
            'notes' => 'nullable|string|max:1000',
            'project_investment_id' => 'nullable|exists:project_investments,id',
        ]);

        $event = CalendarEvent::create([
            'title' => trim($validated['title']),
            'event_date' => $validated['event_date'],
            'event_time' => $validated['event_time'] ?: '09:00',
            'color' => $validated['color'] ?? 'info',
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'project_investment_id' => $validated['project_investment_id'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return response()->json($event, 201);
    }

    public function updateCalendarEvent(Request $request, CalendarEvent $event)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'event_date' => 'required|date',
            'event_time' => 'nullable|string|max:10',
            'color' => 'nullable|in:info,success,warning,destructive',
            'notes' => 'nullable|string|max:1000',
            'project_investment_id' => 'nullable|exists:project_investments,id',
        ]);

        $event->update([
            'title' => trim($validated['title']),
            'event_date' => $validated['event_date'],
            'event_time' => $validated['event_time'] ?: '09:00',
            'color' => $validated['color'] ?? 'info',
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'project_investment_id' => $validated['project_investment_id'] ?? null,
        ]);

        return response()->json($event);
    }

    public function destroyCalendarEvent(CalendarEvent $event)
    {
        $event->delete();
        return response()->json(['message' => 'Event deleted successfully']);
    }
}
