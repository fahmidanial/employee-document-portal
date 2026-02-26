<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    use HasFactory;

    public const APPROVAL_PENDING = 'pending';
    public const APPROVAL_APPROVED = 'approved';
    public const APPROVAL_REJECTED = 'rejected';

    protected static function booted(): void
    {
        static::created(function (Document $document): void {
            $hasInitialVersion = $document->versions()->exists();

            if ($hasInitialVersion) {
                return;
            }

            $document->versions()->create([
                'version_number' => 1,
                'file_name' => $document->file_name,
                'file_path' => $document->file_path,
                'file_type' => $document->file_type,
                'file_size' => $document->file_size,
                'pdf_text_content' => $document->pdf_text_content,
                'pdf_text_extracted_at' => $document->pdf_text_extracted_at,
                'change_notes' => 'Initial version',
                'uploaded_by' => $document->uploaded_by,
            ]);
        });
    }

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
        'approval_status',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'expires_at',
        'is_archived',
        'archived_at',
        'archived_reason',
        'download_count',
    ];

    protected $casts = [
        'pdf_text_extracted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'expires_at' => 'date',
        'is_archived' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function scopeVisibleTo(Builder $query, User $user, bool $includeArchived = false): Builder
    {
        if (!$includeArchived) {
            $query->where('is_archived', false);
        }

        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isManager()) {
            return $query->where(function (Builder $documentQuery) use ($user): void {
                $documentQuery
                    ->where('uploaded_by', $user->id)
                    ->orWhere(function (Builder $publishedScope) use ($user): void {
                        $publishedScope
                            ->where('approval_status', self::APPROVAL_APPROVED)
                            ->where(function (Builder $accessScope) use ($user): void {
                                $accessScope
                                    ->where('access_level', 'public')
                                    ->orWhere('department_id', $user->department_id);
                            });
                    });
            });
        }

        if ($user->isEmployee()) {
            return $query
                ->where('approval_status', self::APPROVAL_APPROVED)
                ->where('access_level', 'public');
        }

        return $query->whereRaw('1 = 0');
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('is_archived', true);
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where('is_archived', false);
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', now()->toDateString());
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

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DocumentActivity::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->latestOfMany('version_number');
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    public function isArchived(): bool
    {
        return (bool) $this->is_archived;
    }
}
