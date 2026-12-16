<?php

namespace App\View;

use App\Models\Attachment;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The notes linked to a record and the files attached to it, for the "Notes and files" section of its page.
 * Only the owner's own rows, and only for the modules the reader may view.
 */
final class RelatedRecords
{
    /** @return array{notes: Collection<int, Note>, files: Collection<int, Attachment>} */
    public static function for(User $user, string $type, Model $record): array
    {
        $notes = $user->can('notes.view')
            ? Note::query()->ownedBy($user)->whereIn('id', DB::table('note_links')->where('user_id', $user->getKey())->where('linkable_type', $type)->where('linkable_id', $record->getKey())->select('note_id'))
                ->orderByDesc('is_pinned')->orderByDesc('updated_at')->limit(20)->get(['id', 'reference', 'title', 'is_pinned', 'updated_at'])
            : collect();
        $files = $user->can('documents.view')
            ? Attachment::query()->ownedBy($user)->where('attachable_type', $type)->where('attachable_id', $record->getKey())->orderByDesc('created_at')->limit(50)->get()
            : collect();

        return ['notes' => $notes, 'files' => $files];
    }
}
