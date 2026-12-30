<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require_once __DIR__ . '/Text.php';

/** A one-day, open itinerary. The first stop is the starting location. */
final class LcEpRouteSchedule
{
    private $appointments = [];
    private $dwell = [];
    private $matrix;
    private $start;

    private static function clock($value): int
    {
        if (!is_string($value) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value)) {
            throw new DomainException(LcepText::t('Podaj godzinę w formacie GG:MM.'));
        }
        return 3600 * (int)substr($value, 0, 2) + 60 * (int)substr($value, 3, 2);
    }

    private function __construct(array $stops, array $matrix, string $start)
    {
        if (count($stops) > 80) {
            throw new DomainException(LcepText::t('Plan dnia mieści do 80 przystanków.'));
        }
        $this->start = self::clock($start);
        foreach ($stops as $stop) {
            $time = $stop['time'] ?? '';
            $this->appointments[] = $time === '' ? null : self::clock($time);
            $dwell = $stop['dwell'] ?? 0;
            if ($dwell === '') {
                $dwell = 0;
            }
            if ((!is_int($dwell) && !(is_string($dwell) && preg_match('/^\d{1,4}$/D', $dwell)))
                || (int)$dwell < 0 || (int)$dwell > 1440) {
                throw new DomainException(LcepText::t('Czas postoju podaj w pełnych minutach od 0 do 1440.'));
            }
            $this->dwell[] = 60 * (int)$dwell;
        }
        // Keep unknown legs unknown. A zero-distance trip between two stops is valid.
        $this->matrix = [];
        foreach ($this->dwell as $from => $_) {
            foreach ($this->dwell as $to => $unused) {
                $cell = $matrix[$from][$to] ?? null;
                if (!is_array($cell) || !self::quantity($cell['meters'] ?? null) || !self::quantity($cell['seconds'] ?? null)) {
                    $this->matrix[$from][$to] = null;
                } else {
                    $this->matrix[$from][$to] = ['meters'=>$cell['meters'], 'seconds'=>(int)ceil($cell['seconds'])];
                }
            }
        }
    }

    private static function quantity($value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value) && $value >= 0 && $value < PHP_INT_MAX / 200;
    }

    public static function analyze(array $stops, array $matrix, string $start = '08:00'): array
    {
        $schedule = new self($stops, $matrix, $start);
        return $schedule->evaluate(array_keys($schedule->dwell));
    }

    /** Pure preview. Preserve the saved order on a tie or if every alternative has an unknown leg. */
    public static function suggest(array $stops, array $matrix, string $start = '08:00'): array
    {
        $schedule = new self($stops, $matrix, $start);
        $saved = $schedule->evaluate(array_keys($schedule->dwell));
        if (count($stops) < 3) {
            return $saved;
        }
        $best = $saved;
        $consider = static function (array $order) use ($schedule, &$best) {
            $plan = $schedule->evaluate($order);
            if ($plan['missing_legs'] === 0 && self::score($plan) < self::score($best)) {
                $best = $plan;
            }
        };
        // Above the exact-search limit, insert flexible stops around chronological appointments.
        // Running both insertion orders reduces dependence on the order of data entry.
        $timed = $flexible = [];
        foreach ($schedule->appointments as $index => $time) {
            if ($index === 0) {
                continue;
            }
            if ($time === null) {
                $flexible[] = $index;
            } else {
                $timed[] = $index;
            }
        }
        usort($timed, static function ($left, $right) use ($schedule) {
            return [$schedule->appointments[$left], $left] <=> [$schedule->appointments[$right], $right];
        });
        array_unshift($timed, 0);
        $consider($schedule->insertStops($timed, $flexible));
        if (count($flexible) > 1) {
            $consider($schedule->insertStops($timed, array_reverse($flexible)));
        }
        if (count($stops) <= 11) {
            $schedule->searchFeasible($consider);
        }
        return $best;
    }

    private function evaluate(array $order): array
    {
        $arrival = $this->start;
        $visits = $legs = [];
        $meters = $drive = $waiting = $dwell = $missing = $lateCount = $maxLate = $totalLate = 0;
        foreach ($order as $position => $index) {
            if ($position > 0) {
                $from = $order[$position - 1];
                $leg = $this->matrix[$from][$index];
                $legs[] = ['from'=>$from, 'to'=>$index, 'meters'=>$leg['meters'] ?? null, 'seconds'=>$leg['seconds'] ?? null];
                if ($leg === null) {
                    ++$missing;
                    $arrival = null;
                } else {
                    $meters += $leg['meters'];
                    $drive += $leg['seconds'];
                    if ($arrival !== null) {
                        $arrival += $leg['seconds'];
                    }
                }
            }
            $appointment = $this->appointments[$index];
            $wait = $late = null;
            if ($arrival !== null) {
                $wait = $appointment === null ? 0 : max(0, $appointment - $arrival);
                $late = $appointment === null ? 0 : max(0, $arrival - $appointment);
                $waiting += $wait;
                $maxLate = max($maxLate, $late);
                $totalLate += $late;
                if ($late > 0) {
                    ++$lateCount;
                }
            }
            $start = $arrival !== null ? $arrival + $wait : null;
            $departure = $start !== null ? $start + $this->dwell[$index] : null;
            $dwell += $this->dwell[$index];
            $visits[] = ['index'=>$index, 'arrival'=>$arrival, 'start'=>$start, 'departure'=>$departure, 'wait'=>$wait, 'late'=>$late];
            $arrival = $departure;
        }
        return [
            'order'=>$order, 'visits'=>$visits, 'legs'=>$legs, 'meters'=>$missing ? null : $meters,
            'drive_seconds'=>$missing ? null : $drive, 'wait_seconds'=>$missing ? null : $waiting, 'dwell_seconds'=>$dwell,
            'finish'=>$order ? $arrival : null, 'feasible'=>$lateCount ? false : ($missing || !$order ? null : true),
            'missing_legs'=>$missing, 'late_count'=>$lateCount, 'max_late'=>$maxLate, 'total_late'=>$totalLate,
            'changed'=>$order !== array_keys($this->dwell),
        ];
    }

    private static function score(array $plan): array
    {
        return [$plan['missing_legs'], $plan['late_count'], $plan['max_late'], $plan['total_late'],
            $plan['drive_seconds'] ?? PHP_INT_MAX, $plan['meters'] ?? PHP_INT_MAX, $plan['finish'] ?? PHP_INT_MAX];
    }

    private function insertStops(array $order, array $flexible): array
    {
        foreach ($flexible as $index) {
            $bestScore = $bestOrder = null;
            for ($position = 1; $position <= count($order); ++$position) {
                $candidate = $order;
                array_splice($candidate, $position, 0, [$index]);
                $score = self::score($this->evaluate($candidate));
                if ($bestScore === null || $score < $bestScore) {
                    $bestScore = $score;
                    $bestOrder = $candidate;
                }
            }
            $order = $bestOrder;
        }
        return $order;
    }

    /** Earliest departure at a (visited set, last stop) dominates later departures for meeting feasibility. */
    private function searchFeasible(callable $consider): void
    {
        $first = $this->evaluate([0]);
        if (!$first['feasible']) {
            return;
        }
        $full = (1 << (count($this->dwell) - 1)) - 1;
        $states = [0 => [0 => [$first['finish'], 0, 0, null]]];
        for ($mask = 0; $mask < $full; ++$mask) {
            foreach ($states[$mask] ?? [] as $last => $state) {
                for ($next = 1; $next < count($this->dwell); ++$next) {
                    $bit = 1 << ($next - 1);
                    $leg = $this->matrix[$last][$next];
                    if (($mask & $bit) || $leg === null) {
                        continue;
                    }
                    $arrival = $state[0] + $leg['seconds'];
                    $appointment = $this->appointments[$next];
                    if ($appointment !== null && $arrival > $appointment) {
                        continue;
                    }
                    $newMask = $mask | $bit;
                    $label = [($appointment ?? $arrival) + $this->dwell[$next],
                        $state[1] + $leg['seconds'], $state[2] + $leg['meters'], $last];
                    if (!isset($states[$newMask][$next]) || $label < $states[$newMask][$next]) {
                        $states[$newMask][$next] = $label;
                    }
                }
            }
        }
        foreach ($states[$full] ?? [] as $last => $label) {
            $mask = $full;
            $reversed = [];
            while ($mask !== 0) {
                $reversed[] = $last;
                $previous = $states[$mask][$last][3];
                $mask ^= 1 << ($last - 1);
                $last = $previous;
            }
            $reversed[] = 0;
            $consider(array_reverse($reversed));
        }
    }
}
