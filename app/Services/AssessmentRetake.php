<?php

namespace App\Services;

use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AssessmentRetake
{
    public function previousIds(?QuizAttempt $attempt): array
    {
        $review = collect($attempt?->review_data ?? []);
        $ids = $review->pluck('questionId')->filter(fn ($id) => is_numeric($id) && $id > 0)->map(fn ($id) => (int) $id)->all();
        return $attempt && count($ids) === (int) $attempt->total && count(array_unique($ids)) === count($ids) ? $ids : [];
    }

    public function options(Builder|Relation $query, ?QuizAttempt $previous): array
    {
        $ids = $this->previousIds($previous);
        return ['hasPreviousAttempt' => $previous !== null,
            'sameSetAvailable' => count($ids) > 0 && (clone $query)->whereIn('id', $ids)->count() === count($ids)];
    }

    public function select(Builder|Relation $query, ?int $limit, ?QuizAttempt $previous, string $mode = 'new'): Collection
    {
        if (!in_array($mode, ['same', 'new'], true)) {
            throw ValidationException::withMessages(['retake_mode' => 'Choose Same Question Set or New Question Set.']);
        }
        $ids = $this->previousIds($previous);
        if ($mode === 'same') {
            $questions = (clone $query)->whereIn('id', $ids)->get()->keyBy('id');
            if (!$ids || $questions->count() !== count($ids)) {
                throw ValidationException::withMessages(['retake_mode' => 'The previous question set is unavailable. Please choose New Question Set.']);
            }
            return collect($ids)->map(fn ($id) => $questions->get($id))->values();
        }
        $selector = app(AssessmentQuestionSelector::class);
        // Prefer unused questions; only repeat when the bank cannot fill the configured count.
        $target = $limit ?: (clone $query)->count();
        $fresh = $selector->select((clone $query)->whereNotIn('id', $ids), $target);
        if ($fresh->count() < $target) {
            $fresh = $fresh->concat($selector->select((clone $query)->whereNotIn('id', $fresh->pluck('id')), $target - $fresh->count()));
        }
        return $fresh->shuffle()->values();
    }
}
