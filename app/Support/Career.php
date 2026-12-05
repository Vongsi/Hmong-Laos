<?php

namespace App\Support;

/**
 * A member's work experience and education (users.work_history, users.education): as many rows as they like, added
 * on My account (App\Livewire\MemberCareer) and shown on their profile (App\Livewire\MemberProfile). The team sees
 * and can change them in the control panel (resources/blueprints/user.yaml). Rows are kept newest first: what they
 * do now, then by the year it ended or began.
 */
final class Career
{
    const WORK = 'work_history';

    const EDUCATION = 'education';

    /** Most rows a member can add. */
    const MAX = [self::WORK => 20, self::EDUCATION => 10];

    /** Each row's fields. "current": they still work or study there, so it has no end year. */
    const FIELDS = [
        self::WORK => ['title', 'organization', 'place', 'from', 'to', 'current', 'description'],
        self::EDUCATION => ['level', 'school', 'subject', 'from', 'to', 'current'],
    ];

    /** Education levels, as in Laos: their names are site.career.levels.* */
    const LEVELS = ['primary', 'lower_secondary', 'upper_secondary', 'vocational', 'diploma', 'bachelor', 'master', 'doctorate', 'other'];

    const FIRST_YEAR = 1940;

    /** The years members choose from, this year first. */
    public static function years(): array
    {
        return range((int) now()->year, self::FIRST_YEAR);
    }

    /**
     * Rows as they are saved: only their fields, text without HTML, years as numbers, no end year while current, no
     * empty rows, newest first. Used for every save (App\Models\User), so the control panel's are cleaned too.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function clean(string $list, mixed $rows): array
    {
        $clean = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $values = [];
            foreach (self::FIELDS[$list] as $field) {
                $value = $row[$field] ?? null;
                $values[$field] = match ($field) {
                    'from', 'to' => self::year($value),
                    'current' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                    'level' => in_array($value, self::LEVELS, true) ? $value : null,
                    'description' => PlainText::lines(is_string($value) ? $value : '') ?: null,
                    default => PlainText::line(is_scalar($value) ? (string) $value : '') ?: null,
                };
            }
            if ($values['current']) {
                $values['to'] = null;
            }
            // "Now" ticked on a row with nothing else is still an empty row.
            if (array_filter(array_diff_key($values, ['current' => true]), fn ($value) => $value !== null)) {
                $clean[] = $values;
            }
        }

        return self::sorted($clean);
    }

    /** Newest first: what they do now, then by the year it ended (or began). */
    public static function sorted(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => self::order($b) <=> self::order($a));

        return $rows;
    }

    /** "2015 – 2020", "2018 – now", "2012", or nothing without years. */
    public static function period(array $row): string
    {
        $from = $row['from'] ?? null;
        $to = ! empty($row['current']) ? __('site.career.now') : ($row['to'] ?? null);
        if ($from && $to && (string) $from !== (string) $to) {
            return $from.' – '.$to;
        }

        return (string) ($from ?: $to ?: '');
    }

    private static function order(array $row): array
    {
        return [! empty($row['current']) ? 1 : 0, (int) ($row['to'] ?? $row['from'] ?? 0), (int) ($row['from'] ?? 0)];
    }

    private static function year(mixed $value): ?int
    {
        $year = filter_var($value, FILTER_VALIDATE_INT);

        return $year !== false && $year >= self::FIRST_YEAR && $year <= now()->year + 1 ? $year : null;
    }
}
