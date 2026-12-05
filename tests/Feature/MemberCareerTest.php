<?php

namespace Tests\Feature;

use App\Livewire\MemberCareer;
use App\Models\User;
use App\Support\Career;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class MemberCareerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 12:00:00');
    }

    private function member(bool $listed = true): User
    {
        $user = User::create(['name' => 'Ntxawg Vaj', 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
        $user->forceFill(['show_in_directory' => $listed])->save();

        return $user;
    }

    public function test_member_adds_work_and_it_is_kept_newest_first(): void
    {
        $user = $this->member();

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->call('add', Career::WORK)
            ->call('add', Career::WORK)
            ->set('jobs.0.title', 'Teacher')
            ->set('jobs.0.organization', 'Phonsavan Secondary School')
            ->set('jobs.0.from', '2010')
            ->set('jobs.0.to', '2014')
            ->set('jobs.1.title', 'Nurse')
            ->set('jobs.1.organization', 'Mahosot Hospital')
            ->set('jobs.1.place', 'Vientiane')
            ->set('jobs.1.from', '2018')
            ->set('jobs.1.to', '2020')
            ->set('jobs.1.current', true)
            ->set('jobs.1.description', "Night shifts.\nTraining new nurses.")
            ->call('save', Career::WORK)
            ->assertHasNoErrors()
            ->assertSet('saved', Career::WORK)
            ->assertSet('jobs.0.title', 'Nurse');

        $this->assertSame([
            ['title' => 'Nurse', 'organization' => 'Mahosot Hospital', 'place' => 'Vientiane', 'from' => 2018, 'to' => null, 'current' => true, 'description' => "Night shifts.\nTraining new nurses."],
            ['title' => 'Teacher', 'organization' => 'Phonsavan Secondary School', 'place' => null, 'from' => 2010, 'to' => 2014, 'current' => false, 'description' => null],
        ], $user->fresh()->work_history);
    }

    public function test_member_adds_education_with_its_level(): void
    {
        $user = $this->member();

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->call('add', Career::EDUCATION)
            ->set('schools.0.level', 'bachelor')
            ->set('schools.0.school', 'National University of Laos')
            ->set('schools.0.subject', 'Agriculture')
            ->set('schools.0.from', '2012')
            ->set('schools.0.to', '2016')
            ->call('save', Career::EDUCATION)
            ->assertHasNoErrors();

        $this->assertSame([
            ['level' => 'bachelor', 'school' => 'National University of Laos', 'subject' => 'Agriculture', 'from' => 2012, 'to' => 2016, 'current' => false],
        ], $user->fresh()->education);
        $this->assertNull($user->fresh()->work_history);
    }

    public function test_rows_left_empty_are_dropped_and_others_need_their_main_field(): void
    {
        $user = $this->member();

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->call('add', Career::WORK)
            ->call('add', Career::WORK)
            ->set('jobs.1.place', 'Vientiane')
            ->call('save', Career::WORK)
            ->assertHasErrors(['jobs.0.title' => 'required'])
            ->assertCount('jobs', 1)
            ->call('add', Career::EDUCATION)
            ->set('schools.0.school', 'Somewhere')
            ->set('schools.0.level', 'not-a-level')
            ->call('save', Career::EDUCATION)
            ->assertHasErrors(['schools.0.level' => 'in']);

        $this->assertNull($user->fresh()->work_history);
        $this->assertNull($user->fresh()->education);
    }

    public function test_end_year_cannot_be_before_the_start(): void
    {
        $user = $this->member();

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->call('add', Career::WORK)
            ->set('jobs.0.title', 'Farmer')
            ->set('jobs.0.from', '2015')
            ->set('jobs.0.to', '2012')
            ->call('save', Career::WORK)
            ->assertHasErrors('jobs.0.to')
            ->set('jobs.0.to', '2031')
            ->call('save', Career::WORK)
            ->assertHasErrors(['jobs.0.to' => 'between']);

        $this->assertNull($user->fresh()->work_history);
    }

    public function test_removing_a_row_and_saving_takes_it_away(): void
    {
        $user = $this->member();
        $user->forceFill(['work_history' => [['title' => 'Driver', 'from' => 2001], ['title' => 'Cook', 'from' => 2005]]])->save();

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->assertSet('jobs.0.title', 'Cook')
            ->call('remove', Career::WORK, 0)
            ->call('save', Career::WORK)
            ->assertHasNoErrors();

        $this->assertSame(['Driver'], array_column($user->fresh()->work_history, 'title'));

        Livewire::actingAs($user)->test(MemberCareer::class)
            ->call('remove', Career::WORK, 0)
            ->call('save', Career::WORK);
        $this->assertNull($user->fresh()->work_history);
    }

    public function test_a_member_adds_at_most_twenty_jobs(): void
    {
        $component = Livewire::actingAs($this->member())->test(MemberCareer::class);
        for ($i = 0; $i < 25; $i++) {
            $component->call('add', Career::WORK);
        }

        $component->assertCount('jobs', 20);
    }

    public function test_text_is_kept_without_html_whichever_way_it_is_saved(): void
    {
        // As the control panel saves it: a row id, years as text, HTML.
        $user = $this->member();
        $user->forceFill(['work_history' => [
            ['id' => 'abc123', 'title' => '<b>Teacher</b>', 'organization' => '<script>x</script>School', 'from' => '2003', 'to' => '1800', 'current' => false, 'description' => "<i>Maths</i>\n\n\n\nand science"],
            ['id' => 'def456', 'title' => '', 'current' => true],
        ]])->save();

        $this->assertSame([
            ['title' => 'Teacher', 'organization' => 'xSchool', 'place' => null, 'from' => 2003, 'to' => null, 'current' => false, 'description' => "Maths\n\nand science"],
        ], $user->fresh()->work_history);
    }

    public function test_profile_shows_work_and_education_newest_first(): void
    {
        $member = $this->member();
        $member->forceFill([
            'work_history' => [
                ['title' => 'Teacher', 'organization' => 'Phonsavan Secondary School', 'from' => 2010, 'to' => 2014],
                ['title' => 'Nurse', 'organization' => 'Mahosot Hospital', 'place' => 'Vientiane', 'from' => 2018, 'current' => true],
            ],
            'education' => [['level' => 'bachelor', 'school' => 'National University of Laos', 'subject' => 'Agriculture', 'from' => 2012, 'to' => 2016]],
        ])->save();

        $this->actingAs($this->member())->get(route('members.show.en', $member->id))->assertOk()
            ->assertSeeInOrder(['Work experience', 'Nurse', 'Mahosot Hospital · Vientiane', '2018 – now', 'Teacher', '2010 – 2014'])
            ->assertSeeInOrder(['Education', "Bachelor's degree", 'National University of Laos · Agriculture', '2012 – 2016']);
    }

    public function test_profile_without_work_or_education_has_no_such_sections(): void
    {
        $member = $this->member();

        $this->actingAs($this->member())->get(route('members.show.en', $member->id))->assertOk()
            ->assertDontSee('Work experience')
            ->assertDontSee('Education');
    }

    public function test_account_cards_say_who_sees_them(): void
    {
        Livewire::actingAs($this->member())->test(MemberCareer::class)
            ->assertSee('Shown on your profile to signed-in members');

        Livewire::actingAs($this->member(false))->test(MemberCareer::class)
            ->assertSee('only you and our team see this');
    }

    public function test_guests_cannot_save(): void
    {
        Livewire::test(MemberCareer::class)
            ->call('save', Career::WORK)
            ->assertForbidden();
    }
}
