<?php

namespace App\Services;

use App\Models\{Course, Subject, Topic, QuizQuestion};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class SubjectImporter
{
    public function import(Subject $source, Course $destination, string $code, string $title): Subject
    {
        if ($source->course_id === $destination->id) throw new \DomainException('Choose a subject from another course.');
        $files = [];
        $copyFile = function ($path, string $directory = 'subject-imports') use (&$files) {
            if (!$path || preg_match('~^https?://~i', $path)) return $path;
            $prefixed = str_starts_with($path, '/storage/');
            $relative = $prefixed ? substr($path, 9) : ltrim($path, '/');
            if (str_contains($relative, '..') || !Storage::disk('public')->exists($relative)) {
                throw new \DomainException('A source attachment is missing. Restore it before importing.');
            }
            $extension = pathinfo($relative, PATHINFO_EXTENSION);
            $target = $directory.'/'.Str::uuid().($extension ? '.'.$extension : '');
            if (!Storage::disk('public')->copy($relative, $target)) throw new \DomainException('Unable to copy a subject attachment.');
            $files[] = $target;
            return $prefixed ? '/storage/'.$target : $target;
        };
        $copyLinks = function ($value) use (&$copyLinks, $copyFile) {
            if (is_array($value)) return array_map($copyLinks, $value);
            return is_string($value) && str_starts_with($value, '/storage/') ? $copyFile($value) : $value;
        };
        try {
            return DB::transaction(function () use ($source, $destination, $code, $title, $copyFile, $copyLinks) {
                Course::whereKey($destination->id)->lockForUpdate()->firstOrFail();
                $subject = $source->replicate();
                $subject->course_id = $destination->id;
                $subject->subject_code = $code;
                $subject->title = $title;
                $subject->sort_order = (int) $destination->subjects()->max('sort_order') + 1;
                $subject->save();
                $topics = []; $subtopics = [];
                foreach (Topic::where('course_id', $source->course_id)->where('subject_id', $source->id)->with('subtopics')->get() as $item) {
                    $copy = $item->replicate();
                    $copy->course_id = $destination->id; $copy->subject_id = $subject->id;
                    $copy->assessment_settings = $item->assessment_settings ?? (AssessmentSettings::BASE + ['mode'=>'custom']);
                    $copy->documentation_path = $copyFile($copy->documentation_path);
                    $copy->videos = $copyLinks($copy->videos);
                    if (array_key_exists('video_url', $copy->getAttributes())) $copy->video_url = $copyLinks($copy->video_url);
                    $copy->save(); $topics[$item->id] = $copy->id;
                    foreach ($item->subtopics as $sub) {
                        $entry = $sub->replicate(); $entry->topic_id = $copy->id;
                        $entry->assessment_settings = $sub->assessment_settings ?? (AssessmentSettings::BASE + ['mode'=>'custom']);
                        $entry->documentation_path = $copyFile($entry->documentation_path);
                        $entry->video_path = $copyFile($entry->video_path);
                        $entry->video_url = $copyLinks($entry->video_url);
                        $entry->save(); $subtopics[$sub->id] = $entry->id;
                    }
                }
                foreach (QuizQuestion::where('course_id', $source->course_id)->whereIn('topic_id', array_keys($topics))->get() as $item) {
                    $copy = $item->replicate(); $copy->course_id = $destination->id;
                    $copy->topic_id = $topics[$item->topic_id];
                    $copy->subtopic_id = $item->subtopic_id ? ($subtopics[$item->subtopic_id] ?? throw new \DomainException('Invalid source assessment.')) : null;
                    $copy->image_path = $copyFile($copy->image_path, 'question-images/imported');
                    $copy->save();
                }
                return $subject;
            });
        } catch (\Throwable $error) {
            foreach ($files as $file) Storage::disk('public')->delete($file);
            throw $error;
        }
    }
}
