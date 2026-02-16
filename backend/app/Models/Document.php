<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'pdf_text_content',
        'pdf_text_extracted_at',
        'file_name',
        'file_path',
        'file_type',
        'file_size',
        'category_id',
        'department_id',
        'uploaded_by',
        'access_level',
        'download_count',
    ];

    protected $casts = [
        'pdf_text_extracted_at' => 'datetime',
    ];

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isManager()) {
            return $query->where(function (Builder $documentQuery) use ($user): void {
                $documentQuery
                    ->where('access_level', 'public')
                    ->orWhere('department_id', $user->department_id);
            });
        }

        if ($user->isEmployee()) {
            return $query->where('access_level', 'public');
        }

        return $query->whereRaw('1 = 0');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DocumentActivity::class);
    }
}
