<?php

namespace App\Http\Controllers;

use App\Models\Todo;

class DashboardController extends Controller
{
    public function getTodosPercentages()
    {
        $user = get_user_by_auth_header();

        /** @var Todo[] $todos */
        $todos = $user->todos;

        $byDates = $this->pastDaysStats($todos);

        $byPercentage = [
            'below_50' => 0,
            'above_50' => 0,
            '100' => 0
        ];

        foreach ($byDates as $byDate) {
            if ($byDate['completed'] === $byDate['total']) {
                $byPercentage['100']++;
            } else if ($byDate['completed'] < ($byDate['total'] / 2)) {
                $byPercentage['below_50']++;
            } else {
                $byPercentage['above_50']++;
            }
        }

        return response()->json($byPercentage);
    }

    public function getTodosDaysCount()
    {
        $user = get_user_by_auth_header();

        /** @var Todo[] $todos */
        $todos = $user->todos;

        // "Giorni completati": past-or-today days whose todos are all completed
        // (shown in the dashboard as <completed days> / <days with todos>).
        $completedDays = array_filter(
            $this->pastDaysStats($todos),
            fn (array $day) => $day['completed'] === $day['total']
        );

        return response()->json(count($completedDays));
    }

    /**
     * Per-day completed/total counters for every day up to today (Europe/Rome).
     *
     * @param iterable<Todo> $todos
     * @return array<string, array{completed: int, total: int}>
     */
    private function pastDaysStats(iterable $todos): array
    {
        $today = Todo::today();
        $byDates = [];

        foreach ($todos as $todo) {
            $day = substr((string) $todo->due_date, 0, 10);

            if ($day > $today) {
                continue;
            }

            if (!isset($byDates[$day])) {
                $byDates[$day] = [
                    'completed' => 0,
                    'total' => 0
                ];
            }

            if ($todo->completed) {
                $byDates[$day]['completed']++;
            }

            $byDates[$day]['total']++;
        }

        return $byDates;
    }
}
