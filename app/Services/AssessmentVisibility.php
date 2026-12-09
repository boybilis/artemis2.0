<?php

namespace App\Services;

use App\Models\{Subtopic, Topic, UserProgress};
use Illuminate\Support\Facades\DB;

class AssessmentVisibility
{
    public function items(Topic $topic)
    {
        return $topic->subtopics()->learnerVisible()->where('status', 'approved')->orderBy('sort_order')->orderBy('id')->get()
            ->flatMap(function (Subtopic $subtopic) {
                if ($subtopic->content_type === 'mock_exam') return [];
                if ($subtopic->content_type === 'zoom_link') return [['subtopic'=>$subtopic, 'type'=>'zoom']];
                if ($subtopic->content_type !== 'subtopic') return [['subtopic'=>$subtopic, 'type'=>'assessment']];
                $items = [];
                if (filled($subtopic->instructions)) $items[] = ['subtopic'=>$subtopic, 'type'=>'text'];
                if (filled($subtopic->documentation_path)) $items[] = ['subtopic'=>$subtopic, 'type'=>'doc'];
                if (filled($subtopic->video_url) || filled($subtopic->video_path)) $items[] = ['subtopic'=>$subtopic, 'type'=>'video'];
                return $items ?: [['subtopic'=>$subtopic, 'type'=>'none']];
            })->values();
    }

    public function update(Subtopic $subtopic, array $data): void
    {
        DB::transaction(function () use ($subtopic, $data) {
            $topic = Topic::whereKey($subtopic->topic_id)->lockForUpdate()->firstOrFail();
            $changed = array_key_exists('assessment_enabled', $data) && (bool) $subtopic->assessment_enabled !== (bool) $data['assessment_enabled'];
            $key = fn ($item) => $item['subtopic']->id . ':' . $item['type'];
            $before = $changed ? $this->items($topic)->map($key) : collect();
            $subtopic->update($data);
            if (!$changed) return;
            $after = $this->items($topic)->map($key);
            // Progress is a flattened index. Rebase it so hiding a test does not
            // accidentally mark the following lesson complete. Attempts remain untouched.
            foreach (UserProgress::where('topic_id', $topic->id)->lockForUpdate()->get() as $progress) {
                $completed = $before->take((int) $progress->max_unlocked_index);
                $index = 0;
                foreach ($after as $item) {
                    if (!$completed->contains($item)) break;
                    $index++;
                }
                $progress->update(['max_unlocked_index'=>$index]);
            }
        });
    }
}
