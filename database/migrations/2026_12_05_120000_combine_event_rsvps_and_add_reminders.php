<?php

use App\Models\EventRsvp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Event RSVPs were kept per language page, so an event's Hmong, Lao and English pages each had their own count. They
 * are now kept for the event's original entry (EventRsvp::eventId): this moves the existing ones there. A member who
 * answered on two pages keeps one answer: "going" if either said so, and volunteering if either did.
 * Also adds reminded_at, for the reminder the day before (App\Support\EventReminders).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rsvps', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('volunteer');
        });

        foreach (DB::table('event_rsvps')->orderBy('id')->get() as $row) {
            $event = EventRsvp::eventId($row->entry_id);
            if ($event === $row->entry_id) {
                continue;
            }

            $kept = DB::table('event_rsvps')->where('entry_id', $event)->where('user_id', $row->user_id)->first();
            if (! $kept) {
                DB::table('event_rsvps')->where('id', $row->id)->update(['entry_id' => $event]);

                continue;
            }

            DB::table('event_rsvps')->where('id', $kept->id)->update([
                'status' => $kept->status === 'going' || $row->status === 'going' ? 'going' : $kept->status,
                'volunteer' => $kept->volunteer || $row->volunteer,
                // When they first answered: a reminder goes to those who said they're going more than a day before.
                'created_at' => collect([$kept->created_at, $row->created_at])->filter()->min(),
            ]);
            DB::table('event_rsvps')->where('id', $row->id)->delete();
        }
    }

    public function down(): void
    {
        // The combined answers stay combined: which page each came from isn't kept.
        Schema::table('event_rsvps', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });
    }
};
