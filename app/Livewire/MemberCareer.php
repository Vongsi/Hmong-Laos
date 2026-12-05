<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\Career;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Statamic\Facades\Site;

/**
 * Work experience and education on My account, below the member's details (App\Support\Career): as many of each
 * as they like, each list saved on its own. Shown on their profile to signed-in members while they're on the
 * Members page, as the help text says.
 */
class MemberCareer extends Component
{
    /** The form's property for each list. */
    const PROPERTY = [Career::WORK => 'jobs', Career::EDUCATION => 'schools'];

    #[Locked]
    public string $site = '';

    public array $jobs = [];

    public array $schools = [];

    /** The list just saved, for its "Saved". */
    public ?string $saved = null;

    public function mount(): void
    {
        $this->site = Site::current()->handle();
        if ($user = $this->user()) {
            $this->jobs = self::form(Career::WORK, $user->work_history);
            $this->schools = self::form(Career::EDUCATION, $user->education);
        }
    }

    public function add(string $list): void
    {
        $property = $this->property($list);
        if (count($this->{$property}) < Career::MAX[$list]) {
            $this->{$property}[] = self::blank($list);
        }
        $this->saved = null;
    }

    public function remove(string $list, int $index): void
    {
        $property = $this->property($list);
        unset($this->{$property}[$index]);
        $this->{$property} = array_values($this->{$property});
        $this->saved = null;
    }

    public function save(string $list): void
    {
        $user = $this->user();
        abort_unless($user, 403);
        $property = $this->property($list);
        $this->saved = null;

        // Rows left empty are dropped rather than asked to be filled in.
        $this->{$property} = array_values(array_filter($this->{$property}, fn ($row) => is_array($row) && ! self::isBlank($list, $row)));

        $year = ['nullable', 'integer', 'between:'.Career::FIRST_YEAR.','.now()->year];
        $rules = [
            $property => ['array', 'max:'.Career::MAX[$list]],
            "{$property}.*.from" => $year,
            "{$property}.*.to" => $year,
            "{$property}.*.current" => ['boolean'],
        ] + ($list === Career::WORK ? [
            'jobs.*.title' => ['required', 'string', 'max:100'],
            'jobs.*.organization' => ['nullable', 'string', 'max:150'],
            'jobs.*.place' => ['nullable', 'string', 'max:100'],
            'jobs.*.description' => ['nullable', 'string', 'max:600'],
        ] : [
            'schools.*.level' => ['required', Rule::in(Career::LEVELS)],
            'schools.*.school' => ['nullable', 'string', 'max:150'],
            'schools.*.subject' => ['nullable', 'string', 'max:100'],
        ]);
        $invalid = __('site.shop.invalid');
        $this->validate($rules, ['required' => __('site.shop.required'), 'max' => $invalid, 'integer' => $invalid, 'between' => $invalid, 'in' => $invalid, 'boolean' => $invalid, 'string' => $invalid, 'array' => $invalid]);

        $wrongOrder = false;
        foreach ($this->{$property} as $i => $row) {
            if (empty($row['current']) && (string) $row['from'] !== '' && (string) $row['to'] !== '' && (int) $row['to'] < (int) $row['from']) {
                $this->addError("{$property}.{$i}.to", __('site.career.years_order'));
                $wrongOrder = true;
            }
        }
        if ($wrongOrder) {
            return;
        }

        $user->forceFill([$list => Career::clean($list, $this->{$property}) ?: null])->save();
        // As saved: newest first.
        $this->{$property} = self::form($list, $user->{$list});
        $this->saved = $list;
    }

    /** Saved rows as the form edits them: every field, text as strings; a key so Livewire keeps each row's inputs. */
    private static function form(string $list, mixed $rows): array
    {
        return array_map(fn (array $row) => self::blank($list, $row), Career::clean($list, $rows));
    }

    private static function blank(string $list, array $row = []): array
    {
        $form = ['key' => Str::random(10)];
        foreach (Career::FIELDS[$list] as $field) {
            $form[$field] = $field === 'current' ? (bool) ($row[$field] ?? false) : (string) ($row[$field] ?? '');
        }

        return $form;
    }

    private static function isBlank(string $list, array $row): bool
    {
        foreach (Career::FIELDS[$list] as $field) {
            if ($field !== 'current' && trim((string) ($row[$field] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private function property(string $list): string
    {
        abort_unless(isset(self::PROPERTY[$list]), 422);

        return self::PROPERTY[$list];
    }

    private function user(): ?User
    {
        return Auth::id() ? User::find(Auth::id()) : null;
    }

    public function render()
    {
        $user = $this->user();

        return view('livewire.member-career', [
            'user' => $user,
            'years' => Career::years(),
            'levels' => Career::LEVELS,
            'max' => Career::MAX,
            'listed' => (bool) $user?->show_in_directory,
            'profileUrl' => $user ? route('members.show.'.$this->site, $user->id) : null,
        ]);
    }
}
