<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UploadedFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'professor_id',
        'student_id',
        'classroom_id',
        'file_path',
        'original_name',
        'file_size',
        'page_count',
        'status', // pending, processed, failed
    ];

    public function professor()
    {
        return $this->belongsTo(User::class, 'professor_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class);
    }

    public function getStoredPathAttribute(): string
    {
        return $this->file_path;
    }

    public function getUserIdAttribute(): ?int
    {
        return $this->professor_id ?? $this->student_id;
    }
}
