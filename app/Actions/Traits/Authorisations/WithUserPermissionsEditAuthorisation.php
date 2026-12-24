<?php

/*
 * Author Louis Perez
 * Created on 02-11-2026-10h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Traits\Authorisations;

use App\Models\SysAdmin\User;
use Illuminate\Validation\ValidationException;

trait WithUserPermissionsEditAuthorisation
{
    protected function canEditUserAsHumanResources(User $editor, User $user): bool
    {
        if ($editor->id === $user->id) {
            return false;
        }

        return $user->employees()->pluck('employees.organisation_id')->contains(
            fn (int $organisationId) => $editor->authTo(["human-resources.$organisationId.edit", "org-supervisor.$organisationId.human-resources"])
        );
    }

    protected function canEditUser(User $editor, User $user): bool
    {
        return $editor->authTo('sysadmin.edit') || $this->canEditUserAsHumanResources($editor, $user);
    }

    /**
     * What a person's own AI assistant may do in Aiku is decided by access administrators only:
     * not by HR of one organisation, nor by anyone else who can edit users.
     */
    protected function canChangeAiAssistantAccess(User $editor): bool
    {
        return $editor->canGiveAccess();
    }

    /**
     * Nobody changes their own access, whoever they are: somebody else who may give it has to.
     */
    protected function refuseChangingOwnAccess(User $editor, User $user): void
    {
        if ($editor->id === $user->id) {
            throw ValidationException::withMessages([
                'error_in_models' => __('Nobody changes their own access: ask an access administrator'),
            ]);
        }
    }
}
