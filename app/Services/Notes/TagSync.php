<?php

namespace App\Services\Notes;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tags on notes (shared `tags` and `taggables` tables). Tags are found by name, ignoring case, among the user's own
 * tags and created when new. Up to 10 tags of up to 60 characters each.
 */
final class TagSync
{
    public const MAX_TAGS = 10;

    /** "Tax, insurance ,tax" → ['Tax', 'insurance']. @return list<string> */
    public static function parse(?string $input): array
    {
        $names = [];
        foreach (explode(',', (string) $input) as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
            if ($name !== '' && ! in_array(mb_strtolower($name), array_map('mb_strtolower', $names), true)) {
                $names[] = mb_substr($name, 0, 60);
            }
        }

        return array_slice($names, 0, self::MAX_TAGS);
    }

    /** @param  list<string>  $names */
    public function sync(User $owner, string $type, string $id, array $names): void
    {
        $userId = (string) $owner->getKey();
        $tagIds = [];
        foreach ($names as $name) {
            $tag = Tag::query()->ownedBy($owner)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->orderBy('created_at')->first();
            if ($tag === null) {
                $tag = Tag::newForOwner($owner, ['name' => $name]);
                $tag->created_by = $userId;
                $tag->save();
            }
            $tagIds[] = (string) $tag->getKey();
        }
        DB::table('taggables')->where('user_id', $userId)->where('taggable_type', $type)->where('taggable_id', $id)->whereNotIn('tag_id', $tagIds)->delete();
        $now = now('UTC');
        foreach ($tagIds as $tagId) {
            DB::table('taggables')->insertOrIgnore([
                'user_id' => $userId, 'tag_id' => $tagId, 'taggable_type' => $type, 'taggable_id' => $id,
                'created_by' => $userId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** Tag names per record id. @param  list<string>  $ids @return array<string, list<string>> */
    public static function namesFor(string $userId, string $type, array $ids): array
    {
        $out = [];
        foreach (DB::table('taggables as t')->join('tags', 'tags.id', '=', 't.tag_id')->where('t.user_id', $userId)->where('t.taggable_type', $type)
            ->whereIn('t.taggable_id', $ids)->whereNull('t.deleted_at')->whereNull('tags.deleted_at')->orderBy('tags.name')->get(['t.taggable_id', 'tags.name']) as $row) {
            $out[$row->taggable_id][] = $row->name;
        }

        return $out;
    }
}
