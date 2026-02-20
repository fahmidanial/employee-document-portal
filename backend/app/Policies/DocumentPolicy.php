<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Document $document): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($document->uploaded_by === $user->id) {
            return true;
        }

        if (!$document->isApproved()) {
            return false;
        }

        if ($user->isManager()) {
            return $document->access_level === 'public' ||
                $document->department_id === $user->department_id;
        }

        if ($user->isEmployee()) {
            return $document->access_level === 'public';
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    public function update(User $user, Document $document): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $document->uploaded_by === $user->id;
        }

        return false;
    }

    public function delete(User $user, Document $document): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $document->uploaded_by === $user->id;
        }

        return false;
    }

    public function approve(User $user, Document $document): bool
    {
        if (!$user->isAdmin()) {
            return false;
        }

        if ($document->isArchived()) {
            return false;
        }

        return !$document->isApproved();
    }

    public function reject(User $user, Document $document): bool
    {
        if (!$user->isAdmin()) {
            return false;
        }

        if ($document->isArchived()) {
            return false;
        }

        return !$document->isRejected();
    }
}
