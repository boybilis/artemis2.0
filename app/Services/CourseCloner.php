<?php

namespace App\Services;

use App\Models\{Course, Subject, Topic, Subtopic, QuizQuestion};
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class CourseCloner
{
    public function clone(Course $source, string $title, int $creator): Course
    {
        $createdFiles=[];
        $copyFile=function ($path) use (&$createdFiles) {
            if (!$path || preg_match('~^https?://~i',$path)) return $path;
            $prefixed=str_starts_with($path,'/storage/');
            $relative=$prefixed ? substr($path,9) : ltrim($path,'/');
            if (str_contains($relative,'..') || !Storage::disk('public')->exists($relative)) throw new \DomainException('A source attachment is missing. Restore it before cloning.');
            $target='course-clones/'.Str::uuid().'/'.basename($relative);
            if (!Storage::disk('public')->copy($relative,$target)) throw new \DomainException('Unable to copy a course attachment.');
            $createdFiles[]=$target;
            return $prefixed ? '/storage/'.$target : $target;
        };
        $copyLinks=function ($value) use (&$copyLinks,$copyFile) {
            if (is_array($value)) return array_map($copyLinks,$value);
            return is_string($value) && str_starts_with($value,'/storage/') ? $copyFile($value) : $value;
        };
        try {
            return DB::transaction(function () use ($source,$title,$creator,$copyFile,$copyLinks) {
                $course=$source->replicate();
                $course->assessment_settings=$source->assessment_settings ?? (AssessmentSettings::BASE + ['mode'=>'custom']);
                $course->title=$title; $course->created_by=$creator; $course->is_published=false;
                $course->approval_status='pending';
                if (str_starts_with((string)$course->thumbnail_url,'/storage/')) $course->thumbnail_url=$copyFile($course->thumbnail_url);
                $course->save();
                $subjects=[]; $topics=[]; $subtopics=[];
                foreach (Subject::where('course_id',$source->id)->get() as $item) {
                    $copy=$item->replicate(); $copy->course_id=$course->id; $copy->save(); $subjects[$item->id]=$copy->id;
                }
                foreach (Topic::where('course_id',$source->id)->get() as $item) {
                    $copy=$item->replicate(); $copy->course_id=$course->id; $copy->subject_id=$item->subject_id ? ($subjects[$item->subject_id] ?? throw new \DomainException('Invalid source subject.')) : null;
                    $copy->assessment_settings=$item->assessment_settings ?? (AssessmentSettings::BASE + ['mode'=>'custom']);
                    if ($copy->documentation_path) $copy->documentation_path=$copyFile($copy->documentation_path);
                    if (array_key_exists('video_url',$copy->getAttributes())) $copy->video_url=$copyLinks($copy->video_url);
                    $copy->videos=$copyLinks($copy->videos);
                    $copy->save(); $topics[$item->id]=$copy->id;
                    foreach ($item->subtopics as $sub) {
                        $entry=$sub->replicate(); $entry->topic_id=$copy->id;
                        $entry->assessment_settings=$sub->assessment_settings ?? (AssessmentSettings::BASE + ['mode'=>'custom']);
                        if ($entry->documentation_path) $entry->documentation_path=$copyFile($entry->documentation_path);
                        if ($entry->video_path) $entry->video_path=$copyFile($entry->video_path);
                        $entry->video_url=$copyLinks($entry->video_url);
                        $entry->save(); $subtopics[$sub->id]=$entry->id;
                    }
                }
                foreach (QuizQuestion::where('course_id',$source->id)->get() as $item) {
                    $copy=$item->replicate(); $copy->course_id=$course->id;
                    $copy->topic_id=$item->topic_id ? ($topics[$item->topic_id] ?? throw new \DomainException('Invalid source topic.')) : null;
                    $copy->subtopic_id=$item->subtopic_id ? ($subtopics[$item->subtopic_id] ?? throw new \DomainException('Invalid source assessment.')) : null;
                    if ($copy->image_path) $copy->image_path=$copyFile($copy->image_path);
                    $copy->save();
                }
                return $course;
            });
        } catch (\Throwable $error) {
            foreach ($createdFiles as $file) Storage::disk('public')->delete($file);
            throw $error;
        }
    }
}
