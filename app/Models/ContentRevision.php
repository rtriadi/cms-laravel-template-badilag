<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'revisionable_type',
    'revisionable_id',
    'title',
    'slug',
    'snapshot',
    'note',
    'created_by',
])]
class ContentRevision extends Model
{
    public const int MAX_REVISIONS_PER_ITEM = 10;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function revisionable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Capture a restorable snapshot of a Page or Post before modifying it,
     * keeping at most MAX_REVISIONS_PER_ITEM most recent entries.
     */
    public static function capture(Page|Post $model, ?int $userId = null, ?string $note = null): self
    {
        $snapshot = $model instanceof Page
            ? [
                'title' => (string) $model->title,
                'slug' => (string) $model->slug,
                'summary' => $model->summary,
                'meta_description' => $model->meta_description,
                'category_tag' => $model->category_tag,
                'criteria_code' => $model->criteria_code,
                'tingkat_scope' => (string) $model->tingkat_scope,
                'is_published' => (bool) $model->is_published,
                'blocks' => is_array($model->blocks) ? $model->blocks : [],
            ]
            : [
                'title' => (string) $model->title,
                'slug' => (string) $model->slug,
                'category' => (string) $model->category,
                'excerpt' => $model->excerpt,
                'body' => (string) $model->body,
                'featured_image_alt' => $model->featured_image_alt,
                'is_pinned' => (bool) $model->is_pinned,
                'is_published' => (bool) $model->is_published,
                'comments_enabled' => (bool) $model->comments_enabled,
                'published_at' => $model->published_at?->toIso8601String(),
                'expires_at' => $model->expires_at?->toIso8601String(),
            ];

        $revision = self::query()->create([
            'revisionable_type' => $model->getMorphClass(),
            'revisionable_id' => $model->getKey(),
            'title' => mb_substr((string) $model->title, 0, 255),
            'slug' => mb_substr((string) $model->slug, 0, 255),
            'snapshot' => $snapshot,
            'note' => $note !== null ? mb_substr($note, 0, 160) : null,
            'created_by' => $userId,
        ]);

        $keepIds = self::query()
            ->where('revisionable_type', $model->getMorphClass())
            ->where('revisionable_id', $model->getKey())
            ->orderByDesc('id')
            ->limit(self::MAX_REVISIONS_PER_ITEM)
            ->pluck('id')
            ->all();

        if ($keepIds !== []) {
            self::query()
                ->where('revisionable_type', $model->getMorphClass())
                ->where('revisionable_id', $model->getKey())
                ->whereNotIn('id', $keepIds)
                ->delete();
        }

        return $revision;
    }
}
