<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 03 Oct 2026 15:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Helpers\TicketProject\UI\IndexTicketProjects;
use App\Actions\Helpers\TicketProject\UI\ShowTicketProject;
use App\Actions\Helpers\TicketProject\UI\ShowTicketProjectFile;
use App\Actions\Helpers\TicketProject\UI\ShowTicketProjectMilestone;
use Illuminate\Support\Facades\Route;

Route::get('/', IndexTicketProjects::class)->name('index');
Route::get('/list/completed', [IndexTicketProjects::class, 'completed'])->name('completed');
Route::get('/list/cancelled', [IndexTicketProjects::class, 'cancelled'])->name('cancelled');
Route::get('/{ticketProject:slug}', ShowTicketProject::class)->name('show');
Route::get('/{ticketProject:slug}/milestones/{milestone}', ShowTicketProjectMilestone::class)->name('milestones.show')->scopeBindings()->whereNumber('milestone');
Route::get('/{ticketProject:slug}/files/{media:ulid}', ShowTicketProjectFile::class)->name('files.show')->withoutScopedBindings();
