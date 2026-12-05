<?php

use App\Support\OriginalEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Likes and comments were kept per language page, so a post's Hmong, Lao and English pages each had their own. They
 * are now kept for the original entry (App\Support\OriginalEntry): this moves the existing ones there. Comments move
 * with their replies; a member who liked two or three language pages of a post keeps one like.
 */
return new class extends Migration
{
    public function up(): void
    {
        $originals = [];
        $original = function (string $entryId) use (&$originals): string {
            return $originals[$entryId] ??= OriginalEntry::id($entryId);
        };

        foreach (DB::table('comments')->distinct()->pluck('entry_id') as $entryId) {
            if (($to = $original($entryId)) !== $entryId) {
                DB::table('comments')->where('entry_id', $entryId)->update(['entry_id' => $to]);
            }
        }

        foreach (DB::table('likes')->orderBy('id')->get() as $like) {
            $to = $original($like->entry_id);
            if ($to === $like->entry_id) {
                continue;
            }
            DB::table('likes')->where('entry_id', $to)->where('user_id', $like->user_id)->exists()
                ? DB::table('likes')->where('id', $like->id)->delete()
                : DB::table('likes')->where('id', $like->id)->update(['entry_id' => $to]);
        }
    }

    public function down(): void
    {
        // Which page each like or comment was given on isn't kept, so they stay with the original.
    }
};
