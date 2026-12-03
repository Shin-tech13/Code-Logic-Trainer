<?php

namespace App\Models;

use App\Support\QuestionTimer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuizSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'quiz_id',
        'professor_id',
        'language',
        'topic',
        'score',
        'seconds_per_question',
        'timer_enabled',
        'dart_mode',
        'bonus_pending',
        'node_bonus',
        'node_earned',
        'node_breakdown',
        'status', // active, waiting, in progress, completed
        'quiz_code',
        'type', // self_study or live
        'is_make_up',
        'make_up_label',
        'roster_mode',
        'classroom_id',
        'quiz_format',
        'difficulty',
        'source_file_id',
        'started_at',
        'answers',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'answers' => 'array',
        'is_make_up' => 'boolean',
        'timer_enabled' => 'boolean',
        'bonus_pending' => 'boolean',
        'node_bonus' => 'integer',
        'node_earned' => 'integer',
        'node_breakdown' => 'array',
    ];

    public function getSecondsPerQuestionAttribute($value): int
    {
        return QuestionTimer::normalize($value);
    }

    public function setSecondsPerQuestionAttribute($value): void
    {
        $this->attributes['seconds_per_question'] = QuestionTimer::normalize($value);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function professor()
    {
        return $this->belongsTo(User::class, 'professor_id');
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function sourceFile()
    {
        return $this->belongsTo(UploadedFile::class, 'source_file_id');
    }

    public function questions()
    {
        return $this->hasMany(Question::class);
    }

    public function participants()
    {
        return $this->hasMany(SessionParticipant::class);
    }

    public function invitees()
    {
        return $this->hasMany(QuizSessionInvitee::class);
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class);
    }

    public function scopeLive($query)
    {
        return $query->where('type', 'live');
    }
}
